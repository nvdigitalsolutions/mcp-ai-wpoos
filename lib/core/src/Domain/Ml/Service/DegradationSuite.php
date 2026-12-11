<?php

/**
 * Degradation suite.
 *
 * Answers the question a clean holdout cannot: how does the model behave when
 * the data it sees at inference is not the data it was trained on? Seven
 * conditions are evaluated against the same holdout — clean, two missing-at-
 * random rates, two Gaussian-noise scales, and two training-fraction
 * reductions — and every metric is reported alongside its adverse delta
 * against the clean run.
 *
 * Design rules:
 *
 *  - **Determinism.** Every draw comes from a seeded
 *    {@see \Random\Randomizer}; the same seed and rows produce identical
 *    output.
 *  - **The target is never corrupted.** Missingness and noise apply to feature
 *    cells only; damaging the label would measure label noise, not data
 *    quality.
 *  - **Noise scales with the feature's own standard deviation**, so
 *    `gaussian_0.05` means 5% of one SD regardless of the feature's units.
 *  - **Corruptions apply to the evaluation window**, because that is the
 *    deployment question. Training-fraction conditions change the training
 *    rows instead.
 *  - **A failing condition does not abort the suite.** An evaluator that
 *    cannot score a degraded window records `evaluation_failed` and the other
 *    conditions still run.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Random\Randomizer;
use Throwable;

final class DegradationSuite
{
    public const CLEAN = 'clean';
    public const MCAR_10 = 'mcar_10';
    public const MCAR_25 = 'mcar_25';
    public const GAUSSIAN_005 = 'gaussian_0.05';
    public const GAUSSIAN_010 = 'gaussian_0.10';
    public const TRAIN_FRACTION_05 = 'train_fraction_0.5';
    public const TRAIN_FRACTION_025 = 'train_fraction_0.25';

    /** @var list<string> */
    public const CONDITIONS = array(
        self::CLEAN,
        self::MCAR_10,
        self::MCAR_25,
        self::GAUSSIAN_005,
        self::GAUSSIAN_010,
        self::TRAIN_FRACTION_05,
        self::TRAIN_FRACTION_025,
    );

    /**
     * Default cap on the rows each condition evaluates.
     *
     * The suite fits one model per training-fraction condition, so an
     * unbounded run on a 100,000-row dataset would multiply training time by
     * seven. The cap keeps an opt-in diagnostic from becoming an outage; the
     * clean holdout metrics still come from the full run.
     */
    public const DEFAULT_MAX_ROWS = 5000;

    /** @var array<string,float> */
    private const MISSING_RATES = array(
        self::MCAR_10 => 0.10,
        self::MCAR_25 => 0.25,
    );

    /** @var array<string,float> */
    private const NOISE_SCALES = array(
        self::GAUSSIAN_005 => 0.05,
        self::GAUSSIAN_010 => 0.10,
    );

    /** @var array<string,float> */
    private const TRAIN_FRACTIONS = array(
        self::TRAIN_FRACTION_05  => 0.5,
        self::TRAIN_FRACTION_025 => 0.25,
    );

    /**
     * @param callable(list<array<string,mixed>>, list<array<string,mixed>>): array<string,float|int|null> $evaluator
     *        Receives the mutated training and evaluation rows and returns
     *        metrics. It is called once per condition.
     * @param list<array<string,mixed>> $train_rows Training rows.
     * @param list<array<string,mixed>> $test_rows  Holdout rows.
     * @param list<string>              $features   Feature names.
     * @param array<string,mixed>       $options    `max_rows`, `conditions`, `metric`.
     *
     * @return array<string,mixed>
     */
    public function run(
        callable $evaluator,
        array $train_rows,
        array $test_rows,
        array $features,
        string $target,
        bool $classifier = true,
        ?int $seed = null,
        array $options = array()
    ): array {
        $seed     = $seed ?? SeededRandom::DEFAULT_SEED;
        $max_rows = isset($options['max_rows']) && is_numeric($options['max_rows'])
            ? max(1, (int) $options['max_rows'])
            : self::DEFAULT_MAX_ROWS;

        $train = array_slice(array_values($train_rows), 0, $max_rows);
        $test  = array_slice(array_values($test_rows), 0, $max_rows);

        $features   = self::stringList($features);
        $conditions = $this->resolveConditions($options);
        $randomizer = SeededRandom::randomizer($seed);

        $results       = array();
        $clean_metrics = null;

        foreach ($conditions as $condition) {
            $mutated_train = $train;
            $mutated_test  = $test;

            if (isset(self::MISSING_RATES[$condition])) {
                $mutated_test = $this->applyMissing(
                    $test,
                    $features,
                    self::MISSING_RATES[$condition],
                    $randomizer
                );
            } elseif (isset(self::NOISE_SCALES[$condition])) {
                $mutated_test = $this->applyNoise(
                    $test,
                    $features,
                    self::NOISE_SCALES[$condition],
                    $randomizer
                );
            } elseif (isset(self::TRAIN_FRACTIONS[$condition])) {
                $mutated_train = $this->reduceTraining(
                    $train,
                    self::TRAIN_FRACTIONS[$condition],
                    $target,
                    $classifier,
                    $randomizer
                );
            }

            $metrics = array();
            $error   = null;

            try {
                $metrics = self::numericMap($evaluator($mutated_train, $mutated_test));
            } catch (Throwable $exception) {
                $error = 'evaluation_failed';
            }

            if (self::CLEAN === $condition) {
                $clean_metrics = $metrics;
            }

            $results[$condition] = array(
                'metrics'           => $metrics,
                'retained_fraction' => round(self::retainedFraction($mutated_test, $features, $target), 6),
                'samples'           => count($mutated_test),
                'train_rows'        => count($mutated_train),
                'error'             => $error,
            );
        }

        $metrics_by_condition = array();
        foreach ($results as $condition => $result) {
            $metrics_by_condition[$condition] = $result['metrics'];
        }

        $delta_vs_clean = array();
        foreach ($results as $condition => $result) {
            $delta_vs_clean[$condition] = self::CLEAN === $condition || null === $clean_metrics || null !== $result['error']
                ? array()
                : self::deltas($clean_metrics, $result['metrics']);
        }

        $primary     = $this->primaryMetric($clean_metrics ?? array(), $options);
        $worst       = null;
        $worst_delta = 0.0;

        if ('' !== $primary) {
            foreach ($delta_vs_clean as $condition => $deltas) {
                if (! array_key_exists($primary, $deltas)) {
                    continue;
                }

                if ($deltas[$primary] > $worst_delta) {
                    $worst_delta = $deltas[$primary];
                    $worst       = $condition;
                }
            }
        }

        return array(
            'metrics_by_condition' => $metrics_by_condition,
            'conditions'           => $results,
            'worst_case'           => $worst,
            'worst_delta'          => $worst === null ? null : round($worst_delta, 12),
            'primary_metric'       => $primary,
            'delta_vs_clean'       => $delta_vs_clean,
            'conditions_run'       => $conditions,
            'seed'                 => $seed,
        );
    }

    /**
     * @param array<string,mixed> $options Raw options.
     *
     * @return list<string>
     */
    private function resolveConditions(array $options): array
    {
        $requested = isset($options['conditions']) && is_array($options['conditions'])
            ? $options['conditions']
            : self::CONDITIONS;

        $selected = array();
        foreach (self::CONDITIONS as $condition) {
            if (in_array($condition, $requested, true)) {
                $selected[] = $condition;
            }
        }

        // The clean run is the reference every delta is measured against; a
        // subset without it would produce deltas against nothing.
        if (! in_array(self::CLEAN, $selected, true)) {
            array_unshift($selected, self::CLEAN);
        }

        return $selected;
    }

    /**
     * Set feature cells to null at the given rate.
     *
     * @param list<array<string,mixed>> $rows      Rows to mutate.
     * @param list<string>              $features  Feature names.
     * @param float                     $rate      Probability per cell.
     * @param Randomizer                $randomizer Seeded randomizer.
     *
     * @return list<array<string,mixed>>
     */
    private function applyMissing(array $rows, array $features, float $rate, Randomizer $randomizer): array
    {
        $mutated = array();

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $mutated[] = $row;
                continue;
            }

            foreach ($features as $feature) {
                if (! array_key_exists($feature, $row)) {
                    continue;
                }

                if (SeededRandom::uniform($randomizer) < $rate) {
                    $row[$feature] = null;
                }
            }

            $mutated[] = $row;
        }

        return $mutated;
    }

    /**
     * Add Gaussian noise proportional to each feature's standard deviation.
     *
     * @param list<array<string,mixed>> $rows       Rows to mutate.
     * @param list<string>              $features   Feature names.
     * @param float                     $scale      Multiple of one SD.
     * @param Randomizer                $randomizer Seeded randomizer.
     *
     * @return list<array<string,mixed>>
     */
    private function applyNoise(array $rows, array $features, float $scale, Randomizer $randomizer): array
    {
        $deviations = self::standardDeviations($rows, $features);
        $mutated    = array();

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $mutated[] = $row;
                continue;
            }

            foreach ($features as $feature) {
                if (! array_key_exists($feature, $row) || ! is_numeric($row[$feature])) {
                    continue;
                }

                $deviation = $deviations[$feature] ?? 0.0;
                if ($deviation <= 0.0) {
                    continue;
                }

                $row[$feature] = (float) $row[$feature] + $scale * $deviation * SeededRandom::gaussian($randomizer);
            }

            $mutated[] = $row;
        }

        return $mutated;
    }

    /**
     * Reduce the training rows, stratified by label for classifiers.
     *
     * Stratification keeps every class represented; without it a 25% random
     * subset of a small imbalanced dataset can drop the minority class
     * entirely, and the condition would measure label loss rather than data
     * loss.
     *
     * @param list<array<string,mixed>> $rows       Training rows.
     * @param float                     $fraction   Fraction to keep.
     * @param string                    $target     Label key.
     * @param bool                      $classifier Whether to stratify.
     * @param Randomizer                $randomizer Seeded randomizer.
     *
     * @return list<array<string,mixed>>
     */
    private function reduceTraining(
        array $rows,
        float $fraction,
        string $target,
        bool $classifier,
        Randomizer $randomizer
    ): array {
        if ($rows === array()) {
            return array();
        }

        $fraction = max(0.01, min(1.0, $fraction));

        if (! $classifier || '' === $target) {
            $shuffled = $randomizer->shuffleArray(array_values($rows));
            $take     = max(1, (int) floor(count($shuffled) * $fraction));

            return array_slice($shuffled, 0, $take);
        }

        $groups = array();
        foreach ($rows as $row) {
            $key = is_array($row) && array_key_exists($target, $row) && $row[$target] !== null
                ? (string) $row[$target]
                : '__missing__';
            $groups[$key][] = $row;
        }

        $reduced = array();
        foreach ($groups as $group) {
            $shuffled = $randomizer->shuffleArray($group);
            $take     = max(1, (int) floor(count($shuffled) * $fraction));
            $reduced  = array_merge($reduced, array_slice($shuffled, 0, $take));
        }

        return $reduced;
    }

    /**
     * Population standard deviation per numeric feature.
     *
     * @param list<array<string,mixed>> $rows     Rows to read.
     * @param list<string>              $features Feature names.
     *
     * @return array<string,float>
     */
    private static function standardDeviations(array $rows, array $features): array
    {
        $deviations = array();

        foreach ($features as $feature) {
            $values = array();
            foreach ($rows as $row) {
                if (is_array($row) && isset($row[$feature]) && is_numeric($row[$feature])) {
                    $values[] = (float) $row[$feature];
                }
            }

            $count = count($values);
            if ($count < 2) {
                continue;
            }

            $mean     = array_sum($values) / $count;
            $variance = 0.0;
            foreach ($values as $value) {
                $variance += ($value - $mean) ** 2;
            }

            $deviations[$feature] = sqrt($variance / $count);
        }

        return $deviations;
    }

    /**
     * Fraction of rows that still carry every feature and the target.
     *
     * @param list<array<string,mixed>> $rows     Rows to inspect.
     * @param list<string>              $features Feature names.
     */
    private static function retainedFraction(array $rows, array $features, string $target): float
    {
        if ($rows === array()) {
            return 0.0;
        }

        $kept = 0;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $complete = true;
            foreach ($features as $feature) {
                if (! array_key_exists($feature, $row) || $row[$feature] === null) {
                    $complete = false;
                    break;
                }
            }

            if ($complete && '' !== $target) {
                if (! array_key_exists($target, $row) || $row[$target] === null) {
                    $complete = false;
                }
            }

            if ($complete) {
                ++$kept;
            }
        }

        return $kept / count($rows);
    }

    /**
     * Adverse delta per metric against the clean run.
     *
     * @param array<string,float|int|null> $clean    Clean metrics.
     * @param array<string,float|int|null> $degraded Condition metrics.
     *
     * @return array<string,float>
     */
    private static function deltas(array $clean, array $degraded): array
    {
        $deltas = array();

        foreach ($degraded as $metric => $value) {
            if (! array_key_exists($metric, $clean) || (! is_int($value) && ! is_float($value))) {
                continue;
            }

            $reference = $clean[$metric];
            if (! is_int($reference) && ! is_float($reference)) {
                continue;
            }

            $deltas[$metric] = round(
                MetricDirection::adverseDelta($metric, (float) $reference, (float) $value),
                12
            );
        }

        return $deltas;
    }

    /**
     * Choose the metric the worst case is judged on.
     *
     * @param array<string,float|int|null> $clean   Clean metrics.
     * @param array<string,mixed>          $options Options.
     */
    private function primaryMetric(array $clean, array $options): string
    {
        $requested = isset($options['metric']) ? (string) $options['metric'] : '';
        if ('' !== $requested && array_key_exists($requested, $clean)) {
            return $requested;
        }

        foreach (array('accuracy', 'r2', 'silhouette', 'f1', 'rmse', 'mae') as $candidate) {
            if (array_key_exists($candidate, $clean)) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * @param array<mixed> $values Candidate metric map.
     *
     * @return array<string,float|int|null>
     */
    private static function numericMap(array $values): array
    {
        $result = array();
        foreach ($values as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if ($value === null || is_int($value) || is_float($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $values Candidate list.
     *
     * @return list<string>
     */
    private static function stringList(array $values): array
    {
        $result = array();
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                $result[] = trim($value);
            }
        }

        return array_values(array_unique($result));
    }
}
