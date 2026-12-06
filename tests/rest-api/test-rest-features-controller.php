<?php
/**
 * Tests the GET /mcp-ai/v1/features REST surface — the availability map the
 * Complete Console fetches at boot to gate its navigation (Proposal 084
 * Phase 0).
 *
 * Covers: logged-in access for any role, 401 for anonymous requests, and
 * the envelope shape.
 *
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */
class WP_MCP_AI_REST_Features_Controller_Test extends WP_UnitTestCase {

	/**
	 * Anonymous requests are refused.
	 */
	public function test_anonymous_is_forbidden() {
		wp_set_current_user( 0 );

		$result = ( new WP_MCP_AI_REST_Features_Controller() )->permissions_check();

		$this->assertWPError( $result );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	/**
	 * Any logged-in role (subscriber included) may read the map — presence
	 * is not secret; each surface enforces its own capability separately.
	 */
	public function test_logged_in_subscriber_can_read() {
		$user_id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$this->assertTrue( ( new WP_MCP_AI_REST_Features_Controller() )->permissions_check() );
	}

	/**
	 * A headless boot fetch authenticates with an assistant credential, not a
	 * cookie. The route must resolve it the same way `/chat` and `/assistants`
	 * do (V4 defect: the boot fetch 401'd while chat succeeded on one token).
	 */
	public function test_assistant_credential_bearer_is_accepted() {
		$admin_id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$assistant_id = $this->factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Credentials::ASSISTANT_POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Features Credential Assistant',
			)
		);

		$issued = WP_MCP_AI_Credentials::issue_credential( $assistant_id, $admin_id );
		$this->assertIsArray( $issued );
		$this->assertArrayHasKey( 'token', $issued );

		// No cookie session — exactly how the bridge/console boots.
		wp_set_current_user( 0 );

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/features' );
		$request->set_header( 'Authorization', 'Bearer ' . $issued['token'] );

		$this->assertTrue(
			( new WP_MCP_AI_REST_Features_Controller() )->permissions_check( $request )
		);
		$this->assertSame( $admin_id, get_current_user_id(), 'The credential must establish its issuing user.' );
	}

	/**
	 * A malformed or revoked credential must not authenticate the route.
	 */
	public function test_invalid_assistant_credential_is_refused() {
		wp_set_current_user( 0 );

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/features' );
		$request->set_header( 'Authorization', 'Bearer cred_bogus.deadbeefdeadbeef' );

		$result = ( new WP_MCP_AI_REST_Features_Controller() )->permissions_check( $request );

		$this->assertWPError( $result );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	/**
	 * A request with no credentials at all stays forbidden, with the historical
	 * error code (clients may key on it).
	 */
	public function test_request_without_credentials_is_forbidden() {
		wp_set_current_user( 0 );

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/features' );
		$result  = ( new WP_MCP_AI_REST_Features_Controller() )->permissions_check( $request );

		$this->assertWPError( $result );
		$this->assertSame( 'rest_forbidden', $result->get_error_code() );
		$this->assertSame( 401, $result->get_error_data()['status'] );
	}

	/**
	 * The response carries the canonical envelope with the boolean map.
	 */
	public function test_get_features_envelope() {
		$user_id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$response = ( new WP_MCP_AI_REST_Features_Controller() )->get_features();
		$data     = $response->get_data();

		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'features', $data['data'] );
		$this->assertIsArray( $data['data']['features'] );
		foreach ( $data['data']['features'] as $value ) {
			$this->assertIsBool( $value );
		}
	}

	/**
	 * The map is user-invariant, so the response opts into shared caching —
	 * the Complete Console BFF micro-cache keys on this header to absorb the
	 * boot-time fetch (a change here silently disables that offload).
	 */
	public function test_get_features_is_shared_cacheable() {
		$user_id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$response = ( new WP_MCP_AI_REST_Features_Controller() )->get_features();
		$headers  = $response->get_headers();

		$this->assertSame(
			'public, max-age=60, s-maxage=60',
			$headers['Cache-Control']
		);
	}

	/**
	 * The response carries the capability manifest (v2) alongside `features`:
	 * the console builds both backends from the same fields (Proposal 090-i
	 * phase 1). `endpoint_gaps` must stay empty — a non-empty list means a key
	 * this runtime is meant to serve is missing.
	 */
	public function test_get_features_includes_the_capability_manifest() {
		$user_id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$response = ( new WP_MCP_AI_REST_Features_Controller() )->get_features();
		$data     = $response->get_data();

		$this->assertArrayHasKey( 'endpoints', $data['data'] );
		$this->assertArrayHasKey( 'endpoint_reasons', $data['data'] );
		$this->assertArrayHasKey( 'endpoint_gaps', $data['data'] );
		$this->assertSame( 2, $data['data']['endpoint_contract_version'] );
		// phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- machine-readable contract value.
		$this->assertSame( 'wordpress', $data['data']['backend'] );
		$this->assertSame( 'mcp-ai/v1', $data['data']['contract'] );
		$this->assertIsArray( $data['data']['endpoint_gaps'] );
		$this->assertSame( array(), $data['data']['endpoint_gaps'] );

		$endpoints = (array) $data['data']['endpoints'];
		$reasons   = (array) $data['data']['endpoint_reasons'];

		$this->assertNotEmpty( $endpoints );
		foreach ( $endpoints as $value ) {
			$this->assertIsBool( $value );
		}

		$endpoint_keys = array_keys( $endpoints );
		$reason_keys   = array_keys( $reasons );

		sort( $endpoint_keys );
		sort( $reason_keys );

		$this->assertSame( $endpoint_keys, $reason_keys, 'Every endpoint key needs a reason.' );
	}

	/**
	 * The toolkit enable toggles flow into the map — the console gates its
	 * command-center nav items on these, so a disabled toolkit must come
	 * back as explicit `false` (never absent).
	 */
	public function test_toolkit_feature_keys_follow_settings() {
		$user_id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		delete_option( 'wp_mcp_ai_settings' );
		$features = WP_MCP_AI_Feature_Flags::all();

		$this->assertFalse( $features['fnb'] );
		$this->assertFalse( $features['crm'] );
		$this->assertFalse( $features['project_management'] );
		$this->assertFalse( $features['calendar_booking'] );

		update_option(
			'wp_mcp_ai_settings',
			array( 'enable_fnb_toolkit' => 1 )
		);
		$features = WP_MCP_AI_Feature_Flags::all();

		$this->assertTrue( $features['fnb'] );
		$this->assertFalse( $features['crm'] );

		delete_option( 'wp_mcp_ai_settings' );
	}
}
