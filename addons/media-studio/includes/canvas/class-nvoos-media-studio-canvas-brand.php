<?php
/**
 * Canvas Brand Lock adapter.
 *
 * Reads the NV oOS Design System token registry and brand kit through optional
 * class checks, so Media Studio keeps working when the Design System addon is
 * not active. Provides the palette/font payload for the SPA and the WCAG
 * contrast audit used at export time.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Brand' ) ) {
	/**
	 * Brand Lock adapter and contrast auditor.
	 */
	class NV_oOS_Media_Studio_Canvas_Brand {

		/**
		 * Whether the Design System addon is available.
		 *
		 * @return bool
		 */
		public static function is_available() {
			return class_exists( 'NV_oOS_Design_System_Plugin' ) && method_exists( 'NV_oOS_Design_System_Plugin', 'token_registry' );
		}

		/**
		 * Brand payload for the canvas SPA.
		 *
		 * @return array
		 */
		public static function get_payload() {
			$brand = self::get_brand();

			return array(
				'available' => self::is_available(),
				'brand'     => array(
					'name'     => isset( $brand['name'] ) ? sanitize_text_field( (string) $brand['name'] ) : '',
					'logo_url' => isset( $brand['logo_url'] ) ? esc_url_raw( (string) $brand['logo_url'] ) : '',
					'icon_url' => isset( $brand['icon_url'] ) ? esc_url_raw( (string) $brand['icon_url'] ) : '',
					'contact'  => isset( $brand['contact_email'] ) ? sanitize_email( (string) $brand['contact_email'] ) : '',
					'tagline'  => isset( $brand['tagline'] ) ? sanitize_text_field( (string) $brand['tagline'] ) : '',
				),
				'palette'   => self::get_palette(),
				'fonts'     => self::get_fonts(),
				'logos'     => array_values(
					array_filter(
						array(
							isset( $brand['logo_url'] ) ? esc_url_raw( (string) $brand['logo_url'] ) : '',
							isset( $brand['logo_dark_url'] ) ? esc_url_raw( (string) $brand['logo_dark_url'] ) : '',
							isset( $brand['icon_url'] ) ? esc_url_raw( (string) $brand['icon_url'] ) : '',
						)
					)
				),
			);
		}

		/**
		 * Read the brand kit without hard-depending on the addon.
		 *
		 * @return array
		 */
		public static function get_brand() {
			if ( class_exists( 'NV_oOS_Design_System_Brand_Kit' ) && method_exists( 'NV_oOS_Design_System_Brand_Kit', 'get' ) ) {
				$brand = NV_oOS_Design_System_Brand_Kit::get();

				return is_array( $brand ) ? $brand : array();
			}

			$stored = get_option( 'nvoos_nds_brand', array() );

			return is_array( $stored ) ? $stored : array();
		}

		/**
		 * Colour tokens as `{ id, label, value }` rows.
		 *
		 * @param object|null $registry Optional token registry (tests, integrations).
		 * @return array
		 */
		public static function get_palette( $registry = null ) {
			if ( null === $registry ) {
				if ( ! self::is_available() ) {
					return array();
				}

				$registry = NV_oOS_Design_System_Plugin::token_registry();
			}

			$rows = array();

			foreach ( (array) $registry->get_all() as $token ) {
				if ( ! is_object( $token ) || ! isset( $token->type ) || 'color' !== $token->type ) {
					continue;
				}

				// Email colours belong to the email template module, not the canvas palette.
				if ( isset( $token->group ) && 'emails' === $token->group ) {
					continue;
				}

				$value = isset( $token->value ) ? (string) $token->value : '';

				if ( ! preg_match( '/^#[0-9a-fA-F]{3,8}$/', $value ) ) {
					continue;
				}

				$label = isset( $token->label ) && '' !== (string) $token->label ? (string) $token->label : ( isset( $token->id ) ? (string) $token->id : '' );

				$rows[] = array(
					'id'    => isset( $token->id ) ? sanitize_key( (string) $token->id ) : '',
					'label' => sanitize_text_field( $label ),
					'value' => sanitize_hex_color( $value ) ? sanitize_hex_color( $value ) : $value,
				);
			}

			return $rows;
		}

		/**
		 * Font tokens as `{ id, label, value }` rows.
		 *
		 * @param object|null $registry Optional token registry (tests, integrations).
		 * @return array
		 */
		public static function get_fonts( $registry = null ) {
			if ( null === $registry ) {
				if ( ! self::is_available() ) {
					return array();
				}

				$registry = NV_oOS_Design_System_Plugin::token_registry();
			}

			$rows = array();

			foreach ( (array) $registry->get_all() as $token ) {
				if ( ! is_object( $token ) || ! isset( $token->type ) || 'font' !== $token->type ) {
					continue;
				}

				// Email fonts belong to the email template module, not the canvas palette.
				if ( isset( $token->group ) && 'emails' === $token->group ) {
					continue;
				}

				$label = isset( $token->label ) && '' !== (string) $token->label ? (string) $token->label : ( isset( $token->id ) ? (string) $token->id : '' );

				$rows[] = array(
					'id'    => isset( $token->id ) ? sanitize_key( (string) $token->id ) : '',
					'label' => sanitize_text_field( $label ),
					'value' => isset( $token->value ) ? sanitize_text_field( (string) $token->value ) : '',
				);
			}

			return $rows;
		}

		/**
		 * WCAG contrast ratio between two colours.
		 *
		 * Uses the Design System auditor when present; otherwise a local
		 * implementation of the same formula keeps Brand Lock functional.
		 *
		 * @param string $foreground Foreground colour.
		 * @param string $background Background colour.
		 * @return float|null
		 */
		public static function contrast_ratio( $foreground, $background ) {
			if ( class_exists( 'NV_oOS_Design_System_Contrast_Auditor' ) ) {
				return NV_oOS_Design_System_Contrast_Auditor::ratio( $foreground, $background );
			}

			$fg = self::parse_hex( $foreground );
			$bg = self::parse_hex( $background );

			if ( null === $fg || null === $bg ) {
				return null;
			}

			$l1      = self::luminance( $fg );
			$l2      = self::luminance( $bg );
			$lighter = max( $l1, $l2 );
			$darker  = min( $l1, $l2 );

			return ( $lighter + 0.05 ) / ( $darker + 0.05 );
		}

		/**
		 * Audit text layers for WCAG AA contrast.
		 *
		 * Text layers may carry an explicit `text.background` (useful over a
		 * photograph). Otherwise the canvas background is used when it is
		 * opaque; transparent canvases return `unknown`, because the pixel
		 * behind the text is an image.
		 *
		 * @param array $document Canvas document.
		 * @return array
		 */
		public static function audit_document( array $document ) {
			$canvas_background = isset( $document['canvas']['background'] ) ? (string) $document['canvas']['background'] : 'transparent';
			$default_bg        = 'opaque' === $canvas_background ? '#ffffff' : '';
			$results           = array();

			foreach ( (array) ( isset( $document['layers'] ) ? $document['layers'] : array() ) as $layer ) {
				if ( ! is_array( $layer ) || ! isset( $layer['type'] ) || 'text' !== $layer['type'] ) {
					continue;
				}

				$text   = isset( $layer['text'] ) && is_array( $layer['text'] ) ? $layer['text'] : array();
				$color  = isset( $text['color'] ) ? sanitize_hex_color( (string) $text['color'] ) : '';
				$bg     = isset( $text['background'] ) ? sanitize_hex_color( (string) $text['background'] ) : '';
				$size   = isset( $text['size'] ) ? (float) $text['size'] : 24;
				$large  = $size >= 24;
				$ratio  = null;
				$status = 'unknown';

				if ( '' === $bg ) {
					$bg = $default_bg;
				}

				if ( '' !== $bg && '' !== $color ) {
					$ratio = self::contrast_ratio( $color, $bg );

					if ( null !== $ratio ) {
						$threshold = $large ? 3.0 : 4.5;
						$status    = $ratio >= $threshold ? 'pass' : 'fail';
					}
				}

				$results[] = array(
					'layer_id'   => isset( $layer['id'] ) ? sanitize_text_field( (string) $layer['id'] ) : '',
					'name'       => isset( $layer['name'] ) ? sanitize_text_field( (string) $layer['name'] ) : '',
					'color'      => $color,
					'background' => $bg,
					'ratio'      => null === $ratio ? null : round( $ratio, 2 ),
					'threshold'  => $large ? 3.0 : 4.5,
					'large'      => $large,
					'status'     => $status,
				);
			}

			return array(
				'available' => self::is_available(),
				'results'   => $results,
				'failures'  => count(
					array_filter(
						$results,
						static function ( $row ) {
							return 'fail' === $row['status'];
						}
					)
				),
				'checked'   => count( $results ),
			);
		}

		/**
		 * Parse a hex colour.
		 *
		 * @param string $value Hex string.
		 * @return array|null
		 */
		protected static function parse_hex( $value ) {
			$value = strtolower( trim( (string) $value ) );

			if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value, $matches ) ) {
				return null;
			}

			$hex = $matches[1];

			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}

			return array(
				hexdec( substr( $hex, 0, 2 ) ),
				hexdec( substr( $hex, 2, 2 ) ),
				hexdec( substr( $hex, 4, 2 ) ),
			);
		}

		/**
		 * WCAG relative luminance.
		 *
		 * @param array $rgb RGB channels 0–255.
		 * @return float
		 */
		protected static function luminance( array $rgb ) {
			$channels = array();

			foreach ( $rgb as $channel ) {
				$value      = $channel / 255;
				$channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
			}

			return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		}
	}
}
