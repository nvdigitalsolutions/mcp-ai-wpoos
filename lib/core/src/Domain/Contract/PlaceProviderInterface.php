<?php

/**
 * A partner surface a place can link to (Tripadvisor, Booking.com, Uber Eats).
 *
 * The contract is deliberately provider-side only: it builds links and parses
 * identifiers. It never renders hosted content, and `sync()` never persists
 * anything — it returns a COPY of the place carrying the new identifiers, and
 * the caller decides whether to save it.
 *
 * That split is what keeps the partner terms enforceable. A provider client
 * that wrote to storage would need host knowledge and would be tempted to store
 * a response body; a client that returns a value can only ever hand back
 * identifiers and URLs.
 *
 * `links()` must not perform network I/O. A directory page renders links for
 * every card in a grid; a provider that fetched on `links()` would issue one
 * request per listing. Enrichment is a separate, explicit operation.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceLink;

interface PlaceProviderInterface
{
    /**
     * Stable provider id (`tripadvisor`, `booking`, `ubereats`).
     */
    public function id(): string;

    /**
     * Human label.
     */
    public function label(): string;

    /**
     * Whether the operator has configured the credentials/ids this provider needs.
     */
    public function isConfigured(): bool;

    /**
     * Outbound links for a place, from stored identifiers only.
     *
     * Returns an empty list when the place has no identifier for this provider —
     * the caller never invents one.
     *
     * @return list<PlaceLink>
     */
    public function links(Place $place): array;

    /**
     * Parse a URL or id and return a copy of the place carrying the identifiers.
     *
     * A dry run returns the place unchanged. The method performs no persistence
     * and must not fetch or store licensed content.
     *
     * @throws \InvalidArgumentException When the value cannot be parsed.
     */
    public function sync(Place $place, string $value, bool $dryRun = false): Place;
}
