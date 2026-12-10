<?php

/**
 * Per-contact do-not-disturb storage.
 *
 * A host stores one state per contact. `get()` returning null means "no record",
 * which the caller treats as unknown — a store failure must never read as
 * clearance. `save()` is the only writer and owns the audit entry.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Crm\DndState;

interface DndStoreInterface
{
    /**
     * The current state, or null when no record exists.
     */
    public function get(int $contactId): ?DndState;

    /**
     * Persist a state and return what was stored.
     *
     * @param int $contactId Contact id.
     */
    public function save(int $contactId, DndState $state): DndState;

    /**
     * Remove the record (only for an explicit data-deletion request; normal
     * clearance writes a `clear` state so the audit trail survives).
     */
    public function forget(int $contactId): void;
}
