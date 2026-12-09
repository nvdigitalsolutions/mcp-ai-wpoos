<?php

/**
 * Count documents matching equality filters.
 *
 * A cheap total when the model does not need the rows. Same permission and
 * filter semantics as `frappe_list_documents`.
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

class FrappeCountDocumentsTool extends FrappeTool
{
    public function getSlug(): string
    {
        return 'frappe_count_documents';
    }

    public function getName(): string
    {
        return 'Frappe Count Documents';
    }

    public function getDescription(): string
    {
        return 'Count documents in a Frappe DocType that match equality filters. '
            . 'Cheaper than listing when only a total is needed.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'doctype' => array(
                    'type'        => 'string',
                    'description' => 'The DocType name.',
                    'minLength'   => 1,
                    'maxLength'   => 100,
                ),
                'filters' => array(
                    'type'                 => 'object',
                    'description'          => 'Equality filters: field name to value.',
                    'additionalProperties' => array(
                        'type' => array( 'string', 'number', 'boolean', 'null' ),
                    ),
                    'maxProperties'        => 20,
                ),
            ),
            'required'             => array( 'doctype' ),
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

        $doctype = $this->doctypeArg($arguments);

        if ('' === $doctype) {
            return $this->errors->validationFailed(
                'A valid DocType name is required.',
                array( 'doctype' => array( 'Use the exact DocType name.' ) )
            );
        }

        $filters = $this->filtersArg($arguments);

        if (null === $filters) {
            return $this->errors->validationFailed(
                'The filters map is invalid.',
                array( 'filters' => array( 'Use up to 20 field/value equality pairs; values must be scalar.' ) )
            );
        }

        try {
            $count = $this->client->countDocuments($doctype, $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        return $this->success(
            sprintf('Counted %d %s document%s.', $count, $doctype, 1 === $count ? '' : 's'),
            array(
                'doctype' => $doctype,
                'site'    => $this->site(),
                'count'   => $count,
            )
        );
    }
}
