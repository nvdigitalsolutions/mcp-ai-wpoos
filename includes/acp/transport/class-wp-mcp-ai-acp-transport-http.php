<?php
/**
 * ACP HTTP Transport Controller.
 *
 * Exposes the private bridge endpoints used by the local ACP stdio adapter:
 *
 * - POST /mcp-ai/v1/acp             unary JSON-RPC
 * - POST /mcp-ai/v1/acp/prompt      SSE prompt turn (update/permission/done/error)
 * - POST /mcp-ai/v1/acp/permission  resolve a pending permission request
 * - POST /mcp-ai/v1/acp/tool-result reserved (404)
 * - GET  /mcp-ai/v1/acp/sse         deprecated (410 Gone)
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP Transport for ACP.
 */
class WP_MCP_AI_ACP_Transport_HTTP extends WP_MCP_AI_REST_Controller_Base {

	/**
	 * ACP JSON-RPC Dispatcher.
	 *
	 * @var WP_MCP_AI_ACP_JSONRPC_Dispatcher
	 */
	protected $dispatcher;

	/**
	 * Optional frame writer used by tests instead of real SSE output.
	 *
	 * @var callable|null
	 */
	protected $frame_writer = null;

	/**
	 * Lazily constructed SSE handler.
	 *
	 * @var WP_MCP_AI_SSE_Handler|null
	 */
	protected $sse_handler = null;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_ACP_JSONRPC_Dispatcher  $dispatcher    Dispatcher instance.
	 * @param WP_MCP_AI_REST_Authenticator|null $authenticator Optional authenticator (tests/DI).
	 */
	public function __construct( WP_MCP_AI_ACP_JSONRPC_Dispatcher $dispatcher, $authenticator = null ) {
		parent::__construct( $authenticator );

		$this->dispatcher = $dispatcher;
		$this->namespace  = 'mcp-ai/v1';
		$this->rest_base  = 'acp';

		if ( null === $this->authenticator ) {
			$this->authenticator = new WP_MCP_AI_REST_Authenticator();
		}
	}

	/**
	 * Inject a frame writer for tests (receives `(string $event, array $data)`).
	 *
	 * @param callable|null $writer Frame writer, or null for real SSE output.
	 */
	public function set_frame_writer( $writer ) {
		$this->frame_writer = is_callable( $writer ) ? $writer : null;
	}

	/**
	 * Register the routes for the objects of the controller.
	 */
	public function register_routes() {
		// POST /mcp-ai/v1/acp (unary JSON-RPC methods).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_request' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// POST /mcp-ai/v1/acp/prompt (SSE prompt turn).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/prompt',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_prompt_stream' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// POST /mcp-ai/v1/acp/permission (resolve pending permission request).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/permission',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_permission' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// POST /mcp-ai/v1/acp/tool-result (reserved, not implemented in v1).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/tool-result',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_tool_result_reserved' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// GET /mcp-ai/v1/acp/sse (deprecated; answers 410 Gone).
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/sse',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'handle_sse_deprecated' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);
	}

	/**
	 * Whether the ACP feature is enabled in plugin settings.
	 *
	 * @return bool
	 */
	protected function is_feature_enabled() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_acp_server'] );
	}

	/**
	 * Authenticate a request for the ACP server.
	 *
	 * Accepts assistant credentials, mesh/Auth0/OAuth bearer tokens, WordPress
	 * cookie + nonce auth, and application passwords. Guest tokens are rejected.
	 * Cookie-authenticated users also need the required capability (default
	 * `edit_posts`, filterable via `wp_mcp_ai_acp_required_capability`).
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return array|WP_Error Auth context or error.
	 */
	protected function authenticate_request( $request ) {
		if ( ! $this->authenticator ) {
			$this->authenticator = new WP_MCP_AI_REST_Authenticator();
		}

		$context = $this->authenticator->authenticate( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		if ( ! empty( $context['is_guest'] ) ) {
			return new WP_Error(
				'rest_not_authenticated',
				__( 'Guest tokens cannot use the ACP server.', 'mcp-ai-wpoos' ),
				array( 'status' => 401 )
			);
		}

		$token_authenticated = ! empty( $context['token_authenticated'] );
		$user_id             = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0;

		if ( ! $token_authenticated && 0 === $user_id ) {
			return new WP_Error(
				'rest_not_authenticated',
				__( 'Authentication is required to use the ACP server.', 'mcp-ai-wpoos' ),
				array( 'status' => 401 )
			);
		}

		if ( ! $token_authenticated ) {
			/**
			 * Filter the capability a cookie-authenticated user needs for ACP.
			 *
			 * @param string          $capability Required capability.
			 * @param WP_REST_Request $request    Current request.
			 */
			$capability = apply_filters( 'wp_mcp_ai_acp_required_capability', 'edit_posts', $request );

			if ( is_string( $capability ) && '' !== $capability && ! current_user_can( $capability ) ) {
				return new WP_Error(
					'rest_forbidden',
					__( 'You do not have permission to use the ACP server.', 'mcp-ai-wpoos' ),
					array( 'status' => 403 )
				);
			}
		}

		return $context;
	}

	/**
	 * Check permissions.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return bool|WP_Error True if the request is authorised, WP_Error otherwise.
	 */
	public function check_permissions( $request ) {
		if ( ! $this->is_feature_enabled() ) {
			return new WP_Error(
				'rest_no_route',
				__( 'The ACP server is disabled.', 'mcp-ai-wpoos' ),
				array( 'status' => 404 )
			);
		}

		$context = $this->authenticate_request( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$request->set_param( '_acp_auth_context', $context );

		return true;
	}

	/**
	 * Build an ACP connection context for the request.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return Nvoos\Core\Application\Acp\AcpConnectionContext|WP_Error
	 */
	protected function connection_context( $request ) {
		if ( ! class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpConnectionContext' ) ) {
			return new WP_Error(
				'acp_core_unavailable',
				__( 'ACP core is unavailable on this site.', 'mcp-ai-wpoos' ),
				array( 'status' => 500 )
			);
		}

		$context = $request->get_param( '_acp_auth_context' );

		if ( ! is_array( $context ) ) {
			$context = $this->authenticate_request( $request );

			if ( is_wp_error( $context ) ) {
				return $context;
			}
		}

		$principal = class_exists( 'WP_MCP_AI_ACP_Principal' )
			? WP_MCP_AI_ACP_Principal::from_auth_context( $context )
			: null;

		if ( null === $principal ) {
			return new WP_Error(
				'acp_core_unavailable',
				__( 'ACP principal is unavailable on this site.', 'mcp-ai-wpoos' ),
				array( 'status' => 500 )
			);
		}

		return new Nvoos\Core\Application\Acp\AcpConnectionContext( $principal, array(), array(), true );
	}

	/**
	 * Build a JSON-RPC error envelope.
	 *
	 * @param mixed  $id      Request id.
	 * @param int    $code    Error code.
	 * @param string $message Error message.
	 * @param array  $data    Optional data.
	 * @return array
	 */
	protected function error_envelope( $id, $code, $message, $data = array() ) {
		if ( class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpProtocolV1' ) ) {
			return Nvoos\Core\Application\Acp\AcpProtocolV1::errorEnvelope( $id, $code, $message, $data );
		}

		$error = array(
			'code'    => $code,
			'message' => $message,
		);

		if ( ! empty( $data ) ) {
			$error['data'] = $data;
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		);
	}

	/**
	 * Handle the incoming unary JSON-RPC POST request.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_request( $request ) {
		$context = $this->connection_context( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$body = $request->get_json_params();

		if ( ! is_array( $body ) || array() === $body ) {
			return new WP_REST_Response(
				$this->error_envelope( null, -32700, 'Parse error: invalid or empty JSON body' ),
				200
			);
		}

		$response = $this->dispatcher->dispatch( $body, $context );

		if ( null === $response ) {
			return new WP_REST_Response( null, 204 );
		}

		return new WP_REST_Response( $response, 200 );
	}

	/**
	 * Handle a streaming prompt turn.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_prompt_stream( $request ) {
		$context = $this->connection_context( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		if ( ! class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpContentMapper' ) || ! class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpProtocolException' ) ) {
			return new WP_REST_Response(
				$this->error_envelope( null, -32603, 'Internal error: ACP core is unavailable' ),
				200
			);
		}

		$body = $request->get_json_params();

		if ( ! is_array( $body ) ) {
			$body = array();
		}

		$session_id = isset( $body['sessionId'] ) && is_string( $body['sessionId'] ) ? $body['sessionId'] : '';
		$prompt     = isset( $body['prompt'] ) && is_array( $body['prompt'] ) ? $body['prompt'] : null;

		if ( '' === $session_id || null === $prompt ) {
			return new WP_REST_Response(
				$this->error_envelope( null, -32602, 'Invalid params: sessionId and prompt are required' ),
				200
			);
		}

		$core_manager = $this->dispatcher->session_manager()->core();

		if ( null === $core_manager ) {
			return new WP_REST_Response(
				$this->error_envelope( null, -32603, 'Internal error: ACP core is unavailable' ),
				200
			);
		}

		$principal = $context->principal;

		try {
			// Validate content blocks and session ownership before streaming.
			( new Nvoos\Core\Application\Acp\AcpContentMapper() )->fromPromptBlocks( $prompt );
			$session = $core_manager->load( $principal, $session_id );
		} catch ( Nvoos\Core\Application\Acp\AcpProtocolException $e ) {
			return new WP_REST_Response(
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core camelCase property.
				$this->error_envelope( null, $e->jsonRpcCode, $e->getMessage(), $e->data ),
				200
			);
		} catch ( \Throwable $e ) {
			return new WP_REST_Response(
				$this->error_envelope( null, -32603, 'Internal error' ),
				200
			);
		}

		$core_bridge  = $this->dispatcher->session_bridge()->core_bridge();
		$orchestrator = $this->dispatcher->session_bridge()->orchestrator();

		if ( null === $core_bridge || null === $orchestrator ) {
			return new WP_REST_Response(
				$this->error_envelope( null, -32603, 'Internal error: Chat orchestrator is unavailable' ),
				200
			);
		}

		$limited = $this->acquire_limits( $principal );
		if ( is_wp_error( $limited ) ) {
			$status = isset( $limited->get_error_data()['status'] ) ? (int) $limited->get_error_data()['status'] : 429;
			return new WP_REST_Response(
				array(
					'code'    => $limited->get_error_code(),
					'message' => $limited->get_error_message(),
				),
				$status
			);
		}

		$this->begin_stream();

		$registry         = method_exists( $orchestrator, 'toolRegistry' ) ? $orchestrator->toolRegistry() : null;
		$previous_broker  = null;
		$wired_broker     = false;

		try {
			if ( $this->should_require_approval() && null !== $registry && class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpApprovalBroker' ) && class_exists( 'WP_MCP_AI_ACP_Permission_Store' ) && class_exists( 'WP_MCP_AI_ACP_Permission_Emitter' ) ) {
				$permission_store = new WP_MCP_AI_ACP_Permission_Store();
				$transport        = $this;
				$emitter          = new WP_MCP_AI_ACP_Permission_Emitter(
					static function ( $sid, $rid, $request_data ) use ( $transport ) {
						$transport->emit_frame( 'permission', $request_data );
					}
				);
				$broker = new Nvoos\Core\Application\Acp\AcpApprovalBroker( $core_manager, $permission_store, $emitter );

				$previous_broker = method_exists( $registry, 'approvalBroker' ) ? $registry->approvalBroker() : null;
				$registry->setApprovalBroker( $broker );
				$wired_broker = true;
			}

			$cancellation = new Nvoos\Core\Domain\ValueObject\CancellationToken(
				null,
				static function () {
					return function_exists( 'connection_aborted' ) && 0 !== connection_aborted();
				}
			);

			$emit_update = function ( $update ) {
				$this->emit_frame( 'update', $update );
			};

			$result = $core_bridge->run( $session, $principal, $prompt, $emit_update, $cancellation );

			$this->emit_frame( 'done', array( 'stopReason' => $result['stopReason'] ) );
		} catch ( Nvoos\Core\Application\Acp\AcpProtocolException $e ) {
			$this->emit_frame(
				'error',
				array(
					// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core camelCase property.
					'code'    => $e->jsonRpcCode,
					'message' => $e->getMessage(),
					'data'    => $e->data,
				)
			);
		} catch ( \Throwable $e ) {
			$message = $e->getMessage();

			if ( class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpToolCallMapper' ) ) {
				$message = Nvoos\Core\Application\Acp\AcpToolCallMapper::redactString( $message );
			}

			$this->emit_frame(
				'error',
				array(
					'code'    => -32603,
					'message' => 'Internal error: ' . $message,
				)
			);
		} finally {
			if ( $wired_broker && null !== $registry ) {
				$registry->setApprovalBroker( $previous_broker );
			}

			$this->release_limits( $principal );
		}

		$this->finish_stream();

		return new WP_REST_Response( null, 200 );
	}

	/**
	 * Handle a permission resolution request.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_permission( $request ) {
		$context = $this->connection_context( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$body = $request->get_json_params();

		if ( ! is_array( $body ) ) {
			$body = array();
		}

		$session_id = isset( $body['sessionId'] ) && is_string( $body['sessionId'] ) ? $body['sessionId'] : '';
		$request_id = isset( $body['requestId'] ) && is_string( $body['requestId'] ) ? $body['requestId'] : '';
		$outcome    = isset( $body['outcome'] ) && is_array( $body['outcome'] ) ? $body['outcome'] : null;

		if ( '' === $session_id || '' === $request_id || null === $outcome ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => array(
						'code'    => -32602,
						'message' => 'Invalid params: sessionId, requestId and outcome are required',
					),
				),
				422
			);
		}

		$outcome_type = isset( $outcome['outcome'] ) && is_string( $outcome['outcome'] ) ? $outcome['outcome'] : '';

		if ( ! in_array( $outcome_type, array( 'selected', 'cancelled' ), true ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => array(
						'code'    => -32602,
						'message' => 'Invalid params: unknown permission outcome',
					),
				),
				422
			);
		}

		if ( 'selected' === $outcome_type ) {
			$option_id = isset( $outcome['optionId'] ) && is_string( $outcome['optionId'] ) ? sanitize_text_field( $outcome['optionId'] ) : '';

			if ( '' === $option_id ) {
				return new WP_REST_Response(
					array(
						'ok'    => false,
						'error' => array(
							'code'    => -32602,
							'message' => 'Invalid params: selected outcome requires optionId',
						),
					),
					422
				);
			}

			$clean_outcome = array(
				'outcome'  => 'selected',
				'optionId' => $option_id,
			);
		} else {
			$clean_outcome = array( 'outcome' => 'cancelled' );
		}

		$core_manager = $this->dispatcher->session_manager()->core();

		if ( null === $core_manager || ! class_exists( 'WP_MCP_AI_ACP_Permission_Store' ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => array(
						'code'    => -32000,
						'message' => 'ACP permission store is unavailable',
					),
				),
				500
			);
		}

		try {
			$core_manager->load( $context->principal, $session_id );
		} catch ( \Throwable $e ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => array(
						'code'    => -32002,
						'message' => 'Resource not found',
						'data'    => array( 'sessionId' => $session_id ),
					),
				),
				404
			);
		}

		$store  = new WP_MCP_AI_ACP_Permission_Store();
		$status = $store->status( $session_id, $request_id );

		if ( null === $status || 'pending' !== ( $status['state'] ?? '' ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => array(
						'code'    => -32002,
						'message' => 'Resource not found',
					),
				),
				404
			);
		}

		if ( ! $store->answer( $session_id, $request_id, $clean_outcome ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => array(
						'code'    => -32002,
						'message' => 'Resource not found',
					),
				),
				404
			);
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Deprecated GET /acp/sse handler.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function handle_sse_deprecated( $request ) {
		return new WP_REST_Response(
			array(
				'code'    => 'acp_sse_deprecated',
				'message' => sprintf(
					/* translators: %s: prompt endpoint URL. */
					__( 'The ACP SSE endpoint is deprecated. Use POST %s for streaming prompt turns.', 'mcp-ai-wpoos' ),
					rest_url( $this->namespace . '/' . $this->rest_base . '/prompt' )
				),
			),
			410
		);
	}

	/**
	 * Reserved POST /acp/tool-result handler.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function handle_tool_result_reserved( $request ) {
		return new WP_REST_Response(
			array(
				'ok'    => false,
				'error' => array(
					'code'    => -32601,
					'message' => 'Not implemented: /acp/tool-result is reserved for a future release.',
				),
			),
			404
		);
	}

	/**
	 * Whether interactive tool approval is enabled.
	 *
	 * @return bool
	 */
	protected function should_require_approval() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		if ( ! array_key_exists( 'acp_require_approval', $settings ) ) {
			return true;
		}

		return ! empty( $settings['acp_require_approval'] );
	}

	/**
	 * Enforce per-principal rate limit and concurrent stream cap.
	 *
	 * @param Nvoos\Core\Domain\Entity\AcpPrincipal $principal Principal.
	 * @return true|WP_Error True when allowed, WP_Error (with status 429) otherwise.
	 */
	protected function acquire_limits( $principal ) {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core camelCase property.
		$key    = md5( (string) $principal->id . '|' . (string) $principal->tenantId );
		$window = max( 1, (int) apply_filters( 'wp_mcp_ai_acp_rate_limit_window', 60 ) );
		$max    = max( 1, (int) apply_filters( 'wp_mcp_ai_acp_rate_limit_max', 60 ) );

		$rate_key = 'acp_rl_' . $key;
		$count    = (int) get_transient( $rate_key );

		if ( $count >= $max ) {
			return new WP_Error(
				'rate_limited',
				__( 'Too many ACP prompt requests. Please wait before sending another.', 'mcp-ai-wpoos' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $rate_key, $count + 1, $window );

		$cap_key = 'acp_streams_' . $key;
		$active  = (int) get_transient( $cap_key );
		$cap     = max( 1, (int) apply_filters( 'wp_mcp_ai_acp_max_concurrent_streams', 4 ) );

		if ( $active >= $cap ) {
			return new WP_Error(
				'acp_connection_limit',
				__( 'Too many simultaneous ACP prompt streams for this user.', 'mcp-ai-wpoos' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $cap_key, $active + 1, 600 );

		return true;
	}

	/**
	 * Release one concurrent stream slot.
	 *
	 * @param Nvoos\Core\Domain\Entity\AcpPrincipal $principal Principal.
	 */
	protected function release_limits( $principal ) {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core camelCase property.
		$key    = md5( (string) $principal->id . '|' . (string) $principal->tenantId );
		$cap_key = 'acp_streams_' . $key;
		$active  = (int) get_transient( $cap_key );

		if ( $active <= 1 ) {
			delete_transient( $cap_key );
		} else {
			set_transient( $cap_key, $active - 1, 600 );
		}
	}

	/**
	 * Get (and lazily construct) the shared SSE handler.
	 *
	 * @return WP_MCP_AI_SSE_Handler
	 */
	protected function sse_handler() {
		if ( null === $this->sse_handler ) {
			if ( ! class_exists( 'WP_MCP_AI_SSE_Handler' ) && defined( 'WP_MCP_AI_PATH' ) ) {
				require_once WP_MCP_AI_PATH . 'includes/rest/class-wp-mcp-ai-sse-handler.php';
			}

			$this->sse_handler = new WP_MCP_AI_SSE_Handler();
		}

		return $this->sse_handler;
	}

	/**
	 * Begin the SSE stream (skipped when a test frame writer is set).
	 */
	protected function begin_stream() {
		if ( null !== $this->frame_writer ) {
			return;
		}

		$this->sse_handler()->send_sse_headers();
	}

	/**
	 * Emit one SSE frame.
	 *
	 * @param string $event Event name (`update`, `permission`, `done`, `error`).
	 * @param array  $data  Event payload.
	 */
	public function emit_frame( $event, $data ) {
		if ( null !== $this->frame_writer ) {
			call_user_func( $this->frame_writer, (string) $event, $data );
			return;
		}

		$this->sse_handler()->send_sse_event( $event, $data );
	}

	/**
	 * Finish the SSE stream (exits outside PHPUnit).
	 */
	protected function finish_stream() {
		if ( null !== $this->frame_writer ) {
			return;
		}

		$this->sse_handler()->finish();
	}
}
