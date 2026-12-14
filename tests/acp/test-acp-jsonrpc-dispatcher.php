<?php
/**
 * Class Test_ACP_JSONRPC_Dispatcher
 *
 * @package WP_MCP_AI
 */
class Test_ACP_JSONRPC_Dispatcher extends WP_UnitTestCase {

	/**
	 * Dispatcher instance.
	 *
	 * @var WP_MCP_AI_ACP_JSONRPC_Dispatcher
	 */
	protected $dispatcher;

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
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-permission-store.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-principal.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-manager.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-bridge.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-jsonrpc-dispatcher.php';

		$this->user_id = $this->factory->user->create();
		wp_set_current_user( $this->user_id );

		$this->session_manager = new WP_MCP_AI_ACP_Session_Manager();
		$this->session_bridge  = new WP_MCP_AI_ACP_Session_Bridge();
		$this->dispatcher      = new WP_MCP_AI_ACP_JSONRPC_Dispatcher( $this->session_manager, $this->session_bridge );
	}

	/**
	 * Build an ACP connection context for the current user.
	 *
	 * @param bool $initialized Whether initialize has been called.
	 * @param int  $user_id     Optional user override.
	 * @return Nvoos\Core\Application\Acp\AcpConnectionContext
	 */
	protected function context( $initialized = true, $user_id = null ) {
		$user_id   = null === $user_id ? $this->user_id : $user_id;
		$principal = WP_MCP_AI_ACP_Principal::from_auth_context(
			array(
				'user_id'             => $user_id,
				'token_authenticated' => false,
			)
		);

		return new Nvoos\Core\Application\Acp\AcpConnectionContext( $principal, array(), array(), $initialized );
	}

	/**
	 * Build a JSON-RPC request.
	 *
	 * @param string $method Method name.
	 * @param array  $params Params.
	 * @param mixed  $id     Request id (null = notification).
	 * @return array
	 */
	protected function request( $method, $params = array(), $id = 1 ) {
		$request = array(
			'jsonrpc' => '2.0',
			'method'  => $method,
			'params'  => $params,
		);

		if ( null !== $id ) {
			$request['id'] = $id;
		}

		return $request;
	}

	/**
	 * Test JSON-RPC validation.
	 */
	public function test_invalid_jsonrpc_version() {
		$response = $this->dispatcher->dispatch(
			array(
				'jsonrpc' => '1.0',
				'id'      => 1,
				'method'  => 'initialize',
			)
		);

		$this->assertArrayHasKey( 'error', $response );
		$this->assertEquals( -32600, $response['error']['code'] );
	}

	/**
	 * Initialize advertises object authMethods and truthful capabilities.
	 */
	public function test_initialize_negotiation() {
		$response = $this->dispatcher->dispatch(
			$this->request( 'initialize', array( 'protocolVersion' => 1 ) ),
			$this->context()
		);

		$this->assertEquals( 1, $response['id'] );
		$this->assertSame( 1, $response['result']['protocolVersion'] );
		$this->assertTrue( $response['result']['agentCapabilities']['loadSession'] );
		$this->assertSame( array( 'embeddedContext' => true ), $response['result']['agentCapabilities']['promptCapabilities'] );

		$methods = $response['result']['authMethods'];
		$this->assertIsArray( $methods );
		$this->assertSame( 'nvoos-connect', $methods[0]['id'] );
		$this->assertSame( 'agent', $methods[0]['type'] );
		$this->assertCount( 1, $methods );

		$terminal = $this->dispatcher->dispatch(
			$this->request( 'initialize', array( 'clientCapabilities' => array( 'auth' => array( 'terminal' => true ) ) ) ),
			$this->context()
		);
		$this->assertCount( 2, $terminal['result']['authMethods'] );
		$this->assertSame( 'nvoos-setup', $terminal['result']['authMethods'][1]['id'] );
		$this->assertSame( 'terminal', $terminal['result']['authMethods'][1]['type'] );
	}

	/**
	 * Pre-initialize traffic is rejected with -32600.
	 */
	public function test_pre_initialize_is_rejected() {
		$response = $this->dispatcher->dispatch(
			$this->request( 'session/new', array( 'cwd' => '/work' ) ),
			$this->context( false )
		);

		$this->assertEquals( -32600, $response['error']['code'] );
	}

	/**
	 * Test session creation delegation and cwd validation.
	 */
	public function test_session_new_requires_absolute_cwd() {
		$invalid = $this->dispatcher->dispatch( $this->request( 'session/new', array() ), $this->context() );
		$this->assertEquals( -32602, $invalid['error']['code'] );

		$response = $this->dispatcher->dispatch(
			$this->request( 'session/new', array( 'cwd' => '/work' ) ),
			$this->context()
		);

		$this->assertEquals( 1, $response['id'] );
		$this->assertStringStartsWith( 'sess_', $response['result']['sessionId'] );
	}

	/**
	 * Client MCP servers are rejected until supported.
	 */
	public function test_session_new_rejects_client_mcp_servers() {
		$response = $this->dispatcher->dispatch(
			$this->request(
				'session/new',
				array(
					'cwd'        => '/work',
					'mcpServers' => array( array( 'name' => 'local' ) ),
				)
			),
			$this->context()
		);

		$this->assertEquals( -32602, $response['error']['code'] );
	}

	/**
	 * Session load, list, delete and resume flow through the core manager.
	 */
	public function test_session_lifecycle() {
		$created = $this->dispatcher->dispatch(
			$this->request(
				'session/new',
				array(
					'cwd' => '/work',
					'_meta' => array( 'nvoos' => array( 'title' => 'Demo' ) ),
				)
			),
			$this->context()
		);
		$session_id = $created['result']['sessionId'];

		$this->session_manager->store()->appendMessage(
			$session_id,
			array(
				'id'      => 'msg_1',
				'role'    => 'user',
				'content' => 'Hello',
			)
		);

		$list = $this->dispatcher->dispatch( $this->request( 'session/list' ), $this->context() );
		$this->assertCount( 1, $list['result']['sessions'] );
		$this->assertSame( $session_id, $list['result']['sessions'][0]['sessionId'] );

		$load = $this->dispatcher->dispatch( $this->request( 'session/load', array( 'sessionId' => $session_id ) ), $this->context() );
		$this->assertSame( $session_id, $load['result']['sessionId'] );
		$this->assertCount( 1, $load['result']['_meta']['nvoos']['replay'] );

		$resume = $this->dispatcher->dispatch( $this->request( 'session/resume', array( 'sessionId' => $session_id ) ), $this->context() );
		$this->assertSame( $session_id, $resume['result']['sessionId'] );

		$delete = $this->dispatcher->dispatch( $this->request( 'session/delete', array( 'sessionId' => $session_id ) ), $this->context() );
		$this->assertInstanceOf( stdClass::class, $delete['result'] );
	}

	/**
	 * Foreign sessions answer -32002 Resource not found.
	 */
	public function test_foreign_session_answers_not_found() {
		$created    = $this->dispatcher->dispatch( $this->request( 'session/new', array( 'cwd' => '/work' ) ), $this->context() );
		$session_id = $created['result']['sessionId'];
		$other_user = $this->factory->user->create();

		$response = $this->dispatcher->dispatch(
			$this->request( 'session/load', array( 'sessionId' => $session_id ) ),
			$this->context( true, $other_user )
		);

		$this->assertEquals( -32002, $response['error']['code'] );
		$this->assertSame( 'Resource not found', $response['error']['message'] );
		$this->assertSame( $session_id, $response['error']['data']['sessionId'] );
	}

	/**
	 * Cancellation is a notification (no response) and sets the flag.
	 */
	public function test_session_cancel_notification() {
		$created    = $this->dispatcher->dispatch( $this->request( 'session/new', array( 'cwd' => '/work' ) ), $this->context() );
		$session_id = $created['result']['sessionId'];

		$response = $this->dispatcher->dispatch(
			$this->request( 'session/cancel', array( 'sessionId' => $session_id ), null ),
			$this->context()
		);

		$this->assertNull( $response );
		$this->assertTrue( $this->session_manager->is_cancelled( $session_id ) );
	}

	/**
	 * Authenticate/logout routes behave per contract.
	 */
	public function test_authenticate_and_logout() {
		$ok = $this->dispatcher->dispatch( $this->request( 'authenticate', array( 'methodId' => 'nvoos-connect' ) ), $this->context() );
		$this->assertInstanceOf( stdClass::class, $ok['result'] );

		$bad = $this->dispatcher->dispatch( $this->request( 'authenticate', array( 'methodId' => 'nvoos-setup' ) ), $this->context() );
		$this->assertEquals( -32602, $bad['error']['code'] );

		$logout = $this->dispatcher->dispatch( $this->request( 'logout' ), $this->context() );
		$this->assertInstanceOf( stdClass::class, $logout['result'] );
	}

	/**
	 * Unknown methods and prompt-on-unary are rejected.
	 */
	public function test_unknown_method_returns_method_not_found() {
		$unknown = $this->dispatcher->dispatch( $this->request( 'nope' ), $this->context() );
		$this->assertEquals( -32601, $unknown['error']['code'] );

		$prompt = $this->dispatcher->dispatch( $this->request( 'session/prompt', array( 'sessionId' => 's' ) ), $this->context() );
		$this->assertEquals( -32601, $prompt['error']['code'] );
	}
}
