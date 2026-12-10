<?php

/**
 * List places.
 *
 * Port of `WP_MCP_AI_Tool_List_Places` (Proposal 164 §164.191). Reads through
 * `PlaceQuery` so the filters are applied before the page is taken and `total`
 * describes the whole selection, not the page.
 *
 * ## What this runtime cannot express, and refuses
 *
 * The reference also filters by a map radius, a price band, an amenity and
 * "not closed now". `PlaceQuery` carries none of them — its filters are search,
 * types, locations, tags, featured and minimum rating — and applying them after
 * the page would make page two disagree with page one. Those four are therefore
 * **refused by name** (`unsupported_filter`) rather than silently ignored, with
 * the prerequisite recorded in Proposal 164 §164.191: extend `PlaceQuery` and
 * both store adapters with price, amenity, proximity and open-now filters.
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
use Nvoos\Core\Tool\AbstractTool;

final class ListPlacesTool extends AbstractTool
{
    private const MAX_LIMIT = 100;

    /**
     * Reference filters the query contract cannot carry.
     *
     * @var list<string>
     */
    private const UNSUPPORTED = array('latitude', 'longitude', 'radius', 'price_level', 'has_amenity', 'include_closed');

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
        return 'Lists places with free-text search, category, tag and minimum-rating filters, ordered for a directory page. Radius, price band, amenity and open-now filters are declared but not available on this runtime.';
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
                'limit'          => array(
                    'type'        => 'integer',
                    'description' => 'Maximum places to return (default: 20, max: 100).',
                    'default'     => 20,
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                ),
                'latitude'       => array(
                    'type'        => 'number',
                    'description' => 'Declared for parity; not supported on this runtime.',
                    'minimum'     => -90,
                    'maximum'     => 90,
                ),
                'longitude'      => array(
                    'type'        => 'number',
                    'description' => 'Declared for parity; not supported on this runtime.',
                    'minimum'     => -180,
                    'maximum'     => 180,
                ),
                'radius'         => array(
                    'type'        => 'number',
                    'description' => 'Declared for parity; not supported on this runtime.',
                ),
                'price_level'    => array(
                    'type'        => 'integer',
                    'description' => 'Declared for parity; not supported on this runtime.',
                    'minimum'     => 1,
                    'maximum'     => 4,
                ),
                'has_amenity'    => array(
                    'type'        => 'string',
                    'description' => 'Declared for parity; not supported on this runtime.',
                ),
                'include_closed' => array(
                    'type'        => 'boolean',
                    'description' => 'Declared for parity; not supported on this runtime.',
                ),
            ),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $refused = array();

        foreach (self::UNSUPPORTED as $filter) {
            if (array_key_exists($filter, $arguments) && null !== $arguments[ $filter ] && '' !== $arguments[ $filter ]) {
                $refused[] = $filter;
            }
        }

        if (array() !== $refused) {
            return $this->errors->create(
                'unsupported_filter',
                sprintf(
                    'The filter(s) %s are not available on this runtime: the place query contract carries search, category, tags and minimum rating only. Applying them after paging would make page two disagree with page one.',
                    implode(', ', $refused)
                ),
                array('status' => 422, 'unsupported' => $refused)
            );
        }

        $minRating = null;

        if (array_key_exists('min_rating', $arguments) && is_numeric($arguments['min_rating'])) {
            $minRating = (float) $arguments['min_rating'];
        }

        $type = trim($this->stringParam($arguments, 'place_type'));

        try {
            $collection = $this->places->list(
                new PlaceQuery(
                    search: trim($this->stringParam($arguments, 'search')),
                    types: '' === $type ? array() : array($type),
                    tags: $this->stringListParam($arguments, 'tags'),
                    minRating: $minRating,
                    perPage: max(1, min(self::MAX_LIMIT, $this->intParam($arguments, 'limit', 20))),
                    orderBy: PlaceQuery::ORDER_LATEST,
                )
            );
        } catch (\InvalidArgumentException $e) {
            return $this->errors->validationFailed($e->getMessage());
        } catch (\Throwable $e) {
            return $this->errors->create('query_failed', $e->getMessage());
        }

        $rows = array();

        		foreach ($collection->items as $place) {
        			$rows[] = PlaceRow::from($place);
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
}
