<?php
/**
 * WordPress shell for the Frappe Insights query list (Proposal 189, P4 follow-on).
 *
 * @package WP_MCP_AI
 * @since   1.2.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Tool_Frappe_Base' ) ) {
	require_once __DIR__ . '/class-wp-mcp-ai-tool-frappe-base.php';
}

/**
 * Lists saved Frappe Insights queries.
 */
class WP_MCP_AI_Tool_Frappe_Insights_Query_List extends WP_MCP_AI_Tool_Frappe_Base {

	/**
	 * The core tool class.
	 *
	 * @return string
	 */
	protected function core_tool_class(): string {
		return 'Nvoos\\Core\\Tool\\Frappe\\FrappeInsightsQueryListTool';
	}

	/**
	 * The fallback slug.
	 *
	 * @return string
	 */
	protected function fallback_slug(): string {
		return 'frappe_insights_query_list';
	}
}
