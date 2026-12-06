<?php

/**
 * Reorder suggestions from `Item Reorder` levels and Bin balances.
 *
 * `Item Reorder` is a child table of Item; each row sets a reorder level and a
 * reorder quantity for one warehouse. The suggestion compares the level with
 * the Bin's `projected_qty`, which is what ERPNext's own reorder report uses.
 *
 * Group-level rows (`warehouse_group`) are not evaluated: resolving a
 * warehouse group means walking the Warehouse tree, which this read does not
 * do. Only rows with an explicit `warehouse` are considered.
 *
 * The Bin scan is capped by the site row limit. When it is capped, a pair with
 * no retrieved Bin row is counted in `totals.unverified` rather than assumed
 * to be zero, so truncation cannot invent a shortage.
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

final class FrappeErpReorderSuggestionsTool extends FrappeTool
{
    private const MAX_SCAN = 2000;
    private const MAX_TOP = 100;
    private const MAX_BIN_SCAN = 2000;

    /**
     * The Item Reorder projection.
     *
     * @var list<string>
     */
    private const REORDER_FIELDS = array(
        'parent',
        'warehouse',
        'warehouse_reorder_level',
        'warehouse_reorder_qty',
        'material_request_type',
    );

    /**
     * The Bin projection.
     *
     * @var list<string>
     */
    private const BIN_FIELDS = array(
        'item_code',
        'warehouse',
        'actual_qty',
        'ordered_qty',
        'projected_qty',
        'stock_uom',
    );

    public function getSlug(): string
    {
        return 'frappe_erp_reorder_suggestions';
    }

    public function getName(): string
    {
        return 'Frappe ERP Reorder Suggestions';
    }

    public function getDescription(): string
    {
        return 'List item/warehouse pairs whose projected stock is below the reorder level. '
            . 'Reads the Item Reorder child table and the matching Bin rows, computes the '
            . 'shortfall and a suggested order quantity (up to the reorder quantity when one is '
            . 'set, otherwise up to the level), and ranks by shortfall. Only explicit-warehouse '
            . 'levels are evaluated; warehouse-group levels are ignored. When the Bin scan is '
            . 'capped, pairs without a retrieved Bin row are counted as unverified rather than '
            . 'treated as zero. Read-only; runs as the configured Frappe user.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'warehouse' => array(
                    'type'        => 'string',
                    'description' => 'Only evaluate reorder levels for this warehouse.',
                    'maxLength'   => 140,
                ),
                'limit'     => array(
                    'type'        => 'integer',
                    'description' => 'Maximum Item Reorder rows to scan. Default 500.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_SCAN,
                    'default'     => 500,
                ),
                'top'       => array(
                    'type'        => 'integer',
                    'description' => 'Maximum suggestions to return, largest shortfall first. Default 25.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_TOP,
                    'default'     => 25,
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

        $warehouse = isset($arguments['warehouse']) && is_scalar($arguments['warehouse'])
            ? trim((string) $arguments['warehouse'])
            : '';

        if (strlen($warehouse) > 140) {
            return $this->errors->validationFailed(
                'The warehouse name is too long.',
                array( 'warehouse' => array( 'Use the exact warehouse name, up to 140 characters.' ) )
            );
        }

        $limit = $this->limitArg($arguments, 500, self::MAX_SCAN);
        $top   = $this->intArg($arguments, 'top', 25, 1, self::MAX_TOP);

        $filters = array( 'parenttype' => 'Item' );

        if ('' !== $warehouse) {
            $filters['warehouse'] = $warehouse;
        } else {
            $filters['warehouse'] = array( '!=', '' );
        }

        try {
            $result   = $this->client->listDocuments(
                'Item Reorder',
                self::REORDER_FIELDS,
                $filters,
                'parent asc',
                $limit
            );
            $matching = $this->client->countDocuments('Item Reorder', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $scanned   = 0;
        $pairs     = array();
        $codes     = array();
        $warehouses = array();

        foreach ($result['documents'] as $row) {
            ++$scanned;

            if (! is_array($row)) {
                continue;
            }

            $code = $this->scalarString($row['parent'] ?? null);
            $bin  = $this->scalarString($row['warehouse'] ?? null);

            if ('' === $code || '' === $bin) {
                continue;
            }

            $codes[ $code ]     = true;
            $warehouses[ $bin ] = true;

            $pairs[ $code . "\x1f" . $bin ] = array(
                'item_code'            => $code,
                'warehouse'            => $bin,
                'reorder_level'        => $this->number($row['warehouse_reorder_level'] ?? null),
                'reorder_qty'          => $this->number($row['warehouse_reorder_qty'] ?? null),
                'material_request_type' => $this->scalarString($row['material_request_type'] ?? null),
            );
        }

        $bins          = array();
        $binRows       = 0;
        $binComplete   = true;
        $binMatching   = 0;

        if (array() !== $pairs) {
            $binFilters = array(
                'item_code' => array( 'in', array_keys($codes) ),
                'warehouse' => array( 'in', array_keys($warehouses) ),
            );

            $binLimit = min(max(count($pairs) * 2, 20), self::MAX_BIN_SCAN);

            try {
                $binResult   = $this->client->listDocuments(
                    'Bin',
                    self::BIN_FIELDS,
                    $binFilters,
                    'projected_qty asc',
                    $binLimit
                );
                $binMatching = $this->client->countDocuments('Bin', $binFilters);
            } catch (FrappeApiException $error) {
                return $this->failure($error);
            }

            foreach ($binResult['documents'] as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $code = $this->scalarString($row['item_code'] ?? null);
                $bin  = $this->scalarString($row['warehouse'] ?? null);

                if ('' === $code || '' === $bin) {
                    continue;
                }

                ++$binRows;

                $bins[ $code . "\x1f" . $bin ] = array(
                    'actual_qty'    => $this->number($row['actual_qty'] ?? null),
                    'ordered_qty'   => $this->number($row['ordered_qty'] ?? null),
                    'projected_qty' => $this->number($row['projected_qty'] ?? null),
                    'stock_uom'     => $this->scalarString($row['stock_uom'] ?? null),
                );
            }

            $binComplete = $binRows >= $binMatching;
        }

        $suggestions   = array();
        $unverified    = 0;
        $shortfallSum  = 0.0;
        $suggestedSum  = 0.0;

        foreach ($pairs as $key => $pair) {
            if ($pair['reorder_level'] <= 0) {
                continue;
            }

            if (! isset($bins[ $key ])) {
                if (! $binComplete) {
                    ++$unverified;
                    continue;
                }

                $bins[ $key ] = array(
                    'actual_qty'    => 0.0,
                    'ordered_qty'   => 0.0,
                    'projected_qty' => 0.0,
                    'stock_uom'     => '',
                );
            }

            $bin       = $bins[ $key ];
            $projected = $bin['projected_qty'];

            if ($projected >= $pair['reorder_level']) {
                continue;
            }

            $shortfall = $pair['reorder_level'] - $projected;
            $target    = $pair['reorder_qty'] > 0 ? $pair['reorder_qty'] : $pair['reorder_level'];
            $suggested = max(0.0, $target - $projected);

            $suggestions[] = array(
                'item_code'             => $pair['item_code'],
                'warehouse'             => $pair['warehouse'],
                'reorder_level'         => round($pair['reorder_level'], 4),
                'reorder_qty'           => round($pair['reorder_qty'], 4),
                'actual_qty'            => round($bin['actual_qty'], 4),
                'ordered_qty'           => round($bin['ordered_qty'], 4),
                'projected_qty'         => round($projected, 4),
                'shortfall'             => round($shortfall, 4),
                'suggested_qty'         => round($suggested, 4),
                'stock_uom'             => $bin['stock_uom'],
                'material_request_type' => $pair['material_request_type'],
            );

            $shortfallSum += $shortfall;
            $suggestedSum += $suggested;
        }

        usort(
            $suggestions,
            static function (array $left, array $right): int {
                return ($right['shortfall'] <=> $left['shortfall'])
                    ?: strcmp($left['item_code'], $right['item_code']);
            }
        );

        $belowLevel = count($suggestions);
        $shown      = array_slice($suggestions, 0, $top);

        $payload = array(
            'doctype'      => 'Item Reorder',
            'site'         => $this->site(),
            'filters'      => array( 'warehouse' => '' === $warehouse ? null : $warehouse ),
            'suggestions'  => $shown,
            'totals'       => array(
                'pairs_scanned'  => $scanned,
                'pairs_matching' => $matching,
                'below_level'    => $belowLevel,
                'unverified'     => $unverified,
                'shortfall'      => round($shortfallSum, 4),
                'suggested_qty'  => round($suggestedSum, 4),
            ),
            'shown'            => count($shown),
            'bin_scan_complete' => $binComplete,
            'scanned'          => $scanned,
            'matching'         => $matching,
            'truncated'        => $scanned < $matching || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'Reorder suggestions: %d pair%s below level of %d scanned, shortfall %s, suggested order %s.',
            $belowLevel,
            1 === $belowLevel ? '' : 's',
            $matching,
            number_format($shortfallSum, 2, '.', ''),
            number_format($suggestedSum, 2, '.', '')
        );

        if ($unverified > 0) {
            $sentence .= sprintf(
                ' %d pair%s unverified because the Bin scan was capped.',
                $unverified,
                1 === $unverified ? '' : 's'
            );
        }

        return $this->success($sentence, $payload);
    }

    /**
     * A scalar field as a string.
     */
    private function scalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * A numeric field as a float, defaulting to zero.
     */
    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
