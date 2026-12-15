<?php

/**
 * In-memory WorkspaceSnapshotStoreInterface for unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\WorkspaceSnapshotStoreInterface;

final class InMemoryWorkspaceSnapshotStore implements WorkspaceSnapshotStoreInterface
{
    /** @var array<string, array<string, array<string, mixed>>> */
    public array $sectionsByWorkspace = array();

    /** @var array<string, array<string, mixed>> */
    public array $unknownByWorkspace = array();

    public int $persists = 0;

    public function sections(string $workspaceId): array
    {
        return $this->sectionsByWorkspace[ $workspaceId ] ?? array();
    }

    public function persist(string $workspaceId, array $sections, array $unknown): void
    {
        $this->sectionsByWorkspace[ $workspaceId ] = $sections;
        $this->unknownByWorkspace[ $workspaceId ]  = $unknown;
        ++$this->persists;
    }
}
