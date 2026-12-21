<?php
/**
 * Tests for the Robotics Mathematics toolkit presets.
 *
 * Verifies the schedule/workflow presets expose the required keys (including
 * `edges` whose source/target reference existing node IDs).
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Math_Presets
 */
class Test_Robotics_Math_Presets extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/class-wp-mcp-ai-robotics-math-presets.php';
	}

	/**
	 * Schedule presets are non-empty and well-formed.
	 */
	public function test_schedule_presets() {
		$presets = WP_MCP_AI_Robotics_Math_Presets::schedules();
		$this->assertNotEmpty( $presets );
		foreach ( $presets as $slug => $preset ) {
			$this->assertArrayHasKey( 'name', $preset, $slug );
			$this->assertArrayHasKey( 'toolkit', $preset, $slug );
			$this->assertEquals( 'robotics_math', $preset['toolkit'], $slug );
		}
	}

	/**
	 * Workflow presets have required keys and valid edges.
	 */
	public function test_workflow_presets() {
		$presets = WP_MCP_AI_Robotics_Math_Presets::workflows();
		$this->assertNotEmpty( $presets );
		foreach ( $presets as $slug => $preset ) {
			foreach ( array( 'name', 'description', 'category', 'icon', 'tags', 'nodes', 'edges' ) as $key ) {
				$this->assertArrayHasKey( $key, $preset, "$slug missing $key" );
			}
			$node_ids = array();
			foreach ( $preset['nodes'] as $node ) {
				$node_ids[] = $node['id'];
			}
			foreach ( $preset['edges'] as $edge ) {
				$this->assertContains( $edge['source'], $node_ids, "$slug edge source invalid" );
				$this->assertContains( $edge['target'], $node_ids, "$slug edge target invalid" );
			}
		}
	}
}
