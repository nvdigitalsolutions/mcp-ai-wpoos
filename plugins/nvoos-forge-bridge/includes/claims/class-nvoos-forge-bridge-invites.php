<?php
/**
 * Team invitations: hashed, single-use, POST to accept.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Invite a person to help manage one listing.
 *
 * Three things the research is unambiguous about, and this class follows:
 *
 *  - **Store a hash, never the token.** A leaked table must not yield working
 *    links; only the outbound email ever sees the plaintext.
 *  - **One pending invite per address.** Re-inviting rotates the existing row
 *    instead of accumulating links nobody can revoke.
 *  - **Accept is a POST after sign-in.** Mail-security scanners open every GET
 *    link in a message; a GET that consumed the token would burn the invite
 *    before the person ever saw it. The link opens a page, the person signs in,
 *    the button posts.
 */
class Invites {

	const TTL    = 604800; // 7 days.
	const PREFIX = 'nvoos_inv_';

	/**
	 * Send an invitation.
	 *
	 * @param string $listing_key Listing key.
	 * @param int    $claim_id    Inviter's verified claim.
	 * @param int    $inviter     Inviter user id.
	 * @param string $email       Invitee address.
	 * @param string $role        manager|read_only.
	 * @return array|\WP_Error id, expiresAt, acceptUrl.
	 */
	public static function create( string $listing_key, int $claim_id, int $inviter, string $email, string $role ) {
		global $wpdb;

		$email = sanitize_email( $email );
		$role  = sanitize_key( $role );

		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'nvoos_invite_email', __( 'That email address is not valid.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		if ( ! in_array( $role, Capabilities::grantable_roles(), true ) ) {
			return new \WP_Error( 'nvoos_invite_role', __( 'Choose manager or read-only.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		if ( ! Capabilities::can( $inviter, $listing_key, Capabilities::MANAGE_TEAM ) ) {
			return new \WP_Error( 'nvoos_invite_forbidden', __( 'Only the owner can invite people.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$existing = get_user_by( 'email', $email );

		if ( $existing && Repository::verified_claim( $listing_key, (int) $existing->ID ) ) {
			return new \WP_Error( 'nvoos_invite_on_team', __( 'That person is already on this listing.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		$token      = self::PREFIX . bin2hex( random_bytes( 32 ) );
		$email_hash = self::email_hash( $email );
		$now        = time();
		$table      = Schema::table( Schema::TABLE_INVITES );

		// One pending invite per address: rotate rather than accumulate.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
				"SELECT id FROM {$table} WHERE listing_key = %s AND email_hash = %s AND accepted_at IS NULL AND revoked_at IS NULL LIMIT 1",
				$listing_key,
				$email_hash
			)
		);

		$row = array(
			'listing_key' => $listing_key,
			'claim_id'    => $claim_id,
			'inviter_id'  => $inviter,
			'email_hash'  => $email_hash,
			'email_hint'  => self::hint( $email ),
			'role'        => $role,
			'token_hash'  => self::hash( $token ),
			'created_at'  => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at'  => gmdate( 'Y-m-d H:i:s', $now + self::TTL ),
		);

		if ( $existing_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, $row, array( 'id' => (int) $existing_id ) );
			$id = (int) $existing_id;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->insert( $table, $row );
			$id = $ok ? (int) $wpdb->insert_id : 0;
		}

		if ( ! $id ) {
			return new \WP_Error( 'nvoos_invite_failed', __( 'Could not send that invitation.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		$accept = self::accept_url( $token, $listing_key );
		$post   = Keys::post_id( $listing_key );

		wp_mail(
			$email,
			__( 'You have been invited to manage a listing', 'nvoos-forge-bridge' ),
			sprintf(
				/* translators: 1: listing title, 2: role, 3: URL. */
				__( "You have been invited to help manage \"%1\$s\" as %2\$s.\n\nAccept the invitation (sign in first): %3\$s\n\nThe link expires in 7 days.", 'nvoos-forge-bridge' ),
				$post ? get_the_title( $post ) : $listing_key,
				$role,
				$accept
			)
		);

		Audit::record( $claim_id, $listing_key, $inviter, 'invite_sent', null, null, $role . ' ' . substr( $email_hash, 0, 8 ) );

		return array(
			'id'        => $id,
			'role'      => $role,
			'expiresAt' => gmdate( 'c', $now + self::TTL ),
			'acceptUrl' => $accept,
		);
	}

	/**
	 * Accept an invitation as the signed-in user.
	 *
	 * @param string $token   Plaintext token from the emailed link.
	 * @param int    $user_id Signed-in user.
	 * @return array|\WP_Error claim, listing_key, role.
	 */
	public static function accept( string $token, int $user_id ) {
		global $wpdb;

		$token = trim( $token );

		if ( '' === $token || 0 !== strpos( $token, self::PREFIX ) ) {
			return new \WP_Error( 'nvoos_invite_invalid', __( 'That invitation is not valid.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$user = get_user_by( 'id', $user_id );

		if ( ! $user ) {
			return new \WP_Error( 'nvoos_invite_signin', __( 'Sign in to accept.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		$table = Schema::table( Schema::TABLE_INVITES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
				"SELECT * FROM {$table} WHERE token_hash = %s LIMIT 1",
				self::hash( $token )
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'nvoos_invite_invalid', __( 'That invitation is not valid.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! empty( $row['revoked_at'] ) ) {
			return new \WP_Error( 'nvoos_invite_revoked', __( 'That invitation was withdrawn.', 'nvoos-forge-bridge' ), array( 'status' => 410 ) );
		}

		if ( ! self::email_matches( (string) $row['email_hash'], (string) $user->user_email ) ) {
			return new \WP_Error(
				'nvoos_invite_wrong_account',
				__( 'This invitation was sent to a different address. Sign in with that address to accept.', 'nvoos-forge-bridge' ),
				array( 'status' => 403 )
			);
		}

		$key  = (string) $row['listing_key'];
		$post = Keys::post_id( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_invite_no_listing', __( 'That listing no longer exists.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		// Accepting twice is a no-op, not an error: the button may be double-tapped.
		$existing = Repository::verified_claim( $key, $user_id );

		if ( $existing ) {
			self::mark_accepted( (int) $row['id'], $user_id );

			return array(
				'claim'       => (int) $existing['id'],
				'listing_key' => $key,
				'role'        => (string) $existing['role'],
			);
		}

		if ( ! empty( $row['accepted_at'] ) ) {
			return new \WP_Error( 'nvoos_invite_used', __( 'That invitation has already been used.', 'nvoos-forge-bridge' ), array( 'status' => 410 ) );
		}

		if ( (string) $row['expires_at'] < gmdate( 'Y-m-d H:i:s' ) ) {
			return new \WP_Error( 'nvoos_invite_expired', __( 'That invitation has expired. Ask the owner for a new one.', 'nvoos-forge-bridge' ), array( 'status' => 410 ) );
		}

		$claim_id = Repository::create(
			array(
				'listing_key' => $key,
				'user_id'     => $user_id,
				'role'        => (string) $row['role'],
				'status'      => 'verified',
				'method'      => 'invite',
			)
		);

		if ( ! $claim_id ) {
			return new \WP_Error( 'nvoos_invite_failed', __( 'Could not accept that invitation.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		Repository::set_status( $claim_id, 'verified', $user_id, 'invite' );
		self::mark_accepted( (int) $row['id'], $user_id );

		Audit::record( $claim_id, $key, $user_id, 'invite_accepted', null, null, (string) $row['role'] );

		return array(
			'claim'       => $claim_id,
			'listing_key' => $key,
			'role'        => (string) $row['role'],
		);
	}

	/**
	 * Revoke a pending invitation.
	 *
	 * @param int $id    Invite id.
	 * @param int $actor Owner or staff.
	 * @return true|\WP_Error
	 */
	public static function revoke( int $id, int $actor ) {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_INVITES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1",
				$id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'nvoos_invite_missing', __( 'That invitation does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $actor, (string) $row['listing_key'], Capabilities::MANAGE_TEAM ) && ! Capabilities::can_resolve( $actor ) ) {
			return new \WP_Error( 'nvoos_invite_forbidden', __( 'Only the owner can withdraw an invitation.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array( 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'id' => $id )
		);

		Audit::record( (int) $row['claim_id'], (string) $row['listing_key'], $actor, 'invite_revoked', null, null, (string) $row['role'] );

		return true;
	}

	/**
	 * Pending invitations for a listing.
	 *
	 * @param string $listing_key Listing key.
	 * @return array
	 */
	public static function pending( string $listing_key ): array {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_INVITES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
				"SELECT id,email_hint,role,created_at,expires_at FROM {$table} WHERE listing_key = %s AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > %s ORDER BY created_at DESC",
				$listing_key,
				gmdate( 'Y-m-d H:i:s' )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Remove invites that are long past their usefulness.
	 *
	 * @return int Rows removed.
	 */
	public static function sweep(): int {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_INVITES );
		$cut   = gmdate( 'Y-m-d H:i:s', time() - ( 30 * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE ( accepted_at IS NOT NULL AND accepted_at < %s ) OR ( revoked_at IS NOT NULL AND revoked_at < %s ) OR ( expires_at < %s )", $cut, $cut, $cut ) );

		return (int) $rows;
	}

	/**
	 * Mark one invite consumed.
	 *
	 * @param int $id      Invite id.
	 * @param int $user_id Acceptor.
	 * @return void
	 */
	private static function mark_accepted( int $id, int $user_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Schema::table( Schema::TABLE_INVITES ),
			array(
				'accepted_at'   => gmdate( 'Y-m-d H:i:s' ),
				'accepted_user' => $user_id,
			),
			array( 'id' => $id )
		);
	}

	/**
	 * The URL the invitation email points at.
	 *
	 * Defaults to the CMS, which has no accept page; a forged site filters this
	 * to its own portal. The token is a query parameter on a page that only
	 * renders a button — the POST consumes it.
	 *
	 * @param string $token       Token.
	 * @param string $listing_key Listing key.
	 * @return string
	 */
	public static function accept_url( string $token, string $listing_key ): string {
		/**
		 * Filter the invitation accept page.
		 *
		 * @param string $url         Default home_url('/account/invite/').
		 * @param string $listing_key Listing key.
		 */
		$base = (string) apply_filters( 'nvoos_forge_bridge_claim_invite_url', home_url( '/account/invite/' ), $listing_key );

		return add_query_arg( 'token', rawurlencode( $token ), $base );
	}

	/**
	 * Hash an address for storage and comparison.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	private static function email_hash( string $email ): string {
		return hash( 'sha256', strtolower( trim( $email ) ) );
	}

	/**
	 * Whether a stored hash matches the signed-in address.
	 *
	 * @param string $hash  Stored hash.
	 * @param string $email Signed-in address.
	 * @return bool
	 */
	private static function email_matches( string $hash, string $email ): bool {
		return hash_equals( $hash, self::email_hash( $email ) );
	}

	/**
	 * `j***@example.com`, for the owner's pending list.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	private static function hint( string $email ): string {
		$parts = explode( '@', $email, 2 );

		if ( 2 !== count( $parts ) ) {
			return '';
		}

		$local = $parts[0];

		return ( '' !== $local ? substr( $local, 0, 1 ) . '***' : '***' ) . '@' . $parts[1];
	}

	/**
	 * Hash a presented token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}
}
