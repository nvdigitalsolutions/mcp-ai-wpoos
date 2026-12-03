<?php

/**
 * Read and write access to places.
 *
 * Four methods: a lookup by id, a lookup by slug (the URL identity), a filtered
 * page, and a save. A directory needs exactly these; a method per tool would
 * move each tool's policy into the contract, where it would be implemented once
 * per host instead of written once per tool.
 *
 * ## The query contract
 *
 * `query()` applies every filter BEFORE taking the page and reports the size of
 * the whole selection in `total`. An adapter that pages first and filters after
 * returns a "no results" page for a query with matches on page two.
 *
 * `save()` decides insert vs update from `$place->id` (null = insert) and
 * returns the stored value, so the caller never has to re-read to learn the id.
 *
 * `delete()` is idempotent: deleting an absent place returns false rather than
 * throwing, because a double-click is not an exceptional condition.
 *
 * ## Adapters
 *
 * The WordPress adapter maps this onto the `mcp_ai_place` CPT, its `_place_*`
 * meta and the `mcp_ai_place_type` / `mcp_ai_place_location` /
 * `mcp_ai_place_tag` taxonomies. The Laravel adapter maps it onto its own
 * tables. Neither may leak host-specific types through this interface.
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
use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceFacets;
use Nvoos\Core\Domain\Entity\PlaceQuery;

interface PlaceStoreInterface
{
    /**
     * One place by its storage id, or null when it does not exist.
     */
    public function find(int $id): ?Place;

    /**
     * One place by its URL slug, or null when it does not exist.
     */
    public function findBySlug(string $slug): ?Place;

    /**
     * One page of places matching the query, in the requested order.
     */
    public function query(PlaceQuery $query): PlaceCollection;

    /**
     * Facet counts for a query, ignoring its page and page size.
     *
     * The counts describe the WHOLE filtered selection, because a facet computed
     * over one page would make page two's filter rail disagree with page one's.
     * The store returns buckets ordered by count descending, then label, so two
     * hosts render the same rail.
     */
    public function facets(PlaceQuery $query): PlaceFacets;

    /**
     * Persist a place and return it as stored.
     */
    public function save(Place $place): Place;

    /**
     * Delete a place; false when it was already absent.
     */
    public function delete(int $id): bool;
}
