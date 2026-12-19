<?php
/**
 * NV oOS Docs Hub — Feedback storage.
 *
 * Creates the dedicated `{prefix}nvoos_docs_feedback` table and provides the
 * validated insert API used by the Docs MCP `submit_feedback` tool in Phase 1
 * and by the public feedback REST endpoints in Phase 2.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feedback store.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_Feedback {

	/**
	 * Schema version for the feedback table.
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
	 * Full table name for the current site.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function table_name() {
		if ( class_exists( 'NV_oOS_Docs_Hub_Events_Installer' ) ) {
			return NV_oOS_Docs_Hub_Events_Installer::feedback_table();
		}
		global $wpdb;
		return $wpdb->prefix . 'nvoos_docs_feedback';
	}

	/**
	 * Install or upgrade the feedback table when needed.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION === (string) get_option( self::DB_VERSION_OPTION, '' ) ) {
			return;
		}
		self::install();
	}

	/**
	 * Create/upgrade the feedback table and record the schema version.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function install() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Events_Installer' ) ) {
			require_once __DIR__ . '/class-nvoos-docs-hub-events-installer.php';
		}
		NV_oOS_Docs_Hub_Events_Installer::install();
	}

	/**
	 * Normalize a feedback target (slug, path, or full URL) into a slug.
	 *
	 * @since 0.7.0
	 *
	 * @param string $target Raw slug/path/URL.
	 * @return string Sanitized slug or empty string when invalid.
	 */
	public static function normalize_target( $target ) {
		$target = trim( (string) $target );
		if ( '' === $target ) {
			return '';
		}

		// Strip query string and fragment first.
		$target = (string) preg_replace( '/[?#].*$/', '', $target );

		// Full or root-relative URL → path.
		if ( preg_match( '#^https?://#i', $target ) ) {
			$path   = function_exists( 'wp_parse_url' ) ? wp_parse_url( $target, PHP_URL_PATH ) : parse_url( $target, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$target = is_string( $path ) ? $path : '';
		}

		// Strip a leading Markdown route base (`/docs/...`).
		$base = NV_oOS_Docs_Hub_Llms::route_base();
		$path = trim( $target, '/' );
		if ( '' !== $base && 0 === strpos( $path, $base . '/' ) ) {
			$path = substr( $path, strlen( $base ) + 1 );
		}

		// Drop a trailing `.md`.
		$path = (string) preg_replace( '/\.md$/i', '', $path );

		$path = sanitize_text_field( $path );
		$path = trim( $path, '/' );
		return preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $path ) ? $path : '';
	}

	/**
	 * Insert a validated feedback row.
	 *
	 * @since 0.7.0
	 *
	 * @param array $args Feedback fields: slug, kind, rating, comment, section_anchor,
	 *                    code_hash, source_class, page_url, contact_email, meta.
	 * @return int|WP_Error Inserted row ID or WP_Error.
	 */
	public static function add( $args ) {
		global $wpdb;

		$args = is_array( $args ) ? $args : array();

		$slug = isset( $args['slug'] ) ? self::normalize_target( (string) $args['slug'] ) : '';
		if ( '' === $slug ) {
			return new WP_Error( 'invalid_params', __( 'A valid page slug is required.', 'nvoos-docs-hub' ) );
		}

		$allowed_kinds = array( 'page', 'section', 'code', 'suggestion', 'agent', 'ai' );
		$kind          = isset( $args['kind'] ) ? sanitize_key( (string) $args['kind'] ) : 'page';
		if ( ! in_array( $kind, $allowed_kinds, true ) ) {
			$kind = 'page';
		}

		$rating = isset( $args['rating'] ) ? (int) $args['rating'] : 0;
		$rating = max( -1, min( 1, $rating ) );

		$comment = isset( $args['comment'] ) ? sanitize_textarea_field( (string) $args['comment'] ) : '';
		$comment = trim( $comment );
		if ( function_exists( 'mb_substr' ) ) {
			$comment = mb_substr( $comment, 0, 2000 );
		} else {
			$comment = substr( $comment, 0, 2000 );
		}

		if ( 0 === $rating && '' === $comment ) {
			return new WP_Error( 'invalid_params', __( 'Feedback requires a rating or a comment.', 'nvoos-docs-hub' ) );
		}

		$anchor = isset( $args['section_anchor'] ) ? sanitize_title( (string) $args['section_anchor'] ) : '';
		$anchor = substr( $anchor, 0, 120 );

		$code_hash = isset( $args['code_hash'] ) ? (string) preg_replace( '/[^a-f0-9]/i', '', (string) $args['code_hash'] ) : '';
		$code_hash = substr( strtolower( $code_hash ), 0, 64 );

		$allowed_sources = array( 'human', 'agent', 'crawler', 'unknown' );
		$source_class    = isset( $args['source_class'] ) ? sanitize_key( (string) $args['source_class'] ) : 'human';
		if ( ! in_array( $source_class, $allowed_sources, true ) ) {
			$source_class = 'unknown';
		}

		$page_url = isset( $args['page_url'] ) ? esc_url_raw( (string) $args['page_url'] ) : '';
		$page_url = substr( $page_url, 0, 500 );

		$email = '';
		if ( isset( $args['contact_email'] ) && '' !== $args['contact_email'] ) {
			$candidate = sanitize_email( (string) $args['contact_email'] );
			if ( is_email( $candidate ) ) {
				$email = $candidate;
			}
		}

		$meta = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : array();
		if ( isset( $args['reason'] ) && '' !== (string) $args['reason'] ) {
			$reason  = sanitize_key( (string) $args['reason'] );
			$reasons = array( 'inaccurate', 'outdated', 'missing_examples', 'confusing', 'broken_link', 'other' );
			if ( in_array( $reason, $reasons, true ) ) {
				$meta['reason'] = $reason;
			}
		}
		$meta_json = empty( $meta ) ? null : wp_json_encode( $meta );

		$now = gmdate( 'Y-m-d H:i:s' );
		$day = gmdate( 'Y-m-d' );

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table_name(),
			array(
				'slug'           => $slug,
				'kind'           => $kind,
				'rating'         => $rating,
				'comment'        => $comment,
				'section_anchor' => $anchor,
				'code_hash'      => $code_hash,
				'source_class'   => $source_class,
				'page_url'       => $page_url,
				'contact_email'  => '' !== $email ? $email : null,
				'status'         => 'open',
				'meta'           => $meta_json,
				'created_at'     => $now,
				'day'            => $day,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'db_error', __( 'Could not save feedback.', 'nvoos-docs-hub' ) );
		}

		$id = (int) $wpdb->insert_id;

		/**
		 * Fires after a feedback row is recorded.
		 *
		 * @since 0.8.0
		 *
		 * @param int   $id   Feedback row id.
		 * @param array $args Inserted feedback fields.
		 */
		do_action( 'nvoos_docs_hub_feedback_recorded', $id, $args );

		if ( class_exists( 'NV_oOS_Docs_Hub_Events' ) ) {
			NV_oOS_Docs_Hub_Events::record(
				'feedback',
				array(
					'slug'         => $slug,
					'rating'       => $rating,
					'source_class' => $source_class,
					'meta'         => array( 'kind' => $kind ),
				)
			);
		}

		return $id;
	}

	/**
	 * Query feedback rows for the admin list / export.
	 *
	 * @since 0.8.0
	 *
	 * @param array $args Filters: since, until, kind, rating, slug, source_class,
	 *                    dismissed (''|'open'|'dismissed'), page, per_page.
	 * @return array{items:array,total:int,pages:int}
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		$args  = is_array( $args ) ? $args : array();
		$table = self::table_name();

		$where  = array( '1=1' );
		$params = array();

		$since = isset( $args['since'] ) ? self::sanitize_date( (string) $args['since'] ) : '';
		$until = isset( $args['until'] ) ? self::sanitize_date( (string) $args['until'] ) : '';
		if ( '' !== $since ) {
			$where[]  = 'day >= %s';
			$params[] = $since;
		}
		if ( '' !== $until ) {
			$where[]  = 'day <= %s';
			$params[] = $until;
		}

		if ( isset( $args['kind'] ) && '' !== (string) $args['kind'] ) {
			$kind = sanitize_key( (string) $args['kind'] );
			if ( in_array( $kind, array( 'page', 'section', 'code', 'suggestion', 'agent', 'ai' ), true ) ) {
				$where[]  = 'kind = %s';
				$params[] = $kind;
			}
		}

		if ( isset( $args['rating'] ) && '' !== (string) $args['rating'] ) {
			$rating   = 'up' === $args['rating'] ? 1 : ( 'down' === $args['rating'] ? -1 : (int) $args['rating'] );
			$rating   = max( -1, min( 1, $rating ) );
			$where[]  = 'rating = %d';
			$params[] = $rating;
		}

		if ( isset( $args['slug'] ) && '' !== (string) $args['slug'] ) {
			$slug     = self::normalize_target( (string) $args['slug'] );
			$where[]  = 'slug = %s';
			$params[] = '' !== $slug ? $slug : (string) $args['slug'];
		}

		if ( isset( $args['source_class'] ) && '' !== (string) $args['source_class'] ) {
			$source   = sanitize_key( (string) $args['source_class'] );
			$where[]  = 'source_class = %s';
			$params[] = $source;
		}

		$dismissed = isset( $args['dismissed'] ) ? (string) $args['dismissed'] : '';
		if ( 'open' === $dismissed ) {
			$where[] = 'dismissed_at IS NULL';
		} elseif ( 'dismissed' === $dismissed ) {
			$where[] = 'dismissed_at IS NOT NULL';
		}

		$per_page = isset( $args['per_page'] ) ? (int) $args['per_page'] : 20;
		$per_page = $per_page > 0 ? max( 1, min( 100, $per_page ) ) : 20;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$offset   = ( $page - 1 ) * $per_page;

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table and prepared WHERE fragments.
		$total = (int) ( empty( $params ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table and prepared WHERE fragments.

		$select = 'id, slug, kind, rating, comment, section_anchor, code_hash, source_class, page_url, status, dismissed_at, created_at, day';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table and column list are fixed plugin strings.
		$list_sql    = "SELECT {$select} FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
		$list_params = array_merge( $params, array( $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table and prepared WHERE fragments.
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table and prepared WHERE fragments.

		$items = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$items[] = array(
				'id'             => (int) $row['id'],
				'slug'           => (string) $row['slug'],
				'kind'           => (string) $row['kind'],
				'rating'         => (int) $row['rating'],
				'comment'        => (string) ( $row['comment'] ?? '' ),
				'section_anchor' => (string) $row['section_anchor'],
				'code_hash'      => (string) $row['code_hash'],
				'source_class'   => (string) $row['source_class'],
				'page_url'       => (string) $row['page_url'],
				'status'         => (string) $row['status'],
				'dismissed_at'   => $row['dismissed_at'] ? (string) $row['dismissed_at'] : null,
				'created_at'     => (string) $row['created_at'],
				'day'            => (string) $row['day'],
			);
		}

		return array(
			'items' => $items,
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Fetch a single feedback row by id.
	 *
	 * @since 0.8.0
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return null;
		}
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table name.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Mark a feedback row as dismissed.
	 *
	 * @since 0.8.0
	 *
	 * @param int $id Row id.
	 * @return bool
	 */
	public static function dismiss( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table name.
		$updated = $wpdb->update(
			$table,
			array( 'dismissed_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
		if ( false === $updated ) {
			return false;
		}
		return true;
	}

	/**
	 * Validate a Y-m-d date string.
	 *
	 * @since 0.8.0
	 *
	 * @param string $date Candidate date.
	 * @return string Valid date or empty string.
	 */
	private static function sanitize_date( $date ) {
		$date = trim( (string) $date );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
	}
}
