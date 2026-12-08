<?php
/**
 * Test the profession seeder WP-CLI guard.
 *
 * WP-CLI 3.0 runs plugin/theme commands in an admin context, which fires
 * admin_init. The seeder must not register its write-side hooks there.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Class Test_Profession_Seeder_CLI_Guard.
 */
class Test_Profession_Seeder_CLI_Guard extends WP_UnitTestCase {

	/**
	 * Remove the test filter and restore hooks between tests.
	 */
	public function tear_down() {
		remove_all_filters( 'wp_mcp_ai_profession_seeder_is_cli' );
		parent::tear_down();
	}

	/**
	 * Outside WP-CLI the seeder registers its admin_init hooks.
	 */
	public function test_init_registers_admin_hooks_outside_cli() {
		remove_all_actions( 'admin_init' );
		add_filter( 'wp_mcp_ai_profession_seeder_is_cli', '__return_false' );

		WP_MCP_AI_Profession_Seeder::init();

		$registered = false !== has_action( 'admin_init', array( 'WP_MCP_AI_Profession_Seeder', 'seed_professions' ) )
			|| false !== has_action( 'admin_init', array( 'WP_MCP_AI_Profession_Seeder', 'resync_profession_defaults' ) )
			|| false !== has_action( 'admin_init', array( 'WP_MCP_AI_Profession_Seeder', 'resync_profession_datasets' ) );

		$this->assertTrue( $registered, 'The seeder should register an admin_init hook outside WP-CLI.' );
	}

	/**
	 * In WP-CLI the seeder registers no admin_init hooks.
	 */
	public function test_init_skips_admin_hooks_in_cli() {
		remove_all_actions( 'admin_init' );
		add_filter( 'wp_mcp_ai_profession_seeder_is_cli', '__return_true' );

		WP_MCP_AI_Profession_Seeder::init();

		$this->assertFalse( has_action( 'admin_init', array( 'WP_MCP_AI_Profession_Seeder', 'seed_professions' ) ) );
		$this->assertFalse( has_action( 'admin_init', array( 'WP_MCP_AI_Profession_Seeder', 'resync_profession_defaults' ) ) );
		$this->assertFalse( has_action( 'admin_init', array( 'WP_MCP_AI_Profession_Seeder', 'resync_profession_datasets' ) ) );
	}

	/**
	 * The filter receives the detected CLI state (false outside WP-CLI).
	 */
	public function test_cli_filter_receives_detected_state() {
		$captured = null;

		add_filter(
			'wp_mcp_ai_profession_seeder_is_cli',
			static function ( $is_cli ) use ( &$captured ) {
				$captured = $is_cli;
				return $is_cli;
			}
		);

		remove_all_actions( 'admin_init' );
		WP_MCP_AI_Profession_Seeder::init();

		$this->assertFalse( $captured, 'WP_CLI is not defined in the PHPUnit process, so the filter should receive false.' );
	}
}
