<?php
/**
 * Tests for Robotics Training schedule and workflow presets: required keys,
 * edge integrity, Robot Companion sub-toggle filtering and merge into the
 * Pro preset registries.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Presets
 */
class Test_Robotics_Training_Presets extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-presets.php';
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_robotics_training_settings' );
		delete_option( 'wp_mcp_ai_settings' );
		parent::tearDown();
	}

	/**
	 * Schedule presets carry the required keys and toolkit tag.
	 */
	public function test_schedule_presets_have_required_keys() {
		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'enable_robot_companion' => true ) );

		$presets  = WP_MCP_AI_Robotics_Training_Presets::schedules();
		$required = array( 'name', 'description', 'toolkit', 'category', 'icon', 'schedule_type', 'schedule', 'tags', 'schedule_data' );
		$expected = array(
			'robotics_weekly_session_reminder',
			'robotics_weekly_checkoff_digest',
			'robotics_weekly_readiness_digest',
			'robotics_monthly_progress_report',
			'robotics_weekly_pit_run_review',
		);

		$this->assertCount( 5, $presets );
		foreach ( $expected as $id ) {
			$this->assertArrayHasKey( $id, $presets );
		}

		foreach ( $presets as $id => $preset ) {
			foreach ( $required as $key ) {
				$this->assertArrayHasKey( $key, $preset, "Schedule preset {$id} is missing {$key}." );
			}
			$this->assertSame( 'robotics_training', $preset['toolkit'] );
			$this->assertNotEmpty( $preset['schedule_data']['assistant_config']['message'] );
		}
	}

	/**
	 * Workflow presets carry the required keys and valid edges.
	 */
	public function test_workflow_presets_have_required_keys_and_edges() {
		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'enable_robot_companion' => true ) );

		$presets  = WP_MCP_AI_Robotics_Training_Presets::workflows();
		$required = array( 'name', 'description', 'category', 'icon', 'tags', 'nodes', 'edges' );

		$this->assertCount( 4, $presets );
		$this->assertArrayHasKey( 'robot_run_triage', $presets );

		foreach ( $presets as $id => $preset ) {
			foreach ( $required as $key ) {
				$this->assertArrayHasKey( $key, $preset, "Workflow preset {$id} is missing {$key}." );
			}
			$this->assertSame( 'robotics_training', $preset['category'] );

			$node_ids = array();
			foreach ( $preset['nodes'] as $node ) {
				$this->assertArrayHasKey( 'id', $node );
				$this->assertArrayHasKey( 'type', $node );
				$this->assertArrayHasKey( 'position', $node );
				$this->assertArrayHasKey( 'data', $node );
				$this->assertArrayHasKey( 'label', $node['data'] );
				$node_ids[] = $node['id'];
			}

			$this->assertNotEmpty( $preset['edges'] );
			foreach ( $preset['edges'] as $edge ) {
				$this->assertContains( $edge['source'], $node_ids, "Workflow {$id} edge source must reference an existing node." );
				$this->assertContains( $edge['target'], $node_ids, "Workflow {$id} edge target must reference an existing node." );
			}
		}
	}

	/**
	 * Robot Companion presets are filtered out when the sub-toggle is off.
	 */
	public function test_presets_filtered_when_robot_companion_off() {
		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'enable_robot_companion' => false ) );

		$schedules = WP_MCP_AI_Robotics_Training_Presets::schedules();
		$workflows = WP_MCP_AI_Robotics_Training_Presets::workflows();

		$this->assertCount( 4, $schedules );
		$this->assertArrayNotHasKey( 'robotics_weekly_pit_run_review', $schedules );
		$this->assertCount( 3, $workflows );
		$this->assertArrayNotHasKey( 'robot_run_triage', $workflows );
	}

	/**
	 * The Pro registries include the Robotics Training presets.
	 */
	public function test_pro_preset_registries_include_robotics_presets() {
		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_training_toolkit' => true ) );
		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'enable_robot_companion' => true ) );

		require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-schedule-presets.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-workflow-presets.php';

		$schedule_presets = WP_MCP_AI_Pro_Schedule_Presets::get_presets();
		$workflow_presets = WP_MCP_AI_Pro_Workflow_Presets::get_presets();

		$this->assertArrayHasKey( 'robotics_weekly_session_reminder', $schedule_presets );
		$this->assertArrayHasKey( 'robotics_lesson_cycle', $workflow_presets );
	}
}
