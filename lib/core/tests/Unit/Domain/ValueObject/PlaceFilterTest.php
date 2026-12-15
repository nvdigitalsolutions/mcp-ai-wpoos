<?php

/**
 * Tests for the directory filter.
 *
 * The cases are the rules the class states: an exact price tier, one amenity
 * matched case-insensitively, a radius that excludes what it cannot place, a
 * centre that orders by distance, and an open/closed test that never treats
 * "unknown" as "closed" and never misses an overnight window.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;
use PHPUnit\Framework\TestCase;

final class PlaceFilterTest extends TestCase
{
    public function test_an_empty_filter_admits_every_place(): void
    {
        $filter = new PlaceFilter();

        $this->assertTrue($filter->isEmpty());
        $this->assertFalse($filter->ordersByDistance());
        $this->assertTrue($filter->admits($this->place()));
    }

    public function test_it_rejects_a_price_level_outside_the_scale(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceFilter(priceLevel: 5);
    }

    public function test_it_rejects_a_zero_price_level(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceFilter(priceLevel: 0);
    }

    public function test_it_rejects_a_radius_without_a_centre(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceFilter(radiusKm: 5.0);
    }

    public function test_it_rejects_a_radius_outside_its_bounds(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceFilter(near: new GeoPoint(18.4, -77.9), radiusKm: 0.0);
    }

    public function test_it_rejects_a_radius_beyond_the_ceiling(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceFilter(near: new GeoPoint(18.4, -77.9), radiusKm: PlaceFilter::MAX_RADIUS_KM + 0.1);
    }

    public function test_it_trims_the_amenity_and_treats_blank_as_absent(): void
    {
        $this->assertSame('Ocean view', (new PlaceFilter(amenity: '  Ocean view '))->amenity);
        $this->assertNull((new PlaceFilter(amenity: '   '))->amenity);
        $this->assertTrue((new PlaceFilter(amenity: '   '))->isEmpty());
    }

    public function test_price_level_is_an_exact_tier(): void
    {
        $place = $this->place(priceLevel: 2);

        $this->assertTrue((new PlaceFilter(priceLevel: 2))->admits($place));
        $this->assertFalse((new PlaceFilter(priceLevel: 3))->admits($place));
        $this->assertFalse((new PlaceFilter(priceLevel: 2))->admits($this->place(priceLevel: null)));
    }

    public function test_an_amenity_matches_ignoring_case_and_space(): void
    {
        $place = $this->place(amenities: array(' Ocean View ', 'Wi-Fi'));

        $this->assertTrue((new PlaceFilter(amenity: 'ocean view'))->admits($place));
        $this->assertTrue((new PlaceFilter(amenity: 'WI-FI'))->admits($place));
        $this->assertFalse((new PlaceFilter(amenity: 'Pool'))->admits($place));
    }

    public function test_distance_is_the_great_circle_in_kilometres(): void
    {
        $filter = new PlaceFilter(near: new GeoPoint(18.4, -77.9));

        $this->assertSame(0.0, round((float) $filter->distanceKm($this->place(coordinates: new GeoPoint(18.4, -77.9))), 6));

        $oneDegree = $filter->distanceKm($this->place(coordinates: new GeoPoint(19.4, -77.9)));

        $this->assertNotNull($oneDegree);
        $this->assertGreaterThan(110.0, $oneDegree);
        $this->assertLessThan(112.0, $oneDegree);
    }

    public function test_distance_is_null_without_a_centre_or_a_position(): void
    {
        $this->assertNull((new PlaceFilter())->distanceKm($this->place(coordinates: new GeoPoint(18.4, -77.9))));
        $this->assertNull((new PlaceFilter(near: new GeoPoint(18.4, -77.9)))->distanceKm($this->place()));
    }

    public function test_a_radius_excludes_a_place_beyond_it(): void
    {
        $filter = new PlaceFilter(near: new GeoPoint(18.4, -77.9), radiusKm: 5.0);

        $this->assertTrue($filter->admits($this->place(coordinates: new GeoPoint(18.41, -77.9))));
        $this->assertFalse($filter->admits($this->place(coordinates: new GeoPoint(18.45, -77.9))));
    }

    public function test_a_proximity_filter_excludes_a_place_without_coordinates(): void
    {
        $filter = new PlaceFilter(near: new GeoPoint(18.4, -77.9), radiusKm: 5.0);

        $this->assertFalse($filter->admits($this->place()));
    }

    public function test_a_centre_orders_by_distance_even_without_a_radius(): void
    {
        $filter = new PlaceFilter(near: new GeoPoint(18.4, -77.9));

        $this->assertTrue($filter->ordersByDistance());
        $this->assertTrue($filter->admits($this->place(coordinates: new GeoPoint(19.0, -78.5))));
        $this->assertFalse($filter->admits($this->place()));
    }

    public function test_a_closed_day_is_hidden_only_when_asked(): void
    {
        $place = $this->place(hours: array(OpeningHours::closed(DayOfWeek::Monday)));
        $at    = new \DateTimeImmutable('2026-12-14 12:00:00');

        $this->assertFalse((new PlaceFilter(excludeClosed: true, at: $at))->admits($place));
        $this->assertTrue((new PlaceFilter(excludeClosed: false, at: $at))->admits($place));
    }

    public function test_an_unknown_day_is_unknown_not_closed(): void
    {
        $place = $this->place(hours: array(new OpeningHours(DayOfWeek::Monday, '09:00', '17:00')));
        $tuesdayNoon = new \DateTimeImmutable('2026-12-15 12:00:00');

        $this->assertNull((new PlaceFilter(at: $tuesdayNoon))->openState($place));
        $this->assertTrue((new PlaceFilter(excludeClosed: true, at: $tuesdayNoon))->admits($place));
    }

    public function test_a_place_with_no_hours_is_unknown(): void
    {
        $this->assertNull((new PlaceFilter())->openState($this->place()));
        $this->assertTrue((new PlaceFilter(excludeClosed: true))->admits($this->place()));
    }

    public function test_an_overnight_window_covers_the_next_morning(): void
    {
        $place = $this->place(
            hours: array(
                new OpeningHours(DayOfWeek::Friday, '22:00', '02:00'),
                OpeningHours::closed(DayOfWeek::Saturday),
            )
        );

        $earlySaturday = new \DateTimeImmutable('2026-12-19 01:00:00');
        $lateSaturday  = new \DateTimeImmutable('2026-12-19 12:00:00');

        $this->assertTrue((new PlaceFilter(excludeClosed: true, at: $earlySaturday))->admits($place));
        $this->assertFalse((new PlaceFilter(excludeClosed: true, at: $lateSaturday))->admits($place));
    }

    public function test_open_state_reads_the_reference_instant(): void
    {
        $place = $this->place(hours: array(new OpeningHours(DayOfWeek::Monday, '09:00', '17:00')));

        $this->assertTrue((new PlaceFilter(at: new \DateTimeImmutable('2026-12-14 12:00:00')))->openState($place));
        $this->assertFalse((new PlaceFilter(at: new \DateTimeImmutable('2026-12-14 20:00:00')))->openState($place));
    }

    /**
     * @param list<string>        $amenities Amenity labels.
     * @param list<OpeningHours>  $hours     Opening hours.
     */
    private function place(
        ?int $priceLevel = null,
        array $amenities = array(),
        ?GeoPoint $coordinates = null,
        array $hours = array(),
    ): Place {
        return new Place(
            id: 1,
            title: 'Place',
            priceLevel: $priceLevel,
            amenities: $amenities,
            coordinates: $coordinates,
            hours: $hours,
        );
    }
}
