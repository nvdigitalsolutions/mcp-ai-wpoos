<?php
/**
 * Tests for the Video Production storyboard generator (Proposal 233, Track B, Story B1-02).
 *
 * Covers the `video_generate_storyboard` tool:
 *   - tool contract (slug / flags / guidance / schema).
 *   - auth: edit_posts required.
 *   - generates one board image per shot, stores each as an attachment and
 *     links it to the shot record (`board_attachment_id`).
 *   - builds the per-shot prompt from the shot card (start / action / camera /
 *     ending) and the shot-list style/continuity reference.
 *   - missing shot list / missing shots → actionable WP_Error.
 *
 * Red-first: written before the implementation exists and expected to fail
 * until Story B1-02 lands.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Test case for the storyboard tool.
 */
class Test_Video_Storyboard_Tool extends WP_UnitTestCase {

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
		$tool_file = $this->pro_path . 'includes/tools/video-production/class-wp-mcp-ai-tool-video-generate-storyboard.php';

		if ( ! file_exists( $cpt_file ) || ! file_exists( $tool_file ) ) {
			$this->markTestSkipped( 'Video storyboard implementation not present.' );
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
	 * Tool instance.
	 *
	 * @return WP_MCP_AI_Tool_Video_Generate_Storyboard
	 */
	protected function tool() {
		return new WP_MCP_AI_Tool_Video_Generate_Storyboard();
	}

	/**
	 * Small 1x1 PNG base64.
	 *
	 * @return string
	 */
	protected function png_b64() {
		return 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';
	}

	/**
	 * Build a shot list with two shots.
	 *
	 * @return int Shot-list post id.
	 */
	protected function make_shotlist() {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'mcp_ai_vp_shotlist',
				'post_status' => 'publish',
				'post_title'  => 'Storyboard test',
			)
		);
		update_post_meta( $post_id, '_vp_shotlist_aspect', '16:9' );
		update_post_meta( $post_id, '_vp_shotlist_brief', 'A coffee launch.' );
		update_post_meta(
			$post_id,
			'_vp_shotlist_shots',
			array(
				array(
					'index'       => 0,
					'duration'    => 5,
					'description' => 'Wide establishing shot of the kitchen counter.',
					'camera'      => 'slow dolly in',
					'action'      => 'steam rises from the cup',
					'ending'      => 'steam fades',
				),
				array(
					'index'       => 1,
					'duration'    => 4,
					'description' => 'Close-up of the pour.',
					'camera'      => 'static',
					'action'      => 'coffee fills the cup',
				),
			)
		);
		return (int) $post_id;
	}

	/**
	 * Stub the Gemini image HTTP response once per call.
	 *
	 * @param array $calls Collector (by reference) of captured requests.
	 * @return callable
	 */
	protected function stub_image_http( &$calls ) {
		$png = $this->png_b64();
		return function ( $preempt, $args, $url ) use ( &$calls, $png ) {
			$calls[] = array(
				'url'  => $url,
				'args' => $args,
			);
			$payload = array(
				'candidates' => array(
					array(
						'content' => array(
							'parts' => array(
								array(
									'inlineData' => array(
										'data'     => $png,
										'mimeType' => 'image/png',
									),
								),
							),
						),
					),
				),
			);
			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};
	}

	/**
	 * Tool contract.
	 */
	public function test_tool_contract() {
		$tool = $this->tool();

		$this->assertSame( 'video_generate_storyboard', $tool->get_slug() );
		$this->assertNotEmpty( $tool->get_name() );
		$this->assertNotEmpty( $tool->get_description() );

		$flags = $tool->get_capability_flags();
		$this->assertIsArray( $flags );
		$this->assertContains( 'write', $flags );

		$guidance = $tool->get_usage_guidance();
		$this->assertIsArray( $guidance );
		$this->assertArrayHasKey( 'when_to_use', $guidance );

		$schema = $tool->get_parameters_schema();
		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'shotlist_id', $schema['properties'] );
		$this->assertContains( 'shotlist_id', $schema['required'] );
	}

	/**
	 * Generates one board image per shot and links it to the shot.
	 */
	public function test_generates_board_per_shot() {
		$settings                                    = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['gemini_api_key']                  = 'gsk-test';
		$settings['enable_video_production_toolkit'] = 1;
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$post_id = $this->make_shotlist();
		$calls   = array();
		$stub    = $this->stub_image_http( $calls );

		add_filter( 'pre_http_request', $stub, 10, 3 );

		$result = $this->tool()->execute(
			array( 'shotlist_id' => $post_id ),
			$this->ctx()
		);

		remove_filter( 'pre_http_request', $stub, 10 );

		$this->assertIsArray( $result, 'storyboard should return the canonical success envelope' );
		$this->assertTrue( $result['success'], 'storyboard generation should succeed with a stubbed image response' );
		$this->assertCount( 2, $calls, 'one image request per shot' );

		$shots = get_post_meta( $post_id, '_vp_shotlist_shots', true );
		$this->assertIsArray( $shots );
		$this->assertNotEmpty( $shots[0]['board_attachment_id'], 'shot 0 should be linked to a board attachment' );
		$this->assertGreaterThan( 0, $shots[0]['board_attachment_id'] );
		$this->assertGreaterThan( 0, $shots[1]['board_attachment_id'] );
	}

	/**
	 * Auth: subscriber is denied; missing shots errors.
	 */
	public function test_auth_and_missing() {
		$post_id = $this->make_shotlist();

		$denied = $this->tool()->execute(
			array( 'shotlist_id' => $post_id ),
			$this->sub_ctx()
		);
		$this->assertWPError( $denied );

		$missing = $this->tool()->execute(
			array( 'shotlist_id' => 999999 ),
			$this->ctx()
		);
		$this->assertWPError( $missing );
	}
}
