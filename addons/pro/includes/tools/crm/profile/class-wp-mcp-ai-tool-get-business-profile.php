<?php
/**
 * Get Business Profile tool.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.4.0
 *
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-crm-business-profile.php';

/**
 * Read the CRM business profile and its derived context.
 *
 * @since 3.4.0
 */
class WP_MCP_AI_Tool_Get_Business_Profile implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] );
	}

	/**
	 * Unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'get_business_profile';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Get Business Profile', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Read the CRM business profile: identity, target market, discovery hints, exclusions and sender identity. Includes a profile-health checklist.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Reading the business context before scoring, importing or drafting outreach.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Changing the profile; use update_business_profile. Reading an ICP scoring profile; use manage_icp_profile.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'update_business_profile', 'manage_icp_profile', 'compute_icp_score' ),
			'notes'           => __( 'Returns business contact data only; no prospect PII. Discovery hints are derived data and are not fetched.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Parameters.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'profile_slug' => array(
					'type'        => 'string',
					'default'     => 'default',
					'description' => __( 'Profile slug. Defaults to the site default profile.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'   => array(),
		);
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Requires Base Pro.
	 *
	 * @return bool
	 */
	public function requires_base_pro() {
		return true;
	}

	/**
	 * Flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'read-only', 'cacheable', 'local-only' );
	}

	/**
	 * Execute.
	 *
	 * @param array $arguments Arguments.
	 * @param array $context   Context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'unavailable', self::get_unavailable_reason() );
		}

		$uid = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $uid || ! user_can( $uid, 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$slug = isset( $arguments['profile_slug'] ) ? sanitize_key( $arguments['profile_slug'] ) : 'default';
		if ( '' === $slug ) {
			$slug = 'default';
		}

		if ( ! WP_MCP_AI_CRM_Business_Profile::has( $slug ) ) {
			return new WP_Error(
				'wp_mcp_ai_profile_not_found',
				__( 'Business profile not found.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 404 )
			);
		}

		$profile = WP_MCP_AI_CRM_Business_Profile::get( $slug );

		if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record(
				'business_profile_viewed',
				'business_profile',
				$slug,
				array( 'tool' => 'get_business_profile' )
			);
		}

		return array(
			'success'         => true,
			'profile'         => $profile,
			'discovery_hints' => WP_MCP_AI_CRM_Business_Profile::discovery_hints( $profile ),
			'profile_health'  => WP_MCP_AI_CRM_Business_Profile::profile_health( $profile ),
		);
	}
}
