<?php
/**
 * Class Test_ACP_Transport_Auth
 *
 * @package WP_MCP_AI
 */

class Test_ACP_Transport_Auth extends WP_UnitTestCase {

	/**
	 * Transport controller.
	 *
	 * @var WP_MCP_AI_ACP_Transport_HTTP
	 */
	protected $controller;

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
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-server.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/transport/class-wp-mcp-ai-acp-transport-http.php';

		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_acp_server'    => true,
				'acp_require_approval' => true,
			)
		);

		$manager          = new WP_MCP_AI_ACP_Session_Manager();
		$bridge           = new WP_MCP_AI_ACP_Session_Bridge();
		$dispatcher       = new WP_MCP_AI_ACP_JSONRPC_Dispatcher( $manager, $bridge );
		$this->controller = new WP_MCP_AI_ACP_Transport_HTTP( $dispatcher );
		$this->user_id    = $this->factory->user->create( array( 'role' => 'editor' ) );
	}

	/**
	 * Build a POST request to the ACP bridge.
	 *
	 * @param array $body Request body.
	 * @return WP_REST_Request
	 */
	protected function request( $body = array() ) {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/acp' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		return $request;
	}

	/**
	 * Disabled feature answers 404 for every ACP route.
	 */
	public function test_disabled_feature_returns_404() {
		update_option( 'wp_mcp_ai_settings', array( 'enable_acp_server' => false ) );

		$result = $this->controller->check_permissions( $this->request() );

		$this->assertWPError( $result );
		$this->assertSame( 'rest_no_route', $result->get_error_code() );
		$this->assertSame( 404, $result->get_error_data()['status'] );
	}

	/**
	 * Unauthenticated requests are rejected with 401.
	 */
	public function test_unauthenticated_request_returns_401() {
		wp_set_current_user( 0 );

		$result = $this->controller->check_permissions( $this->request() );

		$this->assertWPError( $result );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	/**
	 * Guest tokens cannot use the ACP bridge.
	 */
	public function test_guest_token_is_rejected() {
		wp_set_current_user( 0 );

		$request = $this->request();
		$request->set_header( 'X-WP-MCP-AI-Guest', 'guest-token-value' );

		$result = $this->controller->check_permissions( $request );

		$this->assertWPError( $result );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	/**
	 * Cookie + nonce users need the configured capability.
	 */
	public function test_cookie_user_capability_is_enforced() {
		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		$request = $this->request();
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$denied = $this->controller->check_permissions( $request );
		$this->assertWPError( $denied );
		$this->assertSame( 403, $denied->get_error_data()['status'] );

		wp_set_current_user( $this->user_id );

		$request = $this->request();
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$this->assertTrue( $this->controller->check_permissions( $request ) );
	}

	/**
	 * An assistant credential bearer token is accepted.
	 */
	public function test_bearer_credential_is_accepted() {
		wp_set_current_user( 0 );

		$assistant_id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_assistant',
				'post_status' => 'publish',
				'post_title'  => 'ACP Test Assistant',
			)
		);

		$this->assertGreaterThan( 0, $assistant_id );

		$issued = WP_MCP_AI_Credentials::issue_credential( $assistant_id, $this->user_id );

		$this->assertNotWPError( $issued );

		$request = $this->request();
		$request->set_header( 'Authorization', 'Bearer ' . $issued['token'] );

		$this->assertTrue( $this->controller->check_permissions( $request ) );

		$details = $request->get_param( '_acp_auth_context' );
		$this->assertTrue( ! empty( $details['token_authenticated'] ) );
		$this->assertSame( $assistant_id, $details['assistant_id'] );
	}

	/**
	 * Deprecated SSE endpoint answers 410 Gone.
	 */
	public function test_deprecated_sse_route_returns_410() {
		$response = $this->controller->handle_sse_deprecated( new WP_REST_Request( 'GET', '/mcp-ai/v1/acp/sse' ) );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 410, $response->get_status() );
	}

	/**
	 * Reserved tool-result endpoint answers 404.
	 */
	public function test_reserved_tool_result_route_returns_404() {
		$response = $this->controller->handle_tool_result_reserved( $this->request() );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 404, $response->get_status() );
	}
}
