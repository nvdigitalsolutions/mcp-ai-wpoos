<?php
/**
 * CRM Attribution — first-touch and last-touch capture on WordPress.
 *
 * Uses the shared `AttributionNormalizer` and `AttributionMerger` from
 * `lib/core` when present, with a sanitised inline fallback so a base+Pro
 * install without `lib/` still stores a valid touch.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribution capture and read.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_Attribution {

	/**
	 * First-touch meta key.
	 *
	 * @var string
	 */
	const META_FIRST = '_crm_attribution_first';

	/**
	 * Last-touch meta key.
	 *
	 * @var string
	 */
	const META_LAST = '_crm_attribution_last';

	/**
	 * Query/post keys the capture understands.
	 *
	 * @var string[]
	 */
	const QUERY_KEYS = array(
		'utm_source',
		'utm_medium',
		'utm_campaign',
		'utm_content',
		'utm_term',
		'gclid',
		'fbclid',
		'msclkid',
		'dclid',
		'fbc',
		'fbp',
		'campaign_id',
		'source',
		'medium',
	);

	/**
	 * Capture a normalised first/last touch for a contact.
	 *
	 * @param int    $contact_id  Contact/lead id.
	 * @param array  $raw         Raw fields.
	 * @param string $captured_at ISO 8601 timestamp. Defaults to now.
	 * @return bool
	 */
	public static function capture( $contact_id, array $raw, $captured_at = '' ) {
		$contact_id = absint( $contact_id );

		if ( $contact_id <= 0 ) {
			return false;
		}

		$captured_at = '' !== $captured_at ? $captured_at : gmdate( 'c' );

		if (
			class_exists( '\Nvoos\Core\Application\Crm\AttributionNormalizer' )
			&& class_exists( '\Nvoos\Core\Application\Crm\AttributionMerger' )
			&& class_exists( '\Nvoos\Core\Domain\Crm\AttributionTouch' )
		) {
			$normalizer = new \Nvoos\Core\Application\Crm\AttributionNormalizer();
			$merger     = new \Nvoos\Core\Application\Crm\AttributionMerger();

			$raw['captured_at'] = $captured_at;
			$first              = $normalizer->normalize( $raw, 'first' );
			$last               = $normalizer->normalize( $raw, 'last' );

			if ( ! $first || ! $last ) {
				return false;
			}

			$existing_first = self::touch_from_meta( $contact_id, self::META_FIRST );
			$existing_last  = self::touch_from_meta( $contact_id, self::META_LAST );

			$merged = $merger->merge( $existing_first, $existing_last, $first );
			$merged = $merger->merge( $merged['first'], $merged['last'], $last );

			update_post_meta( $contact_id, self::META_FIRST, $merged['first']->toArray() );
			update_post_meta( $contact_id, self::META_LAST, $merged['last']->toArray() );
		} else {
			$first = self::fallback_touch( $raw, 'first', $captured_at );
			$last  = self::fallback_touch( $raw, 'last', $captured_at );

			if ( ! $first || ! $last ) {
				return false;
			}

			if ( ! get_post_meta( $contact_id, self::META_FIRST, true ) ) {
				update_post_meta( $contact_id, self::META_FIRST, $first );
			}

			update_post_meta( $contact_id, self::META_LAST, $last );
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record(
				'attribution_captured',
				'contact',
				$contact_id,
				array(
					'utm_source' => isset( $raw['utm_source'] ) ? sanitize_text_field( (string) $raw['utm_source'] ) : '',
					'gclid'      => isset( $raw['gclid'] ) ? sanitize_text_field( (string) $raw['gclid'] ) : '',
				)
			);
		}

		/**
		 * Fires after an attribution touch is captured.
		 *
		 * @since 3.5.0
		 *
		 * @param int   $contact_id  Contact/lead id.
		 * @param array $raw         Raw fields.
		 */
		do_action( 'wp_mcp_ai_crm_attribution_captured', $contact_id, $raw );

		return true;
	}

	/**
	 * Capture from the current request's query/post parameters and referrer.
	 *
	 * @param int $contact_id Contact/lead id.
	 * @return bool
	 */
	public static function capture_from_request( $contact_id ) {
		$raw = array();

		foreach ( self::QUERY_KEYS as $key ) {
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Attribution metadata on an already-authorised submission.
				$raw[ $key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Attribution metadata on an already-authorised submission.
			} elseif ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Attribution metadata on an already-authorised submission.
				$raw[ $key ] = sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Attribution metadata on an already-authorised submission.
			}
		}

		$raw = array_filter(
			$raw,
			static function ( $value ) {
				return '' !== trim( (string) $value );
			}
		);

		$referrer = isset( $_SERVER['HTTP_REFERER'] )
			? esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) )
			: '';

		if ( '' !== $referrer ) {
			$raw['referrer'] = $referrer;
		}

		$host = isset( $_SERVER['HTTP_HOST'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) )
			: '';
		$uri  = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '';

		// The landing URL is context for a real acquisition signal, not a
		// signal by itself: every page view has one. Only attach it once a
		// tracking parameter or an external referrer has been captured, so a
		// direct visit with no attribution data never creates a touch.
		if ( '' !== $host && '' !== $uri && array() !== $raw ) {
			$raw['landing_url'] = ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri;
		}

		return self::capture( $contact_id, $raw );
	}

	/**
	 * Read a contact's first/last touch.
	 *
	 * @param int $contact_id Contact/lead id.
	 * @return array{contact_id: int, first: array|null, last: array|null}
	 */
	public static function get( $contact_id ) {
		$contact_id = absint( $contact_id );

		return array(
			'contact_id' => $contact_id,
			'first'      => self::read_touch( $contact_id, self::META_FIRST ),
			'last'       => self::read_touch( $contact_id, self::META_LAST ),
		);
	}

	/**
	 * Read one touch as an array.
	 *
	 * @param int    $contact_id Contact id.
	 * @param string $meta_key   Meta key.
	 * @return array|null
	 */
	private static function read_touch( $contact_id, $meta_key ) {
		$value = get_post_meta( $contact_id, $meta_key, true );

		return is_array( $value ) ? $value : null;
	}

	/**
	 * Rebuild a core touch from stored meta.
	 *
	 * @param int    $contact_id Contact id.
	 * @param string $meta_key   Meta key.
	 * @return \Nvoos\Core\Domain\Crm\AttributionTouch|null
	 */
	private static function touch_from_meta( $contact_id, $meta_key ) {
		$value = self::read_touch( $contact_id, $meta_key );

		if ( null === $value ) {
			return null;
		}

		return \Nvoos\Core\Domain\Crm\AttributionTouch::fromArray( $value );
	}

	/**
	 * Sanitised fallback used when `lib/core` is absent.
	 *
	 * @param array  $raw         Raw fields.
	 * @param string $touch       first|last.
	 * @param string $captured_at ISO 8601 timestamp.
	 * @return array|null
	 */
	private static function fallback_touch( array $raw, $touch, $captured_at ) {
		$fields = array(
			'landing_url',
			'referrer',
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_content',
			'utm_term',
			'gclid',
			'fbclid',
			'msclkid',
			'dclid',
			'fbc',
			'fbp',
			'campaign_id',
			'source',
			'medium',
		);

		$clean = array(
			'touch'       => $touch,
			'captured_at' => $captured_at,
		);

		foreach ( $fields as $key ) {
			if ( ! isset( $raw[ $key ] ) || ! is_scalar( $raw[ $key ] ) ) {
				continue;
			}

			$value = trim( (string) $raw[ $key ] );

			if ( '' === $value ) {
				continue;
			}

			if ( in_array( $key, array( 'landing_url', 'referrer' ), true ) ) {
				$value = esc_url_raw( $value );

				if ( ! preg_match( '#^https?://#i', $value ) ) {
					continue;
				}
			} else {
				$value = sanitize_text_field( $value );
			}

			$clean[ $key ] = $value;
		}

		foreach ( array( 'landing_url', 'referrer', 'utm_source', 'utm_campaign', 'gclid', 'fbclid', 'source' ) as $evidence ) {
			if ( ! empty( $clean[ $evidence ] ) ) {
				return $clean;
			}
		}

		return null;
	}
}
