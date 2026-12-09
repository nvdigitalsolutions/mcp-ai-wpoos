<?php

/**
 * The Frappe read tools, against a fake client.
 *
 * These pin the tool contract rather than the wire: argument validation before
 * any call, redaction of secret-like fields, the canonical envelope on failure,
 * and a declaration surface the registry can serve.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Frappe;

use Nvoos\Core\Domain\Contract\FrappeClientInterface;
use Nvoos\Core\Domain\Error\FrappeApiException;
use Nvoos\Core\Domain\ValueObject\FrappeSiteConfig;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use Nvoos\Core\Tool\Frappe\FrappeAggregateTool;
use Nvoos\Core\Tool\Frappe\FrappeBuilderPageAuditTool;
use Nvoos\Core\Tool\Frappe\FrappeCountDocumentsTool;
use Nvoos\Core\Tool\Frappe\FrappeDescribeDoctypeTool;
use Nvoos\Core\Tool\Frappe\FrappeEducationAdmissionsSummaryTool;
use Nvoos\Core\Tool\Frappe\FrappeErpApAgeingTool;
use Nvoos\Core\Tool\Frappe\FrappeErpArAgeingTool;
use Nvoos\Core\Tool\Frappe\FrappeErpFinancialSummaryTool;
use Nvoos\Core\Tool\Frappe\FrappeErpLookupItemTool;
use Nvoos\Core\Tool\Frappe\FrappeErpProjectHealthTool;
use Nvoos\Core\Tool\Frappe\FrappeErpReorderSuggestionsTool;
use Nvoos\Core\Tool\Frappe\FrappeErpStockPositionTool;
use Nvoos\Core\Tool\Frappe\FrappeGameplanCreateTaskTool;
use Nvoos\Core\Tool\Frappe\FrappeGameplanPostUpdateTool;
use Nvoos\Core\Tool\Frappe\FrappeGameplanProjectDigestTool;
use Nvoos\Core\Tool\Frappe\FrappeGetDocumentTool;
use Nvoos\Core\Tool\Frappe\FrappeInsightsQueryListTool;
use Nvoos\Core\Tool\Frappe\FrappeInsightsQueryResultTool;
use Nvoos\Core\Tool\Frappe\FrappeLendingBookSummaryTool;
use Nvoos\Core\Tool\Frappe\FrappeListCommentsTool;
use Nvoos\Core\Tool\Frappe\FrappeListDocumentsTool;
use Nvoos\Core\Tool\Frappe\FrappeListReportsTool;
use Nvoos\Core\Tool\Frappe\FrappeLmsBatchSummaryTool;
use Nvoos\Core\Tool\Frappe\FrappeLmsCourseProgressSummaryTool;
use Nvoos\Core\Tool\Frappe\FrappeRavenChannelDigestTool;
use Nvoos\Core\Tool\Frappe\FrappeRavenSendMessageTool;
use Nvoos\Core\Tool\Frappe\FrappeRunReportTool;
use Nvoos\Core\Tool\Frappe\FrappeSearchDoctypesTool;
use Nvoos\Core\Tool\Frappe\FrappeSuiteFindFileTool;
use Nvoos\Core\Tool\Frappe\FrappeSuiteCalendarAgendaTool;
use Nvoos\Core\Tool\Frappe\FrappeSuiteMailSearchTool;
use Nvoos\Core\Tool\Frappe\FrappeSuiteMeetRoomDigestTool;
use Nvoos\Core\Tool\Frappe\FrappeSuiteReadSheetTool;
use Nvoos\Core\Tool\Frappe\FrappeSuiteReadPresentationTool;
use Nvoos\Core\Tool\Frappe\FrappeSuiteReadWriterDocTool;
use Nvoos\Core\Tool\Frappe\FrappeWikiReadPageTool;
use Nvoos\Core\Tool\Frappe\FrappeWikiSearchTool;
use Nvoos\Core\Tool\Frappe\FrappeWikiStalePagesTool;
use PHPUnit\Framework\TestCase;

final class FrappeToolsTest extends TestCase
{
    private const CONTEXT = array( 'user_id' => 1 );

    public function test_every_tool_declares_its_surface(): void
    {
        $expected = array(
            'frappe_search_doctypes',
            'frappe_describe_doctype',
            'frappe_list_documents',
            'frappe_get_document',
            'frappe_count_documents',
            'frappe_aggregate',
            'frappe_list_comments',
            'frappe_list_reports',
            'frappe_run_report',
            'frappe_erp_ar_ageing',
            'frappe_erp_ap_ageing',
            'frappe_lending_book_summary',
            'frappe_erp_lookup_item',
            'frappe_erp_stock_position',
            'frappe_erp_project_health',
            'frappe_erp_financial_summary',
            'frappe_erp_reorder_suggestions',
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
        );

        $slugs = array();

        foreach ($this->tools(new FakeFrappeClient()) as $tool) {
            $this->assertNotSame('', $tool->getName());
            $this->assertNotSame('', $tool->getDescription());
            $this->assertSame('object', $tool->getParametersSchema()['type']);
            $this->assertSame('manage_options', $tool->getRequiredCapability());
            $slugs[] = $tool->getSlug();
        }

        $this->assertSame($expected, $slugs);
    }

    public function test_search_returns_a_collection(): void
    {
        $client       = new FakeFrappeClient();
        $client->names = array( 'HD Ticket', 'HD Team' );

        $result = ( new FrappeSearchDoctypesTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'HD' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array( 'HD Ticket', 'HD Team' ), $result['data']['items']);
        $this->assertSame(2, $result['data']['count']);
    }

    public function test_describe_includes_site_and_schema(): void
    {
        $client         = new FakeFrappeClient();
        $client->schema = array(
            'module'  => 'Support',
            'fields'  => array( array( 'fieldname' => 'subject', 'fieldtype' => 'Data' ) ),
        );

        $result = ( new FrappeDescribeDoctypeTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'doctype' => 'HD Ticket' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('HD Ticket', $result['data']['doctype']);
        $this->assertSame('erp.test', $result['data']['site']);
        $this->assertSame('Support', $result['data']['module']);
    }

    public function test_list_redacts_sensitive_fields(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'       => 'INV-1',
                'api_secret' => 'shh',
                'nested'     => array( 'password' => 'shh', 'ok' => 1 ),
                'access_token' => 'shh',
            ),
        );

        $result = ( new FrappeListDocumentsTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype' => 'Sales Invoice',
                'fields'  => array( 'name', 'api_secret', 'nested' ),
                'filters' => array( 'status' => 'Paid' ),
                'limit'   => 5,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $row = $result['data']['items'][0];
        $this->assertArrayNotHasKey('api_secret', $row);
        $this->assertArrayNotHasKey('access_token', $row);
        $this->assertArrayNotHasKey('password', $row['nested']);
        $this->assertSame(1, $row['nested']['ok']);
        $this->assertSame(array( 'status' => 'Paid' ), $client->calls[0]['filters']);
    }

    public function test_list_rejects_a_bad_doctype_before_calling_the_client(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeListDocumentsTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'doctype' => '../etc/passwd' ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_list_rejects_non_scalar_filters(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeListDocumentsTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype' => 'HD Ticket',
                'filters' => array( 'status' => array( 'Open', 'Closed' ) ),
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_count_returns_the_total(): void
    {
        $client        = new FakeFrappeClient();
        $client->count = 12;

        $result = ( new FrappeCountDocumentsTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'doctype' => 'HD Ticket', 'filters' => array( 'status' => 'Open' ) ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(12, $result['data']['count']);
    }

    public function test_get_document_redacts_and_reports(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array( array( 'name' => 'HD-1', 'subject' => 'Help', 'client_secret' => 'shh' ) );

        $result = ( new FrappeGetDocumentTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'doctype' => 'HD Ticket', 'name' => 'HD-1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Help', $result['data']['document']['subject']);
        $this->assertArrayNotHasKey('client_secret', $result['data']['document']);
    }

    public function test_unconfigured_site_returns_frappe_not_configured(): void
    {
        $client                = new FakeFrappeClient();
        $client->configured    = false;
        $client->configuration = 'The Frappe integration is disabled.';

        $result = ( new FrappeSearchDoctypesTool(new ArrayErrorFactory(), $client) )->execute(array(), self::CONTEXT);

        $this->assertSame('frappe_not_configured', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_client_failure_maps_to_the_canonical_envelope(): void
    {
        $client        = new FakeFrappeClient();
        $client->throw = new FrappeApiException(
            'The Frappe site is rate-limiting this integration.',
            'frappe_rate_limited',
            429,
            '',
            30,
            array( 'status' => 429 )
        );

        $result = ( new FrappeCountDocumentsTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'doctype' => 'HD Ticket' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_rate_limited', $result['error']['code']);
        $this->assertSame(429, $result['error']['data']['status']);
        $this->assertSame(30, $result['error']['data']['retry_after']);
    }

    public function test_list_comments_filters_by_reference_and_orders_oldest_first(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'         => 'c1',
                'comment_type' => 'Comment',
                'comment_by'   => 'agent@example.com',
                'creation'     => '2026-12-01 10:00:00',
                'content'      => 'First reply',
                'api_secret'   => 'shh',
            ),
        );
        $client->hasNext = true;

        $result = ( new FrappeListCommentsTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'reference_doctype' => 'HD Ticket',
                'reference_name'    => 'HD-1',
                'limit'             => 25,
                'start'             => 5,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $call = $client->calls[0];

        $this->assertSame('Comment', $call['doctype']);
        $this->assertSame(
            array(
                'reference_doctype' => 'HD Ticket',
                'reference_name'    => 'HD-1',
            ),
            $call['filters']
        );
        $this->assertSame('creation asc', $call['order_by']);
        $this->assertSame(25, $call['limit']);
        $this->assertSame(5, $call['start']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertTrue($result['data']['has_next_page']);
        $this->assertArrayNotHasKey('api_secret', $result['data']['items'][0]);
    }

    public function test_list_comments_requires_a_document_reference(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeListCommentsTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'reference_doctype' => 'HD Ticket' ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_list_reports_hides_disabled_by_default(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeListReportsTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'doctype' => 'HD Ticket' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $call = $client->calls[0];

        $this->assertSame('Report', $call['doctype']);
        $this->assertSame(
            array(
                'ref_doctype' => 'HD Ticket',
                'disabled'    => 0,
            ),
            $call['filters']
        );
        $this->assertSame('name asc', $call['order_by']);
    }

    public function test_run_report_truncates_and_redacts(): void
    {
        $client         = new FakeFrappeClient();
        $client->report = array(
            'columns'        => array( array( 'label' => 'Table' ) ),
            'result'         => array(
                array( 'table' => 'tabDocField', 'api_secret' => 'shh' ),
                array( 'table' => 'tabDocPerm' ),
                array( 'table' => 'tabUser' ),
            ),
            'execution_time' => 0.12,
        );

        $result = ( new FrappeRunReportTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'report_name' => 'Database Storage Usage By Tables',
                'filters'     => array( 'company' => 'Acme' ),
                'limit'       => 2,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertTrue($result['data']['truncated']);
        $this->assertArrayNotHasKey('api_secret', $result['data']['result'][0]);
        $this->assertSame(0.12, $result['data']['execution_time']);
        $this->assertSame(
            array( 'Database Storage Usage By Tables', array( 'company' => 'Acme' ) ),
            $client->calls[0]['report']
        );
    }

    public function test_run_report_rejects_a_bad_name_before_calling(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeRunReportTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'report_name' => '../etc/passwd' ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_aggregate_count_needs_no_field_and_records_the_call(): void
    {
        $client            = new FakeFrappeClient();
        $client->aggregate = 42;

        $result = ( new FrappeAggregateTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype'  => 'HD Ticket',
                'function' => 'count',
                'filters'  => array( 'status' => 'Open' ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(42, $result['data']['value']);
        $this->assertNull($result['data']['field']);
        $this->assertSame(
            array( 'aggregate' => array( 'HD Ticket', 'count', '', array( 'status' => 'Open' ) ) ),
            $client->calls[0]
        );
    }

    public function test_aggregate_sum_unwraps_the_scalar(): void
    {
        $client            = new FakeFrappeClient();
        $client->aggregate = 2000.5;

        $result = ( new FrappeAggregateTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype'  => 'CRM Lead',
                'function' => 'sum',
                'field'    => 'annual_revenue',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2000.5, $result['data']['value']);
        $this->assertSame('annual_revenue', $result['data']['field']);
        $this->assertSame(
            array( 'aggregate' => array( 'CRM Lead', 'sum', 'annual_revenue', array() ) ),
            $client->calls[0]
        );
    }

    public function test_aggregate_refuses_a_sensitive_field_before_calling(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeAggregateTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype'  => 'Salary Slip',
                'function' => 'sum',
                'field'    => 'gross_pay',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_aggregate_rejects_an_unknown_function_before_calling(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeAggregateTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype'  => 'HD Ticket',
                'function' => 'median',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_redaction_uses_the_configured_terms_as_tokens(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'        => 'EMP-1',
                'gross_pay'   => 5000,
                'salary_mode' => 'Bank',
                'class_name'  => 'Grade A',
            ),
        );

        $result = ( new FrappeListDocumentsTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype' => 'Employee',
                'fields'  => array( 'name', 'gross_pay', 'salary_mode', 'class_name' ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $row = $result['data']['items'][0];

        $this->assertArrayNotHasKey('gross_pay', $row);
        $this->assertArrayNotHasKey('salary_mode', $row);
        $this->assertSame('Grade A', $row['class_name']);
    }

    public function test_redaction_can_be_disabled_with_none(): void
    {
        $client            = new FakeFrappeClient();
        $client->sensitive = array();
        $client->documents = array( array( 'name' => 'EMP-1', 'gross_pay' => 5000 ) );

        $result = ( new FrappeListDocumentsTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'doctype' => 'Employee',
                'fields'  => array( 'name', 'gross_pay' ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(5000, $result['data']['items'][0]['gross_pay']);
    }

    public function test_ar_ageing_buckets_by_due_date_and_ranks_parties_by_overdue(): void
    {
        $client            = new FakeFrappeClient();
        $client->count     = 4;
        $client->documents = array(
            array(
                'name'               => 'SINV-1',
                'customer'           => 'C1',
                'customer_name'      => 'Alpha Ltd',
                'posting_date'       => '2026-10-01',
                'due_date'           => '2026-11-01',
                'outstanding_amount' => 100,
                'status'             => 'Overdue',
            ),
            array(
                'name'               => 'SINV-2',
                'customer'           => 'C1',
                'customer_name'      => 'Alpha Ltd',
                'posting_date'       => '2026-11-30',
                'due_date'           => '2026-12-10',
                'outstanding_amount' => 50,
                'status'             => 'Partly Paid',
            ),
            array(
                'name'               => 'SINV-3',
                'customer'           => 'C2',
                'customer_name'      => 'Beta SA',
                'posting_date'       => '2026-05-01',
                'due_date'           => '2026-06-01',
                'outstanding_amount' => 300,
                'status'             => 'Overdue',
            ),
            array(
                'name'               => 'SINV-4',
                'customer'           => 'C3',
                'customer_name'      => 'Paid Inc',
                'posting_date'       => '2026-01-01',
                'due_date'           => '2026-02-01',
                'outstanding_amount' => 0,
                'status'             => 'Paid',
            ),
            array(
                'name'               => 'SINV-5',
                'customer'           => 'C4',
                'customer_name'      => 'Undated Co',
                'posting_date'       => '2026-11-01',
                'outstanding_amount' => 70,
                'status'             => 'Unpaid',
            ),
        );

        $result = ( new FrappeErpArAgeingTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'as_of' => '2026-12-05' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame('Sales Invoice', $data['doctype']);
        $this->assertSame('2026-12-05', $data['as_of']);
        $this->assertSame(4, $data['totals']['invoices']);
        $this->assertSame(3, $data['totals']['parties']);
        $this->assertSame(520.0, $data['totals']['outstanding']);
        $this->assertSame(400.0, $data['totals']['overdue']);
        $this->assertSame(1, $data['totals']['undated']);
        $this->assertFalse($data['truncated']);

        $this->assertSame(
            array( 'current' => array( 2, 120.0 ), '1-30' => array( 0, 0.0 ), '31-60' => array( 1, 100.0 ),
                '61-90' => array( 0, 0.0 ), '91-180' => array( 0, 0.0 ), '181+' => array( 1, 300.0 ) ),
            $this->bucketMap($data['buckets'])
        );

        $this->assertSame(array( 'C2', 'C1', 'C4' ), array_column($data['parties'], 'party'));
        $this->assertSame('Beta SA', $data['parties'][0]['party_name']);
        $this->assertSame(300.0, $data['parties'][0]['overdue']);
        $this->assertSame(150.0, $data['parties'][1]['outstanding']);
        $this->assertSame(187, $data['parties'][0]['max_days_overdue']);

        $this->assertSame(
            array( 'docstatus' => 1 ),
            $client->calls[0]['filters']
        );
        $this->assertSame('outstanding_amount desc', $client->calls[0]['order_by']);
        $this->assertSame(array( 'Sales Invoice', array( 'docstatus' => 1 ) ), $client->calls[1]['count']);
    }

    public function test_ap_ageing_filters_to_one_supplier_and_reports_truncation(): void
    {
        $client            = new FakeFrappeClient();
        $client->count     = 10;
        $client->documents = array(
            array(
                'name'               => 'PINV-1',
                'supplier'           => 'S1',
                'supplier_name'      => 'Vendor One',
                'posting_date'       => '2026-10-01',
                'due_date'           => '2026-10-15',
                'outstanding_amount' => 250,
                'status'             => 'Overdue',
            ),
            array(
                'name'               => 'PINV-2',
                'supplier'           => 'S1',
                'supplier_name'      => 'Vendor One',
                'posting_date'       => '2026-11-01',
                'due_date'           => '2026-12-20',
                'outstanding_amount' => 100,
                'status'             => 'Unpaid',
            ),
        );

        $result = ( new FrappeErpApAgeingTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'as_of'   => '2026-12-05',
                'company' => 'Acme Ltd',
                'supplier' => 'S1',
                'top'     => 5,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame('Purchase Invoice', $data['doctype']);
        $this->assertSame(
            array( 'docstatus' => 1, 'company' => 'Acme Ltd', 'supplier' => 'S1' ),
            $client->calls[0]['filters']
        );
        $this->assertSame(2, $data['scanned']);
        $this->assertSame(10, $data['matching']);
        $this->assertTrue($data['truncated']);
        $this->assertSame(350.0, $data['totals']['outstanding']);
        $this->assertSame(250.0, $data['totals']['overdue']);
        $this->assertSame(51, $data['parties'][0]['max_days_overdue']);
    }

    public function test_ageing_rejects_a_malformed_as_of_before_calling(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeErpArAgeingTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'as_of' => '2026-13-40' ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_lending_summary_derives_outstanding_and_distributes_dpd(): void
    {
        $client            = new FakeFrappeClient();
        $client->count     = 4;
        $client->documents = array(
            array(
                'name'                => 'LOAN-1',
                'loan_product'        => 'Personal',
                'loan_amount'         => 1000,
                'total_payment'       => 1200,
                'total_amount_paid'   => 200,
                'disbursed_amount'    => 1000,
                'days_past_due'       => 45,
                'is_npa'              => 0,
                'manual_npa'          => 0,
                'classification_name' => 'Substandard',
                'applicant'           => 'A1',
            ),
            array(
                'name'                => 'LOAN-2',
                'loan_product'        => 'Personal',
                'loan_amount'         => 500,
                'total_payment'       => 600,
                'total_amount_paid'   => 600,
                'disbursed_amount'    => 500,
                'days_past_due'       => 0,
                'is_npa'              => 0,
                'manual_npa'          => 0,
                'classification_name' => 'Standard',
                'applicant'           => 'A2',
            ),
            array(
                'name'                => 'LOAN-3',
                'loan_product'        => 'Business',
                'loan_amount'         => 2000,
                'total_payment'       => 2500,
                'total_amount_paid'   => 1000,
                'disbursed_amount'    => 2000,
                'days_past_due'       => 200,
                'is_npa'              => 1,
                'manual_npa'          => 0,
                'classification_name' => 'Loss',
                'applicant'           => 'A3',
            ),
            array(
                'name'                => 'LOAN-4',
                'loan_product'        => 'Business',
                'loan_amount'         => 800,
                'total_payment'       => 900,
                'total_amount_paid'   => 900,
                'disbursed_amount'    => 800,
                'days_past_due'       => 10,
                'is_npa'              => 0,
                'manual_npa'          => 0,
                'classification_name' => 'Standard',
                'applicant'           => 'A4',
            ),
        );

        $result = ( new FrappeLendingBookSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'top' => 1 ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame('Loan', $data['doctype']);
        $this->assertSame(array( 'status' => 'Active' ), $client->calls[0]['filters']);
        $this->assertSame('loan_amount desc', $client->calls[0]['order_by']);

        $this->assertSame(4, $data['totals']['loans']);
        $this->assertSame(2, $data['totals']['active_loans']);
        $this->assertSame(4300.0, $data['totals']['principal']);
        $this->assertSame(2500.0, $data['totals']['outstanding']);
        $this->assertSame(2, $data['totals']['overdue_loans']);
        $this->assertSame(2500.0, $data['totals']['overdue']);
        $this->assertSame(1, $data['totals']['npa_loans']);
        $this->assertSame(1500.0, $data['totals']['npa_outstanding']);
        $this->assertSame(200, $data['totals']['max_days_past_due']);

        $this->assertSame(
            array( 'current' => array( 0, 0.0 ), '1-30' => array( 0, 0.0 ), '31-60' => array( 1, 1000.0 ),
                '61-90' => array( 0, 0.0 ), '91-180' => array( 0, 0.0 ), '181+' => array( 1, 1500.0 ) ),
            $this->bucketMap($data['buckets'])
        );

        $this->assertSame(array( 'Business' ), array_column($data['products'], 'loan_product'));
        $this->assertSame(2000.0, $data['products'][0]['principal']);
        $this->assertSame(1, $data['products'][0]['npa_loans']);
        $this->assertSame(200, $data['products'][0]['max_days_past_due']);

        $this->assertSame(array( 'Loss', 'Substandard' ), array_column($data['classifications'], 'classification'));
    }

    public function test_lending_summary_rejects_an_unknown_status_before_calling(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeLendingBookSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'status' => 'Approved' ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_lookup_item_merges_code_and_name_matches_and_enriches_a_single_item(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'item_code' => 'SKU-1', 'item_name' => 'Leather Glove', 'stock_uom' => 'Nos' ),
            ),
            array(
                array( 'item_code' => 'SKU-1', 'item_name' => 'Leather Glove', 'stock_uom' => 'Nos' ),
            ),
        );
        $client->aggregateQueue = array( 100, 2500.5 );
        $client->count          = 2;

        $result = ( new FrappeErpLookupItemTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'glove' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame('SKU-1', $result['data']['items'][0]['item_code']);
        $this->assertSame(
            array( 'actual_qty' => 100.0, 'stock_value' => 2500.5, 'warehouses' => 2 ),
            $result['data']['stock']
        );
        $this->assertSame(
            array( 'disabled' => 0, 'item_code' => array( 'like', '%glove%' ) ),
            $client->calls[0]['filters']
        );
        $this->assertSame(
            array( 'disabled' => 0, 'item_name' => array( 'like', '%glove%' ) ),
            $client->calls[1]['filters']
        );
        $this->assertSame(
            array( 'aggregate' => array( 'Bin', 'sum', 'actual_qty', array( 'item_code' => 'SKU-1' ) ) ),
            $client->calls[2]
        );
    }

    public function test_lookup_item_deduplicates_and_reports_truncation(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'item_code' => 'A', 'item_name' => 'Alpha' ),
                array( 'item_code' => 'B', 'item_name' => 'Beta' ),
            ),
            array(
                array( 'item_code' => 'B', 'item_name' => 'Beta' ),
                array( 'item_code' => 'C', 'item_name' => 'Gamma' ),
            ),
        );

        $result = ( new FrappeErpLookupItemTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'query'            => 'a',
                'limit'            => 2,
                'include_disabled' => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertTrue($result['data']['truncated']);
        $this->assertNull($result['data']['stock']);
        $this->assertSame(
            array( 'item_code' => array( 'like', '%a%' ) ),
            $client->calls[0]['filters']
        );
        $this->assertCount(2, $client->calls);
    }

    public function test_stock_position_totals_warehouses_and_negatives(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'item_code'     => 'A',
                    'warehouse'     => 'WH-1',
                    'actual_qty'    => 10,
                    'reserved_qty'  => 2,
                    'projected_qty' => 12,
                    'stock_value'   => 100,
                ),
                array(
                    'item_code'     => 'A',
                    'warehouse'     => 'WH-2',
                    'actual_qty'    => 5,
                    'reserved_qty'  => 1,
                    'projected_qty' => 6,
                    'stock_value'   => 50,
                ),
                array(
                    'item_code'     => 'B',
                    'warehouse'     => 'WH-1',
                    'actual_qty'    => 0,
                    'reserved_qty'  => 0,
                    'projected_qty' => 0,
                    'stock_value'   => 0,
                ),
                array(
                    'item_code'     => 'C',
                    'warehouse'     => 'WH-1',
                    'actual_qty'    => -3,
                    'reserved_qty'  => 0,
                    'projected_qty' => -3,
                    'stock_value'   => -30,
                ),
            ),
            array(
                array(
                    'item_code'   => 'C',
                    'warehouse'   => 'WH-1',
                    'actual_qty'  => -3,
                    'stock_value' => -30,
                    'stock_uom'   => 'Nos',
                ),
            ),
        );
        $client->count     = 5;

        $result = ( new FrappeErpStockPositionTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame(3, $data['totals']['bins']);
        $this->assertSame(2, $data['totals']['items']);
        $this->assertSame(2, $data['totals']['warehouses']);
        $this->assertSame(12.0, $data['totals']['actual_qty']);
        $this->assertSame(3.0, $data['totals']['reserved_qty']);
        $this->assertSame(15.0, $data['totals']['projected_qty']);
        $this->assertSame(120.0, $data['totals']['stock_value']);
        $this->assertCount(1, $data['negatives']);
        $this->assertSame('C', $data['negatives'][0]['item_code']);
        $this->assertSame(4, $data['scanned']);
        $this->assertSame(5, $data['matching']);
        $this->assertTrue($data['truncated']);
        $this->assertSame('WH-1', $data['warehouses'][0]['warehouse']);
        $this->assertSame(2, $data['warehouses'][0]['items']);
        $this->assertSame(70.0, $data['warehouses'][0]['stock_value']);
        $this->assertSame(
            array( 'actual_qty' => array( '<', 0 ) ),
            $client->calls[1]['filters']
        );
    }

    public function test_project_health_detail_summarises_tasks(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'                 => 'P1',
                'status'               => 'Open',
                'percent_complete'     => 40,
                'total_billed_amount'  => 1000,
                'total_costing_amount' => 800,
            ),
        );
        $client->listQueue = array(
            array(
                array( 'name' => 'T1', 'status' => 'Completed', 'progress' => 100, 'exp_end_date' => '2000-01-01' ),
                array( 'name' => 'T2', 'status' => 'Working', 'progress' => 50, 'exp_end_date' => '2000-01-01' ),
                array( 'name' => 'T3', 'status' => 'Open', 'progress' => 0, 'exp_end_date' => '2999-12-31' ),
                array( 'name' => 'T4', 'status' => 'Cancelled', 'progress' => 100, 'exp_end_date' => '2000-01-01' ),
            ),
        );
        $client->count     = 4;

        $result = ( new FrappeErpProjectHealthTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'project' => 'P1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame('detail', $data['mode']);
        $this->assertSame('P1', $data['project']['name']);
        $this->assertSame(
            array( 'Completed' => 1, 'Working' => 1, 'Open' => 1, 'Cancelled' => 1 ),
            $data['tasks']['by_status']
        );
        $this->assertSame(1, $data['tasks']['overdue']);
        $this->assertSame(62.5, $data['tasks']['avg_progress']);
        $this->assertSame(4, $data['tasks']['scanned']);
        $this->assertFalse($data['tasks']['truncated']);
        $this->assertCount(1, $data['tasks']['next_due']);
        $this->assertSame('T3', $data['tasks']['next_due'][0]['name']);
        $this->assertSame(
            array( 'project' => 'P1', 'is_group' => 0 ),
            $client->calls[1]['filters']
        );
    }

    public function test_project_health_portfolio_reports_at_risk_projects(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'                 => 'P1',
                'status'               => 'Open',
                'expected_end_date'    => '2000-01-01',
                'percent_complete'     => 50,
                'total_costing_amount' => 100,
                'total_billed_amount'  => 200,
            ),
            array(
                'name'                 => 'P2',
                'status'               => 'Completed',
                'expected_end_date'    => '2000-01-01',
                'percent_complete'     => 100,
                'total_costing_amount' => 300,
                'total_billed_amount'  => 400,
            ),
            array(
                'name'                 => 'P3',
                'status'               => 'On hold',
                'expected_end_date'    => '2999-12-31',
                'percent_complete'     => 25,
                'total_costing_amount' => 50,
                'total_billed_amount'  => 0,
            ),
        );
        $client->count     = 3;

        $result = ( new FrappeErpProjectHealthTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame('portfolio', $data['mode']);
        $this->assertSame(3, $data['totals']['projects']);
        $this->assertSame(2, $data['totals']['open']);
        $this->assertSame(1, $data['totals']['at_risk']);
        $this->assertSame(58.3, $data['totals']['avg_percent_complete']);
        $this->assertSame(450.0, $data['totals']['total_costing_amount']);
        $this->assertSame(600.0, $data['totals']['total_billed_amount']);
        $this->assertCount(1, $data['at_risk']);
        $this->assertSame('P1', $data['at_risk'][0]['name']);
        $this->assertSame(
            array( 'Open' => 1, 'Completed' => 1, 'On hold' => 1 ),
            $data['by_status']
        );
        $this->assertSame(array( 'is_active' => 'Yes' ), $client->calls[0]['filters']);
    }

    public function test_financial_summary_maps_rows_and_headline_totals(): void
    {
        $client         = new FakeFrappeClient();
        $client->report = array(
            'columns'        => array(
                array( 'fieldname' => 'account', 'label' => 'Account' ),
                array( 'fieldname' => 'dec_2026', 'label' => '2026' ),
            ),
            'result'         => array(
                array( 'Income', '1000.50' ),
                array( 'Expense', '400.25' ),
            ),
            'report_summary' => array(
                array( 'label' => 'Total Income This Year', 'value' => 1000.5, 'currency' => 'USD' ),
                array( 'label' => 'Total Expense This Year', 'value' => 400.25, 'currency' => 'USD' ),
                array( 'label' => 'Profit This Year', 'value' => 600.25, 'currency' => 'USD' ),
            ),
            'execution_time' => 0.4,
        );

        $result = ( new FrappeErpFinancialSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'report'    => 'profit_and_loss',
                'company'   => 'Acme',
                'from_date' => '2026-01-01',
                'to_date'   => '2026-12-31',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame('Profit and Loss Statement', $data['report_name']);
        $this->assertSame('USD', $data['currency']);
        $this->assertSame(
            array( 'account' => 'Income', 'dec_2026' => '1000.50' ),
            $data['rows'][0]
        );
        $this->assertSame(600.25, $data['totals']['Profit This Year']);
        $this->assertSame('Date Range', $data['filters']['filter_based_on']);
        $this->assertSame('Yearly', $data['filters']['periodicity']);
        $this->assertSame(0, $data['filters']['accumulated_values']);
        $this->assertSame('Profit and Loss Statement', $client->calls[0]['report'][0]);
        $this->assertStringContainsString('Profit This Year 600.25', $result['message']);
    }

    public function test_financial_summary_trial_balance_derives_the_fiscal_year(): void
    {
        $client         = new FakeFrappeClient();
        $client->report = array(
            'columns'        => array( array( 'fieldname' => 'account' ) ),
            'result'         => array( array( 'account' => 'Cash', 'debit' => 10.0 ) ),
            'report_summary' => null,
        );

        $result = ( new FrappeErpFinancialSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'report'  => 'trial_balance',
                'company' => 'Acme',
                'to_date' => '2025-06-30',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame('2025', $data['filters']['fiscal_year']);
        $this->assertSame('Cash', $data['rows'][0]['account']);
        $this->assertNull($data['periodicity']);
        $this->assertSame(array(), $data['summary']);
        $this->assertSame(array(), $data['totals']);
    }

    public function test_financial_summary_rejects_a_reversed_range_before_calling(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeErpFinancialSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'company'   => 'Acme',
                'from_date' => '2026-12-31',
                'to_date'   => '2026-01-01',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_ageing_top_limits_the_party_rows(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'customer'           => 'C1',
                'customer_name'      => 'One',
                'due_date'           => '2026-11-01',
                'outstanding_amount' => 100,
            ),
            array(
                'customer'           => 'C2',
                'customer_name'      => 'Two',
                'due_date'           => '2026-11-01',
                'outstanding_amount' => 50,
            ),
        );
        $client->count     = 2;

        $result = ( new FrappeErpArAgeingTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'as_of' => '2026-12-05',
                'top'   => 1,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['data']['parties']);
        $this->assertSame('C1', $result['data']['parties'][0]['party']);
    }

    public function test_reorder_suggestions_join_bins_and_rank_by_shortfall(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'parent'                    => 'I1',
                    'warehouse'                 => 'WH-1',
                    'warehouse_reorder_level'   => 10,
                    'warehouse_reorder_qty'     => 50,
                ),
                array(
                    'parent'                    => 'I2',
                    'warehouse'                 => 'WH-1',
                    'warehouse_reorder_level'   => 5,
                    'warehouse_reorder_qty'     => 0,
                ),
                array(
                    'parent'                    => 'I3',
                    'warehouse'                 => 'WH-2',
                    'warehouse_reorder_level'   => 8,
                    'warehouse_reorder_qty'     => 8,
                ),
                array(
                    'parent'                    => 'I4',
                    'warehouse'                 => 'WH-1',
                    'warehouse_reorder_level'   => 0,
                    'warehouse_reorder_qty'     => 20,
                ),
            ),
            array(
                array(
                    'item_code'     => 'I1',
                    'warehouse'     => 'WH-1',
                    'actual_qty'    => 4,
                    'ordered_qty'   => 0,
                    'projected_qty' => 4,
                    'stock_uom'     => 'Nos',
                ),
                array(
                    'item_code'     => 'I2',
                    'warehouse'     => 'WH-1',
                    'actual_qty'    => 20,
                    'ordered_qty'   => 0,
                    'projected_qty' => 20,
                    'stock_uom'     => 'Nos',
                ),
            ),
        );
        $client->countQueue = array( 4, 2 );

        $result = ( new FrappeErpReorderSuggestionsTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertSame(2, $data['totals']['below_level']);
        $this->assertSame(0, $data['totals']['unverified']);
        $this->assertSame(14.0, $data['totals']['shortfall']);
        $this->assertSame(54.0, $data['totals']['suggested_qty']);
        $this->assertTrue($data['bin_scan_complete']);
        $this->assertCount(2, $data['suggestions']);
        $this->assertSame('I3', $data['suggestions'][0]['item_code']);
        $this->assertSame(8.0, $data['suggestions'][0]['shortfall']);
        $this->assertSame('I1', $data['suggestions'][1]['item_code']);
        $this->assertSame(46.0, $data['suggestions'][1]['suggested_qty']);
        $this->assertSame(
            array( 'parenttype' => 'Item', 'warehouse' => array( '!=', '' ) ),
            $client->calls[0]['filters']
        );
        $this->assertSame(
            array(
                'item_code' => array( 'in', array( 'I1', 'I2', 'I3', 'I4' ) ),
                'warehouse' => array( 'in', array( 'WH-1', 'WH-2' ) ),
            ),
            $client->calls[2]['filters']
        );
    }

    public function test_reorder_suggestions_mark_missing_bins_unverified_when_the_scan_is_capped(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'parent'                  => 'I1',
                    'warehouse'               => 'WH-1',
                    'warehouse_reorder_level' => 10,
                    'warehouse_reorder_qty'   => 50,
                ),
                array(
                    'parent'                  => 'I3',
                    'warehouse'               => 'WH-2',
                    'warehouse_reorder_level' => 8,
                    'warehouse_reorder_qty'   => 8,
                ),
            ),
            array(
                array(
                    'item_code'     => 'I1',
                    'warehouse'     => 'WH-1',
                    'actual_qty'    => 4,
                    'ordered_qty'   => 0,
                    'projected_qty' => 4,
                    'stock_uom'     => 'Nos',
                ),
            ),
        );
        $client->countQueue = array( 2, 10 );

        $result = ( new FrappeErpReorderSuggestionsTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $data = $result['data'];

        $this->assertFalse($data['bin_scan_complete']);
        $this->assertSame(1, $data['totals']['unverified']);
        $this->assertSame(1, $data['totals']['below_level']);
        $this->assertSame('I1', $data['suggestions'][0]['item_code']);
        $this->assertStringContainsString('unverified', $result['message']);
    }

    public function test_reorder_suggestions_narrow_to_one_warehouse(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'parent'                  => 'I1',
                    'warehouse'               => 'WH-2',
                    'warehouse_reorder_level' => 5,
                    'warehouse_reorder_qty'   => 5,
                ),
            ),
            array(),
        );
        $client->countQueue = array( 1, 0 );

        $result = ( new FrappeErpReorderSuggestionsTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'warehouse' => 'WH-2' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(
            array( 'parenttype' => 'Item', 'warehouse' => 'WH-2' ),
            $client->calls[0]['filters']
        );
        $this->assertSame('WH-2', $result['data']['suggestions'][0]['warehouse']);
        $this->assertSame(5.0, $result['data']['suggestions'][0]['shortfall']);
        $this->assertTrue($result['data']['bin_scan_complete']);
    }

    public function test_wiki_search_merges_title_and_route_and_deduplicates(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'name' => 'p1', 'title' => 'Getting Started', 'route' => 'start', 'published' => 1 ),
            ),
            array(
                array( 'name' => 'p1', 'title' => 'Getting Started', 'route' => 'start', 'published' => 1 ),
                array( 'name' => 'p2', 'title' => 'Start here', 'route' => 'guide/start', 'published' => 1 ),
            ),
        );

        $result = ( new FrappeWikiSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'start' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertSame('p1', $result['data']['items'][0]['name']);
        $this->assertSame('p2', $result['data']['items'][1]['name']);
        $this->assertSame(
            array( 'is_group' => 0, 'is_published' => 1, 'title' => array( 'like', '%start%' ) ),
            $client->calls[0]['filters']
        );
        $this->assertSame(
            array( 'is_group' => 0, 'is_published' => 1, 'route' => array( 'like', '%start%' ) ),
            $client->calls[1]['filters']
        );
    }

    public function test_wiki_search_browses_a_route_prefix(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'name' => 'p3', 'title' => 'Warehouse', 'route' => 'erp/stock/warehouse', 'published' => 1 ),
            ),
        );

        $result = ( new FrappeWikiSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'route_prefix' => 'erp/' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame('erp/stock/warehouse', $result['data']['items'][0]['route']);
        $this->assertSame(
            array( 'is_group' => 0, 'is_published' => 1, 'route' => array( 'like', 'erp/%' ) ),
            $client->calls[0]['filters']
        );
        $this->assertCount(1, $client->calls);
    }

    public function test_wiki_search_requires_a_query_or_prefix(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeWikiSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_wiki_read_page_resolves_a_route(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array( array( array( 'name' => 'abc' ) ) );
        $client->documents = array(
            array(
                'name'     => 'abc',
                'title'    => 'Warehouse',
                'route'    => 'erp/stock/warehouse',
                'content'  => '# Warehouse',
                'modified' => '2026-01-01 00:00:00',
            ),
        );

        $result = ( new FrappeWikiReadPageTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'route' => 'erp/stock/warehouse' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('abc', $result['data']['page']['name']);
        $this->assertSame('# Warehouse', $result['data']['page']['content']);
        $this->assertSame(11, $result['data']['content_length']);
        $this->assertFalse($result['data']['truncated_content']);
        $this->assertSame(
            array( 'route' => 'erp/stock/warehouse' ),
            $client->calls[0]['filters']
        );
    }

    public function test_wiki_read_page_truncates_content(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'    => 'abc',
                'title'   => 'Long page',
                'route'   => 'long',
                'content' => 'abcdefgh',
            ),
        );

        $result = ( new FrappeWikiReadPageTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'page'      => 'abc',
                'max_chars' => 5,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('abcde', $result['data']['page']['content']);
        $this->assertSame(8, $result['data']['content_length']);
        $this->assertTrue($result['data']['truncated_content']);
    }

    public function test_wiki_read_page_requires_exactly_one_selector(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeWikiReadPageTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'page'  => 'abc',
                'route' => 'erp/abc',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_wiki_stale_pages_filters_by_cutoff_and_reports_days(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'     => 'old',
                'title'    => 'Old page',
                'route'    => 'erp/old',
                'modified' => gmdate('Y-m-d H:i:s', time() - 400 * 86400),
            ),
        );
        $client->count     = 3;

        $result = ( new FrappeWikiStalePagesTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'days' => 30 ),
            self::CONTEXT
        );

        $cutoff = gmdate('Y-m-d', time() - 30 * 86400) . ' 00:00:00';

        $this->assertTrue($result['success']);
        $this->assertSame(
            array(
                'modified'     => array( '<', $cutoff ),
                'is_group'     => 0,
                'is_published' => 1,
            ),
            $client->calls[0]['filters']
        );
        $this->assertSame(1, $result['data']['count']);
        $this->assertTrue(empty($result['data']['items'][0]['days_stale']) || $result['data']['items'][0]['days_stale'] >= 399);
        $this->assertTrue($result['data']['truncated']);
    }

    public function test_gameplan_digest_summarises_a_project(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'              => '7',
                'title'             => 'Platform',
                'team'              => 'Engineering',
                'tasks_count'       => 9,
                'discussions_count' => 4,
            ),
        );
        $client->listQueue = array(
            array(
                array(
                    'name'         => '101',
                    'title'        => 'Ship the bridge',
                    'status'       => 'Todo',
                    'priority'     => 'High',
                    'due_date'     => '2020-01-01',
                    'is_completed' => 0,
                    'assigned_to'  => 'dev@example.com',
                ),
                array(
                    'name'         => '102',
                    'title'        => 'Triage the queue',
                    'status'       => 'Todo',
                    'is_completed' => 1,
                    'due_date'     => '2020-01-02',
                ),
                array(
                    'name'         => '103',
                    'title'        => 'Write the docs',
                    'status'       => 'Done',
                    'is_completed' => 1,
                    'assigned_to'  => 'writer@example.com',
                ),
            ),
            array(
                array( 'name' => '201', 'title' => 'Kickoff', 'closed_at' => '', 'comments_count' => 3 ),
                array(
                    'name'          => '202',
                    'title'         => 'Old plan',
                    'closed_at'     => '2026-01-01 00:00:00',
                    'comments_count' => 0,
                ),
            ),
        );
        $client->countQueue = array( 9, 2, 1, 4 );

        $result = ( new FrappeGameplanProjectDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'project' => '7' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Platform', $result['data']['project']['title']);
        $this->assertSame(9, $result['data']['tasks']['total']);
        $this->assertSame(1, $result['data']['tasks']['overdue']);
        $this->assertSame(1, $result['data']['tasks']['overdue_in_window']);
        $this->assertSame(1, $result['data']['tasks']['unassigned']);
        $this->assertSame(array( 'Done' => 1, 'Todo' => 2 ), $result['data']['tasks']['by_status']);
        $this->assertSame(4, $result['data']['discussions']['total']);
        $this->assertSame(1, $result['data']['discussions']['open_in_window']);
        $this->assertSame(
            array( 'project' => '7' ),
            $client->calls[1]['filters']
        );
        $this->assertSame(
            array(
                'project'      => '7',
                'due_date'     => array( '<', gmdate('Y-m-d') ),
                'is_completed' => 0,
            ),
            $client->calls[3]['count'][1]
        );
        $this->assertSame(
            array(
                'project'  => '7',
                'due_date' => array( 'is', 'not set' ),
            ),
            $client->calls[4]['count'][1]
        );
    }

    public function test_gameplan_digest_lists_projects_by_title(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'name' => '7', 'title' => 'Platform' ),
                array( 'name' => '8', 'title' => 'Platform v2' ),
            ),
        );

        $result = ( new FrappeGameplanProjectDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'query' => 'plat',
                'limit' => 1,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertTrue($result['data']['truncated']);
        $this->assertSame(
            array( 'title' => array( 'like', '%plat%' ) ),
            $client->calls[0]['filters']
        );
    }

    public function test_gameplan_create_task_previews_and_validates(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeGameplanCreateTaskTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'title'    => 'Ship it',
                'project'  => '7',
                'status'   => 'In Progress',
                'priority' => 'High',
                'due_date' => '2026-12-31',
                'dry_run'  => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame('GP Task', $result['data']['doctype']);
        $this->assertSame('In Progress', $result['data']['would_create']['status']);
        $this->assertSame('2026-12-31', $result['data']['would_create']['due_date']);
        $this->assertSame(array(), $client->calls);

        $invalid = ( new FrappeGameplanCreateTaskTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'title'   => 'Ship it',
                'project' => '7',
                'status'  => 'Nope',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $invalid['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_gameplan_create_task_rejects_a_start_after_due(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeGameplanCreateTaskTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'title'      => 'Ship it',
                'project'    => '7',
                'start_date' => '2026-12-31',
                'due_date'   => '2026-12-01',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_gameplan_post_update_creates_a_discussion(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeGameplanPostUpdateTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'project' => '7',
                'title'   => 'Week 49 update',
                'content' => 'Shipped the bridge.',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('GP Discussion', $client->calls[0]['create'][0]);
        $this->assertSame(
            array(
                'project' => '7',
                'title'   => 'Week 49 update',
                'content' => 'Shipped the bridge.',
            ),
            $client->calls[0]['create'][1]
        );
    }

    public function test_gameplan_post_update_requires_a_body(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeGameplanPostUpdateTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'project' => '7',
                'title'   => 'Week 49 update',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_raven_channel_digest_lists_active_channels(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'name' => 'raven-engineering', 'channel_name' => 'engineering', 'type' => 'Public' ),
            ),
        );

        $result = ( new FrappeRavenChannelDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'eng' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('raven-engineering', $result['data']['channels'][0]['name']);
        $this->assertSame(
            array(
                'channel_name' => array( 'like', '%eng%' ),
                'is_archived'  => 0,
            ),
            $client->calls[0]['filters']
        );
    }

    public function test_raven_channel_digest_reads_a_channel(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array( 'name' => 'raven-engineering', 'channel_name' => 'engineering', 'type' => 'Public' ),
        );
        $client->listQueue = array(
            array(
                array( 'name' => 'm1', 'content' => 'Deploy is green.', 'owner' => 'dev@example.com' ),
                array( 'name' => 'm2', 'content' => 'Thanks.', 'owner' => 'ops@example.com' ),
            ),
        );
        $client->count = 2;

        $result = ( new FrappeRavenChannelDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'channel' => 'raven-engineering' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('engineering', $result['data']['channel']['channel_name']);
        $this->assertSame(2, $result['data']['messages']['total']);
        $this->assertSame('Deploy is green.', $result['data']['messages']['items'][0]['content']);
        $this->assertSame(
            array( 'channel_id' => 'raven-engineering' ),
            $client->calls[1]['filters']
        );
        $this->assertSame('creation desc', $client->calls[1]['order_by']);
    }

    public function test_raven_send_message_previews_a_reply_with_a_link(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeRavenSendMessageTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'channel'       => 'raven-engineering',
                'text'          => 'See the ticket.',
                'reply_to'      => 'abc123',
                'link_doctype'  => 'HD Ticket',
                'link_document' => 'HD-0001',
                'dry_run'       => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame('Raven Message', $result['data']['doctype']);
        $this->assertSame(1, $result['data']['would_create']['is_reply']);
        $this->assertSame('abc123', $result['data']['would_create']['linked_message']);
        $this->assertSame('HD Ticket', $result['data']['would_create']['link_doctype']);
        $this->assertSame('Text', $result['data']['would_create']['message_type']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_raven_send_message_requires_a_body(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeRavenSendMessageTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'channel' => 'raven-engineering' ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_raven_send_message_rejects_a_half_link(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeRavenSendMessageTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'channel'      => 'raven-engineering',
                'text'         => 'See the ticket.',
                'link_doctype' => 'HD Ticket',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_suite_find_file_excludes_trash_and_filters_kind(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'name'            => 'n1',
                    'title'           => 'Q4 plan',
                    'kind'            => 'document',
                    'content_doctype' => 'Sheet',
                    'content_docname' => 's1',
                ),
            ),
        );

        $result = ( new FrappeSuiteFindFileTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'query' => 'Q4',
                'kind'  => 'document',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame('s1', $result['data']['items'][0]['content_docname']);
        $this->assertSame(
            array(
                'title' => array( 'like', '%Q4%' ),
                'kind'  => 'document',
                'state' => 'Active',
            ),
            $client->calls[0]['filters']
        );
        $this->assertSame('Drive Node', $client->calls[0]['doctype']);
    }

    public function test_suite_find_file_rejects_an_unknown_kind(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteFindFileTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'kind' => 'spreadsheet' ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_suite_read_sheet_projects_cells_and_tabs(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array( 'name' => 's1', 'node' => 'n1', 'head_seq' => 12 ),
        );
        $client->listQueue = array(
            array(
                array( 'cell_id' => 'A1', 'sheet_name' => 'Data', 'raw_value' => 'Revenue' ),
                array( 'cell_id' => 'B1', 'sheet_name' => 'Data', 'raw_value' => '40' ),
                array(
                    'cell_id'    => 'A1',
                    'sheet_name' => 'Notes',
                    'raw_value'  => str_repeat('x', 2500),
                ),
            ),
        );
        $client->count = 5;

        $result = ( new FrappeSuiteReadSheetTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'sheet' => 's1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(5, $result['data']['total_cells']);
        $this->assertSame(array( 'Data', 'Notes' ), $result['data']['tabs_seen']);
        $this->assertSame(1, $result['data']['values_truncated']);
        $this->assertTrue($result['data']['cells'][2]['truncated']);
        $this->assertSame(2000, strlen($result['data']['cells'][2]['raw_value']));
        $this->assertSame(
            array( 'parent_sheet' => 's1' ),
            $client->calls[1]['filters']
        );
        $this->assertSame('sheet_name asc, cell_id asc', $client->calls[1]['order_by']);
    }

    public function test_suite_read_sheet_requires_a_sheet(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteReadSheetTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_suite_read_writer_doc_projects_the_readable_html(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'     => 'w1',
                'node'     => 'n1',
                'collab'   => 0,
                'settings' => '{"page":"A4"}',
                'html'     => '<p>Quarterly plan</p>',
            ),
        );

        $result = ( new FrappeSuiteReadWriterDocTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'document' => 'w1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['body_ready']);
        $this->assertFalse($result['data']['empty']);
        $this->assertSame('<p>Quarterly plan</p>', $result['data']['body']);
        $this->assertSame(21, $result['data']['body_chars']);
        $this->assertSame(21, $result['data']['returned_chars']);
        $this->assertFalse($result['data']['truncated_content']);
        $this->assertSame(13, $result['data']['document']['settings_bytes']);
        $this->assertSame('n1', $result['data']['document']['node']);
        $this->assertSame(
            array( 'name' => 'w1' ),
            $client->calls[0]['filters']
        );
        $this->assertSame('Writer Document', $client->calls[0]['doctype']);
    }

    public function test_suite_read_writer_doc_reports_an_unrendered_body(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'   => 'w1',
                'node'   => 'n1',
                'collab' => 1,
                'html'   => null,
            ),
        );

        $result = ( new FrappeSuiteReadWriterDocTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'document' => 'w1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['body_ready']);
        $this->assertFalse($result['data']['empty']);
        $this->assertNull($result['data']['body']);
        $this->assertSame('collab_body_not_rendered', $result['data']['reason']);
        $this->assertSame(0, $result['data']['returned_chars']);
    }

    public function test_suite_read_writer_doc_truncates_the_body(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'   => 'w1',
                'node'   => 'n1',
                'collab' => 0,
                'html'   => str_repeat('a', 25),
            ),
        );

        $result = ( new FrappeSuiteReadWriterDocTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'document'  => 'w1',
                'max_chars' => 10,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['truncated_content']);
        $this->assertSame(25, $result['data']['body_chars']);
        $this->assertSame(10, $result['data']['returned_chars']);
        $this->assertSame(str_repeat('a', 10), $result['data']['body']);
    }

    public function test_suite_read_writer_doc_resolves_a_drive_node(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(),
            array(
                array(
                    'name'   => 'w1',
                    'node'   => 'n1',
                    'collab' => 0,
                    'html'   => '<p>From the node</p>',
                ),
            ),
        );

        $result = ( new FrappeSuiteReadWriterDocTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'document' => 'n1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('w1', $result['data']['document']['name']);
        $this->assertSame('<p>From the node</p>', $result['data']['body']);
        $this->assertSame(array( 'name' => 'n1' ), $client->calls[0]['filters']);
        $this->assertSame(array( 'node' => 'n1' ), $client->calls[1]['filters']);
    }

    public function test_suite_read_writer_doc_reports_a_missing_document(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteReadWriterDocTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'document' => 'w404' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_not_found', $result['error']['code']);
        $this->assertSame(2, count($client->calls));
    }

    public function test_suite_read_writer_doc_requires_a_document(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteReadWriterDocTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_suite_read_presentation_projects_slide_metadata(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array( array( 'name' => 'deck1' ) ),
            array(
                array(
                    'name'  => 'n1',
                    'title' => 'Q4 deck',
                    'state' => 'Active',
                ),
            ),
        );
        $client->documents = array(
            array(
                'name'         => 'deck1',
                'node'         => 'n1',
                'slug'         => 'q4',
                'theme'        => 'dark',
                'is_template'  => 0,
                'is_composite' => 0,
                'owner'        => 'admin@example.com',
                'modified'     => '2026-12-01 10:00:00',
                'content'      => base64_encode('yjs-state'),
                'slides'       => array(
                    array(
                        'idx'                     => 2,
                        'name'                    => 's2',
                        'elements'                => '{"blocks":[]}',
                        'thumbnail'               => 'data:image/png;base64,AAA',
                        'transition'              => 'fade',
                        'transition_duration'     => '0.5',
                        'advance_after'           => '10',
                        'background'              => '#fff',
                        'fade_unmatched_elements' => 0,
                    ),
                    array(
                        'idx'       => 1,
                        'name'      => 's1',
                        'elements'  => '{"blocks":[]}',
                        'thumbnail' => 'data:image/png;base64,BBB',
                    ),
                ),
            ),
        );

        $result = ( new FrappeSuiteReadPresentationTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'presentation' => 'deck1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['slide_total']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertTrue($result['data']['slides_available']);
        $this->assertFalse($result['data']['truncated']);
        $this->assertSame(1, $result['data']['slides'][0]['idx']);
        $this->assertSame('fade', $result['data']['slides'][1]['transition']);
        $this->assertArrayNotHasKey('elements', $result['data']['slides'][0]);
        $this->assertArrayNotHasKey('thumbnail', $result['data']['slides'][0]);
        $this->assertArrayNotHasKey('content', $result['data']['presentation']);
        $this->assertSame('Q4 deck', $result['data']['drive_node']['title']);
        $this->assertSame('Drive Node', $client->calls[2]['doctype']);
        $this->assertArrayHasKey('get', $client->calls[1]);
    }

    public function test_suite_read_presentation_never_returns_the_yjs_state(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array( array( 'name' => 'deck1' ) ),
            array(),
        );
        $client->documents = array(
            array(
                'name'    => 'deck1',
                'node'    => 'n1',
                'content' => 'THE-COLLAB-STATE',
                'slides'  => array(),
            ),
        );

        $result = ( new FrappeSuiteReadPresentationTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'presentation' => 'deck1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertStringNotContainsString('THE-COLLAB-STATE', (string) json_encode($result['data']));
        $this->assertFalse($result['data']['slides_available']);
    }

    public function test_suite_read_presentation_truncates_and_counts(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array( array( array( 'name' => 'deck1' ) ) );
        $client->documents = array(
            array(
                'name'   => 'deck1',
                'node'   => '',
                'slides' => array(
                    array( 'idx' => 1, 'name' => 's1' ),
                    array( 'idx' => 2, 'name' => 's2' ),
                    array( 'idx' => 3, 'name' => 's3' ),
                ),
            ),
        );

        $result = ( new FrappeSuiteReadPresentationTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'presentation' => 'deck1',
                'slide_limit'  => 2,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(3, $result['data']['slide_total']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertTrue($result['data']['truncated']);
    }

    public function test_suite_read_presentation_resolves_a_drive_node(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(),
            array( array( 'name' => 'deck1' ) ),
            array(),
        );
        $client->documents = array(
            array(
                'name'   => 'deck1',
                'node'   => 'n1',
                'slides' => array(),
            ),
        );

        $result = ( new FrappeSuiteReadPresentationTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'presentation' => 'n1' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array( 'name' => 'n1' ), $client->calls[0]['filters']);
        $this->assertSame(array( 'node' => 'n1' ), $client->calls[1]['filters']);
        $this->assertArrayHasKey('get', $client->calls[2]);
        $this->assertSame('Drive Node', $client->calls[3]['doctype']);
    }

    public function test_suite_read_presentation_reports_a_missing_deck(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteReadPresentationTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'presentation' => 'missing' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_not_found', $result['error']['code']);
        $this->assertSame(2, count($client->calls));
    }

    public function test_suite_read_presentation_requires_a_presentation(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteReadPresentationTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_suite_meet_room_digest_lists_rooms(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'name'         => 'abcd-efgh-ijkl',
                    'title'        => 'Standup',
                    'meeting_type' => 'open',
                    'owner'        => 'admin@example.com',
                    'allow_guest'  => 1,
                ),
                array(
                    'name'         => 'wxyz-1234-5678',
                    'title'        => 'Board',
                    'meeting_type' => 'restricted',
                    'owner'        => 'admin@example.com',
                ),
            ),
        );

        $result = ( new FrappeSuiteMeetRoomDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertFalse($result['data']['truncated']);
        $this->assertSame('Meet Room', $client->calls[0]['doctype']);
        $this->assertSame('modified desc', $client->calls[0]['order_by']);
        $this->assertSame(array(), $client->calls[0]['filters']);
    }

    public function test_suite_meet_room_digest_filters_by_title(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array( array( array( 'name' => 'abcd-efgh-ijkl', 'title' => 'Standup' ) ) );

        $result = ( new FrappeSuiteMeetRoomDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'Standup' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(
            array( 'title' => array( 'like', '%Standup%' ) ),
            $client->calls[0]['filters']
        );
    }

    public function test_suite_meet_room_digest_reads_one_room(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'           => 'abcd-efgh-ijkl',
                'title'          => 'Standup',
                'meeting_type'   => 'open',
                'owner'          => 'admin@example.com',
                'allow_guest'    => 1,
                'host_only_chat' => 0,
                'e2ee_enabled'   => 0,
                'calendar_event' => '',
                'creation'       => '2026-12-01 09:00:00',
                'modified'       => '2026-12-01 09:30:00',
                'members'        => array(
                    array( 'user' => 'a@example.com', 'user_name' => 'A' ),
                    array( 'user' => 'b@example.com', 'user_name' => 'B' ),
                ),
                'co_hosts'       => array( array( 'user' => 'c@example.com', 'user_name' => 'C' ) ),
                'waiting_room'   => array(),
                'banned_users'   => array( array( 'user' => 'd@example.com', 'user_name' => 'D' ) ),
            ),
        );
        $client->listQueue = array(
            array(
                array( 'name' => 'rec1', 'status' => 'Ready', 'artifact' => 'file1' ),
                array( 'name' => 'rec2', 'status' => 'Failed', 'failure_code' => 'capture_failed' ),
            ),
            array(
                array( 'name' => 'job1', 'status' => 'Ready', 'room_title' => 'Standup' ),
            ),
        );
        $client->countQueue = array( 2, 1 );

        $result = ( new FrappeSuiteMeetRoomDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'room' => 'abcd-efgh-ijkl' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['participants']['members']);
        $this->assertSame(1, $result['data']['participants']['co_hosts']);
        $this->assertSame(0, $result['data']['participants']['waiting_room']);
        $this->assertSame(1, $result['data']['participants']['banned_users']);
        $this->assertSame(2, $result['data']['recordings']['total']);
        $this->assertSame(1, $result['data']['transcriptions']['total']);
        $this->assertSame('Ready', $result['data']['recordings']['items'][0]['status']);
        $this->assertTrue($result['data']['room']['allow_guest']);
        $this->assertSame('Meet Recording', $client->calls[1]['doctype']);
        $this->assertSame('Meet Transcription Job', $client->calls[3]['doctype']);
    }

    public function test_suite_meet_room_digest_reports_a_missing_room(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteMeetRoomDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'room' => 'nope-nope-nope' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_not_found', $result['error']['code']);
        $this->assertSame(1, count($client->calls));
    }

    public function test_suite_meet_room_digest_truncates_items(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'         => 'abcd-efgh-ijkl',
                'title'        => 'Standup',
                'members'      => array(),
                'co_hosts'     => array(),
                'waiting_room' => array(),
                'banned_users' => array(),
            ),
        );
        $client->listQueue = array(
            array(
                array( 'name' => 'rec1' ),
                array( 'name' => 'rec2' ),
            ),
            array(),
        );
        $client->countQueue = array( 2, 0 );

        $result = ( new FrappeSuiteMeetRoomDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'room'       => 'abcd-efgh-ijkl',
                'item_limit' => 1,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['recordings']['total']);
        $this->assertCount(1, $result['data']['recordings']['items']);
        $this->assertTrue($result['data']['recordings']['truncated']);
    }

    public function test_suite_meet_room_digest_lists_without_arguments(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteMeetRoomDigestTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, count($client->calls));
    }

    public function test_suite_mail_search_projects_headers_and_filters(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'name'           => 'acct|m1',
                    'subject'        => 'Invoice',
                    'from_email'     => 'a@example.com',
                    'received_at'    => '2026-12-01 10:00:00',
                    'seen'           => 0,
                    'has_attachment' => 1,
                    'size'           => 1234,
                ),
                array(
                    'name'       => 'acct|m2',
                    'subject'    => 'Hello',
                    'from_email' => 'b@example.com',
                    'seen'       => 1,
                ),
            ),
        );
        $client->count = 5;

        $result = ( new FrappeSuiteMailSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'account'        => 'acct',
                'query'          => 'Invoice',
                'unread'         => true,
                'has_attachment' => true,
                'after'          => '2026-12-01T00:00:00Z',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertSame(2, $result['data']['total']);
        $this->assertFalse($result['data']['truncated']);
        $this->assertFalse($result['data']['messages'][0]['seen']);
        $this->assertTrue($result['data']['messages'][1]['seen']);
        $this->assertSame(
            array(
                'account'        => 'acct',
                'subject'        => 'Invoice',
                'not_keyword'    => '$seen',
                'has_attachment' => 1,
                'after'          => '2026-12-01T00:00:00Z',
            ),
            $client->calls[0]['filters']
        );
        $this->assertSame('received_at desc', $client->calls[0]['order_by']);
    }

    public function test_suite_mail_search_reports_a_truncated_window(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array( array( array( 'name' => 'acct|m1', 'subject' => 'Hello' ) ) );
        $client->hasNext   = true;

        $result = ( new FrappeSuiteMailSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'account' => 'acct' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertNull($result['data']['total']);
        $this->assertTrue($result['data']['truncated']);
    }

    public function test_suite_mail_search_resolves_a_single_account(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array( array( 'name' => 'acct' ) ),
            array( array( 'name' => 'acct|m1', 'subject' => 'Hello' ) ),
        );
        $client->count = 1;

        $result = ( new FrappeSuiteMailSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('acct', $result['data']['account']);
        $this->assertSame('JMAP Account', $client->calls[0]['doctype']);
        $this->assertSame('Mail Message', $client->calls[1]['doctype']);
        $this->assertSame(array( 'account' => 'acct' ), $client->calls[1]['filters']);
    }

    public function test_suite_mail_search_rejects_multiple_accounts(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'name' => 'acct-a' ),
                array( 'name' => 'acct-b' ),
            ),
        );

        $result = ( new FrappeSuiteMailSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(1, count($client->calls));
    }

    public function test_suite_mail_search_reads_one_message(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'        => 'acct|m1',
                'subject'     => 'Invoice',
                'from_email'  => 'a@example.com',
                'text_body'   => str_repeat('x', 25),
                'html_body'   => 'SECRET-HTML',
                'recipients'  => array(
                    array( 'type' => 'To', 'email' => 'to@example.com' ),
                    array( 'type' => 'Cc', 'email' => 'cc@example.com' ),
                    array( 'type' => 'Bcc', 'email' => 'bcc@secret.test' ),
                ),
                'attachments' => array(
                    array(
                        'filename' => 'a.pdf',
                        'type'     => 'application/pdf',
                        'size'     => 10,
                        'blob_id'  => 'BLOB-ID',
                        'file_url' => '/private/x',
                    ),
                ),
            ),
        );

        $result = ( new FrappeSuiteMailSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'message'   => 'acct|m1',
                'max_chars' => 10,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(25, $result['data']['body_chars']);
        $this->assertSame(10, $result['data']['returned_chars']);
        $this->assertTrue($result['data']['truncated_content']);
        $this->assertSame(1, $result['data']['recipients']['bcc_count']);
        $this->assertCount(1, $result['data']['recipients']['to']);
        $this->assertCount(1, $result['data']['recipients']['cc']);
        $this->assertSame('a.pdf', $result['data']['attachments'][0]['filename']);
        $this->assertArrayNotHasKey('blob_id', $result['data']['attachments'][0]);
        $this->assertArrayNotHasKey('file_url', $result['data']['attachments'][0]);
        $encoded = (string) json_encode($result['data']);
        $this->assertStringNotContainsString('SECRET-HTML', $encoded);
        $this->assertStringNotContainsString('bcc@secret.test', $encoded);
        $this->assertStringNotContainsString('BLOB-ID', $encoded);
    }

    public function test_suite_mail_search_reports_a_missing_message(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteMailSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'message' => 'acct|missing' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_not_found', $result['error']['code']);
        $this->assertSame(1, count($client->calls));
    }

    public function test_suite_mail_search_rejects_a_long_query(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteMailSearchTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => str_repeat('x', 201) ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_suite_calendar_agenda_lists_events(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'name'           => 'acct|e1',
                    'title'          => 'Standup',
                    'start'          => '2026-12-07T09:00:00Z',
                    'duration'       => 'PT30M',
                    'status'         => 'Confirmed',
                    'organizer'      => 'owner@example.com',
                    'calendars'      => array( array( 'calendar_name' => 'Work' ) ),
                    'locations'      => array( array( '_name' => 'Room 1' ) ),
                    'participants'   => array(
                        array( 'participation_status' => 'ACCEPTED' ),
                        array( 'participation_status' => 'DECLINED' ),
                    ),
                    'recurrence_rule' => '{"rrule":{"freq":"weekly"}}',
                ),
            ),
        );
        $client->count = 1;

        $result = ( new FrappeSuiteCalendarAgendaTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'account' => 'acct',
                'after'   => '2026-12-07T00:00:00Z',
                'query'   => 'Standup',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['count']);
        $this->assertSame(1, $result['data']['total']);
        $this->assertSame(array( 'Work' ), $result['data']['events'][0]['calendars']);
        $this->assertSame(array( 'Room 1' ), $result['data']['events'][0]['locations']);
        $this->assertSame(2, $result['data']['events'][0]['participant_count']);
        $this->assertSame(
            array( 'ACCEPTED' => 1, 'DECLINED' => 1 ),
            $result['data']['events'][0]['participant_status_counts']
        );
        $this->assertTrue($result['data']['events'][0]['recurring']);
        $this->assertSame(
            array(
                'account' => 'acct',
                'after'   => '2026-12-07T00:00:00Z',
                'title'   => 'Standup',
            ),
            $client->calls[0]['filters']
        );
        $this->assertSame('start asc', $client->calls[0]['order_by']);
    }

    public function test_suite_calendar_agenda_never_returns_participant_addresses(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'name'         => 'acct|e1',
                    'title'        => 'Review',
                    'participants' => array(
                        array( 'participation_status' => 'ACCEPTED', 'email' => 'secret@example.com' ),
                    ),
                    'links'        => array( array( 'href' => 'https://secret.example.com' ) ),
                    'alerts'       => array( array( 'action' => 'Email' ) ),
                ),
            ),
        );
        $client->count = 1;

        $result = ( new FrappeSuiteCalendarAgendaTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'account' => 'acct' ),
            self::CONTEXT
        );

        $encoded = (string) json_encode($result['data']);
        $this->assertStringNotContainsString('secret@example.com', $encoded);
        $this->assertStringNotContainsString('https://secret.example.com', $encoded);
        $this->assertSame(1, $result['data']['events'][0]['participant_count']);
    }

    public function test_suite_calendar_agenda_hides_attendee_counts(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'name'           => 'acct|e1',
                    'title'          => 'Private review',
                    'hide_attendees' => 1,
                    'participants'   => array(
                        array( 'participation_status' => 'ACCEPTED' ),
                        array( 'participation_status' => 'DECLINED' ),
                    ),
                ),
            ),
        );
        $client->count = 1;

        $result = ( new FrappeSuiteCalendarAgendaTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'account' => 'acct' ),
            self::CONTEXT
        );

        $this->assertTrue($result['data']['events'][0]['participants_hidden']);
        $this->assertNull($result['data']['events'][0]['participant_count']);
        $this->assertNull($result['data']['events'][0]['participant_status_counts']);
    }

    public function test_suite_calendar_agenda_resolves_a_single_account(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array( array( 'name' => 'acct' ) ),
            array( array( 'name' => 'acct|e1', 'title' => 'Review' ) ),
        );
        $client->count = 1;

        $result = ( new FrappeSuiteCalendarAgendaTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('JMAP Account', $client->calls[0]['doctype']);
        $this->assertSame('Calendar Event', $client->calls[1]['doctype']);
        $this->assertSame('acct', $client->calls[1]['filters']['account']);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
            $client->calls[1]['filters']['after']
        );
    }

    public function test_suite_calendar_agenda_reads_one_event(): void
    {
        $client            = new FakeFrappeClient();
        $client->documents = array(
            array(
                'name'        => 'acct|e1',
                'account'     => 'acct',
                'title'       => 'Review',
                'start'       => '2026-12-07T09:00:00Z',
                'duration'    => 'PT1H',
                'status'      => 'Tentative',
                'description' => str_repeat('x', 5000),
            ),
        );

        $result = ( new FrappeSuiteCalendarAgendaTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'event'     => 'acct|e1',
                'max_chars' => 100,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(5000, $result['data']['description_chars']);
        $this->assertSame(100, strlen((string) $result['data']['description']));
        $this->assertTrue($result['data']['truncated_content']);
        $this->assertSame('Review', $result['data']['event']['title']);
    }

    public function test_suite_calendar_agenda_reports_a_missing_event(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeSuiteCalendarAgendaTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'event' => 'acct|missing' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_not_found', $result['error']['code']);
        $this->assertSame(1, count($client->calls));
    }

    public function test_suite_calendar_agenda_rejects_multiple_accounts(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array( 'name' => 'acct-a' ),
                array( 'name' => 'acct-b' ),
            ),
        );

        $result = ( new FrappeSuiteCalendarAgendaTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(1, count($client->calls));
    }

    public function test_builder_page_audit_flags_metadata_gaps(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array(
                array(
                    'name'              => 'p1',
                    'page_title'        => 'Home',
                    'route'             => 'home',
                    'published'         => 1,
                    'meta_description'  => 'Welcome',
                    'meta_image'        => '/files/h.png',
                    'disable_indexing'  => 0,
                    'staging'           => 0,
                ),
                array(
                    'name'              => 'p2',
                    'page_title'        => 'Pricing',
                    'route'             => 'pricing',
                    'published'         => 1,
                    'meta_description'  => null,
                    'meta_image'        => null,
                    'disable_indexing'  => 0,
                    'staging'           => 0,
                ),
                array(
                    'name'              => 'p3',
                    'page_title'        => 'Docs',
                    'route'             => 'docs',
                    'published'         => 1,
                    'meta_description'  => 'Guides',
                    'meta_image'        => '/files/d.png',
                    'disable_indexing'  => 1,
                    'staging'           => 0,
                ),
            ),
        );

        $result = ( new FrappeBuilderPageAuditTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(3, $result['data']['count']);
        $this->assertSame(1, $result['data']['by_issue']['missing_meta_description']);
        $this->assertSame(1, $result['data']['by_issue']['missing_meta_image']);
        $this->assertSame(1, $result['data']['by_issue']['indexing_disabled']);
        $this->assertTrue($result['data']['pages'][1]['flags']['missing_meta_description']);
        $this->assertTrue($result['data']['pages'][1]['flags']['missing_meta_image']);
        $this->assertSame(array( 'published' => 1 ), $client->calls[0]['filters']);
        $this->assertSame('modified desc', $client->calls[0]['order_by']);
    }

    public function test_builder_page_audit_can_include_drafts(): void
    {
        $client            = new FakeFrappeClient();
        $client->listQueue = array(
            array( array( 'name' => 'p4', 'page_title' => 'Launch', 'published' => 0 ) ),
        );

        $result = ( new FrappeBuilderPageAuditTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'published_only' => false ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['data']['by_issue']['missing_meta_description']);
        $this->assertSame(array(), $client->calls[0]['filters']);
    }

    public function test_education_admissions_counts_by_status(): void
    {
        $client             = new FakeFrappeClient();
        $client->countQueue = array( 4, 2, 1, 1, 0 );
        $client->listQueue  = array(
            array(
                array(
                    'name'               => 'EDU-APP-1',
                    'first_name'         => 'Alice',
                    'application_status' => 'Applied',
                    'application_date'   => '2026-07-01',
                ),
                array(
                    'name'               => 'EDU-APP-2',
                    'first_name'         => 'Bob',
                    'application_status' => 'Applied',
                    'application_date'   => '2026-07-03',
                ),
            ),
        );

        $result = ( new FrappeEducationAdmissionsSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'program' => 'BSc Computer Science' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(4, $result['data']['total']);
        $this->assertSame(
            array( 'Applied' => 2, 'Approved' => 1, 'Rejected' => 1, 'Admitted' => 0 ),
            $result['data']['by_status']
        );
        $this->assertSame(2, $result['data']['count']);
        $this->assertSame(
            array( 'program' => 'BSc Computer Science' ),
            $client->calls[0]['count'][1]
        );
        $this->assertSame(
            array( 'program' => 'BSc Computer Science', 'application_status' => 'Applied' ),
            $client->calls[1]['count'][1]
        );
        $this->assertSame(
            array( 'program' => 'BSc Computer Science' ),
            $client->calls[5]['filters']
        );
    }

    public function test_education_admissions_rejects_an_invalid_program(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeEducationAdmissionsSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'program' => "bad\nname" ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_insights_query_list_projects_governance_fields(): void
    {
        $client            = new FakeFrappeClient();
        $client->count     = 2;
        $client->listQueue = array(
            array(
                array(
                    'name'            => 'QRY-0001',
                    'title'           => 'Revenue by month',
                    'data_source'     => 'Site DB',
                    'status'          => 'Execution Successful',
                    'last_execution'  => '2026-12-01 10:00:00',
                    'execution_time'  => 0.42,
                    'is_native_query' => 1,
                    'is_stored'       => 1,
                    'chart'           => 'CHART-1',
                    'owner'           => 'admin@example.com',
                    'modified'        => '2026-12-01 10:00:00',
                    'sql'             => 'select * from tabSalesInvoice',
                    'script'          => 'return 1',
                ),
                array(
                    'name'            => 'QRY-0002',
                    'title'           => 'Churn',
                    'data_source'     => 'Analytics',
                    'status'          => 'Execution Failed',
                    'is_script_query' => 1,
                    'modified'        => '2026-11-30 09:00:00',
                ),
            ),
            array(
                array( 'query' => 'QRY-0001', 'results_row_count' => 12 ),
            ),
        );

        $result = ( new FrappeInsightsQueryListTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'revenue' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['total']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertSame(
            array( 'Execution Failed' => 1, 'Execution Successful' => 1 ),
            $result['data']['by_status']
        );

        $first = $result['data']['queries'][0];
        $this->assertSame('QRY-0001', $first['name']);
        $this->assertSame('native', $first['kind']);
        $this->assertSame(12, $first['row_count']);
        $this->assertTrue($first['is_stored']);
        $this->assertArrayNotHasKey('sql', $first);
        $this->assertArrayNotHasKey('script', $first);

        $second = $result['data']['queries'][1];
        $this->assertSame('script', $second['kind']);
        $this->assertNull($second['row_count']);

        $this->assertNotContains('sql', $client->calls[0]['fields']);
        $this->assertNotContains('script', $client->calls[0]['fields']);
        $this->assertNotContains('filters', $client->calls[0]['fields']);
        $this->assertSame(
            array( 'title' => array( 'like', '%revenue%' ) ),
            $client->calls[0]['filters']
        );
        $this->assertSame('Insights Query Result', $client->calls[2]['doctype']);
        $this->assertSame(
            array( 'query' => array( 'in', array( 'QRY-0001', 'QRY-0002' ) ) ),
            $client->calls[2]['filters']
        );
    }

    public function test_insights_query_result_reads_metadata_without_rows(): void
    {
        $client              = new FakeFrappeClient();
        $client->documentMap = array(
            'Insights Query' => array(
                'name'           => 'QRY-0001',
                'title'          => 'Revenue by month',
                'data_source'    => 'Site DB',
                'status'         => 'Execution Successful',
                'last_execution' => '2026-12-01 10:00:00',
                'execution_time' => 0.42,
                'sql'            => 'select 1',
            ),
        );
        $client->listQueue   = array(
            array(
                array(
                    'name'              => 'RES-1',
                    'query'             => 'QRY-0001',
                    'results_row_count' => 5,
                    'modified'          => '2026-12-01 10:00:00',
                ),
            ),
        );

        $result = ( new FrappeInsightsQueryResultTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'QRY-0001' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['has_result']);
        $this->assertSame(5, $result['data']['result']['row_count']);
        $this->assertSame(array(), $result['data']['rows']);
        $this->assertSame(0, $result['data']['returned']);
        $this->assertArrayNotHasKey('sql', $result['data']['query']);
        $this->assertSame(
            array(
                'name',
                'title',
                'data_source',
                'status',
                'last_execution',
                'execution_time',
                'is_stored',
                'is_native_query',
                'is_assisted_query',
                'is_script_query',
                'chart',
                'owner',
                'modified',
            ),
            $client->calls[0]['get'][2]
        );
    }

    public function test_insights_query_result_includes_a_bounded_row_window(): void
    {
        $header = array(
            array( 'label' => 'Customer' ),
            array( 'label' => 'Amount' ),
            array( 'label' => 'password' ),
            array( 'label' => 'Detail' ),
            array( 'label' => 'Notes' ),
        );

        $client              = new FakeFrappeClient();
        $client->documentMap = array(
            'Insights Query'        => array( 'name' => 'QRY-0001', 'title' => 'Revenue by month' ),
            'Insights Query Result' => array(
                'results'           => (string) json_encode(
                    array(
                        $header,
                        array( 'Acme', '1234.50', 'hunter2', array( 'a' => 1 ), 'A very long note that exceeds the twenty character cap' ),
                        array( 'Beta', '20.00', 'swordfish', 'plain', 'ok' ),
                        array( 'Gamma', '5.00', 'pass', 'plain', 'ok' ),
                    )
                ),
                'results_row_count' => 3,
            ),
        );
        $client->listQueue   = array(
            array( array( 'name' => 'RES-1', 'query' => 'QRY-0001', 'results_row_count' => 3 ) ),
        );

        $result = ( new FrappeInsightsQueryResultTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'query'          => 'QRY-0001',
                'include_rows'   => true,
                'row_limit'      => 2,
                'max_cell_chars' => 20,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(
            array( 'Customer', 'Amount', 'password', 'Detail', 'Notes' ),
            $result['data']['columns']
        );
        $this->assertSame(2, $result['data']['returned']);
        $this->assertTrue($result['data']['truncated']);
        $this->assertSame(1, $result['data']['cells_capped']);

        $first = $result['data']['rows'][0];
        $this->assertSame('Acme', $first['Customer']);
        $this->assertSame('1234.50', $first['Amount']);
        $this->assertArrayNotHasKey('password', $first);
        $this->assertSame('{"a":1}', $first['Detail']);
        $this->assertSame('A very long note tha', $first['Notes']);

        $this->assertStringNotContainsString('hunter2', (string) json_encode($result['data']));
        $this->assertArrayNotHasKey('results', $result['data']);
    }

    public function test_insights_query_result_reports_a_never_executed_query(): void
    {
        $client              = new FakeFrappeClient();
        $client->documentMap = array(
            'Insights Query' => array(
                'name'   => 'QRY-0009',
                'title'  => 'Draft query',
                'status' => 'Pending',
            ),
        );
        $client->listQueue   = array( array() );

        $result = ( new FrappeInsightsQueryResultTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'QRY-0009', 'include_rows' => true ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['has_result']);
        $this->assertNull($result['data']['result']);
        $this->assertSame(array(), $result['data']['rows']);
        $this->assertStringContainsString('never been executed', $result['message']);
        $this->assertCount(2, $client->calls);
    }

    public function test_insights_query_result_requires_a_name(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeInsightsQueryResultTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_lms_batch_list_projects_batches(): void
    {
        $client            = new FakeFrappeClient();
        $client->count     = 2;
        $client->listQueue = array(
            array(
                array(
                    'name'                  => 'BATCH-0001',
                    'title'                 => 'Leadership 2026',
                    'start_date'            => '2026-12-01',
                    'end_date'              => '2026-12-20',
                    'seat_count'            => 30,
                    'published'             => 1,
                    'paid_batch'            => 1,
                    'amount'                => 250,
                    'currency'              => 'USD',
                    'category'              => 'Leadership',
                    'allow_self_enrollment' => 1,
                    'show_live_class'       => 1,
                ),
                array(
                    'name'       => 'BATCH-0002',
                    'title'      => 'Onboarding',
                    'seat_count' => 0,
                    'published'  => 1,
                ),
            ),
        );

        $result = ( new FrappeLmsBatchSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'query' => 'leader' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['total']);
        $this->assertSame(2, $result['data']['count']);

        $first = $result['data']['batches'][0];
        $this->assertSame('BATCH-0001', $first['name']);
        $this->assertSame(30, $first['seats']);
        $this->assertTrue($first['published']);
        $this->assertTrue($first['paid_batch']);
        $this->assertSame(250.0, $first['amount']);
        $this->assertNull($result['data']['batches'][1]['seats']);

        $this->assertSame(1, $client->calls[0]['filters']['published']);
        $this->assertSame(
            array( 'like', '%leader%' ),
            $client->calls[0]['filters']['title']
        );
        $this->assertNotContains('batch_details', $client->calls[0]['fields']);
        $this->assertSame('start_date desc', $client->calls[0]['order_by']);
    }

    public function test_lms_batch_detail_adds_enrolment_and_seats(): void
    {
        $client              = new FakeFrappeClient();
        $client->documentMap = array(
            'LMS Batch' => array(
                'name'       => 'BATCH-0001',
                'title'      => 'Leadership 2026',
                'seat_count' => 10,
                'published'  => 1,
            ),
        );
        $client->countQueue  = array( 4 );
        $client->listQueue   = array(
            array(
                array(
                    'name'        => 'ENR-1',
                    'member_name' => 'Alice',
                    'source'      => 'Website',
                    'payment'     => 'PAY-1',
                    'creation'    => '2026-12-01 09:00:00',
                ),
                array(
                    'name'        => 'ENR-2',
                    'member_name' => 'Bob',
                    'source'      => 'Website',
                    'payment'     => null,
                    'creation'    => '2026-12-02 09:00:00',
                ),
            ),
        );

        $result = ( new FrappeLmsBatchSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'batch' => 'BATCH-0001', 'limit' => 2 ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(10, $result['data']['seats']);
        $this->assertSame(4, $result['data']['enrolled']);
        $this->assertSame(6, $result['data']['seats_remaining']);
        $this->assertSame(2, $result['data']['count']);

        $first = $result['data']['members'][0];
        $this->assertSame('Alice', $first['member_name']);
        $this->assertTrue($first['has_payment']);
        $this->assertFalse($result['data']['members'][1]['has_payment']);
        $this->assertArrayNotHasKey('member', $first);

        $this->assertSame('LMS Batch Enrollment', $client->calls[1]['doctype']);
        $this->assertSame(array( 'batch' => 'BATCH-0001' ), $client->calls[1]['filters']);
        $this->assertSame('LMS Batch Enrollment', $client->calls[2]['count'][0]);
    }

    public function test_lms_batch_detail_reports_uncapped_seats(): void
    {
        $client              = new FakeFrappeClient();
        $client->documentMap = array(
            'LMS Batch' => array( 'name' => 'BATCH-0002', 'title' => 'Onboarding', 'seat_count' => 0 ),
        );
        $client->countQueue  = array( 7 );
        $client->listQueue   = array( array() );

        $result = ( new FrappeLmsBatchSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'batch' => 'BATCH-0002' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertNull($result['data']['seats']);
        $this->assertNull($result['data']['seats_remaining']);
        $this->assertSame(7, $result['data']['enrolled']);
    }

    public function test_lms_course_progress_splits_the_cohort(): void
    {
        $client                = new FakeFrappeClient();
        $client->documentMap   = array(
            'LMS Course' => array(
                'name'                 => 'Leadership 101',
                'title'                => 'Leadership 101',
                'published'            => 1,
                'status'               => 'Approved',
                'enrollments'          => 99,
                'lessons'              => 8,
                'enable_certification' => 1,
            ),
        );
        $client->countQueue    = array( 10, 4, 3 );
        $client->aggregateQueue = array( 62.5 );
        $client->listQueue     = array(
            array(
                array(
                    'member_name'          => 'Alice',
                    'progress'             => 100,
                    'current_lesson'       => 'L-8',
                    'role'                 => 'Member',
                    'enrollment_from_batch' => 'BATCH-0001',
                    'certificate'          => 'CERT-1',
                ),
                array(
                    'member_name' => 'Bob',
                    'progress'    => 40,
                    'role'        => 'Member',
                ),
            ),
        );

        $result = ( new FrappeLmsCourseProgressSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'course' => 'Leadership 101', 'limit' => 2 ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(10, $result['data']['total']);
        $this->assertSame(4, $result['data']['completed']);
        $this->assertSame(3, $result['data']['in_progress']);
        $this->assertSame(3, $result['data']['not_started']);
        $this->assertSame(0.4, $result['data']['completion_rate']);
        $this->assertSame(62.5, $result['data']['average_progress']);
        $this->assertSame(8, $result['data']['course']['lessons']);

        $alice = $result['data']['members'][0];
        $this->assertSame('Alice', $alice['member_name']);
        $this->assertSame(100.0, $alice['progress']);
        $this->assertTrue($alice['has_certificate']);
        $this->assertArrayNotHasKey('member', $alice);

        $this->assertSame(
            array( 'course' => 'Leadership 101', 'progress' => array( '>=', 100 ) ),
            $client->calls[2]['count'][1]
        );
        $this->assertSame(
            array( 'course' => 'Leadership 101', 'progress' => array( '<=', 0 ) ),
            $client->calls[3]['count'][1]
        );
        $this->assertSame('progress desc', $client->calls[4]['order_by']);
    }

    public function test_lms_course_progress_applies_a_batch_filter(): void
    {
        $client                 = new FakeFrappeClient();
        $client->documentMap    = array( 'LMS Course' => array( 'name' => 'C1', 'title' => 'Course' ) );
        $client->countQueue     = array( 3, 1, 1 );
        $client->aggregateQueue = array( 50 );
        $client->listQueue      = array( array() );

        $result = ( new FrappeLmsCourseProgressSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'course' => 'C1', 'batch' => 'BATCH-0001' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('BATCH-0001', $result['data']['batch']);
        $this->assertSame(3, $result['data']['total']);

        foreach (array( 1, 2, 3 ) as $index) {
            $this->assertSame('BATCH-0001', $client->calls[ $index ]['count'][1]['enrollment_from_batch']);
        }
    }

    public function test_lms_course_progress_requires_a_name(): void
    {
        $client = new FakeFrappeClient();

        $result = ( new FrappeLmsCourseProgressSummaryTool(new ArrayErrorFactory(), $client) )->execute(
            array(),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    /**
     * Bucket rows as bucket => [count, outstanding].
     *
     * @param list<array<string, mixed>> $buckets Payload buckets.
     * @return array<string, array{0: int, 1: float}>
     */
    private function bucketMap(array $buckets): array
    {
        $map = array();

        foreach ($buckets as $bucket) {
            $count = $bucket['invoices'] ?? $bucket['loans'] ?? 0;
            $map[ $bucket['bucket'] ] = array( (int) $count, (float) $bucket['outstanding'] );
        }

        return $map;
    }

    /**
     * @return list<\Nvoos\Core\Tool\Frappe\FrappeTool>
     */
    private function tools(FrappeClientInterface $client): array
    {
        $errors = new ArrayErrorFactory();

        return array(
            new FrappeSearchDoctypesTool($errors, $client),
            new FrappeDescribeDoctypeTool($errors, $client),
            new FrappeListDocumentsTool($errors, $client),
            new FrappeGetDocumentTool($errors, $client),
            new FrappeCountDocumentsTool($errors, $client),
            new FrappeAggregateTool($errors, $client),
            new FrappeListCommentsTool($errors, $client),
            new FrappeListReportsTool($errors, $client),
            new FrappeRunReportTool($errors, $client),
            new FrappeErpArAgeingTool($errors, $client),
            new FrappeErpApAgeingTool($errors, $client),
            new FrappeLendingBookSummaryTool($errors, $client),
            new FrappeErpLookupItemTool($errors, $client),
            new FrappeErpStockPositionTool($errors, $client),
            new FrappeErpProjectHealthTool($errors, $client),
            new FrappeErpFinancialSummaryTool($errors, $client),
            new FrappeErpReorderSuggestionsTool($errors, $client),
            new FrappeWikiSearchTool($errors, $client),
            new FrappeWikiReadPageTool($errors, $client),
            new FrappeWikiStalePagesTool($errors, $client),
            new FrappeGameplanProjectDigestTool($errors, $client),
            new FrappeGameplanCreateTaskTool($errors, $client),
            new FrappeGameplanPostUpdateTool($errors, $client),
            new FrappeRavenChannelDigestTool($errors, $client),
            new FrappeRavenSendMessageTool($errors, $client),
            new FrappeSuiteFindFileTool($errors, $client),
            new FrappeSuiteReadSheetTool($errors, $client),
            new FrappeSuiteReadWriterDocTool($errors, $client),
            new FrappeSuiteReadPresentationTool($errors, $client),
            new FrappeSuiteMeetRoomDigestTool($errors, $client),
            new FrappeSuiteMailSearchTool($errors, $client),
            new FrappeSuiteCalendarAgendaTool($errors, $client),
            new FrappeInsightsQueryListTool($errors, $client),
            new FrappeInsightsQueryResultTool($errors, $client),
            new FrappeLmsBatchSummaryTool($errors, $client),
            new FrappeLmsCourseProgressSummaryTool($errors, $client),
            new FrappeBuilderPageAuditTool($errors, $client),
            new FrappeEducationAdmissionsSummaryTool($errors, $client),
        );
    }
}

/**
 * A Frappe client with canned results.
 */
final class FakeFrappeClient implements FrappeClientInterface
{
    public bool $configured = true;

    public string $configuration = '';

    public string $label = 'erp.test';

    /** @var list<string> */
    public array $names = array();

    /** @var array<string, mixed> */
    public array $schema = array();

    /** @var list<array<string, mixed>> */
    public array $documents = array();

    /** @var array<string, array<string, mixed>> */
    public array $documentMap = array();

    /** @var list<list<array<string, mixed>>> */
    public array $listQueue = array();

    /** @var list<mixed> */
    public array $aggregateQueue = array();

    /** @var list<int> */
    public array $countQueue = array();

    public bool $hasNext = false;

    public int $count = 0;

    public mixed $aggregate = 0;

    /** @var list<string> */
    public array $sensitive = FrappeSiteConfig::DEFAULT_SENSITIVE_FIELDS;

    /** @var array<string, mixed> */
    public array $created = array( 'name' => 'NOTE-0001' );

    /** @var array<string, mixed> */
    public array $report = array(
        'columns'        => array(),
        'result'         => array(),
        'execution_time' => 0,
    );

    public ?FrappeApiException $throw = null;

    /** @var list<array<string, mixed>> */
    public array $calls = array();

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function configurationError(): string
    {
        return $this->configuration;
    }

    public function siteLabel(): string
    {
        return $this->label;
    }

    public function searchDoctypes(string $query = '', int $limit = 50): array
    {
        $this->maybeThrow();
        $this->calls[] = array( 'search' => $query, 'limit' => $limit );

        return $this->names;
    }

    public function describeDoctype(string $doctype): array
    {
        $this->maybeThrow();
        $this->calls[] = array( 'describe' => $doctype );

        return $this->schema;
    }

    public function listDocuments(
        string $doctype,
        array $fields = array(),
        array $filters = array(),
        string $orderBy = '',
        int $limit = 20,
        int $start = 0,
    ): array {
        $this->maybeThrow();
        $this->calls[] = array(
            'doctype'  => $doctype,
            'fields'   => $fields,
            'filters'  => $filters,
            'order_by' => $orderBy,
            'limit'    => $limit,
            'start'    => $start,
        );

        $documents = $this->documents;

        if (array() !== $this->listQueue) {
            $next      = array_shift($this->listQueue);
            $documents = is_array($next) ? $next : array();
        }

        return array(
            'documents'     => $documents,
            'has_next_page' => $this->hasNext,
        );
    }

    public function getDocument(string $doctype, string $name, array $fields = array()): array
    {
        $this->maybeThrow();
        $this->calls[] = array( 'get' => array( $doctype, $name, $fields ) );

        if (isset($this->documentMap[ $doctype ])) {
            return $this->documentMap[ $doctype ];
        }

        return $this->documents[0] ?? array();
    }

    public function countDocuments(string $doctype, array $filters = array()): int
    {
        $this->maybeThrow();
        $this->calls[] = array( 'count' => array( $doctype, $filters ) );

        if (array() !== $this->countQueue) {
            $next = array_shift($this->countQueue);

            return is_int($next) ? $next : 0;
        }

        return $this->count;
    }

    public function aggregate(
        string $doctype,
        string $function,
        string $field = '',
        array $filters = array()
    ): mixed {
        $this->maybeThrow();
        $this->calls[] = array( 'aggregate' => array( $doctype, $function, $field, $filters ) );

        if (array() !== $this->aggregateQueue) {
            return array_shift($this->aggregateQueue);
        }

        return $this->aggregate;
    }

    public function sensitiveFields(): array
    {
        return $this->sensitive;
    }

    public function createDocument(string $doctype, array $values): array
    {
        $this->maybeThrow();
        $this->calls[] = array( 'create' => array( $doctype, $values ) );

        return $this->created;
    }

    public function runReport(string $name, array $filters = array()): array
    {
        $this->maybeThrow();
        $this->calls[] = array( 'report' => array( $name, $filters ) );

        return $this->report;
    }

    private function maybeThrow(): void
    {
        if (null !== $this->throw) {
            throw $this->throw;
        }
    }
}
