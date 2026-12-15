<?php
/**
 * Tests for the onboarding cloud client.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Cloud client tests.
 */
class WP_MCP_AI_Onboarding_Cloud_Client_Test extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/class-wp-mcp-ai-encryption.php';
		require_once dirname( __DIR__ ) . '/includes/security/class-wp-mcp-ai-api-key-store.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-cloud-client.php';

		add_filter(
			'wp_mcp_ai_onboarding_cloud_api_base',
			function () {
				return 'https://cloud.test';
			}
		);

		delete_option( WP_MCP_AI_Onboarding_Cloud_Client::OPTION );
		WP_MCP_AI_Api_Key_Store::delete( WP_MCP_AI_Onboarding_Cloud_Client::ACCESS_SUFFIX );
		WP_MCP_AI_Api_Key_Store::delete( WP_MCP_AI_Onboarding_Cloud_Client::REFRESH_SUFFIX );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_onboarding_cloud_api_base' );
		remove_all_filters( 'pre_http_request' );

		delete_option( WP_MCP_AI_Onboarding_Cloud_Client::OPTION );
		WP_MCP_AI_Api_Key_Store::delete( WP_MCP_AI_Onboarding_Cloud_Client::ACCESS_SUFFIX );
		WP_MCP_AI_Api_Key_Store::delete( WP_MCP_AI_Onboarding_Cloud_Client::REFRESH_SUFFIX );

		parent::tearDown();
	}

	/**
	 * Build a mock HTTP response.
	 *
	 * @param array $body Body.
	 * @param int   $code Status code.
	 * @return array
	 */
	private function response( $body, $code = 200 ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * The API base is filterable.
	 */
	public function test_api_base_is_filterable() {
		$this->assertSame( 'https://cloud.test', WP_MCP_AI_Onboarding_Cloud_Client::get_api_base() );
		$this->assertTrue( WP_MCP_AI_Onboarding_Cloud_Client::is_available() );
	}

	/**
	 * Device authorization and polling store tokens.
	 */
	public function test_device_flow_connects() {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( false !== strpos( $url, '/oauth/device_authorization' ) ) {
					return $this->response(
						array(
							'device_code'      => 'device-secret',
							'user_code'        => 'ABCD-EFGH',
							'verification_uri' => 'https://cloud.test/activate',
							'expires_in'       => 600,
							'interval'         => 3,
						)
					);
				}

				if ( false !== strpos( $url, '/oauth/token' ) ) {
					return $this->response(
						array(
							'token_type'    => 'Bearer',
							'access_token'  => 'access-secret',
							'refresh_token' => 'refresh-secret',
							'expires_in'    => 3600,
						)
					);
				}

				if ( false !== strpos( $url, '/v1/entitlements' ) ) {
					return $this->response(
						array(
							'tier'     => 'complete',
							'features' => array( 'content_graph' => true ),
						)
					);
				}

				return $pre;
			},
			10,
			3
		);

		$start = WP_MCP_AI_Onboarding_Cloud_Client::start_device_authorization( array( 'tier' => 'complete' ) );

		$this->assertNotWPError( $start );
		$this->assertSame( 'ABCD-EFGH', $start['user_code'] );
		$this->assertNotEmpty( $start['poll_id'] );

		$poll = WP_MCP_AI_Onboarding_Cloud_Client::poll_device_token( $start['poll_id'] );

		$this->assertNotWPError( $poll );
		$this->assertSame( 'connected', $poll['status'] );
		$this->assertSame( 'access-secret', WP_MCP_AI_Api_Key_Store::get( WP_MCP_AI_Onboarding_Cloud_Client::ACCESS_SUFFIX ) );

		$connection = WP_MCP_AI_Onboarding_Cloud_Client::get_connection();
		$this->assertTrue( $connection['connected'] );
		$this->assertSame( 'complete', $connection['tier'] );

		WP_MCP_AI_Onboarding_Cloud_Client::disconnect();
		$this->assertFalse( WP_MCP_AI_Onboarding_Cloud_Client::get_connection()['connected'] );
	}

	/**
	 * A pending device code is reported as pending.
	 */
	public function test_device_flow_pending() {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( false !== strpos( $url, '/oauth/device_authorization' ) ) {
					return $this->response(
						array(
							'device_code'      => 'device-secret',
							'user_code'        => 'ABCD-EFGH',
							'verification_uri' => 'https://cloud.test/activate',
							'expires_in'       => 600,
							'interval'         => 3,
						)
					);
				}

				if ( false !== strpos( $url, '/oauth/token' ) ) {
					return $this->response(
						array(
							'error'             => 'authorization_pending',
							'error_description' => 'Waiting',
						),
						400
					);
				}

				return $pre;
			},
			10,
			3
		);

		$start = WP_MCP_AI_Onboarding_Cloud_Client::start_device_authorization();
		$poll  = WP_MCP_AI_Onboarding_Cloud_Client::poll_device_token( $start['poll_id'] );

		$this->assertNotWPError( $poll );
		$this->assertSame( 'pending', $poll['status'] );
	}
}
