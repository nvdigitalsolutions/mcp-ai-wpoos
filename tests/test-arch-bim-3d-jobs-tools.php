<?php
/**
 * Tests for the Architectural Design 3D tools (Proposal 233, Track A, A1-04..A1-09).
 *
 * Pure-PHP paths only (no Blender binary required): export fallback,
 * quantities, async render job creation (idempotent), check + cancel, and the
 * panorama 2:1 resolution guard.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Test case for the bim-3d tools.
 */
class Test_Arch_Bim_3d_Jobs_Tools extends WP_UnitTestCase {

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
		if ( ! file_exists( $mod . 'class-wp-mcp-ai-tool-arch-export-gltf.php' ) ) {
			$this->markTestSkipped( 'Architectural 3D tools not present.' );
		}

		require_once $this->pro_path . 'includes/class-wp-mcp-ai-architectural-3d-cpts.php';
		require_once $this->pro_path . 'includes/tools/architectural-design/class-wp-mcp-ai-architectural-interop.php';
		require_once $mod . 'class-wp-mcp-ai-architectural-3d-engine.php';
		require_once $mod . 'class-wp-mcp-ai-architectural-3d-jobs.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-create-scene-from-floor-plan.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-export-gltf.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-extract-scene-quantities.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-render-architectural-still.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-render-panorama.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-render-walkthrough-frames.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-check-render-job.php';
		require_once $mod . 'class-wp-mcp-ai-tool-arch-cancel-render-job.php';

		WP_MCP_AI_Architectural_3D_CPTs::register();

		$this->editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->editor_id );
		update_option( 'wp_mcp_ai_settings', array( 'enable_architectural_design_toolkit' => 1 ) );
	}

	/**
	 * Context.
	 *
	 * @return array
	 */
	protected function ctx() {
		return array( 'user_id' => $this->editor_id );
	}

	/**
	 * Sample normalized plan payload (pre-normalization).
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
					'area_m2'  => 24.0,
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
	 * Create a scene via the tool and return its id.
	 *
	 * @return int
	 */
	protected function create_scene() {
		$tool = new WP_MCP_AI_Tool_Arch_Create_Scene_From_Floor_Plan();
		$res  = $tool->execute( array( 'floor_plan' => $this->sample_plan() ), $this->ctx() );
		$this->assertIsArray( $res );
		$this->assertTrue( $res['success'] );
		return (int) $res['scene_id'];
	}

	/**
	 * Export glTF fallback produces a glTF 2.0 document.
	 */
	public function test_export_gltf_fallback() {
		$scene_id = $this->create_scene();
		$tool     = new WP_MCP_AI_Tool_Arch_Export_Gltf();
		$res      = $tool->execute( array( 'scene_id' => $scene_id ), $this->ctx() );

		$this->assertIsArray( $res );
		$this->assertTrue( $res['success'] );
		$this->assertSame( '2.0', $res['gltf']['asset']['version'] );
		$this->assertSame( 'fallback', $res['engine'] );
	}

	/**
	 * Quantities tool returns deterministic quantities.
	 */
	public function test_extract_scene_quantities() {
		$scene_id = $this->create_scene();
		$tool     = new WP_MCP_AI_Tool_Arch_Extract_Scene_Quantities();
		$res      = $tool->execute( array( 'scene_id' => $scene_id ), $this->ctx() );

		$this->assertIsArray( $res );
		$this->assertTrue( $res['success'] );
		$this->assertSame( 2, $res['quantities']['wall_count'] );
		$this->assertEqualsWithDelta( 30.0, $res['quantities']['wall_area_m2'], 0.01 );
	}

	/**
	 * Async still render creates a queued job; idempotency replays same job.
	 */
	public function test_render_still_job_idempotent() {
		$scene_id = $this->create_scene();
		$tool     = new WP_MCP_AI_Tool_Arch_Render_Architectural_Still();

		$res1 = $tool->execute(
			array(
				'scene_id'        => $scene_id,
				'idempotency_key' => 'still-1',
			),
			$this->ctx()
		);
		$this->assertIsArray( $res1 );
		$this->assertTrue( $res1['success'] );
		$this->assertGreaterThan( 0, $res1['job_id'] );

		$res2 = $tool->execute(
			array(
				'scene_id'        => $scene_id,
				'idempotency_key' => 'still-1',
			),
			$this->ctx()
		);
		$this->assertSame( $res1['job_id'], $res2['job_id'] );
	}

	/**
	 * Panorama resolution guard enforces 2:1 and the 8192x4096 max.
	 */
	public function test_panorama_resolution_guard() {
		$scene_id = $this->create_scene();
		$tool     = new WP_MCP_AI_Tool_Arch_Render_Panorama();

		$ok = $tool->execute( array( 'scene_id' => $scene_id ), $this->ctx() );
		$this->assertIsArray( $ok );
		$this->assertTrue( $ok['success'] );
		$this->assertSame( 4096, $ok['resolution']['width'] );
		$this->assertSame( 2048, $ok['resolution']['height'] );

		$bad_ratio = $tool->execute(
			array(
				'scene_id'   => $scene_id,
				'resolution' => '1920x1080',
			),
			$this->ctx()
		);
		$this->assertWPError( $bad_ratio );

		$too_big = $tool->execute(
			array(
				'scene_id'   => $scene_id,
				'resolution' => '10000x5000',
			),
			$this->ctx()
		);
		$this->assertWPError( $too_big );
	}

	/**
	 * Check + cancel job round-trip.
	 */
	public function test_check_and_cancel_job() {
		$scene_id = $this->create_scene();
		$render   = new WP_MCP_AI_Tool_Arch_Render_Walkthrough_Frames();
		$res      = $render->execute( array( 'scene_id' => $scene_id ), $this->ctx() );
		$this->assertTrue( $res['success'] );
		$job_id = (int) $res['job_id'];

		$check = new WP_MCP_AI_Tool_Arch_Check_Render_Job();
		$got   = $check->execute( array( 'job_id' => $job_id ), $this->ctx() );
		$this->assertIsArray( $got );
		$this->assertSame( 'queued', $got['job']['status'] );

		$cancel = new WP_MCP_AI_Tool_Arch_Cancel_Render_Job();
		$c      = $cancel->execute( array( 'job_id' => $job_id ), $this->ctx() );
		$this->assertTrue( $c['success'] );
		$this->assertTrue( $c['cancelled'] );
		$this->assertSame( 'cancelled', $c['job']['status'] );

		// Re-cancel is a no-op.
		$c2 = $cancel->execute( array( 'job_id' => $job_id ), $this->ctx() );
		$this->assertFalse( $c2['cancelled'] );
	}
}
