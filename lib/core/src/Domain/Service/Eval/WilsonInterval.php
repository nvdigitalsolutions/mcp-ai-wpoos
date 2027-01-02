<?php

/**
 * Wilson score interval for a binomial proportion.
 *
 * A pass rate without an interval invites the wrong conclusion: 9/10 and 90/100
 * are the same point estimate and very different evidence. The Wilson interval
 * is the standard choice for small samples because it stays inside [0, 1] and
 * behaves sensibly at the boundaries, unlike the normal approximation.
 *
 * Decision D5 uses this in the provider matrix: every per-target pass rate is
 * reported with its interval, and a baseline comparison is only called a
 * regression when the point estimate moves in the wrong direction. Interval
 * overlap is exposed separately so a caller can say "not distinguishable"
 * instead of claiming a winner from noise.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Domain\Service\Eval;

final class WilsonInterval
{
    /**
     * Two-sided 95% normal quantile.
     */
    public const DEFAULT_Z = 1.96;

    /**
     * Compute the Wilson score interval for `$successes` out of `$total`.
     *
     * An empty sample returns `[0.0, 1.0]` with an estimate of `0.0`: the
     * only honest interval for "no observations". Callers should report the
     * sample size alongside the interval rather than reading the point
     * estimate on its own.
     *
     * @param int   $successes Number of successes (0..$total).
     * @param int   $total     Number of trials (0..).
     * @param float $z         Two-sided normal quantile (default 1.96).
     *
     * @return array{low: float, high: float, estimate: float}
     *
     * @throws \InvalidArgumentException When the counts or the quantile are invalid.
     */
    public static function score(int $successes, int $total, float $z = self::DEFAULT_Z): array
    {
        if ($successes < 0 || $total < 0) {
            throw new \InvalidArgumentException('Successes and total cannot be negative.');
        }

        if ($successes > $total) {
            throw new \InvalidArgumentException('Successes cannot exceed the total.');
        }

        if (! \is_finite($z) || $z <= 0.0) {
            throw new \InvalidArgumentException('The normal quantile must be a positive finite number.');
        }

        if (0 === $total) {
            return array(
                'low'      => 0.0,
                'high'     => 1.0,
                'estimate' => 0.0,
            );
        }

        $p          = (float) ( $successes / $total );
        $z_squared  = $z * $z;
        $denominator = 1.0 + ($z_squared / $total);
        $centre      = ($p + ($z_squared / (2.0 * $total))) / $denominator;
        $margin      = ($z / $denominator) * \sqrt(
            (($p * (1.0 - $p)) / $total) + ($z_squared / (4.0 * $total * $total))
        );

        return array(
            'low'      => \max(0.0, $centre - $margin),
            'high'     => \min(1.0, $centre + $margin),
            'estimate' => $p,
        );
    }

    /**
     * Whether two intervals overlap.
     *
     * Overlap means the data does not distinguish the two rates at the chosen
     * confidence level. Non-overlap is suggestive, not proof: the intervals are
     * marginal, not a paired test.
     *
     * @param array{low: float, high: float} $first  First interval.
     * @param array{low: float, high: float} $second Second interval.
     */
    public static function overlaps(array $first, array $second): bool
    {
        return $first['low'] <= $second['high'] && $second['low'] <= $first['high'];
    }
}
