<?php

/**
 * Tests for the isotonic calibration fitter.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Provider\Confidence\Calibration;

use Nvoos\Core\Application\Provider\Confidence\Calibration\IsotonicFitter;
use PHPUnit\Framework\TestCase;

final class IsotonicFitterTest extends TestCase
{
    public function test_ordered_data_is_preserved(): void
    {
        $points = (new IsotonicFitter())->fit(
            array(
                array( 'confidence' => 0.1, 'correct' => false ),
                array( 'confidence' => 0.5, 'correct' => false ),
                array( 'confidence' => 0.9, 'correct' => true ),
            )
        );

        $this->assertCount(3, $points);
        $this->assertSame(0.1, $points[0]['raw']);
        $this->assertSame(0.0, $points[0]['calibrated']);
        $this->assertSame(0.9, $points[2]['raw']);
        $this->assertSame(1.0, $points[2]['calibrated']);
    }

    public function test_pools_adjacent_violators(): void
    {
        // Outcomes 1,0,1,0 pool into two flat blocks of 0.5.
        $points = (new IsotonicFitter())->fit(
            array(
                array( 'confidence' => 0.0, 'correct' => true ),
                array( 'confidence' => 0.33, 'correct' => false ),
                array( 'confidence' => 0.66, 'correct' => true ),
                array( 'confidence' => 1.0, 'correct' => false ),
            )
        );

        $this->assertCount(2, $points);
        $this->assertEqualsWithDelta(0.5, $points[0]['calibrated'], 1.0e-9);
        $this->assertEqualsWithDelta(0.5, $points[1]['calibrated'], 1.0e-9);
        $this->assertLessThan($points[1]['raw'], $points[0]['raw']);
    }

    public function test_duplicate_confidences_are_pooled_first(): void
    {
        $points = (new IsotonicFitter())->fit(
            array(
                array( 'confidence' => 0.5, 'correct' => true ),
                array( 'confidence' => 0.5, 'correct' => false ),
            )
        );

        $this->assertCount(1, $points);
        $this->assertSame(0.5, $points[0]['raw']);
        $this->assertSame(0.5, $points[0]['calibrated']);
    }

    public function test_output_is_monotonic_for_mixed_data(): void
    {
        $samples = array();

        for ($index = 0; $index < 40; $index++) {
            $samples[] = array(
                'confidence' => ( $index % 20 ) / 20,
                'correct'    => 0 === $index % 3,
            );
        }

        $points = (new IsotonicFitter())->fit($samples);

        $this->assertNotEmpty($points);

        $last_raw = -1.0;
        $last_cal = 0.0;

        foreach ($points as $point) {
            $this->assertGreaterThan($last_raw, $point['raw']);
            $this->assertGreaterThanOrEqual($last_cal, $point['calibrated']);

            $last_raw = $point['raw'];
            $last_cal = $point['calibrated'];
        }
    }

    public function test_ignores_malformed_samples_and_empty_input(): void
    {
        $fitter = new IsotonicFitter();

        $this->assertSame(array(), $fitter->fit(array()));
        $this->assertSame(array(), $fitter->fit(array( 'nope', array( 'correct' => true ) )));
    }
}
