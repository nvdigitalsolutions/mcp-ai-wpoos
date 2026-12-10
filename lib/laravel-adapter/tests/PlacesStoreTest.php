<?php
/**
 * PlaceStore and the Places service binding on the Laravel host.
 *
 * The suite the app cannot give us: the WordPress store is exercised by the
 * plugin tests and the Eloquent store by these. Every case is a rule the
 * contract states, not an implementation detail - filter before page, total
 * over the selection, facets over the same selection, unrated rows sorted last
 * and never dropped, terms written exactly, slugs unique.
 *
 * @package Nvoos\Laravel\Tests
 * @since   1.7.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Nvoos\Core\Application\Places\PlacesService;
use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceFilterStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Domain\ValueObject\ReviewDistribution;

final class PlacesStoreTest extends TestCase {

	use RefreshDatabase;

	private PlaceStoreInterface $store;

	protected function setUp(): void {
		parent::setUp();

		$this->store = $this->app->make( PlaceStoreInterface::class );
	}

	public function test_a_place_round_trips_every_composite_fact(): void {
		$stored = $this->store->save(
			$this->place(
				'Sugar Mill',
				array(
					'description'   => '<p>Fine dining at Half Moon.</p>',
					'slug'          => 'sugar-mill',
					'address'       => new PlaceAddress( 'Half Moon Resort', 'Rose Hall', 'St James', '00000', 'JM' ),
					'coordinates'   => new GeoPoint( 18.520758, -77.8359 ),
					'phone'         => '+1 876 953 2211',
					'email'         => 'dining@example.com',
					'website'       => 'https://example.com',
					'socials'       => new PlaceSocials(
						facebook: 'https://www.facebook.com/sugarmill',
						tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-g147311-d1234567-Reviews-Sugar_Mill.html',
					),
					'rating'        => new PlaceRating( 4.5, 12 ),
					'priceLevel'    => 4,
					'hours'         => array(
						new OpeningHours( DayOfWeek::Monday, '18:00', '22:00' ),
						OpeningHours::closed( DayOfWeek::Tuesday ),
					),
					'amenities'     => array( 'Ocean view' ),
					'gallery'       => array( 'https://example.com/hero.jpg' ),
					'categories'    => array( new PlaceTerm( 0, 'Restaurant', 'restaurant' ) ),
					'locations'     => array( new PlaceTerm( 0, 'Montego Bay', 'montego-bay' ) ),
					'tags'          => array( new PlaceTerm( 0, 'Fine dining', 'fine-dining' ) ),
					'type'          => 'Restaurant',
					'featured'      => true,
					'views'         => 2834,
					'reviewsCount'  => 12,
					'criteria'      => array( 'food' => 4.8 ),
					'claimable'     => true,
					'claimApproved' => true,
					'tripadvisorId' => '1234567',
					'bookingId'     => 'sugar-mill',
					'ubereatsId'    => '6f9619ff-8b86-d011-b42d-00c04fc964ff',
					'legacyId'      => 569,
				)
			)
		);

		$this->assertNotNull( $stored->id );
		$this->assertSame( 'sugar-mill', $stored->slug );

		$found = $this->store->find( $stored->id );

		$this->assertInstanceOf( Place::class, $found );
		$this->assertSame( $stored->toArray(), $found->toArray() );

		$bySlug = $this->store->findBySlug( 'sugar-mill' );

		$this->assertInstanceOf( Place::class, $bySlug );
		$this->assertSame( $stored->id, $bySlug->id );
		$this->assertSame( 'Tuesday', $bySlug->hours[1]->day->label() );
		$this->assertTrue( $bySlug->hours[1]->closed );
	}

	public function test_filters_apply_before_the_page_and_total_covers_the_selection(): void {
		for ( $i = 1; $i <= 12; $i++ ) {
			$restaurant = $i <= 7;

			$this->store->save(
				$this->place(
					sprintf( 'Place %02d', $i ),
					array(
						'categories' => array(
							new PlaceTerm( 0, $restaurant ? 'Restaurant' : 'Hotel', $restaurant ? 'restaurant' : 'hotel' ),
						),
						'views'      => $i,
					)
				)
			);
		}

		$page = $this->store->query(
			new PlaceQuery(
				types: array( 'restaurant' ),
				page: 2,
				perPage: 5,
				orderBy: PlaceQuery::ORDER_NAME,
			)
		);

		$this->assertSame( 7, $page->total );
		$this->assertCount( 2, $page->items );
		$this->assertSame( 'Place 06', $page->items[0]->title );
		$this->assertSame( 'Place 07', $page->items[1]->title );
	}

	public function test_search_covers_the_address_and_the_terms(): void {
		$this->store->save(
			$this->place( 'Rick\'s Cafe', array( 'address' => new PlaceAddress( null, 'Negril' ) ) )
		);
		$this->store->save(
			$this->place( 'Scotchies', array( 'tags' => array( new PlaceTerm( 0, 'Jerk', 'jerk' ) ) ) )
		);

		$byAddress = $this->store->query( new PlaceQuery( search: 'negril' ) );

		$this->assertSame( 1, $byAddress->total );
		$this->assertSame( 'Rick\'s Cafe', $byAddress->items[0]->title );

		$byTerm = $this->store->query( new PlaceQuery( search: 'jerk' ) );

		$this->assertSame( 1, $byTerm->total );
		$this->assertSame( 'Scotchies', $byTerm->items[0]->title );
	}

	public function test_unrated_places_sort_last_and_are_never_dropped(): void {
		$this->store->save( $this->place( 'Rated Low', array( 'rating' => new PlaceRating( 4.0, 2 ) ) ) );
		$this->store->save( $this->place( 'Unrated' ) );
		$this->store->save( $this->place( 'Rated High', array( 'rating' => new PlaceRating( 5.0, 9 ) ) ) );

		$ordered = $this->store->query( new PlaceQuery( orderBy: PlaceQuery::ORDER_RATING ) );

		$this->assertSame( 3, $ordered->total );
		$this->assertSame(
			array( 'Rated High', 'Rated Low', 'Unrated' ),
			array_map( static fn ( Place $place ): string => $place->title, $ordered->items )
		);
	}

	public function test_facets_count_the_filtered_selection_and_are_ordered(): void {
		$fixtures = array(
			array( 'Restaurant One', 'restaurant', 'Restaurant', 'montego-bay', 'Montego Bay', 'restaurant' ),
			array( 'Restaurant Two', 'restaurant', 'Restaurant', 'montego-bay', 'Montego Bay', 'restaurant' ),
			array( 'Restaurant Three', 'restaurant', 'Restaurant', 'kingston', 'Kingston', 'restaurant' ),
			array( 'Hotel One', 'hotel', 'Hotel', 'montego-bay', 'Montego Bay', 'hotel' ),
			array( 'Hotel Two', 'hotel', 'Hotel', 'negril', 'Negril', 'hotel' ),
		);

		foreach ( $fixtures as $fixture ) {
			$this->store->save(
				$this->place(
					$fixture[0],
					array(
						'categories' => array( new PlaceTerm( 0, $fixture[2], $fixture[1] ) ),
						'locations'  => array( new PlaceTerm( 0, $fixture[4], $fixture[3] ) ),
						'type'       => $fixture[5],
					)
				)
			);
		}

		$restaurantFacets = $this->store->facets( new PlaceQuery( types: array( 'restaurant' ) ) );

		$this->assertSame(
			array(
				array( 'value' => 'montego-bay', 'label' => 'Montego Bay', 'count' => 2 ),
				array( 'value' => 'kingston', 'label' => 'Kingston', 'count' => 1 ),
			),
			$restaurantFacets->toArray()['locations']
		);
		$this->assertSame(
			array( array( 'value' => 'restaurant', 'label' => 'Restaurant', 'count' => 3 ) ),
			$restaurantFacets->toArray()['categories']
		);
		$this->assertSame(
			array( array( 'value' => 'restaurant', 'label' => 'restaurant', 'count' => 3 ) ),
			$restaurantFacets->toArray()['types']
		);

		$allFacets = $this->store->facets( new PlaceQuery() );

		$this->assertSame(
			array(
				array( 'value' => 'restaurant', 'label' => 'Restaurant', 'count' => 3 ),
				array( 'value' => 'hotel', 'label' => 'Hotel', 'count' => 2 ),
			),
			$allFacets->toArray()['categories']
		);
	}

	public function test_terms_are_replaced_exactly_and_an_empty_list_clears_the_axis(): void {
		$stored = $this->store->save(
			$this->place(
				'Terms',
				array(
					'tags' => array(
						new PlaceTerm( 0, 'Jerk', 'jerk' ),
						new PlaceTerm( 0, 'Seafood', 'seafood' ),
					),
				)
			)
		);

		$this->assertSame( array( 'jerk', 'seafood' ), $this->termSlugs( $stored->tags ) );

		$narrowed = $this->store->save(
			$this->copyPlace( $stored, array( 'tags' => array( new PlaceTerm( 0, 'Seafood', 'seafood' ) ) ) )
		);

		$this->assertSame( array( 'seafood' ), $this->termSlugs( $narrowed->tags ) );

		$cleared = $this->store->save( $this->copyPlace( $narrowed, array( 'tags' => array() ) ) );

		$this->assertSame( array(), $this->termSlugs( $cleared->tags ) );
	}

	public function test_slugs_are_unique_and_an_update_keeps_its_own(): void {
		$first = $this->store->save( $this->place( 'Cafe Blue', array( 'slug' => 'Cafe Blue' ) ) );

		$this->assertSame( 'cafe-blue', $first->slug );

		$second = $this->store->save( $this->place( 'Cafe Blue Two', array( 'slug' => 'cafe-blue' ) ) );

		$this->assertSame( 'cafe-blue-2', $second->slug );

		$renamed = $this->store->save(
			$this->copyPlace( $first, array( 'title' => 'Cafe Blue Renamed' ) )
		);

		$this->assertSame( 'cafe-blue', $renamed->slug );
		$this->assertSame( 'Cafe Blue Renamed', $renamed->title );

		$entity = $this->store->save( $this->place( 'Jewels &amp; Time' ) );

		$this->assertSame( 'jewels-time', $entity->slug );
	}

	public function test_delete_is_idempotent_and_removes_the_pivots(): void {
		$stored = $this->store->save(
			$this->place( 'Deletable', array( 'categories' => array( new PlaceTerm( 0, 'Bar', 'bar' ) ) ) )
		);

		$this->assertTrue( $this->store->delete( $stored->id ) );
		$this->assertNull( $this->store->find( $stored->id ) );
		$this->assertFalse( $this->store->delete( $stored->id ) );
	}

	public function test_the_service_groups_partner_links_and_sync_is_persisted(): void {
		$service = $this->app->make( PlacesService::class );

		$this->assertSame( array( 'tripadvisor', 'booking', 'ubereats' ), array_keys( $service->providers() ) );

		$stored = $this->store->save(
			$this->place(
				'The Pelican Grill',
				array(
					'socials'       => new PlaceSocials(
						tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-g147311-d111-Reviews-The_Pelican_Grill.html',
						booking: 'https://www.booking.com/hotel/jm/the-pelican-grill.html',
					),
					'tripadvisorId' => '111',
				)
			)
		);

		$links = $service->providerLinks( $stored );

		$this->assertCount( 1, $links->reviews );
		$this->assertCount( 1, $links->booking );
		$this->assertCount( 0, $links->ordering );
		$this->assertSame( 'tripadvisor', $links->reviews[0]->provider );
		$this->assertSame( 'booking', $links->booking[0]->provider );

		$synced = $service->syncProvider(
			$stored,
			'tripadvisor',
			'https://www.tripadvisor.com/Restaurant_Review-g147311-d222-Reviews-The_Pelican_Grill.html'
		);

		$this->assertSame( '222', $synced->tripadvisorLocationId );

		$reread = $this->store->find( $stored->id );

		$this->assertInstanceOf( Place::class, $reread );
		$this->assertSame( '222', $reread->tripadvisorLocationId );
		$this->assertStringContainsString( 'd222', (string) $reread->socials->tripadvisor );
	}

	public function test_provider_configuration_is_read_when_the_service_is_resolved(): void {
		$this->assertFalse(
			$this->app->make( PlacesService::class )->providers()['tripadvisor']['configured']
		);

		$this->app['config']->set( 'oos.places.providers.tripadvisor_api_key', 'test-key' );

		$this->assertTrue(
			$this->app->make( PlacesService::class )->providers()['tripadvisor']['configured']
		);
	}

	/**
	 * Build a place from the fields a case cares about.
	 *
	 * @param array<string, mixed> $spec Overrides.
	 */
	public function test_enrichment_candidates_are_read_from_the_json_paths(): void {
		$enrichment = $this->app->make( PlaceEnrichmentStoreInterface::class );

		$coordinateLess = $this->store->save( $this->place( 'No coordinates', array( 'googlePlaceId' => 'ChIJ-a' ) ) );
		$complete       = $this->store->save(
			$this->place(
				'Complete',
				array(
					'coordinates'   => new GeoPoint( 18.5, -77.9 ),
					'rating'        => new PlaceRating( 4.2, 5 ),
					'googlePlaceId' => 'ChIJ-b',
				)
			)
		);

		$this->assertSame(
			array( $coordinateLess->id ),
			array_map( static fn ( Place $place ): ?int => $place->id, $enrichment->missingCoordinates( 10 ) )
		);

		$details = array_map(
			static fn ( Place $place ): ?int => $place->id,
			$enrichment->missingDetails( 10 )
		);

		// The coordinate-less place has an id but no rating, so it is still a
		// details candidate; the complete one is not.
		$this->assertContains( $coordinateLess->id, $details );
		$this->assertNotContains( $complete->id, $details );
	}

	public function test_enrichment_candidates_respect_the_limit_and_the_oldest_order(): void {
		$enrichment = $this->app->make( PlaceEnrichmentStoreInterface::class );

		$first  = $this->store->save( $this->place( 'First', array( 'googlePlaceId' => 'ChIJ-first' ) ) );
		$second = $this->store->save( $this->place( 'Second', array( 'googlePlaceId' => 'ChIJ-second' ) ) );

		$this->assertSame(
			array( $first->id ),
			array_map( static fn ( Place $place ): ?int => $place->id, $enrichment->missingCoordinates( 1 ) )
		);

		$this->assertSame(
			array( $first->id, $second->id ),
			array_map( static fn ( Place $place ): ?int => $place->id, $enrichment->missingCoordinates( 5 ) )
		);
	}

	public function test_find_by_google_place_id_is_the_dedupe_lookup(): void {
		$enrichment = $this->app->make( PlaceEnrichmentStoreInterface::class );

		$stored = $this->store->save( $this->place( 'Rick', array( 'googlePlaceId' => 'ChIJ-1' ) ) );

		$this->assertSame( $stored->id, $enrichment->findByGooglePlaceId( 'ChIJ-1' )->id );
		$this->assertNull( $enrichment->findByGooglePlaceId( 'ChIJ-nope' ) );
		$this->assertNull( $enrichment->findByGooglePlaceId( '   ' ) );
	}

	public function test_a_place_writes_the_coordinate_columns_and_the_amenity_index(): void {
		$stored = $this->store->save(
			$this->place(
				'Sugar Mill',
				array(
					'coordinates' => new GeoPoint( 18.520758, -77.8359 ),
					'amenities'   => array( 'Ocean view', 'Pool', 'ocean view' ),
				)
			)
		);

		$row = DB::table( 'nvoos_places' )->where( 'id', $stored->id )->first();

		$this->assertNotNull( $row );
		$this->assertSame( 18.520758, round( (float) $row->latitude, 6 ) );
		$this->assertSame( -77.8359, round( (float) $row->longitude, 6 ) );

		$amenities = DB::table( 'nvoos_place_amenities' )
			->where( 'place_id', $stored->id )
			->pluck( 'amenity' )
			->all();

		sort( $amenities );

		$this->assertSame( array( 'Ocean view', 'Pool' ), $amenities );
	}

	public function test_the_aggregate_round_trips_hierarchy_provenance_and_details(): void {
		$stored = $this->store->save(
			$this->place(
				'Beach Bar',
				array(
					'parentPlaceId'      => 4,
					'relationshipType'   => 'part_of',
					'sourceUrl'          => 'https://example.test/beach-bar',
					'reviewDistribution' => ReviewDistribution::fromArray( array( 5 => 3, 4 => 1 ) ),
					'details'            => array(
						'video'    => 'https://video.example.test/bar',
						'criteria' => array( 'food' => 4.8 ),
					),
				)
			)
		);

		$found = $this->store->find( $stored->id );

		$this->assertNotNull( $found );
		$this->assertSame( 4, $found->parentPlaceId );
		$this->assertSame( 'part_of', $found->relationshipType );
		$this->assertSame( 'https://example.test/beach-bar', $found->sourceUrl );
		$this->assertNotNull( $found->reviewDistribution );
		$this->assertSame( array( 1 => 0, 2 => 0, 3 => 0, 4 => 1, 5 => 3 ), $found->reviewDistribution->toArray() );

		// The modelled key is first-class; the residual keeps only what the
		// aggregate does not model.
		$this->assertSame( array( 'video' => 'https://video.example.test/bar' ), $found->details );
	}

	public function test_a_legacy_relationship_and_list_distribution_hydrate_defensively(): void {
		$stored = $this->store->save( $this->place( 'Beach Bar' ) );

		$current = (array) json_decode( (string) DB::table( 'nvoos_places' )->where( 'id', $stored->id )->value( 'data' ), true );

		DB::table( 'nvoos_places' )->where( 'id', $stored->id )->update(
			array(
				'data' => json_encode(
					array_merge(
						$current,
						array(
							'relationshipType'   => 'branch',
							'sourceUrl'          => 'ftp://example.test/file',
							'reviewDistribution' => array( 3, 1, 0, 0, 5 ),
						)
					)
				),
			)
		);

		$found = $this->store->find( $stored->id );

		$this->assertNotNull( $found );
		$this->assertNull( $found->relationshipType );
		$this->assertNull( $found->sourceUrl );
		$this->assertNull( $found->reviewDistribution );
	}

	public function test_saving_a_place_replaces_its_amenity_index(): void {
		$stored  = $this->store->save( $this->place( 'One', array( 'amenities' => array( 'Pool', 'Spa' ) ) ) );
		$updated = $this->store->save( $this->copyPlace( $stored, array( 'amenities' => array( 'Spa' ) ) ) );

		$amenities = DB::table( 'nvoos_place_amenities' )
			->where( 'place_id', $updated->id )
			->pluck( 'amenity' )
			->all();

		$this->assertSame( array( 'Spa' ), $amenities );
	}

	public function test_delete_removes_the_amenity_index(): void {
		$stored = $this->store->save( $this->place( 'One', array( 'amenities' => array( 'Pool' ) ) ) );

		$this->assertTrue( $this->store->delete( $stored->id ) );
		$this->assertSame( 0, DB::table( 'nvoos_place_amenities' )->where( 'place_id', $stored->id )->count() );
	}

	public function test_price_and_amenity_filter_before_the_page(): void {
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->store->save(
				$this->place(
					sprintf( 'Place %02d', $i ),
					array(
						'priceLevel' => $i <= 3 ? 2 : 4,
						'amenities'  => $i <= 2 ? array( 'Ocean view' ) : array( 'Wi-Fi' ),
					)
				)
			);
		}

		$collection = $this->filteredStore()->queryWithFilter(
			new PlaceQuery( perPage: 1, page: 2, orderBy: PlaceQuery::ORDER_NAME ),
			new PlaceFilter( priceLevel: 2, amenity: 'ocean view' )
		);

		$this->assertSame( 2, $collection->total );
		$this->assertCount( 1, $collection->items );
		$this->assertSame( 'Place 02', $collection->items[0]->title );
	}

	public function test_a_radius_orders_by_distance_and_excludes_unplaced_places(): void {
		$this->store->save( $this->place( 'Far Cafe', array( 'coordinates' => new GeoPoint( 18.6, -77.9 ) ) ) );
		$this->store->save( $this->place( 'Near Cafe', array( 'coordinates' => new GeoPoint( 18.41, -77.9 ) ) ) );
		$this->store->save( $this->place( 'Unplaced Cafe' ) );
		$this->store->save( $this->place( 'Mid Cafe', array( 'coordinates' => new GeoPoint( 18.42, -77.9 ) ) ) );

		$wide = $this->filteredStore()->queryWithFilter(
			new PlaceQuery( perPage: 10, orderBy: PlaceQuery::ORDER_NAME ),
			new PlaceFilter( near: new GeoPoint( 18.4, -77.9 ), radiusKm: 100.0 )
		);

		$this->assertSame( 3, $wide->total );
		$this->assertSame(
			array( 'Near Cafe', 'Mid Cafe', 'Far Cafe' ),
			array_map( static fn ( Place $place ): string => $place->title, $wide->items )
		);

		$tight = $this->filteredStore()->queryWithFilter(
			new PlaceQuery( perPage: 10, orderBy: PlaceQuery::ORDER_NAME ),
			new PlaceFilter( near: new GeoPoint( 18.4, -77.9 ), radiusKm: 5.0 )
		);

		$this->assertSame( 2, $tight->total );
	}

	public function test_closed_places_are_hidden_and_unknown_hours_are_kept(): void {
		$this->store->save(
			$this->place( 'Closed Cafe', array( 'hours' => array( OpeningHours::closed( DayOfWeek::Monday ) ) ) )
		);
		$this->store->save( $this->place( 'Unknown Cafe' ) );

		$collection = $this->filteredStore()->queryWithFilter(
			new PlaceQuery( orderBy: PlaceQuery::ORDER_NAME ),
			new PlaceFilter( excludeClosed: true, at: new \DateTimeImmutable( '2026-12-14 12:00:00' ) )
		);

		$this->assertSame( 1, $collection->total );
		$this->assertSame( 'Unknown Cafe', $collection->items[0]->title );
	}

	public function test_an_empty_filter_matches_the_browse_query(): void {
		for ( $i = 1; $i <= 3; $i++ ) {
			$this->store->save( $this->place( sprintf( 'Place %02d', $i ) ) );
		}

		$query    = new PlaceQuery( perPage: 2, page: 2, orderBy: PlaceQuery::ORDER_NAME );
		$browse   = $this->store->query( $query );
		$filtered = $this->filteredStore()->queryWithFilter( $query, new PlaceFilter() );

		$this->assertSame( $browse->toArray(), $filtered->toArray() );
	}

	/**
	 * The store under its filter contract.
	 */
	private function filteredStore(): PlaceFilterStoreInterface {
		$this->assertInstanceOf( PlaceFilterStoreInterface::class, $this->store );

		return $this->store;
	}

	private function place( string $title, array $spec = array() ): Place {
		return new Place(
			id: $spec['id'] ?? null,
			title: $title,
			description: (string) ( $spec['description'] ?? '' ),
			slug: $spec['slug'] ?? null,
			address: $spec['address'] ?? null,
			coordinates: $spec['coordinates'] ?? null,
			phone: $spec['phone'] ?? null,
			email: $spec['email'] ?? null,
			website: $spec['website'] ?? null,
			socials: $spec['socials'] ?? new PlaceSocials(),
			rating: $spec['rating'] ?? null,
			priceLevel: $spec['priceLevel'] ?? null,
			hours: $spec['hours'] ?? array(),
			amenities: $spec['amenities'] ?? array(),
			gallery: $spec['gallery'] ?? array(),
			categories: $spec['categories'] ?? array(),
			locations: $spec['locations'] ?? array(),
			tags: $spec['tags'] ?? array(),
			type: $spec['type'] ?? null,
			featured: (bool) ( $spec['featured'] ?? false ),
			views: (int) ( $spec['views'] ?? 0 ),
			reviewsCount: (int) ( $spec['reviewsCount'] ?? 0 ),
			criteria: $spec['criteria'] ?? array(),
			claimable: (bool) ( $spec['claimable'] ?? false ),
			claimApproved: (bool) ( $spec['claimApproved'] ?? false ),
			googlePlaceId: $spec['googlePlaceId'] ?? null,
			tripadvisorLocationId: $spec['tripadvisorId'] ?? null,
			bookingHotelId: $spec['bookingId'] ?? null,
			ubereatsStoreId: $spec['ubereatsId'] ?? null,
			legacyId: $spec['legacyId'] ?? null,
			parentPlaceId: $spec['parentPlaceId'] ?? null,
			relationshipType: $spec['relationshipType'] ?? null,
			sourceUrl: $spec['sourceUrl'] ?? null,
			reviewDistribution: $spec['reviewDistribution'] ?? null,
			details: $spec['details'] ?? array(),
		);
	}

	/**
	 * A copy of a stored place with some fields replaced.
	 *
	 * @param array<string, mixed> $changes Overrides.
	 */
	private function copyPlace( Place $place, array $changes ): Place {
		return new Place(
			id: $changes['id'] ?? $place->id,
			title: $changes['title'] ?? $place->title,
			description: $changes['description'] ?? $place->description,
			slug: $changes['slug'] ?? $place->slug,
			address: $changes['address'] ?? $place->address,
			coordinates: $changes['coordinates'] ?? $place->coordinates,
			phone: $changes['phone'] ?? $place->phone,
			email: $changes['email'] ?? $place->email,
			website: $changes['website'] ?? $place->website,
			socials: $changes['socials'] ?? $place->socials,
			rating: $changes['rating'] ?? $place->rating,
			priceLevel: $changes['priceLevel'] ?? $place->priceLevel,
			hours: $changes['hours'] ?? $place->hours,
			amenities: $changes['amenities'] ?? $place->amenities,
			gallery: $changes['gallery'] ?? $place->gallery,
			categories: $changes['categories'] ?? $place->categories,
			locations: $changes['locations'] ?? $place->locations,
			tags: $changes['tags'] ?? $place->tags,
			type: $changes['type'] ?? $place->type,
			featured: $changes['featured'] ?? $place->featured,
			views: $changes['views'] ?? $place->views,
			reviewsCount: $changes['reviewsCount'] ?? $place->reviewsCount,
			criteria: $changes['criteria'] ?? $place->criteria,
			claimable: $changes['claimable'] ?? $place->claimable,
			claimApproved: $changes['claimApproved'] ?? $place->claimApproved,
			googlePlaceId: $changes['googlePlaceId'] ?? $place->googlePlaceId,
			tripadvisorLocationId: $changes['tripadvisorId'] ?? $place->tripadvisorLocationId,
			bookingHotelId: $changes['bookingId'] ?? $place->bookingHotelId,
			ubereatsStoreId: $changes['ubereatsId'] ?? $place->ubereatsStoreId,
			legacyId: $changes['legacyId'] ?? $place->legacyId,
			createdAt: $changes['createdAt'] ?? $place->createdAt,
			updatedAt: $changes['updatedAt'] ?? $place->updatedAt,
			parentPlaceId: $changes['parentPlaceId'] ?? $place->parentPlaceId,
			relationshipType: $changes['relationshipType'] ?? $place->relationshipType,
			sourceUrl: $changes['sourceUrl'] ?? $place->sourceUrl,
			reviewDistribution: $changes['reviewDistribution'] ?? $place->reviewDistribution,
			details: $changes['details'] ?? $place->details,
		);
	}

	/**
	 * @param list<PlaceTerm> $terms Terms.
	 * @return list<string>
	 */
	private function termSlugs( array $terms ): array {
		return array_map( static fn ( PlaceTerm $term ): string => $term->slug, $terms );
	}
}
