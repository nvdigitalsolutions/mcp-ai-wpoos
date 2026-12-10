<?php

/**
 * Update one existing place.
 *
 * Port of `WP_MCP_AI_Tool_Update_Place` (Proposal 164 §164.195). The reference
 * declared most of its parameters and then ignored them: its meta map covered
 * address, coordinates, contact, rating, price, hours and amenities, so
 * `twitter`, `youtube`, `gallery`, `featured`, `tags` and `location` were
 * accepted and dropped. This port honours every field it declares.
 *
 * ## Partial-update contract
 *
 * Omitted fields keep their stored value; an explicit `null` clears a nullable
 * field; an empty list clears a term or collection. That is the standard PATCH
 * reading (absent ≠ null), and it is why the tool does not route through
 * `PlaceDraft::applyTo()`: a draft treats an empty collection as absent, which
 * would make clearing impossible.
 *
 * ## Corrections recorded in §164.195
 *
 * 1. **Declared fields are applied.** The reference's silent drops are gone.
 * 2. **Coordinates are all-or-nothing**, and `null` for both clears them.
 * 3. **A parent must exist and cannot be self.** Detaching a parent clears a
 *    relationship that would otherwise be meaningless.
 * 4. **`source_url` must be an absolute http(s) URL**, and an invalid email is
 *    refused rather than silently emptied.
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
use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\ReviewDistribution;
use Nvoos\Core\Tool\AbstractTool;

final class UpdatePlaceTool extends AbstractTool
{
    private const MAX_NAME_LENGTH = 200;

    /**
     * Reference arguments this runtime cannot honour.
     *
     * @var list<string>
     */
    private const UNSUPPORTED = array('hours_text', 'serve_days', 'video');

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'update_place';
    }

    public function getName(): string
    {
        return 'Update Place';
    }

    public function getDescription(): string
    {
        return 'Updates an existing place. Only supplied fields change; an explicit null clears a nullable field and an empty list clears a term or collection. Coordinates are all-or-nothing, and a parent_place_id must name an existing place.';
    }

    public function getRequiredCapability(): string
    {
        return 'edit_posts';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'place_id'            => array(
                    'type'        => 'integer',
                    'description' => 'Place ID to update (required).',
                    'minimum'     => 1,
                ),
                'name'                => array(
                    'type'        => 'string',
                    'description' => 'New place name. Cannot be cleared.',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_NAME_LENGTH,
                ),
                'description'         => array('type' => 'string', 'description' => 'New description; an empty string clears it.'),
                'slug'                => array('type' => 'string', 'description' => 'New URL slug. An empty value keeps the stored slug.'),
                'place_type'          => array(
                    'type'        => array('string', 'array'),
                    'description' => 'Replacement category slug(s); an empty value clears the axis.',
                    'items'       => array('type' => 'string'),
                ),
                'location'            => array(
                    'type'        => array('string', 'array'),
                    'description' => 'Replacement location term(s); an empty value clears the axis.',
                    'items'       => array('type' => 'string'),
                ),
                'tags'                => array(
                    'type'        => 'array',
                    'description' => 'Replacement tag slugs; an empty list clears the axis.',
                    'items'       => array('type' => 'string'),
                ),
                'address'             => array('type' => 'string', 'description' => 'New formatted address line; fills the street part.'),
                'street'              => array('type' => 'string', 'description' => 'New street component.'),
                'city'                => array('type' => 'string', 'description' => 'New city.'),
                'state'               => array('type' => 'string', 'description' => 'New state or province.'),
                'country'             => array('type' => 'string', 'description' => 'New country.'),
                'postal_code'         => array('type' => 'string', 'description' => 'New postal or ZIP code.'),
                'latitude'            => array(
                    'type'        => 'number',
                    'description' => 'New latitude; null with longitude clears the pair. Requires longitude.',
                    'minimum'     => -90,
                    'maximum'     => 90,
                ),
                'longitude'           => array(
                    'type'        => 'number',
                    'description' => 'New longitude; null with latitude clears the pair. Requires latitude.',
                    'minimum'     => -180,
                    'maximum'     => 180,
                ),
                'phone'               => array('type' => 'string', 'description' => 'New phone; null clears it.'),
                'email'               => array('type' => 'string', 'format' => 'email', 'description' => 'New email; null clears it.'),
                'website'             => array('type' => 'string', 'format' => 'uri', 'description' => 'New website; null clears it.'),
                'rating'              => array(
                    'type'        => 'number',
                    'description' => 'New site rating, 0 to 5; null clears it.',
                    'minimum'     => 0,
                    'maximum'     => 5,
                ),
                'reviews_count'       => array(
                    'type'        => 'integer',
                    'description' => 'New review count.',
                    'minimum'     => 0,
                ),
                'price_level'         => array(
                    'type'        => 'integer',
                    'description' => 'New price tier, 1 to 4; null clears it.',
                    'minimum'     => 1,
                    'maximum'     => 4,
                ),
                'business_hours'      => array(
                    'type'        => 'object',
                    'description' => 'Replacement hours by day; an empty object clears them.',
                    'properties'  => array(
                        'monday'    => array('type' => 'string'),
                        'tuesday'   => array('type' => 'string'),
                        'wednesday' => array('type' => 'string'),
                        'thursday'  => array('type' => 'string'),
                        'friday'    => array('type' => 'string'),
                        'saturday'  => array('type' => 'string'),
                        'sunday'    => array('type' => 'string'),
                    ),
                ),
                'amenities'           => array(
                    'type'        => 'array',
                    'description' => 'Replacement amenity labels; an empty list clears them.',
                    'items'       => array('type' => 'string'),
                ),
                'gallery'             => array(
                    'type'        => 'array',
                    'description' => 'Replacement gallery URLs; an empty list clears them.',
                    'items'       => array('type' => 'string'),
                ),
                'twitter'             => array('type' => 'string', 'format' => 'uri', 'description' => 'New Twitter/X URL; null clears it.'),
                'youtube'             => array('type' => 'string', 'format' => 'uri', 'description' => 'New YouTube URL; null clears it.'),
                'facebook'            => array('type' => 'string', 'format' => 'uri', 'description' => 'New Facebook URL; null clears it.'),
                'instagram'           => array('type' => 'string', 'format' => 'uri', 'description' => 'New Instagram URL; null clears it.'),
                'tripadvisor'         => array('type' => 'string', 'format' => 'uri', 'description' => 'New Tripadvisor URL; null clears it.'),
                'booking'             => array('type' => 'string', 'format' => 'uri', 'description' => 'New Booking.com URL; null clears it.'),
                'google_url'          => array('type' => 'string', 'format' => 'uri', 'description' => 'New Google Maps URL; null clears it.'),
                'featured'            => array('type' => 'boolean', 'description' => 'New featured flag.'),
                'views'               => array('type' => 'integer', 'description' => 'New view counter.', 'minimum' => 0),
                'review_distribution' => array(
                    'type'                 => 'object',
                    'description'          => 'New per-star counts keyed 1-5; null clears them. A list is rejected.',
                    'additionalProperties' => array('type' => 'integer', 'minimum' => 0),
                ),
                'criteria'            => array(
                    'type'        => 'object',
                    'description' => 'Criterion averages to merge (food: 4.5).',
                ),
                'claimable'           => array('type' => 'boolean', 'description' => 'New claimable flag.'),
                'claim_approved'      => array('type' => 'boolean', 'description' => 'New claim-approved flag.'),
                'legacy_id'           => array('type' => 'integer', 'description' => 'New source CMS id; null clears it.', 'minimum' => 0),
                'google_place_id'     => array('type' => 'string', 'description' => 'New Google Places id; null clears it.'),
                'details'             => array(
                    'type'        => 'object',
                    'description' => 'Detail facts to merge; null clears the bag. Modelled keys inside it are lifted to their first-class fields.',
                ),
                'parent_place_id'     => array(
                    'type'        => 'integer',
                    'description' => 'New parent place id; null or 0 detaches the place.',
                    'minimum'     => 0,
                ),
                'relationship_type'   => array(
                    'type'        => 'string',
                    'description' => 'New relationship to the parent; null clears it. Requires a parent after the update.',
                    'enum'        => Place::RELATIONSHIPS,
                ),
                'source_url'          => array(
                    'type'        => 'string',
                    'format'      => 'uri',
                    'description' => 'New provenance URL (http or https); null clears it.',
                ),
                'hours_text'          => array('type' => 'string', 'description' => 'Declared for parity; not supported on this runtime.'),
                'serve_days'          => array('type' => 'string', 'description' => 'Declared for parity; not supported on this runtime.'),
                'video'               => array('type' => 'string', 'format' => 'uri', 'description' => 'Declared for parity; not supported on this runtime. Put it in details instead.'),
            ),
            'required'             => array('place_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $placeId = $this->intParam($arguments, 'place_id');

        if ($placeId <= 0) {
            return $this->errors->validationFailed(
                'Place ID is required.',
                array('place_id' => array('Provide the place ID to update.'))
            );
        }

        $refused = array();

        foreach (self::UNSUPPORTED as $key) {
            if (self::provided($arguments, $key)) {
                $refused[] = $key;
            }
        }

        if (array() !== $refused) {
            return $this->errors->create(
                'unsupported_parameter',
                sprintf(
                    'The parameter(s) %s are not available on this runtime. Put unmodelled facts in the details object.',
                    implode(', ', $refused)
                ),
                array('status' => 422, 'unsupported' => $refused)
            );
        }

        $existing = $this->places->get($placeId);

        if (null === $existing) {
            return $this->errors->notFound('Place not found.');
        }

        $arguments = PlaceDraft::liftDetails($arguments);

        if (array_key_exists('name', $arguments)) {
            $name = is_scalar($arguments['name']) ? trim((string) $arguments['name']) : '';

            if ('' === $name) {
                return $this->errors->validationFailed(
                    'Place name cannot be cleared.',
                    array('name' => array('Provide a non-empty name.'))
                );
            }

            if (strlen($name) > self::MAX_NAME_LENGTH) {
                return $this->errors->validationFailed(
                    sprintf('Place name must be at most %d characters.', self::MAX_NAME_LENGTH),
                    array('name' => array('Shorten the name.'))
                );
            }
        }

        if (
            array_key_exists('description', $arguments)
            && null !== $arguments['description']
            && !is_scalar($arguments['description'])
        ) {
            return $this->errors->validationFailed(
                'The description must be a string.',
                array('description' => array('Use a string; send an empty string to clear it.'))
            );
        }

        $coordinates        = $existing->coordinates;
        $coordinatesChanged = false;
        $hasLatitude        = array_key_exists('latitude', $arguments);
        $hasLongitude       = array_key_exists('longitude', $arguments);

        if ($hasLatitude !== $hasLongitude) {
            return $this->errors->validationFailed(
                'A place needs both latitude and longitude, or neither.',
                array(
                    'latitude'  => array('Give both coordinates, or neither.'),
                    'longitude' => array('Give both coordinates, or neither.'),
                )
            );
        }

        if ($hasLatitude && $hasLongitude) {
            $latitude  = self::provided($arguments, 'latitude');
            $longitude = self::provided($arguments, 'longitude');

            if ($latitude !== $longitude) {
                return $this->errors->validationFailed(
                    'A place needs both latitude and longitude, or neither.',
                    array(
                        'latitude'  => array('Give both coordinates, or neither.'),
                        'longitude' => array('Give both coordinates, or neither.'),
                    )
                );
            }

            if (! $latitude) {
                $coordinates = null;
            } elseif (!is_numeric($arguments['latitude']) || !is_numeric($arguments['longitude'])) {
                return $this->errors->validationFailed(
                    'Latitude and longitude must be numbers.',
                    array('latitude' => array('Use a decimal degree value.'))
                );
            } else {
                try {
                    $coordinates = new GeoPoint((float) $arguments['latitude'], (float) $arguments['longitude']);
                } catch (InvalidArgumentException $e) {
                    return $this->errors->validationFailed($e->getMessage());
                }
            }

            $coordinatesChanged = true;
        }

        $parentId = $existing->parentPlaceId;

        if (array_key_exists('parent_place_id', $arguments)) {
            $raw = $arguments['parent_place_id'];

            if (null === $raw || '' === $raw || (is_numeric($raw) && (int) $raw <= 0)) {
                $parentId = null;
            } elseif (!is_numeric($raw)) {
                return $this->errors->validationFailed(
                    'parent_place_id must be a place id.',
                    array('parent_place_id' => array('Use the id of an existing place, or null to detach.'))
                );
            } else {
                $parentId = (int) $raw;

                if ($parentId === $placeId) {
                    return $this->errors->validationFailed(
                        'A place cannot be its own parent.',
                        array('parent_place_id' => array('Use the id of another place.'))
                    );
                }

                if (null === $this->places->get($parentId)) {
                    return $this->errors->validationFailed(
                        'The parent place does not exist.',
                        array('parent_place_id' => array('Use the id of an existing place.'))
                    );
                }
            }
        }

        $relationshipProvided = array_key_exists('relationship_type', $arguments);
        $relationship         = $existing->relationshipType;

        if ($relationshipProvided) {
            $raw = $arguments['relationship_type'];

            if (null === $raw || '' === $raw) {
                $relationship = null;
            } else {
                $candidate = strtolower(trim((string) $raw));

                if (!in_array($candidate, Place::RELATIONSHIPS, true)) {
                    return $this->errors->validationFailed(
                        sprintf('"%s" is not a supported relationship.', $candidate),
                        array('relationship_type' => array('Choose contains, near, part_of or recommended_for.'))
                    );
                }

                $relationship = $candidate;
            }
        }

        if (null === $parentId) {
            if ($relationshipProvided && null !== $relationship) {
                return $this->errors->validationFailed(
                    'A relationship_type needs a parent_place_id.',
                    array('relationship_type' => array('Give a parent place, or clear the relationship.'))
                );
            }

            // A detached place cannot keep a relationship to the parent it no
            // longer has.
            $relationship = null;
        }

        $sourceUrl = $existing->sourceUrl;

        if (array_key_exists('source_url', $arguments)) {
            $raw = $arguments['source_url'];

            if (null === $raw || '' === $raw) {
                $sourceUrl = null;
            } else {
                $candidate = trim((string) $raw);

                if (!Place::isSourceUrl($candidate)) {
                    return $this->errors->validationFailed(
                        'A source_url must be an absolute http or https URL.',
                        array('source_url' => array('Use the page the record came from.'))
                    );
                }

                $sourceUrl = $candidate;
            }
        }

        $distribution = $existing->reviewDistribution;

        if (array_key_exists('review_distribution', $arguments)) {
            $raw = $arguments['review_distribution'];

            if (null === $raw) {
                $distribution = null;
            } else {
                $isObject = is_array($raw)
                    || ( is_string($raw) && '{' === substr(trim($raw), 0, 1) );

                if (! $isObject) {
                    return $this->errors->validationFailed(
                        'review_distribution must be an object keyed 1-5.',
                        array('review_distribution' => array('Use {"5": 10, "4": 4, ...}.'))
                    );
                }

                try {
                    $distribution = ReviewDistribution::fromValue($raw);
                } catch (InvalidArgumentException $e) {
                    return $this->errors->validationFailed(
                        $e->getMessage(),
                        array('review_distribution' => array('Key the counts by star (1-5).'))
                    );
                }
            }
        }

        if (
            self::provided($arguments, 'email')
            && false === filter_var(trim((string) $arguments['email']), FILTER_VALIDATE_EMAIL)
        ) {
            return $this->errors->validationFailed(
                'The email address is not valid.',
                array('email' => array('Enter a valid email address.'))
            );
        }

        if (array_key_exists('price_level', $arguments) && self::provided($arguments, 'price_level')) {
            $level = is_numeric($arguments['price_level']) ? (int) $arguments['price_level'] : 0;

            if ($level < 1 || $level > 4) {
                return $this->errors->validationFailed(
                    'Price level must be an integer from 1 to 4.',
                    array('price_level' => array('Use 1 (cheap) to 4 (expensive), or null to clear.'))
                );
            }
        }

        if (array_key_exists('rating', $arguments) && self::provided($arguments, 'rating')) {
            $rating = is_numeric($arguments['rating']) ? (float) $arguments['rating'] : -1.0;

            if (!is_finite($rating) || $rating < 0.0 || $rating > 5.0) {
                return $this->errors->validationFailed(
                    'A rating must be between 0 and 5.',
                    array('rating' => array('Use a value from 0 to 5, or null to clear.'))
                );
            }
        }

        foreach (array('views', 'reviews_count', 'legacy_id') as $key) {
            if (!array_key_exists($key, $arguments) || !self::provided($arguments, $key)) {
                continue;
            }

            if (!is_numeric($arguments[ $key ]) || (int) $arguments[ $key ] < 0) {
                return $this->errors->validationFailed(
                    sprintf('%s must be a non-negative integer.', $key),
                    array($key => array('Use a non-negative integer.'))
                );
            }
        }

        if (
            array_key_exists('details', $arguments)
            && null !== $arguments['details']
            && !is_array($arguments['details'])
        ) {
            return $this->errors->validationFailed(
                'details must be an object.',
                array('details' => array('Use an object, or null to clear it.'))
            );
        }

        try {
            $updated = $this->rebuild(
                $existing,
                $arguments,
                $coordinates,
                $coordinatesChanged,
                $parentId,
                $relationship,
                $sourceUrl,
                $distribution
            );

            $saved = $this->places->save($updated);
        } catch (InvalidArgumentException $e) {
            return $this->errors->validationFailed($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('save_failed', $e->getMessage());
        }

        return $this->success(
            sprintf('Place updated: %s.', (string) $saved->title),
            array(
                'place_id' => $saved->id,
                'place'    => PlaceRow::from($saved),
                'updated'  => true,
            )
        );
    }

    /**
     * Build the post-update aggregate.
     *
     * @param array<string, mixed> $arguments Tool arguments, already lifted.
     */
    private function rebuild(
        Place $existing,
        array $arguments,
        ?GeoPoint $coordinates,
        bool $coordinatesChanged,
        ?int $parentId,
        ?string $relationship,
        ?string $sourceUrl,
        ?ReviewDistribution $distribution,
    ): Place {
        $title = array_key_exists('name', $arguments)
            ? trim((string) $arguments['name'])
            : $existing->title;

        $description = $existing->description;

        if (array_key_exists('description', $arguments)) {
            $description = null === $arguments['description']
                ? ''
                : trim((string) $arguments['description']);
        }

        $slug = $existing->slug;

        if (array_key_exists('slug', $arguments) && is_scalar($arguments['slug'])) {
            $candidate = trim((string) $arguments['slug']);

            if ('' !== $candidate) {
                $slug = $candidate;
            }
        }

        $reviewsCount = $existing->reviewsCount;

        if (array_key_exists('reviews_count', $arguments) && self::provided($arguments, 'reviews_count')) {
            $reviewsCount = max(0, (int) $arguments['reviews_count']);
        }

        $rating = $existing->rating;

        if (array_key_exists('rating', $arguments)) {
            if (!self::provided($arguments, 'rating')) {
                $rating = null;
            } else {
                $count = ( array_key_exists('reviews_count', $arguments) && self::provided($arguments, 'reviews_count') )
                    ? $reviewsCount
                    : ( null === $existing->rating ? $existing->reviewsCount : $existing->rating->reviewsCount );

                $rating = new PlaceRating((float) $arguments['rating'], $count);
            }
        } elseif (null !== $existing->rating && array_key_exists('reviews_count', $arguments)) {
            $rating = new PlaceRating($existing->rating->value, $reviewsCount);
        }

        $criteria = $existing->criteria;

        if (array_key_exists('criteria', $arguments) && is_array($arguments['criteria'])) {
            foreach ($arguments['criteria'] as $name => $value) {
                if (is_string($name) && is_numeric($value)) {
                    $criteria[ $name ] = (float) $value;
                }
            }
        }

        return new Place(
            id: $existing->id,
            title: $title,
            description: $description,
            slug: $slug,
            address: $this->address($existing->address, $arguments),
            coordinates: $coordinatesChanged ? $coordinates : $existing->coordinates,
            phone: self::nullableText($arguments, 'phone', $existing->phone),
            email: self::nullableText($arguments, 'email', $existing->email),
            website: self::nullableText($arguments, 'website', $existing->website),
            socials: $this->socials($existing->socials, $arguments),
            rating: $rating,
            priceLevel: $this->priceLevel($existing->priceLevel, $arguments),
            hours: array_key_exists('business_hours', $arguments)
                ? PlaceDraft::openingHours($arguments['business_hours'])
                : $existing->hours,
            amenities: array_key_exists('amenities', $arguments)
                ? PlaceDraft::stringList($arguments['amenities'])
                : $existing->amenities,
            gallery: array_key_exists('gallery', $arguments)
                ? PlaceDraft::stringList($arguments['gallery'])
                : $existing->gallery,
            categories: array_key_exists('place_type', $arguments)
                ? PlaceDraft::termsFromValue($arguments['place_type'])
                : $existing->categories,
            locations: array_key_exists('location', $arguments)
                ? PlaceDraft::termsFromValue($arguments['location'])
                : $existing->locations,
            tags: array_key_exists('tags', $arguments)
                ? PlaceDraft::termsFromValue($arguments['tags'])
                : $existing->tags,
            type: self::nullableText($arguments, 'type', $existing->type),
            featured: array_key_exists('featured', $arguments)
                ? $this->boolParam($arguments, 'featured')
                : $existing->featured,
            views: array_key_exists('views', $arguments) && self::provided($arguments, 'views')
                ? max(0, (int) $arguments['views'])
                : $existing->views,
            reviewsCount: $reviewsCount,
            criteria: $criteria,
            claimable: array_key_exists('claimable', $arguments)
                ? $this->boolParam($arguments, 'claimable')
                : $existing->claimable,
            claimApproved: array_key_exists('claim_approved', $arguments)
                ? $this->boolParam($arguments, 'claim_approved')
                : $existing->claimApproved,
            googlePlaceId: self::nullableText($arguments, 'google_place_id', $existing->googlePlaceId),
            tripadvisorLocationId: self::nullableText($arguments, 'tripadvisor_location_id', $existing->tripadvisorLocationId),
            bookingHotelId: self::nullableText($arguments, 'booking_hotel_id', $existing->bookingHotelId),
            ubereatsStoreId: self::nullableText($arguments, 'ubereats_store_id', $existing->ubereatsStoreId),
            legacyId: $this->legacyId($existing->legacyId, $arguments),
            createdAt: $existing->createdAt,
            updatedAt: $existing->updatedAt,
            parentPlaceId: $parentId,
            relationshipType: $relationship,
            sourceUrl: $sourceUrl,
            reviewDistribution: $distribution,
            details: $this->details($existing->details, $arguments),
        );
    }

    /**
     * Merge address arguments onto the stored parts.
     *
     * A supplied `address` line fills the street part only when no `street` was
     * given, so a caller cannot have its explicit component overwritten by the
     * formatted line. Clearing every part clears the address.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function address(?PlaceAddress $current, array $arguments): ?PlaceAddress
    {
        $parts = array(
            'street'     => $current?->street,
            'city'       => $current?->city,
            'state'      => $current?->state,
            'postalCode' => $current?->postalCode,
            'country'    => $current?->country,
        );

        $map     = array(
            'street'      => 'street',
            'city'        => 'city',
            'state'       => 'state',
            'postal_code' => 'postalCode',
            'country'     => 'country',
        );
        $changed = false;

        foreach ($map as $argument => $part) {
            if (array_key_exists($argument, $arguments)) {
                $parts[ $part ] = self::nullableText($arguments, $argument, null);
                $changed        = true;
            }
        }

        if (array_key_exists('address', $arguments) && !array_key_exists('street', $arguments)) {
            $parts['street'] = self::nullableText($arguments, 'address', null);
            $changed         = true;
        }

        if (! $changed) {
            return $current;
        }

        $address = new PlaceAddress(
            $parts['street'],
            $parts['city'],
            $parts['state'],
            $parts['postalCode'],
            $parts['country']
        );

        return $address->isEmpty() ? null : $address;
    }

    /**
     * Apply the social arguments onto the stored profiles.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function socials(PlaceSocials $existing, array $arguments): PlaceSocials
    {
        $values = $existing->toArray();
        $map    = array(
            'facebook'    => 'facebook',
            'instagram'   => 'instagram',
            'twitter'     => 'twitter',
            'youtube'     => 'youtube',
            'tripadvisor' => 'tripadvisor',
            'booking'     => 'booking',
            'google_url'  => 'google',
        );

        foreach ($map as $argument => $key) {
            if (array_key_exists($argument, $arguments)) {
                $values[ $key ] = self::nullableText($arguments, $argument, null);
            }
        }

        return PlaceSocials::fromArray($values);
    }

    /**
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function priceLevel(?int $current, array $arguments): ?int
    {
        if (!array_key_exists('price_level', $arguments)) {
            return $current;
        }

        return self::provided($arguments, 'price_level') ? (int) $arguments['price_level'] : null;
    }

    /**
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function legacyId(?int $current, array $arguments): ?int
    {
        if (!array_key_exists('legacy_id', $arguments)) {
            return $current;
        }

        return self::provided($arguments, 'legacy_id') ? max(0, (int) $arguments['legacy_id']) : null;
    }

    /**
     * Merge the detail bag; an explicit null clears it.
     *
     * @param array<string, mixed> $current   Stored residual details.
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return array<string, mixed>
     */
    private function details(array $current, array $arguments): array
    {
        if (!array_key_exists('details', $arguments)) {
            return $current;
        }

        if (null === $arguments['details']) {
            return array();
        }

        return array_merge($current, (array) $arguments['details']);
    }

    /**
     * A trimmed nullable string: absent keeps, null clears, blank clears.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private static function nullableText(array $arguments, string $key, ?string $current): ?string
    {
        if (!array_key_exists($key, $arguments)) {
            return $current;
        }

        $value = $arguments[ $key ];

        if (null === $value) {
            return null;
        }

        if (!is_scalar($value)) {
            return $current;
        }

        $value = trim((string) $value);

        return '' === $value ? null : $value;
    }

    /**
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private static function provided(array $arguments, string $key): bool
    {
        if (!array_key_exists($key, $arguments)) {
            return false;
        }

        $value = $arguments[ $key ];

        if (null === $value) {
            return false;
        }

        return !( is_string($value) && '' === trim($value) );
    }
}
