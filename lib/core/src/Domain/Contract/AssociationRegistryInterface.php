<?php

/**
 * Typed association edges between CRM records.
 *
 * Edges are append-only facts: `link()` is idempotent for the same
 * (from, to, relation) key, and `unlink()` removes exactly one. Cardinality is
 * enforced by {@see \Nvoos\Core\Application\Crm\AssociationService}, not by the
 * store.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Crm\AssociationType;

interface AssociationRegistryInterface
{
    /**
     * The registered types (the code-owned pack plus any host additions).
     *
     * @return list<AssociationType>
     */
    public function types(): array;

    /**
     * Find one type by its triple.
     */
    public function findType(string $fromType, string $toType, string $relation): ?AssociationType;

    /**
     * Create the edge, or return the existing one.
     *
     * @param array<string, mixed> $meta Bounded metadata.
     * @return array<string, mixed>
     */
    public function link(AssociationType $type, int $fromId, int $toId, array $meta = array()): array;

    /**
     * Remove one edge; true when a row was deleted.
     */
    public function unlink(AssociationType $type, int $fromId, int $toId): bool;

    /**
     * Edges leaving a record, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function edges(string $type, int $id, ?string $relation = null): array;

    /**
     * Edges pointing at a record, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function incoming(string $type, int $id, ?string $relation = null): array;

    /**
     * One edge, or null.
     *
     * @return array<string, mixed>|null
     */
    public function findEdge(string $fromType, int $fromId, string $toType, int $toId, string $relation): ?array;
}
