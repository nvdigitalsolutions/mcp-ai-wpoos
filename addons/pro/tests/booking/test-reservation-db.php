<?php
/**
 * Reservation ledger tests — atomic holds, capacity and lifecycle.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.0.0
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Covers the holds table, slot lock upsert, expiry and appointment linkage.
 */
class Test_Reservation_DB extends WP_UnitTestCase {

	/**
	 * Load the ledger and reset its tables.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WP_MCP_AI_Reservation_DB' ) ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/tools/calendar-booking/class-wp-mcp-ai-reservation-db.php';
		}
		WP_MCP_AI_Reservation_DB::maybe_create_tables();

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::HOLDS_TABLE ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::LOCKS_TABLE ) ) );
	}

	/**
	 * Future date helper.
	 *
	 * @return string
	 */
	private function date(): string {
		return wp_date( 'Y-m-d', strtotime( '+5 days' ) );
	}

	/**
	 * Hold helper.
	 *
	 * @param array $overrides Overrides.
	 * @return array|WP_Error
	 */
	private function hold( array $overrides = array() ) {
		return WP_MCP_AI_Reservation_DB::hold(
			array_merge(
				array(
					'venue'       => 'dining-room',
					'date'        => $this->date(),
					'slot'        => '19:00',
					'party_size'  => 2,
					'capacity'    => 10,
					'ttl_minutes' => 10,
				),
				$overrides
			)
		);
	}

	/**
	 * Both tables exist after the installer runs.
	 */
	public function test_tables_exist(): void {
		global $wpdb;
		$holds = WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::HOLDS_TABLE );
		$locks = WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::LOCKS_TABLE );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$this->assertNotNull( $wpdb->get_var( $wpdb->prepare( 'SHOW CREATE TABLE %i', $holds ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$this->assertNotNull( $wpdb->get_var( $wpdb->prepare( 'SHOW CREATE TABLE %i', $locks ) ) );
	}

	/**
	 * A hold reserves covers and a second one cannot overbook.
	 */
	public function test_hold_reserves_capacity(): void {
		$first = $this->hold( array( 'party_size' => 6 ) );
		$this->assertNotWPError( $first );
		$this->assertSame( 6, WP_MCP_AI_Reservation_DB::covers( 'dining-room', $this->date(), '19:00' ) );

		$second = $this->hold( array( 'party_size' => 6 ) );
		$this->assertWPError( $second );
		$this->assertSame( 'slot_full', $second->get_error_code() );
	}

	/**
	 * Expired holds stop counting immediately (lazy expiry).
	 */
	public function test_expired_holds_stop_counting(): void {
		global $wpdb;
		$hold = $this->hold( array( 'party_size' => 4 ) );
		$this->assertNotWPError( $hold );

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::HOLDS_TABLE ),
			array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ),
			array( 'hold_key' => $hold['hold_key'] )
		);

		$this->assertSame( 0, WP_MCP_AI_Reservation_DB::covers( 'dining-room', $this->date(), '19:00' ) );

		// A new hold now fits.
		$again = $this->hold( array( 'party_size' => 4 ) );
		$this->assertNotWPError( $again );
	}

	/**
	 * Confirming links the appointment; cancelling frees the covers.
	 */
	public function test_confirm_and_cancel_lifecycle(): void {
		$hold  = $this->hold( array( 'party_size' => 3 ) );
		$post  = self::factory()->post->create(
			array(
				'post_type' => 'mcp_appointment',
			)
		);
		$check = WP_MCP_AI_Reservation_DB::confirm( $hold['hold_key'], $hold['hold_token'], $post );
		$this->assertTrue( $check );
		$this->assertSame( 3, WP_MCP_AI_Reservation_DB::covers( 'dining-room', $this->date(), '19:00' ) );

		WP_MCP_AI_Reservation_DB::cancel_for_appointment( $post );
		$this->assertSame( 0, WP_MCP_AI_Reservation_DB::covers( 'dining-room', $this->date(), '19:00' ) );
	}

	/**
	 * A used hold cannot be confirmed twice.
	 */
	public function test_confirm_is_single_use(): void {
		$hold = $this->hold();
		$post = self::factory()->post->create( array( 'post_type' => 'mcp_appointment' ) );

		$this->assertTrue( WP_MCP_AI_Reservation_DB::confirm( $hold['hold_key'], $hold['hold_token'], $post ) );
		$second = WP_MCP_AI_Reservation_DB::confirm( $hold['hold_key'], $hold['hold_token'], $post );
		$this->assertWPError( $second );
	}

	/**
	 * A wrong token is rejected in constant time.
	 */
	public function test_wrong_token_is_rejected(): void {
		$hold = $this->hold();
		$bad  = WP_MCP_AI_Reservation_DB::get_active_hold( $hold['hold_key'], str_repeat( 'a', 64 ) );
		$this->assertWPError( $bad );
		$this->assertSame( 'invalid_hold', $bad->get_error_code() );
	}

	/**
	 * Idempotent holds reuse the row and do not double-count.
	 */
	public function test_idempotent_hold_reuses_the_row(): void {
		$key   = 'hold-' . wp_generate_password( 12, false );
		$first = $this->hold(
			array(
				'party_size'      => 2,
				'idempotency_key' => $key,
			)
		);
		$again = $this->hold(
			array(
				'party_size'      => 2,
				'idempotency_key' => $key,
			)
		);

		$this->assertNotWPError( $first );
		$this->assertNotWPError( $again );
		$this->assertSame( $first['hold_key'], $again['hold_key'] );
		$this->assertSame( 2, WP_MCP_AI_Reservation_DB::covers( 'dining-room', $this->date(), '19:00' ) );
	}

	/**
	 * The per-IP active-hold count is exposed for the abuse cap.
	 */
	public function test_active_holds_for_ip(): void {
		$ip = hash( 'sha256', '127.0.0.1' );
		$this->hold( array( 'ip_hash' => $ip ) );
		$this->hold(
			array(
				'ip_hash' => $ip,
				'slot'    => '20:00',
			)
		);

		$this->assertSame( 2, WP_MCP_AI_Reservation_DB::active_holds_for_ip( $ip ) );
		$this->assertSame( 0, WP_MCP_AI_Reservation_DB::active_holds_for_ip( hash( 'sha256', '10.0.0.1' ) ) );
	}
}
