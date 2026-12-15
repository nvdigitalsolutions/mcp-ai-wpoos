<?php

/**
 * In-memory AssociationRegistryInterface for unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\AssociationRegistryInterface;
use Nvoos\Core\Domain\Crm\AssociationType;

final class InMemoryAssociationRegistry implements AssociationRegistryInterface
{
    /** @var list<array<string, mixed>> */
    public array $rows = array();

    /** @var list<AssociationType> */
    private array $types;

    /**
     * @param list<AssociationType>|null $types Extra types beyond the pack.
     */
    public function __construct(?array $types = null)
    {
        $this->types = $types ?? AssociationType::defaults();
    }

    public function types(): array
    {
        return $this->types;
    }

    public function findType(string $fromType, string $toType, string $relation): ?AssociationType
    {
        foreach ($this->types as $type) {
            if ($type->fromType === $fromType && $type->toType === $toType && $type->relation === $relation) {
                return $type;
            }
        }

        return null;
    }

    public function link(AssociationType $type, int $fromId, int $toId, array $meta = array()): array
    {
        $existing = $this->findEdge($type->fromType, $fromId, $type->toType, $toId, $type->relation);

        if (null !== $existing) {
            return $existing;
        }

        $row = array(
            'id'          => count($this->rows) + 1,
            'from_type'   => $type->fromType,
            'from_id'     => $fromId,
            'to_type'     => $type->toType,
            'to_id'       => $toId,
            'relation'    => $type->relation,
            'meta'        => $meta,
            'created_at'  => '2026-12-11T10:00:00Z',
        );

        $this->rows[] = $row;

        return $row;
    }

    public function unlink(AssociationType $type, int $fromId, int $toId): bool
    {
        foreach ($this->rows as $index => $row) {
            if (
                $row['from_type'] === $type->fromType
                && $row['from_id'] === $fromId
                && $row['to_type'] === $type->toType
                && $row['to_id'] === $toId
                && $row['relation'] === $type->relation
            ) {
                unset($this->rows[ $index ]);
                $this->rows = array_values($this->rows);

                return true;
            }
        }

        return false;
    }

    public function edges(string $type, int $id, ?string $relation = null): array
    {
        return array_values(array_filter(
            $this->rows,
            static fn (array $row): bool => $row['from_type'] === $type
                && $row['from_id'] === $id
                && ( null === $relation || $row['relation'] === $relation )
        ));
    }

    public function incoming(string $type, int $id, ?string $relation = null): array
    {
        return array_values(array_filter(
            $this->rows,
            static fn (array $row): bool => $row['to_type'] === $type
                && $row['to_id'] === $id
                && ( null === $relation || $row['relation'] === $relation )
        ));
    }

    public function findEdge(string $fromType, int $fromId, string $toType, int $toId, string $relation): ?array
    {
        foreach ($this->rows as $row) {
            if (
                $row['from_type'] === $fromType
                && $row['from_id'] === $fromId
                && $row['to_type'] === $toType
                && $row['to_id'] === $toId
                && $row['relation'] === $relation
            ) {
                return $row;
            }
        }

        return null;
    }
}
