<?php

/**
 * Classifier contract: adds probability output to the estimator surface.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface ClassifierInterface extends EstimatorInterface
{
    /**
     * Class probabilities for each sample.
     *
     * Each row maps class label to probability and sums to 1 within
     * floating-point tolerance.
     *
     * @param list<array<string,float|int>> $samples Samples.
     *
     * @return list<array<string,float>>
     */
    public function predict_proba(array $samples): array;
}
