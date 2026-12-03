<?php
/**
 * Tests for the Places partner provider layer (Tripadvisor / Booking.com / Uber Eats).
 *
 * The layer exists to keep a directory's partner boundary explicit:
 *
 *   links   outbound only — no licensed content is stored or rendered.
 *   sync    identifiers and canonical URLs only.
 *   lookup  an ADMIN preview, governed by the partner's display rules.
 *
 * These tests pin the parts a regression would silently break: the URL/id
 * parsers, the affiliate parameters, the 24-hour cache rule (and that an error
 * is never cached), the admin-only preview gate, and the REST exposure that
 * makes a headless forge build possible at all.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Provider layer coverage.
 */
class WP_MCP_AI_Places_Providers_Test extends WP_UnitTestCase {

	/**
	 * Original plugin settings, restored after each test.
	 *
	 * @var array
	 */
	private $original_settings;

	/**
	 * Original Places settings, restored after each test.
	 *
	 * @var array
	 */
	private $original_place_settings;

	/**
	 * Queued HTTP responses for the mock.
	 *
	 * @var array
	 */
	private $http_queue = array();

	/**
	 * Captured HTTP requests (url + args).
	 *
	 * @var array
	 */
	private $http_calls = array();

	/**
	 * Set up: enable Places, register the CPT + meta, install the HTTP mock.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->original_settings       = get_option( 'wp_mcp_ai_settings', array() );
		$this->original_place_settings = get_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, array() );

		// Start from a known registration state (the suite runs init once).
		global $wp_post_types, $wp_taxonomies;
		foreach ( array( 'mcp_ai_place' ) as $post_type ) {
			unset( $wp_post_types[ $post_type ] );
		}
		foreach ( array( 'mcp_ai_place_type', 'mcp_ai_place_location', 'mcp_ai_place_tag' ) as $taxonomy ) {
			unset( $wp_taxonomies[ $taxonomy ] );
		}

		$settings                             = $this->original_settings;
		$settings['enable_places_management'] = true;
		update_option( 'wp_mcp_ai_settings', $settings );
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, array() );

		wp_mcp_ai_register_places_management_post_type();
		wp_mcp_ai_register_place_meta();

		$this->http_queue = array();
		$this->http_calls = array();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down: remove the mock and restore settings.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );

		update_option( 'wp_mcp_ai_settings', $this->original_settings );
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, $this->original_place_settings );

		foreach ( $this->known_transients() as $key ) {
			delete_transient( $key );
		}

		parent::tearDown();
	}

	/**
	 * Every transient key this suite can create.
	 *
	 * @return string[]
	 */
	private function known_transients() {
		$suffixes = array( '1234567', 'abc123def4567890' );
		$keys     = array();
		foreach ( $suffixes as $suffix ) {
			foreach ( array( 'search', 'details', 'reviews', 'photos' ) as $kind ) {
				$keys[] = 'nvoos_ta_' . $kind . '_' . md5( $suffix . 'en' );
			}
		}
		// The search key hashes the lower-cased query, not the raw id.
		$keys[] = 'nvoos_ta_search_' . md5( 'blue lagoonen' );
		return $keys;
	}

	/**
	 * Queue a JSON success response.
	 *
	 * @param mixed $body Decoded body.
	 * @param int   $code HTTP status.
	 */
	private function queue_http( $body, $code = 200 ) {
		$this->http_queue[] = array(
			'body' => $body,
			'code' => $code,
		);
	}

	/**
	 * Queue a transport error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 */
	private function queue_http_error( $code, $message ) {
		$this->http_queue[] = new WP_Error( $code, $message );
	}

	/**
	 * The HTTP mock.
	 *
	 * @param false|array|WP_Error $pre  Short-circuit value.
	 * @param array                $args Request args.
	 * @param string               $url  Request URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $pre, $args, $url ) {
		$this->http_calls[] = array(
			'url'  => $url,
			'args' => $args,
		);
		if ( empty( $this->http_queue ) ) {
			return new WP_Error( 'unexpected_http', 'No mock queued for ' . $url );
		}
		$next = array_shift( $this->http_queue );
		if ( is_wp_error( $next ) ) {
			return $next;
		}
		return array(
			'headers'  => array(),
			'body'     => is_string( $next['body'] ) ? $next['body'] : wp_json_encode( $next['body'] ),
			'response' => array(
				'code'    => $next['code'],
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Create a published place.
	 *
	 * @param array $args Extra post args.
	 * @return int
	 */
	private function create_place( array $args = array() ) {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => 'mcp_ai_place',
					'post_status' => 'publish',
					'post_title'  => 'Test Place',
				),
				$args
			)
		);
	}

	/**
	 * Set the Places provider settings.
	 *
	 * @param array $settings Settings.
	 */
	private function set_place_settings( array $settings ) {
		update_option( WP_MCP_AI_Place_Provider::SETTINGS_OPTION, $settings );
	}

	/**
	 * Parse a URL into its query args.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function query_of( $url ) {
		$parts = wp_parse_url( $url );
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}
		return $query;
	}

	// -----------------------------------------------------------------------
	// Base helpers
	// -----------------------------------------------------------------------

	/**
	 * The three provider classes resolve by id, and nothing else does.
	 */
	public function test_class_for_maps_the_three_providers() {
		$this->assertSame( 'WP_MCP_AI_Place_Provider_Tripadvisor', WP_MCP_AI_Place_Provider::class_for( 'tripadvisor' ) );
		$this->assertSame( 'WP_MCP_AI_Place_Provider_Booking', WP_MCP_AI_Place_Provider::class_for( 'booking' ) );
		$this->assertSame( 'WP_MCP_AI_Place_Provider_Ubereats', WP_MCP_AI_Place_Provider::class_for( 'ubereats' ) );
		$this->assertNull( WP_MCP_AI_Place_Provider::class_for( 'expedia' ) );
	}

	/**
	 * The add_query_args helper merges, preserves, and never duplicates a key.
	 */
	public function test_add_query_args_preserves_and_overrides() {
		$url   = WP_MCP_AI_Place_Provider::add_query_args(
			'https://example.test/path?keep=1&aid=old#frag',
			array(
				'aid'  => 'new',
				'skip' => '',
			)
		);
		$query = $this->query_of( $url );
		$this->assertSame( '1', $query['keep'] );
		$this->assertSame( 'new', $query['aid'] );
		$this->assertArrayNotHasKey( 'skip', $query );
		$this->assertStringEndsWith( '#frag', $url );
	}

	/**
	 * The clean_url helper upgrades a scheme-less host and rejects rubbish.
	 */
	public function test_clean_url_normalises() {
		$this->assertSame( 'https://example.test/x', WP_MCP_AI_Place_Provider::clean_url( 'example.test/x' ) );
		$this->assertSame( 'https://example.test/x', WP_MCP_AI_Place_Provider::clean_url( '//example.test/x' ) );
		$this->assertSame( '', WP_MCP_AI_Place_Provider::clean_url( '' ) );
		$this->assertSame( '', WP_MCP_AI_Place_Provider::clean_url( array( 'no' ) ) );
	}

	/**
	 * The links_for_place helper aggregates and is filterable.
	 */
	public function test_links_for_place_aggregates_and_filters() {
		$place_id = $this->create_place();
		update_post_meta( $place_id, '_place_tripadvisor', 'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html' );
		update_post_meta( $place_id, '_place_ubereats_store_id', 'abc123def4567890' );

		$links = WP_MCP_AI_Place_Provider::links_for_place( $place_id );
		$this->assertCount( 2, $links );
		$this->assertSame(
			array( 'tripadvisor', 'ubereats' ),
			wp_list_pluck( $links, 'provider' )
		);
		$this->assertSame( array(), WP_MCP_AI_Place_Provider::links_for_place( 0 ) );

		$filter = static function ( $links ) {
			return array_slice( $links, 0, 1 );
		};
		add_filter( 'wp_mcp_ai_place_provider_links', $filter );
		$this->assertCount( 1, WP_MCP_AI_Place_Provider::links_for_place( $place_id ) );
		remove_filter( 'wp_mcp_ai_place_provider_links', $filter );
	}

	// -----------------------------------------------------------------------
	// Tripadvisor
	// -----------------------------------------------------------------------

	/**
	 * The default display mode is link_only; an invalid value cannot opt in.
	 */
	public function test_tripadvisor_display_mode_defaults_to_link_only() {
		$this->assertSame( 'link_only', WP_MCP_AI_Place_Provider_Tripadvisor::display_mode() );
		$this->set_place_settings( array( 'tripadvisor_display_mode' => 'runtime' ) );
		$this->assertSame( 'runtime', WP_MCP_AI_Place_Provider_Tripadvisor::display_mode() );
		$this->set_place_settings( array( 'tripadvisor_display_mode' => 'indexable' ) );
		$this->assertSame( 'link_only', WP_MCP_AI_Place_Provider_Tripadvisor::display_mode() );
	}

	/**
	 * Location ids are read from the canonical `-d1234567-` URL shape.
	 */
	public function test_tripadvisor_parse_location_id() {
		$this->assertSame( '1234567', WP_MCP_AI_Place_Provider_Tripadvisor::parse_location_id( '1234567' ) );
		$this->assertSame(
			'1234567',
			WP_MCP_AI_Place_Provider_Tripadvisor::parse_location_id(
				'https://www.tripadvisor.com/Restaurant_Review-g147312-d1234567-Reviews-Test.html'
			)
		);
		$this->assertSame( '', WP_MCP_AI_Place_Provider_Tripadvisor::parse_location_id( 'not a url' ) );
		$this->assertSame( '', WP_MCP_AI_Place_Provider_Tripadvisor::parse_location_id( '' ) );
	}

	/**
	 * The link is plain in link_only mode and carries `m` when a partner id is set.
	 */
	public function test_tripadvisor_links_append_partner_id_and_stay_link_only() {
		$place_id = $this->create_place();
		$this->assertSame( array(), WP_MCP_AI_Place_Provider_Tripadvisor::links( $place_id ) );

		update_post_meta( $place_id, '_place_tripadvisor', 'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html' );
		$links = WP_MCP_AI_Place_Provider_Tripadvisor::links( $place_id );
		$this->assertCount( 1, $links );
		$this->assertSame( 'reviews', $links[0]['kind'] );
		$this->assertSame( 'nofollow noopener', $links[0]['rel'] );
		$this->assertSame( '', $links[0]['attribution'] );
		$this->assertArrayNotHasKey( 'm', $this->query_of( $links[0]['url'] ) );

		$this->set_place_settings( array( 'tripadvisor_partner_id' => 'partner-9' ) );
		$links = WP_MCP_AI_Place_Provider_Tripadvisor::links( $place_id );
		$this->assertSame( 'partner-9', $this->query_of( $links[0]['url'] )['m'] );
		$this->assertSame( 'sponsored nofollow noopener', $links[0]['rel'] );
	}

	/**
	 * Runtime mode asks the caller for the attribution payload.
	 */
	public function test_tripadvisor_runtime_mode_marks_attribution() {
		$place_id = $this->create_place();
		update_post_meta( $place_id, '_place_tripadvisor', 'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html' );
		$this->set_place_settings( array( 'tripadvisor_display_mode' => 'runtime' ) );
		$links = WP_MCP_AI_Place_Provider_Tripadvisor::links( $place_id );
		$this->assertSame( 'tripadvisor', $links[0]['attribution'] );
	}

	/**
	 * A dry run reports what it would store and writes nothing.
	 */
	public function test_tripadvisor_sync_dry_run_writes_nothing() {
		$place_id = $this->create_place();
		$result   = WP_MCP_AI_Place_Provider_Tripadvisor::sync(
			$place_id,
			'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html',
			true
		);
		$this->assertNotWPError( $result );
		$this->assertTrue( $result['dry_run'] );
		$this->assertSame( '1234567', $result['location_id'] );
		$this->assertSame( array(), $result['stored'] );
		$this->assertSame( '', get_post_meta( $place_id, '_place_tripadvisor_location_id', true ) );
		$this->assertSame( '', get_post_meta( $place_id, '_place_tripadvisor', true ) );
		$this->assertSame( '', get_post_meta( $place_id, '_place_provider_sync', true ) );
	}

	/**
	 * A real sync stores the id, the canonical URL and the sync record — nothing
	 * else. Licensed content must never be persisted.
	 */
	public function test_tripadvisor_sync_persists_identifiers_only() {
		$place_id = $this->create_place();
		$result   = WP_MCP_AI_Place_Provider_Tripadvisor::sync(
			$place_id,
			'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html'
		);
		$this->assertNotWPError( $result );
		$this->assertContains( '_place_tripadvisor_location_id', $result['stored'] );
		$this->assertContains( '_place_tripadvisor', $result['stored'] );
		$this->assertSame( '1234567', get_post_meta( $place_id, '_place_tripadvisor_location_id', true ) );
		$this->assertSame(
			'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html',
			get_post_meta( $place_id, '_place_tripadvisor', true )
		);
		$sync = get_post_meta( $place_id, '_place_provider_sync', true );
		$this->assertSame( 'ok', $sync['tripadvisor']['status'] );
		$this->assertArrayNotHasKey( '_place_details', $result['stored'] );
	}

	/**
	 * A sync with nothing usable is a typed error, not a silent no-op.
	 */
	public function test_tripadvisor_sync_rejects_an_empty_value() {
		$place_id = $this->create_place();
		$result   = WP_MCP_AI_Place_Provider_Tripadvisor::sync( $place_id, '' );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_provider_value', $result->get_error_code() );
	}

	/**
	 * The Content API URL carries the key, language and RFC3986-encoded query.
	 */
	public function test_tripadvisor_search_builds_the_content_api_request() {
		$this->set_place_settings( array( 'tripadvisor_api_key' => 'test-key' ) );
		$this->queue_http( array( 'data' => array( array( 'location_id' => '1234567' ) ) ) );

		$result = WP_MCP_AI_Place_Provider_Tripadvisor::search( 'Blue Lagoon' );
		$this->assertNotWPError( $result );

		$this->assertCount( 1, $this->http_calls );
		$call = $this->http_calls[0];
		$this->assertStringContainsString( 'api.content.tripadvisor.com/api/v1/location/search', $call['url'] );
		$query = $this->query_of( $call['url'] );
		$this->assertSame( 'test-key', $query['key'] );
		$this->assertSame( 'en', $query['language'] );
		$this->assertSame( 'Blue Lagoon', $query['searchQuery'] );
		$this->assertSame( 10, $call['args']['timeout'] );
	}

	/**
	 * A missing key is a typed error before any request.
	 */
	public function test_tripadvisor_requires_a_key() {
		$this->assertFalse( WP_MCP_AI_Place_Provider_Tripadvisor::is_configured() );
		$result = WP_MCP_AI_Place_Provider_Tripadvisor::search( 'anything' );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_provider_unconfigured', $result->get_error_code() );
		$this->assertCount( 0, $this->http_calls );
	}

	/**
	 * A successful response is cached for 24 hours and served from the cache.
	 */
	public function test_tripadvisor_caches_success_for_24_hours() {
		$this->set_place_settings( array( 'tripadvisor_api_key' => 'test-key' ) );
		$key = 'nvoos_ta_details_' . md5( '1234567en' );
		delete_transient( $key );

		$this->queue_http( array( 'name' => 'Test Place' ) );
		$first = WP_MCP_AI_Place_Provider_Tripadvisor::details( '1234567' );
		$this->assertNotWPError( $first );
		$this->assertCount( 1, $this->http_calls );
		$this->assertSame( $first, get_transient( $key ) );

		// A second call must not reach the partner: no mock is queued.
		$second = WP_MCP_AI_Place_Provider_Tripadvisor::details( '1234567' );
		$this->assertNotWPError( $second );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, $this->http_calls );
	}

	/**
	 * An error is never cached: a transient partner outage must not poison the
	 * cache for a day.
	 */
	public function test_tripadvisor_does_not_cache_errors() {
		$this->set_place_settings( array( 'tripadvisor_api_key' => 'test-key' ) );
		$key = 'nvoos_ta_details_' . md5( '1234567en' );
		delete_transient( $key );

		$this->queue_http( array( 'message' => 'Boom' ), 500 );
		$error = WP_MCP_AI_Place_Provider_Tripadvisor::details( '1234567' );
		$this->assertWPError( $error );
		$this->assertSame( 'wp_mcp_ai_place_provider_http', $error->get_error_code() );
		$this->assertFalse( get_transient( $key ) );

		// The next call recovers.
		$this->queue_http( array( 'name' => 'Recovered' ) );
		$ok = WP_MCP_AI_Place_Provider_Tripadvisor::details( '1234567' );
		$this->assertNotWPError( $ok );
		$this->assertSame( 'Recovered', $ok['name'] );
	}

	/**
	 * A transport failure surfaces as WP_Error.
	 */
	public function test_tripadvisor_surfaces_transport_errors() {
		$this->set_place_settings( array( 'tripadvisor_api_key' => 'test-key' ) );
		$this->queue_http_error( 'http_request_failed', 'DNS failure' );
		$result = WP_MCP_AI_Place_Provider_Tripadvisor::details( '1234567' );
		$this->assertWPError( $result );
		$this->assertSame( 'http_request_failed', $result->get_error_code() );
	}

	/**
	 * The preview carries the display rules the caller must enforce.
	 */
	public function test_tripadvisor_preview_states_the_display_rules() {
		$this->set_place_settings( array( 'tripadvisor_api_key' => 'test-key' ) );
		$this->queue_http(
			array(
				'name'    => 'Test Place',
				'web_url' => 'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html',
				'logo'    => 'https://static.tacdn.com/logo.svg',
			)
		);
		$this->queue_http( array( 'data' => array() ) );

		$preview = WP_MCP_AI_Place_Provider_Tripadvisor::preview( '1234567' );
		$this->assertNotWPError( $preview );
		$this->assertFalse( $preview['display_rules']['indexable'] );
		$this->assertSame( 24, $preview['display_rules']['cache_hours'] );
		$this->assertSame( 'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html', $preview['attribution']['web_url'] );
	}

	// -----------------------------------------------------------------------
	// Booking.com
	// -----------------------------------------------------------------------

	/**
	 * The parse helper reads a property URL or a numeric hotel id.
	 */
	public function test_booking_parse() {
		$parsed = WP_MCP_AI_Place_Provider_Booking::parse( 'https://www.booking.com/hotel/jm/ricks-cafe.en-gb.html' );
		$this->assertSame( 'https://www.booking.com/hotel/jm/ricks-cafe.en-gb.html', $parsed['url'] );
		$this->assertSame( 'ricks-cafe.en-gb', $parsed['hotel_id'] );

		$numeric = WP_MCP_AI_Place_Provider_Booking::parse( '1234567' );
		$this->assertSame( '', $numeric['url'] );
		$this->assertSame( '1234567', $numeric['hotel_id'] );

		$this->assertSame(
			array(
				'url'      => '',
				'hotel_id' => '',
			),
			WP_MCP_AI_Place_Provider_Booking::parse( '' )
		);
	}

	/**
	 * The deep link carries every affiliate parameter the settings supply.
	 */
	public function test_booking_deep_link_parameters() {
		$this->set_place_settings(
			array(
				'booking_affiliate_id' => '7938332',
				'booking_label'        => 'site',
				'booking_currency'     => 'jmd',
				'booking_language'     => 'en-gb',
			)
		);

		$url   = WP_MCP_AI_Place_Provider_Booking::deep_link(
			'https://www.booking.com/hotel/jm/ricks-cafe.en-gb.html',
			'place-1'
		);
		$query = $this->query_of( $url );
		$this->assertSame( '7938332', $query['aid'] );
		$this->assertSame( 'site-place-1', $query['label'] );
		$this->assertSame( 'JMD', $query['selected_currency'] );
		$this->assertSame( 'en-gb', $query['lang'] );
		$this->assertStringStartsWith( 'https://www.booking.com/hotel/jm/ricks-cafe.en-gb.html', $url );
	}

	/**
	 * A bare id has no country/slug, so it becomes a search URL.
	 */
	public function test_booking_deep_link_from_a_bare_id() {
		$this->set_place_settings( array( 'booking_affiliate_id' => '7938332' ) );
		$url = WP_MCP_AI_Place_Provider_Booking::deep_link( '1234567' );
		$this->assertStringContainsString( 'searchresults.html', $url );
		$this->assertSame( '1234567', $this->query_of( $url )['ss'] );
		$this->assertSame( '7938332', $this->query_of( $url )['aid'] );
		$this->assertSame( '', WP_MCP_AI_Place_Provider_Booking::deep_link( '' ) );
	}

	/**
	 * The links() method prefers the property URL, then the hotel id, then a details URL.
	 */
	public function test_booking_links_fall_back_to_the_hotel_id_and_details() {
		$place_id = $this->create_place();
		$this->assertSame( array(), WP_MCP_AI_Place_Provider_Booking::links( $place_id ) );

		update_post_meta( $place_id, '_place_booking_hotel_id', '1234567' );
		$links = WP_MCP_AI_Place_Provider_Booking::links( $place_id );
		$this->assertCount( 1, $links );
		$this->assertSame( 'booking', $links[0]['kind'] );
		$this->assertStringContainsString( 'searchresults.html', $links[0]['url'] );

		update_post_meta( $place_id, '_place_booking_hotel_id', '' );
		update_post_meta( $place_id, '_place_details', array( 'bookingUrl' => 'https://www.booking.com/hotel/jm/ricks.html' ) );
		$links = WP_MCP_AI_Place_Provider_Booking::links( $place_id );
		$this->assertCount( 1, $links );
		$this->assertStringContainsString( '/hotel/jm/ricks.html', $links[0]['url'] );
	}

	/**
	 * A configured affiliate link is marked sponsored and disclosed.
	 */
	public function test_booking_link_is_disclosed_only_when_monetised() {
		$place_id = $this->create_place();
		update_post_meta( $place_id, '_place_booking', 'https://www.booking.com/hotel/jm/ricks.html' );

		$links = WP_MCP_AI_Place_Provider_Booking::links( $place_id );
		$this->assertSame( 'nofollow noopener', $links[0]['rel'] );
		$this->assertSame( '', $links[0]['disclosure'] );

		$this->set_place_settings( array( 'booking_affiliate_id' => '7938332' ) );
		$links = WP_MCP_AI_Place_Provider_Booking::links( $place_id );
		$this->assertSame( 'sponsored nofollow noopener', $links[0]['rel'] );
		$this->assertStringContainsString( 'commission', $links[0]['disclosure'] );
	}

	/**
	 * A dry run writes nothing.
	 */
	public function test_booking_sync_dry_run_writes_nothing() {
		$place_id = $this->create_place();
		$result   = WP_MCP_AI_Place_Provider_Booking::sync(
			$place_id,
			'https://www.booking.com/hotel/jm/ricks-cafe.html',
			true
		);
		$this->assertNotWPError( $result );
		$this->assertSame( 'ricks-cafe', $result['hotel_id'] );
		$this->assertSame( array(), $result['stored'] );
		$this->assertSame( '', get_post_meta( $place_id, '_place_booking', true ) );
	}

	/**
	 * A real sync stores the URL and the hotel id.
	 */
	public function test_booking_sync_stores_the_property() {
		$place_id = $this->create_place();
		$result   = WP_MCP_AI_Place_Provider_Booking::sync(
			$place_id,
			'https://www.booking.com/hotel/jm/ricks-cafe.html'
		);
		$this->assertNotWPError( $result );
		$this->assertSame( 'https://www.booking.com/hotel/jm/ricks-cafe.html', get_post_meta( $place_id, '_place_booking', true ) );
		$this->assertSame( 'ricks-cafe', get_post_meta( $place_id, '_place_booking_hotel_id', true ) );
	}

	/**
	 * The Demand API fails closed: no credential, no fabricated availability.
	 */
	public function test_booking_availability_fails_closed() {
		$result = WP_MCP_AI_Place_Provider_Booking::availability( '1234567' );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_provider_unconfigured', $result->get_error_code() );

		$this->set_place_settings( array( 'booking_demand_api_key' => 'partner-key' ) );
		$result = WP_MCP_AI_Place_Provider_Booking::availability( '1234567' );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_provider_demand', $result->get_error_code() );

		$handler = static function () {
			return array(
				'available' => true,
				'rooms'     => 2,
			);
		};
		add_filter( 'wp_mcp_ai_place_booking_availability', $handler );
		$this->assertSame(
			array(
				'available' => true,
				'rooms'     => 2,
			),
			WP_MCP_AI_Place_Provider_Booking::availability( '1234567' )
		);
		remove_filter( 'wp_mcp_ai_place_booking_availability', $handler );
	}

	// -----------------------------------------------------------------------
	// Uber Eats
	// -----------------------------------------------------------------------

	/**
	 * The parse helper reads a store URL, a bare UUID or a numeric id.
	 */
	public function test_ubereats_parse() {
		$parsed = WP_MCP_AI_Place_Provider_Ubereats::parse( 'https://www.ubereats.com/store/ricks/abc123def4567890' );
		$this->assertSame( 'abc123def4567890', $parsed['store_id'] );
		$this->assertSame( 'https://www.ubereats.com/store/ricks/abc123def4567890', $parsed['url'] );

		$this->assertSame( 'abc123def4567890', WP_MCP_AI_Place_Provider_Ubereats::parse( 'abc123def4567890' )['store_id'] );
		$this->assertSame( '', WP_MCP_AI_Place_Provider_Ubereats::parse( '' )['store_id'] );
	}

	/**
	 * A bare UUID builds a web store URL; the app scheme is explicit.
	 */
	public function test_ubereats_deep_link_web_and_app() {
		$this->assertSame(
			'https://www.ubereats.com/store/abc123def4567890',
			WP_MCP_AI_Place_Provider_Ubereats::deep_link( 'abc123def4567890' )
		);
		$this->assertSame(
			'ubereats://store/browse?client_id=eats&storeUUID=abc123def4567890',
			WP_MCP_AI_Place_Provider_Ubereats::deep_link( 'abc123def4567890', true )
		);
	}

	/**
	 * The tracking parameter is appended only when BOTH id and param are set.
	 */
	public function test_ubereats_tracking_requires_a_parameter_name() {
		$url = 'https://www.ubereats.com/store/ricks/abc123def4567890';

		$this->set_place_settings( array( 'ubereats_affiliate_id' => 'aff-1' ) );
		$this->assertSame( $url, WP_MCP_AI_Place_Provider_Ubereats::deep_link( $url ) );

		$this->set_place_settings(
			array(
				'ubereats_affiliate_id'    => 'aff-1',
				'ubereats_affiliate_param' => 'utm_source',
			)
		);
		$this->assertSame( 'aff-1', $this->query_of( WP_MCP_AI_Place_Provider_Ubereats::deep_link( $url ) )['utm_source'] );

		$this->set_place_settings(
			array(
				'ubereats_affiliate_id'    => 'aff-1',
				'ubereats_affiliate_param' => 'not a param',
			)
		);
		$this->assertSame( $url, WP_MCP_AI_Place_Provider_Ubereats::deep_link( $url ) );
	}

	/**
	 * The links() method prefers the store URL and falls back to the store id.
	 */
	public function test_ubereats_links_prefer_url_then_id() {
		$place_id = $this->create_place();
		$this->assertSame( array(), WP_MCP_AI_Place_Provider_Ubereats::links( $place_id ) );

		update_post_meta( $place_id, '_place_ubereats_store_id', 'abc123def4567890' );
		$links = WP_MCP_AI_Place_Provider_Ubereats::links( $place_id );
		$this->assertCount( 1, $links );
		$this->assertSame( 'ordering', $links[0]['kind'] );
		$this->assertStringContainsString( '/store/abc123def4567890', $links[0]['url'] );
	}

	/**
	 * A dry run writes nothing; a real sync stores URL + id.
	 */
	public function test_ubereats_sync() {
		$place_id = $this->create_place();
		$dry      = WP_MCP_AI_Place_Provider_Ubereats::sync(
			$place_id,
			'https://www.ubereats.com/store/ricks/abc123def4567890',
			true
		);
		$this->assertNotWPError( $dry );
		$this->assertSame( array(), $dry['stored'] );
		$this->assertSame( '', get_post_meta( $place_id, '_place_ubereats', true ) );

		$result = WP_MCP_AI_Place_Provider_Ubereats::sync(
			$place_id,
			'https://www.ubereats.com/store/ricks/abc123def4567890'
		);
		$this->assertNotWPError( $result );
		$this->assertSame(
			'https://www.ubereats.com/store/ricks/abc123def4567890',
			get_post_meta( $place_id, '_place_ubereats', true )
		);
		$this->assertSame( 'abc123def4567890', get_post_meta( $place_id, '_place_ubereats_store_id', true ) );
	}

	// -----------------------------------------------------------------------
	// place_providers tool
	// -----------------------------------------------------------------------

	/**
	 * The tool declares its slug, capability and toolkit.
	 */
	public function test_tool_contract() {
		$this->assertTrue( class_exists( 'WP_MCP_AI_Tool_Place_Providers' ) );
		$tool = new WP_MCP_AI_Tool_Place_Providers();
		$this->assertSame( 'place_providers', $tool->get_slug() );
		$this->assertSame( 'edit_posts', $tool->get_required_capability() );
		$this->assertSame( 'places', $tool->get_definition()['toolkit'] );
		$this->assertContains( 'external-api', $tool->get_capability_flags() );
	}

	/**
	 * Availability follows the Places toolkit setting.
	 */
	public function test_tool_availability_follows_the_setting() {
		$settings                             = $this->original_settings;
		$settings['enable_places_management'] = false;
		update_option( 'wp_mcp_ai_settings', $settings );
		$this->assertFalse( WP_MCP_AI_Tool_Place_Providers::is_available() );

		$settings['enable_places_management'] = true;
		update_option( 'wp_mcp_ai_settings', $settings );
		$this->assertTrue( WP_MCP_AI_Tool_Place_Providers::is_available() );
	}

	/**
	 * The links helper returns the canonical success envelope.
	 */
	public function test_tool_links_returns_the_envelope() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$place_id = $this->create_place();
		update_post_meta( $place_id, '_place_tripadvisor', 'https://www.tripadvisor.com/Restaurant_Review-g1-d1234567-Reviews-Test.html' );

		$tool   = new WP_MCP_AI_Tool_Place_Providers();
		$result = $tool->execute( array( 'place_id' => $place_id ) );
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( $place_id, $result['place_id'] );
		$this->assertCount( 1, $result['links'] );
		$this->assertArrayHasKey( 'tripadvisor', $result['providers'] );
	}

	/**
	 * A non-place post id is rejected.
	 */
	public function test_tool_rejects_a_non_place_post() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = self::factory()->post->create( array( 'post_type' => 'post' ) );

		$tool   = new WP_MCP_AI_Tool_Place_Providers();
		$result = $tool->execute( array( 'place_id' => $post_id ) );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_not_found', $result->get_error_code() );
	}

	/**
	 * A user who cannot edit the place is refused before any work happens.
	 */
	public function test_tool_requires_edit_post() {
		$author = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$place  = $this->create_place( array( 'post_author' => self::factory()->user->create( array( 'role' => 'administrator' ) ) ) );
		wp_set_current_user( $author );

		$tool   = new WP_MCP_AI_Tool_Place_Providers();
		$result = $tool->execute( array( 'place_id' => $place ) );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_forbidden', $result->get_error_code() );
	}

	/**
	 * The sync helper validates the provider and the value.
	 */
	public function test_tool_sync_validates_its_inputs() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$place_id = $this->create_place();
		$tool     = new WP_MCP_AI_Tool_Place_Providers();

		$unknown = $tool->execute(
			array(
				'place_id' => $place_id,
				'action'   => 'sync',
				'provider' => 'expedia',
				'value'    => 'https://example.test',
			)
		);
		$this->assertWPError( $unknown );
		$this->assertSame( 'wp_mcp_ai_place_provider', $unknown->get_error_code() );

		$missing = $tool->execute(
			array(
				'place_id' => $place_id,
				'action'   => 'sync',
				'provider' => 'booking',
			)
		);
		$this->assertWPError( $missing );
		$this->assertSame( 'wp_mcp_ai_place_provider_value', $missing->get_error_code() );
	}

	/**
	 * A dry-run sync through the tool writes nothing.
	 */
	public function test_tool_sync_dry_run_writes_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$place_id = $this->create_place();
		$tool     = new WP_MCP_AI_Tool_Place_Providers();

		$result = $tool->execute(
			array(
				'place_id' => $place_id,
				'action'   => 'sync',
				'provider' => 'booking',
				'value'    => 'https://www.booking.com/hotel/jm/ricks-cafe.html',
				'dry_run'  => true,
			)
		);
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertTrue( $result['dry_run'] );
		$this->assertSame( '', get_post_meta( $place_id, '_place_booking', true ) );
	}

	/**
	 * Lookup is admin-only even for a user who can edit the place.
	 */
	public function test_tool_lookup_is_admin_only() {
		$editor   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$place_id = $this->create_place( array( 'post_author' => $editor ) );
		wp_set_current_user( $editor );

		$tool   = new WP_MCP_AI_Tool_Place_Providers();
		$result = $tool->execute(
			array(
				'place_id'    => $place_id,
				'action'      => 'lookup',
				'provider'    => 'tripadvisor',
				'location_id' => '1234567',
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_forbidden', $result->get_error_code() );
	}

	/**
	 * Lookup only applies to Tripadvisor.
	 */
	public function test_tool_lookup_is_tripadvisor_only() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$place_id = $this->create_place();
		$tool     = new WP_MCP_AI_Tool_Place_Providers();

		$result = $tool->execute(
			array(
				'place_id' => $place_id,
				'action'   => 'lookup',
				'provider' => 'booking',
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_provider', $result->get_error_code() );
	}

	/**
	 * Lookup without a key is a typed error, not a request.
	 */
	public function test_tool_lookup_requires_a_key() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$place_id = $this->create_place();
		$tool     = new WP_MCP_AI_Tool_Place_Providers();

		$result = $tool->execute(
			array(
				'place_id'    => $place_id,
				'action'      => 'lookup',
				'provider'    => 'tripadvisor',
				'location_id' => '1234567',
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_provider_unconfigured', $result->get_error_code() );
	}

	/**
	 * An unknown action is a typed error.
	 */
	public function test_tool_rejects_an_unknown_action() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$place_id = $this->create_place();
		$tool     = new WP_MCP_AI_Tool_Place_Providers();

		$result = $tool->execute(
			array(
				'place_id' => $place_id,
				'action'   => 'delete-everything',
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_place_provider_action', $result->get_error_code() );
	}

	// -----------------------------------------------------------------------
	// The headless contract
	// -----------------------------------------------------------------------

	/**
	 * The location taxonomy is registered and exposed to REST.
	 */
	public function test_location_taxonomy_is_registered_for_rest() {
		$this->assertTrue( taxonomy_exists( 'mcp_ai_place_location' ) );
		$taxonomy = get_taxonomy( 'mcp_ai_place_location' );
		$this->assertTrue( $taxonomy->hierarchical );
		$this->assertTrue( $taxonomy->show_in_rest );
	}

	/**
	 * Every fact a forge build reads is registered with show_in_rest and a
	 * schema. Without this a headless directory renders names and paragraphs.
	 */
	public function test_place_meta_is_exposed_to_rest_with_schemas() {
		$registered = get_registered_meta_keys( 'post', 'mcp_ai_place' );

		$expected = array(
			'_place_address'                 => 'string',
			'_place_latitude'                => 'number',
			'_place_longitude'               => 'number',
			'_place_rating'                  => 'number',
			'_place_price_level'             => 'integer',
			'_place_view_count'              => 'integer',
			'_place_reviews_count'           => 'integer',
			'_place_featured'                => 'boolean',
			'_place_address_components'      => 'object',
			'_place_business_hours'          => 'object',
			'_place_details'                 => 'object',
			'_place_amenities'               => 'array',
			'_place_gallery'                 => 'array',
			'_place_tripadvisor'             => 'string',
			'_place_booking'                 => 'string',
			'_place_ubereats'                => 'string',
			'_place_tripadvisor_location_id' => 'string',
			'_place_booking_hotel_id'        => 'string',
			'_place_ubereats_store_id'       => 'string',
		);

		foreach ( $expected as $key => $type ) {
			$this->assertArrayHasKey( $key, $registered, $key . ' is not registered' );
			$this->assertNotFalse( $registered[ $key ]['show_in_rest'], $key . ' is not exposed to REST' );
			$this->assertSame(
				$type,
				$registered[ $key ]['show_in_rest']['schema']['type'],
				$key . ' has the wrong REST schema type'
			);
		}
	}

	/**
	 * An array meta field declares its item type, so a REST client can rely on it.
	 */
	public function test_array_meta_declares_item_types() {
		$registered = get_registered_meta_keys( 'post', 'mcp_ai_place' );
		$this->assertSame( 'string', $registered['_place_gallery']['show_in_rest']['schema']['items']['type'] );
	}
}
