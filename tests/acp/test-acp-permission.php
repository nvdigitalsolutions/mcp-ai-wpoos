<?php
/**
 * Class Test_ACP_Permission
 *
 * @package WP_MCP_AI
 */

class Test_ACP_Permission extends WP_UnitTestCase {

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
	 * Permission store.
	 *
	 * @var WP_MCP_AI_ACP_Permission_Store
	 */
	protected $permission_store;

	/**
	 * Test user id.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Test session id.
	 *
	 * @var string
	 */
	protected $session_id;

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

		$this->user_id          = $this->factory->user->create( array( 'role' => 'editor' ) );
		$this->session_manager  = new WP_MCP_AI_ACP_Session_Manager();
		$this->permission_store = new WP_MCP_AI_ACP_Permission_Store();

		$bridge           = new WP_MCP_AI_ACP_Session_Bridge();
		$bridge->set_session_manager( $this->session_manager );
		$dispatcher       = new WP_MCP_AI_ACP_JSONRPC_Dispatcher( $this->session_manager, $bridge );
		$this->controller = new WP_MCP_AI_ACP_Transport_HTTP( $dispatcher );

		$principal        = WP_MCP_AI_ACP_Principal::from_auth_context( $this->auth_context() );
		$session          = $this->session_manager->core()->create( $principal, null, '/work' );
		$this->session_id = $session['session_id'];

		$this->permission_store->open(
			$this->session_id,
			'perm_test',
			array(
				'toolCall' => array( 'toolCallId' => 'call_1' ),
				'options'  => array(),
			)
		);
	}

	/**
	 * Auth context for the test user.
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
	 * Build a permission request.
	 *
	 * @param array $body Body.
	 * @param array $auth Auth context override.
	 * @return WP_REST_Request
	 */
	protected function request( $body, $auth = null ) {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/acp/permission' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		$request->set_param( '_acp_auth_context', null === $auth ? $this->auth_context() : $auth );

		return $request;
	}

	/**
	 * Valid answers resolve the request.
	 */
	public function test_valid_answer_resolves_request() {
		$response = $this->controller->handle_permission(
			$this->request(
				array(
					'sessionId' => $this->session_id,
					'requestId' => 'perm_test',
					'outcome'   => array(
						'outcome'  => 'selected',
						'optionId' => 'allow_once',
					),
				)
			)
		);

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['ok'] );

		$status = $this->permission_store->status( $this->session_id, 'perm_test' );
		$this->assertSame( 'answered', $status['state'] );
		$this->assertSame( 'allow_once', $status['outcome']['optionId'] );
	}

	/**
	 * Cancelled outcomes are accepted.
	 */
	public function test_cancelled_outcome_is_accepted() {
		$response = $this->controller->handle_permission(
			$this->request(
				array(
					'sessionId' => $this->session_id,
					'requestId' => 'perm_test',
					'outcome'   => array( 'outcome' => 'cancelled' ),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );

		$status = $this->permission_store->status( $this->session_id, 'perm_test' );
		$this->assertSame( 'cancelled', $status['outcome']['outcome'] );
	}

	/**
	 * Malformed bodies return HTTP 422.
	 */
	public function test_malformed_body_returns_422() {
		$missing = $this->controller->handle_permission( $this->request( array( 'sessionId' => $this->session_id ) ) );
		$this->assertSame( 422, $missing->get_status() );

		$bad_outcome = $this->controller->handle_permission(
			$this->request(
				array(
					'sessionId' => $this->session_id,
					'requestId' => 'perm_test',
					'outcome'   => array( 'outcome' => 'maybe' ),
				)
			)
		);
		$this->assertSame( 422, $bad_outcome->get_status() );

		$no_option = $this->controller->handle_permission(
			$this->request(
				array(
					'sessionId' => $this->session_id,
					'requestId' => 'perm_test',
					'outcome'   => array( 'outcome' => 'selected' ),
				)
			)
		);
		$this->assertSame( 422, $no_option->get_status() );
	}

	/**
	 * Unknown or already answered requests return 404.
	 */
	public function test_unknown_request_returns_404() {
		$response = $this->controller->handle_permission(
			$this->request(
				array(
					'sessionId' => $this->session_id,
					'requestId' => 'perm_missing',
					'outcome'   => array(
						'outcome'  => 'selected',
						'optionId' => 'allow_once',
					),
				)
			)
		);

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( -32002, $response->get_data()['error']['code'] );

		$this->permission_store->answer(
			$this->session_id,
			'perm_test',
			array(
				'outcome'  => 'selected',
				'optionId' => 'allow_once',
			)
		);

		$again = $this->controller->handle_permission(
			$this->request(
				array(
					'sessionId' => $this->session_id,
					'requestId' => 'perm_test',
					'outcome'   => array(
						'outcome'  => 'selected',
						'optionId' => 'reject_once',
					),
				)
			)
		);

		$this->assertSame( 404, $again->get_status() );
	}

	/**
	 * Foreign sessions cannot be resolved by another user.
	 */
	public function test_foreign_session_returns_404() {
		$other_user = $this->factory->user->create( array( 'role' => 'editor' ) );

		$response = $this->controller->handle_permission(
			$this->request(
				array(
					'sessionId' => $this->session_id,
					'requestId' => 'perm_test',
					'outcome'   => array(
						'outcome'  => 'selected',
						'optionId' => 'allow_once',
					),
				),
				$this->auth_context( $other_user )
			)
		);

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'pending', $this->permission_store->status( $this->session_id, 'perm_test' )['state'] );
	}
}
