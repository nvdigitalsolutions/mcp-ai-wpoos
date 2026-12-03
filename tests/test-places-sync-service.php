<?php
/**
 * `place_providers` sync through the Places application service.
 *
 * The tool used to call each static partner class directly, while the REST
 * surface and the forge read the same identifiers through
 * `PlacesService::syncProvider()`. That was two implementations of one rule.
 * These tests pin the service path:
 *
 *   - the meta delta is exactly the delta the static path wrote, so the partner
 *     terms invariants are unchanged;
 *   - a repeat sync adds no key (an upsert, not an append);
 *   - a dry run previews the parsed identifiers without writing anything;
 *   - a bare Tripadvisor id stores the id and no invented URL.
 *
 * The link rules, the cache TTL and the admin preview have their own suites.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

use Nvoos\Core\Domain\Entity\Place;

/**
 * Storage delta and preview for the service-backed sync.
 */
class WP_MCP_AI_Places_Sync_Service_Test extends WP_UnitTestCase {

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
	 * Sync is deterministic and offline; the API surface is `lookup`.
	 *
	 * @return never
	 */
	public function forbid_http() {
		$this->fail( 'A provider sync performed network I/O.' );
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
				'Sync Place',
				'',
				'sync-' . wp_generate_password( 6, false )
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
	 * Run the tool's sync action as an administrator.
	 *
	 * @param int    $place_id Place id.
	 * @param string $provider Provider id.
	 * @param string $value    URL or id.
	 * @param bool   $dry_run  Preview only.
	 * @return array|WP_Error
	 */
	private function run_sync( $place_id, $provider, $value, $dry_run = false ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$tool = new WP_MCP_AI_Tool_Place_Providers();

		return $tool->execute(
			array(
				'place_id' => $place_id,
				'action'   => 'sync',
				'provider' => $provider,
				'value'    => $value,
				'dry_run'  => $dry_run,
			)
		);
	}

	/**
	 * Tripadvisor writes the identifier, the canonical URL and the sync record.
	 */
	public function test_the_tool_writes_the_tripadvisor_delta() {
		$place  = $this->save_place();
		$before = $this->meta_keys( $place->id );

		$result = $this->run_sync(
			$place->id,
			'tripadvisor',
			'https://www.tripadvisor.com/Restaurant_Review-g147311-d1234567-Reviews-Sync'
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( '1234567', $result['location_id'] );
		$this->assertSame(
			array( '_place_provider_sync', '_place_tripadvisor', '_place_tripadvisor_location_id' ),
			$this->added_keys( $place->id, $before )
		);

		$sync = get_post_meta( $place->id, '_place_provider_sync', true );
		$this->assertSame( 'ok', $sync['tripadvisor']['status'] );
	}

	/**
	 * Booking.com writes the URL, the hotel id and the sync record.
	 */
	public function test_the_tool_writes_the_booking_delta() {
		$place  = $this->save_place();
		$before = $this->meta_keys( $place->id );

		$result = $this->run_sync(
			$place->id,
			'booking',
			'https://www.booking.com/hotel/jm/sync-hotel.html'
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'sync-hotel', $result['hotel_id'] );
		$this->assertSame(
			array( '_place_booking', '_place_booking_hotel_id', '_place_provider_sync' ),
			$this->added_keys( $place->id, $before )
		);
	}

	/**
	 * Uber Eats writes the store id and the sync record.
	 */
	public function test_the_tool_writes_the_ubereats_delta() {
		$place  = $this->save_place();
		$before = $this->meta_keys( $place->id );

		$result = $this->run_sync( $place->id, 'ubereats', 'abc123def4567890' );

		$this->assertIsArray( $result );
		$this->assertSame( 'abc123def4567890', $result['store_id'] );
		$this->assertSame(
			array( '_place_provider_sync', '_place_ubereats_store_id' ),
			$this->added_keys( $place->id, $before )
		);
	}

	/**
	 * Syncing the same value twice is an upsert, not an append.
	 */
	public function test_a_second_sync_adds_no_key() {
		$place = $this->save_place();

		$this->run_sync( $place->id, 'booking', 'https://www.booking.com/hotel/jm/sync-once.html' );
		$after_first = $this->meta_keys( $place->id );

		$result = $this->run_sync( $place->id, 'booking', 'https://www.booking.com/hotel/jm/sync-once.html' );

		$this->assertIsArray( $result );
		$this->assertSame( array(), $this->added_keys( $place->id, $after_first ) );
		$this->assertSame( 'sync-once', get_post_meta( $place->id, '_place_booking_hotel_id', true ) );

		$sync = get_post_meta( $place->id, '_place_provider_sync', true );
		$this->assertSame( 'ok', $sync['booking']['status'] );
	}

	/**
	 * A dry run previews the parsed identifier and writes nothing.
	 */
	public function test_a_dry_run_previews_without_writing() {
		$place = $this->save_place();

		$result = $this->run_sync(
			$place->id,
			'booking',
			'https://www.booking.com/hotel/jm/sync-preview.html',
			true
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['dry_run'] );
		$this->assertSame( 'sync-preview', $result['hotel_id'] );
		$this->assertSame( array(), $result['stored'] );
		$this->assertSame( '', get_post_meta( $place->id, '_place_booking', true ) );
		$this->assertSame( '', get_post_meta( $place->id, '_place_provider_sync', true ) );
	}

	/**
	 * A bare Tripadvisor location id stores no invented URL.
	 */
	public function test_a_bare_tripadvisor_id_stores_no_url() {
		$place  = $this->save_place();
		$before = $this->meta_keys( $place->id );

		$result = $this->run_sync( $place->id, 'tripadvisor', '1234567' );

		$this->assertIsArray( $result );
		$this->assertSame( '1234567', $result['location_id'] );
		$this->assertSame( '', $result['url'] );
		$this->assertSame(
			array( '_place_provider_sync', '_place_tripadvisor_location_id' ),
			$this->added_keys( $place->id, $before )
		);
	}
}
