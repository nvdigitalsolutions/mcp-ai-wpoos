<?php

/**
 * Page-Hinkley drift detector tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service\Drift;

use Nvoos\Core\Domain\Ml\Service\Drift\DriftRequest;
use Nvoos\Core\Domain\Ml\Service\Drift\DriftSignal;
use Nvoos\Core\Domain\Ml\Service\Drift\PageHinkleyDriftDetector;
use PHPUnit\Framework\TestCase;

final class PageHinkleyDriftDetectorTest extends TestCase
{
    public function test_a_persistent_mean_increase_is_detected(): void
    {
        $signal = $this->detector()->detect(new DriftRequest(
            currentSignal: array_merge(array_fill(0, 50, 0.1), array_fill(0, 50, 0.5))
        ));

        $this->assertTrue($signal->detected);
        $this->assertSame(DriftSignal::SEVERITY_SIGNIFICANT, $signal->severity);
        $this->assertSame(5.0, $signal->threshold);
        $this->assertGreaterThan(5.0, (float) $signal->statistic);
        $this->assertIsInt($signal->metadata['change_index']);
        $this->assertGreaterThanOrEqual(50, $signal->metadata['change_index']);
        $this->assertLessThan(80, $signal->metadata['change_index']);
        $this->assertSame(49, $signal->metadata['change_point']);
        $this->assertSame('increase', $signal->metadata['direction']);
    }

    public function test_a_stable_signal_does_not_fire(): void
    {
        $signal = $this->detector()->detect(new DriftRequest(
            currentSignal: array_fill(0, 80, 0.1)
        ));

        $this->assertFalse($signal->detected);
        $this->assertSame(DriftSignal::SEVERITY_STABLE, $signal->severity);
        $this->assertSame(0.0, $signal->statistic);
        $this->assertNull($signal->metadata['change_index']);
        $this->assertNull($signal->metadata['change_point']);
    }

    public function test_a_missing_signal_reports_no_signal(): void
    {
        $signal = $this->detector()->detect(new DriftRequest());

        $this->assertFalse($signal->detected);
        $this->assertSame('no_signal', $signal->metadata['reason']);
    }

    public function test_a_reference_signal_supplies_the_baseline(): void
    {
        $without = $this->detector()->detect(new DriftRequest(
            currentSignal: array_merge(array_fill(0, 50, 0.1), array_fill(0, 50, 0.5))
        ));

        $with = $this->detector()->detect(new DriftRequest(
            referenceSignal: array_fill(0, 40, 0.1),
            currentSignal: array_merge(array_fill(0, 50, 0.1), array_fill(0, 50, 0.5))
        ));

        $this->assertTrue($with->metadata['reference_signal_used']);
        $this->assertFalse($without->metadata['reference_signal_used']);
        $this->assertSame(0.1, $with->metadata['baseline']);
        $this->assertEqualsWithDelta(0.1, $without->metadata['baseline'], 0.0001);
    }

    public function test_alpha_derives_the_threshold_when_lambda_is_absent(): void
    {
        $signal = $this->detector()->detect(new DriftRequest(
            currentSignal: array_merge(array_fill(0, 50, 0.1), array_fill(0, 50, 0.5)),
            thresholds: array('alpha' => 0.01)
        ));

        $this->assertEqualsWithDelta(-log(0.01), (float) $signal->threshold, 1.0e-9);
    }

    public function test_an_explicit_lambda_overrides_alpha(): void
    {
        $signal = $this->detector()->detect(new DriftRequest(
            currentSignal: array_merge(array_fill(0, 50, 0.1), array_fill(0, 50, 0.5)),
            thresholds: array('lambda' => 1.5, 'alpha' => 0.001)
        ));

        $this->assertSame(1.5, $signal->threshold);
    }

    public function test_a_negative_delta_falls_back_to_the_default(): void
    {
        $signal = $this->detector()->detect(new DriftRequest(
            currentSignal: array_merge(array_fill(0, 50, 0.1), array_fill(0, 50, 0.5)),
            thresholds: array('delta' => -1.0)
        ));

        $this->assertSame(PageHinkleyDriftDetector::DEFAULT_DELTA, $signal->metadata['delta']);
    }

    public function test_non_numeric_samples_are_dropped_and_counted(): void
    {
        $signal = $this->detector()->detect(new DriftRequest(
            currentSignal: array(0.1, 0.1, 'nope', 0.1, null)
        ));

        $this->assertSame(2, $signal->metadata['dropped']);
        $this->assertSame(3, $signal->metadata['samples']);
    }

    private function detector(): PageHinkleyDriftDetector
    {
        return new PageHinkleyDriftDetector();
    }
}
