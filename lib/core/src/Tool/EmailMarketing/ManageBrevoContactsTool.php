<?php

/**
 * Manage Brevo contacts and contact lists.
 *
 * Port of `WP_MCP_AI_Pro_Tool_Manage_Brevo_Contacts` (Proposal 164 §164.188).
 *
 * The eight actions map one-to-one onto Brevo's contact routes. Two reference
 * behaviours are preserved deliberately:
 *
 * - `update_contact` with no updatable field is refused **before** the request
 *   (`brevo_missing_update_data`), because Brevo answers an empty PUT with an
 *   error of its own and the local refusal is the clearer one.
 * - `add_to_list` / `remove_from_list` are per-list calls. A partial failure is
 *   a success carrying the failed lists in `errors`; only an all-lists failure
 *   is an error, so one closed list does not hide a successful enrolment.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Contract\BrevoContactsClientInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class ManageBrevoContactsTool extends EmailMarketingContactsTool
{
    /**
     * Brevo caps a contact page at 500.
     */
    private const MAX_LIMIT = 500;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly BrevoContactsClientInterface $brevo,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'manage_brevo_contacts';
    }

    public function getName(): string
    {
        return 'Manage Brevo Contacts';
    }

    public function getDescription(): string
    {
        return 'Manages contacts and contact lists in Brevo: list, read, add, update and remove contacts, list contact lists, and add or remove a contact from lists.';
    }

    protected function supportedActions(): array
    {
        return array(
            'list_contacts',
            'get_contact',
            'add_contact',
            'update_contact',
            'remove_contact',
            'list_lists',
            'add_to_list',
            'remove_from_list',
        );
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'action'     => array(
                    'type'        => 'string',
                    'description' => 'Action to perform: ' . implode(', ', $this->supportedActions()) . '.',
                    'enum'        => $this->supportedActions(),
                ),
                'email'      => array(
                    'type'        => 'string',
                    'description' => 'Email address of the contact (required for get_contact, add_contact, update_contact, remove_contact, add_to_list and remove_from_list).',
                ),
                'first_name' => array(
                    'type'        => 'string',
                    'description' => 'First name of the contact (used with add_contact or update_contact).',
                ),
                'last_name'  => array(
                    'type'        => 'string',
                    'description' => 'Last name of the contact (used with add_contact or update_contact).',
                ),
                'list_ids'   => array(
                    'type'        => 'array',
                    'description' => 'List ids to assign or unassign the contact from (used with add_contact, add_to_list or remove_from_list).',
                    'items'       => array('type' => 'integer'),
                ),
                'attributes' => array(
                    'type'                 => 'object',
                    'description'          => 'Custom contact attribute key-value pairs (used with add_contact or update_contact). Keys are upper-cased for Brevo.',
                    'additionalProperties' => true,
                ),
                'limit'      => array(
                    'type'        => 'integer',
                    'description' => 'Number of results to return (default: 10, max: 500).',
                    'default'     => 10,
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                ),
                'offset'     => array(
                    'type'        => 'integer',
                    'description' => 'Offset for paginating contact and list results (default: 0).',
                    'default'     => 0,
                    'minimum'     => 0,
                ),
            ),
            'required'             => array('action'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $action = $this->normaliseAction($arguments);

        if ('' === $action) {
            return $this->missingAction();
        }

        $email = '';

        if (in_array($action, array('get_contact', 'add_contact', 'update_contact', 'remove_contact', 'add_to_list', 'remove_from_list'), true)) {
            $email = $this->emailArgument($arguments);

            if (null === $email) {
                $raw = trim($this->stringParam($arguments, 'email'));

                return '' === $raw ? $this->missingEmail($action) : $this->invalidEmail();
            }
        }

        try {
            return match ($action) {
                'list_contacts'    => $this->listContacts($arguments),
                'get_contact'      => $this->getContact($email),
                'add_contact'      => $this->addContact($email, $arguments),
                'update_contact'   => $this->updateContact($email, $arguments),
                'remove_contact'   => $this->removeContact($email),
                'list_lists'       => $this->listLists($arguments),
                'add_to_list'      => $this->changeListMembership($email, $arguments, $action, true),
                'remove_from_list' => $this->changeListMembership($email, $arguments, $action, false),
                default            => $this->invalidAction($action),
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
        $payload = $this->brevo->listContacts($this->limit($arguments), $this->offset($arguments));

        $contacts = isset($payload['contacts']) && is_array($payload['contacts']) ? $payload['contacts'] : array();
        $count    = isset($payload['count']) ? (int) $payload['count'] : 0;

        return $this->success(
            sprintf('Found %d Brevo %s.', $count, 1 === $count ? 'contact' : 'contacts'),
            array('contacts' => $contacts, 'count' => $count)
        );
    }

    private function getContact(string $email): mixed
    {
        return $this->success(
            sprintf('Loaded the Brevo contact %s.', $email),
            array('contact' => $this->brevo->getContact($email))
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function addContact(string $email, array $arguments): mixed
    {
        $payload = $this->brevo->createContact(
            $email,
            $this->stringParam($arguments, 'first_name'),
            $this->stringParam($arguments, 'last_name'),
            $this->objectParam($arguments, 'attributes'),
            $this->listIds($arguments)
        );

        $id = isset($payload['id']) ? (int) $payload['id'] : null;

        return $this->success(
            sprintf('Added the Brevo contact %s.', $email),
            array('id' => $id)
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function updateContact(string $email, array $arguments): mixed
    {
        $firstName  = $this->stringParam($arguments, 'first_name');
        $lastName   = $this->stringParam($arguments, 'last_name');
        $attributes = $this->objectParam($arguments, 'attributes');
        $listIds    = $this->listIds($arguments);

        if ('' === trim($firstName) && '' === trim($lastName) && array() === $attributes && array() === $listIds) {
            return $this->errors->create(
                'brevo_missing_update_data',
                'At least one field must be provided for update_contact action.',
                array('status' => 400)
            );
        }

        $this->brevo->updateContact($email, $firstName, $lastName, $attributes, $listIds);

        return $this->success(
            sprintf('Updated the Brevo contact %s.', $email),
            array('email' => $email)
        );
    }

    private function removeContact(string $email): mixed
    {
        $this->brevo->deleteContact($email);

        return $this->success(
            sprintf('Removed the Brevo contact %s.', $email),
            array('email' => $email)
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function listLists(array $arguments): mixed
    {
        $payload = $this->brevo->listContactLists($this->limit($arguments), $this->offset($arguments));

        $lists = isset($payload['lists']) && is_array($payload['lists']) ? $payload['lists'] : array();
        $count = isset($payload['count']) ? (int) $payload['count'] : 0;

        return $this->success(
            sprintf('Found %d Brevo contact %s.', $count, 1 === $count ? 'list' : 'lists'),
            array('lists' => $lists, 'count' => $count)
        );
    }

    /**
     * Add or remove one contact across several lists, one call per list.
     *
     * @param ToolArgs $arguments Tool arguments.
     */
    private function changeListMembership(string $email, array $arguments, string $action, bool $add): mixed
    {
        $listIds = $this->listIds($arguments);

        if (array() === $listIds) {
            return $this->errors->validationFailed(
                sprintf('At least one list ID is required for the %s action.', $action),
                array('list_ids' => array('Provide one or more list IDs.'))
            );
        }

        $errors = array();
        $status = 0;

        foreach ($listIds as $listId) {
            try {
                if ($add) {
                    $this->brevo->addContactToList($listId, $email);
                } else {
                    $this->brevo->removeContactFromList($listId, $email);
                }
            } catch (EmailMarketingApiException $e) {
                $errors[] = sprintf('List %d: %s', $listId, $e->getMessage());
                $status   = $e->statusCode;
            }
        }

        if (count($errors) === count($listIds)) {
            $data = array('errors' => $errors);

            if ($status > 0) {
                $data['status'] = $status;
            }

            return $this->errors->create(
                $add ? 'brevo_add_to_list_failed' : 'brevo_remove_from_list_failed',
                $add ? 'Failed to add the contact to any list.' : 'Failed to remove the contact from any list.',
                $data
            );
        }

        return $this->success(
            sprintf(
                '%s the Brevo contact %s %s %d %s.',
                $add ? 'Added' : 'Removed',
                $email,
                $add ? 'to' : 'from',
                count($listIds),
                1 === count($listIds) ? 'list' : 'lists'
            ),
            array('email' => $email, 'list_ids' => $listIds, 'errors' => $errors)
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function limit(array $arguments): int
    {
        return max(1, min(self::MAX_LIMIT, $this->intParam($arguments, 'limit', 10)));
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function offset(array $arguments): int
    {
        return max(0, $this->intParam($arguments, 'offset', 0));
    }
}
