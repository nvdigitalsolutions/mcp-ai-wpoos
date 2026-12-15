<?php

/**
 * Isotonic calibration fitter (pool-adjacent-violators).
 *
 * Fits a monotonic map from raw confidence to observed correctness. Inputs
 * are labelled cases; the output is a small list of points suitable for
 * {@see \Nvoos\Core\Application\Provider\Confidence\IsotonicConfidenceCalibrator}.
 *
 * Duplicate raw values are pooled first, so the emitted raw points are
 * strictly increasing. A dataset with no variation collapses to one point;
 * the caller must reject that rather than fabricate a curve.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence\Calibration;

final class IsotonicFitter
{
    private const TOLERANCE = 1.0e-12;

    /**
     * Fit labelled cases.
     *
     * @param array<int, mixed> $samples Each sample: `confidence` (0..1) and
     *                                   `correct` (truthy/falsy).
     *
     * @return list<array{raw: float, calibrated: float}>
     */
    public function fit(array $samples): array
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
                'x' => max(0.0, min(1.0, (float) $confidence)),
                'y' => empty($sample['correct']) ? 0 : 1,
            );
        }

        if ($rows === array()) {
            return array();
        }

        usort($rows, static fn (array $a, array $b): int => $a['x'] <=> $b['x']);

        /**
         * Blocks under construction: weighted x, sum of outcomes, count.
         *
         * @var list<array{x: float, sum: int, count: int}> $blocks
         */
        $blocks = array();

        foreach ($rows as $row) {
            $last = count($blocks) - 1;

            if ($last >= 0 && abs($blocks[ $last ]['x'] - $row['x']) < self::TOLERANCE) {
                $blocks[ $last ]['sum']   += $row['y'];
                $blocks[ $last ]['count'] += 1;
            } else {
                $blocks[] = array(
                    'x'     => $row['x'],
                    'sum'   => $row['y'],
                    'count' => 1,
                );
            }

            // Pool adjacent violators: a decreasing pair is replaced by its
            // weighted mean, then re-checked against the new left neighbour.
            while (count($blocks) >= 2) {
                $total = count($blocks);
                $prev  = $blocks[ $total - 2 ];
                $curr  = $blocks[ $total - 1 ];

                if ($prev['sum'] / $prev['count'] <= $curr['sum'] / $curr['count']) {
                    break;
                }

                $count = $prev['count'] + $curr['count'];

                $blocks[ $total - 2 ] = array(
                    'x'     => ( $prev['x'] * $prev['count'] + $curr['x'] * $curr['count'] ) / $count,
                    'sum'   => $prev['sum'] + $curr['sum'],
                    'count' => $count,
                );

                array_pop($blocks);
            }
        }

        $points = array();

        foreach ($blocks as $block) {
            $points[] = array(
                'raw'        => max(0.0, min(1.0, $block['x'])),
                'calibrated' => max(0.0, min(1.0, $block['sum'] / $block['count'])),
            );
        }

        return $points;
    }
}
