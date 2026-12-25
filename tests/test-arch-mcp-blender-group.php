<?php
/**
 * Tests for the Architectural Design MCP `blender_3d` tool group (Proposal 233, Track A, A2-01).
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Test case for the blender_3d MCP tool group.
 */
class Test_Arch_Mcp_Blender_Group extends WP_UnitTestCase {

	/**
	 * Server instance.
	 *
	 * @var WP_MCP_AI_Architectural_Design_MCP_Server
	 */
	protected $server;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$server_file = ( defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH : dirname( __DIR__ ) . '/addons/pro/' )
			. 'includes/mcp-servers/servers/class-wp-mcp-ai-architectural-design-mcp-server.php';
		if ( ! file_exists( $server_file ) || ! class_exists( 'WP_MCP_AI_Toolkit_Server_Base' ) ) {
			$this->markTestSkipped( 'Architectural Design MCP server not available.' );
		}
		require_once $server_file;

		$this->server = new WP_MCP_AI_Architectural_Design_MCP_Server();
	}

	/**
	 * The blender_3d group is off by default.
	 */
	public function test_blender_group_off_by_default() {
		$slugs = $this->server->candidate_tool_slugs();
		$this->assertNotContains( 'arch_export_gltf', $slugs );
		$this->assertSame( array(), $this->server->enabled_tool_groups() );
	}

	/**
	 * Enabling the group exposes the 8 arch_* tools.
	 */
	public function test_blender_group_enabled() {
		$this->server->update_configuration(
			array(
				'enabled'     => true,
				'tool_groups' => array( 'enabled' => array( 'blender_3d' ) ),
			)
		);
		$slugs = $this->server->candidate_tool_slugs();
		$this->assertContains( 'arch_create_scene_from_floor_plan', $slugs );
		$this->assertContains( 'arch_export_gltf', $slugs );
		$this->assertContains( 'arch_cancel_render_job', $slugs );
		$this->assertSame( array( 'blender_3d' ), $this->server->enabled_tool_groups() );
	}

	/**
	 * Unknown group names are ignored.
	 */
	public function test_unknown_group_ignored() {
		$this->server->update_configuration(
			array(
				'enabled'     => true,
				'tool_groups' => array( 'enabled' => array( 'bogus_group' ) ),
			)
		);
		$this->assertSame( array(), $this->server->enabled_tool_groups() );
	}
}
