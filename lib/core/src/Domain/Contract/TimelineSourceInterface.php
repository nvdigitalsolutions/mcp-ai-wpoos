<?php

/**
 * A source of contact timeline entries.
 *
 * Implementations are host-specific (activities, messages, channel threads,
 * sequence events, stage history, consent events, campaign sends) and are
 * composed by `ContactTimeline`. A source must return at most `limit + 1`
 * entries, newest first, with `has_more` set when it truncated.
 *
 * `before` is an exclusive upper bound on `occurred_at` (UTC, ISO 8601). The
 * aggregator applies the cursor across sources; a source only has to honour
 * the bound it is given.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface TimelineSourceInterface
{
    /**
     * Query one source for a contact.
     *
     * @param int                  $contactId CRM contact/lead id.
     * @param array<string, mixed> $arguments {
     *     @type string|null $before    Exclusive upper bound on occurred_at.
     *     @type int         $limit     Maximum entries to return (callers add one for has_more).
     *     @type list<string> $types    Optional type filter.
     *     @type list<string> $channels Optional channel filter.
     *     @type string      $direction inbound|outbound|internal|all.
     *     @type string      $date_from Inclusive YYYY-MM-DD.
     *     @type string      $date_to   Inclusive YYYY-MM-DD.
     * }
     * @return array{entries: list<\Nvoos\Core\Domain\Crm\TimelineEntry>, has_more: bool}
     */
    public function query(int $contactId, array $arguments = array()): array;
}
