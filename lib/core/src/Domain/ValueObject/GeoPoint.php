<?php

/**
 * WGS-84 coordinates.
 *
 * A place's location is the one fact that cannot be approximately right: a
 * swapped pair puts the pin in the sea, and a truncated decimal puts it on the
 * wrong street. The constructor rejects anything outside the valid range rather
 * than clamping it, because a source that reports latitude 91 has a mapping bug
 * upstream and silently moving the pin would hide it.
 *
 * The domain keeps full precision. Rounding for display (Google's structured
 * data wants five decimal places) belongs to the renderer, not to the record.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class GeoPoint implements \JsonSerializable
{
    /**
     * @param float $latitude  Degrees, -90 … 90.
     * @param float $longitude Degrees, -180 … 180.
     *
     * @throws \InvalidArgumentException When a value is not finite or is out of range.
     */
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {
        if (!is_finite($latitude) || $latitude < -90.0 || $latitude > 90.0) {
            throw new \InvalidArgumentException('Latitude must be a finite value between -90 and 90.');
        }

        if (!is_finite($longitude) || $longitude < -180.0 || $longitude > 180.0) {
            throw new \InvalidArgumentException('Longitude must be a finite value between -180 and 180.');
        }
    }

    /**
     * The null island — a common placeholder that is never a real address.
     */
    public function isNullIsland(): bool
    {
        return 0.0 === $this->latitude && 0.0 === $this->longitude;
    }

    /**
     * A `[lat, lng]` pair, for map links that take one.
     *
     * @return array{0: float, 1: float}
     */
    public function toPair(): array
    {
        return array($this->latitude, $this->longitude);
    }

    /**
     * @return array{latitude: float, longitude: float}
     */
    public function toArray(): array
    {
        return array(
            'latitude'  => $this->latitude,
            'longitude' => $this->longitude,
        );
    }

    /**
     * Build from a source array, tolerating numeric strings.
     *
     * An adapter reads legacy meta, where coordinates are almost always stored
     * as strings. Returns null rather than throwing when the pair is absent or
     * unparseable: a missing coordinate is a normal state for a directory, and
     * the adapter decides whether to warn.
     *
     * @param array<string, mixed> $value Source array with latitude/longitude keys.
     */
    public static function fromArray(array $value): ?self
    {
        $latitude  = self::number($value['latitude'] ?? $value['lat'] ?? null);
        $longitude = self::number($value['longitude'] ?? $value['lng'] ?? null);

        if (null === $latitude || null === $longitude) {
            return null;
        }

        try {
            return new self($latitude, $longitude);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return array{latitude: float, longitude: float}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function number(mixed $value): ?float
    {
        if (is_float($value) || is_int($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }
}
