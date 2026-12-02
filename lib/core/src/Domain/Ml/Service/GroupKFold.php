<?php

/**
 * Group-aware cross-validation and train/test splitting.
 *
 * Rows that share an entity (customer, order, site) stay in the same fold so a
 * model cannot memorise an entity across the split boundary.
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
use Nvoos\Core\Infrastructure\Ml\Math\SeededRandom;

final class GroupKFold
{
    /**
     * @param list<array<string,mixed>> $rows       Rows.
     *
     * @return list<array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}>
     */
    public static function folds(array $rows, string $entity_key, int $k = 5, ?int $seed = null): array
    {
        if ($k < 2) {
            throw new InvalidArgumentException('Group CV requires at least two folds.');
        }

        $groups = self::groupRows($rows, $entity_key);
        if (count($groups) < $k) {
            throw new InvalidArgumentException('Group CV requires at least one group per fold.');
        }

        $keys = array_keys($groups);
        $keys = (new SeededRandom($seed))->shuffle($keys);

        $fold_rows = array_fill(0, $k, array());
        foreach ($keys as $index => $key) {
            $bucket = $index % $k;
            foreach ($groups[$key] as $row) {
                $fold_rows[$bucket][] = $row;
            }
        }

        $folds = array();
        foreach ($fold_rows as $test) {
            $train = array();
            foreach ($fold_rows as $candidate) {
                if ($candidate === $test) {
                    continue;
                }
                foreach ($candidate as $row) {
                    $train[] = $row;
                }
            }

            if ($train === array() || $test === array()) {
                throw new InvalidArgumentException('Group CV produced an empty fold.');
            }

            $folds[] = array($train, $test);
        }

        return $folds;
    }

    /**
     * @param list<array<string,mixed>> $rows       Rows.
     *
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    public static function trainTest(
        array $rows,
        string $entity_key,
        float $test_size = 0.2,
        ?int $seed = null
    ): array {
        if ($test_size <= 0.0 || $test_size >= 1.0) {
            throw new InvalidArgumentException('Group test size must be between 0 and 1.');
        }

        $groups = self::groupRows($rows, $entity_key);
        if (count($groups) < 2) {
            throw new InvalidArgumentException('Group split requires at least two groups.');
        }

        $keys = array_keys($groups);
        $keys = (new SeededRandom($seed))->shuffle($keys);

        $target_test = max(1, (int) round(count($rows) * $test_size));
        $test        = array();
        $train       = array();

        foreach ($keys as $key) {
            $group = $groups[$key];
            $can_add_to_test = count($test) < $target_test
                && count($train) + count($rows) - count($test) - count($group) > 0;

            if ($can_add_to_test) {
                foreach ($group as $row) {
                    $test[] = $row;
                }
                continue;
            }

            foreach ($group as $row) {
                $train[] = $row;
            }
        }

        if ($test === array() || $train === array()) {
            throw new InvalidArgumentException('Group split produced an empty side.');
        }

        return array($train, $test);
    }

    /**
     * @param list<array<string,mixed>> $rows Rows.
     *
     * @return array<string,list<array<string,mixed>>>
     */
    private static function groupRows(array $rows, string $entity_key): array
    {
        if ($rows === array()) {
            throw new InvalidArgumentException('Group split requires at least one row.');
        }

        $groups = array();
        foreach ($rows as $row) {
            if (! array_key_exists($entity_key, $row)) {
                throw new InvalidArgumentException('A row is missing the entity key ' . $entity_key . '.');
            }

            $groups[(string) $row[$entity_key]][] = $row;
        }

        return $groups;
    }
}
