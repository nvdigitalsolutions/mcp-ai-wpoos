<?php

/**
 * Summarise the Frappe Education admissions pipeline.
 *
 * `Student Applicant` carries the pipeline state in `application_status`
 * (Applied, Approved, Rejected, Admitted). The summary counts each state with
 * `frappe.client.get_count`, so a bounded recent-applicant list cannot
 * understate the pipeline, then lists the newest applications for context.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeEducationAdmissionsSummaryTool extends FrappeTool
{
    private const MAX_LIMIT = 100;

    /**
     * The pipeline states, in the order the app defines them.
     *
     * @var list<string>
     */
    private const STATUSES = array( 'Applied', 'Approved', 'Rejected', 'Admitted' );

    /**
     * The Student Applicant projection.
     *
     * @var list<string>
     */
    private const FIELDS = array(
        'name',
        'first_name',
        'last_name',
        'program',
        'academic_year',
        'application_status',
        'application_date',
        'student_email_id',
    );

    public function getSlug(): string
    {
        return 'frappe_education_admissions_summary';
    }

    public function getName(): string
    {
        return 'Frappe Education Admissions Summary';
    }

    public function getDescription(): string
    {
        return 'Summarise the Frappe Education admissions pipeline. Counts Student Applicants '
            . 'by application status (Applied, Approved, Rejected, Admitted) with exact totals, '
            . 'then lists the most recent applications. Optionally restrict to one `program` '
            . 'and/or `academic_year`. Bounded list, so `truncated` means more applicants exist; '
            . 'the status counts stay exact. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'program'       => array(
                    'type'        => 'string',
                    'description' => 'The Program name to restrict to.',
                    'maxLength'   => 140,
                ),
                'academic_year' => array(
                    'type'        => 'string',
                    'description' => 'The Academic Year name to restrict to.',
                    'maxLength'   => 140,
                ),
                'limit'         => array(
                    'type'        => 'integer',
                    'description' => 'Maximum recent applicants to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 20,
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

        $program = $this->documentName($arguments['program'] ?? null);

        if (array_key_exists('program', $arguments) && '' === $program) {
            return $this->errors->validationFailed(
                'The program name is invalid.',
                array( 'program' => array( 'Use a Program name without control characters.' ) )
            );
        }

        $year = $this->documentName($arguments['academic_year'] ?? null);

        if (array_key_exists('academic_year', $arguments) && '' === $year) {
            return $this->errors->validationFailed(
                'The academic year is invalid.',
                array( 'academic_year' => array( 'Use an Academic Year name.' ) )
            );
        }

        $limit = $this->limitArg($arguments, 20, self::MAX_LIMIT);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array();

        if ('' !== $program) {
            $filters['program'] = $program;
        }

        if ('' !== $year) {
            $filters['academic_year'] = $year;
        }

        try {
            $total = $this->client->countDocuments('Student Applicant', $filters);

            $byStatus = array();

            foreach (self::STATUSES as $status) {
                $statusFilters = $filters;
                $statusFilters['application_status'] = $status;
                $byStatus[ $status ] = $this->client->countDocuments('Student Applicant', $statusFilters);
            }

            $result = $this->client->listDocuments(
                'Student Applicant',
                self::FIELDS,
                $filters,
                'application_date desc',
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
            'doctype'       => 'Student Applicant',
            'site'          => $this->site(),
            'program'       => '' === $program ? null : $program,
            'academic_year' => '' === $year ? null : $year,
            'total'         => $total,
            'by_status'     => $byStatus,
            'applicants'    => $items,
            'count'         => count($items),
            'truncated'     => $truncated,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            '%d applicant%s: %d applied, %d approved, %d rejected, %d admitted%s.',
            $total,
            1 === $total ? '' : 's',
            $byStatus['Applied'],
            $byStatus['Approved'],
            $byStatus['Rejected'],
            $byStatus['Admitted'],
            $truncated ? ' (list truncated)' : ''
        );

        return $this->success($sentence, $payload);
    }
}
