<?php

/**
 * Metric direction and delta arithmetic.
 *
 * One rule shared by the degradation suite, the metric-baseline comparison,
 * and the promotion gate: a **positive adverse delta means the model got
 * worse**, and a **positive gain means it got better**. Two components using
 * opposite sign conventions is exactly how a "better" model gets promoted.
 *
 * Direction defaults from the metric name. The explicit list covers the
 * metrics this engine emits; the pattern catches prefixed variants such as
 * `val_loss` or `test_rmse`. Anything unrecognised is treated as
 * higher-is-better, which is the common case for quality scores.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

final class MetricDirection
{
    public const HIGHER_IS_BETTER = 'higher';
    public const LOWER_IS_BETTER  = 'lower';

    /** @var list<string> */
    public const ERROR_METRICS = array(
        'log_loss',
        'logloss',
        'brier',
        'brier_score',
        'mae',
        'mse',
        'rmse',
        'mape',
        'error',
        'inertia',
    );

    /**
     * Resolve the direction for a metric name.
     */
    public static function for(string $metric): string
    {
        $metric = strtolower(trim($metric));

        if (in_array($metric, self::ERROR_METRICS, true)) {
            return self::LOWER_IS_BETTER;
        }

        if (
            preg_match(
                '/(?<![a-z])(?:log_?loss|brier(?:_score)?|mae|mse|rmse|mape|error|inertia)(?![a-z])/',
                $metric
            )
        ) {
            return self::LOWER_IS_BETTER;
        }

        return self::HIGHER_IS_BETTER;
    }

    public static function isLowerBetter(string $metric): bool
    {
        return self::LOWER_IS_BETTER === self::for($metric);
    }

    /**
     * Adverse change between a reference and a current value.
     *
     * Positive means the current value is worse than the reference.
     */
    public static function adverseDelta(string $metric, float $reference, float $current): float
    {
        return self::isLowerBetter($metric)
            ? $current - $reference
            : $reference - $current;
    }

    /**
     * Improvement between a reference and a current value.
     *
     * Positive means the current value is better than the reference.
     */
    public static function gain(string $metric, float $reference, float $current): float
    {
        return -self::adverseDelta($metric, $reference, $current);
    }
}
