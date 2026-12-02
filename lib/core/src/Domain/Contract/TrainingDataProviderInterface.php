<?php

/**
 * Read-only training-data port.
 *
 * Providers return named-column rows plus the feature spec they satisfy.
 * Implementations must not write to the source.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

interface TrainingDataProviderInterface
{
    public function get_feature_spec(): FeatureSpec;

    /**
     * @return list<array<string,float|int|string|null>>
     */
    public function get_rows(int $limit = 10000, ?string $since = null): array;
}
