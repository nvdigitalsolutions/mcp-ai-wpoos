<?php

/**
 * Sending identities available to the CRM.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Crm\SendingIdentity;

interface SendingIdentityStoreInterface
{
    /**
     * @return list<SendingIdentity>
     */
    public function listIdentities(): array;

    public function getIdentity(string $id): ?SendingIdentity;

    /**
     * Create or update, returning the stored identity.
     */
    public function saveIdentity(SendingIdentity $identity): SendingIdentity;
}
