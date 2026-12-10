<?php
/**
 * Get CRM Attribution — read a contact's first/last touch.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribution read tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Get_Crm_Attribution implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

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
		return 'get_crm_attribution';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Get CRM Attribution', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Returns a CRM contact\'s first-touch and last-touch attribution (UTM parameters, click ids, referrer and landing URL).', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Explaining where a contact came from, or debugging why a source report is empty.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Changing attribution; capture happens on the web-form and tracked-link paths.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'get_contact_timeline', 'get_crm_handover', 'crm_email_search_leads' ),
			'notes'           => __( 'Read-only. Returns null for a touch that was never captured.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'contact_id' => array(
					'type'        => 'integer',
					'description' => __( 'CRM contact ID. Required.', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 1,
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
			),
			'required'   => array( 'contact_id' ),
		);
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'read';
	}

	/**
	 * Requires base pro.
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
		return array( 'pro', 'read-only', 'requires-capability', 'pii-access' );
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

		if ( ! $uid || ! user_can( $uid, 'read' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$contact_id = absint( $arguments['contact_id'] ?? 0 );

		if ( $contact_id <= 0 ) {
			return new WP_Error( 'invalid_contact', __( 'A valid contact_id is required.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! class_exists( 'WP_MCP_AI_CRM_Attribution' ) ) {
			return new WP_Error( 'attribution_unavailable', __( 'Attribution storage is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$attribution = WP_MCP_AI_CRM_Attribution::get( $contact_id );

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: contact id */
				__( 'Attribution for contact #%d.', 'mcp-ai-wpoos-pro' ),
				$contact_id
			),
			'data'    => $attribution,
		);
	}
}
