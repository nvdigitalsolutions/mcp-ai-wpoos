<?php

/**
 * Create a draft ERPNext Purchase Order.
 *
 * A purchase order is the first ERP document NV oOS creates, so the surface is
 * narrow: a supplier, a company and line items. Every line needs `item_code`
 * and `qty`; `schedule_date` is required on the site, so a header value (default
 * today) fills lines that omit it. ERPNext fills the rest from the Item
 * (name, UOM, conversion factor, rates) and from the company (currency,
 * conversion rate), and validates supplier, item and warehouse existence.
 *
 * The document is always created with `docstatus` 0. This tool never submits,
 * cancels or deletes.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeErpDraftPurchaseOrderTool extends FrappeErpLineItemDraftTool
{
    private const DOCTYPE = 'Purchase Order';

    public function getSlug(): string
    {
        return 'frappe_erp_draft_purchase_order';
    }

    public function getName(): string
    {
        return 'Frappe ERP Draft Purchase Order';
    }

    public function getDescription(): string
    {
        return 'Create a draft Purchase Order. `supplier`, `company` and at least one item are '
            . 'required. Each line needs `item_code` and `qty`; `rate`, `warehouse`, `uom`, '
            . '`conversion_factor` and `description` are optional, and `schedule_date` falls back '
            . 'to the header value (default today). ERPNext fills item name, UOM, conversion '
            . 'factor, rates, currency and taxes, and validates that the supplier, items and '
            . 'warehouse exist. The order is always created as a draft (docstatus 0); it is never '
            . 'submitted. Set `dry_run` to preview the exact payload. Requires create permission '
            . 'on Purchase Order.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'supplier'         => array(
                    'type'        => 'string',
                    'description' => 'The supplier name (an existing Supplier).',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_NAME,
                ),
                'company'          => array(
                    'type'        => 'string',
                    'description' => 'The buying company.',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_NAME,
                ),
                'schedule_date'    => array(
                    'type'        => 'string',
                    'description' => 'Default required-by date for lines that omit one. Default today.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'transaction_date' => array(
                    'type'        => 'string',
                    'description' => 'The order date. Default today (Frappe default).',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'warehouse'        => array(
                    'type'        => 'string',
                    'description' => 'Default warehouse for lines that omit one.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'buying_price_list' => array(
                    'type'        => 'string',
                    'description' => 'A buying Price List.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'tc_name'          => array(
                    'type'        => 'string',
                    'description' => 'A Terms and Conditions template.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'terms'            => array(
                    'type'        => 'string',
                    'description' => 'Free-text terms for this order.',
                    'maxLength'   => 2000,
                ),
                'currency'         => array(
                    'type'        => 'string',
                    'description' => 'ISO currency code, e.g. USD. Default: the company currency.',
                    'pattern'     => '^[A-Z]{3}$',
                ),
                'conversion_rate'  => array(
                    'type'        => 'number',
                    'description' => 'Exchange rate to the company currency. Default 1.',
                    'minimum'     => 0.000001,
                ),
                'items'            => array(
                    'type'        => 'array',
                    'description' => 'Line items, 1 to 50.',
                    'minItems'    => 1,
                    'maxItems'    => self::MAX_LINES,
                    'items'       => array(
                        'type'                 => 'object',
                        'properties'           => array(
                            'item_code'         => array(
                                'type'        => 'string',
                                'description' => 'An existing Item code.',
                                'maxLength'   => self::MAX_NAME,
                            ),
                            'qty'               => array(
                                'type'        => 'number',
                                'description' => 'Quantity, greater than zero.',
                                'minimum'     => 0.000001,
                                'maximum'     => self::MAX_QTY,
                            ),
                            'rate'              => array(
                                'type'        => 'number',
                                'description' => 'Unit rate. Default: the price list rate.',
                                'minimum'     => 0,
                                'maximum'     => self::MAX_RATE,
                            ),
                            'warehouse'         => array(
                                'type'        => 'string',
                                'description' => 'Receiving warehouse. Default: the header value.',
                                'maxLength'   => self::MAX_NAME,
                            ),
                            'schedule_date'     => array(
                                'type'        => 'string',
                                'description' => 'Required-by date. Default: the header value.',
                                'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                            ),
                            'description'       => array(
                                'type'        => 'string',
                                'description' => 'Line description. Default: the item description.',
                                'maxLength'   => self::MAX_DESCRIPTION,
                            ),
                            'uom'               => array(
                                'type'        => 'string',
                                'description' => 'Order UOM. Default: the item stock UOM.',
                                'maxLength'   => self::MAX_UOM,
                            ),
                            'conversion_factor' => array(
                                'type'        => 'number',
                                'description' => 'UOM conversion factor. Default: derived from the UOM.',
                                'minimum'     => 0.000001,
                            ),
                        ),
                        'required'             => array( 'item_code', 'qty' ),
                        'additionalProperties' => false,
                    ),
                ),
                'dry_run'          => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the order.',
                ),
            ),
            'required'             => array( 'supplier', 'company', 'items' ),
            'additionalProperties' => false,
        );
    }

    protected function lineFields(): array
    {
        return array(
            'item_code',
            'qty',
            'rate',
            'warehouse',
            'schedule_date',
            'description',
            'uom',
            'conversion_factor',
        );
    }

    protected function lineDefaults(array $arguments): array
    {
        $date     = $this->dateArg($arguments, 'schedule_date');
        $defaults = array( 'schedule_date' => is_string($date) ? $date : gmdate('Y-m-d') );

        $warehouse = $this->textArg($arguments, 'warehouse', self::MAX_NAME);

        if (is_string($warehouse)) {
            $defaults['warehouse'] = $warehouse;
        }

        return $defaults;
    }

    protected function validateLine(array $row, int $index, array $defaults): array
    {
        $itemCode = $this->lineString($row, 'item_code', self::MAX_NAME);

        if (! is_string($itemCode)) {
            return $this->lineError($index, '`item_code` is required.');
        }

        $qty = $this->lineNumber($row, 'qty', 0.000001, self::MAX_QTY);

        if (! is_float($qty)) {
            return $this->lineError($index, '`qty` must be a positive number.');
        }

        $schedule = $this->lineString($row, 'schedule_date', 10);

        if (false === $schedule) {
            return $this->lineError($index, '`schedule_date` is invalid.');
        }

        $schedule = $schedule ?? ( $defaults['schedule_date'] ?? '' );
        $schedule = $this->validDate($schedule);

        if (null === $schedule) {
            return $this->lineError($index, '`schedule_date` must be a YYYY-MM-DD date.');
        }

        $line = array(
            'item_code'     => $itemCode,
            'qty'           => $qty,
            'schedule_date' => $schedule,
        );

        $rate = $this->lineNumber($row, 'rate', 0.0, self::MAX_RATE);

        if (false === $rate) {
            return $this->lineError($index, '`rate` must be zero or a positive number.');
        }

        $this->setNumber($line, 'rate', $rate);

        $warehouse = $this->lineString($row, 'warehouse', self::MAX_NAME);

        if (false === $warehouse) {
            return $this->lineError($index, '`warehouse` is invalid.');
        }

        if (null === $warehouse && isset($defaults['warehouse'])) {
            $warehouse = $defaults['warehouse'];
        }

        $this->setString($line, 'warehouse', $warehouse);

        $uom = $this->lineString($row, 'uom', self::MAX_UOM);

        if (false === $uom) {
            return $this->lineError($index, '`uom` is invalid.');
        }

        $this->setString($line, 'uom', $uom);

        $factor = $this->lineNumber($row, 'conversion_factor', 0.000001, self::MAX_RATE);

        if (false === $factor) {
            return $this->lineError($index, '`conversion_factor` must be a positive number.');
        }

        $this->setNumber($line, 'conversion_factor', $factor);

        $description = $this->lineString($row, 'description', self::MAX_DESCRIPTION);

        if (false === $description) {
            return $this->lineError($index, '`description` is too long or contains control bytes.');
        }

        $this->setString($line, 'description', $description);

        return array( 'line' => $line, 'error' => null );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $guard = $this->guard();

        if (null !== $guard) {
            return $guard;
        }

        $supplier = isset($arguments['supplier']) && is_scalar($arguments['supplier'])
            ? $this->documentName($arguments['supplier'])
            : '';

        if ('' === $supplier) {
            return $this->errors->validationFailed(
                'A supplier is required.',
                array( 'supplier' => array( 'Use an existing Supplier name, up to 140 characters.' ) )
            );
        }

        $company = isset($arguments['company']) && is_scalar($arguments['company'])
            ? $this->documentName($arguments['company'])
            : '';

        if ('' === $company) {
            return $this->errors->validationFailed(
                'A company is required.',
                array( 'company' => array( 'Use the exact company name, up to 140 characters.' ) )
            );
        }

        $schedule = $this->dateArg($arguments, 'schedule_date');

        if (false === $schedule) {
            return $this->errors->validationFailed(
                'The schedule date is invalid.',
                array( 'schedule_date' => array( 'Use a YYYY-MM-DD date.' ) )
            );
        }

        $transactionDate = $this->dateArg($arguments, 'transaction_date');

        if (false === $transactionDate) {
            return $this->errors->validationFailed(
                'The transaction date is invalid.',
                array( 'transaction_date' => array( 'Use a YYYY-MM-DD date.' ) )
            );
        }

        $warehouse = $this->textArg($arguments, 'warehouse', self::MAX_NAME);
        $priceList = $this->textArg($arguments, 'buying_price_list', self::MAX_NAME);
        $termsName = $this->textArg($arguments, 'tc_name', self::MAX_NAME);
        $terms     = $this->textArg($arguments, 'terms', 2000);

        if (false === $warehouse || false === $priceList || false === $termsName || false === $terms) {
            return $this->errors->validationFailed(
                'A purchase order field is invalid.',
                array(
                    'warehouse'         => array( 'Use the exact warehouse name, up to 140 characters.' ),
                    'buying_price_list' => array( 'Use the exact price list name, up to 140 characters.' ),
                    'tc_name'           => array( 'Use the exact template name, up to 140 characters.' ),
                    'terms'             => array( 'Use at most 2000 characters without control bytes.' ),
                )
            );
        }

        $currency = $this->textArg($arguments, 'currency', 3);

        if (false === $currency || ( is_string($currency) && 1 !== preg_match('/^[A-Z]{3}$/', $currency) )) {
            return $this->errors->validationFailed(
                'The currency is invalid.',
                array( 'currency' => array( 'Use a three-letter ISO currency code, for example USD.' ) )
            );
        }

        $conversionRate = $this->numberArg($arguments, 'conversion_rate', 0.000001, self::MAX_RATE);

        if (false === $conversionRate) {
            return $this->errors->validationFailed(
                'The conversion rate is invalid.',
                array( 'conversion_rate' => array( 'Use a positive number.' ) )
            );
        }

        $parsed = $this->lineItems($arguments);

        if (null !== $parsed['error']) {
            return $this->errors->validationFailed(
                $parsed['error'],
                array(
                    'items' => array(
                        'Each line needs item_code, qty and a valid schedule_date; rate, warehouse, '
                        . 'uom, conversion_factor and description are optional.',
                    ),
                )
            );
        }

        $values = array(
            'supplier'      => $supplier,
            'company'       => $company,
            'schedule_date' => $schedule ?? gmdate('Y-m-d'),
            'items'         => $parsed['lines'],
        );

        if (is_string($transactionDate)) {
            $values['transaction_date'] = $transactionDate;
        }

        if (is_string($priceList)) {
            $values['buying_price_list'] = $priceList;
        }

        if (is_string($termsName)) {
            $values['tc_name'] = $termsName;
        }

        if (is_string($terms)) {
            $values['terms'] = $terms;
        }

        if (is_string($currency)) {
            $values['currency'] = $currency;
        }

        if (is_float($conversionRate)) {
            $values['conversion_rate'] = $conversionRate;
        }

        return $this->createDraft(self::DOCTYPE, $arguments, $values);
    }
}
