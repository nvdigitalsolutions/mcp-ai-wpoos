<?php

/**
 * Regressor contract: numeric predictions.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface RegressorInterface extends EstimatorInterface
{
    /**
     * Numeric prediction for each sample.
     *
     * @param list<array<string,float|int>> $samples Samples.
     *
     * @return list<float>
     */
    public function predict(array $samples): array;
}
