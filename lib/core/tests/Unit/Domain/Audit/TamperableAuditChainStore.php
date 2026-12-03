<?php

/**
 * Chain store that exposes its events so a test can tamper with one.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Audit;

use Nvoos\Core\Domain\Contract\AuditChainStoreInterface;

/**
 * @internal Test double.
 */
final class TamperableAuditChainStore implements AuditChainStoreInterface
{
    /**
     * @var list<array<string, mixed>>
     */
    public array $events = array();

    public function tail(int $limit): array
    {
        if ($limit < 1) {
            return array();
        }

        return \array_values(\array_slice($this->events, -$limit));
    }

    public function append(array $event): void
    {
        $this->events[] = $event;
    }
}
