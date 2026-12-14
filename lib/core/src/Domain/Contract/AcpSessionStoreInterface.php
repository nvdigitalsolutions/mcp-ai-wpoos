<?php

/**
 * Persistence port for ACP sessions.
 *
 * Stores session metadata (principal, tenant, assistant, cwd, title, timestamps,
 * config, cancel flag) and the message history used by `session/load` replay.
 * Hosts provide the implementation (WordPress transients/options, Laravel
 * cache/database); the core never touches host storage directly.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface AcpSessionStoreInterface
{
    /**
     * Persist a new session record and return the stored record.
     *
     * @param array<string, mixed> $record Session fields, including `session_id`.
     *
     * @return array<string, mixed>
     */
    public function create(array $record): array;

    /**
     * Find a session by id, or null when it does not exist/expired.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $sessionId): ?array;

    /**
     * Patch a session record and return the updated record, or null when absent.
     *
     * @param array<string, mixed> $patch
     *
     * @return array<string, mixed>|null
     */
    public function update(string $sessionId, array $patch): ?array;

    /**
     * Delete a session and its history.
     */
    public function delete(string $sessionId): void;

    /**
     * List sessions visible to one principal/tenant, newest first.
     *
     * @param string      $principalId Principal identifier (see AcpPrincipal::$id).
     * @param string      $tenantId    Tenant/estate identifier ('' for single-site).
     * @param string|null $cwd         Optional exact working-directory filter.
     * @param string|null $cursor      Opaque pagination cursor from a previous response.
     * @param int         $limit       Page size.
     *
     * @return array{sessions: list<array<string, mixed>>, nextCursor?: string}
     */
    public function listForPrincipal(
        string $principalId,
        string $tenantId,
        ?string $cwd = null,
        ?string $cursor = null,
        int $limit = 50,
    ): array;

    /**
     * Append a message to a session's history, trimming the oldest entries past the cap.
     *
     * @param array<string, mixed> $message
     */
    public function appendMessage(string $sessionId, array $message, int $maxMessages = 200): void;

    /**
     * Return the stored message history for a session.
     *
     * @return list<array<string, mixed>>
     */
    public function getHistory(string $sessionId): array;

    /**
     * Set or clear the session's cancellation flag.
     */
    public function setCancel(string $sessionId, bool $cancelled = true): void;

    /**
     * Whether the session has an active cancellation flag.
     */
    public function isCancelled(string $sessionId): bool;
}
