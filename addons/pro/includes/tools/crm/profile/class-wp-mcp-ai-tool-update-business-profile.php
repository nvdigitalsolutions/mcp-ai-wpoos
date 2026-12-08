<?php
/**
 * Update Business Profile tool.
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
 * Partially update the CRM business profile.
 *
 * @since 3.4.0
 */
class WP_MCP_AI_Tool_Update_Business_Profile implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return 'update_business_profile';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Update Business Profile', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Partially update the CRM business profile. Validates emails and URLs, audits changed keys and returns the saved profile.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Setting or correcting the business identity, target market, exclusions, sender identity or booking URL.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Reading the profile; use get_business_profile. Editing ICP scoring weights; use manage_icp_profile.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'get_business_profile', 'manage_icp_profile' ),
			'notes'           => __( 'Partial update: omitted fields are preserved. Invalid email/URL rejects the whole update. Requires manage_options.', 'mcp-ai-wpoos-pro' ),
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
				'fields'       => array(
					'type'        => 'object',
					'description' => __( 'Partial field map. Keys must be profile fields; unknown keys are rejected.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'   => array( 'fields' ),
		);
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'manage_options';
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
		return array( 'pro', 'database-write', 'requires-capability' );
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
		if ( ! $uid || ! user_can( $uid, 'manage_options' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$slug   = isset( $arguments['profile_slug'] ) ? sanitize_key( $arguments['profile_slug'] ) : 'default';
		$fields = isset( $arguments['fields'] ) && is_array( $arguments['fields'] ) ? $arguments['fields'] : array();

		if ( empty( $slug ) ) {
			$slug = 'default';
		}
		if ( empty( $fields ) ) {
			return new WP_Error(
				'wp_mcp_ai_missing_profile_fields',
				__( 'Provide at least one profile field to update.', 'mcp-ai-wpoos-pro' )
			);
		}

		$result = WP_MCP_AI_CRM_Business_Profile::save( $slug, $fields, array( 'user_id' => $uid ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'        => true,
			'profile'        => $result,
			'changed'        => WP_MCP_AI_CRM_Business_Profile::get_last_changed(),
			'profile_health' => WP_MCP_AI_CRM_Business_Profile::profile_health( $result ),
		);
	}
}
