<?php
/**
 * Tests for the Robotics Training Toolkit toggle in settings.
 *
 * Verifies that `enable_robotics_training_toolkit` is defined as a field in
 * the Tools section AND listed in the "Pro Features" subtab group, with a
 * memory estimate.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Test that the Robotics Training Toolkit checkbox is properly registered.
 */
class Test_Robotics_Training_Toolkit_Toggle extends WP_UnitTestCase {

	/**
	 * Clean up after each test.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		parent::tearDown();
	}

	/**
	 * Get a reflected instance of the Tools section.
	 *
	 * @return array{0: WP_MCP_AI_Section_Tools, 1: ReflectionClass} Section instance and reflection.
	 */
	private function get_section_reflection() {
		require_once WP_MCP_AI_PATH . 'includes/admin/sections/class-wp-mcp-ai-section-tools.php';

		$section = new WP_MCP_AI_Section_Tools();

		return array( $section, new ReflectionClass( $section ) );
	}

	/**
	 * Test that the enable_robotics_training_toolkit field exists in the Tools section.
	 */
	public function test_robotics_training_toolkit_field_exists() {
		list( $section, $reflection ) = $this->get_section_reflection();

		$get_fields = $reflection->getMethod( 'get_fields' );
		$get_fields->setAccessible( true );
		$fields = $get_fields->invoke( $section );

		$this->assertArrayHasKey( 'enable_robotics_training_toolkit', $fields, 'Robotics training toolkit field should be defined' );

		$field = $fields['enable_robotics_training_toolkit'];
		$this->assertEquals( 'checkbox', $field['type'], 'Field should be a checkbox' );
		$this->assertArrayHasKey( 'label', $field, 'Field should have a label' );
		$this->assertArrayHasKey( 'checkbox_label', $field, 'Field should have a checkbox label' );
		$this->assertArrayHasKey( 'description', $field, 'Field should have a description' );
		$this->assertFalse( $field['default'], 'Field should default to false' );
	}

	/**
	 * Test that the Robotics Training field is included in the Features subtab.
	 */
	public function test_robotics_training_toolkit_in_features_subtab() {
		list( $section, $reflection ) = $this->get_section_reflection();

		$get_subtab_groups = $reflection->getMethod( 'get_subtab_groups' );
		$get_subtab_groups->setAccessible( true );
		$subtab_groups = $get_subtab_groups->invoke( $section );

		$this->assertArrayHasKey( 'features', $subtab_groups, 'Features subtab should exist' );
		$this->assertContains(
			'enable_robotics_training_toolkit',
			$subtab_groups['features']['fields'],
			'Robotics training toolkit field should be in Features subtab'
		);
	}

	/**
	 * Test that the Robotics Training toolkit has a memory requirement defined.
	 */
	public function test_robotics_training_toolkit_memory_requirement() {
		list( $section, $reflection ) = $this->get_section_reflection();

		$get_memory = $reflection->getMethod( 'get_toolkit_memory_requirements' );
		$get_memory->setAccessible( true );
		$memory_requirements = $get_memory->invoke( $section );

		$this->assertArrayHasKey( 'enable_robotics_training_toolkit', $memory_requirements, 'Robotics training toolkit should have a memory requirement' );
		$this->assertSame( 48, $memory_requirements['enable_robotics_training_toolkit'] );
	}

	/**
	 * Test that the CLI toolkit settings map exposes the toggle label.
	 */
	public function test_cli_settings_map_contains_toggle() {
		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}
		require_once WP_MCP_AI_PRO_PATH . 'includes/cli/class-wp-mcp-ai-pro-toolkit-settings-map.php';

		$map = WP_MCP_AI_Pro_Toolkit_Settings_Map::get();
		$this->assertArrayHasKey( 'enable_robotics_training_toolkit', $map );
	}
}
