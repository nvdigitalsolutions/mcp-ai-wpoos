<?php

/**
 * Projecting decorator over a primary ACP session store.
 *
 * The primary store remains the source of truth. After every content-changing
 * write the decorator reloads the record and history and asks the projector to
 * update the host's transcript read model. Projection is best-effort: a failure
 * marks the row as failed, reports the session id, operation and exception class
 * (never conversation content), and never interrupts the ACP turn.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Core\Domain\Contract\AcpSessionProjectorInterface;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;

final class ProjectingAcpSessionStore implements AcpSessionStoreInterface, AcpProjectionStateInterface
{
    /**
     * @param AcpSessionStoreInterface        $inner     Primary store (source of truth).
     * @param AcpSessionProjectorInterface|null $projector Optional host projector.
     * @param (\Closure(string, string, \Throwable): void)|null $onFailure Content-free reporter.
     */
    public function __construct(
        private readonly AcpSessionStoreInterface $inner,
        private readonly ?AcpSessionProjectorInterface $projector = null,
        private readonly ?\Closure $onFailure = null,
    ) {
    }

    /**
     * The wrapped primary store.
     */
    public function inner(): AcpSessionStoreInterface
    {
        return $this->inner;
    }

    /**
     * The configured projector, if any.
     */
    public function projector(): ?AcpSessionProjectorInterface
    {
        return $this->projector;
    }

    /**
     * {@inheritDoc}
     */
    public function create(array $record): array
    {
        $stored = $this->inner->create($record);
        $sessionId = (string) ( $stored['session_id'] ?? ( $record['session_id'] ?? '' ) );

        if ('' !== $sessionId) {
            $this->projectAfterWrite($sessionId, 'create');
        }

        return $stored;
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $sessionId): ?array
    {
        return $this->inner->find($sessionId);
    }

    /**
     * {@inheritDoc}
     */
    public function update(string $sessionId, array $patch): ?array
    {
        $updated = $this->inner->update($sessionId, $patch);

        if (null !== $updated) {
            $this->projectAfterWrite($sessionId, 'update');
        }

        return $updated;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $sessionId): void
    {
        $snapshot = null;

        try {
            $snapshot = $this->inner->find($sessionId);
        } catch (\Throwable) {
            $snapshot = null;
        }

        $this->inner->delete($sessionId);

        if (null === $this->projector) {
            return;
        }

        try {
            $this->projector->forget($sessionId, $snapshot ?? array());
        } catch (\Throwable $error) {
            $this->report($sessionId, 'delete', $error);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function listForPrincipal(
        string $principalId,
        string $tenantId,
        ?string $cwd = null,
        ?string $cursor = null,
        int $limit = 50,
    ): array {
        return $this->inner->listForPrincipal($principalId, $tenantId, $cwd, $cursor, $limit);
    }

    /**
     * {@inheritDoc}
     */
    public function appendMessage(string $sessionId, array $message, int $maxMessages = 200): void
    {
        $this->inner->appendMessage($sessionId, $message, $maxMessages);
        $this->projectAfterWrite($sessionId, 'append');
    }

    /**
     * {@inheritDoc}
     */
    public function getHistory(string $sessionId): array
    {
        return $this->inner->getHistory($sessionId);
    }

    /**
     * {@inheritDoc}
     */
    public function setCancel(string $sessionId, bool $cancelled = true): void
    {
        $this->inner->setCancel($sessionId, $cancelled);
    }

    /**
     * {@inheritDoc}
     */
    public function isCancelled(string $sessionId): bool
    {
        return $this->inner->isCancelled($sessionId);
    }

    /**
     * {@inheritDoc}
     */
    public function markProjectionState(string $sessionId, string $state, int $at): void
    {
        if ($this->inner instanceof AcpProjectionStateInterface) {
            $this->inner->markProjectionState($sessionId, $state, $at);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function listUnprojected(int $limit, bool $includeSkipped = false): array
    {
        if ($this->inner instanceof AcpProjectionStateInterface) {
            return $this->inner->listUnprojected($limit, $includeSkipped);
        }

        return array();
    }

    /**
     * Reload the written session and project it; never throws.
     */
    private function projectAfterWrite(string $sessionId, string $operation): void
    {
        if (null === $this->projector) {
            return;
        }

        try {
            $session = $this->inner->find($sessionId);

            if (null === $session) {
                return;
            }

            $history = $this->inner->getHistory($sessionId);
            $state = $this->projector->project($session, $history);
            $normalised = AcpProjectionStateInterface::SKIPPED === $state
                ? AcpProjectionStateInterface::SKIPPED
                : AcpProjectionStateInterface::SYNCED;

            $this->markState($sessionId, $normalised);
        } catch (\Throwable $error) {
            $this->markState($sessionId, AcpProjectionStateInterface::FAILED);
            $this->report($sessionId, $operation, $error);
        }
    }

    /**
     * Mark projection state, swallowing store errors so callers never observe it.
     */
    private function markState(string $sessionId, string $state): void
    {
        if (! $this->inner instanceof AcpProjectionStateInterface) {
            return;
        }

        try {
            $this->inner->markProjectionState($sessionId, $state, \time());
        } catch (\Throwable) {
            // Projection state is an optimisation for reconciliation; never fail the turn.
        }
    }

    /**
     * Invoke the failure reporter with content-free fields.
     */
    private function report(string $sessionId, string $operation, \Throwable $error): void
    {
        if (null === $this->onFailure) {
            return;
        }

        try {
            ($this->onFailure)($sessionId, $operation, $error);
        } catch (\Throwable) {
            // A broken reporter must never break the primary operation.
        }
    }
}
