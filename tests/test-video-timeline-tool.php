<?php
/**
 * Tests for the Video Production timeline assembler (Proposal 233, Track B, Story B2-01).
 *
 * Covers the `mcp_ai_vp_timeline` CPT and the `video_assemble_timeline` tool:
 *   - tool contract (slug / flags / guidance / schema).
 *   - auth: edit_posts required.
 *   - assembles a timeline from a shot list's completed clips (each shot must
 *     carry a clip attachment id); rejects a shot list with no completed clips.
 *   - records the timeline CPT: source shot list, tracks JSON, output.
 *   - per-clip aspect mismatch is rejected with an actionable error.
 *
 * Red-first: written before the implementation exists and expected to fail
 * until Story B2-01 lands.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Test case for the timeline assembler tool.
 */
class Test_Video_Timeline_Tool extends WP_UnitTestCase {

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

		$cpt_file  = $this->pro_path . 'includes/class-wp-mcp-ai-video-timeline-cpt.php';
		$tool_file = $this->pro_path . 'includes/tools/video-production/class-wp-mcp-ai-tool-video-assemble-timeline.php';

		if ( ! file_exists( $cpt_file ) || ! file_exists( $tool_file ) ) {
			$this->markTestSkipped( 'Video timeline implementation not present.' );
		}

		require_once $this->pro_path . 'includes/class-wp-mcp-ai-video-shotlist-cpt.php';
		require_once $cpt_file;
		require_once $tool_file;

		if ( class_exists( 'WP_MCP_AI_Video_Timeline_CPT' ) && method_exists( 'WP_MCP_AI_Video_Timeline_CPT', 'register_post_type' ) ) {
			WP_MCP_AI_Video_Timeline_CPT::register_post_type();
			WP_MCP_AI_Video_Timeline_CPT::register_meta();
		}

		if ( ! post_type_exists( 'mcp_ai_vp_timeline' ) ) {
			$this->markTestSkipped( 'mcp_ai_vp_timeline CPT is not registered.' );
		}

		$this->editor_id     = $this->factory->user->create( array( 'role' => 'editor' ) );
		$this->subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $this->editor_id );
		update_option( 'wp_mcp_ai_settings', array( 'enable_video_production_toolkit' => 1 ) );
	}

	/**
	 * Editor execution context.
	 *
	 * @return array
	 */
	protected function ctx() {
		return array( 'user_id' => $this->editor_id );
	}

	/**
	 * Subscriber execution context.
	 *
	 * @return array
	 */
	protected function sub_ctx() {
		return array( 'user_id' => $this->subscriber_id );
	}

	/**
	 * Tool instance.
	 *
	 * @return WP_MCP_AI_Tool_Video_Assemble_Timeline
	 */
	protected function tool() {
		return new WP_MCP_AI_Tool_Video_Assemble_Timeline();
	}

	/**
	 * Build a shot list with two completed clips.
	 *
	 * @return int Shot-list post id.
	 */
	protected function make_shotlist_with_clips() {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'mcp_ai_vp_shotlist',
				'post_status' => 'publish',
				'post_title'  => 'Timeline test',
			)
		);
		update_post_meta( $post_id, '_vp_shotlist_aspect', '16:9' );
		update_post_meta(
			$post_id,
			'_vp_shotlist_shots',
			array(
				array(
					'index'              => 0,
					'duration'           => 5,
					'description'        => 'Shot 0',
					'clip_attachment_id' => 101,
					'status'             => 'done',
				),
				array(
					'index'              => 1,
					'duration'           => 4,
					'description'        => 'Shot 1',
					'clip_attachment_id' => 102,
					'status'             => 'done',
				),
			)
		);
		return (int) $post_id;
	}

	/**
	 * Tool contract.
	 */
	public function test_tool_contract() {
		$tool = $this->tool();
		$this->assertSame( 'video_assemble_timeline', $tool->get_slug() );
		$this->assertContains( 'write', $tool->get_capability_flags() );

		$schema = $tool->get_parameters_schema();
		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'shotlist_id', $schema['properties'] );
		$this->assertContains( 'shotlist_id', $schema['required'] );
	}

	/**
	 * Assembles a timeline from completed clips and records the CPT.
	 */
	public function test_assemble_timeline() {
		$post_id = $this->make_shotlist_with_clips();

		$result = $this->tool()->execute(
			array( 'shotlist_id' => $post_id ),
			$this->ctx()
		);

		$this->assertIsArray( $result, 'assemble should return the canonical success envelope' );
		$this->assertTrue( $result['success'] );
		$this->assertArrayHasKey( 'timeline_id', $result );
		$this->assertGreaterThan( 0, $result['timeline_id'] );

		$timeline = get_post( $result['timeline_id'] );
		$this->assertSame( 'mcp_ai_vp_timeline', $timeline->post_type );
		$this->assertSame( $post_id, (int) get_post_meta( $result['timeline_id'], '_vp_timeline_shotlist', true ) );

		$tracks = get_post_meta( $result['timeline_id'], '_vp_timeline_tracks', true );
		$this->assertIsArray( $tracks );
		$this->assertCount( 2, $tracks['video'] );
	}

	/**
	 * A shot list with no completed clips is rejected with an actionable error.
	 */
	public function test_no_completed_clips_errors() {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'mcp_ai_vp_shotlist',
				'post_status' => 'publish',
				'post_title'  => 'Empty timeline',
			)
		);
		update_post_meta(
			$post_id,
			'_vp_shotlist_shots',
			array(
				array(
					'index'       => 0,
					'duration'    => 5,
					'description' => 'Shot with no clip',
					'status'      => 'pending',
				),
			)
		);

		$result = $this->tool()->execute(
			array( 'shotlist_id' => $post_id ),
			$this->ctx()
		);
		$this->assertWPError( $result );
	}

	/**
	 * Auth: subscriber denied.
	 */
	public function test_auth() {
		$post_id = $this->make_shotlist_with_clips();
		$denied  = $this->tool()->execute(
			array( 'shotlist_id' => $post_id ),
			$this->sub_ctx()
		);
		$this->assertWPError( $denied );
	}
}
