<?php

/**
 * A group of segment conditions joined by all/any.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use InvalidArgumentException;

final class SegmentGroup
{
    public const MATCH_ALL = 'all';
    public const MATCH_ANY = 'any';

    /**
     * @param list<SegmentCondition> $conditions
     */
    public function __construct(
        public readonly string $match,
        public readonly array $conditions,
    ) {
        if (! in_array( $match, array( self::MATCH_ALL, self::MATCH_ANY ), true )) {
            throw new InvalidArgumentException( 'A segment group match must be all or any.' );
        }
    }

    /**
     * @param array<string, mixed> $contact
     */
    public function matches(array $contact): bool
    {
        if (array() === $this->conditions) {
            // Vacuous truth: "all of nothing" is true, "any of nothing" is
            // false. An empty "any" group must never match the whole list.
            return self::MATCH_ALL === $this->match;
        }

        $results = array_map(
            static fn ( SegmentCondition $condition ): bool => $condition->matches( $contact ),
            $this->conditions
        );

        return self::MATCH_ANY === $this->match
            ? in_array( true, $results, true )
            : ! in_array( false, $results, true );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'match'      => $this->match,
            'conditions' => array_map(
                static fn ( SegmentCondition $condition ): array => $condition->toArray(),
                $this->conditions
            ),
        );
    }
}
