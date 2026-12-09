<?php
/**
 * Gate settings migration tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Gate settings migration tests.
 */
class Test_CRM_Gate_Settings_Migration extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-engine.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-audit.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-suppression.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php';

		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION );
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::VERSION_OPTION );
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::BACKUP_OPTION );
		WP_MCP_AI_CRM_Pre_Send_Gate::flush_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION );
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::VERSION_OPTION );
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::BACKUP_OPTION );
		WP_MCP_AI_CRM_Pre_Send_Gate::flush_cache();
		parent::tearDown();
	}

	/**
	 * A new install gets the strict profile.
	 */
	public function test_new_install_is_strict() {
		$settings = WP_MCP_AI_CRM_Pre_Send_Gate::get_settings();

		$this->assertSame( 'strict', $settings['settings_profile'] );
		$this->assertTrue( $settings['require_demand_signal'] );
		$this->assertSame( 'strict', $settings['suppression_mode'] );
		$this->assertSame( 200, $settings['global_daily_cap'] );
		$this->assertSame( 2, WP_MCP_AI_CRM_Pre_Send_Gate::get_version() );
	}

	/**
	 * An existing site stays on the legacy profile.
	 */
	public function test_existing_site_is_legacy() {
		update_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION, array( 'max_subject_chars' => 70 ), false );

		$settings = WP_MCP_AI_CRM_Pre_Send_Gate::get_settings();

		$this->assertSame( 'legacy', $settings['settings_profile'] );
		$this->assertFalse( $settings['require_demand_signal'] );
		$this->assertSame( 'lenient', $settings['suppression_mode'] );
		$this->assertSame( 70, $settings['max_subject_chars'] );
		$this->assertSame( 1, WP_MCP_AI_CRM_Pre_Send_Gate::get_version() );
	}

	/**
	 * Adoption backs up the previous settings and flips the new keys.
	 */
	public function test_adopt_strict_backs_up() {
		update_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION, array( 'max_subject_chars' => 70 ), false );
		WP_MCP_AI_CRM_Pre_Send_Gate::get_settings();
		WP_MCP_AI_CRM_Pre_Send_Gate::adopt_strict();

		$settings = WP_MCP_AI_CRM_Pre_Send_Gate::get_settings();
		$backup   = WP_MCP_AI_CRM_Pre_Send_Gate::get_backup();

		$this->assertSame( 'strict', $settings['settings_profile'] );
		$this->assertTrue( $settings['require_demand_signal'] );
		$this->assertSame( 2, WP_MCP_AI_CRM_Pre_Send_Gate::get_version() );
		$this->assertSame( 70, $backup['max_subject_chars'] );
	}

	/**
	 * Legacy defaults are unchanged.
	 */
	public function test_defaults_legacy() {
		$defaults = WP_MCP_AI_CRM_Pre_Send_Gate::defaults();

		$this->assertFalse( $defaults['require_demand_signal'] );
		$this->assertSame( 'lenient', $defaults['suppression_mode'] );
		$this->assertSame( 0, $defaults['global_daily_cap'] );
	}
}
