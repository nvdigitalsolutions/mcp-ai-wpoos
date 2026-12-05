<?php

/**
 * Resolve an ERPNext Item from a code or name fragment.
 *
 * Items are the join key for almost every ERP question ("do we have any?",
 * "what does it cost?", "can we sell it?"), so discovery has to be generous:
 * the tool matches `item_code` and `item_name` with a `like` filter on both
 * transports, deduplicates the two result sets, and enriches a single match
 * with its Bin totals.
 *
 * The two scans are capped at `limit + 1` rows each, so `truncated` is a fact
 * about the merged set rather than a guess.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeErpLookupItemTool extends FrappeTool
{
    private const MAX_LIMIT = 50;
    private const MAX_QUERY = 120;
    private const MAX_NAME = 140;

    /**
     * The projection every Item lookup returns.
     *
     * @var list<string>
     */
    private const FIELDS = array(
        'name',
        'item_code',
        'item_name',
        'item_group',
        'brand',
        'stock_uom',
        'description',
        'is_stock_item',
        'is_sales_item',
        'is_purchase_item',
        'disabled',
        'standard_rate',
        'last_purchase_rate',
        'valuation_rate',
        'safety_stock',
        'has_batch_no',
        'has_serial_no',
        'lead_time_days',
        'end_of_life',
    );

    public function getSlug(): string
    {
        return 'frappe_erp_lookup_item';
    }

    public function getName(): string
    {
        return 'Frappe ERP Lookup Item';
    }

    public function getDescription(): string
    {
        return 'Find ERPNext Items by a code or name fragment. Matches both `item_code` and '
            . '`item_name`, hides disabled items unless `include_disabled` is true, and can '
            . 'narrow to one `item_group`. Returns the Item master fields (UOM, brand, rates, '
            . 'flags) and, when the search resolves to exactly one item, its total actual '
            . 'quantity and stock value from Bin. Read-only; runs as the configured Frappe '
            . 'user, so DocPerms stay the ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query'            => array(
                    'type'        => 'string',
                    'description' => 'An item code or name fragment to match.',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_QUERY,
                ),
                'item_group'       => array(
                    'type'        => 'string',
                    'description' => 'Only items in this item group.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'include_disabled' => array(
                    'type'        => 'boolean',
                    'description' => 'Include disabled items. Default false.',
                    'default'     => false,
                ),
                'limit'            => array(
                    'type'        => 'integer',
                    'description' => 'Maximum items to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => 20,
                ),
            ),
            'required'             => array( 'query' ),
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

        $query = isset($arguments['query']) && is_string($arguments['query'])
            ? trim($arguments['query'])
            : '';

        if ('' === $query || strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'A search query is required.',
                array( 'query' => array( 'Use an item code or name fragment, up to 120 characters.' ) )
            );
        }

        $group = isset($arguments['item_group']) && is_scalar($arguments['item_group'])
            ? trim((string) $arguments['item_group'])
            : '';

        if (strlen($group) > self::MAX_NAME) {
            return $this->errors->validationFailed(
                'The item group name is too long.',
                array( 'item_group' => array( 'Use the exact item group name, up to 140 characters.' ) )
            );
        }

        $includeDisabled = $this->boolArg($arguments, 'include_disabled', false);
        $limit           = $this->limitArg($arguments, 20, self::MAX_LIMIT);
        $scan            = min($limit + 1, self::MAX_LIMIT + 1);

        $base = array();

        if (! $includeDisabled) {
            $base['disabled'] = 0;
        }

        if ('' !== $group) {
            $base['item_group'] = $group;
        }

        $like = '%' . $this->escapeLike($query) . '%';

        $byCode            = $base;
        $byCode['item_code'] = array( 'like', $like );

        $byName              = $base;
        $byName['item_name'] = array( 'like', $like );

        try {
            $codeRows = $this->client->listDocuments('Item', self::FIELDS, $byCode, 'item_code asc', $scan);
            $nameRows = $this->client->listDocuments('Item', self::FIELDS, $byName, 'item_code asc', $scan);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        /** @var array<string, array<string, mixed>> $items */
        $items = array();

        foreach (array_merge($codeRows['documents'], $nameRows['documents']) as $document) {
            if (! is_array($document)) {
                continue;
            }

            $code = $this->itemCode($document);

            if ('' === $code) {
                continue;
            }

            /** @var array<string, mixed> $safe */
            $safe = $this->redact($document);

            $items[ $code ] = $safe;
        }

        ksort($items);

        $matched   = array_values($items);
        $truncated = count($matched) > $limit;

        $single = 1 === count($matched) ? $matched[0] : null;
        $stock  = null;
        $unit   = 'units';

        if (is_array($single)) {
            $code = $this->itemCode($single);
            $unit = isset($single['stock_uom']) && is_scalar($single['stock_uom'])
                ? (string) $single['stock_uom']
                : $unit;

            try {
                $quantity = $this->client->aggregate('Bin', 'sum', 'actual_qty', array( 'item_code' => $code ));
                $value    = $this->client->aggregate('Bin', 'sum', 'stock_value', array( 'item_code' => $code ));
                $bins     = $this->client->countDocuments('Bin', array( 'item_code' => $code ));
            } catch (FrappeApiException $error) {
                return $this->failure($error);
            }

            $stock = array(
                'actual_qty'  => is_numeric($quantity) ? round((float) $quantity, 4) : 0.0,
                'stock_value' => is_numeric($value) ? round((float) $value, 2) : 0.0,
                'warehouses'  => $bins,
            );
        }

        $items = array_slice($matched, 0, $limit);

        $payload = array(
            'doctype'  => 'Item',
            'site'     => $this->site(),
            'query'    => $query,
            'filters'  => array(
                'item_group'       => '' === $group ? null : $group,
                'include_disabled' => $includeDisabled,
            ),
            'items'    => $items,
            'count'    => count($items),
            'truncated' => $truncated,
            'stock'    => $stock,
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Found %d item%s matching "%s"%s.',
            count($items),
            1 === count($items) ? '' : 's',
            $query,
            $truncated ? ' (truncated)' : ''
        );

        if (null !== $stock && is_array($single)) {
            $sentence .= sprintf(
                ' %s has %s %s in stock across %d warehouse%s, value %s.',
                $this->itemCode($single),
                number_format($stock['actual_qty'], 2, '.', ''),
                $unit,
                $stock['warehouses'],
                1 === $stock['warehouses'] ? '' : 's',
                number_format($stock['stock_value'], 2, '.', '')
            );
        }

        return $this->success($sentence, $payload);
    }

    /**
     * The item code, falling back to the document name.
     *
     * @param array<string, mixed> $document One Item row.
     */
    private function itemCode(array $document): string
    {
        foreach (array( 'item_code', 'name' ) as $field) {
            if (isset($document[ $field ]) && is_scalar($document[ $field ])) {
                $value = trim((string) $document[ $field ]);

                if ('' !== $value) {
                    return $value;
                }
            }
        }

        return '';
    }

    /**
     * Escape LIKE wildcards so a query matches literally.
     */
    private function escapeLike(string $term): string
    {
        return str_replace(
            array( '\\', '%', '_' ),
            array( '\\\\', '\\%', '\\_' ),
            $term
        );
    }
}
