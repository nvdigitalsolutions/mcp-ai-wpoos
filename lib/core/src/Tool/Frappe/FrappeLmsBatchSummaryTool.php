<?php

/**
 * Summarise Frappe LMS batches, and read one batch's enrolment.
 *
 * `LMS Batch` is a standalone doctype with a title, a date range, a seat count
 * and publication/payment switches. Enrolment lives in `LMS Batch Enrollment`,
 * one row per member; that doctype has no status column, so "how full is this
 * batch?" is an exact `count_documents` against the batch link rather than a
 * status breakdown.
 *
 * The list never counts enrolments (an N+1 per page row); it reports the seat
 * count and publication state. A single-batch read adds the exact enrolment
 * count, the remaining seats (when the batch is capped) and a bounded
 * newest-first member list that carries names, not member addresses. The
 * `batch_details` JSON blob is never selected.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

final class FrappeLmsBatchSummaryTool extends FrappeTool
{
    private const MAX_LIMIT     = 50;
    private const DEFAULT_LIMIT = 20;
    private const MAX_QUERY     = 120;

    /**
     * The LMS Batch projection (never `batch_details`).
     *
     * @var list<string>
     */
    private const BATCH_FIELDS = array(
        'name',
        'title',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'timezone',
        'seat_count',
        'published',
        'paid_batch',
        'amount',
        'currency',
        'category',
        'allow_self_enrollment',
        'show_live_class',
        'modified',
    );

    /**
     * The enrolment projection (names only, never the member address).
     *
     * @var list<string>
     */
    private const MEMBER_FIELDS = array(
        'name',
        'member_name',
        'source',
        'payment',
        'creation',
    );

    public function getSlug(): string
    {
        return 'frappe_lms_batch_summary';
    }

    public function getName(): string
    {
        return 'Frappe LMS Batch Summary';
    }

    public function getDescription(): string
    {
        return 'Summarise Frappe LMS batches. Without `batch` it lists batches newest-first with '
            . 'their title, date range, seat count, publication and payment state, category and '
            . 'self-enrolment switch; `published_only` and a title `query` narrow the list. With '
            . '`batch` (the name from the list) it adds the exact enrolment count, the remaining '
            . 'seats when the batch is capped, and a bounded newest-first member list carrying '
            . 'member names, source and whether a payment is linked. Member addresses and the '
            . 'batch_details JSON blob are never returned. Read-only.';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'batch'          => array(
                    'type'        => 'string',
                    'description' => 'The LMS Batch name from the list, for a single-batch read.',
                    'maxLength'   => 140,
                ),
                'query'          => array(
                    'type'        => 'string',
                    'description' => 'Text to match in the batch title. List mode only.',
                    'maxLength'   => self::MAX_QUERY,
                ),
                'published_only' => array(
                    'type'        => 'boolean',
                    'description' => 'Only published batches in list mode. Default true.',
                    'default'     => true,
                ),
                'limit'          => array(
                    'type'        => 'integer',
                    'description' => 'Maximum batches (or members in detail) to return. Default 20.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_LIMIT,
                    'default'     => self::DEFAULT_LIMIT,
                ),
                'start'          => array(
                    'type'        => 'integer',
                    'description' => 'Zero-based row offset, for paging. Default 0.',
                    'minimum'     => 0,
                    'maximum'     => 10000,
                    'default'     => 0,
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

        $batch = $this->documentName($arguments['batch'] ?? null);

        if ('' !== $batch) {
            return $this->readBatch($batch, $arguments);
        }

        return $this->listBatches($arguments);
    }

    /**
     * List batches.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function listBatches(array $arguments): mixed
    {
        $query = isset($arguments['query']) && is_scalar($arguments['query'])
            ? trim((string) $arguments['query'])
            : '';

        if (strlen($query) > self::MAX_QUERY) {
            return $this->errors->validationFailed(
                'The batch query is too long.',
                array( 'query' => array( 'Use at most 120 characters.' ) )
            );
        }

        $publishedOnly = $this->boolArg($arguments, 'published_only', true);
        $limit         = $this->limitArg($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT);
        $start         = $this->startArg($arguments);
        $scan          = min($limit + 1, self::MAX_LIMIT + 1);

        $filters = array();

        if ($publishedOnly) {
            $filters['published'] = 1;
        }

        if ('' !== $query) {
            $filters['title'] = array( 'like', '%' . $this->escapeLike($query) . '%' );
        }

        try {
            $result = $this->client->listDocuments(
                'LMS Batch',
                self::BATCH_FIELDS,
                $filters,
                'start_date desc',
                $scan,
                $start
            );

            $total = $this->client->countDocuments('LMS Batch', $filters);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows  = is_array($result['documents'] ?? null) ? $result['documents'] : array();
        $items = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (is_array($row)) {
                $items[] = $this->batchRow($row);
            }
        }

        $payload = array(
            'doctype'        => 'LMS Batch',
            'site'           => $this->site(),
            'query'          => '' === $query ? null : $query,
            'published_only' => $publishedOnly,
            'batches'        => $items,
            'count'          => count($items),
            'total'          => $total,
            'start'          => $start,
            'truncated'      => $total > $start + count($items)
                || count($rows) >= $scan
                || ! empty($result['has_next_page']),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $sentence = sprintf(
            'The site has %d LMS batch%s matching the filters; returning %d.',
            $total,
            1 === $total ? '' : 'es',
            count($items)
        );

        return $this->success($sentence, $payload);
    }

    /**
     * Read one batch with its enrolment.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    private function readBatch(string $batch, array $arguments): mixed
    {
        $limit = $this->limitArg($arguments, self::DEFAULT_LIMIT, self::MAX_LIMIT);
        $start = $this->startArg($arguments);
        $scan  = min($limit + 1, self::MAX_LIMIT + 1);

        try {
            $document = $this->client->getDocument('LMS Batch', $batch, self::BATCH_FIELDS);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        if (array() === $document) {
            return $this->errors->create(
                'frappe_not_found',
                sprintf('LMS batch %s was not found.', $batch),
                array( 'batch' => $batch )
            );
        }

        try {
            $members = $this->client->listDocuments(
                'LMS Batch Enrollment',
                self::MEMBER_FIELDS,
                array( 'batch' => $batch ),
                'creation desc',
                $scan,
                $start
            );

            $enrolled = $this->client->countDocuments(
                'LMS Batch Enrollment',
                array( 'batch' => $batch )
            );
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $rows     = is_array($members['documents'] ?? null) ? $members['documents'] : array();
        $people   = array();

        foreach (array_slice($rows, 0, $limit) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = $this->scalarString($row['member_name'] ?? null);

            $people[] = array(
                'member_name' => '' === $name ? 'Unknown member' : $name,
                'source'      => $this->scalarString($row['source'] ?? null) ?: null,
                'has_payment' => '' !== $this->scalarString($row['payment'] ?? null),
                'enrolled_at' => $this->scalarString($row['creation'] ?? null) ?: null,
            );
        }

        $seats    = (int) ( $document['seat_count'] ?? 0 );
        $capacity = $seats > 0;

        $payload = array(
            'doctype'          => 'LMS Batch',
            'site'             => $this->site(),
            'batch'            => $this->batchRow($document),
            'seats'            => $capacity ? $seats : null,
            'enrolled'         => $enrolled,
            'seats_remaining'  => $capacity ? max(0, $seats - $enrolled) : null,
            'members'          => $people,
            'count'            => count($people),
            'start'            => $start,
            'truncated'        => $enrolled > $start + count($people),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $title = $this->scalarString($document['title'] ?? null);

        $sentence = sprintf(
            'Batch %s has %d enrolment%s%s; returning %d member%s.',
            '' === $title ? $batch : '"' . $title . '"',
            $enrolled,
            1 === $enrolled ? '' : 's',
            $capacity
                ? ' and ' . max(0, $seats - $enrolled) . ' of ' . $seats . ' seat(s) remaining'
                : ' with uncapped seats',
            count($people),
            1 === count($people) ? '' : 's'
        );

        return $this->success($sentence, $payload);
    }

    /**
     * The allowlisted batch projection.
     *
     * @param array<string, mixed> $row A batch row or document.
     * @return array<string, mixed>
     */
    private function batchRow(array $row): array
    {
        $seats = (int) ( $row['seat_count'] ?? 0 );

        return array(
            'name'                  => $this->scalarString($row['name'] ?? null),
            'title'                 => $this->scalarString($row['title'] ?? null),
            'start_date'            => $this->scalarString($row['start_date'] ?? null) ?: null,
            'end_date'              => $this->scalarString($row['end_date'] ?? null) ?: null,
            'start_time'            => $this->scalarString($row['start_time'] ?? null) ?: null,
            'end_time'              => $this->scalarString($row['end_time'] ?? null) ?: null,
            'timezone'              => $this->scalarString($row['timezone'] ?? null) ?: null,
            'seats'                 => $seats > 0 ? $seats : null,
            'published'             => ! empty($row['published']),
            'paid_batch'            => ! empty($row['paid_batch']),
            'amount'                => is_numeric($row['amount'] ?? null) ? (float) $row['amount'] : null,
            'currency'              => $this->scalarString($row['currency'] ?? null) ?: null,
            'category'              => $this->scalarString($row['category'] ?? null) ?: null,
            'allow_self_enrollment' => ! empty($row['allow_self_enrollment']),
            'show_live_class'       => ! empty($row['show_live_class']),
            'modified'              => $this->scalarString($row['modified'] ?? null) ?: null,
        );
    }

    /**
     * A scalar field as a trimmed string.
     */
    private function scalarString(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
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
