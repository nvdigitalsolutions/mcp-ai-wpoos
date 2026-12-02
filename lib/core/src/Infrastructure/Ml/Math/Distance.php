<?php

/**
 * Distance metrics.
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

final class Distance
{
    /**
     * @param array<string,float|int> $a First point.
     * @param array<string,float|int> $b Second point.
     */
    public static function euclidean(array $a, array $b): float
    {
        return sqrt(self::squared_euclidean($a, $b));
    }

    /**
     * @param array<string,float|int> $a First point.
     * @param array<string,float|int> $b Second point.
     */
    public static function squared_euclidean(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $key => $value) {
            if (! array_key_exists($key, $b)) {
                throw new InvalidArgumentException('Distance points must share feature keys.');
            }

            $delta = (float) $value - (float) $b[$key];
            $sum  += $delta * $delta;
        }

        return $sum;
    }

    /**
     * @param array<string,float|int> $a First point.
     * @param array<string,float|int> $b Second point.
     */
    public static function manhattan(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $key => $value) {
            if (! array_key_exists($key, $b)) {
                throw new InvalidArgumentException('Distance points must share feature keys.');
            }

            $sum += abs((float) $value - (float) $b[$key]);
        }

        return $sum;
    }

    /**
     * @param array<string,float|int> $a First point.
     * @param array<string,float|int> $b Second point.
     */
    public static function cosine(array $a, array $b): float
    {
        $dot     = 0.0;
        $norm_a  = 0.0;
        $norm_b  = 0.0;

        foreach ($a as $key => $value) {
            if (! array_key_exists($key, $b)) {
                throw new InvalidArgumentException('Distance points must share feature keys.');
            }

            $left   = (float) $value;
            $right  = (float) $b[$key];
            $dot   += $left * $right;
            $norm_a += $left * $left;
            $norm_b += $right * $right;
        }

        if (0.0 === $norm_a || 0.0 === $norm_b) {
            return 1.0;
        }

        return 1.0 - ($dot / (sqrt($norm_a) * sqrt($norm_b)));
    }

    /**
     * @param array<string,float|int> $a First point.
     * @param array<string,float|int> $b Second point.
     */
    public static function minkowski(array $a, array $b, float $p = 3.0): float
    {
        if ($p <= 0.0) {
            throw new InvalidArgumentException('Minkowski p must be > 0.');
        }

        $sum = 0.0;
        foreach ($a as $key => $value) {
            if (! array_key_exists($key, $b)) {
                throw new InvalidArgumentException('Distance points must share feature keys.');
            }

            $sum += ((float) abs((float) $value - (float) $b[$key])) ** $p;
        }

        return $sum ** (1.0 / $p);
    }
}
