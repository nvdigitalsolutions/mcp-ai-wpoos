<?php

/**
 * Create an open Frappe Helpdesk ticket.
 *
 * Requires the Helpdesk app. The DocType is `HD Ticket`; `subject` and `status`
 * are required on the site, and this tool always sets `status` to Open — a new
 * ticket is open by definition, and a model must not be able to file a ticket
 * that is already Resolved or Closed. Priority, type, requester and team are
 * optional and validated against the vocabulary the site actually uses.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

class FrappeCreateHelpdeskTicketTool extends FrappeCreateTool
{
    private const DOCTYPE = 'HD Ticket';

    private const PRIORITIES = array( 'Urgent', 'High', 'Medium', 'Low' );

    private const TYPES = array( 'Unspecified', 'Question', 'Bug', 'Incident' );

    public function getSlug(): string
    {
        return 'frappe_create_helpdesk_ticket';
    }

    public function getName(): string
    {
        return 'Frappe Create Helpdesk Ticket';
    }

    public function getDescription(): string
    {
        return 'Create an open ticket in Frappe Helpdesk. `subject` is required. Optionally set '
            . '`description`, `priority` (Urgent, High, Medium, Low; default Medium), `ticket_type` '
            . '(Unspecified, Question, Bug, Incident), `raised_by` (the requester email) and '
            . '`agent_group` (a team name). The ticket is always created with status Open; update '
            . 'the status in Helpdesk. Set `dry_run` to preview the exact payload. Requires the '
            . 'Helpdesk app and a Frappe user with create permission on HD Ticket.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'subject'      => array(
                    'type'        => 'string',
                    'description' => 'The ticket subject.',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'description'  => array(
                    'type'        => 'string',
                    'description' => 'The ticket body. Newlines and tabs are allowed.',
                    'maxLength'   => 20000,
                ),
                'priority'     => array(
                    'type'        => 'string',
                    'description' => 'Ticket priority. Default Medium.',
                    'enum'        => self::PRIORITIES,
                ),
                'ticket_type'  => array(
                    'type'        => 'string',
                    'description' => 'Ticket type.',
                    'enum'        => self::TYPES,
                ),
                'raised_by'    => array(
                    'type'        => 'string',
                    'description' => 'Requester email address. Defaults to the Frappe user that creates the ticket.',
                    'maxLength'   => 140,
                ),
                'agent_group'  => array(
                    'type'        => 'string',
                    'description' => 'Helpdesk team the ticket is assigned to, e.g. "Product Experts".',
                    'maxLength'   => 140,
                ),
                'dry_run'      => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the ticket.',
                ),
            ),
            'required'             => array( 'subject' ),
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

        $subject = $this->textArg($arguments, 'subject', 140);

        if (! is_string($subject)) {
            return $this->errors->validationFailed(
                'A ticket subject is required.',
                array( 'subject' => array( 'Use 1 to 140 characters without control bytes.' ) )
            );
        }

        $description = $this->textArg($arguments, 'description', 20000);

        if (false === $description) {
            return $this->errors->validationFailed(
                'The ticket description is invalid.',
                array(
                    'description' => array(
                        'Use at most 20,000 characters without control bytes other than newlines and tabs.',
                    ),
                )
            );
        }

        $priority = $this->selectArg($arguments, 'priority', self::PRIORITIES);

        if (false === $priority) {
            return $this->errors->validationFailed(
                'The ticket priority is invalid.',
                array( 'priority' => array( 'Use Urgent, High, Medium or Low.' ) )
            );
        }

        $ticketType = $this->selectArg($arguments, 'ticket_type', self::TYPES);

        if (false === $ticketType) {
            return $this->errors->validationFailed(
                'The ticket type is invalid.',
                array( 'ticket_type' => array( 'Use Unspecified, Question, Bug or Incident.' ) )
            );
        }

        $raisedBy = $this->userArg($arguments, 'raised_by');

        if (false === $raisedBy) {
            return $this->errors->validationFailed(
                'The requester email is invalid.',
                array( 'raised_by' => array( 'Use an email address or a Frappe login.' ) )
            );
        }

        $agentGroup = $this->textArg($arguments, 'agent_group', 140);

        if (false === $agentGroup) {
            return $this->errors->validationFailed(
                'The team name is invalid.',
                array( 'agent_group' => array( 'Use a team name without control bytes.' ) )
            );
        }

        $values = array(
            'subject'  => $subject,
            'status'   => 'Open',
            'priority' => $priority ?? 'Medium',
        );

        if (is_string($description)) {
            $values['description'] = $description;
        }

        if (is_string($ticketType)) {
            $values['ticket_type'] = $ticketType;
        }

        if (is_string($raisedBy)) {
            $values['raised_by'] = $raisedBy;
        }

        if (is_string($agentGroup)) {
            $values['agent_group'] = $agentGroup;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
