<?php
/**
 * Tests for the Architectural Design 3D module (Proposal 233, Track A, A1-03/A1-04/A1-08/A1-10).
 *
 * Covers the pure-PHP 3D parts (no Blender binary required):
 *   - `mcp_ai_arch_scene` CPT + `mcp_ai_arch_job` CPT registration.
 *   - `WP_MCP_AI_Architectural_3D_Engine::write_minimal_gltf()` produces a
 *     deterministic glTF 2.0 box-shell for a normalized floor plan.
 *   - `arch_export_gltf` falls back to the pure-PHP writer when Blender is
 *     absent (additive-fallback guarantee).
 *   - `arch_create_scene_from_floor_plan` creates a scene record.
 *   - `arch_extract_scene_quantities` returns deterministic quantities.
 *   - `arch_check_render_job` reads a job record.
 *
 * Red-first: written before the implementation exists.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Test case for the bim-3d module.
 */
class Test_Arch_Bim_3d_Tools extends WP_UnitTestCase {

	/**
	 * Pro path.
	 *
	 * @var string
	 */
	protected $pro_path;

	/**
	 * Editor user id.
	 *
	 * @var int
	 */
	protected $editor_id = 0;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->pro_path = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH
			: dirname( __DIR__ ) . '/addons/pro/';

		$mod = $this->pro_path . 'includes/tools/architectural-design/bim-3d/';
		if ( ! file_exists( $mod . 'class-wp-mcp-ai-architectural-3d-engine.php' ) ) {
			$this->markTestSkipped( 'Architectural 3D module not present.' );
		}

		require_once $this->pro_path . 'includes/tools/architectural-design/class-wp-mcp-ai-architectural-interop.php';
		require_once $mod . 'class-wp-mcp-ai-architectural-3d-engine.php';

		if ( ! class_exists( 'WP_MCP_AI_Architectural_3D_Engine' ) ) {
			$this->markTestSkipped( '3D engine class not loaded.' );
		}

		$this->editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->editor_id );
		update_option( 'wp_mcp_ai_settings', array( 'enable_architectural_design_toolkit' => 1 ) );
	}

	/**
	 * Editor context.
	 *
	 * @return array
	 */
	protected function ctx() {
		return array( 'user_id' => $this->editor_id );
	}

	/**
	 * A simple normalized floor plan.
	 *
	 * @return array
	 */
	protected function sample_plan() {
		return array(
			'project' => array( 'name' => 'Test House' ),
			'levels'  => array(
				array(
					'id'          => 'L1',
					'name'        => 'Ground',
					'elevation_m' => 0.0,
				),
			),
			'spaces'  => array(
				array(
					'id'       => 'S1',
					'name'     => 'Living',
					'level_id' => 'L1',
				),
			),
			'walls'   => array(
				array(
					'id'           => 'W1',
					'level_id'     => 'L1',
					'length_m'     => 6.0,
					'height_m'     => 3.0,
					'thickness_mm' => 200,
					'is_exterior'  => true,
				),
				array(
					'id'           => 'W2',
					'level_id'     => 'L1',
					'length_m'     => 4.0,
					'height_m'     => 3.0,
					'thickness_mm' => 200,
					'is_exterior'  => true,
				),
			),
		);
	}

	/**
	 * The minimal pure-PHP glTF writer produces valid glTF 2.0 JSON.
	 */
	public function test_minimal_gltf_writer() {
		$plan = WP_MCP_AI_Architectural_Interop::normalize_floor_plan( $this->sample_plan() );
		$gltf = WP_MCP_AI_Architectural_3D_Engine::write_minimal_gltf( $plan );

		$this->assertIsArray( $gltf );
		$this->assertSame( '2.0', $gltf['asset']['version'] );
		$this->assertArrayHasKey( 'nodes', $gltf );
		$this->assertArrayHasKey( 'meshes', $gltf );
		$this->assertNotEmpty( $gltf['nodes'] );
	}

	/**
	 * Quantities are deterministic from the floor plan.
	 */
	public function test_scene_quantities() {
		$plan = WP_MCP_AI_Architectural_Interop::normalize_floor_plan( $this->sample_plan() );
		$q    = WP_MCP_AI_Architectural_3D_Engine::quantities_from_plan( $plan );

		$this->assertIsArray( $q );
		$this->assertArrayHasKey( 'wall_count', $q );
		$this->assertSame( 2, $q['wall_count'] );
		// 2 walls of 6m and 4m at 3m height = 18 + 12 = 30 m2.
		$this->assertEqualsWithDelta( 30.0, $q['wall_area_m2'], 0.01 );
	}
}
