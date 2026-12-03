<?php
/**
 * Place provider base: shared settings, HTTP and link helpers.
 *
 * The Places toolkit integrates three very different partner surfaces:
 *
 *   Tripadvisor  Content API — licensed content with strict display rules
 *                (24-hour cache, attribution, NON-INDEXABLE, never beside a
 *                non-Tripadvisor booking function). Identifier sync only by
 *                default; runtime display is an explicit opt-in.
 *   Booking.com  Affiliate deep links (`aid`) today; Demand API for approved
 *                partners. No public property content.
 *   Uber Eats    Store deep links (`ubereats://store/browse?...`). Marketplace
 *                APIs are merchant-side and approval-gated; no consumer API.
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
 * Shared provider plumbing.
 *
 * Providers are stateless static classes. Each implements:
 *
 *   id()      stable provider id (`tripadvisor`, `booking`, `ubereats`).
 *   label()   human label.
 *   links()   outbound link descriptors for a place (never licensed content).
 *   sync()    persist identifiers parsed from a URL or lookup.
 */
class WP_MCP_AI_Place_Provider {

	/** The toolkit settings option (shared with the Pro settings page). */
	const SETTINGS_OPTION = 'wp_mcp_ai_place_settings';

	/** Provider ids in display order. */
	const IDS = array( 'tripadvisor', 'booking', 'ubereats' );

	/**
	 * All provider settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$settings = get_option( self::SETTINGS_OPTION, array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * One setting with a default.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Default value.
	 * @return mixed
	 */
	public static function setting( $key, $fallback = '' ) {
		$settings = self::settings();
		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Boolean setting.
	 *
	 * @param string $key      Setting key.
	 * @param bool   $fallback Default.
	 * @return bool
	 */
	public static function enabled( $key, $fallback = false ) {
		$value = self::setting( $key, $fallback ? 1 : 0 );
		return (bool) $value;
	}

	/**
	 * The provider id of a class name (`WP_MCP_AI_Place_Provider_Booking` → `booking`).
	 *
	 * @param string $class_name Provider class.
	 * @return string
	 */
	public static function id_from_class( $class_name ) {
		return strtolower( str_replace( 'WP_MCP_AI_Place_Provider_', '', $class_name ) );
	}

	/**
	 * Resolve a provider class by id.
	 *
	 * @param string $id Provider id.
	 * @return string|null
	 */
	public static function class_for( $id ) {
		$map = array(
			'tripadvisor' => 'WP_MCP_AI_Place_Provider_Tripadvisor',
			'booking'     => 'WP_MCP_AI_Place_Provider_Booking',
			'ubereats'    => 'WP_MCP_AI_Place_Provider_Ubereats',
		);
		return isset( $map[ $id ] ) ? $map[ $id ] : null;
	}

	/**
	 * Outbound links for a place, in a stable order.
	 *
	 * A link descriptor is:
	 *   provider    provider id
	 *   label       link text
	 *   url         absolute URL
	 *   kind        `reviews` | `booking` | `ordering`
	 *   rel         `sponsored nofollow noopener` (affiliate) or `nofollow noopener`
	 *   target      `_blank`
	 *   disclosure  human disclosure text (affiliate)
	 *   attribution `tripadvisor` when Tripadvisor marks are required
	 *
	 * A provider returns no link when it is not configured or the place lacks
	 * the identifier. The caller never invents one.
	 *
	 * @param int $place_id Place post id.
	 * @return array[]
	 */
	public static function links_for_place( $place_id ) {
		$place_id = absint( $place_id );
		if ( ! $place_id ) {
			return array();
		}

		$links = array();
		foreach ( self::IDS as $id ) {
			$class = self::class_for( $id );
			if ( ! $class || ! class_exists( $class ) ) {
				continue;
			}
			$provider_links = $class::links( $place_id );
			if ( is_wp_error( $provider_links ) || ! is_array( $provider_links ) ) {
				continue;
			}
			foreach ( $provider_links as $link ) {
				if ( ! empty( $link['url'] ) ) {
					$links[] = $link;
				}
			}
		}

		/**
		 * Filter the outbound provider links for a place.
		 *
		 * @param array[] $links    Link descriptors.
		 * @param int     $place_id Place id.
		 */
		return apply_filters( 'wp_mcp_ai_place_provider_links', $links, $place_id );
	}

	/**
	 * Normalise a URL to absolute https, or return ''.
	 *
	 * @param mixed $url Raw URL.
	 * @return string
	 */
	public static function clean_url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		return esc_url_raw( $url );
	}

	/**
	 * Whether a value is an absolute http(s) URL.
	 *
	 * A tracking URL with no host would replace a working destination with a
	 * dead link, so partner deeplinks are only used when this passes.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	protected static function is_absolute_http_url( $url ) {
		$url = trim( (string) $url );
		// Pure syntax check: wp_http_validate_url() would resolve DNS, which is
		// slow and fails offline. A tracking URL is public by definition.
		return false !== filter_var( $url, FILTER_VALIDATE_URL )
			&& in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true );
	}

	/**
	 * Append query parameters to a URL without duplicating existing keys.
	 *
	 * @param string $url    URL.
	 * @param array  $params Parameters.
	 * @return string
	 */
	public static function add_query_args( $url, array $params ) {
		if ( empty( $params ) ) {
			return $url;
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return $url;
		}
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
		}
		foreach ( $params as $key => $value ) {
			if ( '' === $value || null === $value ) {
				continue;
			}
			$query[ $key ] = $value;
		}
		$rebuilt = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$rebuilt .= ':' . $parts['port'];
		}
		$rebuilt .= isset( $parts['path'] ) ? $parts['path'] : '/';
		if ( ! empty( $query ) ) {
			$rebuilt .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}
		if ( ! empty( $parts['fragment'] ) ) {
			$rebuilt .= '#' . $parts['fragment'];
		}
		return esc_url_raw( $rebuilt );
	}

	/**
	 * HTTP GET + JSON with optional transient cache.
	 *
	 * Only successful responses are cached. Errors are returned, never cached,
	 * so a transient partner outage cannot poison the cache for a day.
	 *
	 * @param string $url       Absolute URL.
	 * @param array  $headers   Request headers.
	 * @param string $cache_key Transient key ('' disables caching).
	 * @param int    $ttl       Cache TTL in seconds.
	 * @return array|WP_Error
	 */
	protected static function get_json( $url, array $headers = array(), $cache_key = '', $ttl = 0 ) {
		if ( $cache_key && $ttl > 0 ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'headers'     => array_merge(
					array(
						'accept'     => 'application/json',
						'user-agent' => 'NV-oOS-Places/' . ( defined( 'WP_MCP_AI_PRO_VERSION' ) ? WP_MCP_AI_PRO_VERSION : '1.0' ),
					),
					$headers
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		$data   = json_decode( $body, true );

		if ( $status < 200 || $status >= 300 ) {
			$message = is_array( $data ) && isset( $data['message'] ) ? $data['message'] : $body;
			return new WP_Error(
				'wp_mcp_ai_place_provider_http',
				sprintf(
					/* translators: 1: HTTP status, 2: provider message */
					__( 'Provider answered HTTP %1$d: %2$s', 'mcp-ai-wpoos-pro' ),
					$status,
					is_string( $message ) ? substr( wp_strip_all_tags( $message ), 0, 300 ) : ''
				),
				array( 'status' => $status )
			);
		}

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wp_mcp_ai_place_provider_json', __( 'Provider returned a non-JSON body.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( $cache_key && $ttl > 0 ) {
			set_transient( $cache_key, $data, $ttl );
		}

		return $data;
	}

	/**
	 * The standard non-Tripadvisor link descriptor.
	 *
	 * @param string $provider Provider id.
	 * @param string $label    Link label.
	 * @param string $url      URL.
	 * @param string $kind     Link kind.
	 * @param bool   $affiliate Whether the link carries an affiliate id.
	 * @return array
	 */
	protected static function link( $provider, $label, $url, $kind, $affiliate = false ) {
		return array(
			'provider'    => $provider,
			'label'       => $label,
			'url'         => $url,
			'kind'        => $kind,
			'rel'         => $affiliate ? 'sponsored nofollow noopener' : 'nofollow noopener',
			'target'      => '_blank',
			'disclosure'  => $affiliate ? __( 'Partner link — we may earn a commission.', 'mcp-ai-wpoos-pro' ) : '',
			'attribution' => '',
		);
	}

	/**
	 * Parse a provider URL/id from a meta value.
	 *
	 * @param int    $place_id Place id.
	 * @param string $meta_key Meta key.
	 * @return string
	 */
	protected static function meta_string( $place_id, $meta_key ) {
		$value = get_post_meta( absint( $place_id ), $meta_key, true );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Merge a sync record into `_place_provider_sync`.
	 *
	 * The record is keyed by provider so a place synced with two partners keeps
	 * both outcomes. `update_post_meta()` maintains the post's meta cache, so no
	 * manual cache clear is needed (unlike a raw `$wpdb` write).
	 *
	 * @param int    $place_id Place id.
	 * @param string $provider Provider id.
	 * @param string $status   `ok` | `error` | `skipped`.
	 * @return void
	 */
	public static function record_sync( $place_id, $provider, $status ) {
		$sync              = get_post_meta( $place_id, '_place_provider_sync', true );
		$sync              = is_array( $sync ) ? $sync : array();
		$sync[ $provider ] = array(
			'status'   => $status,
			'syncedAt' => gmdate( 'c' ),
		);
		update_post_meta( $place_id, '_place_provider_sync', $sync );
	}
}
