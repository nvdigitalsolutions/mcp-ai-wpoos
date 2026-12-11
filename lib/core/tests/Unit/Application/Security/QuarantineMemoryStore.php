<?php

/**
 * In-memory quarantine store for the registry tests.
 *
 * Kept in its own file because the package standard requires one class per
 * file (PSR1.Classes.ClassDeclaration.MultipleClasses).
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Security;

use Nvoos\Core\Domain\Contract\QuarantineStoreInterface;
use Nvoos\Core\Domain\ValueObject\QuarantineRecord;

/**
 * @internal Test double.
 */
final class QuarantineMemoryStore implements QuarantineStoreInterface
{
    /** @var array<string, QuarantineRecord> */
    private array $records = array();

    public function find(string $principal): ?QuarantineRecord
    {
        return $this->records[ $principal ] ?? null;
    }

    public function save(QuarantineRecord $record): void
    {
        $this->records[ $record->principal ] = $record;
    }

    public function delete(string $principal): void
    {
        unset($this->records[ $principal ]);
    }

    public function all(): array
    {
        return array_values($this->records);
    }
}
