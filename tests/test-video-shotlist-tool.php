<?php
/**
 * Tests for the Video Production shot-list (Proposal 233, Track B, Story B1-01).
 *
 * Covers the `mcp_ai_vp_shotlist` CPT and the `video_manage_shot_list` tool:
 *   - CPT registered (when the Video Production toolkit is enabled).
 *   - Tool slug / capability flags / usage guidance / schema contract.
 *   - CRUD round-trip: create → list → get → add_shot → update → remove_shot.
 *   - Auth: edit_posts required; unknown action rejected.
 *   - Constraint wiring: a shot duration outside the 141 registry range is
 *     clamped and reported, not fatally rejected (LiteLLM drop_params style).
 *   - Idempotency: re-create with the same idempotency key returns the same post.
 *
 * Red-first: this file is written before the implementation exists and is
 * expected to fail until Story B1-01 lands.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Test case for the Video Production shot-list tool.
 */
class Test_Video_Shotlist_Tool extends WP_UnitTestCase {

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

		$cpt_file  = $this->pro_path . 'includes/class-wp-mcp-ai-video-shotlist-cpt.php';
		$tool_file = $this->pro_path . 'includes/tools/video-production/class-wp-mcp-ai-tool-video-manage-shot-list.php';

		if ( ! file_exists( $cpt_file ) || ! file_exists( $tool_file ) ) {
			$this->markTestSkipped( 'Video shot-list implementation not present.' );
		}

		require_once $cpt_file;
		require_once $tool_file;

		if ( class_exists( 'WP_MCP_AI_Video_Shotlist_CPT' ) && method_exists( 'WP_MCP_AI_Video_Shotlist_CPT', 'register_post_type' ) ) {
			WP_MCP_AI_Video_Shotlist_CPT::register_post_type();
			WP_MCP_AI_Video_Shotlist_CPT::register_meta();
		}

		if ( ! post_type_exists( 'mcp_ai_vp_shotlist' ) ) {
			$this->markTestSkipped( 'mcp_ai_vp_shotlist CPT is not registered.' );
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
	 * Build a new tool instance.
	 *
	 * @return WP_MCP_AI_Tool_Video_Manage_Shot_List
	 */
	protected function tool() {
		return new WP_MCP_AI_Tool_Video_Manage_Shot_List();
	}

	/**
	 * Tool contract: slug, flags, guidance, schema.
	 */
	public function test_tool_contract() {
		$tool = $this->tool();

		$this->assertSame( 'video_manage_shot_list', $tool->get_slug() );
		$this->assertNotEmpty( $tool->get_name() );
		$this->assertNotEmpty( $tool->get_description() );

		$flags = $tool->get_capability_flags();
		$this->assertIsArray( $flags );
		// A literal array is declared (a base-inherited array is invisible to the catalogue).
		$this->assertContains( 'write', $flags );
		$this->assertContains( 'pro', $flags );

		$guidance = $tool->get_usage_guidance();
		$this->assertIsArray( $guidance );
		$this->assertArrayHasKey( 'when_to_use', $guidance );
		$this->assertArrayHasKey( 'when_not_to_use', $guidance );
		$this->assertArrayHasKey( 'related_tools', $guidance );
		$this->assertArrayHasKey( 'notes', $guidance );

		$schema = $tool->get_parameters_schema();
		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'properties', $schema );
		$this->assertArrayHasKey( 'action', $schema['properties'] );
		$this->assertContains( 'action', $schema['required'] );
		$this->assertArrayHasKey( 'additionalProperties', $schema );
		$this->assertFalse( $schema['additionalProperties'] );
	}

	/**
	 * Create → list → get round-trip.
	 */
	public function test_create_list_get() {
		$tool = $this->tool();

		$created = $tool->execute(
			array(
				'action' => 'create',
				'title'  => 'Product launch video',
				'brief'  => 'A 20-second product launch for the new coffee machine.',
				'aspect' => '16:9',
			),
			$this->ctx()
		);

		$this->assertIsArray( $created, 'create should return the canonical success envelope' );
		$this->assertTrue( $created['success'] );
		$this->assertArrayHasKey( 'shotlist_id', $created );
		$this->assertGreaterThan( 0, $created['shotlist_id'] );

		$list = $tool->execute( array( 'action' => 'list' ), $this->ctx() );
		$this->assertIsArray( $list );
		$this->assertTrue( $list['success'] );
		$this->assertGreaterThanOrEqual( 1, $list['count'] );

		$got = $tool->execute(
			array(
				'action'      => 'get',
				'shotlist_id' => $created['shotlist_id'],
			),
			$this->ctx()
		);
		$this->assertIsArray( $got );
		$this->assertTrue( $got['success'] );
		$this->assertSame( 'Product launch video', $got['shotlist']['title'] );
		$this->assertSame( '16:9', $got['shotlist']['aspect'] );
		$this->assertSame( 0, count( $got['shotlist']['shots'] ) );
	}

	/**
	 * Add a shot card, then update the shot list title, then remove the shot.
	 */
	public function test_shot_crud() {
		$tool = $this->tool();

		$created = $tool->execute(
			array(
				'action' => 'create',
				'title'  => 'Shot list CRUD',
				'brief'  => 'Two shots.',
			),
			$this->ctx()
		);
		$id      = $created['shotlist_id'];

		$added = $tool->execute(
			array(
				'action'      => 'add_shot',
				'shotlist_id' => $id,
				'shot'        => array(
					'description' => 'Wide establishing shot of the kitchen counter.',
					'duration'    => 5,
					'camera'      => 'slow dolly in',
					'action'      => 'steam rises from the cup',
					'ending'      => 'steam fades',
					'audio_plan'  => 'ambient kitchen',
				),
			),
			$this->ctx()
		);
		$this->assertIsArray( $added );
		$this->assertTrue( $added['success'] );
		$this->assertCount( 1, $added['shotlist']['shots'] );
		$this->assertSame( 5, $added['shotlist']['shots'][0]['duration'] );
		$this->assertSame( 'slow dolly in', $added['shotlist']['shots'][0]['camera'] );

		$updated = $tool->execute(
			array(
				'action'      => 'update',
				'shotlist_id' => $id,
				'title'       => 'Renamed',
			),
			$this->ctx()
		);
		$this->assertIsArray( $updated );
		$this->assertTrue( $updated['success'] );
		$this->assertSame( 'Renamed', $updated['shotlist']['title'] );

		$removed = $tool->execute(
			array(
				'action'      => 'remove_shot',
				'shotlist_id' => $id,
				'shot_index'  => 0,
			),
			$this->ctx()
		);
		$this->assertIsArray( $removed );
		$this->assertTrue( $removed['success'] );
		$this->assertCount( 0, $removed['shotlist']['shots'] );
	}

	/**
	 * Constraint wiring: an out-of-range duration is clamped, not fatal.
	 */
	public function test_duration_clamped_to_model_range() {
		$tool = $this->tool();

		$created = $tool->execute(
			array(
				'action' => 'create',
				'title'  => 'Duration clamp',
				'brief'  => 'Model range clamping.',
			),
			$this->ctx()
		);
		$id      = $created['shotlist_id'];

		// Veo models clamp to a small max; pick an absurd duration.
		$added = $tool->execute(
			array(
				'action'      => 'add_shot',
				'shotlist_id' => $id,
				'shot'        => array(
					'description' => 'Very long shot',
					'duration'    => 9999,
					'model_hint'  => 'veo-3.1',
				),
			),
			$this->ctx()
		);

		$this->assertIsArray( $added );
		$this->assertTrue( $added['success'], 'Out-of-range duration must not be fatal.' );
		$this->assertArrayHasKey( 'warnings', $added );
		$this->assertNotEmpty( $added['warnings'], 'Clamping should be reported in warnings.' );

		$shot_duration = $added['shotlist']['shots'][0]['duration'];
		$this->assertLessThan( 9999, $shot_duration, 'Duration should be clamped to the model range.' );
	}

	/**
	 * Idempotency: re-create with the same key returns the same shot list.
	 */
	public function test_create_is_idempotent() {
		$tool = $this->tool();

		$args = array(
			'action'          => 'create',
			'title'           => 'Idempotent shot list',
			'brief'           => 'Same brief.',
			'idempotency_key' => 'shotlist-key-001',
		);

		$first  = $tool->execute( $args, $this->ctx() );
		$second = $tool->execute( $args, $this->ctx() );

		$this->assertTrue( $first['success'] );
		$this->assertTrue( $second['success'] );
		$this->assertSame( $first['shotlist_id'], $second['shotlist_id'] );
	}

	/**
	 * Auth: subscriber cannot manage shot lists; unknown action errors.
	 */
	public function test_auth_and_invalid_action() {
		$tool = $this->tool();

		$denied = $tool->execute(
			array(
				'action' => 'create',
				'title'  => 'Nope',
			),
			$this->sub_ctx()
		);
		$this->assertWPError( $denied );

		$bad = $tool->execute( array( 'action' => 'not-a-real-action' ), $this->ctx() );
		$this->assertWPError( $bad );
	}
}
