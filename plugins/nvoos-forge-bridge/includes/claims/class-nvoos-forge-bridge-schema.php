<?php
/**
 * Claim, owner, audit and moderation tables.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the claim tables and their schema version.
 *
 * The owner table exists because MySQL cannot express a partial unique index:
 * a claim history needs many rows per listing, but exactly one primary owner.
 * Keying that table on listing_key makes the database the guarantee, not the
 * application.
 */
class Schema {

	const DB_VERSION        = '1.3.0';
	const OPTION_DB_VERSION = 'nvoos_forge_bridge_claims_db_version';

	const TABLE_CLAIMS      = 'nvoos_claims';
	const TABLE_OWNER       = 'nvoos_listing_owner';
	const TABLE_EVENTS      = 'nvoos_claim_events';
	const TABLE_EDITS       = 'nvoos_listing_edits';
	const TABLE_SESSIONS    = 'nvoos_claim_sessions';
	const TABLE_INVITES     = 'nvoos_claim_invites';
	const TABLE_BRAND_LINKS = 'nvoos_brand_links';

	/**
	 * Fully-qualified table name.
	 *
	 * @param string $name Short table name.
	 * @return string
	 */
	public static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . $name;
	}

	/**
	 * Install or upgrade when the stored version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( self::DB_VERSION === (string) get_option( self::OPTION_DB_VERSION, '' ) ) {
			return;
		}

		self::install();
	}

	/**
	 * Create the tables. Safe to run repeatedly (dbDelta).
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$claims   = self::table( self::TABLE_CLAIMS );
		$owner    = self::table( self::TABLE_OWNER );
		$events   = self::table( self::TABLE_EVENTS );
		$edits    = self::table( self::TABLE_EDITS );
		$sessions = self::table( self::TABLE_SESSIONS );
		$invites  = self::table( self::TABLE_INVITES );
		$links    = self::table( self::TABLE_BRAND_LINKS );

		dbDelta(
			"CREATE TABLE {$claims} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  listing_key varchar(64) NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  role varchar(16) NOT NULL DEFAULT 'primary',
  status varchar(16) NOT NULL DEFAULT 'pending',
  method varchar(24) NOT NULL,
  evidence_ref varchar(255) DEFAULT NULL,
  evidence_hash char(64) DEFAULT NULL,
  verified_at datetime DEFAULT NULL,
  verified_by bigint(20) unsigned DEFAULT NULL,
  expires_at datetime DEFAULT NULL,
  dispute_of bigint(20) unsigned DEFAULT NULL,
  transfer_of bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY by_listing (listing_key,status),
  KEY by_user (user_id,status)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$owner} (
  listing_key varchar(64) NOT NULL,
  claim_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  since datetime NOT NULL,
  PRIMARY KEY  (listing_key),
  KEY by_user (user_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  claim_id bigint(20) unsigned NOT NULL,
  listing_key varchar(64) NOT NULL,
  actor_id bigint(20) unsigned DEFAULT NULL,
  action varchar(40) NOT NULL,
  field varchar(80) DEFAULT NULL,
  old_value text DEFAULT NULL,
  new_value text DEFAULT NULL,
  ip_hash char(64) DEFAULT NULL,
  agent_hash char(64) DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY by_claim (claim_id),
  KEY by_listing (listing_key)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$edits} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  listing_key varchar(64) NOT NULL,
  claim_id bigint(20) unsigned NOT NULL,
  field varchar(80) NOT NULL,
  old_value text DEFAULT NULL,
  proposed_value text DEFAULT NULL,
  status varchar(16) NOT NULL DEFAULT 'pending',
  reviewed_by bigint(20) unsigned DEFAULT NULL,
  reviewed_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY by_listing (listing_key,status)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$sessions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token_hash char(64) NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  family char(36) NOT NULL,
  created_at datetime NOT NULL,
  last_seen_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  revoked_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY by_user (user_id,revoked_at),
  KEY by_family (family),
  KEY by_expiry (expires_at)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$invites} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  listing_key varchar(64) NOT NULL,
  claim_id bigint(20) unsigned NOT NULL,
  inviter_id bigint(20) unsigned NOT NULL,
  email_hash char(64) NOT NULL,
  email_hint varchar(120) NOT NULL DEFAULT '',
  role varchar(16) NOT NULL DEFAULT 'manager',
  token_hash char(64) NOT NULL,
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  accepted_at datetime DEFAULT NULL,
  accepted_user bigint(20) unsigned DEFAULT NULL,
  revoked_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY by_listing (listing_key,accepted_at),
  KEY by_email (email_hash)
) {$charset};"
		);

		// A location sells many brands, so the pair is the unit of identity and
		// the candidate state is a review queue, not a permission. Nothing in
		// this table grants access; a brand claim is a separate claim row.
		dbDelta(
			"CREATE TABLE {$links} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  brand_key varchar(64) NOT NULL,
  listing_key varchar(64) NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'candidate',
  score smallint(5) unsigned NOT NULL DEFAULT 0,
  reasons varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  decided_at datetime DEFAULT NULL,
  decided_by bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY brand_listing (brand_key,listing_key),
  KEY by_brand (brand_key,status),
  KEY by_listing (listing_key,status)
) {$charset};"
		);

		update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );
	}

	/**
	 * Whether the tables are present.
	 *
	 * @return bool
	 */
	public static function installed(): bool {
		global $wpdb;

		$table = self::table( self::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}
}
