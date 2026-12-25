<?php
/**
 * Tool — Check Video Generation Job (Proposal 233, Track B, Story B2-05).
 *
 * Reads a `mcp_ai_vp_job` record by id (or lists jobs for a shot list) and
 * returns its status, shot index, clip attachment and error. Supports a
 * `cancel` action that marks a non-terminal job as cancelled.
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
 * Read (or cancel) a video generation job.
 */
class WP_MCP_AI_Tool_Video_Check_Generation_Job implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return __( 'Video Check Generation Job tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'video_check_generation_job';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Check Video Generation Job', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Read a video-generation job (status, shot index, resulting clip) or list the jobs for a shot list. Can cancel a non-terminal job.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'After video_generate_clips_from_shot_list to read job status or cancel a job.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For submitting jobs, use video_generate_clips_from_shot_list.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'video_generate_clips_from_shot_list', 'video_assemble_timeline' ),
			'notes'           => __( 'Actions: get (job_id) - read one job; list (shotlist_id) - all jobs for a shot list; cancel (job_id) - mark a non-terminal job cancelled.', 'mcp-ai-wpoos-pro' ),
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
				'action'      => array(
					'type' => 'string',
					'enum' => array( 'get', 'list', 'cancel' ),
				),
				'job_id'      => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'shotlist_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
			),
			'required'             => array(),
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to check generation jobs.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Video_Job_CPT' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Job CPT is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$action = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : '';
		if ( '' === $action ) {
			// Convenience: a bare job_id implies `get`; a bare shotlist_id implies `list`.
			if ( ! empty( $arguments['job_id'] ) ) {
				$action = 'get';
			} elseif ( ! empty( $arguments['shotlist_id'] ) ) {
				$action = 'list';
			}
		}

		if ( 'list' === $action ) {
			$shotlist_id = isset( $arguments['shotlist_id'] ) ? absint( $arguments['shotlist_id'] ) : 0;
			$posts       = get_posts(
				array(
					'post_type'      => WP_MCP_AI_Video_Job_CPT::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'no_found_rows'  => true,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_vp_job_shotlist',
							'value' => $shotlist_id,
						),
					),
				)
			);
			$jobs        = array();
			foreach ( $posts as $p ) {
				$jobs[] = $this->serialize( $p );
			}
			return array(
				'success'     => true,
				'shotlist_id' => $shotlist_id,
				'jobs'        => $jobs,
				'count'       => count( $jobs ),
			);
		}

		$job_id = isset( $arguments['job_id'] ) ? absint( $arguments['job_id'] ) : 0;
		$job    = $job_id ? get_post( $job_id ) : null;
		if ( ! $job || WP_MCP_AI_Video_Job_CPT::POST_TYPE !== $job->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( 'Generation job not found.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( 'cancel' === $action ) {
			$status = (string) get_post_meta( $job_id, '_vp_job_status', true );
			if ( ! in_array( $status, WP_MCP_AI_Video_Job_CPT::TERMINAL, true ) ) {
				update_post_meta( $job_id, '_vp_job_status', 'cancelled' );
			}
			return array(
				'success' => true,
				'job'     => $this->serialize( get_post( $job_id ) ),
			);
		}

		if ( 'get' === $action ) {
			return array(
				'success' => true,
				'job'     => $this->serialize( $job ),
			);
		}

		return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'Unknown action.', 'mcp-ai-wpoos-pro' ) );
	}

	/**
	 * Serialize a job post.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private function serialize( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return array();
		}
		return array(
			'id'          => $post->ID,
			'status'      => (string) get_post_meta( $post->ID, '_vp_job_status', true ),
			'shotlist_id' => (int) get_post_meta( $post->ID, '_vp_job_shotlist', true ),
			'shot_index'  => (int) get_post_meta( $post->ID, '_vp_job_shot_index', true ),
			'clip_id'     => (int) get_post_meta( $post->ID, '_vp_job_clip', true ),
			'request'     => (string) get_post_meta( $post->ID, '_vp_job_request', true ),
			'error'       => (string) get_post_meta( $post->ID, '_vp_job_error', true ),
		);
	}
}
