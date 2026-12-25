<?php
/**
 * Tool — Generate Clips From Shot List (Proposal 233, Track B, Story B2-05).
 *
 * Submits a generation job for each shot that does not yet have a clip. Each
 * job is persisted as a `mcp_ai_vp_job` record (status `queued`) carrying the
 * shot list id, shot index and model hint. Re-submitting while jobs are active
 * is idempotent — the existing job ids are returned rather than a duplicate.
 *
 * The actual generation is performed by the assistant (the model-specific
 * `generate_*_video` tool) or a worker; this tool owns the *plan + job track*
 * so the shot list, the clips and the timeline stay linked.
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
 * Submit generation jobs for a shot list.
 */
class WP_MCP_AI_Tool_Video_Generate_Clips_From_Shot_List implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return __( 'Video Generate Clips From Shot List tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'video_generate_clips_from_shot_list';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Generate Clips From Shot List', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Submit a video-generation job for each shot in a shot list that does not yet have a clip. Persists a job record per shot and is idempotent on re-submit. Use video_check_generation_job to read job status.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'After the shot list is storyboarded and you are ready to generate clips for its shots.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For creating the shot list, use video_manage_shot_list. To read or cancel job status, use video_check_generation_job.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'video_manage_shot_list', 'video_check_generation_job', 'video_assemble_timeline' ),
			'notes'           => __( 'One job per shot without a clip. Re-submitting returns existing active job ids (idempotent). Each job records a shot index and model hint.', 'mcp-ai-wpoos-pro' ),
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
				'shotlist_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'force'       => array(
					'type'        => 'boolean',
					'description' => 'Re-submit even for shots that already have a clip or active job.',
				),
				'model_hint'  => array(
					'type'        => 'string',
					'description' => 'Optional model override for every shot.',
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
		return array( 'pro', 'requires-capability', 'write', 'state-changing', 'consumes-tokens' );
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to generate clips.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Video_Shotlist_CPT' ) || ! class_exists( 'WP_MCP_AI_Video_Job_CPT' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Shot-list or job CPT is unavailable.', 'mcp-ai-wpoos-pro' ) );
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

		$force          = ! empty( $arguments['force'] );
		$model_override = isset( $arguments['model_hint'] ) ? sanitize_text_field( (string) $arguments['model_hint'] ) : '';
		$job_ids        = array();

		foreach ( $shots as $i => $shot ) {
			if ( ! $force && ! empty( $shot['clip_attachment_id'] ) ) {
				continue;
			}

			// Idempotent: an active job for this shot returns the existing id.
			$existing = $this->find_active_job( $shotlist_id, $i );
			if ( $existing ) {
				$job_ids[] = $existing;
				continue;
			}

			$job_id = wp_insert_post(
				array(
					'post_type'   => WP_MCP_AI_Video_Job_CPT::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => sprintf(
						/* translators: 1: shot list id, 2: shot index. */
						__( 'Clip job — shotlist %1$d shot %2$d', 'mcp-ai-wpoos-pro' ),
						$shotlist_id,
						$i
					),
					'post_author' => $user_id,
				),
				true
			);
			if ( is_wp_error( $job_id ) ) {
				continue;
			}

			$model_hint = '' !== $model_override
				? $model_override
				: ( isset( $shot['model_hint'] ) ? (string) $shot['model_hint'] : '' );

			update_post_meta( $job_id, '_vp_job_shotlist', $shotlist_id );
			update_post_meta( $job_id, '_vp_job_shot_index', $i );
			update_post_meta( $job_id, '_vp_job_status', 'queued' );
			update_post_meta( $job_id, '_vp_job_request', $model_hint );

			$job_ids[] = (int) $job_id;
		}

		return array(
			'success'     => true,
			'shotlist_id' => $shotlist_id,
			'job_ids'     => $job_ids,
			'count'       => count( $job_ids ),
		);
	}

	/**
	 * Find an active (non-terminal) job for a shot.
	 *
	 * @param int $shotlist_id Shot list post id.
	 * @param int $shot_index  Shot index.
	 * @return int Job post id or 0.
	 */
	private function find_active_job( $shotlist_id, $shot_index ) {
		$posts = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Video_Job_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'   => '_vp_job_shotlist',
						'value' => (int) $shotlist_id,
					),
					array(
						'key'   => '_vp_job_shot_index',
						'value' => (int) $shot_index,
					),
					array(
						'key'     => '_vp_job_status',
						'value'   => array( 'queued', 'running' ),
						'compare' => 'IN',
					),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}
}
