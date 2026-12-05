<?php

/**
 * List documents from a Frappe DocType.
 *
 * The workhorse: `frappe.get_list` semantics, equality filters only, a hard row
 * cap, and a projection that asks the caller to pass `fields` when the result
 * would be too large.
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

class FrappeListDocumentsTool extends FrappeTool
{
    public function getSlug(): string
    {
        return 'frappe_list_documents';
    }

    public function getName(): string
    {
        return 'Frappe List Documents';
    }

    public function getDescription(): string
    {
        return 'List documents from a Frappe DocType, like frappe.get_list. Pass `fields` to '
            . 'select columns and keep the response small; `filters` is a flat object of '
            . 'equality matches (field: value). Read-only. Use frappe_describe_doctype first '
            . 'when field names are unknown.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'doctype'  => array(
                    'type'        => 'string',
                    'description' => 'The DocType name.',
                    'minLength'   => 1,
                    'maxLength'   => 100,
                ),
                'fields'   => array(
                    'type'        => 'array',
                    'description' => 'Field names to return. Omit for every field; prefer a small list.',
                    'items'       => array(
                        'type'      => 'string',
                        'maxLength' => 64,
                    ),
                    'maxItems'    => 50,
                ),
                'filters'  => array(
                    'type'                 => 'object',
                    'description'          => 'Equality filters: field name to value. '
                        . 'Use frappe_count_documents for a total.',
                    'additionalProperties' => array(
                        'type' => array( 'string', 'number', 'boolean', 'null' ),
                    ),
                    'maxProperties'        => 20,
                ),
                'order_by' => array(
                    'type'        => 'string',
                    'description' => 'One field and direction, for example "modified desc".',
                    'maxLength'   => 100,
                ),
                'limit'    => array(
                    'type'        => 'integer',
                    'description' => 'Maximum rows (1-200). Default 20.',
                    'minimum'     => 1,
                    'maximum'     => 200,
                    'default'     => 20,
                ),
                'start'    => array(
                    'type'        => 'integer',
                    'description' => 'Offset for pagination. Default 0.',
                    'minimum'     => 0,
                    'maximum'     => 1000000,
                    'default'     => 0,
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
                array( 'doctype' => array( 'Use the exact DocType name, for example "Sales Invoice".' ) )
            );
        }

        $fields = $this->fieldsArg($arguments);

        if (null === $fields) {
            return $this->errors->validationFailed(
                'The fields list is invalid.',
                array( 'fields' => array( 'Use up to 50 plain field names.' ) )
            );
        }

        $filters = $this->filtersArg($arguments);

        if (null === $filters) {
            return $this->errors->validationFailed(
                'The filters map is invalid.',
                array( 'filters' => array( 'Use up to 20 field/value equality pairs; values must be scalar.' ) )
            );
        }

        $orderBy = $this->orderByArg($arguments);

        if (null === $orderBy) {
            return $this->errors->validationFailed(
                'The order_by value is invalid.',
                array( 'order_by' => array( 'Use "field asc" or "field desc".' ) )
            );
        }

        try {
            $result = $this->client->listDocuments(
                $doctype,
                $fields,
                $filters,
                $orderBy,
                $this->limitArg($arguments, 20),
                $this->startArg($arguments)
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $items = array();

        foreach ($result['documents'] as $document) {
            $items[] = $this->redact($document);
        }

        $payload = array(
            'doctype'       => $doctype,
            'site'          => $this->site(),
            'items'         => $items,
            'count'         => count($items),
            'has_next_page' => ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf('Listed %d %s document%s.', count($items), $doctype, 1 === count($items) ? '' : 's'),
            $payload
        );
    }
}
