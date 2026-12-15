<?php

/**
 * Per-contact do-not-disturb storage.
 *
 * A host stores one state per contact. `get()` returning null means "no record",
 * which callers treat as the normal clear state: a suppression or block list
 * says nothing about the contacts it does not mention. A stored row that cannot
 * be read is `unknown`, and an adapter must never turn a store failure into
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
     *
     * Null means the contact is clear (no block was ever recorded). A row that
     * exists but cannot be read must come back as an `unknown` state instead of
     * null, so the caller can fail closed.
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
