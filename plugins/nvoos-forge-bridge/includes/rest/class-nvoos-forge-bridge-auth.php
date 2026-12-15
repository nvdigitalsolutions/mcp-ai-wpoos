<?php
/**
 * REST — passwordless owner sign-in.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Rest;

use NvoosForgeBridge\Claims\Audit;
use NvoosForgeBridge\Claims\Capabilities;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Session;
use NvoosForgeBridge\Claims\Throttle;
use NvoosForgeBridge\Claims\Tokens;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * /auth/* — request a code, exchange it, end the session.
 *
 * The bridge never mints an Application Password and never returns a JWT. The
 * exchange hands back a 60-second assertion (proves the code holder is the
 * caller) and an opaque portal token (the BFF's session). See D2/D6 in the
 * implementation plan.
 */
class Auth extends Claim_Base {

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/auth/request-code',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'request_code' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/auth/exchange',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'exchange' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
					'code'  => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/auth/logout',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'logout' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);

		register_rest_route(
			self::NS,
			'/auth/me',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'me' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);
	}

	/**
	 * Always 202 — a 404 for unknown addresses is an account oracle.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function request_code( \WP_REST_Request $request ) {
		$email = (string) $request->get_param( 'email' );
		$ip    = $this->client_ip( $request );

		$retry = Throttle::hit( 'code-ip|' . $ip, 12 );
		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		$retry = Throttle::hit( 'code-email|' . strtolower( $email ), 3 );
		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		$result = Session::request_code( $email );

		if ( is_wp_error( $result ) && 'nvoos_claim_bad_email' === $result->get_error_code() ) {
			return $result;
		}

		return new \WP_REST_Response( array( 'status' => 'sent' ), 202 );
	}

	/**
	 * Consume a code; return the assertion and the portal token.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function exchange( \WP_REST_Request $request ) {
		$email = (string) $request->get_param( 'email' );
		$code  = (string) $request->get_param( 'code' );
		$ip    = $this->client_ip( $request );

		$retry = Throttle::hit( 'exchange-ip|' . $ip, 20 );
		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		$result = Session::exchange( $email, $code );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$user_id = (int) ( $result['user']['id'] ?? 0 );
		$portal  = Tokens::mint( $user_id );

		if ( is_wp_error( $portal ) ) {
			return $portal;
		}

		Throttle::clear( 'code-email|' . strtolower( $email ) );

		return new \WP_REST_Response(
			array(
				'assertion' => (string) $result['assertion'],
				'expiresIn' => (int) $result['expiresIn'],
				'portal'    => array(
					'token'     => (string) $portal['token'],
					'expiresAt' => (string) $portal['expiresAt'],
				),
				'user'      => $result['user'],
			),
			200
		);
	}

	/**
	 * End every session in this family.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function logout( \WP_REST_Request $request ) {
		$session = $this->session( $request );

		if ( is_wp_error( $session ) ) {
			return $session;
		}

		Tokens::revoke_family( (string) $session['family'] );

		Audit::record( 0, '', (int) $session['user_id'], 'session_revoked' );

		return new \WP_REST_Response( array( 'status' => 'signed_out' ), 200 );
	}

	/**
	 * Who the token belongs to, and what they may do.
	 *
	 * Capabilities are derived now, not remembered from sign-in.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function me( \WP_REST_Request $request ) {
		$session = $this->session( $request );

		if ( is_wp_error( $session ) ) {
			return $session;
		}

		$user_id = (int) $session['user_id'];
		$user    = get_user_by( 'id', $user_id );

		if ( ! $user ) {
			return new \WP_Error( 'nvoos_claim_session_invalid', __( 'Not signed in.', 'nvoos-forge-bridge' ), array( 'status' => 401 ) );
		}

		$claims = array();

		foreach ( Repository::for_user( $user_id ) as $claim ) {
			$key     = (string) $claim['listing_key'];
			$summary = $this->summary( $key );

			if ( ! $summary ) {
				continue;
			}

			$claim['listing']      = $summary;
			$claim['capabilities'] = $this->abilities( $user_id, $key );
			$claims[]              = $claim;
		}

		return new \WP_REST_Response(
			array(
				'user'    => array(
					'id'    => $user_id,
					'name'  => $user->display_name,
					'email' => $user->user_email,
				),
				'claims'  => $claims,
				'isAdmin' => Capabilities::can_resolve( $user_id ),
			),
			200
		);
	}

	/**
	 * The ability map for one listing.
	 *
	 * @param int    $user_id User id.
	 * @param string $key     Listing key.
	 * @return array<string,bool>
	 */
	private function abilities( int $user_id, string $key ): array {
		$out = array();

		foreach ( array( Capabilities::VIEW, Capabilities::EDIT_LIVE, Capabilities::EDIT_REVIEW, Capabilities::MANAGE_TEAM, Capabilities::TRANSFER, Capabilities::RESOLVE ) as $ability ) {
			$out[ $ability ] = Capabilities::can( $user_id, $key, $ability );
		}

		return $out;
	}
}
