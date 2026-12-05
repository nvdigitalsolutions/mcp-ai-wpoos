<?php

/**
 * A value-weighted summary of the Lending loan book.
 *
 * Answers "how much is out, where is it, and how stale is it" without pulling
 * loan rows into the prompt: the book is distributed across the shared DPD
 * bands and totalled by loan product, with NPA and overdue exposure called out.
 *
 * `Loan` has no outstanding column; outstanding is derived from
 * `total_payment - total_amount_paid`, which is how the Lending app itself
 * computes the remaining balance.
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

final class FrappeLendingBookSummaryTool extends FrappeTool
{
    private const MAX_SCAN = 2000;
    private const MAX_GROUPS = 50;

    /**
     * The Loan statuses the Lending app ships.
     *
     * @var list<string>
     */
    private const STATUSES = array(
        'Draft',
        'Sanctioned',
        'Partially Disbursed',
        'Disbursed',
        'Active',
        'Loan Closure Requested',
        'Closed',
        'Written Off',
        'Settled',
    );

    public function getSlug(): string
    {
        return 'frappe_lending_book_summary';
    }

    public function getName(): string
    {
        return 'Frappe Lending Book Summary';
    }

    public function getDescription(): string
    {
        return 'Summarise the Lending loan book by status, optionally narrowed to one loan product '
            . 'or company. Returns a value-weighted distribution across the shared DPD bands '
            . '(current, 1-30, 31-60, 61-90, 91-180, 181+), per-product totals, NPA exposure and '
            . 'overdue exposure. Outstanding is derived as total_payment minus total_amount_paid. '
            . 'The scan is ordered by loan amount, largest first, so `truncated` means loans exist '
            . 'beyond `limit`. Read-only; runs as the configured Frappe user, so DocPerms stay the '
            . 'ceiling.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'status'       => array(
                    'type'        => 'string',
                    'description' => 'The Loan status to summarise. Default: Active.',
                    'enum'        => self::STATUSES,
                    'default'     => 'Active',
                ),
                'loan_product' => array(
                    'type'        => 'string',
                    'description' => 'Only summarise loans for this loan product.',
                    'maxLength'   => 140,
                ),
                'company'      => array(
                    'type'        => 'string',
                    'description' => 'Only summarise loans for this company.',
                    'maxLength'   => 140,
                ),
                'top'          => array(
                    'type'        => 'integer',
                    'description' => 'How many loan products to list, largest outstanding first. Default 10.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_GROUPS,
                    'default'     => 10,
                ),
                'limit'        => array(
                    'type'        => 'integer',
                    'description' => 'Maximum loans to scan, largest amount first. Default 500.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_SCAN,
                    'default'     => 500,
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

        $status = isset($arguments['status']) && is_scalar($arguments['status'])
            ? trim((string) $arguments['status'])
            : '';

        if ('' === $status) {
            $status = 'Active';
        }

        if (! in_array($status, self::STATUSES, true)) {
            return $this->errors->validationFailed(
                'The loan status is not a Lending status.',
                array( 'status' => array( 'Use one of: ' . implode(', ', self::STATUSES) . '.' ) )
            );
        }

        $product = $this->stringArg($arguments, 'loan_product');

        if (strlen($product) > 140) {
            return $this->errors->validationFailed(
                'The loan product name is too long.',
                array( 'loan_product' => array( 'Use the exact loan product name, up to 140 characters.' ) )
            );
        }

        $company = $this->stringArg($arguments, 'company');

        if (strlen($company) > 140) {
            return $this->errors->validationFailed(
                'The company name is too long.',
                array( 'company' => array( 'Use the exact company name, up to 140 characters.' ) )
            );
        }

        $filters = array( 'status' => $status );

        if ('' !== $product) {
            $filters['loan_product'] = $product;
        }

        if ('' !== $company) {
            $filters['company'] = $company;
        }

        $fields = array(
            'name',
            'loan_product',
            'loan_amount',
            'total_payment',
            'total_amount_paid',
            'disbursed_amount',
            'days_past_due',
            'is_npa',
            'manual_npa',
            'classification_name',
            'applicant',
        );

        $limit = $this->limitArg($arguments, 500, self::MAX_SCAN);

        try {
            $result    = $this->client->listDocuments(
                'Loan',
                $fields,
                $filters,
                'loan_amount desc',
                $limit
            );
            $matching = $this->client->countDocuments('Loan', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $buckets = array();

        foreach (FrappeDpdBuckets::all() as $bucket) {
            $buckets[ $bucket ] = array( 'bucket' => $bucket, 'loans' => 0, 'outstanding' => 0.0 );
        }

        $products        = array();
        $classifications = array();
        $scanned         = 0;
        $loans           = 0;
        $activeLoans     = 0;
        $overdueLoans    = 0;
        $npaLoans        = 0;
        $principal       = 0.0;
        $disbursed       = 0.0;
        $outstanding     = 0.0;
        $overdue         = 0.0;
        $npaOutstanding  = 0.0;
        $maxDpd          = 0;

        foreach ($result['documents'] as $document) {
            ++$scanned;

            $loanAmount = $this->number($document['loan_amount'] ?? null);
            $principal += $loanAmount;
            $disbursed += $this->number($document['disbursed_amount'] ?? null);
            ++$loans;

            $balance = $this->number($document['total_payment'] ?? null)
                - $this->number($document['total_amount_paid'] ?? null);

            $balance = $balance > 0 ? $balance : 0.0;
            $outstanding += $balance;

            if ($balance <= 0) {
                continue;
            }

            ++$activeLoans;

            $dpd = isset($document['days_past_due']) && is_numeric($document['days_past_due'])
                ? max(0, (int) $document['days_past_due'])
                : 0;

            $maxDpd = max($maxDpd, $dpd);

            $bucket = FrappeDpdBuckets::for($dpd);
            ++$buckets[ $bucket ]['loans'];
            $buckets[ $bucket ]['outstanding'] += $balance;

            if ($dpd > 0) {
                ++$overdueLoans;
                $overdue += $balance;
            }

            $isNpa = $this->truthy($document['is_npa'] ?? null)
                || $this->truthy($document['manual_npa'] ?? null);

            if ($isNpa) {
                ++$npaLoans;
                $npaOutstanding += $balance;
            }

            $productKey = isset($document['loan_product']) && is_scalar($document['loan_product'])
                ? trim((string) $document['loan_product'])
                : '';

            if ('' === $productKey) {
                $productKey = 'Unspecified';
            }

            if (! isset($products[ $productKey ])) {
                $products[ $productKey ] = array(
                    'loan_product'        => $productKey,
                    'loans'               => 0,
                    'principal'           => 0.0,
                    'disbursed'           => 0.0,
                    'outstanding'         => 0.0,
                    'npa_loans'           => 0,
                    'max_days_past_due'   => 0,
                );
            }

            ++$products[ $productKey ]['loans'];
            $products[ $productKey ]['principal'] += $loanAmount;
            $products[ $productKey ]['disbursed'] += $this->number($document['disbursed_amount'] ?? null);
            $products[ $productKey ]['outstanding'] += $balance;
            $products[ $productKey ]['max_days_past_due'] = max(
                $products[ $productKey ]['max_days_past_due'],
                $dpd
            );

            if ($isNpa) {
                ++$products[ $productKey ]['npa_loans'];
            }

            $classification = isset($document['classification_name']) && is_scalar($document['classification_name'])
                ? trim((string) $document['classification_name'])
                : '';

            if ('' === $classification) {
                $classification = 'Unclassified';
            }

            if (! isset($classifications[ $classification ])) {
                $classifications[ $classification ] = array(
                    'classification' => $classification,
                    'loans'          => 0,
                    'outstanding'    => 0.0,
                );
            }

            ++$classifications[ $classification ]['loans'];
            $classifications[ $classification ]['outstanding'] += $balance;
        }

        $productRows = $this->rank($products, 'outstanding');
        $classRows   = $this->rank($classifications, 'outstanding');
        $top         = $this->intArg($arguments, 'top', 10, 1, self::MAX_GROUPS);

        $buckets = array_values(
            array_map(
                static function (array $bucket) use ($outstanding): array {
                    $bucket['outstanding'] = round($bucket['outstanding'], 2);
                    $bucket['share'] = $outstanding > 0
                        ? round($bucket['outstanding'] / $outstanding, 4)
                        : 0.0;

                    return $bucket;
                },
                $buckets
            )
        );

        $payload = array(
            'doctype'          => 'Loan',
            'site'             => $this->site(),
            'as_of'            => gmdate('Y-m-d'),
            'filters'          => $filters,
            'buckets'          => $buckets,
            'products'         => array_slice($productRows, 0, $top),
            'classifications'  => $classRows,
            'totals'           => array(
                'loans'           => $loans,
                'active_loans'    => $activeLoans,
                'principal'       => round($principal, 2),
                'disbursed'       => round($disbursed, 2),
                'outstanding'     => round($outstanding, 2),
                'overdue_loans'   => $overdueLoans,
                'overdue'         => round($overdue, 2),
                'npa_loans'       => $npaLoans,
                'npa_outstanding' => round($npaOutstanding, 2),
                'max_days_past_due' => $maxDpd,
            ),
            'scanned'          => $scanned,
            'matching'         => $matching,
            'truncated'        => $scanned < $matching || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                '%s loan book: %d loan%s, %s outstanding, %d NPA, %d overdue (max %d days).',
                $status,
                $activeLoans,
                1 === $activeLoans ? '' : 's',
                number_format($outstanding, 2, '.', ''),
                $npaLoans,
                $overdueLoans,
                $maxDpd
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
     * A numeric field as a float, defaulting to zero.
     */
    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * A Frappe check or boolean read as a boolean.
     */
    private function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return 0 !== (int) $value;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), array( '1', 'true', 'yes', 'on' ), true);
        }

        return false;
    }

    /**
     * Rows sorted by a numeric key, largest first.
     *
     * @param array<string, array<string, mixed>> $groups Grouped rows.
     * @return list<array<string, mixed>>
     */
    private function rank(array $groups, string $key): array
    {
        $rows = array_values($groups);

        usort(
            $rows,
            static function (array $left, array $right) use ($key): int {
                return (float) ($right[ $key ] ?? 0) <=> (float) ($left[ $key ] ?? 0);
            }
        );

        return $rows;
    }
}
