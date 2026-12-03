<?php

/**
 * Audit chain store — the durable tail the chain service reads and appends to.
 *
 * The port is deliberately two methods. The crypto and chain rules live in
 * `Domain\Service\Audit`, so a host adapter only has to persist ordered
 * envelopes and return the last few.
 *
 * **Atomicity contract.** `append()` must be durable and must not reorder
 * events, but it cannot make the service's read-then-append atomic by itself.
 * A host with more than one writer must serialise calls to
 * {@see \Nvoos\Core\Domain\Service\Audit\AuditChainService::record()} — for
 * example inside a database transaction or behind an advisory lock. Without
 * that, two writers can read the same tail and both claim the same sequence.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface AuditChainStoreInterface
{
    /**
     * The last `$limit` events in ascending sequence order.
     *
     * A limit below 1 returns an empty list. A store with fewer events returns
     * all of them.
     *
     * @return list<array<string, mixed>>
     */
    public function tail(int $limit): array;

    /**
     * Persist one signed event.
     *
     * @param array<string, mixed> $event Signed envelope, including `sequence`,
     *                                    `prev_hash`, and `entry_hash`.
     */
    public function append(array $event): void;
}
