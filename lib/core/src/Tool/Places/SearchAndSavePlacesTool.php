<?php

/**
 * Search Google Places and save the results as listings.
 *
 * Port of `WP_MCP_AI_Tool_Search_And_Save_Places` (Proposal 164 §164.192).
 *
 * ## Corrections
 *
 * 1. **Dedupe is a store lookup, not a scan.** The reference ran a `WP_Query`
 *    per result to find an existing place by `_place_google_place_id`; here
 *    `PlaceEnrichmentStoreInterface::findByGooglePlaceId()` answers the same
 *    question in one read.
 * 2. **The address is stored as parts.** The reference stored
 *    `formatted_address` as one opaque string. The aggregate derives the line
 *    from parts, so the port requests `addressComponents` (the Pro SKU) and maps
 *    them; a directory that only stores a string is the one Google cannot read.
 * 3. **An update refreshes only volatile facts.** Rating, review count, price
 *    level and coordinates are refreshed from Google; title, description,
 *    contact details and editorial terms stay the operator's. The reference
 *    refreshed rating and price only, and never the position.
 * 4. **A result without an id is counted.** The reference `continue`d silently,
 *    so a search that returned ten rows and saved two reported neither the
 *    eight skips nor a failure. `failed_count` makes the arithmetic add up.
 * 5. **Places API (New).** `pageSize`/`maxResultCount`, field masks and HTTP
 *    error classification are documented on `GooglePlacesClient`.
 *
 * @package Nvoos\Core
 * @license MIT
 * @since   3.3.0
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Places;

use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\GooglePlacesClientInterface;
use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Tool\AbstractTool;

final class SearchAndSavePlacesTool extends AbstractTool
{
    public const MAX_RADIUS = 50000;

    /** The API's per-page ceiling; one page is what the reference returned. */
    public const PAGE_LIMIT = 20;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
        private readonly PlaceEnrichmentStoreInterface $store,
        private readonly GooglePlacesClientInterface $google,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'search_and_save_places';
    }

    public function getName(): string
    {
        return 'Search and Save Places';
    }

    public function getDescription(): string
    {
        return 'Searches Google Places by text or by latitude/longitude and optionally saves the results as listings, deduplicated by Google place id. Set save_results=false to preview without writing.';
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
                'query'           => array(
                    'type'        => 'string',
                    'description' => 'Search query text or keywords.',
                ),
                'latitude'        => array(
                    'type'        => 'number',
                    'description' => 'Centre latitude for the search.',
                    'minimum'     => -90,
                    'maximum'     => 90,
                ),
                'longitude'       => array(
                    'type'        => 'number',
                    'description' => 'Centre longitude for the search.',
                    'minimum'     => -180,
                    'maximum'     => 180,
                ),
                'radius'          => array(
                    'type'        => 'integer',
                    'description' => 'Search radius in metres (max 50000).',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_RADIUS,
                    'default'     => 1500,
                ),
                'type'            => array(
                    'type'        => 'string',
                    'description' => 'Place type (for example restaurant, cafe, hotel).',
                ),
                'save_results'    => array(
                    'type'        => 'boolean',
                    'description' => 'Save search results (default: true).',
                    'default'     => true,
                ),
                'skip_existing'   => array(
                    'type'        => 'boolean',
                    'description' => 'Skip places that already exist (default: true).',
                    'default'     => true,
                ),
                'update_existing' => array(
                    'type'        => 'boolean',
                    'description' => 'Refresh rating, price level and coordinates on places that already exist (default: false).',
                    'default'     => false,
                ),
            ),
            'required'             => array(),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        if (! $this->google->isConfigured()) {
            return $this->errors->create(
                'missing_key',
                'Google Places API key not configured. Add it in the provider settings.',
                array('status' => 400)
            );
        }

        $query     = $this->stringParam($arguments, 'query');
        $latitude  = $this->optionalFloat($arguments, 'latitude');
        $longitude = $this->optionalFloat($arguments, 'longitude');
        $radius    = max(1, min(self::MAX_RADIUS, $this->intParam($arguments, 'radius', 1500)));
        $type      = $this->stringParam($arguments, 'type');

        if ('' === $query && (null === $latitude || null === $longitude)) {
            return $this->errors->validationFailed(
                'Provide a query, or both latitude and longitude.',
                array(
                    'query' => array('Supply a search query, or the centre coordinates.'),
                    'latitude' => array('Required when no query is given.'),
                    'longitude' => array('Required when no query is given.'),
                )
            );
        }

        $bias = null === $latitude || null === $longitude
            ? null
            : $this->point($latitude, $longitude);

        if (null !== $latitude && null !== $longitude && null === $bias) {
            return $this->errors->validationFailed(
                'The centre coordinates are outside the valid range.',
                array('latitude' => array('Use -90 to 90.'), 'longitude' => array('Use -180 to 180.'))
            );
        }

        try {
            $results = '' !== $query
                ? $this->google->searchText($query, $bias, $radius, '' !== $type ? $type : null, self::PAGE_LIMIT)
                : $this->google->searchNearby((float) $latitude, (float) $longitude, $radius, '' !== $type ? $type : null, self::PAGE_LIMIT);
        } catch (\Throwable $error) {
            return $this->errors->create('places_error', $error->getMessage());
        }

        $saveResults   = $this->boolParam($arguments, 'save_results', true);
        $skipExisting  = $this->boolParam($arguments, 'skip_existing', true);
        $updateExisting = $this->boolParam($arguments, 'update_existing');

        $saved   = 0;
        $updated = 0;
        $skipped = 0;
        $failed  = 0;
        $ids     = array();

        if ($saveResults) {
            foreach ($results as $row) {
                $googlePlaceId = isset($row['googlePlaceId']) ? trim((string) $row['googlePlaceId']) : '';

                if ('' === $googlePlaceId) {
                    ++$failed;
                    continue;
                }

                try {
                    $existing = $this->store->findByGooglePlaceId($googlePlaceId);

                    if (null !== $existing && $skipExisting && ! $updateExisting) {
                        ++$skipped;
                        continue;
                    }

                    if (null !== $existing && $updateExisting) {
                        $ids[] = $this->places->save($this->refresh($existing, $row))->id;
                        ++$updated;
                        continue;
                    }

                    $ids[] = $this->places->save($this->create($row, $googlePlaceId))->id;
                    ++$saved;
                } catch (\Throwable) {
                    ++$failed;
                }
            }
        }

        $found = count($results);

        $message = $saveResults
            ? sprintf('Found %d place(s): %d saved, %d updated, %d skipped, %d failed.', $found, $saved, $updated, $skipped, $failed)
            : sprintf('Found %d place(s); nothing was saved.', $found);

        return $this->success(
            $message,
            array(
                'found_count'      => $found,
                'saved_count'      => $saved,
                'updated_count'    => $updated,
                'skipped_count'    => $skipped,
                'failed_count'     => $failed,
                'save_results'     => $saveResults,
                'saved_place_ids'  => array_values(array_filter($ids, static fn (?int $id): bool => null !== $id)),
                'results'          => $results,
            )
        );
    }

    /**
     * Build a new listing from one API row.
     *
     * @param array<string, mixed> $row           Normalised API row.
     * @param string               $googlePlaceId Dedupe key.
     */
    private function create(array $row, string $googlePlaceId): Place
    {
        $title = isset($row['name']) ? trim((string) $row['name']) : '';

        if ('' === $title) {
            $title = isset($row['formattedAddress']) ? trim((string) $row['formattedAddress']) : $googlePlaceId;
        }

        $address = isset($row['address']) && is_array($row['address'])
            ? PlaceAddress::fromArray($row['address'])
            : null;

        $coordinates = isset($row['coordinates']) && is_array($row['coordinates'])
            ? GeoPoint::fromArray($row['coordinates'])
            : null;

        $type = isset($row['types'][0]) && is_string($row['types'][0]) ? trim($row['types'][0]) : '';

        return new Place(
            id: null,
            title: $title,
            description: '',
            address: null !== $address && ! $address->isEmpty() ? $address : null,
            coordinates: $coordinates,
            rating: $this->rating($row),
            priceLevel: $this->priceLevel($row),
            categories: '' !== $type ? array($this->term($type)) : array(),
            type: '' !== $type ? $type : null,
            googlePlaceId: $googlePlaceId,
        );
    }

    /**
     * A copy of an existing listing carrying Google's volatile facts.
     *
     * @param array<string, mixed> $row Normalised API row.
     */
    private function refresh(Place $place, array $row): Place
    {
        $updated = $place->withGoogleFacts(
            rating: $this->rating($row),
            priceLevel: $this->priceLevel($row),
        );

        $coordinates = isset($row['coordinates']) && is_array($row['coordinates'])
            ? GeoPoint::fromArray($row['coordinates'])
            : null;

        return null === $coordinates ? $updated : $updated->withCoordinates($coordinates);
    }

    /**
     * @param array<string, mixed> $row Normalised API row.
     */
    private function rating(array $row): ?PlaceRating
    {
        if (! isset($row['rating']) || ! is_numeric($row['rating'])) {
            return null;
        }

        try {
            return new PlaceRating(
                (float) $row['rating'],
                isset($row['reviewsCount']) && is_numeric($row['reviewsCount']) ? max(0, (int) $row['reviewsCount']) : 0
            );
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $row Normalised API row.
     */
    private function priceLevel(array $row): ?int
    {
        if (! isset($row['priceLevel']) || ! is_numeric($row['priceLevel'])) {
            return null;
        }

        $level = (int) $row['priceLevel'];

        return $level >= 1 && $level <= 4 ? $level : null;
    }

    /**
     * A category term for a Google type slug.
     *
     * `$id` is 0 because the term is not persisted yet; the store's
     * `writeTerms()` creates or resolves it by slug, which is what keeps two
     * runs from producing `restaurant` twice.
     */
    private function term(string $type): PlaceTerm
    {
        $name = ucwords(str_replace('_', ' ', $type));

        return new PlaceTerm(0, '' !== trim($name) ? $name : $type, $type);
    }

    private function point(float $latitude, float $longitude): ?GeoPoint
    {
        try {
            return new GeoPoint($latitude, $longitude);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * A float argument when present and numeric, otherwise null.
     *
     * @param ToolArgs $arguments Tool arguments.
     */
    private function optionalFloat(array $arguments, string $key): ?float
    {
        if (! array_key_exists($key, $arguments) || ! is_numeric($arguments[ $key ])) {
            return null;
        }

        return (float) $arguments[ $key ];
    }
}
