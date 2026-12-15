<?php

/**
 * Detector-centric drift benchmark.
 *
 * Runs every detector over four synthetic scenarios and reports, per detector
 * and per scenario, the MCC against the known drift window, the mean time to
 * detection, the false-alarm rate, and the runtime. This is the evidence that
 * a detector change improves detection rather than just moving a threshold.
 *
 * The batch detectors are evaluated in a streaming harness: at each
 * observation the reference window is fixed and the current window is the most
 * recent `window` points. Page-Hinkley consumes the whole ordered signal up to
 * that point, which is how it is meant to be used.
 *
 * Every random draw comes from a seeded `Random\Randomizer`, so a run is
 * reproducible. `getInt()` is used instead of `getFloat()` because the latter
 * is PHP 8.3+, and `lib/core` supports 8.2.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service\Drift;

use Nvoos\Core\Domain\Ml\Service\SeededRandom;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Random\Randomizer;

final class DriftBenchmark
{
    /** @var list<string> */
    public const SCENARIOS = array('sudden', 'incremental', 'gradual', 'stable');

    public const DEFAULT_SEED = SeededRandom::DEFAULT_SEED;

    /**
     * @param list<DriftDetectorInterface> $detectors Detectors to compare.
     * @param array<string,mixed>          $options   `steps`, `window`, `warmup`, `reference_size`, `shift`.
     *
     * @return array<string,mixed>
     */
    public function run(array $detectors, ?int $seed = null, array $options = array()): array
    {
        $seed = $seed ?? self::DEFAULT_SEED;
        $options = $this->normaliseOptions($options);

        $randomizer = SeededRandom::randomizer($seed);
        $spec       = new FeatureSpec(array('x'));

        $scenario_meta = array();
        $results       = array();
        $aggregate     = array();

        foreach (self::SCENARIOS as $scenario) {
            $generated = $this->generate($scenario, $randomizer, $options);

            $scenario_meta[$scenario] = array(
                'steps'     => count($generated['series']),
                'change_at' => $generated['change_at'],
                'evaluated' => count($generated['series']) - $options['warmup'],
                'shift'     => $options['shift'],
            );

            $reference_rows = array();
            foreach ($generated['reference'] as $value) {
                $reference_rows[] = array('x' => $value);
            }

            foreach ($detectors as $detector) {
                $name                                        = $detector->name();
                $results[ $name ][ $scenario ]                   = $this->runScenario(
                    $detector,
                    $spec,
                    $reference_rows,
                    $generated,
                    $options,
                    $seed
                );
            }
        }

        foreach ($results as $name => $scenarios) {
            $aggregate[$name] = self::aggregate($scenarios);
        }

        return array(
            'seed'      => $seed,
            'options'   => $options,
            'scenarios' => $scenario_meta,
            'results'   => $results,
            'aggregate' => $aggregate,
        );
    }

    /**
     * @param array<string,mixed>       $generated      Scenario data.
     * @param list<array<string,mixed>> $reference_rows Reference rows.
     * @param array{steps:int,window:int,warmup:int,reference_size:int,shift:float} $options Normalised options.
     *
     * @return array<string,mixed>
     */
    private function runScenario(
        DriftDetectorInterface $detector,
        FeatureSpec $spec,
        array $reference_rows,
        array $generated,
        array $options,
        int $seed
    ): array {
        $series    = $generated['series'];
        $change_at = $generated['change_at'];
        $window    = $options['window'];

        $tp = 0;
        $fp = 0;
        $fn = 0;
        $tn = 0;

        $first_detection = null;
        $ever_detected   = false;
        $started         = hrtime(true);

        for ($index = $options['warmup']; $index < count($series); ++$index) {
            $from    = max(0, $index - $window + 1);
            $current = array_slice($series, $from, $index - $from + 1);

            $current_rows = array();
            foreach ($current as $value) {
                $current_rows[] = array('x' => $value);
            }

            $signal   = $detector->detect(
                new DriftRequest(
                    featureSpec: $spec,
                    referenceRows: $reference_rows,
                    currentRows: $current_rows,
                    referenceSignal: $generated['reference'],
                    currentSignal: array_slice($series, 0, $index + 1),
                    thresholds: array('window' => $window),
                    seed: $seed
                )
            );
            $truth    = null !== $change_at && $index >= $change_at;

            if ($signal->detected) {
                $ever_detected = true;

                if ($truth) {
                    ++$tp;
                    if (null === $first_detection) {
                        $first_detection = $index;
                    }
                } else {
                    ++$fp;
                }
            } elseif ($truth) {
                ++$fn;
            } else {
                ++$tn;
            }
        }

        $runtime_ms = (hrtime(true) - $started) / 1_000_000;
        $negatives  = $fp + $tn;

        return array(
            'mcc'                    => self::mcc($tp, $fp, $fn, $tn),
            'mean_time_to_detection' => null !== $first_detection && null !== $change_at
                ? $first_detection - $change_at
                : null,
            'false_alarms'           => $fp,
            'false_alarm_rate'       => round($negatives > 0 ? $fp / $negatives : 0.0, 6),
            'observations'           => $tp + $fp + $fn + $tn,
            'detected'               => $ever_detected,
            'runtime_ms'             => round($runtime_ms, 3),
        );
    }

    /**
     * @param array<string,array<string,mixed>> $scenarios Per-scenario results.
     *
     * @return array<string,mixed>
     */
    private static function aggregate(array $scenarios): array
    {
        $scores    = array();
        $times     = array();
        $false_alarm_rates = array();
        $runtime   = 0.0;

        foreach ($scenarios as $result) {
            if (null !== $result['mcc']) {
                $scores[] = (float) $result['mcc'];
            }

            if (null !== $result['mean_time_to_detection']) {
                $times[] = (int) $result['mean_time_to_detection'];
            }

            $false_alarm_rates[] = (float) $result['false_alarm_rate'];
            $runtime            += (float) $result['runtime_ms'];
        }

        return array(
            'mcc'                    => $scores === array() ? null : round(array_sum($scores) / count($scores), 6),
            'mean_time_to_detection' => $times === array() ? null : round(array_sum($times) / count($times), 3),
            'false_alarm_rate'       => $false_alarm_rates === array()
                ? 0.0
                : round(array_sum($false_alarm_rates) / count($false_alarm_rates), 6),
            'runtime_ms'             => round($runtime, 3),
            'scenarios'              => count($scenarios),
        );
    }

    /**
     * Matthews correlation coefficient over the per-observation decisions.
     *
     * Null when the denominator is zero — a scenario with no positives (the
     * stable control) has no MCC, and reporting 0.0 would look like a
     * measured failure instead of an undefined quantity.
     */
    private static function mcc(int $tp, int $fp, int $fn, int $tn): ?float
    {
        $denominator = sqrt(
            ($tp + $fp) * ($tp + $fn) * ($tn + $fp) * ($tn + $fn)
        );

        if ($denominator <= 0.0) {
            return null;
        }

        return round((($tp * $tn) - ($fp * $fn)) / $denominator, 6);
    }

    /**
     * @param array<string,mixed> $options Raw options.
     *
     * @return array{steps:int,window:int,warmup:int,reference_size:int,shift:float}
     */
    private function normaliseOptions(array $options): array
    {
        $steps = is_numeric($options['steps'] ?? null) ? (int) $options['steps'] : 120;
        $steps = max(20, $steps);

        $window = is_numeric($options['window'] ?? null) ? (int) $options['window'] : 40;
        $window = max(2, min($steps, $window));

        $change_at = intdiv($steps, 2);

        $warmup = is_numeric($options['warmup'] ?? null) ? (int) $options['warmup'] : 30;
        $warmup = max(1, min($change_at, $warmup));

        $reference_size = is_numeric($options['reference_size'] ?? null)
            ? (int) $options['reference_size']
            : 200;
        $reference_size = max(2, $reference_size);

        $shift = is_numeric($options['shift'] ?? null) ? (float) $options['shift'] : 2.0;
        $shift = $shift > 0.0 ? $shift : 2.0;

        return array(
            'steps'          => $steps,
            'window'         => $window,
            'warmup'         => $warmup,
            'reference_size' => $reference_size,
            'shift'          => $shift,
        );
    }

    /**
     * @param array{steps:int,window:int,warmup:int,reference_size:int,shift:float} $options Normalised options.
     *
     * @return array{reference:list<float>,series:list<float>,change_at:int|null}
     */
    private function generate(string $scenario, Randomizer $randomizer, array $options): array
    {
        $steps     = $options['steps'];
        $shift     = $options['shift'];
        $change_at = intdiv($steps, 2);
        $transition = max(1, intdiv($steps, 10));

        $reference = array();
        for ($index = 0; $index < $options['reference_size']; ++$index) {
            $reference[] = SeededRandom::gaussian($randomizer);
        }

        $series = array();
        for ($index = 0; $index < $steps; ++$index) {
            $mean = 0.0;

            if ('sudden' === $scenario && $index >= $change_at) {
                $mean = $shift;
            } elseif ('incremental' === $scenario && $index >= $change_at) {
                $remaining = max(1, $steps - 1 - $change_at);
                $mean      = $shift * (($index - $change_at) / $remaining);
            } elseif ('gradual' === $scenario) {
                $mean = $shift * min(1.0, max(0.0, ($index - $change_at) / $transition));
            }

            $series[] = SeededRandom::gaussian($randomizer) + $mean;
        }

        return array(
            'reference' => $reference,
            'series'    => $series,
            'change_at' => 'stable' === $scenario ? null : $change_at,
        );
    }
}
