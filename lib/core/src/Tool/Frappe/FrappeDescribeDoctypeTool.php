<?php

/**
 * Describe one Frappe DocType.
 *
 * The second step of schema-first discovery: fields, types, options, required
 * flags, and whether the integration user may read/write/submit.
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

class FrappeDescribeDoctypeTool extends FrappeTool
{
    public function getSlug(): string
    {
        return 'frappe_describe_doctype';
    }

    public function getName(): string
    {
        return 'Frappe Describe DocType';
    }

    public function getDescription(): string
    {
        return 'Describe a Frappe DocType: module, whether it is a child table or submittable, '
            . 'its fields (name, type, label, options, required, read-only) and the permission '
            . 'booleans for the connected user. Call this before listing a DocType whose field '
            . 'names you do not know.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'doctype' => array(
                    'type'        => 'string',
                    'description' => 'The DocType name, exactly as returned by frappe_search_doctypes.',
                    'minLength'   => 1,
                    'maxLength'   => 100,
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

        try {
            $schema = $this->client->describeDoctype($doctype);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $payload = array_merge(
            array(
                'doctype' => $doctype,
                'site'    => $this->site(),
            ),
            $schema
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(sprintf('Described DocType %s.', $doctype), $payload);
    }
}
