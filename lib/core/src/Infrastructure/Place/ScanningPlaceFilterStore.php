<?php

/**
 * Filtered reads for a store that only knows how to page.
 *
 * A correctness adapter, not an efficient one: it walks the browse selection
 * one page at a time, keeps the places the filter admits, and only then takes
 * the requested page. A host that can ask its database (`WHERE price_level = ?`,
 * a coordinate bounding box) should implement `PlaceFilterStoreInterface`
 * directly, which the Laravel adapter does; this class exists so a host that
 * cannot — including the WordPress store that predates the filter contract —
 * is still correct.
 *
 * ## Cost
 *
 * The scan reads the whole browse selection once, because `total` describes
 * the filtered selection and a count cannot be short-circuited. That is the
 * same trade `ScanningPlaceEnrichmentStore` makes, and the same reason the
 * native path is preferred. A distance-ordered query additionally holds the
 * admitted places in memory, since distance is not the store's order.
 *
 * ## Ordering
 *
 * Without a centre the store's order is preserved: scanning page 1 … n and
 * appending keeps the global order, so paging is stable. With a centre the
 * result is re-sorted by distance before the page is taken.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Place;

use Nvoos\Core\Domain\Contract\PlaceFilterStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;

final class ScanningPlaceFilterStore implements PlaceFilterStoreInterface
{
    /** The page size the scan reads with. */
    public const PAGE_SIZE = 200;

    public function __construct(
        private readonly PlaceStoreInterface $store,
    ) {
    }

    public function queryWithFilter(PlaceQuery $query, PlaceFilter $filter): PlaceCollection
    {
        if ($filter->isEmpty()) {
            return $this->store->query($query);
        }

        $offset  = $query->offset();
        $end     = $offset + $query->perPage;
        $page    = array();
        $all     = array();
        $total   = 0;
        $collect = $filter->ordersByDistance();
        $number  = 1;
        $now     = $filter->excludeClosed ? $filter->resolveInstant() : null;

        do {
            $batch = $this->store->query(
                new PlaceQuery(
                    search: $query->search,
                    types: $query->types,
                    locations: $query->locations,
                    tags: $query->tags,
                    featuredOnly: $query->featuredOnly,
                    minRating: $query->minRating,
                    page: $number,
                    perPage: self::PAGE_SIZE,
                    orderBy: $query->orderBy,
                )
            );

            foreach ($batch->items as $place) {
                if (! $filter->admits($place, $now)) {
                    continue;
                }

                ++$total;

                if ($collect) {
                    $all[] = $place;
                } elseif ($total > $offset && $total <= $end) {
                    $page[] = $place;
                }
            }

            ++$number;
        } while ($number <= $batch->pages());

        if ($collect) {
            usort(
                $all,
                static function (Place $left, Place $right) use ($filter): int {
                    return ( $filter->distanceKm($left) ?? INF ) <=> ( $filter->distanceKm($right) ?? INF );
                }
            );

            $page = array_slice($all, $offset, $query->perPage);
        }

        return new PlaceCollection(array_values($page), $total, $query->page, $query->perPage);
    }
}
