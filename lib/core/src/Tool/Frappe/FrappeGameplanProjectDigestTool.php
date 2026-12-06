<?php

/**
 * Summarise a Gameplan project or list projects.
 *
 * GP Project and GP Task are named by autoincrement, so a project is addressed
 * by its numeric name. Without a project the tool lists projects, optionally
 * filtered by title, which is how an assistant resolves a title to a name.
 *
 * The detail view combines three bounded scans and three exact counts: task
 * totals and the overdue count come from `count_documents`, so truncation in
 * the row window cannot understate the workload.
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

final class FrappeGameplanProjectDigestTool extends FrappeTool
{
    private const MAX_LIMIT = 100;
    private const MAX_TASKS = 200;
    private const MAX_DISCUSSIONS = 50;
    private const MAX_QUERY = 120;

    /**
     * The GP Project projection.
     *
     * @var list<string>
     */
    private const PROJECT_FIELDS = array(
        'name',
        'title',
        'team',
        'is_private',
        'tasks_count',
        'discussions_count',
        'archived_at',
        'creation',
        'modified',
    );

    /**
     * The GP Task projection.
     *
     * @var list<string>
     */
    private const TASK_FIELDS = array(
        'name',
        'title',
        'status',
        'priority',
        'due_date',
        'is_completed',
        'assigned_to',
        'modified',
    );

    /**
     * The GP Discussion projection.
     *
     * @var list<string>
     */
    private const DISCUSSION_FIELDS = array(
        'name',
        'title',
        'comments_count',
        'last_post_at',
        'last_post_by',
        'closed_at',
        'creation',
    );

    public function getSlug(): string
    {
        return 'frappe_gameplan_project_digest';
    }

    public function getName(): string
    {
        return 'Frappe Gameplan Project Digest';
    }

    public function getDescription(): string
    {
        return 'Summarise a Gameplan project, or list projects. With `project` (the GP Project '
            . 'name, an autoincrement id) it returns the project header, task totals, counts by '
            . 'status, unassigned tasks, the exact overdue count, and the most recent discussions '
            . 'with their reply counts. Without `project` it lists projects, optionally filtered '
            . 'by a `query` matched against the title, which is how to resolve a title to a name. '
            . 'Scans are bounded, so `truncated` means more rows exist; totals still come from '
            . 'exact counts. Read-only; runs as the configured Frappe user.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'project'    => array(
                    'type'        => 'string',
                    'description' => 'The GP Project name (an autoincrement id, e.g. "7").',
                    'maxLength'   => 140,
                ),
                'query'      => array(
                    'type'        => 'string',
                    'description' => 'When listing, match this text in the project title.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'limit'      => array(
                    'type'        => 'integer',
                    'description' => 'Maximum projects (or discussions) to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 20,
                ),
                'task_limit' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum task rows in the detail view. Default 100.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_TASKS,
                    'default'     => 100,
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
        $query   = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The project query is too long.',
                array( 'query' => array( 'Use at most 120 characters.' ) )
            );
        }

        if ('' !== $project) {
            return $this->detail($project, $arguments);
        }

        return $this->listing($query, $arguments);
    }

    /**
     * List projects, optionally filtered by a title match.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function listing(string $query, array $arguments): mixed
    {
        $limit = $this->limitArg($arguments, 20, self::MAX_LIMIT);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array();

        if ('' !== $query) {
            $filters['title'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
        }

        try {
            $result = $this->client->listDocuments(
                'GP Project',
                self::PROJECT_FIELDS,
                $filters,
                'modified desc',
                $scan
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows      = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $truncated = count($rows) >= $scan || ! empty($result['has_next_page']);

        $items = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (is_array($row)) {
                $items[] = $this->redact($row);
            }
        }

        $payload = array(
            'doctype'   => 'GP Project',
            'site'      => $this->site(),
            'query'     => '' === $query ? null : $query,
            'projects'  => $items,
            'count'     => count($items),
            'truncated' => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Listed %d Gameplan project%s%s%s.',
            count($items),
            1 === count($items) ? '' : 's',
            '' === $query ? '' : ' for "' . $query . '"',
            $truncated ? ' (truncated)' : ''
        );

        return $this->success($sentence, $payload);
    }

    /**
     * One project with its task and discussion summary.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function detail(string $project, array $arguments): mixed
    {
        $taskLimit       = $this->intArg($arguments, 'task_limit', 100, 1, self::MAX_TASKS);
        $discussionLimit = $this->limitArg($arguments, 20, self::MAX_DISCUSSIONS);
        $taskScan        = min($taskLimit + 1, self::MAX_TASKS + 1);
        $discussionScan  = min($discussionLimit + 1, self::MAX_DISCUSSIONS + 1);
        $today           = gmdate('Y-m-d');

        $taskFilters    = array( 'project' => $project );
        $nullDueFilters = $taskFilters;
        $nullDueFilters['due_date']     = array( 'is', 'not set' );
        $overdueFilters = $taskFilters;
        $overdueFilters['due_date']      = array( '<', $today );
        $overdueFilters['is_completed']  = 0;

        try {
            $document = $this->client->getDocument('GP Project', $project, self::PROJECT_FIELDS);

            $tasks = $this->client->listDocuments(
                'GP Task',
                self::TASK_FIELDS,
                $taskFilters,
                'due_date asc',
                $taskScan
            );

            $taskTotal    = $this->client->countDocuments('GP Task', $taskFilters);
            $overdueCount = $this->client->countDocuments('GP Task', $overdueFilters);
            $nullDueCount = $this->client->countDocuments('GP Task', $nullDueFilters);
            $overdueTotal = max(0, $overdueCount - $nullDueCount);

            $discussions = $this->client->listDocuments(
                'GP Discussion',
                self::DISCUSSION_FIELDS,
                array( 'project' => $project ),
                'last_post_at desc',
                $discussionScan
            );

            $discussionTotal = $this->client->countDocuments(
                'GP Discussion',
                array( 'project' => $project )
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $taskRows = is_array($tasks['documents'] ?? null) ? $tasks['documents'] : array();
        $byStatus = array();
        $unassigned = 0;
        $overdueInWindow = 0;
        $taskItems = array();

        foreach ($taskRows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $status = $this->scalarString($row['status'] ?? null);

            if ('' !== $status) {
                $byStatus[ $status ] = ( $byStatus[ $status ] ?? 0 ) + 1;
            }

            if ('' === $this->scalarString($row['assigned_to'] ?? null)) {
                ++$unassigned;
            }

            $due = $this->scalarString($row['due_date'] ?? null);

            if ('' !== $due && $due < $today && empty($row['is_completed'])) {
                ++$overdueInWindow;
            }

            if (count($taskItems) < $taskLimit) {
                $taskItems[] = $this->redact($row);
            }
        }

        $discussionRows  = is_array($discussions['documents'] ?? null) ? $discussions['documents'] : array();
        $discussionItems = array();
        $openInWindow    = 0;

        foreach ($discussionRows as $row) {
            if (! is_array($row)) {
                continue;
            }

            if (empty($row['closed_at'])) {
                ++$openInWindow;
            }

            if (count($discussionItems) < $discussionLimit) {
                $discussionItems[] = $this->redact($row);
            }
        }

        ksort($byStatus);

        $payload = array(
            'doctype'     => 'GP Project',
            'site'        => $this->site(),
            'project'     => $this->redact($document),
            'tasks'       => array(
                'total'          => $taskTotal,
                'overdue'        => $overdueTotal,
                'overdue_in_window' => $overdueInWindow,
                'unassigned'     => $unassigned,
                'by_status'      => $byStatus,
                'truncated'      => count($taskRows) >= $taskScan || ! empty($tasks['has_next_page']),
                'items'          => $taskItems,
            ),
            'discussions' => array(
                'total'          => $discussionTotal,
                'open_in_window' => $openInWindow,
                'truncated'      => count($discussionRows) >= $discussionScan
                    || ! empty($discussions['has_next_page']),
                'items'          => $discussionItems,
            ),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $title = $this->scalarString($document['title'] ?? null);

        $sentence = sprintf(
            'Project %s has %d task%s (%d overdue) and %d discussion%s.',
            '' === $title ? $project : '"' . $title . '"',
            $taskTotal,
            1 === $taskTotal ? '' : 's',
            $overdueTotal,
            $discussionTotal,
            1 === $discussionTotal ? '' : 's'
        );

        return $this->success($sentence, $payload);
    }

    /**
     * A scalar document field as a string.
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
