<?php
/**
 * Shared plumbing for the claim controllers.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Rest;

use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Tokens;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Session resolution, listing lookup and uniform errors.
 *
 * Every controller under /auth, /claims and /listings derives the caller from
 * a portal token, never from a payload. Capabilities are re-derived per call by
 * Capabilities::can(), so a token is only ever an identity — never an
 * authorisation snapshot.
 */
abstract class Claim_Base extends \WP_REST_Controller {

	/**
	 * REST namespace.
	 */
	protected const NS = 'nvoos-forge/v1';

	/**
	 * Post types a listing key may resolve to.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		/**
		 * Filter the post types that count as claimable listings.
		 *
		 * @param string[] $types Post types.
		 */
		$types = (array) apply_filters(
			'nvoos_forge_bridge_claim_post_types',
			array( 'mcp_ai_place', 'listings', 'places' )
		);

		return array_values( array_filter( array_map( 'strval', $types ) ) );
	}

	/**
	 * A listing post, or null.
	 *
	 * @param string $listing_key Key.
	 * @return \WP_Post|null
	 */
	protected function listing( string $listing_key ): ?\WP_Post {
		$post_id = Keys::post_id( $listing_key );

		if ( ! $post_id ) {
			return null;
		}

		$post = get_post( $post_id );

		if ( ! $post || ! in_array( (string) $post->post_type, self::post_types(), true ) ) {
			return null;
		}

		return $post;
	}

	/**
	 * The Bearer token on a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string
	 */
	protected function bearer( \WP_REST_Request $request ): string {
		$header = (string) $request->get_header( 'authorization' );

		if ( '' !== $header && 0 === stripos( $header, 'bearer ' ) ) {
			return trim( substr( $header, 7 ) );
		}

		return trim( (string) $request->get_header( 'x-nvoos-claim' ) );
	}

	/**
	 * The session behind a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error user_id, family, id.
	 */
	protected function session( \WP_REST_Request $request ) {
		return Tokens::verify( $this->bearer( $request ) );
	}

	/**
	 * The caller's id, or 0 for an anonymous request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int
	 */
	protected function caller( \WP_REST_Request $request ): int {
		$session = $this->session( $request );

		return is_wp_error( $session ) ? 0 : (int) $session['user_id'];
	}

	/**
	 * Permission callback: a portal session is required.
	 *
	 * Deliberately not `is_user_logged_in()`+cookie. A wp-admin cookie would
	 * work on the CMS origin only, and the account surface lives on the public
	 * origin, so the token is the portable answer. The build credential is
	 * rejected here by construction: it is not a portal token.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function require_session( \WP_REST_Request $request ) {
		$session = $this->session( $request );

		if ( is_wp_error( $session ) ) {
			return $session;
		}

		return true;
	}

	/**
	 * 429 with Retry-After.
	 *
	 * @param int $retry_after Seconds.
	 * @return \WP_Error
	 */
	protected function throttled( int $retry_after ): \WP_Error {
		$error = new \WP_Error(
			'nvoos_claim_rate_limited',
			__( 'Too many attempts. Please wait and try again.', 'nvoos-forge-bridge' ),
			array(
				'status'      => 429,
				'retry_after' => $retry_after,
			)
		);

		return $error;
	}

	/**
	 * The client IP, for hashed audit and rate limiting only.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string
	 */
	protected function client_ip( \WP_REST_Request $request ): string {
		$ip = (string) $request->get_header( 'x-forwarded-for' );

		if ( '' !== $ip ) {
			$first = explode( ',', $ip );
			$ip    = trim( (string) $first[0] );
		}

		if ( '' === $ip && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) );
		}

		return (string) filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * A listing summary for account screens.
	 *
	 * @param string $listing_key Key.
	 * @return array|null
	 */
	protected function summary( string $listing_key ): ?array {
		$post = $this->listing( $listing_key );

		if ( ! $post ) {
			return null;
		}

		return array(
			'key'     => $listing_key,
			'id'      => (int) $post->ID,
			'title'   => get_the_title( $post ),
			'slug'    => (string) $post->post_name,
			'status'  => (string) $post->post_status,
			'address' => (string) get_post_meta( $post->ID, 'listing-address', true ),
			'thumb'   => (string) get_the_post_thumbnail_url( $post, 'medium' ),
		);
	}
}
