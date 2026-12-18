<?php
/**
 * NV oOS Docs Hub — Schema installer (Phase 2).
 *
 * Creates and upgrades the three Phase 2 tables via dbDelta:
 * `{prefix}nvoos_docs_feedback` (upgraded from Phase 1),
 * `{prefix}nvoos_docs_events` and `{prefix}nvoos_docs_daily`. Records the
 * schema version in the shared `nvoos_docs_hub_db_version` option.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Events/analytics schema installer.
 *
 * @since 0.8.0
 */
class NV_oOS_Docs_Hub_Events_Installer {

	/**
	 * Current schema version.
	 *
	 * @var string
	 */
	const DB_VERSION = '2';

	/**
	 * Option storing the installed schema version.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'nvoos_docs_hub_db_version';

	/**
	 * Feedback table name.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function feedback_table() {
		global $wpdb;
		return $wpdb->prefix . 'nvoos_docs_feedback';
	}

	/**
	 * Events table name.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function events_table() {
		global $wpdb;
		return $wpdb->prefix . 'nvoos_docs_events';
	}

	/**
	 * Daily rollup table name.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function daily_table() {
		global $wpdb;
		return $wpdb->prefix . 'nvoos_docs_daily';
	}

	/**
	 * All managed table names.
	 *
	 * @since 0.8.0
	 *
	 * @return string[]
	 */
	public static function tables() {
		return array( self::feedback_table(), self::events_table(), self::daily_table() );
	}

	/**
	 * Install/upgrade schema when the stored version is behind.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION === (string) get_option( self::DB_VERSION_OPTION, '' ) ) {
			return;
		}
		self::install();
	}

	/**
	 * Create/upgrade all Phase 2 tables.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$feedback = self::feedback_table();
		$events   = self::events_table();
		$daily    = self::daily_table();

		$feedback_sql = "CREATE TABLE {$feedback} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			slug VARCHAR(200) NOT NULL DEFAULT '',
			kind VARCHAR(20) NOT NULL DEFAULT 'page',
			rating TINYINT NOT NULL DEFAULT 0,
			comment TEXT NULL,
			section_anchor VARCHAR(120) NOT NULL DEFAULT '',
			code_hash VARCHAR(64) NOT NULL DEFAULT '',
			source_class VARCHAR(16) NOT NULL DEFAULT 'human',
			page_url VARCHAR(500) NOT NULL DEFAULT '',
			contact_email VARCHAR(190) NULL,
			status VARCHAR(16) NOT NULL DEFAULT 'open',
			meta LONGTEXT NULL,
			dismissed_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			day DATE NOT NULL,
			PRIMARY KEY  (id),
			KEY day_kind (day, kind),
			KEY slug_kind (slug, kind),
			KEY source_kind (source_class, kind)
		) {$charset};";

		$events_sql = "CREATE TABLE {$events} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			type VARCHAR(32) NOT NULL,
			source_class VARCHAR(16) NOT NULL DEFAULT 'unknown',
			slug VARCHAR(200) NOT NULL DEFAULT '',
			query VARCHAR(200) NOT NULL DEFAULT '',
			result_slug VARCHAR(200) NOT NULL DEFAULT '',
			rating TINYINT NOT NULL DEFAULT 0,
			meta LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			day DATE NOT NULL,
			PRIMARY KEY  (id),
			KEY type_day (type, day),
			KEY slug_type (slug, type),
			KEY day_source (day, source_class)
		) {$charset};";

		$daily_sql = "CREATE TABLE {$daily} (
			day DATE NOT NULL,
			metric VARCHAR(40) NOT NULL,
			slug VARCHAR(200) NOT NULL DEFAULT '',
			value BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (day, metric, slug)
		) {$charset};";

		dbDelta( $feedback_sql );
		dbDelta( $events_sql );
		dbDelta( $daily_sql );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );

		/**
		 * Fires after the Docs Hub schema is installed or upgraded.
		 *
		 * @since 0.8.0
		 *
		 * @param string $version Installed schema version.
		 */
		do_action( 'nvoos_docs_hub_schema_installed', self::DB_VERSION );
	}

	/**
	 * Drop all managed tables (used by uninstall and tests).
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is the site prefix plus a fixed plugin table name.
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}
		delete_option( self::DB_VERSION_OPTION );
	}
}
