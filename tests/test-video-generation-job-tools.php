<?php
/**
 * Tests for the Video Production generation-job tools (Proposal 233, Track B, B2-05/B2-06).
 *
 * Covers the `mcp_ai_vp_job` CPT and two tools:
 *   - `video_generate_clips_from_shot_list`: submits one job per shot that has
 *     not yet been generated, persists a `mcp_ai_vp_job` record per shot, returns
 *     job ids; idempotent (re-submit returns the existing active job).
 *   - `video_check_generation_job`: reads a job by id (or by shot list) and
 *     returns its status / clip attachment / error; can cancel.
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
 * Test case for the generation-job tools.
 */
class Test_Video_Generation_Job_Tools extends WP_UnitTestCase {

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
	 * Subscriber user id.
	 *
	 * @var int
	 */
	protected $subscriber_id = 0;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->pro_path = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH
			: dirname( __DIR__ ) . '/addons/pro/';

		$cpt = $this->pro_path . 'includes/class-wp-mcp-ai-video-job-cpt.php';
		$gen = $this->pro_path . 'includes/tools/video-production/class-wp-mcp-ai-tool-video-generate-clips-from-shot-list.php';
		$chk = $this->pro_path . 'includes/tools/video-production/class-wp-mcp-ai-tool-video-check-generation-job.php';

		if ( ! file_exists( $cpt ) || ! file_exists( $gen ) || ! file_exists( $chk ) ) {
			$this->markTestSkipped( 'Generation-job implementation not present.' );
		}

		require_once $this->pro_path . 'includes/class-wp-mcp-ai-video-shotlist-cpt.php';
		require_once $cpt;
		require_once $gen;
		require_once $chk;

		if ( class_exists( 'WP_MCP_AI_Video_Job_CPT' ) && method_exists( 'WP_MCP_AI_Video_Job_CPT', 'register_post_type' ) ) {
			WP_MCP_AI_Video_Job_CPT::register_post_type();
			WP_MCP_AI_Video_Job_CPT::register_meta();
		}

		if ( ! post_type_exists( 'mcp_ai_vp_job' ) ) {
			$this->markTestSkipped( 'mcp_ai_vp_job CPT is not registered.' );
		}

		$this->editor_id     = $this->factory->user->create( array( 'role' => 'editor' ) );
		$this->subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $this->editor_id );
		update_option( 'wp_mcp_ai_settings', array( 'enable_video_production_toolkit' => 1 ) );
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
	 * Subscriber context.
	 *
	 * @return array
	 */
	protected function sub_ctx() {
		return array( 'user_id' => $this->subscriber_id );
	}

	/**
	 * Build a shot list with two shots (no clips yet).
	 *
	 * @return int Shot-list post id.
	 */
	protected function make_shotlist() {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'mcp_ai_vp_shotlist',
				'post_status' => 'publish',
				'post_title'  => 'Generation job test',
			)
		);
		update_post_meta(
			$post_id,
			'_vp_shotlist_shots',
			array(
				array(
					'index'       => 0,
					'duration'    => 5,
					'description' => 'Shot 0',
					'model_hint'  => 'veo-3.1',
				),
				array(
					'index'       => 1,
					'duration'    => 4,
					'description' => 'Shot 1',
					'model_hint'  => 'veo-3.1',
				),
			)
		);
		return (int) $post_id;
	}

	/**
	 * Generate creates one job per shot and is idempotent on re-submit.
	 */
	public function test_generate_jobs_idempotent() {
		$shotlist_id = $this->make_shotlist();
		$tool        = new WP_MCP_AI_Tool_Video_Generate_Clips_From_Shot_List();

		$first = $tool->execute( array( 'shotlist_id' => $shotlist_id ), $this->ctx() );
		$this->assertIsArray( $first );
		$this->assertTrue( $first['success'] );
		$this->assertCount( 2, $first['job_ids'] );

		$second = $tool->execute( array( 'shotlist_id' => $shotlist_id ), $this->ctx() );
		$this->assertTrue( $second['success'] );
		$this->assertSame( $first['job_ids'], $second['job_ids'], 're-submitting active shots returns the existing jobs' );
	}

	/**
	 * Check a job: status + read the job record.
	 */
	public function test_check_job() {
		$shotlist_id = $this->make_shotlist();
		$gen         = new WP_MCP_AI_Tool_Video_Generate_Clips_From_Shot_List();
		$gen_out     = $gen->execute( array( 'shotlist_id' => $shotlist_id ), $this->ctx() );

		$job_id = $gen_out['job_ids'][0];

		$check = new WP_MCP_AI_Tool_Video_Check_Generation_Job();
		$got   = $check->execute( array( 'job_id' => $job_id ), $this->ctx() );

		$this->assertIsArray( $got );
		$this->assertTrue( $got['success'] );
		$this->assertArrayHasKey( 'job', $got );
		$this->assertArrayHasKey( 'status', $got['job'] );
		$this->assertArrayHasKey( 'shot_index', $got['job'] );
	}

	/**
	 * Auth: subscriber denied.
	 */
	public function test_auth() {
		$shotlist_id = $this->make_shotlist();
		$gen         = new WP_MCP_AI_Tool_Video_Generate_Clips_From_Shot_List();

		$denied = $gen->execute( array( 'shotlist_id' => $shotlist_id ), $this->sub_ctx() );
		$this->assertWPError( $denied );
	}
}
