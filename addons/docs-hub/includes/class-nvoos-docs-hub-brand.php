<?php
/**
 * NV oOS Docs Hub — Brand resolution.
 *
 * Resolves the effective brand identity for the documentation browser
 * (logo light/dark, name, tagline, favicon, OG image, accent) from a single
 * precedence chain so the SPA header, footer, route-mode head and SEO
 * JSON-LD agree.
 *
 * Priority (high → low):
 *  1. `nvoos_docs_hub_brand` filter (full array override)
 *  2. Docs Hub settings (org_logo_url, site_title, site_description, ...)
 *  3. NV oOS Design System Brand Kit (`nvoos_nds_brand`) when active
 *  4. WordPress theme custom logo / site name
 *  5. Empty string / defaults
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.17.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brand resolution helper.
 *
 * @since 0.17.0
 */
class NV_oOS_Docs_Hub_Brand {

	/**
	 * Design System brand-kit option key.
	 *
	 * @var string
	 */
	const NDS_BRAND_OPTION = 'nvoos_nds_brand';

	/**
	 * Resolve the effective brand identity.
	 *
	 * @since 0.17.0
	 *
	 * @param array $args Optional overrides (any of the brand keys).
	 * @return array{name:string, tagline:string, logo_url:string, logo_dark_url:string, favicon_url:string, og_image:string, accent:string, social:string[]}
	 */
	public static function get( $args = array() ) {
		$args     = is_array( $args ) ? $args : array();
		$settings = self::settings();
		$kit      = self::brand_kit();

		$logo_url = self::first_url(
			array(
				$settings['org_logo_url'] ?? '',
				$kit['logo_url'] ?? '',
				self::theme_custom_logo(),
			)
		);

		$logo_dark_url = self::first_url(
			array(
				$kit['logo_dark_url'] ?? '',
				$logo_url,
			)
		);

		$name = self::first_text(
			array(
				$settings['site_title'] ?? '',
				$kit['name'] ?? '',
				$settings['org_name'] ?? '',
				self::site_name(),
			)
		);

		$tagline = self::first_text(
			array(
				$settings['site_description'] ?? '',
				$kit['tagline'] ?? '',
			)
		);

		$favicon_url = self::first_url(
			array(
				$kit['favicon_url'] ?? '',
				self::theme_site_icon(),
			)
		);

		$og_image = self::first_url(
			array(
				$settings['og_image_default'] ?? '',
				$kit['logo_url'] ?? '',
			)
		);

		$accent = self::first_text(
			array(
				$args['accent'] ?? '',
			)
		);

		$social = array();
		if ( isset( $kit['social'] ) && is_array( $kit['social'] ) ) {
			$social = array_values( array_filter( array_map( 'esc_url_raw', $kit['social'] ) ) );
		}

		$brand = array(
			'name'          => sanitize_text_field( $name ),
			'tagline'       => sanitize_text_field( $tagline ),
			'logo_url'      => esc_url_raw( $logo_url ),
			'logo_dark_url' => esc_url_raw( $logo_dark_url ),
			'favicon_url'   => esc_url_raw( $favicon_url ),
			'og_image'      => esc_url_raw( $og_image ),
			'accent'        => self::sanitize_color( $accent ),
			'social'        => $social,
		);

		// Explicit overrides win over every resolved field.
		foreach ( array( 'name', 'tagline' ) as $key ) {
			if ( isset( $args[ $key ] ) && is_string( $args[ $key ] ) && '' !== trim( $args[ $key ] ) ) {
				$brand[ $key ] = sanitize_text_field( $args[ $key ] );
			}
		}
		foreach ( array( 'logo_url', 'logo_dark_url', 'favicon_url', 'og_image' ) as $key ) {
			if ( isset( $args[ $key ] ) && is_string( $args[ $key ] ) && '' !== $args[ $key ] ) {
				$brand[ $key ] = esc_url_raw( $args[ $key ] );
			}
		}

		if ( isset( $args['accent'] ) && is_string( $args['accent'] ) && '' !== $args['accent'] ) {
			$brand['accent'] = self::sanitize_color( $args['accent'] );
		}

		/**
		 * Filter the brand accent colour.
		 *
		 * The value is validated as a CSS colour; an invalid value is ignored.
		 *
		 * @since 0.17.0
		 *
		 * @param string $accent Resolved accent colour (may be empty).
		 */
		$accent = apply_filters( 'nvoos_docs_hub_brand_accent', $brand['accent'] );
		if ( is_string( $accent ) && '' !== $accent ) {
			$sanitized_accent = self::sanitize_color( $accent );
			if ( '' !== $sanitized_accent ) {
				$brand['accent'] = $sanitized_accent;
			}
		}

		/**
		 * Filter the fully resolved Docs Hub brand identity.
		 *
		 * @since 0.17.0
		 *
		 * @param array $brand  Resolved brand array.
		 * @param array $args   Raw overrides passed to get().
		 * @param array $kit    Design System brand kit (or empty array).
		 */
		$brand = apply_filters( 'nvoos_docs_hub_brand', $brand, $args, $kit );

		return is_array( $brand ) ? $brand : self::defaults();
	}

	/**
	 * Default brand shape.
	 *
	 * @since 0.17.0
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'name'          => '',
			'tagline'       => '',
			'logo_url'      => '',
			'logo_dark_url' => '',
			'favicon_url'   => '',
			'og_image'      => '',
			'accent'        => '',
			'social'        => array(),
		);
	}

	/**
	 * The subset of the brand shipped to the SPA config.
	 *
	 * Only present, non-empty keys are returned so absent brand data leaves
	 * the config unchanged (back-compat: the SPA falls back to its defaults).
	 *
	 * @since 0.17.0
	 *
	 * @param array $brand Full brand array from get().
	 * @return array
	 */
	public static function to_config( $brand ) {
		$brand = is_array( $brand ) ? $brand : array();
		$out   = array();
		foreach ( array( 'name', 'tagline', 'logo_url', 'logo_dark_url', 'favicon_url', 'accent' ) as $key ) {
			if ( isset( $brand[ $key ] ) && is_string( $brand[ $key ] ) && '' !== $brand[ $key ] ) {
				$out[ $key ] = $brand[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Docs Hub settings array (defensive).
	 *
	 * @since 0.17.0
	 *
	 * @return array
	 */
	private static function settings() {
		if ( class_exists( 'NV_oOS_Docs_Hub_Plugin' ) && method_exists( 'NV_oOS_Docs_Hub_Plugin', 'get_settings' ) ) {
			$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
			return is_array( $settings ) ? $settings : array();
		}
		return array();
	}

	/**
	 * Design System brand kit (defensive; empty when the addon is inactive).
	 *
	 * Reads the stored option directly rather than calling the addon class so
	 * the Docs Hub works standalone and never fatals when the addon is absent.
	 *
	 * @since 0.17.0
	 *
	 * @return array
	 */
	private static function brand_kit() {
		$kit = get_option( self::NDS_BRAND_OPTION, array() );
		return is_array( $kit ) ? $kit : array();
	}

	/**
	 * Theme custom logo URL.
	 *
	 * @since 0.17.0
	 *
	 * @return string
	 */
	private static function theme_custom_logo() {
		$id = (int) get_theme_mod( 'custom_logo' );
		if ( $id <= 0 ) {
			return '';
		}
		$url = wp_get_attachment_image_url( $id, 'full' );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Theme site icon URL.
	 *
	 * @since 0.17.0
	 *
	 * @return string
	 */
	private static function theme_site_icon() {
		if ( function_exists( 'get_site_icon_url' ) ) {
			$url = get_site_icon_url( 192 );
			return is_string( $url ) ? $url : '';
		}
		return '';
	}

	/**
	 * WordPress site name.
	 *
	 * @since 0.17.0
	 *
	 * @return string
	 */
	private static function site_name() {
		$name = get_bloginfo( 'name' );
		return is_string( $name ) ? $name : '';
	}

	/**
	 * First non-empty string in a candidate list.
	 *
	 * @since 0.17.0
	 *
	 * @param array $candidates Candidate strings.
	 * @return string
	 */
	private static function first_text( $candidates ) {
		foreach ( (array) $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return trim( $candidate );
			}
		}
		return '';
	}

	/**
	 * First non-empty URL in a candidate list.
	 *
	 * @since 0.17.0
	 *
	 * @param array $candidates Candidate URLs.
	 * @return string
	 */
	private static function first_url( $candidates ) {
		foreach ( (array) $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return trim( $candidate );
			}
		}
		return '';
	}

	/**
	 * Validate a CSS colour (hex, rgb/rgba, hsl/hsla) or return empty.
	 *
	 * @since 0.17.0
	 *
	 * @param string $color Raw colour value.
	 * @return string
	 */
	private static function sanitize_color( $color ) {
		$color = trim( (string) $color );
		if ( '' === $color ) {
			return '';
		}
		if ( preg_match( '/^#[0-9a-fA-F]{3,8}$/', $color ) ) {
			return $color;
		}
		if ( preg_match( '/^(rgba?|hsla?)\(\s*[0-9.%\s,\/]+\)$/i', $color ) ) {
			return $color;
		}
		return '';
	}
}
