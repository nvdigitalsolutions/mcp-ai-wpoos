<?php

/**
 * Quarantine store — persistence seam for principal trust state.
 *
 * The registry owns the policy (TTL, transitions, expiry); this port owns only
 * storage. Hosts differ: WordPress uses an option, Laravel can use its own
 * cache or table. Keeping the port this small means a host cannot accidentally
 * reimplement the policy, and the registry stays testable with an in-memory
 * double.
 *
 * `find()` returns null when nothing is stored; a missing record means `active`,
 * not "quarantined" and not an error.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\ValueObject\QuarantineRecord;

interface QuarantineStoreInterface
{
    /**
     * Read the record for a principal, or null when none is stored.
     */
    public function find(string $principal): ?QuarantineRecord;

    /**
     * Store or replace a record.
     */
    public function save(QuarantineRecord $record): void;

    /**
     * Remove a record.
     */
    public function delete(string $principal): void;

    /**
     * Every stored record, expired or not.
     *
     * @return list<QuarantineRecord>
     */
    public function all(): array;
}
