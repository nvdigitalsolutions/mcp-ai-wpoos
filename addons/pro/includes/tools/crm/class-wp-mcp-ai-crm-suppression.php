<?php
/**
 * CRM suppression status.
 *
 * A boolean "is suppressed" cannot express "I could not check". This class
 * returns one of clear, suppressed or unknown so the pre-send gate can fail
 * closed when the store is broken, while a fresh install with an empty store
 * is still clear.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.4.0
 *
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
 * Suppression status.
 *
 * @since 3.4.0
 */
class WP_MCP_AI_CRM_Suppression {

	/**
	 * DNC option (shared with the engine).
	 *
	 * @var string
	 */
	const DNC_OPTION = 'wp_mcp_ai_crm_dnc_list';

	/**
	 * Initialisation marker.
	 *
	 * @var string
	 */
	const INIT_OPTION = 'wp_mcp_ai_crm_suppression_initialized';

	/**
	 * Clear: checked and not suppressed.
	 *
	 * @var string
	 */
	const STATUS_CLEAR = 'clear';

	/**
	 * Suppressed: a DNC entry or a revoked consent applies.
	 *
	 * @var string
	 */
	const STATUS_SUPPRESSED = 'suppressed';

	/**
	 * Unknown: the store is missing or corrupt, or a backend failed.
	 *
	 * @var string
	 */
	const STATUS_UNKNOWN = 'unknown';

	/**
	 * Resolve the suppression status.
	 *
	 * @param string $identifier Email or phone.
	 * @param string $channel    Channel slug (`all` for any).
	 * @param int    $contact_id Optional contact/lead ID for the consent check.
	 * @return string clear|suppressed|unknown
	 */
	public static function status( $identifier, $channel = 'all', $contact_id = 0 ) {
		$identifier = strtolower( trim( (string) $identifier ) );
		$channel    = sanitize_key( (string) $channel );
		$contact_id = absint( $contact_id );

		if ( '' === $channel ) {
			$channel = 'all';
		}

		/**
		 * Filter the suppression status before the built-in checks.
		 *
		 * Return `clear`, `suppressed` or `unknown` to override; any other
		 * value leaves the built-in resolution in place.
		 *
		 * @since 3.4.0
		 *
		 * @param string|null $status     Status override.
		 * @param string      $identifier Email or phone.
		 * @param string      $channel    Channel slug.
		 * @param int         $contact_id Contact ID.
		 */
		$override = apply_filters( 'wp_mcp_ai_crm_suppression_status', null, $identifier, $channel, $contact_id );
		if ( in_array( $override, array( self::STATUS_CLEAR, self::STATUS_SUPPRESSED, self::STATUS_UNKNOWN ), true ) ) {
			return $override;
		}

		$dnc = get_option( self::DNC_OPTION, null );

		if ( null === $dnc ) {
			// A fresh install has no store yet; create it rather than blocking
			// every send. Once the marker exists, a missing store is corruption.
			if ( ! get_option( self::INIT_OPTION, false ) ) {
				update_option( self::DNC_OPTION, array(), false );
				update_option( self::INIT_OPTION, 1, false );
				$dnc = array();
			} else {
				return self::STATUS_UNKNOWN;
			}
		}

		if ( ! is_array( $dnc ) ) {
			return self::STATUS_UNKNOWN;
		}

		if ( '' !== $identifier && isset( $dnc[ $identifier ] ) ) {
			$channels = (array) $dnc[ $identifier ];
			if ( in_array( 'all', $channels, true ) || in_array( $channel, $channels, true ) ) {
				return self::STATUS_SUPPRESSED;
			}
		}

		// A revoked consent record is a hard suppression for that channel.
		if ( $contact_id > 0 && class_exists( 'WP_MCP_AI_CRM_Consent' ) ) {
			foreach ( WP_MCP_AI_CRM_Consent::get_records( $contact_id ) as $record ) {
				$record_channel = isset( $record['channel'] ) ? sanitize_key( (string) $record['channel'] ) : '';
				$record_status  = isset( $record['status'] ) ? sanitize_key( (string) $record['status'] ) : '';
				if ( 'revoked' !== $record_status ) {
					continue;
				}
				if ( 'all' === $channel || $record_channel === $channel || 'all' === $record_channel ) {
					return self::STATUS_SUPPRESSED;
				}
			}
		}

		return self::STATUS_CLEAR;
	}

	/**
	 * Convenience helper.
	 *
	 * @param string $identifier Email or phone.
	 * @param string $channel    Channel slug.
	 * @param int    $contact_id Optional contact ID.
	 * @return bool
	 */
	public static function is_suppressed( $identifier, $channel = 'all', $contact_id = 0 ) {
		return self::STATUS_SUPPRESSED === self::status( $identifier, $channel, $contact_id );
	}

	/**
	 * Ensure the DNC store exists. Safe to call repeatedly.
	 *
	 * @return void
	 */
	public static function initialize() {
		if ( null === get_option( self::DNC_OPTION, null ) ) {
			update_option( self::DNC_OPTION, array(), false );
		}
		if ( ! get_option( self::INIT_OPTION, false ) ) {
			update_option( self::INIT_OPTION, 1, false );
		}
	}
}
