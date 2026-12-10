<?php

/**
 * In-memory DndStoreInterface for unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\DndStoreInterface;
use Nvoos\Core\Domain\Crm\DndState;

final class InMemoryDndStore implements DndStoreInterface
{
    /** @var array<int, DndState> */
    private array $rows = array();

    /** @var list<array{contact_id: int, state: DndState}> */
    public array $writes = array();

    public function get(int $contactId): ?DndState
    {
        return $this->rows[ $contactId ] ?? null;
    }

    public function save(int $contactId, DndState $state): DndState
    {
        $this->rows[ $contactId ]  = $state;
        $this->writes[]            = array('contact_id' => $contactId, 'state' => $state);

        return $state;
    }

    public function forget(int $contactId): void
    {
        unset($this->rows[ $contactId ]);
    }
}
