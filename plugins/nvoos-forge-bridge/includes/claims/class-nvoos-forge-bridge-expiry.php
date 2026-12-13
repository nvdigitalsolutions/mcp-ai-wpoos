<?php
/**
 * Claim expiry: warn at thirty days, release at the year mark.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decision D4, implemented.
 *
 * An abandoned listing is worse than an unclaimed one: it looks maintained and
 * quietly rots. Every verification carries a one-year expiry; owners are warm
 * at thirty days and released at expiry, and the listing returns to the queue.
 */
class Expiry {

	const HOOK      = 'nvoos_claim_expiry';
	const WARN_DAYS = 30;

	/**
	 * Register the cron action. Idempotent.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Schedule the hourly sweep if it is missing.
	 *
	 * @return void
	 */
	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Remove the sweep (deactivation only; claims are never touched).
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_unschedule_hook( self::HOOK );
	}

	/**
	 * One sweep: warn, then release.
	 *
	 * @return array{warned:int,expired:int,licences:int,invites:int}
	 */
	public static function run(): array {
		$warned  = 0;
		$expired = 0;

		foreach ( Repository::expiring_soon( self::WARN_DAYS ) as $claim ) {
			$id = (int) $claim['id'];

			if ( get_transient( 'nvoos_claim_expiry_warned_' . $id ) ) {
				continue;
			}

			if ( self::warn( $claim ) ) {
				set_transient( 'nvoos_claim_expiry_warned_' . $id, 1, self::WARN_DAYS * DAY_IN_SECONDS );
				++$warned;
			}
		}

		foreach ( Repository::expiring() as $claim ) {
			if ( self::release( $claim ) ) {
				++$expired;
			}
		}

		// Licence records carry their own expiry; the same hourly sweep retires
		// them so a lapsed licence never keeps a "verified" badge.
		$licences = Licence::sweep();
		$invites  = Invites::sweep();

		return array(
			'warned'   => $warned,
			'expired'  => $expired,
			'licences' => $licences,
			'invites'  => $invites,
		);
	}

	/**
	 * Send the thirty-day notice.
	 *
	 * @param array $claim Claim row.
	 * @return bool
	 */
	private static function warn( array $claim ): bool {
		$key  = (string) $claim['listing_key'];
		$post = Keys::post_id( $key );

		$sent = Notifications::send(
			'expiring',
			$claim,
			array( 'listing_title' => $post ? get_the_title( $post ) : $key )
		);

		if ( $sent ) {
			Audit::record( (int) $claim['id'], $key, null, 'expiry_warned' );
		}

		return $sent;
	}

	/**
	 * Expire one claim and release the owner row when it was primary.
	 *
	 * @param array $claim Claim row.
	 * @return bool
	 */
	private static function release( array $claim ): bool {
		$id      = (int) $claim['id'];
		$key     = (string) $claim['listing_key'];
		$user_id = (int) $claim['user_id'];

		Repository::set_status( $id, 'expired', null, 'expired' );

		if ( 'primary' === (string) $claim['role'] ) {
			Repository::release_owner( $key, $user_id );
		}

		$post = Keys::post_id( $key );

		if ( $post ) {
			$remaining = false;

			foreach ( Repository::for_listing( $key ) as $row ) {
				if ( 'verified' === (string) $row['status'] ) {
					$remaining = true;
					break;
				}
			}

			if ( ! $remaining ) {
				Keys::set_state( $post, 'unclaimed' );
			}
		}

		Audit::record( $id, $key, null, 'claim_expired' );
		Notifications::send( 'expired', $claim, array( 'listing_title' => $post ? get_the_title( $post ) : $key ) );

		return true;
	}
}
