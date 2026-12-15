<?php
/**
 * Export Workspace Snapshot — WordPress wrapper.
 *
 * The allowlist and redaction live in the shared core tool; this wrapper
 * supplies availability and capability checks.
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
 * Workspace export tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Export_Workspace_Snapshot implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\\Nvoos\\Core\\Tool\\Crm\\ExportWorkspaceSnapshotTool' )
			&& class_exists( '\\Nvoos\\WordPress\\Adapter\\ErrorFactory' );
	}

	/**
	 * Unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit and the shared workspace snapshot engine are required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'export_workspace_snapshot';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Export Workspace Snapshot', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Formats a portable CRM workspace bundle (schema 1): keeps only exportable sections and replaces secret-looking values with [redacted]. The caller supplies the sections; credentials, messages, recipients and audit logs are never exported.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Copying CRM configuration to another install or taking a pre-migration snapshot.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Exporting contacts, messages or consent records; a workspace bundle carries configuration only.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'import_workspace_snapshot', 'manage_crm_segment', 'manage_crm_campaign' ),
			'notes'           => __( 'Secrets are replaced with [redacted]; a bundle that still contains one is refused.', 'mcp-ai-wpoos-pro' ),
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
		return array( 'pro', 'read-only', 'requires-capability' );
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
	 * Build the shared tool.
	 *
	 * @return \Nvoos\Core\Tool\Crm\ExportWorkspaceSnapshotTool
	 */
	private function tool() {
		return new \Nvoos\Core\Tool\Crm\ExportWorkspaceSnapshotTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory()
		);
	}
}
