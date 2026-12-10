<?php
/**
 * Manage CRM Segment — WordPress wrapper.
 *
 * Validation, dry runs and the closed rule vocabulary live in the shared core
 * tool; this wrapper supplies the WordPress store and capability checks.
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
 * Segment management tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Manage_Crm_Segment implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\\Nvoos\\Core\\Tool\\Crm\\ManageCrmSegmentTool' )
			&& class_exists( '\\Nvoos\\WordPress\\Adapter\\ErrorFactory' )
			&& class_exists( 'WP_MCP_AI_CRM_Segment_Store' )
			&& WP_MCP_AI_CRM_Segment_Store::is_available();
	}

	/**
	 * Unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit and the shared segment engine are required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'manage_crm_segment';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Manage CRM Segment', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Lists, reads, saves, deletes and previews CRM segments. A segment is an all/any rule over lifecycle stage, scores, tags, consent, source and recency; previews count and sample matching leads without sending.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Building a reusable audience rule, counts before a campaign, or checking why a segment is empty.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Sending; use manage_crm_campaign. Listing contacts one by one; use manage_crm_contact.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'manage_crm_campaign', 'get_crm_campaign_performance', 'get_contact_timeline' ),
			'notes'           => __( 'Save requires at least one condition; an empty rule is refused. Preview is bounded and reports scanned/truncated.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Schema (delegated).
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		if ( ! self::is_available() ) {
			return array(
				'type'       => 'object',
				'properties' => array(),
			);
		}

		$tool = new \Nvoos\Core\Tool\Crm\ManageCrmSegmentTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new WP_MCP_AI_CRM_Segment_Store()
		);

		return $tool->getParametersSchema();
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
		return array( 'pro', 'database-write', 'requires-capability', 'pii-access' );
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

		$context['user_id'] = $uid;

		$tool = new \Nvoos\Core\Tool\Crm\ManageCrmSegmentTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new WP_MCP_AI_CRM_Segment_Store()
		);

		return $tool->execute( $arguments, $context );
	}
}
