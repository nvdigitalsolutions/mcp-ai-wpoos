<?php

/**
 * List the reports available on a Frappe site.
 *
 * `Report` ships with Frappe, and every app adds to it. Listing first lets an
 * assistant pick a real report instead of guessing a name; `ref_doctype` narrows
 * the list to one DocType.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

class FrappeListReportsTool extends FrappeTool
{
    private const DOCTYPE = 'Report';

    private const FIELDS = array( 'name', 'report_type', 'ref_doctype', 'is_standard', 'disabled', 'module' );

    public function getSlug(): string
    {
        return 'frappe_list_reports';
    }

    public function getName(): string
    {
        return 'Frappe List Reports';
    }

    public function getDescription(): string
    {
        return 'List the reports available on the connected Frappe site (Report Builder, Query Report '
            . 'and Script Report). Optionally filter by `doctype` (the report reference DocType). '
            . 'Disabled reports are hidden unless `include_disabled` is true. Use this before '
            . 'frappe_run_report so the report name is real. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'doctype'          => array(
                    'type'        => 'string',
                    'description' => 'Only list reports whose reference DocType matches this name.',
                    'maxLength'   => 100,
                ),
                'include_disabled' => array(
                    'type'        => 'boolean',
                    'description' => 'Include disabled reports. Default false.',
                ),
                'limit'            => array(
                    'type'        => 'integer',
                    'description' => 'Maximum reports to return. Default 50, maximum 200.',
                    'minimum'     => 1,
                    'maximum'     => 200,
                ),
                'start'            => array(
                    'type'        => 'integer',
                    'description' => 'Offset for paging. Default 0.',
                    'minimum'     => 0,
                ),
            ),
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

        $filters = array();

        if (array_key_exists('doctype', $arguments)) {
            $doctype = $this->doctypeArg($arguments);

            if ('' === $doctype) {
                return $this->errors->validationFailed(
                    'The reference DocType is invalid.',
                    array( 'doctype' => array( 'Use the exact DocType name.' ) )
                );
            }

            $filters['ref_doctype'] = $doctype;
        }

        if (! $this->boolArg($arguments, 'include_disabled')) {
            $filters['disabled'] = 0;
        }

        $limit = $this->limitArg($arguments, 50, 200);
        $start = $this->startArg($arguments);

        try {
            $result = $this->client->listDocuments(
                self::DOCTYPE,
                self::FIELDS,
                $filters,
                'name asc',
                $limit,
                $start
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $items = array();

        foreach ($result['documents'] as $document) {
            $items[] = $this->redact($document);
        }

        $payload = array(
            'doctype'       => self::DOCTYPE,
            'site'          => $this->site(),
            'items'         => $items,
            'count'         => count($items),
            'has_next_page' => (bool) $result['has_next_page'],
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(sprintf('Listed %d report(s).', count($items)), $payload);
    }
}
