<?php

/**
 * Read one Frappe document.
 *
 * Secret-like fields are removed recursively before the document reaches the
 * model. `fields` keeps the payload small when the caller knows the shape.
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

class FrappeGetDocumentTool extends FrappeTool
{
    public function getSlug(): string
    {
        return 'frappe_get_document';
    }

    public function getName(): string
    {
        return 'Frappe Get Document';
    }

    public function getDescription(): string
    {
        return 'Read one Frappe document by DocType and name. Pass `fields` to keep the '
            . 'response small. Secret-like fields (password, token, api secret, private key) '
            . 'are removed from the result.';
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
                'name'    => array(
                    'type'        => 'string',
                    'description' => 'The document name (id).',
                    'minLength'   => 1,
                    'maxLength'   => 140,
                ),
                'fields'  => array(
                    'type'        => 'array',
                    'description' => 'Field names to return. Omit for every field.',
                    'items'       => array(
                        'type'      => 'string',
                        'maxLength' => 64,
                    ),
                    'maxItems'    => 50,
                ),
            ),
            'required'             => array( 'doctype', 'name' ),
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
        $name    = $this->nameArg($arguments);

        if ('' === $doctype || '' === $name) {
            return $this->errors->validationFailed(
                'A valid DocType and document name are required.',
                array(
                    'doctype' => array( 'Use the exact DocType name.' ),
                    'name'    => array( 'Use the document name without control characters.' ),
                )
            );
        }

        $fields = $this->fieldsArg($arguments);

        if (null === $fields) {
            return $this->errors->validationFailed(
                'The fields list is invalid.',
                array( 'fields' => array( 'Use up to 50 plain field names.' ) )
            );
        }

        try {
            $document = $this->client->getDocument($doctype, $name, $fields);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $payload = array(
            'doctype'  => $doctype,
            'site'     => $this->site(),
            'document' => $this->redact($document),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(sprintf('Read %s %s.', $doctype, $name), $payload);
    }
}
