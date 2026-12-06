<?php

/**
 * Create a Gameplan task.
 *
 * GP Task is Gameplan's task primitive: it links to one GP Project and can be
 * assigned to a user. The write is a plain insert, so `dry_run` exists to
 * preview the exact payload before the team sees a new task.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeGameplanCreateTaskTool extends FrappeCreateTool
{
    private const DOCTYPE = 'GP Task';

    private const STATUSES = array( 'Backlog', 'Todo', 'In Progress', 'Done', 'Canceled' );

    private const PRIORITIES = array( 'Urgent', 'High', 'Medium', 'Low' );

    public function getSlug(): string
    {
        return 'frappe_gameplan_create_task';
    }

    public function getName(): string
    {
        return 'Frappe Gameplan Create Task';
    }

    public function getDescription(): string
    {
        return 'Create a task in a Gameplan project (GP Task). `title` and `project` are '
            . 'required; `project` is the GP Project name, so resolve a title with '
            . 'frappe_gameplan_project_digest first. Optionally set `description` (rich text), '
            . '`status`, `priority`, `start_date`, `due_date` and `assigned_to`. Set `dry_run` '
            . 'to preview the exact payload without writing. Requires the manage_options '
            . 'capability and a Frappe user with create permission on GP Task.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'title'       => array(
                    'type'        => 'string',
                    'description' => 'The task title.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'project'     => array(
                    'type'        => 'string',
                    'description' => 'The GP Project name (an autoincrement id).',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'description' => array(
                    'type'        => 'string',
                    'description' => 'Rich-text task description. Newlines and tabs are allowed.',
                    'maxLength'   => 20000,
                ),
                'status'      => array(
                    'type'        => 'string',
                    'description' => 'Task status. Default Todo.',
                    'enum'        => self::STATUSES,
                ),
                'priority'    => array(
                    'type'        => 'string',
                    'description' => 'Task priority. Default Medium.',
                    'enum'        => self::PRIORITIES,
                ),
                'start_date'  => array(
                    'type'        => 'string',
                    'description' => 'Start date in YYYY-MM-DD format.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'due_date'    => array(
                    'type'        => 'string',
                    'description' => 'Due date in YYYY-MM-DD format.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'assigned_to' => array(
                    'type'        => 'string',
                    'description' => 'Frappe user the task is assigned to.',
                    'maxLength'   => 140,
                ),
                'dry_run'     => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the task.',
                ),
            ),
            'required'             => array( 'title', 'project' ),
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

        $title = $this->textArg($arguments, 'title', 140);

        if (! is_string($title)) {
            return $this->errors->validationFailed(
                'A task title is required.',
                array( 'title' => array( 'Use 1 to 140 characters without control bytes.' ) )
            );
        }

        $project = $this->documentName($arguments['project'] ?? null);

        if ('' === $project) {
            return $this->errors->validationFailed(
                'A Gameplan project is required.',
                array( 'project' => array( 'Use the GP Project name from the project digest.' ) )
            );
        }

        $description = $this->textArg($arguments, 'description', 20000);

        if (false === $description) {
            return $this->errors->validationFailed(
                'The task description is invalid.',
                array( 'description' => array( 'Use at most 20,000 characters without control bytes.' ) )
            );
        }

        $status = $this->selectArg($arguments, 'status', self::STATUSES);

        if (false === $status) {
            return $this->errors->validationFailed(
                'The task status is invalid.',
                array( 'status' => array( 'Use Backlog, Todo, In Progress, Done or Canceled.' ) )
            );
        }

        $priority = $this->selectArg($arguments, 'priority', self::PRIORITIES);

        if (false === $priority) {
            return $this->errors->validationFailed(
                'The task priority is invalid.',
                array( 'priority' => array( 'Use Urgent, High, Medium or Low.' ) )
            );
        }

        $startDate = $this->dateArg($arguments, 'start_date');

        if (false === $startDate) {
            return $this->errors->validationFailed(
                'The start date is invalid.',
                array( 'start_date' => array( 'Use a real date in YYYY-MM-DD format.' ) )
            );
        }

        $dueDate = $this->dateArg($arguments, 'due_date');

        if (false === $dueDate) {
            return $this->errors->validationFailed(
                'The due date is invalid.',
                array( 'due_date' => array( 'Use a real date in YYYY-MM-DD format.' ) )
            );
        }

        if (is_string($startDate) && is_string($dueDate) && $startDate > $dueDate) {
            return $this->errors->validationFailed(
                'The start date is after the due date.',
                array( 'start_date' => array( 'Move the start date on or before the due date.' ) )
            );
        }

        $assignedTo = $this->userArg($arguments, 'assigned_to');

        if (false === $assignedTo) {
            return $this->errors->validationFailed(
                'The assigned user is invalid.',
                array( 'assigned_to' => array( 'Use a Frappe user email address or login.' ) )
            );
        }

        $values = array(
            'title'    => $title,
            'project'  => $project,
            'status'   => $status ?? 'Todo',
            'priority' => $priority ?? 'Medium',
        );

        if (is_string($description)) {
            $values['description'] = $description;
        }

        if (is_string($startDate)) {
            $values['start_date'] = $startDate;
        }

        if (is_string($dueDate)) {
            $values['due_date'] = $dueDate;
        }

        if (is_string($assignedTo)) {
            $values['assigned_to'] = $assignedTo;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
