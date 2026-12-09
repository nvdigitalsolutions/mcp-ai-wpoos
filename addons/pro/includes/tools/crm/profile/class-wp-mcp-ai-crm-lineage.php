<?php
/**
 * CRM lead lineage helpers.
 *
 * Records where a lead came from, which run produced it and what it was
 * deduplicated against. The raw row is hashed, not stored: provenance should
 * not become a second copy of the prospect's data.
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
 * Lineage meta helpers.
 *
 * @since 3.4.0
 */
class WP_MCP_AI_CRM_Lineage {

	/**
	 * Source label (csv, linkedin, gmail, manual, connector slug).
	 *
	 * @var string
	 */
	const META_SOURCE = '_crm_source';

	/**
	 * Canonical source URL.
	 *
	 * @var string
	 */
	const META_SOURCE_URL = '_crm_source_url';

	/**
	 * Actor user ID (0 for a connector).
	 *
	 * @var string
	 */
	const META_SOURCE_ACTOR = '_crm_source_actor';

	/**
	 * Import run identifier.
	 *
	 * @var string
	 */
	const META_SOURCE_RUN_ID = '_crm_source_run_id';

	/**
	 * Optional external dataset/table identifier.
	 *
	 * @var string
	 */
	const META_SOURCE_DATASET_ID = '_crm_source_dataset_id';

	/**
	 * Optional external row identifier.
	 *
	 * @var string
	 */
	const META_SOURCE_ROW_ID = '_crm_source_row_id';

	/**
	 * Existing lead ID when the row was deduplicated.
	 *
	 * @var string
	 */
	const META_DUPLICATE_OF = '_crm_duplicate_of';

	/**
	 * SHA-256 of the normalised row.
	 *
	 * @var string
	 */
	const META_RAW_HASH = '_crm_raw_payload_hash';

	/**
	 * Business profile used.
	 *
	 * @var string
	 */
	const META_PROFILE_SLUG = '_crm_profile_slug';

	/**
	 * Coarse import fit status.
	 *
	 * @var string
	 */
	const META_FIT_STATUS = '_crm_profile_fit_status';

	/**
	 * Coarse import fit score (0–100).
	 *
	 * @var string
	 */
	const META_FIT_SCORE = '_crm_profile_fit_score';

	/**
	 * Coarse import fit reason.
	 *
	 * @var string
	 */
	const META_FIT_REASON = '_crm_profile_fit_reason';

	/**
	 * Fit confidence (verified, inferred, unknown).
	 *
	 * @var string
	 */
	const META_FIT_CONFIDENCE = '_crm_profile_fit_confidence';

	/**
	 * Fit timestamp (UTC ISO-8601); the freshness anchor.
	 *
	 * @var string
	 */
	const META_FIT_AT = '_crm_profile_fit_at';

	/**
	 * Import disposition.
	 *
	 * @var string
	 */
	const META_IMPORT_DISPOSITION = '_crm_import_disposition';

	/**
	 * Build lineage meta for a row.
	 *
	 * @param array $row     Normalised row.
	 * @param array $context Context (`source`, `source_url`, `source_actor`, `source_run_id`, `source_dataset_id`, `source_row_id`).
	 * @return array
	 */
	public static function build( array $row, array $context = array() ) {
		$source = isset( $context['source'] ) ? sanitize_key( $context['source'] ) : 'manual';
		if ( '' === $source ) {
			$source = 'manual';
		}

		$run_id = isset( $context['source_run_id'] ) ? sanitize_text_field( (string) $context['source_run_id'] ) : '';
		if ( '' === $run_id ) {
			$run_id = $source . '-' . gmdate( 'Ymd\THis\Z' ) . '-' . wp_generate_password( 6, false, false );
		}

		$actor = isset( $context['source_actor'] ) ? absint( $context['source_actor'] ) : get_current_user_id();

		$url = '';
		if ( isset( $context['source_url'] ) ) {
			$url = (string) $context['source_url'];
		} elseif ( isset( $row['source_url'] ) ) {
			$url = (string) $row['source_url'];
		}

		$dataset = isset( $context['source_dataset_id'] ) ? sanitize_text_field( (string) $context['source_dataset_id'] ) : '';
		$row_id  = isset( $context['source_row_id'] ) ? sanitize_text_field( (string) $context['source_row_id'] ) : '';
		if ( '' === $row_id && isset( $row['source_row_id'] ) ) {
			$row_id = sanitize_text_field( (string) $row['source_row_id'] );
		}

		return array(
			self::META_SOURCE            => $source,
			self::META_SOURCE_URL        => self::canonicalize_url( $url ),
			self::META_SOURCE_ACTOR      => $actor,
			self::META_SOURCE_RUN_ID     => $run_id,
			self::META_SOURCE_DATASET_ID => $dataset,
			self::META_SOURCE_ROW_ID     => $row_id,
			self::META_RAW_HASH          => self::hash_row( $row ),
		);
	}

	/**
	 * Write lineage meta. Existing source meta is preserved unless `$force`.
	 *
	 * @param int   $lead_id Lead ID.
	 * @param array $meta    Meta map.
	 * @param bool  $force   Overwrite an existing source label.
	 * @return void
	 */
	public static function write( $lead_id, array $meta, $force = false ) {
		$lead_id = absint( $lead_id );
		if ( ! $lead_id ) {
			return;
		}

		foreach ( $meta as $key => $value ) {
			if ( '' === $value || null === $value ) {
				continue;
			}

			if ( ! $force && self::META_SOURCE === $key && '' !== (string) get_post_meta( $lead_id, $key, true ) ) {
				continue;
			}

			update_post_meta( $lead_id, $key, $value );
		}
	}

	/**
	 * Canonicalise a URL: remove fragments and common tracking parameters.
	 * No request is made and the host is not resolved.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	public static function canonicalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		$url   = esc_url_raw( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $url;
		}

		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
		}

		foreach ( array_keys( $query ) as $key ) {
			if ( preg_match( '/^(utm_|gclid$|fbclid$|msclkid$|mc_|_hs|ref$|source$)/i', (string) $key ) ) {
				unset( $query[ $key ] );
			}
		}

		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : 'https';
		$path   = isset( $parts['path'] ) ? $parts['path'] : '';
		$port   = isset( $parts['port'] ) ? ':' . absint( $parts['port'] ) : '';

		return $scheme . '://' . $parts['host'] . $port . $path . ( ! empty( $query ) ? '?' . http_build_query( $query ) : '' );
	}

	/**
	 * Hash a normalised row.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	public static function hash_row( array $row ) {
		$json = wp_json_encode( $row );

		return hash( 'sha256', is_string( $json ) ? $json : '' );
	}

	/**
	 * Read a lead's lineage for the export and admin UI.
	 *
	 * @param int $lead_id Lead ID.
	 * @return array
	 */
	public static function read( $lead_id ) {
		$lead_id = absint( $lead_id );
		$keys    = array(
			'source'             => self::META_SOURCE,
			'source_url'         => self::META_SOURCE_URL,
			'source_run_id'      => self::META_SOURCE_RUN_ID,
			'source_dataset'     => self::META_SOURCE_DATASET_ID,
			'source_row'         => self::META_SOURCE_ROW_ID,
			'duplicate_of'       => self::META_DUPLICATE_OF,
			'fit_status'         => self::META_FIT_STATUS,
			'fit_score'          => self::META_FIT_SCORE,
			'fit_reason'         => self::META_FIT_REASON,
			'fit_confidence'     => self::META_FIT_CONFIDENCE,
			'fit_at'             => self::META_FIT_AT,
			'import_disposition' => self::META_IMPORT_DISPOSITION,
		);

		$out = array();
		foreach ( $keys as $label => $key ) {
			$out[ $label ] = get_post_meta( $lead_id, $key, true );
		}

		return $out;
	}
}
