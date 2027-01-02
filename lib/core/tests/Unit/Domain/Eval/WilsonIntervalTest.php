<?php

/**
 * Tests for the Wilson score interval.
 *
 * These pin the properties the provider matrix relies on: the interval stays
 * inside [0, 1], widens as the sample shrinks, and never reports a boundary
 * rate as certain.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNames.evalFound -- False positive: PHP 8.0+ allows reserved keywords as namespace segments.
namespace Nvoos\Core\Tests\Unit\Domain\Eval;

use Nvoos\Core\Domain\Service\Eval\WilsonInterval;
use PHPUnit\Framework\TestCase;

final class WilsonIntervalTest extends TestCase
{
    public function test_empty_sample_is_the_whole_unit_interval(): void
    {
        $interval = WilsonInterval::score(0, 0);

        $this->assertSame(0.0, $interval['low']);
        $this->assertSame(1.0, $interval['high']);
        $this->assertSame(0.0, $interval['estimate']);
    }

    public function test_perfect_score_still_has_uncertainty(): void
    {
        $interval = WilsonInterval::score(10, 10);

        $this->assertSame(1.0, $interval['estimate']);
        $this->assertGreaterThan(0.70, $interval['low']);
        $this->assertLessThan(0.75, $interval['low']);
        $this->assertSame(1.0, $interval['high']);
    }

    public function test_zero_score_still_has_uncertainty(): void
    {
        $interval = WilsonInterval::score(0, 10);

        $this->assertSame(0.0, $interval['estimate']);
        $this->assertSame(0.0, $interval['low']);
        $this->assertGreaterThan(0.25, $interval['high']);
        $this->assertLessThan(0.30, $interval['high']);
    }

    public function test_half_score_is_centred(): void
    {
        $interval = WilsonInterval::score(5, 10);

        $this->assertSame(0.5, $interval['estimate']);
        $this->assertEqualsWithDelta(0.2366, $interval['low'], 0.0005);
        $this->assertEqualsWithDelta(0.7634, $interval['high'], 0.0005);
    }

    public function test_interval_narrows_as_the_sample_grows(): void
    {
        $small = WilsonInterval::score(5, 10);
        $large = WilsonInterval::score(50, 100);

        $small_width = $small['high'] - $small['low'];
        $large_width = $large['high'] - $large['low'];

        $this->assertGreaterThan($large_width, $small_width);
        $this->assertEqualsWithDelta(0.4038, $large['low'], 0.0005);
        $this->assertEqualsWithDelta(0.5962, $large['high'], 0.0005);
    }

    public function test_interval_is_clamped_to_the_unit_range(): void
    {
        foreach (array(WilsonInterval::score(0, 1), WilsonInterval::score(1, 1)) as $interval) {
            $this->assertGreaterThanOrEqual(0.0, $interval['low']);
            $this->assertLessThanOrEqual(1.0, $interval['high']);
        }
    }

    public function test_overlapping_intervals_are_indistinguishable(): void
    {
        $this->assertTrue(
            WilsonInterval::overlaps(
                WilsonInterval::score(5, 10),
                WilsonInterval::score(6, 10)
            )
        );
    }

    public function test_clear_separation_does_not_overlap(): void
    {
        $this->assertFalse(
            WilsonInterval::overlaps(
                WilsonInterval::score(0, 100),
                WilsonInterval::score(100, 100)
            )
        );
    }

    public function test_successes_cannot_exceed_total(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WilsonInterval::score(11, 10);
    }

    public function test_negative_counts_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WilsonInterval::score(-1, 10);
    }

    public function test_non_positive_quantile_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WilsonInterval::score(5, 10, 0.0);
    }

    public function test_non_finite_quantile_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WilsonInterval::score(5, 10, \INF);
    }
}
