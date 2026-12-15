<?php

/**
 * The geocoders this runtime has, in preference order.
 *
 * `auto` is a policy, not a default: the operator's request is "use the best
 * one available", and the answer is the first configured geocoder in the
 * declared order. Binding the order here means `auto` cannot drift between the
 * tool, a route and a test — the reference resolved it inline with a
 * `class_exists()` check and a hard-coded preference.
 *
 * A named geocoder that exists but is not configured is returned anyway, so the
 * tool can say *which* credential is missing rather than "no provider". A name
 * that does not exist throws, because that is a caller bug.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Places;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\GeocoderInterface;

final class Geocoders
{
    public const AUTO = 'auto';

    /**
     * @var array<string, GeocoderInterface>
     */
    private array $geocoders = array();

    /**
     * @param iterable<GeocoderInterface> $geocoders Preference order for `auto`.
     *
     * @throws InvalidArgumentException When an id is blank or duplicated.
     */
    public function __construct(iterable $geocoders)
    {
        foreach ($geocoders as $geocoder) {
            $id = trim($geocoder->id());

            if ('' === $id) {
                throw new InvalidArgumentException('A geocoder must have an id.');
            }

            if (isset($this->geocoders[ $id ])) {
                throw new InvalidArgumentException('Duplicate geocoder id: ' . $id . '.');
            }

            $this->geocoders[ $id ] = $geocoder;
        }
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->geocoders);
    }

    public function has(string $id): bool
    {
        return isset($this->geocoders[ $id ]);
    }

    /**
     * A geocoder by id.
     *
     * @throws InvalidArgumentException When the id is unknown.
     */
    public function get(string $id): GeocoderInterface
    {
        if (! isset($this->geocoders[ $id ])) {
            throw new InvalidArgumentException('Unknown geocoder: ' . $id . '.');
        }

        return $this->geocoders[ $id ];
    }

    /**
     * Resolve `auto` to the first configured geocoder, or a name to itself.
     *
     * @throws InvalidArgumentException When the preference is unknown, or when
     *                                  nothing is configured to answer `auto`.
     */
    public function resolve(string $preference): GeocoderInterface
    {
        $preference = strtolower(trim($preference));

        if (self::AUTO !== $preference) {
            return $this->get($preference);
        }

        foreach ($this->geocoders as $geocoder) {
            if ($geocoder->isConfigured()) {
                return $geocoder;
            }
        }

        throw new InvalidArgumentException('No geocoder is configured; add a Google Maps API key or choose Nominatim.');
    }
}
