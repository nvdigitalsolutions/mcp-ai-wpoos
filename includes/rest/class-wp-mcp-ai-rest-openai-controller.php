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
 * Assistant mode (`nvoos/assistant/<id>`) runs the assistant's own agentic
 * loop instead: its tools are the only ones that can execute, and its tool
 * calls are internal. The two modes share parsing, error mapping and the SSE
 * frame contract; only dispatch differs.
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
	 * Embeddings route.
	 *
	 * @var string
	 */
	const ROUTE_EMBEDDINGS = '/openai/v1/embeddings';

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
	 * Chat orchestrator used by assistant mode (lazily resolved from the bridge).
	 *
	 * @var Nvoos\Core\Application\Chat\ChatOrchestrator|null
	 */
	protected $orchestrator;

	/**
	 * Assistant directory used by assistant mode and the `/models` list.
	 *
	 * @var Nvoos\Core\Domain\Contract\AssistantDirectoryInterface|null
	 */
	protected $assistants;

	/**
	 * Embedding dispatcher (lazily built from the WordPress adapters).
	 *
	 * @var Nvoos\Core\Application\OpenAi\OpenAiEmbeddingDispatcher|null
	 */
	protected $embeddings;

	/**
	 * Rate limiter (lazily built from the WordPress adapter).
	 *
	 * @var Nvoos\Core\Domain\Contract\RateLimiterInterface|null
	 */
	protected $rate_limiter;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_REST_Authenticator|null                            $authenticator Optional authenticator.
	 * @param Nvoos\Core\Domain\Contract\ErrorFactoryInterface|null        $errors        Optional error factory.
	 * @param Nvoos\Core\Application\Provider\ProviderRouter|null          $router        Optional provider router (tests).
	 * @param Nvoos\Core\Application\Chat\ChatOrchestrator|null            $orchestrator  Optional chat orchestrator (tests).
	 * @param Nvoos\Core\Domain\Contract\AssistantDirectoryInterface|null  $assistants Optional assistant directory (tests).
	 * @param Nvoos\Core\Application\OpenAi\OpenAiEmbeddingDispatcher|null $embeddings Optional embedding dispatcher (tests).
	 * @param Nvoos\Core\Domain\Contract\RateLimiterInterface|null         $rate_limiter Optional rate limiter (tests).
	 */
	public function __construct( $authenticator = null, $errors = null, $router = null, $orchestrator = null, $assistants = null, $embeddings = null, $rate_limiter = null ) {
		$this->authenticator = $authenticator instanceof WP_MCP_AI_REST_Authenticator
			? $authenticator
			: new WP_MCP_AI_REST_Authenticator();
		$this->errors        = $errors;
		$this->router        = $router;
		$this->orchestrator  = $orchestrator;
		$this->assistants    = $assistants;
		$this->embeddings    = $embeddings;
		$this->rate_limiter  = $rate_limiter;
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

		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_EMBEDDINGS,
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'embeddings' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			),
			true
		);

		add_filter( 'rest_pre_serve_request', array( $this, 'serve_event_stream' ), 10, 4 );
		add_filter( 'rest_post_dispatch', array( $this, 'map_dispatch_error' ), 10, 3 );
		add_filter( 'rest_pre_dispatch', array( $this, 'authorize_before_dispatch' ), 10, 3 );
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
	 * Answer an unauthorised facade request in the OpenAI envelope.
	 *
	 * `rest_post_dispatch` never sees a failure raised by the authentication
	 * layer: WordPress returns its own `{code,message,data}` shape before the
	 * controller runs. The facade promises OpenAI's `{error:{…}}` on every
	 * non-streamed failure, so the same permission check runs here and is
	 * mapped before dispatch.
	 *
	 * @since 3.5.0
	 *
	 * @param mixed           $result  Pre-dispatch result (null to continue).
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request object.
	 * @return mixed
	 */
	public function authorize_before_dispatch( $result, $server, $request ) {
		unset( $server );

		if ( null !== $result || ! $request instanceof WP_REST_Request ) {
			return $result;
		}

		if ( 0 !== strpos( $request->get_route(), '/' . self::REST_NAMESPACE . '/openai/v1' ) ) {
			return $result;
		}

		if ( 'OPTIONS' === $request->get_method() ) {
			return $result;
		}

		$allowed = $this->permissions_check( $request );

		if ( is_wp_error( $allowed ) ) {
			return $this->error_response( $allowed );
		}

		return $result;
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
	 * `GET /models` — raw models plus the estate's published assistants.
	 *
	 * Assistant rows use `nvoos/assistant/<id>` and are dispatchable because
	 * assistant mode is enabled on this route.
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

		$catalogue = new Nvoos\Core\Application\OpenAi\OpenAiModelCatalogue(
			$router,
			$this->assistants()->assistantModels()
		);

		return rest_ensure_response( $catalogue->toArray( $filter ) );
	}

	/**
	 * `POST /chat/completions` — raw or assistant mode, streamed or buffered.
	 *
	 * @since 1.2.29
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function chat_completions( $request ) {
		$limited = $this->enforce_rate_limit();

		if ( is_wp_error( $limited ) ) {
			return $this->error_response( $limited );
		}

		$errors = $this->errors();
		$parsed = Nvoos\Core\Application\OpenAi\OpenAiChatRequest::fromArray( $request->get_json_params(), $errors );

		if ( is_wp_error( $parsed ) ) {
			return $this->error_response( $parsed );
		}

		if ( Nvoos\Core\Application\OpenAi\OpenAiChatRequest::MODE_ASSISTANT === $parsed->mode ) {
			return $this->assistant_completions( $parsed, $this->bound_assistant_id() );
		}

		$router = $this->router();

		if ( is_wp_error( $router ) ) {
			return $this->error_response( $router );
		}

		$dispatcher = new Nvoos\Core\Application\OpenAi\OpenAiRawDispatcher( $router, $errors );
		$invalid    = $dispatcher->validate( $parsed );

		if ( is_wp_error( $invalid ) ) {
			return $this->error_response( $invalid );
		}

		if ( $parsed->stream ) {
			$this->audit( $parsed, 'stream_opened' );

			return $this->stream_descriptor( $parsed );
		}

		$result = $dispatcher->dispatch( $parsed );

		if ( is_wp_error( $result ) ) {
			$this->audit( $parsed, 'error:' . $result->get_error_code() );

			return $this->error_response( $result );
		}

		if ( ! is_array( $result ) ) {
			$this->audit( $parsed, 'error:provider_bad_response' );

			return $this->error_response(
				$errors->create(
					'provider_bad_response',
					__( 'The provider returned an unexpected response.', 'mcp-ai-wpoos' ),
					array( 'status' => 502 )
				)
			);
		}

		$body = Nvoos\Core\Application\OpenAi\OpenAiChatResponse::fromProviderResponse( $result, $parsed );

		$this->audit( $parsed, 'ok', $this->usage_fields( $body['usage'] ?? array() ) );

		return rest_ensure_response( $body );
	}

	/**
	 * Assistant mode: the assistant owns the tool loop.
	 *
	 * @since 3.4.0
	 *
	 * @param Nvoos\Core\Application\OpenAi\OpenAiChatRequest $parsed             Parsed request.
	 * @param int                                             $bound_assistant_id Assistant the credential is bound to (0 = unbound).
	 * @return WP_REST_Response|WP_Error
	 */
	protected function assistant_completions( $parsed, $bound_assistant_id ) {
		$orchestrator = $this->orchestrator();

		if ( is_wp_error( $orchestrator ) ) {
			return $this->error_response( $orchestrator );
		}

		$dispatcher = new Nvoos\Core\Application\OpenAi\OpenAiAssistantDispatcher(
			$orchestrator,
			$this->assistants(),
			$this->errors()
		);

		$invalid = $dispatcher->validate( $parsed, $bound_assistant_id );

		if ( is_wp_error( $invalid ) ) {
			$this->audit( $parsed, 'refused:' . $invalid->get_error_code() );

			return $this->error_response( $invalid );
		}

		if ( $parsed->stream ) {
			$this->audit( $parsed, 'stream_opened' );

			return $this->tools_ignored( $this->stream_descriptor( $parsed ), $parsed );
		}

		$result = $dispatcher->dispatch( $parsed, get_current_user_id(), $bound_assistant_id );

		if ( is_wp_error( $result ) ) {
			$this->audit( $parsed, 'error:' . $result->get_error_code() );

			return $this->error_response( $result );
		}

		$this->audit( $parsed, 'ok', $this->usage_fields( $result['usage'] ?? array() ) );

		return $this->tools_ignored( rest_ensure_response( $result ), $parsed );
	}

	/**
	 * Tell the caller that assistant mode ignored their tool definitions.
	 *
	 * @since 3.4.0
	 *
	 * @param WP_REST_Response                                $response Response to annotate.
	 * @param Nvoos\Core\Application\OpenAi\OpenAiChatRequest $parsed   Parsed request.
	 * @return WP_REST_Response
	 */
	protected function tools_ignored( $response, $parsed ) {
		if ( Nvoos\Core\Application\OpenAi\OpenAiAssistantDispatcher::toolsWereSent( $parsed ) ) {
			$response->header( 'X-NV-oOS-Tools-Ignored', 'true' );
		}

		return $response;
	}

	/**
	 * `POST /embeddings` — provider-backed vectors in the OpenAI list envelope.
	 *
	 * @since 3.4.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function embeddings( $request ) {
		$limited = $this->enforce_rate_limit();

		if ( is_wp_error( $limited ) ) {
			return $this->error_response( $limited );
		}

		$errors = $this->errors();
		$parsed = Nvoos\Core\Application\OpenAi\OpenAiEmbeddingRequest::fromArray( $request->get_json_params(), $errors );

		if ( is_wp_error( $parsed ) ) {
			return $this->error_response( $parsed );
		}

		$result = $this->embedding_dispatcher()->dispatch( $parsed );

		if ( is_wp_error( $result ) ) {
			$this->audit( $parsed, 'error:' . $result->get_error_code() );

			return $this->error_response( $result );
		}

		$this->audit( $parsed, 'ok', $this->usage_fields( $result['usage'] ?? array() ) );

		return rest_ensure_response( $result );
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
		if ( Nvoos\Core\Application\OpenAi\OpenAiChatRequest::MODE_ASSISTANT === $parsed->mode ) {
			$this->emit_assistant_stream( $parsed );

			return;
		}

		$router = $this->router();

		$this->send_stream_headers();

		if ( is_wp_error( $router ) ) {
			$this->emit_stream_error( $router );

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
	 * Run the assistant dispatcher, echoing one OpenAI frame at a time.
	 *
	 * Assistant mode buffers the agentic loop internally: the answer exists only
	 * after the assistant's tools have run. The stream still opens immediately
	 * with the role frame, so an SSE client sees a live transport.
	 *
	 * @since 3.4.0
	 *
	 * @param Nvoos\Core\Application\OpenAi\OpenAiChatRequest $parsed Parsed request.
	 * @return void
	 */
	protected function emit_assistant_stream( $parsed ) {
		if ( ! headers_sent() && Nvoos\Core\Application\OpenAi\OpenAiAssistantDispatcher::toolsWereSent( $parsed ) ) {
			header( 'X-NV-oOS-Tools-Ignored: true' );
		}

		$this->send_stream_headers();

		$orchestrator = $this->orchestrator();

		if ( is_wp_error( $orchestrator ) ) {
			$this->emit_stream_error( $orchestrator );

			return;
		}

		$dispatcher = new Nvoos\Core\Application\OpenAi\OpenAiAssistantDispatcher(
			$orchestrator,
			$this->assistants(),
			$this->errors()
		);

		$dispatcher->stream(
			$parsed,
			static function ( $frame ) {
				echo $frame; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE frames are pre-encoded JSON.
				if ( function_exists( 'flush' ) ) {
					flush();
				}
			},
			get_current_user_id(),
			$this->bound_assistant_id()
		);
	}

	/**
	 * Send the SSE headers for a facade stream.
	 *
	 * @since 3.4.0
	 *
	 * @return void
	 */
	protected function send_stream_headers() {
		if ( class_exists( 'WP_MCP_AI_SSE_Handler' ) ) {
			$handler = new WP_MCP_AI_SSE_Handler();
			$handler->send_sse_headers();
		} elseif ( ! headers_sent() ) {
			header( 'Content-Type: text/event-stream; charset=UTF-8' );
			header( 'Cache-Control: no-cache, no-store, must-revalidate, no-transform' );
			header( 'X-Accel-Buffering: no' );
		}
	}

	/**
	 * Emit one OpenAI error frame and terminate the stream.
	 *
	 * @since 3.4.0
	 *
	 * @param WP_Error $error Host error.
	 * @return void
	 */
	protected function emit_stream_error( $error ) {
		$mapped  = Nvoos\Core\Application\OpenAi\OpenAiError::fromError( $error, $this->errors() );
		$encoder = new Nvoos\Core\Application\OpenAi\OpenAiSseEncoder();

		echo $encoder->encode( $mapped['body'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE frames are pre-encoded JSON.
		echo $encoder->done(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE frames are pre-encoded JSON.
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

	/**
	 * Resolve the shared chat orchestrator for assistant mode.
	 *
	 * @since 3.4.0
	 *
	 * @return Nvoos\Core\Application\Chat\ChatOrchestrator|WP_Error
	 */
	protected function orchestrator() {
		if ( $this->orchestrator instanceof Nvoos\Core\Application\Chat\ChatOrchestrator ) {
			return $this->orchestrator;
		}

		if ( function_exists( 'wp_mcp_ai_oos_orchestrator' ) ) {
			$orchestrator = wp_mcp_ai_oos_orchestrator();

			if ( $orchestrator instanceof Nvoos\Core\Application\Chat\ChatOrchestrator ) {
				$this->orchestrator = $orchestrator;

				return $this->orchestrator;
			}
		}

		return new WP_Error(
			'orchestrator_unavailable',
			__( 'The OOS chat orchestrator is not available on this site.', 'mcp-ai-wpoos' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Resolve the assistant directory.
	 *
	 * @since 3.4.0
	 *
	 * @return Nvoos\Core\Domain\Contract\AssistantDirectoryInterface
	 */
	protected function assistants() {
		if ( $this->assistants instanceof Nvoos\Core\Domain\Contract\AssistantDirectoryInterface ) {
			return $this->assistants;
		}

		$this->assistants = new Nvoos\WordPress\Adapter\AssistantDirectory();

		return $this->assistants;
	}

	/**
	 * Resolve the embedding dispatcher.
	 *
	 * @since 3.4.0
	 *
	 * @return Nvoos\Core\Application\OpenAi\OpenAiEmbeddingDispatcher
	 */
	protected function embedding_dispatcher() {
		if ( $this->embeddings instanceof Nvoos\Core\Application\OpenAi\OpenAiEmbeddingDispatcher ) {
			return $this->embeddings;
		}

		$this->embeddings = new Nvoos\Core\Application\OpenAi\OpenAiEmbeddingDispatcher(
			new Nvoos\WordPress\Adapter\HttpClient(),
			new Nvoos\WordPress\Adapter\SettingsStore(),
			$this->errors()
		);

		return $this->embeddings;
	}

	/**
	 * Resolve the rate limiter.
	 *
	 * @since 3.4.0
	 *
	 * @return Nvoos\Core\Domain\Contract\RateLimiterInterface
	 */
	protected function rate_limiter() {
		if ( $this->rate_limiter instanceof Nvoos\Core\Domain\Contract\RateLimiterInterface ) {
			return $this->rate_limiter;
		}

		$this->rate_limiter = new Nvoos\WordPress\Adapter\RateLimiter();

		return $this->rate_limiter;
	}

	/**
	 * Apply the facade's per-caller rate limit.
	 *
	 * The facade spends provider budget on every call, so the limit is per
	 * authenticated user (an assistant credential resolves to its creator).
	 * A filter may disable it with a zero maximum.
	 *
	 * @since 3.4.0
	 *
	 * @return WP_Error|null
	 */
	protected function enforce_rate_limit() {
		/**
		 * Filter the facade's rate limit.
		 *
		 * @since 3.4.0
		 *
		 * @param array{max: int, window: int} $limits Requests per window, and window length in seconds.
		 */
		$limits = apply_filters(
			'wp_mcp_ai_openai_rate_limit',
			array(
				'max'    => 60,
				'window' => 60,
			)
		);

		$max    = isset( $limits['max'] ) ? (int) $limits['max'] : 60;
		$window = isset( $limits['window'] ) ? (int) $limits['window'] : 60;

		if ( $max <= 0 || $window <= 0 ) {
			return null;
		}

		$key     = 'openai:' . get_current_user_id();
		$limiter = $this->rate_limiter();

		if ( ! $limiter->isAllowed( $key, $max, $window ) ) {
			return new WP_Error(
				'rate_limited',
				__( 'Too many OpenAI facade requests. Retry shortly.', 'mcp-ai-wpoos' ),
				array(
					'status'      => 429,
					'retry_after' => $window,
				)
			);
		}

		$limiter->record( $key, $window );

		return null;
	}

	/**
	 * Record one audit row for a dispatched facade request.
	 *
	 * The row carries identifiers and counts only: never message content, never
	 * the credential. A caller's conversation is not this estate's log material.
	 *
	 * @since 3.4.0
	 *
	 * @param Nvoos\Core\Application\OpenAi\OpenAiChatRequest|Nvoos\Core\Application\OpenAi\OpenAiEmbeddingRequest $parsed Parsed request.
	 * @param string                                                                                               $status Terminal status.
	 * @param array<string, mixed>                                                                                 $extra  Optional usage fields.
	 * @return void
	 */
	protected function audit( $parsed, $status, $extra = array() ) {
		$mode = $parsed instanceof Nvoos\Core\Application\OpenAi\OpenAiChatRequest ? $parsed->mode : 'embeddings';

		$row = array_merge(
			array(
				'request_id' => 'oai_' . bin2hex( random_bytes( 8 ) ),
				'mode'       => $mode,
				'model'      => $parsed->model,
				'status'     => $status,
			),
			$extra
		);

		if ( $parsed instanceof Nvoos\Core\Application\OpenAi\OpenAiChatRequest && null !== $parsed->assistantId ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core value object uses camelCase.
			$row['assistant_id'] = (int) $parsed->assistantId; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core value object uses camelCase.
		}

		/**
		 * Fires once per dispatched OpenAI facade request.
		 *
		 * The payload is identifiers and counts only (request id, mode, model,
		 * status, assistant id, token counts) — never content and never a
		 * credential.
		 *
		 * @since 3.4.0
		 *
		 * @param array<string, mixed> $row Audit row.
		 */
		do_action( 'wp_mcp_ai_openai_audit', $row );

		if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
			WP_MCP_AI_Logger::log_event( 'openai_facade_request', 'OpenAI facade request', $row );
		}
	}

	/**
	 * Normalise a usage block to the audit fields.
	 *
	 * @since 3.4.0
	 *
	 * @param mixed $usage Usage block.
	 * @return array<string, int>
	 */
	protected function usage_fields( $usage ) {
		if ( ! is_array( $usage ) ) {
			return array();
		}

		return array(
			'prompt_tokens'     => isset( $usage['prompt_tokens'] ) && is_numeric( $usage['prompt_tokens'] ) ? (int) $usage['prompt_tokens'] : 0,
			'completion_tokens' => isset( $usage['completion_tokens'] ) && is_numeric( $usage['completion_tokens'] ) ? (int) $usage['completion_tokens'] : 0,
		);
	}

	/**
	 * The assistant a credential is bound to, if any.
	 *
	 * An assistant credential proves one assistant and cannot act as another.
	 * A cookie or application-password session is not bound — the capability
	 * gate and estate scoping apply instead.
	 *
	 * @since 3.4.0
	 *
	 * @return int Bound assistant id, or 0 when the caller is unbound.
	 */
	protected function bound_assistant_id() {
		$context = $this->authenticator->get_auth_context();

		return isset( $context['assistant_id'] ) ? absint( $context['assistant_id'] ) : 0;
	}
}
