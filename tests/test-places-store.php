<?php
/**
 * Tests for the WordPress adapter over the framework-agnostic Places domain.
 *
 * The adapter exists so the Pro tools and the Astro forge exercise one
 * implementation of directory behaviour. These tests pin the parts that fail
 * silently rather than loudly:
 *
 *   ordering    a meta sort that INNER JOINs drops every unrated place
 *   paging      a filter applied after the page turns page two into "no results"
 *   facets      taxonomy-lifetime counts disagree with the filtered list
 *   search      WordPress searches title/content, not the address
 *   round-trip  a save that loses a primitive nobody noticed
 *   parity      the adapter writing different meta keys to the helper
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;

/**
 * Store, mapper, provider delegation and runtime wiring.
 */
class WP_MCP_AI_Places_Store_Test extends WP_UnitTestCase {

	/**
	 * Store under test.
	 *
	 * @var WP_MCP_AI_Place_Store
	 */
	private $store;

	/**
	 * Original plugin settings.
	 *
	 * @var array
	 */
	private $original_settings;

	/**
	 * Original Places settings.
	 *
	 * @var array
	 */
	private $original_place_settings;

	/**
	 * Set up: enable Places, register the CPT, build the store.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->original_settings       = get_option( 'wp_mcp_ai_settings', array() );
		$this->original_place_settings = get_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, array() );

		global $wp_post_types, $wp_taxonomies;
		unset( $wp_post_types['mcp_ai_place'] );
		foreach ( array( 'mcp_ai_place_type', 'mcp_ai_place_location', 'mcp_ai_place_tag' ) as $taxonomy ) {
			unset( $wp_taxonomies[ $taxonomy ] );
		}

		$settings                             = $this->original_settings;
		$settings['enable_places_management'] = true;
		update_option( 'wp_mcp_ai_settings', $settings );
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, array() );

		wp_mcp_ai_register_places_management_post_type();
		wp_mcp_ai_register_place_meta();

		$this->store = new WP_MCP_AI_Place_Store();

		WP_MCP_AI_Places_Runtime::reset();
	}

	/**
	 * Tear down: restore settings.
	 */
	public function tearDown(): void {
		update_option( 'wp_mcp_ai_settings', $this->original_settings );
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, $this->original_place_settings );
		WP_MCP_AI_Places_Runtime::reset();

		parent::tearDown();
	}

	/**
	 * Save a place built from a small array of overrides.
	 *
	 * @param array $overrides Field overrides.
	 * @return Place
	 */
	private function make_place( array $overrides = array() ) {
		$args = array_merge(
			array(
				'title'       => 'Test Place',
				'slug'        => '',
				'description' => '',
				'address'     => null,
				'coordinates' => null,
				'rating'      => null,
				'hours'       => array(),
				'categories'  => array(),
				'locations'   => array(),
				'tags'        => array(),
				'featured'    => false,
				'views'       => 0,
				'reviews'     => 0,
			),
			$overrides
		);

		$place = new Place(
			null,
			$args['title'],
			$args['description'],
			'' !== $args['slug'] ? $args['slug'] : null,
			$args['address'],
			$args['coordinates'],
			null,
			null,
			null,
			new PlaceSocials(),
			$args['rating'],
			null,
			$args['hours'],
			array(),
			array(),
			$args['categories'],
			$args['locations'],
			$args['tags'],
			null,
			(bool) $args['featured'],
			(int) $args['views'],
			(int) $args['reviews']
		);

		return $this->store->save( $place );
	}

	/**
	 * A category term value.
	 *
	 * @param string $name Name.
	 * @param string $slug Slug.
	 * @return PlaceTerm
	 */
	private function term( $name, $slug ) {
		return new PlaceTerm( 0, $name, $slug );
	}

	// -------------------------------------------------------------------------
	// Round-trip
	// -------------------------------------------------------------------------

	/**
	 * Every fact a renderer needs survives a save/read cycle.
	 */
	public function test_round_trip_preserves_the_entity() {
		$saved = $this->make_place(
			array(
				'title'       => 'Rick\'s Cafe',
				'slug'        => 'ricks-cafe',
				'description' => '<p>Cliff-side seafood.</p>',
				'address'     => new PlaceAddress( 'West End Road', 'Negril', 'Westmoreland', null, 'JM' ),
				'coordinates' => new GeoPoint( 18.3645, -78.1372 ),
				'rating'      => new PlaceRating( 4.5, 18 ),
				'hours'       => array( new OpeningHours( DayOfWeek::Monday, '09:00', '17:00' ) ),
				'categories'  => array( $this->term( 'Restaurant', 'restaurant' ) ),
				'locations'   => array( $this->term( 'Negril', 'negril' ) ),
				'tags'        => array( $this->term( 'Sunset', 'sunset' ) ),
				'featured'    => true,
				'views'       => 42,
			)
		);

		$this->assertIsInt( $saved->id );

		$found = $this->store->find( $saved->id );

		$this->assertInstanceOf( Place::class, $found );
		$this->assertSame( 'Rick\'s Cafe', $found->title );
		$this->assertSame( 'ricks-cafe', $found->slug );
		$this->assertStringContainsString( 'Cliff-side seafood.', $found->description );
		$this->assertSame( 'West End Road', $found->address->street );
		$this->assertSame( 'Negril', $found->address->city );
		$this->assertSame( 'JM', $found->address->country );
		$this->assertTrue( $found->hasCoordinates() );
		$this->assertSame( 18.3645, $found->coordinates->latitude );
		$this->assertSame( 4.5, $found->rating->value );
		$this->assertSame( 18, $found->rating->reviewsCount );
		$this->assertCount( 1, $found->hours );
		$this->assertSame( '09:00', $found->hours[0]->opens );
		$this->assertSame( array( 'restaurant' ), array_map( static fn ( $t ) => $t->slug, $found->categories ) );
		$this->assertSame( array( 'negril' ), array_map( static fn ( $t ) => $t->slug, $found->locations ) );
		$this->assertSame( array( 'sunset' ), array_map( static fn ( $t ) => $t->slug, $found->tags ) );
		$this->assertTrue( $found->featured );
		$this->assertSame( 42, $found->views );
	}

	/**
	 * The slug lookup is the URL identity.
	 */
	public function test_find_by_slug() {
		$this->make_place(
			array(
				'title' => 'Blue Lagoon',
				'slug'  => 'blue-lagoon',
			)
		);

		$found = $this->store->findBySlug( 'blue-lagoon' );

		$this->assertInstanceOf( Place::class, $found );
		$this->assertSame( 'Blue Lagoon', $found->title );
		$this->assertNull( $this->store->findBySlug( 'no-such-place' ) );
	}

	/**
	 * A page is not a place.
	 */
	public function test_find_rejects_another_post_type() {
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertNull( $this->store->find( $page_id ) );
		$this->assertNull( $this->store->find( 0 ) );
	}

	/**
	 * A raw `_place_rating` above five is a write bug, not a 90% score.
	 */
	public function test_mapper_ignores_an_out_of_range_rating() {
		$place = $this->make_place( array( 'title' => 'Broken Rating' ) );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Test fixture writing raw meta to exercise the mapper.
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $place->id,
				'meta_key'   => '_place_rating', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Test fixture.
				'meta_value' => '85', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Test fixture.
			)
		);
		wp_cache_delete( $place->id, 'post_meta' );
		clean_post_cache( $place->id );

		$found = $this->store->find( $place->id );

		$this->assertNull( $found->rating );
	}

	// -------------------------------------------------------------------------
	// Query semantics
	// -------------------------------------------------------------------------

	/**
	 * Types and locations filter with OR-within, AND-across.
	 */
	public function test_query_filters_by_category_and_location() {
		$restaurant_negirl = $this->make_place(
			array(
				'title'      => 'Negril Restaurant',
				'categories' => array( $this->term( 'Restaurant', 'restaurant' ) ),
				'locations'  => array( $this->term( 'Negril', 'negril' ) ),
			)
		);
		$bar_negirl        = $this->make_place(
			array(
				'title'      => 'Negril Bar',
				'categories' => array( $this->term( 'Bar', 'bar' ) ),
				'locations'  => array( $this->term( 'Negril', 'negril' ) ),
			)
		);
		$restaurant_mb     = $this->make_place(
			array(
				'title'      => 'Montego Restaurant',
				'categories' => array( $this->term( 'Restaurant', 'restaurant' ) ),
				'locations'  => array( $this->term( 'Montego Bay', 'montego-bay' ) ),
			)
		);

		$result = $this->store->query(
			new PlaceQuery(
				types: array( 'restaurant', 'bar' ),
				locations: array( 'negril' ),
				orderBy: PlaceQuery::ORDER_NAME
			)
		);

		$ids = array_map( static fn ( $p ) => $p->id, $result->items );

		$this->assertSame( 2, $result->total );
		$this->assertContains( $restaurant_negirl->id, $ids );
		$this->assertContains( $bar_negirl->id, $ids );
		$this->assertNotContains( $restaurant_mb->id, $ids );
	}

	/**
	 * Ordering by rating keeps places that have no rating.
	 *
	 * This is the regression a `meta_key` + `meta_value_num` sort causes: the
	 * INNER JOIN removes every unrated row, so a directory sorted by rating
	 * silently shrinks.
	 */
	public function test_query_rating_order_keeps_unrated_places() {
		$unrated = $this->make_place( array( 'title' => 'Alpha Unrated' ) );
		$good    = $this->make_place(
			array(
				'title'  => 'Bravo Good',
				'rating' => new PlaceRating( 4.0, 10 ),
			)
		);
		$best    = $this->make_place(
			array(
				'title'  => 'Charlie Best',
				'rating' => new PlaceRating( 4.8, 20 ),
			)
		);

		$result = $this->store->query( new PlaceQuery( orderBy: PlaceQuery::ORDER_RATING ) );

		$this->assertSame( 3, $result->total );
		$this->assertSame(
			array( $best->id, $good->id, $unrated->id ),
			array_map( static fn ( $p ) => $p->id, $result->items )
		);
	}

	/**
	 * Ordering by featured keeps places that were never flagged.
	 */
	public function test_query_featured_order_keeps_unfeatured_places() {
		$plain    = $this->make_place( array( 'title' => 'Plain' ) );
		$featured = $this->make_place(
			array(
				'title'    => 'Featured',
				'featured' => true,
			)
		);

		$result = $this->store->query( new PlaceQuery( orderBy: PlaceQuery::ORDER_FEATURED ) );

		$this->assertSame( 2, $result->total );
		$this->assertSame( $featured->id, $result->items[0]->id );
		$this->assertSame( $plain->id, $result->items[1]->id );
	}

	/**
	 * Ordering by views is numeric, not lexical ("9" must not beat "42").
	 */
	public function test_query_views_order_is_numeric() {
		$nine    = $this->make_place(
			array(
				'title' => 'Nine',
				'views' => 9,
			)
		);
		$hundred = $this->make_place(
			array(
				'title' => 'Hundred',
				'views' => 100,
			)
		);

		$result = $this->store->query( new PlaceQuery( orderBy: PlaceQuery::ORDER_VIEWS ) );

		$this->assertSame( $hundred->id, $result->items[0]->id );
		$this->assertSame( $nine->id, $result->items[1]->id );
	}

	/**
	 * Search looks inside the address, not only the title.
	 */
	public function test_query_search_matches_the_address() {
		$hidden = $this->make_place(
			array(
				'title'   => 'Sunset Bar',
				'address' => new PlaceAddress( 'Norman Manley Boulevard', 'Negril' ),
			)
		);
		$this->make_place(
			array(
				'title'   => 'Town Bar',
				'address' => new PlaceAddress( 'Harbour Street', 'Montego Bay' ),
			)
		);

		$result = $this->store->query( new PlaceQuery( search: 'Negril' ) );

		$this->assertSame( 1, $result->total );
		$this->assertSame( $hidden->id, $result->items[0]->id );
	}

	/**
	 * The page is taken after filtering, and the total covers everything.
	 */
	public function test_query_pages_after_filtering() {
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->make_place(
				array(
					'title'      => 'Cafe ' . $i,
					'categories' => array( $this->term( 'Cafe', 'cafe' ) ),
				)
			);
		}

		for ( $i = 1; $i <= 3; $i++ ) {
			$this->make_place(
				array(
					'title'      => 'Hotel ' . $i,
					'categories' => array( $this->term( 'Hotel', 'hotel' ) ),
				)
			);
		}

		$result = $this->store->query(
			new PlaceQuery(
				types: array( 'cafe' ),
				page: 2,
				perPage: 2,
				orderBy: PlaceQuery::ORDER_NAME
			)
		);

		$this->assertSame( 5, $result->total );
		$this->assertSame( 3, $result->pages() );
		$this->assertCount( 2, $result->items );
	}

	// -------------------------------------------------------------------------
	// Facets
	// -------------------------------------------------------------------------

	/**
	 * Facet counts describe the filtered selection, not the taxonomy at large.
	 */
	public function test_facets_count_over_the_filtered_selection() {
		$this->make_place(
			array(
				'title'      => 'Negril Restaurant',
				'categories' => array( $this->term( 'Restaurant', 'restaurant' ) ),
				'locations'  => array( $this->term( 'Negril', 'negril' ) ),
			)
		);
		$this->make_place(
			array(
				'title'      => 'Second Negril Restaurant',
				'categories' => array( $this->term( 'Restaurant', 'restaurant' ) ),
				'locations'  => array( $this->term( 'Negril', 'negril' ) ),
			)
		);
		$this->make_place(
			array(
				'title'      => 'Negril Cafe',
				'categories' => array( $this->term( 'Cafe', 'cafe' ) ),
				'locations'  => array( $this->term( 'Negril', 'negril' ) ),
			)
		);
		$this->make_place(
			array(
				'title'      => 'Montego Restaurant',
				'categories' => array( $this->term( 'Restaurant', 'restaurant' ) ),
				'locations'  => array( $this->term( 'Montego Bay', 'montego-bay' ) ),
			)
		);

		$facets = $this->store->facets( new PlaceQuery( locations: array( 'negril' ) ) );

		$this->assertCount( 2, $facets->categories );
		$this->assertSame( 'restaurant', $facets->categories[0]->value );
		$this->assertSame( 2, $facets->categories[0]->count );
		$this->assertSame( 'cafe', $facets->categories[1]->value );
		$this->assertSame( 1, $facets->categories[1]->count );

		// The unfiltered facet sees every location, and the restaurant that is
		// only in Montego Bay.
		$all = $this->store->facets( new PlaceQuery() );

		$this->assertSame( 'negril', $all->locations[0]->value );
		$this->assertSame( 3, $all->locations[0]->count );
		$this->assertSame( 'restaurant', $all->categories[0]->value );
		$this->assertSame( 3, $all->categories[0]->count );
	}

	/**
	 * Buckets are ordered by count, then label.
	 */
	public function test_facets_order_by_count_then_label() {
		foreach ( array( 'Alpha', 'Bravo', 'Bravo', 'Charlie', 'Charlie', 'Charlie' ) as $index => $name ) {
			$this->make_place(
				array(
					'title'      => $name . ' ' . $index,
					'categories' => array( $this->term( $name, strtolower( $name ) ) ),
				)
			);
		}

		$facets = $this->store->facets( new PlaceQuery() );

		$this->assertSame( array( 'charlie', 'bravo', 'alpha' ), array_map( static fn ( $b ) => $b->value, $facets->categories ) );
		$this->assertSame( array( 3, 2, 1 ), array_map( static fn ( $b ) => $b->count, $facets->categories ) );
	}

	/**
	 * An empty catalogue produces empty facets rather than an error.
	 */
	public function test_facets_on_an_empty_catalogue() {
		$facets = $this->store->facets( new PlaceQuery() );

		$this->assertTrue( $facets->isEmpty() );
	}

	// -------------------------------------------------------------------------
	// Save parity with the helper
	// -------------------------------------------------------------------------

	/**
	 * The adapter writes the meta keys the helper owns.
	 */
	public function test_save_writes_the_helper_meta_keys() {
		$place = $this->make_place(
			array(
				'title'       => 'Full Record',
				'address'     => new PlaceAddress( 'Main Street', 'Ocho Rios', 'Saint Ann', 'JM', '00000' ),
				'coordinates' => new GeoPoint( 18.4074, -77.1031 ),
				'rating'      => new PlaceRating( 4.2, 7 ),
				'hours'       => array( new OpeningHours( DayOfWeek::Sunday, '10:00', '16:00' ) ),
				'categories'  => array( $this->term( 'Attraction', 'attraction' ) ),
				'locations'   => array( $this->term( 'Ocho Rios', 'ocho-rios' ) ),
				'featured'    => true,
				'views'       => 12,
			)
		);

		$expected = array(
			'_place_address',
			'_place_address_components',
			'_place_city',
			'_place_state',
			'_place_country',
			'_place_postal_code',
			'_place_latitude',
			'_place_longitude',
			'_place_rating',
			'_place_reviews_count',
			'_place_business_hours',
			'_place_featured',
			'_place_view_count',
			'_place_details',
		);

		foreach ( $expected as $key ) {
			$this->assertNotSame( '', get_post_meta( $place->id, $key, true ), $key . ' must be written' );
		}
	}

	/**
	 * Saved provider facts land on the keys the tools already read.
	 */
	public function test_save_writes_provider_identifiers_and_urls() {
		$place = $this->store->save(
			new Place(
				null,
				'Partner Place',
				'',
				'partner-place',
				null,
				null,
				null,
				null,
				null,
				new PlaceSocials(
					tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567',
					booking: 'https://www.booking.com/hotel/jm/partner.html',
					ubereats: 'https://www.ubereats.com/store/partner/abc123def4567890'
				),
				null,
				null,
				array(),
				array(),
				array(),
				array(),
				array(),
				array(),
				null,
				false,
				0,
				0,
				array(),
				false,
				false,
				tripadvisorLocationId: '1234567',
				bookingHotelId: 'partner',
				ubereatsStoreId: 'abc123def4567890'
			)
		);

		$this->assertSame( '1234567', get_post_meta( $place->id, '_place_tripadvisor_location_id', true ) );
		$this->assertSame( 'partner', get_post_meta( $place->id, '_place_booking_hotel_id', true ) );
		$this->assertSame( 'abc123def4567890', get_post_meta( $place->id, '_place_ubereats_store_id', true ) );
		$this->assertSame( 'https://www.booking.com/hotel/jm/partner.html', get_post_meta( $place->id, '_place_booking', true ) );
	}

	/**
	 * A removed taxonomy axis is cleared, not left behind.
	 */
	public function test_save_clears_a_removed_term() {
		$place = $this->make_place(
			array(
				'title'      => 'Changing',
				'categories' => array( $this->term( 'Restaurant', 'restaurant' ) ),
			)
		);

		$this->assertSame( 'restaurant', get_the_terms( $place->id, 'mcp_ai_place_type' )[0]->slug );

		$updated = $this->store->save(
			new Place(
				$place->id,
				'Changing',
				'',
				$place->slug,
				null,
				null,
				null,
				null,
				null,
				new PlaceSocials(),
				null,
				null,
				array(),
				array(),
				array(),
				array(),
				array(),
				array()
			)
		);

		$this->assertSame( array(), wp_get_object_terms( $updated->id, 'mcp_ai_place_type' ) );
	}

	/**
	 * A missing term is created with its display label, not its slug.
	 */
	public function test_save_creates_a_missing_term_with_its_label() {
		$this->make_place(
			array(
				'title'      => 'Duty Free Shop',
				'categories' => array( $this->term( 'Duty Free', 'duty-free' ) ),
			)
		);

		$term = get_term_by( 'slug', 'duty-free', 'mcp_ai_place_type' );

		$this->assertInstanceOf( WP_Term::class, $term );
		$this->assertSame( 'Duty Free', $term->name );
	}

	/**
	 * Deleting is idempotent.
	 */
	public function test_delete_is_idempotent() {
		$place = $this->make_place( array( 'title' => 'Temporary' ) );

		$this->assertTrue( $this->store->delete( $place->id ) );
		$this->assertFalse( $this->store->delete( $place->id ) );
		$this->assertNull( $this->store->find( $place->id ) );
	}

	// -------------------------------------------------------------------------
	// Mapper
	// -------------------------------------------------------------------------

	/**
	 * All three legacy hour shapes parse into the domain.
	 */
	public function test_mapper_parses_legacy_hour_shapes() {
		$hours = WP_MCP_AI_Place_Mapper::parse_business_hours(
			array(
				'monday'    => '09:00 - 17:00',
				'tuesday'   => array( '10:00', '18:00' ),
				'wednesday' => array( 'closed' => true ),
				'thursday'  => array(
					'open'  => '9:00 am',
					'close' => '5:00 pm',
				),
				'friday'    => 'Closed',
				'saturday'  => '24 hours',
			)
		);

		$this->assertCount( 6, $hours );
		$this->assertSame( DayOfWeek::Monday, $hours[0]->day );
		$this->assertSame( '09:00', $hours[0]->opens );
		$this->assertSame( '17:00', $hours[0]->closes );
		$this->assertSame( '10:00', $hours[1]->opens );
		$this->assertTrue( $hours[2]->closed );
		$this->assertSame( '09:00', $hours[3]->opens );
		$this->assertSame( '17:00', $hours[3]->closes );
		$this->assertTrue( $hours[4]->closed );
		$this->assertTrue( $hours[5]->isAllDay() );
	}

	/**
	 * A list of day rows is accepted too.
	 */
	public function test_mapper_parses_a_list_of_day_rows() {
		$hours = WP_MCP_AI_Place_Mapper::parse_business_hours(
			array(
				array(
					'day'   => 'mon',
					'open'  => '08:00',
					'close' => '12:00',
				),
			)
		);

		$this->assertCount( 1, $hours );
		$this->assertSame( DayOfWeek::Monday, $hours[0]->day );
	}

	/**
	 * A day absent from the source stays unknown.
	 */
	public function test_mapper_does_not_invent_hours() {
		$this->assertSame( array(), WP_MCP_AI_Place_Mapper::parse_business_hours( null ) );
		$this->assertSame( array(), WP_MCP_AI_Place_Mapper::parse_business_hours( array() ) );
		$this->assertSame( array(), WP_MCP_AI_Place_Mapper::parse_business_hours( 'nonsense' ) );
	}

	/**
	 * Clocks normalise across 12-hour, 24-hour and end-of-day spellings.
	 */
	public function test_mapper_normalises_clocks() {
		$this->assertSame( '09:05', WP_MCP_AI_Place_Mapper::parse_clock( '9:05' ) );
		$this->assertSame( '00:00', WP_MCP_AI_Place_Mapper::parse_clock( '12:00 am' ) );
		$this->assertSame( '12:00', WP_MCP_AI_Place_Mapper::parse_clock( '12:00 pm' ) );
		$this->assertSame( '17:00', WP_MCP_AI_Place_Mapper::parse_clock( '5pm' ) );
		$this->assertSame( '23:59', WP_MCP_AI_Place_Mapper::parse_clock( '24:00' ) );
		$this->assertNull( WP_MCP_AI_Place_Mapper::parse_clock( 'noon' ) );
		$this->assertNull( WP_MCP_AI_Place_Mapper::parse_clock( '' ) );
	}

	/**
	 * Formatting is the inverse of parsing for the canonical shape.
	 */
	public function test_mapper_hours_round_trip() {
		$stored = WP_MCP_AI_Place_Mapper::format_business_hours(
			array(
				new OpeningHours( DayOfWeek::Monday, '09:00', '17:00' ),
				OpeningHours::closed( DayOfWeek::Sunday ),
			)
		);

		$this->assertSame(
			array(
				'open'  => '09:00',
				'close' => '17:00',
			),
			$stored['monday']
		);
		$this->assertSame( array( 'closed' => true ), $stored['sunday'] );

		$parsed = WP_MCP_AI_Place_Mapper::parse_business_hours( $stored );

		$this->assertCount( 2, $parsed );
		$this->assertSame( '09:00', $parsed[0]->opens );
		$this->assertTrue( $parsed[1]->closed );
	}

	/**
	 * A blank title is not a place.
	 */
	public function test_mapper_rejects_a_blank_title() {
		$post = new WP_Post(
			(object) array(
				'ID'                => 999999,
				'post_type'         => 'mcp_ai_place',
				'post_title'        => '   ',
				'post_content'      => '',
				'post_name'         => '',
				'post_date_gmt'     => '0000-00-00 00:00:00',
				'post_modified_gmt' => '0000-00-00 00:00:00',
				'post_status'       => 'publish',
			)
		);

		$this->assertNull( WP_MCP_AI_Place_Mapper::to_place( $post ) );
	}

	/**
	 * Null island is a placeholder, not a location.
	 */
	public function test_null_island_does_not_survive_as_a_location() {
		$place = $this->make_place(
			array(
				'title'       => 'Null Island',
				'coordinates' => new GeoPoint( 0.0, 0.0 ),
			)
		);

		$found = $this->store->find( $place->id );

		$this->assertNotNull( $found->coordinates );
		$this->assertFalse( $found->hasCoordinates() );
	}

	// -------------------------------------------------------------------------
	// Provider delegation
	// -------------------------------------------------------------------------

	/**
	 * A Booking.com sync enriches the entity and its links carry the affiliate id.
	 */
	public function test_booking_delegator_syncs_and_links() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array( 'booking_affiliate_id' => '123456' )
		);

		$place   = $this->make_place( array( 'title' => 'Partner Hotel' ) );
		$service = WP_MCP_AI_Places_Runtime::service();

		$synced = $service->syncProvider(
			$place,
			'booking',
			'https://www.booking.com/hotel/jm/partner-hotel.html'
		);

		$this->assertSame( 'partner-hotel', $synced->bookingHotelId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Domain property is camelCase by contract.
		$this->assertSame( 'https://www.booking.com/hotel/jm/partner-hotel.html', $synced->socials->booking );

		$links = $service->providerLinks( $synced );

		$this->assertCount( 1, $links->booking );
		$this->assertStringContainsString( 'aid=123456', $links->booking[0]->url );
		$this->assertSame( 'booking', $links->booking[0]->kind->value );
		$this->assertStringContainsString( 'sponsored', $links->booking[0]->rel );
	}

	/**
	 * A Tripadvisor listing id is parsed from the canonical URL.
	 */
	public function test_tripadvisor_delegator_parses_a_location_id() {
		$place   = $this->make_place( array( 'title' => 'Reviewed Place' ) );
		$service = WP_MCP_AI_Places_Runtime::service();

		$synced = $service->syncProvider(
			$place,
			'tripadvisor',
			'https://www.tripadvisor.com/Restaurant_Review-g147311-d1234567-Reviews-Ricks_Cafe-Negril.html'
		);

		$this->assertSame( '1234567', $synced->tripadvisorLocationId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Domain property is camelCase by contract.
		$this->assertSame(
			'https://www.tripadvisor.com/Restaurant_Review-g147311-d1234567-Reviews-Ricks_Cafe-Negril.html',
			$synced->socials->tripadvisor
		);
	}

	/**
	 * An Uber Eats UUID is parsed and kept as the store id.
	 */
	public function test_ubereats_delegator_parses_a_uuid() {
		$place   = $this->make_place( array( 'title' => 'Delivery Place' ) );
		$service = WP_MCP_AI_Places_Runtime::service();

		$synced = $service->syncProvider( $place, 'ubereats', 'abc123def4567890' );

		$this->assertSame( 'abc123def4567890', $synced->ubereatsStoreId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Domain property is camelCase by contract.
	}

	/**
	 * A dry run validates and changes nothing.
	 */
	public function test_a_dry_run_returns_the_place_unchanged() {
		$place   = $this->make_place( array( 'title' => 'Dry Run' ) );
		$service = WP_MCP_AI_Places_Runtime::service();

		$synced = $service->syncProvider( $place, 'booking', 'partner-hotel', true );

		$this->assertSame( $place->id, $synced->id );
		$this->assertNull( $synced->bookingHotelId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Domain property is camelCase by contract.

		$this->expectException( \InvalidArgumentException::class );
		$service->syncProvider( $place, 'booking', '', true );
	}

	// -------------------------------------------------------------------------
	// Runtime wiring
	// -------------------------------------------------------------------------

	/**
	 * The service is assembled with all three providers.
	 */
	public function test_runtime_builds_the_service() {
		$service   = WP_MCP_AI_Places_Runtime::service();
		$providers = $service->providers();

		$this->assertSame( array( 'tripadvisor', 'booking', 'ubereats' ), array_keys( $providers ) );
	}

	/**
	 * The URL shape is filterable per site.
	 */
	public function test_runtime_paths_are_filterable() {
		add_filter(
			'wp_mcp_ai_places_base_path',
			static function () {
				return '/attractions';
			}
		);

		$paths = WP_MCP_AI_Places_Runtime::paths();

		$this->assertSame( '/attractions', $paths->basePath ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Domain property is camelCase by contract.
		$this->assertSame( '/attractions/blue-lagoon/', $paths->placePath( 'blue-lagoon' ) );
	}

	/**
	 * The landing floor is filterable and falls back to the default on garbage.
	 */
	public function test_runtime_landing_policy_is_filterable() {
		add_filter(
			'wp_mcp_ai_places_landing_min_places',
			static function () {
				return 2;
			}
		);

		$this->assertSame( 2, WP_MCP_AI_Places_Runtime::landing_policy()->minPlaces );

		add_filter(
			'wp_mcp_ai_places_landing_min_places',
			static function () {
				return 0;
			},
			20
		);

		$this->assertSame( 5, WP_MCP_AI_Places_Runtime::landing_policy()->minPlaces );
	}

	/**
	 * The service reports the landings that clear the floor.
	 */
	public function test_service_landings_respect_the_floor() {
		for ( $i = 1; $i <= 2; $i++ ) {
			$this->make_place(
				array(
					'title'      => 'Restaurant ' . $i,
					'categories' => array( $this->term( 'Restaurant', 'restaurant' ) ),
				)
			);
		}

		$service = WP_MCP_AI_Places_Runtime::service();

		// Default floor is five: two does not earn a landing.
		$this->assertSame( array(), $service->landings() );

		WP_MCP_AI_Places_Runtime::reset();

		add_filter(
			'wp_mcp_ai_places_landing_min_places',
			static function () {
				return 2;
			}
		);

		$landings = WP_MCP_AI_Places_Runtime::service()->landings();

		$this->assertCount( 1, $landings );
		$this->assertSame( 'restaurant', $landings[0]->slug );
		$this->assertSame( 2, $landings[0]->count );
	}

	/**
	 * An explicit slug survives create_place, which is what keeps a migrated URL.
	 */
	public function test_helper_create_place_preserves_an_explicit_slug() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$place_id = WP_MCP_AI_Place_Helper::create_place(
			array(
				'name' => 'Legacy Slug Place',
				'slug' => 'legacy-slug-place',
			),
			$user_id
		);

		$this->assertNotWPError( $place_id );
		$this->assertSame( 'legacy-slug-place', get_post( $place_id )->post_name );
	}

	/**
	 * A human hours line plus the legacy open-days shorthand becomes structured
	 * hours, so a migration does not lose schema.org data it already holds.
	 */
	public function test_helper_synthesises_business_hours_from_a_text_line_and_days() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$daily_id = WP_MCP_AI_Place_Helper::create_place(
			array(
				'name'       => 'Daily Cafe',
				'hours_text' => '9:00 am - 5:00 pm',
				'serve_days' => array( '0' ),
			),
			$user_id
		);

		$daily = get_post_meta( $daily_id, '_place_business_hours', true );

		$this->assertIsArray( $daily );
		$this->assertCount( 7, $daily );
		$this->assertSame( '09:00 - 17:00', $daily['monday'] );

		$weekday_id = WP_MCP_AI_Place_Helper::create_place(
			array(
				'name'       => 'Weekday Office',
				'hours_text' => '9:00 am - 6:00 pm',
				'serve_days' => array( '1', '2', '3', '4', '5' ),
			),
			$user_id
		);

		$weekdays = get_post_meta( $weekday_id, '_place_business_hours', true );

		$this->assertIsArray( $weekdays );
		$this->assertCount( 5, $weekdays );
		$this->assertArrayHasKey( 'friday', $weekdays );
		$this->assertArrayNotHasKey( 'saturday', $weekdays );
	}

	/**
	 * An unknown open-days token is skipped, never mapped to a guess.
	 */
	public function test_mapper_serve_days_skips_unknown_tokens() {
		$days = WP_MCP_AI_Place_Mapper::serve_days( 'mon, funday, fri' );

		$this->assertSame(
			array( 'monday', 'friday' ),
			array_map( static fn ( DayOfWeek $day ) => $day->value, $days )
		);
	}
}
