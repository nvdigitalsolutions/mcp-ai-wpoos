<?php
/**
 * Claim persistence.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every query against the claim tables lives here.
 *
 * The owner table has listing_key as its primary key, so write_owner() is the
 * only way to become the primary owner and the database refuses a second one.
 */
class Repository {

	/**
	 * Insert a claim.
	 *
	 * @param array $data Claim fields.
	 * @return int Claim id, 0 on failure.
	 */
	public static function create( array $data ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$row = array(
			'listing_key' => (string) $data['listing_key'],
			'user_id'     => (int) $data['user_id'],
			'role'        => isset( $data['role'] ) ? (string) $data['role'] : 'primary',
			'status'      => isset( $data['status'] ) ? (string) $data['status'] : 'pending',
			'method'      => (string) $data['method'],
			'dispute_of'  => isset( $data['dispute_of'] ) ? (int) $data['dispute_of'] : 0,
			'transfer_of' => isset( $data['transfer_of'] ) ? (int) $data['transfer_of'] : 0,
			'created_at'  => $now,
			'updated_at'  => $now,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert( Schema::table( Schema::TABLE_CLAIMS ), $row );

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One claim by id.
	 *
	 * @param int $id Claim id.
	 * @return array|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * A verified claim for a user on a listing.
	 *
	 * @param string $listing_key Listing key.
	 * @param int    $user_id     User id.
	 * @return array|null
	 */
	public static function verified_claim( string $listing_key, int $user_id ): ?array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				/**
				 * Table name is a constant; every value is prepared.
				 *
				 * @var string $table
				 */
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never user input.
				"SELECT * FROM {$table} WHERE listing_key = %s AND user_id = %d AND status = 'verified' ORDER BY id DESC LIMIT 1",
				$listing_key,
				$user_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * The primary owner row for a listing.
	 *
	 * @param string $listing_key Listing key.
	 * @return array|null
	 */
	public static function owner( string $listing_key ): ?array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_OWNER );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE listing_key = %s", $listing_key ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Set the primary owner. Replaces any previous owner atomically.
	 *
	 * @param string $listing_key Listing key.
	 * @param int    $claim_id    Claim id.
	 * @param int    $user_id     User id.
	 * @return bool
	 */
	public static function write_owner( string $listing_key, int $claim_id, int $user_id ): bool {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_OWNER );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ok = $wpdb->query(
			$wpdb->prepare(
				/**
				 * Table name is a constant; every value is prepared.
				 *
				 * @var string $table
				 */
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never user input.
				"REPLACE INTO {$table} (listing_key,claim_id,user_id,since) VALUES (%s,%d,%d,%s)",
				$listing_key,
				$claim_id,
				$user_id,
				current_time( 'mysql', true )
			)
		);

		return false !== $ok;
	}

	/**
	 * Move a claim to a new status.
	 *
	 * @param int         $claim_id Claim id.
	 * @param string      $status   New status.
	 * @param int|null    $actor    Acting user.
	 * @param string|null $evidence Evidence reference.
	 * @param string|null $hash     Evidence hash.
	 * @return bool
	 */
	public static function set_status( int $claim_id, string $status, ?int $actor = null, ?string $evidence = null, ?string $hash = null ): bool {
		global $wpdb;

		$fields = array(
			'status'     => $status,
			'updated_at' => current_time( 'mysql', true ),
		);

		if ( 'verified' === $status ) {
			$fields['verified_at'] = current_time( 'mysql', true );
			$fields['verified_by'] = $actor;
			$fields['expires_at']  = gmdate( 'Y-m-d H:i:s', time() + YEAR_IN_SECONDS );
		}

		if ( null !== $evidence ) {
			$fields['evidence_ref'] = $evidence;
		}

		if ( null !== $hash ) {
			$fields['evidence_hash'] = $hash;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->update(
			Schema::table( Schema::TABLE_CLAIMS ),
			$fields,
			array( 'id' => $claim_id )
		);

		return false !== $ok;
	}

	/**
	 * Claims belonging to a user.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	public static function for_user( int $user_id ): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			/**
			 * Table name is a constant; every value is prepared.
			 *
			 * @var string $table
			 */
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never user input.
			$wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC", $user_id ),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Claims recorded on a listing.
	 *
	 * @param string $listing_key Listing key.
	 * @return array
	 */
	public static function for_listing( string $listing_key ): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			/**
			 * Table name is a constant; every value is prepared.
			 *
			 * @var string $table
			 */
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never user input.
			$wpdb->prepare( "SELECT * FROM {$table} WHERE listing_key = %s ORDER BY id DESC", $listing_key ),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Claim counts by status.
	 *
	 * @return array<string,int>
	 */
	public static function status_counts(): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status", ARRAY_A );

		$out = array();

		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['n'];
		}

		return $out;
	}

	/**
	 * Drop the owner row for a listing, but only if it still names this user.
	 *
	 * @param string $listing_key Key.
	 * @param int    $user_id     Expected owner.
	 * @return bool
	 */
	public static function release_owner( string $listing_key, int $user_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->delete(
			Schema::table( Schema::TABLE_OWNER ),
			array(
				'listing_key' => $listing_key,
				'user_id'     => $user_id,
			),
			array( '%s', '%d' )
		);

		return (int) $rows > 0;
	}

	/**
	 * Verified claims that expire inside a window (for the warning email).
	 *
	 * @param int $days  Days ahead.
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function expiring_soon( int $days, int $limit = 100 ): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
				"SELECT * FROM {$table} WHERE status = 'verified' AND expires_at IS NOT NULL AND expires_at > %s AND expires_at < %s ORDER BY expires_at ASC LIMIT %d",
				current_time( 'mysql', true ),
				gmdate( 'Y-m-d H:i:s', time() + ( $days * DAY_IN_SECONDS ) ),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Verified claims past their re-verification date.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function expiring( int $limit = 100 ): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				/**
				 * Table name is a constant; every value is prepared.
				 *
				 * @var string $table
				 */
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never user input.
				"SELECT * FROM {$table} WHERE status = 'verified' AND expires_at IS NOT NULL AND expires_at < %s LIMIT %d",
				current_time( 'mysql', true ),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}
}
