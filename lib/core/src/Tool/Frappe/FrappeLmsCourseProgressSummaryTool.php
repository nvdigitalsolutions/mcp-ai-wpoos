<?php

/**
 * Summarise a Frappe LMS course's enrolment and progress.
 *
 * `LMS Enrollment` is one row per member and course, with a float `progress`
 * percentage, an optional source batch and an optional certificate. The
 * summary splits the cohort into completed (progress at or above 100), not
 * started (progress at or below 0) and in progress, and asks Frappe for each
 * count so the figures are exact rather than sampled.
 *
 * The bounded member window is ordered by progress descending, so the most
 * advanced learners survive truncation. Member addresses are never returned —
 * only the display name, progress, lesson, role and certificate flag.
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

final class FrappeLmsCourseProgressSummaryTool extends FrappeTool
{
    private const MAX_LIMIT     = 100;
    private const DEFAULT_LIMIT = 20;
    private const MAX_BATCH     = 140;

    /**
     * The LMS Course projection.
     *
     * @var list<string>
     */
    private const COURSE_FIELDS = array(
        'name',
        'title',
        'published',
        'status',
        'enrollments',
        'lessons',
        'paid_course',
        'enable_certification',
        'category',
        'evaluator',
        'modified',
    );

    /**
     * The enrolment projection (names only, never the member address).
     *
     * @var list<string>
     */
    private const MEMBER_FIELDS = array(
        'member_name',
        'progress',
        'current_lesson',
        'role',
        'enrollment_from_batch',
        'certificate',
    );

    public function getSlug(): string
    {
        return 'frappe_lms_course_progress_summary';
    }

    public function getName(): string
    {
        return 'Frappe LMS Course Progress Summary';
    }

    public function getDescription(): string
    {
        return 'Summarise enrolment and progress for one Frappe LMS course. Returns the course '
            . 'metadata, the exact enrolment total, exact counts of completed (progress >= 100), '
            . 'not started (progress <= 0) and in-progress learners, the completion rate and the '
            . 'average progress, plus a bounded member window ordered by progress descending. '
            . 'Members carry their display name, progress, current lesson, role, source batch and '
            . 'certificate flag; member addresses are never returned. `batch` narrows every count '
            . 'and the member window to one batch. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'course' => array(
                    'type'        => 'string',
                    'description' => 'The LMS Course name (the course record id).',
                    'maxLength'   => 140,
                ),
                'batch'  => array(
                    'type'        => 'string',
                    'description' => 'Restrict to enrolments from one LMS Batch name.',
                    'maxLength'   => self::MAX_BATCH,
                ),
                'limit'  => array(
                    'type'        => 'integer',
                    'description' => 'Maximum members to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => self::DEFAULT_LIMIT,
                ),
                'start'  => array(
                    'type'        => 'integer',
                    'description' => 'Zero-based member offset, for paging. Default 0.',
                    'minimum'     => 0,
                    'maximum'     => 10000,
                    'default'     => 0,
                ),
            ),
            'required'             => array( 'course' ),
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

        $course = $this->documentName($arguments['course'] ?? null);

        if ('' === $course) {
            return $this->errors->validationFailed(
                'An LMS course name is required.',
                array( 'course' => array( 'Pass the LMS Course name from frappe_list_documents.' ) )
            );
        }

        $batch = isset($arguments['batch']) && is_scalar($arguments['batch'])
            ? trim((string) $arguments['batch'])
            : '';

        if (strlen($batch) > self::MAX_BATCH) {
            return $this->errors->validationFailed(
                'The batch filter is too long.',
                array( 'batch' => array( 'Use at most 140 characters.' ) )
            );
        }

        $limit = $this->limitArg($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT);
        $start = $this->startArg($arguments);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        try {
            $document = $this->client->getDocument('LMS Course', $course, self::COURSE_FIELDS);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('LMS course %s was not found.', $course),
                array( 'course' => $course )
            );
        }

        $filters = array( 'course' => $course );

        if ('' !== $batch) {
            $filters['enrollment_from_batch'] = $batch;
        }

        try {
            $total      = $this->client->countDocuments('LMS Enrollment', $filters);
            $completed  = $this->client->countDocuments(
                'LMS Enrollment',
                $filters + array( 'progress' => array( '>=', 100 ) )
            );
            $notStarted = $this->client->countDocuments(
                'LMS Enrollment',
                $filters + array( 'progress' => array( '<=', 0 ) )
            );

            $members = $this->client->listDocuments(
                'LMS Enrollment',
                self::MEMBER_FIELDS,
                $filters,
                'progress desc',
                $scan,
                $start
            );

            $average = $this->client->aggregate('LMS Enrollment', 'avg', 'progress', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $inProgress = max(0, $total - $completed - $notStarted);

        $rows  = is_array($members['documents'] ?? null) ? $members['documents'] : array();
        $people = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = $this->scalarString($row['member_name'] ?? null);

            $people[] = array(
                'member_name'     => '' === $name ? 'Unknown member' : $name,
                'progress'        => is_numeric($row['progress'] ?? null)
                    ? (float) $row['progress']
                    : 0.0,
                'current_lesson'  => $this->scalarString($row['current_lesson'] ?? null) ?: null,
                'role'            => $this->scalarString($row['role'] ?? null) ?: null,
                'from_batch'      => $this->scalarString($row['enrollment_from_batch'] ?? null) ?: null,
                'has_certificate' => '' !== $this->scalarString($row['certificate'] ?? null),
            );
        }

        $payload = array(
            'doctype'         => 'LMS Enrollment',
            'site'            => $this->site(),
            'course'          => array(
                'name'                => $this->scalarString($document['name'] ?? $course) ?: $course,
                'title'               => $this->scalarString($document['title'] ?? null) ?: null,
                'published'           => ! empty($document['published']),
                'status'              => $this->scalarString($document['status'] ?? null) ?: null,
                'lessons'             => is_numeric($document['lessons'] ?? null)
                    ? (int) $document['lessons']
                    : null,
                'enrolments_counter'  => is_numeric($document['enrollments'] ?? null)
                    ? (int) $document['enrollments']
                    : null,
                'paid_course'         => ! empty($document['paid_course']),
                'enable_certification' => ! empty($document['enable_certification']),
                'category'            => $this->scalarString($document['category'] ?? null) ?: null,
                'evaluator'           => $this->scalarString($document['evaluator'] ?? null) ?: null,
                'modified'            => $this->scalarString($document['modified'] ?? null) ?: null,
            ),
            'batch'           => '' === $batch ? null : $batch,
            'total'           => $total,
            'completed'       => $completed,
            'in_progress'     => $inProgress,
            'not_started'     => $notStarted,
            'completion_rate' => $total > 0 ? round($completed / $total, 4) : 0.0,
            'average_progress' => is_numeric($average) ? round((float) $average, 2) : null,
            'members'         => $people,
            'count'           => count($people),
            'start'           => $start,
            'truncated'       => $total > $start + count($people),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $title = $this->scalarString($document['title'] ?? null);

        $sentence = sprintf(
            'Course %s has %d enrolment%s: %d completed, %d in progress, %d not started'
            . ' (completion rate %s, average progress %s); returning %d member%s.',
            '' === $title ? $course : '"' . $title . '"',
            $total,
            1 === $total ? '' : 's',
            $completed,
            $inProgress,
            $notStarted,
            number_format(100 * ( $total > 0 ? $completed / $total : 0.0 ), 1) . '%',
            null === $payload['average_progress'] ? 'unknown' : $payload['average_progress'] . '%',
            count($people),
            1 === count($people) ? '' : 's'
        );

        return $this->success($sentence, $payload);
    }

    /**
     * A scalar field as a trimmed string.
     */
    private function scalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
