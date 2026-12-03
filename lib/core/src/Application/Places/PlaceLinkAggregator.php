<?php

/**
 * The default link aggregation: group every provider's links by kind.
 *
 * Pure by construction — links come from identifiers already stored on the
 * place, so aggregating a 24-card grid performs no network I/O. Duplicate URLs
 * are collapsed: two providers naming the same listing (an operator who put the
 * Booking URL in both `_place_booking` and `_place_details`) must render one
 * link, not two.
 *
 * The three output lists are never merged. `PlaceLinks::all()` exists for a
 * machine-readable index, not for a shared CTA row.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Places;

use Nvoos\Core\Domain\Contract\PlaceLinkAggregatorInterface;
use Nvoos\Core\Domain\Contract\PlaceProviderInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceLink;
use Nvoos\Core\Domain\ValueObject\PlaceLinkKind;
use Nvoos\Core\Domain\ValueObject\PlaceLinks;

final class PlaceLinkAggregator implements PlaceLinkAggregatorInterface
{
    /**
     * @var list<PlaceProviderInterface>
     */
    private array $providers;

    /**
     * @param iterable<PlaceProviderInterface> $providers Providers in display order.
     */
    public function __construct(iterable $providers)
    {
        $ordered = array();

        foreach ($providers as $provider) {
            $ordered[] = $provider;
        }

        $this->providers = $ordered;
    }

    public function linksFor(Place $place): PlaceLinks
    {
        /** @var list<PlaceLink> $reviews */
        $reviews = array();

        /** @var list<PlaceLink> $booking */
        $booking = array();

        /** @var list<PlaceLink> $ordering */
        $ordering = array();

        /** @var array<string, true> $seen */
        $seen = array();

        foreach ($this->providers as $provider) {
            foreach ($provider->links($place) as $link) {
                $key = $link->kind->value . '|' . $link->url;

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;

                match ($link->kind) {
                    PlaceLinkKind::Reviews => $reviews[] = $link,
                    PlaceLinkKind::Booking => $booking[] = $link,
                    PlaceLinkKind::Ordering => $ordering[] = $link,
                };
            }
        }

        return new PlaceLinks($reviews, $booking, $ordering);
    }
}
