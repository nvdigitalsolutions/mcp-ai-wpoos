<?php

/**
 * Accounts-payable ageing over Purchase Invoice.
 *
 * The mirror of {@see FrappeErpArAgeingTool}: what the estate owes, bucketed
 * by due date and grouped by supplier.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeErpApAgeingTool extends FrappeAgeingTool
{
    public function getSlug(): string
    {
        return 'frappe_erp_ap_ageing';
    }

    public function getName(): string
    {
        return 'Frappe ERP Payable Ageing';
    }

    public function getDescription(): string
    {
        return 'Age outstanding Purchase Invoices for an ERPNext company: buckets by days past due '
            . '(current, 1-30, 31-60, 61-90, 91-180, 181+) and totals by supplier. Only submitted '
            . 'invoices with a positive outstanding amount count. The scan is ordered by '
            . 'outstanding amount, largest first, so `truncated` means more invoices exist beyond '
            . '`limit`. Read-only; runs as the configured Frappe user.';
    }

    protected function ageingDoctype(): string
    {
        return 'Purchase Invoice';
    }

    protected function partyField(): string
    {
        return 'supplier';
    }

    protected function partyNameField(): string
    {
        return 'supplier_name';
    }

    protected function partyLabel(): string
    {
        return 'supplier';
    }
}
