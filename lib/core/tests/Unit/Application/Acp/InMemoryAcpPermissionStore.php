<?php

/**
 * In-memory AcpPermissionStoreInterface for unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface;

final class InMemoryAcpPermissionStore implements AcpPermissionStoreInterface
{
    /** @var array<string, array{state: string, request: array<string, mixed>, outcome?: array<string, mixed>}> */
    public array $requests = array();

    /** @var list<array{sessionId: string, requestId: string, request: array<string, mixed>}> */
    public array $emitted = array();

    public function open(string $sessionId, string $requestId, array $request, int $ttlSeconds = 180): void
    {
        $this->requests[ $this->key($sessionId, $requestId) ] = array(
            'state'   => 'pending',
            'request' => $request,
        );
    }

    public function answer(string $sessionId, string $requestId, array $outcome): bool
    {
        $key = $this->key($sessionId, $requestId);

        if (! isset($this->requests[ $key ]) || 'pending' !== $this->requests[ $key ]['state']) {
            return false;
        }

        $this->requests[ $key ]['state']   = 'answered';
        $this->requests[ $key ]['outcome'] = $outcome;

        return true;
    }

    public function status(string $sessionId, string $requestId): ?array
    {
        return $this->requests[ $this->key($sessionId, $requestId) ] ?? null;
    }

    public function close(string $sessionId, string $requestId): void
    {
        unset($this->requests[ $this->key($sessionId, $requestId) ]);
    }

    private function key(string $sessionId, string $requestId): string
    {
        return $sessionId . '|' . $requestId;
    }
}
