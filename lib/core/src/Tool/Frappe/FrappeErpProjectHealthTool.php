<?php

/**
 * Project health for one project or the active portfolio.
 *
 * `Project` already carries the rollups the accounting side needs (estimated,
 * costing, billable, billed, margin), so portfolio mode is one read. Detail
 * mode adds the task breakdown: counts by status, overdue tasks and the next
 * deadlines, computed from a bounded task scan.
 *
 * Task "closed" means Completed, Cancelled or Template. A task is overdue when
 * it has an `exp_end_date` before today and is not closed.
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

final class FrappeErpProjectHealthTool extends FrappeTool
{
    private const MAX_LIMIT = 2000;
    private const MAX_NAME = 140;
    private const MAX_NEXT_DUE = 5;

    /**
     * Task statuses that need no action.
     *
     * @var list<string>
     */
    private const CLOSED_TASK_STATUSES = array( 'Completed', 'Cancelled', 'Template' );

    /**
     * Project statuses that are still live.
     *
     * @var list<string>
     */
    private const ACTIVE_PROJECT_STATUSES = array( 'Open', 'On hold' );

    /**
     * Project statuses the tool accepts.
     *
     * @var list<string>
     */
    private const PROJECT_STATUSES = array( 'Open', 'On hold', 'Completed', 'Cancelled' );

    /**
     * The Project projection.
     *
     * @var list<string>
     */
    private const PROJECT_FIELDS = array(
        'name',
        'project_name',
        'status',
        'project_type',
        'customer',
        'company',
        'percent_complete',
        'expected_start_date',
        'expected_end_date',
        'actual_start_date',
        'actual_end_date',
        'estimated_costing',
        'total_costing_amount',
        'total_billable_amount',
        'total_billed_amount',
        'total_purchase_cost',
        'total_sales_amount',
        'gross_margin',
        'cost_center',
        'department',
        'priority',
        'is_active',
    );

    /**
     * The Task projection.
     *
     * @var list<string>
     */
    private const TASK_FIELDS = array(
        'name',
        'subject',
        'status',
        'priority',
        'progress',
        'exp_start_date',
        'exp_end_date',
        'completed_on',
    );

    public function getSlug(): string
    {
        return 'frappe_erp_project_health';
    }

    public function getName(): string
    {
        return 'Frappe ERP Project Health';
    }

    public function getDescription(): string
    {
        return 'Report ERPNext project health. Without `project`, summarises the active portfolio: '
            . 'counts by status, at-risk projects (past expected end date and still open or on '
            . 'hold), average percent complete, and totals for estimated, costing, billable, '
            . 'billed, purchase and sales amounts with gross margin. With `project`, adds the '
            . 'task breakdown: counts by status, overdue tasks, average progress and the next '
            . 'deadlines. The task scan is bounded, so `truncated` means more tasks exist beyond '
            . '`limit`. Read-only; runs as the configured Frappe user.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'project'  => array(
                    'type'        => 'string',
                    'description' => 'One project name. Omit for the active portfolio.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'status'   => array(
                    'type'        => 'string',
                    'description' => 'Only projects with this status. Default: active projects only.',
                    'enum'        => self::PROJECT_STATUSES,
                ),
                'company'  => array(
                    'type'        => 'string',
                    'description' => 'Only projects for this company.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'customer' => array(
                    'type'        => 'string',
                    'description' => 'Only projects for this customer.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'limit'    => array(
                    'type'        => 'integer',
                    'description' => 'Projects in portfolio mode, or tasks in detail mode. Default 200.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 200,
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

        $project = $this->documentName($arguments['project'] ?? null);

        if (isset($arguments['project']) && '' !== $arguments['project'] && '' === $project) {
            return $this->errors->validationFailed(
                'The project name is invalid.',
                array( 'project' => array( 'Use the exact project name, up to 140 characters.' ) )
            );
        }

        $status = isset($arguments['status']) && is_scalar($arguments['status'])
            ? trim((string) $arguments['status'])
            : '';

        if ('' !== $status && ! in_array($status, self::PROJECT_STATUSES, true)) {
            return $this->errors->validationFailed(
                'The project status is not a Project status.',
                array( 'status' => array( 'Use one of: ' . implode(', ', self::PROJECT_STATUSES) . '.' ) )
            );
        }

        $company  = $this->stringArg($arguments, 'company');
        $customer = $this->stringArg($arguments, 'customer');

        foreach (array( 'company' => $company, 'customer' => $customer ) as $key => $value) {
            if (strlen($value) > self::MAX_NAME) {
                return $this->errors->validationFailed(
                    'The ' . $key . ' name is too long.',
                    array( $key => array( 'Use the exact name, up to 140 characters.' ) )
                );
            }
        }

        $limit = $this->limitArg($arguments, 200, self::MAX_LIMIT);

        if ('' !== $project) {
            return $this->detail($project, $limit);
        }

        return $this->portfolio($status, $company, $customer, $limit);
    }

    /**
     * One project plus its task breakdown.
     */
    private function detail(string $project, int $limit): mixed
    {
        $taskFilters = array(
            'project'  => $project,
            'is_group' => 0,
        );

        try {
            $document = $this->client->getDocument('Project', $project, self::PROJECT_FIELDS);
            $result   = $this->client->listDocuments(
                'Task',
                self::TASK_FIELDS,
                $taskFilters,
                'modified desc',
                $limit
            );
            $matching = $this->client->countDocuments('Task', $taskFilters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('Project %s was not found.', $project)
            );
        }

        $today       = gmdate('Y-m-d');
        $scanned     = 0;
        $byStatus    = array();
        $overdue     = 0;
        $progressSum = 0.0;
        $progresses  = 0;
        $nextDue     = array();

        foreach ($result['documents'] as $row) {
            ++$scanned;

            if (! is_array($row)) {
                continue;
            }

            $taskStatus = $this->stringFrom($row['status'] ?? null);
            $label      = '' === $taskStatus ? 'Unknown' : $taskStatus;

            if (! isset($byStatus[ $label ])) {
                $byStatus[ $label ] = 0;
            }

            ++$byStatus[ $label ];

            if (is_numeric($row['progress'] ?? null)) {
                $progressSum += (float) $row['progress'];
                ++$progresses;
            }

            $closed = in_array($taskStatus, self::CLOSED_TASK_STATUSES, true);

            if ($closed) {
                continue;
            }

            $endDate = $this->stringFrom($row['exp_end_date'] ?? null);

            if ('' === $endDate) {
                continue;
            }

            if ($endDate < $today) {
                ++$overdue;
                continue;
            }

            $nextDue[] = array(
                'name'         => $this->stringFrom($row['name'] ?? null),
                'subject'      => $this->stringFrom($row['subject'] ?? null),
                'status'       => $taskStatus,
                'exp_end_date' => $endDate,
                'progress'     => is_numeric($row['progress'] ?? null) ? (float) $row['progress'] : null,
            );
        }

        usort(
            $nextDue,
            static function (array $left, array $right): int {
                return $left['exp_end_date'] <=> $right['exp_end_date'];
            }
        );

        $payload = array(
            'mode'    => 'detail',
            'doctype' => 'Project',
            'site'    => $this->site(),
            'as_of'   => $today,
            'project' => $this->redact($document),
            'tasks'   => array(
                'scanned'             => $scanned,
                'matching'            => $matching,
                'truncated'           => $scanned < $matching || ! empty($result['has_next_page']),
                'by_status'           => $byStatus,
                'overdue'             => $overdue,
                'avg_progress'        => $progresses > 0 ? round($progressSum / $progresses, 1) : null,
                'next_due'            => array_slice($nextDue, 0, self::MAX_NEXT_DUE),
                'closed_statuses'     => self::CLOSED_TASK_STATUSES,
            ),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                'Project %s: %s, %s%% complete, %d task%s scanned (%d overdue), billed %s vs costing %s.',
                $project,
                $this->stringFrom($document['status'] ?? null),
                number_format($this->number($document['percent_complete'] ?? null), 1, '.', ''),
                $scanned,
                1 === $scanned ? '' : 's',
                $overdue,
                $this->money($document['total_billed_amount'] ?? null),
                $this->money($document['total_costing_amount'] ?? null)
            ),
            $payload
        );
    }

    /**
     * The active portfolio, or a status/company/customer slice of it.
     */
    private function portfolio(string $status, string $company, string $customer, int $limit): mixed
    {
        $filters = array();

        if ('' !== $status) {
            $filters['status'] = $status;
        } else {
            $filters['is_active'] = 'Yes';
        }

        if ('' !== $company) {
            $filters['company'] = $company;
        }

        if ('' !== $customer) {
            $filters['customer'] = $customer;
        }

        try {
            $result   = $this->client->listDocuments(
                'Project',
                self::PROJECT_FIELDS,
                $filters,
                'total_costing_amount desc',
                $limit
            );
            $matching = $this->client->countDocuments('Project', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $today       = gmdate('Y-m-d');
        $scanned     = 0;
        $byStatus    = array();
        $open        = 0;
        $atRisk      = 0;
        $riskRows    = array();
        $progressSum = 0.0;
        $progresses  = 0;
        $estimated   = 0.0;
        $costing     = 0.0;
        $billable    = 0.0;
        $billed      = 0.0;
        $purchase    = 0.0;
        $sales       = 0.0;
        $margin      = 0.0;
        $projects    = array();

        foreach ($result['documents'] as $row) {
            ++$scanned;

            if (! is_array($row)) {
                continue;
            }

            $projects[] = $this->redact($row);

            $projectStatus = $this->stringFrom($row['status'] ?? null);
            $label         = '' === $projectStatus ? 'Unknown' : $projectStatus;

            if (! isset($byStatus[ $label ])) {
                $byStatus[ $label ] = 0;
            }

            ++$byStatus[ $label ];

            $active = in_array($projectStatus, self::ACTIVE_PROJECT_STATUSES, true);

            if ($active) {
                ++$open;
            }

            if (is_numeric($row['percent_complete'] ?? null)) {
                $progressSum += (float) $row['percent_complete'];
                ++$progresses;
            }

            $estimated += $this->number($row['estimated_costing'] ?? null);
            $costing   += $this->number($row['total_costing_amount'] ?? null);
            $billable  += $this->number($row['total_billable_amount'] ?? null);
            $billed    += $this->number($row['total_billed_amount'] ?? null);
            $purchase  += $this->number($row['total_purchase_cost'] ?? null);
            $sales     += $this->number($row['total_sales_amount'] ?? null);
            $margin    += $this->number($row['gross_margin'] ?? null);

            $endDate = $this->stringFrom($row['expected_end_date'] ?? null);

            if (! $active || '' === $endDate || $endDate >= $today) {
                continue;
            }

            ++$atRisk;

            $riskRows[] = array(
                'name'                => $this->stringFrom($row['name'] ?? null),
                'project_name'        => $this->stringFrom($row['project_name'] ?? null),
                'expected_end_date'   => $endDate,
                'percent_complete'    => is_numeric($row['percent_complete'] ?? null)
                    ? (float) $row['percent_complete']
                    : null,
            );
        }

        usort(
            $riskRows,
            static function (array $left, array $right): int {
                return $left['expected_end_date'] <=> $right['expected_end_date'];
            }
        );

        $payload = array(
            'mode'     => 'portfolio',
            'doctype'  => 'Project',
            'site'     => $this->site(),
            'as_of'    => $today,
            'filters'  => array(
                'status'   => '' === $status ? null : $status,
                'company'  => '' === $company ? null : $company,
                'customer' => '' === $customer ? null : $customer,
                'active_only' => '' === $status,
            ),
            'by_status' => $byStatus,
            'totals'    => array(
                'projects'             => $scanned,
                'open'                 => $open,
                'at_risk'              => $atRisk,
                'avg_percent_complete' => $progresses > 0 ? round($progressSum / $progresses, 1) : null,
                'estimated_costing'    => round($estimated, 2),
                'total_costing_amount' => round($costing, 2),
                'total_billable_amount' => round($billable, 2),
                'total_billed_amount'  => round($billed, 2),
                'total_purchase_cost'  => round($purchase, 2),
                'total_sales_amount'   => round($sales, 2),
                'gross_margin'         => round($margin, 2),
            ),
            'at_risk'  => array_slice($riskRows, 0, self::MAX_NEXT_DUE),
            'projects' => $projects,
            'scanned'  => $scanned,
            'matching' => $matching,
            'truncated' => $scanned < $matching || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                'Project portfolio: %d project%s, %d open, %d at risk, %s%% average complete, '
                . 'billed %s vs costing %s.',
                $scanned,
                1 === $scanned ? '' : 's',
                $open,
                $atRisk,
                number_format(
                    null === $payload['totals']['avg_percent_complete']
                        ? 0.0
                        : (float) $payload['totals']['avg_percent_complete'],
                    1,
                    '.',
                    ''
                ),
                $this->money($billed),
                $this->money($costing)
            ),
            $payload
        );
    }

    /**
     * A trimmed scalar argument, or '' when absent.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function stringArg(array $arguments, string $key): string
    {
        return isset($arguments[ $key ]) && is_scalar($arguments[ $key ])
            ? trim((string) $arguments[ $key ])
            : '';
    }

    /**
     * A scalar field as a string.
     */
    private function stringFrom(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * A numeric field as a float, defaulting to zero.
     */
    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * A number formatted for the human sentence.
     */
    private function money(mixed $value): string
    {
        return number_format($this->number($value), 2, '.', '');
    }
}
