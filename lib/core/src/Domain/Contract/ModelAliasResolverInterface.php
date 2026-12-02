<?php

/**
 * Optional alias-resolution port for model stores.
 *
 * A store that supports aliases (candidate, shadow, champion) implements this
 * in addition to ModelStoreInterface so the service can resolve a symbolic
 * name without knowing the platform.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface ModelAliasResolverInterface
{
    public function resolveAlias(string $alias): ?string;
}
