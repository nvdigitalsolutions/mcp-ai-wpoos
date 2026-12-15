<?php

/**
 * Shared store for in-flight ACP permission requests.
 *
 * A prompt turn runs on one host request while the user's answer arrives on a
 * second request (`POST …/acp/permission`). The store bridges the two: the
 * approval broker opens a request, emits it to the stream, and polls `status()`;
 * the permission endpoint writes the answer with `answer()`.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface AcpPermissionStoreInterface
{
    /**
     * Register a pending permission request.
     *
     * @param array<string, mixed> $request Request payload (`toolCall`, `options`).
     */
    public function open(string $sessionId, string $requestId, array $request, int $ttlSeconds = 180): void;

    /**
     * Record an outcome for an open request.
     *
     * @param array<string, mixed> $outcome ACP RequestPermissionOutcome.
     * @return bool False when the request is unknown, expired, or already answered.
     */
    public function answer(string $sessionId, string $requestId, array $outcome): bool;

    /**
     * Current state of a request.
     *
     * @return array{state: string, request: array<string, mixed>, outcome?: array<string, mixed>}|null
     *         `state` is `pending` or `answered`; null when unknown/expired.
     */
    public function status(string $sessionId, string $requestId): ?array;

    /**
     * Remove a request (used on timeout/cancel or after the answer is consumed).
     */
    public function close(string $sessionId, string $requestId): void;
}
