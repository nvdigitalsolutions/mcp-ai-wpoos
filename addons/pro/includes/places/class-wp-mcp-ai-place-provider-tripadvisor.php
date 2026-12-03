<?php
/**
 * Tripadvisor provider.
 *
 * The Content API is licensed content, not a public data feed. The rules that
 * shape this class:
 *
 *   - Attribution is mandatory (marks + a link back) whenever content is
 *     displayed.
 *   - Every display must be NON-INDEXABLE and closed to crawlers. A static
 *     forged page therefore CANNOT render Tripadvisor content.
 *   - Content may only be cached as the Caching Policy permits (24 hours for
 *     non-usage-billed APIs). We cache responses in a transient for 24 hours
 *     and never persist them elsewhere.
 *   - Tripadvisor content must NOT be displayed near a booking function
 *     supplied by another party (so never beside a Booking.com CTA).
 *   - No model training/fine-tuning; grounding is internal-only.
 *
 * Default mode is `link_only`: store the location id + canonical URL and send
 * the visitor to Tripadvisor. `runtime` is an explicit opt-in for a managed
 * (SSR) surface that can enforce noindex and attribution.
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
 * Tripadvisor Content API + link integration.
 */
class WP_MCP_AI_Place_Provider_Tripadvisor extends WP_MCP_AI_Place_Provider {

	/** Content API base. */
	const API_BASE = 'https://api.content.tripadvisor.com/api/v1';

	/** Cache TTL the Caching Policy permits for non-usage-billed APIs. */
	const CACHE_TTL = 86400;

	/**
	 * Provider id.
	 *
	 * @return string
	 */
	public static function id() {
		return 'tripadvisor';
	}

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Tripadvisor', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * API key.
	 *
	 * @return string
	 */
	public static function api_key() {
		return trim( (string) self::setting( 'tripadvisor_api_key', '' ) );
	}

	/**
	 * Affiliate / partner id (the `m` link parameter).
	 *
	 * @return string
	 */
	public static function partner_id() {
		return trim( (string) self::setting( 'tripadvisor_partner_id', '' ) );
	}

	/**
	 * Network-issued deeplink base (Impact and Tripadvisor's network partners).
	 *
	 * The destination listing URL is appended as `u`, URL-encoded. Prefer this
	 * over a bare `m` id when the affiliate dashboard issued a tracking link.
	 *
	 * @return string
	 */
	public static function tracking_url() {
		return self::clean_url( (string) self::setting( 'tripadvisor_tracking_url', '' ) );
	}

	/**
	 * Language header/param.
	 *
	 * @return string
	 */
	public static function language() {
		$language = trim( (string) self::setting( 'tripadvisor_language', 'en' ) );
		return $language ? $language : 'en';
	}

	/**
	 * `link_only` (default) or `runtime`.
	 *
	 * @return string
	 */
	public static function display_mode() {
		$mode = (string) self::setting( 'tripadvisor_display_mode', 'link_only' );
		return in_array( $mode, array( 'link_only', 'runtime' ), true ) ? $mode : 'link_only';
	}

	/**
	 * Whether the API key is present.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::api_key();
	}

	/**
	 * Build an API URL.
	 *
	 * @param string $path  Path after `/api/v1`.
	 * @param array  $query Extra query args.
	 * @return string
	 */
	private static function api_url( $path, array $query = array() ) {
		$query = array_merge(
			array(
				'key'      => self::api_key(),
				'language' => self::language(),
			),
			$query
		);
		return self::API_BASE . $path . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Location search.
	 *
	 * @param string $query Search text.
	 * @return array|WP_Error
	 */
	public static function search( $query ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_unconfigured', __( 'Tripadvisor API key is not configured.', 'mcp-ai-wpoos-pro' ) );
		}
		$query = trim( (string) $query );
		if ( '' === $query ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_query', __( 'A search query is required.', 'mcp-ai-wpoos-pro' ) );
		}
		return self::get_json( self::api_url( '/location/search', array( 'searchQuery' => $query ) ), array(), 'nvoos_ta_search_' . md5( strtolower( $query ) . self::language() ), self::CACHE_TTL );
	}

	/**
	 * Location details.
	 *
	 * @param string $location_id Tripadvisor location id.
	 * @return array|WP_Error
	 */
	public static function details( $location_id ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_unconfigured', __( 'Tripadvisor API key is not configured.', 'mcp-ai-wpoos-pro' ) );
		}
		$location_id = preg_replace( '/[^0-9A-Za-z_-]/', '', (string) $location_id );
		if ( '' === $location_id ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_location', __( 'A Tripadvisor location id is required.', 'mcp-ai-wpoos-pro' ) );
		}
		return self::get_json( self::api_url( '/location/' . rawurlencode( $location_id ) . '/details' ), array(), 'nvoos_ta_details_' . md5( $location_id . self::language() ), self::CACHE_TTL );
	}

	/**
	 * Location reviews.
	 *
	 * @param string $location_id Tripadvisor location id.
	 * @return array|WP_Error
	 */
	public static function reviews( $location_id ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_unconfigured', __( 'Tripadvisor API key is not configured.', 'mcp-ai-wpoos-pro' ) );
		}
		$location_id = preg_replace( '/[^0-9A-Za-z_-]/', '', (string) $location_id );
		return self::get_json( self::api_url( '/location/' . rawurlencode( $location_id ) . '/reviews' ), array(), 'nvoos_ta_reviews_' . md5( $location_id . self::language() ), self::CACHE_TTL );
	}

	/**
	 * Location photos.
	 *
	 * @param string $location_id Tripadvisor location id.
	 * @return array|WP_Error
	 */
	public static function photos( $location_id ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_unconfigured', __( 'Tripadvisor API key is not configured.', 'mcp-ai-wpoos-pro' ) );
		}
		$location_id = preg_replace( '/[^0-9A-Za-z_-]/', '', (string) $location_id );
		return self::get_json( self::api_url( '/location/' . rawurlencode( $location_id ) . '/photos' ), array(), 'nvoos_ta_photos_' . md5( $location_id . self::language() ), self::CACHE_TTL );
	}

	/**
	 * Extract a location id from a Tripadvisor URL (`-d1234567-`).
	 *
	 * @param string $value URL or numeric id.
	 * @return string
	 */
	public static function parse_location_id( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ctype_digit( $value ) ) {
			return $value;
		}
		if ( preg_match( '/[-.]d(\d{3,})/', $value, $matches ) ) {
			return $matches[1];
		}
		return '';
	}

	/**
	 * Outbound links for a place.
	 *
	 * A plain link to the listing is allowed in `link_only` mode. In `runtime`
	 * mode the caller renders licensed content and MUST use the attribution
	 * payload + noindex; this class returns the link only.
	 *
	 * @param int $place_id Place id.
	 * @return array[]
	 */
	public static function links( $place_id ) {
		$url = self::clean_url( self::meta_string( $place_id, '_place_tripadvisor' ) );
		if ( '' === $url ) {
			return array();
		}

		$partner_id   = self::partner_id();
		$tracking_url = self::tracking_url();
		$tracking_url = self::is_absolute_http_url( $tracking_url ) ? $tracking_url : '';
		$affiliate    = '' !== $partner_id || '' !== $tracking_url;

		if ( '' !== $tracking_url ) {
			$url = self::add_query_args( $tracking_url, array( 'u' => $url ) );
		} elseif ( '' !== $partner_id ) {
			$url = self::add_query_args( $url, array( 'm' => $partner_id ) );
		}

		$link                = self::link( 'tripadvisor', __( 'Read reviews on Tripadvisor', 'mcp-ai-wpoos-pro' ), $url, 'reviews', $affiliate );
		$link['attribution'] = 'runtime' === self::display_mode() ? 'tripadvisor' : '';
		return array( $link );
	}

	/**
	 * Sync the identifier + canonical URL from a URL or location id.
	 *
	 * Licensed content is NEVER persisted. Only the id, the canonical listing
	 * URL and sync metadata are stored.
	 *
	 * @param int    $place_id Place id.
	 * @param string $value    Tripadvisor URL or location id.
	 * @param bool   $dry_run  Preview only.
	 * @return array|WP_Error
	 */
	public static function sync( $place_id, $value, $dry_run = false ) {
		$place_id = absint( $place_id );
		if ( ! $place_id ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_place', __( 'A place id is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$location_id = self::parse_location_id( $value );
		$url         = self::clean_url( $value );
		$name        = '';

		if ( self::is_configured() && $location_id ) {
			$details = self::details( $location_id );
			if ( ! is_wp_error( $details ) ) {
				$url  = ! empty( $details['web_url'] ) ? self::clean_url( $details['web_url'] ) : $url;
				$name = isset( $details['name'] ) ? (string) $details['name'] : '';
			}
		}

		if ( '' === $location_id && '' === $url ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_value', __( 'Provide a Tripadvisor URL or location id.', 'mcp-ai-wpoos-pro' ) );
		}

		$result = array(
			'provider'    => 'tripadvisor',
			'place_id'    => $place_id,
			'location_id' => $location_id,
			'url'         => $url,
			'name'        => $name,
			'dry_run'     => (bool) $dry_run,
			'stored'      => array(),
		);

		if ( $dry_run ) {
			return $result;
		}

		if ( $location_id ) {
			update_post_meta( $place_id, '_place_tripadvisor_location_id', sanitize_text_field( $location_id ) );
			$result['stored'][] = '_place_tripadvisor_location_id';
		}
		if ( $url ) {
			update_post_meta( $place_id, '_place_tripadvisor', esc_url_raw( $url ) );
			$result['stored'][] = '_place_tripadvisor';
		}

		self::record_sync( $place_id, 'tripadvisor', 'ok' );
		return $result;
	}

	/**
	 * A runtime preview for an authenticated operator.
	 *
	 * This returns licensed content to the CALLER only. It is never persisted
	 * and the caller must render it non-indexable with attribution, away from
	 * any non-Tripadvisor booking function.
	 *
	 * @param string $location_id Location id.
	 * @return array|WP_Error
	 */
	public static function preview( $location_id ) {
		$details = self::details( $location_id );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$reviews = self::reviews( $location_id );

		return array(
			'provider'      => 'tripadvisor',
			'location_id'   => (string) $location_id,
			'details'       => $details,
			'reviews'       => is_wp_error( $reviews ) ? array() : $reviews,
			'attribution'   => self::attribution( $details ),
			'display_rules' => array(
				'indexable'   => false,
				'cache_hours' => 24,
				'co_location' => __( 'Do not place Tripadvisor content beside a Booking.com or other third-party booking function.', 'mcp-ai-wpoos-pro' ),
				'attribution' => __( 'Display the Tripadvisor marks returned by the API and link back to the listing.', 'mcp-ai-wpoos-pro' ),
			),
		);
	}

	/**
	 * Attribution payload from a details response.
	 *
	 * @param array $details API details.
	 * @return array
	 */
	public static function attribution( array $details ) {
		return array(
			'logo'             => isset( $details['logo'] ) ? $details['logo'] : '',
			'rating'           => isset( $details['rating_image_url'] ) ? $details['rating_image_url'] : '',
			'web_url'          => isset( $details['web_url'] ) ? self::clean_url( $details['web_url'] ) : '',
			'write_review_url' => isset( $details['write_review'] ) ? self::clean_url( $details['write_review'] ) : '',
		);
	}
}
