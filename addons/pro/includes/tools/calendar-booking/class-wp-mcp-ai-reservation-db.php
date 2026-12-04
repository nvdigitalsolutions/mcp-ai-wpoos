<?php
/**
 * Reservation ledger — atomic slot holds and the capacity lock.
 *
 * Two tables:
 *   {prefix}mcp_ai_reservation_holds  — held/confirmed/cancelled covers
 *   {prefix}mcp_ai_reservation_locks  — one row per (venue, date, slot) that
 *                                       serialises the capacity check
 *
 * A hold is created inside a transaction that first upserts + locks the slot
 * row, so two concurrent requests can never both pass the capacity test. Held
 * rows expire (default 10 minutes) and stop counting immediately; confirmed
 * rows count until cancelled.
 *
 * The appointment CPT remains the guest record; this ledger is the capacity
 * authority from 1.0.0. `_status` changes made in WP (or by the existing
 * appointment tools) are mirrored into the ledger by `sync_status()`.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Calendar_Booking_Toolkit
 * @since 1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reservation holds table + slot-lock transactions.
 */
class WP_MCP_AI_Reservation_DB {

	const DB_VERSION     = '1.0.0';
	const VERSION_OPTION = 'wp_mcp_ai_reservation_db_version';
	const HOLDS_TABLE    = 'mcp_ai_reservation_holds';
	const LOCKS_TABLE    = 'mcp_ai_reservation_locks';

	const STATUS_HELD      = 'held';
	const STATUS_CONFIRMED = 'confirmed';
	const STATUS_CANCELLED = 'cancelled';
	const STATUS_EXPIRED   = 'expired';
	const STATUS_RELEASED  = 'released';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_create_tables' ) );
		add_action( 'wp_mcp_ai_reservation_cleanup', array( __CLASS__, 'cleanup' ) );
		add_action( 'updated_post_meta', array( __CLASS__, 'sync_status' ), 10, 4 );

		if ( ! wp_next_scheduled( 'wp_mcp_ai_reservation_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'wp_mcp_ai_reservation_cleanup' );
		}
	}

	/**
	 * Full table name for a ledger table.
	 *
	 * @param string $table Table constant.
	 * @return string
	 */
	public static function table( $table ) {
		global $wpdb;
		return $wpdb->prefix . $table;
	}

	/**
	 * Create tables when the schema version advances (or the option is stale).
	 */
	public static function maybe_create_tables() {
		global $wpdb;

		// Cache per database connection: the test framework reconnects per test
		// class, which drops session-scoped (temporary) tables.
		static $ready_for = null;

		$connection = ( is_object( $wpdb->dbh ) && isset( $wpdb->dbh->thread_id ) ) ? (int) $wpdb->dbh->thread_id : null;
		if ( null !== $connection && $ready_for === $connection ) {
			return;
		}

		$up_to_date = version_compare( (string) get_option( self::VERSION_OPTION, '0' ), self::DB_VERSION, '>=' );

		if ( $up_to_date && self::tables_exist() ) {
			$ready_for = $connection;
			return;
		}

		self::create_tables();

		if ( self::tables_exist() ) {
			update_option( self::VERSION_OPTION, self::DB_VERSION, false );
			$ready_for = $connection;
		} else {
			// The option can outlive the tables (test temp tables, failed
			// dbDelta run, manual drop). Clear it so the next request retries.
			delete_option( self::VERSION_OPTION );
		}
	}

	/**
	 * Whether both ledger tables exist (works for the test-suite temp tables,
	 * which MySQL 8 does not list in SHOW TABLES).
	 *
	 * @return bool
	 */
	private static function tables_exist() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$suppress = $wpdb->suppress_errors( true );

		foreach ( array( self::HOLDS_TABLE, self::LOCKS_TABLE ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW CREATE TABLE %i', self::table( $table ) ) );
			if ( null === $found ) {
				$wpdb->suppress_errors( $suppress );
				return false;
			}
		}

		$wpdb->suppress_errors( $suppress );
		return true;
	}

	/**
	 * Create or update the ledger tables (dbDelta is idempotent).
	 */
	public static function create_tables() {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset = $wpdb->get_charset_collate();
		$holds   = self::table( self::HOLDS_TABLE );
		$locks   = self::table( self::LOCKS_TABLE );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
		$sql = "CREATE TABLE {$holds} (
			id               BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			hold_key         CHAR(32) NOT NULL,
			token_hash       CHAR(64) NOT NULL,
			lock_key         CHAR(32) NOT NULL,
			venue            VARCHAR(80) NOT NULL DEFAULT '',
			reservation_date DATE NOT NULL,
			slot             CHAR(5) NOT NULL,
			party_size       SMALLINT(5) UNSIGNED NOT NULL,
			status           VARCHAR(20) NOT NULL DEFAULT 'held',
			idempotency_key  VARCHAR(64) DEFAULT NULL,
			ip_hash          CHAR(64) DEFAULT NULL,
			appointment_id   BIGINT(20) UNSIGNED DEFAULT NULL,
			expires_at       DATETIME NOT NULL,
			created_at       DATETIME NOT NULL,
			confirmed_at     DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hold_key (hold_key),
			UNIQUE KEY idempotency_key (idempotency_key),
			KEY slot_capacity (lock_key, status, expires_at),
			KEY appointment (appointment_id),
			KEY cleanup (status, expires_at)
		) {$charset};";

		dbDelta( $sql );

		$sql = "CREATE TABLE {$locks} (
			lock_key   CHAR(32) NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (lock_key)
		) {$charset};";

		dbDelta( $sql );
		// phpcs:enable
	}

	/**
	 * Drop both tables (uninstall only).
	 */
	public static function drop_tables() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( self::HOLDS_TABLE ) ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( self::LOCKS_TABLE ) ) );
		// phpcs:enable
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Active covers for a slot (confirmed + unexpired holds).
	 *
	 * @param string $venue Venue label.
	 * @param string $date  Y-m-d.
	 * @param string $slot  H:i.
	 * @return int
	 */
	public static function covers( $venue, $date, $slot ) {
		global $wpdb;
		self::maybe_create_tables();

		$table  = self::table( self::HOLDS_TABLE );
		$lock   = self::lock_key( $venue, $date, $slot );
		$covers = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
				"SELECT COALESCE(SUM(party_size), 0) FROM {$table}
				WHERE lock_key = %s
				AND ( status = %s OR ( status = %s AND expires_at > UTC_TIMESTAMP() ) )",
				$lock,
				self::STATUS_CONFIRMED,
				self::STATUS_HELD
			)
		);

		return (int) $covers;
	}

	/**
	 * Create a hold atomically against the slot lock.
	 *
	 * @param array $args {
	 *     Hold arguments.
	 *
	 *     @type string $venue           Venue label.
	 *     @type string $date            Y-m-d.
	 *     @type string $slot            H:i.
	 *     @type int    $party_size      Covers.
	 *     @type int    $capacity        Slot capacity in covers.
	 *     @type int    $ttl_minutes     Hold lifetime.
	 *     @type string $idempotency_key Optional key.
	 *     @type string $ip_hash         Optional hashed IP.
	 * }
	 * @return array|WP_Error {hold_key, hold_token, expires_at, party_size}
	 */
	public static function hold( array $args ) {
		global $wpdb;
		self::maybe_create_tables();

		$venue       = isset( $args['venue'] ) ? (string) $args['venue'] : '';
		$date        = isset( $args['date'] ) ? (string) $args['date'] : '';
		$slot        = isset( $args['slot'] ) ? (string) $args['slot'] : '';
		$party       = max( 1, (int) ( $args['party_size'] ?? 1 ) );
		$capacity    = max( 1, (int) ( $args['capacity'] ?? 40 ) );
		$ttl         = max( 1, (int) ( $args['ttl_minutes'] ?? 10 ) );
		$idempotency = isset( $args['idempotency_key'] ) ? (string) $args['idempotency_key'] : '';
		$ip_hash     = isset( $args['ip_hash'] ) ? (string) $args['ip_hash'] : '';

		$lock_key = self::lock_key( $venue, $date, $slot );
		$holds    = self::table( self::HOLDS_TABLE );
		$locks    = self::table( self::LOCKS_TABLE );
		$now      = gmdate( 'Y-m-d H:i:s' );
		$expires  = gmdate( 'Y-m-d H:i:s', time() + $ttl * MINUTE_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );

		// Upsert + lock the slot row. The duplicate-key branch takes the row
		// lock, serialising every capacity check for this slot.
		$locked = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
				"INSERT INTO {$locks} (lock_key, updated_at) VALUES (%s, %s)
				ON DUPLICATE KEY UPDATE updated_at = %s",
				$lock_key,
				$now,
				$now
			)
		);
		if ( false === $locked ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return new WP_Error( 'ledger_unavailable', __( 'Reservations are temporarily unavailable. Please try again.', 'mcp-ai-wpoos-pro' ), array( 'status' => 503 ) );
		}

		// Idempotent retry: reuse the active hold and re-issue its token.
		if ( '' !== $idempotency ) {
			$existing = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
					"SELECT * FROM {$holds} WHERE idempotency_key = %s FOR UPDATE",
					$idempotency
				),
				ARRAY_A
			);
			if ( $existing && self::STATUS_CANCELLED !== $existing['status'] && self::STATUS_EXPIRED !== $existing['status'] ) {
				$token = self::new_token();
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$holds,
					array(
						'token_hash' => hash( 'sha256', $token ),
						'expires_at' => $existing['expires_at'] > $now ? $existing['expires_at'] : $expires,
					),
					array( 'id' => (int) $existing['id'] )
				);
				$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				return array(
					'hold_key'   => $existing['hold_key'],
					'hold_token' => $token,
					'expires_at' => $existing['expires_at'] > $now ? $existing['expires_at'] : $expires,
					'party_size' => (int) $existing['party_size'],
				);
			}
		}

		$used = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
				"SELECT COALESCE(SUM(party_size), 0) FROM {$holds}
				WHERE lock_key = %s
				AND ( status = %s OR ( status = %s AND expires_at > UTC_TIMESTAMP() ) )",
				$lock_key,
				self::STATUS_CONFIRMED,
				self::STATUS_HELD
			)
		);

		if ( $used + $party > $capacity ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return new WP_Error( 'slot_full', __( 'That time is no longer available. Please choose another.', 'mcp-ai-wpoos-pro' ), array( 'status' => 409 ) );
		}

		$hold_key = bin2hex( random_bytes( 16 ) );
		$token    = self::new_token();

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$holds,
			array(
				'hold_key'         => $hold_key,
				'token_hash'       => hash( 'sha256', $token ),
				'lock_key'         => $lock_key,
				'venue'            => $venue,
				'reservation_date' => $date,
				'slot'             => $slot,
				'party_size'       => $party,
				'status'           => self::STATUS_HELD,
				'idempotency_key'  => '' !== $idempotency ? $idempotency : null,
				'ip_hash'          => '' !== $ip_hash ? $ip_hash : null,
				'expires_at'       => $expires,
				'created_at'       => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return new WP_Error( 'ledger_write_failed', __( 'The hold could not be created. Please try again.', 'mcp-ai-wpoos-pro' ), array( 'status' => 500 ) );
		}

		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'hold_key'   => $hold_key,
			'hold_token' => $token,
			'expires_at' => $expires,
			'party_size' => $party,
		);
	}

	/**
	 * Read an active hold by key + token (constant-time token compare).
	 *
	 * @param string $hold_key Hold key.
	 * @param string $token    Raw token.
	 * @return array|WP_Error
	 */
	public static function get_active_hold( $hold_key, $token ) {
		global $wpdb;
		self::maybe_create_tables();

		$holds = self::table( self::HOLDS_TABLE );
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
				"SELECT * FROM {$holds} WHERE hold_key = %s",
				(string) $hold_key
			),
			ARRAY_A
		);

		if ( ! $row || ! hash_equals( (string) $row['token_hash'], hash( 'sha256', (string) $token ) ) ) {
			return new WP_Error( 'invalid_hold', __( 'This reservation hold is not valid. Please start again.', 'mcp-ai-wpoos-pro' ), array( 'status' => 403 ) );
		}
		if ( self::STATUS_HELD !== $row['status'] ) {
			return new WP_Error( 'hold_used', __( 'This reservation hold has already been used.', 'mcp-ai-wpoos-pro' ), array( 'status' => 409 ) );
		}
		if ( $row['expires_at'] <= gmdate( 'Y-m-d H:i:s' ) ) {
			return new WP_Error( 'hold_expired', __( 'This reservation hold has expired. Please choose a time again.', 'mcp-ai-wpoos-pro' ), array( 'status' => 409 ) );
		}
		return $row;
	}

	/**
	 * Confirm a hold (marks it used and links the appointment).
	 *
	 * @param string $hold_key      Hold key.
	 * @param string $token         Raw token.
	 * @param int    $appointment_id Appointment post ID.
	 * @return true|WP_Error
	 */
	public static function confirm( $hold_key, $token, $appointment_id ) {
		global $wpdb;
		$hold = self::get_active_hold( $hold_key, $token );
		if ( is_wp_error( $hold ) ) {
			return $hold;
		}

		$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table( self::HOLDS_TABLE ),
			array(
				'status'         => self::STATUS_CONFIRMED,
				'appointment_id' => absint( $appointment_id ),
				'confirmed_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'id'     => (int) $hold['id'],
				'status' => self::STATUS_HELD,
			)
		);

		if ( 1 !== (int) $updated ) {
			return new WP_Error( 'hold_race', __( 'This reservation hold could not be confirmed. Please try again.', 'mcp-ai-wpoos-pro' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Cancel the hold linked to an appointment (frees the covers).
	 *
	 * @param int $appointment_id Appointment post ID.
	 */
	public static function cancel_for_appointment( $appointment_id ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table( self::HOLDS_TABLE ),
			array( 'status' => self::STATUS_CANCELLED ),
			array( 'appointment_id' => absint( $appointment_id ) )
		);
	}

	/**
	 * Release a held row without an appointment (failed create).
	 *
	 * @param string $hold_key Hold key.
	 */
	public static function release( $hold_key ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			self::table( self::HOLDS_TABLE ),
			array( 'status' => self::STATUS_RELEASED ),
			array(
				'hold_key' => (string) $hold_key,
				'status'   => self::STATUS_HELD,
			)
		);
	}

	/**
	 * Count a hashed IP's active holds (abuse cap).
	 *
	 * @param string $ip_hash Hashed IP.
	 * @return int
	 */
	public static function active_holds_for_ip( $ip_hash ) {
		global $wpdb;
		self::maybe_create_tables();
		$holds = self::table( self::HOLDS_TABLE );
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
				"SELECT COUNT(*) FROM {$holds}
				WHERE ip_hash = %s AND status = %s AND expires_at > UTC_TIMESTAMP()",
				(string) $ip_hash,
				self::STATUS_HELD
			)
		);
	}

	/**
	 * Mirror an appointment status change into the ledger.
	 *
	 * @param int    $meta_id  Meta row ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $value    New value.
	 */
	public static function sync_status( $meta_id, $post_id, $meta_key, $value ) {
		if ( '_status' !== $meta_key || 'mcp_appointment' !== get_post_type( $post_id ) ) {
			return;
		}
		if ( 'cancelled' === $value ) {
			self::cancel_for_appointment( $post_id );
		}
	}

	/**
	 * Expire stale holds and prune week-old terminal rows.
	 */
	public static function cleanup() {
		global $wpdb;
		$holds = self::table( self::HOLDS_TABLE );

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
				"UPDATE {$holds} SET status = %s WHERE status = %s AND expires_at < UTC_TIMESTAMP()",
				self::STATUS_EXPIRED,
				self::STATUS_HELD
			)
		);

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
				"DELETE FROM {$holds} WHERE status IN (%s, %s, %s) AND expires_at < %s",
				self::STATUS_EXPIRED,
				self::STATUS_RELEASED,
				self::STATUS_CANCELLED,
				$cutoff
			)
		);
	}

	/**
	 * Stable lock key for a slot.
	 *
	 * @param string $venue Venue.
	 * @param string $date  Y-m-d.
	 * @param string $slot  H:i.
	 * @return string 32-char hex.
	 */
	public static function lock_key( $venue, $date, $slot ) {
		return md5( $venue . '|' . $date . '|' . $slot );
	}

	/**
	 * New opaque hold token.
	 *
	 * @return string 64-char hex.
	 */
	protected static function new_token() {
		return bin2hex( random_bytes( 32 ) );
	}
}
