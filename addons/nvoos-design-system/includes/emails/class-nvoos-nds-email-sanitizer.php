<?php
/**
 * NV oOS Design System — Email HTML safety validator.
 *
 * Email templates legitimately contain `<style>` blocks, VML and conditional
 * comments, so a destructive KSES pass would break Outlook rendering. This
 * validator instead rejects active content (scripts, frames, event handlers,
 * script URLs) before a template is stored. URL-bearing attributes are checked
 * after HTML-entity decoding and control-character removal, because browsers
 * resolve `java&#115;cript:` and `java&#x09;script:` exactly like
 * `javascript:`. The preview is additionally rendered in a sandboxed iframe.
 *
 * @package NV_oOS_Design_System
 * @since   1.0.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates email template HTML before storage.
 *
 * @since 1.0.1
 */
class NV_oOS_Design_System_Email_Sanitizer {

	/**
	 * Maximum accepted template size in bytes (1 MB).
	 *
	 * @var int
	 */
	const MAX_BYTES = 1048576;

	/**
	 * Normalise template HTML before validation and storage.
	 *
	 * Removes invalid UTF-8 byte sequences and NUL bytes — never legitimate in
	 * an email template — without touching tags, VML or conditional comments.
	 * Non-strings are returned unchanged so `validate()` can reject them.
	 *
	 * @param mixed $html Template HTML.
	 * @return mixed Sanitized string, or the original non-string value.
	 */
	public static function sanitize( $html ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}

		$html = wp_check_invalid_utf8( $html );

		return str_replace( "\0", '', $html );
	}

	/**
	 * Validate template HTML.
	 *
	 * @param string $html Template HTML.
	 * @return true|\WP_Error True when safe, WP_Error otherwise.
	 */
	public static function validate( $html ) {
		if ( ! is_string( $html ) ) {
			return new WP_Error(
				'nds_email_invalid_html',
				__( 'Email template content must be a string.', 'nvoos-design-system' )
			);
		}

		$html = self::sanitize( $html );

		if ( strlen( $html ) > self::MAX_BYTES ) {
			return new WP_Error(
				'nds_email_html_too_large',
				__( 'Email template content exceeds the 1 MB limit.', 'nvoos-design-system' )
			);
		}

		$patterns = array(
			// Active elements. Email clients strip these; a stored draft must
			// never carry them into an admin preview either.
			'/<\s*script\b/i',
			'/<\s*iframe\b/i',
			'/<\s*object\b/i',
			'/<\s*embed\b/i',
			'/<\s*form\b/i',
			'/<\s*base\b/i',
			'/<\s*link\b/i',
			// Meta refresh navigation.
			'/<meta[^>]+http-equiv\s*=\s*["\']?\s*refresh/i',
			// Inline event handlers (`content=` is not matched: it needs a
			// preceding whitespace, slash or closing quote before `on`).
			// `<img/onerror=` and `href="x"onclick=` are parsed as attributes by
			// HTML5, so those forms count too.
			'/(?:[\s\/"\'])on[a-z]+\s*=/i',
			// Legacy IE active CSS.
			'/expression\s*\(/i',
			'/behavior\s*:/i',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $html ) ) {
				return new WP_Error(
					'nds_email_unsafe_html',
					__( 'Email template contains active content (scripts, frames, forms or event handlers), which is not allowed.', 'nvoos-design-system' )
				);
			}
		}

		if ( '' !== self::find_unsafe_url( $html ) ) {
			return new WP_Error(
				'nds_email_unsafe_html',
				__( 'Email template contains active content (scripts, frames, forms or event handlers), which is not allowed.', 'nvoos-design-system' )
			);
		}

		return true;
	}

	/**
	 * Find the first URL-bearing attribute whose value resolves to a script URL.
	 *
	 * Attribute values are HTML-entity decoded (repeatedly, for double-encoded
	 * payloads) and stripped of ASCII whitespace/control characters before the
	 * scheme check, matching how browsers resolve `java&#115;cript:` and
	 * `java&#x09;script:`.
	 *
	 * @param string $html Template HTML.
	 * @return string The offending value, or an empty string when none found.
	 */
	private static function find_unsafe_url( $html ) {
		$pattern = '/\b(?:xlink:href|href|srcset|src|formaction|action|background|poster|data|dynsrc|lowsrc)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i';

		if ( ! preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER ) ) {
			return '';
		}

		foreach ( $matches as $match ) {
			$value = '';
			if ( isset( $match[3] ) && '' !== $match[3] ) {
				$value = $match[3];
			} elseif ( isset( $match[2] ) && '' !== $match[2] ) {
				$value = $match[2];
			} elseif ( isset( $match[1] ) ) {
				$value = $match[1];
			}

			if ( self::has_unsafe_scheme( self::normalize_url( $value ) ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Normalise a URL attribute value for scheme comparison.
	 *
	 * @param string $value Raw attribute value.
	 * @return string Lower-cased, entity-decoded, whitespace-free value.
	 */
	private static function normalize_url( $value ) {
		$value = (string) $value;

		// Decode nested entities: `&amp;#106;` -> `&#106;` -> `j`.
		for ( $i = 0; $i < 3; $i++ ) {
			$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded === $value ) {
				break;
			}
			$value = $decoded;
		}

		// Browsers ignore ASCII whitespace and control characters inside a URL
		// scheme (`java&#x09;script:`), so strip them before matching.
		$value = preg_replace( '/[\x00-\x20\x7f]+/', '', $value );

		return strtolower( (string) $value );
	}

	/**
	 * Whether any comma-separated candidate starts with a script scheme.
	 *
	 * Splitting on commas covers `srcset`, whose value holds several URLs.
	 *
	 * @param string $normalized Normalised attribute value.
	 * @return bool
	 */
	private static function has_unsafe_scheme( $normalized ) {
		$schemes    = array( 'javascript:', 'vbscript:', 'data:text/html', 'data:application/xhtml', 'data:image/svg' );
		$candidates = array( $normalized );

		if ( false !== strpos( $normalized, ',' ) ) {
			foreach ( explode( ',', $normalized ) as $candidate ) {
				$candidates[] = trim( $candidate );
			}
		}

		foreach ( $candidates as $candidate ) {
			foreach ( $schemes as $scheme ) {
				if ( 0 === strpos( $candidate, $scheme ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether template HTML is safe to store.
	 *
	 * @param string $html Template HTML.
	 * @return bool
	 */
	public static function is_safe( $html ) {
		return true === self::validate( $html );
	}
}
