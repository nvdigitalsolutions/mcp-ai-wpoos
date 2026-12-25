<?php
/**
 * Tool — Extract 3D Scene Quantities (Proposal 233, Track A, A1-08).
 *
 * Returns deterministic quantities from a 3D scene's source floor plan: wall
 * count + wall area (m²), floor area, room count. Computed from geometry via
 * `WP_MCP_AI_Architectural_3D_Engine::quantities_from_plan()`, not estimated.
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
 * Extract deterministic quantities from a 3D scene.
 */
class WP_MCP_AI_Tool_Arch_Extract_Scene_Quantities implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return 'arch_extract_scene_quantities';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Extract 3D Scene Quantities', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Return deterministic quantities from a 3D scene: wall count, wall area (m²), floor area, and room count — computed from the scene geometry rather than estimated.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'After arch_create_scene_from_floor_plan to extract measured quantities (wall area, floor area, room count) for take-off or verification.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For cost estimation, use estimate_construction_cost. For a bill of quantities, use generate_bill_of_quantities.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'arch_create_scene_from_floor_plan', 'generate_bill_of_quantities', 'estimate_construction_cost' ),
			'notes'           => __( 'Quantities are deterministic (wall_count × length × height; floor area summed from spaces) — same input always yields the same result.', 'mcp-ai-wpoos-pro' ),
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
				'scene_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to read scene quantities.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Architectural_3D_Engine' ) || ! class_exists( 'WP_MCP_AI_Architectural_3D_CPTs' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Architectural 3D module is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$scene_id = isset( $arguments['scene_id'] ) ? absint( $arguments['scene_id'] ) : 0;
		$scene    = $scene_id ? get_post( $scene_id ) : null;
		if ( ! $scene || WP_MCP_AI_Architectural_3D_CPTs::SCENE !== $scene->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( '3D scene not found.', 'mcp-ai-wpoos-pro' ) );
		}

		$plan_json = get_post_meta( $scene_id, '_arch_scene_plan_json', true );
		$plan      = is_string( $plan_json ) ? json_decode( $plan_json, true ) : array();
		if ( ! is_array( $plan ) ) {
			$plan = array();
		}

		$quantities = WP_MCP_AI_Architectural_3D_Engine::quantities_from_plan( $plan );

		return array(
			'success'    => true,
			'scene_id'   => $scene_id,
			'quantities' => $quantities,
		);
	}
}
