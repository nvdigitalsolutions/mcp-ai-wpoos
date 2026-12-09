<?php
/**
 * REST: colour hexes for product attributes.
 *
 * A forged storefront needs a swatch colour for every `pa_color` term, and the
 * storefront has no way to derive one — the catalogue name ("Heather Clay") is
 * not a colour value. Without this route each site mirrors the POD catalogue in
 * a constants file, and every new blank colour renders a neutral grey until
 * somebody edits the theme.
 *
 * The hex lives on the term (`color_hex` meta), written once by whoever knows
 * the blank, and is published here so the build can snapshot it.
 *
 * @package NvoosForgeBridge
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

namespace NvoosForgeBridge\Rest;

use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Publish `pa_color` term colours.
 */
final class Colours {

	/**
	 * REST namespace.
	 */
	private const NS = 'nvoos-forge/v1';

	/**
	 * Cache key for the published map.
	 */
	private const CACHE_KEY = 'nvoos_forge_bridge_colour_hexes';

	/**
	 * Cache lifetime, in seconds.
	 */
	private const CACHE_TTL = 600;

	/**
	 * Maximum terms published in one response.
	 */
	private const MAX_TERMS = 500;

	/**
	 * Hook the controller.
	 *
	 * @return void
	 */
	public static function init(): void {}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/colors',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_colours' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'fresh' => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'Bypass the ten-minute cache.', 'nvoos-forge-bridge' ),
					),
				),
			)
		);
	}

	/**
	 * Return the colour map.
	 *
	 * Shape: `{ available, count, generatedAt, items: [{ slug, name, hex }] }`.
	 * `hex` is null for a term without valid `color_hex` meta, so a consumer can
	 * fall back deliberately instead of guessing.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_colours( WP_REST_Request $request ): WP_REST_Response {
		$fresh = (bool) $request->get_param( 'fresh' );

		if ( ! $fresh ) {
			$cached = get_transient( self::CACHE_KEY );

			if ( is_array( $cached ) ) {
				return rest_ensure_response( $cached );
			}
		}

		$payload = $this->build();

		set_transient( self::CACHE_KEY, $payload, self::CACHE_TTL );

		return rest_ensure_response( $payload );
	}

	/**
	 * Build the map from the taxonomy.
	 *
	 * @return array<string,mixed>
	 */
	private function build(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'pa_color',
				'hide_empty' => false,
				'number'     => self::MAX_TERMS,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array(
				'available'   => false,
				'count'       => 0,
				'generatedAt' => gmdate( 'c' ),
				'items'       => array(),
			);
		}

		$items = array();

		foreach ( $terms as $term ) {
			$hex = strtoupper( trim( (string) get_term_meta( $term->term_id, 'color_hex', true ) ) );

			$items[] = array(
				'slug' => (string) $term->slug,
				'name' => (string) $term->name,
				'hex'  => preg_match( '/^#[0-9A-F]{6}$/', $hex ) ? $hex : null,
			);
		}

		return array(
			'available'   => true,
			'count'       => count( $items ),
			'generatedAt' => gmdate( 'c' ),
			'items'       => $items,
		);
	}
}
