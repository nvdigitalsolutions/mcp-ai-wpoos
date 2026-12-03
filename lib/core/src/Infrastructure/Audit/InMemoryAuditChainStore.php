<?php

/**
 * In-process audit chain store.
 *
 * For tests, demos, and single-request chains. It is intentionally not a
 * durable store: process exit drops the chain. Its value is that the chain
 * service can be exercised without a database while still going through the
 * same port a host adapter implements.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Audit;

use Nvoos\Core\Domain\Contract\AuditChainStoreInterface;

final class InMemoryAuditChainStore implements AuditChainStoreInterface
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $events = array();

    /**
     * {@inheritDoc}
     */
    public function tail(int $limit): array
    {
        if ($limit < 1) {
            return array();
        }

        return \array_values(\array_slice($this->events, -$limit));
    }

    /**
     * {@inheritDoc}
     */
    public function append(array $event): void
    {
        $this->events[] = $event;
    }

    /**
     * Every stored event, in sequence order.
     *
     * A copy: mutating the result does not tamper with the store.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->events;
    }
}
