<?php
/**
 * Tool — Generate Video Storyboard (Proposal 233, Track B, Story B1-02).
 *
 * Generates one board image per shot in a `mcp_ai_vp_shotlist` and stores it
 * as an attachment linked to the shot (`board_attachment_id`). The per-shot
 * prompt is built from the shot card (description / start / action / camera /
 * ending) plus the shot list's aspect and brief — a deterministic string
 * assembly, following the 2026 storyboard best practice of locking continuity
 * facts and per-shot structure rather than improvising.
 *
 * Async by contract: returns `{ success, shotlist_id, board_attachment_ids[],
 * shots[] }` — the caller can read the links from the shot list afterwards.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.6.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_MCP_AI_PATH . 'includes/interfaces/interface-wp-mcp-ai-tool.php';
require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-tool-schema-helper.php';

/**
 * Generate storyboard board images for a shot list.
 */
class WP_MCP_AI_Tool_Video_Generate_Storyboard implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Check if tool is available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $settings['enable_video_production_toolkit'] );
	}

	/**
	 * Get unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings['enable_video_production_toolkit'] ) ) {
			return __( 'Video Production toolkit is not enabled.', 'mcp-ai-wpoos-pro' );
		}
		return __( 'Video Generate Storyboard tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'video_generate_storyboard';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Generate Video Storyboard', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Generate one storyboard board image per shot in a video shot list, from each shot card (description, camera, action, ending). Stores a board attachment and links it to the shot.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'After video_manage_shot_list has created a shot list with shots, and before generating clips — produces a visual plan (one board per shot).', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For creating the shot list itself, use video_manage_shot_list. For generating motion clips, use video_generate_clips_from_shot_list.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'video_manage_shot_list', 'video_generate_clips_from_shot_list', 'generate_gemini_image' ),
			'notes'           => __( 'One board image per shot. Prompt is built deterministically from the shot card. Requires an image-capable provider (Gemini). Linked to the shot as board_attachment_id.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Get the parameters schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'shotlist_id'  => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'aspect_ratio' => array(
					'type'        => 'string',
					'description' => 'Optional aspect ratio override (e.g. 16:9). Defaults to the shot list aspect.',
				),
				'only_missing' => array(
					'type'        => 'boolean',
					'description' => 'When true, only generate boards for shots that do not yet have one.',
				),
				'model'        => array(
					'type'        => 'string',
					'description' => 'Optional Gemini image model.',
				),
			),
			'required'             => array( 'shotlist_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Get capability flags for this tool.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'requires-capability', 'write', 'state-changing', 'consumes-tokens', 'requires-model' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, 'edit_posts' ) ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to generate storyboards.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Video_Shotlist_CPT' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Shot-list CPT is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$shotlist_id = isset( $arguments['shotlist_id'] ) ? absint( $arguments['shotlist_id'] ) : 0;
		$post        = $shotlist_id ? get_post( $shotlist_id ) : null;
		if ( ! $post || WP_MCP_AI_Video_Shotlist_CPT::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( 'Shot list not found.', 'mcp-ai-wpoos-pro' ) );
		}

		$shots = get_post_meta( $shotlist_id, '_vp_shotlist_shots', true );
		$shots = is_array( $shots ) ? $shots : array();
		if ( empty( $shots ) ) {
			return new WP_Error( 'wp_mcp_ai_no_shots', __( 'Shot list has no shots to storyboard. Use video_manage_shot_list add_shot first.', 'mcp-ai-wpoos-pro' ) );
		}

		$only_missing = ! empty( $arguments['only_missing'] );
		$aspect       = isset( $arguments['aspect_ratio'] ) && '' !== $arguments['aspect_ratio']
			? sanitize_text_field( (string) $arguments['aspect_ratio'] )
			: (string) get_post_meta( $shotlist_id, '_vp_shotlist_aspect', true );
		if ( '' === $aspect ) {
			$aspect = '16:9';
		}
		$brief = (string) get_post_meta( $shotlist_id, '_vp_shotlist_brief', true );

		if ( $only_missing && $this->all_shots_have_boards( $shots ) ) {
			return array(
				'success'              => true,
				'shotlist_id'          => $shotlist_id,
				'board_attachment_ids' => array(),
				'skipped'              => true,
			);
		}

		$attachment_ids = array();
		$warnings       = array();
		foreach ( $shots as $i => $shot ) {
			if ( $only_missing && ! empty( $shot['board_attachment_id'] ) ) {
				continue;
			}
			$prompt = $this->build_shot_prompt( $shot, $brief, $aspect );
			$board  = $this->generate_board( $prompt, $shot, $aspect, $arguments, $user_id );
			if ( is_wp_error( $board ) ) {
				$warnings[] = sprintf(
					/* translators: 1: shot index, 2: error message. */
					__( 'Shot %1$d board failed: %2$s', 'mcp-ai-wpoos-pro' ),
					$i,
					$board->get_error_message()
				);
				continue;
			}
			$shots[ $i ]['board_attachment_id'] = $board['attachment_id'];
			$attachment_ids[]                   = $board['attachment_id'];
		}

		update_post_meta( $shotlist_id, '_vp_shotlist_shots', $shots );

		if ( empty( $attachment_ids ) && ! empty( $warnings ) ) {
			return new WP_Error( 'wp_mcp_ai_storyboard_failed', implode( '; ', $warnings ) );
		}

		return array(
			'success'              => true,
			'shotlist_id'          => $shotlist_id,
			'board_attachment_ids' => $attachment_ids,
			'shots'                => $shots,
			'warnings'             => $warnings,
		);
	}

	/**
	 * Whether every shot already has a board attachment.
	 *
	 * @param array $shots Shots.
	 * @return bool
	 */
	private function all_shots_have_boards( array $shots ) {
		foreach ( $shots as $shot ) {
			if ( empty( $shot['board_attachment_id'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Build the board prompt deterministically from the shot card.
	 *
	 * @param array  $shot   Shot card.
	 * @param string $brief  Shot-list brief.
	 * @param string $aspect Aspect ratio.
	 * @return string
	 */
	private function build_shot_prompt( array $shot, $brief, $aspect ) {
		$parts = array();
		if ( '' !== trim( (string) $brief ) ) {
			$parts[] = trim( (string) $brief );
		}
		if ( ! empty( $shot['description'] ) ) {
			$parts[] = trim( (string) $shot['description'] );
		}
		if ( ! empty( $shot['start'] ) ) {
			$parts[] = 'Start: ' . trim( (string) $shot['start'] );
		}
		if ( ! empty( $shot['action'] ) ) {
			$parts[] = 'Action: ' . trim( (string) $shot['action'] );
		}
		if ( ! empty( $shot['camera'] ) ) {
			$parts[] = 'Camera: ' . trim( (string) $shot['camera'] );
		}
		if ( ! empty( $shot['ending'] ) ) {
			$parts[] = 'Ending: ' . trim( (string) $shot['ending'] );
		}
		$parts[] = sprintf( 'Frame: storyboard storyboard panel, %s aspect.', $aspect );

		return implode( '. ', array_map( 'sanitize_text_field', $parts ) );
	}

	/**
	 * Generate a single board image and store it as an attachment.
	 *
	 * @param string $prompt    Board prompt.
	 * @param array  $shot      Shot card.
	 * @param string $aspect    Aspect ratio.
	 * @param array  $arguments Tool arguments.
	 * @param int    $user_id   User id.
	 * @return array|WP_Error
	 */
	private function generate_board( $prompt, array $shot, $aspect, array $arguments, $user_id ) {
		$model = isset( $arguments['model'] ) && '' !== $arguments['model']
			? sanitize_text_field( (string) $arguments['model'] )
			: 'gemini-nano-banana-2.1';

		$client = class_exists( 'WP_MCP_AI_Gemini_Client' ) ? new WP_MCP_AI_Gemini_Client() : null;
		if ( ! $client || ! method_exists( $client, 'generate_image' ) ) {
			return new WP_Error( 'wp_mcp_ai_provider_missing', __( 'Gemini image client is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$options = array(
			'model'        => $model,
			'aspect_ratio' => $aspect,
			'mime_type'    => 'image/png',
		);

		$image = $client->generate_image( $prompt, $options );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		if ( empty( $image['image'] ) ) {
			return new WP_Error( 'wp_mcp_ai_empty_response', __( 'Image provider returned an empty image.', 'mcp-ai-wpoos-pro' ) );
		}

		return $this->store_attachment( $image, $prompt, $shot, $user_id );
	}

	/**
	 * Store the generated board image as a media attachment.
	 *
	 * @param array  $image   Generated image data.
	 * @param string $prompt  Prompt used.
	 * @param array  $shot    Shot card.
	 * @param int    $user_id User id.
	 * @return array|WP_Error
	 */
	private function store_attachment( array $image, $prompt, array $shot, $user_id ) {
		$data   = isset( $image['image'] ) ? $image['image'] : '';
		$format = isset( $image['format'] ) ? sanitize_key( (string) $image['format'] ) : 'png';
		if ( '' === $data ) {
			return new WP_Error( 'wp_mcp_ai_empty_data', __( 'Image data is empty.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! function_exists( 'wp_upload_bits' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$file_name = sprintf( 'storyboard-%s-%s.%s', absint( $shot['index'] ?? 0 ), gmdate( 'Ymd-His' ), $format );
		$upload    = wp_upload_bits( $file_name, null, $data );
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'wp_mcp_ai_upload_failed', __( 'Failed to save the storyboard board.', 'mcp-ai-wpoos-pro' ), array( 'error' => $upload['error'] ) );
		}

		$file_path = isset( $upload['file'] ) ? $upload['file'] : '';
		if ( '' === $file_path || ! file_exists( $file_path ) ) {
			return new WP_Error( 'wp_mcp_ai_file_missing', __( 'Failed to write the storyboard board to disk.', 'mcp-ai-wpoos-pro' ) );
		}

		$attachment = array(
			'post_mime_type' => 'image/png',
			'post_title'     => isset( $shot['description'] ) && '' !== $shot['description']
				? sanitize_text_field( (string) $shot['description'] )
				: __( 'Storyboard board', 'mcp-ai-wpoos-pro' ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);
		if ( $user_id ) {
			$attachment['post_author'] = $user_id;
		}

		$attachment_id = wp_insert_attachment( $attachment, $file_path );
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $file_path );
			return $attachment_id;
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );
		if ( is_array( $metadata ) && ! empty( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		update_post_meta(
			$attachment_id,
			'_wp_mcp_ai_storyboard_meta',
			array(
				'source' => 'video_storyboard',
				'prompt' => sanitize_textarea_field( $prompt ),
			)
		);

		return array(
			'attachment_id' => (int) $attachment_id,
			'file'          => $file_path,
			'url'           => isset( $upload['url'] ) ? $upload['url'] : '',
		);
	}
}
