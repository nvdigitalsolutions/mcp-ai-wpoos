<?php
/**
 * Eval Dataset Schema
 *
 * Owns the three custom tables behind the Proposal 177 dataset foundry:
 * datasets, their immutable content-addressed versions, and the items a
 * version lists. Items are archived, never deleted; versions are immutable;
 * a version row stores the same manifest the core `DatasetVersion` value
 * object validates, so the row can be re-verified without the original input.
 *
 * ## Migration rules
 *
 * - The installed schema version is tracked in
 *   `wp_mcp_ai_eval_dataset_schema_version`.
 * - `install()` is idempotent and runs `dbDelta()`, which adds columns and
 *   indexes but never drops them. A downgrade therefore needs a manual
 *   migration; `drop_tables()` exists for uninstall and test teardown only.
 * - `maybe_install()` is the cheap per-request check: one autoloaded option
 *   read, and no schema work unless the version has moved. Activation calls
 *   `install()` directly so a fresh site has the tables immediately.
 * - No foreign keys. WordPress core avoids them for portability and
 *   `dbDelta()` does not manage them; referential integrity is enforced by the
 *   repository layer (E2-3/E2-6), not the database.
 *
 * ## Sizes
 *
 * `dataset_key` is `VARCHAR(191)` and every hash is `CHAR(71)`
 * (`sha256:` + 64 hex), so the utf8mb4 unique indexes stay inside the
 * 767-byte limit on older MySQL builds.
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

/**
 * Schema owner for the eval dataset tables.
 */
class WP_MCP_AI_Eval_Dataset_Schema {

	/**
	 * Dataset container table base name.
	 */
	const TABLE_DATASETS = 'mcp_ai_eval_datasets';

	/**
	 * Immutable dataset version table base name.
	 */
	const TABLE_VERSIONS = 'mcp_ai_eval_dataset_versions';

	/**
	 * Dataset item table base name.
	 */
	const TABLE_ITEMS = 'mcp_ai_eval_items';

	/**
	 * Schema version. Bump when the SQL changes.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Option key that records the installed schema version.
	 */
	const SCHEMA_OPTION = 'wp_mcp_ai_eval_dataset_schema_version';

	/**
	 * Full table names, keyed by base name.
	 *
	 * @return array<string,string>
	 */
	public static function get_tables() {
		global $wpdb;

		return array(
			self::TABLE_DATASETS => $wpdb->prefix . self::TABLE_DATASETS,
			self::TABLE_VERSIONS => $wpdb->prefix . self::TABLE_VERSIONS,
			self::TABLE_ITEMS    => $wpdb->prefix . self::TABLE_ITEMS,
		);
	}

	/**
	 * Full datasets table name.
	 *
	 * @return string
	 */
	public static function datasets_table() {
		$tables = self::get_tables();

		return $tables[ self::TABLE_DATASETS ];
	}

	/**
	 * Full versions table name.
	 *
	 * @return string
	 */
	public static function versions_table() {
		$tables = self::get_tables();

		return $tables[ self::TABLE_VERSIONS ];
	}

	/**
	 * Full items table name.
	 *
	 * @return string
	 */
	public static function items_table() {
		$tables = self::get_tables();

		return $tables[ self::TABLE_ITEMS ];
	}

	/**
	 * Create or upgrade the dataset tables.
	 *
	 * Idempotent: `dbDelta()` compares the declared schema with the installed
	 * one and only issues the statements it needs.
	 *
	 * @return bool True when all three tables exist after the call.
	 */
	public static function install() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$tables          = self::get_tables();
		$datasets        = $tables[ self::TABLE_DATASETS ];
		$versions        = $tables[ self::TABLE_VERSIONS ];
		$items           = $tables[ self::TABLE_ITEMS ];

		$sql = "CREATE TABLE {$datasets} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			dataset_key VARCHAR(191) NOT NULL,
			label VARCHAR(191) NOT NULL DEFAULT '',
			created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY dataset_key (dataset_key),
			KEY created_by (created_by)
		) {$charset_collate};

		CREATE TABLE {$versions} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			dataset_id BIGINT(20) UNSIGNED NOT NULL,
			tag VARCHAR(64) NOT NULL,
			schema_hash CHAR(71) NOT NULL,
			content_hash CHAR(71) NOT NULL,
			parent_hash CHAR(71) DEFAULT NULL,
			item_count INT UNSIGNED NOT NULL DEFAULT 0,
			manifest LONGTEXT NOT NULL,
			created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY dataset_content_hash (dataset_id, content_hash),
			KEY dataset_tag (dataset_id, tag, created_at),
			KEY schema_hash (schema_hash)
		) {$charset_collate};

		CREATE TABLE {$items} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			dataset_id BIGINT(20) UNSIGNED NOT NULL,
			item_hash CHAR(71) NOT NULL,
			item_id VARCHAR(64) NOT NULL,
			split VARCHAR(16) NOT NULL DEFAULT 'train',
			input_payload LONGTEXT NOT NULL,
			expected_payload LONGTEXT NOT NULL,
			metadata_payload LONGTEXT DEFAULT NULL,
			provenance_payload LONGTEXT DEFAULT NULL,
			rubric_version VARCHAR(191) DEFAULT NULL,
			archived_at DATETIME DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY dataset_item_hash (dataset_id, item_hash),
			KEY dataset_split (dataset_id, split),
			KEY archived_at (archived_at)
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
	 * Safe to call on every request: the version lives in an autoloaded option,
	 * so the common path costs no query. `install()` is called on activation
	 * for the first-run case.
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
	 * Whether all three dataset tables exist.
	 *
	 * @return bool
	 */
	public static function tables_exist() {
		global $wpdb;

		foreach ( self::get_tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Direct query on custom plugin tables; WP_Query does not support SHOW TABLES.
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

			if ( $found !== $table ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Drop the three dataset tables and forget the schema version.
	 *
	 * Uninstall and test teardown only. Deactivation must not call this: data
	 * loss on a plugin update is worse than a stale table.
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;

		foreach ( self::get_tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from class constants plus the trusted wpdb prefix.
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}

		delete_option( self::SCHEMA_OPTION );
	}
}
