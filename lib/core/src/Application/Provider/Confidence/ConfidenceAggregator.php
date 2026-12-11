<?php

/**
 * Aggregate token probabilities into one confidence value.
 *
 * The aggregator owns the scoring rule, not the calibration. Changing the
 * rule invalidates any calibration fitted against the previous rule, so the
 * chosen method is carried on the resulting {@see ResponseConfidence} and
 * must match the calibration record.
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

final class ConfidenceAggregator
{
    private const EPSILON = 1.0e-12;

    /**
     * @param list<float|int> $probabilities Token probabilities in [0,1].
     * @param string          $method        One of ResponseConfidence::METHODS.
     *
     * @return array{value: float, sample_size: int}
     */
    public function aggregate(array $probabilities, string $method = ResponseConfidence::METHOD_MIN): array
    {
        if (! in_array($method, ResponseConfidence::METHODS, true)) {
            throw new InvalidArgumentException('Confidence aggregation method is not supported.');
        }

        $values = array();

        foreach ($probabilities as $probability) {
            if (! is_numeric($probability)) {
                continue;
            }

            $values[] = max(0.0, min(1.0, (float) $probability));
        }

        if ($values === array()) {
            return array( 'value' => 0.0, 'sample_size' => 0 );
        }

        $value = match ($method) {
            ResponseConfidence::METHOD_GEOMETRIC_MEAN => $this->geometricMean($values),
            ResponseConfidence::METHOD_P10 => $this->percentile($values, 0.10),
            default => min($values),
        };

        return array(
            'value'       => max(0.0, min(1.0, $value)),
            'sample_size' => count($values),
        );
    }

    /**
     * @param list<float> $values Probabilities.
     */
    private function geometricMean(array $values): float
    {
        $sum = 0.0;

        foreach ($values as $value) {
            $sum += log(max(self::EPSILON, $value));
        }

        return exp($sum / max(1, count($values)));
    }

    /**
     * @param list<float> $values Probabilities.
     */
    private function percentile(array $values, float $percentile): float
    {
        sort($values, SORT_NUMERIC);
        $index = (int) floor($percentile * (count($values) - 1));

        return $values[max(0, min(count($values) - 1, $index))];
    }
}
