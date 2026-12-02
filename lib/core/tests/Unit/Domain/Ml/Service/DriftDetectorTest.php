<?php

/**
 * Drift detector tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\DriftDetector;
use Nvoos\Core\Domain\Ml\ValueObject\DriftReport;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use PHPUnit\Framework\TestCase;

final class DriftDetectorTest extends TestCase
{
    public function test_identical_distributions_are_stable(): void
    {
        $rows  = $this->numericRows(1, 100);
        $spec  = new FeatureSpec(array('x'));
        $report = (new DriftDetector())->compare($spec, $rows, $rows);

        $this->assertSame(DriftReport::STATUS_STABLE, $report->overallStatus);
        $this->assertNotNull($report->overallPsi);
        $this->assertLessThan(1.0e-6, $report->overallPsi);
        $this->assertArrayHasKey('x', $report->features);
        $this->assertSame(100, $report->referenceRows);
    }

    public function test_shifted_numeric_distribution_is_significant(): void
    {
        $spec   = new FeatureSpec(array('x'));
        $report = (new DriftDetector())->compare(
            $spec,
            $this->numericRows(1, 100),
            $this->numericRows(1001, 1100)
        );

        $this->assertSame(DriftReport::STATUS_SIGNIFICANT, $report->overallStatus);
        $this->assertGreaterThan(0.25, $report->overallPsi);
        $this->assertSame('numeric', $report->features['x']['type']);
    }

    public function test_categorical_shift_is_significant(): void
    {
        $spec     = new FeatureSpec(array('c'), array('c' => 'categorical'));
        $reference = array();
        $current   = array();
        for ($index = 0; $index < 20; $index++) {
            $reference[] = array('c' => 'a');
            $current[]   = array('c' => 'b');
        }

        $report = (new DriftDetector())->compare($spec, $reference, $current);

        $this->assertSame(DriftReport::STATUS_SIGNIFICANT, $report->overallStatus);
        $this->assertSame('categorical', $report->features['c']['type']);
    }

    public function test_absent_feature_is_reported_and_skipped(): void
    {
        $spec   = new FeatureSpec(array('x'));
        $report = (new DriftDetector())->compare(
            $spec,
            $this->numericRows(1, 10),
            array(array('other' => 1), array('other' => 2))
        );

        $this->assertContains('drift_feature_missing:x', $report->warnings);
        $this->assertNull($report->features['x']['psi']);
        $this->assertSame(DriftReport::STATUS_STABLE, $report->overallStatus);
    }

    public function test_serialisation_round_trip(): void
    {
        $spec   = new FeatureSpec(array('x'));
        $report = (new DriftDetector())->compare($spec, $this->numericRows(1, 20), $this->numericRows(2, 21));
        $restored = DriftReport::fromArray($report->toArray());

        $this->assertSame($report->toArray(), $restored->toArray());
    }

    /**
     * @return list<array<string,float>>
     */
    private function numericRows(int $from, int $to): array
    {
        $rows = array();
        for ($value = $from; $value <= $to; $value++) {
            $rows[] = array('x' => (float) $value);
        }

        return $rows;
    }
}
