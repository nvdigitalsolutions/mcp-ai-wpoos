<?php

/**
 * Partner links and identifier sync for one place.
 *
 * Port of `WP_MCP_AI_Tool_Place_Providers` (Proposal 164 §164.191).
 *
 * Three actions, two of them served:
 *
 * - `links` (default) — the place's outbound partner links, flat for existing
 *   consumers and grouped by kind for the structural view. Tripadvisor's terms
 *   forbid rendering its attribution beside a non-Tripadvisor booking function,
 *   which is why the groups exist and `needsTripadvisorAttribution` is reported.
 * - `sync` — parse a provider URL or id into the place's identifiers; a dry run
 *   returns the parsed copy without saving it.
 * - `lookup` — a Tripadvisor Content API preview. **Refused by name**: that
 *   surface needs a Tripadvisor Content API credential and client the runtime
 *   does not bind, and a preview invented from the link alone would be fiction.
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
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceLink;
use Nvoos\Core\Tool\AbstractTool;

final class PlaceProvidersTool extends AbstractTool
{
    private const ACTIONS = array('links', 'sync', 'lookup');

    private const PROVIDERS = array('tripadvisor', 'booking', 'ubereats');

    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'place_providers';
    }

    public function getName(): string
    {
        return 'Place Providers';
    }

    public function getDescription(): string
    {
        return 'Lists a place\'s partner links (reviews, booking, ordering), or syncs a partner URL or id into its identifiers. The Tripadvisor lookup preview is not available on this runtime.';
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
                'place_id' => array(
                    'type'        => 'integer',
                    'description' => 'Place ID.',
                    'minimum'     => 1,
                ),
                'action'   => array(
                    'type'        => 'string',
                    'description' => 'links: outbound links; sync: store identifiers; lookup: refused on this runtime.',
                    'enum'        => self::ACTIONS,
                    'default'     => 'links',
                ),
                'provider' => array(
                    'type'        => 'string',
                    'description' => 'Provider to sync. Required for sync.',
                    'enum'        => self::PROVIDERS,
                ),
                'value'    => array(
                    'type'        => 'string',
                    'description' => 'Provider URL, location id, hotel id or store UUID (sync).',
                ),
                'dry_run'  => array(
                    'type'        => 'boolean',
                    'description' => 'Preview a sync without saving.',
                    'default'     => false,
                ),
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
                array('place_id' => array('Provide the place ID.'))
            );
        }

        $place = $this->places->get($placeId);

        if (null === $place) {
            return $this->errors->notFound('Place not found.');
        }

        $action = strtolower(trim($this->stringParam($arguments, 'action', 'links')));

        if (! in_array($action, self::ACTIONS, true)) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported action. Use one of: %s.', $action, implode(', ', self::ACTIONS)),
                array('action' => array('Choose links, sync or lookup.'))
            );
        }

        if ('lookup' === $action) {
            return $this->errors->create(
                'lookup_unsupported',
                'The Tripadvisor lookup preview needs the Tripadvisor Content API client, which this runtime does not bind. The listing URL can still be stored with action=sync.',
                array('status' => 501)
            );
        }

        if ('sync' === $action) {
            return $this->sync($place, $arguments);
        }

        return $this->links($place);
    }

    private function links(Place $place): mixed
    {
        $groups = $this->places->providerLinks($place);

        $flat = array();

        foreach ($groups->all() as $link) {
            /** @var PlaceLink $link */
            $flat[] = $link->toArray() + array('target' => '_blank');
        }

        return $this->success(
            sprintf('%d partner %s for this place.', count($flat), 1 === count($flat) ? 'link' : 'links'),
            array(
                'place_id'  => $place->id,
                'links'     => $flat,
                'groups'    => $groups->toArray(),
                'providers' => $this->places->providers(),
                'attribution_required' => $groups->needsTripadvisorAttribution(),
            )
        );
    }

    /**
     * @param ToolArgs $arguments Tool arguments.
     */
    private function sync(Place $place, array $arguments): mixed
    {
        $provider = strtolower(trim($this->stringParam($arguments, 'provider')));
        $value    = trim($this->stringParam($arguments, 'value'));

        if (! in_array($provider, self::PROVIDERS, true)) {
            return $this->errors->validationFailed(
                sprintf('"%s" is not a supported provider. Use one of: %s.', $provider, implode(', ', self::PROVIDERS)),
                array('provider' => array('Choose tripadvisor, booking or ubereats.'))
            );
        }

        if ('' === $value) {
            return $this->errors->validationFailed(
                'A provider URL or id is required for sync.',
                array('value' => array('Provide the provider URL or identifier.'))
            );
        }

        		$dryRun = $this->boolParam($arguments, 'dry_run');

        		try {
        			// The service saves unless the caller asked for a dry run. A provider's
        			// own dry-run flag returns the place unchanged, so a preview needs
        			// `previewProviderSync()` to show what would be stored.
        			$updated = $dryRun
        				? $this->places->previewProviderSync($place, $provider, $value)
        				: $this->places->syncProvider($place, $provider, $value);
        		} catch (\InvalidArgumentException $e) {
        			return $this->errors->validationFailed($e->getMessage(), array('value' => array($e->getMessage())));
        		} catch (\Throwable $e) {
        			return $this->errors->create('sync_failed', $e->getMessage());
        		}

        return $this->success(
            $dryRun ? 'Dry run: the identifiers would be updated.' : 'Provider identifiers updated.',
            array(
                'place_id'              => $updated->id,
                'dry_run'               => $dryRun,
                'tripadvisor_location_id' => $updated->tripadvisorLocationId,
                'booking_hotel_id'      => $updated->bookingHotelId,
                'ubereats_store_id'     => $updated->ubereatsStoreId,
                'tripadvisor_url'       => $updated->socials->tripadvisor,
                'booking_url'           => $updated->socials->booking,
                'ubereats_url'          => $updated->socials->ubereats,
            )
        );
    }
}
