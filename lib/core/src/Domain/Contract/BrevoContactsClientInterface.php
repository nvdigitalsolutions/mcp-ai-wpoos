<?php

/**
 * Brevo contact and list operations.
 *
 * Kept separate from the send seam so a send tool cannot depend on contact
 * writes and a contact tool cannot depend on the send path. The same client
 * instance implements both.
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

interface BrevoContactsClientInterface
{
    /**
     * @return array<string, mixed> Provider payload (`contacts`, `count`).
     *
     * @throws EmailMarketingApiException
     */
    public function listContacts(int $limit, int $offset): array;

    /**
     * @return array<string, mixed> The contact document.
     *
     * @throws EmailMarketingApiException
     */
    public function getContact(string $email): array;

    /**
     * @param array<string, mixed> $attributes
     * @param list<int>            $listIds
     *
     * @return array<string, mixed> Provider payload (`id`).
     *
     * @throws EmailMarketingApiException
     */
    public function createContact(
        string $email,
        string $firstName,
        string $lastName,
        array $attributes,
        array $listIds
    ): array;

    /**
     * @param array<string, mixed> $attributes
     * @param list<int>            $listIds
     *
     * @return array<string, mixed>
     *
     * @throws EmailMarketingApiException
     */
    public function updateContact(
        string $email,
        string $firstName,
        string $lastName,
        array $attributes,
        array $listIds
    ): array;

    /**
     * @return array<string, mixed>
     *
     * @throws EmailMarketingApiException
     */
    public function deleteContact(string $email): array;

    /**
     * @return array<string, mixed> Provider payload (`lists`, `count`).
     *
     * @throws EmailMarketingApiException
     */
    public function listContactLists(int $limit, int $offset): array;

    /**
     * @return array<string, mixed>
     *
     * @throws EmailMarketingApiException
     */
    public function addContactToList(int $listId, string $email): array;

    /**
     * @return array<string, mixed>
     *
     * @throws EmailMarketingApiException
     */
    public function removeContactFromList(int $listId, string $email): array;
}
