<?php

/**
 * The P1 Frappe draft-writing tools, against a fake client.
 *
 * These pin the write contract rather than the wire: a fixed field allowlist,
 * `dry_run` making no call, the write capability flags, argument validation
 * before a request, and the canonical envelope on failure.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Frappe;

use Nvoos\Core\Domain\Contract\FrappeClientInterface;
use Nvoos\Core\Domain\Error\FrappeApiException;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use Nvoos\Core\Tool\Frappe\FrappeAddCommentTool;
use Nvoos\Core\Tool\Frappe\FrappeCreateHelpdeskTicketTool;
use Nvoos\Core\Tool\Frappe\FrappeCreateLeadTool;
use Nvoos\Core\Tool\Frappe\FrappeCreateLeaveApplicationTool;
use Nvoos\Core\Tool\Frappe\FrappeCreateNoteTool;
use Nvoos\Core\Tool\Frappe\FrappeCreateTodoTool;
use Nvoos\Core\Tool\Frappe\FrappeErpCreateQuotationTool;
use Nvoos\Core\Tool\Frappe\FrappeErpDraftPurchaseOrderTool;
use PHPUnit\Framework\TestCase;

final class FrappeCreateToolsTest extends TestCase
{
    private const CONTEXT = array( 'user_id' => 1 );

    public function test_create_tools_declare_write_flags(): void
    {
        foreach ($this->tools(new WriteFrappeClient()) as $tool) {
            $flags = $tool->getCapabilityFlags();

            $this->assertContains('write', $flags);
            $this->assertContains('state-changing', $flags);
            $this->assertNotContains('read-only', $flags);
            $this->assertSame('manage_options', $tool->getRequiredCapability());
            $this->assertNotSame('', $tool->getSlug());
            $this->assertNotSame('', $tool->getName());
            $this->assertNotSame('', $tool->getDescription());
            $this->assertSame('object', $tool->getParametersSchema()['type']);
        }
    }

    public function test_note_builds_a_draft_payload(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateNoteTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'title'   => 'Kickoff',
                'content' => "Line one\nLine two",
                'public'  => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Note', $client->calls[0]['doctype']);
        $this->assertSame(
            array(
                'title'           => 'Kickoff',
                'content'         => "Line one\nLine two",
                'public'          => 1,
                'notify_on_login' => 0,
            ),
            $client->calls[0]['values']
        );
        $this->assertSame('NOTE-0001', $result['data']['document']['name']);
    }

    public function test_dry_run_makes_no_call(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateNoteTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'title'   => 'Preview',
                'dry_run' => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame('Preview', $result['data']['would_create']['title']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_note_requires_a_title_before_any_call(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateNoteTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'title' => "  \n  " ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_note_rejects_control_bytes(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateNoteTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'title' => "ok\x00bad" ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_todo_defaults_status_and_priority(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateTodoTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'description' => 'Call the customer' ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('ToDo', $client->calls[0]['doctype']);
        $this->assertSame('Open', $client->calls[0]['values']['status']);
        $this->assertSame('Medium', $client->calls[0]['values']['priority']);
    }

    public function test_todo_links_a_document_and_assignee(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateTodoTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'description'    => 'Review invoice',
                'allocated_to'   => 'accounts@example.com',
                'date'           => '2026-12-31',
                'reference_type' => 'Sales Invoice',
                'reference_name' => 'SINV-0001',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $values = $client->calls[0]['values'];

        $this->assertSame('accounts@example.com', $values['allocated_to']);
        $this->assertSame('2026-12-31', $values['date']);
        $this->assertSame('Sales Invoice', $values['reference_type']);
        $this->assertSame('SINV-0001', $values['reference_name']);
    }

    public function test_todo_rejects_half_a_reference(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateTodoTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'description'    => 'Review',
                'reference_type' => 'Sales Invoice',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_todo_rejects_an_invalid_date(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateTodoTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'description' => 'Review',
                'date'        => '2026-02-30',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_a_forbidden_write_maps_to_the_canonical_envelope(): void
    {
        $client        = new WriteFrappeClient();
        $client->throw = new FrappeApiException(
            'The Frappe user may not create this document.',
            'frappe_forbidden',
            403,
            'PermissionError'
        );

        $result = ( new FrappeCreateTodoTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'description' => 'Blocked' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_forbidden', $result['error']['code']);
        $this->assertSame(403, $result['error']['data']['status']);
        $this->assertSame('PermissionError', $result['error']['data']['api_code']);
    }

    public function test_unconfigured_site_returns_frappe_not_configured(): void
    {
        $client                = new WriteFrappeClient();
        $client->configured    = false;
        $client->configuration = 'The Frappe integration is disabled.';

        $result = ( new FrappeCreateNoteTool(new ArrayErrorFactory(), $client) )->execute(
            array( 'title' => 'Nope' ),
            self::CONTEXT
        );

        $this->assertSame('frappe_not_configured', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_comment_builds_a_normal_comment_payload(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeAddCommentTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'reference_doctype' => 'HD Ticket',
                'reference_name'    => 'HD-0001',
                'content'           => 'We are looking into this.',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Comment', $client->calls[0]['doctype']);
        $this->assertSame(
            array(
                'comment_type'      => 'Comment',
                'reference_doctype' => 'HD Ticket',
                'reference_name'    => 'HD-0001',
                'content'           => 'We are looking into this.',
            ),
            $client->calls[0]['values']
        );
    }

    public function test_comment_requires_a_document_reference(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeAddCommentTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'reference_doctype' => 'HD Ticket',
                'content'           => 'No name.',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_comment_requires_content(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeAddCommentTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'reference_doctype' => 'HD Ticket',
                'reference_name'    => 'HD-0001',
                'content'           => "  \n ",
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_helpdesk_ticket_defaults_to_open_and_medium(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateHelpdeskTicketTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'subject'      => 'Printer down',
                'description'  => 'Second floor',
                'ticket_type'  => 'Bug',
                'raised_by'    => 'customer@example.com',
                'agent_group'  => 'Product Experts',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('HD Ticket', $client->calls[0]['doctype']);

        $values = $client->calls[0]['values'];

        $this->assertSame('Open', $values['status']);
        $this->assertSame('Medium', $values['priority']);
        $this->assertSame('Printer down', $values['subject']);
        $this->assertSame('Second floor', $values['description']);
        $this->assertSame('Bug', $values['ticket_type']);
        $this->assertSame('customer@example.com', $values['raised_by']);
        $this->assertSame('Product Experts', $values['agent_group']);
    }

    public function test_helpdesk_ticket_rejects_an_unknown_priority(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateHelpdeskTicketTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'subject'  => 'Printer down',
                'priority' => 'Whenever',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_lead_defaults_to_new_and_validates_fields(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateLeadTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'first_name'   => 'Ada',
                'last_name'    => 'Lovelace',
                'email'        => 'ada@example.com',
                'mobile_no'    => '+44 20 7946 0958',
                'organization' => 'Analytical Engines',
                'job_title'    => 'CTO',
                'website'      => 'https://example.com',
                'source'       => 'Reference',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('CRM Lead', $client->calls[0]['doctype']);

        $values = $client->calls[0]['values'];

        $this->assertSame('New', $values['status']);
        $this->assertSame('Ada', $values['first_name']);
        $this->assertSame('ada@example.com', $values['email']);
        $this->assertSame('+44 20 7946 0958', $values['mobile_no']);
        $this->assertSame('Reference', $values['source']);
    }

    public function test_lead_rejects_an_invalid_email(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateLeadTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'first_name' => 'Ada',
                'email'      => 'not-an-email',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_leave_application_builds_an_open_draft(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateLeaveApplicationTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'employee'      => 'HR-EMP-00001',
                'leave_type'    => 'Casual Leave',
                'from_date'     => '2026-12-10',
                'to_date'       => '2026-12-11',
                'description'   => 'Family',
                'half_day'      => true,
                'half_day_date' => '2026-12-10',
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Leave Application', $client->calls[0]['doctype']);

        $values = $client->calls[0]['values'];

        $this->assertSame('HR-LAP-.YYYY.-', $values['naming_series']);
        $this->assertSame('HR-EMP-00001', $values['employee']);
        $this->assertSame('Casual Leave', $values['leave_type']);
        $this->assertSame('2026-12-10', $values['from_date']);
        $this->assertSame('2026-12-11', $values['to_date']);
        $this->assertSame(1, $values['half_day']);
        $this->assertSame('2026-12-10', $values['half_day_date']);
        $this->assertSame('Open', $values['status']);
    }

    public function test_leave_application_rejects_an_inverted_range(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateLeaveApplicationTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'employee'   => 'HR-EMP-00001',
                'leave_type' => 'Casual Leave',
                'from_date'  => '2026-12-11',
                'to_date'    => '2026-12-10',
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_leave_application_half_day_needs_a_date(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeCreateLeaveApplicationTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'employee'   => 'HR-EMP-00001',
                'leave_type' => 'Casual Leave',
                'from_date'  => '2026-12-10',
                'to_date'    => '2026-12-11',
                'half_day'   => true,
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_purchase_order_builds_a_draft_with_line_defaults(): void
    {
        $client          = new WriteFrappeClient();
        $client->created = array( 'name' => 'PO-0001' );

        $result = ( new FrappeErpDraftPurchaseOrderTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'supplier'      => 'Acme Supplies',
                'company'       => 'NV Digital Solutions LLC',
                'schedule_date' => '2026-12-20',
                'warehouse'     => 'WH-1',
                'items'         => array(
                    array( 'item_code' => 'SKU-1', 'qty' => 2 ),
                    array(
                        'item_code'     => 'SKU-2',
                        'qty'           => 1,
                        'schedule_date' => '2026-12-31',
                        'warehouse'     => 'WH-2',
                        'rate'          => 9.5,
                    ),
                ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Purchase Order', $client->calls[0]['doctype']);

        $values = $client->calls[0]['values'];

        $this->assertSame('Acme Supplies', $values['supplier']);
        $this->assertSame('2026-12-20', $values['schedule_date']);

        /** @var list<array<string, mixed>> $lines */
        $lines = $values['items'];

        $this->assertCount(2, $lines);
        $this->assertSame('SKU-1', $lines[0]['item_code']);
        $this->assertSame(2.0, $lines[0]['qty']);
        $this->assertSame('2026-12-20', $lines[0]['schedule_date']);
        $this->assertSame('WH-1', $lines[0]['warehouse']);
        $this->assertSame('WH-2', $lines[1]['warehouse']);
        $this->assertSame(9.5, $lines[1]['rate']);
        $this->assertSame('2026-12-31', $lines[1]['schedule_date']);
    }

    public function test_purchase_order_rejects_a_line_without_qty_before_any_call(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeErpDraftPurchaseOrderTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'supplier' => 'Acme Supplies',
                'company'  => 'NV Digital Solutions LLC',
                'items'    => array( array( 'item_code' => 'SKU-1' ) ),
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertStringContainsString('Line 1', $result['error']['message']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_purchase_order_rejects_an_unknown_line_field(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeErpDraftPurchaseOrderTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'supplier' => 'Acme Supplies',
                'company'  => 'NV Digital Solutions LLC',
                'items'    => array(
                    array(
                        'item_code' => 'SKU-1',
                        'qty'       => 1,
                        'price'     => 5,
                    ),
                ),
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertStringContainsString('unsupported field', $result['error']['message']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_purchase_order_dry_run_carries_child_rows_without_a_call(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeErpDraftPurchaseOrderTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'supplier' => 'Acme Supplies',
                'company'  => 'NV Digital Solutions LLC',
                'items'    => array( array( 'item_code' => 'SKU-1', 'qty' => 2 ) ),
                'dry_run'  => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array(), $client->calls);

        /** @var array<string, mixed> $data */
        $data = $result['data'];

        /** @var array<string, mixed> $would */
        $would = $data['would_create'];

        $this->assertSame('Acme Supplies', $would['supplier']);
        $this->assertCount(1, $would['items']);
    }

    public function test_quotation_maps_party_name_and_allows_a_free_text_line(): void
    {
        $client          = new WriteFrappeClient();
        $client->created = array( 'name' => 'QTN-0001' );

        $result = ( new FrappeErpCreateQuotationTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'party_name' => 'Beta Customer',
                'company'    => 'NV Digital Solutions LLC',
                'items'      => array(
                    array( 'item_code' => 'SKU-1', 'qty' => 2 ),
                    array(
                        'item_name' => 'Installation service',
                        'qty'       => 1,
                        'uom'       => 'Nos',
                        'rate'      => 100,
                    ),
                ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Quotation', $client->calls[0]['doctype']);

        $values = $client->calls[0]['values'];

        $this->assertSame('Customer', $values['quotation_to']);
        $this->assertSame('Beta Customer', $values['party_name']);
        $this->assertSame('Sales', $values['order_type']);

        /** @var list<array<string, mixed>> $lines */
        $lines = $values['items'];

        $this->assertSame('SKU-1', $lines[0]['item_code']);
        $this->assertArrayNotHasKey('uom', $lines[0]);
        $this->assertSame('Installation service', $lines[1]['item_name']);
        $this->assertSame('Nos', $lines[1]['uom']);
        $this->assertSame(1.0, $lines[1]['conversion_factor']);
    }

    public function test_quotation_free_text_line_requires_a_uom(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeErpCreateQuotationTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'party_name' => 'Beta Customer',
                'company'    => 'NV Digital Solutions LLC',
                'items'      => array( array( 'item_name' => 'Installation service', 'qty' => 1 ) ),
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertStringContainsString('`uom` is required', $result['error']['message']);
        $this->assertSame(array(), $client->calls);
    }

    public function test_quotation_rejects_expiry_before_the_quotation_date(): void
    {
        $client = new WriteFrappeClient();

        $result = ( new FrappeErpCreateQuotationTool(new ArrayErrorFactory(), $client) )->execute(
            array(
                'party_name'       => 'Beta Customer',
                'company'          => 'NV Digital Solutions LLC',
                'transaction_date' => '2026-12-10',
                'valid_till'       => '2026-12-01',
                'items'            => array( array( 'item_code' => 'SKU-1', 'qty' => 1 ) ),
            ),
            self::CONTEXT
        );

        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertSame(array(), $client->calls);
    }

    /**
     * @return list<\Nvoos\Core\Tool\Frappe\FrappeCreateTool>
     */
    private function tools(FrappeClientInterface $client): array
    {
        $errors = new ArrayErrorFactory();

        return array(
            new FrappeCreateNoteTool($errors, $client),
            new FrappeCreateTodoTool($errors, $client),
            new FrappeAddCommentTool($errors, $client),
            new FrappeCreateHelpdeskTicketTool($errors, $client),
            new FrappeCreateLeadTool($errors, $client),
            new FrappeCreateLeaveApplicationTool($errors, $client),
            new FrappeErpDraftPurchaseOrderTool($errors, $client),
            new FrappeErpCreateQuotationTool($errors, $client),
        );
    }
}

/**
 * A Frappe client that records writes.
 */
final class WriteFrappeClient implements FrappeClientInterface
{
    public bool $configured = true;

    public string $configuration = '';

    public ?FrappeApiException $throw = null;

    /** @var list<array{doctype: string, values: array<string, mixed>}> */
    public array $calls = array();

    /** @var array<string, mixed> */
    public array $created = array( 'name' => 'NOTE-0001' );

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
        return 'erp.test';
    }

    public function searchDoctypes(string $query = '', int $limit = 50): array
    {
        return array();
    }

    public function describeDoctype(string $doctype): array
    {
        return array();
    }

    public function listDocuments(
        string $doctype,
        array $fields = array(),
        array $filters = array(),
        string $orderBy = '',
        int $limit = 20,
        int $start = 0,
    ): array {
        return array(
            'documents'     => array(),
            'has_next_page' => false,
        );
    }

    public function getDocument(string $doctype, string $name, array $fields = array()): array
    {
        return array();
    }

    public function countDocuments(string $doctype, array $filters = array()): int
    {
        return 0;
    }

    public function aggregate(
        string $doctype,
        string $function,
        string $field = '',
        array $filters = array()
    ): mixed {
        return 0;
    }

    public function sensitiveFields(): array
    {
        return array();
    }

    public function createDocument(string $doctype, array $values): array
    {
        if (null !== $this->throw) {
            throw $this->throw;
        }

        $this->calls[] = array(
            'doctype' => $doctype,
            'values'  => $values,
        );

        return $this->created;
    }

    public function runReport(string $name, array $filters = array()): array
    {
        return array(
            'columns' => array(),
            'result'  => array(),
        );
    }
}
