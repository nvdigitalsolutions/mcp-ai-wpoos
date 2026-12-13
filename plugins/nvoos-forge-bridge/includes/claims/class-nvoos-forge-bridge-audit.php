<?php
/**
 * Append-only claim audit trail.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes one row per mutation. Rows are never updated or deleted by the plugin.
 */
class Audit {

	/**
	 * Record an event.
	 *
	 * @param int      $claim_id    Claim id (0 for listing-level events).
	 * @param string   $listing_key Listing key.
	 * @param int|null $actor_id    Acting user.
	 * @param string   $action      Verb.
	 * @param string   $field       Field touched.
	 * @param string   $old_value   Previous value.
	 * @param string   $new_value   New value.
	 * @return int Row id.
	 */
	public static function record(
		int $claim_id,
		string $listing_key,
		?int $actor_id,
		string $action,
		?string $field = null,
		?string $old_value = null,
		?string $new_value = null
	): int {
		global $wpdb;

		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			Schema::table( Schema::TABLE_EVENTS ),
			array(
				'claim_id'    => $claim_id,
				'listing_key' => $listing_key,
				'actor_id'    => $actor_id,
				'action'      => substr( $action, 0, 40 ),
				'field'       => null === $field ? null : substr( $field, 0, 80 ),
				'old_value'   => $old_value,
				'new_value'   => $new_value,
				'ip_hash'     => '' === $ip ? null : hash( 'sha256', $ip ),
				'agent_hash'  => '' === $agent ? null : hash( 'sha256', $agent ),
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Events for a listing, newest first.
	 *
	 * @param string $listing_key Listing key.
	 * @param int    $limit       Max rows.
	 * @return array
	 */
	public static function for_listing( string $listing_key, int $limit = 50 ): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_EVENTS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				/**
				 * Table name is a constant; every value is prepared.
				 *
				 * @var string $table
				 */
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never user input.
				"SELECT * FROM {$table} WHERE listing_key = %s ORDER BY id DESC LIMIT %d",
				$listing_key,
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}
}
