<?php
/**
 * Class Test_ACP_Session_Bridge
 *
 * @package WP_MCP_AI
 */
class Test_ACP_Session_Bridge extends WP_UnitTestCase {

	/**
	 * Bridge instance.
	 *
	 * @var WP_MCP_AI_ACP_Session_Bridge
	 */
	protected $bridge;

	/**
	 * Session manager.
	 *
	 * @var WP_MCP_AI_ACP_Session_Manager
	 */
	protected $session_manager;

	/**
	 * Test user id.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-store.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-principal.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-manager.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-bridge.php';

		$this->user_id         = $this->factory->user->create();
		$this->session_manager = new WP_MCP_AI_ACP_Session_Manager();
		$this->bridge          = new WP_MCP_AI_ACP_Session_Bridge();
		$this->bridge->set_session_manager( $this->session_manager );

		wp_set_current_user( $this->user_id );
	}

	/**
	 * Build a fake ChatOrchestrator that drives the injected SseHandler.
	 *
	 * The real orchestrator is covered by lib/core tests; here we exercise the
	 * WordPress bridge wiring with scripted event emission.
	 *
	 * @param callable $handler Receives (SseHandler, messages, options, cancellation).
	 * @return Nvoos\Core\Application\Chat\ChatOrchestrator
	 */
	protected function fake_orchestrator( $handler ) {
		return new class( $handler ) extends Nvoos\Core\Application\Chat\ChatOrchestrator {
			/**
			 * Handler callback.
			 *
			 * @var callable
			 */
			private $handler;

			/**
			 * Current SSE handler.
			 *
			 * @var Nvoos\Core\Infrastructure\Streaming\SseHandler
			 */
			private $capture;

			/**
			 * Constructor.
			 *
			 * @param callable $handler Handler.
			 */
			public function __construct( $handler ) {
				$this->handler = $handler;
				$this->capture = new Nvoos\Core\Infrastructure\Streaming\SseHandler(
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
				return call_user_func( $this->handler, $this->capture, $messages, $options, $cancellation );
			}
		};
	}

	/**
	 * Create a session for the current user.
	 *
	 * @return string Session ID.
	 */
	protected function create_session() {
		$principal = WP_MCP_AI_ACP_Principal::from_auth_context(
			array(
				'user_id'             => $this->user_id,
				'token_authenticated' => false,
			)
		);
		$session = $this->session_manager->core()->create( $principal, null, '/work' );

		return $session['session_id'];
	}

	/**
	 * Test handling a successful prompt turn.
	 */
	public function test_handle_prompt_success() {
		$session_id = $this->create_session();

		$orchestrator = $this->fake_orchestrator(
			static function ( $sse, $messages, $options, $cancellation ) {
				$sse->sendEvent(
					'message',
					array(
						'choices' => array(
							array( 'delta' => array( 'content' => 'This is a mock LLM response.' ) ),
						),
					)
				);

				return array(
					'response'      => array(
						'choices' => array(
							array(
								'message' => array(
									'role'    => 'assistant',
									'content' => 'This is a mock LLM response.',
								),
							),
						),
					),
					'tool_results'  => array(),
					'iterations'    => 1,
					'cost'          => null,
					'cancelled'     => false,
					'cancel_reason' => '',
				);
			}
		);

		$this->bridge->set_orchestrator( $orchestrator );

		$result = $this->bridge->handle_prompt(
			array(
				'sessionId' => $session_id,
				'prompt'    => array(
					array(
						'type' => 'text',
						'text' => 'Hello, world!',
					),
				),
			)
		);

		$this->assertNotWPError( $result );
		$this->assertSame( 'end_turn', $result['stopReason'] );

		$updates = get_transient( 'acp_updates_' . $session_id );
		$this->assertNotEmpty( $updates );
		$this->assertSame( 'session/update', $updates[0]['method'] );
		$this->assertSame( 'agent_message_chunk', $updates[0]['params']['update']['sessionUpdate'] );
		$this->assertSame( 'This is a mock LLM response.', $updates[0]['params']['update']['content']['text'] );

		$history = $this->session_manager->store()->getHistory( $session_id );
		$this->assertCount( 2, $history );
		$this->assertSame( 'user', $history[0]['role'] );
		$this->assertSame( 'assistant', $history[1]['role'] );
	}

	/**
	 * A refusal status maps to stopReason refusal.
	 */
	public function test_handle_prompt_refusal() {
		$session_id = $this->create_session();

		$orchestrator = $this->fake_orchestrator(
			static function ( $sse ) {
				$sse->sendEvent(
					'status',
					array(
						'type'    => 'rejected',
						'message' => 'Request rejected by policy.',
					)
				);

				return array(
					'response'      => array(),
					'tool_results'  => array(),
					'iterations'    => 0,
					'cost'          => null,
					'cancelled'     => false,
					'cancel_reason' => '',
				);
			}
		);

		$this->bridge->set_orchestrator( $orchestrator );

		$result = $this->bridge->handle_prompt(
			array(
				'sessionId' => $session_id,
				'prompt'    => array(
					array(
						'type' => 'text',
						'text' => 'blocked',
					),
				),
			)
		);

		$this->assertNotWPError( $result );
		$this->assertSame( 'refusal', $result['stopReason'] );
	}

	/**
	 * Unknown/foreign sessions return a WP_Error with the JSON-RPC code.
	 */
	public function test_handle_prompt_unknown_session() {
		$result = $this->bridge->handle_prompt(
			array(
				'sessionId' => 'sess_missing',
				'prompt'    => array(
					array(
						'type' => 'text',
						'text' => 'hi',
					),
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertEquals( -32002, $result->get_error_code() );
	}
}
