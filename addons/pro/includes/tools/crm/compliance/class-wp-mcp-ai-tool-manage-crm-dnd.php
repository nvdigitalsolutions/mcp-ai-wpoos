<?php
/**
 * Manage CRM Do Not Disturb — WordPress wrapper.
 *
 * Validation and the state vocabulary live in the shared core tool; this
 * wrapper supplies the WordPress store and capability checks.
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
 * Do-not-disturb management tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Manage_Crm_Dnd implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\\Nvoos\\Core\\Tool\\Crm\\ManageCrmDndTool' )
			&& class_exists( '\\Nvoos\\WordPress\\Adapter\\ErrorFactory' )
			&& class_exists( 'WP_MCP_AI_CRM_DND' )
			&& WP_MCP_AI_CRM_DND::is_available();
	}

	/**
	 * Unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit and the shared do-not-disturb engine are required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'manage_crm_dnd';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Manage CRM Do Not Disturb', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Reads, sets and clears a contact\'s do-not-disturb state. A block has a scope (global or named channels), a direction (outbound, inbound or both) and a reason from the shared pack; a stored state that cannot be read is reported as unknown, never clearance, while a contact with no record is clear.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Honouring an opt-out request, pausing inbound auto-replies, or checking why a send was held.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Consent changes; use record_consent or revoke_consent. Suppression lists; use process_opt_out.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'record_consent', 'revoke_consent', 'process_opt_out', 'preview_pre_send_gate', 'send_lead_whatsapp' ),
			'notes'           => __( 'clear writes a clear record so the audit trail survives; only an explicit data-deletion request removes it.', 'mcp-ai-wpoos-pro' ),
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

		return $this->tool()->getParametersSchema();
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

		return $this->tool()->execute( $arguments, $context );
	}

	/**
	 * Build the shared tool over the WordPress store.
	 *
	 * @return \Nvoos\Core\Tool\Crm\ManageCrmDndTool
	 */
	private function tool() {
		return new \Nvoos\Core\Tool\Crm\ManageCrmDndTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new WP_MCP_AI_CRM_DND()
		);
	}
}
