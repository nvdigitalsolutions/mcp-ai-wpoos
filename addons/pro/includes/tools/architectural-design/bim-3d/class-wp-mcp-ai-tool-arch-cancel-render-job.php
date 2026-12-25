<?php
/**
 * Tool — Cancel Render Job (Proposal 233, Track A, A1-09).
 *
 * Marks a non-terminal `mcp_ai_arch_job` record as cancelled. Terminal jobs
 * (done/failed/cancelled) are left unchanged.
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
 * Cancel a 3D render job.
 */
class WP_MCP_AI_Tool_Arch_Cancel_Render_Job implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return 'arch_cancel_render_job';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Cancel Render Job', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Cancel a queued/running 3D render job. Terminal jobs (done/failed/cancelled) are left unchanged.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'To cancel a 3D render job that is queued or running and no longer wanted.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For reading job status, use arch_check_render_job.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'arch_render_architectural_still', 'arch_check_render_job' ),
			'notes'           => __( 'Cancelling a terminal job is a no-op. Returns the job record after the cancel attempt.', 'mcp-ai-wpoos-pro' ),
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
				'job_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
			),
			'required'             => array( 'job_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Get capability flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'requires-capability', 'write', 'state-changing' );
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to cancel render jobs.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Architectural_3D_Jobs' ) || ! class_exists( 'WP_MCP_AI_Architectural_3D_CPTs' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Architectural 3D module is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$job_id = isset( $arguments['job_id'] ) ? absint( $arguments['job_id'] ) : 0;
		$job    = $job_id ? get_post( $job_id ) : null;
		if ( ! $job || WP_MCP_AI_Architectural_3D_CPTs::JOB !== $job->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( 'Render job not found.', 'mcp-ai-wpoos-pro' ) );
		}

		$cancelled = WP_MCP_AI_Architectural_3D_Jobs::cancel( $job_id );

		return array(
			'success'   => true,
			'cancelled' => $cancelled,
			'job'       => WP_MCP_AI_Architectural_3D_Jobs::serialize( $job_id ),
		);
	}
}
