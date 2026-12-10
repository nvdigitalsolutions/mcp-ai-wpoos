<?php

/**
 * A saved segment definition.
 *
 * A segment is a rule set, not a list of ids. The campaign runner takes an
 * audience snapshot at schedule time; this object is the reusable definition
 * that produces it.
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

final class SegmentRule
{
    public const MAX_GROUPS     = 3;
    public const MAX_CONDITIONS = 20;

    /**
     * @param list<SegmentGroup> $groups
     */
    public function __construct(
        public readonly string $match,
        public readonly array $groups,
    ) {
        if (! in_array( $match, array( SegmentGroup::MATCH_ALL, SegmentGroup::MATCH_ANY ), true )) {
            throw new InvalidArgumentException( 'A segment match must be all or any.' );
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $match = strtolower( trim( (string) ( $row['match'] ?? SegmentGroup::MATCH_ALL ) ) );

        if (! in_array( $match, array( SegmentGroup::MATCH_ALL, SegmentGroup::MATCH_ANY ), true )) {
            $match = SegmentGroup::MATCH_ALL;
        }

        $groups = $row['groups'] ?? array();

        if (! is_array( $groups )) {
            $groups = array();
        }

        		// Convenience: a flat conditions list is one all-group. An empty list
        		// stays empty so a rule with no conditions is refused by the caller.
        		if (array() === $groups && isset( $row['conditions'] ) && is_array( $row['conditions'] ) && array() !== $row['conditions']) {
            $groups = array(
                array(
                    'match'      => SegmentGroup::MATCH_ALL,
                    'conditions' => $row['conditions'],
                ),
            );
        }

        if (count( $groups ) > self::MAX_GROUPS) {
            throw new InvalidArgumentException( 'A segment can have at most ' . self::MAX_GROUPS . ' groups.' );
        }

        $built = array();

        foreach ($groups as $group) {
            if (! is_array( $group )) {
                continue;
            }

            $conditions = $group['conditions'] ?? array();

            if (! is_array( $conditions )) {
                throw new InvalidArgumentException( 'A segment group conditions value must be an array.' );
            }

            if (count( $conditions ) > self::MAX_CONDITIONS) {
                throw new InvalidArgumentException( 'A segment group can have at most ' . self::MAX_CONDITIONS . ' conditions.' );
            }

            $built[] = new SegmentGroup(
                SegmentGroup::MATCH_ANY === strtolower( trim( (string) ( $group['match'] ?? SegmentGroup::MATCH_ALL ) ) )
                    ? SegmentGroup::MATCH_ANY
                    : SegmentGroup::MATCH_ALL,
                array_map(
                    static fn ( array $condition ): SegmentCondition => SegmentCondition::fromArray( $condition ),
                    array_values( array_filter( $conditions, 'is_array' ) )
                )
            );
        }

        return new self( $match, $built );
    }

    /**
     * @param array<string, mixed> $contact
     */
    public function matches(array $contact): bool
    {
        if (array() === $this->groups) {
            // An empty "all" rule is an explicit everyone-segment; an empty
            // "any" rule matches nobody rather than everybody.
            return SegmentGroup::MATCH_ALL === $this->match;
        }

        $results = array_map(
            static fn ( SegmentGroup $group ): bool => $group->matches( $contact ),
            $this->groups
        );

        return SegmentGroup::MATCH_ANY === $this->match
            ? in_array( true, $results, true )
            : ! in_array( false, $results, true );
    }

    public function conditionCount(): int
    {
        return array_sum(
            array_map(
                static fn ( SegmentGroup $group ): int => count( $group->conditions ),
                $this->groups
            )
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'match'  => $this->match,
            'groups' => array_map(
                static fn ( SegmentGroup $group ): array => $group->toArray(),
                $this->groups
            ),
        );
    }
}
