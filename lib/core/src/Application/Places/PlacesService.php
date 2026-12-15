<?php

/**
 * The Places use-case surface: lookup, browse, landings, provider links, sync.
 *
 * One application service so the WordPress tools, a Laravel route and a forge
 * build all exercise the same behaviour. It imports no host symbol; a typed
 * exception is the only failure channel, and each adapter maps that to its own
 * error envelope.
 *
 * ## What lives here and what does not
 *
 * - The store computes the page and the facet counts (a host can do it with
 *   `GROUP BY`); this service decides which facets deserve a landing page.
 * - The link aggregator groups provider links; this service resolves a provider
 *   by id for a sync.
 * - Provider sync is a pure transformation on the place; persistence happens
 *   here, and only when the caller did not ask for a dry run.
 *
 * ## Landings and the search-quality floor
 *
 * `landingIndex()` returns only the facets that clear `PlacesLandingPolicy`.
 * Everything else stays a facet — visible as a count, not a link — so the
 * catalogue never emits the "one page per term" pattern Google's
 * scaled-content-abuse policy names. A renderer should call `landingIndex()`
 * ONCE per build and use the map; calling it per bucket would issue one facet
 * query per link.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Places;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\PlaceFilterStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceLinkAggregatorInterface;
use Nvoos\Core\Domain\Contract\PlaceProviderInterface;
use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceFacets;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\PlaceFacetBucket;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;
use Nvoos\Core\Domain\ValueObject\PlaceLanding;
use Nvoos\Core\Domain\ValueObject\PlaceLandingKind;
use Nvoos\Core\Domain\ValueObject\PlaceLinks;
use Nvoos\Core\Infrastructure\Place\ScanningPlaceFilterStore;

final class PlacesService
{
    /**
     * @var array<string, PlaceProviderInterface>
     */
    private array $providers;

    /**
     * The scanning fallback, built once for a store that cannot filter natively.
     */
    private ?PlaceFilterStoreInterface $filterStore = null;

    /**
     * @param PlaceStoreInterface              $store          Persistence.
     * @param PlaceLinkAggregatorInterface     $links          Partner link aggregation.
     * @param iterable<PlaceProviderInterface> $providers      Partner providers, in display order.
     * @param PlacesPaths                      $paths          Catalogue and landing prefixes.
     * @param PlacesLandingPolicy              $landingPolicy  The search-quality floor.
     *
     * @throws InvalidArgumentException When a provider id is blank or duplicated.
     */
    public function __construct(
        private readonly PlaceStoreInterface $store,
        private readonly PlaceLinkAggregatorInterface $links,
        iterable $providers = array(),
        private readonly PlacesPaths $paths = new PlacesPaths(),
        private readonly PlacesLandingPolicy $landingPolicy = new PlacesLandingPolicy(),
    ) {
        $indexed = array();

        foreach ($providers as $provider) {
            $id = trim($provider->id());

            if ('' === $id) {
                throw new InvalidArgumentException('A place provider must have an id.');
            }

            if (isset($indexed[$id])) {
                throw new InvalidArgumentException('Duplicate place provider id: ' . $id . '.');
            }

            $indexed[$id] = $provider;
        }

        $this->providers = $indexed;
    }

    /**
     * One place by its storage id.
     */
    public function get(int $id): ?Place
    {
        return $this->store->find($id);
    }

    /**
     * One place by its URL slug.
     */
    public function getBySlug(string $slug): ?Place
    {
        return $this->store->findBySlug($slug);
    }

    /**
     * One page of places matching the query.
     */
    public function list(PlaceQuery $query): PlaceCollection
    {
        return $this->store->query($query);
    }

    /**
     * One page of places matching the query and the directory filters.
     *
     * A store that implements `PlaceFilterStoreInterface` answers it directly;
     * one that only implements the browse contract is served by
     * `ScanningPlaceFilterStore`, which pages the directory and filters in
     * memory. Both apply the filter before the page is taken, so `total`
     * describes the whole filtered selection.
     */
    public function search(PlaceQuery $query, PlaceFilter $filter): PlaceCollection
    {
        if ($this->store instanceof PlaceFilterStoreInterface) {
            return $this->store->queryWithFilter($query, $filter);
        }

        return ( $this->filterStore ??= new ScanningPlaceFilterStore($this->store) )
            ->queryWithFilter($query, $filter);
    }

    /**
     * Facet counts for the whole filtered selection.
     */
    public function facets(PlaceQuery $query): PlaceFacets
    {
        return $this->store->facets($query);
    }

    /**
     * Every landing page that clears the search-quality floor.
     *
     * @return list<PlaceLanding>
     */
    public function landings(PlaceQuery $query = new PlaceQuery()): array
    {
        return array_values($this->landingIndex($query));
    }

    /**
     * The landings keyed by `kind:slug`, for a renderer building many links.
     *
     * One facet query, not one per bucket.
     *
     * @return array<string, PlaceLanding>
     */
    public function landingIndex(PlaceQuery $query = new PlaceQuery()): array
    {
        $facets = $this->facets($query);
        $index  = array();

        foreach ($facets->categories as $bucket) {
            $landing = $this->landing(PlaceLandingKind::Category, $bucket);

            if (null !== $landing) {
                $index[$landing->key()] = $landing;
            }
        }

        if (!$this->paths->hideLocations) {
            foreach ($facets->locations as $bucket) {
                $landing = $this->landing(PlaceLandingKind::Location, $bucket);

                if (null !== $landing) {
                    $index[$landing->key()] = $landing;
                }
            }
        }

        return $index;
    }

    /**
     * Every outbound partner link for a place, grouped by kind.
     */
    public function providerLinks(Place $place): PlaceLinks
    {
        return $this->links->linksFor($place);
    }

    /**
     * Parse a provider value and persist the identifiers.
     *
     * The provider returns a copy of the place carrying the identifiers; this
     * method saves it unless the caller asked for a dry run. Nothing else on the
     * place can change, so a provider bug cannot rewrite a listing.
     *
     * @throws InvalidArgumentException When the provider is unknown, or (from the
     *                                  provider) when the value cannot be parsed.
     */
    public function syncProvider(Place $place, string $providerId, string $value, bool $dryRun = false): Place
    {
        $synced = $this->provider($providerId)->sync($place, $value, $dryRun);

        return $dryRun ? $synced : $this->store->save($synced);
    }

    /**
     * The identifiers a sync would write, without persisting them.
     *
     * `sync()` on a provider is a pure transformation, but its own dry-run flag
     * returns the place unchanged so a validation-only call does no work. A
     * caller that wants to show "this is what will be stored" needs the
     * transformed copy, which is what this method returns. Nothing is written,
     * and no provider performs network I/O.
     *
     * @throws InvalidArgumentException When the provider is unknown, or (from the
     *                                  provider) when the value cannot be parsed.
     */
    public function previewProviderSync(Place $place, string $providerId, string $value): Place
    {
        return $this->provider($providerId)->sync($place, $value);
    }

    /**
     * Provider ids with their label and configuration state.
     *
     * @return array<string, array{id: string, label: string, configured: bool}>
     */
    public function providers(): array
    {
        $status = array();

        foreach ($this->providers as $id => $provider) {
            $status[$id] = array(
                'id'         => $id,
                'label'      => $provider->label(),
                'configured' => $provider->isConfigured(),
            );
        }

        return $status;
    }

    /**
     * The configured paths.
     */
    public function paths(): PlacesPaths
    {
        return $this->paths;
    }

    /**
     * Persist a place and return it as stored.
     */
    public function save(Place $place): Place
    {
        return $this->store->save($place);
    }

    /**
     * Delete a place; false when it was already absent.
     */
    public function delete(int $id): bool
    {
        return $this->store->delete($id);
    }

    /**
     * Resolve a provider by id.
     *
     * @throws InvalidArgumentException When the id is unknown.
     */
    private function provider(string $providerId): PlaceProviderInterface
    {
        $provider = $this->providers[$providerId] ?? null;

        if (null === $provider) {
            throw new InvalidArgumentException('Unknown place provider: ' . $providerId . '.');
        }

        return $provider;
    }

    /**
     * Build a landing for a bucket, or null when it is below the floor.
     */
    private function landing(PlaceLandingKind $kind, PlaceFacetBucket $bucket): ?PlaceLanding
    {
        if (!$this->landingPolicy->admits($bucket->count)) {
            return null;
        }

        $path = PlaceLandingKind::Category === $kind
            ? $this->paths->categoryPath($bucket->value)
            : $this->paths->locationPath($bucket->value);

        return new PlaceLanding($kind, $bucket->value, $bucket->label, $path, $bucket->count);
    }
}
