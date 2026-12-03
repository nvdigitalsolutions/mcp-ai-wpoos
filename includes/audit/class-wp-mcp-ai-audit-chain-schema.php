<?php
/**
 * Audit chain schema — the durable per-tenant decision ledger.
 *
 * One table holds every signed audit envelope, keyed by tenant and a
 * contiguous sequence. The event JSON is authoritative; the scalar columns
 * exist so the reader and retention pass can filter without decoding rows.
 *
 * ## Why a custom table
 *
 * An option is not a ledger: the existing ring buffer is bounded at 500 rows
 * and cannot carry a chain that must verify years later. This table is
 * append-only from the library's point of view; retention marks rows
 * `archived_at` and never deletes them.
 *
 * @package WP_MCP_AI
 * @since   1.2.30
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema owner for the audit chain table.
 */
final class WP_MCP_AI_Audit_Chain_Schema {

	/**
	 * Base table name.
	 */
	const TABLE = 'mcp_ai_audit_chain';

	/**
	 * Schema version. Bump when the SQL changes.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Option key that records the installed schema version.
	 */
	const SCHEMA_OPTION = 'wp_mcp_ai_audit_chain_schema_version';

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create or upgrade the chain table.
	 *
	 * @return bool True when the table exists after the call.
	 */
	public static function install() {
		global $wpdb;

		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			tenant_id VARCHAR(191) NOT NULL,
			sequence BIGINT(20) UNSIGNED NOT NULL,
			event_id VARCHAR(64) NOT NULL,
			occurred_at DATETIME NOT NULL,
			category VARCHAR(32) NOT NULL DEFAULT 'operational',
			trace_id VARCHAR(191) NOT NULL DEFAULT '',
			action VARCHAR(64) NOT NULL DEFAULT '',
			decision VARCHAR(32) NOT NULL DEFAULT '',
			risk VARCHAR(16) NOT NULL DEFAULT '',
			prev_hash VARCHAR(80) DEFAULT NULL,
			entry_hash VARCHAR(80) NOT NULL,
			event_json LONGTEXT NOT NULL,
			archived_at DATETIME DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY tenant_sequence (tenant_id, sequence),
			UNIQUE KEY event_id (event_id),
			KEY tenant_occurred (tenant_id, occurred_at),
			KEY tenant_archived (tenant_id, archived_at),
			KEY trace_id (trace_id)
		) {$charset_collate};";

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		dbDelta( $sql );

		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, false );

		return self::tables_exist();
	}

	/**
	 * Install only when the recorded schema version is stale.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::SCHEMA_VERSION === (int) get_option( self::SCHEMA_OPTION, 0 ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Whether the chain table exists.
	 *
	 * @return bool
	 */
	public static function tables_exist() {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Direct query on a custom plugin table; WP_Query does not support SHOW TABLES.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		return $found === $table;
	}

	/**
	 * Drop the chain table and forget the schema version.
	 *
	 * Uninstall and test teardown only. The temporary variant is dropped first
	 * because the WP test harness can rewrite CREATE TABLE into a per-connection
	 * TEMPORARY table that shadows the permanent one.
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from a class constant plus the trusted wpdb prefix.
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from a class constant plus the trusted wpdb prefix.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

		delete_option( self::SCHEMA_OPTION );
	}
}
