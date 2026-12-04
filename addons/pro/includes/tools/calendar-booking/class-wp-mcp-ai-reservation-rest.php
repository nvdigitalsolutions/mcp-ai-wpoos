<?php
/**
 * Public availability read for forged sites.
 *
 * One read-only route: GET /nvoos-forge/v1/availability (Proposal 163 P1 /
 * Proposal 183). Two modes:
 *
 *   mode=reservation  date, partySize, venue -> open slots from the reservation
 *                     service. Never returns covers, guest data or table ids.
 *   mode=eca          activity (id or slug) -> capacity summary for an ECA:
 *                     max, enrolled count, remaining and full/waitlist. Never
 *                     returns student or enrollment records.
 *
 * The forged site consumes it directly (the site MCP's `eca_availability` tool
 * points at it via NVOOS_ECA_AVAILABILITY_URL); the calendar booking form uses
 * the reservation mode. Both are public reads, so the permission callback is
 * `__return_true`; the response is aggregate-only by construction.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Calendar_Booking_Toolkit
 * @since   1.0.0
 * @author  NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public availability REST route.
 */
class WP_MCP_AI_Reservation_REST {

	const NS = 'nvoos-forge/v1';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the route.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_availability' ),
				// Public read: the payload is aggregate-only. See the class docblock.
				'permission_callback' => '__return_true',
				'args'                => array(
					'mode'      => array(
						'type'    => 'string',
						'enum'    => array( 'reservation', 'eca' ),
						'default' => 'reservation',
					),
					'date'      => array(
						'type'   => 'string',
						'format' => 'date',
					),
					'partySize' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 20,
						'default' => 2,
					),
					'venue'     => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'activity'  => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Dispatch by mode.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_availability( WP_REST_Request $request ) {
		if ( 'eca' === $request->get_param( 'mode' ) ) {
			return self::eca_availability( $request );
		}

		return self::reservation_availability( $request );
	}

	/**
	 * Reservation slots for a date and party size.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function reservation_availability( WP_REST_Request $request ) {
		$date = $request->get_param( 'date' );
		if ( ! is_string( $date ) || '' === $date ) {
			return new WP_Error(
				'missing_date',
				__( 'The date parameter is required (YYYY-MM-DD).', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 400 )
			);
		}

		$result = WP_MCP_AI_Reservation_Service::availability(
			$date,
			(int) $request->get_param( 'partySize' ),
			(string) $request->get_param( 'venue' )
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		$response = rest_ensure_response(
			array_merge(
				array( 'mode' => 'reservation' ),
				$result,
				array( 'generatedAt' => gmdate( 'c' ) )
			)
		);
		// Public availability changes at human speed; a short shared cache keeps
		// the endpoint cheap under a launch-day burst.
		$response->header( 'Cache-Control', 'public, max-age=30, s-maxage=30' );

		return $response;
	}

	/**
	 * ECA capacity summary for one activity.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function eca_availability( WP_REST_Request $request ) {
		$activity = $request->get_param( 'activity' );
		if ( ! is_string( $activity ) || '' === $activity ) {
			return new WP_Error(
				'missing_activity',
				__( 'The activity parameter is required (id or slug).', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 400 )
			);
		}

		$post = self::resolve_eca( $activity );
		if ( ! $post ) {
			return new WP_Error(
				'eca_not_found',
				__( 'No published ECA matches that id or slug.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 404 )
			);
		}

		$max      = absint( get_post_meta( $post->ID, '_eca_max_students', true ) );
		$enrolled = absint( get_post_meta( $post->ID, '_eca_current_enrollment', true ) );
		$full     = $max > 0 && $enrolled >= $max;
		$date     = $request->get_param( 'date' );

		$response = rest_ensure_response(
			array(
				'mode'        => 'eca',
				'date'        => is_string( $date ) && '' !== $date ? $date : null,
				'activity'    => array(
					'id'    => (int) $post->ID,
					'slug'  => (string) $post->post_name,
					'title' => wp_strip_all_tags( get_the_title( $post ) ),
				),
				'maxStudents' => $max,
				'enrolled'    => $enrolled,
				'remaining'   => $max > 0 ? max( 0, $max - $enrolled ) : null,
				'full'        => $full,
				'waitlist'    => $full,
				'generatedAt' => gmdate( 'c' ),
			)
		);
		$response->header( 'Cache-Control', 'public, max-age=30, s-maxage=30' );

		return $response;
	}

	/**
	 * Resolve an ECA by numeric id or slug.
	 *
	 * @param string $activity Id or slug.
	 * @return WP_Post|null
	 */
	private static function resolve_eca( $activity ) {
		if ( ctype_digit( (string) $activity ) ) {
			$post = get_post( absint( $activity ) );

			return ( $post && 'mcp_ai_eca' === $post->post_type && 'publish' === $post->post_status ) ? $post : null;
		}

		$matches = get_posts(
			array(
				'name'           => sanitize_title( $activity ),
				'post_type'      => 'mcp_ai_eca',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);

		return $matches ? $matches[0] : null;
	}
}
