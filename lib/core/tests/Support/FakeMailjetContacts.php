<?php

/**
 * A recording Mailjet contact client.
 *
 * Records the create and delete calls so a test can assert the capitalised
 * wire arguments and the resolve-then-delete path; a queued refusal makes the
 * not-found branch testable.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\MailjetContactsClientInterface;
use Nvoos\Core\Domain\Error\EmailMarketingApiException;

final class FakeMailjetContacts implements MailjetContactsClientInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $created = array();

    /** @var list<string> */
    public array $deletedByEmail = array();

    public ?EmailMarketingApiException $throwOnDelete = null;

    public int $lastLimit = 0;

    public int $listCalls = 0;

    public function listContacts(int $limit): array
    {
        $this->lastLimit = $limit;
        $this->listCalls++;

        return array(
            'Data'  => array(array('ID' => 101, 'Email' => 'ada@example.com')),
            'Count' => 1,
            'Total' => 7,
        );
    }

    public function createContact(string $email, string $name, bool $isExcluded, ?int $listId): array
    {
        $this->created[] = array(
            'email'      => $email,
            'name'       => $name,
            'isExcluded' => $isExcluded,
            'listId'     => $listId,
        );

        return array('Data' => array(array('ID' => 101, 'Email' => $email)));
    }

    public function deleteContactByEmail(string $email): array
    {
        if (null !== $this->throwOnDelete) {
            throw $this->throwOnDelete;
        }

        $this->deletedByEmail[] = $email;

        return array('contact_id' => 101, 'message' => 'Contact removed successfully.');
    }

    public function listContactLists(int $limit): array
    {
        $this->lastLimit = $limit;

        return array(
            'Data'  => array(array('ID' => 3, 'Name' => 'Newsletter')),
            'Count' => 5,
            'Total' => 9,
        );
    }
}
