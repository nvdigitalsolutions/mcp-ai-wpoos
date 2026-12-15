<?php

/**
 * Read one place.
 *
 * Port of `WP_MCP_AI_Tool_Get_Place` (Proposal 164 §164.191). One lookup
 * through `PlacesService`, projected through `PlaceRow` so the payload matches
 * the WordPress shape key for key.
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

final class GetPlaceTool extends AbstractTool
{
    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly PlacesService $places,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'get_place';
    }

    public function getName(): string
    {
        return 'Get Place';
    }

    public function getDescription(): string
    {
        return 'Returns one place: name, description, type, tags, address and components, coordinates, contact details, rating, price level, hours, amenities, Google place id and social links.';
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
                    'description' => 'Place ID to retrieve.',
                    'minimum'     => 1,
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

        return $this->success(
            'Place loaded.',
            array('place' => PlaceRow::from($place))
        );
    }
}
