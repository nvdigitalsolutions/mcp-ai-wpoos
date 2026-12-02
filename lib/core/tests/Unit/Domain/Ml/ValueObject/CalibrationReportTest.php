<?php

/**
 * Calibration report tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\ValueObject;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\ValueObject\CalibrationReport;
use PHPUnit\Framework\TestCase;

final class CalibrationReportTest extends TestCase
{
    public function test_perfect_predictions_score_near_zero(): void
    {
        $report = CalibrationReport::fromBinary(
            array(0.001, 0.001, 0.999, 0.999),
            array(0, 0, 1, 1),
            'none',
            4
        );

        $this->assertSame(4, $report->sampleCount);
        $this->assertNotNull($report->brier);
        $this->assertLessThan(0.01, $report->brier);
        $this->assertNotNull($report->ece);
        $this->assertLessThan(0.05, $report->ece);
        $this->assertCount(4, $report->bins);
    }

    public function test_miscalibrated_predictions_have_high_ece(): void
    {
        $report = CalibrationReport::fromBinary(
            array(0.9, 0.9, 0.9, 0.9),
            array(0, 0, 0, 0),
            'none',
            10
        );

        $this->assertNotNull($report->ece);
        $this->assertGreaterThan(0.8, $report->ece);
        $this->assertGreaterThan(0.8, (float) $report->brier);
    }

    public function test_empty_input_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CalibrationReport::fromBinary(array(), array());
    }

    public function test_serialisation_round_trip(): void
    {
        $report   = CalibrationReport::fromBinary(array(0.2, 0.8), array(0, 1), 'sigmoid', 5);
        $restored = CalibrationReport::fromArray($report->toArray());

        $this->assertSame($report->method, $restored->method);
        $this->assertSame($report->sampleCount, $restored->sampleCount);
        $this->assertSame($report->brier, $restored->brier);
        $this->assertSame($report->toArray(), $restored->toArray());
    }
}
