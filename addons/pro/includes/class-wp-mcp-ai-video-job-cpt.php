<?php
/**
 * Video Production Generation Job Custom Post Type.
 *
 * Stores a per-shot video-generation job: which shot list / shot index it
 * belongs to, the provider request id, its status, and the resulting clip
 * attachment. Used by `video_generate_clips_from_shot_list` and
 * `video_check_generation_job` (Proposal 233, Track B, Stories B2-05/B2-06).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Video_Production_Toolkit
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

/**
 * Registers and manages the Video Production generation-job custom post type.
 *
 * @since 1.6.0
 */
class WP_MCP_AI_Video_Job_CPT {

	/**
	 * Post type slug.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_vp_job';

	/**
	 * Terminal statuses.
	 *
	 * @var array
	 */
	const TERMINAL = array( 'done', 'failed', 'cancelled' );

	/**
	 * Initialize the class.
	 *
	 * @since 1.6.0
	 */
	public static function init() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings['enable_video_production_toolkit'] ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
	}

	/**
	 * Register the job custom post type.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => _x( 'Generation Jobs', 'post type general name', 'mcp-ai-wpoos-pro' ),
					'singular_name'      => _x( 'Generation Job', 'post type singular name', 'mcp-ai-wpoos-pro' ),
					'menu_name'          => _x( 'Generation Jobs', 'admin menu', 'mcp-ai-wpoos-pro' ),
					'all_items'          => __( 'All Generation Jobs', 'mcp-ai-wpoos-pro' ),
					'not_found'          => __( 'No generation jobs found', 'mcp-ai-wpoos-pro' ),
					'not_found_in_trash' => __( 'No generation jobs found in trash', 'mcp-ai-wpoos-pro' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'hierarchical'    => false,
				'supports'        => array( 'title' ),
				'has_archive'     => false,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Register job post-meta keys.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public static function register_meta() {
		$int_meta = array(
			'_vp_job_shotlist'   => 'Shot list post id.',
			'_vp_job_shot_index' => 'Shot index in the shot list.',
			'_vp_job_clip'       => 'Resulting clip attachment id.',
		);
		foreach ( $int_meta as $key => $description ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'integer',
					'description'       => $description,
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'absint',
				)
			);
		}

		$string_meta = array(
			'_vp_job_status'  => 'Job status (queued, running, done, failed, cancelled).',
			'_vp_job_request' => 'Provider request id (for polling).',
			'_vp_job_error'   => 'Last error message, if any.',
		);
		foreach ( $string_meta as $key => $description ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'description'       => $description,
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
				)
			);
		}
	}
}
