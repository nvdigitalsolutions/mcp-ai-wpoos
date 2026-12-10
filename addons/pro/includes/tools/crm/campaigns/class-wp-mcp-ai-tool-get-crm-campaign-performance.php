<?php
/**
 * Get CRM Campaign Performance — WordPress wrapper.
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
 * Campaign performance tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Get_Crm_Campaign_Performance implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\\Nvoos\\Core\\Tool\\Crm\\GetCrmCampaignPerformanceTool' )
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
		return 'get_crm_campaign_performance';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Get CRM Campaign Performance', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Returns one CRM campaign with its aggregated delivery counters (sent, failed, skipped, deferred, by channel) and the frozen audience snapshot it planned against.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Reporting on a campaign after a run, or checking why a campaign sent fewer messages than its audience.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Changing a campaign; use manage_crm_campaign. Sequence reporting; use get_sequence_performance.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'manage_crm_campaign', 'manage_crm_segment' ),
			'notes'           => __( 'Read-only. The snapshot records the rule hash and the bounded scan that produced the audience.', 'mcp-ai-wpoos-pro' ),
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

		$tool = new \Nvoos\Core\Tool\Crm\GetCrmCampaignPerformanceTool(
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

		$context['user_id'] = $uid;

		$tool = new \Nvoos\Core\Tool\Crm\GetCrmCampaignPerformanceTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new WP_MCP_AI_CRM_Campaign_Store()
		);

		return $tool->execute( $arguments, $context );
	}
}
