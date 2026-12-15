<?php
/**
 * Class Test_ACP_Prompt_Stream
 *
 * @package WP_MCP_AI
 */
class Test_ACP_Prompt_Stream extends WP_UnitTestCase {

	/**
	 * Transport controller.
	 *
	 * @var WP_MCP_AI_ACP_Transport_HTTP
	 */
	protected $controller;

	/**
	 * Session manager.
	 *
	 * @var WP_MCP_AI_ACP_Session_Manager
	 */
	protected $session_manager;

	/**
	 * Session bridge.
	 *
	 * @var WP_MCP_AI_ACP_Session_Bridge
	 */
	protected $session_bridge;

	/**
	 * Dispatcher.
	 *
	 * @var WP_MCP_AI_ACP_JSONRPC_Dispatcher
	 */
	protected $dispatcher;

	/**
	 * Test user id.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Captured frames.
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	protected $frames = array();

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-store.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-permission-store.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-principal.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-manager.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-bridge.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-jsonrpc-dispatcher.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-server.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/transport/class-wp-mcp-ai-acp-transport-http.php';

		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_acp_server'    => true,
				'acp_require_approval' => true,
			)
		);

		$this->user_id         = $this->factory->user->create( array( 'role' => 'editor' ) );
		$this->session_manager = new WP_MCP_AI_ACP_Session_Manager();
		$this->session_bridge  = new WP_MCP_AI_ACP_Session_Bridge();
		$this->session_bridge->set_session_manager( $this->session_manager );
		$this->dispatcher = new WP_MCP_AI_ACP_JSONRPC_Dispatcher( $this->session_manager, $this->session_bridge );
		$this->controller = new WP_MCP_AI_ACP_Transport_HTTP( $this->dispatcher );

		$this->frames = array();
		$frames       = &$this->frames;
		$this->controller->set_frame_writer(
			static function ( $event, $data ) use ( &$frames ) {
				$frames[] = array( $event, $data );
			}
		);

		wp_set_current_user( $this->user_id );
	}

	/**
	 * Auth context array for the test user.
	 *
	 * @param int $user_id Optional user override.
	 * @return array
	 */
	protected function auth_context( $user_id = null ) {
		return array(
			'user_id'             => null === $user_id ? $this->user_id : $user_id,
			'authenticated'       => true,
			'token_authenticated' => false,
			'token_type'          => 'cookie',
			'assistant_id'        => 0,
			'token_context'       => array(),
		);
	}

	/**
	 * Create a session owned by the test user.
	 *
	 * @return string
	 */
	protected function create_session() {
		$principal = WP_MCP_AI_ACP_Principal::from_auth_context( $this->auth_context() );
		$session   = $this->session_manager->core()->create( $principal, null, '/work' );

		return $session['session_id'];
	}

	/**
	 * Build a fake ChatOrchestrator wired to a real ToolRegistry.
	 *
	 * @param callable          $handler  Scripted handler receiving (SseHandler, ToolRegistry).
	 * @param ToolRegistry|null $registry Registry (defaults to a fresh one).
	 * @return Nvoos\Core\Application\Chat\ChatOrchestrator
	 */
	protected function fake_orchestrator( $handler, $registry = null ) {
		if ( null === $registry ) {
			$registry = new Nvoos\Core\Application\Tool\ToolRegistry(
				new Nvoos\WordPress\Adapter\EventDispatcher(),
				new Nvoos\WordPress\Adapter\ErrorFactory()
			);
		}

		return new class( $handler, $registry ) extends Nvoos\Core\Application\Chat\ChatOrchestrator {
			/**
			 * Handler callback.
			 *
			 * @var callable
			 */
			private $handler;

			/**
			 * Current handler.
			 *
			 * @var Nvoos\Core\Infrastructure\Streaming\SseHandler
			 */
			private $capture;

			/**
			 * Tool registry.
			 *
			 * @var Nvoos\Core\Application\Tool\ToolRegistry
			 */
			private $registry;

			/**
			 * Constructor.
			 *
			 * @param callable     $handler  Handler.
			 * @param ToolRegistry $registry Registry.
			 */
			public function __construct( $handler, $registry ) {
				$this->handler  = $handler;
				$this->registry = $registry;
				$this->capture  = new Nvoos\Core\Infrastructure\Streaming\SseHandler(
					new class() implements Nvoos\Core\Infrastructure\Streaming\PlatformFlushInterface {
						/**
						 * No-op flush.
						 */
						public function flushPlatformBuffers(): void {
						}
					}
				);
			}

			/**
			 * Current handler.
			 *
			 * @return Nvoos\Core\Infrastructure\Streaming\SseHandler
			 */
			public function sseHandler(): Nvoos\Core\Infrastructure\Streaming\SseHandler {
				return $this->capture;
			}

			/**
			 * Replace the handler for one turn.
			 *
			 * @param Nvoos\Core\Infrastructure\Streaming\SseHandler $sse Handler.
			 */
			public function setSseHandler( Nvoos\Core\Infrastructure\Streaming\SseHandler $sse ): void {
				$this->capture = $sse;
			}

			/**
			 * Registry accessor used by the transport approval wiring.
			 *
			 * @return Nvoos\Core\Application\Tool\ToolRegistry
			 */
			public function toolRegistry(): Nvoos\Core\Application\Tool\ToolRegistry {
				return $this->registry;
			}

			/**
			 * Scripted streaming turn.
			 *
			 * @param array                                                $messages        Messages.
			 * @param array                                                $assistant_config Assistant config.
			 * @param int                                                  $user_id          User id.
			 * @param int                                                  $assistant_id     Assistant id.
			 * @param array                                                $options         Options.
			 * @param Nvoos\Core\Domain\ValueObject\CancellationToken|null $cancellation Cancellation token.
			 * @return array
			 */
			public function handleChatStreaming(
				array $messages,
				array $assistant_config,
				int $user_id = 0,
				int $assistant_id = 0,
				array $options = array(),
				?Nvoos\Core\Domain\ValueObject\CancellationToken $cancellation = null
			): array {
				return call_user_func( $this->handler, $this->capture, $this->registry );
			}
		};
	}

	/**
	 * Build a prompt stream request.
	 *
	 * @param string $session_id Session ID.
	 * @param array  $prompt     Prompt blocks.
	 * @param array  $auth       Auth context override.
	 * @return WP_REST_Request
	 */
	protected function prompt_request( $session_id, $prompt = null, $auth = null ) {
		if ( null === $prompt ) {
			$prompt = array(
				array(
					'type' => 'text',
					'text' => 'Hello',
				),
			);
		}

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/acp/prompt' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'sessionId' => $session_id,
					'prompt'    => $prompt,
				)
			)
		);
		$request->set_param( '_acp_auth_context', null === $auth ? $this->auth_context() : $auth );

		return $request;
	}

	/**
	 * Prompt turns stream agent_message_chunk updates and a done stopReason.
	 */
	public function test_prompt_stream_emits_updates_and_done() {
		$session_id = $this->create_session();

		$orchestrator = $this->fake_orchestrator(
			static function ( $sse ) {
				$sse->sendEvent(
					'message',
					array(
						'choices' => array(
							array( 'delta' => array( 'content' => 'Hello from stream' ) ),
						),
					)
				);

				return array(
					'response'      => array(
						'choices' => array(
							array(
								'message' => array(
									'role'    => 'assistant',
									'content' => 'Hello from stream',
								),
							),
						),
					),
					'cancelled'     => false,
					'cancel_reason' => '',
				);
			}
		);

		$this->session_bridge->set_orchestrator( $orchestrator );

		$response = $this->controller->handle_prompt_stream( $this->prompt_request( $session_id ) );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$events = array_column( $this->frames, 0 );
		$this->assertContains( 'update', $events );
		$this->assertSame( 'done', end( $events ) );

		$first_update = null;

		foreach ( $this->frames as $frame ) {
			if ( 'update' === $frame[0] ) {
				$first_update = $frame[1];
				break;
			}
		}

		$this->assertSame( 'agent_message_chunk', $first_update['sessionUpdate'] );
		$this->assertSame( 'Hello from stream', $first_update['content']['text'] );

		$last = end( $this->frames );
		$this->assertSame( 'done', $last[0] );
		$this->assertSame( 'end_turn', $last[1]['stopReason'] );
	}

	/**
	 * Missing or foreign sessions answer a JSON-RPC error envelope (HTTP 200).
	 */
	public function test_prompt_stream_unknown_session_returns_protocol_error() {
		$response = $this->controller->handle_prompt_stream( $this->prompt_request( 'sess_missing' ) );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( -32002, $data['error']['code'] );
		$this->assertSame( 'Resource not found', $data['error']['message'] );
	}

	/**
	 * Invalid prompt blocks are rejected before streaming starts.
	 */
	public function test_prompt_stream_rejects_unsupported_blocks() {
		$session_id = $this->create_session();

		$response = $this->controller->handle_prompt_stream(
			$this->prompt_request( $session_id, array( array( 'type' => 'image' ) ) )
		);

		$data = $response->get_data();
		$this->assertSame( -32602, $data['error']['code'] );
		$this->assertSame( array(), $this->frames );
	}

	/**
	 * Cancellation maps to the cancelled stop reason.
	 */
	public function test_prompt_stream_cancellation_stop_reason() {
		$session_id = $this->create_session();

		$orchestrator = $this->fake_orchestrator(
			static function ( $sse ) {
				$sse->sendEvent(
					'status',
					array(
						'type'    => 'cancelled',
						'message' => 'Cancelled before the turn completed.',
					)
				);

				return array(
					'response'      => array(),
					'cancelled'     => true,
					'cancel_reason' => 'cancelled',
				);
			}
		);

		$this->session_bridge->set_orchestrator( $orchestrator );

		$this->controller->handle_prompt_stream( $this->prompt_request( $session_id ) );

		$last = end( $this->frames );
		$this->assertSame( 'done', $last[0] );
		$this->assertSame( 'cancelled', $last[1]['stopReason'] );
	}

	/**
	 * Permission requests are emitted on the stream and resolved through the
	 * permission endpoint, unblocking the approval broker.
	 */
	public function test_prompt_stream_permission_round_trip() {
		$session_id = $this->create_session();

		$registry = new Nvoos\Core\Application\Tool\ToolRegistry(
			new Nvoos\WordPress\Adapter\EventDispatcher(),
			new Nvoos\WordPress\Adapter\ErrorFactory()
		);

		$orchestrator = $this->fake_orchestrator(
			static function ( $sse, $registry ) use ( $session_id ) {
				$broker = $registry->approvalBroker();

				$decision = $broker->requestApproval(
					'send_email',
					array(
						'to'      => 'a@example.com',
						'api_key' => 'sk-1234567890abcdef',
					),
					array( 'acp_session_id' => $session_id )
				);

				$answer = 'allow' === $decision['decision'] ? 'Allowed by user' : 'Denied by user';

				$sse->sendEvent(
					'message',
					array(
						'choices' => array(
							array( 'delta' => array( 'content' => $answer ) ),
						),
					)
				);

				return array(
					'response'      => array(
						'choices' => array(
							array(
								'message' => array(
									'role'    => 'assistant',
									'content' => $answer,
								),
							),
						),
					),
					'cancelled'     => false,
					'cancel_reason' => '',
				);
			},
			$registry
		);

		$this->session_bridge->set_orchestrator( $orchestrator );

		// Answer the permission request as soon as the permission frame arrives.
		$controller = $this->controller;
		$auth       = $this->auth_context();
		$answered   = false;

		$this->controller->set_frame_writer(
			function ( $event, $data ) use ( &$answered, $controller, $session_id, $auth ) {
				$this->frames[] = array( $event, $data );

				if ( 'permission' === $event && ! $answered ) {
					$answered = true;

					$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/acp/permission' );
					$request->set_header( 'Content-Type', 'application/json' );
					$request->set_body(
						wp_json_encode(
							array(
								'sessionId' => $session_id,
								'requestId' => $data['requestId'],
								'outcome'   => array(
									'outcome'  => 'selected',
									'optionId' => 'allow_once',
								),
							)
						)
					);
					$request->set_param( '_acp_auth_context', $auth );

					$response = $controller->handle_permission( $request );
					$this->assertSame( 200, $response->get_status() );
				}
			}
		);

		$response = $this->controller->handle_prompt_stream( $this->prompt_request( $session_id ) );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertTrue( $answered );

		$events        = array_column( $this->frames, 0 );
		$permission_at = array_search( 'permission', $events, true );
		$this->assertNotFalse( $permission_at );

		$permission = $this->frames[ $permission_at ][1];
		$this->assertArrayHasKey( 'requestId', $permission );
		$this->assertSame( 'pending', $permission['toolCall']['status'] );
		$this->assertSame( '[redacted]', $permission['toolCall']['rawInput']['api_key'] );
		$this->assertSame(
			array( 'allow_once', 'allow_always', 'reject_once', 'reject_always' ),
			array_column( $permission['options'], 'optionId' )
		);

		$texts = array();

		foreach ( $this->frames as $frame ) {
			if ( 'update' === $frame[0] && isset( $frame[1]['content']['text'] ) ) {
				$texts[] = $frame[1]['content']['text'];
			}
		}

		$this->assertContains( 'Allowed by user', $texts );

		$last = end( $this->frames );
		$this->assertSame( 'done', $last[0] );
		$this->assertSame( 'end_turn', $last[1]['stopReason'] );
	}
}
