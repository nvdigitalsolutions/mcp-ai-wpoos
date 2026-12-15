<?php

/**
 * Isotonic confidence calibrator.
 *
 * A piecewise-linear monotonic map from raw confidence to empirical
 * correctness. The map is fitted offline from labelled cases and stored as
 * a small list of points; this class only applies it.
 *
 * A value outside the fitted range is clamped and marked out of bounds.
 * `in_bounds` is the caller's signal that the calibration was not built for
 * this region, so a threshold decision can refuse it.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence;

use InvalidArgumentException;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;

final class IsotonicConfidenceCalibrator implements ConfidenceCalibratorInterface
{
    /** @var list<array{raw: float, calibrated: float}> */
    private array $points;

    private string $id;

    /**
     * @param list<array{raw: float|int, calibrated: float|int}> $points Fitted points.
     * @param string                                             $id     Stable calibration id.
     */
    public function __construct(array $points, string $id = '')
    {
        if (count($points) < 2) {
            throw new InvalidArgumentException('A confidence calibration needs at least two points.');
        }

        $normalized = array();

        foreach ($points as $point) {
            if (! is_array($point) || ! isset($point['raw'], $point['calibrated'])) {
                throw new InvalidArgumentException('A confidence calibration point is malformed.');
            }

            if (! is_numeric($point['raw']) || ! is_numeric($point['calibrated'])) {
                throw new InvalidArgumentException('A confidence calibration point must be numeric.');
            }

            $raw        = (float) $point['raw'];
            $calibrated = (float) $point['calibrated'];

            if ($raw < 0.0 || $raw > 1.0 || $calibrated < 0.0 || $calibrated > 1.0) {
                throw new InvalidArgumentException('A confidence calibration point must be between 0 and 1.');
            }

            $normalized[] = array(
                'raw'        => $raw,
                'calibrated' => $calibrated,
            );
        }

        usort(
            $normalized,
            static fn (array $a, array $b): int => $a['raw'] <=> $b['raw']
        );

        $count = count($normalized);
        for ($index = 1; $index < $count; $index++) {
            if ($normalized[ $index ]['raw'] <= $normalized[ $index - 1 ]['raw']) {
                throw new InvalidArgumentException('Confidence calibration raw points must be strictly increasing.');
            }

            if ($normalized[ $index ]['calibrated'] < $normalized[ $index - 1 ]['calibrated']) {
                throw new InvalidArgumentException('Confidence calibration must be monotonic.');
            }
        }

        $this->points = $normalized;
        $this->id     = '' !== $id
            ? $id
            : 'iso-' . substr(hash('sha256', (string) json_encode($normalized)), 0, 12);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function calibrate(ResponseConfidence $confidence): ResponseConfidence
    {
        if (! $confidence->isAvailable()) {
            return $confidence;
        }

        $raw   = $confidence->value();
        $first = $this->points[0];
        $last  = $this->points[ count($this->points) - 1 ];
        $in_bounds = $raw >= $first['raw'] && $raw <= $last['raw'];

        if ($raw <= $first['raw']) {
            $value = $first['calibrated'];
        } elseif ($raw >= $last['raw']) {
            $value = $last['calibrated'];
        } else {
            $value = $last['calibrated'];

            for ($index = 0; $index < count($this->points) - 1; $index++) {
                $left  = $this->points[ $index ];
                $right = $this->points[ $index + 1 ];

                if ($raw < $left['raw'] || $raw > $right['raw']) {
                    continue;
                }

                $span  = $right['raw'] - $left['raw'];
                $ratio = $span > 0.0 ? ( $raw - $left['raw'] ) / $span : 0.0;
                $value = $left['calibrated'] + $ratio * ( $right['calibrated'] - $left['calibrated'] );
                break;
            }
        }

        return $confidence->withCalibration(
            max(0.0, min(1.0, $value)),
            $this->id,
            $in_bounds
        );
    }
}
