<?php
/**
 * Tool — Render 360° Panorama (Proposal 233, Track A, A1-06).
 *
 * Async 360° equirectangular panorama render. Same job contract as
 * `arch_render_architectural_still`; output resolution is validated to be 2:1
 * (default 4096×2048, max 8192×4096).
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
 * Render a 360° equirectangular panorama from a 3D scene.
 */
class WP_MCP_AI_Tool_Arch_Render_Panorama implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return 'arch_render_panorama';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Render 360° Panorama', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Queue an async 360° equirectangular panorama render of a 3D scene (Blender worker). Resolution must be 2:1 (default 4096x2048, max 8192x4096). Returns a job_id immediately.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'To produce an equirectangular 360° panorama of a 3D scene for a virtual tour viewer.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For a flat still, use arch_render_architectural_still. For a frame sequence, use arch_render_walkthrough_frames.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'arch_render_architectural_still', 'arch_check_render_job', 'arch_cancel_render_job' ),
			'notes'           => __( 'Resolution must be 2:1; default 4096x2048, maximum 8192x4096. Async: returns { success, job_id }.', 'mcp-ai-wpoos-pro' ),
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
				'resolution'      => array(
					'type'        => 'string',
					'description' => 'Equirectangular resolution 2:1 (e.g. "4096x2048"). Default 4096x2048, max 8192x4096.',
					'default'     => '4096x2048',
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
	 * Parse and validate a 2:1 panorama resolution string.
	 *
	 * @param string $resolution Resolution string like "4096x2048".
	 * @return array{0:int,1:int}|WP_Error
	 */
	private function parse_panorama_resolution( $resolution ) {
		$resolution = strtolower( trim( (string) $resolution ) );
		if ( ! preg_match( '/^(\d{2,5})\s*x\s*(\d{2,5})$/', $resolution, $m ) ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'resolution must be formatted as WIDTHxHEIGHT (e.g. 4096x2048).', 'mcp-ai-wpoos-pro' ) );
		}
		$w = (int) $m[1];
		$h = (int) $m[2];
		if ( $h <= 0 || abs( ( $w / $h ) - 2.0 ) > 0.0001 ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'Panorama resolution must be 2:1 (width = 2 × height).', 'mcp-ai-wpoos-pro' ) );
		}
		if ( $w > 8192 || $h > 4096 ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'Panorama resolution exceeds the 8192x4096 maximum.', 'mcp-ai-wpoos-pro' ) );
		}
		return array( $w, $h );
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

		$resolution = isset( $arguments['resolution'] ) ? (string) $arguments['resolution'] : '4096x2048';
		$parsed     = $this->parse_panorama_resolution( $resolution );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$idempotency_key = isset( $arguments['idempotency_key'] ) ? (string) $arguments['idempotency_key'] : '';
		$job_id          = WP_MCP_AI_Architectural_3D_Jobs::create_job( 'panorama', $scene_id, $idempotency_key, $user_id );
		if ( is_wp_error( $job_id ) ) {
			return $job_id;
		}

		update_post_meta( $job_id, '_arch_job_resolution', $parsed[0] . 'x' . $parsed[1] );

		return array(
			'success'    => true,
			'job_id'     => (int) $job_id,
			'scene_id'   => $scene_id,
			'kind'       => 'panorama',
			'status'     => 'queued',
			'resolution' => array(
				'width'  => $parsed[0],
				'height' => $parsed[1],
			),
		);
	}
}
