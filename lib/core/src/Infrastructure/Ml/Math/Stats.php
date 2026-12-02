<?php

/**
 * Numerically stable statistics.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Ml\Math;

use InvalidArgumentException;

final class Stats
{
    /**
     * @param list<float|int> $values Values.
     */
    public static function mean(array $values): float
    {
        $count = count($values);
        if (0 === $count) {
            throw new InvalidArgumentException('Mean requires at least one value.');
        }

        $sum = 0.0;
        foreach ($values as $value) {
            $sum += (float) $value;
        }

        return $sum / $count;
    }

    /**
     * @param list<float|int> $values Values.
     */
    public static function variance(array $values, bool $sample = true): float
    {
        $count = count($values);
        if ($count < 2) {
            return 0.0;
        }

        $mean = self::mean($values);
        $sum  = 0.0;
        foreach ($values as $value) {
            $delta = (float) $value - $mean;
            $sum  += $delta * $delta;
        }

        $denominator = $sample ? $count - 1 : $count;

        return $sum / $denominator;
    }

    /**
     * @param list<float|int> $values Values.
     */
    public static function stddev(array $values, bool $sample = true): float
    {
        return sqrt(self::variance($values, $sample));
    }

    /**
     * @param list<float|int> $values Values.
     */
    public static function median(array $values): float
    {
        return self::quantile($values, 0.5);
    }

    /**
     * Linear-interpolation quantile.
     *
     * @param list<float|int> $values Values.
     */
    public static function quantile(array $values, float $q): float
    {
        $count = count($values);
        if (0 === $count) {
            throw new InvalidArgumentException('Quantile requires at least one value.');
        }

        if ($q < 0.0 || $q > 1.0) {
            throw new InvalidArgumentException('Quantile must be between 0 and 1.');
        }

        $sorted = array_map('floatval', $values);
        sort($sorted, SORT_NUMERIC);

        if (1 === $count) {
            return $sorted[0];
        }

        $position = $q * ($count - 1);
        $lower    = (int) floor($position);
        $upper    = (int) ceil($position);

        if ($lower === $upper) {
            return $sorted[$lower];
        }

        $weight = $position - $lower;

        return $sorted[$lower] * (1.0 - $weight) + $sorted[$upper] * $weight;
    }

    /**
     * Overflow-safe sigmoid.
     */
    public static function sigmoid(float $z): float
    {
        if ($z >= 0.0) {
            return 1.0 / (1.0 + exp(-$z));
        }

        $exp = exp($z);

        return $exp / (1.0 + $exp);
    }

    /**
     * Overflow-safe log(sum(exp(values))).
     *
     * @param list<float> $values Values.
     */
    public static function log_sum_exp(array $values): float
    {
        if ($values === array()) {
            return -INF;
        }

        $max = max($values);
        if (! is_finite($max)) {
            return $max;
        }

        $sum = 0.0;
        foreach ($values as $value) {
            $sum += exp($value - $max);
        }

        return $max + log($sum);
    }

    /**
     * @param list<float> $values Values.
     *
     * @return list<float>
     */
    public static function softmax(array $values): array
    {
        if ($values === array()) {
            return array();
        }

        $max   = max($values);
        $sum   = 0.0;
        $exps  = array();
        foreach ($values as $value) {
            $exp    = exp($value - $max);
            $exps[] = $exp;
            $sum   += $exp;
        }

        if (0.0 === $sum) {
            $uniform = 1.0 / count($values);

            return array_fill(0, count($values), $uniform);
        }

        $result = array();
        foreach ($exps as $value) {
            $result[] = $value / $sum;
        }

        return $result;
    }
}
