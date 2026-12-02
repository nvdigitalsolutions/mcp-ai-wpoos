<?php

/**
 * Deterministic pseudo-random source.
 *
 * Estimators never call rand() or mt_rand(); they receive this object so a
 * seed makes training reproducible.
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

final class SeededRandom
{
    private const MODULUS = 2147483648;

    private int $state;

    public function __construct(?int $seed = null)
    {
        $seed = $seed ?? 20261202;

        // Keep the state positive and inside the LCG modulus.
        $normalised = $seed % self::MODULUS;
        if ($normalised < 0) {
            $normalised += self::MODULUS;
        }

        if (0 === $normalised) {
            $normalised = 1;
        }

        $this->state = $normalised;
    }

    public function next_float(): float
    {
        $this->state = (int) (($this->state * 1103515245 + 12345) % self::MODULUS);

        return $this->state / self::MODULUS;
    }

    public function int(int $min, int $max): int
    {
        if ($max < $min) {
            throw new InvalidArgumentException('Random int range must be non-decreasing.');
        }

        if ($max === $min) {
            return $min;
        }

        $span = $max - $min + 1;

        return $min + (int) floor($this->next_float() * $span);
    }

    /**
     * @template T
     *
     * @param list<T> $items Items.
     *
     * @return list<T>
     */
    public function shuffle(array $items): array
    {
        $result = array_values($items);
        $count  = count($result);

        for ($index = $count - 1; $index > 0; --$index) {
            $swap           = $this->int(0, $index);
            $temporary      = $result[$index];
            $result[$index] = $result[$swap];
            $result[$swap]  = $temporary;
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    public function sample_indices(int $population, int $sample): array
    {
        if ($population < 1 || $sample < 1 || $sample > $population) {
            throw new InvalidArgumentException('Sample size must be between 1 and the population size.');
        }

        $pool   = range(0, $population - 1);
        $picked = array();

        for ($index = 0; $index < $sample; ++$index) {
            $swap         = $this->int($index, $population - 1);
            $temporary    = $pool[$index];
            $pool[$index] = $pool[$swap];
            $pool[$swap]  = $temporary;
            $picked[]     = $pool[$index];
        }

        return $picked;
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $items Items.
     *
     * @return T
     */
    public function choice(array $items)
    {
        if ($items === array()) {
            throw new InvalidArgumentException('Choice requires at least one item.');
        }

        return $items[$this->int(0, count($items) - 1)];
    }
}
