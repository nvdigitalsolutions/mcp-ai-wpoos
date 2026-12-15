<?php

/**
 * An in-memory agent-memory store for tool tests.
 *
 * Records exactly what `store()` received so a test can assert the wing, room,
 * tier, importance, TTL and metadata the tool built, and can refuse on demand
 * so the failure branch is testable.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\MemoryStoreInterface;

final class InMemoryMemoryStore implements MemoryStoreInterface
{
    /** @var list<array<string, mixed>> */
    public array $records = array();

    public bool $refuse = false;

    public int $nextId = 1;

    public function store(array $record): array
    {
        if ($this->refuse) {
            return array('success' => false, 'error' => 'The store refused the record.');
        }

        $this->records[] = $record;

        return array('success' => true, 'memory_id' => 'mem-' . $this->nextId++);
    }

    public function get(string $memoryId): array
    {
        return array('found' => false);
    }

    public function update(string $memoryId, array $patch): array
    {
        return array('success' => true);
    }

    public function delete(string $memoryId): array
    {
        return array('success' => true);
    }

    public function search(string $query, array $filters = array(), int $limit = 10): array
    {
        return array();
    }

    public function listByAgent(string $agentId, array $filters = array(), int $limit = 50, int $offset = 0): array
    {
        return array('memories' => array(), 'total' => 0);
    }
}
