<?php

/**
 * One page of a merged contact timeline.
 *
 * `source_counts` and `source_errors` are part of the payload because a
 * timeline is a fan-out: a caller must be able to tell "this source has
 * nothing" from "this source failed" without reading logs.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

final class TimelinePage
{
    /**
     * @param list<TimelineEntry>       $entries      The page, newest first.
     * @param array<string, int>        $sourceCounts Entries seen per source before slicing.
     * @param array<string, string>     $sourceErrors Source class => error message.
     */
    public function __construct(
        public readonly array $entries,
        public readonly ?string $nextCursor = null,
        public readonly array $sourceCounts = array(),
        public readonly bool $truncated = false,
        public readonly array $sourceErrors = array(),
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'entries'       => array_map(
                static fn (TimelineEntry $entry): array => $entry->toArray(),
                $this->entries
            ),
            'next_cursor'   => $this->nextCursor,
            'source_counts' => $this->sourceCounts,
            'truncated'     => $this->truncated,
            'source_errors' => $this->sourceErrors,
        );
    }
}
