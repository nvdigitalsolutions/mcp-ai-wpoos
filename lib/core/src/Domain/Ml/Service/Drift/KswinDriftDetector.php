<?php

/**
 * Windowed two-sample Kolmogorov–Smirnov drift detector (KSWIN).
 *
 * Compares the most recent `window` observations of each numeric feature
 * against the reference window. The statistic is the two-sample KS distance;
 * the threshold is the asymptotic critical value
 * `c(alpha) * sqrt((n + m) / (n * m))`, with `c(alpha) = sqrt(-0.5 * ln(alpha / 2))`
 * for a two-sided test. That approximation assumes large samples; the minimum
 * window of 30 keeps it in the range where it is usable, and it is deliberately
 * conservative rather than exact.
 *
 * Categorical features are skipped with a warning in v1: a KS test has no
 * meaning on unordered categories, and pretending otherwise would produce a
 * number without a distribution behind it.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service\Drift;

final class KswinDriftDetector implements DriftDetectorInterface
{
    public const NAME = 'kswin';

    public const MIN_WINDOW = 30;

    public const MAX_WINDOW = 1000;

    public const DEFAULT_WINDOW = 500;

    public const DEFAULT_ALPHA = 0.05;

    public function name(): string
    {
        return self::NAME;
    }

    public function detect(DriftRequest $request): DriftSignal
    {
        if ($request->featureSpec === null || ! $request->hasRows()) {
            return DriftSignal::noSignal(self::NAME, 'missing_rows');
        }

        $spec    = $request->featureSpec;
        $types   = $spec->types();
        $window  = $this->resolveWindow($request);
        $alpha   = $this->resolveAlpha($request);
        $critical = self::criticalValue($alpha);

        $features   = array();
        $warnings   = array();
        $detected   = false;
        $max_stat   = null;
        $max_thresh = null;
        $max_name   = null;
        $usable     = 0;

        foreach ($spec->names() as $name) {
            $reference = self::numericValues(self::column($request->referenceRows, $name));
            $current   = self::numericValues(self::column($request->currentRows, $name));
            $declared  = $types[$name] ?? '';

            if ('categorical' === $declared || ('' === $declared && (null === $reference || null === $current))) {
                $warnings[] = 'kswin_categorical_skipped:' . $name;
                $features[$name] = array(
                    'type'      => 'categorical',
                    'statistic' => null,
                    'threshold' => null,
                    'detected'  => false,
                );
                continue;
            }

            if (null === $reference || null === $current) {
                $warnings[] = 'kswin_non_numeric_values:' . $name;
                $features[$name] = array(
                    'type'      => 'numeric',
                    'statistic' => null,
                    'threshold' => null,
                    'detected'  => false,
                );
                continue;
            }

            $reference = array_slice($reference, -$window);
            $current   = array_slice($current, -$window);

            $n = count($reference);
            $m = count($current);

            if ($n < self::MIN_WINDOW || $m < self::MIN_WINDOW) {
                $warnings[] = 'kswin_insufficient_samples:' . $name;
                $features[$name] = array(
                    'type'              => 'numeric',
                    'statistic'         => null,
                    'threshold'         => null,
                    'detected'          => false,
                    'reference_samples' => $n,
                    'current_samples'   => $m,
                );
                continue;
            }

            $statistic = self::ks($reference, $current);
            $threshold = $critical * sqrt(($n + $m) / ($n * $m));
            $feature_detected = $statistic > $threshold;

            $features[$name] = array(
                'type'              => 'numeric',
                'statistic'         => round($statistic, 12),
                'threshold'         => round($threshold, 12),
                'detected'          => $feature_detected,
                'reference_samples' => $n,
                'current_samples'   => $m,
            );

            ++$usable;

            if ($feature_detected) {
                $detected = true;
            }

            if (null === $max_stat || $statistic > $max_stat) {
                $max_stat   = $statistic;
                $max_thresh = $threshold;
                $max_name   = $name;
            }
        }

        if (0 === $usable) {
            return new DriftSignal(
                self::NAME,
                false,
                null,
                null,
                DriftSignal::SEVERITY_STABLE,
                $features,
                array(
                    'reason'      => 'no_numeric_features',
                    'window'      => $window,
                    'alpha'       => $alpha,
                    'critical'    => $critical,
                    'warnings'    => $warnings,
                )
            );
        }

        return new DriftSignal(
            self::NAME,
            $detected,
            null !== $max_stat ? round($max_stat, 12) : null,
            null !== $max_thresh ? round($max_thresh, 12) : null,
            $detected ? DriftSignal::SEVERITY_SIGNIFICANT : DriftSignal::SEVERITY_STABLE,
            $features,
            array(
                'window'      => $window,
                'alpha'       => $alpha,
                'critical'    => $critical,
                'max_feature' => $max_name,
                'warnings'    => $warnings,
            )
        );
    }

    /**
     * Window size, clamped to the supported range.
     *
     * The window is an observation count, not a sample size: when a column is
     * shorter than the window the whole column is used, and the minimum-sample
     * check decides whether that is enough.
     */
    private function resolveWindow(DriftRequest $request): int
    {
        $window = (int) $request->floatThreshold('window', (float) self::DEFAULT_WINDOW);

        return max(self::MIN_WINDOW, min(self::MAX_WINDOW, $window));
    }

    /**
     * Two-sided significance level, clamped to the open interval (0, 1).
     */
    private function resolveAlpha(DriftRequest $request): float
    {
        $alpha = $request->floatThreshold('alpha', self::DEFAULT_ALPHA);

        if ($alpha <= 0.0 || $alpha >= 1.0) {
            return self::DEFAULT_ALPHA;
        }

        return $alpha;
    }

    /**
     * Asymptotic two-sided Kolmogorov critical value.
     *
     * `c(alpha) = sqrt(-0.5 * ln(alpha / 2))`; at alpha = 0.05 this is 1.358.
     */
    private static function criticalValue(float $alpha): float
    {
        return sqrt(-0.5 * log($alpha / 2.0));
    }

    /**
     * Two-sample Kolmogorov–Smirnov statistic.
     *
     * Walks both sorted samples together and takes the supremum of the
     * absolute empirical-CDF difference. Advancing past every equal value
     * before measuring gives the right-continuous ECDF, which is what the
     * statistic is defined over.
     *
     * @param list<float> $reference Reference sample.
     * @param list<float> $current   Current sample.
     */
    private static function ks(array $reference, array $current): float
    {
        sort($reference, SORT_NUMERIC);
        sort($current, SORT_NUMERIC);

        $n = count($reference);
        $m = count($current);

        if (0 === $n || 0 === $m) {
            return 0.0;
        }

        $i = 0;
        $j = 0;
        $d = 0.0;

        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m) {
                $value = min($reference[$i], $current[$j]);
            } elseif ($i < $n) {
                $value = $reference[$i];
            } else {
                $value = $current[$j];
            }

            while ($i < $n && $reference[$i] <= $value) {
                ++$i;
            }

            while ($j < $m && $current[$j] <= $value) {
                ++$j;
            }

            $d = max($d, abs(($i / $n) - ($j / $m)));
        }

        return $d;
    }

    /**
     * @param list<mixed> $values Raw column.
     *
     * @return list<float>|null Numeric values, or null when a value is non-numeric.
     */
    private static function numericValues(array $values): ?array
    {
        $numeric = array();
        foreach ($values as $value) {
            if ($value === null) {
                continue;
            }

            if (! is_numeric($value)) {
                return null;
            }

            $numeric[] = (float) $value;
        }

        return $numeric;
    }

    /**
     * @param list<array<string,mixed>> $rows Rows to read.
     *
     * @return list<mixed>
     */
    private static function column(array $rows, string $name): array
    {
        $values = array();
        foreach ($rows as $row) {
            if (is_array($row) && array_key_exists($name, $row)) {
                $values[] = $row[$name];
            } else {
                $values[] = null;
            }
        }

        return $values;
    }
}
