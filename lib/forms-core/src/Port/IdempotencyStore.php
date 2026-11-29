<?php

/**
 * Idempotency storage port.
 *
 * The claim/complete/release cycle is what makes a retry safe without holding a
 * database transaction across a dispatch: `claim()` is the compare-and-set, and
 * a concurrent retry sees `pending` and is refused rather than racing into a
 * second submission.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Port;

/**
 * Remembers which idempotency keys have been seen.
 */
interface IdempotencyStore
{
    /**
     * The stored claim for a key, or null when the key is unused or expired.
     *
     * @param string $key Idempotency key.
     * @return array{state: string, fingerprint: string, result?: array<string,mixed>}|null
     */
    public function find(string $key): ?array;

    /**
     * Try to claim a key atomically.
     *
     * @param string $key         Idempotency key.
     * @param string $fingerprint Submission fingerprint.
     * @param int    $ttl         Lifetime in seconds.
     * @return bool True when this caller created the claim.
     */
    public function claim(string $key, string $fingerprint, int $ttl): bool;

    /**
     * Mark a claim as complete and record its outcome for replays.
     *
     * @param string              $key    Idempotency key.
     * @param array<string,mixed> $result Outcome to replay.
     * @param int                 $ttl    Lifetime in seconds.
     * @return void
     */
    public function complete(string $key, array $result, int $ttl): void;

    /**
     * Drop a claim whose dispatch failed, so the client may retry.
     *
     * @param string $key Idempotency key.
     * @return void
     */
    public function release(string $key): void;
}
