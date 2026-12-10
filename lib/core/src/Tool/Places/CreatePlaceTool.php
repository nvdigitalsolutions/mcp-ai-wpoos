<?php

/**
 * Create one place.
 *
 * Port of `WP_MCP_AI_Tool_Create_Place` (Proposal 164 §164.195). The reference
 * was a create-or-update tool: a supplied `place_id` silently changed an
 * existing record. This runtime has a separate `update_place`, so a
 * `place_id` here is refused by name rather than obeyed — an accidental
 * overwrite is worse than a second call.
 *
 * ## What the item vocabulary is
 *
 * The argument list is the reference's `create_place` list, which is also the
 * importer's item schema. `PlaceDraft` is the single translation into the
 * aggregate, so an imported row and a created one cannot disagree about what
 * `place_type`, `business_hours` or `review_distribution` means.
 *
 * ## Corrections recorded in §164.195
 *
 * 1. **Create is create.** A `place_id` is a validation error naming
 *    `update_place`.
 * 2. **Coordinates are all-or-nothing.** The reference stored a latitude with
 *    no longitude; a half pair is now a validation error.
 * 3. **`parent_place_id` must name a place that exists**, and a
 *    `relationship_type` without a parent is refused.
 * 4. **A `source_url` must be an absolute http(s) URL.** It is provenance, not
 *    an identity (`sameAs`), so a non-fetchable string is not a source.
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
use Nvoos\Core\Application\Places\Geocoders;
use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\ReviewDistribution;
use Nvoos\Core\Tool\AbstractTool;

final class CreatePlaceTool extends AbstractTool
{
    private const MAX_NAME_LENGTH = 200;

    /**
     * Reference arguments this runtime cannot honour.
     *
     * `hours_text` and `serve_days` derive structured hours in the WordPress
     * helper; `video` lives in the `details` bag. Declared so the refusal is
     * reachable rather than a schema error.
     *
     * @var list<string>
     */
    private const UNSUPPORTED = array('hours_text', 'serve_days', 'video');

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
        private readonly Geocoders $geocoders,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'create_place';
    }

    public function getName(): string
    {
        return 'Create Place';
    }

    public function getDescription(): string
    {
        return 'Creates one place with its address, coordinates, contact details, hours, price tier, amenities, terms, partner links, hierarchy and provenance. Only the name is required; auto_geocode fills coordinates from the address when a geocoder is configured.';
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
                'name'                => array(
                    'type'        => 'string',
                    'description' => 'Place name (required).',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_NAME_LENGTH,
                ),
                'description'         => array(
                    'type'        => 'string',
                    'description' => 'Place description.',
                    'maxLength'   => 5000,
                ),
                'slug'                => array(
                    'type'        => 'string',
                    'description' => 'URL slug. Set it to preserve a migrated URL; omitted, the store derives one from the name.',
                ),
                'place_type'          => array(
                    'type'        => array('string', 'array'),
                    'description' => 'Category slug(s) — one type, a comma-separated list or an array.',
                    'items'       => array('type' => 'string'),
                ),
                'location'            => array(
                    'type'        => array('string', 'array'),
                    'description' => 'Location term(s) — slug or name, comma-separated or an array.',
                    'items'       => array('type' => 'string'),
                ),
                'address'             => array(
                    'type'        => 'string',
                    'description' => 'Full street address; fills the street part when no street is given.',
                ),
                'street'              => array('type' => 'string', 'description' => 'Street address component.'),
                'city'                => array('type' => 'string', 'description' => 'City.'),
                'state'               => array('type' => 'string', 'description' => 'State or province.'),
                'country'             => array('type' => 'string', 'description' => 'Country.'),
                'postal_code'         => array('type' => 'string', 'description' => 'Postal or ZIP code.'),
                'latitude'            => array(
                    'type'        => 'number',
                    'description' => 'Latitude, -90 to 90. Requires longitude.',
                    'minimum'     => -90,
                    'maximum'     => 90,
                ),
                'longitude'           => array(
                    'type'        => 'number',
                    'description' => 'Longitude, -180 to 180. Requires latitude.',
                    'minimum'     => -180,
                    'maximum'     => 180,
                ),
                'auto_geocode'        => array(
                    'type'        => 'boolean',
                    'description' => 'Geocode the address when coordinates are absent and an address part is supplied.',
                    'default'     => true,
                ),
                'phone'               => array('type' => 'string', 'description' => 'Phone number.'),
                'email'               => array('type' => 'string', 'format' => 'email', 'description' => 'Email address.'),
                'website'             => array('type' => 'string', 'format' => 'uri', 'description' => 'Website URL.'),
                'rating'              => array(
                    'type'        => 'number',
                    'description' => 'The site\'s own rating, 0 to 5.',
                    'minimum'     => 0,
                    'maximum'     => 5,
                ),
                'reviews_count'       => array(
                    'type'        => 'integer',
                    'description' => 'Number of reviews behind the rating.',
                    'minimum'     => 0,
                ),
                'price_level'         => array(
                    'type'        => 'integer',
                    'description' => 'Price tier: 1 (cheap) to 4 (expensive).',
                    'minimum'     => 1,
                    'maximum'     => 4,
                ),
                'business_hours'      => array(
                    'type'        => 'object',
                    'description' => 'Business hours by day: "09:00 - 17:00", "closed", [open, close] or {open, close, closed}.',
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
                    'description' => 'Amenity labels (e.g. "wifi", "parking", "wheelchair_accessible").',
                    'items'       => array('type' => 'string'),
                ),
                'tags'                => array(
                    'type'        => 'array',
                    'description' => 'Free-form tag slugs.',
                    'items'       => array('type' => 'string'),
                ),
                'gallery'             => array(
                    'type'        => 'array',
                    'description' => 'Gallery image URLs, hero first.',
                    'items'       => array('type' => 'string'),
                ),
                'twitter'             => array('type' => 'string', 'format' => 'uri', 'description' => 'Twitter/X profile URL.'),
                'youtube'             => array('type' => 'string', 'format' => 'uri', 'description' => 'YouTube channel or video URL.'),
                'facebook'            => array('type' => 'string', 'format' => 'uri', 'description' => 'Facebook page URL.'),
                'instagram'           => array('type' => 'string', 'format' => 'uri', 'description' => 'Instagram profile URL.'),
                'tripadvisor'         => array('type' => 'string', 'format' => 'uri', 'description' => 'Tripadvisor listing URL.'),
                'booking'             => array('type' => 'string', 'format' => 'uri', 'description' => 'Booking.com property URL.'),
                'google_url'          => array('type' => 'string', 'format' => 'uri', 'description' => 'Google Maps / business profile URL.'),
                'featured'            => array('type' => 'boolean', 'description' => 'Editorial or paid placement flag.'),
                'views'               => array(
                    'type'        => 'integer',
                    'description' => 'View counter inherited from a migration.',
                    'minimum'     => 0,
                ),
                'review_distribution' => array(
                    'type'                 => 'object',
                    'description'          => 'Per-star review counts keyed 1-5 (5 = best). A list is rejected: its direction is undocumented.',
                    'additionalProperties' => array('type' => 'integer', 'minimum' => 0),
                ),
                'criteria'            => array(
                    'type'        => 'object',
                    'description' => 'Review-criteria averages keyed by criterion slug (food: 4.5, service: 4.2).',
                ),
                'claimable'           => array('type' => 'boolean', 'description' => 'Whether the listing advertises a claim flow.'),
                'claim_approved'      => array('type' => 'boolean', 'description' => 'Whether a claim was approved.'),
                'legacy_id'           => array(
                    'type'        => 'integer',
                    'description' => 'Source CMS id, for migration traceability.',
                    'minimum'     => 0,
                ),
                'google_place_id'     => array('type' => 'string', 'description' => 'Google Places id.'),
                'details'             => array(
                    'type'        => 'object',
                    'description' => 'Catch-all facts the aggregate does not model. Modelled keys inside it (criteria, claimable, claim_approved, google_url, legacy_id) are lifted to their first-class fields.',
                ),
                'parent_place_id'     => array(
                    'type'        => 'integer',
                    'description' => 'Parent place id, for a hierarchy (e.g. a beach bar inside a resort).',
                    'minimum'     => 1,
                ),
                'relationship_type'   => array(
                    'type'        => 'string',
                    'description' => 'Relationship to the parent place. Requires parent_place_id.',
                    'enum'        => Place::RELATIONSHIPS,
                    'default'     => 'contains',
                ),
                'source_url'          => array(
                    'type'        => 'string',
                    'format'      => 'uri',
                    'description' => 'Provenance URL the record came from (http or https), used for import dedupe.',
                ),
                'hours_text'          => array(
                    'type'        => 'string',
                    'description' => 'Declared for parity; not supported on this runtime.',
                ),
                'serve_days'          => array(
                    'type'        => 'string',
                    'description' => 'Declared for parity; not supported on this runtime.',
                ),
                'video'               => array(
                    'type'        => 'string',
                    'format'      => 'uri',
                    'description' => 'Declared for parity; not supported on this runtime. Put it in details instead.',
                ),
            ),
            'required'             => array('name'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        if (self::provided($arguments, 'place_id')) {
            return $this->errors->validationFailed(
                'create_place creates a new place; use update_place to change an existing one.',
                array('place_id' => array('Omit place_id, or call update_place.'))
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

        $name = trim($this->stringParam($arguments, 'name'));

        if ('' === $name) {
            return $this->errors->validationFailed(
                'Place name is required.',
                array('name' => array('Provide a name.'))
            );
        }

        if (strlen($name) > self::MAX_NAME_LENGTH) {
            return $this->errors->validationFailed(
                sprintf('Place name must be at most %d characters.', self::MAX_NAME_LENGTH),
                array('name' => array('Shorten the name.'))
            );
        }

        $hasLatitude  = self::provided($arguments, 'latitude');
        $hasLongitude = self::provided($arguments, 'longitude');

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
            if (!is_numeric($arguments['latitude']) || !is_numeric($arguments['longitude'])) {
                return $this->errors->validationFailed(
                    'Latitude and longitude must be numbers.',
                    array('latitude' => array('Use a decimal degree value.'))
                );
            }

            try {
                new GeoPoint((float) $arguments['latitude'], (float) $arguments['longitude']);
            } catch (InvalidArgumentException $e) {
                return $this->errors->validationFailed($e->getMessage());
            }
        }

        $parentId = 0;

        if (self::provided($arguments, 'parent_place_id')) {
            if (!is_numeric($arguments['parent_place_id']) || (int) $arguments['parent_place_id'] < 0) {
                return $this->errors->validationFailed(
                    'parent_place_id must be a place id.',
                    array('parent_place_id' => array('Use the id of an existing place.'))
                );
            }

            $parentId = (int) $arguments['parent_place_id'];

            if ($parentId > 0 && null === $this->places->get($parentId)) {
                return $this->errors->validationFailed(
                    'The parent place does not exist.',
                    array('parent_place_id' => array('Use the id of an existing place.'))
                );
            }
        }

        $relationship = strtolower(trim($this->stringParam($arguments, 'relationship_type')));

        if ('' !== $relationship && !in_array($relationship, Place::RELATIONSHIPS, true)) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported relationship.', $relationship),
                array('relationship_type' => array('Choose contains, near, part_of or recommended_for.'))
            );
        }

        if ('' !== $relationship && $parentId < 1) {
            return $this->errors->validationFailed(
                'A relationship_type needs a parent_place_id.',
                array('relationship_type' => array('Give a parent place, or omit the relationship.'))
            );
        }

        $sourceUrl = trim($this->stringParam($arguments, 'source_url'));

        if ('' !== $sourceUrl && !Place::isSourceUrl($sourceUrl)) {
            return $this->errors->validationFailed(
                'A source_url must be an absolute http or https URL.',
                array('source_url' => array('Use the page the record came from.'))
            );
        }

        if (self::provided($arguments, 'review_distribution')) {
            $invalid = $this->reviewDistributionError($arguments['review_distribution']);

            if (null !== $invalid) {
                return $invalid;
            }
        }

        $arguments = PlaceDraft::liftDetails($arguments);

        try {
            $draft = PlaceDraft::fromArray($arguments);
        } catch (InvalidArgumentException $e) {
            return $this->errors->validationFailed($e->getMessage());
        }

        $geocoded = null;

        if (
            null === $draft->coordinates()
            && $this->boolParam($arguments, 'auto_geocode', true)
            && $this->hasAddressPart($arguments)
        ) {
            try {
                $geocoded = $this->geocoders->resolve(Geocoders::AUTO)->geocode($draft->addressQuery());
            } catch (\Throwable) {
                // No geocoder configured, or the service failed: the place is
                // still created without coordinates rather than failing.
                $geocoded = null;
            }
        }

        try {
            $place = $this->places->save($draft->create($geocoded));
        } catch (InvalidArgumentException $e) {
            return $this->errors->validationFailed($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('save_failed', $e->getMessage());
        }

        return $this->success(
            sprintf('Place created: %s.', (string) $place->title),
            array(
                'place_id' => $place->id,
                'place'    => PlaceRow::from($place),
                'updated'  => false,
                'geocoded' => null !== $geocoded,
            )
        );
    }

    /**
     * A validation error for an unusable distribution, or null when it is fine.
     *
     * The entity refuses a list; a tool caller should hear about it here rather
     * than have the item silently dropped.
     *
     * @return array<string, mixed>|null
     */
    private function reviewDistributionError(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = trim($value);

            if ('' !== $value && '{' === substr($value, 0, 1)) {
                $value = json_decode($value, true);
            }
        }

        if (!is_array($value)) {
            return $this->errors->validationFailed(
                'review_distribution must be an object keyed 1-5.',
                array('review_distribution' => array('Use {"5": 10, "4": 4, ...}.'))
            );
        }

        try {
            ReviewDistribution::fromArray($value);
        } catch (InvalidArgumentException $e) {
            return $this->errors->validationFailed(
                $e->getMessage(),
                array('review_distribution' => array('Key the counts by star (1-5).'))
            );
        }

        return null;
    }

    /**
     * Whether the caller supplied any address part worth geocoding.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function hasAddressPart(array $arguments): bool
    {
        foreach (array('address', 'street', 'city', 'state', 'country', 'postal_code') as $key) {
            if (self::provided($arguments, $key)) {
                return true;
            }
        }

        return false;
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
