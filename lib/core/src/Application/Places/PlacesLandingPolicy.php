<?php

/**
 * How many places justify a crawlable landing page.
 *
 * Google's scaled-content-abuse policy (still enforced in 2026) targets pages
 * generated "for the primary purpose of manipulating search rankings and not
 * helping users", and names location/keyword landing pages generated for every
 * permutation as an example. Directory practitioners put the practical floor at
 * five to ten real entries behind a facet page; below that the landing competes
 * with its own listing pages and adds nothing a visitor cannot get from the
 * catalogue.
 *
 * The default is therefore 5. A small, honest directory can lower it
 * deliberately (`new PlacesLandingPolicy(2)`); what it must not do is emit a
 * page per term because the term exists. Below the floor a term still appears in
 * the facet rail — as text, not as a link — so no dead link is created.
 *
 * This is a policy object rather than a constant so a host can vary it per site
 * without forking the service.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Places;

final readonly class PlacesLandingPolicy
{
    public const DEFAULT_MIN_PLACES = 5;

    /**
     * @param int $minPlaces Minimum places behind a landing page.
     *
     * @throws \InvalidArgumentException When the floor is below one.
     */
    public function __construct(
        public int $minPlaces = self::DEFAULT_MIN_PLACES,
    ) {
        if ($minPlaces < 1) {
            throw new \InvalidArgumentException('A landing floor of at least one place is required.');
        }
    }

    /**
     * Whether a facet with this many places may have a landing page.
     */
    public function admits(int $count): bool
    {
        return $count >= $this->minPlaces;
    }
}
