<?php

/**
 * Tests for calibration quality metrics.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Provider\Confidence\Calibration;

use InvalidArgumentException;
use Nvoos\Core\Application\Provider\Confidence\Calibration\CalibrationMetrics;
use PHPUnit\Framework\TestCase;

final class CalibrationMetricsTest extends TestCase
{
    public function test_brier_scores_known_cases(): void
    {
        $brier = (new CalibrationMetrics())->brier(
            array(
                array( 'confidence' => 0.9, 'correct' => true ),
                array( 'confidence' => 0.1, 'correct' => false ),
            )
        );

        $this->assertEqualsWithDelta(0.01, $brier, 1.0e-9);
    }

    public function test_ece_scores_known_cases(): void
    {
        $ece = (new CalibrationMetrics())->ece(
            array(
                array( 'confidence' => 0.9, 'correct' => true ),
                array( 'confidence' => 0.1, 'correct' => false ),
            )
        );

        $this->assertEqualsWithDelta(0.1, $ece, 1.0e-9);
    }

    public function test_ece_with_one_bin_is_the_absolute_gap(): void
    {
        $ece = (new CalibrationMetrics())->ece(
            array(
                array( 'confidence' => 0.9, 'correct' => true ),
                array( 'confidence' => 0.1, 'correct' => true ),
            ),
            1
        );

        $this->assertEqualsWithDelta(0.5, $ece, 1.0e-9);
    }

    public function test_ignores_malformed_samples(): void
    {
        $ece = (new CalibrationMetrics())->ece(
            array(
                'nope',
                array( 'correct' => true ),
                array( 'confidence' => 0.5, 'correct' => true ),
            )
        );

        $this->assertEqualsWithDelta(0.5, $ece, 1.0e-9);
    }

    public function test_empty_input_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new CalibrationMetrics())->brier(array());
    }

    public function test_zero_bins_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new CalibrationMetrics())->ece(array( array( 'confidence' => 0.5, 'correct' => true ) ), 0);
    }
}
