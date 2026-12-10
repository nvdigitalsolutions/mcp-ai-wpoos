<?php
/**
 * Manage CRM Association — WordPress wrapper.
 *
 * Rules and validation live in the shared core service; this wrapper supplies
 * the WordPress edge table and capability checks.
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
 * Typed-association tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Manage_Crm_Association implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Availability.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\\Nvoos\\Core\\Tool\\Crm\\ManageCrmAssociationTool' )
			&& class_exists( '\\Nvoos\\WordPress\\Adapter\\ErrorFactory' )
			&& class_exists( 'WP_MCP_AI_CRM_Association_Registry' )
			&& WP_MCP_AI_CRM_Association_Registry::is_available();
	}

	/**
	 * Unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit and the shared association engine are required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'manage_crm_association';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Manage CRM Association', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Lists the registered typed associations, lists a record\'s edges, and links or unlinks two CRM records. Cardinality is enforced, so a one-to-one or many-to-one edge cannot be duplicated.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Linking a contact to a company or deal, or showing a record\'s related records.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Creating the records themselves; use manage_crm_contact, create_company or the deal tools.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'manage_crm_contact', 'create_company', 'get_contact_timeline' ),
			'notes'           => __( 'Link is idempotent; unlink reports deleted=false when no edge existed. Metadata is scalar and bounded.', 'mcp-ai-wpoos-pro' ),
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
	 * Build the shared tool over the WordPress registry.
	 *
	 * @return \Nvoos\Core\Tool\Crm\ManageCrmAssociationTool
	 */
	private function tool() {
		return new \Nvoos\Core\Tool\Crm\ManageCrmAssociationTool(
			new \Nvoos\WordPress\Adapter\ErrorFactory(),
			new \Nvoos\Core\Application\Crm\AssociationService( new WP_MCP_AI_CRM_Association_Registry() )
		);
	}
}
