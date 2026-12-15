<?php

/**
 * PSI drift detector wrapper tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service\Drift;

use Nvoos\Core\Domain\Ml\Service\Drift\DriftRequest;
use Nvoos\Core\Domain\Ml\Service\Drift\PsiDriftDetector;
use Nvoos\Core\Domain\Ml\Service\DriftDetector;
use Nvoos\Core\Domain\Ml\ValueObject\DriftReport;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use PHPUnit\Framework\TestCase;

final class PsiDriftDetectorTest extends TestCase
{
    public function test_the_wrapper_preserves_the_report_exactly(): void
    {
        $spec      = $this->spec();
        $reference = $this->rows(1.0, 50);
        $current   = $this->rows(1000.0, 50);

        $report = (new DriftDetector())->compare($spec, $reference, $current, 5);
        $signal = (new PsiDriftDetector())->detect(new DriftRequest($spec, $reference, $current, bins: 5));

        $this->assertSame(PsiDriftDetector::NAME, $signal->detector);
        $this->assertTrue($signal->detected);
        $this->assertSame($report->overallPsi, $signal->statistic);
        $this->assertSame($report->overallStatus, $signal->severity);
        $this->assertSame($report->features, $signal->features);
        $this->assertSame(DriftReport::STATUS_SIGNIFICANT, $signal->severity);
        $this->assertSame(PsiDriftDetector::DRIFT_THRESHOLD, $signal->threshold);
        $this->assertTrue($signal->isAlert());
    }

    public function test_an_unchanged_window_is_stable(): void
    {
        $spec = $this->spec();
        $rows = $this->rows(1.0, 50);

        $signal = (new PsiDriftDetector())->detect(new DriftRequest($spec, $rows, $rows));

        $this->assertFalse($signal->detected);
        $this->assertSame(DriftReport::STATUS_STABLE, $signal->severity);
        $this->assertFalse($signal->isAlert());
    }

    public function test_a_missing_window_reports_no_signal(): void
    {
        $signal = (new PsiDriftDetector())->detect(new DriftRequest());

        $this->assertFalse($signal->detected);
        $this->assertNull($signal->statistic);
        $this->assertSame('missing_rows', $signal->metadata['reason']);
    }

    public function test_the_bin_count_is_clamped_as_the_detector_clamps_it(): void
    {
        $spec      = $this->spec();
        $reference = $this->rows(1.0, 50);
        $current   = $this->rows(1000.0, 50);

        $request = new DriftRequest($spec, $reference, $current, bins: 1);

        $this->assertSame(2, $request->effectiveBins());
        $this->assertSame(2, (new PsiDriftDetector())->detect($request)->metadata['bins']);
    }

    private function spec(): FeatureSpec
    {
        return new FeatureSpec(array('x'), array('x' => 'numeric'));
    }

    /** @return list<array<string,mixed>> */
    private function rows(float $start, int $count): array
    {
        $rows = array();
        for ($index = 0; $index < $count; ++$index) {
            $rows[] = array('x' => $start + $index);
        }

        return $rows;
    }
}
