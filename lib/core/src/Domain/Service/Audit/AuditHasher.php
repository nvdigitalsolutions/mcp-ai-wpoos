<?php

/**
 * HMAC hashing and chain construction for the audit envelope.
 *
 * The signed payload is the event without `entry_hash`; `prev_hash` stays in the
 * payload so a reorder or a splice changes the hash. Canonical v1 JSON keeps the
 * bytes stable across producers.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Service\Audit;

use Nvoos\Core\Support\CanonicalJson;

final class AuditHasher
{
    /**
     * Compute the entry hash for an event payload.
     *
     * @param array<string, mixed> $eventWithoutEntryHash Event with `entry_hash` removed.
     *
     * @throws \InvalidArgumentException When the secret is empty.
     */
    public static function hash(string $secret, array $eventWithoutEntryHash): string
    {
        if ('' === $secret) {
            throw new \InvalidArgumentException('An audit HMAC secret cannot be empty.');
        }

        return 'hmac-sha256:' . \hash_hmac('sha256', CanonicalJson::encode($eventWithoutEntryHash), $secret);
    }

    /**
     * Sign one event, returning a copy with `entry_hash` set.
     *
     * @param array<string, mixed> $event Event payload.
     *
     * @return array<string, mixed>
     */
    public static function sign(array $event, string $secret): array
    {
        unset($event['entry_hash']);
        $event['entry_hash'] = self::hash($secret, $event);

        return $event;
    }

    /**
     * Build a chain from unsigned events.
     *
     * Sequence numbers are assigned from `$firstSequence`; each event's
     * `prev_hash` is the previous entry hash, or null for the first event.
     *
     * @param list<array<string, mixed>> $events Unsigned events.
     *
     * @return list<array<string, mixed>>
     */
    public static function chain(array $events, string $secret, int $firstSequence = 1): array
    {
        $chained = array();
        $previous = null;
        $sequence = $firstSequence;

        foreach ($events as $event) {
            $event['sequence']  = $sequence;
            $event['prev_hash'] = $previous;
            unset($event['entry_hash']);

            $event['entry_hash'] = self::hash($secret, $event);

            $previous = $event['entry_hash'];
            $chained[] = $event;
            ++$sequence;
        }

        return $chained;
    }
}
