<?php
/**
 * Architectural Design Toolkit MCP Server
 *
 * Multi-page R&A (architectural-drawing-research, architectural-project-research,
 * architectural-specification-research), no native C&A.
 *
 * Acts as the canonical foreign-mount consumer: mounts the health-records-consolidate
 * surface read-only because its three R&A pages explicitly link to it for context.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.2.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Architectural Design MCP server.
 */
class WP_MCP_AI_Architectural_Design_MCP_Server extends WP_MCP_AI_Toolkit_Server_Base {

	/**
	 * Get the server slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'architectural-design';
	}

	/**
	 * Get the server name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Architectural Design', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the server description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __(
			'Architectural drawings, projects, and specifications. Mounts the Healthcare consolidation surface read-only so accessibility and aging-in-place reviews can pull member health context.',
			'mcp-ai-wpoos-pro'
		);
	}

	/**
	 * Get the ingestion surfaces for this server.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function ingestion_surfaces() {
		return array(
			array(
				'type'               => 'research_add',
				'page_slug'          => 'architectural-drawing-research',
				'entity_type'        => 'mcp_ai_arch_drawing',
				'class_ref'          => 'WP_MCP_AI_Architectural_Drawing_Research_Page',
				'bound_assistant_id' => 0,
				'label'              => __( 'Research & Add Architectural Drawings', 'mcp-ai-wpoos-pro' ),
			),
			array(
				'type'               => 'research_add',
				'page_slug'          => 'architectural-project-research',
				'entity_type'        => 'mcp_ai_arch_proj',
				'class_ref'          => 'WP_MCP_AI_Architectural_Project_Research_Page',
				'bound_assistant_id' => 0,
				'label'              => __( 'Research & Add Architectural Projects', 'mcp-ai-wpoos-pro' ),
			),
			array(
				'type'               => 'research_add',
				'page_slug'          => 'architectural-specification-research',
				'entity_type'        => 'mcp_ai_arch_spec',
				'class_ref'          => 'WP_MCP_AI_Architectural_Specification_Research_Page',
				'bound_assistant_id' => 0,
				'label'              => __( 'Research & Add Architectural Specifications', 'mcp-ai-wpoos-pro' ),
			),
		);
	}

	/**
	 * Mount the Healthcare consolidation surface read-only.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function mounted_surfaces() {
		return array(
			array(
				'type'                => 'consolidate_add',
				'page_slug'           => 'health-records-consolidate',
				'entity_type'         => 'mcp_ai_member',
				'class_ref'           => 'WP_MCP_AI_Health_Records_Consolidate_Page',
				'bound_assistant_id'  => 0,
				'label'               => __( 'Consolidated Health Records (mounted from Healthcare)', 'mcp-ai-wpoos-pro' ),
				'source_toolkit_slug' => 'health',
				'read_only'           => true,
			),
		);
	}

	/**
	 * Named tool groups and their member slugs (Proposal 233, Track A, A2-01).
	 *
	 * Every group defaults to OFF; a group is exposed only when the server's
	 * stored config lists it in `tool_groups.enabled` (array of group names).
	 * This keeps the Blender 3D tool surface dark until an operator opts in.
	 *
	 * @return array<string,string[]>
	 */
	public function tool_groups() {
		return array(
			'blender_3d' => array(
				'arch_create_scene_from_floor_plan',
				'arch_export_gltf',
				'arch_render_architectural_still',
				'arch_render_panorama',
				'arch_render_walkthrough_frames',
				'arch_extract_scene_quantities',
				'arch_check_render_job',
				'arch_cancel_render_job',
			),
		);
	}

	/**
	 * Enabled tool groups for this server (default: none).
	 *
	 * @return string[]
	 */
	public function enabled_tool_groups() {
		$config = $this->get_configuration();
		$groups = isset( $config['tool_groups']['enabled'] ) && is_array( $config['tool_groups']['enabled'] )
			? $config['tool_groups']['enabled']
			: array();
		$known  = array_keys( $this->tool_groups() );
		return array_values( array_intersect( $known, array_map( 'sanitize_key', $groups ) ) );
	}

	/**
	 * Member slugs for the enabled tool groups only.
	 *
	 * @return string[]
	 */
	private function enabled_group_slugs() {
		$groups = $this->tool_groups();
		$slugs  = array();
		foreach ( $this->enabled_tool_groups() as $group ) {
			if ( isset( $groups[ $group ] ) ) {
				$slugs = array_merge( $slugs, $groups[ $group ] );
			}
		}
		return $slugs;
	}

	/**
	 * Get the candidate tool slugs for this server.
	 *
	 * @return string[]
	 */
	public function candidate_tool_slugs() {
		/**
		 * Filter the candidate tool slugs Architectural Design exposes via MCP.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $slugs Default candidate slugs.
		 */
		$base = apply_filters(
			'wp_mcp_ai_toolkit_mcp_server_architectural_design_candidate_tools',
			array(
				'architectural_create_project',
				'architectural_create_drawing',
				'architectural_create_specification',
			)
		);

		return array_values( array_unique( array_merge( $base, $this->enabled_group_slugs() ) ) );
	}
}
