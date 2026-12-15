<?php
/**
 * One-time codes and short-lived assertions.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Passwordless entry for owners.
 *
 * The code is stored as a hash and consumed atomically: a read-then-delete
 * implementation is replayable. The exchange returns a 60-second HMAC
 * assertion, never a long-lived token — the frontend mints its own session from
 * it, so nothing revocable ever lives in a page.
 */
class Session {

	const OPTION_SECRET = 'nvoos_forge_bridge_claims_session_secret';
	const CODE_TTL      = 600;
	const MAX_ATTEMPTS  = 5;
	const ASSERTION_TTL = 60;

	/**
	 * Shared secret, generated on first use.
	 *
	 * @return string
	 */
	private static function secret(): string {
		$secret = (string) get_option( self::OPTION_SECRET, '' );

		if ( '' === $secret ) {
			$secret = wp_generate_password( 64, true, true );
			update_option( self::OPTION_SECRET, $secret, false );
		}

		return $secret;
	}

	/**
	 * Transient name for an address.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	private static function bucket( string $email ): string {
		return 'nvoos_claim_code_' . hash( 'sha256', strtolower( trim( $email ) ) );
	}

	/**
	 * Issue a code for an email address.
	 *
	 * @param string $email Address.
	 * @return true|\WP_Error
	 */
	public static function request_code( string $email ) {
		$email = sanitize_email( $email );

		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'nvoos_claim_bad_email', __( 'That email address is not valid.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$code = (string) wp_rand( 100000, 999999 );
		$data = array(
			'hash'     => hash( 'sha256', $code ),
			'attempts' => 0,
		);

		set_transient( self::bucket( $email ), $data, self::CODE_TTL );

		/**
		 * Filter whether the code is emailed. Returning false lets a caller
		 * deliver it another way (SMS, console in development).
		 *
		 * @param bool   $send  Send by email.
		 * @param string $email Address.
		 * @param string $code  Plain code.
		 */
		$send = (bool) apply_filters( 'nvoos_forge_bridge_claims_send_code', true, $email, $code );

		if ( $send ) {
			wp_mail(
				$email,
				__( 'Your sign-in code', 'nvoos-forge-bridge' ),
				sprintf(
					/* translators: %s: one-time code. */
					__( "Your sign-in code is %s\n\nIt expires in 10 minutes.", 'nvoos-forge-bridge' ),
					$code
				)
			);
		}

		return true;
	}

	/**
	 * Consume a code and return an assertion.
	 *
	 * @param string $email Address.
	 * @param string $code  Submitted code.
	 * @return array|\WP_Error
	 */
	public static function exchange( string $email, string $code ) {
		$email  = sanitize_email( $email );
		$bucket = self::bucket( $email );
		$data   = get_transient( $bucket );

		if ( ! is_array( $data ) || empty( $data['hash'] ) ) {
			return new \WP_Error( 'nvoos_claim_code_expired', __( 'That code has expired. Request a new one.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$data['attempts'] = (int) $data['attempts'] + 1;

		if ( $data['attempts'] > self::MAX_ATTEMPTS ) {
			delete_transient( $bucket );

			return new \WP_Error( 'nvoos_claim_code_locked', __( 'Too many attempts. Request a new code.', 'nvoos-forge-bridge' ), array( 'status' => 429 ) );
		}

		if ( ! hash_equals( (string) $data['hash'], hash( 'sha256', (string) $code ) ) ) {
			set_transient( $bucket, $data, self::CODE_TTL );

			return new \WP_Error( 'nvoos_claim_code_wrong', __( 'That code is not correct.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		// Consume before issuing anything: a second exchange must fail.
		delete_transient( $bucket );

		$user = get_user_by( 'email', $email );

		if ( ! $user ) {
			return new \WP_Error( 'nvoos_claim_no_account', __( 'No account uses that address yet.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$assertion = self::issue( (int) $user->ID );

		Audit::record( 0, '', (int) $user->ID, 'session_issued' );

		return array(
			'assertion' => $assertion,
			'expiresIn' => self::ASSERTION_TTL,
			'user'      => array(
				'id'    => (int) $user->ID,
				'name'  => $user->display_name,
				'email' => $user->user_email,
			),
		);
	}

	/**
	 * Sign a short-lived assertion for a user.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public static function issue( int $user_id ): string {
		$payload = array(
			'sub'   => $user_id,
			'purp'  => 'nvoos_claim_session',
			'exp'   => time() + self::ASSERTION_TTL,
			'nonce' => wp_generate_password( 12, false, false ),
		);

		$body = rtrim( strtr( base64_encode( (string) wp_json_encode( $payload ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url of the assertion, not obfuscation.

		return $body . '.' . hash_hmac( 'sha256', $body, self::secret() );
	}

	/**
	 * Verify an assertion.
	 *
	 * @param string $token Assertion.
	 * @return array|\WP_Error Payload on success.
	 */
	public static function verify( string $token ) {
		$parts = explode( '.', $token );

		if ( 2 !== count( $parts ) ) {
			return new \WP_Error( 'nvoos_claim_bad_assertion', __( 'Malformed session assertion.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		list( $body, $signature ) = $parts;

		if ( ! hash_equals( hash_hmac( 'sha256', $body, self::secret() ), $signature ) ) {
			return new \WP_Error( 'nvoos_claim_bad_assertion', __( 'Session assertion signature is invalid.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		$json    = base64_decode( strtr( $body, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding our own assertion.
		$payload = json_decode( (string) $json, true );

		if ( ! is_array( $payload ) || empty( $payload['exp'] ) || (int) $payload['exp'] < time() ) {
			return new \WP_Error( 'nvoos_claim_bad_assertion', __( 'Session assertion has expired.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		if ( 'nvoos_claim_session' !== ( $payload['purp'] ?? '' ) ) {
			return new \WP_Error( 'nvoos_claim_bad_assertion', __( 'Session assertion has the wrong purpose.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		return $payload;
	}
}
