<?php
/**
 * Audit retention — marks expired events archived, never deletes them.
 *
 * Proposal 177 sets two bands: compliance-relevant events default to six years
 * (the HIPAA documentation floor) and routine operational events to six months
 * (the EU AI Act Article 26 floor). Both are options, and both are applied by
 * setting `archived_at`, because an audit trail that deletes itself is not an
 * audit trail.
 *
 * ## The anchor
 *
 * When a band is archived the newest archived `(sequence, entry_hash)` is
 * recorded per tenant. The live chain still verifies end-to-end because the
 * rows remain; the anchor lets an operator prove continuity if they hold only
 * the post-cut slice, whose first event's `prev_hash` equals that hash.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are built from class constants plus the trusted $wpdb->prefix; every value uses a placeholder.

/**
 * Two-band retention for the audit chain.
 */
final class WP_MCP_AI_Audit_Retention {

	/**
	 * Compliance band in years.
	 */
	const OPTION_COMPLIANCE_YEARS = 'wp_mcp_ai_audit_retention_years';

	/**
	 * Operational band in days.
	 */
	const OPTION_OPERATIONAL_DAYS = 'wp_mcp_ai_audit_retention_operational_days';

	/**
	 * Anchor option prefix; the suffix is `md5( tenant_id )`.
	 */
	const OPTION_ANCHOR_PREFIX = 'wp_mcp_ai_audit_archive_anchor_';

	/**
	 * Cron hook.
	 */
	const CRON_HOOK = 'wp_mcp_ai_audit_apply_retention';

	/**
	 * Compliance floor in years.
	 *
	 * @return int
	 */
	public static function compliance_years() {
		$years = (int) get_option( self::OPTION_COMPLIANCE_YEARS, 6 );

		/**
		 * Filter the compliance retention floor.
		 *
		 * @since 1.2.29
		 *
		 * @param int $years Years.
		 */
		return max( 1, (int) apply_filters( 'wp_mcp_ai_audit_retention_compliance_years', $years ) );
	}

	/**
	 * Operational band in days.
	 *
	 * @return int
	 */
	public static function operational_days() {
		$days = (int) get_option( self::OPTION_OPERATIONAL_DAYS, 180 );

		/**
		 * Filter the operational retention band.
		 *
		 * @since 1.2.29
		 *
		 * @param int $days Days.
		 */
		return max( 1, (int) apply_filters( 'wp_mcp_ai_audit_retention_operational_days', $days ) );
	}

	/**
	 * Compute the retention plan for a tenant without changing anything.
	 *
	 * @param string $tenant_id Tenant id.
	 * @return array<string, mixed>
	 */
	public static function plan( $tenant_id ) {
		$tenant_id = trim( (string) $tenant_id );

		$bands = array(
			'compliance'  => self::band( $tenant_id, 'compliance', gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::compliance_years() . ' years' ) ) ),
			'operational' => self::band( $tenant_id, 'operational', gmdate( 'Y-m-d H:i:s', strtotime( '-' . self::operational_days() . ' days' ) ) ),
		);

		$eligible = 0;

		foreach ( $bands as $band ) {
			$eligible += (int) $band['eligible'];
		}

		return array(
			'tenant_id'    => $tenant_id,
			'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'bands'        => $bands,
			'eligible'     => $eligible,
		);
	}

	/**
	 * Mark expired events archived.
	 *
	 * @param string $tenant_id Tenant id.
	 * @return array<string, mixed> Plan plus `archived`.
	 */
	public static function apply( $tenant_id ) {
		global $wpdb;

		$tenant_id = trim( (string) $tenant_id );
		$plan      = self::plan( $tenant_id );
		$table     = WP_MCP_AI_Audit_Chain_Schema::table();
		$now       = gmdate( 'Y-m-d H:i:s' );
		$archived  = 0;
		$anchors   = array();

		foreach ( $plan['bands'] as $name => $band ) {
			if ( (int) $band['eligible'] < 1 ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table; the table name is built from a constant plus the trusted prefix.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET archived_at = %s WHERE tenant_id = %s AND category = %s AND archived_at IS NULL AND occurred_at < %s",
					$now,
					$tenant_id,
					$name,
					$band['cutoff']
				)
			);

			$archived += false === $updated ? 0 : (int) $updated;

			if ( null !== $band['anchor'] ) {
				$anchors[ $name ] = array_merge(
					array(
						'tenant_id'   => $tenant_id,
						'category'    => $name,
						'cutoff'      => $band['cutoff'],
						'archived_at' => $now,
					),
					$band['anchor']
				);
			}
		}

		if ( array() !== $anchors ) {
			update_option( self::anchor_option( $tenant_id ), $anchors, false );
		}

		$plan['archived'] = $archived;

		/**
		 * Fires after a retention pass.
		 *
		 * @since 1.2.29
		 *
		 * @param array<string, mixed> $plan Retention plan with `archived`.
		 */
		do_action( 'wp_mcp_ai_audit_retention_applied', $plan );

		return $plan;
	}

	/**
	 * The stored anchors for a tenant.
	 *
	 * @param string $tenant_id Tenant id.
	 * @return array<string, mixed>
	 */
	public static function anchors( $tenant_id ) {
		$anchors = get_option( self::anchor_option( $tenant_id ), array() );

		return is_array( $anchors ) ? $anchors : array();
	}

	/**
	 * Register the weekly retention callback.
	 *
	 * @return void
	 */
	public static function register_cron_callback() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_all' ) );
	}

	/**
	 * Apply retention to every tenant with a chain.
	 *
	 * @return array<string, int>
	 */
	public static function run_all() {
		$summary = array();

		if ( ! class_exists( 'WP_MCP_AI_Audit_Chain_Store' ) || ! WP_MCP_AI_Audit_Chain_Schema::tables_exist() ) {
			return $summary;
		}

		foreach ( WP_MCP_AI_Audit_Chain_Store::tenant_ids() as $tenant_id ) {
			$result                = self::apply( $tenant_id );
			$summary[ $tenant_id ] = (int) $result['archived'];
		}

		return $summary;
	}

	/**
	 * Describe one retention band.
	 *
	 * @param string $tenant_id Tenant id.
	 * @param string $category  Category.
	 * @param string $cutoff    Cutoff timestamp.
	 * @return array<string, mixed>
	 */
	private static function band( $tenant_id, $category, $cutoff ) {
		global $wpdb;

		if ( '' === $tenant_id ) {
			return array(
				'category' => $category,
				'cutoff'   => $cutoff,
				'eligible' => 0,
				'anchor'   => null,
			);
		}

		$table = WP_MCP_AI_Audit_Chain_Schema::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table; the table name is built from a constant plus the trusted prefix.
		$eligible = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE tenant_id = %s AND category = %s AND archived_at IS NULL AND occurred_at < %s",
				$tenant_id,
				$category,
				$cutoff
			)
		);

		$anchor = null;

		if ( $eligible > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table; the table name is built from a constant plus the trusted prefix.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT sequence, entry_hash FROM {$table} WHERE tenant_id = %s AND category = %s AND archived_at IS NULL AND occurred_at < %s ORDER BY sequence DESC LIMIT 1",
					$tenant_id,
					$category,
					$cutoff
				),
				ARRAY_A
			);

			if ( is_array( $row ) ) {
				$anchor = array(
					'sequence'   => (int) $row['sequence'],
					'entry_hash' => (string) $row['entry_hash'],
				);
			}
		}

		return array(
			'category' => $category,
			'cutoff'   => $cutoff,
			'eligible' => $eligible,
			'anchor'   => $anchor,
		);
	}

	/**
	 * Anchor option name for a tenant.
	 *
	 * @param string $tenant_id Tenant id.
	 * @return string
	 */
	private static function anchor_option( $tenant_id ) {
		return self::OPTION_ANCHOR_PREFIX . md5( (string) $tenant_id );
	}
}
