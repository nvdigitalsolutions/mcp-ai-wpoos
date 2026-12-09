<?php
/**
 * Public booking REST contract tests (`nvoos-booking/v1`).
 *
 * @package WP_MCP_AI_Pro
 * @since 1.0.0
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Covers availability, request intake, validation and token cancellation.
 */
class Test_Booking_REST extends WP_UnitTestCase {

	/**
	 * Load the controller and neutralise mail/rate limits.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WP_MCP_AI_Reservation_Service' ) ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/tools/calendar-booking/class-wp-mcp-ai-reservation-service.php';
		}
		if ( ! class_exists( 'WP_MCP_AI_Booking_REST_Controller' ) ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/rest/class-wp-mcp-ai-booking-rest-controller.php';
		}
		add_filter( 'pre_wp_mail', '__return_true' );
		// The ledger uses explicit transactions (which commit the test
		// transaction), so reset its tables for every test.
		WP_MCP_AI_Reservation_DB::maybe_create_tables();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::HOLDS_TABLE ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::LOCKS_TABLE ) ) );
		// The toolkit module registers the routes on `rest_api_init`; make the
		// suite independent of module load order.
		if ( ! isset( rest_get_server()->get_routes()['/nvoos-booking/v1/reservations'] ) ) {
			WP_MCP_AI_Booking_REST_Controller::register_routes();
		}
		add_filter(
			'wp_mcp_ai_reservation_rate_limit',
			static function () {
				return array(
					'limit'  => 1000,
					'window' => 60,
				);
			}
		);
	}

	/**
	 * Remove filters.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', '__return_true' );
		remove_all_filters( 'wp_mcp_ai_reservation_rate_limit' );
		parent::tear_down();
	}

	/**
	 * A future date inside the window.
	 *
	 * @return string
	 */
	private function future_date(): string {
		return wp_date( 'Y-m-d', strtotime( '+2 days' ) );
	}

	/**
	 * Build a create request.
	 *
	 * @param array $overrides Overrides.
	 * @return WP_REST_Request
	 */
	private function create_request( array $overrides = array() ): WP_REST_Request {
		$params = array_merge(
			array(
				'date'       => $this->future_date(),
				'slot'       => '19:30',
				'party_size' => 2,
				'name'       => 'Ada Lovelace',
				'email'      => 'rest-' . wp_generate_password( 8, false ) . '@example.test',
				'phone'      => '+1 555 0100',
				'notes'      => 'Quiet table',
				'consent'    => true,
				'website'    => '',
			),
			$overrides
		);

		$request = new WP_REST_Request( 'POST', '/nvoos-booking/v1/reservations' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $request;
	}

	/**
	 * The routes are registered.
	 */
	public function test_routes_are_registered(): void {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/nvoos-booking/v1/availability', $routes );
		$this->assertArrayHasKey( '/nvoos-booking/v1/reservations', $routes );
		$this->assertArrayHasKey( '/nvoos-booking/v1/reservations/(?P<id>\d+)/cancel', $routes );
	}

	/**
	 * Create a hold through the REST route (same date/slot as create_request).
	 *
	 * @return array
	 */
	private function hold_via_rest(): array {
		$request = new WP_REST_Request( 'POST', '/nvoos-booking/v1/holds' );
		$request->set_param( 'date', $this->future_date() );
		$request->set_param( 'slot', '19:30' );
		$request->set_param( 'party_size', 2 );
		$request->set_param( 'venue', '' );

		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data();
	}

	/**
	 * GET availability returns seatable times and the timezone.
	 */
	public function test_availability_returns_slots(): void {
		$request = new WP_REST_Request( 'GET', '/nvoos-booking/v1/availability' );
		$request->set_param( 'date', $this->future_date() );
		$request->set_param( 'party_size', 2 );

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( $this->future_date(), $data['date'] );
		$this->assertNotEmpty( $data['timezone'] );
		$this->assertContains( '19:30', $data['slots'] );
	}

	/**
	 * A past date is a client error, not a 200.
	 */
	public function test_availability_rejects_a_past_date(): void {
		$request = new WP_REST_Request( 'GET', '/nvoos-booking/v1/availability' );
		$request->set_param( 'date', '2000-01-01' );

		$response = rest_do_request( $request );
		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * A valid request is created as pending and returns a cancel token.
	 */
	public function test_create_reservation_returns_201(): void {
		$response = rest_do_request( $this->create_request() );
		$this->assertSame( 201, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'pending', $data['status'] );
		$this->assertFalse( $data['duplicate'] );
		$this->assertNotEmpty( $data['cancelToken'] );
		$this->assertSame( $this->future_date(), $data['date'] );
		$this->assertSame( 2, $data['partySize'] );
	}

	/**
	 * Consent is mandatory.
	 */
	public function test_create_requires_consent(): void {
		$response = rest_do_request( $this->create_request( array( 'consent' => false ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'consent_required', $response->get_data()['code'] );
	}

	/**
	 * A filled honeypot is rejected.
	 */
	public function test_create_rejects_a_filled_honeypot(): void {
		$response = rest_do_request( $this->create_request( array( 'website' => 'https://spam.test' ) ) );
		$this->assertSame( 400, $response->get_status() );
	}

	/**
	 * An unseatable time is rejected.
	 */
	public function test_create_rejects_an_unseatable_time(): void {
		$response = rest_do_request( $this->create_request( array( 'slot' => '09:00' ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_slot', $response->get_data()['code'] );
	}

	/**
	 * A hold reserves covers and returns a token.
	 */
	public function test_hold_route_returns_201(): void {
		$data = $this->hold_via_rest();
		$this->assertNotEmpty( $data['holdKey'] );
		$this->assertNotEmpty( $data['holdToken'] );
		$this->assertSame( 2, WP_MCP_AI_Reservation_DB::covers( WP_MCP_AI_Reservation_Service::venue_bucket( '' ), $this->future_date(), '19:30' ) );
	}

	/**
	 * Creating with a hold consumes it without double-counting the covers.
	 */
	public function test_create_consumes_the_hold(): void {
		$hold     = $this->hold_via_rest();
		$response = rest_do_request(
			$this->create_request(
				array(
					'hold_key'   => $hold['holdKey'],
					'hold_token' => $hold['holdToken'],
				)
			)
		);
		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 2, WP_MCP_AI_Reservation_DB::covers( WP_MCP_AI_Reservation_Service::venue_bucket( '' ), $this->future_date(), '19:30' ) );
	}

	/**
	 * A bad hold token is rejected before any record is created.
	 */
	public function test_create_rejects_an_invalid_hold(): void {
		$response = rest_do_request(
			$this->create_request(
				array(
					'hold_key'   => 'abc',
					'hold_token' => 'def',
				)
			)
		);
		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * The signed token cancels; a bad token does not.
	 */
	public function test_cancel_requires_a_valid_token(): void {
		$created = rest_do_request( $this->create_request() );
		$data    = $created->get_data();
		$id      = (int) $data['id'];

		$bad = new WP_REST_Request( 'POST', '/nvoos-booking/v1/reservations/' . $id . '/cancel' );
		$bad->set_param( 'id', $id );
		$bad->set_param( 'token', 'not-a-token' );
		$this->assertSame( 403, rest_do_request( $bad )->get_status() );

		$good = new WP_REST_Request( 'POST', '/nvoos-booking/v1/reservations/' . $id . '/cancel' );
		$good->set_param( 'id', $id );
		$good->set_param( 'token', $data['cancelToken'] );
		$response = rest_do_request( $good );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'cancelled', $response->get_data()['status'] );
		$this->assertSame( 'cancelled', get_post_meta( $id, '_status', true ) );
	}
}
