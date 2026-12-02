<?php

/**
 * Optional metric sink port for predictions and realised performance.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface MetricSinkInterface
{
    /**
     * @param array<string,float|int> $context Metric context.
     */
    public function record(string $metric_id, float $value, array $context = array()): void;
}
