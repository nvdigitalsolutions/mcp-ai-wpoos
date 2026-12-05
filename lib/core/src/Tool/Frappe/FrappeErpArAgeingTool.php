<?php

/**
 * Accounts-receivable ageing over Sales Invoice.
 *
 * Answers "who owes us, how much, and for how long" without pulling the
 * ledger into the prompt: outstanding invoices are bucketed by due date and
 * grouped by customer, with the largest exposures scanned first.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeErpArAgeingTool extends FrappeAgeingTool
{
    public function getSlug(): string
    {
        return 'frappe_erp_ar_ageing';
    }

    public function getName(): string
    {
        return 'Frappe ERP Receivable Ageing';
    }

    public function getDescription(): string
    {
        return 'Age outstanding Sales Invoices for an ERPNext company: buckets by days past due '
            . '(current, 1-30, 31-60, 61-90, 91-180, 181+) and totals by customer. Only submitted '
            . 'invoices with a positive outstanding amount count. The scan is ordered by '
            . 'outstanding amount, largest first, so `truncated` means more invoices exist beyond '
            . '`limit`. Read-only; runs as the configured Frappe user.';
    }

    protected function ageingDoctype(): string
    {
        return 'Sales Invoice';
    }

    protected function partyField(): string
    {
        return 'customer';
    }

    protected function partyNameField(): string
    {
        return 'customer_name';
    }

    protected function partyLabel(): string
    {
        return 'customer';
    }
}
