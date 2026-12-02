<?php

/**
 * Shared estimator contract for the classical ML engine.
 *
 * Every algorithm implements the same fit / predict / score surface so that
 * pipelines, evaluation, serialisation, and tools can treat estimators
 * uniformly. Samples are named-column maps rather than positional arrays so
 * that feature order cannot drift between fit and predict.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface EstimatorInterface
{
    /**
     * Fit the estimator.
     *
     * @param list<array<string,float|int>> $samples Training samples.
     * @param list<int|float|string>        $labels  Optional labels for supervised estimators.
     *
     * @return self
     */
    public function fit(array $samples, array $labels = array()): self;

    /**
     * Predict for each sample.
     *
     * @param list<array<string,float|int>> $samples Samples to predict.
     *
     * @return list<int|float|string>
     */
    public function predict(array $samples): array;

    /**
     * Score the estimator on a labelled set.
     *
     * Regressors return R², classifiers return accuracy, and clusterers
     * throw because they have no labels to score against.
     *
     * @param list<array<string,float|int>> $samples Samples.
     * @param list<int|float|string>        $labels  Ground truth.
     *
     * @return float
     */
    public function score(array $samples, array $labels): float;

    /**
     * Current hyperparameters.
     *
     * @return array<string,mixed>
     */
    public function get_params(): array;

    /**
     * Replace hyperparameters.
     *
     * @param array<string,mixed> $params Parameters.
     *
     * @return self
     */
    public function set_params(array $params): self;

    /**
     * Whether fit() has completed.
     *
     * @return bool
     */
    public function is_fitted(): bool;
}
