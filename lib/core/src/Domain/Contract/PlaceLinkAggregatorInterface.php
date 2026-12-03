<?php

/**
 * Aggregates every provider's links for a place, grouped by purpose.
 *
 * The interface exists so a host can inject a different aggregation policy
 * (for example, suppressing commercial links on a partner-restricted page)
 * without changing any provider or template.
 *
 * The returned `PlaceLinks` keeps reviews, booking and ordering apart. That is
 * a partner-terms requirement, not a styling choice: Tripadvisor's master terms
 * forbid displaying its marks or content in conjunction with a non-Tripadvisor
 * booking function.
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
use Nvoos\Core\Domain\ValueObject\PlaceLinks;

interface PlaceLinkAggregatorInterface
{
    /**
     * Every outbound link for a place, grouped by kind.
     */
    public function linksFor(Place $place): PlaceLinks;
}
