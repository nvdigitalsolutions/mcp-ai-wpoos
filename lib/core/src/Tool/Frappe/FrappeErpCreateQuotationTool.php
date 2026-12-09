<?php

/**
 * Create a draft ERPNext Quotation.
 *
 * A quotation can be issued to a Customer, Lead or Prospect, and its lines may
 * be item-coded or free text. That is the one place the line contract differs
 * from a purchase order: a line without `item_code` must carry `item_name` and
 * a `uom`, and this tool fills `conversion_factor` 1 when none is given.
 *
 * ERPNext fills the customer display name, item name, UOM, conversion factor,
 * rates, currency and taxes, and validates that the party and items exist. The
 * document is always created with `docstatus` 0; this tool never submits.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeErpCreateQuotationTool extends FrappeErpLineItemDraftTool
{
    private const DOCTYPE = 'Quotation';

    /**
     * The parties a quotation may be issued to.
     *
     * @var list<string>
     */
    private const PARTY_TYPES = array( 'Customer', 'Lead', 'Prospect' );

    /**
     * The order types the Quotation DocType ships.
     *
     * @var list<string>
     */
    private const ORDER_TYPES = array( 'Sales', 'Maintenance', 'Shopping Cart' );

    public function getSlug(): string
    {
        return 'frappe_erp_create_quotation';
    }

    public function getName(): string
    {
        return 'Frappe ERP Create Quotation';
    }

    public function getDescription(): string
    {
        return 'Create a draft Quotation. `party_name`, `company` and at least one item are '
            . 'required. `quotation_to` is Customer (default), Lead or Prospect, and `party_name` '
            . 'must be a record of that type. `order_type` defaults to Sales. Each line needs '
            . '`qty` and either `item_code` or a free-text `item_name`; a free-text line also '
            . 'needs `uom`. `rate`, `warehouse`, `description` and `conversion_factor` are '
            . 'optional. ERPNext fills item name, UOM, rates, currency and taxes, and validates '
            . 'the party and items. The quotation is always created as a draft (docstatus 0); it '
            . 'is never submitted. Set `dry_run` to preview the exact payload.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'party_name'       => array(
                    'type'        => 'string',
                    'description' => 'The Customer, Lead or Prospect name.',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_NAME,
                ),
                'quotation_to'     => array(
                    'type'        => 'string',
                    'description' => 'The party DocType. Default: Customer.',
                    'enum'        => self::PARTY_TYPES,
                    'default'     => 'Customer',
                ),
                'company'          => array(
                    'type'        => 'string',
                    'description' => 'The selling company.',
                    'minLength'   => 1,
                    'maxLength'   => self::MAX_NAME,
                ),
                'order_type'       => array(
                    'type'        => 'string',
                    'description' => 'The order type. Default: Sales.',
                    'enum'        => self::ORDER_TYPES,
                    'default'     => 'Sales',
                ),
                'transaction_date' => array(
                    'type'        => 'string',
                    'description' => 'The quotation date. Default today (Frappe default).',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'valid_till'       => array(
                    'type'        => 'string',
                    'description' => 'The date the quotation expires.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'warehouse'        => array(
                    'type'        => 'string',
                    'description' => 'Default warehouse for lines that omit one.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'selling_price_list' => array(
                    'type'        => 'string',
                    'description' => 'A selling Price List.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'tc_name'          => array(
                    'type'        => 'string',
                    'description' => 'A Terms and Conditions template.',
                    'maxLength'   => self::MAX_NAME,
                ),
                'terms'            => array(
                    'type'        => 'string',
                    'description' => 'Free-text terms for this quotation.',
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
                                'description' => 'An existing Item code. Omit for a free-text line.',
                                'maxLength'   => self::MAX_NAME,
                            ),
                            'item_name'         => array(
                                'type'        => 'string',
                                'description' => 'The line name. Required when item_code is omitted.',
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
                                'description' => 'Warehouse for this line. Default: the header value.',
                                'maxLength'   => self::MAX_NAME,
                            ),
                            'description'       => array(
                                'type'        => 'string',
                                'description' => 'Line description. Default: the item description.',
                                'maxLength'   => self::MAX_DESCRIPTION,
                            ),
                            'uom'               => array(
                                'type'        => 'string',
                                'description' => 'Order UOM. Required for a free-text line; otherwise default: the item stock UOM.',
                                'maxLength'   => self::MAX_UOM,
                            ),
                            'conversion_factor' => array(
                                'type'        => 'number',
                                'description' => 'UOM conversion factor. Free-text lines default to 1.',
                                'minimum'     => 0.000001,
                            ),
                        ),
                        'required'             => array( 'qty' ),
                        'additionalProperties' => false,
                    ),
                ),
                'dry_run'          => array(
                    'type'        => 'boolean',
                    'description' => 'Return the exact payload without creating the quotation.',
                ),
            ),
            'required'             => array( 'party_name', 'company', 'items' ),
            'additionalProperties' => false,
        );
    }

    protected function lineFields(): array
    {
        return array(
            'item_code',
            'item_name',
            'qty',
            'rate',
            'warehouse',
            'description',
            'uom',
            'conversion_factor',
        );
    }

    protected function lineDefaults(array $arguments): array
    {
        $defaults  = array();
        $warehouse = $this->textArg($arguments, 'warehouse', self::MAX_NAME);

        if (is_string($warehouse)) {
            $defaults['warehouse'] = $warehouse;
        }

        return $defaults;
    }

    protected function validateLine(array $row, int $index, array $defaults): array
    {
        $itemCode = $this->lineString($row, 'item_code', self::MAX_NAME);

        if (false === $itemCode) {
            return $this->lineError($index, '`item_code` is invalid.');
        }

        $itemName = $this->lineString($row, 'item_name', self::MAX_NAME);

        if (false === $itemName) {
            return $this->lineError($index, '`item_name` is invalid.');
        }

        if (null === $itemCode && null === $itemName) {
            return $this->lineError($index, '`item_code` or `item_name` is required.');
        }

        $qty = $this->lineNumber($row, 'qty', 0.000001, self::MAX_QTY);

        if (! is_float($qty)) {
            return $this->lineError($index, '`qty` must be a positive number.');
        }

        $line = array( 'qty' => $qty );

        $this->setString($line, 'item_code', $itemCode);
        $this->setString($line, 'item_name', $itemName);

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

        $description = $this->lineString($row, 'description', self::MAX_DESCRIPTION);

        if (false === $description) {
            return $this->lineError($index, '`description` is too long or contains control bytes.');
        }

        $this->setString($line, 'description', $description);

        $uom    = $this->lineString($row, 'uom', self::MAX_UOM);
        $factor = $this->lineNumber($row, 'conversion_factor', 0.000001, self::MAX_RATE);

        if (false === $uom) {
            return $this->lineError($index, '`uom` is invalid.');
        }

        if (false === $factor) {
            return $this->lineError($index, '`conversion_factor` must be a positive number.');
        }

        if (null === $itemCode) {
            // A free-text line has no Item to copy the UOM from, and the site
            // requires one on every row.
            if (! is_string($uom)) {
                return $this->lineError($index, '`uom` is required for a line without `item_code`.');
            }

            $line['uom']               = $uom;
            $line['conversion_factor'] = is_float($factor) ? $factor : 1.0;

            return array( 'line' => $line, 'error' => null );
        }

        $this->setString($line, 'uom', $uom);
        $this->setNumber($line, 'conversion_factor', $factor);

        return array( 'line' => $line, 'error' => null );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'manage_options');

        $guard = $this->guard();

        if (null !== $guard) {
            return $guard;
        }

        $party = isset($arguments['party_name']) && is_scalar($arguments['party_name'])
            ? $this->documentName($arguments['party_name'])
            : '';

        if ('' === $party) {
            return $this->errors->validationFailed(
                'A party is required.',
                array( 'party_name' => array( 'Use an existing Customer, Lead or Prospect name.' ) )
            );
        }

        $quotationTo = $this->selectArg($arguments, 'quotation_to', self::PARTY_TYPES);

        if (false === $quotationTo) {
            return $this->errors->validationFailed(
                'The quotation party type is not supported.',
                array( 'quotation_to' => array( 'Use one of: ' . implode(', ', self::PARTY_TYPES) . '.' ) )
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

        $orderType = $this->selectArg($arguments, 'order_type', self::ORDER_TYPES);

        if (false === $orderType) {
            return $this->errors->validationFailed(
                'The order type is not supported.',
                array( 'order_type' => array( 'Use one of: ' . implode(', ', self::ORDER_TYPES) . '.' ) )
            );
        }

        $transactionDate = $this->dateArg($arguments, 'transaction_date');
        $validTill       = $this->dateArg($arguments, 'valid_till');

        if (false === $transactionDate) {
            return $this->errors->validationFailed(
                'The transaction date is invalid.',
                array( 'transaction_date' => array( 'Use a YYYY-MM-DD date.' ) )
            );
        }

        if (false === $validTill) {
            return $this->errors->validationFailed(
                'The expiry date is invalid.',
                array( 'valid_till' => array( 'Use a YYYY-MM-DD date.' ) )
            );
        }

        if (is_string($transactionDate) && is_string($validTill) && $validTill < $transactionDate) {
            return $this->errors->validationFailed(
                'The expiry date is before the quotation date.',
                array( 'valid_till' => array( 'Use a date on or after `transaction_date`.' ) )
            );
        }

        $warehouse = $this->textArg($arguments, 'warehouse', self::MAX_NAME);
        $priceList = $this->textArg($arguments, 'selling_price_list', self::MAX_NAME);
        $termsName = $this->textArg($arguments, 'tc_name', self::MAX_NAME);
        $terms     = $this->textArg($arguments, 'terms', 2000);

        if (false === $warehouse || false === $priceList || false === $termsName || false === $terms) {
            return $this->errors->validationFailed(
                'A quotation field is invalid.',
                array(
                    'warehouse'          => array( 'Use the exact warehouse name, up to 140 characters.' ),
                    'selling_price_list' => array( 'Use the exact price list name, up to 140 characters.' ),
                    'tc_name'            => array( 'Use the exact template name, up to 140 characters.' ),
                    'terms'              => array( 'Use at most 2000 characters without control bytes.' ),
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
                        'Each line needs qty and either item_code or item_name; a free-text line '
                        . 'also needs uom. rate, warehouse, description and conversion_factor are '
                        . 'optional.',
                    ),
                )
            );
        }

        $values = array(
            'quotation_to' => $quotationTo ?? 'Customer',
            'party_name'   => $party,
            'company'      => $company,
            'order_type'   => $orderType ?? 'Sales',
            'items'        => $parsed['lines'],
        );

        if (is_string($transactionDate)) {
            $values['transaction_date'] = $transactionDate;
        }

        if (is_string($validTill)) {
            $values['valid_till'] = $validTill;
        }

        if (is_string($priceList)) {
            $values['selling_price_list'] = $priceList;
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
