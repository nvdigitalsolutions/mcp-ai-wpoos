<?php
/**
 * Tool — Assemble Video Timeline (Proposal 233, Track B, Story B2-01).
 *
 * Builds a `mcp_ai_vp_timeline` record from a shot list's completed clips
 * (`clip_attachment_id` on each shot), optionally adds an audio track and a
 * caption track, and (when the media-worker sidecar is available) submits the
 * assembly to `POST /api/video/assemble`. Per-clip aspect is recorded so a
 * mismatched clip is rejected with an actionable error rather than silently
 * producing a corrupt concat.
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
 * Assemble a video timeline from a shot list.
 */
class WP_MCP_AI_Tool_Video_Assemble_Timeline implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return __( 'Video Assemble Timeline tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'video_assemble_timeline';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Assemble Video Timeline', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Build a timeline from a shot list\'s completed clips and (when the media-worker is available) assemble them into a final video. Records the timeline CPT with video/audio/caption tracks.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'After video_generate_clips_from_shot_list has completed clips for a shot list — join them in shot order into a deliverable video.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For joining two arbitrary videos, use merge_videos. For creating the shot list, use video_manage_shot_list.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'video_manage_shot_list', 'video_generate_clips_from_shot_list', 'merge_videos', 'generate_video_captions' ),
			'notes'           => __( 'Reads clip_attachment_id from each shot. Mismatched aspect ratios are rejected with an actionable error. Audio and caption tracks are optional.', 'mcp-ai-wpoos-pro' ),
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
				'shotlist_id'           => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'audio_attachment_id'   => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'caption_attachment_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'title'                 => array( 'type' => 'string' ),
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
		return array( 'pro', 'requires-capability', 'write', 'state-changing', 'external-service' );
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to assemble timelines.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Video_Shotlist_CPT' ) || ! class_exists( 'WP_MCP_AI_Video_Timeline_CPT' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Shot-list or timeline CPT is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$shotlist_id = isset( $arguments['shotlist_id'] ) ? absint( $arguments['shotlist_id'] ) : 0;
		$post        = $shotlist_id ? get_post( $shotlist_id ) : null;
		if ( ! $post || WP_MCP_AI_Video_Shotlist_CPT::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( 'Shot list not found.', 'mcp-ai-wpoos-pro' ) );
		}

		$shots = get_post_meta( $shotlist_id, '_vp_shotlist_shots', true );
		$shots = is_array( $shots ) ? $shots : array();
		if ( empty( $shots ) ) {
			return new WP_Error( 'wp_mcp_ai_no_shots', __( 'Shot list has no shots.', 'mcp-ai-wpoos-pro' ) );
		}

		// Collect completed clips in shot order.
		$clip_ids = array();
		$aspects  = array();
		foreach ( $shots as $shot ) {
			if ( ! empty( $shot['clip_attachment_id'] ) ) {
				$clip_ids[] = absint( $shot['clip_attachment_id'] );
				$aspects[]  = isset( $shot['aspect'] ) ? (string) $shot['aspect'] : '';
			}
		}
		if ( empty( $clip_ids ) ) {
			return new WP_Error(
				'wp_mcp_ai_no_clips',
				__( 'No completed clips on this shot list. Use video_generate_clips_from_shot_list first.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Aspect sanity: non-empty aspects must agree (an FFmpeg concat needs matching attributes).
		$distinct = array_values(
			array_unique(
				array_filter(
					$aspects,
					static function ( $a ) {
						return '' !== $a;
					}
				)
			)
		);
		if ( count( $distinct ) > 1 ) {
			return new WP_Error(
				'wp_mcp_ai_aspect_mismatch',
				sprintf(
					/* translators: %s: comma-separated aspect ratios. */
					__( 'Clips have mismatched aspect ratios (%s). Re-generate the odd shots with one aspect before assembling.', 'mcp-ai-wpoos-pro' ),
					implode( ', ', $distinct )
				)
			);
		}

		// Build the tracks.
		$audio_id   = isset( $arguments['audio_attachment_id'] ) ? absint( $arguments['audio_attachment_id'] ) : 0;
		$caption_id = isset( $arguments['caption_attachment_id'] ) ? absint( $arguments['caption_attachment_id'] ) : 0;
		$tracks     = array(
			'video'    => $clip_ids,
			'audio'    => $audio_id ? array( $audio_id ) : array(),
			'captions' => $caption_id ? array( 'attachment_id' => $caption_id ) : array(),
		);

		$title = isset( $arguments['title'] ) && '' !== $arguments['title']
			? sanitize_text_field( (string) $arguments['title'] )
			: sprintf(
				/* translators: %s: shot list title. */
				__( 'Timeline — %s', 'mcp-ai-wpoos-pro' ),
				$post->post_title
			);

		$timeline_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Video_Timeline_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_author' => $user_id,
			),
			true
		);
		if ( is_wp_error( $timeline_id ) ) {
			return $timeline_id;
		}

		update_post_meta( $timeline_id, '_vp_timeline_shotlist', $shotlist_id );
		update_post_meta( $timeline_id, '_vp_timeline_tracks', $tracks );
		update_post_meta( $timeline_id, '_vp_timeline_duration', $this->sum_duration( $shots ) );

		$assembly = $this->submit_assembly( $timeline_id, $clip_ids, $audio_id, $caption_id );

		return array(
			'success'     => true,
			'timeline_id' => (int) $timeline_id,
			'shotlist_id' => $shotlist_id,
			'tracks'      => $tracks,
			'assembly'    => $assembly,
		);
	}

	/**
	 * Sum the shot durations.
	 *
	 * @param array $shots Shots.
	 * @return float
	 */
	private function sum_duration( array $shots ) {
		$total = 0.0;
		foreach ( $shots as $shot ) {
			$total += isset( $shot['duration'] ) ? (float) $shot['duration'] : 0.0;
		}
		return $total;
	}

	/**
	 * Submit the assembly to the media-worker sidecar (best-effort).
	 *
	 * Returns `not_available` when the sidecar is not configured — the
	 * timeline record still carries the tracks (the operator can assemble later).
	 *
	 * @param int   $timeline_id Timeline post id.
	 * @param array $clip_ids    Ordered clip attachment ids.
	 * @param int   $audio_id    Optional audio attachment id.
	 * @param int   $caption_id  Optional caption attachment id.
	 * @return array
	 */
	private function submit_assembly( $timeline_id, array $clip_ids, $audio_id, $caption_id ) {
		if ( ! class_exists( 'WP_MCP_AI_Fluent_FFmpeg_Service' ) ) {
			return array(
				'status' => 'not_available',
				'reason' => 'ffmpeg_service_unavailable',
			);
		}
		$service = new WP_MCP_AI_Fluent_FFmpeg_Service();
		if ( method_exists( $service, 'is_sidecar_video_processing_available' )
			&& ! $service->is_sidecar_video_processing_available() ) {
			return array(
				'status' => 'not_available',
				'reason' => 'sidecar_not_configured',
			);
		}
		if ( ! method_exists( $service, 'assemble_timeline' ) ) {
			return array(
				'status' => 'not_available',
				'reason' => 'assemble_not_supported',
			);
		}

		$clip_paths = array();
		foreach ( $clip_ids as $attachment_id ) {
			$path = get_attached_file( $attachment_id );
			if ( $path && file_exists( $path ) ) {
				$clip_paths[] = $path;
			}
		}
		if ( empty( $clip_paths ) ) {
			return array(
				'status' => 'not_available',
				'reason' => 'clip_files_missing',
			);
		}
		$audio_paths = array();
		if ( $audio_id ) {
			$audio_path = get_attached_file( $audio_id );
			if ( $audio_path && file_exists( $audio_path ) ) {
				$audio_paths[] = $audio_path;
			}
		}

		$result = $service->assemble_timeline( $clip_paths, $audio_paths, $timeline_id );
		if ( is_wp_error( $result ) ) {
			return array(
				'status' => 'failed',
				'error'  => $result->get_error_message(),
			);
		}
		return is_array( $result ) ? $result : array( 'status' => 'submitted' );
	}
}
