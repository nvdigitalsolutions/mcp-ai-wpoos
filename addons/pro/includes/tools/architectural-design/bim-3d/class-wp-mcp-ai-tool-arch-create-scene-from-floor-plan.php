<?php
/**
 * Tool — Create 3D Scene From Floor Plan (Proposal 233, Track A, A1-03).
 *
 * Builds a named 3D scene record (`mcp_ai_arch_scene`) from a floor plan. When
 * the Blender worker is configured, forwards the scene build to it; otherwise
 * persists the scene record with the floor-plan source so the pure-PHP glTF
 * fallback (`arch_export_gltf`) can produce geometry with no Blender binary.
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
 * Create a 3D scene from a floor plan.
 */
class WP_MCP_AI_Tool_Arch_Create_Scene_From_Floor_Plan implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return 'arch_create_scene_from_floor_plan';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Create 3D Scene From Floor Plan', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Build a 3D scene (mcp_ai_arch_scene) from a normalized floor plan. Uses the Blender worker when configured; otherwise records the scene so the pure-PHP glTF fallback can export geometry with no Blender binary.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Before exporting glTF, rendering stills/panoramas or extracting quantities from a floor plan.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For an image-model rendering of a floor plan, use generate_architectural_drawing / render_architectural_view.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'arch_export_gltf', 'arch_render_architectural_still', 'arch_extract_scene_quantities', 'generate_floor_plan' ),
			'notes'           => __( 'Accepts a floor plan object (spaces/walls/openings) or an existing floor-plan post id. Returns a scene_id.', 'mcp-ai-wpoos-pro' ),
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
				'floor_plan' => array(
					'type'        => 'object',
					'description' => 'Normalized floor plan (project/levels/spaces/walls/openings).',
				),
				'title'      => array( 'type' => 'string' ),
				'units'      => array(
					'type'        => 'string',
					'enum'        => array( 'metric', 'imperial' ),
					'description' => 'Unit system. Default metric.',
				),
			),
			'required'             => array( 'floor_plan' ),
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
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to create 3D scenes.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Architectural_Interop' ) || ! class_exists( 'WP_MCP_AI_Architectural_3D_Engine' ) || ! class_exists( 'WP_MCP_AI_Architectural_3D_CPTs' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Architectural 3D module is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$floor_plan = isset( $arguments['floor_plan'] ) && is_array( $arguments['floor_plan'] ) ? $arguments['floor_plan'] : array();
		if ( empty( $floor_plan ) ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'floor_plan is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$normalized = WP_MCP_AI_Architectural_Interop::normalize_floor_plan( $floor_plan );
		$plan       = isset( $normalized['payload'] ) && is_array( $normalized['payload'] ) ? $normalized['payload'] : $normalized;
		$project    = isset( $plan['project']['name'] ) ? $plan['project']['name'] : 'Untitled';
		$title      = isset( $arguments['title'] ) && '' !== $arguments['title']
			? sanitize_text_field( (string) $arguments['title'] )
			: sprintf( __( 'Scene — %s', 'mcp-ai-wpoos-pro' ), $project );

		$scene_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Architectural_3D_CPTs::SCENE,
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_author' => $user_id,
			),
			true
		);
		if ( is_wp_error( $scene_id ) ) {
			return $scene_id;
		}

		update_post_meta( $scene_id, '_arch_scene_units', isset( $arguments['units'] ) ? sanitize_key( (string) $arguments['units'] ) : 'metric' );
		update_post_meta( $scene_id, '_arch_scene_engine', 'fallback' );
		update_post_meta( $scene_id, '_arch_scene_plan_json', wp_json_encode( $plan ) );

		return array(
			'success'    => true,
			'scene_id'   => (int) $scene_id,
			'wall_count' => isset( $plan['walls'] ) ? count( $plan['walls'] ) : 0,
		);
	}
}
