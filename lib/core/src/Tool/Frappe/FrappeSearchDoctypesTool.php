<?php

/**
 * Search Frappe DocType names.
 *
 * The discovery entry point. A model that does not know the estate starts here,
 * then calls `frappe_describe_doctype` before listing anything.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

class FrappeSearchDoctypesTool extends FrappeTool
{
    public function getSlug(): string
    {
        return 'frappe_search_doctypes';
    }

    public function getName(): string
    {
        return 'Frappe Search DocTypes';
    }

    public function getDescription(): string
    {
        return 'Search DocType names on a Frappe site, optionally filtered by a text query. '
            . 'Use this first to discover which apps and records exist (for example '
            . '"Sales Invoice", "HD Ticket", "LMS Course"). Returns up to `limit` names '
            . '(default 50).';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query' => array(
                    'type'        => 'string',
                    'description' => 'Text that must appear in the DocType name. '
                        . 'Omit to list the first DocTypes alphabetically.',
                    'maxLength'   => 100,
                ),
                'limit' => array(
                    'type'        => 'integer',
                    'description' => 'Maximum names to return (1-200). Default 50.',
                    'minimum'     => 1,
                    'maximum'     => 200,
                    'default'     => 50,
                ),
            ),
            'required'             => array(),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $guard = $this->guard();

        if (null !== $guard) {
            return $guard;
        }

        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > 100) {
            return $this->errors->validationFailed(
                'The query is too long.',
                array( 'query' => array( 'Use at most 100 characters.' ) )
            );
        }

        try {
            $names = $this->client->searchDoctypes($query, $this->limitArg($arguments, 50));
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        		return $this->success(
        			sprintf('Found %d DocType%s.', count($names), 1 === count($names) ? '' : 's'),
        			array(
        				'items' => $names,
        				'count' => count($names),
        				'site'  => $this->site(),
        			)
        		);
    }
}
