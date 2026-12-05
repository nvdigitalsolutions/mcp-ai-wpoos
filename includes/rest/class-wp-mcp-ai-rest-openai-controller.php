<?php
/**
 * OpenAI-compatible REST facade (Proposal 190, F0b).
 *
 * Exposes the estate as an OpenAI provider so LiteLLM-based runtimes (Frappe
 * Flow), OpenAI SDKs, and other OpenAI-compatible clients can call it:
 *
 * - `GET  /mcp-ai/v1/openai/v1/models`
 * - `POST /mcp-ai/v1/openai/v1/chat/completions`
 *
 * The controller is deliberately thin: parsing, dispatch, response
 * normalisation and SSE framing all live in `lib/core`
 * (`Nvoos\Core\Application\OpenAi`). This file only adapts WordPress auth,
 * HTTP status codes, and headers.
 *
 * Raw mode is the primary contract — the caller keeps the tool loop, `tools`
 * is forwarded to the provider, and `tool_calls` is returned unchanged.
 * Assistant mode (`nvoos/assistant/<id>`) is deferred to F3 and answers
 * `assistant_mode_unavailable` until then.
 *
 * @package WP_MCP_AI
 *
 * @since 1.2.29
 *
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OpenAI-compatible facade controller.
 *
 * @since 1.2.29
 */
class WP_MCP_AI_REST_OpenAI_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'mcp-ai/v1';

	/**
	 * Models route.
	 *
	 * @var string
	 */
	const ROUTE_MODELS = '/openai/v1/models';

	/**
	 * Chat completions route.
	 *
	 * @var string
	 */
	const ROUTE_CHAT = '/openai/v1/chat/completions';

	/**
	 * Request authenticator.
	 *
	 * @var WP_MCP_AI_REST_Authenticator
	 */
	protected $authenticator;

	/**
	 * Host error factory.
	 *
	 * @var Nvoos\Core\Domain\Contract\ErrorFactoryInterface|null
	 */
	protected $errors;

	/**
	 * Provider router (lazily resolved from the shared factory).
	 *
	 * @var Nvoos\Core\Application\Provider\ProviderRouter|null
	 */
	protected $router;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_REST_Authenticator|null                     $authenticator Optional authenticator.
	 * @param Nvoos\Core\Domain\Contract\ErrorFactoryInterface|null $errors    Optional error factory.
	 * @param Nvoos\Core\Application\Provider\ProviderRouter|null   $router    Optional provider router (tests).
	 */
	public function __construct( $authenticator = null, $errors = null, $router = null ) {
		$this->authenticator = $authenticator instanceof WP_MCP_AI_REST_Authenticator
			? $authenticator
			: new WP_MCP_AI_REST_Authenticator();
		$this->errors        = $errors;
		$this->router        = $router;
	}

	/**
	 * Register the facade routes.
	 *
	 * @since 1.2.29
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_MODELS,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_models' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			),
			true
		);

		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_CHAT,
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'chat_completions' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			),
			true
		);

		add_filter( 'rest_pre_serve_request', array( $this, 'serve_event_stream' ), 10, 4 );
		add_filter( 'rest_post_dispatch', array( $this, 'map_dispatch_error' ), 10, 3 );
	}

	/**
	 * Reshape a WP_Error produced during dispatch (permission callback, etc.)
	 * into the OpenAI error envelope.
	 *
	 * Permission errors never reach `error_response()` on their own: WordPress
	 * serialises them in its own `{code,message,data}` shape. Scoped to the
	 * facade routes so other REST surfaces are untouched.
	 *
	 * @since 1.2.29
	 *
	 * @param WP_HTTP_Response|WP_Error $response Response or error.
	 * @param WP_REST_Server            $server   Server instance.
	 * @param WP_REST_Request           $request  Request object.
	 * @return WP_HTTP_Response|WP_Error
	 */
	public function map_dispatch_error( $response, $server, $request ) {
		unset( $server );

		if ( ! is_wp_error( $response ) || ! $request instanceof WP_REST_Request ) {
			return $response;
		}

		if ( 0 !== strpos( $request->get_route(), '/' . self::REST_NAMESPACE . '/openai/v1' ) ) {
			return $response;
		}

		return $this->error_response( $response );
	}

	/**
	 * Authorise the facade.
	 *
	 * Accepts an assistant credential (the server-to-server Flow path), a mesh
	 * key, an Auth0/OAuth token, WordPress cookie auth, or an application
	 * password — the same set `/chat` accepts. Guest tokens are rejected: the
	 * facade spends provider budget and must never be public.
	 *
	 * @since 1.2.29
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error True when authorised, WP_Error otherwise.
	 */
	public function permissions_check( $request ) {
		$context = $this->authenticator->authenticate( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$token_authenticated = ! empty( $context['token_authenticated'] );
		$user_id             = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0;

		if ( ! $token_authenticated && 0 === $user_id ) {
			return new WP_Error(
				'rest_not_authenticated',
				__( 'Assistant credentials or a logged-in user are required. Guest tokens cannot use the OpenAI facade.', 'mcp-ai-wpoos' ),
				array( 'status' => 401 )
			);
		}

		/**
		 * Filter the capability a cookie-authenticated user needs for the facade.
		 *
		 * Assistant credentials already prove an authorised assistant; this
		 * capability gates ordinary WordPress users. Default `edit_posts`
		 * (contributor and above).
		 *
		 * @since 1.2.29
		 *
		 * @param string          $capability Required capability.
		 * @param WP_REST_Request $request    Current request.
		 */
		$capability = apply_filters( 'wp_mcp_ai_openai_facade_required_capability', 'edit_posts', $request );

		if ( is_string( $capability ) && '' !== $capability && ! current_user_can( $capability ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to use the OpenAI facade.', 'mcp-ai-wpoos' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * `GET /models` — raw models published by the estate router.
	 *
	 * Assistant rows are added in F3, when assistant mode is dispatchable.
	 * Until then the catalogue lists only models the router can actually serve.
	 *
	 * @since 1.2.29
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_models( $request ) {
		$router = $this->router();

		if ( is_wp_error( $router ) ) {
			return $this->error_response( $router );
		}

		/**
		 * Filter the `/models` list before it is returned.
		 *
		 * The callback receives one model row and returns true to keep it.
		 *
		 * @since 1.2.29
		 *
		 * @param null|callable(array<string, mixed>): bool $filter Estate filter, or null for all.
		 * @param WP_REST_Request                           $request Current request.
		 */
		$filter = apply_filters( 'wp_mcp_ai_openai_model_filter', null, $request );
		$filter = is_callable( $filter ) ? $filter : null;

		$catalogue = new Nvoos\Core\Application\OpenAi\OpenAiModelCatalogue( $router );

		return rest_ensure_response( $catalogue->toArray( $filter ) );
	}

	/**
	 * `POST /chat/completions` — raw mode, streamed or buffered.
	 *
	 * @since 1.2.29
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function chat_completions( $request ) {
		$router = $this->router();

		if ( is_wp_error( $router ) ) {
			return $this->error_response( $router );
		}

		$errors = $this->errors();
		$parsed = Nvoos\Core\Application\OpenAi\OpenAiChatRequest::fromArray( $request->get_json_params(), $errors );

		if ( is_wp_error( $parsed ) ) {
			return $this->error_response( $parsed );
		}

		$dispatcher = new Nvoos\Core\Application\OpenAi\OpenAiRawDispatcher( $router, $errors );
		$invalid    = $dispatcher->validate( $parsed );

		if ( is_wp_error( $invalid ) ) {
			return $this->error_response( $invalid );
		}

		if ( $parsed->stream ) {
			return $this->stream_descriptor( $parsed );
		}

		$result = $dispatcher->dispatch( $parsed );

		if ( is_wp_error( $result ) ) {
			return $this->error_response( $result );
		}

		if ( ! is_array( $result ) ) {
			return $this->error_response(
				$errors->create(
					'provider_bad_response',
					__( 'The provider returned an unexpected response.', 'mcp-ai-wpoos' ),
					array( 'status' => 502 )
				)
			);
		}

		return rest_ensure_response( Nvoos\Core\Application\OpenAi\OpenAiChatResponse::fromProviderResponse( $result, $parsed ) );
	}

	/**
	 * Build an SSE response that the serve hook turns into a live stream.
	 *
	 * The parsed request travels in the response data; `serve_event_stream()`
	 * recognises it, sends the SSE headers, and runs the shared live streamer.
	 * Validation has already run, so a 400/404 is still a normal HTTP response.
	 *
	 * @since 1.2.29
	 *
	 * @param Nvoos\Core\Application\OpenAi\OpenAiChatRequest $parsed Parsed request.
	 * @return WP_REST_Response
	 */
	protected function stream_descriptor( $parsed ) {
		$response = new WP_REST_Response( array( '__nvoos_stream' => $parsed ), 200 );
		$response->header( 'Content-Type', 'text/event-stream; charset=UTF-8' );
		$response->header( 'Cache-Control', 'no-cache, no-store, must-revalidate, no-transform' );
		$response->header( 'X-Accel-Buffering', 'no' );

		return $response;
	}

	/**
	 * Run the live streamer, echoing one frame at a time.
	 *
	 * @since 1.2.29
	 *
	 * @param Nvoos\Core\Application\OpenAi\OpenAiChatRequest $parsed Parsed request.
	 * @return void
	 */
	protected function emit_live_stream( $parsed ) {
		$router = $this->router();

		if ( class_exists( 'WP_MCP_AI_SSE_Handler' ) ) {
			$handler = new WP_MCP_AI_SSE_Handler();
			$handler->send_sse_headers();
		} elseif ( ! headers_sent() ) {
			header( 'Content-Type: text/event-stream; charset=UTF-8' );
			header( 'Cache-Control: no-cache, no-store, must-revalidate, no-transform' );
			header( 'X-Accel-Buffering: no' );
		}

		if ( is_wp_error( $router ) ) {
			$mapped  = Nvoos\Core\Application\OpenAi\OpenAiError::fromError( $router, $this->errors() );
			$encoder = new Nvoos\Core\Application\OpenAi\OpenAiSseEncoder();

			echo $encoder->encode( $mapped['body'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE frames are pre-encoded JSON.
			echo $encoder->done(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE frames are pre-encoded JSON.

			return;
		}

		$streamer = new Nvoos\Core\Application\OpenAi\OpenAiLiveStreamer( $router, $this->errors() );

		$streamer->stream(
			$parsed,
			static function ( $frame ) {
				echo $frame; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE frames are pre-encoded JSON.
				if ( function_exists( 'flush' ) ) {
					flush();
				}
			}
		);
	}

	/**
	 * Emit an SSE response body verbatim instead of JSON-encoding it.
	 *
	 * WordPress REST always JSON-encodes response data. Returning true from
	 * `rest_pre_serve_request` tells core the request is already served, so the
	 * raw frame body reaches the client. Scoped to this controller's route.
	 *
	 * @since 1.2.29
	 *
	 * @param bool             $served  Whether the request has been served.
	 * @param WP_HTTP_Response $result  Response object.
	 * @param WP_REST_Request  $request Request object.
	 * @param WP_REST_Server   $server  Server instance.
	 * @return bool
	 */
	public function serve_event_stream( $served, $result, $request, $server ) {
		unset( $server );

		if ( ! $result instanceof WP_REST_Response || ! $request instanceof WP_REST_Request ) {
			return $served;
		}

		$route = $request->get_route();

		if ( 0 !== strpos( $route, '/' . self::REST_NAMESPACE . self::ROUTE_CHAT ) ) {
			return $served;
		}

		$headers      = $result->get_headers();
		$content_type = isset( $headers['Content-Type'] ) ? $headers['Content-Type'] : '';

		if ( ! is_string( $content_type ) || 0 !== stripos( $content_type, 'text/event-stream' ) ) {
			return $served;
		}

		$body = $result->get_data();

		if (
			is_array( $body )
			&& isset( $body['__nvoos_stream'] )
			&& $body['__nvoos_stream'] instanceof Nvoos\Core\Application\OpenAi\OpenAiChatRequest
		) {
			$this->emit_live_stream( $body['__nvoos_stream'] );

			return true;
		}

		if ( ! headers_sent() ) {
			foreach ( $headers as $key => $value ) {
				$value = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
				header( $key . ': ' . $value );
			}

			header( 'X-Accel-Buffering: no' );
		}

		echo is_string( $body ) ? $body : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE frames are pre-encoded JSON.

		return true;
	}

	/**
	 * Map a host error to the OpenAI error envelope.
	 *
	 * @since 1.2.29
	 *
	 * @param WP_Error $error Host error.
	 * @return WP_REST_Response
	 */
	protected function error_response( $error ) {
		$mapped   = Nvoos\Core\Application\OpenAi\OpenAiError::fromError( $error, $this->errors() );
		$response = new WP_REST_Response( $mapped['body'], $mapped['status'] );

		foreach ( $mapped['headers'] as $key => $value ) {
			$response->header( $key, $value );
		}

		return $response;
	}

	/**
	 * Resolve the shared provider router.
	 *
	 * @since 1.2.29
	 *
	 * @return Nvoos\Core\Application\Provider\ProviderRouter|WP_Error
	 */
	protected function router() {
		if ( $this->router instanceof Nvoos\Core\Application\Provider\ProviderRouter ) {
			return $this->router;
		}

		if ( function_exists( 'wp_mcp_ai_oos_provider_router' ) ) {
			$router = wp_mcp_ai_oos_provider_router();

			if ( $router instanceof Nvoos\Core\Application\Provider\ProviderRouter ) {
				$this->router = $router;

				return $this->router;
			}
		}

		return new WP_Error(
			'provider_router_unavailable',
			__( 'The provider router is not available on this site.', 'mcp-ai-wpoos' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Resolve the host error factory.
	 *
	 * @since 1.2.29
	 *
	 * @return Nvoos\Core\Domain\Contract\ErrorFactoryInterface
	 */
	protected function errors() {
		if ( null === $this->errors ) {
			$this->errors = new Nvoos\WordPress\Adapter\ErrorFactory();
		}

		return $this->errors;
	}
}
