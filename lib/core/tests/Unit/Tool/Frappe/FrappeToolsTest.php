<?php

/**
 * The five P0 Frappe tools, against a fake client.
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
use Nvoos\Core\Tool\Frappe\FrappeCountDocumentsTool;
use Nvoos\Core\Tool\Frappe\FrappeDescribeDoctypeTool;
use Nvoos\Core\Tool\Frappe\FrappeGetDocumentTool;
use Nvoos\Core\Tool\Frappe\FrappeListCommentsTool;
use Nvoos\Core\Tool\Frappe\FrappeListDocumentsTool;
use Nvoos\Core\Tool\Frappe\FrappeListReportsTool;
use Nvoos\Core\Tool\Frappe\FrappeRunReportTool;
use Nvoos\Core\Tool\Frappe\FrappeSearchDoctypesTool;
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

        return array(
            'documents'     => $this->documents,
            'has_next_page' => $this->hasNext,
        );
    }

    public function getDocument(string $doctype, string $name, array $fields = array()): array
    {
        $this->maybeThrow();
        $this->calls[] = array( 'get' => array( $doctype, $name, $fields ) );

        return $this->documents[0] ?? array();
    }

    public function countDocuments(string $doctype, array $filters = array()): int
    {
        $this->maybeThrow();
        $this->calls[] = array( 'count' => array( $doctype, $filters ) );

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
