<?php

/**
 * The first four Place tools: get, list, delete and the provider surface.
 *
 * What is pinned: the row matches the WordPress payload keys (including the
 * Google place id the entity gained for it), `list_places` filters before it
 * pages and reports the whole selection, a filter the query contract cannot
 * express is refused by name rather than ignored, deletion is gated on
 * `delete_posts`, and the provider surface serves links and sync while naming
 * the lookup it cannot serve.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Application\Places\PlaceLinkAggregator;
use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceProviderConfig;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Infrastructure\Place\TripadvisorLinkProvider;
use Nvoos\Core\Tests\Support\InMemoryPlaceStore;
use Nvoos\Core\Tool\Places\DeletePlaceTool;
use Nvoos\Core\Tool\Places\GetPlaceTool;
use Nvoos\Core\Tool\Places\ListPlacesTool;
use Nvoos\Core\Tool\Places\PlaceProvidersTool;
use PHPUnit\Framework\TestCase;

final class PlacesToolsTest extends TestCase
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

        $this->errors->method('forbidden')->willReturnCallback(
            static fn (string $message = 'Forbidden.', array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'forbidden', 'message' => $message, 'data' => $data),
            )
        );
    }

    public function test_get_place_returns_the_reference_row(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Rick\'s Cafe')));
        $tool  = new GetPlaceTool($this->errors, $this->service($store));

        $result = $tool->execute(array('place_id' => 7), self::CONTEXT);

        $this->assertTrue($result['success']);

        $place = $result['data']['place'];

        $this->assertSame(7, $place['id']);
        $this->assertSame('Rick\'s Cafe', $place['name']);
        $this->assertSame('ChIJ-test-id', $place['google_place_id']);
        $this->assertSame('Grace Bay', $place['address_components']['city']);
        $this->assertSame(18.4, $place['latitude']);
        $this->assertSame(4.5, $place['rating']);
        $this->assertSame(array('Ocean view'), $place['amenities']);
        $this->assertSame('Tripadvisor', $place['tags'][0]);
    }

    public function test_get_place_refuses_a_missing_id(): void
    {
        $tool = new GetPlaceTool($this->errors, $this->service(new InMemoryPlaceStore()));

        $result = $tool->execute(array(), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('place_id', $result['error']['data']);
    }

    public function test_get_place_reports_a_missing_place(): void
    {
        $tool = new GetPlaceTool($this->errors, $this->service(new InMemoryPlaceStore()));

        $result = $tool->execute(array('place_id' => 99), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error']['code']);
    }

    public function test_list_places_orders_and_reports_the_whole_selection(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Zebra Bar'),
            $this->place(2, 'Alpha Cafe'),
        ));
        $tool = new ListPlacesTool($this->errors, $this->service($store));

        $result = $tool->execute(array(), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['data']['total']);
        $this->assertSame(2, $result['data']['count']);
        $this->assertSame('Alpha Cafe', $result['data']['places'][0]['name']);
    }

    public function test_list_places_filters_by_type_and_rating_before_paging(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Alpha Cafe', 'restaurant', 4.5),
            $this->place(2, 'Beta Cafe', 'restaurant', 3.0),
            $this->place(3, 'Gamma Hotel', 'hotel', 4.9),
        ));
        $tool = new ListPlacesTool($this->errors, $this->service($store));

        $result = $tool->execute(
            array('place_type' => 'restaurant', 'min_rating' => 4),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['total']);
        $this->assertSame('Alpha Cafe', $result['data']['places'][0]['name']);
    }

    public function test_list_places_refuses_a_filter_the_contract_cannot_carry(): void
    {
        $tool = new ListPlacesTool($this->errors, $this->service(new InMemoryPlaceStore()));

        $result = $tool->execute(
            array('has_amenity' => 'wifi', 'price_level' => 2),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('unsupported_filter', $result['error']['code']);
        $this->assertSame(422, $result['error']['data']['status']);
        $this->assertContains('has_amenity', $result['error']['data']['unsupported']);
        $this->assertContains('price_level', $result['error']['data']['unsupported']);
    }

    public function test_delete_removes_the_place(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Rick\'s Cafe')));
        $tool  = new DeletePlaceTool($this->errors, $this->service($store));

        $result = $tool->execute(array('place_id' => 7), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertNull($store->find(7));
    }

    public function test_delete_reports_a_missing_place(): void
    {
        $tool = new DeletePlaceTool($this->errors, $this->service(new InMemoryPlaceStore()));

        $result = $tool->execute(array('place_id' => 99), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('not_found', $result['error']['code']);
    }

    public function test_delete_is_gated_on_delete_posts(): void
    {
        $tool = new DeletePlaceTool($this->errors, $this->service(new InMemoryPlaceStore()));

        $this->assertSame('delete_posts', $tool->getRequiredCapability());
    }

    public function test_provider_links_are_grouped_and_flagged(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Rick\'s Cafe')));
        $tool  = new PlaceProvidersTool($this->errors, $this->service($store));

        $result = $tool->execute(array('place_id' => 7), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['data']['links']);
        $this->assertSame('tripadvisor', $result['data']['links'][0]['provider']);
        $this->assertSame('_blank', $result['data']['links'][0]['target']);
        $this->assertArrayHasKey('reviews', $result['data']['groups']);
        $this->assertArrayHasKey('tripadvisor', $result['data']['providers']);
        $this->assertFalse($result['data']['attribution_required']);
    }

    public function test_provider_sync_stores_the_identifier(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Rick\'s Cafe')));
        $tool  = new PlaceProvidersTool($this->errors, $this->service($store));

        $result = $tool->execute(
            array('place_id' => 7, 'action' => 'sync', 'provider' => 'tripadvisor', 'value' => '1234567'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('1234567', $result['data']['tripadvisor_location_id']);
        $this->assertSame('1234567', $store->find(7)->tripadvisorLocationId);
        $this->assertCount(1, $store->saved);
    }

    public function test_provider_sync_dry_run_does_not_save(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Rick\'s Cafe')));
        $tool  = new PlaceProvidersTool($this->errors, $this->service($store));

        $result = $tool->execute(
            array(
                'place_id' => 7,
                'action'   => 'sync',
                'provider' => 'tripadvisor',
                'value'    => '1234567',
                'dry_run'  => true,
            ),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame(array(), $store->saved);
        $this->assertNull($store->find(7)->tripadvisorLocationId);
    }

    public function test_provider_lookup_is_refused_by_name(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Rick\'s Cafe')));
        $tool  = new PlaceProvidersTool($this->errors, $this->service($store));

        $result = $tool->execute(array('place_id' => 7, 'action' => 'lookup'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('lookup_unsupported', $result['error']['code']);
        $this->assertSame(501, $result['error']['data']['status']);
    }

    public function test_provider_sync_requires_a_value(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(7, 'Rick\'s Cafe')));
        $tool  = new PlaceProvidersTool($this->errors, $this->service($store));

        $result = $tool->execute(
            array('place_id' => 7, 'action' => 'sync', 'provider' => 'tripadvisor'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('value', $result['error']['data']);
    }

    private function service(InMemoryPlaceStore $store): PlacesService
    {
        $config    = new PlaceProviderConfig(tripadvisorPartnerId: 'partner-1');
        $providers = array(new TripadvisorLinkProvider($config));

        return new PlacesService(
            $store,
            new PlaceLinkAggregator($providers),
            $providers,
        );
    }

    private function place(int $id, string $title, string $category = 'cafe', float $rating = 4.5): Place
    {
        return new Place(
            id: $id,
            title: $title,
            description: 'A place.',
            slug: 'place-' . $id,
            address: \Nvoos\Core\Domain\ValueObject\PlaceAddress::fromArray(
                array('street' => '1 Main', 'city' => 'Grace Bay', 'country' => 'TC')
            ),
            coordinates: new \Nvoos\Core\Domain\ValueObject\GeoPoint(18.4, -77.9),
            rating: new \Nvoos\Core\Domain\ValueObject\PlaceRating($rating, 12),
            priceLevel: 2,
            amenities: array('Ocean view'),
            categories: array(new PlaceTerm(1, 'Cafe', $category)),
            tags: array(new PlaceTerm(2, 'Tripadvisor', 'tripadvisor')),
            type: $category,
            googlePlaceId: 'ChIJ-test-id',
            socials: new PlaceSocials(tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-g1-d2'),
            createdAt: new \DateTimeImmutable('-1 day'),
            updatedAt: new \DateTimeImmutable('-1 day'),
        );
    }
}
