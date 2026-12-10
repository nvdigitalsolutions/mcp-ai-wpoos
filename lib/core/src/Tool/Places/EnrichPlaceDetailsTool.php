<?php

/**
 * Fill in missing Google Places facts for one place or a batch.
 *
 * Port of `WP_MCP_AI_Tool_Enrich_Place_Details` (Proposal 164 §164.192).
 *
 * ## Corrections
 *
 * 1. **No hard-coded tenant.** The reference appended `' Sri Lanka'` to every
 *    search query, which is wrong for every directory that is not in Sri Lanka
 *    and quietly biases results for one that is elsewhere. The query is built
 *    from the place's own address parts.
 * 2. **A stored Google id skips the text search.** The reference always
 *    searched, even when the place already had an id and only a phone number
 *    was missing. A place with an id goes straight to Place Details, which is
 *    both cheaper (one call instead of two) and more accurate (the id *is* the
 *    match).
 * 3. **A dry run is not a failure.** The reference tallied on `enriched`, so a
 *    preview item counted as `failed`. A dry run now tallies `would_enrich`.
 * 4. **"Nothing added" is not "everything present".** The reference reported
 *    "All requested fields already present" even when Google simply returned
 *    no value for an empty field. The two are now distinct messages.
 * 5. **Places API (New).** See `GooglePlacesClient` for the surface change; the
 *    toolkit's field vocabulary is unchanged, so a stored allow-list keeps
 *    working.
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
use Nvoos\Core\Domain\Contract\GooglePlacesClientInterface;
use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Tool\AbstractTool;

final class EnrichPlaceDetailsTool extends AbstractTool
{
    public const ALL_FIELDS = array('rating', 'place_id', 'phone', 'website', 'price_level');

    public const MAX_BATCH = 20;

    /** The fields a Place Details call can serve. */
    private const DETAIL_FIELDS = array('place_id', 'phone', 'website', 'price_level');

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
        private readonly PlaceEnrichmentStoreInterface $candidates,
        private readonly GooglePlacesClientInterface $google,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'enrich_place_details';
    }

    public function getName(): string
    {
        return 'Enrich Place Details';
    }

    public function getDescription(): string
    {
        return 'Enriches places from Google Places: rating, Google place id, phone, website and price level. Fills only empty fields; dry_run previews without saving. Requires a Google Places API key.';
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
                'place_id'   => array(
                    'type'        => 'integer',
                    'description' => 'Place ID to enrich. Omit to run in batch mode.',
                    'minimum'     => 1,
                ),
                'batch_size' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum places when enriching in batch mode.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_BATCH,
                    'default'     => 5,
                ),
                'fields'     => array(
                    'type'        => 'array',
                    'description' => 'Fields to fetch. Default: all.',
                    'items'       => array(
                        'type' => 'string',
                        'enum' => self::ALL_FIELDS,
                    ),
                ),
                'dry_run'    => array(
                    'type'        => 'boolean',
                    'description' => 'Preview results without saving.',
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

        $placeId = $this->intParam($arguments, 'place_id');
        $batch   = max(1, min(self::MAX_BATCH, $this->intParam($arguments, 'batch_size', 5)));
        $dryRun  = $this->boolParam($arguments, 'dry_run');

        $requested = $this->requestedFields($arguments);

        if (array() === $requested) {
            return $this->errors->validationFailed(
                'None of the requested fields is supported.',
                array('fields' => array('Use one of: ' . implode(', ', self::ALL_FIELDS) . '.'))
            );
        }

        $tally = array(
            'enriched'     => 0,
            'skipped'      => 0,
            'failed'       => 0,
            'would_enrich' => 0,
            'items'        => array(),
        );

        if ($placeId > 0) {
            $place = $this->places->get($placeId);

            if (null === $place) {
                return $this->errors->notFound('Place not found.');
            }

            $item = $this->enrich($place, $requested, $dryRun);

            $tally['items'][] = $item;
            $tally            = $this->tally($tally, $item);

            return $this->reply($place->id, $dryRun, $tally, (string) $item['message']);
        }

        $places = $this->candidates->missingDetails($batch);

        foreach ($places as $place) {
            $item             = $this->enrich($place, $requested, $dryRun);
            $tally['items'][] = $item;
            $tally            = $this->tally($tally, $item);
        }

        $processed = count($tally['items']);

        $message = $dryRun
            ? sprintf('Dry run: would enrich %d of %d places.', $tally['would_enrich'], $processed)
            : sprintf('Enriched %d of %d places.', $tally['enriched'], $processed);

        return $this->reply(null, $dryRun, $tally, $message);
    }

    /**
     * The requested fields, restricted to the supported vocabulary.
     *
     * An absent argument means "all"; an argument whose entries are all unknown
     * means the caller is confused and is refused rather than silently given
     * all five (which would also bill for all five).
     *
     * @param ToolArgs $arguments Tool arguments.
     *
     * @return list<string>
     */
    private function requestedFields(array $arguments): array
    {
        if (! array_key_exists('fields', $arguments) || ! is_array($arguments['fields'])) {
            return self::ALL_FIELDS;
        }

        $fields = array();

        foreach ($arguments['fields'] as $field) {
            $field = is_string($field) ? strtolower(trim($field)) : '';

            if (in_array($field, self::ALL_FIELDS, true) && ! in_array($field, $fields, true)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * Enrich one place, honouring the dry run.
     *
     * @param list<string> $requested Fields the caller asked for.
     *
     * @return array<string, mixed>
     */
    private function enrich(Place $place, array $requested, bool $dryRun): array
    {
        $item = array(
            'place_id' => $place->id,
            'name'     => $place->title,
            'enriched' => false,
            'added'    => array(),
            'message'  => '',
        );

        $wanted = $this->wanted($place, $requested);

        if (array() === $wanted) {
            $item['skipped'] = true;
            $item['message'] = 'All requested fields already present.';

            return $item;
        }

        if ($dryRun) {
            $item['skipped']      = true;
            $item['would_enrich'] = true;
            $item['would_add']    = $wanted;
            $item['message']      = sprintf('Would enrich %s: %s.', $place->title, implode(', ', $wanted));

            return $item;
        }

        try {
            $row = $this->lookup($place, $wanted);
        } catch (\Throwable $error) {
            $item['message'] = $error->getMessage();

            return $item;
        }

        if (null === $row) {
            $item['message'] = 'Not found in Google Places.';

            return $item;
        }

        $updates = array();

        if (in_array('place_id', $wanted, true) && isset($row['googlePlaceId'])) {
            $updates['googlePlaceId'] = (string) $row['googlePlaceId'];
        }

        if (in_array('rating', $wanted, true) && isset($row['rating']) && is_numeric($row['rating'])) {
            try {
                $updates['rating'] = new PlaceRating(
                    (float) $row['rating'],
                    isset($row['reviewsCount']) && is_numeric($row['reviewsCount'])
                        ? max(0, (int) $row['reviewsCount'])
                        : 0
                );
            } catch (\InvalidArgumentException) {
                // A rating outside 0–5 is Google's bug, not a reason to fail the
                // item; the other requested fields can still land.
            }
        }

        if (in_array('phone', $wanted, true) && isset($row['phone']) && '' !== trim((string) $row['phone'])) {
            $updates['phone'] = (string) $row['phone'];
        }

        if (in_array('website', $wanted, true) && isset($row['website']) && '' !== trim((string) $row['website'])) {
            $updates['website'] = (string) $row['website'];
        }

        if (in_array('price_level', $wanted, true) && isset($row['priceLevel']) && is_numeric($row['priceLevel'])) {
            $level = (int) $row['priceLevel'];

            if ($level >= 1 && $level <= 4) {
                $updates['priceLevel'] = $level;
            }
        }

        if (array() === $updates) {
            $item['skipped'] = true;
            $item['message'] = 'Google Places returned no value for: ' . implode(', ', $wanted) . '.';

            return $item;
        }

        $updated = $place->withGoogleFacts(
            googlePlaceId: $updates['googlePlaceId'] ?? null,
            rating: $updates['rating'] ?? null,
            phone: $updates['phone'] ?? null,
            website: $updates['website'] ?? null,
            priceLevel: $updates['priceLevel'] ?? null,
        );

        $this->places->save($updated);

        $item['enriched'] = true;
        $item['added']    = array_keys($updates);

        foreach (array('googlePlaceId', 'rating', 'phone', 'website', 'priceLevel') as $key) {
            if (array_key_exists($key, $updates)) {
                $item[ $key ] = $updates[ $key ] instanceof PlaceRating
                    ? $updates[ $key ]->value
                    : $updates[ $key ];
            }
        }

        $item['message'] = 'Added: ' . implode(', ', array_keys($updates)) . '.';

        return $item;
    }

    /**
     * The requested fields that are currently empty.
     *
     * @param list<string> $requested Fields the caller asked for.
     *
     * @return list<string>
     */
    private function wanted(Place $place, array $requested): array
    {
        $wanted = array();

        foreach ($requested as $field) {
            $empty = match ($field) {
                'place_id'    => null === $place->googlePlaceId || '' === trim($place->googlePlaceId),
                'rating'      => null === $place->rating,
                'phone'       => null === $place->phone || '' === trim($place->phone),
                'website'     => null === $place->website || '' === trim($place->website),
                'price_level' => null === $place->priceLevel,
                default       => false,
            };

            if ($empty) {
                $wanted[] = $field;
            }
        }

        return $wanted;
    }

    /**
     * The API row for a place, searching only when there is something to find.
     *
     * A place with an id can be looked up directly. A place without one, or a
     * place that needs its rating, must be searched — Text Search is the only
     * surface that returns a rating without a details call.
     *
     * @param list<string> $wanted Fields that are empty.
     *
     * @return array<string, mixed>|null
     */
    private function lookup(Place $place, array $wanted): ?array
    {
        $id = null === $place->googlePlaceId ? '' : trim($place->googlePlaceId);

        $needsSearch = '' === $id || in_array('rating', $wanted, true);

        $found = array();

        if ($needsSearch) {
            $results = $this->google->searchText($this->query($place), null, 1500, null, 1);

            if (array() === $results) {
                return null;
            }

            $found = $results[0];
            $id    = isset($found['googlePlaceId']) ? (string) $found['googlePlaceId'] : $id;
        }

        $details = array();

        $detailWanted = array_values(array_intersect($wanted, self::DETAIL_FIELDS));

        if ('' !== $id && array() !== $detailWanted) {
            $details = $this->google->details($id, $detailWanted) ?? array();
        }

        // Details adds phone/website/price; the search row keeps the name and
        // rating. Details wins for any key it carries, because it was fetched
        // by id rather than matched by text.
        return array_merge($found, $details);
    }

    /**
     * The text-search query: title plus the address parts that exist.
     */
    private function query(Place $place): string
    {
        $query = $place->title;
        $lower = strtolower($query);

        if (null === $place->address) {
            return $query;
        }

        foreach (array($place->address->city, $place->address->state, $place->address->country) as $part) {
            if (null === $part) {
                continue;
            }

            $needle = strtolower($part);

            if (str_contains($lower, $needle)) {
                continue;
            }

            $query .= ', ' . $part;
            $lower .= ', ' . $needle;
        }

        return $query;
    }

    /**
     * @param array<string, mixed> $tally Running counts.
     * @param array<string, mixed> $item  One item result.
     *
     * @return array<string, mixed>
     */
    private function tally(array $tally, array $item): array
    {
        if (true === ( $item['enriched'] ?? false )) {
            ++$tally['enriched'];
        } elseif (true === ( $item['would_enrich'] ?? false )) {
            ++$tally['would_enrich'];
        } elseif (true === ( $item['skipped'] ?? false )) {
            ++$tally['skipped'];
        } else {
            ++$tally['failed'];
        }

        return $tally;
    }

    /**
     * @param array<string, mixed> $tally Counts and items.
     *
     * @return array<string, mixed>
     */
    private function reply(?int $placeId, bool $dryRun, array $tally, string $message): array
    {
        return $this->success(
            $message,
            array(
                'place_id'     => $placeId,
                'dry_run'      => $dryRun,
                'enriched'     => $tally['enriched'],
                'skipped'      => $tally['skipped'],
                'failed'       => $tally['failed'],
                'would_enrich' => $tally['would_enrich'],
                'items'        => $tally['items'],
            )
        );
    }
}
