<?php

/**
 * Create a Frappe ToDo draft.
 *
 * `ToDo` ships with Frappe itself, so this is the task primitive that works on
 * every site, with or without the Projects app. The document is always
 * `docstatus` 0; assigning it is done by setting `allocated_to`.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

class FrappeCreateTodoTool extends FrappeCreateTool
{
    private const DOCTYPE = 'ToDo';

    private const STATUSES = array( 'Open', 'Closed', 'Cancelled' );

    private const PRIORITIES = array( 'High', 'Medium', 'Low' );

    public function getSlug(): string
    {
        return 'frappe_create_todo';
    }

    public function getName(): string
    {
        return 'Frappe Create ToDo';
    }

    public function getDescription(): string
    {
        return 'Create a ToDo draft on the connected Frappe site (docstatus 0, never submitted). '
            . '`description` is required. Optionally set `status`, `priority`, a due `date`, '
            . '`allocated_to` (a Frappe user), and a `reference_type`/`reference_name` pair to '
            . 'link the ToDo to a document. Set `dry_run` to preview the exact payload without '
            . 'writing. Requires the manage_options capability and a Frappe user with create '
            . 'permission on ToDo.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'description'    => array(
                    'type'        => 'string',
                    'description' => 'What needs to be done. Newlines and tabs are allowed.',
                    'minLength'   => 1,
                    'maxLength'   => 20000,
                ),
                'status'         => array(
                    'type'        => 'string',
                    'description' => 'ToDo status. Default Open.',
                    'enum'        => self::STATUSES,
                ),
                'priority'       => array(
                    'type'        => 'string',
                    'description' => 'ToDo priority. Default Medium.',
                    'enum'        => self::PRIORITIES,
                ),
                'date'           => array(
                    'type'        => 'string',
                    'description' => 'Due date in YYYY-MM-DD format.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'allocated_to'   => array(
                    'type'        => 'string',
                    'description' => 'Frappe user the ToDo is assigned to (an email address or login).',
                    'maxLength'   => 140,
                ),
                'reference_type' => array(
                    'type'        => 'string',
                    'description' => 'DocType of the document the ToDo refers to. Requires reference_name.',
                    'maxLength'   => 100,
                ),
                'reference_name' => array(
                    'type'        => 'string',
                    'description' => 'Name of the document the ToDo refers to. Requires reference_type.',
                    'maxLength'   => 140,
                ),
                'dry_run'        => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the ToDo.',
                ),
            ),
            'required'             => array( 'description' ),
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

        $description = $this->textArg($arguments, 'description', 20000);

        if (! is_string($description)) {
            return $this->errors->validationFailed(
                'A ToDo description is required.',
                array(
                    'description' => array(
                        'Use 1 to 20,000 characters without control bytes other than newlines and tabs.',
                    ),
                )
            );
        }

        $status = $this->selectArg($arguments, 'status', self::STATUSES);

        if (false === $status) {
            return $this->errors->validationFailed(
                'The ToDo status is invalid.',
                array( 'status' => array( 'Use Open, Closed or Cancelled.' ) )
            );
        }

        $priority = $this->selectArg($arguments, 'priority', self::PRIORITIES);

        if (false === $priority) {
            return $this->errors->validationFailed(
                'The ToDo priority is invalid.',
                array( 'priority' => array( 'Use High, Medium or Low.' ) )
            );
        }

        $date = $this->dateArg($arguments, 'date');

        if (false === $date) {
            return $this->errors->validationFailed(
                'The due date is invalid.',
                array( 'date' => array( 'Use a real date in YYYY-MM-DD format.' ) )
            );
        }

        $allocatedTo = $this->userArg($arguments, 'allocated_to');

        if (false === $allocatedTo) {
            return $this->errors->validationFailed(
                'The allocated user is invalid.',
                array( 'allocated_to' => array( 'Use a Frappe user email address or login.' ) )
            );
        }

        $hasType = array_key_exists('reference_type', $arguments);
        $hasName = array_key_exists('reference_name', $arguments);

        if ($hasType !== $hasName) {
            return $this->errors->validationFailed(
                'A document reference needs both reference_type and reference_name.',
                array( 'reference_type' => array( 'Provide both keys, or neither.' ) )
            );
        }

        $referenceType = null;
        $referenceName = null;

        if ($hasType) {
            $referenceType = $this->documentName($arguments['reference_type'] ?? null);
            $referenceName = $this->documentName($arguments['reference_name'] ?? null);

            if (
                '' === $referenceType
                || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,99}$/', $referenceType)
                || '' === $referenceName
            ) {
                return $this->errors->validationFailed(
                    'The document reference is invalid.',
                    array(
                        'reference_type' => array( 'Use a plain DocType name.' ),
                        'reference_name' => array( 'Use a document name without control characters.' ),
                    )
                );
            }
        }

        $values = array(
            'description' => $description,
            'status'      => $status ?? 'Open',
            'priority'    => $priority ?? 'Medium',
        );

        if (is_string($date)) {
            $values['date'] = $date;
        }

        if (is_string($allocatedTo)) {
            $values['allocated_to'] = $allocatedTo;
        }

        if (is_string($referenceType) && is_string($referenceName)) {
            $values['reference_type'] = $referenceType;
            $values['reference_name'] = $referenceName;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
