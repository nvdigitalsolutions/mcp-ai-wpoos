<?php

/**
 * The opt-in read a directory filter needs beyond the browse contract.
 *
 * `PlaceStoreInterface::query()` applies the axes `PlaceQuery` carries. A
 * price tier, one amenity, a radius and "not closed now" are not those axes,
 * and widening `PlaceQuery` would make every host — including the WordPress
 * store this port does not own — responsible for four filters it may not be
 * able to answer.
 *
 * A host that can answer them natively implements this contract beside the
 * browse one; a host that cannot is served by `ScanningPlaceFilterStore`,
 * which pages the directory and filters in memory. Both must apply the filter
 * before the page is taken and report the whole filtered selection in `total`.
 *
 * ## Ordering
 *
 * When `PlaceFilter::ordersByDistance()` is true the result is ordered by
 * distance ascending, and `PlaceQuery::$orderBy` is ignored — one centre means
 * one order. A host that cannot sort in SQL may sort in memory, but it may not
 * page first: page two must follow page one.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;

interface PlaceFilterStoreInterface
{
    /**
     * One page of places matching both the browse query and the filter.
     *
     * `$query` supplies search, the term axes, featured, minimum rating and
     * paging; `$filter` supplies price tier, amenity, proximity and the
     * open/closed test. Both are applied before the page is taken.
     */
    public function queryWithFilter(PlaceQuery $query, PlaceFilter $filter): PlaceCollection;
}
