<?php
/**
 * Tests for the Frappe WordPress shells (Proposal 189).
 *
 * The business logic lives in `lib/core`. These tests pin the one thing the
 * shell owns and the destructive-operations gate depends on: a create tool
 * must not report the read-only flag, or the gate would let it through
 * unconfirmed.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */
class WP_MCP_AI_Frappe_Tools_Test extends WP_UnitTestCase {

	/**
	 * Load the shells under test.
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-base.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-count-documents.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-aggregate.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-create-note.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-create-todo.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-add-comment.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-create-helpdesk-ticket.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-create-lead.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-create-leave-application.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-list-reports.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-frappe-run-report.php';
	}

	/**
	 * Whether the shared core tree is loadable in this build.
	 *
	 * @return bool
	 */
	private function core_loaded() {
		return class_exists( 'Nvoos\\Core\\Tool\\Frappe\\FrappeCreateNoteTool' );
	}

	/**
	 * A create tool must keep the flags that trigger the confirmation gate.
	 */
	public function test_write_shells_keep_the_write_flags() {
		if ( ! $this->core_loaded() ) {
			$this->markTestSkipped( 'The shared lib tree is not loaded in this build.' );
		}

		$tools = array(
			new WP_MCP_AI_Tool_Frappe_Create_Note(),
			new WP_MCP_AI_Tool_Frappe_Create_Todo(),
			new WP_MCP_AI_Tool_Frappe_Add_Comment(),
			new WP_MCP_AI_Tool_Frappe_Create_Helpdesk_Ticket(),
			new WP_MCP_AI_Tool_Frappe_Create_Lead(),
			new WP_MCP_AI_Tool_Frappe_Create_Leave_Application(),
		);

		foreach ( $tools as $tool ) {
			$flags = $tool->get_capability_flags();

			$this->assertContains( 'write', $flags );
			$this->assertContains( 'state-changing', $flags );
			$this->assertNotContains( 'read-only', $flags );
		}
	}

	/**
	 * A read tool stays read-only.
	 */
	public function test_read_shell_stays_read_only() {
		if ( ! $this->core_loaded() ) {
			$this->markTestSkipped( 'The shared lib tree is not loaded in this build.' );
		}

		$flags = ( new WP_MCP_AI_Tool_Frappe_Count_Documents() )->get_capability_flags();

		$this->assertContains( 'read-only', $flags );
		$this->assertNotContains( 'write', $flags );

		$aggregate = ( new WP_MCP_AI_Tool_Frappe_Aggregate() )->get_capability_flags();

		$this->assertContains( 'read-only', $aggregate );
		$this->assertNotContains( 'write', $aggregate );
	}

	/**
	 * Both shells report the slug the core tool declares.
	 */
	public function test_slugs_match_the_core_tools() {
		$this->assertSame( 'frappe_create_note', ( new WP_MCP_AI_Tool_Frappe_Create_Note() )->get_slug() );
		$this->assertSame( 'frappe_create_todo', ( new WP_MCP_AI_Tool_Frappe_Create_Todo() )->get_slug() );
		$this->assertSame( 'frappe_count_documents', ( new WP_MCP_AI_Tool_Frappe_Count_Documents() )->get_slug() );
		$this->assertSame( 'frappe_aggregate', ( new WP_MCP_AI_Tool_Frappe_Aggregate() )->get_slug() );
		$this->assertSame( 'frappe_create_helpdesk_ticket', ( new WP_MCP_AI_Tool_Frappe_Create_Helpdesk_Ticket() )->get_slug() );
		$this->assertSame( 'frappe_create_lead', ( new WP_MCP_AI_Tool_Frappe_Create_Lead() )->get_slug() );
		$this->assertSame( 'frappe_create_leave_application', ( new WP_MCP_AI_Tool_Frappe_Create_Leave_Application() )->get_slug() );
		$this->assertSame( 'frappe_list_reports', ( new WP_MCP_AI_Tool_Frappe_List_Reports() )->get_slug() );
		$this->assertSame( 'frappe_run_report', ( new WP_MCP_AI_Tool_Frappe_Run_Report() )->get_slug() );
		$this->assertSame( 'frappe_erp_ar_ageing', ( new WP_MCP_AI_Tool_Frappe_Erp_Ar_Ageing() )->get_slug() );
		$this->assertSame( 'frappe_erp_ap_ageing', ( new WP_MCP_AI_Tool_Frappe_Erp_Ap_Ageing() )->get_slug() );
		$this->assertSame( 'frappe_lending_book_summary', ( new WP_MCP_AI_Tool_Frappe_Lending_Book_Summary() )->get_slug() );
		$this->assertSame( 'frappe_erp_lookup_item', ( new WP_MCP_AI_Tool_Frappe_Erp_Lookup_Item() )->get_slug() );
		$this->assertSame( 'frappe_erp_stock_position', ( new WP_MCP_AI_Tool_Frappe_Erp_Stock_Position() )->get_slug() );
		$this->assertSame( 'frappe_erp_project_health', ( new WP_MCP_AI_Tool_Frappe_Erp_Project_Health() )->get_slug() );
		$this->assertSame( 'frappe_erp_financial_summary', ( new WP_MCP_AI_Tool_Frappe_Erp_Financial_Summary() )->get_slug() );
		$this->assertSame( 'frappe_erp_reorder_suggestions', ( new WP_MCP_AI_Tool_Frappe_Erp_Reorder_Suggestions() )->get_slug() );
		$this->assertSame( 'frappe_erp_draft_purchase_order', ( new WP_MCP_AI_Tool_Frappe_Erp_Draft_Purchase_Order() )->get_slug() );
		$this->assertSame( 'frappe_erp_create_quotation', ( new WP_MCP_AI_Tool_Frappe_Erp_Create_Quotation() )->get_slug() );
		$this->assertSame( 'frappe_wiki_search', ( new WP_MCP_AI_Tool_Frappe_Wiki_Search() )->get_slug() );
		$this->assertSame( 'frappe_wiki_read_page', ( new WP_MCP_AI_Tool_Frappe_Wiki_Read_Page() )->get_slug() );
		$this->assertSame( 'frappe_wiki_stale_pages', ( new WP_MCP_AI_Tool_Frappe_Wiki_Stale_Pages() )->get_slug() );
		$this->assertSame( 'frappe_gameplan_project_digest', ( new WP_MCP_AI_Tool_Frappe_Gameplan_Digest() )->get_slug() );
		$this->assertSame( 'frappe_gameplan_create_task', ( new WP_MCP_AI_Tool_Frappe_Gameplan_Create_Task() )->get_slug() );
		$this->assertSame( 'frappe_gameplan_post_update', ( new WP_MCP_AI_Tool_Frappe_Gameplan_Post_Update() )->get_slug() );
		$this->assertSame( 'frappe_raven_channel_digest', ( new WP_MCP_AI_Tool_Frappe_Raven_Digest() )->get_slug() );
		$this->assertSame( 'frappe_raven_send_message', ( new WP_MCP_AI_Tool_Frappe_Raven_Send_Message() )->get_slug() );
		$this->assertSame( 'frappe_suite_find_file', ( new WP_MCP_AI_Tool_Frappe_Suite_Find_File() )->get_slug() );
		$this->assertSame( 'frappe_suite_read_sheet', ( new WP_MCP_AI_Tool_Frappe_Suite_Read_Sheet() )->get_slug() );
		$this->assertSame( 'frappe_suite_read_writer_doc', ( new WP_MCP_AI_Tool_Frappe_Suite_Read_Writer_Doc() )->get_slug() );
		$this->assertSame( 'frappe_suite_read_presentation', ( new WP_MCP_AI_Tool_Frappe_Suite_Read_Presentation() )->get_slug() );
		$this->assertSame( 'frappe_suite_meet_room_digest', ( new WP_MCP_AI_Tool_Frappe_Suite_Meet_Room_Digest() )->get_slug() );
		$this->assertSame( 'frappe_suite_mail_search', ( new WP_MCP_AI_Tool_Frappe_Suite_Mail_Search() )->get_slug() );
		$this->assertSame( 'frappe_suite_calendar_agenda', ( new WP_MCP_AI_Tool_Frappe_Suite_Calendar_Agenda() )->get_slug() );
		$this->assertSame( 'frappe_insights_query_list', ( new WP_MCP_AI_Tool_Frappe_Insights_Query_List() )->get_slug() );
		$this->assertSame( 'frappe_insights_query_result', ( new WP_MCP_AI_Tool_Frappe_Insights_Query_Result() )->get_slug() );
		$this->assertSame( 'frappe_lms_batch_summary', ( new WP_MCP_AI_Tool_Frappe_Lms_Batch_Summary() )->get_slug() );
		$this->assertSame( 'frappe_lms_course_progress_summary', ( new WP_MCP_AI_Tool_Frappe_Lms_Course_Progress_Summary() )->get_slug() );
		$this->assertSame( 'frappe_builder_page_audit', ( new WP_MCP_AI_Tool_Frappe_Builder_Audit() )->get_slug() );
		$this->assertSame( 'frappe_education_admissions_summary', ( new WP_MCP_AI_Tool_Frappe_Education_Admissions() )->get_slug() );
	}

	/**
	 * Business data is an administrator surface.
	 */
	public function test_write_shells_require_manage_options() {
		$this->assertSame(
			'manage_options',
			( new WP_MCP_AI_Tool_Frappe_Create_Todo() )->get_required_capability()
		);
	}
}
