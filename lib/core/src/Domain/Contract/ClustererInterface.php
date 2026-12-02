<?php

/**
 * Clusterer contract: assignments plus the diagnostics callers need to judge
 * whether a clustering is meaningful.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface ClustererInterface extends EstimatorInterface
{
    /**
     * Cluster assignment for each sample.
     *
     * @param list<array<string,float|int>> $samples Samples.
     *
     * @return list<int>
     */
    public function predict(array $samples): array;

    /**
     * Cluster centroids keyed by feature name.
     *
     * @return list<array<string,float>>
     */
    public function get_centroids(): array;

    /**
     * Within-cluster sum of squares for the fitted solution.
     *
     * @return float
     */
    public function get_inertia(): float;
}
