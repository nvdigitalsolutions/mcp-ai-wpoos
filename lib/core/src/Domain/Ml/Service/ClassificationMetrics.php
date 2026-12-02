<?php

/**
 * Classification metrics.
 *
 * Binary metrics accept an explicit positive label; multiclass accuracy is
 * label-agnostic.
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

final class ClassificationMetrics
{
    /**
     * @param list<int|float|string> $actual    Actual labels.
     * @param list<int|float|string> $predicted Predicted labels.
     */
    public static function accuracy(array $actual, array $predicted): float
    {
        self::validate($actual, $predicted);

        $correct = 0;
        foreach ($actual as $index => $label) {
            if ($label === $predicted[$index]) {
                ++$correct;
            }
        }

        return $correct / count($actual);
    }

    /**
     * @param list<int|float|string> $actual    Actual labels.
     * @param list<int|float|string> $predicted Predicted labels.
     * @param int|float|string       $positive  Positive label.
     *
     * @return array{tp:int,fp:int,tn:int,fn:int}
     */
    public static function confusion_matrix(array $actual, array $predicted, $positive = 1): array
    {
        self::validate($actual, $predicted);

        $matrix = array('tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0);
        foreach ($actual as $index => $label) {
            $is_actual    = $label === $positive;
            $is_predicted = $predicted[$index] === $positive;

            if ($is_actual && $is_predicted) {
                ++$matrix['tp'];
            } elseif (! $is_actual && $is_predicted) {
                ++$matrix['fp'];
            } elseif ($is_actual && ! $is_predicted) {
                ++$matrix['fn'];
            } else {
                ++$matrix['tn'];
            }
        }

        return $matrix;
    }

    /**
     * @param list<int|float|string> $actual    Actual labels.
     * @param list<int|float|string> $predicted Predicted labels.
     * @param int|float|string       $positive  Positive label.
     */
    public static function precision(array $actual, array $predicted, $positive = 1): float
    {
        $matrix = self::confusion_matrix($actual, $predicted, $positive);
        $denominator = $matrix['tp'] + $matrix['fp'];

        return $denominator > 0 ? $matrix['tp'] / $denominator : 0.0;
    }

    /**
     * @param list<int|float|string> $actual    Actual labels.
     * @param list<int|float|string> $predicted Predicted labels.
     * @param int|float|string       $positive  Positive label.
     */
    public static function recall(array $actual, array $predicted, $positive = 1): float
    {
        $matrix = self::confusion_matrix($actual, $predicted, $positive);
        $denominator = $matrix['tp'] + $matrix['fn'];

        return $denominator > 0 ? $matrix['tp'] / $denominator : 0.0;
    }

    /**
     * @param list<int|float|string> $actual    Actual labels.
     * @param list<int|float|string> $predicted Predicted labels.
     * @param int|float|string       $positive  Positive label.
     */
    public static function f1(array $actual, array $predicted, $positive = 1): float
    {
        $precision = self::precision($actual, $predicted, $positive);
        $recall    = self::recall($actual, $predicted, $positive);
        $sum       = $precision + $recall;

        return $sum > 0.0 ? (2.0 * $precision * $recall) / $sum : 0.0;
    }

    /**
     * Pairwise ROC-AUC; returns null when only one class is present.
     *
     * @param list<int|float|string> $actual   Actual labels.
     * @param list<float|int>        $scores   Positive-class scores.
     * @param int|float|string       $positive Positive label.
     */
    public static function roc_auc(array $actual, array $scores, $positive = 1): ?float
    {
        if (count($actual) !== count($scores) || $actual === array()) {
            throw new InvalidArgumentException('Actual labels and scores must be non-empty and equal length.');
        }

        $positives = array();
        $negatives = array();
        foreach ($actual as $index => $label) {
            if ($label === $positive) {
                $positives[] = (float) $scores[$index];
            } else {
                $negatives[] = (float) $scores[$index];
            }
        }

        if ($positives === array() || $negatives === array()) {
            return null;
        }

        $wins  = 0.0;
        $total = 0.0;
        foreach ($positives as $positive_score) {
            foreach ($negatives as $negative_score) {
                ++$total;
                if ($positive_score > $negative_score) {
                    $wins += 1.0;
                } elseif ($positive_score === $negative_score) {
                    $wins += 0.5;
                }
            }
        }

        return $total > 0.0 ? $wins / $total : null;
    }

    /**
     * @param list<int|float|string> $actual        Actual labels.
     * @param list<float|int>        $probabilities Positive-class probabilities.
     * @param int|float|string       $positive      Positive label.
     */
    public static function log_loss(array $actual, array $probabilities, $positive = 1): float
    {
        if (count($actual) !== count($probabilities) || $actual === array()) {
            throw new InvalidArgumentException('Actual labels and probabilities must be non-empty and equal length.');
        }

        $epsilon = 1.0e-15;
        $sum     = 0.0;
        foreach ($actual as $index => $label) {
            $probability = max($epsilon, min(1.0 - $epsilon, (float) $probabilities[$index]));
            $sum        += $label === $positive ? -log($probability) : -log(1.0 - $probability);
        }

        return $sum / count($actual);
    }

    /**
     * @param list<int|float|string> $actual    Actual labels.
     * @param list<int|float|string> $predicted Predicted labels.
     */
    private static function validate(array $actual, array $predicted): void
    {
        if ($actual === array() || count($actual) !== count($predicted)) {
            throw new InvalidArgumentException('Actual and predicted labels must be non-empty and equal length.');
        }
    }
}
