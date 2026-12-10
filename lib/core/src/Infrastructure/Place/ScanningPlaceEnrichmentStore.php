<?php

/**
 * Enrichment candidates for a store that only knows how to page.
 *
 * A correctness adapter, not an efficient one: it walks the directory one page
 * at a time and keeps the records that are missing a fact. A host that can ask
 * its database (`WHERE latitude IS NULL`) should implement
 * `PlaceEnrichmentStoreInterface` on its store directly, which the Laravel
 * adapter does; this class exists so a host that cannot is still correct.
 *
 * The scan is bounded by the directory size, and it stops as soon as enough
 * candidates are found. A directory where every record is complete therefore
 * reads every page once — acceptable for the tens of thousands this runtime
 * targets, and the reason the efficient path is preferred.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Place;

use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceQuery;

final class ScanningPlaceEnrichmentStore implements PlaceEnrichmentStoreInterface
{
    /** The page size the scan reads with. */
    public const PAGE_SIZE = 200;

    public function __construct(
        private readonly PlaceStoreInterface $store,
    ) {
    }

    public function missingCoordinates(int $limit): array
    {
        return $this->collect($limit, static fn (Place $place): bool => null === $place->coordinates);
    }

    public function missingDetails(int $limit): array
    {
        return $this->collect(
            $limit,
            static fn (Place $place): bool => null === $place->googlePlaceId || null === $place->rating
        );
    }

    public function findByGooglePlaceId(string $googlePlaceId): ?Place
    {
        $googlePlaceId = trim($googlePlaceId);

        if ('' === $googlePlaceId) {
            return null;
        }

        return $this->collect(
            1,
            static fn (Place $place): bool => $place->googlePlaceId === $googlePlaceId
        )[0] ?? null;
    }

    /**
     * Walk pages until `$limit` records satisfy the predicate.
     *
     * @param callable(Place): bool $missing Predicate.
     *
     * @return list<Place>
     */
    private function collect(int $limit, callable $missing): array
    {
        $limit = max(1, $limit);
        $found = array();
        $page  = 1;

        do {
            $batch = $this->store->query(
                new PlaceQuery(
                    page: $page,
                    perPage: self::PAGE_SIZE,
                    orderBy: PlaceQuery::ORDER_LATEST,
                )
            );

            foreach ($batch->items as $place) {
                if (! $missing($place)) {
                    continue;
                }

                $found[] = $place;

                if (count($found) >= $limit) {
                    return $found;
                }
            }

            ++$page;
        } while ($page <= $batch->pages());

        return $found;
    }
}
