<?php

/**
 * An address-to-coordinates geocoder.
 *
 * Two implementations ship: Google Maps Geocoding (which needs the same key the
 * Places client uses) and Nominatim (OpenStreetMap, no key, rate-limited by
 * policy). The tool resolves `auto` by asking each in turn, so the choice lives
 * in one place instead of in a conditional per caller.
 *
 * A geocoder returns null for "the address did not resolve" and throws for
 * "the service failed". The difference matters to a batch run: the first is a
 * fact about the listing, the second is a fact about the run.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\ValueObject\GeoPoint;

interface GeocoderInterface
{
    /**
     * Stable id: `google` or `nominatim`.
     */
    public function id(): string;

    /**
     * Human label.
     */
    public function label(): string;

    /**
     * Whether the credential (if any) this geocoder needs is configured.
     */
    public function isConfigured(): bool;

    /**
     * Geocode one address.
     *
     * @return GeoPoint|null Null when the address did not resolve.
     *
     * @throws \RuntimeException When the service failed (transport, HTTP, bad payload).
     */
    public function geocode(string $address): ?GeoPoint;
}
