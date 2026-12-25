<?php
/**
 * Tool — Check Render Job (Proposal 233, Track A, A1-09).
 *
 * Reads a `mcp_ai_arch_job` record by id and returns its status, kind, output
 * attachment and error. Optionally lists jobs for a scene.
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
 * Read a 3D render job.
 */
class WP_MCP_AI_Tool_Arch_Check_Render_Job implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return ! empty( $settings['enable_architectural_design_toolkit'] );
	}

	/**
	 * Get unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'Architectural Design toolkit is not enabled.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'arch_check_render_job';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Check Render Job', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Read a 3D render job (status, kind, output attachment, error) by job_id, or list jobs for a scene.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'After arch_render_architectural_still / arch_render_panorama / arch_render_walkthrough_frames to read job status and the resulting output.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For cancelling a job, use arch_cancel_render_job.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'arch_render_architectural_still', 'arch_render_panorama', 'arch_render_walkthrough_frames', 'arch_cancel_render_job' ),
			'notes'           => __( 'A bare job_id reads the job; a bare scene_id lists jobs for that scene. Statuses: queued, running, done, failed, cancelled.', 'mcp-ai-wpoos-pro' ),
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
				'job_id'   => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'scene_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
			),
			'required'             => array(),
			'additionalProperties' => false,
		);
	}

	/**
	 * Get capability flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'requires-capability', 'read-only', 'cacheable' );
	}

	/**
	 * Get required capability.
	 *
	 * @return string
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to read render jobs.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Architectural_3D_Jobs' ) || ! class_exists( 'WP_MCP_AI_Architectural_3D_CPTs' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Architectural 3D module is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$job_id = isset( $arguments['job_id'] ) ? absint( $arguments['job_id'] ) : 0;
		if ( $job_id ) {
			$job = get_post( $job_id );
			if ( ! $job || WP_MCP_AI_Architectural_3D_CPTs::JOB !== $job->post_type ) {
				return new WP_Error( 'wp_mcp_ai_not_found', __( 'Render job not found.', 'mcp-ai-wpoos-pro' ) );
			}
			return array(
				'success' => true,
				'job'     => WP_MCP_AI_Architectural_3D_Jobs::serialize( $job_id ),
			);
		}

		$scene_id = isset( $arguments['scene_id'] ) ? absint( $arguments['scene_id'] ) : 0;
		$posts    = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Architectural_3D_CPTs::JOB,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_arch_job_scene',
						'value' => $scene_id,
					),
				),
			)
		);
		$jobs     = array();
		foreach ( $posts as $p ) {
			$jobs[] = WP_MCP_AI_Architectural_3D_Jobs::serialize( $p->ID );
		}

		return array(
			'success'  => true,
			'scene_id' => $scene_id,
			'jobs'     => $jobs,
			'count'    => count( $jobs ),
		);
	}
}
