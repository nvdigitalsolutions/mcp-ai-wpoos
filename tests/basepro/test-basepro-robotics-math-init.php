<?php
/**
 * Base+pro regression pins for the Robotics Mathematics toolkit init gate.
 *
 * With the base version constant true AND the Pro addon active, requiring the
 * Robotics Mathematics init with the toolkit enabled must load the toolkit
 * services and the admin settings page.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

require_once __DIR__ . '/helpers/trait-basepro-test-case.php';

/**
 * Robotics Mathematics toolkit base+pro init-gate regression tests.
 */
class Test_BasePro_Robotics_Math_Init extends WP_UnitTestCase {
	use WP_MCP_AI_BasePro_Test_Case;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->wp_mcp_ai_basepro_require_matrix();
		$this->wp_mcp_ai_basepro_enable_toolkits( array( 'enable_robotics_math_toolkit' ) );
	}

	/**
	 * Tear down.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		parent::tearDown();
	}

	/**
	 * The enabled gate must let the Robotics Mathematics init run its wiring.
	 *
	 * @return void
	 */
	public function test_robotics_math_init_gate_passes_with_pro_active(): void {
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/init.php';

		$this->assertTrue( class_exists( 'WP_MCP_AI_Robotics_Math_Settings' ), 'Robotics Math settings must load in base+pro.' );
		$this->assertTrue( class_exists( 'WP_MCP_AI_Robotics_Math_Kinematics_Service' ), 'Robotics Math kinematics service must load in base+pro.' );
		$this->assertTrue( class_exists( 'WP_MCP_AI_Robotics_Math_Control_Service' ), 'Robotics Math control service must load in base+pro.' );
		$this->assertTrue( class_exists( 'WP_MCP_AI_Robotics_Math_Settings_Page' ), 'Robotics Math settings page must load in base+pro admin.' );
		$this->assertNotFalse(
			has_action( 'admin_menu', array( 'WP_MCP_AI_Robotics_Math_Settings_Page', 'add_menu' ) ),
			'Robotics Math admin menu hook must be registered in base+pro.'
		);
	}
}
