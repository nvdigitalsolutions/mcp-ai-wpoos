<?php
/**
 * Import Workspace Snapshot — WordPress wrapper.
 *
 * Conflict policy and the newer-local guard live in the shared import service;
 * this wrapper supplies the WordPress store and capability checks.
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
 * Workspace import tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Import_Workspace_Snapshot implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\\Nvoos\\Core\\Tool\\Crm\\ImportWorkspaceSnapshotTool' )
			&& class_exists( '\\Nvoos\\WordPress\\Adapter\\ErrorFactory' )
			&& class_exists( 'WP_MCP_AI_CRM_Workspace_Snapshot_Store' )
			&& WP_MCP_AI_CRM_Workspace_Snapshot_Store::is_available();
	}

	/**
	 * Unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit, the shared workspace snapshot engine, and the snapshot store are required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'import_workspace_snapshot';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Import Workspace Snapshot', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Previews or applies a CRM workspace bundle. Dry run is the default; merge keeps a local record newer than the bundle and reports it as a conflict, and only an explicit overwrite may replace it. Unknown sections are preserved.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Applying a workspace bundle to this install, or previewing what an import would change.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Copying customer data; a workspace bundle carries configuration only.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'export_workspace_snapshot' ),
			'notes'           => __( 'Dry run is the default. skip keeps existing records, overwrite replaces them, and merge keeps a local record newer than the bundle while reporting the conflict.', 'mcp-ai-wpoos-pro' ),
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

		if ( ! $uid || ! user_can( $uid, 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$context['user_id'] = $uid;

		return $this->tool()->execute( $arguments, $context );
	}

	/**
	 * Build the shared tool over the WordPress store.
	 *
	 * @return \Nvoos\Core\Tool\Crm\ImportWorkspaceSnapshotTool
	 */
	private function tool() {
		return new \Nvoos\Core\Tool\Crm\ImportWorkspaceSnapshotTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new WP_MCP_AI_CRM_Workspace_Snapshot_Store()
		);
	}
}
