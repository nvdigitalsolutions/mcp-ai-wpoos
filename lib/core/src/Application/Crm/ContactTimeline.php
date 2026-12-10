<?php

/**
 * Merge several timeline sources into one page.
 *
 * The aggregator owns the fan-out, the dedupe, the ordering and the cursor.
 * A source owns its own storage and filters; it never sees another source's
 * rows. A failing source degrades to a `source_errors` entry instead of
 * failing the page, because a contact timeline must survive one broken
 * integration.
 *
 * Ordering is `occurred_at DESC, source ASC, source_id DESC`. The tie-break is
 * deterministic so two pages cannot reorder the same second.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use DateTimeImmutable;
use Nvoos\Core\Domain\Contract\TimelineSourceInterface;
use Nvoos\Core\Domain\Crm\TimelineEntry;
use Nvoos\Core\Domain\Crm\TimelinePage;

final class ContactTimeline
{
    public const DEFAULT_LIMIT = 50;
    public const MAX_LIMIT     = 100;

    /** @var list<TimelineSourceInterface> */
    private array $sources;

    /**
     * @param iterable<TimelineSourceInterface> $sources
     */
    public function __construct(iterable $sources)
    {
        $this->sources = is_array($sources)
            ? array_values($sources)
            : array_values(iterator_to_array($sources, false));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function get(int $contactId, array $arguments = array()): TimelinePage
    {
        $limit     = min(max((int) ( $arguments['limit'] ?? self::DEFAULT_LIMIT ), 1), self::MAX_LIMIT);
        $types     = $this->stringList($arguments['types'] ?? array());
        $channels  = $this->stringList($arguments['channels'] ?? array());
        $direction = $this->direction($arguments['direction'] ?? 'all');
        $dateFrom  = $this->date($arguments['date_from'] ?? '');
        $dateTo    = $this->date($arguments['date_to'] ?? '');
        $cursor    = $this->decodeCursor($arguments['cursor'] ?? null);

        $sourceArguments = array(
            'before'    => $cursor['occurred_at'] ?? null,
            'limit'     => $limit + 1,
            'types'     => $types,
            'channels'  => $channels,
            'direction' => $direction,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
        );

        $merged  = array();
        $counts  = array();
        $errors  = array();
        $hasMore = false;

        foreach ($this->sources as $source) {
            try {
                $result = $source->query($contactId, $sourceArguments);
            } catch (\Throwable $e) {
                $errors[get_class($source)] = $e->getMessage();
                continue;
            }

            $entries = is_array($result['entries'] ?? null) ? $result['entries'] : array();

            if (! empty($result['has_more'])) {
                $hasMore = true;
            }

            foreach ($entries as $entry) {
                if (! $entry instanceof TimelineEntry) {
                    continue;
                }

                if (0 !== $entry->contactId && $entry->contactId !== $contactId) {
                    continue;
                }

                $key = $entry->dedupeKey();

                if (isset($merged[$key])) {
                    continue;
                }

                $merged[$key] = $entry;
                $counts[$entry->source] = ( $counts[$entry->source] ?? 0 ) + 1;
            }
        }

        $entries = array_values(
            array_filter(
                $merged,
                fn (TimelineEntry $entry): bool => $this->matches(
                    $entry,
                    $types,
                    $channels,
                    $direction,
                    $dateFrom,
                    $dateTo,
                    $cursor
                )
            )
        );

        usort($entries, array(self::class, 'compare'));

        $total = count($entries);
        $page  = array_slice($entries, 0, $limit);
        $next  = null;

        if ($total > $limit || $hasMore) {
            $last = $page[count($page) - 1] ?? null;

            if ($last instanceof TimelineEntry) {
                $next = $last->cursor();
            }
        }

        return new TimelinePage(
            entries: $page,
            nextCursor: $next,
            sourceCounts: $counts,
            truncated: $hasMore || $total > $limit,
            sourceErrors: $errors,
        );
    }

    /**
     * @param list<string> $types
     * @param list<string> $channels
     * @param array{occurred_at: string, source: string, source_id: string}|null $cursor
     */
    private function matches(
        TimelineEntry $entry,
        array $types,
        array $channels,
        string $direction,
        string $dateFrom,
        string $dateTo,
        ?array $cursor,
    ): bool {
        if (array() !== $types && ! in_array($entry->type, $types, true)) {
            return false;
        }

        if (array() !== $channels && ! in_array($entry->channel, $channels, true)) {
            return false;
        }

        if ('all' !== $direction && $entry->direction !== $direction) {
            return false;
        }

        $day = $entry->occurredAt->format('Y-m-d');

        if ('' !== $dateFrom && $day < $dateFrom) {
            return false;
        }

        if ('' !== $dateTo && $day > $dateTo) {
            return false;
        }

        if (null !== $cursor) {
            $boundary = new DateTimeImmutable($cursor['occurred_at']);

            // The source receives an exclusive `before`; this is the
            // defensive second application for a source that ignored it.
            if ($entry->occurredAt >= $boundary) {
                return false;
            }
        }

        return true;
    }

    /**
     * Newest first; source ascending; source id descending.
     */
    private static function compare(TimelineEntry $a, TimelineEntry $b): int
    {
        $byTime = $b->occurredAt <=> $a->occurredAt;

        if (0 !== $byTime) {
            return $byTime;
        }

        $bySource = strcmp($a->source, $b->source);

        if (0 !== $bySource) {
            return $bySource;
        }

        return strcmp($b->sourceId, $a->sourceId);
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return array();
        }

        $list = array();

        foreach ($value as $item) {
            if (! is_scalar($item)) {
                continue;
            }

            $clean = strtolower(trim((string) $item));

            if ('' !== $clean) {
                $list[] = $clean;
            }
        }

        return array_values(array_unique($list));
    }

    private function direction(mixed $value): string
    {
        $direction = is_scalar($value) ? strtolower(trim((string) $value)) : 'all';

        return in_array($direction, array_merge(TimelineEntry::DIRECTIONS, array('all')), true)
            ? $direction
            : 'all';
    }

    private function date(mixed $value): string
    {
        $date = is_scalar($value) ? trim((string) $value) : '';

        return 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '';
    }

    /**
     * @return array{occurred_at: string, source: string, source_id: string}|null
     */
    private function decodeCursor(mixed $value): ?array
    {
        if (! is_string($value) || '' === $value) {
            return null;
        }

        $decoded = base64_decode($value, true);

        if (false === $decoded) {
            return null;
        }

        $cursor = json_decode($decoded, true);

        if (! is_array($cursor) || ! isset($cursor['occurred_at']) || ! is_string($cursor['occurred_at'])) {
            return null;
        }

        return array(
            'occurred_at' => $cursor['occurred_at'],
            'source'      => isset($cursor['source']) && is_string($cursor['source']) ? $cursor['source'] : '',
            'source_id'   => isset($cursor['source_id']) && is_string($cursor['source_id']) ? $cursor['source_id'] : '',
        );
    }
}
