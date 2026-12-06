<?php

/**
 * Read one saved Frappe Insights query's cached result.
 *
 * `Insights Query Result` holds one row per executed query. Its `results` code
 * field is a JSON array whose first element is the column header row and whose
 * remaining elements are data rows; `results_row_count` is the data-row count.
 *
 * This tool projects the query metadata and, only when `include_rows` is true,
 * a bounded window of the cached rows. The raw JSON is never returned, cell
 * strings are capped, and every row passes through the shared sensitive-key
 * redaction before it reaches the envelope. The query SQL and script are never
 * read.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeInsightsQueryResultTool extends FrappeTool
{
    private const MAX_NAME       = 140;
    private const MAX_ROW_LIMIT  = 100;
    private const DEFAULT_ROWS   = 10;
    private const MAX_CELL_CHARS = 2000;
    private const DEFAULT_CELL   = 300;
    private const MAX_COLUMNS    = 100;

    /**
     * The Insights Query projection (never `sql`, `script`, `filters` or `json`).
     *
     * @var list<string>
     */
    private const QUERY_FIELDS = array(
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
    );

    public function getSlug(): string
    {
        return 'frappe_insights_query_result';
    }

    public function getName(): string
    {
        return 'Frappe Insights Query Result';
    }

    public function getDescription(): string
    {
        return 'Read one saved Frappe Insights query and its cached result. Always returns the '
            . 'query title, data source, execution status, last execution time and duration, and '
            . 'the cached row count. With `include_rows` true it also returns a bounded window of '
            . 'the cached data rows (default 10, maximum 100) as objects keyed by column label; '
            . 'each cell string is capped at `max_cell_chars`, cells matching the sensitive-key '
            . 'rules are removed, and nested values are serialised before the cap. The query SQL, '
            . 'script, filter JSON and the raw result blob are never returned. A query that has '
            . 'never run reports `has_result` false instead of failing. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query'          => array(
                    'type'        => 'string',
                    'description' => 'The Insights Query name from the query list (QRY-####).',
                    'maxLength'   => self::MAX_NAME,
                ),
                'include_rows'   => array(
                    'type'        => 'boolean',
                    'description' => 'Include a bounded window of the cached data rows. Default false.',
                    'default'     => false,
                ),
                'row_limit'      => array(
                    'type'        => 'integer',
                    'description' => 'Maximum data rows to return when `include_rows` is true. Default 10.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_ROW_LIMIT,
                    'default'     => self::DEFAULT_ROWS,
                ),
                'max_cell_chars' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum characters per cell string. Default 300.',
                    'minimum'     => 20,
                    'maximum'     => self::MAX_CELL_CHARS,
                    'default'     => self::DEFAULT_CELL,
                ),
            ),
            'required'             => array( 'query' ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $guard = $this->guard();

        if (null !== $guard) {
            return $guard;
        }

        $name = $this->documentName($arguments['query'] ?? null);

        if ('' === $name) {
            return $this->errors->validationFailed(
                'A saved Insights query name is required.',
                array( 'query' => array( 'Pass the QRY-#### name from frappe_insights_query_list.' ) )
            );
        }

        if (strlen($name) > self::MAX_NAME) {
            return $this->errors->validationFailed(
                'The query name is too long.',
                array( 'query' => array( 'Use at most 140 characters.' ) )
            );
        }

        $includeRows = $this->boolArg($arguments, 'include_rows', false);
        $rowLimit    = $this->intArg($arguments, 'row_limit', self::DEFAULT_ROWS, 1, self::MAX_ROW_LIMIT);
        $maxCell     = $this->intArg(
            $arguments,
            'max_cell_chars',
            self::DEFAULT_CELL,
            20,
            self::MAX_CELL_CHARS
        );

        try {
            $query = $this->client->getDocument('Insights Query', $name, self::QUERY_FIELDS);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $query) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('Insights query %s was not found.', $name),
                array( 'query' => $name )
            );
        }

        $projection = array(
            'name'           => $this->scalarString($query['name'] ?? $name) ?: $name,
            'title'          => $this->scalarString($query['title'] ?? null) ?: null,
            'data_source'    => $this->scalarString($query['data_source'] ?? null) ?: null,
            'status'         => $this->scalarString($query['status'] ?? null) ?: null,
            'kind'           => $this->kind($query),
            'last_execution' => $this->scalarString($query['last_execution'] ?? null) ?: null,
            'execution_time' => $this->numberOrNull($query['execution_time'] ?? null),
            'is_stored'      => ! empty($query['is_stored']),
            'chart'          => $this->scalarString($query['chart'] ?? null) ?: null,
            'owner'          => $this->scalarString($query['owner'] ?? null) ?: null,
            'modified'       => $this->scalarString($query['modified'] ?? null) ?: null,
        );

        try {
            $result = $this->findResult($name);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $payload = array(
            'doctype'     => 'Insights Query Result',
            'site'        => $this->site(),
            'query'       => $projection,
            'has_result'  => null !== $result,
            'result'      => null === $result
                ? null
                : array(
                    'row_count' => (int) ( $result['results_row_count'] ?? 0 ),
                    'modified'  => $this->scalarString($result['modified'] ?? null) ?: null,
                ),
            'columns'     => array(),
            'rows'        => array(),
            'returned'    => 0,
            'truncated'   => false,
            'cells_capped' => 0,
        );

        if (null !== $result && $includeRows) {
            try {
                $window = $this->window(
                    $this->scalarString($result['name'] ?? null),
                    (int) ( $result['results_row_count'] ?? 0 ),
                    $rowLimit,
                    $maxCell
                );
            } catch (FrappeApiException $error) {
                return $this->failure($error);
            }

            $payload['columns']      = $window['columns'];
            $payload['rows']         = $window['rows'];
            $payload['returned']     = count($window['rows']);
            $payload['truncated']    = $window['truncated'];
            $payload['cells_capped'] = $window['cells_capped'];
        }

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $title = $projection['title'] ?? $name;

        if (null === $result) {
            $sentence = sprintf(
                'Insights query %s ("%s") has never been executed; no cached result exists.',
                $name,
                $title
            );
        } else {
            $count = (int) ( $result['results_row_count'] ?? 0 );

            $sentence = sprintf(
                'Insights query %s ("%s") is %s with %d cached row%s; returning %d.',
                $name,
                $title,
                $projection['status'] ?? 'in an unknown state',
                $count,
                1 === $count ? '' : 's',
                (int) $payload['returned']
            );
        }

        return $this->success($sentence, $payload);
    }

    /**
     * The cached result row for a query, or null when the query never ran.
     *
     * @return array<string, mixed>|null
     */
    private function findResult(string $query): ?array
    {
        $result = $this->client->listDocuments(
            'Insights Query Result',
            array( 'name', 'query', 'results_row_count', 'modified' ),
            array( 'query' => $query ),
            '',
            1
        );

        $rows = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $row  = $rows[0] ?? null;

        if (! is_array($row) || '' === $this->scalarString($row['name'] ?? null)) {
            return null;
        }

        return $row;
    }

    /**
     * Decode and project a bounded window of the cached result rows.
     *
     * @return array{columns: list<string>, rows: list<array<string, mixed>>, truncated: bool, cells_capped: int}
     */
    private function window(string $resultName, int $expectedRows, int $rowLimit, int $maxCell): array
    {
        if ('' === $resultName) {
            return array(
                'columns'      => array(),
                'rows'         => array(),
                'truncated'    => false,
                'cells_capped' => 0,
            );
        }

        $document = $this->client->getDocument(
            'Insights Query Result',
            $resultName,
            array( 'results', 'results_row_count' )
        );

        $raw = $document['results'] ?? null;

        if (! is_string($raw) || '' === trim($raw)) {
            return array(
                'columns'      => array(),
                'rows'         => array(),
                'truncated'    => false,
                'cells_capped' => 0,
            );
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || array() === $decoded) {
            return array(
                'columns'      => array(),
                'rows'         => array(),
                'truncated'    => false,
                'cells_capped' => 0,
            );
        }

        $header = array_shift($decoded);

        if (! is_array($header)) {
            $header = array();
        }

        $columns = array();

        foreach (array_slice($header, 0, self::MAX_COLUMNS) as $column) {
            $columns[] = $this->columnLabel($column);
        }

        $rows         = array();
        $cellsCapped  = 0;
        $dataRows     = array_values(array_filter($decoded, 'is_array'));

        foreach (array_slice($dataRows, 0, $rowLimit) as $dataRow) {
            /** @var array<string, mixed> $projected */
            $projected = array();

            foreach (array_values($dataRow) as $index => $value) {
                $label = $columns[ $index ] ?? ( 'column_' . ( $index + 1 ) );

                if ('' === $label) {
                    $label = 'column_' . ( $index + 1 );
                }

                list( $value, $capped ) = $this->cell($value, $maxCell);

                if ($capped) {
                    ++$cellsCapped;
                }

                $projected[ $label ] = $value;
            }

            /** @var array<string, mixed> $clean */
            $clean = $this->redact($projected);
            $rows[] = $clean;
        }

        return array(
            'columns'      => $columns,
            'rows'         => $rows,
            'truncated'    => $expectedRows > count($rows) || count($dataRows) > $rowLimit,
            'cells_capped' => $cellsCapped,
        );
    }

    /**
     * A column label from a header cell (a label object or a plain string).
     */
    private function columnLabel(mixed $column): string
    {
        if (is_array($column)) {
            $label = $this->scalarString($column['label'] ?? null);

            if ('' === $label) {
                $label = $this->scalarString($column['name'] ?? null);
            }

            return $label;
        }

        return $this->scalarString($column);
    }

    /**
     * A cell value: scalars pass through, strings and nested values are capped.
     *
     * @return array{0: mixed, 1: bool} The value and whether it was capped.
     */
    private function cell(mixed $value, int $maxChars): array
    {
        if (null === $value || is_int($value) || is_float($value) || is_bool($value)) {
            return array( $value, false );
        }

        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value);

            if (false === $encoded) {
                return array( null, true );
            }

            $value = $encoded;
        }

        if (! is_string($value)) {
            return array( null, true );
        }

        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);

        if ($length <= $maxChars) {
            return array( $value, false );
        }

        $capped = function_exists('mb_substr')
            ? mb_substr($value, 0, $maxChars, 'UTF-8')
            : substr($value, 0, $maxChars);

        return array( $capped, true );
    }

    /**
     * The query flavour.
     *
     * @param array<string, mixed> $row An Insights Query row.
     */
    private function kind(array $row): string
    {
        if (! empty($row['is_native_query'])) {
            return 'native';
        }

        if (! empty($row['is_assisted_query'])) {
            return 'assisted';
        }

        if (! empty($row['is_script_query'])) {
            return 'script';
        }

        return 'legacy';
    }

    /**
     * A numeric field as float, or null when absent.
     */
    private function numberOrNull(mixed $value): float|null
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * A scalar field as a trimmed string.
     */
    private function scalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
