<?php
/**
 * Verification methods.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The ladder: domain email, phone OTP, DNS control, manual review.
 *
 * An email proof counts only when the address belongs to the listing's own
 * host — otherwise it proves control of a mailbox, not of the business.
 */
class Verifier {

	const CODE_TTL     = 600;
	const MAX_ATTEMPTS = 5;
	const DNS_PREFIX   = '_nvoos-verify';

	/**
	 * The listing's website host.
	 *
	 * @param int $post_id Listing post id.
	 * @return string
	 */
	public static function listing_domain( int $post_id ): string {
		$site = (string) get_post_meta( $post_id, 'listing-website', true );

		if ( '' === $site ) {
			$site = (string) get_post_meta( $post_id, 'brand-website', true );
		}

		$host = wp_parse_url( $site, PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';

		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Whether an address belongs to the listing's domain.
	 *
	 * @param int    $post_id Listing post id.
	 * @param string $email   Address.
	 * @return bool
	 */
	public static function email_matches_listing( int $post_id, string $email ): bool {
		$domain = self::listing_domain( $post_id );
		$email  = strtolower( (string) sanitize_email( $email ) );
		$at     = strrpos( $email, '@' );

		if ( '' === $domain || false === $at ) {
			return false;
		}

		return substr( $email, $at + 1 ) === $domain;
	}

	/**
	 * Send a domain email code.
	 *
	 * @param int    $claim_id Claim id.
	 * @param int    $post_id  Listing post id.
	 * @param string $email    Address.
	 * @return true|\WP_Error
	 */
	public static function request_email_code( int $claim_id, int $post_id, string $email ) {
		if ( ! self::email_matches_listing( $post_id, $email ) ) {
			return new \WP_Error(
				'nvoos_claim_domain_mismatch',
				sprintf(
					/* translators: %s: hostname. */
					__( 'That address is not on %s. Use an address on the listing website.', 'nvoos-forge-bridge' ),
					self::listing_domain( $post_id )
				),
				array( 'status' => 422 )
			);
		}

		$code = (string) wp_rand( 100000, 999999 );

		set_transient(
			'nvoos_claim_email_' . $claim_id,
			array(
				'email'    => strtolower( $email ),
				'hash'     => hash( 'sha256', $code ),
				'attempts' => 0,
			),
			self::CODE_TTL
		);

		wp_mail(
			$email,
			__( 'Confirm your listing claim', 'nvoos-forge-bridge' ),
			sprintf(
				/* translators: %s: code. */
				__( "Your verification code is %s\n\nIt expires in 10 minutes.", 'nvoos-forge-bridge' ),
				$code
			)
		);

		return true;
	}

	/**
	 * Confirm an email code.
	 *
	 * @param int    $claim_id Claim id.
	 * @param string $email    Address.
	 * @param string $code     Submitted code.
	 * @return true|\WP_Error
	 */
	public static function confirm_email_code( int $claim_id, string $email, string $code ) {
		$bucket = 'nvoos_claim_email_' . $claim_id;
		$data   = get_transient( $bucket );

		if ( ! is_array( $data ) || strtolower( $email ) !== (string) $data['email'] ) {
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

		delete_transient( $bucket );

		return true;
	}

	/**
	 * Twilio Verify credentials, or null when unconfigured.
	 *
	 * @return string[]|null sid, token, service.
	 */
	private static function twilio(): ?array {
		$sid     = (string) get_option( 'nvoos_forge_bridge_twilio_sid', '' );
		$token   = (string) get_option( 'nvoos_forge_bridge_twilio_token', '' );
		$service = (string) get_option( 'nvoos_forge_bridge_twilio_verify_service', '' );

		if ( '' === $sid || '' === $token || '' === $service ) {
			return null;
		}

		return array( $sid, $token, $service );
	}

	/**
	 * Start a phone verification.
	 *
	 * @param int    $claim_id Claim id.
	 * @param string $phone    E.164 number.
	 * @return true|\WP_Error
	 */
	public static function request_phone_code( int $claim_id, string $phone ) {
		/**
		 * Skip the provider call in development.
		 *
		 * @param bool   $skip  Skip.
		 * @param int    $id    Claim id.
		 * @param string $phone Number.
		 */
		if ( apply_filters( 'nvoos_forge_bridge_claims_skip_phone_provider', false, $claim_id, $phone ) ) {
			return true;
		}

		$creds = self::twilio();

		if ( ! $creds ) {
			return new \WP_Error(
				'nvoos_claim_phone_unavailable',
				__( 'Phone verification is not configured on this site.', 'nvoos-forge-bridge' ),
				array( 'status' => 501 )
			);
		}

		list( $sid, $token, $service ) = $creds;

		$response = wp_remote_post(
			"https://verify.twilio.com/v2/Services/{$service}/Verifications",
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $sid . ':' . $token ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic credentials, not obfuscation.
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'    => array(
					'To'      => $phone,
					'Channel' => 'sms',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code < 200 || $code >= 300 ) {
			return new \WP_Error( 'nvoos_claim_phone_failed', __( 'The verification service refused that number.', 'nvoos-forge-bridge' ), array( 'status' => 502 ) );
		}

		return true;
	}

	/**
	 * Check a phone code.
	 *
	 * @param int    $claim_id Claim id.
	 * @param string $phone    Number.
	 * @param string $code     Submitted code.
	 * @return true|\WP_Error
	 */
	public static function confirm_phone_code( int $claim_id, string $phone, string $code ) {
		/**
		 * Pre-decide the provider result in development.
		 *
		 * @param bool|null $result Null calls the provider.
		 * @param int       $id     Claim id.
		 * @param string    $phone  Number.
		 * @param string    $code   Code.
		 */
		$override = apply_filters( 'nvoos_forge_bridge_claims_phone_result', null, $claim_id, $phone, $code );

		if ( null !== $override ) {
			return true === $override ? true : new \WP_Error( 'nvoos_claim_phone_wrong', __( 'That code is not correct.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$creds = self::twilio();

		if ( ! $creds ) {
			return new \WP_Error( 'nvoos_claim_phone_unavailable', __( 'Phone verification is not configured on this site.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
		}

		list( $sid, $token, $service ) = $creds;

		$response = wp_remote_post(
			"https://verify.twilio.com/v2/Services/{$service}/VerificationCheck",
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $sid . ':' . $token ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic credentials, not obfuscation.
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'    => array(
					'To'   => $phone,
					'Code' => $code,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || 'approved' !== ( $body['status'] ?? '' ) ) {
			return new \WP_Error( 'nvoos_claim_phone_wrong', __( 'That code is not correct.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Expected DNS token for a listing.
	 *
	 * @param string $listing_key Listing key.
	 * @return string
	 */
	public static function dns_token( string $listing_key ): string {
		return 'nvoos-verify=' . substr( hash( 'sha256', 'dns|' . $listing_key ), 0, 32 );
	}

	/**
	 * Check DNS control of the listing's domain.
	 *
	 * Tries the TXT record first, then the well-known file, because a TXT
	 * record cannot coexist with a CNAME at the same name.
	 *
	 * @param int $post_id Listing post id.
	 * @return true|\WP_Error
	 */
	public static function check_dns( int $post_id ) {
		$domain = self::listing_domain( $post_id );

		if ( '' === $domain ) {
			return new \WP_Error( 'nvoos_claim_no_domain', __( 'That listing has no website to verify against.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
		}

		$token = self::dns_token( Keys::get( $post_id ) );
		$host  = self::DNS_PREFIX . '.' . $domain;

		if ( function_exists( 'dns_get_record' ) ) {
			$records = @dns_get_record( $host, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			foreach ( (array) $records as $record ) {
				$text = is_array( $record ) ? implode( '', (array) ( $record['txt'] ?? array() ) ) : '';

				if ( false !== strpos( $text, $token ) ) {
					return true;
				}
			}
		}

		$response = wp_remote_get(
			'https://' . $domain . '/.well-known/nvoos-verify.txt',
			array(
				'timeout'    => 10,
				'user-agent' => 'nvoos-forge-bridge/' . NVOOS_FORGE_BRIDGE_VERSION,
			)
		);

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			if ( false !== strpos( (string) wp_remote_retrieve_body( $response ), $token ) ) {
				return true;
			}
		}

		return new \WP_Error(
			'nvoos_claim_dns_not_found',
			sprintf(
				/* translators: 1: hostname, 2: token. */
				__( 'No token found. Publish TXT %1$s with value %2$s, or serve /\.well-known/nvoos-verify.txt containing it.', 'nvoos-forge-bridge' ),
				$host,
				$token
			),
			array( 'status' => 422 )
		);
	}
}
