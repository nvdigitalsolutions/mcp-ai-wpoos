<?php
/**
 * Opaque, revocable portal sessions.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The credential the frontend BFF holds after a code exchange.
 *
 * A 60-second assertion is enough to prove the person who solved the code is
 * the person talking to the bridge, but it is useless for a week-long account
 * session. Rather than stretch the assertion (making it a long-lived bearer
 * token in a page) or hand the BFF the signing secret, the bridge mints an
 * opaque token: 32 random bytes, stored only as a sha256 hash, revocable per
 * token or per family. Nothing in the browser is a JWT and nothing is
 * forgeable without a database row.
 *
 * Capabilities are never carried on the token — every request re-derives them
 * from current state (Capabilities::can), so a demotion or dispute takes effect
 * on the next call.
 */
class Tokens {

	const OPTION_TTL = 'nvoos_forge_bridge_claims_session_ttl';
	const TTL        = 604800; // 7 days.
	const PREFIX     = 'nvoos1_';

	/**
	 * Session lifetime in seconds.
	 *
	 * @return int
	 */
	public static function ttl(): int {
		$ttl = (int) get_option( self::OPTION_TTL, self::TTL );

		/**
		 * Filter the portal session lifetime.
		 *
		 * @param int $ttl Seconds.
		 */
		$ttl = (int) apply_filters( 'nvoos_forge_bridge_claims_session_ttl', $ttl );

		return $ttl > 0 ? $ttl : self::TTL;
	}

	/**
	 * Hash a presented token for storage or lookup.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Mint a token for a user.
	 *
	 * @param int    $user_id User id.
	 * @param string $family  Family id to join (empty mints a new family).
	 * @return array|\WP_Error token, family, expiresAt.
	 */
	public static function mint( int $user_id, string $family = '' ) {
		global $wpdb;

		$user = get_user_by( 'id', $user_id );

		if ( ! $user ) {
			return new \WP_Error( 'nvoos_claim_no_account', __( 'No account to sign in.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$token  = self::PREFIX . bin2hex( random_bytes( 32 ) );
		$family = '' !== $family ? $family : wp_generate_uuid4();
		$now    = time();
		$table  = Schema::table( Schema::TABLE_SESSIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert(
			$table,
			array(
				'token_hash'   => self::hash( $token ),
				'user_id'      => $user_id,
				'family'       => $family,
				'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
				'last_seen_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', $now + self::ttl() ),
				'revoked_at'   => null,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $ok ) {
			return new \WP_Error( 'nvoos_claim_session_failed', __( 'Could not start a session.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		return array(
			'token'     => $token,
			'family'    => $family,
			'expiresAt' => gmdate( 'c', $now + self::ttl() ),
		);
	}

	/**
	 * Resolve a presented token.
	 *
	 * @param string $token Token.
	 * @return array|\WP_Error user_id, family, id.
	 */
	public static function verify( string $token ) {
		global $wpdb;

		$token = trim( $token );

		if ( '' === $token || 0 !== strpos( $token, self::PREFIX ) ) {
			return new \WP_Error( 'nvoos_claim_session_invalid', __( 'Not signed in.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		$table = Schema::table( Schema::TABLE_SESSIONS );
		$now   = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
				"SELECT id,user_id,family,last_seen_at FROM {$table} WHERE token_hash = %s AND revoked_at IS NULL AND expires_at > %s",
				self::hash( $token ),
				$now
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'nvoos_claim_session_expired', __( 'Your session has ended. Sign in again.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		$user_id = (int) $row['user_id'];

		if ( ! get_user_by( 'id', $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_session_invalid', __( 'Not signed in.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		// Touch at most once a minute: an account page fans out into several calls.
		$last = strtotime( (string) $row['last_seen_at'] . ' UTC' );

		if ( ! $last || ( time() - $last ) > 60 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array( 'last_seen_at' => $now ),
				array( 'id' => (int) $row['id'] ),
				array( '%s' ),
				array( '%d' )
			);
		}

		return array(
			'user_id' => $user_id,
			'family'  => (string) $row['family'],
			'id'      => (int) $row['id'],
		);
	}

	/**
	 * Revoke one token.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function revoke( string $token ): bool {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_SESSIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->update(
			$table,
			array( 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'token_hash' => self::hash( trim( $token ) ) ),
			array( '%s' ),
			array( '%s' )
		);

		return (bool) $ok;
	}

	/**
	 * Revoke every token in a family.
	 *
	 * @param string $family Family id.
	 * @return int Rows revoked.
	 */
	public static function revoke_family( string $family ): int {
		global $wpdb;

		if ( '' === $family ) {
			return 0;
		}

		$table = Schema::table( Schema::TABLE_SESSIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->update(
			$table,
			array( 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'family' => $family ),
			array( '%s' ),
			array( '%s' )
		);

		return (int) $rows;
	}

	/**
	 * Delete expired or long-revoked rows.
	 *
	 * @return int Rows removed.
	 */
	public static function sweep(): int {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_SESSIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at < %s OR ( revoked_at IS NOT NULL AND revoked_at < %s )", gmdate( 'Y-m-d H:i:s', time() - 86400 ), gmdate( 'Y-m-d H:i:s', time() - 86400 ) ) );

		return (int) $rows;
	}
}
