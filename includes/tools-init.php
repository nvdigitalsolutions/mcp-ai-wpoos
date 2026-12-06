<?php
/**
 * Backward-compatible loader for default tool registrations.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_MCP_AI_PATH . 'includes/tools/tools-init.php';

/*
 * Phase 6 of the Memory Layer 2026 Enhancements — register the
 * read-only `trace_memory_provenance` tool. The registry's main load_default_tools()
 * array is the canonical home for tool registration; we hook the
 * `wp_mcp_ai_default_tools` filter from this side-loader so the
 * registration is co-located with the rest of the memory layer's
 * additive phases (which all live outside `class-wp-mcp-ai-tool-registry.php`)
 * and so this branch's disjoint-files contract is preserved.
 */
add_filter(
	'wp_mcp_ai_default_tools',
	static function ( $default_tools ) {
		if ( ! is_array( $default_tools ) ) {
			return $default_tools;
		}
		$default_tools['WP_MCP_AI_Tool_Trace_Memory_Provenance'] = WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-trace-memory-provenance.php';
		$default_tools['WP_MCP_AI_Tool_Wait_For_User']           = WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-wait-for-user.php';
		return $default_tools;
	}
);

/*
 * Frappe read tools (Proposal 189, P0).
 *
 * The tools live in lib/core and are shared with the Laravel runtime. Register
 * them only when the extraction core is present: a WordPress.org base build
 * without lib/ must not advertise five tools it cannot serve. The directory
 * check is deliberate — class_exists would depend on the core autoloader
 * having already run, which is not guaranteed at filter time.
 */
add_filter(
	'wp_mcp_ai_default_tools',
	static function ( $default_tools ) {
		if ( ! is_array( $default_tools ) || ! is_dir( WP_MCP_AI_PATH . 'lib/core/src' ) ) {
			return $default_tools;
		}

		$frappe_tools = array(
			'WP_MCP_AI_Tool_Frappe_Search_Doctypes'        => 'includes/tools/class-wp-mcp-ai-tool-frappe-search-doctypes.php',
			'WP_MCP_AI_Tool_Frappe_Describe_Doctype'       => 'includes/tools/class-wp-mcp-ai-tool-frappe-describe-doctype.php',
			'WP_MCP_AI_Tool_Frappe_List_Documents'         => 'includes/tools/class-wp-mcp-ai-tool-frappe-list-documents.php',
			'WP_MCP_AI_Tool_Frappe_Get_Document'           => 'includes/tools/class-wp-mcp-ai-tool-frappe-get-document.php',
			'WP_MCP_AI_Tool_Frappe_Count_Documents'        => 'includes/tools/class-wp-mcp-ai-tool-frappe-count-documents.php',
			'WP_MCP_AI_Tool_Frappe_Create_Note'            => 'includes/tools/class-wp-mcp-ai-tool-frappe-create-note.php',
			'WP_MCP_AI_Tool_Frappe_Create_Helpdesk_Ticket' => 'includes/tools/class-wp-mcp-ai-tool-frappe-create-helpdesk-ticket.php',
			'WP_MCP_AI_Tool_Frappe_Create_Lead'            => 'includes/tools/class-wp-mcp-ai-tool-frappe-create-lead.php',
			'WP_MCP_AI_Tool_Frappe_Create_Leave_Application' => 'includes/tools/class-wp-mcp-ai-tool-frappe-create-leave-application.php',
			'WP_MCP_AI_Tool_Frappe_Create_Todo'            => 'includes/tools/class-wp-mcp-ai-tool-frappe-create-todo.php',
			'WP_MCP_AI_Tool_Frappe_Add_Comment'            => 'includes/tools/class-wp-mcp-ai-tool-frappe-add-comment.php',
			'WP_MCP_AI_Tool_Frappe_List_Comments'          => 'includes/tools/class-wp-mcp-ai-tool-frappe-list-comments.php',
			'WP_MCP_AI_Tool_Frappe_Aggregate'              => 'includes/tools/class-wp-mcp-ai-tool-frappe-aggregate.php',
			'WP_MCP_AI_Tool_Frappe_List_Reports'           => 'includes/tools/class-wp-mcp-ai-tool-frappe-list-reports.php',
			'WP_MCP_AI_Tool_Frappe_Run_Report'             => 'includes/tools/class-wp-mcp-ai-tool-frappe-run-report.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Ar_Ageing'          => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-ar-ageing.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Ap_Ageing'          => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-ap-ageing.php',
			'WP_MCP_AI_Tool_Frappe_Lending_Book_Summary'   => 'includes/tools/class-wp-mcp-ai-tool-frappe-lending-book-summary.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Lookup_Item'        => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-lookup-item.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Stock_Position'     => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-stock-position.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Project_Health'     => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-project-health.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Financial_Summary'  => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-financial-summary.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Reorder_Suggestions' => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-reorder-suggestions.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Create_Quotation'   => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-create-quotation.php',
			'WP_MCP_AI_Tool_Frappe_Erp_Draft_Purchase_Order' => 'includes/tools/class-wp-mcp-ai-tool-frappe-erp-draft-purchase-order.php',
			'WP_MCP_AI_Tool_Frappe_Wiki_Search'            => 'includes/tools/class-wp-mcp-ai-tool-frappe-wiki-search.php',
			'WP_MCP_AI_Tool_Frappe_Wiki_Read_Page'         => 'includes/tools/class-wp-mcp-ai-tool-frappe-wiki-read-page.php',
			'WP_MCP_AI_Tool_Frappe_Wiki_Stale_Pages'       => 'includes/tools/class-wp-mcp-ai-tool-frappe-wiki-stale-pages.php',
			'WP_MCP_AI_Tool_Frappe_Gameplan_Digest'        => 'includes/tools/class-wp-mcp-ai-tool-frappe-gameplan-digest.php',
			'WP_MCP_AI_Tool_Frappe_Gameplan_Create_Task'   => 'includes/tools/class-wp-mcp-ai-tool-frappe-gameplan-create-task.php',
			'WP_MCP_AI_Tool_Frappe_Gameplan_Post_Update'   => 'includes/tools/class-wp-mcp-ai-tool-frappe-gameplan-post-update.php',
			'WP_MCP_AI_Tool_Frappe_Raven_Digest'           => 'includes/tools/class-wp-mcp-ai-tool-frappe-raven-digest.php',
			'WP_MCP_AI_Tool_Frappe_Raven_Send_Message'     => 'includes/tools/class-wp-mcp-ai-tool-frappe-raven-send-message.php',
			'WP_MCP_AI_Tool_Frappe_Suite_Find_File'        => 'includes/tools/class-wp-mcp-ai-tool-frappe-suite-find-file.php',
			'WP_MCP_AI_Tool_Frappe_Suite_Read_Sheet'       => 'includes/tools/class-wp-mcp-ai-tool-frappe-suite-read-sheet.php',
			'WP_MCP_AI_Tool_Frappe_Suite_Read_Writer_Doc'  => 'includes/tools/class-wp-mcp-ai-tool-frappe-suite-read-writer-doc.php',
			'WP_MCP_AI_Tool_Frappe_Suite_Read_Presentation' => 'includes/tools/class-wp-mcp-ai-tool-frappe-suite-read-presentation.php',
			'WP_MCP_AI_Tool_Frappe_Suite_Meet_Room_Digest' => 'includes/tools/class-wp-mcp-ai-tool-frappe-suite-meet-room-digest.php',
			'WP_MCP_AI_Tool_Frappe_Suite_Mail_Search'      => 'includes/tools/class-wp-mcp-ai-tool-frappe-suite-mail-search.php',
			'WP_MCP_AI_Tool_Frappe_Suite_Calendar_Agenda'  => 'includes/tools/class-wp-mcp-ai-tool-frappe-suite-calendar-agenda.php',
			'WP_MCP_AI_Tool_Frappe_Insights_Query_List'    => 'includes/tools/class-wp-mcp-ai-tool-frappe-insights-query-list.php',
			'WP_MCP_AI_Tool_Frappe_Insights_Query_Result'  => 'includes/tools/class-wp-mcp-ai-tool-frappe-insights-query-result.php',
			'WP_MCP_AI_Tool_Frappe_Lms_Batch_Summary'      => 'includes/tools/class-wp-mcp-ai-tool-frappe-lms-batch-summary.php',
			'WP_MCP_AI_Tool_Frappe_Lms_Course_Progress_Summary' => 'includes/tools/class-wp-mcp-ai-tool-frappe-lms-course-progress-summary.php',
			'WP_MCP_AI_Tool_Frappe_Builder_Audit'          => 'includes/tools/class-wp-mcp-ai-tool-frappe-builder-audit.php',
			'WP_MCP_AI_Tool_Frappe_Education_Admissions'   => 'includes/tools/class-wp-mcp-ai-tool-frappe-education-admissions.php',
		);

		foreach ( $frappe_tools as $class => $file ) {
			$default_tools[ $class ] = WP_MCP_AI_PATH . $file;
		}

		return $default_tools;
	}
);
