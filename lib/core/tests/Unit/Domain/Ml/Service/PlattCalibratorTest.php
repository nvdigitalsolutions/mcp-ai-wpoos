<?php

/**
 * Platt calibrator tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\Service\PlattCalibrator;
use PHPUnit\Framework\TestCase;

final class PlattCalibratorTest extends TestCase
{
    public function test_fit_produces_bounded_monotone_probabilities(): void
    {
        $probabilities = array();
        $labels        = array();
        for ($index = 1; $index <= 10; $index++) {
            $probabilities[] = $index / 11.0;
            $labels[]        = $index > 5 ? 1 : 0;
        }

        $calibrator = new PlattCalibrator();
        $this->assertSame($calibrator, $calibrator->fit($probabilities, $labels));
        $this->assertTrue($calibrator->isFitted());

        $calibrated = $calibrator->transform(array(0.05, 0.25, 0.5, 0.75, 0.95));

        $this->assertCount(5, $calibrated);
        for ($index = 1; $index < count($calibrated); $index++) {
            $this->assertGreaterThanOrEqual($calibrated[$index - 1], $calibrated[$index]);
        }

        foreach ($calibrated as $value) {
            $this->assertGreaterThan(0.0, $value);
            $this->assertLessThan(1.0, $value);
        }
    }

    public function test_transform_before_fit_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PlattCalibrator())->transform(array(0.5));
    }

    public function test_fit_requires_both_classes(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PlattCalibrator())->fit(array(0.1, 0.2, 0.3), array(0, 0, 0));
    }

    public function test_serialisation_round_trip(): void
    {
        $calibrator = (new PlattCalibrator())->fit(
            array(0.1, 0.2, 0.8, 0.9),
            array(0, 0, 1, 1)
        );

        $restored = PlattCalibrator::fromArray($calibrator->toArray());

        $this->assertTrue($restored->isFitted());
        $this->assertSame($calibrator->slope(), $restored->slope());
        $this->assertSame($calibrator->intercept(), $restored->intercept());
        $this->assertSame(
            $calibrator->transform(array(0.3, 0.7)),
            $restored->transform(array(0.3, 0.7))
        );
    }
}
