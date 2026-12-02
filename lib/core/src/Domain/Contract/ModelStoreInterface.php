<?php

/**
 * Persistence port for model artifacts.
 *
 * Implementations live in platform adapters; lib/core never touches a
 * database, option, or custom post type.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;

interface ModelStoreInterface
{
    public function save(ModelArtifact $artifact): ModelArtifact;

    public function load(string $id): ?ModelArtifact;

    /**
     * @return list<ModelArtifact>
     */
    public function list(string $algorithm = '', int $limit = 50): array;

    public function promote(string $id, string $alias): ModelArtifact;

    public function delete(string $id, bool $force = false): bool;
}
