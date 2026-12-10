<?php

/**
 * One imported or researched listing, normalised for the Place aggregate.
 *
 * The WordPress importer's item schema is the `create_place` argument list: a
 * flat map with `name`, `place_type`, `latitude`, `business_hours`, social
 * links and so on. This class is the single translation from that vocabulary
 * into the aggregate, so `import_places` and `research_place` cannot disagree
 * about what `place_type` means or how `9:00 - 17:00` becomes opening hours.
 *
 * ## Normative choices
 *
 * 1. **A missing name is refused.** The reference counted the item as failed;
 *    so does this mapper, by throwing, so the caller can record the index.
 * 2. **A formatted address line fills `street`.** The aggregate derives the
 *    one-line address from parts; a source that carries only the line still
 *    produces a readable card, and the parts it does carry win on update.
 * 3. **Invalid coordinates are dropped, not zeroed.** `floatval('N/A')` is
 *    `0.0`, which would put the pin in the Gulf of Guinea; an unparseable pair
 *    is treated as absent and the item can still be geocoded.
 * 4. **Opening hours accept the shapes a migration produces** — `"09:00 -
 *    17:00"`, `[open, close]`, `{open, close, closed}`, `"closed"` — and
 *    normalise `9:00`, `9`, `9am` and `5pm` to the domain's 24-hour `HH:MM`.
 * 5. **Unmodelled fields are reported, never silently dropped.**
 *    `hours_text`, `serve_days` and `video` have no aggregate field; the
 *    caller surfaces their names once per run. The five fields the aggregate
 *    gained in §164.195 — `source_url`, `parent_place_id`,
 *    `relationship_type`, `review_distribution` and the `details` bag — are
 *    mapped here, so an import no longer reports them.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Places;

use InvalidArgumentException;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Domain\ValueObject\ReviewDistribution;

final class PlaceDraft
{
    /**
     * Item keys the aggregate has no field for.
     *
     * @var list<string>
     */
    public const UNSUPPORTED = array(
        'hours_text',
        'serve_days',
        'video',
    );

    /** The social keys the aggregate stores. */
    private const SOCIAL_KEYS = array(
        'facebook',
        'instagram',
        'twitter',
        'youtube',
        'tripadvisor',
        'booking',
        'ubereats',
    );

    /**
     * @param array<string, mixed> $values      Normalised values; a key is present only when the item supplied it.
     * @param list<string>         $unsupported Unmodelled keys the item carried.
     */
    private function __construct(
        private readonly array $values,
        private readonly array $unsupported,
    ) {
    }

    /**
     * Normalise one item map.
     *
     * @param array<string, mixed> $item Raw item (CSV row, JSON object or AI result).
     *
     * @throws InvalidArgumentException When the item has no name.
     */
    public static function fromArray(array $item): self
    {
        // A source may put the modelled facts inside the `details` bag, which
        // is where the reference stored them. Lift them first so one item
        // vocabulary covers both spellings.
        $item = self::liftDetails($item);

        $title = self::text($item, 'name');

        if (null === $title) {
            throw new InvalidArgumentException('Missing required field: name.');
        }

        $values = array('title' => $title);

        $description = self::text($item, 'description');
        if (null !== $description) {
            $values['description'] = $description;
        }

        $slug = self::text($item, 'slug');
        if (null !== $slug) {
            $values['slug'] = $slug;
        }

        $parts = array(
            'street'     => self::text($item, 'street'),
            'city'       => self::text($item, 'city'),
            'state'      => self::text($item, 'state'),
            'postalCode' => self::text($item, 'postal_code'),
            'country'    => self::text($item, 'country'),
        );

        if (null === $parts['street']) {
            // A source with one formatted line still has an address; store it
            // as the street part so `formatted()` can render it.
            $parts['street'] = self::text($item, 'address');
        }

        if (array() !== array_filter($parts, static fn (?string $part): bool => null !== $part)) {
            $values['addressParts'] = $parts;
        }

        $latitude  = self::number($item, 'latitude');
        $longitude = self::number($item, 'longitude');

        if (null !== $latitude && null !== $longitude) {
            try {
                $values['coordinates'] = new GeoPoint($latitude, $longitude);
            } catch (InvalidArgumentException) {
                // Out of range or non-finite: treat as absent (see §3).
            }
        }

        foreach (array('phone' => 'phone', 'email' => 'email', 'website' => 'website') as $key => $field) {
            $value = self::text($item, $field);

            if (null !== $value) {
                $values[ $key ] = $value;
            }
        }

        $rating = self::number($item, 'rating');

        if (null !== $rating) {
            $count = self::integer($item, 'reviews_count');

            try {
                $values['rating'] = new PlaceRating(max(0.0, min(5.0, $rating)), max(0, $count ?? 0));
            } catch (InvalidArgumentException) {
                // Unreachable after clamping; keep the item importable anyway.
            }
        }

        $reviewsCount = self::integer($item, 'reviews_count');
        if (null !== $reviewsCount) {
            $values['reviewsCount'] = max(0, $reviewsCount);
        }

        $price = self::integer($item, 'price_level');
        if (null !== $price && $price >= 1 && $price <= 4) {
            $values['priceLevel'] = $price;
        }

        $hours = self::hours($item['business_hours'] ?? null);
        if (array() !== $hours) {
            $values['hours'] = $hours;
        }

        $amenities = self::listOf($item['amenities'] ?? null);
        if (array() !== $amenities) {
            $values['amenities'] = $amenities;
        }

        $gallery = self::listOf($item['gallery'] ?? null);

        foreach (array('images', 'image_url', 'image') as $key) {
            if (isset($item[ $key ])) {
                $gallery = array_merge($gallery, self::listOf($item[ $key ]));
            }
        }

        $gallery = array_values(array_unique($gallery));
        if (array() !== $gallery) {
            $values['gallery'] = $gallery;
        }

        $categories = self::terms(self::listOf($item['place_type'] ?? $item['place_types'] ?? null));
        if (array() !== $categories) {
            $values['categories'] = $categories;
        }

        $locations = self::terms(self::listOf($item['location'] ?? $item['locations'] ?? null));
        if (array() !== $locations) {
            $values['locations'] = $locations;
        }

        $tags = self::terms(self::listOf($item['tags'] ?? null));
        if (array() !== $tags) {
            $values['tags'] = $tags;
        }

        $type = self::text($item, 'type');
        if (null !== $type) {
            $values['type'] = $type;
        }

        foreach (array('featured', 'claimable', 'claim_approved', 'views') as $key) {
            if (! array_key_exists($key, $item)) {
                continue;
            }

            if ('views' === $key) {
                $views = self::integer($item, 'views');

                if (null !== $views) {
                    $values['views'] = max(0, $views);
                }

                continue;
            }

            $values[ 'claim_approved' === $key ? 'claimApproved' : $key ] = self::boolean($item[ $key ]);
        }

        $socials = array();

        foreach (self::SOCIAL_KEYS as $key) {
            $value = self::text($item, $key);

            if (null !== $value) {
                $socials[ $key ] = $value;
            }
        }

        $google = self::text($item, 'google_url');
        if (null !== $google) {
            $socials['google'] = $google;
        }

        if (array() !== $socials) {
            $values['socials'] = $socials;
        }

        $ids = array(
            'googlePlaceId'         => self::text($item, 'google_place_id'),
            'tripadvisorLocationId' => self::text($item, 'tripadvisor_location_id'),
            'bookingHotelId'        => self::text($item, 'booking_hotel_id'),
            'ubereatsStoreId'       => self::text($item, 'ubereats_store_id'),
        );

        foreach ($ids as $key => $value) {
            if (null !== $value) {
                $values[ $key ] = $value;
            }
        }

        $legacyId = self::integer($item, 'legacy_id');
        if (null !== $legacyId && $legacyId >= 0) {
            $values['legacyId'] = $legacyId;
        }

        $criteria = self::numericMap($item['criteria'] ?? null);
        if (array() !== $criteria) {
            $values['criteria'] = $criteria;
        }

        $parentPlaceId = self::integer($item, 'parent_place_id');

        if (null !== $parentPlaceId && $parentPlaceId > 0) {
            $values['parentPlaceId'] = $parentPlaceId;
        }

        $relationship = self::text($item, 'relationship_type');

        if (null !== $relationship) {
            $relationship = strtolower($relationship);

            if (in_array($relationship, Place::RELATIONSHIPS, true)) {
                $values['relationshipType'] = $relationship;
            }
        }

        $sourceUrl = self::text($item, 'source_url');

        if (null !== $sourceUrl && Place::isSourceUrl($sourceUrl)) {
            $values['sourceUrl'] = $sourceUrl;
        }

        $distribution = self::reviewDistribution($item['review_distribution'] ?? null);

        if (null !== $distribution) {
            $values['reviewDistribution'] = $distribution;
        }

        $details = $item['details'] ?? null;

        if (is_array($details)) {
            $residual = Place::residualDetails($details);

            if (array() !== $residual) {
                $values['details'] = $residual;
            }
        }

        $unsupported = array();

        foreach (self::UNSUPPORTED as $key) {
            if (array_key_exists($key, $item)) {
                $unsupported[] = $key;
            }
        }

        return new self($values, $unsupported);
    }

    /**
     * Unmodelled keys this item carried.
     *
     * @return list<string>
     */
    public function unsupported(): array
    {
        return $this->unsupported;
    }

    /**
     * Fold the aggregate-modelled keys out of a `details` bag.
     *
     * A tool caller may put `criteria`, `claimable`, `claim_approved`,
     * `google_url` or `legacy_id` inside `details`, which is where the
     * reference stored them. The first-class argument wins; the bag fills the
     * gap. The returned `details` is always the residual, so a fact never
     * travels twice.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return array<string, mixed>
     */
    public static function liftDetails(array $arguments): array
    {
        $details = $arguments['details'] ?? null;

        if (! is_array($details)) {
            return $arguments;
        }

        $modelled = array_intersect_key($details, array_flip(Place::MODELLED_DETAIL_KEYS));

        foreach (array_keys($modelled) as $key) {
            if (! array_key_exists($key, $arguments)) {
                $arguments[ $key ] = $modelled[ $key ];
            }
        }

        $arguments['details'] = Place::residualDetails($details);

        return $arguments;
    }

    /**
     * Parse the reference's `business_hours` shapes into opening-hour values.
     *
     * Shared by import, create and update so the three cannot disagree about
     * what `"9:00 - 17:00"`, `[open, close]` or `"closed"` means.
     *
     * @return list<OpeningHours>
     */
    public static function openingHours(mixed $value): array
    {
        return self::hours($value);
    }

    /**
     * A string-or-list value as a unique list of non-empty strings.
     *
     * @return list<string>
     */
    public static function stringList(mixed $value): array
    {
        return self::listOf($value);
    }

    /**
     * A category, location or tag value as a list of terms.
     *
     * @return list<PlaceTerm>
     */
    public static function termsFromValue(mixed $value): array
    {
        return self::terms(self::listOf($value));
    }

    /**
     * The Google place id, when the item carried one.
     */
    public function googlePlaceId(): ?string
    {
        return isset($this->values['googlePlaceId']) ? (string) $this->values['googlePlaceId'] : null;
    }

    /**
     * The display name.
     */
    public function title(): string
    {
        return (string) $this->values['title'];
    }

    /**
     * The city, when the item carried one.
     */
    public function city(): ?string
    {
        return isset($this->values['addressParts']['city']) ? (string) $this->values['addressParts']['city'] : null;
    }

    /**
     * Supplied coordinates, when the item carried a valid pair.
     */
    public function coordinates(): ?GeoPoint
    {
        return isset($this->values['coordinates']) ? $this->values['coordinates'] : null;
    }

    /**
     * The geocoding query for this item: name plus whichever address parts it carried.
     *
     * A part already present in the name is not repeated (`Rick's Cafe, Negril`
     * rather than `Rick's Cafe Negril, Negril`).
     */
    public function addressQuery(): string
    {
        $query = $this->title();
        $lower = strtolower($query);
        $parts = $this->values['addressParts'] ?? array();

        foreach (array('city', 'state', 'country') as $key) {
            $part = $parts[ $key ] ?? null;

            if (null === $part) {
                continue;
            }

            $needle = strtolower((string) $part);

            if (str_contains($lower, $needle)) {
                continue;
            }

            $query .= ', ' . $part;
            $lower .= ', ' . $needle;
        }

        return $query;
    }

    /**
     * Build a new listing.
     *
     * @param GeoPoint|null $geocoded Coordinates resolved after mapping, when any.
     */
    public function create(?GeoPoint $geocoded = null): Place
    {
        return new Place(
            id: null,
            title: $this->title(),
            description: (string) ( $this->values['description'] ?? '' ),
            slug: $this->values['slug'] ?? null,
            address: $this->address(null),
            coordinates: $geocoded ?? $this->coordinates(),
            phone: $this->values['phone'] ?? null,
            email: $this->values['email'] ?? null,
            website: $this->values['website'] ?? null,
            socials: $this->socials(null),
            rating: $this->values['rating'] ?? null,
            priceLevel: $this->values['priceLevel'] ?? null,
            hours: $this->values['hours'] ?? array(),
            amenities: $this->values['amenities'] ?? array(),
            gallery: $this->values['gallery'] ?? array(),
            categories: $this->values['categories'] ?? array(),
            locations: $this->values['locations'] ?? array(),
            tags: $this->values['tags'] ?? array(),
            type: $this->values['type'] ?? null,
            featured: $this->values['featured'] ?? false,
            views: $this->values['views'] ?? 0,
            reviewsCount: $this->values['reviewsCount'] ?? 0,
            criteria: $this->values['criteria'] ?? array(),
            claimable: $this->values['claimable'] ?? false,
            claimApproved: $this->values['claimApproved'] ?? false,
            googlePlaceId: $this->values['googlePlaceId'] ?? null,
            tripadvisorLocationId: $this->values['tripadvisorLocationId'] ?? null,
            bookingHotelId: $this->values['bookingHotelId'] ?? null,
            ubereatsStoreId: $this->values['ubereatsStoreId'] ?? null,
            legacyId: $this->values['legacyId'] ?? null,
            parentPlaceId: $this->values['parentPlaceId'] ?? null,
            relationshipType: $this->values['relationshipType'] ?? null,
            sourceUrl: $this->values['sourceUrl'] ?? null,
            reviewDistribution: $this->values['reviewDistribution'] ?? null,
            details: $this->values['details'] ?? array(),
        );
    }

    /**
     * Merge this draft onto a stored listing.
     *
     * A supplied key replaces; an absent key keeps the stored value. Address
     * parts merge individually, so a source that carries only a street line
     * does not erase the city a previous import resolved.
     *
     * @param GeoPoint|null $geocoded Coordinates resolved after mapping, when any.
     */
    public function applyTo(Place $existing, ?GeoPoint $geocoded = null): Place
    {
        return new Place(
            id: $existing->id,
            title: $this->title(),
            description: (string) ( $this->values['description'] ?? $existing->description ),
            slug: $this->values['slug'] ?? $existing->slug,
            address: $this->address($existing->address),
            coordinates: $geocoded ?? ( $this->values['coordinates'] ?? $existing->coordinates ),
            phone: $this->values['phone'] ?? $existing->phone,
            email: $this->values['email'] ?? $existing->email,
            website: $this->values['website'] ?? $existing->website,
            socials: $this->socials($existing->socials),
            rating: $this->values['rating'] ?? $existing->rating,
            priceLevel: $this->values['priceLevel'] ?? $existing->priceLevel,
            hours: $this->values['hours'] ?? $existing->hours,
            amenities: $this->values['amenities'] ?? $existing->amenities,
            gallery: $this->values['gallery'] ?? $existing->gallery,
            categories: $this->values['categories'] ?? $existing->categories,
            locations: $this->values['locations'] ?? $existing->locations,
            tags: $this->values['tags'] ?? $existing->tags,
            type: $this->values['type'] ?? $existing->type,
            featured: $this->values['featured'] ?? $existing->featured,
            views: $this->values['views'] ?? $existing->views,
            reviewsCount: $this->values['reviewsCount'] ?? $existing->reviewsCount,
            criteria: array() !== ( $this->values['criteria'] ?? array() )
                ? array_merge($existing->criteria, $this->values['criteria'])
                : $existing->criteria,
            claimable: $this->values['claimable'] ?? $existing->claimable,
            claimApproved: $this->values['claimApproved'] ?? $existing->claimApproved,
            googlePlaceId: $this->values['googlePlaceId'] ?? $existing->googlePlaceId,
            tripadvisorLocationId: $this->values['tripadvisorLocationId'] ?? $existing->tripadvisorLocationId,
            bookingHotelId: $this->values['bookingHotelId'] ?? $existing->bookingHotelId,
            ubereatsStoreId: $this->values['ubereatsStoreId'] ?? $existing->ubereatsStoreId,
            legacyId: $this->values['legacyId'] ?? $existing->legacyId,
            createdAt: $existing->createdAt,
            updatedAt: $existing->updatedAt,
            parentPlaceId: $this->values['parentPlaceId'] ?? $existing->parentPlaceId,
            relationshipType: $this->values['relationshipType'] ?? $existing->relationshipType,
            sourceUrl: $this->values['sourceUrl'] ?? $existing->sourceUrl,
            reviewDistribution: $this->values['reviewDistribution'] ?? $existing->reviewDistribution,
            details: array() !== ( $this->values['details'] ?? array() )
                ? array_merge($existing->details, $this->values['details'])
                : $existing->details,
        );
    }

    /**
     * The address for a create (null base) or an update (merged parts).
     */
    private function address(?PlaceAddress $base): ?PlaceAddress
    {
        $parts = $this->values['addressParts'] ?? array();

        if (array() === $parts && null === $base) {
            return null;
        }

        $address = new PlaceAddress(
            street: $parts['street'] ?? $base?->street,
            city: $parts['city'] ?? $base?->city,
            state: $parts['state'] ?? $base?->state,
            postalCode: $parts['postalCode'] ?? $base?->postalCode,
            country: $parts['country'] ?? $base?->country,
        );

        return $address->isEmpty() ? null : $address;
    }

    /**
     * Social links for a create (empty base) or an update (merged links).
     */
    private function socials(?PlaceSocials $base): PlaceSocials
    {
        $links = $this->values['socials'] ?? array();

        if (array() === $links && null !== $base) {
            return $base;
        }

        return new PlaceSocials(
            facebook: $links['facebook'] ?? $base?->facebook,
            instagram: $links['instagram'] ?? $base?->instagram,
            twitter: $links['twitter'] ?? $base?->twitter,
            youtube: $links['youtube'] ?? $base?->youtube,
            tripadvisor: $links['tripadvisor'] ?? $base?->tripadvisor,
            google: $links['google'] ?? $base?->google,
            booking: $links['booking'] ?? $base?->booking,
            ubereats: $links['ubereats'] ?? $base?->ubereats,
        );
    }

    /**
     * Parse the shapes a migrated `business_hours` value takes.
     *
     * @return list<OpeningHours>
     */
    public static function hours(mixed $raw): array
    {
        if (! is_array($raw)) {
            return array();
        }

        $entries = $raw;

        if (! array_is_list($raw)) {
            $entries = array();

            foreach ($raw as $day => $value) {
                $entries[] = array('day' => $day, 'value' => $value);
            }
        }

        $hours = array();

        foreach ($entries as $entry) {
            $day = null;

            if (is_array($entry) && isset($entry['day'])) {
                $day = self::day($entry['day']);
            }

            if (null === $day) {
                continue;
            }

            $parsed = self::oneDay($day, is_array($entry) && array_key_exists('value', $entry) ? $entry['value'] : $entry);

            if (null !== $parsed) {
                $hours[ $day->value ] = $parsed;
            }
        }

        return array_values($hours);
    }

    /**
     * One day's value → OpeningHours, or null when it cannot be read.
     */
    private static function oneDay(DayOfWeek $day, mixed $value): ?OpeningHours
    {
        if (is_string($value)) {
            $value = trim($value);

            if ('' === $value || in_array(strtolower($value), array('closed', 'off', 'shut', '-'), true)) {
                return OpeningHours::closed($day);
            }

            $parts = preg_split('/\s*(?:-|–|—|\bto\b)\s*/i', $value);

            if (is_array($parts) && 2 === count($parts)) {
                return self::range($day, $parts[0], $parts[1]);
            }

            return null;
        }

        if (! is_array($value)) {
            return null;
        }

        if (! empty($value['closed'])) {
            return OpeningHours::closed($day);
        }

        $opens  = $value['open'] ?? $value['opens'] ?? $value['from'] ?? ( $value[0] ?? null );
        $closes = $value['close'] ?? $value['closes'] ?? $value['to'] ?? ( $value[1] ?? null );

        if (null === $opens || null === $closes) {
            return null;
        }

        return self::range($day, (string) $opens, (string) $closes);
    }

    /**
     * A normalised open/close pair, or null when either time is unreadable.
     */
    private static function range(DayOfWeek $day, string $opens, string $closes): ?OpeningHours
    {
        $opens  = self::clock($opens);
        $closes = self::clock($closes);

        if (null === $opens || null === $closes) {
            return null;
        }

        try {
            return new OpeningHours($day, $opens, $closes);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * A time as 24-hour `HH:MM`.
     *
     * Accepts `9`, `9:00`, `09:00`, `9am`, `5 pm` and `17:30`. Anything else is
     * refused rather than guessed.
     */
    public static function clock(string $value): ?string
    {
        $value = strtolower(trim($value));

        if (1 !== preg_match('/^(\d{1,2})(?::(\d{2}))?\s*(am|pm)?$/', $value, $m)) {
            return null;
        }

        $hour   = (int) $m[1];
        $minute = isset($m[2]) && '' !== $m[2] ? (int) $m[2] : 0;
        $meridiem = $m[3] ?? '';

        if ('pm' === $meridiem && $hour < 12) {
            $hour += 12;
        }

        if ('am' === $meridiem && 12 === $hour) {
            $hour = 0;
        }

        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    private static function day(mixed $value): ?DayOfWeek
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        // A migration often carries a three-letter abbreviation.
        $value = match ($value) {
            'mon' => 'monday',
            'tue', 'tues' => 'tuesday',
            'wed' => 'wednesday',
            'thu', 'thur', 'thurs' => 'thursday',
            'fri' => 'friday',
            'sat' => 'saturday',
            'sun' => 'sunday',
            default => $value,
        };

        return DayOfWeek::tryFrom($value);
    }

    /**
     * A scalar as a trimmed string, or null when absent or blank.
     *
     * @param array<string, mixed> $item Item map.
     */
    private static function text(array $item, string $key): ?string
    {
        if (! array_key_exists($key, $item) || ! is_scalar($item[ $key ])) {
            return null;
        }

        $value = trim((string) $item[ $key ]);

        return '' === $value ? null : $value;
    }

    /**
     * A numeric item value, or null when absent or not numeric.
     *
     * @param array<string, mixed> $item Item map.
     */
    private static function number(array $item, string $key): ?float
    {
        if (! isset($item[ $key ]) || ! is_numeric($item[ $key ])) {
            return null;
        }

        return is_finite((float) $item[ $key ]) ? (float) $item[ $key ] : null;
    }

    /**
     * An integer item value, or null.
     *
     * @param array<string, mixed> $item Item map.
     */
    private static function integer(array $item, string $key): ?int
    {
        $value = self::number($item, $key);

        return null === $value ? null : (int) $value;
    }

    /**
     * A boolean from the shapes a CSV carries (`1`, `true`, `yes`).
     */
    private static function boolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) $value;
    }

    /**
     * A string-or-list value as a unique list of non-empty strings.
     *
     * @return list<string>
     */
    private static function listOf(mixed $value): array
    {
        if (null === $value) {
            return array();
        }

        $items = is_array($value) ? $value : preg_split('/[,;|]/', (string) $value);

        if (! is_array($items)) {
            return array();
        }

        $list = array();

        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }

            $item = trim((string) $item);

            if ('' !== $item && ! in_array($item, $list, true)) {
                $list[] = $item;
            }
        }

        return $list;
    }

    /**
     * @param list<string> $names Term names.
     *
     * @return list<PlaceTerm>
     */
    private static function terms(array $names): array
    {
        $terms = array();

        foreach ($names as $name) {
            $slug = self::termSlug($name);

            if ('' === $slug) {
                continue;
            }

            $terms[] = new PlaceTerm(0, ucwords(str_replace(array('_', '-'), ' ', $name)), $slug);
        }

        return $terms;
    }

    private static function termSlug(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);

        return null === $slug ? '' : trim($slug, '-');
    }

    /**
     * Normalise a per-star distribution.
     *
     * A JSON-object string is accepted because the migration feed stores one; a
     * list is refused by the value object (its direction is undocumented), and
     * the item stays importable with the ambiguous count dropped.
     */
    private static function reviewDistribution(mixed $value): ?ReviewDistribution
    {
        try {
            return ReviewDistribution::fromValue($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return array<string, float>
     */
    private static function numericMap(mixed $value): array
    {
        if (! is_array($value) || array_is_list($value)) {
            return array();
        }

        $map = array();

        foreach ($value as $key => $entry) {
            if (is_string($key) && is_numeric($entry)) {
                $map[ $key ] = (float) $entry;
            }
        }

        return $map;
    }
}
