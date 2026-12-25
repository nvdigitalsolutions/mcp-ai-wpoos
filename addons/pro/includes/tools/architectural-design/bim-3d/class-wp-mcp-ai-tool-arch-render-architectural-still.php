<?php
/**
 * Tool — Render Architectural Still (Proposal 233, Track A, A1-05).
 *
 * Async render-still contract: creates a `mcp_ai_arch_job` record (status
 * queued, idempotency key) and returns `{ success, job_id }` immediately. The
 * render itself is performed by the Blender worker (or a queue consumer); the
 * job records the output when it finishes. Use `arch_check_render_job` to read
 * the status.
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
 * Render an architectural still from a 3D scene.
 */
class WP_MCP_AI_Tool_Arch_Render_Architectural_Still implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return 'arch_render_architectural_still';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Render Architectural Still', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Queue an async still render of a 3D scene (Blender worker). Returns a job_id immediately; poll arch_check_render_job for status and output.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'After arch_create_scene_from_floor_plan to render a still image of the 3D scene from a camera.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For a 360° panorama, use arch_render_panorama. For an image-model view, use render_architectural_view.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'arch_create_scene_from_floor_plan', 'arch_check_render_job', 'arch_cancel_render_job' ),
			'notes'           => __( 'Async: returns { success, job_id }. Poll arch_check_render_job for status. Rendering requires the Blender worker.', 'mcp-ai-wpoos-pro' ),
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
				'scene_id'        => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'camera'          => array(
					'type'        => 'string',
					'description' => 'Camera preset or named camera (e.g. "exterior_front", "interior_living").',
					'default'     => 'exterior_front',
				),
				'resolution'      => array(
					'type'        => 'string',
					'description' => 'Output resolution (e.g. "1920x1080"). Default 1920x1080.',
					'default'     => '1920x1080',
				),
				'samples'         => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 4096,
					'default' => 64,
				),
				'idempotency_key' => array(
					'type'        => 'string',
					'description' => 'Optional idempotency key; repeat calls return the same job.',
				),
			),
			'required'             => array( 'scene_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Get capability flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'requires-capability', 'write', 'async', 'long-running', 'performance-impact' );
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to render 3D scenes.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Architectural_3D_Jobs' ) || ! class_exists( 'WP_MCP_AI_Architectural_3D_CPTs' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Architectural 3D module is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$scene_id = isset( $arguments['scene_id'] ) ? absint( $arguments['scene_id'] ) : 0;
		$scene    = $scene_id ? get_post( $scene_id ) : null;
		if ( ! $scene || WP_MCP_AI_Architectural_3D_CPTs::SCENE !== $scene->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( '3D scene not found.', 'mcp-ai-wpoos-pro' ) );
		}

		$idempotency_key = isset( $arguments['idempotency_key'] ) ? (string) $arguments['idempotency_key'] : '';
		$job_id          = WP_MCP_AI_Architectural_3D_Jobs::create_job( 'still', $scene_id, $idempotency_key, $user_id );
		if ( is_wp_error( $job_id ) ) {
			return $job_id;
		}

		return array(
			'success'  => true,
			'job_id'   => (int) $job_id,
			'scene_id' => $scene_id,
			'kind'     => 'still',
			'status'   => 'queued',
		);
	}
}
