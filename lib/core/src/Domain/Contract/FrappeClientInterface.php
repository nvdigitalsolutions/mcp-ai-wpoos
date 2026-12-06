<?php

/**
 * The Frappe client contract.
 *
 * Five read operations cover every installed Frappe app, because every app is
 * DocTypes. The implementation chooses MCP or REST; a tool never knows which.
 * Methods throw `FrappeApiException`; tools turn that into the canonical
 * envelope.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface FrappeClientInterface
{
    /**
     * Whether a usable site configuration is present.
     */
    public function isConfigured(): bool;

    /**
     * The first configuration problem, or '' when configured.
     */
    public function configurationError(): string;

    /**
     * A cosmetic site label for tool output.
     */
    public function siteLabel(): string;

    /**
     * Search DocType names.
     *
     * @return list<string>
     */
    public function searchDoctypes(string $query = '', int $limit = 50): array;

    /**
     * Describe a DocType: module, flags, fields and permission booleans.
     *
     * @return array<string, mixed>
     */
    public function describeDoctype(string $doctype): array;

    /**
     * List documents, like `frappe.get_list`.
     *
     * @param list<string>             $fields   Field names; empty means every field.
     * @param array<string, mixed>     $filters  Filters, field => value. A scalar is
     *                                           equality; a `[operator, value]`
     *                                           pair is an explicit comparison.
     * @param string                   $orderBy  `field asc|desc`, or ''.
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
    ): array;

    /**
     * Read one document.
     *
     * @param list<string> $fields Field names; empty means every field.
     *
     * @return array<string, mixed>
     */
    public function getDocument(string $doctype, string $name, array $fields = array()): array;

    /**
     * Count documents matching the filters.
     *
     * @param array<string, mixed> $filters Filters, field => value. A scalar is
     *                                      equality; a `[operator, value]` pair
     *                                      is an explicit comparison.
     */
    public function countDocuments(string $doctype, array $filters = array()): int;

    /**
     * Compute one aggregate over a DocType.
     *
     * `count` ignores `$field`; `sum`, `avg`, `min` and `max` require a plain
     * column name. Implementations throw `FrappeApiException` for an unknown
     * function or a malformed field.
     *
     * @param array<string, mixed> $filters Equality filters, field => value.
     */
    public function aggregate(
        string $doctype,
        string $function,
        string $field = '',
        array $filters = array()
    ): mixed;

    /**
     * Create a draft document through the REST resource API.
     *
     * Writes always use REST on both v15 and v16: `POST /api/resource/{doctype}`
     * is stable across versions, while the MCP `create_document` argument shape
     * is not exercised by the read path. `docstatus` is forced to 0, so this
     * method cannot submit, cancel or delete a document.
     *
     * The caller owns the DocType and field allowlist; this method only refuses
     * malformed input (bad names, an empty payload, a child row that is not a
     * flat object). A child table is a non-empty list of rows, each row an
     * object of scalar values; nesting stops at one level.
     *
     * @param array<string, mixed> $values Field values, excluding `doctype`.
     *                                    A child table is a list of flat rows.
     *
     * @return array<string, mixed> The created document as Frappe returns it.
     */
    public function createDocument(string $doctype, array $values): array;

    /**
     * Run a Frappe report (Report Builder, Query Report or Script Report).
     *
     * Uses `POST /api/method/frappe.desk.query_report.run` on both v15 and v16;
     * the endpoint returns `{columns, result, execution_time, report_summary}`.
     * Rows are not truncated here — the tool applies the row cap.
     *
     * @param array<string, scalar|null> $filters Flat report filters, name => value.
     *
     * @return array<string, mixed> The report payload Frappe returns.
     */
    public function runReport(string $name, array $filters = array()): array;

    /**
     * Field families the tools remove from every response (payroll, bank, tax).
     *
     * @return list<string>
     */
    public function sensitiveFields(): array;
}
