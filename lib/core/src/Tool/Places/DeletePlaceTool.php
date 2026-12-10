<?php

/**
 * Delete one place.
 *
 * Port of `WP_MCP_AI_Tool_Delete_Place` (Proposal 164 §164.191).
 *
 * **Capability.** The reference declares `edit_posts` but every `execute()`
 * checks `delete_posts`, and `PlaceToolCatalog` records the declared value. The
 * port enforces the enforced gate — stricter than the catalogue — for the same
 * reason as the email-marketing send tools (§164.186).
 *
 * A missing place is a not-found refusal, not a silent success: the reference
 * returns `wp_mcp_ai_not_found` before deleting, and a caller that mistyped an
 * id should learn it.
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
use Nvoos\Core\Tool\AbstractTool;

final class DeletePlaceTool extends AbstractTool
{
    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'delete_place';
    }

    public function getName(): string
    {
        return 'Delete Place';
    }

    public function getDescription(): string
    {
        return 'Permanently deletes a place. A place that does not exist is reported as not found.';
    }

    public function getRequiredCapability(): string
    {
        return 'delete_posts';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                				'place_id' => array(
                					'type'        => 'integer',
                					'description' => 'Place ID to delete.',
                					'minimum'     => 1,
                				),
                				'dry_run'  => array(
                					'type'        => 'boolean',
                					'description' => 'Describe the deletion without applying it.',
                					'default'     => false,
                				),
            ),
            'required'             => array('place_id'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'delete_posts');

        $placeId = $this->intParam($arguments, 'place_id');

        if ($placeId <= 0) {
            return $this->errors->validationFailed(
                'Place ID is required.',
                array('place_id' => array('Provide the place ID.'))
            );
        }

        		if (null === $this->places->get($placeId)) {
        			return $this->errors->notFound('Place not found.');
        		}

        		if ($this->isDryRun($arguments)) {
        			return $this->dryRunPlan(
        				'delete',
        				($placeId),
        				array('place_id' => $placeId),
        				'Dry run: the place would be deleted.'
        			);
        		}

        try {
            $deleted = $this->places->delete($placeId);
        } catch (\Throwable $e) {
            return $this->errors->create('delete_failed', $e->getMessage());
        }

        if (! $deleted) {
            return $this->errors->create(
                'delete_failed',
                'The place store reported that nothing was deleted.',
                array('status' => 500)
            );
        }

        return $this->success('Place deleted successfully.', array('place_id' => $placeId));
    }
}
