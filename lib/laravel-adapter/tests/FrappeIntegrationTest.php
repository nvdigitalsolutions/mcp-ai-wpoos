<?php
/**
 * Frappe wiring in the Laravel runtime (Proposal 189).
 *
 * Proves the two facts the shared manifest depends on: the client contract is
 * bound, and the Frappe tools are served by the registry after boot. The tools
 * themselves are unit-tested in `lib/core`; this is the wiring gate.
 *
 * @package Nvoos\Laravel\Tests
 * @since   1.1.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Nvoos\Core\Application\Tool\ToolRegistry;
use Nvoos\Core\Domain\Contract\FrappeClientInterface;
use Nvoos\Core\Infrastructure\Frappe\FrappeClient;

final class FrappeIntegrationTest extends TestCase {

	public function test_frappe_client_is_bound(): void {
		$client = $this->app->make( FrappeClientInterface::class );

		$this->assertInstanceOf( FrappeClient::class, $client );
		$this->assertFalse( $client->isConfigured(), 'A fresh install must not claim a Frappe connection.' );
	}

	public function test_registry_serves_the_frappe_tools(): void {
		$registry = $this->app->make( ToolRegistry::class );

		foreach ( array(
			'frappe_search_doctypes',
			'frappe_describe_doctype',
			'frappe_list_documents',
			'frappe_get_document',
			'frappe_count_documents',
			'frappe_aggregate',
			'frappe_create_note',
			'frappe_create_helpdesk_ticket',
			'frappe_create_lead',
			'frappe_create_leave_application',
			'frappe_list_reports',
			'frappe_run_report',
			'frappe_create_todo',
			'frappe_add_comment',
			'frappe_list_comments',
			'frappe_erp_ar_ageing',
			'frappe_erp_ap_ageing',
			'frappe_lending_book_summary',
			'frappe_erp_lookup_item',
			'frappe_erp_stock_position',
			'frappe_erp_project_health',
			'frappe_erp_financial_summary',
			'frappe_erp_reorder_suggestions',
			'frappe_erp_draft_purchase_order',
			'frappe_erp_create_quotation',
			'frappe_wiki_search',
			'frappe_wiki_read_page',
			'frappe_wiki_stale_pages',
			'frappe_gameplan_project_digest',
			'frappe_gameplan_create_task',
			'frappe_gameplan_post_update',
			'frappe_raven_channel_digest',
			'frappe_raven_send_message',
			'frappe_suite_find_file',
			'frappe_suite_read_sheet',
			'frappe_suite_read_writer_doc',
			'frappe_suite_read_presentation',
			'frappe_suite_meet_room_digest',
			'frappe_suite_mail_search',
			'frappe_suite_calendar_agenda',
			'frappe_insights_query_list',
			'frappe_insights_query_result',
			'frappe_lms_batch_summary',
			'frappe_lms_course_progress_summary',
			'frappe_builder_page_audit',
			'frappe_education_admissions_summary',
		) as $slug ) {
			$this->assertTrue( $registry->has( $slug ), $slug );
		}
	}
}
