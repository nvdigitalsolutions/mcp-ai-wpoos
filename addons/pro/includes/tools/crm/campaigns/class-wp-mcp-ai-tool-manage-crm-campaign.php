<?php
/**
 * Manage CRM Campaign — WordPress wrapper.
 *
 * Lifecycle rules, dry runs and validation live in the shared core tool; this
 * wrapper supplies the campaign store and WordPress capability checks.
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
 * Campaign management tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Manage_Crm_Campaign implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\\Nvoos\\Core\\Tool\\Crm\\ManageCrmCampaignTool' )
			&& class_exists( '\\Nvoos\\WordPress\\Adapter\\ErrorFactory' )
			&& class_exists( 'WP_MCP_AI_CRM_Campaign_Store' )
			&& WP_MCP_AI_CRM_Campaign_Store::is_available();
	}

	/**
	 * Unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit and the shared campaign engine are required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'manage_crm_campaign';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Manage CRM Campaign', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Lists, reads, saves, deletes and moves CRM campaigns through their lifecycle (draft, scheduled, running, paused, completed, cancelled). A campaign is a one-off send to a frozen audience; illegal transitions are refused.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Creating a one-off campaign for a saved segment, scheduling it, or stopping/pausing an active one.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Multi-step nurture; use an outreach sequence. Building the audience rule; use manage_crm_segment. Reporting; use get_crm_campaign_performance.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'manage_crm_segment', 'get_crm_campaign_performance', 'send_lead_email' ),
			'notes'           => __( 'Delivery is not performed by this tool; it records and transitions the campaign. Sending still passes the pre-send gate per recipient.', 'mcp-ai-wpoos-pro' ),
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

		$tool = new \Nvoos\Core\Tool\Crm\ManageCrmCampaignTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new WP_MCP_AI_CRM_Campaign_Store()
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

		$tool = new \Nvoos\Core\Tool\Crm\ManageCrmCampaignTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new WP_MCP_AI_CRM_Campaign_Store()
		);

		return $tool->execute( $arguments, $context );
	}
}
