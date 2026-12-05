<?php
/**
 * WordPress shell for the Frappe Lending book summary tool (Proposal 189, P2).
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
 * Summarises the Lending loan book by DPD, product and NPA.
 */
class WP_MCP_AI_Tool_Frappe_Lending_Book_Summary extends WP_MCP_AI_Tool_Frappe_Base {

	/**
	 * The core tool class.
	 *
	 * @return string
	 */
	protected function core_tool_class(): string {
		return 'Nvoos\\Core\\Tool\\Frappe\\FrappeLendingBookSummaryTool';
	}

	/**
	 * The fallback slug.
	 *
	 * @return string
	 */
	protected function fallback_slug(): string {
		return 'frappe_lending_book_summary';
	}
}
