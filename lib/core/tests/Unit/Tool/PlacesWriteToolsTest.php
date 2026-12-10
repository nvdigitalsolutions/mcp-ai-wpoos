<?php

/**
 * Tests for the Place writers: create and update.
 *
 * What is pinned: create is create (a `place_id` is refused), only supplied
 * fields change on update, `null` clears and an empty list clears a collection,
 * coordinates are all-or-nothing, a parent must exist and cannot be self, and
 * the five aggregate fields round-trip through the store and the returned row.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Application\Places\Geocoders;
use Nvoos\Core\Application\Places\PlaceLinkAggregator;
use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Tests\Support\FakeGeocoder;
use Nvoos\Core\Tests\Support\InMemoryPlaceStore;
use Nvoos\Core\Tool\Places\CreatePlaceTool;
use Nvoos\Core\Tool\Places\UpdatePlaceTool;
use PHPUnit\Framework\TestCase;

final class PlacesWriteToolsTest extends TestCase
{
    private const CONTEXT = array('user_id' => 1);

    private ErrorFactoryInterface $errors;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);

        $this->errors->method('create')->willReturnCallback(
            static fn (string $code, string $message, array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => $code, 'message' => $message, 'data' => $data),
            )
        );

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );

        $this->errors->method('notFound')->willReturnCallback(
            static fn (string $message = 'Not found.', array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'not_found', 'message' => $message, 'data' => $data),
            )
        );
    }

    public function test_create_stores_the_place_and_returns_the_row(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->createTool($store);

        $result = $tool->execute(
            array(
                'name'        => 'Rick\'s Cafe',
                'city'        => 'Negril',
                'price_level' => 2,
                'amenities'   => array('Ocean view'),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['place_id']);
        $this->assertSame('Rick\'s Cafe', $result['data']['place']['name']);
        $this->assertFalse($result['data']['updated']);
        $this->assertSame('Negril', $store->find(1)->address->city);
        $this->assertSame(2, $store->find(1)->priceLevel);
        $this->assertSame(array('Ocean view'), $store->find(1)->amenities);
    }

    public function test_create_refuses_a_place_id(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('place_id' => 3, 'name' => 'A'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('place_id', $result['error']['data']);
    }

    public function test_create_refuses_an_unmodelled_parameter(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('name' => 'A', 'hours_text' => 'Daily 9-5'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('unsupported_parameter', $result['error']['code']);
        $this->assertSame(422, $result['error']['data']['status']);
        $this->assertContains('hours_text', $result['error']['data']['unsupported']);
    }

    public function test_create_requires_a_name(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(array(), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('name', $result['error']['data']);
    }

    public function test_create_requires_both_coordinates(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('name' => 'A', 'latitude' => 18.4), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('latitude', $result['error']['data']);
    }

    public function test_create_geocodes_an_address_when_asked(): void
    {
        $store    = new InMemoryPlaceStore();
        $geocoder = new FakeGeocoder('google', true, new GeoPoint(18.36, -78.16));
        $tool     = $this->createTool($store, $geocoder);

        $result = $tool->execute(array('name' => 'Rick\'s Cafe', 'city' => 'Negril'), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['geocoded']);
        $this->assertSame(18.36, $store->find(1)->coordinates->latitude);
        $this->assertSame(array('Rick\'s Cafe, Negril'), $geocoder->addresses);
    }

    public function test_create_does_not_geocode_when_disabled(): void
    {
        $store    = new InMemoryPlaceStore();
        $geocoder = new FakeGeocoder('google', true, new GeoPoint(18.36, -78.16));
        $tool     = $this->createTool($store, $geocoder);

        $result = $tool->execute(
            array('name' => 'Rick\'s Cafe', 'city' => 'Negril', 'auto_geocode' => false),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['geocoded']);
        $this->assertSame(array(), $geocoder->addresses);
        $this->assertNull($store->find(1)->coordinates);
    }

    public function test_create_maps_hierarchy_provenance_and_distribution(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Resort')));
        $tool  = $this->createTool($store);

        $result = $tool->execute(
            array(
                'name'                => 'Beach Bar',
                'parent_place_id'     => 7,
                'relationship_type'   => 'part_of',
                'source_url'          => 'https://example.test/beach-bar',
                'review_distribution' => array('5' => 3),
                'details'             => array(
                    'video'    => 'https://video.example.test/bar',
                    'criteria' => array('food' => 4.8),
                ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $place = $store->find(8);

        $this->assertNotNull($place);
        $this->assertSame(7, $place->parentPlaceId);
        $this->assertSame('part_of', $place->relationshipType);
        $this->assertSame('https://example.test/beach-bar', $place->sourceUrl);
        $this->assertSame(array('food' => 4.8), $place->criteria);
        $this->assertSame(array('video' => 'https://video.example.test/bar'), $place->details);

        $distribution = $place->reviewDistribution;

        $this->assertNotNull($distribution);
        $this->assertSame(3, $distribution->counts[5]);
    }

    public function test_create_refuses_a_missing_parent(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('name' => 'A', 'parent_place_id' => 99), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('parent_place_id', $result['error']['data']);
    }

    public function test_create_refuses_a_relationship_without_a_parent(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('name' => 'A', 'relationship_type' => 'near'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('relationship_type', $result['error']['data']);
    }

    public function test_create_refuses_an_unknown_relationship(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Resort')));
        $tool  = $this->createTool($store);

        $result = $tool->execute(
            array('name' => 'A', 'parent_place_id' => 7, 'relationship_type' => 'branch'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('relationship_type', $result['error']['data']);
    }

    public function test_create_refuses_an_invalid_source_url(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('name' => 'A', 'source_url' => 'not a url'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('source_url', $result['error']['data']);
    }

    public function test_create_refuses_a_list_distribution(): void
    {
        $tool = $this->createTool(new InMemoryPlaceStore());

        $result = $tool->execute(
            array('name' => 'A', 'review_distribution' => array(1, 2, 3)),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('review_distribution', $result['error']['data']);
    }

    public function test_update_changes_only_supplied_fields(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(array('place_id' => 1, 'phone' => '+1 876 000'), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['updated']);

        $place = $store->find(1);

        $this->assertSame('+1 876 000', $place->phone);
        $this->assertSame('Rick\'s Cafe', $place->title);
        $this->assertSame(4.5, $place->rating->value);
        $this->assertSame(array('Ocean view'), $place->amenities);
    }

    public function test_update_clears_a_nullable_field_with_null(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(array('place_id' => 1, 'phone' => null), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertNull($store->find(1)->phone);
    }

    public function test_update_clears_terms_with_an_empty_list(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(
            array('place_id' => 1, 'tags' => array(), 'amenities' => array()),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array(), $store->find(1)->tags);
        $this->assertSame(array(), $store->find(1)->amenities);
    }

    public function test_update_replaces_and_clears_hours(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $set = $tool->execute(
            array('place_id' => 1, 'business_hours' => array('monday' => '09:00 - 17:00')),
            self::CONTEXT
        );

        $this->assertTrue($set['success']);
        $this->assertCount(1, $store->find(1)->hours);
        $this->assertSame(DayOfWeek::Monday, $store->find(1)->hours[0]->day);

        $cleared = $tool->execute(array('place_id' => 1, 'business_hours' => array()), self::CONTEXT);

        $this->assertTrue($cleared['success']);
        $this->assertSame(array(), $store->find(1)->hours);
    }

    public function test_update_requires_both_coordinates(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(array('place_id' => 1, 'latitude' => 18.5), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('latitude', $result['error']['data']);
    }

    public function test_update_clears_coordinates_when_both_are_null(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(
            array('place_id' => 1, 'latitude' => null, 'longitude' => null),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertNull($store->find(1)->coordinates);
    }

    public function test_update_detaches_a_parent_and_drops_the_relationship(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Beach Bar', array('parentPlaceId' => 2, 'relationshipType' => 'part_of')),
            $this->place(2, 'Resort'),
        ));
        $tool = $this->updateTool($store);

        $result = $tool->execute(array('place_id' => 1, 'parent_place_id' => null), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertNull($store->find(1)->parentPlaceId);
        $this->assertNull($store->find(1)->relationshipType);
    }

    public function test_update_refuses_an_unknown_parent_and_self(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Beach Bar')));
        $tool  = $this->updateTool($store);

        $missing = $tool->execute(array('place_id' => 1, 'parent_place_id' => 99), self::CONTEXT);

        $this->assertFalse($missing['success']);
        $this->assertArrayHasKey('parent_place_id', $missing['error']['data']);

        $self = $tool->execute(array('place_id' => 1, 'parent_place_id' => 1), self::CONTEXT);

        $this->assertFalse($self['success']);
        $this->assertArrayHasKey('parent_place_id', $self['error']['data']);
    }

    public function test_update_validates_the_relationship_enum(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Beach Bar'),
            $this->place(2, 'Resort'),
        ));
        $tool = $this->updateTool($store);

        $result = $tool->execute(
            array('place_id' => 1, 'parent_place_id' => 2, 'relationship_type' => 'branch'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('relationship_type', $result['error']['data']);
    }

    public function test_update_validates_and_clears_the_source_url(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $invalid = $tool->execute(
            array('place_id' => 1, 'source_url' => 'ftp://example.test/file'),
            self::CONTEXT
        );

        $this->assertFalse($invalid['success']);
        $this->assertArrayHasKey('source_url', $invalid['error']['data']);

        $set = $tool->execute(
            array('place_id' => 1, 'source_url' => 'https://example.test/rick'),
            self::CONTEXT
        );

        $this->assertTrue($set['success']);
        $this->assertSame('https://example.test/rick', $store->find(1)->sourceUrl);

        $cleared = $tool->execute(array('place_id' => 1, 'source_url' => null), self::CONTEXT);

        $this->assertTrue($cleared['success']);
        $this->assertNull($store->find(1)->sourceUrl);
    }

    public function test_update_merges_details_and_null_clears_them(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Rick\'s Cafe', array('details' => array('video' => 'https://video.example.test/old'))),
        ));
        $tool = $this->updateTool($store);

        $merged = $tool->execute(
            array('place_id' => 1, 'details' => array('hours_text' => 'Daily 9-5')),
            self::CONTEXT
        );

        $this->assertTrue($merged['success']);
        $this->assertSame(
            array('video' => 'https://video.example.test/old', 'hours_text' => 'Daily 9-5'),
            $store->find(1)->details
        );

        $cleared = $tool->execute(array('place_id' => 1, 'details' => null), self::CONTEXT);

        $this->assertTrue($cleared['success']);
        $this->assertSame(array(), $store->find(1)->details);
    }

    public function test_update_merges_criteria(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Rick\'s Cafe', array('criteria' => array('food' => 4.5))),
        ));
        $tool = $this->updateTool($store);

        $result = $tool->execute(
            array('place_id' => 1, 'criteria' => array('service' => 4.0)),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(array('food' => 4.5, 'service' => 4.0), $store->find(1)->criteria);
    }

    public function test_update_refuses_an_invalid_email(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(array('place_id' => 1, 'email' => 'not-an-email'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('email', $result['error']['data']);
    }

    public function test_update_reports_a_missing_place(): void
    {
        $tool = $this->updateTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('place_id' => 99, 'phone' => 'x'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error']['code']);
    }

    public function test_update_requires_place_id(): void
    {
        $tool = $this->updateTool(new InMemoryPlaceStore());

        $result = $tool->execute(array('phone' => 'x'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('place_id', $result['error']['data']);
    }

    public function test_update_cannot_clear_the_name(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(array('place_id' => 1, 'name' => ''), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('name', $result['error']['data']);
        $this->assertSame('Rick\'s Cafe', $store->find(1)->title);
    }

    public function test_update_sets_rating_and_count_together(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(
            array('place_id' => 1, 'rating' => 3.5, 'reviews_count' => 20),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(3.5, $store->find(1)->rating->value);
        $this->assertSame(20, $store->find(1)->rating->reviewsCount);
        $this->assertSame(20, $store->find(1)->reviewsCount);
    }

    public function test_update_returns_the_aggregate_keys(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $tool  = $this->updateTool($store);

        $result = $tool->execute(
            array(
                'place_id'            => 1,
                'source_url'          => 'https://example.test/rick',
                'review_distribution' => array(5 => 2),
                'details'             => array('video' => 'https://video.example.test/rick'),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $row = $result['data']['place'];

        $this->assertArrayHasKey('parent_place_id', $row);
        $this->assertArrayHasKey('relationship_type', $row);
        $this->assertSame('https://example.test/rick', $row['source_url']);
        $this->assertSame(2, $row['review_distribution'][5]);
        $this->assertSame(array('video' => 'https://video.example.test/rick'), $row['details']);
    }

    private function createTool(InMemoryPlaceStore $store, ?FakeGeocoder $geocoder = null): CreatePlaceTool
    {
        $geocoders = new Geocoders(array());

        if (null !== $geocoder) {
            $geocoders = new Geocoders(array($geocoder));
        }

        return new CreatePlaceTool($this->errors, $this->service($store), $geocoders);
    }

    private function updateTool(InMemoryPlaceStore $store): UpdatePlaceTool
    {
        return new UpdatePlaceTool($this->errors, $this->service($store));
    }

    private function service(InMemoryPlaceStore $store): PlacesService
    {
        return new PlacesService($store, new PlaceLinkAggregator(array()), array());
    }

    /**
     * @param array<string, mixed> $spec Field overrides.
     */
    private function place(int $id, string $title, array $spec = array()): Place
    {
        $coordinates = array_key_exists('coordinates', $spec)
            ? $spec['coordinates']
            : new GeoPoint(18.4, -77.9);

        return new Place(
            id: $id,
            title: $title,
            description: 'A place.',
            slug: 'place-' . $id,
            address: PlaceAddress::fromArray(
                array('street' => '1 Main', 'city' => 'Grace Bay', 'country' => 'TC')
            ),
            coordinates: $coordinates,
            phone: $spec['phone'] ?? '+1 876 111',
            email: $spec['email'] ?? 'hello@example.test',
            website: $spec['website'] ?? 'https://example.test',
            rating: $spec['rating'] ?? new PlaceRating(4.5, 12),
            priceLevel: $spec['priceLevel'] ?? 2,
            hours: $spec['hours'] ?? array(),
            amenities: $spec['amenities'] ?? array('Ocean view'),
            categories: $spec['categories'] ?? array(new PlaceTerm(1, 'Cafe', 'cafe')),
            tags: $spec['tags'] ?? array(new PlaceTerm(2, 'Tripadvisor', 'tripadvisor')),
            criteria: $spec['criteria'] ?? array(),
            parentPlaceId: $spec['parentPlaceId'] ?? null,
            relationshipType: $spec['relationshipType'] ?? null,
            sourceUrl: $spec['sourceUrl'] ?? null,
            reviewDistribution: $spec['reviewDistribution'] ?? null,
            details: $spec['details'] ?? array(),
        );
    }
}
