<?php

/**
 * Degradation suite tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\DegradationSuite;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DegradationSuiteTest extends TestCase
{
    public function test_every_condition_runs(): void
    {
        $report = $this->suite()->run(
            static fn(array $train, array $test): array => array('accuracy' => 0.9),
            $this->rows(60),
            $this->rows(60),
            array('x'),
            'y',
            true,
            42
        );

        $this->assertSame(DegradationSuite::CONDITIONS, $report['conditions_run']);
        $this->assertCount(7, $report['conditions']);
        $this->assertCount(7, $report['metrics_by_condition']);
        $this->assertSame(0.9, $report['metrics_by_condition']['clean']['accuracy']);
        $this->assertSame(42, $report['seed']);
    }

    public function test_the_same_seed_produces_identical_output(): void
    {
        $first  = $this->suite()->run($this->evaluator(), $this->rows(60), $this->rows(60), array('x'), 'y', true, 7);
        $second = $this->suite()->run($this->evaluator(), $this->rows(60), $this->rows(60), array('x'), 'y', true, 7);

        $this->assertSame($first['metrics_by_condition'], $second['metrics_by_condition']);
        $this->assertSame($first['delta_vs_clean'], $second['delta_vs_clean']);
        $this->assertSame($first['worst_case'], $second['worst_case']);
    }

    public function test_missingness_never_corrupts_the_target(): void
    {
        $captured = array();
        $suite    = $this->suite();

        $suite->run(
            static function (array $train, array $test) use (&$captured): array {
                $captured[] = $test;

                return array('accuracy' => 0.9);
            },
            $this->rows(60),
            $this->rows(60),
            array('x'),
            'y',
            true,
            3
        );

        // Call order follows DegradationSuite::CONDITIONS.
        $mcar = $captured[array_search(DegradationSuite::MCAR_25, DegradationSuite::CONDITIONS, true)];

        foreach ($mcar as $row) {
            $this->assertNotNull($row['y'], 'The target was corrupted.');
        }

        $nulls = 0;
        foreach ($mcar as $row) {
            if ($row['x'] === null) {
                ++$nulls;
            }
        }

        $this->assertGreaterThan(0, $nulls);
    }

    public function test_retained_fraction_falls_with_more_missingness(): void
    {
        $report = $this->suite()->run(
            static fn(array $train, array $test): array => array('accuracy' => 0.9),
            $this->rows(80),
            $this->rows(80),
            array('x'),
            'y',
            true,
            5
        );

        $this->assertSame(1.0, $report['conditions'][DegradationSuite::CLEAN]['retained_fraction']);
        $this->assertLessThan(
            $report['conditions'][DegradationSuite::MCAR_10]['retained_fraction'],
            $report['conditions'][DegradationSuite::MCAR_25]['retained_fraction']
        );
    }

    public function test_noise_scales_with_the_feature_deviation(): void
    {
        $captured = array();
        $rows     = array();
        for ($index = 0; $index < 60; ++$index) {
            $rows[] = array(
                'x'      => 10.0 * $index,
                'flat'   => 5.0,
                'y'      => $index % 2,
            );
        }

        $this->suite()->run(
            static function (array $train, array $test) use (&$captured): array {
                $captured[] = $test;

                return array('accuracy' => 0.9);
            },
            $rows,
            $rows,
            array('x', 'flat'),
            'y',
            true,
            11
        );

        $noisy = $captured[array_search(DegradationSuite::GAUSSIAN_010, DegradationSuite::CONDITIONS, true)];

        foreach ($noisy as $row) {
            $this->assertSame(5.0, $row['flat'], 'A zero-deviation feature received noise.');
        }

        $changed = 0;
        foreach ($noisy as $index => $row) {
            if ($row['x'] !== $rows[$index]['x']) {
                ++$changed;
            }
        }

        $this->assertGreaterThan(0, $changed);
    }

    public function test_training_fraction_keeps_every_class(): void
    {
        $captured = array();

        $this->suite()->run(
            static function (array $train, array $test) use (&$captured): array {
                $captured[] = $train;

                return array('accuracy' => 0.9);
            },
            $this->rows(60),
            $this->rows(60),
            array('x'),
            'y',
            true,
            13
        );

        $reduced = $captured[array_search(DegradationSuite::TRAIN_FRACTION_025, DegradationSuite::CONDITIONS, true)];

        $this->assertLessThan(60, count($reduced));
        $this->assertGreaterThan(0, count($reduced));

        $classes = array();
        foreach ($reduced as $row) {
            $classes[(string) $row['y']] = true;
        }

        $this->assertArrayHasKey('0', $classes);
        $this->assertArrayHasKey('1', $classes);
    }

    public function test_the_worst_case_is_the_largest_adverse_delta(): void
    {
        $report = $this->suite()->run(
            static function (array $train, array $test): array {
                $missing = 0.0;
                foreach ($test as $row) {
                    if ($row['x'] === null) {
                        $missing += 1.0;
                    }
                }
                $missing /= max(1, count($test));

                $accuracy = 0.9 - $missing;
                if (count($train) < 40) {
                    $accuracy -= 0.05;
                }

                return array('accuracy' => $accuracy);
            },
            $this->rows(60),
            $this->rows(60),
            array('x'),
            'y',
            true,
            17
        );

        $this->assertSame(DegradationSuite::MCAR_25, $report['worst_case']);
        $this->assertSame('accuracy', $report['primary_metric']);
        $this->assertGreaterThan(0.1, (float) $report['worst_delta']);
    }

    public function test_a_failing_condition_does_not_abort_the_suite(): void
    {
        $report = $this->suite()->run(
            static function (array $train, array $test): array {
                foreach ($test as $row) {
                    if ($row['x'] === null) {
                        throw new RuntimeException('cannot score');
                    }
                }

                return array('accuracy' => 0.9);
            },
            $this->rows(60),
            $this->rows(60),
            array('x'),
            'y',
            true,
            19
        );

        $this->assertSame('evaluation_failed', $report['conditions'][DegradationSuite::MCAR_10]['error']);
        $this->assertSame(0.9, $report['conditions'][DegradationSuite::CLEAN]['metrics']['accuracy']);
        $this->assertNull($report['worst_case']);
    }

    public function test_a_subset_of_conditions_still_includes_clean(): void
    {
        $report = $this->suite()->run(
            static fn(array $train, array $test): array => array('accuracy' => 0.9),
            $this->rows(60),
            $this->rows(60),
            array('x'),
            'y',
            true,
            23,
            array('conditions' => array(DegradationSuite::MCAR_10))
        );

        $this->assertSame(
            array(DegradationSuite::CLEAN, DegradationSuite::MCAR_10),
            $report['conditions_run']
        );
    }

    private function suite(): DegradationSuite
    {
        return new DegradationSuite();
    }

        /** @return callable(array,array): array<string,float> */
        private function evaluator(): callable
        {
            return static function (array $train, array $test): array {
                $missing = 0;
                foreach ($test as $row) {
                    if (array_key_exists('x', $row) && $row['x'] === null) {
                        ++$missing;
                    }
                }

                return array('accuracy' => 0.9 - ($missing / max(1, count($test))));
            };
        }

    /** @return list<array<string,mixed>> */
    private function rows(int $count): array
    {
        $rows = array();
        for ($index = 0; $index < $count; ++$index) {
            $rows[] = array(
                'x' => (float) $index,
                'y' => $index % 2,
            );
        }

        return $rows;
    }
}
