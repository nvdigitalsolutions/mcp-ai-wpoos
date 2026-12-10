<?php

/**
 * The place aggregate.
 *
 * A place is the unit a directory publishes: a name, where it is, how to reach
 * it, when it is open, what it costs, and how it has been rated. Every field
 * except the title is optional, because a real directory contains thin records
 * — an imported name and an address with no hours — and refusing to represent
 * one forces every adapter to invent defaults, which is how directories acquire
 * facts nobody verified.
 *
 * The entity is `readonly`: a change arrives as a new value and the store
 * decides whether that is an insert or an update. `withProviderIds()` exists
 * because identifier sync is the one mutation a provider performs, and it must
 * not be able to change anything else.
 *
 * This model deliberately does not hold licensed partner content. Tripadvisor
 * reviews, Booking availability and Uber Eats menus belong to their owners; the
 * aggregate stores identifiers and URLs only.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Domain\ValueObject\ReviewDistribution;

final readonly class Place implements \JsonSerializable
{
    /**
     * The relationship vocabulary a parent link may carry.
     *
     * The reference's four values are kept. `contains` and `part_of` mirror
     * schema.org's `containsPlace` / `containedInPlace`; `near` and
     * `recommended_for` are editorial relations with no schema.org counterpart.
     *
     * @var list<string>
     */
    public const RELATIONSHIPS = array('contains', 'near', 'part_of', 'recommended_for');

    /**
     * Detail keys the aggregate models as first-class fields.
     *
     * `details` is the catch-all for facts the aggregate does not model. These
     * five are modelled, so an adapter must not also carry them in `details`:
     * one fact, one authority.
     *
     * @var list<string>
     */
    public const MODELLED_DETAIL_KEYS = array('criteria', 'claimable', 'claim_approved', 'google_url', 'legacy_id');

    /**
     * The relationship to the parent place, when one is set.
     */
    public readonly ?string $relationshipType;

    /**
     * Where the record came from, for provenance and import dedupe.
     */
    public readonly ?string $sourceUrl;
    /**
     * @param int|null                  $id                     Storage id, null before insert.
     * @param string                    $title                  Display name.
     * @param string                    $description            Body HTML; may be empty.
     * @param string|null               $slug                   URL slug.
     * @param PlaceAddress|null         $address                Postal address.
     * @param GeoPoint|null             $coordinates            WGS-84 location.
     * @param string|null               $phone                  Contact phone.
     * @param string|null               $email                  Contact email.
     * @param string|null               $website                Primary website.
     * @param PlaceSocials              $socials                Outbound profiles.
     * @param PlaceRating|null          $rating                 The site's own rating.
     * @param int|null                  $priceLevel             1 (cheap) … 4 (expensive).
     * @param list<OpeningHours>        $hours                  Open days; an absent day is unknown.
     * @param list<string>              $amenities              Features ("Ocean view").
     * @param list<string>              $gallery                Image URLs, hero first.
     * @param list<PlaceTerm>           $categories             "What to do" terms.
     * @param list<PlaceTerm>           $locations              "Where to go" terms.
     * @param list<PlaceTerm>           $tags                   Free-form features.
     * @param string|null               $type                   Free-text type when the taxonomy is sparse.
     * @param bool                      $featured               Editorial promotion.
     * @param int                       $views                  Page views, when the source counts them.
     * @param int                       $reviewsCount           Number of own reviews.
     * @param array<string, float>      $criteria               Per-criterion averages ("food" => 4.5).
     * @param bool                      $claimable              The listing advertises a claim flow.
     * @param bool                      $claimApproved          A claim was approved.
     * @param string|null               $googlePlaceId          Google Places id (the reference's dedupe key).
     * @param string|null               $tripadvisorLocationId  Tripadvisor location id.
     * @param string|null               $bookingHotelId         Booking.com hotel id.
     * @param string|null               $ubereatsStoreId        Uber Eats store UUID.
     * @param int|null                  $legacyId               Id in the source system, for redirects.
     * @param \DateTimeImmutable|null   $createdAt              Creation time.
     * @param \DateTimeImmutable|null   $updatedAt              Last update.
     * @param int|null                  $parentPlaceId          Parent listing, for a hierarchy.
     * @param string|null               $relationshipType       One of `self::RELATIONSHIPS`.
     * @param string|null               $sourceUrl              Provenance URL (http or https).
     * @param ReviewDistribution|null   $reviewDistribution     Per-star review counts.
     * @param array<string, mixed>      $details                Facts the aggregate does not model.
     *
     * @throws \InvalidArgumentException When a required fact is missing or a typed list is malformed.
     */
    public function __construct(
        public ?int $id,
        public string $title,
        public string $description = '',
        public ?string $slug = null,
        public ?PlaceAddress $address = null,
        public ?GeoPoint $coordinates = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $website = null,
        public PlaceSocials $socials = new PlaceSocials(),
        public ?PlaceRating $rating = null,
        public ?int $priceLevel = null,
        public array $hours = array(),
        public array $amenities = array(),
        public array $gallery = array(),
        public array $categories = array(),
        public array $locations = array(),
        public array $tags = array(),
        public ?string $type = null,
        public bool $featured = false,
        public int $views = 0,
        public int $reviewsCount = 0,
        public array $criteria = array(),
        public bool $claimable = false,
        public bool $claimApproved = false,
        public ?string $googlePlaceId = null,
        public ?string $tripadvisorLocationId = null,
        public ?string $bookingHotelId = null,
        public ?string $ubereatsStoreId = null,
        public ?int $legacyId = null,
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $updatedAt = null,
        public ?int $parentPlaceId = null,
        ?string $relationshipType = null,
        ?string $sourceUrl = null,
        public ?ReviewDistribution $reviewDistribution = null,
        public array $details = array(),
    ) {
        if ('' === trim($title)) {
            throw new \InvalidArgumentException('A place must have a title.');
        }

        if (null !== $priceLevel && ($priceLevel < 1 || $priceLevel > 4)) {
            throw new \InvalidArgumentException('A price level must be between 1 and 4.');
        }

        if ($views < 0 || $reviewsCount < 0) {
            throw new \InvalidArgumentException('A view or review count cannot be negative.');
        }

        if (null !== $legacyId && $legacyId < 0) {
            throw new \InvalidArgumentException('A legacy id cannot be negative.');
        }

        self::assertListOf($hours, OpeningHours::class, 'hours');
        self::assertListOf($categories, PlaceTerm::class, 'categories');
        self::assertListOf($locations, PlaceTerm::class, 'locations');
        self::assertListOf($tags, PlaceTerm::class, 'tags');

        foreach ($amenities as $amenity) {
            if (!is_string($amenity) || '' === trim($amenity)) {
                throw new \InvalidArgumentException('Amenities must be non-empty strings.');
            }
        }

        foreach ($gallery as $image) {
            if (!is_string($image) || '' === trim($image)) {
                throw new \InvalidArgumentException('Gallery entries must be non-empty strings.');
            }
        }

        foreach ($criteria as $criterion => $value) {
            if (!is_string($criterion) || !is_numeric($value)) {
                throw new \InvalidArgumentException('Criteria must map a name to a numeric average.');
            }
        }

        self::assertUniqueDays($hours);

        if (null !== $parentPlaceId && $parentPlaceId < 1) {
            throw new \InvalidArgumentException('A parent place id must be a positive integer.');
        }

        $relationshipType       = null === $relationshipType ? null : trim($relationshipType);
        $this->relationshipType = '' === $relationshipType ? null : $relationshipType;

        if (null !== $this->relationshipType && !in_array($this->relationshipType, self::RELATIONSHIPS, true)) {
            throw new \InvalidArgumentException(
                'An unknown place relationship: ' . $this->relationshipType . '.'
            );
        }

        $sourceUrl       = null === $sourceUrl ? null : trim($sourceUrl);
        $this->sourceUrl = '' === $sourceUrl ? null : $sourceUrl;

        if (null !== $this->sourceUrl && !self::isSourceUrl($this->sourceUrl)) {
            throw new \InvalidArgumentException('A source URL must be an absolute http or https URL.');
        }
    }

    /**
     * Whether a string is an absolute http(s) URL fit for provenance.
     *
     * `sameAs` is identity and `isBasedOn` is provenance; this field is the
     * latter, so only a fetchable web address belongs in it.
     */
    public static function isSourceUrl(string $url): bool
    {
        if (false === filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return 'http' === $scheme || 'https' === $scheme;
    }

    /**
     * The detail keys the aggregate does not model.
     *
     * Adapters call this before constructing a place so a modelled fact cannot
     * travel twice: once as a first-class field and once inside the catch-all.
     *
     * @param array<string, mixed> $details Raw detail object.
     *
     * @return array<string, mixed>
     */
    public static function residualDetails(array $details): array
    {
        return array_diff_key($details, array_flip(self::MODELLED_DETAIL_KEYS));
    }

    /**
     * A copy carrying new provider identifiers.
     *
     * Sync is the one mutation a provider performs, and it is scoped to the
     * identifiers so a bug in a partner client cannot rewrite the listing.
     */
    public function withProviderIds(
        ?string $tripadvisorLocationId = null,
        ?string $bookingHotelId = null,
        ?string $ubereatsStoreId = null,
        ?string $googlePlaceId = null,
    ): self {
        return new self(
            $this->id,
            $this->title,
            $this->description,
            $this->slug,
            $this->address,
            $this->coordinates,
            $this->phone,
            $this->email,
            $this->website,
            $this->socials,
            $this->rating,
            $this->priceLevel,
            $this->hours,
            $this->amenities,
            $this->gallery,
            $this->categories,
            $this->locations,
            $this->tags,
            $this->type,
            $this->featured,
            $this->views,
            $this->reviewsCount,
            $this->criteria,
            $this->claimable,
            $this->claimApproved,
            $googlePlaceId ?? $this->googlePlaceId,
            $tripadvisorLocationId ?? $this->tripadvisorLocationId,
            $bookingHotelId ?? $this->bookingHotelId,
            $ubereatsStoreId ?? $this->ubereatsStoreId,
            $this->legacyId,
            $this->createdAt,
            $this->updatedAt,
            $this->parentPlaceId,
            $this->relationshipType,
            $this->sourceUrl,
            $this->reviewDistribution,
            $this->details,
        );
    }

	/**
	 * A copy carrying new outbound profiles.
	 *
	 * A provider that resolves a canonical URL (a Tripadvisor listing, a
	 * Booking.com property, an Uber Eats store) learns a fact about the place
	 * that is not an identifier. `withProviderIds()` is deliberately narrow, so
	 * the URL half of a sync travels through here — the entity stays immutable
	 * and a provider still cannot touch anything but the presence it resolved.
	 */
	public function withSocials(PlaceSocials $socials): self
	{
		return new self(
			$this->id,
			$this->title,
			$this->description,
			$this->slug,
			$this->address,
			$this->coordinates,
			$this->phone,
			$this->email,
			$this->website,
			$socials,
			$this->rating,
			$this->priceLevel,
			$this->hours,
			$this->amenities,
			$this->gallery,
			$this->categories,
			$this->locations,
			$this->tags,
			$this->type,
			$this->featured,
			$this->views,
			$this->reviewsCount,
			$this->criteria,
			$this->claimable,
			$this->claimApproved,
			$this->googlePlaceId,
			$this->tripadvisorLocationId,
			$this->bookingHotelId,
			$this->ubereatsStoreId,
			$this->legacyId,
			$this->createdAt,
			$this->updatedAt,
			$this->parentPlaceId,
			$this->relationshipType,
			$this->sourceUrl,
			$this->reviewDistribution,
			$this->details,
		);
	}

    /**
     * A copy carrying coordinates.
     *
     * Geocoding resolves exactly one fact, so the method resolves exactly one:
     * an enrichment run that could also move the title would be able to make
     * Google's spelling authoritative over the operator's.
     */
    public function withCoordinates(GeoPoint $coordinates): self
    {
        return new self(
            $this->id,
            $this->title,
            $this->description,
            $this->slug,
            $this->address,
            $coordinates,
            $this->phone,
            $this->email,
            $this->website,
            $this->socials,
            $this->rating,
            $this->priceLevel,
            $this->hours,
            $this->amenities,
            $this->gallery,
            $this->categories,
            $this->locations,
            $this->tags,
            $this->type,
            $this->featured,
            $this->views,
            $this->reviewsCount,
            $this->criteria,
            $this->claimable,
            $this->claimApproved,
            $this->googlePlaceId,
            $this->tripadvisorLocationId,
            $this->bookingHotelId,
            $this->ubereatsStoreId,
            $this->legacyId,
            $this->createdAt,
            $this->updatedAt,
            $this->parentPlaceId,
            $this->relationshipType,
            $this->sourceUrl,
            $this->reviewDistribution,
            $this->details,
        );
    }

    /**
     * A copy carrying Google Places facts, filling only the arguments given.
     *
     * Enrichment fills gaps; it never clears a fact. A null argument therefore
     * means "leave what is stored", not "erase it" — which is what lets a
     * batch run over a partially enriched directory without wiping a phone
     * number Google has stopped returning.
     *
     * The method is named for the source rather than the fields because only a
     * Places lookup produces this combination, and a caller reading
     * `withGoogleFacts()` knows which authority the values came from.
     */
    public function withGoogleFacts(
        ?string $googlePlaceId = null,
        ?PlaceRating $rating = null,
        ?string $phone = null,
        ?string $website = null,
        ?int $priceLevel = null,
    ): self {
        if (null !== $priceLevel && ($priceLevel < 1 || $priceLevel > 4)) {
            throw new \InvalidArgumentException('A price level must be between 1 and 4.');
        }

        return new self(
            $this->id,
            $this->title,
            $this->description,
            $this->slug,
            $this->address,
            $this->coordinates,
            null !== $phone && '' !== trim($phone) ? $phone : $this->phone,
            $this->email,
            null !== $website && '' !== trim($website) ? $website : $this->website,
            $this->socials,
            $rating ?? $this->rating,
            $priceLevel ?? $this->priceLevel,
            $this->hours,
            $this->amenities,
            $this->gallery,
            $this->categories,
            $this->locations,
            $this->tags,
            $this->type,
            $this->featured,
            $this->views,
            $this->reviewsCount,
            $this->criteria,
            $this->claimable,
            $this->claimApproved,
            null !== $googlePlaceId && '' !== trim($googlePlaceId) ? $googlePlaceId : $this->googlePlaceId,
            $this->tripadvisorLocationId,
            $this->bookingHotelId,
            $this->ubereatsStoreId,
            $this->legacyId,
            $this->createdAt,
            $this->updatedAt,
            $this->parentPlaceId,
            $this->relationshipType,
            $this->sourceUrl,
            $this->reviewDistribution,
            $this->details,
        );
    }

    /**
     * Whether the place can be mapped.
     */
    public function hasCoordinates(): bool
    {
        return null !== $this->coordinates && !$this->coordinates->isNullIsland();
    }

    /**
     * Whether structured data may emit an `aggregateRating`.
     */
    public function hasEligibleRating(): bool
    {
        return null !== $this->rating && $this->rating->isEligibleForAggregateRating();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'id'                    => $this->id,
            'title'                 => $this->title,
            'slug'                  => $this->slug,
            'description'           => $this->description,
            'address'               => null === $this->address ? null : $this->address->toArray(),
            'coordinates'           => null === $this->coordinates ? null : $this->coordinates->toArray(),
            'phone'                 => $this->phone,
            'email'                 => $this->email,
            'website'               => $this->website,
            'socials'               => $this->socials->toArray(),
            'rating'                => null === $this->rating ? null : $this->rating->toArray(),
            'priceLevel'            => $this->priceLevel,
            'hours'                 => array_map(static fn (OpeningHours $hours): array => $hours->toArray(), $this->hours),
            'amenities'             => $this->amenities,
            'gallery'               => $this->gallery,
            'categories'            => array_map(static fn (PlaceTerm $term): array => $term->toArray(), $this->categories),
            'locations'             => array_map(static fn (PlaceTerm $term): array => $term->toArray(), $this->locations),
            'tags'                  => array_map(static fn (PlaceTerm $term): array => $term->toArray(), $this->tags),
            'type'                  => $this->type,
            'featured'              => $this->featured,
            'views'                 => $this->views,
            'reviewsCount'          => $this->reviewsCount,
            'criteria'              => $this->criteria,
            'claimable'             => $this->claimable,
            'claimApproved'         => $this->claimApproved,
            'googlePlaceId'         => $this->googlePlaceId,
            'tripadvisorLocationId' => $this->tripadvisorLocationId,
            'bookingHotelId'        => $this->bookingHotelId,
            'ubereatsStoreId'       => $this->ubereatsStoreId,
            'legacyId'              => $this->legacyId,
            'createdAt'             => null === $this->createdAt ? null : $this->createdAt->format(\DATE_ATOM),
            'updatedAt'             => null === $this->updatedAt ? null : $this->updatedAt->format(\DATE_ATOM),
            'parentPlaceId'         => $this->parentPlaceId,
            'relationshipType'      => $this->relationshipType,
            'sourceUrl'             => $this->sourceUrl,
            'reviewDistribution'    => null === $this->reviewDistribution ? null : $this->reviewDistribution->toArray(),
            'details'               => $this->details,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param array<array-key, mixed> $values
     * @param class-string            $class
     */
    private static function assertListOf(array $values, string $class, string $field): void
    {
        foreach ($values as $value) {
            if (!$value instanceof $class) {
                throw new \InvalidArgumentException('Every entry in ' . $field . ' must be a ' . $class . '.');
            }
        }
    }

    /**
     * @param list<OpeningHours> $hours
     */
    private static function assertUniqueDays(array $hours): void
    {
        $seen = array();

        foreach ($hours as $entry) {
            $key = $entry->day->value;

            if (isset($seen[$key])) {
                throw new \InvalidArgumentException('Opening hours may not repeat ' . $entry->day->label() . '.');
            }

            $seen[$key] = true;
        }
    }
}
