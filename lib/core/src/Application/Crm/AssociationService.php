<?php

/**
 * Creates and removes typed association edges.
 *
 * The service owns the rules the store should not: an edge is idempotent, a
 * record cannot link to itself, metadata is bounded, and cardinality is checked
 * against both sides before a row is written.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\AssociationRegistryInterface;
use Nvoos\Core\Domain\Crm\AssociationType;

final class AssociationService
{
    public function __construct(private readonly AssociationRegistryInterface $registry)
    {
    }

    /**
     * @return list<AssociationType>
     */
    public function types(): array
    {
        return $this->registry->types();
    }

    /**
     * Link two records, returning the stored edge.
     *
     * @param array<string, mixed> $meta Bounded metadata.
     * @return array<string, mixed>
     */
    public function link(
        string $fromType,
        int $fromId,
        string $toType,
        int $toId,
        string $relation,
        array $meta = array()
    ): array {
        $type = $this->requireType($fromType, $toType, $relation);
        $this->requireIds($fromId, $toId);

        if ($type->fromType === $type->toType && $fromId === $toId) {
            throw new InvalidArgumentException('A record cannot be associated with itself.');
        }

        $meta = $this->normaliseMeta($meta);
        $existing = $this->registry->findEdge($type->fromType, $fromId, $type->toType, $toId, $type->relation);

        if (null !== $existing) {
            return $existing;
        }

        $this->enforceCardinality($type, $fromId, $toId);

        return $this->registry->link($type, $fromId, $toId, $meta);
    }

    public function unlink(string $fromType, int $fromId, string $toType, int $toId, string $relation): bool
    {
        $type = $this->requireType($fromType, $toType, $relation);
        $this->requireIds($fromId, $toId);

        return $this->registry->unlink($type, $fromId, $toId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function edges(string $type, int $id, ?string $relation = null): array
    {
        $type = $this->slug($type, 'type');

        if ($id <= 0) {
            throw new InvalidArgumentException('A record id is required.');
        }

        return $this->registry->edges($type, $id, null === $relation || '' === $relation ? null : $this->slug($relation, 'relation'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function incoming(string $type, int $id, ?string $relation = null): array
    {
        $type = $this->slug($type, 'type');

        if ($id <= 0) {
            throw new InvalidArgumentException('A record id is required.');
        }

        return $this->registry->incoming($type, $id, null === $relation || '' === $relation ? null : $this->slug($relation, 'relation'));
    }

    private function requireType(string $fromType, string $toType, string $relation): AssociationType
    {
        $fromType = $this->slug($fromType, 'from_type');
        $toType   = $this->slug($toType, 'to_type');
        $relation = $this->slug($relation, 'relation');
        $type     = $this->registry->findType($fromType, $toType, $relation);

        if (null === $type) {
            throw new InvalidArgumentException(sprintf(
                'No association type is registered for %s → %s (%s).',
                $fromType,
                $toType,
                $relation
            ));
        }

        return $type;
    }

    private function requireIds(int $fromId, int $toId): void
    {
        if ($fromId <= 0 || $toId <= 0) {
            throw new InvalidArgumentException('Both record ids must be positive.');
        }
    }

    private function enforceCardinality(AssociationType $type, int $fromId, int $toId): void
    {
        if (AssociationType::MANY_TO_MANY === $type->cardinality) {
            return;
        }

        $leaving = $this->registry->edges($type->fromType, $fromId, $type->relation);
        $incoming = $this->registry->incoming($type->toType, $toId, $type->relation);

        if (
            in_array($type->cardinality, array(AssociationType::ONE_TO_ONE, AssociationType::ONE_TO_MANY), true)
            && array() !== $leaving
        ) {
            throw new InvalidArgumentException('The source record already has an association with that relation.');
        }

        if (
            in_array($type->cardinality, array(AssociationType::ONE_TO_ONE, AssociationType::MANY_TO_ONE), true)
            && array() !== $incoming
        ) {
            throw new InvalidArgumentException('The target record already has an association with that relation.');
        }
    }

    /**
     * @param array<mixed, mixed> $meta Incoming metadata.
     * @return array<string, mixed>
     */
    private function normaliseMeta(array $meta): array
    {
        if (count($meta) > AssociationType::MAX_META_KEYS) {
            throw new InvalidArgumentException(sprintf('Association metadata may have at most %d keys.', AssociationType::MAX_META_KEYS));
        }

        $clean = array();

        foreach ($meta as $key => $value) {
            if (! is_string($key) || '' === trim($key)) {
                throw new InvalidArgumentException('Association metadata keys must be strings.');
            }

            $key = $this->slug($key, 'meta key');

            if (is_array($value) || is_object($value)) {
                throw new InvalidArgumentException('Association metadata values must be scalar.');
            }

            if (is_string($value)) {
                $value = substr($value, 0, 500);
            }

            $clean[ $key ] = $value;
        }

        return $clean;
    }

    private function slug(string $value, string $field): string
    {
        $slug = strtolower(trim($value));
        $slug = (string) preg_replace('/[^a-z0-9_]+/', '_', $slug);
        $slug = trim($slug, '_');

        if ('' === $slug || strlen($slug) > 64) {
            throw new InvalidArgumentException(sprintf('The %s must be a slug of at most 64 characters.', $field));
        }

        return $slug;
    }
}
