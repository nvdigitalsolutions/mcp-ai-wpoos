<?php

/**
 * List saved Frappe Insights queries without exposing their SQL or results.
 *
 * Insights stores every saved query as an `Insights Query` row. The row itself
 * carries the SQL text (`sql`, `script`), the filter JSON and the visualisation
 * link; none of that belongs in an agent prompt by default. The list projects
 * the governance surface instead: title, data source, execution status, when it
 * last ran, how long it took, and how many rows the cached result holds.
 *
 * The cached row count lives on `Insights Query Result`, one row per executed
 * query, so a single `in` lookup enriches the whole page without reading any
 * result body. Joined values are joined in PHP, not in Frappe.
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

final class FrappeInsightsQueryListTool extends FrappeTool
{
    private const MAX_LIMIT        = 50;
    private const DEFAULT_LIMIT    = 20;
    private const MAX_QUERY        = 120;
    private const MAX_DATA_SOURCE  = 140;
    private const MAX_STATUS       = 60;

    /**
     * The Insights Query projection (never `sql`, `script`, `filters` or `json`).
     *
     * @var list<string>
     */
    private const FIELDS = array(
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
        return 'frappe_insights_query_list';
    }

    public function getName(): string
    {
        return 'Frappe Insights Query List';
    }

    public function getDescription(): string
    {
        return 'List saved Frappe Insights queries on the connected site. Each query carries its '
            . 'title, data source, execution status, last execution time, execution duration, cached '
            . 'row count, owner, chart link and query kind (native, assisted, script or legacy). '
            . 'Filter by a title `query`, a `data_source` name or a `status` value. The SQL text, '
            . 'script, filter JSON and cached result rows are never returned; use '
            . '`frappe_insights_query_result` to read one query\'s cached result. Bounded page; '
            . '`total` is the exact count of matching queries. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query'       => array(
                    'type'        => 'string',
                    'description' => 'Text to match in the query title.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'data_source' => array(
                    'type'        => 'string',
                    'description' => 'Restrict to one Insights Data Source name.',
                    'maxLength'   => self::MAX_DATA_SOURCE,
                ),
                'status'      => array(
                    'type'        => 'string',
                    'description' => 'Restrict to one status: Pending, Execution Successful or Execution Failed.',
                    'maxLength'   => self::MAX_STATUS,
                ),
                'limit'       => array(
                    'type'        => 'integer',
                    'description' => 'Maximum queries to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => self::DEFAULT_LIMIT,
                ),
                'start'       => array(
                    'type'        => 'integer',
                    'description' => 'Zero-based row offset, for paging. Default 0.',
                    'minimum'     => 0,
                    'maximum'     => 10000,
                    'default'     => 0,
                ),
            ),
            'required'             => array(),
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

        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The title query is too long.',
                array( 'query' => array( 'Use at most 120 characters.' ) )
            );
        }

        $dataSource = isset($arguments['data_source']) && is_scalar($arguments['data_source'])
            ? trim((string) $arguments['data_source'])
            : '';

        if (strlen($dataSource) > self::MAX_DATA_SOURCE) {
            return $this->errors->validationFailed(
                'The data source filter is too long.',
                array( 'data_source' => array( 'Use at most 140 characters.' ) )
            );
        }

        $status = isset($arguments['status']) && is_scalar($arguments['status'])
            ? trim((string) $arguments['status'])
            : '';

        if (strlen($status) > self::MAX_STATUS) {
            return $this->errors->validationFailed(
                'The status filter is too long.',
                array( 'status' => array( 'Use at most 60 characters.' ) )
            );
        }

        $limit = $this->limitArg($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT);
        $start = $this->startArg($arguments);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array();

        if ('' !== $dataSource) {
            $filters['data_source'] = $dataSource;
        }

        if ('' !== $status) {
            $filters['status'] = $status;
        }

        if ('' !== $query) {
            $filters['title'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
        }

        try {
            $result = $this->client->listDocuments(
                'Insights Query',
                self::FIELDS,
                $filters,
                'modified desc',
                $scan,
                $start
            );

            $total = $this->client->countDocuments('Insights Query', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $rows = array_values(array_filter($rows, 'is_array'));

        $names  = array();
        $byName = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            $name = $this->scalarString($row['name'] ?? null);

            if ('' !== $name) {
                $names[]          = $name;
                $byName[ $name ]  = $row;
            }
        }

        $rowCounts = $this->rowCounts($names);

        $items     = array();
        $byStatus  = array();

        foreach ($names as $name) {
            $row = $byName[ $name ];

            $statusValue = $this->scalarString($row['status'] ?? null);
            $statusKey   = '' === $statusValue ? 'Unknown' : $statusValue;
            $byStatus[ $statusKey ] = ( $byStatus[ $statusKey ] ?? 0 ) + 1;

            $count = $rowCounts[ $name ] ?? null;

            $items[] = array(
                'name'             => $name,
                'title'            => $this->scalarString($row['title'] ?? null),
                'data_source'      => $this->scalarString($row['data_source'] ?? null),
                'status'           => '' === $statusValue ? null : $statusValue,
                'kind'             => $this->kind($row),
                'last_execution'   => $this->scalarString($row['last_execution'] ?? null) ?: null,
                'execution_time'   => $this->numberOrNull($row['execution_time'] ?? null),
                'row_count'        => $count,
                'is_stored'        => ! empty($row['is_stored']),
                'chart'            => $this->scalarString($row['chart'] ?? null) ?: null,
                'owner'            => $this->scalarString($row['owner'] ?? null) ?: null,
                'modified'         => $this->scalarString($row['modified'] ?? null) ?: null,
            );
        }

        ksort($byStatus);

        $payload = array(
            'doctype'      => 'Insights Query',
            'site'         => $this->site(),
            'query'        => '' === $query ? null : $query,
            'data_source'  => '' === $dataSource ? null : $dataSource,
            'status'       => '' === $status ? null : $status,
            'queries'      => $items,
            'count'        => count($items),
            'total'        => $total,
            'start'        => $start,
            'by_status'    => $byStatus,
            'truncated'    => $total > $start + count($items)
                || count($rows) >= $scan
                || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'The site has %d saved Insights quer%s matching the filters; returning %d%s.',
            $total,
            1 === $total ? 'y' : 'ies',
            count($items),
            $total > $start + count($items) ? ' (page ' . $start . ')' : ''
        );

        return $this->success($sentence, $payload);
    }

    /**
     * Cached row counts for the listed queries, keyed by query name.
     *
     * A secondary enrichment: when the result lookup is refused, the list still
     * stands and every `row_count` is null.
     *
     * @param list<string> $names Query names.
     * @return array<string, int>
     */
    private function rowCounts(array $names): array
    {
        if (array() === $names) {
            return array();
        }

        try {
            $result = $this->client->listDocuments(
                'Insights Query Result',
                array( 'query', 'results_row_count' ),
                array( 'query' => array( 'in', $names ) ),
                '',
                count($names)
            );
        } catch (FrappeApiException $error) {
            return array();
        }

        $counts = array();

        foreach (is_array($result['documents'] ?? null) ? $result['documents'] : array() as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = $this->scalarString($row['query'] ?? null);

            if ('' === $name) {
                continue;
            }

            $counts[ $name ] = (int) ( $row['results_row_count'] ?? 0 );
        }

        return $counts;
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

    /**
     * Escape LIKE wildcards so a query matches literally.
     */
    private function escapeLike(string $term): string
    {
        return str_replace(
            array( '\\', '%', '_' ),
            array( '\\\\', '\\%', '\\_' ),
            $term
        );
    }
}
