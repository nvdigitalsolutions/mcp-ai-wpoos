<?php

/**
 * P&L, balance-sheet and trial-balance snapshots from ERPNext reports.
 *
 * ERPNext owns the accounting invariants, so this tool never reads GL Entry
 * directly: it runs the shipped Script Report through
 * `frappe.desk.query_report.run` and normalises the envelope. The
 * `report_summary` block is the headline (income/expense/profit, assets/
 * liabilities/equity), and the rows are mapped from positional arrays to
 * fieldname-keyed objects so a model can read them without the column order.
 *
 * Report shapes were verified against ERPNext 15.130: Profit and Loss and
 * Balance Sheet accept `filter_based_on=Date Range` plus `periodicity`, while
 * Trial Balance requires an existing `fiscal_year`.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeErpFinancialSummaryTool extends FrappeTool
{
    private const MAX_LIMIT = 500;

    /**
     * The supported reports and their Frappe names.
     *
     * @var array<string, string>
     */
    private const REPORTS = array(
        'profit_and_loss' => 'Profit and Loss Statement',
        'balance_sheet'   => 'Balance Sheet',
        'trial_balance'   => 'Trial Balance',
    );

    /**
     * The periodicity values the P&L and balance sheet accept.
     *
     * @var list<string>
     */
    private const PERIODICITIES = array( 'Monthly', 'Quarterly', 'Half-Yearly', 'Yearly' );

    /**
     * How many headline figures the human sentence carries.
     */
    private const SENTENCE_SUMMARY = 3;

    public function getSlug(): string
    {
        return 'frappe_erp_financial_summary';
    }

    public function getName(): string
    {
        return 'Frappe ERP Financial Summary';
    }

    public function getDescription(): string
    {
        return 'Run an ERPNext financial report for one company and a date range: Profit and Loss '
            . 'Statement, Balance Sheet, or Trial Balance. Returns the report columns, rows with '
            . 'fieldname keys, the `report_summary` headline figures (income/expense/profit or '
            . 'assets/liabilities/equity) and a totals map. The report executes as the configured '
            . 'Frappe user, so its permissions stay the ceiling. Trial Balance uses `fiscal_year`, '
            . 'derived from `to_date` when omitted. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'report'      => array(
                    'type'        => 'string',
                    'description' => 'Which report to run. Default: profit_and_loss.',
                    'enum'        => array_keys(self::REPORTS),
                    'default'     => 'profit_and_loss',
                ),
                'company'     => array(
                    'type'        => 'string',
                    'description' => 'The company to report on.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'from_date'   => array(
                    'type'        => 'string',
                    'description' => 'Start date in YYYY-MM-DD. Default: 1 January of the end year.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'to_date'     => array(
                    'type'        => 'string',
                    'description' => 'End date in YYYY-MM-DD. Default: today.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'periodicity' => array(
                    'type'        => 'string',
                    'description' => 'Column grouping for Profit and Loss and Balance Sheet. Default Yearly.',
                    'enum'        => self::PERIODICITIES,
                    'default'     => 'Yearly',
                ),
                'fiscal_year' => array(
                    'type'        => 'string',
                    'description' => 'Fiscal year name for Trial Balance. Default: the end date year.',
                    'pattern'     => '^\\d{4}$',
                ),
                'cost_center' => array(
                    'type'        => 'string',
                    'description' => 'Only include this cost center.',
                    'maxLength'   => 140,
                ),
                'project'     => array(
                    'type'        => 'string',
                    'description' => 'Only include this project.',
                    'maxLength'   => 140,
                ),
                'limit'       => array(
                    'type'        => 'integer',
                    'description' => 'Maximum report rows to return. Default 200.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 200,
                ),
            ),
            'required'             => array( 'company' ),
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

        $report = isset($arguments['report']) && is_scalar($arguments['report'])
            ? trim((string) $arguments['report'])
            : 'profit_and_loss';

        if (! isset(self::REPORTS[ $report ])) {
            return $this->errors->validationFailed(
                'The report is not supported.',
                array( 'report' => array( 'Use one of: ' . implode(', ', array_keys(self::REPORTS)) . '.' ) )
            );
        }

        $company = isset($arguments['company']) && is_scalar($arguments['company'])
            ? trim((string) $arguments['company'])
            : '';

        if ('' === $company || strlen($company) > 140) {
            return $this->errors->validationFailed(
                'A company is required.',
                array( 'company' => array( 'Use the exact company name, up to 140 characters.' ) )
            );
        }

        $toProvided   = $this->hasValue($arguments, 'to_date');
        $fromProvided = $this->hasValue($arguments, 'from_date');

        $to   = $this->dateArg($arguments, 'to_date');
        $from = $this->dateArg($arguments, 'from_date');

        if (($toProvided && null === $to) || ($fromProvided && null === $from)) {
            return $this->errors->validationFailed(
                'Dates must be YYYY-MM-DD.',
                array(
                    'from_date' => array( 'Use a calendar date, for example 2026-01-01.' ),
                    'to_date'   => array( 'Use a calendar date, for example 2026-12-31.' ),
                )
            );
        }

        $to   = $to ?? gmdate('Y-m-d');
        $from = $from ?? substr($to, 0, 4) . '-01-01';

        if ($from > $to) {
            return $this->errors->validationFailed(
                'The start date is after the end date.',
                array( 'from_date' => array( 'Use a start date on or before the end date.' ) )
            );
        }

        $periodicity = $this->periodicity($arguments);

        if (null === $periodicity) {
            return $this->errors->validationFailed(
                'The periodicity is not supported.',
                array( 'periodicity' => array( 'Use one of: ' . implode(', ', self::PERIODICITIES) . '.' ) )
            );
        }

        $fiscalYear = '';

        if ('trial_balance' === $report) {
            $raw = isset($arguments['fiscal_year']) && is_scalar($arguments['fiscal_year'])
                ? trim((string) $arguments['fiscal_year'])
                : '';
            $fiscalYear = '' === $raw ? substr($to, 0, 4) : $raw;

            if (1 !== preg_match('/^\d{4}$/', $fiscalYear)) {
                return $this->errors->validationFailed(
                    'The fiscal year is invalid.',
                    array( 'fiscal_year' => array( 'Use the fiscal year name, for example 2026.' ) )
                );
            }
        }

        $costCenter = isset($arguments['cost_center']) && is_scalar($arguments['cost_center'])
            ? trim((string) $arguments['cost_center'])
            : '';
        $project    = isset($arguments['project']) && is_scalar($arguments['project'])
            ? trim((string) $arguments['project'])
            : '';

        if (strlen($costCenter) > 140 || strlen($project) > 140) {
            return $this->errors->validationFailed(
                'The cost center or project name is too long.',
                array(
                    'cost_center' => array( 'Use the exact name, up to 140 characters.' ),
                    'project'     => array( 'Use the exact name, up to 140 characters.' ),
                )
            );
        }

        $filters = $this->reportFilters($report, $company, $from, $to, $periodicity, $fiscalYear);

        if ('' !== $costCenter) {
            $filters['cost_center'] = $costCenter;
        }

        if ('' !== $project) {
            $filters['project'] = $project;
        }

        try {
            $raw = $this->client->runReport(self::REPORTS[ $report ], $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $columns = $this->columns($raw['columns'] ?? null);
        $order   = array();

        foreach ($columns as $column) {
            $order[] = (string) $column['fieldname'];
        }

        $result  = is_array($raw['result'] ?? null) ? array_values($raw['result']) : array();

        $rows = array();

        foreach ($result as $row) {
            $mapped = $this->row($row, $order);

            if (null !== $mapped) {
                $rows[] = $mapped;
            }
        }

        $matching  = count($rows);
        $limit     = $this->limitArg($arguments, 200, self::MAX_LIMIT);
        $truncated = $matching > $limit;
        $rows      = array_slice($rows, 0, $limit);

        $summary = array();

        if (is_array($raw['report_summary'] ?? null)) {
            foreach ($raw['report_summary'] as $entry) {
                if (is_array($entry)) {
                    $summary[] = $entry;
                }
            }
        }

        $totals   = array();
        $currency = '';

        foreach ($summary as $entry) {
            $label = isset($entry['label']) && is_scalar($entry['label']) ? (string) $entry['label'] : '';
            $value = $entry['value'] ?? null;

            if ('' !== $label && is_numeric($value)) {
                $totals[ $label ] = (float) $value;
            }

            if ('' === $currency && isset($entry['currency']) && is_scalar($entry['currency'])) {
                $currency = (string) $entry['currency'];
            }
        }

        $payload = array(
            'report'      => $report,
            'report_name' => self::REPORTS[ $report ],
            'site'        => $this->site(),
            'company'     => $company,
            'from_date'   => $from,
            'to_date'     => $to,
            'periodicity' => 'trial_balance' === $report ? null : $periodicity,
            'fiscal_year' => '' === $fiscalYear ? null : $fiscalYear,
            'filters'     => $filters,
            'currency'    => '' === $currency ? null : $currency,
            'columns'     => $columns,
            'rows'        => $rows,
            'count'       => count($rows),
            'matching'    => $matching,
            'truncated'   => $truncated,
            'summary'     => $summary,
            'totals'      => $totals,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                '%s for %s (%s to %s): %s. %d row%s%s.',
                self::REPORTS[ $report ],
                $company,
                $from,
                $to,
                $this->summarySentence($summary, $currency),
                count($rows),
                1 === count($rows) ? '' : 's',
                $truncated ? ' (truncated)' : ''
            ),
            $payload
        );
    }

    /**
     * The filter object each report expects.
     *
     * @return array<string, string|int>
     */
    private function reportFilters(
        string $report,
        string $company,
        string $from,
        string $to,
        string $periodicity,
        string $fiscalYear
    ): array {
        if ('trial_balance' === $report) {
            return array(
                'company'     => $company,
                'fiscal_year' => $fiscalYear,
                'from_date'   => $from,
                'to_date'     => $to,
            );
        }

        return array(
            'company'            => $company,
            'filter_based_on'    => 'Date Range',
            'from_date'          => $from,
            'to_date'            => $to,
            'period_start_date'  => $from,
            'period_end_date'    => $to,
            'periodicity'        => $periodicity,
            'accumulated_values' => 'balance_sheet' === $report ? 1 : 0,
        );
    }

    /**
     * Normalise the report columns to arrays with a string fieldname.
     *
     * @param mixed $raw Raw `columns` from the report envelope.
     * @return list<array<string, mixed>>
     */
    private function columns(mixed $raw): array
    {
        $columns = array();

        if (! is_array($raw)) {
            return $columns;
        }

        foreach ($raw as $column) {
            if (! is_array($column)) {
                continue;
            }

            $field = isset($column['fieldname']) && is_scalar($column['fieldname'])
                ? trim((string) $column['fieldname'])
                : '';

            if ('' === $field) {
                continue;
            }

            $column['fieldname'] = $field;
            $columns[]           = $column;
        }

        return $columns;
    }

    /**
     * One row as a fieldname-keyed object.
     *
     * Script reports return positional arrays; Trial Balance returns objects.
     * Either way the caller gets keys.
     *
     * @param mixed             $row   Raw row.
     * @param list<string>      $order Column fieldnames in report order.
     * @return array<string, mixed>|null
     */
    private function row(mixed $row, array $order): ?array
    {
        if (! is_array($row)) {
            return null;
        }

        if (! array_is_list($row)) {
            /** @var array<string, mixed> $safe */
            $safe = $this->redact($row);

            return $safe;
        }

        $mapped = array();

        foreach (array_values($row) as $index => $value) {
            $key = $order[ $index ] ?? 'col_' . ( $index + 1 );

            $mapped[ $key ] = $value;
        }

        /** @var array<string, mixed> $safe */
        $safe = $this->redact($mapped);

        return $safe;
    }

    /**
     * The headline figures in the human sentence.
     *
     * @param list<array<string, mixed>> $summary Report summary entries.
     */
    private function summarySentence(array $summary, string $currency): string
    {
        if (array() === $summary) {
            return 'no report summary';
        }

        $parts = array();

        foreach (array_slice($summary, 0, self::SENTENCE_SUMMARY) as $entry) {
            $label = isset($entry['label']) && is_scalar($entry['label']) ? (string) $entry['label'] : '';
            $value = $entry['value'] ?? null;

            if ('' === $label) {
                continue;
            }

            $text = is_numeric($value)
                ? number_format((float) $value, 2, '.', '')
                : 'n/a';

            $parts[] = $label . ' ' . $text;
        }

        $sentence = array() === $parts ? 'no report summary' : implode('; ', $parts);

        return '' === $currency ? $sentence : $sentence . ' (' . $currency . ')';
    }

    /**
     * The periodicity, normalised, or null when unsupported.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function periodicity(array $arguments): ?string
    {
        $raw = isset($arguments['periodicity']) && is_scalar($arguments['periodicity'])
            ? trim((string) $arguments['periodicity'])
            : 'Yearly';

        foreach (self::PERIODICITIES as $periodicity) {
            if (0 === strcasecmp($periodicity, $raw)) {
                return $periodicity;
            }
        }

        return null;
    }

    /**
     * Whether a date argument is present and non-empty.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function hasValue(array $arguments, string $key): bool
    {
        return array_key_exists($key, $arguments)
            && null !== $arguments[ $key ]
            && '' !== $arguments[ $key ];
    }

    /**
     * A strict calendar date argument, or null when present and invalid.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function dateArg(array $arguments, string $key): ?string
    {
        if (! $this->hasValue($arguments, $key)) {
            return null;
        }

        if (! is_string($arguments[ $key ])) {
            return null;
        }

        $value = trim($arguments[ $key ]);

        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
    }
}
