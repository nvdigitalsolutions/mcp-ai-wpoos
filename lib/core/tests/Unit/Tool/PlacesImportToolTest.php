<?php

/**
 * The bulk importer.
 *
 * What is pinned: JSON/CSV parsing (including a BOM and a quoted comma), the
 * four dedupe strategies, skip vs update, a dry run that classifies without
 * writing, per-item failure reporting, the unsupported-field report, and
 * optional geocoding that never fails an item.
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
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Tests\Support\FakeGeocoder;
use Nvoos\Core\Tests\Support\InMemoryPlaceStore;
use Nvoos\Core\Tool\Places\ImportPlacesTool;
use PHPUnit\Framework\TestCase;

final class PlacesImportToolTest extends TestCase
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
    }

    public function test_json_array_creates_listings(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'       => 'json_array',
                'auto_geocode' => false,
                'data'         => array(
                    array('name' => 'Rick\'s Cafe', 'city' => 'Negril', 'place_type' => 'restaurant'),
                    array('name' => 'Sips and Bites', 'city' => 'Negril', 'price_level' => 3),
                ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['created']);
        $this->assertCount(2, $result['data']['ids']);
        $this->assertSame('restaurant', $store->find($result['data']['ids'][0])->categories[0]->slug);
        $this->assertSame(3, $store->find($result['data']['ids'][1])->priceLevel);
    }

    public function test_a_json_string_and_a_single_object_are_both_accepted(): void
    {
        $store = new InMemoryPlaceStore();

        $single = $this->tool($store)->execute(
            array('source' => 'json', 'auto_geocode' => false, 'json_string' => '{"name":"Rick\'s Cafe"}'),
            self::CONTEXT
        );

        $this->assertSame(1, $single['data']['created']);

        $wrapped = $this->tool($store)->execute(
            array(
                'source'       => 'json',
                'auto_geocode' => false,
                'json_string'  => '{"places":[{"name":"Sips"},{"name":"Bites"}]}',
            ),
            self::CONTEXT
        );

        $this->assertSame(2, $wrapped['data']['created']);
    }

    public function test_a_duplicate_google_place_id_is_skipped(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Existing', 'ChIJ1')));
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'         => 'json_array',
                'dedup_strategy' => 'google_place_id',
                'auto_geocode'   => false,
                'data'           => array(array('name' => 'Same place', 'google_place_id' => 'ChIJ1')),
            ),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['skipped']);
        $this->assertSame(0, $result['data']['created']);
        $this->assertSame(array(), $store->saved);
    }

    public function test_a_duplicate_is_updated_when_asked(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Existing', 'ChIJ1')));
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'          => 'json_array',
                'dedup_strategy'  => 'google_place_id',
                'update_existing' => true,
                'auto_geocode'    => false,
                'data'            => array(
                    array('name' => 'Renamed', 'google_place_id' => 'ChIJ1', 'phone' => '+1 000'),
                ),
            ),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['updated']);
        $this->assertSame('Renamed', $store->find(1)->title);
        $this->assertSame('+1 000', $store->find(1)->phone);
        $this->assertSame('Negril', $store->find(1)->address->city);
    }

    public function test_name_and_city_matches_case_insensitively(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe', 'ChIJ1')));
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'       => 'json_array',
                'auto_geocode' => false,
                'data'         => array(array('name' => 'rick\'s cafe', 'city' => 'negril')),
            ),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['skipped']);
    }

    public function test_csv_handles_a_bom_and_a_quoted_comma(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->tool($store);

        $csv = "\xEF\xBB\xBFname,city,latitude,longitude\n"
            . "\"Rick's Cafe, Negril\",Negril,18.36,-78.16\n"
            . "\n"
            . "Sips,Negril,18.37,-78.17\n";

        $result = $tool->execute(
            array('source' => 'csv', 'csv_string' => $csv, 'auto_geocode' => false),
            self::CONTEXT
        );

        $this->assertSame(2, $result['data']['created']);
        $this->assertSame('Rick\'s Cafe, Negril', $store->find($result['data']['ids'][0])->title);
        $this->assertSame(18.36, $store->find($result['data']['ids'][0])->coordinates->latitude);
    }

    public function test_a_dry_run_classifies_without_writing(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Existing', 'ChIJ1')));
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'         => 'json_array',
                'dedup_strategy' => 'google_place_id',
                'update_existing' => true,
                'dry_run'        => true,
                'auto_geocode'   => false,
                'data'           => array(
                    array('name' => 'New place', 'google_place_id' => 'ChIJ2'),
                    array('name' => 'Existing place', 'google_place_id' => 'ChIJ1'),
                ),
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame(1, $result['data']['would_create']);
        $this->assertSame(1, $result['data']['would_update']);
        $this->assertSame(0, $result['data']['created']);
        $this->assertSame(array(), $store->saved);
    }

    public function test_an_item_without_a_name_is_a_reported_failure(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'       => 'json_array',
                'auto_geocode' => false,
                'data'         => array(array('city' => 'Negril'), array('name' => 'Sips')),
            ),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['failed']);
        $this->assertSame(1, $result['data']['created']);
        $this->assertSame(0, $result['data']['errors'][0]['index']);
        $this->assertStringContainsString('name', $result['data']['errors'][0]['error']);
    }

    public function test_unmodelled_fields_are_reported_once(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'       => 'json_array',
                'auto_geocode' => false,
                'data'         => array(
                    array('name' => 'A', 'hours_text' => 'Daily 9-5'),
                    array('name' => 'B', 'hours_text' => 'Daily 9-5', 'video' => 'https://video.example.test/b'),
                ),
            ),
            self::CONTEXT
        );

        $this->assertSame(array('hours_text', 'video'), $result['data']['unsupported_fields']);
    }

    public function test_hierarchy_provenance_and_distribution_are_imported(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->tool($store);

        $result = $tool->execute(
            array(
                'source'       => 'json_array',
                'auto_geocode' => false,
                'data'         => array(
                    array(
                        'name'                => 'Beach Bar',
                        'source_url'          => 'https://example.test/beach-bar',
                        'parent_place_id'     => 7,
                        'relationship_type'   => 'part_of',
                        'review_distribution' => array(5 => 3),
                        'details'             => array('video' => 'https://video.example.test/bar'),
                    ),
                ),
            ),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['created']);
        $this->assertSame(array(), $result['data']['unsupported_fields']);

        $place = $store->find(1);

        $this->assertNotNull($place);
        $this->assertSame(7, $place->parentPlaceId);
        $this->assertSame('part_of', $place->relationshipType);
        $this->assertSame('https://example.test/beach-bar', $place->sourceUrl);
        $this->assertNotNull($place->reviewDistribution);
        $this->assertSame(3, $place->reviewDistribution->counts[5]);
        $this->assertSame(array('video' => 'https://video.example.test/bar'), $place->details);
    }

    public function test_auto_geocode_fills_coordinates_without_failing_the_item(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->tool($store, new FakeGeocoder('google', true, new GeoPoint(18.36, -78.16)));

        $result = $tool->execute(
            array('source' => 'json_array', 'data' => array(array('name' => 'Rick\'s Cafe', 'city' => 'Negril'))),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['created']);
        $this->assertSame(1, $result['data']['geocoded']);
        $this->assertSame(18.36, $store->find($result['data']['ids'][0])->coordinates->latitude);
    }

    public function test_a_geocoding_failure_still_creates_the_item(): void
    {
        $store = new InMemoryPlaceStore();
        $tool  = $this->tool($store, new FakeGeocoder('google', true, null, new \RuntimeException('down')));

        $result = $tool->execute(
            array('source' => 'json_array', 'data' => array(array('name' => 'Rick\'s Cafe', 'city' => 'Negril'))),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['created']);
        $this->assertSame(0, $result['data']['geocoded']);
        $this->assertNull($store->find($result['data']['ids'][0])->coordinates);
    }

    public function test_an_unknown_strategy_is_refused(): void
    {
        $tool = $this->tool(new InMemoryPlaceStore());

        $result = $tool->execute(
            array('source' => 'json_array', 'dedup_strategy' => 'source_url', 'data' => array(array('name' => 'A'))),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('dedup_strategy', $result['error']['data']);
    }

    public function test_empty_data_is_refused(): void
    {
        $tool = $this->tool(new InMemoryPlaceStore());

        $result = $tool->execute(array('source' => 'json_array', 'data' => array()), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('empty_data', $result['error']['code']);
    }

    private function tool(InMemoryPlaceStore $store, ?FakeGeocoder $geocoder = null): ImportPlacesTool
    {
        $geocoder ??= new FakeGeocoder('google', false);

        return new ImportPlacesTool(
            $this->errors,
            new PlacesService($store, new PlaceLinkAggregator(array()), array()),
            $store,
            new Geocoders(array($geocoder))
        );
    }

    private function place(int $id, string $title, ?string $googlePlaceId): Place
    {
        return new Place(
            id: $id,
            title: $title,
            description: 'A place.',
            slug: 'place-' . $id,
            address: PlaceAddress::fromArray(array('city' => 'Negril', 'country' => 'JM')),
            coordinates: new GeoPoint(18.0, -78.0),
            rating: new PlaceRating(4.0, 5),
            googlePlaceId: $googlePlaceId,
        );
    }
}
