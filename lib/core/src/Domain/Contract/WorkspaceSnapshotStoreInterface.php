<?php

/**
 * Persistence for a CRM workspace's sections.
 *
 * `sections()` returns local records keyed by section and id; `persist()`
 * replaces them with the applied map and stores unknown sections for a future
 * version. The host owns storage (table, option, file).
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface WorkspaceSnapshotStoreInterface
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function sections(string $workspaceId): array;

    /**
     * @param array<string, array<string, mixed>> $sections Sections to persist.
     * @param array<string, mixed>                $unknown  Unknown sections, for `_unknown`.
     */
    public function persist(string $workspaceId, array $sections, array $unknown): void;
}
