<?php
/**
 * Reservation service tests — the F&B reservation-request MVP.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.0.0
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Covers slot generation, validation, capacity, idempotency and cancellation.
 */
class Test_Reservation_Service extends WP_UnitTestCase {

	/**
	 * Load the service under test.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WP_MCP_AI_Reservation_Service' ) ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/tools/calendar-booking/class-wp-mcp-ai-reservation-service.php';
		}
		// Our ledger opens explicit transactions, which commit the test
		// transaction; start every test from empty ledger tables.
		WP_MCP_AI_Reservation_DB::maybe_create_tables();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::HOLDS_TABLE ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::LOCKS_TABLE ) ) );
		// Mail must never reach a transport in tests.
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	/**
	 * Remove filters.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', '__return_true' );
		remove_all_filters( 'wp_mcp_ai_reservation_capacity' );
		remove_all_filters( 'wp_mcp_ai_reservation_lead_minutes' );
		remove_all_filters( 'wp_mcp_ai_reservation_cancel_ttl_days' );
		parent::tear_down();
	}

	/**
	 * A future date inside the booking window.
	 *
	 * @return string
	 */
	private function future_date(): string {
		return wp_date( 'Y-m-d', strtotime( '+3 days' ) );
	}

	/**
	 * Valid input for a reservation.
	 *
	 * @param array $overrides Overrides.
	 * @return array
	 */
	private function input( array $overrides = array() ): array {
		return array_merge(
			array(
				'date'       => $this->future_date(),
				'slot'       => '19:00',
				'party_size' => 2,
				'name'       => 'Ada Lovelace',
				'email'      => 'ada-' . wp_generate_password( 8, false ) . '@example.test',
				'phone'      => '+1 555 0100',
				'notes'      => 'Window seat if possible',
				'occasion'   => 'Anniversary',
				'venue'      => 'dining-room',
				'consent'    => true,
			),
			$overrides
		);
	}

	/**
	 * Slots follow the serving windows and exclude the closing time.
	 */
	public function test_slots_follow_the_service_windows(): void {
		$slots = WP_MCP_AI_Reservation_Service::slots_for_date( $this->future_date() );

		$this->assertContains( '12:00', $slots );
		$this->assertContains( '14:00', $slots );
		$this->assertNotContains( '14:30', $slots, 'The window end is not a seating time.' );
		$this->assertContains( '18:00', $slots );
		$this->assertContains( '21:00', $slots );
		$this->assertNotContains( '21:30', $slots );
	}

	/**
	 * Same-day slots respect the lead time.
	 */
	public function test_same_day_slots_respect_the_lead_time(): void {
		add_filter( 'wp_mcp_ai_reservation_lead_minutes', static fn() => 100000 );
		$slots = WP_MCP_AI_Reservation_Service::slots_for_date( wp_date( 'Y-m-d' ) );

		$this->assertSame( array(), $slots );
	}

	/**
	 * Dates outside the window and malformed dates are rejected.
	 */
	public function test_dates_are_validated(): void {
		$past = WP_MCP_AI_Reservation_Service::availability( '2000-01-01' );
		$this->assertWPError( $past );
		$this->assertSame( 'date_out_of_range', $past->get_error_code() );

		$bad = WP_MCP_AI_Reservation_Service::availability( 'not-a-date' );
		$this->assertWPError( $bad );
		$this->assertSame( 'invalid_date', $bad->get_error_code() );
	}

	/**
	 * Required fields and consent are enforced.
	 */
	public function test_create_validates_guest_fields(): void {
		$missing_name = WP_MCP_AI_Reservation_Service::create( $this->input( array( 'name' => '' ) ) );
		$this->assertWPError( $missing_name );
		$this->assertSame( 'invalid_name', $missing_name->get_error_code() );

		$bad_email = WP_MCP_AI_Reservation_Service::create( $this->input( array( 'email' => 'nope' ) ) );
		$this->assertWPError( $bad_email );
		$this->assertSame( 'invalid_email', $bad_email->get_error_code() );

		$no_consent = WP_MCP_AI_Reservation_Service::create( $this->input( array( 'consent' => false ) ) );
		$this->assertWPError( $no_consent );
		$this->assertSame( 'consent_required', $no_consent->get_error_code() );

		$bad_slot = WP_MCP_AI_Reservation_Service::create( $this->input( array( 'slot' => '09:00' ) ) );
		$this->assertWPError( $bad_slot );
		$this->assertSame( 'invalid_slot', $bad_slot->get_error_code() );

		$big_party = WP_MCP_AI_Reservation_Service::create( $this->input( array( 'party_size' => 99 ) ) );
		$this->assertWPError( $big_party );
		$this->assertSame( 'invalid_party_size', $big_party->get_error_code() );
	}

	/**
	 * A valid request is stored as a pending reservation.
	 */
	public function test_create_stores_a_pending_reservation(): void {
		$result = WP_MCP_AI_Reservation_Service::create( $this->input() );
		$this->assertNotWPError( $result );

		$this->assertSame( 'pending', $result['status'] );
		$this->assertFalse( $result['duplicate'] );
		$this->assertNotEmpty( $result['cancelToken'] );

		$id = (int) $result['id'];
		$this->assertSame( 'mcp_appointment', get_post_type( $id ) );
		$this->assertSame( 'reservation', get_post_meta( $id, '_appointment_type', true ) );
		$this->assertSame( 'dining-room', get_post_meta( $id, '_venue', true ) );
		$this->assertSame( 2, (int) get_post_meta( $id, '_party_size', true ) );
		$this->assertSame( '19:00', get_post_meta( $id, '_reservation_slot', true ) );
		$this->assertSame( $this->future_date(), get_post_meta( $id, '_reservation_date', true ) );
		$this->assertNotEmpty( get_post_meta( $id, '_start_time', true ) );
		$this->assertNotEmpty( get_post_meta( $id, '_end_time', true ) );
	}

	/**
	 * The natural duplicate guard returns the existing request.
	 */
	public function test_duplicate_request_returns_the_existing_reservation(): void {
		$input  = $this->input();
		$first  = WP_MCP_AI_Reservation_Service::create( $input );
		$second = WP_MCP_AI_Reservation_Service::create( $input );

		$this->assertSame( $first['id'], $second['id'] );
		$this->assertTrue( $second['duplicate'] );
	}

	/**
	 * An idempotency key wins over a different payload.
	 */
	public function test_idempotency_key_returns_the_existing_reservation(): void {
		$key    = 'req-' . wp_generate_password( 12, false );
		$first  = WP_MCP_AI_Reservation_Service::create( $this->input( array( 'idempotency_key' => $key ) ) );
		$second = WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'name'            => 'Grace Hopper',
					'idempotency_key' => $key,
				)
			)
		);

		$this->assertSame( $first['id'], $second['id'] );
		$this->assertTrue( $second['duplicate'] );
	}

	/**
	 * Capacity is measured in covers per slot.
	 */
	public function test_capacity_limits_covers_per_slot(): void {
		add_filter( 'wp_mcp_ai_reservation_capacity', static fn() => 4 );

		$first = WP_MCP_AI_Reservation_Service::create( $this->input( array( 'party_size' => 3 ) ) );
		$this->assertNotWPError( $first );

		$availability = WP_MCP_AI_Reservation_Service::availability( $this->future_date(), 2 );
		$this->assertNotContains( '19:00', $availability['slots'], 'One cover is left, party of two must not fit.' );

		$second = WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'party_size' => 2,
					'email'      => 'second-' . wp_generate_password( 8, false ) . '@example.test',
				)
			)
		);
		$this->assertWPError( $second );
		$this->assertSame( 'slot_full', $second->get_error_code() );
	}

	/**
	 * Cancellation needs a valid, unexpired, signed token.
	 */
	public function test_cancel_token_round_trip(): void {
		$created = WP_MCP_AI_Reservation_Service::create( $this->input() );
		$id      = (int) $created['id'];
		$token   = (string) $created['cancelToken'];

		$wrong = WP_MCP_AI_Reservation_Service::cancel( $id, 'garbage' );
		$this->assertWPError( $wrong );
		$this->assertSame( 'forbidden', $wrong->get_error_code() );

		$cancelled = WP_MCP_AI_Reservation_Service::cancel( $id, $token );
		$this->assertNotWPError( $cancelled );
		$this->assertSame( 'cancelled', $cancelled['status'] );
		$this->assertSame( 'cancelled', get_post_meta( $id, '_status', true ) );

		// The token is single-purpose: a second cancel is a no-op.
		$again = WP_MCP_AI_Reservation_Service::cancel( $id, $token );
		$this->assertSame( 'cancelled', $again['status'] );
	}

	/**
	 * Expired tokens are rejected.
	 */
	public function test_expired_cancel_tokens_are_rejected(): void {
		$created = WP_MCP_AI_Reservation_Service::create( $this->input() );
		$id      = (int) $created['id'];
		$token   = WP_MCP_AI_Reservation_Service::make_cancel_token( $id );

		// Rewrite the expiry in the past while keeping the old signature.
		$parts   = explode( '.', $token );
		$expired = ( time() - 10 ) . '.' . $parts[1];
		$this->assertFalse( WP_MCP_AI_Reservation_Service::verify_cancel_token( $id, $expired ) );
	}

	/**
	 * The operator view lists one date, ascending by slot.
	 */
	public function test_list_for_date_returns_reservations_in_slot_order(): void {
		$date = $this->future_date();
		WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'date'  => $date,
					'slot'  => '20:00',
					'email' => 'late-' . wp_generate_password( 8, false ) . '@example.test',
				)
			)
		);
		WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'date'  => $date,
					'slot'  => '18:00',
					'email' => 'early-' . wp_generate_password( 8, false ) . '@example.test',
				)
			)
		);

		$rows = WP_MCP_AI_Reservation_Service::list_for_date( $date );
		$this->assertNotWPError( $rows );
		$this->assertGreaterThanOrEqual( 2, count( $rows ) );
		$this->assertSame( '18:00', $rows[0]['slot'] );
	}

	/**
	 * A two-step form holds, then confirms with the hold credentials.
	 */
	public function test_two_step_hold_flow(): void {
		$date = $this->future_date();
		$hold = WP_MCP_AI_Reservation_DB::hold(
			array(
				'venue'       => 'dining-room',
				'date'        => $date,
				'slot'        => '19:00',
				'party_size'  => 2,
				'capacity'    => 40,
				'ttl_minutes' => 10,
			)
		);
		$this->assertNotWPError( $hold );

		$result = WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'hold_key'   => $hold['hold_key'],
					'hold_token' => $hold['hold_token'],
				)
			)
		);
		$this->assertNotWPError( $result );
		$this->assertSame( 2, WP_MCP_AI_Reservation_DB::covers( 'dining-room', $date, '19:00' ) );

		// The hold is spent: a second confirmation is rejected.
		$again = WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'email'      => 'other-' . wp_generate_password( 8, false ) . '@example.test',
					'hold_key'   => $hold['hold_key'],
					'hold_token' => $hold['hold_token'],
				)
			)
		);
		$this->assertWPError( $again );
	}

	/**
	 * A hold is bound to the date, slot, party and venue it was created for.
	 */
	public function test_hold_must_match_the_details(): void {
		$date = $this->future_date();
		$hold = WP_MCP_AI_Reservation_DB::hold(
			array(
				'venue'       => 'dining-room',
				'date'        => $date,
				'slot'        => '19:00',
				'party_size'  => 2,
				'capacity'    => 40,
				'ttl_minutes' => 10,
			)
		);
		$this->assertNotWPError( $hold );

		$result = WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'party_size' => 4,
					'hold_key'   => $hold['hold_key'],
					'hold_token' => $hold['hold_token'],
				)
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'hold_mismatch', $result->get_error_code() );
	}

	/**
	 * An expired hold is rejected and its covers are already free.
	 */
	public function test_expired_hold_is_rejected(): void {
		$date = $this->future_date();
		$hold = WP_MCP_AI_Reservation_DB::hold(
			array(
				'venue'       => 'dining-room',
				'date'        => $date,
				'slot'        => '19:00',
				'party_size'  => 2,
				'capacity'    => 40,
				'ttl_minutes' => 10,
			)
		);
		$this->assertNotWPError( $hold );

		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::HOLDS_TABLE ),
			array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ),
			array( 'hold_key' => $hold['hold_key'] )
		);

		$result = WP_MCP_AI_Reservation_Service::create(
			$this->input(
				array(
					'hold_key'   => $hold['hold_key'],
					'hold_token' => $hold['hold_token'],
				)
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'hold_expired', $result->get_error_code() );
	}
}
