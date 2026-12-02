<?php

/**
 * k-fold cross-validation.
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

final class CrossValidator
{
    /**
     * @param list<array<string,mixed>> $rows Rows.
     *
     * @return list<array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}>
     */
    public static function k_fold(array $rows, int $k = 5, ?int $seed = null): array
    {
        $count = count($rows);
        if ($k < 2 || $count < $k) {
            throw new InvalidArgumentException('k-fold requires k >= 2 and at least k rows.');
        }

        $random  = new SeededRandom($seed);
        $shuffled = $random->shuffle($rows);

        $folds = array();
        $size  = intdiv($count, $k);
        $extra = $count % $k;
        $start = 0;

        for ($fold = 0; $fold < $k; ++$fold) {
            $take = $size + ($fold < $extra ? 1 : 0);
            $folds[] = array_slice($shuffled, $start, $take);
            $start  += $take;
        }

        $result = array();
        foreach ($folds as $fold_index => $test) {
            $train = array();
            foreach ($folds as $index => $fold_rows) {
                if ($index === $fold_index) {
                    continue;
                }
                foreach ($fold_rows as $row) {
                    $train[] = $row;
                }
            }
            $result[] = array($train, $test);
        }

        return $result;
    }
}
