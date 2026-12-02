<?php

/**
 * Regression metrics.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use InvalidArgumentException;

final class RegressionMetrics
{
    /**
     * @param list<float|int> $actual    Actual values.
     * @param list<float|int> $predicted Predicted values.
     */
    public static function mae(array $actual, array $predicted): float
    {
        self::validate($actual, $predicted);

        $sum = 0.0;
        foreach ($actual as $index => $value) {
            $sum += abs((float) $value - (float) $predicted[$index]);
        }

        return $sum / count($actual);
    }

    /**
     * @param list<float|int> $actual    Actual values.
     * @param list<float|int> $predicted Predicted values.
     */
    public static function mse(array $actual, array $predicted): float
    {
        self::validate($actual, $predicted);

        $sum = 0.0;
        foreach ($actual as $index => $value) {
            $delta = (float) $value - (float) $predicted[$index];
            $sum  += $delta * $delta;
        }

        return $sum / count($actual);
    }

    /**
     * @param list<float|int> $actual    Actual values.
     * @param list<float|int> $predicted Predicted values.
     */
    public static function rmse(array $actual, array $predicted): float
    {
        return sqrt(self::mse($actual, $predicted));
    }

    /**
     * @param list<float|int> $actual    Actual values.
     * @param list<float|int> $predicted Predicted values.
     */
    public static function r2(array $actual, array $predicted): float
    {
        self::validate($actual, $predicted);

        $count = count($actual);
        $sum   = 0.0;
        foreach ($actual as $value) {
            $sum += (float) $value;
        }
        $mean = $sum / $count;

        $total = 0.0;
        $residual = 0.0;
        foreach ($actual as $index => $value) {
            $delta     = (float) $value - $mean;
            $total    += $delta * $delta;
            $error     = (float) $value - (float) $predicted[$index];
            $residual += $error * $error;
        }

        if ($total <= 0.0) {
            return 0.0;
        }

        return 1.0 - ($residual / $total);
    }

    /**
     * @param list<float|int> $actual    Actual values.
     * @param list<float|int> $predicted Predicted values.
     */
    public static function mape(array $actual, array $predicted): ?float
    {
        self::validate($actual, $predicted);

        $sum = 0.0;
        foreach ($actual as $index => $value) {
            if (0.0 === (float) $value) {
                return null;
            }
            $sum += abs(((float) $value - (float) $predicted[$index]) / (float) $value);
        }

        return ($sum / count($actual)) * 100.0;
    }

    /**
     * @param list<float|int> $actual    Actual values.
     * @param list<float|int> $predicted Predicted values.
     */
    private static function validate(array $actual, array $predicted): void
    {
        if ($actual === array() || count($actual) !== count($predicted)) {
            throw new InvalidArgumentException('Actual and predicted values must be non-empty and equal length.');
        }
    }
}
