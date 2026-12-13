<?php
/**
 * Field-level pending edits for sensitive listing changes.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The moderation queue behind decision D5.
 *
 * Wholesale record moderation loses work when one field is wrong; a field-level
 * queue lets an owner fix their hours immediately while their address waits for
 * review, and it keeps the live record untouched until a person approves.
 */
class Edits {

	/**
	 * How a field is written back to the record.
	 *
	 * Unknown names are rejected before they touch the queue.
	 *
	 * @return array<string,string> meta key => sanitizer.
	 */
	public static function sanitizers(): array {
		return array(
			'post_title'           => 'sentence',
			'listing-headline'     => 'html',
			'listing-announcement' => 'html',
			'listing-address'      => 'text',
			'listing-gps'          => 'gps',
			'listing-phone'        => 'text',
			'listing-email'        => 'email',
			'listing-website'      => 'url',
			'listing-logo'         => 'id',
			'listing-gallery'      => 'ids',
			'instagram-username'   => 'handle',
			'facebook-username'    => 'handle',
			'linkedin-username'    => 'handle',
			'twitter-username'     => 'handle',
			'licence_number'       => 'licence',
			'licence_type'         => 'text',
			'licence_state'        => 'state',
			'licence_expires_at'   => 'date',
		);
	}

	/**
	 * Whether a field is writable through this queue.
	 *
	 * @param string $field Field name.
	 * @return bool
	 */
	public static function allowed( string $field ): bool {
		return isset( self::sanitizers()[ $field ] );
	}

	/**
	 * Normalise a proposed value.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return mixed|\WP_Error
	 */
	public static function sanitize( string $field, $value ) {
		$kind = self::sanitizers()[ $field ] ?? '';

		switch ( $kind ) {
			case 'sentence':
				$out = sanitize_text_field( (string) $value );
				break;
			case 'html':
				$out = wp_kses_post( (string) $value );
				break;
			case 'email':
				$out = sanitize_email( (string) $value );
				break;
			case 'url':
				$out = esc_url_raw( (string) $value );
				break;
			case 'gps':
				$out = self::sanitize_gps( (string) $value );
				break;
			case 'id':
				$out = absint( $value );
				break;
			case 'ids':
				$raw = $value;

				if ( is_string( $raw ) && 0 === strpos( ltrim( $raw ), '[' ) ) {
					$decoded = json_decode( $raw, true );
					$raw     = is_array( $decoded ) ? $decoded : array();
				}

				$ids = is_array( $raw ) ? $raw : preg_split( '/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
				$out = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
				break;
			case 'handle':
				$out = ltrim( sanitize_text_field( (string) $value ), '@' );
				break;
			case 'licence':
				$out = strtoupper( (string) preg_replace( '/[^A-Za-z0-9-]/', '', (string) $value ) );
				break;
			case 'state':
				$out = strtoupper( substr( (string) preg_replace( '/[^A-Za-z]/', '', (string) $value ), 0, 2 ) );
				break;
			case 'date':
				$raw = trim( (string) $value );
				$out = ( '' === $raw || ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) && false !== strtotime( $raw ) ) ) ? $raw : '';
				break;
			case 'text':
			default:
				$out = sanitize_text_field( (string) $value );
				break;
		}

		if ( 'gps' === $kind && '' !== $out && false === $out ) {
			return new \WP_Error( 'nvoos_claim_bad_value', __( 'That location is not a latitude/longitude pair.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
		}

		return $out;
	}

	/**
	 * Latitude,longitude — stored as JetEngine's map field expects.
	 *
	 * @param string $value Raw value.
	 * @return string|false
	 */
	private static function sanitize_gps( string $value ) {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		if ( ! preg_match( '/^(-?\d{1,3}(?:\.\d+)?)\s*[,;]\s*(-?\d{1,3}(?:\.\d+)?)$/', $value, $m ) ) {
			return false;
		}

		$lat = (float) $m[1];
		$lng = (float) $m[2];

		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 ) {
			return false;
		}

		return $lat . ',' . $lng;
	}

	/**
	 * Current value of a field on a listing.
	 *
	 * @param int    $post_id Post id.
	 * @param string $field   Field name.
	 * @return string
	 */
	public static function current( int $post_id, string $field ): string {
		if ( 'post_title' === $field ) {
			$post = get_post( $post_id );
			return $post ? (string) $post->post_title : '';
		}

		$value = get_post_meta( $post_id, $field, true );

		if ( is_array( $value ) ) {
			return implode( ',', array_map( 'strval', $value ) );
		}

		return (string) $value;
	}

	/**
	 * Queue or replace a proposal. One pending row per field per claim.
	 *
	 * @param string $listing_key Listing key.
	 * @param int    $claim_id    Claim id.
	 * @param string $field       Field.
	 * @param mixed  $new_value   Sanitised proposed value.
	 * @param string $old_value   Current value, for the diff.
	 * @return int|\WP_Error Edit id.
	 */
	public static function propose( string $listing_key, int $claim_id, string $field, $new_value, string $old_value ) {
		global $wpdb;

		if ( ! self::allowed( $field ) ) {
			return new \WP_Error( 'nvoos_claim_field', __( 'That field cannot be changed here.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
		}

		$table = Schema::table( Schema::TABLE_EDITS );
		$now   = current_time( 'mysql', true );
		$store = is_array( $new_value ) ? wp_json_encode( $new_value ) : (string) $new_value;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
				"SELECT id FROM {$table} WHERE listing_key = %s AND claim_id = %d AND field = %s AND status = 'pending' LIMIT 1",
				$listing_key,
				$claim_id,
				$field
			)
		);

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'proposed_value' => $store,
					'old_value'      => $old_value,
					'created_at'     => $now,
				),
				array( 'id' => (int) $existing ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);

			return (int) $existing;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert(
			$table,
			array(
				'listing_key'    => $listing_key,
				'claim_id'       => $claim_id,
				'field'          => $field,
				'old_value'      => $old_value,
				'proposed_value' => $store,
				'status'         => 'pending',
				'created_at'     => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'nvoos_claim_edit_failed', __( 'Could not queue that change.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
	}

	/**
	 * Pending rows, optionally for one listing.
	 *
	 * @param string $listing_key Listing key (empty = all).
	 * @param int    $limit       Limit.
	 * @return array
	 */
	public static function pending( string $listing_key = '', int $limit = 100 ): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_EDITS );

		if ( '' !== $listing_key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
					"SELECT * FROM {$table} WHERE listing_key = %s AND status = 'pending' ORDER BY created_at ASC LIMIT %d",
					$listing_key,
					$limit
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
					"SELECT * FROM {$table} WHERE status = 'pending' ORDER BY created_at ASC LIMIT %d",
					$limit
				),
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One row.
	 *
	 * @param int $id Edit id.
	 * @return array|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_EDITS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}


	/**
	 * Approve: write the value, then mark the row.
	 *
	 * @param int $id    Edit id.
	 * @param int $actor Reviewer user id.
	 * @return true|\WP_Error
	 */
	public static function approve( int $id, int $actor ) {
		global $wpdb;

		$row = self::get( $id );

		if ( ! $row || 'pending' !== $row['status'] ) {
			return new \WP_Error( 'nvoos_claim_edit_missing', __( 'That change is no longer pending.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$field = (string) $row['field'];
		$post  = Keys::post_id( (string) $row['listing_key'] );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_listing_missing', __( 'That listing no longer exists.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$value = self::sanitize( $field, (string) $row['proposed_value'] );

		if ( is_wp_error( $value ) ) {
			return $value;
		}

		Write_Guard::trust();

		try {
			if ( 'post_title' === $field ) {
				$ok = wp_update_post(
					array(
						'ID'         => $post,
						'post_title' => (string) $value,
					),
					true
				);

				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
			} else {
				update_post_meta( $post, $field, $value );
			}
		} finally {
			Write_Guard::untrust();
		}

		$table = Schema::table( Schema::TABLE_EDITS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'      => 'approved',
				'reviewed_by' => $actor,
				'reviewed_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		Audit::record( (int) $row['claim_id'], (string) $row['listing_key'], $actor, 'edit_approved', $field, (string) $row['old_value'], (string) $row['proposed_value'] );

		return true;
	}

	/**
	 * Reject without writing.
	 *
	 * @param int $id    Edit id.
	 * @param int $actor Reviewer user id.
	 * @return true|\WP_Error
	 */
	public static function reject( int $id, int $actor ) {
		global $wpdb;

		$row = self::get( $id );

		if ( ! $row || 'pending' !== $row['status'] ) {
			return new \WP_Error( 'nvoos_claim_edit_missing', __( 'That change is no longer pending.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$table = Schema::table( Schema::TABLE_EDITS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'      => 'rejected',
				'reviewed_by' => $actor,
				'reviewed_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		Audit::record( (int) $row['claim_id'], (string) $row['listing_key'], $actor, 'edit_rejected', (string) $row['field'], (string) $row['old_value'], (string) $row['proposed_value'] );

		return true;
	}

	/**
	 * Write a live (non-moderated) field immediately.
	 *
	 * @param int    $post_id Post id.
	 * @param string $field   Field.
	 * @param mixed  $value   Sanitised value.
	 * @return true|\WP_Error
	 */
	public static function apply_live( int $post_id, string $field, $value ) {
		if ( ! self::allowed( $field ) ) {
			return new \WP_Error( 'nvoos_claim_field', __( 'That field cannot be changed here.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
		}

		if ( 'post_title' === $field ) {
			return new \WP_Error( 'nvoos_claim_field', __( 'Titles are reviewed before they go live.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
		}

		Write_Guard::trust();

		try {
			update_post_meta( $post_id, $field, $value );
		} finally {
			Write_Guard::untrust();
		}

		return true;
	}
}
