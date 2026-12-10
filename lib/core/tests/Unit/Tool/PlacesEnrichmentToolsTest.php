<?php

/**
 * The three enrichment tools: coordinates, details and search-and-save.
 *
 * What is pinned: the batch selects only incomplete records, a dry run calls no
 * API and writes nothing, enrichment fills only empty fields (a local phone
 * number survives a Google one), a stored place id skips the text search, the
 * search query carries no tenant suffix, and dedupe is the Google place id.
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
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Tests\Support\FakeGeocoder;
use Nvoos\Core\Tests\Support\FakeGooglePlacesClient;
use Nvoos\Core\Tests\Support\InMemoryPlaceStore;
use Nvoos\Core\Tool\Places\EnrichPlaceCoordinatesTool;
use Nvoos\Core\Tool\Places\EnrichPlaceDetailsTool;
use Nvoos\Core\Tool\Places\SearchAndSavePlacesTool;
use PHPUnit\Framework\TestCase;

final class PlacesEnrichmentToolsTest extends TestCase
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

    // ─── Coordinates ──────────────────────────────────────────────────

    public function test_coordinates_geocodes_from_the_stored_address_and_saves(): void
    {
        $store    = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $geocoder = new FakeGeocoder('google', true, new GeoPoint(18.36, -78.16));

        $result = $this->coordinatesTool($store, array($geocoder))->execute(
            array('place_id' => 1),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['enriched']);
        $this->assertSame('google', $result['data']['provider']);
        $this->assertSame(18.36, $result['data']['items'][0]['latitude']);

        $this->assertSame(array('Rick\'s Cafe, Negril, JM'), $geocoder->addresses);
        $this->assertCount(1, $store->saved);
        $this->assertNotNull($store->find(1)->coordinates);
    }

    public function test_coordinates_skips_a_place_that_already_has_them(): void
    {
        $store    = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe', new GeoPoint(18.0, -78.0))));
        $geocoder = new FakeGeocoder('google', true, new GeoPoint(18.36, -78.16));

        $result = $this->coordinatesTool($store, array($geocoder))->execute(
            array('place_id' => 1),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['skipped']);
        $this->assertSame(array(), $geocoder->addresses);
        $this->assertSame(array(), $store->saved);
    }

    public function test_coordinates_batch_takes_only_incomplete_records_up_to_the_batch_size(): void
    {
        $store = new InMemoryPlaceStore(
            array(
                $this->place(1, 'No coordinates'),
                $this->place(2, 'Complete', new GeoPoint(18.0, -78.0)),
                $this->place(3, 'Also missing'),
            )
        );

        $geocoder = new FakeGeocoder('google', true, new GeoPoint(18.36, -78.16));

        $result = $this->coordinatesTool($store, array($geocoder))->execute(
            array('batch_size' => 1),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['enriched']);
        $this->assertCount(1, $result['data']['items']);
        $this->assertSame(1, $result['data']['items'][0]['place_id']);
        $this->assertNull($store->find(3)->coordinates);
    }

    public function test_coordinates_dry_run_makes_no_call_and_writes_nothing(): void
    {
        $store    = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $geocoder = new FakeGeocoder('google', true, new GeoPoint(18.36, -78.16));

        $result = $this->coordinatesTool($store, array($geocoder))->execute(
            array('place_id' => 1, 'dry_run' => true),
            self::CONTEXT
        );

        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame(0, $result['data']['enriched']);
        $this->assertSame(1, $result['data']['would_enrich']);
        $this->assertSame(array(), $geocoder->addresses);
        $this->assertSame(array(), $store->saved);
    }

    public function test_coordinates_refuse_a_provider_without_its_credential(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));

        $result = $this->coordinatesTool($store, array(new FakeGeocoder('google', false)))->execute(
            array('place_id' => 1, 'provider' => 'google'),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('missing_key', $result['error']['code']);
        $this->assertSame(array(), $store->saved);
    }

    public function test_coordinates_auto_fails_when_nothing_is_configured(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));

        $result = $this->coordinatesTool($store, array(new FakeGeocoder('google', false)))->execute(
            array('place_id' => 1),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('missing_key', $result['error']['code']);
    }

    // ─── Details ──────────────────────────────────────────────────────

    public function test_details_fills_only_the_empty_fields(): void
    {
        $store = new InMemoryPlaceStore(
            array($this->place(1, 'Rick\'s Cafe', null, phone: 'Local 555', rating: null, googlePlaceId: null, priceLevel: 2))
        );

        $api = new FakeGooglePlacesClient(
            array(
                array(
                    'googlePlaceId' => 'ChIJ1',
                    'name'          => 'Rick\'s Cafe',
                    'rating'        => 4.2,
                    'reviewsCount'  => 900,
                ),
            ),
            array(
                'ChIJ1' => array('googlePlaceId' => 'ChIJ1', 'website' => 'https://ricks.example/'),
            )
        );

        $result = $this->detailsTool($store, $api)->execute(
            array('place_id' => 1),
            self::CONTEXT
        );

        $stored = $store->find(1);

        $this->assertSame(1, $result['data']['enriched']);
        $this->assertSame('Local 555', $stored->phone);
        $this->assertSame('ChIJ1', $stored->googlePlaceId);
        $this->assertSame(4.2, $stored->rating->value);
        $this->assertSame(900, $stored->rating->reviewsCount);
        $this->assertSame('https://ricks.example/', $stored->website);
        $this->assertSame(2, $stored->priceLevel);
    }

    public function test_details_with_a_stored_id_skips_the_text_search(): void
    {
        $store = new InMemoryPlaceStore(
            array($this->place(1, 'Rick\'s Cafe', new GeoPoint(18.0, -78.0), phone: null, googlePlaceId: 'ChIJ1'))
        );

        $api = new FakeGooglePlacesClient(
            array(),
            array('ChIJ1' => array('googlePlaceId' => 'ChIJ1', 'phone' => '+1 876-000-0000'))
        );

        $result = $this->detailsTool($store, $api)->execute(
            array('place_id' => 1, 'fields' => array('phone')),
            self::CONTEXT
        );

        $this->assertSame(array(), $api->searches);
        $this->assertSame('ChIJ1', $api->detailCalls[0]['placeId']);
        $this->assertSame(array('phone'), $api->detailCalls[0]['fields']);
        $this->assertSame('+1 876-000-0000', $store->find(1)->phone);
        $this->assertSame(1, $result['data']['enriched']);
    }

    public function test_details_reports_a_place_google_does_not_know_as_failed(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Nowhere Cafe', null, rating: null, googlePlaceId: null)));
        $api   = new FakeGooglePlacesClient(array());

        $result = $this->detailsTool($store, $api)->execute(
            array('place_id' => 1),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['failed']);
        $this->assertSame('Not found in Google Places.', $result['data']['items'][0]['message']);
        $this->assertSame(array(), $store->saved);
    }

    public function test_details_skips_when_every_requested_field_is_present(): void
    {
        $store = new InMemoryPlaceStore(
            array($this->place(1, 'Complete Cafe', null, phone: '555', priceLevel: 2, website: 'https://complete.example/'))
        );
        $api = new FakeGooglePlacesClient();

        $result = $this->detailsTool($store, $api)->execute(
            array('place_id' => 1),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['skipped']);
        $this->assertSame(array(), $api->searches);
        $this->assertSame(array(), $api->detailCalls);
        $this->assertSame(array(), $store->saved);
    }

    public function test_details_dry_run_makes_no_call(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe', null, rating: null, googlePlaceId: null)));
        $api   = new FakeGooglePlacesClient();

        $result = $this->detailsTool($store, $api)->execute(
            array('place_id' => 1, 'dry_run' => true),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['would_enrich']);
        $this->assertSame(array(), $api->searches);
        $this->assertSame(array(), $api->detailCalls);
        $this->assertSame(array(), $store->saved);
    }

    public function test_details_refuses_without_a_key(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe')));
        $api   = new FakeGooglePlacesClient(array(), array(), false);

        $result = $this->detailsTool($store, $api)->execute(
            array('place_id' => 1),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('missing_key', $result['error']['code']);
    }

    public function test_details_searches_with_the_stored_address_and_no_tenant_suffix(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Rick\'s Cafe', null, rating: null, googlePlaceId: null)));
        $api   = new FakeGooglePlacesClient(array(array('googlePlaceId' => 'ChIJ1', 'name' => 'Rick\'s Cafe')));

        $this->detailsTool($store, $api)->execute(array('place_id' => 1), self::CONTEXT);

        $this->assertSame('Rick\'s Cafe, Negril, JM', $api->searches[0]['query']);
        $this->assertStringNotContainsString('Sri Lanka', $api->searches[0]['query']);
    }

    // ─── Search and save ──────────────────────────────────────────────

    public function test_search_and_save_creates_a_listing_from_the_row(): void
    {
        $store = new InMemoryPlaceStore();
        $api   = new FakeGooglePlacesClient(array($this->row()));

        $result = $this->searchTool($store, $api)->execute(
            array('query' => 'restaurants in Negril'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['data']['found_count']);
        $this->assertSame(1, $result['data']['saved_count']);

        $place = $store->find(1);

        $this->assertSame('Rick\'s Cafe', $place->title);
        $this->assertSame('ChIJ1', $place->googlePlaceId);
        $this->assertSame('Negril', $place->address->city);
        $this->assertSame('123 West End Rd', $place->address->street);
        $this->assertSame(18.36, $place->coordinates->latitude);
        $this->assertSame(4.5, $place->rating->value);
        $this->assertSame(1200, $place->rating->reviewsCount);
        $this->assertSame(2, $place->priceLevel);
        $this->assertSame('restaurant', $place->type);
        $this->assertSame('restaurant', $place->categories[0]->slug);
    }

    public function test_search_and_save_skips_an_existing_place(): void
    {
        $store = new InMemoryPlaceStore(
            array($this->place(4, 'Existing', new GeoPoint(1.0, 2.0), googlePlaceId: 'ChIJ1'))
        );

        $api = new FakeGooglePlacesClient(array($this->row()));

        $result = $this->searchTool($store, $api)->execute(
            array('query' => 'restaurants'),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['skipped_count']);
        $this->assertSame(0, $result['data']['saved_count']);
        $this->assertSame(array(), $store->saved);
    }

    public function test_search_and_save_refreshes_only_the_volatile_facts_on_update(): void
    {
        $store = new InMemoryPlaceStore(
            array(
                $this->place(
                    4,
                    'Editorial name',
                    new GeoPoint(1.0, 2.0),
                    rating: 3.0,
                    priceLevel: 1,
                    googlePlaceId: 'ChIJ1'
                ),
            )
        );

        $api = new FakeGooglePlacesClient(array($this->row()));

        $result = $this->searchTool($store, $api)->execute(
            array('query' => 'restaurants', 'update_existing' => true),
            self::CONTEXT
        );

        $place = $store->find(4);

        $this->assertSame(1, $result['data']['updated_count']);
        $this->assertSame('Editorial name', $place->title);
        $this->assertSame(4.5, $place->rating->value);
        $this->assertSame(2, $place->priceLevel);
        $this->assertSame(18.36, $place->coordinates->latitude);
    }

    public function test_search_and_save_previews_without_writing(): void
    {
        $store = new InMemoryPlaceStore();
        $api   = new FakeGooglePlacesClient(array($this->row()));

        $result = $this->searchTool($store, $api)->execute(
            array('query' => 'restaurants', 'save_results' => false),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['found_count']);
        $this->assertSame(0, $result['data']['saved_count']);
        $this->assertSame(array(), $store->saved);
    }

    public function test_search_and_save_requires_a_query_or_a_centre(): void
    {
        $store = new InMemoryPlaceStore();

        $result = $this->searchTool($store, new FakeGooglePlacesClient())->execute(
            array('radius' => 500),
            self::CONTEXT
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_search_and_save_uses_nearby_when_only_coordinates_are_given(): void
    {
        $store = new InMemoryPlaceStore();
        $api   = new FakeGooglePlacesClient(array());

        $this->searchTool($store, $api)->execute(
            array('latitude' => 18.3, 'longitude' => -78.3, 'radius' => 800, 'type' => 'cafe'),
            self::CONTEXT
        );

        $this->assertSame(array(), $api->searches);
        $this->assertCount(1, $api->nearbyCalls);
        $this->assertSame(800, $api->nearbyCalls[0]['radius']);
        $this->assertSame('cafe', $api->nearbyCalls[0]['type']);
    }

    public function test_search_and_save_counts_a_row_without_an_id_as_failed(): void
    {
        $row = $this->row();
        unset($row['googlePlaceId']);

        $store = new InMemoryPlaceStore();
        $api   = new FakeGooglePlacesClient(array($row));

        $result = $this->searchTool($store, $api)->execute(
            array('query' => 'restaurants'),
            self::CONTEXT
        );

        $this->assertSame(1, $result['data']['found_count']);
        $this->assertSame(0, $result['data']['saved_count']);
        $this->assertSame(1, $result['data']['failed_count']);
        $this->assertSame(array(), $store->saved);
    }

    public function test_search_and_save_passes_the_query_and_bias_to_text_search(): void
    {
        $store = new InMemoryPlaceStore();
        $api   = new FakeGooglePlacesClient(array());

        $this->searchTool($store, $api)->execute(
            array('query' => 'restaurants', 'latitude' => 18.3, 'longitude' => -78.3, 'type' => 'restaurant'),
            self::CONTEXT
        );

        $this->assertSame('restaurants', $api->searches[0]['query']);
        $this->assertSame(18.3, $api->searches[0]['bias']->latitude);
        $this->assertSame('restaurant', $api->searches[0]['type']);
    }

    // ─── Helpers ──────────────────────────────────────────────────────

    /**
     * @param list<FakeGeocoder> $geocoders
     */
    private function coordinatesTool(InMemoryPlaceStore $store, array $geocoders): EnrichPlaceCoordinatesTool
    {
        return new EnrichPlaceCoordinatesTool(
            $this->errors,
            $this->service($store),
            $store,
            new Geocoders($geocoders)
        );
    }

    private function detailsTool(InMemoryPlaceStore $store, FakeGooglePlacesClient $api): EnrichPlaceDetailsTool
    {
        return new EnrichPlaceDetailsTool(
            $this->errors,
            $this->service($store),
            $store,
            $api
        );
    }

    private function searchTool(InMemoryPlaceStore $store, FakeGooglePlacesClient $api): SearchAndSavePlacesTool
    {
        return new SearchAndSavePlacesTool(
            $this->errors,
            $this->service($store),
            $store,
            $api
        );
    }

    private function service(InMemoryPlaceStore $store): PlacesService
    {
        return new PlacesService(
            $store,
            new PlaceLinkAggregator(array()),
            array()
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return array(
            'googlePlaceId'    => 'ChIJ1',
            'name'             => 'Rick\'s Cafe',
            'formattedAddress' => '123 West End Rd, Negril, Jamaica',
            'address'          => array(
                'street'     => '123 West End Rd',
                'city'       => 'Negril',
                'state'      => 'Westmoreland',
                'postalCode' => '1234',
                'country'    => 'JM',
            ),
            'coordinates'      => array('latitude' => 18.36, 'longitude' => -78.16),
            'rating'           => 4.5,
            'reviewsCount'     => 1200,
            'priceLevel'       => 2,
            'types'            => array('restaurant', 'food'),
        );
    }

    private function place(
        int $id,
        string $title,
        ?GeoPoint $coordinates = null,
        ?string $phone = null,
        ?float $rating = 4.4,
        ?string $googlePlaceId = 'ChIJ-existing',
        ?int $priceLevel = null,
        ?string $website = null,
    ): Place {
        return new Place(
            id: $id,
            title: $title,
            description: 'A place.',
            slug: 'place-' . $id,
            address: PlaceAddress::fromArray(
                array('street' => '1 Main', 'city' => 'Negril', 'country' => 'JM')
            ),
            coordinates: $coordinates,
            phone: $phone,
            website: $website,
            rating: null === $rating ? null : new PlaceRating($rating, 10),
            priceLevel: $priceLevel,
            categories: array(new PlaceTerm(1, 'Cafe', 'cafe')),
            type: 'cafe',
            googlePlaceId: $googlePlaceId,
        );
    }
}
