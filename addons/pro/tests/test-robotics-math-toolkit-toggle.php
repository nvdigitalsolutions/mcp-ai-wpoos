<?php
/**
 * Tests for the Robotics Mathematics Toolkit toggle and settings page registration.
 *
 * Verifies `enable_robotics_math_toolkit` is defined in the Tools section AND
 * listed in the "Pro Features" subtab group with a memory estimate, and that
 * the settings page registers under the NV oOS Pro admin menu.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Math_Toolkit_Toggle
 */
class Test_Robotics_Math_Toolkit_Toggle extends WP_UnitTestCase {

	/**
	 * Set up admin context.
	 */
	public function setUp(): void {
		parent::setUp();

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		set_current_screen( 'dashboard' );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'wp_mcp_ai_robotics_math_settings' );
		set_current_screen( 'front' );
		parent::tearDown();
	}

	/**
	 * Reflected Tools section.
	 *
	 * @return array{0: WP_MCP_AI_Section_Tools, 1: ReflectionClass}
	 */
	private function get_section_reflection() {
		require_once WP_MCP_AI_PATH . 'includes/admin/sections/class-wp-mcp-ai-section-tools.php';
		$section = new WP_MCP_AI_Section_Tools();

		return array( $section, new ReflectionClass( $section ) );
	}

	/**
	 * The field exists as a checkbox that defaults to false.
	 */
	public function test_field_exists() {
		list( $section, $reflection ) = $this->get_section_reflection();
		$get_fields                   = $reflection->getMethod( 'get_fields' );
		$get_fields->setAccessible( true );
		$fields = $get_fields->invoke( $section );

		$this->assertArrayHasKey( 'enable_robotics_math_toolkit', $fields );
		$this->assertEquals( 'checkbox', $fields['enable_robotics_math_toolkit']['type'] );
		$this->assertFalse( $fields['enable_robotics_math_toolkit']['default'] );
	}

	/**
	 * The field is in the Features subtab.
	 */
	public function test_field_in_features_subtab() {
		list( $section, $reflection ) = $this->get_section_reflection();
		$get_groups                   = $reflection->getMethod( 'get_subtab_groups' );
		$get_groups->setAccessible( true );
		$groups = $get_groups->invoke( $section );

		$this->assertArrayHasKey( 'features', $groups );
		$this->assertContains( 'enable_robotics_math_toolkit', $groups['features']['fields'] );
	}

	/**
	 * Enabling the toolkit toggle loads the settings page class and registers
	 * its admin menu hook under the NV oOS Pro menu.
	 */
	public function test_settings_page_registers_under_nvoos_pro_menu() {
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_math_toolkit' => true ) );

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/init.php';

		$this->assertTrue( class_exists( 'WP_MCP_AI_Robotics_Math_Settings_Page' ) );
		$this->assertNotFalse(
			has_action( 'admin_menu', array( 'WP_MCP_AI_Robotics_Math_Settings_Page', 'add_menu' ) )
		);
	}

	/**
	 * The sanitiser normalises values.
	 */
	public function test_sanitize_settings() {
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}
		require_once WP_MCP_AI_PRO_PATH . 'includes/admin/class-wp-mcp-ai-robotics-math-settings-page.php';

		$out = WP_MCP_AI_Robotics_Math_Settings_Page::sanitize_settings(
			array(
				'default_angle_unit' => 'deg',
				'accuracy_tolerance' => -1,
				'ik_max_iterations'  => 0,
			)
		);
		$this->assertEquals( 'deg', $out['default_angle_unit'] );
		$this->assertGreaterThan( 0, $out['accuracy_tolerance'] );
		$this->assertGreaterThanOrEqual( 1, $out['ik_max_iterations'] );
	}
}
