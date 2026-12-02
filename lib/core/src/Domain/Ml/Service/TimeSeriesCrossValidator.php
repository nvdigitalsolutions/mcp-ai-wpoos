<?php

/**
 * Expanding-window time-series cross-validation.
 *
 * Mirrors scikit-learn's TimeSeriesSplit: every fold trains on the past and
 * tests on the rows that follow, with an optional gap between them.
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

final class TimeSeriesCrossValidator
{
    /**
     * @param list<array<string,mixed>> $rows    Rows.
     *
     * @return list<array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}>
     */
    public static function splits(array $rows, string $time_key, int $k = 5, int $gap = 0): array
    {
        if ($k < 2) {
            throw new InvalidArgumentException('Time-series CV requires at least two folds.');
        }

        if ($gap < 0) {
            throw new InvalidArgumentException('Time-series CV gap must not be negative.');
        }

        $count = count($rows);
        if ($count < $k + 1) {
            throw new InvalidArgumentException('Time-series CV requires at least k + 1 rows.');
        }

        $sorted   = self::sortRows($rows, $time_key);
        $test_size = intdiv($count, $k + 1);
        if ($test_size < 1) {
            throw new InvalidArgumentException('Time-series CV could not allocate a test window.');
        }

        $folds = array();
        for ($fold = 0; $fold < $k; ++$fold) {
            $test_start = $test_size * ($fold + 1);
            $test_end   = min($count, $test_start + $test_size);
            $train_end  = $test_start - $gap;

            if ($train_end < 1 || $test_end <= $test_start) {
                throw new InvalidArgumentException('Time-series CV gap leaves no training window.');
            }

            $folds[] = array(
                array_slice($sorted, 0, $train_end),
                array_slice($sorted, $test_start, $test_end - $test_start),
            );
        }

        return $folds;
    }

    /**
     * @param list<array<string,mixed>> $rows      Rows.
     *
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    public static function trainTest(array $rows, string $time_key, float $test_size = 0.2, int $gap = 0): array
    {
        if ($test_size <= 0.0 || $test_size >= 1.0) {
            throw new InvalidArgumentException('Time-series test size must be between 0 and 1.');
        }

        if ($gap < 0) {
            throw new InvalidArgumentException('Time-series gap must not be negative.');
        }

        $count = count($rows);
        if ($count < 3) {
            throw new InvalidArgumentException('Time-series split requires at least three rows.');
        }

        $sorted     = self::sortRows($rows, $time_key);
        $test_count = max(1, (int) round($count * $test_size));
        $split_at   = $count - $test_count;
        $train_end  = $split_at - $gap;

        if ($train_end < 1) {
            throw new InvalidArgumentException('Time-series gap leaves no training window.');
        }

        return array(
            array_slice($sorted, 0, $train_end),
            array_slice($sorted, $split_at),
        );
    }

    /**
     * @param list<array<string,mixed>> $rows Rows.
     *
     * @return list<array<string,mixed>>
     */
    private static function sortRows(array $rows, string $time_key): array
    {
        foreach ($rows as $row) {
            if (! array_key_exists($time_key, $row)) {
                throw new InvalidArgumentException('Time-series rows are missing the time key ' . $time_key . '.');
            }
        }

        $sorted = array_values($rows);
        usort(
            $sorted,
            static function (array $left, array $right) use ($time_key): int {
                return $left[$time_key] <=> $right[$time_key];
            }
        );

        return $sorted;
    }
}
