<?php

/**
 * Manage Mailjet contacts and contact lists.
 *
 * Port of `WP_MCP_AI_Pro_Tool_Manage_Mailjet_Contacts` (Proposal 164 §164.188).
 *
 * Three reference behaviours are preserved deliberately:
 *
 * - `remove_contact` resolves the contact by email first, because the delete
 *   route takes Mailjet's numeric id. A miss is `mailjet_contact_not_found`,
 *   not a silent success.
 * - `add_contact` enrols the contact in `list_id` after creating it; a refused
 *   enrolment fails the call rather than returning a contact the caller did not
 *   fully ask for.
 * - A named `connection_id` is a named refusal (`mailjet_connections_unsupported`,
 *   501) for the same reason as the send tool: there is no connection store, and
 *   writing to an account the caller did not name is worse than refusing.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\MailjetContactsClientInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class ManageMailjetContactsTool extends EmailMarketingContactsTool
{
    /**
     * Mailjet caps a contact page at 1000.
     */
    private const MAX_LIMIT = 1000;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly MailjetContactsClientInterface $mailjet,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'manage_mailjet_contacts';
    }

    public function getName(): string
    {
        return 'Manage Mailjet Contacts';
    }

    public function getDescription(): string
    {
        return 'Manages contacts and contact lists in Mailjet: list contacts, add a contact (optionally to a list), remove a contact by email, and list contact lists.';
    }

    protected function supportedActions(): array
    {
        return array(
            'list_contacts',
            'add_contact',
            'remove_contact',
            'list_contactlists',
        );
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'action'        => array(
                    'type'        => 'string',
                    'description' => 'Action to perform: ' . implode(', ', $this->supportedActions()) . '.',
                    'enum'        => $this->supportedActions(),
                ),
                'email'         => array(
                    'type'        => 'string',
                    'description' => 'Email address for the add_contact or remove_contact action.',
                ),
                'name'          => array(
                    'type'        => 'string',
                    'description' => 'Display name for the contact (optional, used with add_contact).',
                ),
                'list_id'       => array(
                    'type'        => 'integer',
                    'description' => 'Contact list id to enrol the contact in (optional, used with add_contact).',
                ),
                'is_excluded'   => array(
                    'type'        => 'boolean',
                    'description' => 'Whether to add the contact to the exclusion list (default: false).',
                    'default'     => false,
                ),
                'connection_id' => array(
                    'type'        => 'string',
                    'description' => 'Named Mailjet connection. Not available on this runtime; omitted means the configured credentials.',
                ),
                'limit'         => array(
                    'type'        => 'integer',
                    'description' => 'Number of results to return (default: 10, max: 1000).',
                    'default'     => 10,
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                ),
            ),
            'required'             => array('action'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $connection = trim($this->stringParam($arguments, 'connection_id'));

        if ('' !== $connection) {
            return $this->errors->create(
                'mailjet_connections_unsupported',
                'Named Mailjet connections are not available on this runtime. Configure the site-wide Mailjet credentials instead; list_mailjet_connections is deferred until a connection store exists.',
                array('status' => 501)
            );
        }

        $action = $this->normaliseAction($arguments);

        if ('' === $action) {
            return $this->missingAction();
        }

        $email = '';

        if (in_array($action, array('add_contact', 'remove_contact'), true)) {
            $email = $this->emailArgument($arguments);

            if (null === $email) {
                $raw = trim($this->stringParam($arguments, 'email'));

                return '' === $raw ? $this->missingEmail($action) : $this->invalidEmail();
            }
        }

        try {
            return match ($action) {
                'list_contacts'     => $this->listContacts($arguments),
                'add_contact'       => $this->addContact($email, $arguments),
                'remove_contact'    => $this->removeContact($email),
                'list_contactlists' => $this->listContactLists($arguments),
                default             => $this->invalidAction($action),
            };
        } catch (EmailMarketingApiException $e) {
            return $this->providerFailure($e);
        }
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function listContacts(array $arguments): mixed
    {
        $payload = $this->mailjet->listContacts($this->limit($arguments));

        $contacts = isset($payload['Data']) && is_array($payload['Data']) ? $payload['Data'] : array();
        $count    = isset($payload['Count']) ? (int) $payload['Count'] : 0;
        $total    = isset($payload['Total']) ? (int) $payload['Total'] : 0;

        return $this->success(
            sprintf('Found %d Mailjet %s.', $count, 1 === $count ? 'contact' : 'contacts'),
            array('contacts' => $contacts, 'count' => $count, 'total' => $total)
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function addContact(string $email, array $arguments): mixed
    {
        $listId = $this->intParam($arguments, 'list_id', 0);

        $payload = $this->mailjet->createContact(
            $email,
            $this->stringParam($arguments, 'name'),
            $this->boolParam($arguments, 'is_excluded'),
            $listId > 0 ? $listId : null
        );

        $contact = isset($payload['Data'][0]) && is_array($payload['Data'][0])
            ? $payload['Data'][0]
            : $payload;

        return $this->success(
            sprintf('Added the Mailjet contact %s.', $email),
            array('contact' => $contact)
        );
    }

    private function removeContact(string $email): mixed
    {
        $result = $this->mailjet->deleteContactByEmail($email);

        return $this->success(
            'Contact removed successfully.',
            array('contact_id' => $result['contact_id'] ?? null)
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function listContactLists(array $arguments): mixed
    {
        $payload = $this->mailjet->listContactLists($this->limit($arguments));

        $lists = isset($payload['Data']) && is_array($payload['Data']) ? $payload['Data'] : array();
        $count = isset($payload['Count']) ? (int) $payload['Count'] : 0;
        $total = isset($payload['Total']) ? (int) $payload['Total'] : 0;

        return $this->success(
            sprintf('Found %d Mailjet contact %s.', $count, 1 === $count ? 'list' : 'lists'),
            array('lists' => $lists, 'count' => $count, 'total' => $total)
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function limit(array $arguments): int
    {
        return max(1, min(self::MAX_LIMIT, $this->intParam($arguments, 'limit', 10)));
    }
}
