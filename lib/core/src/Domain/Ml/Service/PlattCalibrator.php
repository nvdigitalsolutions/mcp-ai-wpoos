<?php

/**
 * Platt (sigmoid) probability calibration.
 *
 * Fits `P(y=1|p) = sigmoid(A * logit(p) + B)` with Platt's smoothed targets
 * and a damped Newton solver. Used to turn an over-confident classifier score
 * into a calibrated probability without retraining the classifier.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use InvalidArgumentException;

final class PlattCalibrator
{
    private const EPSILON = 1.0e-12;

    private const RIDGE = 1.0e-3;

    private float $a = 1.0;

    private float $b = 0.0;

    private bool $fitted = false;

    private int $sampleCount = 0;

    /**
     * Fit the sigmoid parameters on positive-class probabilities.
     *
     * @param list<float>              $probabilities Positive-class probabilities.
     * @param list<int|float|string>   $labels        Binary labels; truthy means positive.
     *
     * @throws InvalidArgumentException When a class is missing or no rows are supplied.
     */
    public function fit(array $probabilities, array $labels): self
    {
        $count = min(count($probabilities), count($labels));
        if ($count < 2) {
            throw new InvalidArgumentException('PlattCalibrator requires at least two labelled rows.');
        }

        $scores = array();
        $targets = array();
        $positive = 0;
        $negative = 0;

        for ($index = 0; $index < $count; $index++) {
            $probability = self::clamp((float) $probabilities[$index]);
            $is_positive = self::truthy($labels[$index]);
            $scores[]    = log($probability / (1.0 - $probability));
            $targets[]   = $is_positive ? 1.0 : 0.0;
            $is_positive ? $positive++ : $negative++;
        }

        if ($positive === 0 || $negative === 0) {
            throw new InvalidArgumentException('PlattCalibrator requires both positive and negative rows.');
        }

        $high = ($positive + 1.0) / ($positive + 2.0);
        $low  = 1.0 / ($negative + 2.0);
        foreach ($targets as $index => $target) {
            $targets[$index] = $target > 0.5 ? $high : $low;
        }

        $this->a = 1.0;
        $this->b = log(($negative + 1.0) / ($positive + 1.0));
        $loss    = $this->loss($scores, $targets, $this->a, $this->b);

        for ($iteration = 0; $iteration < 100; $iteration++) {
            $g_a = self::RIDGE * $this->a;
            $g_b = self::RIDGE * $this->b;
            $h_aa = self::RIDGE;
            $h_ab = 0.0;
            $h_bb = self::RIDGE;

            foreach ($scores as $index => $score) {
                $predicted = self::sigmoid($this->a * $score + $this->b);
                $residual  = $predicted - $targets[$index];
                $weight    = max(self::EPSILON, $predicted * (1.0 - $predicted));

                $g_a += $residual * $score;
                $g_b += $residual;
                $h_aa += $weight * $score * $score;
                $h_ab += $weight * $score;
                $h_bb += $weight;
            }

            $determinant = $h_aa * $h_bb - $h_ab * $h_ab;
            if (abs($determinant) < self::EPSILON) {
                break;
            }

            $step_a = ($h_bb * $g_a - $h_ab * $g_b) / $determinant;
            $step_b = ($h_aa * $g_b - $h_ab * $g_a) / $determinant;

            $scale = 1.0;
            $candidate_a = $this->a;
            $candidate_b = $this->b;
            $candidate_loss = $loss;
            for ($attempt = 0; $attempt < 25; $attempt++) {
                $trial_a = $this->a - $scale * $step_a;
                $trial_b = $this->b - $scale * $step_b;
                $trial_loss = $this->loss($scores, $targets, $trial_a, $trial_b);
                if ($trial_loss <= $candidate_loss) {
                    $candidate_a    = $trial_a;
                    $candidate_b    = $trial_b;
                    $candidate_loss = $trial_loss;
                    break;
                }
                $scale /= 2.0;
            }

            $delta = abs($candidate_a - $this->a) + abs($candidate_b - $this->b);
            $this->a = $candidate_a;
            $this->b = $candidate_b;
            $loss    = $candidate_loss;

            if ($delta < 1.0e-9) {
                break;
            }
        }

        $this->fitted      = true;
        $this->sampleCount = $count;

        return $this;
    }

    /**
     * Apply the fitted sigmoid to positive-class probabilities.
     *
     * @param list<float> $probabilities Positive-class probabilities.
     *
     * @return list<float>
     */
    public function transform(array $probabilities): array
    {
        if (! $this->fitted) {
            throw new InvalidArgumentException('PlattCalibrator has not been fitted.');
        }

        $calibrated = array();
        foreach ($probabilities as $probability) {
            $clamped      = self::clamp((float) $probability);
            $score        = log($clamped / (1.0 - $clamped));
            $calibrated[] = self::sigmoid($this->a * $score + $this->b);
        }

        return $calibrated;
    }

    public function isFitted(): bool
    {
        return $this->fitted;
    }

    public function slope(): float
    {
        return $this->a;
    }

    public function intercept(): float
    {
        return $this->b;
    }

    public function sampleCount(): int
    {
        return $this->sampleCount;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'method'       => 'sigmoid',
            'a'            => $this->a,
            'b'            => $this->b,
            'sample_count' => $this->sampleCount,
        );
    }

    /** @param array<string,mixed> $data Serialised calibrator. */
    public static function fromArray(array $data): self
    {
        if (($data['method'] ?? '') !== 'sigmoid' || ! isset($data['a'], $data['b'])) {
            throw new InvalidArgumentException('Serialised calibrator is not a sigmoid model.');
        }

        $calibrator = new self();
        $calibrator->a           = (float) $data['a'];
        $calibrator->b           = (float) $data['b'];
        $calibrator->sampleCount = isset($data['sample_count']) ? (int) $data['sample_count'] : 0;
        $calibrator->fitted      = true;

        return $calibrator;
    }

    /**
     * @param list<float> $scores  Logits.
     * @param list<float> $targets Smoothed targets.
     */
    private function loss(array $scores, array $targets, float $a, float $b): float
    {
        $loss = 0.5 * self::RIDGE * ($a * $a + $b * $b);
        foreach ($scores as $index => $score) {
            $predicted = self::sigmoid($a * $score + $b);
            $loss     += -($targets[$index] * log(max(self::EPSILON, $predicted))
                + (1.0 - $targets[$index]) * log(max(self::EPSILON, 1.0 - $predicted)));
        }

        return $loss;
    }

    private static function sigmoid(float $value): float
    {
        if ($value >= 0.0) {
            $exp = exp(-$value);

            return 1.0 / (1.0 + $exp);
        }

        $exp = exp($value);

        return $exp / (1.0 + $exp);
    }

    private static function clamp(float $value): float
    {
        return max(self::EPSILON, min(1.0 - self::EPSILON, $value));
    }

    private static function truthy(mixed $label): bool
    {
        if (is_string($label)) {
            return ! in_array(strtolower($label), array('', '0', 'false', 'no', 'negative'), true);
        }

        return (bool) $label;
    }
}
