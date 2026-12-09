<?php

/**
 * The Frappe client: one API, two transports.
 *
 * MCP (Framework 16, `/api/v2/mcp`) is the default; Frappe REST/RPC is the
 * fallback for Framework 15 sites and for roles that cannot use MCP. The tools
 * never choose a transport and never parse an upstream envelope.
 *
 * Protocol notes, verified against `frappe/frappe` `develop` on 2026-12-05:
 *
 *  - The endpoint is POST-only and requires `Accept: application/json`.
 *  - A request without `MCP-Protocol-Version` is a **legacy** request
 *    (`2025-11-25`); `initialize` is then the handshake.
 *  - `tools/call` returns `structuredContent` (Frappe wraps non-object results
 *    as `{"result": …}`) and a text `content` block.
 *  - A failed document operation is a tool result with `isError: true`, not a
 *    JSON-RPC error; a protocol failure is a JSON-RPC `error`.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Frappe;

use Nvoos\Core\Domain\Contract\FrappeClientInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Domain\Error\FrappeApiException;
use Nvoos\Core\Domain\ValueObject\FrappeSiteConfig;

final class FrappeClient implements FrappeClientInterface
{
    /** Frappe's legacy protocol revision: no `MCP-Protocol-Version` header. */
    public const LEGACY_PROTOCOL = '2025-11-25';

    public const CLIENT_NAME = 'nvoos-core';
    public const CLIENT_VERSION = '3.1.0';

    /** The built-in MCP endpoint (Framework 16). */
    public const MCP_PATH = '/api/v2/mcp';

    /** The most fields a single create call may set. */
    private const MAX_WRITE_FIELDS = 64;

    /** The most rows a single child table may carry. */
    private const MAX_CHILD_ROWS = 100;

    /** The most fields a single child row may set. */
    private const MAX_CHILD_FIELDS = 40;

    /** The most child rows a create call may carry across every table. */
    private const MAX_CHILD_TOTAL_ROWS = 200;

    /** The most filters a report call may set. */
    private const MAX_REPORT_FILTERS = 30;

    /** The aggregate functions a caller may use. */
    private const AGGREGATES = array( 'count', 'sum', 'avg', 'min', 'max' );

    private ?string $protocolVersion = null;

    private int $rpcId = 0;

    public function __construct(
        private readonly SettingsStoreInterface $settings,
        private readonly HttpClientInterface $http,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->config()->isConfigured();
    }

    public function configurationError(): string
    {
        return $this->config()->configurationError();
    }

    public function siteLabel(): string
    {
        return $this->config()->label();
    }

    /**
     * @return list<string>
     */
    public function searchDoctypes(string $query = '', int $limit = 50): array
    {
        $config = $this->ready();
        $limit  = max(1, min(200, $limit));

        if (FrappeSiteConfig::TRANSPORT_REST === $config->transport) {
            return $this->searchDoctypesRest($config, $query, $limit);
        }

        $arguments = array( 'limit' => $limit );

        if ('' !== $query) {
            $arguments['query'] = $query;
        }

        $result = $this->callMcpTool($config, 'search_doctypes', $arguments);
        $names  = array();

        foreach (is_array($result) ? $result : array() as $entry) {
            if (is_string($entry) && '' !== trim($entry)) {
                $names[] = trim($entry);
            }
        }

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    public function describeDoctype(string $doctype): array
    {
        $config = $this->ready();

        if (FrappeSiteConfig::TRANSPORT_REST === $config->transport) {
            return $this->describeDoctypeRest($config, $doctype);
        }

        $result = $this->callMcpTool($config, 'get_doctype_schema', array( 'doctype' => $doctype ));

        return is_array($result) ? $result : array();
    }

    /**
     * @param list<string>         $fields
     * @param array<string, mixed> $filters
     *
     * @return array{documents: list<array<string, mixed>>, has_next_page: bool}
     */
    public function listDocuments(
        string $doctype,
        array $fields = array(),
        array $filters = array(),
        string $orderBy = '',
        int $limit = 20,
        int $start = 0,
    ): array {
        $config = $this->ready();
        $limit  = max(1, min($config->maxRows, $limit));
        $start  = max(0, $start);

        if (FrappeSiteConfig::TRANSPORT_REST === $config->transport) {
            return $this->listDocumentsRest($config, $doctype, $fields, $filters, $orderBy, $limit, $start);
        }

        $arguments = array(
            'doctype' => $doctype,
            'limit'   => $limit,
            'start'   => $start,
        );

        if (array() !== $fields) {
            $arguments['fields'] = $fields;
        }

        if (array() !== $filters) {
            $arguments['filters'] = $this->filterList($filters);
        }

        if ('' !== $orderBy) {
            $arguments['order_by'] = $orderBy;
        }

        $result    = $this->callMcpTool($config, 'list_documents', $arguments);
        $documents = array();
        $hasNext   = false;

        if (is_array($result)) {
            $documents = is_array($result['documents'] ?? null) ? $result['documents'] : array();
            $hasNext   = ! empty($result['has_next_page']);
        }

        return array(
            'documents'     => array_values(array_filter($documents, 'is_array')),
            'has_next_page' => $hasNext,
        );
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    public function getDocument(string $doctype, string $name, array $fields = array()): array
    {
        $config = $this->ready();

        if (FrappeSiteConfig::TRANSPORT_REST === $config->transport) {
            return $this->getDocumentRest($config, $doctype, $name);
        }

        $arguments = array(
            'doctype' => $doctype,
            'name'    => $name,
        );

        if (array() !== $fields) {
            $arguments['fields'] = $fields;
        }

        $result = $this->callMcpTool($config, 'get_document', $arguments);

        return is_array($result) ? $result : array();
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function countDocuments(string $doctype, array $filters = array()): int
    {
        $config = $this->ready();

        if (FrappeSiteConfig::TRANSPORT_REST === $config->transport) {
            return $this->countDocumentsRest($config, $doctype, $filters);
        }

        $arguments = array( 'doctype' => $doctype );

        if (array() !== $filters) {
            $arguments['filters'] = $this->filterList($filters);
        }

        $result = $this->callMcpTool($config, 'count_documents', $arguments);

        if (is_array($result) && isset($result['result'])) {
            $result = $result['result'];
        }

        return is_numeric($result) ? (int) $result : 0;
    }

    public function createDocument(string $doctype, array $values): array
    {
        $config = $this->ready();

        if (1 !== preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,99}$/', $doctype)) {
            throw new FrappeApiException('The Frappe DocType name is invalid.', 'frappe_validation');
        }

        if (array() === $values) {
            throw new FrappeApiException(
                'A Frappe document needs at least one field value.',
                'frappe_validation'
            );
        }

        if (count($values) > self::MAX_WRITE_FIELDS) {
            throw new FrappeApiException(
                'A Frappe document may set at most ' . self::MAX_WRITE_FIELDS . ' fields.',
                'frappe_validation'
            );
        }

        $childRows = 0;

        foreach ($values as $field => $value) {
            if (! is_string($field) || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $field)) {
                throw new FrappeApiException(
                    'A Frappe field name is invalid.',
                    'frappe_validation',
                    0,
                    '',
                    0,
                    array( 'field' => is_string($field) ? $field : '' )
                );
            }

            if (is_array($value)) {
                $this->assertChildRows($field, $value);
                $childRows += count($value);

                if ($childRows > self::MAX_CHILD_TOTAL_ROWS) {
                    throw new FrappeApiException(
                        'A Frappe document may carry at most ' . self::MAX_CHILD_TOTAL_ROWS . ' child rows.',
                        'frappe_validation',
                        0,
                        '',
                        0,
                        array( 'field' => $field )
                    );
                }

                continue;
            }

            if (! is_scalar($value) && null !== $value) {
                throw new FrappeApiException(
                    'A Frappe field value must be a scalar or null.',
                    'frappe_validation',
                    0,
                    '',
                    0,
                    array( 'field' => $field )
                );
            }
        }

        // Draft only: a caller cannot submit, cancel or delete through this path.
        $values['docstatus'] = 0;

        $body = json_encode($values, JSON_UNESCAPED_SLASHES);

        if (false === $body) {
            throw new FrappeApiException('The Frappe payload could not be encoded.', 'frappe_validation');
        }

        $headers                 = $this->baseHeaders($config);
        $headers['Accept']       = 'application/json';
        $headers['Content-Type'] = 'application/json';

        $response = $this->send(
            $config,
            'POST',
            $this->url($config, '/api/resource/' . rawurlencode($doctype)),
            $headers,
            $body
        );
        $this->assertStatus($response, $config);

        $decoded  = $this->decodeJson($response);
        $document = $decoded['data'] ?? null;

        return is_array($document) ? $document : array();
    }

    /**
     * Validate a child table: a list of flat rows of scalar values.
     *
     * The write tools build child rows from a fixed allowlist, but the client
     * still enforces the shape so a caller cannot smuggle a nested document
     * through a child table. Depth is exactly one: a row value that is an
     * array is refused.
     *
     * @param array<mixed> $rows
     */
    private function assertChildRows(string $field, array $rows): void
    {
        if (! array_is_list($rows) || array() === $rows) {
            throw new FrappeApiException(
                'A Frappe child table must be a non-empty list of rows.',
                'frappe_validation',
                0,
                '',
                0,
                array( 'field' => $field )
            );
        }

        if (count($rows) > self::MAX_CHILD_ROWS) {
            throw new FrappeApiException(
                'A Frappe child table may carry at most ' . self::MAX_CHILD_ROWS . ' rows.',
                'frappe_validation',
                0,
                '',
                0,
                array( 'field' => $field )
            );
        }

        foreach ($rows as $row) {
            if (! is_array($row) || array_is_list($row) || array() === $row) {
                throw new FrappeApiException(
                    'A Frappe child row must be a non-empty object.',
                    'frappe_validation',
                    0,
                    '',
                    0,
                    array( 'field' => $field )
                );
            }

            if (count($row) > self::MAX_CHILD_FIELDS) {
                throw new FrappeApiException(
                    'A Frappe child row may set at most ' . self::MAX_CHILD_FIELDS . ' fields.',
                    'frappe_validation',
                    0,
                    '',
                    0,
                    array( 'field' => $field )
                );
            }

            foreach ($row as $key => $value) {
                if (! is_string($key) || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/', $key)) {
                    throw new FrappeApiException(
                        'A Frappe child field name is invalid.',
                        'frappe_validation',
                        0,
                        '',
                        0,
                        array( 'field' => $field )
                    );
                }

                if (! is_scalar($value) && null !== $value) {
                    throw new FrappeApiException(
                        'A Frappe child field value must be a scalar or null.',
                        'frappe_validation',
                        0,
                        '',
                        0,
                        array( 'field' => $field )
                    );
                }
            }
        }
    }

    public function runReport(string $name, array $filters = array()): array
    {
        $config = $this->ready();

        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,139}$/', $name)) {
            throw new FrappeApiException('The Frappe report name is invalid.', 'frappe_validation');
        }

        if (count($filters) > self::MAX_REPORT_FILTERS) {
            throw new FrappeApiException(
                'A report may set at most ' . self::MAX_REPORT_FILTERS . ' filters.',
                'frappe_validation'
            );
        }

        foreach ($filters as $field => $value) {
            if (! is_string($field) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $field)) {
                throw new FrappeApiException(
                    'A report filter name is invalid.',
                    'frappe_validation',
                    0,
                    '',
                    0,
                    array( 'filter' => is_string($field) ? $field : '' )
                );
            }

            if (! is_scalar($value) && null !== $value) {
                throw new FrappeApiException(
                    'A report filter value must be a scalar or null.',
                    'frappe_validation',
                    0,
                    '',
                    0,
                    array( 'filter' => $field )
                );
            }
        }

        $body = json_encode(
            array(
                'report_name' => $name,
                // An empty map must encode as {}, not [], or Frappe rejects it.
                'filters'     => (object) $filters,
            ),
            JSON_UNESCAPED_SLASHES
        );

        if (false === $body) {
            throw new FrappeApiException('The Frappe report payload could not be encoded.', 'frappe_validation');
        }

        $headers                 = $this->baseHeaders($config);
        $headers['Accept']       = 'application/json';
        $headers['Content-Type'] = 'application/json';

        $response = $this->send(
            $config,
            'POST',
            $this->url($config, '/api/method/frappe.desk.query_report.run'),
            $headers,
            $body
        );
        $this->assertStatus($response, $config);

        $decoded = $this->decodeJson($response);
        $message = $decoded['message'] ?? null;

        return is_array($message) ? $message : $decoded;
    }

    /**
     * Compute one aggregate through `frappe.client.get_value`.
     *
     * @param array<string, mixed> $filters Equality filters, field => value.
     */
    public function aggregate(string $doctype, string $function, string $field = '', array $filters = array()): mixed
    {
        $function = strtolower(trim($function));

        if (! in_array($function, self::AGGREGATES, true)) {
            throw new FrappeApiException('The aggregate function is not supported.', 'frappe_validation');
        }

        if (1 !== preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,99}$/', $doctype)) {
            throw new FrappeApiException('The Frappe DocType name is invalid.', 'frappe_validation');
        }

        if ('count' === $function) {
            $expression = 'count(name)';
        } else {
            if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $field)) {
                throw new FrappeApiException('The aggregate field is invalid.', 'frappe_validation');
            }

            $expression = $function . '(' . $field . ')';
        }

        foreach ($filters as $key => $value) {
            if (! is_string($key) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $key)) {
                throw new FrappeApiException('A filter field name is invalid.', 'frappe_validation');
            }

            if (! is_scalar($value) && null !== $value) {
                throw new FrappeApiException(
                    'A filter value must be a scalar or null.',
                    'frappe_validation',
                    0,
                    '',
                    0,
                    array( 'filter' => $key )
                );
            }
        }

        $config = $this->ready();
        $query  = array(
            'doctype'   => $doctype,
            'fieldname' => $expression,
        );

        if (array() !== $filters) {
            $query['filters'] = json_encode($this->filterList($filters));
        }

        try {
            $response = $this->restGet($config, '/api/method/frappe.client.get_value', $query);
            $message  = $response['message'] ?? null;

            if (! is_array($message)) {
                return null;
            }

            return $message[ $expression ] ?? null;
        } catch (FrappeApiException $error) {
            if ('frappe_validation' !== $error->errorCode) {
                throw $error;
            }
        }

        // Frappe 16 refuses a SQL function written as a string in SELECT and
        // asks for a function dictionary instead. Frappe 15 does not accept
        // that dictionary, so the legacy expression is tried first and this
        // retry only runs when the site rejected it.
        $dict = array(
            array(
                strtoupper($function) => 'count' === $function ? '*' : $field,
                'as'                  => 'value',
            ),
        );

        $query['fieldname'] = json_encode($dict);

        $response = $this->restGet($config, '/api/method/frappe.client.get_value', $query);
        $message  = $response['message'] ?? null;

        if (! is_array($message)) {
            return null;
        }

        return $message['value'] ?? null;
    }

    public function sensitiveFields(): array
    {
        return $this->config()->sensitiveFields;
    }

    // ─── MCP transport ────────────────────────────────────────────────

    /**
     * Call one Frappe MCP tool and return its structured result.
     *
     * @param array<string, mixed> $arguments
     */
    private function callMcpTool(FrappeSiteConfig $config, string $name, array $arguments): mixed
    {
        $this->ensureProtocol($config);

        $result = $this->rpc(
            $config,
            'tools/call',
            array(
                'name'      => $name,
                'arguments' => $arguments,
            )
        );

        if (! empty($result['isError'])) {
            throw new FrappeApiException(
                'The Frappe site refused the tool call: ' . $this->contentText($result),
                'frappe_tool_error',
                $result['status'] ?? 200,
                '',
                0,
                array( 'tool' => $name )
            );
        }

        if (array_key_exists('structuredContent', $result)) {
            $structured = $result['structuredContent'];

            if (is_array($structured) && 1 === count($structured) && array_key_exists('result', $structured)) {
                return $structured['result'];
            }

            return $structured;
        }

        $text    = $this->contentText($result);
        $decoded = '' === $text ? null : json_decode($text, true);

        return null === $decoded ? $text : $decoded;
    }

    /**
     * The legacy handshake. A modern `server/discover` is tried only if the
     * legacy initialize is rejected, so a v16 site works either way.
     */
    private function ensureProtocol(FrappeSiteConfig $config): void
    {
        if (null !== $this->protocolVersion) {
            return;
        }

        try {
            $result = $this->rpc(
                $config,
                'initialize',
                array(
                    'protocolVersion' => self::LEGACY_PROTOCOL,
                    'capabilities'    => array(),
                    'clientInfo'      => array(
                        'name'    => self::CLIENT_NAME,
                        'version' => self::CLIENT_VERSION,
                    ),
                ),
                false
            );

            $this->protocolVersion = is_string($result['protocolVersion'] ?? null)
                ? $result['protocolVersion']
                : self::LEGACY_PROTOCOL;

            return;
        } catch (FrappeApiException $error) {
            if (
                ! in_array(
                    $error->errorCode,
                    array( 'frappe_protocol', 'frappe_not_found', 'frappe_validation' ),
                    true
                )
            ) {
                throw $error;
            }
        }

        try {
            $result   = $this->rpc($config, 'server/discover', array(), false);
            $versions = is_array($result['supportedVersions'] ?? null) ? $result['supportedVersions'] : array();
            $latest   = array();

            foreach ($versions as $version) {
                if (is_string($version) && '' !== $version) {
                    $latest[] = $version;
                }
            }

            $this->protocolVersion = array() !== $latest ? (string) end($latest) : '2026-07-28';
        } catch (FrappeApiException $error) {
            throw new FrappeApiException(
                'The Frappe site did not answer the MCP handshake. Set frappe_transport=rest for a Framework 15 site.',
                'frappe_protocol',
                0,
                '',
                0,
                array(),
                $error
            );
        }
    }

    /**
     * One JSON-RPC call.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function rpc(FrappeSiteConfig $config, string $method, array $params, bool $expectResult = true): array
    {
        $body = json_encode(
            array(
                'jsonrpc' => '2.0',
                'id'      => ++$this->rpcId,
                'method'  => $method,
                'params'  => $params,
            )
        );

        if (false === $body) {
            throw new FrappeApiException('The Frappe request could not be encoded.', 'frappe_validation');
        }

        $headers                 = $this->baseHeaders($config);
        $headers['Accept']       = 'application/json';
        $headers['Content-Type'] = 'application/json';

        $response = $this->send($config, 'POST', $this->url($config, self::MCP_PATH), $headers, $body);
        $this->assertStatus($response, $config);

        $decoded = $this->decodeJson($response);

        if (isset($decoded['error']) && is_array($decoded['error'])) {
            $message = is_string($decoded['error']['message'] ?? null) ? $decoded['error']['message'] : 'MCP error';
            $code    = is_numeric($decoded['error']['code'] ?? null) ? (int) $decoded['error']['code'] : 0;

            throw new FrappeApiException(
                'Frappe MCP: ' . $message,
                'frappe_protocol',
                $response->statusCode,
                (string) $code,
                0,
                array( 'jsonrpc_code' => $code )
            );
        }

        $result = $decoded['result'] ?? array();

        if (! is_array($result)) {
            if (! $expectResult) {
                return array();
            }

            throw new FrappeApiException(
                'Frappe returned an unexpected MCP result.',
                'frappe_bad_response',
                $response->statusCode
            );
        }

        return $result;
    }

    // ─── REST transport ───────────────────────────────────────────────

    /**
     * @return list<string>
     */
    private function searchDoctypesRest(FrappeSiteConfig $config, string $query, int $limit): array
    {
        $filters = array( array( 'istable', '=', 0 ) );

        if ('' !== $query) {
            $filters[] = array( 'name', 'like', '%' . $query . '%' );
        }

        $response = $this->restGet(
            $config,
            '/api/resource/DocType',
            array(
                'fields'            => json_encode(array( 'name' )),
                'filters'           => json_encode($filters),
                'limit_page_length' => $limit,
                'order_by'          => 'name asc',
            )
        );

        $rows  = is_array($response['data'] ?? null) ? $response['data'] : array();
        $names = array();

        foreach ($rows as $row) {
            if (is_array($row) && is_string($row['name'] ?? null) && '' !== trim($row['name'])) {
                $names[] = trim($row['name']);
            }
        }

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    private function describeDoctypeRest(FrappeSiteConfig $config, string $doctype): array
    {
        $response = $this->restGet($config, '/api/resource/DocType/' . rawurlencode($doctype));
        $data     = is_array($response['data'] ?? null) ? $response['data'] : array();

        if (array() === $data) {
            throw new FrappeApiException(
                'Frappe returned no schema for that DocType. The integration user may need read permission on DocType.',
                'frappe_not_found',
                200
            );
        }

        $fields = array();

        foreach (is_array($data['fields'] ?? null) ? $data['fields'] : array() as $field) {
            if (! is_array($field)) {
                continue;
            }

            $row = array(
                'fieldname' => (string) ( $field['fieldname'] ?? '' ),
                'fieldtype' => (string) ( $field['fieldtype'] ?? '' ),
                'label'     => (string) ( $field['label'] ?? '' ),
            );

            if (! empty($field['options'])) {
                $row['options'] = (string) $field['options'];
            }

            if (! empty($field['reqd'])) {
                $row['reqd'] = true;
            }

            if (! empty($field['read_only'])) {
                $row['read_only'] = true;
            }

            if (! empty($field['permlevel'])) {
                $row['permlevel'] = (int) $field['permlevel'];
            }

            if ('' !== $row['fieldname']) {
                $fields[] = $row;
            }
        }

        return array(
            'module'            => (string) ( $data['module'] ?? '' ),
            'is_submittable'    => ! empty($data['is_submittable']),
            'is_single'         => ! empty($data['issingle']),
            'is_child_table'    => ! empty($data['istable']),
            'title_field'       => (string) ( $data['title_field'] ?? '' ),
            'fields'            => $fields,
            'permissions'       => array(),
            'permissions_known' => false,
        );
    }

    /**
     * @param list<string>         $fields
     * @param array<string, mixed> $filters
     *
     * @return array{documents: list<array<string, mixed>>, has_next_page: bool}
     */
    private function listDocumentsRest(
        FrappeSiteConfig $config,
        string $doctype,
        array $fields,
        array $filters,
        string $orderBy,
        int $limit,
        int $start,
    ): array {
        $query = array(
            'limit_start'       => $start,
            'limit_page_length' => $limit,
        );

        if (array() !== $fields) {
            $query['fields'] = json_encode(array_values($fields));
        }

        if (array() !== $filters) {
            $query['filters'] = json_encode($this->filterList($filters));
        }

        if ('' !== $orderBy) {
            $query['order_by'] = $orderBy;
        }

        $response  = $this->restGet($config, '/api/resource/' . rawurlencode($doctype), $query);
        $documents = is_array($response['data'] ?? null) ? $response['data'] : array();
        $documents = array_values(array_filter($documents, 'is_array'));

        return array(
            'documents'     => $documents,
            'has_next_page' => count($documents) >= $limit,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getDocumentRest(FrappeSiteConfig $config, string $doctype, string $name): array
    {
        $response = $this->restGet(
            $config,
            '/api/resource/' . rawurlencode($doctype) . '/' . rawurlencode($name)
        );

        return is_array($response['data'] ?? null) ? $response['data'] : array();
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function countDocumentsRest(FrappeSiteConfig $config, string $doctype, array $filters): int
    {
        $query = array( 'doctype' => $doctype );

        if (array() !== $filters) {
            $query['filters'] = json_encode($this->filterList($filters));
        }

        $response = $this->restGet($config, '/api/method/frappe.client.get_count', $query);

        return is_numeric($response['message'] ?? null) ? (int) $response['message'] : 0;
    }

    /**
     * @param array<string, string|int|bool|float|null> $query
     *
     * @return array<string, mixed>
     */
    private function restGet(FrappeSiteConfig $config, string $path, array $query = array()): array
    {
        $url = $this->url($config, $path);

        if (array() !== $query) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $response = $this->send($config, 'GET', $url, $this->baseHeaders($config));
        $this->assertStatus($response, $config);

        return $this->decodeJson($response);
    }

    // ─── Shared helpers ───────────────────────────────────────────────

    private function config(): FrappeSiteConfig
    {
        return FrappeSiteConfig::fromSettings($this->settings);
    }

    /**
     * The configuration, or a stable not-configured error.
     */
    private function ready(): FrappeSiteConfig
    {
        $config = $this->config();

        if (! $config->isConfigured()) {
            throw new FrappeApiException(
                $config->configurationError(),
                'frappe_not_configured',
                0,
                '',
                0,
                array( 'problems' => $config->problems() )
            );
        }

        return $config;
    }

    /**
     * @return array<string, string>
     */
    private function baseHeaders(FrappeSiteConfig $config): array
    {
        $headers = array(
            'Accept'     => 'application/json',
            'User-Agent' => self::CLIENT_NAME . '/' . self::CLIENT_VERSION,
        );

        switch ($config->authMode) {
            case FrappeSiteConfig::AUTH_TOKEN:
                $headers['Authorization'] = 'token ' . $config->credential;
                break;
            case FrappeSiteConfig::AUTH_BEARER:
                $headers['Authorization'] = 'Bearer ' . $config->credential;
                break;
            case FrappeSiteConfig::AUTH_BASIC:
                $headers['Authorization'] = 'Basic ' . base64_encode($config->credential);
                break;
            case FrappeSiteConfig::AUTH_HEADER:
                $headers[ $config->headerName ] = $config->credential;
                break;
        }

        return $headers;
    }

    private function url(FrappeSiteConfig $config, string $path): string
    {
        return rtrim($config->baseUrl, '/') . '/' . ltrim($path, '/');
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(
        FrappeSiteConfig $config,
        string $method,
        string $url,
        array $headers,
        ?string $body = null
    ): HttpResponse {
        try {
            $response = $this->http->send($method, $url, $headers, $body);
        } catch (\Throwable $error) {
            throw new FrappeApiException(
                'The Frappe site could not be reached.',
                'frappe_unreachable',
                0,
                '',
                0,
                array(),
                $error
            );
        }

        if (strlen($response->body) > $config->maxResponseBytes) {
            throw new FrappeApiException(
                'The Frappe response exceeded the configured size limit. Request fewer fields or rows.',
                'frappe_response_too_large',
                $response->statusCode,
                '',
                0,
                array( 'limit_bytes' => $config->maxResponseBytes )
            );
        }

        return $response;
    }

    private function assertStatus(HttpResponse $response, FrappeSiteConfig $config): void
    {
        if ($response->statusCode >= 200 && $response->statusCode < 300) {
            return;
        }

        $apiCode    = $this->errorType($response);
        $retryAfter = $this->retryAfter($response);
        $status     = $response->statusCode;
        $message    = 'The Frappe site rejected the request.';
        $code       = 'frappe_upstream_error';

        if (401 === $status) {
            $code    = 'frappe_auth_failed';
            $message = 'The Frappe credential was rejected.';
        } elseif (403 === $status) {
            $code    = 'frappe_forbidden';
            $message = 'The Frappe user is not permitted to perform this operation.';
        } elseif (404 === $status) {
            $code    = 'frappe_not_found';
            $message = 'The requested Frappe resource was not found.';
        } elseif (429 === $status) {
            $code    = 'frappe_rate_limited';
            $message = 'The Frappe site is rate-limiting this integration.';
        } elseif ($status >= 400 && $status < 500) {
            $code    = 'frappe_validation';
            $message = '' !== $apiCode
                ? sprintf('Frappe rejected the request (%s).', $apiCode)
                : 'Frappe rejected the request parameters.';
        } elseif ($status >= 500 && in_array($apiCode, array('ValidationError', 'InvalidDataError'), true)) {
            // Frappe's method layer reports a bad argument as a 500 whose body
            // still names the exception type. That is a caller problem, not an
            // upstream outage, so classify it as validation.
            $code    = 'frappe_validation';
            $message = sprintf('Frappe rejected the request (%s).', $apiCode);
        } elseif ($status >= 500) {
            $code    = 'frappe_upstream_error';
            $message = 'The Frappe site returned a server error.';
        }

        throw new FrappeApiException(
            $message,
            $code,
            $status,
            $apiCode,
            $retryAfter,
            array( 'status' => $status )
        );
    }

    /**
     * Frappe's error type from a JSON body, or '' when the body is not JSON.
     */
    private function errorType(HttpResponse $response): string
    {
        $decoded = json_decode(trim($response->body), true);

        if (! is_array($decoded)) {
            return '';
        }

        if (is_string($decoded['exc_type'] ?? null)) {
            return trim($decoded['exc_type']);
        }

        if (
            is_string($decoded['exception'] ?? null)
            && 1 === preg_match('/^([A-Za-z_][A-Za-z0-9_.]*):/', $decoded['exception'], $match)
        ) {
            return $match[1];
        }

        if (is_array($decoded['error'] ?? null) && is_string($decoded['error']['type'] ?? null)) {
            return trim($decoded['error']['type']);
        }

        return '';
    }

    private function retryAfter(HttpResponse $response): int
    {
        $value = $this->header($response, 'retry-after');

        return is_numeric($value) ? max(0, (int) $value) : 0;
    }

    /**
     * Decode a JSON or SSE response.
     *
     * @return array<string, mixed>
     */
    private function decodeJson(HttpResponse $response): array
    {
        $body        = trim($response->body);
        $contentType = strtolower($this->header($response, 'content-type'));

        if (str_contains($contentType, 'text/event-stream')) {
            $decoded = $this->decodeSse($body);

            if (null !== $decoded) {
                return $decoded;
            }
        }

        $decoded = '' === $body ? null : json_decode($body, true);

        if (! is_array($decoded)) {
            throw new FrappeApiException(
                'Frappe returned a non-JSON response.',
                'frappe_bad_response',
                $response->statusCode
            );
        }

        return $decoded;
    }

    /**
     * The last complete JSON object in an SSE stream.
     *
     * @return array<string, mixed>|null
     */
    private function decodeSse(string $body): ?array
    {
        $decoded = null;

        foreach (preg_split('/\r?\n/', $body) ?: array() as $line) {
            if (! str_starts_with($line, 'data:')) {
                continue;
            }

            $payload = trim(substr($line, 5));

            if ('' === $payload || '[DONE]' === $payload) {
                continue;
            }

            $candidate = json_decode($payload, true);

            if (is_array($candidate)) {
                $decoded = $candidate;
            }
        }

        return $decoded;
    }

    /**
     * The text of the first content block.
     *
     * @param array<string, mixed> $result
     */
    private function contentText(array $result): string
    {
        $content = $result['content'] ?? null;

        if (! is_array($content) || array() === $content) {
            return '';
        }

        $first = $content[0];

        return is_array($first) && is_string($first['text'] ?? null)
            ? trim($first['text'])
            : '';
    }

    /**
     * Filters in Frappe's list form: `[[field, '=', value], …]`.
     *
     * A scalar value is equality. A two-element array whose first item is an
     * allowed operator is passed through as an explicit comparison, which the
     * tools use internally for `like` and range filters. Model-supplied
     * filters never reach this shape: the tool argument validator accepts
     * scalars only.
     *
     * @param array<string, mixed> $filters
     *
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function filterList(array $filters): array
    {
        $list = array();

        foreach ($filters as $field => $value) {
            if (
                is_array($value)
                && 2 === count($value)
                && array_key_exists(0, $value)
                && array_key_exists(1, $value)
                && is_string($value[0])
                && 1 === preg_match('/^(like|not like|in|not in|is not|is|>|<|>=|<=|!=|=)$/i', $value[0])
            ) {
                $list[] = array( (string) $field, strtolower($value[0]), $value[1] );
                continue;
            }

            $list[] = array( (string) $field, '=', $value );
        }

        return $list;
    }

    private function header(HttpResponse $response, string $name): string
    {
        foreach ($response->headers as $key => $value) {
            if (! is_string($key) || strtolower($key) !== strtolower($name)) {
                continue;
            }

            if (is_array($value)) {
                $value = reset($value);
            }

            return is_scalar($value) ? trim((string) $value) : '';
        }

        return '';
    }
}
