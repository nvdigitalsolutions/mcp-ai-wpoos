<?php
/**
 * Flowhub Order Ahead settings hardening tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';

/**
 * Settings whitelist, scalar guards, URL and secret handling.
 */
class Test_FlowHub_Order_Settings extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		delete_option( WP_MCP_AI_FlowHub_Order_Settings::OPTION_NAME );
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_ahead_enabled'        => '1',
				'oauth_enabled'              => '1',
				'oauth_client_id'            => 'good-client',
				'oauth_client_secret'        => 'secret-one',
				'oauth_token_url'            => 'https://auth.test/oauth/token',
				'oauth_audience'             => 'https://api.flowhub.co',
				'oauth_token_auth'           => 'basic',
				'store_id'                   => 'store-1',
				'flowhub_product_id_field'   => 'variant_id',
				'postback_verification'      => 'hmac',
				'postback_secret'            => 'hook-secret-one',
				'postback_tolerance_seconds' => 300,
				'order_sync_interval'        => 300,
				'order_poll_batch'           => 25,
				'order_max_attempts'         => 5,
				'reconcile_interval'         => 86400,
				'order_retention_months'     => 24,
			)
		);
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_FlowHub_Order_Settings::OPTION_NAME );
		parent::tearDown();
	}

	/**
	 * Non-scalar input never overwrites settings or turns into "Array".
	 */
	public function test_non_scalar_input_is_ignored() {
		$before = WP_MCP_AI_FlowHub_Order_Settings::get();
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_ahead_enabled'        => array( 'x' ),
				'oauth_enabled'              => array( 'x' ),
				'oauth_client_id'            => array( 'x' ),
				'oauth_audience'             => array( 'x' ),
				'oauth_token_url'            => array( 'x' ),
				'oauth_token_auth'           => array( 'x' ),
				'store_id'                   => array( 'x' ),
				'location_import_id'         => array( 'x' ),
				'flowhub_product_id_field'   => array( 'x' ),
				'postback_verification'      => array( 'x' ),
				'postback_tolerance_seconds' => array( 'x' ),
				'order_sync_interval'        => array( 'x' ),
				'order_poll_batch'           => array( 'x' ),
				'order_max_attempts'         => array( 'x' ),
				'reconcile_interval'         => array( 'x' ),
				'order_retention_months'     => array( 'x' ),
				'oauth_client_secret'        => array( 'x' ),
				'postback_secret'            => array( 'x' ),
			)
		);
		$after = WP_MCP_AI_FlowHub_Order_Settings::get();
		foreach ( array( 'order_ahead_enabled', 'oauth_enabled', 'oauth_client_id', 'oauth_audience', 'oauth_token_url', 'oauth_token_auth', 'store_id', 'location_import_id', 'flowhub_product_id_field', 'postback_verification', 'postback_tolerance_seconds', 'order_sync_interval', 'order_poll_batch', 'order_max_attempts', 'reconcile_interval', 'order_retention_months', 'oauth_client_secret', 'postback_secret' ) as $key ) {
			$this->assertSame( $before[ $key ], $after[ $key ], $key );
			if ( is_string( $after[ $key ] ) ) {
				$this->assertNotSame( 'Array', $after[ $key ], $key );
			}
		}
	}

	/**
	 * Token URL must stay HTTPS; empty resets to the Auth0 default.
	 */
	public function test_token_url_requires_https() {
		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'oauth_token_url' => 'http://insecure.test/token' ) );
		$this->assertSame( 'https://auth.test/oauth/token', WP_MCP_AI_FlowHub_Order_Settings::value( 'oauth_token_url' ) );

		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'oauth_token_url' => 'https://new.test/token' ) );
		$this->assertSame( 'https://new.test/token', WP_MCP_AI_FlowHub_Order_Settings::value( 'oauth_token_url' ) );

		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'oauth_token_url' => 'javascript:alert(1)' ) );
		$this->assertSame( 'https://flowhub.auth0.com/oauth/token', WP_MCP_AI_FlowHub_Order_Settings::value( 'oauth_token_url' ) );

		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'oauth_token_url' => '' ) );
		$this->assertSame( 'https://flowhub.auth0.com/oauth/token', WP_MCP_AI_FlowHub_Order_Settings::value( 'oauth_token_url' ) );
	}

	/**
	 * Enums and numeric ranges reject invalid values and fall back to defaults.
	 */
	public function test_ranges_and_enums() {
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'oauth_token_auth'           => 'client_credentials',
				'flowhub_product_id_field'   => 'sku',
				'postback_verification'      => 'basic',
				'postback_tolerance_seconds' => 5,
				'order_sync_interval'        => 10,
				'order_poll_batch'           => 500,
				'order_max_attempts'         => 0,
				'reconcile_interval'         => 30,
				'order_retention_months'     => 500,
			)
		);
		$settings = WP_MCP_AI_FlowHub_Order_Settings::get();
		$this->assertSame( 'basic', $settings['oauth_token_auth'] );
		$this->assertSame( 'variant_id', $settings['flowhub_product_id_field'] );
		$this->assertSame( 'hmac', $settings['postback_verification'] );
		$this->assertSame( 300, $settings['postback_tolerance_seconds'] );
		$this->assertSame( 300, $settings['order_sync_interval'] );
		$this->assertSame( 25, $settings['order_poll_batch'] );
		$this->assertSame( 5, $settings['order_max_attempts'] );
		$this->assertSame( 86400, $settings['reconcile_interval'] );
		$this->assertSame( 24, $settings['order_retention_months'] );

		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'postback_tolerance_seconds' => 120,
				'order_sync_interval'        => 600,
				'order_poll_batch'           => 50,
				'order_max_attempts'         => 10,
				'reconcile_interval'         => 3600,
				'order_retention_months'     => 12,
			)
		);
		$settings = WP_MCP_AI_FlowHub_Order_Settings::get();
		$this->assertSame( 120, $settings['postback_tolerance_seconds'] );
		$this->assertSame( 600, $settings['order_sync_interval'] );
		$this->assertSame( 50, $settings['order_poll_batch'] );
		$this->assertSame( 10, $settings['order_max_attempts'] );
		$this->assertSame( 3600, $settings['reconcile_interval'] );
		$this->assertSame( 12, $settings['order_retention_months'] );
	}

	/**
	 * Secrets encrypt at rest; blank/mask keeps existing; new values rotate.
	 */
	public function test_secret_storage_blank_mask_and_rotation() {
		$raw = get_option( WP_MCP_AI_FlowHub_Order_Settings::OPTION_NAME );
		$this->assertStringNotContainsString( 'secret-one', wp_json_encode( $raw ) );
		$this->assertStringNotContainsString( 'hook-secret-one', wp_json_encode( $raw ) );
		$this->assertSame( 'secret-one', WP_MCP_AI_FlowHub_Order_Settings::get_secret( 'oauth_client_secret' ) );
		$this->assertSame( 'hook-secret-one', WP_MCP_AI_FlowHub_Order_Settings::get_secret( 'postback_secret' ) );

		$display = WP_MCP_AI_FlowHub_Order_Settings::get_display();
		$this->assertSame( WP_MCP_AI_FlowHub_Order_Settings::MASK, $display['oauth_client_secret'] );
		$this->assertSame( WP_MCP_AI_FlowHub_Order_Settings::MASK, $display['postback_secret'] );

		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'oauth_client_secret' => '' ) );
		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'oauth_client_secret' => WP_MCP_AI_FlowHub_Order_Settings::MASK ) );
		$this->assertSame( 'secret-one', WP_MCP_AI_FlowHub_Order_Settings::get_secret( 'oauth_client_secret' ) );

		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'oauth_client_secret' => '  secret<&>"two  ' ) );
		$this->assertSame( 'secret<&>"two', WP_MCP_AI_FlowHub_Order_Settings::get_secret( 'oauth_client_secret' ) );
		$raw = get_option( WP_MCP_AI_FlowHub_Order_Settings::OPTION_NAME );
		$this->assertStringNotContainsString( 'secret<&>"two', wp_json_encode( $raw ) );
	}
}
