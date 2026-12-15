<?php

/**
 * Delegating AcpSessionStoreInterface without the projection-state capability.
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;

final class NonProjectionAcpSessionStore implements AcpSessionStoreInterface
{
    public function __construct(private readonly AcpSessionStoreInterface $inner)
    {
    }

    public function create(array $record): array
    {
        return $this->inner->create($record);
    }

    public function find(string $sessionId): ?array
    {
        return $this->inner->find($sessionId);
    }

    public function update(string $sessionId, array $patch): ?array
    {
        return $this->inner->update($sessionId, $patch);
    }

    public function delete(string $sessionId): void
    {
        $this->inner->delete($sessionId);
    }

    public function listForPrincipal(
        string $principalId,
        string $tenantId,
        ?string $cwd = null,
        ?string $cursor = null,
        int $limit = 50,
    ): array {
        return $this->inner->listForPrincipal($principalId, $tenantId, $cwd, $cursor, $limit);
    }

    public function appendMessage(string $sessionId, array $message, int $maxMessages = 200): void
    {
        $this->inner->appendMessage($sessionId, $message, $maxMessages);
    }

    public function getHistory(string $sessionId): array
    {
        return $this->inner->getHistory($sessionId);
    }

    public function setCancel(string $sessionId, bool $cancelled = true): void
    {
        $this->inner->setCancel($sessionId, $cancelled);
    }

    public function isCancelled(string $sessionId): bool
    {
        return $this->inner->isCancelled($sessionId);
    }
}
