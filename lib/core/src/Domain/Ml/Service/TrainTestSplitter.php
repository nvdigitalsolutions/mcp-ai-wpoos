<?php

/**
 * Train/test splitting with random, stratified, and temporal policies.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use InvalidArgumentException;
use Nvoos\Core\Infrastructure\Ml\Math\SeededRandom;

final class TrainTestSplitter
{
    /**
     * @param list<array<string,mixed>> $rows Rows.
     *
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    public static function random(array $rows, float $test_size = 0.2, ?int $seed = null): array
    {
        self::validate($rows, $test_size);

        $random  = new SeededRandom($seed);
        $indices = $random->shuffle(range(0, count($rows) - 1));
        $test_count = max(1, (int) round(count($rows) * $test_size));

        $train = array();
        $test  = array();
        foreach ($indices as $position => $index) {
            if ($position < $test_count) {
                $test[] = $rows[$index];
            } else {
                $train[] = $rows[$index];
            }
        }

        return array($train, $test);
    }

    /**
     * @param list<array<string,mixed>> $rows      Rows.
     * @param string                    $label_key Label key.
     *
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    public static function stratified(array $rows, string $label_key, float $test_size = 0.2, ?int $seed = null): array
    {
        self::validate($rows, $test_size);

        $groups = array();
        foreach ($rows as $row) {
            if (! array_key_exists($label_key, $row)) {
                throw new InvalidArgumentException('Stratified split is missing label key ' . $label_key . '.');
            }
            $groups[(string) $row[$label_key]][] = $row;
        }

        $random = new SeededRandom($seed);
        $train  = array();
        $test   = array();

        foreach ($groups as $group) {
            $shuffled = $random->shuffle($group);
            $count    = count($shuffled);
            $take     = max(1, (int) round($count * $test_size));
            if ($take >= $count) {
                $take = max(1, $count - 1);
            }

            for ($index = 0; $index < $count; ++$index) {
                if ($index < $take) {
                    $test[] = $shuffled[$index];
                } else {
                    $train[] = $shuffled[$index];
                }
            }
        }

        return array($train, $test);
    }

    /**
     * @param list<array<string,mixed>> $rows     Rows.
     * @param string                    $time_key Sort key (ISO date or sortable scalar).
     *
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    public static function temporal(array $rows, string $time_key, float $test_size = 0.2): array
    {
        self::validate($rows, $test_size);

        $sorted = $rows;
        usort(
            $sorted,
            static function (array $left, array $right) use ($time_key): int {
                $a = $left[$time_key] ?? null;
                $b = $right[$time_key] ?? null;

                if ($a === $b) {
                    return 0;
                }

                return $a <=> $b;
            }
        );

        $test_count = max(1, (int) round(count($sorted) * $test_size));
        $split_at   = count($sorted) - $test_count;

        return array(
            array_slice($sorted, 0, $split_at),
            array_slice($sorted, $split_at),
        );
    }

    /**
     * @param list<array<string,mixed>> $rows Rows.
     */
    private static function validate(array $rows, float $test_size): void
    {
        if (count($rows) < 2) {
            throw new InvalidArgumentException('Split requires at least two rows.');
        }

        if ($test_size <= 0.0 || $test_size >= 1.0) {
            throw new InvalidArgumentException('Test size must be between 0 and 1.');
        }
    }
}
