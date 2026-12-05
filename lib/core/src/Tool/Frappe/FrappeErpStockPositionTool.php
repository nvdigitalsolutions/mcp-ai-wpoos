<?php

/**
 * Summarise ERPNext stock on hand from Bin.
 *
 * Bin is the warehouse/item balance table, so one read answers "where is the
 * stock, what is it worth, and what is negative?" without pulling the Stock
 * Ledger into the prompt. The value scan is ordered by `stock_value desc`, so
 * a truncated window still covers the bulk of the value; a second, small scan
 * ordered by `actual_qty asc` finds the negative balances that a value-ordered
 * window could miss.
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

final class FrappeErpStockPositionTool extends FrappeTool
{
    private const MAX_SCAN = 2000;
    private const MAX_TOP = 50;

    /**
     * The Bin projection.
     *
     * @var list<string>
     */
    private const FIELDS = array(
        'item_code',
        'warehouse',
        'actual_qty',
        'ordered_qty',
        'reserved_qty',
        'projected_qty',
        'stock_uom',
        'stock_value',
        'valuation_rate',
        'company',
    );

    public function getSlug(): string
    {
        return 'frappe_erp_stock_position';
    }

    public function getName(): string
    {
        return 'Frappe ERP Stock Position';
    }

    public function getDescription(): string
    {
        return 'Summarise ERPNext stock on hand from Bin: total actual, reserved and projected '
            . 'quantity, total stock value, a per-warehouse breakdown, and the largest negative '
            . 'balances. Optionally narrowed to one `item_code` or one `warehouse`. The value '
            . 'scan is ordered by stock value, largest first, so `truncated` means more bins '
            . 'exist beyond `limit`; negatives come from a separate small scan so they are not '
            . 'lost to truncation. Read-only; runs as the configured Frappe user.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'item_code' => array(
                    'type'        => 'string',
                    'description' => 'Only summarise this item.',
                    'maxLength'   => 140,
                ),
                'warehouse' => array(
                    'type'        => 'string',
                    'description' => 'Only summarise this warehouse.',
                    'maxLength'   => 140,
                ),
                'limit'     => array(
                    'type'        => 'integer',
                    'description' => 'Maximum Bin rows to scan, highest value first. Default 500.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_SCAN,
                    'default'     => 500,
                ),
                'top'       => array(
                    'type'        => 'integer',
                    'description' => 'How many warehouses and negative balances to list. Default 10.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_TOP,
                    'default'     => 10,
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

        $item      = $this->stringArg($arguments, 'item_code');
        $warehouse = $this->stringArg($arguments, 'warehouse');

        foreach (array( 'item_code' => $item, 'warehouse' => $warehouse ) as $key => $value) {
            if (strlen($value) > 140) {
                return $this->errors->validationFailed(
                    'The ' . str_replace('_', ' ', $key) . ' is too long.',
                    array( $key => array( 'Use the exact name, up to 140 characters.' ) )
                );
            }
        }

        $limit = $this->limitArg($arguments, 500, self::MAX_SCAN);
        $top   = $this->intArg($arguments, 'top', 10, 1, self::MAX_TOP);

        $filters = array();

        if ('' !== $item) {
            $filters['item_code'] = $item;
        }

        if ('' !== $warehouse) {
            $filters['warehouse'] = $warehouse;
        }

        $negativeFilters                = $filters;
        $negativeFilters['actual_qty']  = array( '<', 0 );

        try {
            $result = $this->client->listDocuments(
                'Bin',
                self::FIELDS,
                $filters,
                'stock_value desc',
                $limit
            );
            $negativeResult = $this->client->listDocuments(
                'Bin',
                self::FIELDS,
                $negativeFilters,
                'actual_qty asc',
                $top
            );
            $matching       = $this->client->countDocuments('Bin', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $scanned    = 0;
        $bins       = 0;
        $items      = array();
        $actual     = 0.0;
        $reserved   = 0.0;
        $projected  = 0.0;
        $value      = 0.0;
        $warehouseRows = array();

        foreach ($result['documents'] as $document) {
            ++$scanned;

            if (! is_array($document)) {
                continue;
            }

            $quantity = $this->number($document['actual_qty'] ?? null);
            $stockValue = $this->number($document['stock_value'] ?? null);

            if (0.0 === $quantity && 0.0 === $stockValue) {
                continue;
            }

            $code = $this->scalarString($document['item_code'] ?? null);
            $bin  = $this->scalarString($document['warehouse'] ?? null);

            ++$bins;

            if ('' !== $code) {
                $items[ $code ] = true;
            }

            $actual    += $quantity;
            $reserved  += $this->number($document['reserved_qty'] ?? null);
            $projected += $this->number($document['projected_qty'] ?? null);
            $value     += $stockValue;

            if ('' === $bin) {
                continue;
            }

            if (! isset($warehouseRows[ $bin ])) {
                $warehouseRows[ $bin ] = array(
                    'warehouse'   => $bin,
                    'bins'        => 0,
                    'items'       => array(),
                    'actual_qty'  => 0.0,
                    'stock_value' => 0.0,
                );
            }

            ++$warehouseRows[ $bin ]['bins'];

            if ('' !== $code) {
                $warehouseRows[ $bin ]['items'][ $code ] = true;
            }

            $warehouseRows[ $bin ]['actual_qty']  += $quantity;
            $warehouseRows[ $bin ]['stock_value'] += $stockValue;
        }

        $warehouses = array_values($warehouseRows);

        foreach ($warehouses as $index => $row) {
            $warehouses[ $index ]['items']       = count($row['items']);
            $warehouses[ $index ]['actual_qty']  = round($row['actual_qty'], 4);
            $warehouses[ $index ]['stock_value'] = round($row['stock_value'], 2);
        }

        usort(
            $warehouses,
            static function (array $left, array $right): int {
                return $right['stock_value'] <=> $left['stock_value'];
            }
        );

        $negatives = array();

        foreach ($negativeResult['documents'] as $document) {
            if (! is_array($document)) {
                continue;
            }

            $quantity = $this->number($document['actual_qty'] ?? null);

            if ($quantity >= 0) {
                continue;
            }

            $negatives[] = array(
                'item_code'   => $this->scalarString($document['item_code'] ?? null),
                'warehouse'   => $this->scalarString($document['warehouse'] ?? null),
                'actual_qty'  => round($quantity, 4),
                'stock_value' => round($this->number($document['stock_value'] ?? null), 2),
                'stock_uom'   => $this->scalarString($document['stock_uom'] ?? null),
            );
        }

        $payload = array(
            'doctype'    => 'Bin',
            'site'       => $this->site(),
            'filters'    => array(
                'item_code' => '' === $item ? null : $item,
                'warehouse' => '' === $warehouse ? null : $warehouse,
            ),
            'totals'     => array(
                'bins'         => $bins,
                'items'        => count($items),
                'warehouses'   => count($warehouseRows),
                'actual_qty'   => round($actual, 4),
                'reserved_qty' => round($reserved, 4),
                'projected_qty' => round($projected, 4),
                'stock_value'  => round($value, 2),
            ),
            'warehouses' => array_slice($warehouses, 0, $top),
            'negatives'  => $negatives,
            'scanned'    => $scanned,
            'matching'   => $matching,
            'truncated'  => $scanned < $matching || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $scope = array();

        if ('' !== $item) {
            $scope[] = 'item ' . $item;
        }

        if ('' !== $warehouse) {
            $scope[] = 'warehouse ' . $warehouse;
        }

        return $this->success(
            sprintf(
                '%s: %d bin%s across %d warehouse%s, %s units, value %s; %d negative.',
                array() === $scope ? 'Stock position' : 'Stock position for ' . implode(' in ', $scope),
                $bins,
                1 === $bins ? '' : 's',
                count($warehouseRows),
                1 === count($warehouseRows) ? '' : 's',
                number_format($actual, 2, '.', ''),
                number_format($value, 2, '.', ''),
                count($negatives)
            ),
            $payload
        );
    }

    /**
     * A trimmed scalar argument, or '' when absent.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function stringArg(array $arguments, string $key): string
    {
        return isset($arguments[ $key ]) && is_scalar($arguments[ $key ])
            ? trim((string) $arguments[ $key ])
            : '';
    }

    /**
     * A scalar document field as a string.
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
