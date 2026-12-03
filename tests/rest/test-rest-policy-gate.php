<?php
/**
 * Tests for `WP_MCP_AI_REST_Policy_Gate` (P1-5).
 *
 * The gate is the route-level half of the policy plane. These tests pin the
 * three outcomes the pilot promises — 401, 403, 428 — plus the two safety
 * valves: first-party nonces keep the capability path, and reads are not
 * swept in by default.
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
 * REST policy gate tests.
 */
class Test_REST_Policy_Gate extends WP_UnitTestCase {

	/**
	 * Test fixture.
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( WP_MCP_AI_REST_Policy_Gate::OPTION_ENABLED );
		delete_option( WP_MCP_AI_REST_Policy_Gate::OPTION_DOCUMENT );
		delete_option( WP_MCP_AI_REST_Policy_Gate::OPTION_FAIL_MODE );

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		$GLOBALS['wp_rest_server'] = null;
		rest_get_server();
	}

	/**
	 * Test fixture.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_REST_Policy_Gate::OPTION_ENABLED );
		delete_option( WP_MCP_AI_REST_Policy_Gate::OPTION_DOCUMENT );
		delete_option( WP_MCP_AI_REST_Policy_Gate::OPTION_FAIL_MODE );

		wp_set_current_user( 0 );

		parent::tearDown();
	}

	/**
	 * Register the fixture routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'mcp-ai/v1',
			'/policy-test',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
			)
		);

		register_rest_route(
			'mcp-ai/v1',
			'/policy-test-read',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
			)
		);

		register_rest_route(
			'mcp-ai/v1',
			'/policy-test/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
			)
		);
	}

	/**
	 * Enable the gate with the pilot profile.
	 *
	 * @return void
	 */
	private function enable_policy() {
		update_option( WP_MCP_AI_REST_Policy_Gate::OPTION_ENABLED, true );
		update_option(
			WP_MCP_AI_REST_Policy_Gate::OPTION_DOCUMENT,
			wp_json_encode(
				array(
					'version' => 1,
					'profile' => 'phpunit',
					'default' => 'deny',
					'rules'   => array(
						array(
							'id'       => 'allow-admin',
							'priority' => 10,
							'effect'   => 'allow',
							'when'     => array(
								'subject.capabilities' => array( 'contains' => 'manage_options' ),
							),
						),
						array(
							'id'       => 'approve-editor',
							'priority' => 20,
							'effect'   => 'require_approval',
							'when'     => array(
								'subject.roles' => array( 'contains' => 'editor' ),
							),
							'reason'   => 'Editor writes require approval.',
						),
					),
				)
			)
		);
	}

	/**
	 * Dispatch a request against the fixture server.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Route.
	 * @param int    $user   User id.
	 * @param bool   $nonce  Whether to attach a first-party nonce.
	 * @return WP_REST_Response|WP_Error
	 */
	private function dispatch( $method, $path, $user = 0, $nonce = false ) {
		wp_set_current_user( $user );

		$request = new WP_REST_Request( $method, $path );

		if ( $nonce ) {
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		}

		return rest_do_request( $request );
	}

	/**
	 * The gate is off by default.
	 */
	public function test_disabled_gate_allows_the_request() {
		$response = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test' );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * An unauthenticated protected write gets a 401 and a Bearer challenge.
	 */
	public function test_unauthenticated_write_gets_401_with_challenge() {
		$this->enable_policy();

		$response = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test' );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'wp_mcp_ai_policy_unauthenticated', $response->get_data()['code'] );
		$this->assertSame( 'Bearer realm="mcp-ai"', $response->get_headers()['WWW-Authenticate'] );
	}

	/**
	 * An authenticated subject with no matching allow is denied.
	 */
	public function test_subscriber_write_gets_403() {
		$this->enable_policy();

		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$response = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test', $user );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'wp_mcp_ai_policy_denied', $response->get_data()['code'] );
	}

	/**
	 * The allow rule admits an administrator.
	 */
	public function test_admin_write_is_allowed() {
		$this->enable_policy();

		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$response = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test', $user );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * The approval rule produces 428, not 200 and not 403.
	 */
	public function test_editor_write_requires_approval() {
		$this->enable_policy();

		$user = self::factory()->user->create( array( 'role' => 'editor' ) );

		$response = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test', $user );

		$this->assertSame( 428, $response->get_status() );
		$this->assertSame( 'wp_mcp_ai_policy_approval_required', $response->get_data()['code'] );
	}

	/**
	 * Reads are not swept in by default.
	 */
	public function test_read_is_not_protected() {
		$this->enable_policy();

		$response = $this->dispatch( 'GET', '/mcp-ai/v1/policy-test-read' );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * A valid first-party nonce keeps the capability path.
	 */
	public function test_first_party_nonce_bypasses_the_gate() {
		$this->enable_policy();

		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$response = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test', $user, true );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * A missing profile fails closed with a specific code.
	 */
	public function test_missing_profile_fails_closed() {
		update_option( WP_MCP_AI_REST_Policy_Gate::OPTION_ENABLED, true );

		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$response = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test', $user );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'wp_mcp_ai_policy_not_configured', $response->get_data()['code'] );
	}

	/**
	 * A denial is identical for two object ids: the gate never reaches the
	 * handler, so existence cannot leak through the response.
	 */
	public function test_denial_does_not_leak_object_existence() {
		$this->enable_policy();

		$user = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$first  = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test/1', $user );
		$second = $this->dispatch( 'POST', '/mcp-ai/v1/policy-test/2', $user );

		$this->assertSame( 403, $first->get_status() );
		$this->assertSame( 403, $second->get_status() );
		$this->assertSame( $first->get_data()['message'], $second->get_data()['message'] );
		$this->assertStringNotContainsString( '/1', $first->get_data()['message'] );
		$this->assertStringNotContainsString( '/2', $second->get_data()['message'] );
	}
}
