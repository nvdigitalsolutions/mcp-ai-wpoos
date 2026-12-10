<?php

/**
 * The three store reads an enrichment run needs beyond a browse query.
 *
 * `PlaceStoreInterface` answers "what matches this filter, one page at a time".
 * An enrichment run asks a different question — "which records are incomplete"
 * — and a dedupe upsert asks a third — "which record is this Google place".
 * Neither can be expressed as a `PlaceQuery` filter without teaching the query
 * contract about individual fields, which is why they live here.
 *
 * ## Why a separate contract
 *
 * Adding these methods to `PlaceStoreInterface` would break every existing
 * implementation at once, including the WordPress one this port does not own.
 * A separate contract lets a host opt in: the Laravel store implements it
 * natively with SQL (`WHERE latitude IS NULL`), and a host that cannot is
 * served by `ScanningPlaceEnrichmentStore`, which is correct but reads the
 * whole directory.
 *
 * ## Ordering
 *
 * Both candidate reads return the oldest records first. That makes a batch
 * deterministic, and it means a repeatedly-run backlog drains from the front.
 * It does NOT prevent a permanently failing record from occupying one slot of
 * every batch; the reference had the same property, and fixing it needs a
 * "last attempted" column the aggregate does not model.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Entity\Place;

interface PlaceEnrichmentStoreInterface
{
    /**
     * Places with no coordinates, oldest first.
     *
     * @param int $limit Maximum records to return.
     *
     * @return list<Place>
     */
    public function missingCoordinates(int $limit): array;

    /**
     * Places missing a Google place id OR a rating, oldest first.
     *
     * The two predicates are ORed because the details run can fill either: an
     * id without a rating still has work to do, and a rating without an id
     * still needs the id for a future refresh.
     *
     * @param int $limit Maximum records to return.
     *
     * @return list<Place>
     */
    public function missingDetails(int $limit): array;

    /**
     * One place by its Google Places id, or null.
     *
     * This is the dedupe key for search-and-save: the same business found twice
     * is one listing, not two.
     */
    public function findByGooglePlaceId(string $googlePlaceId): ?Place;
}
