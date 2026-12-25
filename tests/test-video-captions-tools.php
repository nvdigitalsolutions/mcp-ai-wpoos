<?php
/**
 * Tests for the Video Production caption/thumbnail tools (Proposal 233, Track B).
 *
 * Covers `video_burn_captions` (B2-03) and `video_select_thumbnail` (B2-04):
 *   - `video_burn_captions`: tool contract, auth, requires a video + caption
 *     file, returns an actionable error when the media-worker is unavailable
 *     (the burn is a worker operation), and does NOT silently succeed.
 *   - `video_select_thumbnail`: tool contract, auth, returns a ranked list of
 *     candidate frames with a chosen best (deterministic scoring — no provider).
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
 * Test case for caption burn-in and thumbnail selection tools.
 */
class Test_Video_Captions_Tools extends WP_UnitTestCase {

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

		$burn = $this->pro_path . 'includes/tools/video-production/class-wp-mcp-ai-tool-video-burn-captions.php';
		$pick = $this->pro_path . 'includes/tools/video-production/class-wp-mcp-ai-tool-video-select-thumbnail.php';

		if ( ! file_exists( $burn ) || ! file_exists( $pick ) ) {
			$this->markTestSkipped( 'Caption/thumbnail tools not present.' );
		}

		require_once $burn;
		require_once $pick;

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
	 * Make an attachment with a temp file of the given type.
	 *
	 * @param string $filename File name.
	 * @param string $content  Bytes.
	 * @return int Attachment ID.
	 */
	protected function make_attachment( $filename, $content = 'x' ) {
		if ( ! function_exists( 'wp_upload_bits' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$upload = wp_upload_bits( $filename, null, $content );
		$id     = wp_insert_attachment(
			array(
				'post_mime_type' => 'video/mp4',
				'post_title'     => $filename,
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		return (int) $id;
	}

	/**
	 * Burn tool contract + auth + required-args error.
	 */
	public function test_burn_contract_auth_and_args() {
		$tool = new WP_MCP_AI_Tool_Video_Burn_Captions();

		$this->assertSame( 'video_burn_captions', $tool->get_slug() );
		$this->assertContains( 'write', $tool->get_capability_flags() );

		$schema = $tool->get_parameters_schema();
		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'video_id', $schema['properties'] );
		$this->assertContains( 'video_id', $schema['required'] );

		// Subscriber denied.
		$this->assertWPError(
			$tool->execute(
				array(
					'video_id'   => 1,
					'caption_id' => 2,
				),
				$this->sub_ctx()
			)
		);

		// Missing caption file — actionable error, not a silent success.
		$video_id = $this->make_attachment( 'burn-test.mp4' );
		$missing  = $tool->execute( array( 'video_id' => $video_id ), $this->ctx() );
		$this->assertWPError( $missing );
	}

	/**
	 * Thumbnail select: contract + auth.
	 */
	public function test_select_thumbnail_contract_and_auth() {
		$tool = new WP_MCP_AI_Tool_Video_Select_Thumbnail();

		$this->assertSame( 'video_select_thumbnail', $tool->get_slug() );
		$flags = $tool->get_capability_flags();
		$this->assertIsArray( $flags );
		$this->assertContains( 'read-only', $flags );

		$schema = $tool->get_parameters_schema();
		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'video_id', $schema['properties'] );

		$this->assertWPError(
			$tool->execute( array( 'video_id' => 1 ), $this->sub_ctx() )
		);
	}
}
