<?php

/**
 * A place's postal address, as parts plus a formatted line.
 *
 * The parts exist because structured data needs them separately
 * (`streetAddress`, `addressLocality`, `addressRegion`, `postalCode`,
 * `addressCountry`) while a card wants one line. Storing only the formatted
 * string is what makes a migrated directory emit an address Google cannot read;
 * storing only the parts makes every page re-implement the join.
 *
 * `formatted()` is derived, never stored — the same rule as `Product`'s price
 * range: a stored copy of a derived value drifts the first time one part is
 * edited.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceAddress implements \JsonSerializable
{
    public ?string $street;
    public ?string $city;
    public ?string $state;
    public ?string $postalCode;
    public ?string $country;

    /**
     * @param string|null $street     Street address, including number.
     * @param string|null $city       Locality (town, city, island).
     * @param string|null $state      Region, state or parish.
     * @param string|null $postalCode Postal code.
     * @param string|null $country    ISO 3166-1 alpha-2 when known, otherwise the source's spelling.
     *
     * Blank parts are normalised to null here, not only in `fromArray()`, so a
     * directly constructed address obeys the same invariant.
     */
    public function __construct(
        ?string $street = null,
        ?string $city = null,
        ?string $state = null,
        ?string $postalCode = null,
        ?string $country = null,
    ) {
        $this->street     = self::text($street);
        $this->city       = self::text($city);
        $this->state      = self::text($state);
        $this->postalCode = self::text($postalCode);
        $this->country    = self::countryCode($country);
    }

    /**
     * Build from trimmed parts; blank strings become null.
     *
     * @param array<string, mixed> $value Source array.
     */
    public static function fromArray(array $value): self
    {
        return new self(
            self::text($value['street'] ?? $value['streetAddress'] ?? null),
            self::text($value['city'] ?? $value['addressLocality'] ?? null),
            self::text($value['state'] ?? $value['addressRegion'] ?? null),
            self::text($value['postalCode'] ?? $value['postal_code'] ?? null),
            self::countryCode($value['country'] ?? $value['addressCountry'] ?? null),
        );
    }

    /**
     * Whether every part is absent.
     */
    public function isEmpty(): bool
    {
        return null === $this->street
            && null === $this->city
            && null === $this->state
            && null === $this->postalCode
            && null === $this->country;
    }

    /**
     * The one-line address a card renders.
     */
    public function formatted(): string
    {
        return implode(
            ', ',
            array_values(
                array_filter(
                    array($this->street, $this->city, $this->state, $this->postalCode, $this->country),
                    static fn (?string $part): bool => null !== $part,
                ),
            ),
        );
    }

    /**
     * @return array{street: string|null, city: string|null, state: string|null, postalCode: string|null, country: string|null}
     */
    public function toArray(): array
    {
        return array(
            'street'     => $this->street,
            'city'       => $this->city,
            'state'      => $this->state,
            'postalCode' => $this->postalCode,
            'country'    => $this->country,
        );
    }

    /**
     * @return array{street: string|null, city: string|null, state: string|null, postalCode: string|null, country: string|null}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function text(mixed $value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * A two-letter code is upper-cased; anything else is kept as written.
     *
     * A directory's source data routinely stores `Jamaica` where structured
     * data wants `JM`. Refusing the word would drop a fact; upper-casing a
     * two-letter value is safe, and a word is left for the adapter to map.
     */
    private static function countryCode(mixed $value): ?string
    {
        $text = self::text($value);

        if (null === $text) {
            return null;
        }

        return 2 === strlen($text) ? strtoupper($text) : $text;
    }
}
