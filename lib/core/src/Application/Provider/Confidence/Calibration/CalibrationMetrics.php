<?php

/**
 * Calibration quality metrics.
 *
 * Expected Calibration Error (ECE) measures how far predicted confidence
 * sits from observed accuracy across equal-width bins; the Brier score is
 * the mean squared error of the probabilistic prediction. Both are reported
 * on every stored calibration so an operator can see whether the map is
 * worth applying.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence\Calibration;

use InvalidArgumentException;

final class CalibrationMetrics
{
    public const BINS = 10;

    /**
     * Mean squared error of the confidence predictions.
     *
     * @param array<int, mixed> $samples Labelled cases (`confidence`, `correct`).
     */
    public function brier(array $samples): float
    {
        $rows = $this->normalise($samples);

        $sum = 0.0;

        foreach ($rows as $row) {
            $delta = $row['confidence'] - $row['correct'];
            $sum  += $delta * $delta;
        }

        return $sum / count($rows);
    }

    /**
     * Expected Calibration Error over equal-width confidence bins.
     *
     * @param array<int, mixed> $samples Labelled cases (`confidence`, `correct`).
     * @param int               $bins    Number of equal-width bins.
     */
    public function ece(array $samples, int $bins = self::BINS): float
    {
        if ($bins < 1) {
            throw new InvalidArgumentException('At least one calibration bin is required.');
        }

        $rows = $this->normalise($samples);

        /**
         * @var list<array{count: int, confidence: float, correct: int}> $buckets
         */
        $buckets = array();

        for ($index = 0; $index < $bins; $index++) {
            $buckets[] = array(
                'count'      => 0,
                'confidence' => 0.0,
                'correct'    => 0,
            );
        }

        foreach ($rows as $row) {
            $index = (int) floor($row['confidence'] * $bins);
            $index = max(0, min($bins - 1, $index));

            $buckets[ $index ]['count']      += 1;
            $buckets[ $index ]['confidence'] += $row['confidence'];
            $buckets[ $index ]['correct']    += $row['correct'];
        }

        $total = count($rows);
        $ece   = 0.0;

        foreach ($buckets as $bucket) {
            if (0 === $bucket['count']) {
                continue;
            }

            $average    = $bucket['confidence'] / $bucket['count'];
            $accuracy   = $bucket['correct'] / $bucket['count'];
            $ece       += ( $bucket['count'] / $total ) * abs($average - $accuracy);
        }

        return max(0.0, min(1.0, $ece));
    }

    /**
     * @param array<int, mixed> $samples Labelled cases.
     *
     * @return list<array{confidence: float, correct: int}>
     */
    private function normalise(array $samples): array
    {
        $rows = array();

        foreach ($samples as $sample) {
            if (! is_array($sample)) {
                continue;
            }

            $confidence = $sample['confidence'] ?? null;

            if (! is_numeric($confidence)) {
                continue;
            }

            $rows[] = array(
                'confidence' => max(0.0, min(1.0, (float) $confidence)),
                'correct'    => empty($sample['correct']) ? 0 : 1,
            );
        }

        if ($rows === array()) {
            throw new InvalidArgumentException('At least one labelled case is required.');
        }

        return $rows;
    }
}
