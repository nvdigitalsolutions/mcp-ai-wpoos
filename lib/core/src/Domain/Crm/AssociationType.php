<?php

/**
 * A typed relationship between two CRM record types.
 *
 * The type fixes the relation name and how many edges each side may have.
 * Cardinality is stated from the `from` side:
 *
 * - one_to_one    — a from has at most one to, and a to at most one from;
 * - one_to_many   — a from has at most one to; a to may have many froms;
 * - many_to_one   — a from may have many tos; a to has at most one from;
 * - many_to_many  — no limit on either side.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use InvalidArgumentException;

final class AssociationType
{
    public const ONE_TO_ONE   = 'one_to_one';
    public const ONE_TO_MANY  = 'one_to_many';
    public const MANY_TO_ONE  = 'many_to_one';
    public const MANY_TO_MANY = 'many_to_many';

    public const CARDINALITIES = array(
        self::ONE_TO_ONE,
        self::ONE_TO_MANY,
        self::MANY_TO_ONE,
        self::MANY_TO_MANY,
    );

    public const MAX_META_KEYS = 20;

    public function __construct(
        public readonly string $fromType,
        public readonly string $toType,
        public readonly string $relation,
        public readonly string $cardinality = self::MANY_TO_MANY,
    ) {
    }

    /**
     * The code-owned type pack both hosts seed.
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        return array(
            new self('contact', 'company', 'works_for', self::ONE_TO_MANY),
            new self('company', 'contact', 'employs', self::MANY_TO_ONE),
            new self('deal', 'company', 'belongs_to', self::ONE_TO_MANY),
            new self('contact', 'deal', 'associated_with', self::MANY_TO_MANY),
            new self('contact', 'ticket', 'opened', self::MANY_TO_ONE),
        );
    }

    /**
     * @param array<string, mixed> $row Stored fields.
     */
    public static function fromArray(array $row): self
    {
        $fromType = self::slug((string) ( $row['from_type'] ?? '' ), 'from_type');
        $toType   = self::slug((string) ( $row['to_type'] ?? '' ), 'to_type');
        $relation = self::slug((string) ( $row['relation'] ?? '' ), 'relation');
        $cardinality = strtolower(trim((string) ( $row['cardinality'] ?? self::MANY_TO_MANY )));

        if (! in_array($cardinality, self::CARDINALITIES, true)) {
            throw new InvalidArgumentException('Unknown association cardinality.');
        }

        return new self($fromType, $toType, $relation, $cardinality);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array(
            'from_type'   => $this->fromType,
            'to_type'     => $this->toType,
            'relation'    => $this->relation,
            'cardinality' => $this->cardinality,
        );
    }

    private static function slug(string $value, string $field): string
    {
        $slug = strtolower(trim($value));
        $slug = (string) preg_replace('/[^a-z0-9_]+/', '_', $slug);
        $slug = trim($slug, '_');

        if ('' === $slug || strlen($slug) > 32) {
            throw new InvalidArgumentException(sprintf('The %s must be a slug of at most 32 characters.', $field));
        }

        return $slug;
    }
}
