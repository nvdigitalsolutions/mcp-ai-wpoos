<?php

/**
 * Fill in missing coordinates for one place or a batch.
 *
 * Port of `WP_MCP_AI_Tool_Enrich_Place_Coordinates` (Proposal 164 §164.192).
 *
 * ## Corrections
 *
 * 1. **No hard-coded tenant.** The reference built `title, city, country` from
 *    `_place_address_components` and nothing else, which is correct for one
 *    directory and wrong for a place with no city. The query here is assembled
 *    from whichever address parts exist (city, then state, then country) and
 *    each part is skipped when the title already contains it.
 * 2. **A dry run is not a failure.** The reference tallied on `latitude`, so a
 *    preview item — which by definition has none — counted as `failed`. A dry
 *    run now tallies `would_enrich`, and `enriched` stays 0 because nothing was
 *    written.
 * 3. **`auto` has one definition.** It is resolved by `Geocoders`, the first
 *    configured geocoder in binding order, not by a `class_exists()` check.
 * 4. **A named provider without credentials is refused up front**, not once per
 *    item: a batch of ten should not make ten identical failures.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Places;

use Nvoos\Core\Application\Places\Geocoders;
use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\GeocoderInterface;
use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Tool\AbstractTool;

final class EnrichPlaceCoordinatesTool extends AbstractTool
{
    public const PROVIDERS = array('auto', 'google', 'nominatim');

    public const MAX_BATCH = 50;

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
        private readonly PlaceEnrichmentStoreInterface $candidates,
        private readonly Geocoders $geocoders,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'enrich_place_coordinates';
    }

    public function getName(): string
    {
        return 'Enrich Place Coordinates';
    }

    public function getDescription(): string
    {
        return 'Geocodes places to fill in missing latitude and longitude, one place or a batch. Uses Google Maps when a key is configured and otherwise Nominatim (OpenStreetMap); dry_run previews without saving.';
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
                    'description' => 'Place ID to geocode. Omit to run in batch mode.',
                    'minimum'     => 1,
                ),
                'provider'   => array(
                    'type'        => 'string',
                    'description' => 'Geocoding provider. auto prefers Google when a key exists, otherwise Nominatim.',
                    'enum'        => self::PROVIDERS,
                    'default'     => 'auto',
                ),
                'batch_size' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum places to process in batch mode.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_BATCH,
                    'default'     => 10,
                ),
                'dry_run'    => array(
                    'type'        => 'boolean',
                    'description' => 'Preview geocoding without saving.',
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

        $placeId    = $this->intParam($arguments, 'place_id');
        $batch      = max(1, min(self::MAX_BATCH, $this->intParam($arguments, 'batch_size', 10)));
        $dryRun     = $this->boolParam($arguments, 'dry_run');
        $preference = strtolower(trim($this->stringParam($arguments, 'provider', 'auto')));

        if (! in_array($preference, self::PROVIDERS, true)) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported geocoding provider.', $preference),
                array('provider' => array('Choose auto, google or nominatim.'))
            );
        }

        try {
            $geocoder = $this->geocoders->resolve($preference);
        } catch (\InvalidArgumentException $error) {
            return $this->errors->create(
                'missing_key',
                $error->getMessage(),
                array('status' => 400)
            );
        }

        if (! $geocoder->isConfigured()) {
            return $this->errors->create(
                'missing_key',
                sprintf('The %s geocoder is not configured; add the credential it needs or choose another provider.', $geocoder->label()),
                array('status' => 400)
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

            $item = $this->enrich($place, $geocoder, $dryRun);

            $tally['items'][] = $item;
            $tally            = $this->tally($tally, $item);

            return $this->reply($place->id, $geocoder->id(), $dryRun, $tally, (string) $item['message']);
        }

        $places = $this->candidates->missingCoordinates($batch);

        foreach ($places as $place) {
            $item             = $this->enrich($place, $geocoder, $dryRun);
            $tally['items'][] = $item;
            $tally            = $this->tally($tally, $item);
        }

        $processed = count($tally['items']);

        $message = $dryRun
            ? sprintf('Dry run: would geocode %d of %d places.', $tally['would_enrich'], $processed)
            : sprintf('Enriched %d of %d places with coordinates.', $tally['enriched'], $processed);

        return $this->reply(null, $geocoder->id(), $dryRun, $tally, $message);
    }

    /**
     * Geocode one place, honouring the dry run.
     *
     * @return array<string, mixed>
     */
    private function enrich(Place $place, GeocoderInterface $geocoder, bool $dryRun): array
    {
        $item = array(
            'place_id'  => $place->id,
            'name'      => $place->title,
            'latitude'  => null,
            'longitude' => null,
            'message'   => '',
        );

        if (null !== $place->coordinates) {
            $item['latitude']  = $place->coordinates->latitude;
            $item['longitude'] = $place->coordinates->longitude;
            $item['skipped']   = true;
            $item['message']   = 'Already has coordinates.';

            return $item;
        }

        $query = $this->query($place);

        if ($dryRun) {
            $item['skipped']      = true;
            $item['would_enrich'] = true;
            $item['message']      = 'Would geocode: ' . $query;

            return $item;
        }

        try {
            $point = $geocoder->geocode($query);
        } catch (\Throwable $error) {
            $item['message'] = $error->getMessage();

            return $item;
        }

        if (null === $point) {
            $item['message'] = 'Geocoding failed: the address could not be resolved.';

            return $item;
        }

        $this->places->save($place->withCoordinates($point));

        $item['enriched']  = true;
        $item['latitude']  = $point->latitude;
        $item['longitude'] = $point->longitude;
        $item['message']   = sprintf('Geocoded: %.6f, %.6f', $point->latitude, $point->longitude);

        return $item;
    }

    /**
     * The address string to geocode.
     *
     * Title first, then the address parts a directory actually stores. A part
     * already present in the title is not repeated (`Rick's Cafe, Negril`
     * rather than `Rick's Cafe Negril, Negril`); a part already present in a
     * previous part is not repeated either.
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
    private function reply(?int $placeId, string $provider, bool $dryRun, array $tally, string $message): array
    {
        return $this->success(
            $message,
            array(
                'place_id'     => $placeId,
                'provider'     => $provider,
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
