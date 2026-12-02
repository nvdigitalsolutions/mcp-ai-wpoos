<?php

/**
 * Preprocessing + estimator pipeline.
 *
 * Transformers are fitted on the training set and reused for prediction; the
 * pipeline never re-fits a transformer during predict.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Nvoos\Core\Domain\Contract\EstimatorInterface;
use Nvoos\Core\Domain\Ml\Exception\EstimatorNotFittedException;

final class Pipeline implements EstimatorInterface
{
    /** @var list<TransformerInterface> */
    private array $transformers;

    private ?EstimatorInterface $estimator;

    private bool $fitted = false;

    /**
     * @param list<TransformerInterface> $transformers Transformers.
     */
    public function __construct(array $transformers = array(), ?EstimatorInterface $estimator = null)
    {
        $this->transformers = array_values($transformers);
        $this->estimator    = $estimator;
    }

    public function fit(array $samples, array $labels = array()): self
    {
        $transformed = $samples;
        foreach ($this->transformers as $transformer) {
            $transformed = $transformer->fit_transform($transformed);
        }

        if ($this->estimator !== null) {
            $this->estimator->fit($transformed, $labels);
        }

        $this->fitted = true;

        return $this;
    }

    public function predict(array $samples): array
    {
        if (! $this->fitted || $this->estimator === null) {
            throw new EstimatorNotFittedException('Pipeline has not been fitted.');
        }

        return $this->estimator->predict($this->transform($samples));
    }

    public function score(array $samples, array $labels): float
    {
        if (! $this->fitted || $this->estimator === null) {
            throw new EstimatorNotFittedException('Pipeline has not been fitted.');
        }

        return $this->estimator->score($this->transform($samples), $labels);
    }

    /** @return array<string,mixed> */
    public function get_params(): array
    {
        return $this->estimator !== null ? $this->estimator->get_params() : array();
    }

    public function set_params(array $params): self
    {
        if ($this->estimator !== null) {
            $this->estimator->set_params($params);
        }

        return $this;
    }

    public function is_fitted(): bool
    {
        return $this->fitted;
    }

    /**
     * @param list<array<string,mixed>> $samples Samples.
     *
     * @return list<array<string,mixed>>
     */
    public function transform(array $samples): array
    {
        $transformed = $samples;
        foreach ($this->transformers as $transformer) {
            $transformed = $transformer->transform($transformed);
        }

        return $transformed;
    }
}
