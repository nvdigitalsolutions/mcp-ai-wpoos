<?php
/**
 * Uber Eats provider.
 *
 * Uber Eats developer access is MERCHANT-side: the Marketplace APIs manage
 * stores, menus and orders for approved restaurant/retail partners, and no
 * consumer-ordering API is documented. A directory therefore integrates with
 * Uber Eats the same way a visitor does: a store deep link.
 *
 *   web   https://www.ubereats.com/store/<slug>/<STORE_UUID>
 *   app   ubereats://store/browse?client_id=eats&storeUUID=<STORE_UUID>
 *
 * Affiliate/tracking parameters are configurable because program availability
 * varies by market; the provider appends them only when configured.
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
 * Uber Eats store deep links.
 */
class WP_MCP_AI_Place_Provider_Ubereats extends WP_MCP_AI_Place_Provider {

	/**
	 * Provider id.
	 *
	 * @return string
	 */
	public static function id() {
		return 'ubereats';
	}

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Uber Eats', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Affiliate / tracking id.
	 *
	 * @return string
	 */
	public static function affiliate_id() {
		return trim( (string) self::setting( 'ubereats_affiliate_id', '' ) );
	}

	/**
	 * Query parameter carrying the tracking id (market-dependent).
	 *
	 * @return string
	 */
	public static function affiliate_param() {
		$param = trim( (string) self::setting( 'ubereats_affiliate_param', '' ) );
		return preg_match( '/^[a-z0-9_]+$/i', $param ) ? $param : '';
	}

	/**
	 * Network-issued deeplink base (Impact-style).
	 *
	 * Uber Eats affiliate links are created in the network dashboard; the store
	 * URL travels as the `u` parameter. This is the only reliable way to
	 * attribute a click when the programme runs through a network.
	 *
	 * @return string
	 */
	public static function tracking_url() {
		return self::clean_url( (string) self::setting( 'ubereats_tracking_url', '' ) );
	}

	/**
	 * Whether a tracking id is configured.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::affiliate_id() || self::is_absolute_http_url( self::tracking_url() );
	}

	/**
	 * Parse a store URL or UUID.
	 *
	 * @param string $value URL or UUID.
	 * @return array{url:string,store_id:string}
	 */
	public static function parse( $value ) {
		$value = trim( (string) $value );
		$out   = array(
			'url'      => '',
			'store_id' => '',
		);
		if ( '' === $value ) {
			return $out;
		}

		// A bare UUID / numeric id.
		if ( preg_match( '/^[0-9a-f-]{16,}$/i', $value ) || ctype_digit( $value ) ) {
			$out['store_id'] = $value;
			return $out;
		}

		$url = self::clean_url( $value );
		if ( '' === $url ) {
			return $out;
		}
		$out['url'] = $url;
		// /store/<slug>/<uuid> or /store/<uuid>.
		if ( preg_match( '~/store/(?:[^/?#]+/)?([0-9a-f-]{16,}|[0-9]{4,})(?:[/?#]|$)~i', $url, $matches ) ) {
			$out['store_id'] = $matches[1];
		}
		return $out;
	}

	/**
	 * Build a store deep link.
	 *
	 * @param string $url_or_id Store URL or UUID.
	 * @param bool   $app       Return the app scheme instead of the web URL.
	 * @return string
	 */
	public static function deep_link( $url_or_id, $app = false ) {
		$parsed = self::parse( $url_or_id );

		if ( $app && '' !== $parsed['store_id'] ) {
			return 'ubereats://store/browse?client_id=eats&storeUUID=' . rawurlencode( $parsed['store_id'] );
		}

		$url = $parsed['url'];
		if ( '' === $url && '' !== $parsed['store_id'] ) {
			$url = 'https://www.ubereats.com/store/' . rawurlencode( $parsed['store_id'] );
		}
		if ( '' === $url ) {
			return '';
		}

		$tracking_url = self::tracking_url();
		if ( self::is_absolute_http_url( $tracking_url ) ) {
			return self::add_query_args( $tracking_url, array( 'u' => $url ) );
		}

		if ( self::affiliate_id() && self::affiliate_param() ) {
			$url = self::add_query_args( $url, array( self::affiliate_param() => self::affiliate_id() ) );
		}

		return $url;
	}

	/**
	 * Outbound links for a place.
	 *
	 * @param int $place_id Place id.
	 * @return array[]
	 */
	public static function links( $place_id ) {
		$url = self::meta_string( $place_id, '_place_ubereats' );
		if ( '' === $url ) {
			$url = self::meta_string( $place_id, '_place_ubereats_store_id' );
		}
		$deep = self::deep_link( $url );
		if ( '' === $deep ) {
			return array();
		}

		// A bare id/param pair is analytics-only: the network does not attribute
		// it as a commissionable click, so only a network tracking URL is
		// monetised. `is_configured()` still reports the pair as configured.
		$monetised = self::is_absolute_http_url( self::tracking_url() );

		return array(
			self::link(
				'ubereats',
				__( 'Order on Uber Eats', 'mcp-ai-wpoos-pro' ),
				$deep,
				'ordering',
				$monetised
			),
		);
	}

	/**
	 * Store the store URL/UUID.
	 *
	 * @param int    $place_id Place id.
	 * @param string $value    URL or UUID.
	 * @param bool   $dry_run  Preview only.
	 * @return array|WP_Error
	 */
	public static function sync( $place_id, $value, $dry_run = false ) {
		$place_id = absint( $place_id );
		if ( ! $place_id ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_place', __( 'A place id is required.', 'mcp-ai-wpoos-pro' ) );
		}
		$parsed = self::parse( $value );
		if ( '' === $parsed['url'] && '' === $parsed['store_id'] ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_value', __( 'Provide an Uber Eats store URL or UUID.', 'mcp-ai-wpoos-pro' ) );
		}

		$result = array(
			'provider' => 'ubereats',
			'place_id' => $place_id,
			'url'      => $parsed['url'],
			'store_id' => $parsed['store_id'],
			'dry_run'  => (bool) $dry_run,
			'stored'   => array(),
		);
		if ( $dry_run ) {
			return $result;
		}

		if ( $parsed['url'] ) {
			update_post_meta( $place_id, '_place_ubereats', esc_url_raw( $parsed['url'] ) );
			$result['stored'][] = '_place_ubereats';
		}
		if ( $parsed['store_id'] ) {
			update_post_meta( $place_id, '_place_ubereats_store_id', sanitize_text_field( $parsed['store_id'] ) );
			$result['stored'][] = '_place_ubereats_store_id';
		}

		self::record_sync( $place_id, 'ubereats', 'ok' );
		return $result;
	}
}
