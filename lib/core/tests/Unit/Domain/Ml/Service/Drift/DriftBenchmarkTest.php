<?php

/**
 * Drift benchmark tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service\Drift;

use Nvoos\Core\Domain\Ml\Service\Drift\DriftBenchmark;
use Nvoos\Core\Domain\Ml\Service\Drift\KswinDriftDetector;
use Nvoos\Core\Domain\Ml\Service\Drift\PageHinkleyDriftDetector;
use Nvoos\Core\Domain\Ml\Service\Drift\PsiDriftDetector;
use PHPUnit\Framework\TestCase;

final class DriftBenchmarkTest extends TestCase
{
    public function test_the_report_covers_every_detector_and_scenario(): void
    {
        $report = $this->benchmark();

        $this->assertSame(42, $report['seed']);

        foreach (DriftBenchmark::SCENARIOS as $scenario) {
            $this->assertArrayHasKey($scenario, $report['scenarios']);

            foreach (array('psi', 'kswin', 'page_hinkley') as $detector) {
                $this->assertArrayHasKey($scenario, $report['results'][$detector]);
                $this->assertArrayHasKey('mcc', $report['results'][$detector][$scenario]);
                $this->assertArrayHasKey('mean_time_to_detection', $report['results'][$detector][$scenario]);
                $this->assertArrayHasKey('false_alarm_rate', $report['results'][$detector][$scenario]);
                $this->assertArrayHasKey('runtime_ms', $report['results'][$detector][$scenario]);
            }
        }
    }

    public function test_the_stable_scenario_has_no_ground_truth_drift(): void
    {
        $report = $this->benchmark();

        $this->assertNull($report['scenarios']['stable']['change_at']);

        foreach (array('psi', 'kswin', 'page_hinkley') as $detector) {
            $this->assertNull($report['results'][$detector]['stable']['mcc']);
            $this->assertNull($report['results'][$detector]['stable']['mean_time_to_detection']);
        }
    }

    public function test_a_sudden_shift_is_detected_by_the_distribution_detectors(): void
    {
        $report = $this->benchmark();

        $this->assertNotNull($report['results']['psi']['sudden']['mean_time_to_detection']);
        $this->assertNotNull($report['results']['kswin']['sudden']['mean_time_to_detection']);
        $this->assertNotNull($report['results']['page_hinkley']['sudden']['mean_time_to_detection']);
    }

    public function test_the_aggregate_reports_one_row_per_detector(): void
    {
        $report = $this->benchmark();

        foreach (array('psi', 'kswin', 'page_hinkley') as $detector) {
            $this->assertArrayHasKey($detector, $report['aggregate']);
            $this->assertArrayHasKey('mcc', $report['aggregate'][$detector]);
            $this->assertArrayHasKey('false_alarm_rate', $report['aggregate'][$detector]);
            $this->assertArrayHasKey('runtime_ms', $report['aggregate'][$detector]);
            $this->assertSame(4, $report['aggregate'][$detector]['scenarios']);
            $this->assertGreaterThan(0.0, (float) $report['aggregate'][$detector]['runtime_ms']);
        }
    }

    public function test_the_same_seed_produces_identical_results(): void
    {
        $this->assertSame(
            $this->without_timings($this->benchmark()),
            $this->without_timings($this->benchmark())
        );
    }

    /**
     * Strip the wall-clock fields, which cannot be deterministic.
     *
     * @param array<string,mixed> $report Benchmark report.
     *
     * @return array<string,mixed>
     */
    private function without_timings(array $report): array
    {
        foreach ($report['results'] as $detector => $scenarios) {
            foreach ($scenarios as $scenario => $result) {
                unset($report['results'][$detector][$scenario]['runtime_ms']);
            }
        }

        foreach ($report['aggregate'] as $detector => $aggregate) {
            unset($report['aggregate'][$detector]['runtime_ms']);
        }

        return $report;
    }

    /** @return array<string,mixed> */
    private function benchmark(): array
    {
        return (new DriftBenchmark())->run(
            array(
                new PsiDriftDetector(),
                new KswinDriftDetector(),
                new PageHinkleyDriftDetector(),
            ),
            42,
            array(
                'steps'          => 80,
                'window'         => 30,
                'warmup'         => 20,
                'reference_size' => 60,
                'shift'          => 2.0,
            )
        );
    }
}
