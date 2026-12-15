<?php

/**
 * Page-Hinkley drift detector.
 *
 * Detects a persistent **increase** in the mean of an ordered signal — an
 * error rate, a latency series, a rolling accuracy. It accumulates the
 * deviation from the baseline in excess of `delta` and tracks how far that
 * accumulation has risen above its own running minimum; when that rise passes
 * `lambda`, a change is reported.
 *
 * The two-sided form is deliberately not implemented: a drop in an error
 * signal is an improvement, and a detector that fires on improvements trains
 * operators to ignore it. To watch a metric where lower is worse, negate the
 * signal.
 *
 * Parameters and defaults:
 *
 *  - `delta` (0.005) — magnitude of change to ignore. Larger values absorb
 *    noise at the cost of sensitivity to small persistent shifts.
 *  - `lambda` (5.0) — detection threshold on the cumulative statistic.
 *  - `alpha` (none) — optional false-alarm bound. When supplied **and**
 *    `lambda` is not, the threshold becomes `-ln(alpha)`: alpha = 0.01 gives
 *    4.61, alpha = 0.001 gives 6.91. An explicit `lambda` always wins, because
 *    an operator who names a number means it.
 *  - `warmup` (30) — how many leading observations establish the baseline when
 *    no reference signal is supplied.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service\Drift;

final class PageHinkleyDriftDetector implements DriftDetectorInterface
{
    public const NAME = 'page_hinkley';

    public const DEFAULT_DELTA = 0.005;

    public const DEFAULT_LAMBDA = 5.0;

    public const DEFAULT_WARMUP = 30;

    public function name(): string
    {
        return self::NAME;
    }

    public function detect(DriftRequest $request): DriftSignal
    {
        $dropped = 0;
        $signal  = self::numericSignal($request->currentSignal, $dropped);
        $n       = count($signal);

        if ($n < 2) {
            return DriftSignal::noSignal(self::NAME, 'no_signal');
        }

        $delta = $request->floatThreshold('delta', self::DEFAULT_DELTA);
        if ($delta < 0.0) {
            $delta = self::DEFAULT_DELTA;
        }

        $lambda = $this->resolveLambda($request);

        $warmup = (int) $request->floatThreshold('warmup', (float) self::DEFAULT_WARMUP);
        $warmup = max(1, min($n, $warmup));

        $reference = self::numericSignal($request->referenceSignal, $dropped);
        if ($reference !== array()) {
            $baseline = array_sum($reference) / count($reference);
        } else {
            $baseline = array_sum(array_slice($signal, 0, $warmup)) / $warmup;
        }

        $sum          = 0.0;
        $min          = 0.0;
        $min_index    = 0;
        $max_stat     = 0.0;
        $change_index = null;
        $change_point = null;

        foreach ($signal as $index => $value) {
            $sum += $value - $baseline - $delta;

            if ($sum < $min) {
                $min       = $sum;
                $min_index = $index;
            }

            $statistic = $sum - $min;
            if ($statistic > $max_stat) {
                $max_stat = $statistic;
            }

            // Only the first crossing is reported: after that the statistic
            // has already done its job, and a later, larger crossing is the
            // same change, not a new one.
            if (null === $change_index && $statistic > $lambda) {
                $change_index = $index;
                $change_point = $min_index;
            }
        }

        $detected = null !== $change_index;

        return new DriftSignal(
            self::NAME,
            $detected,
            round($max_stat, 12),
            $lambda,
            $detected ? DriftSignal::SEVERITY_SIGNIFICANT : DriftSignal::SEVERITY_STABLE,
            array(),
            array(
                'baseline'             => round($baseline, 12),
                'delta'                => $delta,
                'lambda'               => $lambda,
                'warmup'               => $warmup,
                'samples'              => $n,
                'change_index'         => $change_index,
                'change_point'         => $change_point,
                'direction'            => 'increase',
                'reference_signal_used' => $reference !== array(),
                'dropped'              => $dropped,
            )
        );
    }

    /**
     * Resolve the detection threshold.
     *
     * Precedence: explicit `lambda`, then the `alpha` bound, then the default.
     */
    private function resolveLambda(DriftRequest $request): float
    {
        if (null !== $request->threshold('lambda')) {
            $lambda = $request->floatThreshold('lambda', self::DEFAULT_LAMBDA);

            return $lambda > 0.0 ? $lambda : self::DEFAULT_LAMBDA;
        }

        $alpha = $request->floatThreshold('alpha', 0.0);
        if ($alpha > 0.0 && $alpha < 1.0) {
            return -log($alpha);
        }

        return self::DEFAULT_LAMBDA;
    }

    /**
     * @param list<mixed> $values  Candidate signal.
     * @param int         $dropped Incremented for every non-numeric value.
     *
     * @return list<float>
     */
    private static function numericSignal(array $values, int &$dropped): array
    {
        $signal = array();
        foreach ($values as $value) {
            if (is_int($value) || is_float($value)) {
                $signal[] = (float) $value;
                continue;
            }

            if (is_numeric($value)) {
                $signal[] = (float) $value;
                continue;
            }

            ++$dropped;
        }

        return $signal;
    }
}
