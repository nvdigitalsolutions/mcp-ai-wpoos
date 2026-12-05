<?php

/**
 * Run a Frappe report and return its columns and rows.
 *
 * `POST /api/method/frappe.desk.query_report.run` covers Report Builder, Query
 * and Script reports on both Frappe v15 and v16. The report runs as the
 * configured user, so its own permissions stay the ceiling. Rows are capped
 * before they reach the model, and secret-like keys are redacted.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

class FrappeRunReportTool extends FrappeTool
{
    private const MAX_FILTERS = 30;

    public function getSlug(): string
    {
        return 'frappe_run_report';
    }

    public function getName(): string
    {
        return 'Frappe Run Report';
    }

    public function getDescription(): string
    {
        return 'Run a Frappe report and return its columns and rows. `report_name` must be a real '
            . 'report (use frappe_list_reports first). `filters` is a flat object of scalar values '
            . '(dates as strings). `limit` caps the rows returned (default 100, maximum 500); the '
            . 'result reports `truncated` when more rows existed. Reports run as the configured '
            . 'Frappe user, and secret-like keys are removed. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'report_name' => array(
                    'type'        => 'string',
                    'description' => 'The exact report name, e.g. "Database Storage Usage By Tables".',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'filters'     => array(
                    'type'                 => 'object',
                    'description'          => 'Flat report filters: filter name to a scalar value.',
                    'additionalProperties' => array(
                        'type' => array( 'string', 'number', 'boolean', 'null' ),
                    ),
                ),
                'limit'       => array(
                    'type'        => 'integer',
                    'description' => 'Maximum rows to return. Default 100, maximum 500.',
                    'minimum'     => 1,
                    'maximum'     => 500,
                ),
            ),
            'required'             => array( 'report_name' ),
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

        $name = isset($arguments['report_name']) && is_string($arguments['report_name'])
            ? trim($arguments['report_name'])
            : '';

        if ('' === $name || strlen($name) > 140 || 1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]*$/', $name)) {
            return $this->errors->validationFailed(
                'A valid report name is required.',
                array( 'report_name' => array( 'Use the exact report name, up to 140 characters.' ) )
            );
        }

        $filters = $this->reportFilters($arguments['filters'] ?? array());

        if (null === $filters) {
            return $this->errors->validationFailed(
                'The report filters are invalid.',
                array( 'filters' => array( 'Use a flat object of up to 30 scalar values.' ) )
            );
        }

        try {
            $report = $this->client->runReport($name, $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $columns = is_array($report['columns'] ?? null) ? $report['columns'] : array();
        $rows    = is_array($report['result'] ?? null) ? array_values($report['result']) : array();

        $limit     = $this->limitArg($arguments, 100, 500);
        $truncated = count($rows) > $limit;

        if ($truncated) {
            $rows = array_slice($rows, 0, $limit);
        }

        $safeRows = array();

        foreach ($rows as $row) {
            $safeRows[] = $this->redact($row);
        }

        $payload = array(
            'report'         => $name,
            'site'           => $this->site(),
            'columns'        => $columns,
            'result'         => $safeRows,
            'count'          => count($safeRows),
            'truncated'      => $truncated,
            'execution_time' => is_numeric($report['execution_time'] ?? null) ? (float) $report['execution_time'] : null,
            'report_summary' => is_array($report['report_summary'] ?? null)
                ? $report['report_summary']
                : array(),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                'Ran report %s: %d row(s)%s.',
                $name,
                count($safeRows),
                $truncated ? ' (truncated)' : ''
            ),
            $payload
        );
    }

    /**
     * Validate the flat report filters.
     *
     * @param mixed $raw Raw `filters` argument.
     *
     * @return array<string, scalar|null>|null Valid filters, or null when the shape is invalid.
     */
    private function reportFilters(mixed $raw): ?array
    {
        if (null === $raw || array() === $raw) {
            return array();
        }

        if (! is_array($raw) || count($raw) > self::MAX_FILTERS) {
            return null;
        }

        $filters = array();

        foreach ($raw as $key => $value) {
            if (! is_string($key) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $key)) {
                return null;
            }

            if (! is_scalar($value) && null !== $value) {
                return null;
            }

            $filters[ $key ] = $value;
        }

        return $filters;
    }
}
