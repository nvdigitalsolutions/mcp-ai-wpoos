<?php

/**
 * Tests for the Place aggregate.
 *
 * The cases that matter are the ones a migration produces: a thin record with
 * only a title, a source with two entries for the same day, a null island, and
 * a provider sync that must change identifiers and nothing else.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Entity;

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use PHPUnit\Framework\TestCase;

final class PlaceTest extends TestCase
{
    public function test_a_thin_record_is_valid(): void
    {
        $place = new Place(null, 'Thin Place');

        $this->assertSame('Thin Place', $place->title);
        $this->assertNull($place->address);
        $this->assertFalse($place->hasCoordinates());
        $this->assertFalse($place->hasEligibleRating());
        $this->assertSame(array(), $place->hours);
    }

    public function test_a_title_is_required(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Place(null, '   ');
    }

    public function test_a_price_level_is_bounded(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Place(null, 'Test', priceLevel: 5);
    }

    public function test_a_negative_view_count_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Place(null, 'Test', views: -1);
    }

    public function test_a_repeated_day_is_a_data_error(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Place(
            null,
            'Test',
            hours: array(
                new OpeningHours(DayOfWeek::Monday, '09:00', '17:00'),
                new OpeningHours(DayOfWeek::Monday, '10:00', '16:00'),
            ),
        );
    }

    public function test_a_hour_entry_must_be_a_value_object(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Place(null, 'Test', hours: array('09:00 - 17:00'));
    }

    public function test_with_provider_ids_changes_only_the_identifiers(): void
    {
        $place = new Place(
            null,
            'Rick\'s Cafe',
            address: new PlaceAddress('West End Road', 'Negril'),
            rating: new PlaceRating(4.5, 18),
            categories: array(new PlaceTerm(11, 'Restaurant', 'restaurant')),
        );

        $synced = $place->withProviderIds('1234567', 'ricks-cafe', 'abc123def4567890');

        $this->assertSame('1234567', $synced->tripadvisorLocationId);
        $this->assertSame('ricks-cafe', $synced->bookingHotelId);
        $this->assertSame('abc123def4567890', $synced->ubereatsStoreId);
        $this->assertSame($place->title, $synced->title);
        $this->assertSame($place->address, $synced->address);
        $this->assertSame($place->rating, $synced->rating);
        $this->assertSame($place->categories, $synced->categories);
    }

    public function test_with_provider_ids_keeps_existing_values_when_given_null(): void
    {
        $place = new Place(null, 'Test', tripadvisorLocationId: '1234567');
        $synced = $place->withProviderIds(null, 'ricks-cafe');

        $this->assertSame('1234567', $synced->tripadvisorLocationId);
        $this->assertSame('ricks-cafe', $synced->bookingHotelId);
    }

    public function test_with_socials_replaces_the_profiles_and_keeps_every_other_fact(): void
    {
        $place = new Place(
            null,
            'Rick\'s Cafe',
            'Body',
            'ricks-cafe',
            address: new PlaceAddress('West End Road', 'Negril'),
            rating: new PlaceRating(4.5, 18),
            tripadvisorLocationId: '1234567',
        );

        $synced = $place->withSocials(
            new PlaceSocials(tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567')
        );

        $this->assertSame(
            'https://www.tripadvisor.com/Restaurant_Review-d1234567',
            $synced->socials->tripadvisor
        );
        $this->assertSame('Rick\'s Cafe', $synced->title);
        $this->assertSame('ricks-cafe', $synced->slug);
        $this->assertSame('West End Road', $synced->address?->street);
        $this->assertSame(4.5, $synced->rating?->value);
        $this->assertSame('1234567', $synced->tripadvisorLocationId);
    }

    public function test_null_island_does_not_count_as_coordinates(): void
    {
        $this->assertFalse((new Place(null, 'Test', coordinates: new GeoPoint(0.0, 0.0)))->hasCoordinates());
        $this->assertTrue((new Place(null, 'Test', coordinates: new GeoPoint(18.3, -78.3)))->hasCoordinates());
    }

    public function test_to_array_carries_the_facts_a_renderer_reads(): void
    {
        $place = new Place(
            null,
            'Rick\'s Cafe',
            address: new PlaceAddress('West End Road', 'Negril', null, null, 'JM'),
            coordinates: new GeoPoint(18.364123, -78.351987),
            rating: new PlaceRating(4.5, 18),
            hours: array(new OpeningHours(DayOfWeek::Monday, '09:00', '22:00')),
            categories: array(new PlaceTerm(11, 'Restaurant', 'restaurant')),
        );

        $array = $place->toArray();

        $this->assertSame('Rick\'s Cafe', $array['title']);
        $this->assertSame('West End Road, Negril, JM', $array['address']['street'] . ', ' . $array['address']['city'] . ', ' . $array['address']['country']);
        $this->assertSame(18.364123, $array['coordinates']['latitude']);
        $this->assertSame(4.5, $array['rating']['value']);
        $this->assertSame('monday', $array['hours'][0]['day']);
        $this->assertSame('restaurant', $array['categories'][0]['slug']);
        $this->assertArrayHasKey('tripadvisorLocationId', $array);
        $this->assertArrayHasKey('claimApproved', $array);
    }
}
