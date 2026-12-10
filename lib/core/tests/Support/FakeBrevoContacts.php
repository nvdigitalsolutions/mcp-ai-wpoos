<?php

/**
 * A recording Brevo contact client.
 *
 * Records every write so a test can assert the mapped arguments, and can refuse
 * a named list so the per-list partial-failure contract is testable without a
 * transport.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\BrevoContactsClientInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class FakeBrevoContacts implements BrevoContactsClientInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $created = array();

    /** @var array<int, array<string, mixed>> */
    public array $updated = array();

    /** @var list<string> */
    public array $deleted = array();

    /** @var list<int> */
    public array $addedToList = array();

    /** @var array<int, int> List id => refusal status. */
    public array $failListIds = array();

    public ?EmailMarketingApiException $throwOnGet = null;

    public int $lastLimit = 0;

    public int $lastOffset = 0;

    /**
     * @param array<int, array<string, mixed>> $contacts
     */
    public function __construct(
        private readonly array $contacts = array(array('email' => 'ada@example.com')),
    ) {
    }

    public function listContacts(int $limit, int $offset): array
    {
        $this->lastLimit  = $limit;
        $this->lastOffset = $offset;

        return array('contacts' => $this->contacts, 'count' => count($this->contacts));
    }

    public function getContact(string $email): array
    {
        if (null !== $this->throwOnGet) {
            throw $this->throwOnGet;
        }

        return array('email' => $email);
    }

    public function createContact(
        string $email,
        string $firstName,
        string $lastName,
        array $attributes,
        array $listIds
    ): array {
        $this->created[] = array(
            'email'      => $email,
            'firstName'  => $firstName,
            'lastName'   => $lastName,
            'attributes' => $attributes,
            'listIds'    => $listIds,
        );

        return array('id' => 55);
    }

    public function updateContact(
        string $email,
        string $firstName,
        string $lastName,
        array $attributes,
        array $listIds
    ): array {
        $this->updated[] = array(
            'email'      => $email,
            'firstName'  => $firstName,
            'lastName'   => $lastName,
            'attributes' => $attributes,
            'listIds'    => $listIds,
        );

        return array();
    }

    public function deleteContact(string $email): array
    {
        $this->deleted[] = $email;

        return array();
    }

    public function listContactLists(int $limit, int $offset): array
    {
        $this->lastLimit  = $limit;
        $this->lastOffset = $offset;

        return array('lists' => array(array('id' => 1, 'name' => 'Newsletter')), 'count' => 1);
    }

    public function addContactToList(int $listId, string $email): array
    {
        $this->refuseWhenConfigured($listId);
        $this->addedToList[] = $listId;

        return array();
    }

    public function removeContactFromList(int $listId, string $email): array
    {
        $this->refuseWhenConfigured($listId);

        return array();
    }

    private function refuseWhenConfigured(int $listId): void
    {
        if (isset($this->failListIds[ $listId ])) {
            throw new EmailMarketingApiException(
                'The list refused the change.',
                'brevo_invalid_request',
                $this->failListIds[ $listId ]
            );
        }
    }
}
