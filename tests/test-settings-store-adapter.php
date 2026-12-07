<?php
/**
 * Tests for the WordPress SettingsStore adapter.
 *
 * Provider keys live in a separate `wp_mcp_ai_credentials` option and may also
 * come from the WP 7 connector, an environment variable or a PHP constant. The
 * adapter must use the credential resolver so the facade sees the same key the
 * settings screen and diagnostics do.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

use Nvoos\WordPress\Adapter\SettingsStore;

/**
 * SettingsStore adapter regression tests.
 */
class Test_Settings_Store_Adapter extends WP_UnitTestCase {

	/**
	 * Reset the settings and resolver caches after each test.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_credentials' );
		update_option( 'wp_mcp_ai_settings', array(), false );

		if ( class_exists( 'WP_MCP_AI_Admin_Settings_Base' ) ) {
			WP_MCP_AI_Admin_Settings_Base::reset_settings_cache();
		}

		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}

		parent::tearDown();
	}

	/**
	 * A key in the separate credentials option is visible through getApiKey().
	 */
	public function test_api_key_reads_the_separate_credentials_option() {
		update_option( 'wp_mcp_ai_settings', array( 'anthropic_api_key' => '' ), false );
		update_option( 'wp_mcp_ai_credentials', array( 'anthropic_api_key' => 'sk-ant-contract-test' ), false );

		WP_MCP_AI_Admin_Settings_Base::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$store = new SettingsStore();

		$this->assertSame( 'sk-ant-contract-test', $store->getApiKey( 'anthropic' ) );
	}
}
