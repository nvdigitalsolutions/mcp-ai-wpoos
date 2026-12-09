<?php

/**
 * The dual-transport Frappe client.
 *
 * The fake HTTP client is a queue: each test states the exact responses it
 * wants, then asserts on the recorded requests. That pins the wire contract
 * (legacy handshake, JSON-RPC shape, auth header, filter encoding) rather than
 * a mocked client method.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Frappe;

use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Domain\Error\FrappeApiException;
use Nvoos\Core\Domain\ValueObject\FrappeSiteConfig;
use Nvoos\Core\Infrastructure\Frappe\FrappeClient;
use PHPUnit\Framework\TestCase;

final class FrappeClientTest extends TestCase
{
    public function test_mcp_list_documents_unwraps_structured_content(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            self::rpcResult(1, array( 'protocolVersion' => '2025-11-25' )),
            self::rpcResult(
                2,
                array(
                    'structuredContent' => array(
                        'documents'     => array( array( 'name' => 'INV-1' ) ),
                        'has_next_page' => false,
                    ),
                    'content'           => array( array( 'type' => 'text', 'text' => 'ok' ) ),
                    'isError'           => false,
                )
            ),
        );

        $client = new FrappeClient(self::settings(), $http);
        $result = $client->listDocuments(
            'Sales Invoice',
            array( 'name' ),
            array( 'status' => 'Paid' ),
            'modified desc',
            10
        );

        $this->assertSame(array( array( 'name' => 'INV-1' ) ), $result['documents']);
        $this->assertFalse($result['has_next_page']);

        $this->assertSame('https://erp.test/api/v2/mcp', $http->requests[0]['url']);
        $this->assertSame('token key:secret', $http->requests[0]['headers']['Authorization']);

        $initialize = json_decode((string) $http->requests[0]['body'], true);
        $this->assertSame('initialize', $initialize['method']);
        $this->assertSame('2025-11-25', $initialize['params']['protocolVersion']);

        $call = json_decode((string) $http->requests[1]['body'], true);
        $this->assertSame('tools/call', $call['method']);
        $this->assertSame('list_documents', $call['params']['name']);
        $this->assertSame('Sales Invoice', $call['params']['arguments']['doctype']);
        $this->assertSame(array( array( 'status', '=', 'Paid' ) ), $call['params']['arguments']['filters']);
        $this->assertSame('modified desc', $call['params']['arguments']['order_by']);
    }

    public function test_list_documents_passes_an_operator_filter_through(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            self::rpcResult(1, array( 'protocolVersion' => '2025-11-25' )),
            self::rpcResult(
                2,
                array(
                    'structuredContent' => array(
                        'documents'     => array(),
                        'has_next_page' => false,
                    ),
                    'content'           => array( array( 'type' => 'text', 'text' => 'ok' ) ),
                    'isError'           => false,
                )
            ),
        );

        $client = new FrappeClient(self::settings(), $http);
        $client->listDocuments(
            'Item',
            array( 'name' ),
            array(
                'item_code' => array( 'like', '%glove%' ),
                'disabled'  => 0,
                'due_date'  => array( 'is', 'not set' ),
            ),
            'item_code asc',
            10
        );

        $call = json_decode((string) $http->requests[1]['body'], true);

        $this->assertSame(
            array(
                array( 'item_code', 'like', '%glove%' ),
                array( 'disabled', '=', 0 ),
                array( 'due_date', 'is', 'not set' ),
            ),
            $call['params']['arguments']['filters']
        );
    }

    public function test_count_unwraps_the_result_key(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            self::rpcResult(1, array( 'protocolVersion' => '2025-11-25' )),
            self::rpcResult(2, array( 'structuredContent' => array( 'result' => 7 ), 'isError' => false )),
        );

        $this->assertSame(7, ( new FrappeClient(self::settings(), $http) )->countDocuments('HD Ticket'));
    }

    public function test_forbidden_maps_to_frappe_forbidden(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            self::rpcResult(1, array( 'protocolVersion' => '2025-11-25' )),
            new HttpResponse(
                403,
                '{"exc_type":"PermissionError","exception":"frappe.exceptions.PermissionError: Not permitted"}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        try {
            ( new FrappeClient(self::settings(), $http) )->listDocuments('Salary Slip');
            $this->fail('Expected a FrappeApiException.');
        } catch (FrappeApiException $error) {
            $this->assertSame('frappe_forbidden', $error->errorCode);
            $this->assertSame(403, $error->statusCode);
            $this->assertSame('PermissionError', $error->apiCode);
        }
    }

    public function test_rate_limit_carries_retry_after(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            self::rpcResult(1, array( 'protocolVersion' => '2025-11-25' )),
            new HttpResponse(429, '{}', array( 'Content-Type' => 'application/json', 'Retry-After' => '30' )),
        );

        try {
            ( new FrappeClient(self::settings(), $http) )->searchDoctypes('Item');
            $this->fail('Expected a FrappeApiException.');
        } catch (FrappeApiException $error) {
            $this->assertSame('frappe_rate_limited', $error->errorCode);
            $this->assertSame(30, $error->retryAfter);
        }
    }

    public function test_mcp_tool_error_is_a_tool_error(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            self::rpcResult(1, array( 'protocolVersion' => '2025-11-25' )),
            self::rpcResult(
                2,
                array(
                    'isError' => true,
                    'content' => array( array( 'type' => 'text', 'text' => 'Permission denied' ) ),
                )
            ),
        );

        try {
            ( new FrappeClient(self::settings(), $http) )->getDocument('HD Ticket', 'HD-1');
            $this->fail('Expected a FrappeApiException.');
        } catch (FrappeApiException $error) {
            $this->assertSame('frappe_tool_error', $error->errorCode);
            $this->assertStringContainsString('Permission denied', $error->getMessage());
        }
    }

    public function test_initialize_falls_back_to_server_discover(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                200,
                '{"jsonrpc":"2.0","id":1,"error":{"code":-32601,"message":"Unknown MCP method: initialize"}}',
                array( 'Content-Type' => 'application/json' )
            ),
            self::rpcResult(2, array( 'supportedVersions' => array( '2026-07-28', '2025-11-25' ) )),
            self::rpcResult(
                3,
                array( 'structuredContent' => array( 'documents' => array(), 'has_next_page' => false ) )
            ),
        );

        $result = ( new FrappeClient(self::settings(), $http) )->listDocuments('Item');

        $this->assertSame(array(), $result['documents']);
        $this->assertCount(3, $http->requests);
        $this->assertSame('server/discover', json_decode((string) $http->requests[1]['body'], true)['method']);
    }

    public function test_sse_body_is_decoded(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                200,
                "event: message\n"
                . "data: {\"jsonrpc\":\"2.0\",\"id\":1,\"result\":{\"protocolVersion\":\"2025-11-25\"}}\n\n",
                array( 'Content-Type' => 'text/event-stream' )
            ),
            self::rpcResult(2, array( 'structuredContent' => array( 'result' => 3 ) )),
        );

        $this->assertSame(3, ( new FrappeClient(self::settings(), $http) )->countDocuments('Lead'));
    }

    public function test_rest_transport_maps_resources_and_rpc(): void
    {
        $http = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                200,
                '{"data":[{"name":"HD Ticket"},{"name":"HD Team"}]}',
                array( 'Content-Type' => 'application/json' )
            ),
            new HttpResponse(200, '{"data":[{"name":"HD-1"}]}', array( 'Content-Type' => 'application/json' )),
            new HttpResponse(
                200,
                '{"data":{"name":"HD-1","subject":"Help"}}',
                array( 'Content-Type' => 'application/json' )
            ),
            new HttpResponse(200, '{"message":4}', array( 'Content-Type' => 'application/json' )),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $this->assertSame(array( 'HD Ticket', 'HD Team' ), $client->searchDoctypes('HD'));
        $list = $client->listDocuments('HD Ticket', array( 'name' ), array( 'status' => 'Open' ));

        $this->assertSame(array( array( 'name' => 'HD-1' ) ), $list['documents']);
        $this->assertFalse($list['has_next_page']);
        $this->assertSame('Help', $client->getDocument('HD Ticket', 'HD-1')['subject']);
        $this->assertSame(4, $client->countDocuments('HD Ticket'));

        $this->assertStringContainsString('/api/resource/DocType?', $http->requests[0]['url']);
        $this->assertStringContainsString('/api/resource/HD%20Ticket?', $http->requests[1]['url']);
        $this->assertStringContainsString('/api/resource/HD%20Ticket/HD-1', $http->requests[2]['url']);
        $this->assertStringContainsString('/api/method/frappe.client.get_count?', $http->requests[3]['url']);
        $this->assertSame('token key:secret', $http->requests[1]['headers']['Authorization']);
    }

    public function test_unconfigured_site_reports_a_problem_without_http(): void
    {
        $http   = new QueueHttp();
        $client = new FrappeClient(self::settings(array( 'frappe_enabled' => false )), $http);

        $this->assertFalse($client->isConfigured());
        $this->assertStringContainsString('disabled', $client->configurationError());

        try {
            $client->searchDoctypes();
            $this->fail('Expected a FrappeApiException.');
        } catch (FrappeApiException $error) {
            $this->assertSame('frappe_not_configured', $error->errorCode);
        }

        $this->assertSame(array(), $http->requests);
    }

    public function test_bad_url_and_missing_credential_are_reported(): void
    {
        $client = new FrappeClient(
            self::settings(
                array(
                    'frappe_base_url' => 'https://user:pass@erp.test/#fragment',
                    'frappe_api_key'  => '',
                )
            ),
            new QueueHttp()
        );

        $this->assertFalse($client->isConfigured());
        $this->assertStringContainsString('credentials', $client->configurationError());
    }

    public function test_create_document_posts_rest_and_forces_draft(): void
    {
        $http       = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                200,
                '{"data":{"name":"NOTE-0001","title":"Kickoff","docstatus":0}}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        $client   = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);
        $document = $client->createDocument('Note', array( 'title' => 'Kickoff', 'public' => 1 ));

        $this->assertSame('NOTE-0001', $document['name']);
        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame('https://erp.test/api/resource/Note', $http->requests[0]['url']);
        $this->assertSame('token key:secret', $http->requests[0]['headers']['Authorization']);

        $body = json_decode((string) $http->requests[0]['body'], true);

        $this->assertSame(0, $body['docstatus']);
        $this->assertSame('Kickoff', $body['title']);
        $this->assertSame(1, $body['public']);
    }

    public function test_create_document_cannot_be_talked_out_of_draft_status(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            new HttpResponse(200, '{"data":{"name":"NOTE-0002"}}', array( 'Content-Type' => 'application/json' )),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $client->createDocument('Note', array( 'title' => 'Draft', 'docstatus' => 1 ));

        $body = json_decode((string) $http->requests[0]['body'], true);

        $this->assertSame(0, $body['docstatus']);
    }

    public function test_create_document_rejects_nested_values_without_a_request(): void
    {
        $http   = new QueueHttp();
        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $this->expectException(FrappeApiException::class);
        $this->expectExceptionMessage('A Frappe child field value must be a scalar or null.');

        try {
            $client->createDocument(
                'Purchase Order',
                array(
                    'supplier' => 'Acme',
                    'items'    => array( array( 'item_code' => 'SKU-1', 'nested' => array( 'x' => 1 ) ) ),
                )
            );
        } finally {
            $this->assertSame(array(), $http->requests);
        }
    }

    public function test_create_document_carries_flat_child_rows(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                200,
                '{"data":{"name":"PO-0001","docstatus":0}}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $client->createDocument(
            'Purchase Order',
            array(
                'supplier' => 'Acme',
                'items'    => array(
                    array( 'item_code' => 'SKU-1', 'qty' => 2, 'schedule_date' => '2026-12-31' ),
                    array( 'item_code' => 'SKU-2', 'qty' => 1.5, 'schedule_date' => '2026-12-31' ),
                ),
            )
        );

        $body = json_decode((string) $http->requests[0]['body'], true);

        $this->assertSame(0, $body['docstatus']);
        $this->assertCount(2, $body['items']);
        $this->assertSame('SKU-1', $body['items'][0]['item_code']);
        $this->assertSame(1.5, $body['items'][1]['qty']);
    }

    public function test_create_document_rejects_a_bad_field_name_without_a_request(): void
    {
        $http   = new QueueHttp();
        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $this->expectException(FrappeApiException::class);
        $this->expectExceptionMessage('A Frappe field name is invalid.');

        try {
            $client->createDocument('Note', array( '__islocal' => 1 ));
        } finally {
            $this->assertSame(array(), $http->requests);
        }
    }

    public function test_create_document_maps_a_403(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                403,
                '{"exc_type":"PermissionError","_server_messages":"[]"}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        try {
            $client->createDocument('Note', array( 'title' => 'Nope' ));
            $this->fail('Expected FrappeApiException.');
        } catch (FrappeApiException $error) {
            $this->assertSame('frappe_forbidden', $error->errorCode);
            $this->assertSame(403, $error->statusCode);
            $this->assertSame('PermissionError', $error->apiCode);
        }
    }

    public function test_run_report_posts_the_method_and_unwraps_message(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                200,
                '{"message":{"columns":[{"label":"Table"}],"result":[{"table":"tabDocField"}],"execution_time":0.12}}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);
        $report = $client->runReport('Database Storage Usage By Tables', array( 'company' => 'Acme' ));

        $this->assertSame('tabDocField', $report['result'][0]['table']);
        $this->assertSame('POST', $http->requests[0]['method']);
        $this->assertSame('https://erp.test/api/method/frappe.desk.query_report.run', $http->requests[0]['url']);

        $body = json_decode((string) $http->requests[0]['body'], true);

        $this->assertSame('Database Storage Usage By Tables', $body['report_name']);
        $this->assertSame('Acme', $body['filters']['company']);
    }

    public function test_run_report_rejects_a_nested_filter_without_a_request(): void
    {
        $http   = new QueueHttp();
        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $this->expectException(FrappeApiException::class);
        $this->expectExceptionMessage('A report filter value must be a scalar or null.');

        try {
            $client->runReport('Ticket Analytics', array( 'period' => array( 'from' => '2026-01-01' ) ));
        } finally {
            $this->assertSame(array(), $http->requests);
        }
    }

    public function test_a_500_validation_error_is_classified_as_validation(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                500,
                '{"exc_type":"ValidationError","_server_messages":"[]"}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        try {
            $client->runReport('Ticket Analytics');
            $this->fail('Expected FrappeApiException.');
        } catch (FrappeApiException $error) {
            $this->assertSame('frappe_validation', $error->errorCode);
            $this->assertSame('ValidationError', $error->apiCode);
        }
    }

    public function test_aggregate_builds_the_expression_and_unwraps(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                200,
                '{"message":{"sum(annual_revenue)":2000.0}}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);
        $value  = $client->aggregate('CRM Lead', 'sum', 'annual_revenue', array( 'status' => 'New' ));

        $this->assertSame(2000.0, $value);

        parse_str((string) parse_url($http->requests[0]['url'], PHP_URL_QUERY), $query);

        $this->assertSame('CRM Lead', $query['doctype']);
        $this->assertSame('sum(annual_revenue)', $query['fieldname']);
        $this->assertSame(
            array( array( 'status', '=', 'New' ) ),
            json_decode((string) $query['filters'], true)
        );
    }

    public function test_aggregate_retries_with_a_function_dictionary_on_frappe_16(): void
    {
        $http        = new QueueHttp();
        $http->queue = array(
            new HttpResponse(
                417,
                '{"exc_type":"ValidationError","exception":"frappe.exceptions.ValidationError: SQL functions are not allowed as strings in SELECT: avg(progress)."}',
                array( 'Content-Type' => 'application/json' )
            ),
            new HttpResponse(
                200,
                '{"message":{"value":50.0}}',
                array( 'Content-Type' => 'application/json' )
            ),
        );

        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);
        $value  = $client->aggregate('LMS Enrollment', 'avg', 'progress', array( 'course' => 'C1' ));

        $this->assertSame(50.0, $value);
        $this->assertCount(2, $http->requests);

        parse_str((string) parse_url($http->requests[0]['url'], PHP_URL_QUERY), $legacy);
        parse_str((string) parse_url($http->requests[1]['url'], PHP_URL_QUERY), $retry);

        $this->assertSame('avg(progress)', $legacy['fieldname']);
        $this->assertSame(
            array( array( 'AVG' => 'progress', 'as' => 'value' ) ),
            json_decode((string) $retry['fieldname'], true)
        );
        $this->assertSame(
            array( array( 'course', '=', 'C1' ) ),
            json_decode((string) $retry['filters'], true)
        );
    }

    public function test_aggregate_rejects_an_unknown_function_without_a_request(): void
    {
        $http   = new QueueHttp();
        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $this->expectException(FrappeApiException::class);
        $this->expectExceptionMessage('The aggregate function is not supported.');

        try {
            $client->aggregate('CRM Lead', 'median', 'annual_revenue');
        } finally {
            $this->assertSame(array(), $http->requests);
        }
    }

    public function test_aggregate_requires_a_field_for_sum(): void
    {
        $http   = new QueueHttp();
        $client = new FrappeClient(self::settings(array( 'frappe_transport' => 'rest' )), $http);

        $this->expectException(FrappeApiException::class);
        $this->expectExceptionMessage('The aggregate field is invalid.');

        try {
            $client->aggregate('CRM Lead', 'sum');
        } finally {
            $this->assertSame(array(), $http->requests);
        }
    }

    public function test_sensitive_fields_default_to_the_shipping_list(): void
    {
        $config = FrappeSiteConfig::fromSettings(self::settings());

        $this->assertSame(FrappeSiteConfig::DEFAULT_SENSITIVE_FIELDS, $config->sensitiveFields);
    }

    public function test_sensitive_fields_parse_a_comma_list(): void
    {
        $config = FrappeSiteConfig::fromSettings(
            self::settings(array('frappe_sensitive_fields' => 'Payroll_Code, iban ,,BANK_ACCOUNT, iban'))
        );

        $this->assertSame(array( 'payroll_code', 'iban', 'bank_account' ), $config->sensitiveFields);
    }

    public function test_sensitive_fields_none_disables_the_list(): void
    {
        $config = FrappeSiteConfig::fromSettings(self::settings(array('frappe_sensitive_fields' => ' NONE ')));

        $this->assertSame(array(), $config->sensitiveFields);
    }

    public function test_sensitive_fields_drop_invalid_terms_and_keep_defaults_when_empty(): void
    {
        $mixed = FrappeSiteConfig::fromSettings(
            self::settings(array('frappe_sensitive_fields' => 'payroll_code, !!!, <script>'))
        );
        $junk  = FrappeSiteConfig::fromSettings(
            self::settings(array('frappe_sensitive_fields' => '!!!, <script>'))
        );

        $this->assertSame(array( 'payroll_code' ), $mixed->sensitiveFields);
        $this->assertSame(FrappeSiteConfig::DEFAULT_SENSITIVE_FIELDS, $junk->sensitiveFields);
    }

    private static function settings(array $overrides = array()): SettingsStoreInterface
    {
        return new class (array_merge(
            array(
                'frappe_enabled'   => true,
                'frappe_base_url'  => 'https://erp.test',
                'frappe_transport' => 'mcp',
                'frappe_auth_mode' => 'token',
                'frappe_api_key'   => 'key:secret',
                'frappe_max_rows'  => 100,
            ),
            $overrides
        )) implements SettingsStoreInterface {
            public function __construct(private array $values)
            {
            }

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[ $key ] ?? $default;
            }

            public function all(): array
            {
                return $this->values;
            }

            public function set(string $key, mixed $value): void
            {
                $this->values[ $key ] = $value;
            }

            public function delete(string $key): void
            {
                unset($this->values[ $key ]);
            }

            public function getDefaultProvider(): string
            {
                return 'openai';
            }

            public function getDefaultModel(): string
            {
                return 'gpt-4o-mini';
            }

            public function getApiKey(string $provider): ?string
            {
                return 'frappe' === $provider ? (string) ( $this->values['frappe_api_key'] ?? '' ) : null;
            }

            public function getApiBaseUrl(string $provider): ?string
            {
                return null;
            }

            public function getRequestTimeout(): int
            {
                return 20;
            }

            public function isEnabled(string $feature): bool
            {
                return false;
            }
        };
    }

    private static function rpcResult(int $id, array $result): HttpResponse
    {
        return new HttpResponse(
            200,
            (string) json_encode(array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result )),
            array( 'Content-Type' => 'application/json' )
        );
    }
}

/**
 * A queue-backed HTTP client for the tests.
 */
final class QueueHttp implements HttpClientInterface
{
    /** @var list<HttpResponse> */
    public array $queue = array();

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string|null}> */
    public array $requests = array();

    public function send(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
    {
        $this->requests[] = array(
            'method'  => $method,
            'url'     => $url,
            'headers' => $headers,
            'body'    => $body,
        );

        if (array() === $this->queue) {
            throw new \RuntimeException('No queued HTTP response.');
        }

        return array_shift($this->queue);
    }
}
