<?php
/**
 * Tests that the Robotics Training toolkit settings page registers correctly
 * under the NV oOS Pro admin menu, that its settings register, that the
 * sanitiser clamps and normalises values, and that the init gate loads the
 * page when `enable_robotics_training_toolkit` is on.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Settings_Page_Registration
 */
class Test_Robotics_Training_Settings_Page_Registration extends WP_UnitTestCase {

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
		remove_all_filters( 'wp_redirect' );
		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'wp_mcp_ai_robotics_training_settings' );
		delete_transient( 'wp_mcp_ai_robotics_training_notice' );
		set_current_screen( 'front' );
		parent::tearDown();
	}

	/**
	 * Helper: ensure the settings page class is loaded.
	 *
	 * @return string|null Class name when available, null otherwise.
	 */
	protected function load_page_class() {
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return null;
		}
		$file = WP_MCP_AI_PRO_PATH . 'includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php';
		if ( ! file_exists( $file ) ) {
			return null;
		}
		require_once $file;

		return class_exists( 'WP_MCP_AI_Robotics_Training_Settings_Page' )
			? 'WP_MCP_AI_Robotics_Training_Settings_Page'
			: null;
	}

	/**
	 * The settings page is registered as a submenu of the NV oOS Pro menu.
	 */
	public function test_submenu_registered_under_nvoos_pro_menu() {
		global $submenu;

		$class = $this->load_page_class();
		if ( null === $class ) {
			$this->markTestSkipped( 'Pro addon not active or settings file missing.' );
		}

		$submenu = array();
		add_menu_page( 'NV oOS Pro', 'NV oOS Pro', 'manage_options', 'nvoos-pro-dashboard', '__return_null' );

		call_user_func( array( $class, 'add_menu' ) );

		$this->assertArrayHasKey( 'nvoos-pro-dashboard', $submenu, 'NV oOS Pro submenu group exists' );
		$slugs = wp_list_pluck( $submenu['nvoos-pro-dashboard'], 2 );
		$this->assertContains( 'wp-mcp-ai-robotics-training', $slugs, 'Robotics settings page registered under NV oOS Pro' );
		$this->assertArrayNotHasKey( 'wp-mcp-ai-dashboard', $submenu, 'Robotics settings page must not attach to the base NV oOS menu' );
	}

	/**
	 * The toolkit settings option is registered with the Settings API.
	 */
	public function test_settings_are_registered() {
		$class = $this->load_page_class();
		if ( null === $class ) {
			$this->markTestSkipped( 'Pro addon not active or settings file missing.' );
		}

		call_user_func( array( $class, 'register_settings' ) );

		$registered = get_registered_settings();
		$this->assertArrayHasKey( 'wp_mcp_ai_robotics_training_settings', $registered, 'Robotics training settings option registered' );
	}

	/**
	 * The sanitiser whitelists enums, clamps ranges and normalises the host list.
	 */
	public function test_sanitize_settings() {
		$class = $this->load_page_class();
		if ( null === $class ) {
			$this->markTestSkipped( 'Pro addon not active or settings file missing.' );
		}

		$ref = new ReflectionMethod( $class, 'sanitize_settings' );
		$ref->setAccessible( true );

		$out = $ref->invoke(
			null,
			array(
				'default_program_id'          => '42',
				'default_timezone'            => 'Asia/Colombo',
				'mentor_timezone'             => 'Asia/Jerusalem',
				'consent_required'            => '1',
				'allow_self_service_progress' => '1',
				'default_quiz_pass_threshold' => '150',
				'evidence_host_allowlist'     => 'GitHub.com, https://docs.wpilib.org/path',
				'max_evidence_urls'           => '500',
				'retention_days'              => '30',
				'enable_robot_companion'      => '1',
				'pit_model_provider'          => 'lm_studio',
				'pit_model'                   => 'qwen2.5-coder',
				'voltage_dip_threshold_v'     => '11.8',
				'loop_overrun_threshold_ms'   => '22',
				'can_util_threshold_pct'      => '75',
				'stator_limits_a'             => "drive_left=25\nbad line\nright=abc\nshooter=40",
				'telemetry_max_rows'          => '5',
			)
		);

		$this->assertSame( 42, $out['default_program_id'] );
		$this->assertSame( 'Asia/Colombo', $out['default_timezone'] );
		$this->assertSame( 'Asia/Jerusalem', $out['mentor_timezone'] );
		$this->assertTrue( $out['consent_required'] );
		$this->assertTrue( $out['allow_self_service_progress'] );
		$this->assertSame( 100, $out['default_quiz_pass_threshold'], 'Quiz threshold is clamped to 100' );
		$this->assertSame( array( 'github.com', 'docs.wpilib.org' ), $out['evidence_host_allowlist'] );
		$this->assertSame( 50, $out['max_evidence_urls'], 'Max evidence URLs clamp to 50' );
		$this->assertSame( 30, $out['retention_days'] );
		$this->assertTrue( $out['enable_robot_companion'] );
		$this->assertSame( 'lm_studio', $out['pit_model_provider'] );
		$this->assertSame( 'qwen2.5-coder', $out['pit_model'] );
		$this->assertEquals( 11.8, $out['voltage_dip_threshold_v'] );
		$this->assertEquals( 22.0, $out['loop_overrun_threshold_ms'] );
		$this->assertEquals( 75.0, $out['can_util_threshold_pct'] );
		$this->assertSame(
			array(
				'drive_left' => 25.0,
				'shooter'    => 40.0,
			),
			$out['stator_limits_a']
		);
		$this->assertSame( 100, $out['telemetry_max_rows'], 'Telemetry rows clamp to 100 minimum' );

		// Invalid values fall back to defaults.
		$out_invalid = $ref->invoke(
			null,
			array(
				'default_timezone'        => 'Not/AZone',
				'mentor_timezone'         => 'Mars/Olympus',
				'enable_robot_companion'  => '',
				'pit_model_provider'      => 'bogus',
				'voltage_dip_threshold_v' => '-4',
				'can_util_threshold_pct'  => '140',
			)
		);

		$this->assertSame( '', $out_invalid['default_timezone'] );
		$this->assertSame( '', $out_invalid['mentor_timezone'] );
		$this->assertFalse( $out_invalid['enable_robot_companion'] );
		$this->assertSame( 'ollama', $out_invalid['pit_model_provider'] );
		$this->assertEquals( 11.5, $out_invalid['voltage_dip_threshold_v'] );
		$this->assertEquals( 80.0, $out_invalid['can_util_threshold_pct'] );
	}

	/**
	 * Enabling the toolkit toggle makes the init gate load the page class and
	 * register its admin menu hook.
	 */
	public function test_init_gate_loads_page_when_enabled() {
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_training_toolkit' => true ) );

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/init.php';

		$this->assertTrue( class_exists( 'WP_MCP_AI_Robotics_Training_Settings_Page' ), 'Robotics settings page must load when enabled in admin.' );
		$this->assertNotFalse(
			has_action( 'admin_menu', array( 'WP_MCP_AI_Robotics_Training_Settings_Page', 'add_menu' ) ),
			'Robotics admin menu hook must be registered.'
		);
	}
}
