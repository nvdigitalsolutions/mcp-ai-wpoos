<?php
/**
 * Public reservation REST contract — `nvoos-booking/v1`.
 *
 * Three routes:
 *   GET  /availability                read-only seatable times (no guest data)
 *   POST /reservations                request-first intake (pending)
 *   POST /reservations/{id}/cancel    HMAC-token cancellation
 *
 * The public surface is deliberate (guests are anonymous). Compensating
 * controls live in the handlers: per-IP rate limiting, a honeypot, required
 * consent, field caps in the service, idempotency, and a signed expiring
 * cancellation token. There is no guest enumeration and no capacity leakage.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Calendar_Booking_Toolkit
 * @since 1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller for the public booking contract.
 */
class WP_MCP_AI_Booking_REST_Controller {

	const NAMESPACE_V1 = 'nvoos-booking/v1';

	/**
	 * Hook registration.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_availability' ),
				// Public read: slots only, never guest data.
				'permission_callback' => '__return_true',
				'args'                => array(
					'date'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'party_size' => array(
						'type'    => 'integer',
						'default' => 2,
					),
					'venue'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/holds',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_hold' ),
				// Guests are anonymous; the handler limits per IP and caps active
				// holds, so a hold cannot be used to exhaust a service.
				'permission_callback' => '__return_true',
				'args'                => array(
					'date'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'slot'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'party_size' => array(
						'required' => true,
						'type'     => 'integer',
					),
					'venue'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					// Honeypot: must be empty.
					'website'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/reservations',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_reservation' ),
				// Guests are anonymous; the handler is the gate (rate limit,
				// honeypot, consent, service validation).
				'permission_callback' => '__return_true',
				'args'                => array(
					'date'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'slot'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'party_size' => array(
						'required' => true,
						'type'     => 'integer',
					),
					'name'       => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'email'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
					'phone'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'notes'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'occasion'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'venue'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'consent'    => array(
						'required' => true,
						'type'     => 'boolean',
					),
					'hold_key'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'hold_token' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					// Honeypot: must be empty; a human never sees this field.
					'website'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/reservations/(?P<id>\d+)/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'cancel_reservation' ),
				// The signed token is the proof.
				'permission_callback' => '__return_true',
				'args'                => array(
					'token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * GET /availability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_availability( WP_REST_Request $request ) {
		if ( ! self::allow( 'availability', 120, 60 ) ) {
			return new WP_Error( 'rate_limited', __( 'Too many requests. Please try again shortly.', 'mcp-ai-wpoos-pro' ), array( 'status' => 429 ) );
		}

		$result = WP_MCP_AI_Reservation_Service::availability(
			$request->get_param( 'date' ),
			(int) $request->get_param( 'party_size' ),
			(string) $request->get_param( 'venue' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /holds.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_hold( WP_REST_Request $request ) {
		if ( ! self::allow( 'hold', 10, 600 ) ) {
			return new WP_Error( 'rate_limited', __( 'Too many reservation attempts. Please try again later.', 'mcp-ai-wpoos-pro' ), array( 'status' => 429 ) );
		}
		if ( '' !== (string) $request->get_param( 'website' ) ) {
			return new WP_Error( 'invalid_request', __( 'The reservation could not be processed.', 'mcp-ai-wpoos-pro' ), array( 'status' => 400 ) );
		}

		$date       = (string) $request->get_param( 'date' );
		$slot       = (string) $request->get_param( 'slot' );
		$party_size = (int) $request->get_param( 'party_size' );
		$venue      = (string) $request->get_param( 'venue' );
		$ip_hash    = self::ip_hash();

		// The slot must be seatable for this party right now.
		$availability = WP_MCP_AI_Reservation_Service::availability( $date, $party_size, $venue );
		if ( is_wp_error( $availability ) ) {
			return $availability;
		}
		if ( ! in_array( $slot, $availability['slots'], true ) ) {
			return new WP_Error( 'slot_full', __( 'That time is no longer available. Please choose another.', 'mcp-ai-wpoos-pro' ), array( 'status' => 409 ) );
		}

		if ( '' !== $ip_hash && WP_MCP_AI_Reservation_DB::active_holds_for_ip( $ip_hash ) >= 3 ) {
			return new WP_Error( 'too_many_holds', __( 'You already have a reservation in progress. Please complete or wait for it to expire.', 'mcp-ai-wpoos-pro' ), array( 'status' => 429 ) );
		}

		$hold = WP_MCP_AI_Reservation_DB::hold(
			array(
				'venue'       => $availability['venue'],
				'date'        => $availability['date'],
				'slot'        => $slot,
				'party_size'  => $party_size,
				'capacity'    => WP_MCP_AI_Reservation_Service::slot_capacity(),
				'ttl_minutes' => WP_MCP_AI_Reservation_Service::hold_minutes(),
				'ip_hash'     => $ip_hash,
			)
		);
		if ( is_wp_error( $hold ) ) {
			return $hold;
		}

		return new WP_REST_Response(
			array(
				'holdKey'   => $hold['hold_key'],
				'holdToken' => $hold['hold_token'],
				'expiresAt' => $hold['expires_at'],
				'date'      => $availability['date'],
				'slot'      => $slot,
				'partySize' => $party_size,
				'timezone'  => $availability['timezone'],
			),
			201
		);
	}

	/**
	 * POST /reservations.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_reservation( WP_REST_Request $request ) {
		if ( ! self::allow( 'create', 5, 600 ) ) {
			return new WP_Error( 'rate_limited', __( 'Too many reservation requests. Please try again later.', 'mcp-ai-wpoos-pro' ), array( 'status' => 429 ) );
		}

		// Honeypot: silently reject a filled field (bots fill every input).
		if ( '' !== (string) $request->get_param( 'website' ) ) {
			return new WP_Error( 'invalid_request', __( 'The reservation could not be processed.', 'mcp-ai-wpoos-pro' ), array( 'status' => 400 ) );
		}

		$idempotency = (string) $request->get_header( 'Idempotency-Key' );

		$result = WP_MCP_AI_Reservation_Service::create(
			array(
				'date'            => (string) $request->get_param( 'date' ),
				'slot'            => (string) $request->get_param( 'slot' ),
				'party_size'      => (int) $request->get_param( 'party_size' ),
				'name'            => (string) $request->get_param( 'name' ),
				'email'           => (string) $request->get_param( 'email' ),
				'phone'           => (string) $request->get_param( 'phone' ),
				'notes'           => (string) $request->get_param( 'notes' ),
				'occasion'        => (string) $request->get_param( 'occasion' ),
				'venue'           => (string) $request->get_param( 'venue' ),
				'consent'         => (bool) $request->get_param( 'consent' ),
				'source'          => 'rest',
				'idempotency_key' => $idempotency,
				'hold_key'        => (string) $request->get_param( 'hold_key' ),
				'hold_token'      => (string) $request->get_param( 'hold_token' ),
				'ip_hash'         => self::ip_hash(),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 201 );
	}

	/**
	 * POST /reservations/{id}/cancel.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cancel_reservation( WP_REST_Request $request ) {
		if ( ! self::allow( 'cancel', 20, 600 ) ) {
			return new WP_Error( 'rate_limited', __( 'Too many requests. Please try again shortly.', 'mcp-ai-wpoos-pro' ), array( 'status' => 429 ) );
		}

		$result = WP_MCP_AI_Reservation_Service::cancel(
			(int) $request->get_param( 'id' ),
			(string) $request->get_param( 'token' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Hash the caller IP (no raw address is stored).
	 *
	 * @return string
	 */
	protected static function ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return '' === $ip ? '' : hash( 'sha256', $ip . wp_salt( 'auth' ) );
	}

	/**
	 * Per-IP leaky counter (fixed window). The transient key hashes the IP,
	 * so no raw address is stored.
	 *
	 * @param string $bucket   Bucket name.
	 * @param int    $limit    Allowed requests.
	 * @param int    $window   Window seconds.
	 * @return bool True when allowed.
	 */
	protected static function allow( $bucket, $limit, $window ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $ip ) {
			return true;
		}

		/**
		 * Filter the per-IP booking rate limit.
		 *
		 * @param array  $limit  {limit, window}.
		 * @param string $bucket Bucket name.
		 */
		$config = apply_filters(
			'wp_mcp_ai_reservation_rate_limit',
			array(
				'limit'  => $limit,
				'window' => $window,
			),
			$bucket
		);
		$limit  = max( 1, (int) $config['limit'] );
		$window = max( 1, (int) $config['window'] );

		$key     = 'wp_mcp_ai_booking_rl_' . $bucket . '_' . md5( $ip );
		$current = get_transient( $key );
		if ( false === $current ) {
			set_transient( $key, 1, $window );
			return true;
		}
		if ( (int) $current >= $limit ) {
			return false;
		}
		set_transient( $key, (int) $current + 1, $window );
		return true;
	}
}
