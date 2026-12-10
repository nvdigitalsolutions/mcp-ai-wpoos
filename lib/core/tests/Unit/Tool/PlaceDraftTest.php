<?php

/**
 * The import item vocabulary → the Place aggregate.
 *
 * What is pinned: a missing name is refused, an address line becomes the
 * street, invalid coordinates are dropped rather than zeroed, opening hours
 * accept every shape a migration produces and normalise the clock, supplied
 * keys win on update while absent keys keep the stored value, social links
 * merge, and unmodelled keys are reported.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Tool\Places\PlaceDraft;
use PHPUnit\Framework\TestCase;

final class PlaceDraftTest extends TestCase
{
    public function test_maps_the_reference_vocabulary(): void
    {
        $draft = PlaceDraft::fromArray(
            array(
                'name'                    => 'Rick\'s Cafe',
                'description'             => '<p>Sunset bar.</p>',
                'slug'                    => 'ricks-cafe',
                'place_type'              => array('restaurant', 'bar'),
                'location'                => 'Negril, Westmoreland',
                'tags'                    => 'sunset; live music',
                'street'                  => '123 West End Rd',
                'city'                    => 'Negril',
                'state'                   => 'Westmoreland',
                'country'                 => 'JM',
                'postal_code'             => '1234',
                'latitude'                => '18.36',
                'longitude'               => -78.16,
                'phone'                   => '+1 876-000-0000',
                'email'                   => 'hello@ricks.example',
                'website'                 => 'https://ricks.example/',
                'rating'                  => 4.5,
                'reviews_count'           => 1200,
                'price_level'             => 2,
                'amenities'               => array('Ocean view', 'Live music'),
                'gallery'                 => array('https://example.test/1.jpg'),
                'google_place_id'         => 'ChIJ1',
                'tripadvisor_location_id' => 'd123',
                'booking_hotel_id'        => 'ricks',
                'ubereats_store_id'       => 'uuid',
                'legacy_id'               => 569,
                'facebook'                => 'https://www.facebook.com/ricks',
                'google_url'              => 'https://maps.google.com/?cid=1',
                'criteria'                => array('food' => 4.8),
                'claimable'               => 'yes',
                'featured'                => 1,
                'views'                   => '42',
            )
        );

        $place = $draft->create();

        $this->assertSame('Rick\'s Cafe', $place->title);
        $this->assertSame('<p>Sunset bar.</p>', $place->description);
        $this->assertSame('ricks-cafe', $place->slug);
        $this->assertSame('123 West End Rd', $place->address->street);
        $this->assertSame('Negril', $place->address->city);
        $this->assertSame('JM', $place->address->country);
        $this->assertSame(18.36, $place->coordinates->latitude);
        $this->assertSame(4.5, $place->rating->value);
        $this->assertSame(1200, $place->rating->reviewsCount);
        $this->assertSame(2, $place->priceLevel);
        $this->assertSame(array('Ocean view', 'Live music'), $place->amenities);
        $this->assertSame(array('https://example.test/1.jpg'), $place->gallery);
        $this->assertSame(array('restaurant', 'bar'), $this->slugs($place->categories));
        $this->assertSame(array('negril', 'westmoreland'), $this->slugs($place->locations));
        $this->assertSame(array('sunset', 'live-music'), $this->slugs($place->tags));
        $this->assertSame('ChIJ1', $place->googlePlaceId);
        $this->assertSame('d123', $place->tripadvisorLocationId);
        $this->assertSame('uuid', $place->ubereatsStoreId);
        $this->assertSame(569, $place->legacyId);
        $this->assertSame('https://www.facebook.com/ricks', $place->socials->facebook);
        $this->assertSame('https://maps.google.com/?cid=1', $place->socials->google);
        $this->assertSame(array('food' => 4.8), $place->criteria);
        $this->assertTrue($place->claimable);
        $this->assertTrue($place->featured);
        $this->assertSame(42, $place->views);
    }

    public function test_a_missing_name_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PlaceDraft::fromArray(array('city' => 'Negril'));
    }

    public function test_a_formatted_address_line_fills_the_street(): void
    {
        $place = PlaceDraft::fromArray(
            array('name' => 'Rick\'s Cafe', 'address' => 'West End Rd, Negril')
        )->create();

        $this->assertSame('West End Rd, Negril', $place->address->street);
        $this->assertNull($place->address->city);
        $this->assertSame('West End Rd, Negril', $place->address->formatted());
    }

    public function test_invalid_coordinates_are_dropped_not_zeroed(): void
    {
        $place = PlaceDraft::fromArray(
            array('name' => 'Nowhere', 'latitude' => 'N/A', 'longitude' => 'n/a')
        )->create();

        $this->assertNull($place->coordinates);

        $outOfRange = PlaceDraft::fromArray(
            array('name' => 'Atlantis', 'latitude' => 91, 'longitude' => 0)
        )->create();

        $this->assertNull($outOfRange->coordinates);
    }

    public function test_hours_accept_string_ranges_and_normalise_the_clock(): void
    {
        $hours = PlaceDraft::hours(
            array(
                'monday'  => '9:00 - 5pm',
                'tuesday' => 'closed',
                'wed'     => '10-14',
                'thurs'   => '',
            )
        );

        $this->assertSame('09:00', $this->byDay($hours, DayOfWeek::Monday)->opens);
        $this->assertSame('17:00', $this->byDay($hours, DayOfWeek::Monday)->closes);
        $this->assertTrue($this->byDay($hours, DayOfWeek::Tuesday)->closed);
        $this->assertSame('10:00', $this->byDay($hours, DayOfWeek::Wednesday)->opens);
        $this->assertSame('14:00', $this->byDay($hours, DayOfWeek::Wednesday)->closes);
        $this->assertTrue($this->byDay($hours, DayOfWeek::Thursday)->closed);
    }

    public function test_hours_accept_array_shapes(): void
    {
        $hours = PlaceDraft::hours(
            array(
                array('day' => 'monday', 'open' => '09:00', 'close' => '17:00'),
                array('day' => 'tuesday', 'value' => array('open' => '10:00', 'close' => '16:00')),
                array('day' => 'wednesday', 'value' => array('closed' => true)),
                array('day' => 'not-a-day', 'open' => '09:00', 'close' => '17:00'),
            )
        );

        $this->assertCount(3, $hours);
        $this->assertSame('09:00', $this->byDay($hours, DayOfWeek::Monday)->opens);
        $this->assertSame('16:00', $this->byDay($hours, DayOfWeek::Tuesday)->closes);
        $this->assertTrue($this->byDay($hours, DayOfWeek::Wednesday)->closed);
    }

    public function test_unmodelled_fields_are_reported(): void
    {
        $draft = PlaceDraft::fromArray(
            array(
                'name'       => 'Rick\'s Cafe',
                'hours_text' => 'Daily 9-5',
                'serve_days' => 'mon,tue',
                'video'      => 'https://video.example.test/ricks',
            )
        );

        $this->assertSame(
            array('hours_text', 'serve_days', 'video'),
            $draft->unsupported()
        );
    }

    public function test_the_hierarchy_provenance_and_distribution_are_mapped(): void
    {
        $draft = PlaceDraft::fromArray(
            array(
                'name'                => 'Rick\'s Cafe',
                'source_url'          => 'https://example.test/ricks',
                'parent_place_id'     => 4,
                'relationship_type'   => 'Part_Of',
                'review_distribution' => array(5 => 10, 4 => 2),
                'details'             => array(
                    'video'    => 'https://video.example.test/ricks',
                    'criteria' => array('food' => 4.8),
                ),
            )
        );

        $place = $draft->create();

        $this->assertSame(4, $place->parentPlaceId);
        $this->assertSame('part_of', $place->relationshipType);
        $this->assertSame('https://example.test/ricks', $place->sourceUrl);
        $this->assertNotNull($place->reviewDistribution);
        $this->assertSame(
            array(1 => 0, 2 => 0, 3 => 0, 4 => 2, 5 => 10),
            $place->reviewDistribution->toArray()
        );
        $this->assertSame(array('food' => 4.8), $place->criteria);
        $this->assertSame(array('video' => 'https://video.example.test/ricks'), $place->details);
        $this->assertSame(array(), $draft->unsupported());
    }

    public function test_details_lift_modelled_keys_but_keep_the_residual(): void
    {
        $draft = PlaceDraft::fromArray(
            array(
                'name'    => 'Rick\'s Cafe',
                'details' => array('claimable' => true, 'legacy_id' => 12, 'video' => 'https://video.example.test/ricks'),
            )
        );

        $place = $draft->create();

        $this->assertTrue($place->claimable);
        $this->assertSame(12, $place->legacyId);
        $this->assertSame(array('video' => 'https://video.example.test/ricks'), $place->details);
    }

    public function test_apply_to_keeps_absent_fields_and_merges_socials(): void
    {
        $existing = new Place(
            id: 7,
            title: 'Rick\'s Cafe',
            description: 'Old body.',
            slug: 'ricks-cafe',
            address: new PlaceAddress('1 Main', 'Negril', 'Westmoreland', '1234', 'JM'),
            coordinates: new GeoPoint(18.0, -78.0),
            phone: 'Local 555',
            socials: new PlaceSocials(facebook: 'https://www.facebook.com/old'),
            rating: new PlaceRating(3.0, 10),
            priceLevel: 1,
            categories: array(new PlaceTerm(1, 'Restaurant', 'restaurant')),
        );

        $updated = PlaceDraft::fromArray(
            array(
                'name'      => 'Rick\'s Cafe',
                'street'    => '123 West End Rd',
                'instagram' => 'https://www.instagram.com/ricks',
            )
        )->applyTo($existing);

        $this->assertSame(7, $updated->id);
        $this->assertSame('123 West End Rd', $updated->address->street);
        $this->assertSame('Negril', $updated->address->city, 'An absent city keeps the stored one.');
        $this->assertSame('Old body.', $updated->description);
        $this->assertSame('Local 555', $updated->phone);
        $this->assertSame(3.0, $updated->rating->value);
        $this->assertSame('https://www.facebook.com/old', $updated->socials->facebook);
        $this->assertSame('https://www.instagram.com/ricks', $updated->socials->instagram);
        $this->assertSame(array('restaurant'), $this->slugs($updated->categories));
    }

    /**
     * @param list<PlaceTerm> $terms Terms.
     *
     * @return list<string>
     */
    private function slugs(array $terms): array
    {
        return array_map(static fn (PlaceTerm $term): string => $term->slug, $terms);
    }

    /**
     * @param list<OpeningHours> $hours Hours.
     */
    private function byDay(array $hours, DayOfWeek $day): ?OpeningHours
    {
        foreach ($hours as $entry) {
            if ($entry->day === $day) {
                return $entry;
            }
        }

        return null;
    }
}
