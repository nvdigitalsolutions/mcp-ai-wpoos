<?php

/**
 * Mailjet contact and list operations.
 *
 * Kept separate from the send seam; the same client instance implements both.
 * The reference resolves a contact by email before deleting it, because the
 * delete route takes the numeric id — that lookup is part of
 * `deleteContactByEmail()`.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Error\EmailMarketingApiException;

interface MailjetContactsClientInterface
{
    /**
     * @return array<string, mixed> Provider payload (`Data`, `Count`, `Total`).
     *
     * @throws EmailMarketingApiException
     */
    public function listContacts(int $limit): array;

    /**
     * @return array<string, mixed> Provider payload (`Data`), after any
     *                               requested list enrolment.
     *
     * @throws EmailMarketingApiException
     */
    public function createContact(string $email, string $name, bool $isExcluded, ?int $listId): array;

    /**
     * Resolve the contact by email, then delete it by id.
     *
     * @return array<string, mixed> `contact_id` and a message.
     *
     * @throws EmailMarketingApiException When the contact does not exist.
     */
    public function deleteContactByEmail(string $email): array;

    /**
     * @return array<string, mixed> Provider payload (`Data`, `Count`, `Total`).
     *
     * @throws EmailMarketingApiException
     */
    public function listContactLists(int $limit): array;
}
