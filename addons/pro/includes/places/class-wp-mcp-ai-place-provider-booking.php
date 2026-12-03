<?php
/**
 * Booking.com provider.
 *
 * Booking.com has three partner surfaces and only one is relevant here:
 *
 *   Connectivity API  properties/PMS — manage YOUR listings. Not a directory.
 *   Demand API        approved travel sellers/affiliates — live availability +
 *                     commissionable bookings. Requires a partner agreement.
 *   Affiliate links   the always-available surface: a property URL with the
 *                     partner `aid` (and an optional `label`) appended.
 *
 * This provider implements the affiliate deep link for every site and leaves
 * the Demand API to approved partners through a filter. It never scrapes.
 *
 * @package WP_MCP_AI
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
 * Booking.com affiliate deep links (+ Demand API hand-off).
 */
class WP_MCP_AI_Place_Provider_Booking extends WP_MCP_AI_Place_Provider {

	/**
	 * Provider id.
	 *
	 * @return string
	 */
	public static function id() {
		return 'booking';
	}

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Booking.com', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Affiliate id (`aid`).
	 *
	 * @return string
	 */
	public static function affiliate_id() {
		return trim( (string) self::setting( 'booking_affiliate_id', '' ) );
	}

	/**
	 * Label prefix, so a site can attribute clicks by placement.
	 *
	 * @return string
	 */
	public static function label_prefix() {
		return trim( (string) self::setting( 'booking_label', '' ) );
	}

	/**
	 * Preferred currency.
	 *
	 * @return string
	 */
	public static function currency() {
		$currency = strtoupper( trim( (string) self::setting( 'booking_currency', '' ) ) );
		return preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : '';
	}

	/**
	 * Preferred language.
	 *
	 * @return string
	 */
	public static function language() {
		$language = trim( (string) self::setting( 'booking_language', '' ) );
		return preg_match( '/^[a-z]{2}(?:-[a-z]{2})?$/i', $language ) ? $language : '';
	}

	/**
	 * Whether an affiliate id is configured.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::affiliate_id();
	}

	/**
	 * Whether a Demand API credential is present.
	 *
	 * The credential is provisioned by a partner agreement; this only reports
	 * that the operator says one exists.
	 *
	 * @return bool
	 */
	public static function is_demand_configured() {
		return '' !== trim( (string) self::setting( 'booking_demand_api_key', '' ) );
	}

	/**
	 * Parse a Booking.com property URL or numeric hotel id.
	 *
	 * @param string $value URL or id.
	 * @return array{url:string,hotel_id:string}
	 */
	public static function parse( $value ) {
		$value = trim( (string) $value );
		$out   = array(
			'url'      => '',
			'hotel_id' => '',
		);
		if ( '' === $value ) {
			return $out;
		}
		if ( ctype_digit( $value ) ) {
			$out['hotel_id'] = $value;
			return $out;
		}
		$url = self::clean_url( $value );
		if ( '' === $url ) {
			return $out;
		}
		$out['url'] = $url;
		if ( preg_match( '~/hotel/[^/?#]+/([^/?#]+)\.html~i', $url, $matches ) ) {
			$out['hotel_id'] = sanitize_text_field( $matches[1] );
		}
		return $out;
	}

	/**
	 * Build an affiliate deep link.
	 *
	 * @param string $url_or_id Property URL (preferred) or numeric id.
	 * @param string $label     Click label.
	 * @param array  $args      Optional checkin/checkout/adults/rooms.
	 * @return string
	 */
	public static function deep_link( $url_or_id, $label = '', array $args = array() ) {
		$parsed = self::parse( $url_or_id );
		$url    = $parsed['url'];

		// A numeric id alone has no country/slug; build the search URL.
		if ( '' === $url && '' !== $parsed['hotel_id'] ) {
			$url = 'https://www.booking.com/searchresults.html?ss=' . rawurlencode( $parsed['hotel_id'] );
		}
		if ( '' === $url ) {
			return '';
		}

		$params = array();
		if ( self::affiliate_id() ) {
			$params['aid'] = self::affiliate_id();
		}
		if ( '' !== $label ) {
			$params['label'] = self::label_prefix() ? self::label_prefix() . '-' . $label : $label;
		}
		if ( ! empty( $args['checkin'] ) ) {
			$params['checkin'] = sanitize_text_field( $args['checkin'] );
		}
		if ( ! empty( $args['checkout'] ) ) {
			$params['checkout'] = sanitize_text_field( $args['checkout'] );
		}
		if ( ! empty( $args['adults'] ) ) {
			$params['group_adults'] = absint( $args['adults'] );
		}
		if ( ! empty( $args['rooms'] ) ) {
			$params['no_rooms'] = absint( $args['rooms'] );
		}
		if ( self::currency() ) {
			$params['selected_currency'] = self::currency();
		}
		if ( self::language() ) {
			$params['lang'] = self::language();
		}

		return self::add_query_args( $url, $params );
	}

	/**
	 * Outbound links for a place.
	 *
	 * @param int $place_id Place id.
	 * @return array[]
	 */
	public static function links( $place_id ) {
		$url = self::meta_string( $place_id, '_place_booking' );
		if ( '' === $url ) {
			$details = get_post_meta( absint( $place_id ), '_place_details', true );
			if ( is_array( $details ) && ! empty( $details['bookingUrl'] ) ) {
				$url = (string) $details['bookingUrl'];
			}
		}
		$deep = self::deep_link( $url, 'place-' . absint( $place_id ) );
		if ( '' === $deep ) {
			$hotel_id = self::meta_string( $place_id, '_place_booking_hotel_id' );
			$deep     = self::deep_link( $hotel_id, 'place-' . absint( $place_id ) );
		}
		if ( '' === $deep ) {
			return array();
		}

		return array(
			self::link(
				'booking',
				__( 'Check availability on Booking.com', 'mcp-ai-wpoos-pro' ),
				$deep,
				'booking',
				self::is_configured()
			),
		);
	}

	/**
	 * Store the property URL/id.
	 *
	 * @param int    $place_id Place id.
	 * @param string $value    URL or numeric id.
	 * @param bool   $dry_run  Preview only.
	 * @return array|WP_Error
	 */
	public static function sync( $place_id, $value, $dry_run = false ) {
		$place_id = absint( $place_id );
		if ( ! $place_id ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_place', __( 'A place id is required.', 'mcp-ai-wpoos-pro' ) );
		}
		$parsed = self::parse( $value );
		if ( '' === $parsed['url'] && '' === $parsed['hotel_id'] ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_value', __( 'Provide a Booking.com property URL.', 'mcp-ai-wpoos-pro' ) );
		}

		$result = array(
			'provider' => 'booking',
			'place_id' => $place_id,
			'url'      => $parsed['url'],
			'hotel_id' => $parsed['hotel_id'],
			'dry_run'  => (bool) $dry_run,
			'stored'   => array(),
		);
		if ( $dry_run ) {
			return $result;
		}

		if ( $parsed['url'] ) {
			update_post_meta( $place_id, '_place_booking', esc_url_raw( $parsed['url'] ) );
			$result['stored'][] = '_place_booking';
		}
		if ( $parsed['hotel_id'] ) {
			update_post_meta( $place_id, '_place_booking_hotel_id', sanitize_text_field( $parsed['hotel_id'] ) );
			$result['stored'][] = '_place_booking_hotel_id';
		}

		self::record_sync( $place_id, 'booking', 'ok' );
		return $result;
	}

	/**
	 * Demand API availability hand-off.
	 *
	 * The endpoint and credentials are governed by the partner agreement, so
	 * the toolkit delegates the call to a filter instead of hardcoding an
	 * endpoint that may not match the agreed version.
	 *
	 * @param string $hotel_id Hotel id.
	 * @param array  $args     checkin/checkout/currency/adults/rooms.
	 * @return array|WP_Error
	 */
	public static function availability( $hotel_id, array $args = array() ) {
		if ( ! self::is_demand_configured() ) {
			return new WP_Error(
				'wp_mcp_ai_place_provider_unconfigured',
				__( 'Booking.com Demand API requires an approved partner credential. Configure booking_demand_api_key or use the affiliate deep link.', 'mcp-ai-wpoos-pro' )
			);
		}

		/**
		 * Supply Booking.com Demand API availability from the partner integration.
		 *
		 * @param array|null $availability Null by default.
		 * @param string     $hotel_id     Hotel id.
		 * @param array      $args         Search args.
		 */
		$availability = apply_filters( 'wp_mcp_ai_place_booking_availability', null, (string) $hotel_id, $args );
		if ( null === $availability ) {
			return new WP_Error(
				'wp_mcp_ai_place_provider_demand',
				__( 'No Demand API handler is attached. The affiliate deep link remains available.', 'mcp-ai-wpoos-pro' )
			);
		}
		return $availability;
	}

	/**
	 * Merge a sync record into `_place_provider_sync`.
	 *
	 * @param int    $place_id Place id.
	 * @param string $provider Provider id.
	 * @param string $status   Status.
	 * @return void
	 */
	protected static function record_sync( $place_id, $provider, $status ) {
		$sync              = get_post_meta( $place_id, '_place_provider_sync', true );
		$sync              = is_array( $sync ) ? $sync : array();
		$sync[ $provider ] = array(
			'status'   => $status,
			'syncedAt' => gmdate( 'c' ),
		);
		update_post_meta( $place_id, '_place_provider_sync', $sync );
	}
}
