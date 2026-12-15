<?php

/**
 * An in-memory place store for tool tests.
 *
 * Implements the `PlaceStoreInterface` query contract the way it is written:
 * every filter is applied before the page is taken and `total` counts the whole
 * selection. That is the property `list_places` depends on, so a fake that
 * paged first would let a broken tool pass.
 *
 * It also implements the enrichment reads, because a tool that batches needs
 * the same fake: a fake that returned nothing for `missingCoordinates()` would
 * make every batch test pass vacuously.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceFacets;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;

final class InMemoryPlaceStore implements PlaceStoreInterface, PlaceEnrichmentStoreInterface
{
    /** @var array<int, Place> */
    private array $places = array();

    private int $nextId = 1;

    /** @var list<Place> */
    public array $saved = array();

    /**
     * @param list<Place> $seed
     */
    public function __construct(array $seed = array())
    {
        foreach ($seed as $place) {
            $id                  = $place->id ?? $this->nextId++;
            $this->places[ $id ] = $place;
            $this->nextId        = max($this->nextId, $id + 1);
        }
    }

    public function find(int $id): ?Place
    {
        return $this->places[ $id ] ?? null;
    }

    public function findBySlug(string $slug): ?Place
    {
        foreach ($this->places as $place) {
            if ($place->slug === $slug) {
                return $place;
            }
        }

        return null;
    }

    public function query(PlaceQuery $query): PlaceCollection
    {
        $rows = array();

        foreach ($this->places as $place) {
            if ($this->matches($place, $query)) {
                $rows[] = $place;
            }
        }

        usort(
            $rows,
            static fn (Place $a, Place $b): int => $a->title <=> $b->title
        );

        $total  = count($rows);
        $offset = $query->offset();
        $page   = array_slice($rows, $offset, $query->perPage);

        return new PlaceCollection(array_values($page), $total, $query->page, $query->perPage);
    }

    public function facets(PlaceQuery $query): PlaceFacets
    {
        return new PlaceFacets();
    }

    public function save(Place $place): Place
    {
        $id = $place->id ?? $this->nextId++;

        $stored = null === $place->id ? $this->withId($place, $id) : $place;

        $this->places[ $id ] = $stored;
        $this->nextId        = max($this->nextId, $id + 1);
        $this->saved[]       = $stored;

        return $stored;
    }

    public function delete(int $id): bool
    {
        if (! isset($this->places[ $id ])) {
            return false;
        }

        unset($this->places[ $id ]);

        return true;
    }

    /**
     * Places with no coordinates, lowest id first.
     *
     * Insertion order is the in-memory analogue of `ORDER BY id`: the seeds use
     * sequential ids, so `ksort` applies the same ordering the native store does.
     */
    public function missingCoordinates(int $limit): array
    {
        return $this->candidates(
            static fn (Place $place): bool => null === $place->coordinates,
            $limit
        );
    }

    /**
     * Places missing a Google place id OR a rating, lowest id first.
     */
    public function missingDetails(int $limit): array
    {
        return $this->candidates(
            static fn (Place $place): bool => null === $place->googlePlaceId || null === $place->rating,
            $limit
        );
    }

    /**
     * One place by its Google Places id.
     */
    public function findByGooglePlaceId(string $googlePlaceId): ?Place
    {
        $googlePlaceId = trim($googlePlaceId);

        if ('' === $googlePlaceId) {
            return null;
        }

        foreach ($this->places as $place) {
            if ($place->googlePlaceId === $googlePlaceId) {
                return $place;
            }
        }

        return null;
    }

    /**
     * @param callable(Place): bool $matches Candidate predicate.
     *
     * @return list<Place>
     */
    private function candidates(callable $matches, int $limit): array
    {
        $places = $this->places;
        ksort($places);

        $found = array();

        foreach ($places as $place) {
            if (! $matches($place)) {
                continue;
            }

            $found[] = $place;

            if (count($found) >= max(1, $limit)) {
                break;
            }
        }

        return $found;
    }

    private function matches(Place $place, PlaceQuery $query): bool
    {
        if ('' !== trim($query->search)) {
            $haystack = strtolower($place->title . ' ' . $place->description);

            if (! str_contains($haystack, strtolower(trim($query->search)))) {
                return false;
            }
        }

        if (array() !== $query->types) {
            $slugs = array_map(static fn (PlaceTerm $term): string => $term->slug, $place->categories);

            if (array() === array_intersect($slugs, $query->types)) {
                return false;
            }
        }

        if (array() !== $query->tags) {
            $slugs = array_map(static fn (PlaceTerm $term): string => $term->slug, $place->tags);

            if (array() === array_intersect($slugs, $query->tags)) {
                return false;
            }
        }

        if ($query->featuredOnly && ! $place->featured) {
            return false;
        }

        if (null !== $query->minRating) {
            $rating = null === $place->rating ? 0.0 : $place->rating->value;

            if ($rating < $query->minRating) {
                return false;
            }
        }

        return true;
    }

    private function withId(Place $place, int $id): Place
    {
        return new Place(
            id: $id,
            title: $place->title,
            description: $place->description,
            slug: $place->slug,
            address: $place->address,
            coordinates: $place->coordinates,
            phone: $place->phone,
            email: $place->email,
            website: $place->website,
            socials: $place->socials,
            rating: $place->rating,
            priceLevel: $place->priceLevel,
            hours: $place->hours,
            amenities: $place->amenities,
            gallery: $place->gallery,
            categories: $place->categories,
            locations: $place->locations,
            tags: $place->tags,
            type: $place->type,
            featured: $place->featured,
            views: $place->views,
            reviewsCount: $place->reviewsCount,
            criteria: $place->criteria,
            claimable: $place->claimable,
            claimApproved: $place->claimApproved,
            googlePlaceId: $place->googlePlaceId,
            tripadvisorLocationId: $place->tripadvisorLocationId,
            bookingHotelId: $place->bookingHotelId,
            ubereatsStoreId: $place->ubereatsStoreId,
            legacyId: $place->legacyId,
            createdAt: $place->createdAt,
            updatedAt: $place->updatedAt,
            parentPlaceId: $place->parentPlaceId,
            relationshipType: $place->relationshipType,
            sourceUrl: $place->sourceUrl,
            reviewDistribution: $place->reviewDistribution,
            details: $place->details,
        );
    }
}
