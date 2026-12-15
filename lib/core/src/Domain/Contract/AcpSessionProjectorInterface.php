<?php

/**
 * Host projection port for ACP sessions.
 *
 * Maps an ACP session record and its history onto the host's native transcript
 * store. Implementations must be idempotent: projecting the same session twice
 * yields the same rows, and forgetting a session that was never projected is a
 * no-op. A throwable signals a retryable failure to the projecting decorator
 * and the reconciler.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface AcpSessionProjectorInterface
{
    /**
     * Project one session into the host transcript store.
     *
     * @param array<string, mixed>       $session Session record.
     * @param list<array<string, mixed>> $history Message history.
     *
     * @return string AcpProjectionStateInterface::SYNCED or SKIPPED.
     */
    public function project(array $session, array $history): string;

    /**
     * Remove a session's projection. Idempotent.
     *
     * @param string               $sessionId Session identifier.
     * @param array<string, mixed> $session   Session snapshot, when available.
     */
    public function forget(string $sessionId, array $session = []): void;
}
