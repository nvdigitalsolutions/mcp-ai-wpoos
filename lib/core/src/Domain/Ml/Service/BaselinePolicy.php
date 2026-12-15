<?php

/**
 * Model baseline policy.
 *
 * Fits a deliberately simple reference model on the same training split and
 * scores it on the same holdout, so a candidate's metrics can be read against
 * something other than a clean-holdout number with no context. The baseline
 * is a *model*, not the trivial majority/mean predictor: the trivial baseline
 * stays where it was and answers "did we beat guessing?", while this one
 * answers "did we beat the simplest model that uses the same features?".
 *
 * The class does not fit anything itself. It chooses the algorithm and hands
 * it to the caller's evaluator, because row extraction, estimator construction,
 * and metric computation already live in the ML service and duplicating them
 * here would guarantee they drift.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Throwable;

final class BaselinePolicy
{
    public const CLASSIFICATION_ALGORITHM = 'logistic_regression';

    public const REGRESSION_ALGORITHM = 'linear_regression';

    public function algorithm(bool $classifier): string
    {
        return $classifier ? self::CLASSIFICATION_ALGORITHM : self::REGRESSION_ALGORITHM;
    }

    /**
     * Fit and score the baseline, then compare the candidate with it.
     *
     * @param array<string,float|int|null> $candidate_metrics Candidate holdout metrics.
     * @param callable(string): array<string,float|int|null> $evaluate
     *        Receives the algorithm key and returns the baseline's holdout
     *        metrics.
     * @param string                       $primary_metric    Optional metric override.
     *
     * @return array{
     *     algorithm:string,
     *     baseline_metrics:array<string,float|int|null>,
     *     candidate_delta:array<string,float>,
     *     primary_metric:string,
     *     gain:float|null,
     *     error:string|null
     * }
     */
    public function run(
        array $candidate_metrics,
        callable $evaluate,
        bool $classifier,
        string $primary_metric = ''
    ): array {
        $algorithm = $this->algorithm($classifier);

        try {
            $baseline = self::numericMap($evaluate($algorithm));
        } catch (Throwable $exception) {
            return array(
                'algorithm'        => $algorithm,
                'baseline_metrics' => array(),
                'candidate_delta'  => array(),
                'primary_metric'   => $primary_metric,
                'gain'             => null,
                'error'            => 'baseline_failed',
            );
        }

        $candidate_delta = array();
        foreach ($baseline as $metric => $value) {
            if (! array_key_exists($metric, $candidate_metrics)) {
                continue;
            }

            $candidate = $candidate_metrics[$metric];
            if ((! is_int($value) && ! is_float($value)) || (! is_int($candidate) && ! is_float($candidate))) {
                continue;
            }

            // Positive gain = the candidate is better, whichever direction the
            // metric runs in.
            $candidate_delta[$metric] = round(
                MetricDirection::gain($metric, (float) $value, (float) $candidate),
                12
            );
        }

        $primary = $this->resolvePrimaryMetric($primary_metric, $candidate_delta);

        return array(
            'algorithm'        => $algorithm,
            'baseline_metrics' => $baseline,
            'candidate_delta'  => $candidate_delta,
            'primary_metric'   => $primary,
            'gain'             => '' !== $primary && array_key_exists($primary, $candidate_delta)
                ? $candidate_delta[$primary]
                : null,
            'error'            => null,
        );
    }

    /**
     * @param array<string,float> $candidate_delta Comparable deltas.
     */
    private function resolvePrimaryMetric(string $requested, array $candidate_delta): string
    {
        if ('' !== $requested && array_key_exists($requested, $candidate_delta)) {
            return $requested;
        }

        foreach (array('accuracy', 'r2', 'silhouette', 'f1', 'rmse', 'mae') as $candidate) {
            if (array_key_exists($candidate, $candidate_delta)) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * @param array<mixed> $values Candidate metric map.
     *
     * @return array<string,float|int|null>
     */
    private static function numericMap(array $values): array
    {
        $result = array();
        foreach ($values as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if ($value === null || is_int($value) || is_float($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
