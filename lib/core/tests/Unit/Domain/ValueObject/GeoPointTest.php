<?php

/**
 * Tests for the GeoPoint value object.
 *
 * The cases that matter are the ones a directory actually receives: coordinates
 * stored as strings in legacy meta, a placeholder null island, and a mapping bug
 * that swaps the pair out of range. The last must throw rather than clamp.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\ValueObject\GeoPoint;
use PHPUnit\Framework\TestCase;

final class GeoPointTest extends TestCase
{
    public function test_it_holds_a_valid_pair(): void
    {
        $point = new GeoPoint(18.364123, -78.351987);

        $this->assertSame(18.364123, $point->latitude);
        $this->assertSame(-78.351987, $point->longitude);
        $this->assertSame(array(18.364123, -78.351987), $point->toPair());
    }

    public function test_it_refuses_an_out_of_range_latitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GeoPoint(91.0, 0.0);
    }

    public function test_it_refuses_an_out_of_range_longitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GeoPoint(0.0, 181.0);
    }

    public function test_it_refuses_a_non_finite_value(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GeoPoint(NAN, 0.0);
    }

    public function test_null_island_is_recognised(): void
    {
        $this->assertTrue((new GeoPoint(0.0, 0.0))->isNullIsland());
        $this->assertFalse((new GeoPoint(0.0, 0.1))->isNullIsland());
    }

    public function test_from_array_accepts_numeric_strings(): void
    {
        $point = GeoPoint::fromArray(array('latitude' => '18.364123', 'longitude' => '-78.351987'));

        $this->assertNotNull($point);
        $this->assertSame(18.364123, $point->latitude);
        $this->assertSame(-78.351987, $point->longitude);
    }

    public function test_from_array_accepts_the_lat_lng_aliases(): void
    {
        $point = GeoPoint::fromArray(array('lat' => 18.3, 'lng' => -78.3));

        $this->assertNotNull($point);
        $this->assertSame(18.3, $point->latitude);
    }

    public function test_from_array_returns_null_for_missing_or_invalid_pairs(): void
    {
        $this->assertNull(GeoPoint::fromArray(array()));
        $this->assertNull(GeoPoint::fromArray(array('latitude' => 'north', 'longitude' => -78.3)));
        $this->assertNull(GeoPoint::fromArray(array('latitude' => 91.0, 'longitude' => -78.3)));
    }
}
