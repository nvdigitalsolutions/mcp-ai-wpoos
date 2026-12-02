<?php

/**
 * Isotonic probability calibration.
 *
 * Fits a non-decreasing piecewise-linear map from raw probability to observed
 * frequency using the pool-adjacent-violators algorithm, then interpolates
 * between the block means at prediction time.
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

final class IsotonicCalibrator
{
    /** @var list<float> */
    private array $x = array();

    /** @var list<float> */
    private array $y = array();

    private bool $fitted = false;

    private int $sampleCount = 0;

    /**
     * Fit the monotone map on positive-class probabilities.
     *
     * @param list<float>            $probabilities Positive-class probabilities.
     * @param list<int|float|string> $labels        Binary labels; truthy means positive.
     *
     * @throws InvalidArgumentException When fewer than two rows are supplied.
     */
    public function fit(array $probabilities, array $labels): self
    {
        $count = min(count($probabilities), count($labels));
        if ($count < 2) {
            throw new InvalidArgumentException('IsotonicCalibrator requires at least two labelled rows.');
        }

        $pairs = array();
        for ($index = 0; $index < $count; $index++) {
            $pairs[] = array(
                'p' => max(0.0, min(1.0, (float) $probabilities[$index])),
                'y' => self::truthy($labels[$index]) ? 1.0 : 0.0,
            );
        }

        usort(
            $pairs,
            static function (array $left, array $right): int {
                return $left['p'] <=> $right['p'];
            }
        );

        $blocks = array();
        foreach ($pairs as $pair) {
            $blocks[] = array(
                'sum'   => $pair['y'],
                'count' => 1,
                'x_sum' => $pair['p'],
            );

            while (count($blocks) > 1) {
                $last     = $blocks[count($blocks) - 1];
                $previous = $blocks[count($blocks) - 2];
                if (($previous['sum'] / $previous['count']) <= ($last['sum'] / $last['count'])) {
                    break;
                }

                array_pop($blocks);
                $blocks[count($blocks) - 1] = array(
                    'sum'   => $previous['sum'] + $last['sum'],
                    'count' => $previous['count'] + $last['count'],
                    'x_sum' => $previous['x_sum'] + $last['x_sum'],
                );
            }
        }

        $this->x = array();
        $this->y = array();
        foreach ($blocks as $block) {
            $this->x[] = $block['x_sum'] / $block['count'];
            $this->y[] = $block['sum'] / $block['count'];
        }

        $this->fitted      = true;
        $this->sampleCount = $count;

        return $this;
    }

    /**
     * Apply the fitted monotone map.
     *
     * @param list<float> $probabilities Positive-class probabilities.
     *
     * @return list<float>
     */
    public function transform(array $probabilities): array
    {
        if (! $this->fitted) {
            throw new InvalidArgumentException('IsotonicCalibrator has not been fitted.');
        }

        $calibrated = array();
        foreach ($probabilities as $probability) {
            $calibrated[] = $this->interpolate((float) $probability);
        }

        return $calibrated;
    }

    public function isFitted(): bool
    {
        return $this->fitted;
    }

    public function sampleCount(): int
    {
        return $this->sampleCount;
    }

    /** @return list<array{x:float,y:float}> */
    public function knots(): array
    {
        $knots = array();
        foreach ($this->x as $index => $x) {
            $knots[] = array('x' => $x, 'y' => $this->y[$index]);
        }

        return $knots;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'method'       => 'isotonic',
            'x'            => $this->x,
            'y'            => $this->y,
            'sample_count' => $this->sampleCount,
        );
    }

    /** @param array<string,mixed> $data Serialised calibrator. */
    public static function fromArray(array $data): self
    {
        if (($data['method'] ?? '') !== 'isotonic' || ! isset($data['x'], $data['y'])) {
            throw new InvalidArgumentException('Serialised calibrator is not an isotonic model.');
        }

        $x = array_values(array_map('floatval', (array) $data['x']));
        $y = array_values(array_map('floatval', (array) $data['y']));
        if ($x === array() || count($x) !== count($y)) {
            throw new InvalidArgumentException('Serialised isotonic model is malformed.');
        }

        $calibrator = new self();
        $calibrator->x           = $x;
        $calibrator->y           = $y;
        $calibrator->sampleCount = isset($data['sample_count']) ? (int) $data['sample_count'] : 0;
        $calibrator->fitted      = true;

        return $calibrator;
    }

    private function interpolate(float $probability): float
    {
        $probability = max(0.0, min(1.0, $probability));
        $last        = count($this->x) - 1;

        if ($probability <= $this->x[0]) {
            return $this->y[0];
        }

        if ($probability >= $this->x[$last]) {
            return $this->y[$last];
        }

        for ($index = 1; $index <= $last; $index++) {
            if ($probability > $this->x[$index]) {
                continue;
            }

            $span = $this->x[$index] - $this->x[$index - 1];
            if ($span <= 0.0) {
                return $this->y[$index];
            }

            $ratio = ($probability - $this->x[$index - 1]) / $span;

            return $this->y[$index - 1] + $ratio * ($this->y[$index] - $this->y[$index - 1]);
        }

        return $this->y[$last];
    }

    private static function truthy(mixed $label): bool
    {
        if (is_string($label)) {
            return ! in_array(strtolower($label), array('', '0', 'false', 'no', 'negative'), true);
        }

        return (bool) $label;
    }
}
