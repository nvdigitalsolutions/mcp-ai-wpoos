<?php

/**
 * One segment condition.
 *
 * A condition is deliberately declarative: a field, an operator and a value.
 * The evaluator never compiles user input into a regular expression, and the
 * field/operator vocabulary is closed.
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

final class SegmentCondition
{
    public const FIELDS = array(
        'lifecycle_stage',
        'lead_status',
        'pipeline_stage',
        'tags',
        'lead_score',
        'fit_score',
        'intent_score',
        'engagement_score',
        'consent_email',
        'consent_sms',
        'consent_whatsapp',
        'source',
        'timezone',
        'last_activity_days',
        'created_days',
        'profile_fit_status',
    );

    public const OPERATORS = array(
        'equals',
        'not_equals',
        'in',
        'not_in',
        'gte',
        'lte',
        'between',
        'exists',
        'not_exists',
        'contains',
        'not_contains',
    );

    public const NUMERIC_FIELDS = array(
        'lead_score',
        'fit_score',
        'intent_score',
        'engagement_score',
        'last_activity_days',
        'created_days',
    );

    public const BOOLEAN_FIELDS = array(
        'consent_email',
        'consent_sms',
        'consent_whatsapp',
    );

    /**
     * Operators that only make sense against a numeric field.
     */
    public const NUMERIC_OPERATORS = array(
        'gte',
        'lte',
        'between',
    );

    public function __construct(
        public readonly string $field,
        public readonly string $operator,
        public readonly mixed $value,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $field    = strtolower( trim( (string) ( $row['field'] ?? '' ) ) );
        $operator = strtolower( trim( (string) ( $row['operator'] ?? '' ) ) );

        if (! in_array( $field, self::FIELDS, true )) {
            throw new InvalidArgumentException( 'Unknown segment field: ' . $field );
        }

        if (! in_array( $operator, self::OPERATORS, true )) {
            throw new InvalidArgumentException( 'Unknown segment operator: ' . $operator );
        }

        if (in_array( $operator, self::NUMERIC_OPERATORS, true ) && ! in_array( $field, self::NUMERIC_FIELDS, true )) {
            throw new InvalidArgumentException(
                sprintf( 'The %s operator needs a numeric field, not %s.', $operator, $field )
            );
        }

        $value = $row['value'] ?? null;

        if (in_array( $operator, array( 'in', 'not_in' ), true )) {
            $value = is_array( $value )
                ? array_values( array_map( 'strval', $value ) )
                : array( (string) $value );
        } elseif ('between' === $operator) {
            if (! is_array( $value ) || 2 !== count( $value )) {
                throw new InvalidArgumentException( 'The between operator needs exactly two values.' );
            }

            $value = array( (float) $value[0], (float) $value[1] );
        } elseif (in_array( $field, self::NUMERIC_FIELDS, true )) {
            $value = is_numeric( $value ) ? (float) $value : 0.0;
        } elseif (in_array( $field, self::BOOLEAN_FIELDS, true )) {
            $value = (bool) $value;
        } else {
            $value = is_scalar( $value ) ? (string) $value : '';
        }

        return new self( $field, $operator, $value );
    }

    /**
     * @param array<string, mixed> $contact
     */
    public function matches(array $contact): bool
    {
        $actual = $contact[ $this->field ] ?? null;

        if ('tags' === $this->field) {
            $actual = $this->toList( $actual );
        }

        return match ( $this->operator ) {
            'exists'       => $this->exists( $actual ),
            'not_exists'   => ! $this->exists( $actual ),
            'equals'       => $this->equals( $actual ),
            'not_equals'   => ! $this->equals( $actual ),
            'in'           => in_array( $this->scalar( $actual ), $this->value, true ),
            'not_in'       => ! in_array( $this->scalar( $actual ), $this->value, true ),
            'gte'          => $this->number( $actual ) >= $this->value,
            'lte'          => $this->number( $actual ) <= $this->value,
            'between'      => $this->number( $actual ) >= $this->value[0] && $this->number( $actual ) <= $this->value[1],
            'contains'     => $this->contains( $actual ),
            'not_contains' => ! $this->contains( $actual ),
            default        => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'field'    => $this->field,
            'operator' => $this->operator,
            'value'    => $this->value,
        );
    }

    private function exists(mixed $actual): bool
    {
        if (is_array( $actual )) {
            return array() !== $actual;
        }

        return null !== $actual && '' !== (string) $actual;
    }

    private function equals(mixed $actual): bool
    {
        if (is_bool( $this->value )) {
            return (bool) $actual === $this->value;
        }

        if (is_float( $this->value )) {
            return $this->number( $actual ) === $this->value;
        }

        return strtolower( trim( (string) $actual ) ) === strtolower( trim( (string) $this->value ) );
    }

    private function contains(mixed $actual): bool
    {
        if (is_array( $actual )) {
            return in_array( (string) $this->value, array_map( 'strval', $actual ), true );
        }

        return str_contains( strtolower( (string) $actual ), strtolower( (string) $this->value ) );
    }

    private function scalar(mixed $actual): string
    {
        if (is_bool( $actual )) {
            return $actual ? '1' : '0';
        }

        return is_scalar( $actual ) ? (string) $actual : '';
    }

    private function number(mixed $actual): float
    {
        return is_numeric( $actual ) ? (float) $actual : 0.0;
    }

    /**
     * @return list<string>
     */
    private function toList(mixed $value): array
    {
        if (is_array( $value )) {
            return array_values( array_map( 'strval', $value ) );
        }

        if (! is_string( $value ) || '' === trim( $value )) {
            return array();
        }

        return array_values(
            array_filter(
                array_map( 'trim', explode( ',', $value ) ),
                static fn ( string $item ): bool => '' !== $item
            )
        );
    }
}
