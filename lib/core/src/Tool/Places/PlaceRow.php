<?php

/**
 * Place row assembler — the wire shape the Place tools return.
 *
 * Mirrors the WordPress `get_place` payload key for key, because the slug and
 * the payload are one contract: a model that learned `get_place` on WordPress
 * must see the same fields here. The entity is richer than the row (criteria,
 * claims, provider ids, gallery), so this is a projection, not a serialisation.
 *
 * Empty scalars are rendered as `''` and empty numbers as `0`, matching the
 * reference: a caller that reads `place.phone` unconditionally keeps working.
 *
 * `distance_km` is added only when the caller supplies a distance, because the
 * reference adds it only to a proximity result (rounded to two decimals) and a
 * browse row has no distance to report.
 *
 * The five aggregate keys — `parent_place_id`, `relationship_type`,
 * `source_url`, `review_distribution` and `details` — are an extension: the
 * reference `get_place` payload does not carry them, and every other key still
 * matches it. They are always present so a caller can read the hierarchy and
 * provenance of a record it just created.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Places;

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;

final class PlaceRow
{
    /**
     * @param float|null $distanceKm Distance from the query centre, when there is one.
     *
     * @return array<string, mixed>
     */
    public static function from(Place $place, ?float $distanceKm = null): array
    {
        $types = array_map(static fn (PlaceTerm $term): string => $term->slug, $place->categories);
        $tags  = array_map(static fn (PlaceTerm $term): string => $term->name, $place->tags);

        $hours = array();

        foreach ($place->hours as $entry) {
            $hours[ $entry->day->value ] = self::hours($entry);
        }

        $address = null === $place->address ? null : $place->address->toArray();

        $row = array(
            'id'                 => $place->id,
            'name'               => $place->title,
            'description'        => $place->description,
            'type'               => null !== $place->type && '' !== $place->type ? $place->type : ( $types[0] ?? '' ),
            'tags'               => $tags,
            'address'            => null === $place->address ? '' : $place->address->formatted(),
            'latitude'           => null === $place->coordinates ? 0.0 : $place->coordinates->latitude,
            'longitude'          => null === $place->coordinates ? 0.0 : $place->coordinates->longitude,
            'address_components' => null === $address ? array() : $address,
            'phone'              => (string) ( $place->phone ?? '' ),
            'email'              => (string) ( $place->email ?? '' ),
            'website'            => (string) ( $place->website ?? '' ),
            'rating'             => null === $place->rating ? 0.0 : $place->rating->value,
            'price_level'        => (int) ( $place->priceLevel ?? 0 ),
            'business_hours'     => $hours,
            'amenities'          => array_values($place->amenities),
            'google_place_id'    => (string) ( $place->googlePlaceId ?? '' ),
            'facebook'           => (string) ( $place->socials->facebook ?? '' ),
            'instagram'          => (string) ( $place->socials->instagram ?? '' ),
            'tripadvisor'        => (string) ( $place->socials->tripadvisor ?? '' ),
            'booking'            => (string) ( $place->socials->booking ?? '' ),
            'parent_place_id'     => $place->parentPlaceId,
            'relationship_type'   => (string) ( $place->relationshipType ?? '' ),
            'source_url'          => (string) ( $place->sourceUrl ?? '' ),
            'review_distribution' => null === $place->reviewDistribution ? array() : $place->reviewDistribution->toArray(),
            'details'             => $place->details,
            'created_at'         => null === $place->createdAt ? '' : $place->createdAt->format(\DATE_ATOM),
            'updated_at'         => null === $place->updatedAt ? '' : $place->updatedAt->format(\DATE_ATOM),
        );

        if (null !== $distanceKm) {
            $row['distance_km'] = round($distanceKm, 2);
        }

        return $row;
    }

    private static function hours(OpeningHours $entry): string
    {
        if ($entry->closed) {
            return 'closed';
        }

        return (string) $entry->opens . '-' . (string) $entry->closes;
    }
}
