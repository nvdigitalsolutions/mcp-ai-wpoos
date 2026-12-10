<?php

/**
 * The merged contact timeline.
 *
 * The aggregator's contract is narrow and testable: fan out, dedupe, filter,
 * order, paginate, and degrade a broken source into `source_errors`.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use DateTimeImmutable;
use Nvoos\Core\Application\Crm\ContactTimeline;
use Nvoos\Core\Domain\Contract\TimelineSourceInterface;
use Nvoos\Core\Domain\Crm\TimelineEntry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ContactTimelineTest extends TestCase
{
    public function test_it_merges_sources_newest_first(): void
    {
        $timeline = new ContactTimeline(
            array(
                new FakeTimelineSource(
                    array(
                        $this->entry('activity', 'a1', '2026-12-10T10:00:00Z', array('type' => 'call')),
                        $this->entry('activity', 'a2', '2026-12-10T08:00:00Z', array('type' => 'note')),
                    )
                ),
                new FakeTimelineSource(
                    array(
                        $this->entry('message', 'm1', '2026-12-10T11:00:00Z', array('type' => 'email', 'channel' => 'email')),
                        $this->entry('message', 'm2', '2026-12-10T09:00:00Z', array('type' => 'whatsapp', 'channel' => 'whatsapp')),
                    )
                ),
            )
        );

        $page = $timeline->get(1);

        $this->assertSame(
            array('m1', 'a1', 'm2', 'a2'),
            array_map(static fn (TimelineEntry $entry): string => $entry->sourceId, $page->entries)
        );
        $this->assertSame(2, $page->sourceCounts['activity']);
        $this->assertSame(2, $page->sourceCounts['message']);
        $this->assertFalse($page->truncated);
        $this->assertNull($page->nextCursor);
    }

    public function test_it_dedupes_on_source_and_source_id(): void
    {
        $entry = $this->entry('message', 'm1', '2026-12-10T11:00:00Z');

        $timeline = new ContactTimeline(
            array(
                new FakeTimelineSource(array($entry)),
                new FakeTimelineSource(array($entry)),
            )
        );

        $page = $timeline->get(1);

        $this->assertCount(1, $page->entries);
        $this->assertSame(1, $page->sourceCounts['message']);
    }

    public function test_it_filters_by_type_channel_and_direction(): void
    {
        $timeline = new ContactTimeline(
            array(
                new FakeTimelineSource(
                    array(
                        $this->entry('message', 'm1', '2026-12-10T11:00:00Z', array('type' => 'email', 'channel' => 'email', 'direction' => 'inbound')),
                        $this->entry('message', 'm2', '2026-12-10T10:00:00Z', array('type' => 'whatsapp', 'channel' => 'whatsapp', 'direction' => 'outbound')),
                        $this->entry('message', 'm3', '2026-12-10T09:00:00Z', array('type' => 'email', 'channel' => 'email', 'direction' => 'outbound')),
                    )
                ),
            )
        );

        $page = $timeline->get(
            1,
            array(
                'types'     => array('email'),
                'channels'  => array('email'),
                'direction' => 'inbound',
            )
        );

        $this->assertSame(array('m1'), array_map(static fn (TimelineEntry $entry): string => $entry->sourceId, $page->entries));
    }

    public function test_it_paginates_with_a_cursor(): void
    {
        $timeline = new ContactTimeline(
            array(
                new FakeTimelineSource(
                    array(
                        $this->entry('message', 'm1', '2026-12-10T10:00:00Z'),
                        $this->entry('message', 'm2', '2026-12-10T09:00:00Z'),
                        $this->entry('message', 'm3', '2026-12-10T08:00:00Z'),
                    )
                ),
            )
        );

        $first = $timeline->get(1, array('limit' => 2));

        $this->assertSame(array('m1', 'm2'), array_map(static fn (TimelineEntry $entry): string => $entry->sourceId, $first->entries));
        $this->assertNotNull($first->nextCursor);
        $this->assertTrue($first->truncated);

        $second = $timeline->get(1, array('limit' => 2, 'cursor' => $first->nextCursor));

        $this->assertSame(array('m3'), array_map(static fn (TimelineEntry $entry): string => $entry->sourceId, $second->entries));
        $this->assertNull($second->nextCursor);
        $this->assertFalse($second->truncated);
    }

    public function test_a_failing_source_does_not_fail_the_page(): void
    {
        $timeline = new ContactTimeline(
            array(
                new FakeTimelineSource(array($this->entry('activity', 'a1', '2026-12-10T10:00:00Z')), new RuntimeException('boom')),
                new FakeTimelineSource(array($this->entry('message', 'm1', '2026-12-10T11:00:00Z'))),
            )
        );

        $page = $timeline->get(1);

        $this->assertSame(array('m1'), array_map(static fn (TimelineEntry $entry): string => $entry->sourceId, $page->entries));
        $this->assertArrayHasKey(FakeTimelineSource::class, $page->sourceErrors);
        $this->assertSame('boom', $page->sourceErrors[FakeTimelineSource::class]);
    }

    public function test_it_applies_an_inclusive_date_range(): void
    {
        $timeline = new ContactTimeline(
            array(
                new FakeTimelineSource(
                    array(
                        $this->entry('message', 'm1', '2026-12-01T10:00:00Z'),
                        $this->entry('message', 'm2', '2026-12-05T10:00:00Z'),
                        $this->entry('message', 'm3', '2026-12-10T10:00:00Z'),
                    )
                ),
            )
        );

        $page = $timeline->get(1, array('date_from' => '2026-12-05', 'date_to' => '2026-12-05'));

        $this->assertSame(array('m2'), array_map(static fn (TimelineEntry $entry): string => $entry->sourceId, $page->entries));
    }

    public function test_an_invalid_cursor_is_ignored(): void
    {
        $timeline = new ContactTimeline(
            array(
                new FakeTimelineSource(array($this->entry('message', 'm1', '2026-12-10T10:00:00Z'))),
            )
        );

        $page = $timeline->get(1, array('cursor' => 'not-a-cursor'));

        $this->assertSame(array('m1'), array_map(static fn (TimelineEntry $entry): string => $entry->sourceId, $page->entries));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function entry(string $source, string $id, string $at, array $overrides = array()): TimelineEntry
    {
        return TimelineEntry::fromArray(
            array_merge(
                array(
                    'id'           => $id,
                    'contact_id'   => 1,
                    'occurred_at'  => $at,
                    'type'         => 'note',
                    'direction'    => 'internal',
                    'channel'      => '',
                    'summary'      => 'Summary ' . $id,
                    'body_excerpt' => 'Body ' . $id,
                    'actor'        => 'system',
                    'source'       => $source,
                    'source_id'    => $id,
                ),
                $overrides
            )
        );
    }
}

/**
 * A source that returns a fixed set and honours `before` and `limit`.
 */
final class FakeTimelineSource implements TimelineSourceInterface
{
    /** @var list<array<string, mixed>> */
    public array $calls = array();

    /**
     * @param list<TimelineEntry> $entries
     */
    public function __construct(
        private readonly array $entries,
        private readonly ?\Throwable $error = null,
    ) {
    }

    public function query(int $contactId, array $arguments = array()): array
    {
        $this->calls[] = $arguments;

        if ($this->error instanceof \Throwable) {
            throw $this->error;
        }

        $entries = array_values(
            array_filter(
                $this->entries,
                static function (TimelineEntry $entry) use ($arguments): bool {
                    $before = $arguments['before'] ?? null;

                    return ! ( is_string($before) && $entry->occurredAt >= new DateTimeImmutable($before) );
                }
            )
        );

        usort(
            $entries,
            static fn (TimelineEntry $a, TimelineEntry $b): int => $b->occurredAt <=> $a->occurredAt
        );

        $limit   = max(1, (int) ( $arguments['limit'] ?? 50 ));
        $hasMore = count($entries) > $limit;

        return array(
            'entries'  => array_slice($entries, 0, $limit),
            'has_more' => $hasMore,
        );
    }
}
