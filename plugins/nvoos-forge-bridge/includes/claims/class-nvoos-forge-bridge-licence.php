<?php
/**
 * Licence verification: store the check, not the scrape.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The record a marketplace needs under California SB 378 (operative 1 Jul 2026):
 * whether the seller's licence was checked, when, against what, and whether it
 * is still valid.
 *
 * There is no official DCC API. The public search is a website refreshed once a
 * day, and third-party "APIs" in front of it are unofficial and brittle — so the
 * bridge never scrapes. A person checks `search.cannabis.ca.gov`, records the
 * outcome with an evidence link, and the bridge stores that **result** with the
 * licence's own expiry. The listing's name is hashed at verification time, so a
 * later rename marks the record stale and asks for a re-check rather than
 * silently vouching for a different business.
 */
class Licence {

	const SOURCE_DEFAULT = 'https://search.cannabis.ca.gov/';

	const META_STATUS    = '_nvoos_licence_status'; // wporg-ok: cannabis operating licence from the state register, not a software licence.
	const META_CHECKED   = '_nvoos_licence_checked_at';
	const META_BY        = '_nvoos_licence_checked_by';
	const META_SOURCE    = '_nvoos_licence_source';
	const META_EVIDENCE  = '_nvoos_licence_evidence';
	const META_NAME_HASH = '_nvoos_licence_name_hash';

	const PUBLIC_STATUS  = 'licence_status'; // wporg-ok: cannabis operating licence state mirrored for the public page.
	const PUBLIC_CHECKED = 'licence_checked_at';
	const PUBLIC_SOURCE  = 'licence_source';

	/**
	 * Field names an owner may submit (through the reviewed-edit queue).
	 *
	 * @return string[]
	 */
	public static function fields(): array {
		return array( 'licence_number', 'licence_type', 'licence_state', 'licence_expires_at' );
	}

	/**
	 * The public view of a listing's licence.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function status( int $post_id ): array {
		$status = (string) get_post_meta( $post_id, self::META_STATUS, true );
		$status = '' !== $status ? $status : 'unverified';

		$expires = (string) get_post_meta( $post_id, 'licence_expires_at', true );
		$expires = '' !== $expires ? $expires : (string) get_post_meta( $post_id, self::META_CHECKED . '_expires', true );

		if ( 'verified' === $status ) {
			if ( '' !== $expires && $expires < gmdate( 'Y-m-d' ) ) {
				$status = 'expired';
			} elseif ( (string) get_post_meta( $post_id, self::META_NAME_HASH, true ) !== self::title_hash( $post_id ) ) {
				$status = 'stale';
			}
		}

		return array(
			'status'    => $status,
			'number'    => (string) get_post_meta( $post_id, 'licence_number', true ),
			'type'      => (string) get_post_meta( $post_id, 'licence_type', true ),
			'state'     => (string) get_post_meta( $post_id, 'licence_state', true ),
			'expiresAt' => $expires,
			'checkedAt' => (string) get_post_meta( $post_id, self::META_CHECKED, true ),
			'source'    => (string) get_post_meta( $post_id, self::META_SOURCE, true ),
			'evidence'  => (string) get_post_meta( $post_id, self::META_EVIDENCE, true ),
		);
	}

	/**
	 * Record a staff verification outcome.
	 *
	 * @param int   $post_id Post id.
	 * @param array $input   status, source, evidence, reason.
	 * @param int   $actor   Staff user id.
	 * @return array|\WP_Error
	 */
	public static function review( int $post_id, array $input, int $actor ) {
		if ( ! Capabilities::can_resolve( $actor ) ) {
			return new \WP_Error( 'nvoos_licence_forbidden', __( 'Only staff can review a cannabis licence.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		if ( ! Targets::is_listing( $post_id ) ) {
			return new \WP_Error( 'nvoos_licence_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$status   = sanitize_key( (string) ( $input['status'] ?? '' ) );
		$reason   = sanitize_textarea_field( (string) ( $input['reason'] ?? '' ) );
		$source   = esc_url_raw( (string) ( $input['source'] ?? '' ) );
		$evidence = esc_url_raw( (string) ( $input['evidence'] ?? '' ) );

		if ( ! in_array( $status, array( 'verified', 'rejected', 'expired' ), true ) ) {
			return new \WP_Error(
				'nvoos_licence_status', // wporg-ok: cannabis operating licence state, not a software licence.
				__( 'Choose verified, rejected or expired.', 'nvoos-forge-bridge' ),
				array( 'status' => 400 )
			);
		}

		if ( ( 'rejected' === $status || 'expired' === $status ) && '' === $reason ) {
			return new \WP_Error( 'nvoos_licence_reason', __( 'Give a reason for the record.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$state = self::status( $post_id );

		if ( 'verified' === $status ) {
			if ( '' === $state['number'] ) {
				return new \WP_Error( 'nvoos_licence_number', __( 'Add the cannabis licence number to the listing before verifying it.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
			}

			if ( '' === $state['expiresAt'] || $state['expiresAt'] < gmdate( 'Y-m-d' ) ) {
				return new \WP_Error( 'nvoos_licence_expiry', __( 'The cannabis licence needs a future expiry date before it can be verified.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
			}

			if ( '' === $source || ! wp_http_validate_url( $source ) ) {
				$source = self::SOURCE_DEFAULT;
			}

			if ( '' === $evidence || ! wp_http_validate_url( $evidence ) ) {
				return new \WP_Error( 'nvoos_licence_evidence', __( 'Add a link to the registry record you checked.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
			}
		}

		update_post_meta( $post_id, self::META_STATUS, $status );
		update_post_meta( $post_id, self::META_CHECKED, gmdate( 'c' ) );
		update_post_meta( $post_id, self::META_BY, $actor );
		update_post_meta( $post_id, self::META_SOURCE, '' !== $source ? $source : self::SOURCE_DEFAULT );
		update_post_meta( $post_id, self::META_EVIDENCE, $evidence );
		update_post_meta( $post_id, self::META_NAME_HASH, self::title_hash( $post_id ) );

		self::publish( $post_id );

		$key = Keys::for_post( $post_id );

		Audit::record( 0, $key, $actor, 'licence_' . $status, 'licence_number', null, $status . ( '' !== $reason ? ' — ' . $reason : '' ) );

		return self::status( $post_id );
	}

	/**
	 * Expire verified records whose own expiry date has passed.
	 *
	 * @param int $limit Max rows per run.
	 * @return int Marked expired.
	 */
	public static function sweep( int $limit = 100 ): int {
		$query = new \WP_Query(
			array(
				'post_type'      => Targets::post_types(),
				'post_status'    => 'any',
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded by the expiry compare.
					array(
						'key'     => self::META_STATUS,
						'value'   => 'verified',
						'compare' => '=',
					),
					array(
						'key'     => 'licence_expires_at',
						'value'   => gmdate( 'Y-m-d' ),
						'compare' => '<',
						'type'    => 'DATE',
					),
				),
			)
		);

		$expired = 0;

		foreach ( $query->posts as $post_id ) {
			update_post_meta( (int) $post_id, self::META_STATUS, 'expired' );
			self::publish( (int) $post_id );
			Audit::record( 0, Keys::for_post( (int) $post_id ), null, 'licence_expired' );
			++$expired;
		}

		return $expired;
	}

	/**
	 * Mirror the result onto public meta so the forged site can render it.
	 *
	 * The evidence link and the staff id stay private; only the claim a visitor
	 * needs — status, date, source — leaves the bridge.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	private static function publish( int $post_id ): void {
		$state = self::status( $post_id );

		update_post_meta( $post_id, self::PUBLIC_STATUS, $state['status'] );
		update_post_meta( $post_id, self::PUBLIC_CHECKED, $state['checkedAt'] );
		update_post_meta( $post_id, self::PUBLIC_SOURCE, $state['source'] );
	}

	/**
	 * Hash of the name the licence was checked against.
	 *
	 * A rename is a different business as far as a licence register is
	 * concerned, so the checked record must not carry over silently.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	private static function title_hash( int $post_id ): string {
		return hash( 'sha256', (string) get_post_field( 'post_title', $post_id ) );
	}
}
