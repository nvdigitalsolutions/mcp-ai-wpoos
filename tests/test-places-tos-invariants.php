<?php
/**
 * Partner-terms invariants for the Places toolkit.
 *
 * These are not feature tests. They pin the promises the partner agreements
 * make, in the one place a regression would be invisible until a complaint:
 *
 *   - a sync writes identifiers and a canonical URL, never licensed content;
 *   - a link builder performs no network I/O;
 *   - Tripadvisor links stay in the reviews group, apart from every commercial
 *     call to action;
 *   - a provider returns no link it was not given an identifier for.
 *
 * The cache TTL, the admin-only preview and the affiliate parameters are
 * covered by `tests/test-places-providers.php`; this file covers what is
 * stored and how it is grouped.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;

/**
 * Storage and grouping invariants.
 */
class WP_MCP_AI_Places_Tos_Invariants_Test extends WP_UnitTestCase {

	/**
	 * Store used to create places.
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
	 * Set up: enable Places, register the CPT, forbid network calls.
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

		// A link builder must never fetch. Any HTTP attempt fails the test.
		add_filter( 'pre_http_request', array( $this, 'forbid_http' ), 10, 1 );
	}

	/**
	 * Tear down: restore settings and the HTTP filter.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'forbid_http' ), 10 );

		update_option( 'wp_mcp_ai_settings', $this->original_settings );
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, $this->original_place_settings );
		WP_MCP_AI_Places_Runtime::reset();

		parent::tearDown();
	}

	/**
	 * Fail on any outbound request.
	 *
	 * @return never
	 */
	public function forbid_http() {
		$this->fail( 'A partner link path performed network I/O.' );
	}

	/**
	 * Save a thin place.
	 *
	 * @return Place
	 */
	private function save_place() {
		return $this->store->save(
			new Place(
				null,
				'Invariant Place',
				'',
				'invariant-' . wp_generate_password( 6, false )
			)
		);
	}

	/**
	 * Names of the meta keys a post carries.
	 *
	 * @param int $post_id Post id.
	 * @return string[]
	 */
	private function meta_keys( $post_id ) {
		$keys = array_keys( get_post_meta( $post_id ) );
		sort( $keys );

		return $keys;
	}

	/**
	 * The keys a sync added.
	 *
	 * @param int      $post_id Post id.
	 * @param string[] $before  Keys before.
	 * @return string[]
	 */
	private function added_keys( $post_id, array $before ) {
		$added = array_values( array_diff( $this->meta_keys( $post_id ), $before ) );
		sort( $added );

		return $added;
	}

	/**
	 * No sync may add a key whose name suggests licensed content.
	 *
	 * @param string[] $keys Added keys.
	 */
	private function assert_no_licensed_keys( array $keys ) {
		foreach ( $keys as $key ) {
			foreach ( array( 'review', 'photo', 'detail', 'availability', 'menu' ) as $needle ) {
				$this->assertStringNotContainsString( $needle, $key, $key . ' looks like licensed content' );
			}
		}
	}

	/**
	 * Tripadvisor persists the location id, the canonical URL and sync state only.
	 */
	public function test_tripadvisor_sync_persists_identifiers_only() {
		$place  = $this->save_place();
		$before = $this->meta_keys( $place->id );

		$result = WP_MCP_AI_Place_Provider_Tripadvisor::sync(
			$place->id,
			'https://www.tripadvisor.com/Restaurant_Review-g147311-d1234567-Reviews-Invariant'
		);

		$this->assertIsArray( $result );
		$this->assertSame(
			array( '_place_provider_sync', '_place_tripadvisor', '_place_tripadvisor_location_id' ),
			$this->added_keys( $place->id, $before )
		);
		$this->assert_no_licensed_keys( $this->added_keys( $place->id, $before ) );
	}

	/**
	 * Booking.com persists the property URL, the hotel id and sync state only.
	 */
	public function test_booking_sync_persists_identifiers_only() {
		$place  = $this->save_place();
		$before = $this->meta_keys( $place->id );

		$result = WP_MCP_AI_Place_Provider_Booking::sync(
			$place->id,
			'https://www.booking.com/hotel/jm/invariant.html'
		);

		$this->assertIsArray( $result );
		$this->assertSame(
			array( '_place_booking', '_place_booking_hotel_id', '_place_provider_sync' ),
			$this->added_keys( $place->id, $before )
		);
		$this->assert_no_licensed_keys( $this->added_keys( $place->id, $before ) );
	}

	/**
	 * Uber Eats persists the store URL, the UUID and sync state only.
	 */
	public function test_ubereats_sync_persists_identifiers_only() {
		$place  = $this->save_place();
		$before = $this->meta_keys( $place->id );

		$result = WP_MCP_AI_Place_Provider_Ubereats::sync( $place->id, 'abc123def4567890' );

		$this->assertIsArray( $result );
		$this->assertSame(
			array( '_place_provider_sync', '_place_ubereats_store_id' ),
			$this->added_keys( $place->id, $before )
		);
		$this->assert_no_licensed_keys( $this->added_keys( $place->id, $before ) );
	}

	/**
	 * A Tripadvisor link is a review link and never a commercial one.
	 */
	public function test_tripadvisor_links_stay_out_of_the_commercial_groups() {
		update_option(
			WP_MCP_AI_Place_Provider::SETTINGS_OPTION,
			array(
				'tripadvisor_partner_id'   => 'partner-1',
				'booking_affiliate_id'     => '123456',
				'ubereats_affiliate_id'    => 'aff-9',
				'ubereats_affiliate_param' => 'utm_source',
			)
		);
		WP_MCP_AI_Places_Runtime::reset();

		$place = $this->store->save(
			new Place(
				null,
				'Mixed Place',
				'',
				'mixed-' . wp_generate_password( 6, false ),
				null,
				null,
				null,
				null,
				null,
				new PlaceSocials(
					tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567',
					booking: 'https://www.booking.com/hotel/jm/mixed.html',
					ubereats: 'https://www.ubereats.com/store/mixed/abc123def4567890'
				)
			)
		);

		$links = WP_MCP_AI_Places_Runtime::service()->providerLinks( $place );

		$this->assertCount( 1, $links->reviews );
		$this->assertCount( 1, $links->booking );
		$this->assertCount( 1, $links->ordering );

		$this->assertSame( 'tripadvisor', $links->reviews[0]->provider );
		$this->assertSame( 'reviews', $links->reviews[0]->kind->value );
		$this->assertSame( 'booking', $links->booking[0]->provider );
		$this->assertSame( 'ubereats', $links->ordering[0]->provider );

		foreach ( $links->booking as $link ) {
			$this->assertNotSame( 'tripadvisor', $link->provider );
		}

		foreach ( $links->ordering as $link ) {
			$this->assertNotSame( 'tripadvisor', $link->provider );
		}
	}

	/**
	 * A provider with no identifier returns no link.
	 */
	public function test_a_provider_invents_no_link() {
		$place = $this->save_place();
		$links = WP_MCP_AI_Places_Runtime::service()->providerLinks( $place );

		$this->assertTrue( $links->isEmpty() );
	}
}
