<?php

/**
 * Bulk import listings from JSON or CSV.
 *
 * Port of `WP_MCP_AI_Tool_Import_Places` (Proposal 164 §164.193).
 *
 * ## What this port keeps
 *
 * The item schema (the `create_place` argument list), the four dedupe
 * strategies that the aggregate can express, skip/update behaviour, a dry run
 * that still classifies each item, optional geocoding, and the per-item error
 * report. The mapper itself lives in `PlaceDraft`, shared with research.
 *
 * ## Deliberate reductions
 *
 * 1. **`image_sideload` is not performed.** Storing an image URL in `gallery`
 *    is the aggregate's native representation; fetching it needs an
 *    SSRF-guarded fetch contract this runtime does not bind, so the port
 *    accepts URLs and never downloads.
 * 2. **`auto_create_services` is absent.** Creating `mcp_service` records from
 *    an import is a cross-toolkit side effect with its own price/duration
 *    policy; a places import must not write another toolkit's records.
 * 3. **`source_url` is not a dedupe strategy**, because the aggregate has no
 *    source-URL field. The other four strategies are served; the item key is
 *    reported in `unsupported_fields` rather than silently ignored.
 * 4. **`parent_place_id`, `relationship_type`, `review_distribution`, the
 *    `details` bag, `hours_text`/`serve_days` and `video` have no aggregate
 *    field.** They are reported once per run.
 * 5. **`batch_size` is absent.** In WordPress it paced a cache flush between
 *    chunks; this runtime has no request-local cache to flush, and treating it
 *    as an item cap would silently truncate an import.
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
use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Tool\AbstractTool;

final class ImportPlacesTool extends AbstractTool
{
    public const SOURCES = array('json_array', 'json', 'csv');

    public const STRATEGIES = array('google_place_id', 'name', 'name_and_city', 'name_and_lat_lng');

    /** The coordinate tolerance for `name_and_lat_lng`, about 111 metres. */
    public const COORDINATE_TOLERANCE = 0.001;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
        private readonly PlaceEnrichmentStoreInterface $store,
        private readonly Geocoders $geocoders,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'import_places';
    }

    public function getName(): string
    {
        return 'Import Places';
    }

    public function getDescription(): string
    {
        return 'Bulk imports places from a JSON array, a JSON string or a CSV string, with deduplication, skip-existing, update-existing, dry-run preview and optional geocoding. Fields the runtime cannot store are reported rather than dropped silently.';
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
                'source'          => array(
                    'type'        => 'string',
                    'description' => 'json_array: pass items directly; json: pass a JSON string; csv: pass a CSV string with a header row.',
                    'enum'        => self::SOURCES,
                    'default'     => 'json_array',
                ),
                'data'            => array(
                    'type'        => 'array',
                    'description' => 'Place objects, each matching the create_place vocabulary (used when source is json_array).',
                    'items'       => array('type' => 'object'),
                ),
                'json_string'     => array(
                    'type'        => 'string',
                    'description' => 'Raw JSON containing an array of place objects (used when source is json).',
                ),
                'csv_string'      => array(
                    'type'        => 'string',
                    'description' => 'Raw CSV with a header row (used when source is csv).',
                ),
                'skip_existing'   => array(
                    'type'        => 'boolean',
                    'description' => 'Skip places that already exist.',
                    'default'     => true,
                ),
                'update_existing' => array(
                    'type'        => 'boolean',
                    'description' => 'Update existing places instead of skipping them.',
                    'default'     => false,
                ),
                'dedup_strategy'  => array(
                    'type'        => 'string',
                    'description' => 'How an existing place is recognised.',
                    'enum'        => self::STRATEGIES,
                    'default'     => 'name_and_city',
                ),
                'dry_run'         => array(
                    'type'        => 'boolean',
                    'description' => 'Classify every item without creating or updating anything.',
                    'default'     => false,
                ),
                'auto_geocode'    => array(
                    'type'        => 'boolean',
                    'description' => 'Geocode items that carry no coordinates.',
                    'default'     => true,
                ),
                'image_url_field' => array(
                    'type'        => 'string',
                    'description' => 'Item key holding one image URL or a list of them; the URLs are stored in the gallery and never downloaded.',
                    'default'     => 'image_url',
                ),
            ),
            'required'             => array(),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $strategy = strtolower(trim($this->stringParam($arguments, 'dedup_strategy', 'name_and_city')));

        if (! in_array($strategy, self::STRATEGIES, true)) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported dedupe strategy.', $strategy),
                array('dedup_strategy' => array('Use one of: ' . implode(', ', self::STRATEGIES) . '.'))
            );
        }

        try {
            $items = $this->items($arguments);
        } catch (InvalidArgumentException $error) {
            return $this->errors->validationFailed($error->getMessage(), array('data' => array($error->getMessage())));
        }

        if (array() === $items) {
            return $this->errors->create(
                'empty_data',
                'No place data was provided, or the data is empty.',
                array('status' => 422)
            );
        }

        $dryRun        = $this->boolParam($arguments, 'dry_run');
        $skipExisting  = $this->boolParam($arguments, 'skip_existing', true);
        $updateExisting = $this->boolParam($arguments, 'update_existing');
        $autoGeocode   = $this->boolParam($arguments, 'auto_geocode', true);
        $imageField    = trim($this->stringParam($arguments, 'image_url_field', 'image_url'));
        $imageField    = '' === $imageField ? 'image_url' : $imageField;

        $result = array(
            'total'              => count($items),
            'created'            => 0,
            'updated'            => 0,
            'skipped'            => 0,
            'failed'             => 0,
            'would_create'       => 0,
            'would_update'       => 0,
            'geocoded'           => 0,
            'ids'                => array(),
            'errors'             => array(),
            'unsupported_fields' => array(),
            'dry_run'            => $dryRun,
        );

        $unsupported = array();

        foreach (array_values($items) as $index => $item) {
            if (! is_array($item)) {
                ++$result['failed'];
                $result['errors'][] = array('index' => $index, 'error' => 'Each item must be an object.');

                continue;
            }

            if (! isset($item['gallery']) && '' !== $imageField && array_key_exists($imageField, $item)) {
                $item['gallery'] = $item[ $imageField ];
            }

            try {
                $draft = PlaceDraft::fromArray($item);
            } catch (InvalidArgumentException $error) {
                ++$result['failed'];
                $result['errors'][] = array('index' => $index, 'error' => $error->getMessage());

                continue;
            }

            foreach ($draft->unsupported() as $field) {
                $unsupported[ $field ] = true;
            }

            $existing = ( $skipExisting || $updateExisting )
                ? $this->findExisting($strategy, $draft)
                : null;

            if (null !== $existing && $skipExisting && ! $updateExisting) {
                ++$result['skipped'];

                continue;
            }

            if ($dryRun) {
                if (null !== $existing && $updateExisting) {
                    ++$result['would_update'];
                } else {
                    ++$result['would_create'];
                }

                continue;
            }

            $geocoded = null;

            if ($autoGeocode && null === $draft->coordinates()) {
                $geocoded = $this->geocode($draft);

                if (null !== $geocoded) {
                    ++$result['geocoded'];
                }
            }

            try {
                if (null !== $existing && $updateExisting) {
                    $stored = $this->places->save($draft->applyTo($existing, $geocoded));

                    ++$result['updated'];
                } else {
                    $stored = $this->places->save($draft->create($geocoded));

                    ++$result['created'];
                }
            } catch (\Throwable $error) {
                ++$result['failed'];
                $result['errors'][] = array(
                    'index' => $index,
                    'name'  => $draft->title(),
                    'error' => $error->getMessage(),
                );

                continue;
            }

            if (null !== $stored->id) {
                $result['ids'][] = $stored->id;
            }
        }

        $result['unsupported_fields'] = array_keys($unsupported);
        sort($result['unsupported_fields']);

        $message = $dryRun
            ? sprintf(
                'Dry run: %d would be created, %d updated, %d skipped, %d failed.',
                $result['would_create'],
                $result['would_update'],
                $result['skipped'],
                $result['failed']
            )
            : sprintf(
                'Import complete: %d created, %d updated, %d skipped, %d failed.',
                $result['created'],
                $result['updated'],
                $result['skipped'],
                $result['failed']
            );

        return $this->success($message, $result);
    }

    /**
     * Parse the requested source into a list of item maps.
     *
     * @param ToolArgs $arguments Tool arguments.
     *
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException When the payload is missing or malformed.
     */
    private function items(array $arguments): array
    {
        $source = strtolower(trim($this->stringParam($arguments, 'source', 'json_array')));

        switch ($source) {
            case 'json_array':
                return $this->normaliseItems($this->arrayParam($arguments, 'data'));

            case 'json':
                $raw = $this->stringParam($arguments, 'json_string');

                if ('' === $raw) {
                    throw new InvalidArgumentException('json_string is required when source is json.');
                }

                $decoded = json_decode($raw, true);

                if (JSON_ERROR_NONE !== json_last_error()) {
                    throw new InvalidArgumentException('Invalid JSON: ' . json_last_error_msg() . '.');
                }

                return $this->normaliseItems(is_array($decoded) ? $decoded : array());

            case 'csv':
                $raw = $this->stringParam($arguments, 'csv_string');

                if ('' === $raw) {
                    throw new InvalidArgumentException('csv_string is required when source is csv.');
                }

                return $this->csv($raw);

            default:
                throw new InvalidArgumentException('Unknown source format: ' . $source . '.');
        }
    }

    /**
     * Accept a list, a `{places: [...]}` envelope, or a single object.
     *
     * @param array<array-key, mixed> $decoded Decoded payload.
     *
     * @return list<array<string, mixed>>
     */
    private function normaliseItems(array $decoded): array
    {
        if (array() === $decoded) {
            return array();
        }

        if (array_is_list($decoded)) {
            return array_values(array_filter($decoded, 'is_array'));
        }

        if (isset($decoded['places']) && is_array($decoded['places'])) {
            return array_values(array_filter($decoded['places'], 'is_array'));
        }

        if (isset($decoded['name'])) {
            return array($decoded);
        }

        return array();
    }

    /**
     * Parse a CSV string (RFC 4180 through `fgetcsv`) into item maps.
     *
     * @return list<array<string, mixed>>
     */
    private function csv(string $csv): array
    {
        // A spreadsheet export routinely starts with a UTF-8 BOM; leaving it
        // attached renames the first header to "\u{FEFF}name" and every item
        // then fails the required-name check.
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;

        $handle = fopen('php://temp', 'r+');

        if (false === $handle) {
            throw new InvalidArgumentException('Could not open a temporary stream for CSV parsing.');
        }

        fwrite($handle, $csv);
        rewind($handle);

        $headers = null;
        $items   = array();

        while (false !== ( $row = fgetcsv($handle) )) {
            if (null === $headers) {
                $headers = array_map(
                    static fn (mixed $header): string => trim((string) $header),
                    $row
                );
                continue;
            }

            $nonEmpty = array_filter(
                $row,
                static fn (mixed $value): bool => null !== $value && '' !== trim((string) $value)
            );

            if (array() === $nonEmpty) {
                continue;
            }

            $item = array();

            foreach ($headers as $index => $header) {
                if ('' === $header) {
                    continue;
                }

                $item[ $header ] = isset($row[ $index ]) ? trim((string) $row[ $index ]) : '';
            }

            $items[] = $item;
        }

        fclose($handle);

        return $items;
    }

    /**
     * The stored place a strategy says this item duplicates, when any.
     */
    private function findExisting(string $strategy, PlaceDraft $draft): ?Place
    {
        if ('google_place_id' === $strategy) {
            $id = $draft->googlePlaceId();

            return null === $id ? null : $this->store->findByGooglePlaceId($id);
        }

        if ('name_and_city' === $strategy) {
            $city = $draft->city();

            if (null === $city) {
                return null;
            }

            return $this->findByName(
                $draft->title(),
                static fn (Place $place): bool => null !== $place->address?->city
                    && 0 === strcasecmp($place->address->city, $city)
            );
        }

        if ('name_and_lat_lng' === $strategy) {
            $point = $draft->coordinates();

            if (null === $point) {
                return null;
            }

            return $this->findByName(
                $draft->title(),
                static fn (Place $place): bool => null !== $place->coordinates
                    && abs($place->coordinates->latitude - $point->latitude) <= self::COORDINATE_TOLERANCE
                    && abs($place->coordinates->longitude - $point->longitude) <= self::COORDINATE_TOLERANCE
            );
        }

        return $this->findByName($draft->title());
    }

    /**
     * Exact title match, narrowed by an optional predicate.
     *
     * The store's search is a substring match over title and body, so it is
     * used as the index and the exact comparison happens here. One page at the
     * maximum size bounds the scan; a directory large enough to exceed it wants
     * a store-native `findByName()`, which is recorded as a follow-up.
     *
     * @param callable(Place): bool|null $narrow Extra predicate.
     */
    private function findByName(string $title, ?callable $narrow = null): ?Place
    {
        $page = $this->places->list(
            new PlaceQuery(
                search: $title,
                perPage: PlaceQuery::MAX_PER_PAGE,
                orderBy: PlaceQuery::ORDER_NAME,
            )
        );

        foreach ($page->items as $place) {
            if (0 !== strcasecmp(trim($place->title), trim($title))) {
                continue;
            }

            if (null !== $narrow && ! $narrow($place)) {
                continue;
            }

            return $place;
        }

        return null;
    }

    /**
     * Resolve coordinates for an item, or null when no geocoder can.
     *
     * A geocoding failure does not fail the item: the listing is still a real
     * record, and `enrich_place_coordinates` exists to retry it.
     */
    private function geocode(PlaceDraft $draft): ?GeoPoint
    {
        try {
            $geocoder = $this->geocoders->resolve(Geocoders::AUTO);
        } catch (InvalidArgumentException) {
            return null;
        }

        try {
            return $geocoder->geocode($draft->addressQuery());
        } catch (\Throwable) {
            return null;
        }
    }
}
