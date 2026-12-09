<?php

/**
 * Create a Frappe HR leave application draft.
 *
 * Requires Frappe HR (HRMS). The DocType is `Leave Application`; `employee`,
 * `leave_type`, `from_date` and `to_date` are required, and the document is
 * always created with `docstatus` 0 and status Open — a draft, not an approved
 * leave. The employee's company is derived by HRMS, so the tool does not ask
 * for it. Leave balance is HRMS's check: a paid leave type without an
 * allocation returns a validation error, while Leave Without Pay needs none.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

class FrappeCreateLeaveApplicationTool extends FrappeCreateTool
{
    private const DOCTYPE = 'Leave Application';

    private const NAMING_SERIES = 'HR-LAP-.YYYY.-';

    public function getSlug(): string
    {
        return 'frappe_create_leave_application';
    }

    public function getName(): string
    {
        return 'Frappe Create Leave Application';
    }

    public function getDescription(): string
    {
        return 'Create a draft leave application in Frappe HR. `employee` (an Employee id), '
            . '`leave_type` (e.g. "Casual Leave" or "Leave Without Pay"), `from_date` and '
            . '`to_date` (YYYY-MM-DD) are required. Optionally set `description`, `half_day` and '
            . '`half_day_date`. The application is created as an Open draft (docstatus 0); '
            . 'approval happens in Frappe HR. Set `dry_run` to preview the payload. Requires the '
            . 'Frappe HR app and a Frappe user with create permission on Leave Application.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'employee'      => array(
                    'type'        => 'string',
                    'description' => 'The Employee id, e.g. "HR-EMP-00001".',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'leave_type'    => array(
                    'type'        => 'string',
                    'description' => 'An existing Leave Type, e.g. "Casual Leave".',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'from_date'     => array(
                    'type'        => 'string',
                    'description' => 'First day of leave, YYYY-MM-DD.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'to_date'       => array(
                    'type'        => 'string',
                    'description' => 'Last day of leave, YYYY-MM-DD.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'description'   => array(
                    'type'        => 'string',
                    'description' => 'Reason for the leave.',
                    'maxLength'   => 2000,
                ),
                'half_day'      => array(
                    'type'        => 'boolean',
                    'description' => 'Whether the leave is a half day. Requires half_day_date.',
                ),
                'half_day_date' => array(
                    'type'        => 'string',
                    'description' => 'The half-day date, YYYY-MM-DD, inside the leave range.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'dry_run'       => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the application.',
                ),
            ),
            'required'             => array( 'employee', 'leave_type', 'from_date', 'to_date' ),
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

        $employee = $this->documentName($arguments['employee'] ?? null);
        $leaveType = $this->documentName($arguments['leave_type'] ?? null);

        if ('' === $employee || '' === $leaveType) {
            return $this->errors->validationFailed(
                'An employee and a leave type are required.',
                array(
                    'employee'   => array( 'Use the Employee id.' ),
                    'leave_type' => array( 'Use an existing Leave Type name.' ),
                )
            );
        }

        $fromDate = $this->dateArg($arguments, 'from_date');
        $toDate   = $this->dateArg($arguments, 'to_date');

        if (! is_string($fromDate) || ! is_string($toDate)) {
            return $this->errors->validationFailed(
                'Valid leave dates are required.',
                array(
                    'from_date' => array( 'Use a real date in YYYY-MM-DD format.' ),
                    'to_date'   => array( 'Use a real date in YYYY-MM-DD format.' ),
                )
            );
        }

        if ($fromDate > $toDate) {
            return $this->errors->validationFailed(
                'The leave range is inverted.',
                array( 'to_date' => array( 'The end date cannot precede the start date.' ) )
            );
        }

        $description = $this->textArg($arguments, 'description', 2000);

        if (false === $description) {
            return $this->errors->validationFailed(
                'The leave description is invalid.',
                array(
                    'description' => array(
                        'Use at most 2,000 characters without control bytes other than newlines and tabs.',
                    ),
                )
            );
        }

        $halfDay     = $this->boolArg($arguments, 'half_day');
        $halfDayDate = $this->dateArg($arguments, 'half_day_date');

        if (false === $halfDayDate) {
            return $this->errors->validationFailed(
                'The half-day date is invalid.',
                array( 'half_day_date' => array( 'Use a real date in YYYY-MM-DD format.' ) )
            );
        }

        if ($halfDay && ! is_string($halfDayDate)) {
            return $this->errors->validationFailed(
                'A half day needs a date.',
                array( 'half_day_date' => array( 'Set half_day_date when half_day is true.' ) )
            );
        }

        if (! $halfDay && is_string($halfDayDate)) {
            return $this->errors->validationFailed(
                'A half-day date needs half_day.',
                array( 'half_day' => array( 'Set half_day to true, or omit half_day_date.' ) )
            );
        }

        if (is_string($halfDayDate) && ($halfDayDate < $fromDate || $halfDayDate > $toDate)) {
            return $this->errors->validationFailed(
                'The half-day date is outside the leave range.',
                array( 'half_day_date' => array( 'Use a date between from_date and to_date.' ) )
            );
        }

        $values = array(
            'naming_series' => self::NAMING_SERIES,
            'employee'      => $employee,
            'leave_type'    => $leaveType,
            'from_date'     => $fromDate,
            'to_date'       => $toDate,
            'half_day'      => $halfDay ? 1 : 0,
            'status'        => 'Open',
        );

        if (is_string($description)) {
            $values['description'] = $description;
        }

        if (is_string($halfDayDate)) {
            $values['half_day_date'] = $halfDayDate;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
