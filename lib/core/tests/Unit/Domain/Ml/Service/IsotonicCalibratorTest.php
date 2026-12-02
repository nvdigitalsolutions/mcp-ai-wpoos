<?php

/**
 * Isotonic calibrator tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\Service\IsotonicCalibrator;
use PHPUnit\Framework\TestCase;

final class IsotonicCalibratorTest extends TestCase
{
    public function test_fit_produces_a_monotone_map(): void
    {
        $calibrator = (new IsotonicCalibrator())->fit(
            array(0.1, 0.1, 0.2, 0.2, 0.8, 0.8, 0.9, 0.9),
            array(0, 0, 0, 1, 1, 1, 1, 0)
        );

        $this->assertTrue($calibrator->isFitted());

        $grid     = array(0.0, 0.1, 0.2, 0.4, 0.6, 0.8, 0.9, 1.0);
        $previous = -1.0;
        foreach ($calibrator->transform($grid) as $value) {
            $this->assertGreaterThanOrEqual(0.0, $value);
            $this->assertLessThanOrEqual(1.0, $value);
            $this->assertGreaterThanOrEqual($previous, $value);
            $previous = $value;
        }
    }

    public function test_transform_before_fit_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new IsotonicCalibrator())->transform(array(0.5));
    }

    public function test_fit_requires_two_rows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new IsotonicCalibrator())->fit(array(0.5), array(1));
    }

    public function test_serialisation_round_trip(): void
    {
        $calibrator = (new IsotonicCalibrator())->fit(
            array(0.1, 0.2, 0.8, 0.9),
            array(0, 0, 1, 1)
        );

        $restored = IsotonicCalibrator::fromArray($calibrator->toArray());

        $this->assertTrue($restored->isFitted());
        $this->assertSame($calibrator->knots(), $restored->knots());
        $this->assertSame(
            $calibrator->transform(array(0.15, 0.5, 0.85)),
            $restored->transform(array(0.15, 0.5, 0.85))
        );
    }
}
