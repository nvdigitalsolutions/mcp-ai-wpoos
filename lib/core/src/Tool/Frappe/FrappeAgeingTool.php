<?php

/**
 * Shared ground for the ERP receivables/payables ageing tools.
 *
 * One ageing contract, two ledgers: `Sales Invoice` (receivable) and
 * `Purchase Invoice` (payable) carry the same party, due-date and
 * outstanding-amount fields, so the bucketing, grouping and truncation rules
 * live here once.
 *
 * The scan is ordered by `outstanding_amount desc`, so the largest exposures
 * are always inside the window. `matching` comes from a count of the same
 * filters, which makes `truncated` a fact rather than a guess.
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

abstract class FrappeAgeingTool extends FrappeTool
{
    private const MAX_SCAN = 2000;
    private const MAX_PARTIES = 50;
    private const MAX_NAME_LENGTH = 140;

    /**
     * The invoice DocType this tool ages.
     */
    abstract protected function ageingDoctype(): string;

    /**
     * The party column (`customer`, `supplier`).
     */
    abstract protected function partyField(): string;

    /**
     * The display-name column (`customer_name`, `supplier_name`).
     */
    abstract protected function partyNameField(): string;

    /**
     * A human label for the party (`customer`, `supplier`).
     */
    abstract protected function partyLabel(): string;

    public function getParametersSchema(): array
    {
        $party = $this->partyField();

        return array(
            'type'                 => 'object',
            'properties'           => array(
                'company' => array(
                    'type'        => 'string',
                    'description' => 'Only age documents for this company.',
                    'maxLength'   => self::MAX_NAME_LENGTH,
                ),
                $party    => array(
                    'type'        => 'string',
                    'description' => sprintf('Only age documents for this %s.', $this->partyLabel()),
                    'maxLength'   => self::MAX_NAME_LENGTH,
                ),
                'as_of'   => array(
                    'type'        => 'string',
                    'description' => 'Ageing date in YYYY-MM-DD. Default: today.',
                    'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
                ),
                'top'     => array(
                    'type'        => 'integer',
                    'description' => 'How many parties to list, largest overdue first. Default 10.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_PARTIES,
                    'default'     => 10,
                ),
                'limit'   => array(
                    'type'        => 'integer',
                    'description' => 'Maximum invoices to scan, highest outstanding first. Default 500.',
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

        $asOfProvided = array_key_exists('as_of', $arguments)
            && null !== $arguments['as_of']
            && '' !== $arguments['as_of'];

        $asOf = $this->dateArg($arguments, 'as_of');

        if ($asOfProvided && null === $asOf) {
            return $this->errors->validationFailed(
                '`as_of` must be a YYYY-MM-DD date.',
                array( 'as_of' => array( 'Use a calendar date, for example 2026-12-05.' ) )
            );
        }

        $asOf = $asOf ?? gmdate('Y-m-d');

        $partyField = $this->partyField();
        $party      = $this->stringArg($arguments, $partyField);

        if (strlen($party) > self::MAX_NAME_LENGTH) {
            return $this->errors->validationFailed(
                sprintf('The %s is too long.', $this->partyLabel()),
                array( $partyField => array( 'Use the exact party name, up to 140 characters.' ) )
            );
        }

        $company = $this->stringArg($arguments, 'company');

        if (strlen($company) > self::MAX_NAME_LENGTH) {
            return $this->errors->validationFailed(
                'The company name is too long.',
                array( 'company' => array( 'Use the exact company name, up to 140 characters.' ) )
            );
        }

        $filters = array( 'docstatus' => 1 );

        if ('' !== $company) {
            $filters['company'] = $company;
        }

        if ('' !== $party) {
            $filters[ $partyField ] = $party;
        }

        $fields = array(
            'name',
            $partyField,
            $this->partyNameField(),
            'posting_date',
            'due_date',
            'outstanding_amount',
            'grand_total',
            'status',
        );

        $limit = $this->limitArg($arguments, 500, self::MAX_SCAN);

        try {
            $result    = $this->client->listDocuments(
                $this->ageingDoctype(),
                $fields,
                $filters,
                'outstanding_amount desc',
                $limit
            );
            $matching = $this->client->countDocuments($this->ageingDoctype(), $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $buckets = array();
        $parties = array();
        $scanned = 0;
        $undated = 0;
        $invoices = 0;
        $overdueCount = 0;
        $outstandingTotal = 0.0;
        $overdueTotal = 0.0;

        foreach (FrappeDpdBuckets::all() as $bucket) {
            $buckets[ $bucket ] = array( 'bucket' => $bucket, 'invoices' => 0, 'outstanding' => 0.0 );
        }

        foreach ($result['documents'] as $document) {
            ++$scanned;

            $outstanding = isset($document['outstanding_amount']) && is_numeric($document['outstanding_amount'])
                ? (float) $document['outstanding_amount']
                : 0.0;

            if ($outstanding <= 0) {
                continue;
            }

            [$days, $dated] = $this->daysOverdue($document['due_date'] ?? null, $asOf);

            if (! $dated) {
                ++$undated;
            }

            $bucket = FrappeDpdBuckets::for($days);
            ++$buckets[ $bucket ]['invoices'];
            $buckets[ $bucket ]['outstanding'] += $outstanding;

            ++$invoices;
            $outstandingTotal += $outstanding;

            if ($days > 0) {
                ++$overdueCount;
                $overdueTotal += $outstanding;
            }

            $partyId = isset($document[ $partyField ]) && is_scalar($document[ $partyField ])
                ? (string) $document[ $partyField ]
                : '';

            if ('' === $partyId) {
                continue;
            }

            if (! isset($parties[ $partyId ])) {
                $partyName = $this->partyName($document);

                $parties[ $partyId ] = array(
                    'party'            => $partyId,
                    'party_name'       => '' !== $partyName ? $partyName : $partyId,
                    'invoices'         => 0,
                    'outstanding'      => 0.0,
                    'overdue'          => 0.0,
                    'max_days_overdue' => 0,
                );
            }

            ++$parties[ $partyId ]['invoices'];
            $parties[ $partyId ]['outstanding'] += $outstanding;

            if ($days > 0) {
                $parties[ $partyId ]['overdue'] += $outstanding;
            }

            $parties[ $partyId ]['max_days_overdue'] = max(
                $parties[ $partyId ]['max_days_overdue'],
                $days
            );
        }

        $partyRows = array_values($parties);

        usort(
            $partyRows,
            static function (array $left, array $right): int {
                return ($right['overdue'] <=> $left['overdue'])
                    ?: ($right['outstanding'] <=> $left['outstanding']);
            }
        );

        $top = $this->intArg($arguments, 'top', 10, 1, self::MAX_PARTIES);

        $buckets = array_values(
            array_map(
                static function (array $bucket) use ($outstandingTotal): array {
                    $bucket['outstanding'] = round($bucket['outstanding'], 2);
                    $bucket['share'] = $outstandingTotal > 0
                        ? round($bucket['outstanding'] / $outstandingTotal, 4)
                        : 0.0;

                    return $bucket;
                },
                $buckets
            )
        );

        $payload = array(
            'doctype'   => $this->ageingDoctype(),
            'site'      => $this->site(),
            'as_of'     => $asOf,
            'buckets'   => $buckets,
            'parties'   => array_slice($partyRows, 0, $top),
            'totals'    => array(
                'invoices'    => $invoices,
                'parties'     => count($parties),
                'outstanding' => round($outstandingTotal, 2),
                'overdue'     => round($overdueTotal, 2),
                'undated'     => $undated,
            ),
            'scanned'   => $scanned,
            'matching'  => $matching,
            'truncated' => $scanned < $matching || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        return $this->success(
            sprintf(
                '%s ageing as of %s: %d invoice%s, %d overdue, %s outstanding.',
                ucfirst($this->partyLabel()),
                $asOf,
                $invoices,
                1 === $invoices ? '' : 's',
                $overdueCount,
                number_format($outstandingTotal, 2, '.', '')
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
     * The party display name captured with the invoice.
     *
     * @param array<string, mixed> $document One invoice row.
     */
    private function partyName(array $document): string
    {
        $field = $this->partyNameField();
        $value = $document[ $field ] ?? null;

        return is_scalar($value) && '' !== (string) $value ? (string) $value : '';
    }

    /**
     * Days overdue and whether the due date was readable.
     *
     * An unreadable or absent due date is treated as not yet due and counted
     * in `totals.undated`, so a data-quality gap cannot silently inflate the
     * overdue bands.
     *
     * @return array{0: int, 1: bool}
     */
    private function daysOverdue(mixed $dueDate, string $asOf): array
    {
        if (! is_string($dueDate) || '' === $dueDate) {
            return array( 0, false );
        }

        $due       = \DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
        $reference = \DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);

        if (false === $due || false === $reference) {
            return array( 0, false );
        }

        $seconds = $reference->getTimestamp() - $due->getTimestamp();
        $days    = (int) floor($seconds / 86400);

        return array( $days, true );
    }

    /**
     * A strict calendar date argument, or null when present and invalid.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function dateArg(array $arguments, string $key): ?string
    {
        if (! array_key_exists($key, $arguments) || null === $arguments[$key] || '' === $arguments[$key]) {
            return null;
        }

        if (! is_string($arguments[$key])) {
            return null;
        }

        $value = trim($arguments[$key]);

        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
    }
}
