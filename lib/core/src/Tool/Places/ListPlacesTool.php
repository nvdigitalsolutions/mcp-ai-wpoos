<?php

/**
 * List places.
 *
 * Port of `WP_MCP_AI_Tool_List_Places` (Proposal 164 §164.191, §164.194). Reads
 * through `PlacesService::search()` so every filter is applied before the page
 * is taken and `total` describes the whole selection, not the page.
 *
 * ## The four filters `PlaceQuery` cannot carry
 *
 * The reference also filters by a map radius, an exact price tier, an amenity
 * and "not closed now". None of them is a term axis, so they travel in
 * `PlaceFilter` and a store opts into them through
 * `PlaceFilterStoreInterface`; a host that cannot answer them natively is
 * served by `ScanningPlaceFilterStore`, which pages the directory and filters
 * in memory. A proximity result is ordered by distance and each row carries
 * `distance_km`, matching the reference.
 *
 * ## Corrections recorded in §164.194
 *
 * A radius needs both coordinates (the reference ignored a radius sent alone);
 * a place with no coordinates is excluded from a proximity result rather than
 * sorted last, because unknown is not "near"; and a day with no hours entry
 * never counts as closed, because a directory that hides records it cannot
 * speak for is lying about them.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Places;

use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;
use Nvoos\Core\Tool\AbstractTool;

final class ListPlacesTool extends AbstractTool
{
    private const MAX_LIMIT = 100;

    private const MIN_RADIUS_KM = 0.1;

    private const MAX_RADIUS_KM = 100.0;

    private const DEFAULT_RADIUS_KM = 10.0;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'list_places';
    }

    public function getName(): string
    {
        return 'List Places';
    }

    public function getDescription(): string
    {
        return 'Lists places with free-text search, category, tag, minimum-rating, price-tier, amenity, proximity and open-now filters, ordered for a directory page. A proximity search (latitude and longitude) orders by distance and adds distance_km to each row.';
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
                'search'         => array(
                    'type'        => 'string',
                    'description' => 'Free-text query over title, address and terms.',
                ),
                'place_type'     => array(
                    'type'        => 'string',
                    'description' => 'Category slug to filter by.',
                ),
                'tags'           => array(
                    'type'        => 'array',
                    'description' => 'Tag slugs to filter by (any match).',
                    'items'       => array('type' => 'string'),
                ),
                'min_rating'     => array(
                    'type'        => 'number',
                    'description' => 'Minimum rating, 0 to 5.',
                    'minimum'     => 0,
                    'maximum'     => 5,
                ),
                'price_level'    => array(
                    'type'        => 'integer',
                    'description' => 'Exact price tier: 1 (cheap) to 4 (expensive).',
                    'minimum'     => 1,
                    'maximum'     => 4,
                ),
                'has_amenity'    => array(
                    'type'        => 'string',
                    'description' => 'One amenity label the place must list (case-insensitive).',
                ),
                'include_closed' => array(
                    'type'        => 'boolean',
                    'description' => 'When false (default), places whose known opening hours say they are closed at the current server time are hidden. When true they are kept. Places with unknown hours are always kept.',
                    'default'     => false,
                ),
                'latitude'       => array(
                    'type'        => 'number',
                    'description' => 'Centre latitude for a proximity search. Requires longitude.',
                    'minimum'     => -90,
                    'maximum'     => 90,
                ),
                'longitude'      => array(
                    'type'        => 'number',
                    'description' => 'Centre longitude for a proximity search. Requires latitude.',
                    'minimum'     => -180,
                    'maximum'     => 180,
                ),
                'radius'         => array(
                    'type'        => 'number',
                    'description' => 'Radius in kilometres (default: 10, max: 100). Requires latitude and longitude.',
                    'default'     => self::DEFAULT_RADIUS_KM,
                    'minimum'     => self::MIN_RADIUS_KM,
                    'maximum'     => self::MAX_RADIUS_KM,
                ),
                'limit'          => array(
                    'type'        => 'integer',
                    'description' => 'Maximum places to return (default: 20, max: 100).',
                    'default'     => 20,
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                ),
            ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $hasLatitude  = self::provided($arguments, 'latitude');
        $hasLongitude = self::provided($arguments, 'longitude');

        if ($hasLatitude !== $hasLongitude) {
            return $this->errors->validationFailed(
                'A proximity search needs both latitude and longitude.',
                array(
                    'latitude'  => array('Give both coordinates, or neither.'),
                    'longitude' => array('Give both coordinates, or neither.'),
                )
            );
        }

        $near   = null;
        $radius = null;

        if ($hasLatitude && $hasLongitude) {
            if (!is_numeric($arguments['latitude']) || !is_numeric($arguments['longitude'])) {
                return $this->errors->validationFailed(
                    'Latitude and longitude must be numbers.',
                    array('latitude' => array('Use a decimal degree value.'))
                );
            }

            try {
                $near = new GeoPoint((float) $arguments['latitude'], (float) $arguments['longitude']);
            } catch (\InvalidArgumentException $e) {
                return $this->errors->validationFailed($e->getMessage());
            }

            $radius = self::DEFAULT_RADIUS_KM;

            if (self::provided($arguments, 'radius')) {
                if (!is_numeric($arguments['radius'])) {
                    return $this->errors->validationFailed(
                        'Radius must be a number of kilometres.',
                        array('radius' => array('Use a decimal value between 0.1 and 100.'))
                    );
                }

                $radius = (float) $arguments['radius'];

                if (!is_finite($radius) || $radius < self::MIN_RADIUS_KM || $radius > self::MAX_RADIUS_KM) {
                    return $this->errors->validationFailed(
                        sprintf(
                            'Radius must be between %s and %s km.',
                            self::MIN_RADIUS_KM,
                            self::MAX_RADIUS_KM
                        ),
                        array('radius' => array('Use a decimal value between 0.1 and 100.'))
                    );
                }
            }
        } elseif (self::provided($arguments, 'radius')) {
            return $this->errors->validationFailed(
                'A radius needs a centre: give latitude and longitude.',
                array('radius' => array('Give latitude and longitude with the radius.'))
            );
        }

        $price = null;

        if (self::provided($arguments, 'price_level')) {
            if (!is_numeric($arguments['price_level'])) {
                return $this->errors->validationFailed(
                    'Price level must be an integer from 1 to 4.',
                    array('price_level' => array('Use 1 (cheap) to 4 (expensive).'))
                );
            }

            $price = (int) $arguments['price_level'];

            if ($price < 1 || $price > 4) {
                return $this->errors->validationFailed(
                    'Price level must be an integer from 1 to 4.',
                    array('price_level' => array('Use 1 (cheap) to 4 (expensive).'))
                );
            }
        }

        $amenity   = trim($this->stringParam($arguments, 'has_amenity'));
        $minRating = null;

        if (array_key_exists('min_rating', $arguments) && is_numeric($arguments['min_rating'])) {
            $minRating = (float) $arguments['min_rating'];
        }

        $type = trim($this->stringParam($arguments, 'place_type'));

        try {
            $filter = new PlaceFilter(
                priceLevel: $price,
                amenity: '' === $amenity ? null : $amenity,
                excludeClosed: !$this->boolParam($arguments, 'include_closed', false),
                near: $near,
                radiusKm: $radius,
            );

            $collection = $this->places->search(
                new PlaceQuery(
                    search: trim($this->stringParam($arguments, 'search')),
                    types: '' === $type ? array() : array($type),
                    tags: $this->stringListParam($arguments, 'tags'),
                    minRating: $minRating,
                    perPage: max(1, min(self::MAX_LIMIT, $this->intParam($arguments, 'limit', 20))),
                    orderBy: PlaceQuery::ORDER_LATEST,
                ),
                $filter
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errors->validationFailed($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('query_failed', $e->getMessage());
        }

        $rows = array();

        foreach ($collection->items as $place) {
            $rows[] = PlaceRow::from($place, $filter->distanceKm($place));
        }

        return $this->success(
            sprintf('Found %d %s.', count($rows), 1 === count($rows) ? 'place' : 'places'),
            array(
                'places' => $rows,
                'count'  => count($rows),
                'total'  => $collection->total,
                'page'   => $collection->page,
                'pages'  => $collection->pages(),
            )
        );
    }

    /**
     * Whether the caller supplied a usable value for a filter.
     *
     * `null` and a blank string are the two ways a client spells "not given";
     * both must leave the filter off rather than become zero.
     *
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
