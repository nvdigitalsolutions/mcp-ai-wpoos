<?php

/**
 * Durable projection-state port for ACP session stores.
 *
 * Primary session stores that persist the transcript-projection state implement
 * this capability so the projecting decorator can record sync outcomes and the
 * reconciler can find rows that still need to be projected.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface AcpProjectionStateInterface
{
    public const PENDING = 'pending';
    public const SYNCED = 'synced';
    public const FAILED = 'failed';
    public const SKIPPED = 'skipped';

    /**
     * Record the projection state for a session row.
     *
     * @param string $sessionId Session identifier.
     * @param string $state     One of the state constants.
     * @param int    $at        Unix timestamp of the transition.
     */
    public function markProjectionState(string $sessionId, string $state, int $at): void;

    /**
     * List session rows whose projection is pending or failed, oldest first.
     *
     * @param int  $limit          Maximum rows to return.
     * @param bool $includeSkipped Also include rows previously recorded as skipped.
     *
     * @return list<array{session_id: string, updated_at: int, projection_state: string}>
     */
    public function listUnprojected(int $limit, bool $includeSkipped = false): array;
}
