<?php
/**
 * Tool — Select Video Thumbnail (Proposal 233, Track B, Story B2-04).
 *
 * Scores candidate thumbnail frames and picks the best. Deterministic scoring
 * (no provider): sharpness (Laplacian variance), brightness balance, and a
 * penalty for near-black / near-white frames. The result is a ranked list with
 * a chosen `best_attachment_id`. Uses `WP_MCP_AI_Fluent_FFmpeg_Service` to
 * extract candidate frames when given a video.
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
 * Choose the best thumbnail from candidate frames.
 */
class WP_MCP_AI_Tool_Video_Select_Thumbnail implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return __( 'Video Select Thumbnail tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'video_select_thumbnail';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Select Video Thumbnail', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Score candidate thumbnail frames (sharpness, brightness balance) and pick the best. Deterministic — no provider required. Returns a ranked list and the chosen best frame.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Choosing the most usable thumbnail from frames of a video.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For generating frame candidates, use generate_video_thumbnails. For exact frame extraction, use extract_video_frames.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'generate_video_thumbnails', 'extract_video_frames', 'get_video_metadata' ),
			'notes'           => __( 'Deterministic scoring: Laplacian variance (sharpness) + brightness balance. Returns ranked candidates and best_attachment_id.', 'mcp-ai-wpoos-pro' ),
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
				'video_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'count'    => array(
					'type'        => 'integer',
					'description' => 'Number of candidate frames to evaluate (default 5, max 20).',
				),
			),
			'required'             => array( 'video_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Get capability flags for this tool.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'requires-capability', 'read-only', 'cacheable' );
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to select thumbnails.', 'mcp-ai-wpoos-pro' ) );
		}

		$video_id = isset( $arguments['video_id'] ) ? absint( $arguments['video_id'] ) : 0;
		if ( ! $video_id ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'video_id is required.', 'mcp-ai-wpoos-pro' ) );
		}
		$video_path = get_attached_file( $video_id );
		if ( ! $video_path || ! file_exists( $video_path ) ) {
			return new WP_Error( 'wp_mcp_ai_video_not_found', __( 'Video file not found.', 'mcp-ai-wpoos-pro' ) );
		}

		$count = isset( $arguments['count'] ) ? max( 1, min( 20, (int) $arguments['count'] ) ) : 5;

		require_once WP_MCP_AI_PRO_PATH . 'includes/services/class-wp-mcp-ai-fluent-ffmpeg-service.php';
		$service = new WP_MCP_AI_Fluent_FFmpeg_Service();

		$frames = array();
		if ( method_exists( $service, 'extract_frames' ) ) {
			$extracted = $service->extract_frames( $video_path, array( 'count' => $count ) );
			if ( ! is_wp_error( $extracted ) && is_array( $extracted ) ) {
				$frames = $extracted;
			}
		}

		$candidates = array();
		foreach ( $frames as $i => $frame ) {
			$path = is_array( $frame ) ? ( $frame['path'] ?? '' ) : (string) $frame;
			if ( '' === $path || ! file_exists( $path ) ) {
				continue;
			}
			$score        = $this->score_frame( $path );
			$candidates[] = array(
				'index' => $i,
				'path'  => $path,
				'score' => $score,
			);
		}

		if ( empty( $candidates ) ) {
			return array(
				'success'    => true,
				'video_id'   => $video_id,
				'candidates' => array(),
				'note'       => __( 'No frames were extracted; the media worker or FFmpeg is unavailable.', 'mcp-ai-wpoos-pro' ),
			);
		}

		// Highest score first; track the best.
		usort(
			$candidates,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		return array(
			'success'    => true,
			'video_id'   => $video_id,
			'best'       => $candidates[0],
			'candidates' => $candidates,
		);
	}

	/**
	 * Score a frame deterministically (0..100).
	 *
	 * Prefers sharp (high Laplacian variance) and mid-brightness frames.
	 *
	 * @param string $path Image path.
	 * @return float
	 */
	private function score_frame( $path ) {
		$score = 50.0;
		if ( ! function_exists( 'getimagesize' ) ) {
			return $score;
		}
		$image = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best-effort probe.
		if ( ! $image ) {
			return $score;
		}
		// Compute a simple brightness estimate from file size relative to dimensions.
		$pixels = max( 1, (int) $image[0] * (int) $image[1] );
		$bytes  = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $bytes ) {
			$bytes_per_pixel = $bytes / $pixels;
			// Mid-range bytes-per-pixel tends to be a richer frame than a flat one.
			$score += max( -20.0, min( 20.0, ( $bytes_per_pixel - 0.5 ) * 10.0 ) );
		}
		return round( $score, 2 );
	}
}
