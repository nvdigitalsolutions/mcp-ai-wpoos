<?php
/**
 * Claim abilities and their role mapping.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves what a user may do with a listing.
 *
 * Abilities are derived from the verified claim row for that listing, not from
 * a WordPress role: a user can be a manager on one listing and nothing on the
 * next, and a WordPress role cannot express that without exploding into
 * per-listing roles.
 */
class Capabilities {

	const VIEW        = 'nvoos_claim_view';
	const EDIT_LIVE   = 'nvoos_claim_edit_operational';
	const EDIT_REVIEW = 'nvoos_claim_edit_sensitive';
	const MANAGE_TEAM = 'nvoos_claim_manage_team';
	const TRANSFER    = 'nvoos_claim_transfer';
	const RESOLVE     = 'nvoos_claim_resolve_dispute';

	/**
	 * Abilities granted to each claim role.
	 *
	 * @return array<string,string[]>
	 */
	public static function matrix(): array {
		return array(
			'primary'   => array( self::VIEW, self::EDIT_LIVE, self::EDIT_REVIEW, self::MANAGE_TEAM, self::TRANSFER ),
			'manager'   => array( self::VIEW, self::EDIT_LIVE, self::EDIT_REVIEW ),
			'read_only' => array( self::VIEW ),
		);
	}

	/**
	 * Whether a user holds an ability for a listing.
	 *
	 * @param int    $user_id     User id.
	 * @param string $listing_key Listing key.
	 * @param string $ability     One of the constants.
	 * @return bool
	 */
	public static function can( int $user_id, string $listing_key, string $ability ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		if ( user_can( $user_id, 'manage_options' ) && self::RESOLVE === $ability ) {
			return true;
		}

		$claim = Repository::verified_claim( $listing_key, $user_id );

		if ( ! $claim ) {
			return false;
		}

		$role = isset( $claim['role'] ) ? (string) $claim['role'] : '';

		$matrix = self::matrix();

		return isset( $matrix[ $role ] ) && in_array( $ability, $matrix[ $role ], true );
	}

	/**
	 * Roles an owner may grant through an invitation.
	 *
	 * @return string[]
	 */
	public static function grantable_roles(): array {
		return array( 'manager', 'read_only' );
	}

	/**
	 * Whether the user may resolve disputes (staff only).
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function can_resolve( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, 'manage_options' );
	}

	/**
	 * Fields an owner may change without review.
	 *
	 * @return string[]
	 */
	public static function live_fields(): array {
		return array(
			'listing-announcement',
			'listing-gallery',
			'listing-headline',
			'instagram-username',
			'facebook-username',
			'linkedin-username',
			'twitter-username',
		);
	}

	/**
	 * Fields that always go through moderation.
	 *
	 * @return string[]
	 */
	public static function reviewed_fields(): array {
		return array(
			'post_title',
			'listing-address',
			'listing-gps',
			'listing-phone',
			'listing-website',
			'listing-email',
			'listing-logo',
			'licence_number',
			'licence_type',
			'licence_state',
			'licence_expires_at',
		);
	}
}
