<?php
/**
 * ACP session store backed by a dedicated WordPress database table.
 *
 * Sessions and their message history used to live in transients. On a host
 * with an external object cache (Redis) a cache flush — Breeze purge, plugin
 * update, Redis eviction — silently deleted every conversation and
 * `session/load` answered `-32002 Resource not found`. The table gives ACP
 * sessions the same durability as the SPA thread tables; only the short-lived
 * cancellation flag stays in a transient.
 *
 * Implements the framework-agnostic `AcpSessionStoreInterface` from lib/core
 * when it is available (PHP 8.2+ with lib/ present). The class is only declared
 * when the interface exists so the plugin remains loadable on PHP 8.1.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( interface_exists( 'Nvoos\\Core\\Domain\\Contract\\AcpSessionStoreInterface' ) && interface_exists( 'Nvoos\\Core\\Domain\\Contract\\AcpProjectionStateInterface' ) ) {

	/**
	 * Database-backed ACP session store.
	 */
	class WP_MCP_AI_ACP_Session_Store implements Nvoos\Core\Domain\Contract\AcpSessionStoreInterface, Nvoos\Core\Domain\Contract\AcpProjectionStateInterface {

		/**
		 * Base table name (without the WordPress table prefix).
		 */
		const TABLE = 'mcp_ai_acp_sessions';

		/**
		 * Schema version. Bump when the SQL changes.
		 */
		const SCHEMA_VERSION = 2;

		/**
		 * Option key recording the installed schema version.
		 */
		const SCHEMA_OPTION = 'wp_mcp_ai_acp_sessions_schema_version';

		/**
		 * Legacy transient prefix for session records (read-through migration).
		 */
		const SESSION_PREFIX = 'acp_sess_';

		/**
		 * Legacy transient prefix for session history (read-through migration).
		 */
		const HISTORY_PREFIX = 'acp_hist_';

		/**
		 * Legacy transient prefix for the per-principal session index.
		 */
		const INDEX_PREFIX = 'acp_idx_';

		/**
		 * Transient prefix for the cancellation flag (ephemeral).
		 */
		const CANCEL_PREFIX = 'acp_cancel_';

		/**
		 * Default session retention in seconds (30 days).
		 *
		 * Filterable via `wp_mcp_ai_acp_session_ttl`.
		 */
		const SESSION_LIFETIME = 2592000;

		/**
		 * Cancellation flag lifetime in seconds (1 hour).
		 */
		const CANCEL_LIFETIME = 3600;

		/**
		 * Throttle key for expired-row cleanup.
		 */
		const CLEANUP_LOCK = 'acp_cleanup_lock';

		/**
		 * Whether the schema check has already run in this request.
		 *
		 * @var bool
		 */
		private static $installed = false;

		/**
		 * Constructor — lazily installs/upgrades the session table.
		 */
		public function __construct() {
			self::maybe_install();
		}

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
		 * Create or upgrade the session table.
		 *
		 * @return bool True when the table exists after the call.
		 */
		public static function install() {
			global $wpdb;

			$table           = self::table();
			$charset_collate = $wpdb->get_charset_collate();

			$sql = "CREATE TABLE {$table} (
				session_id VARCHAR(64) NOT NULL,
				principal_id VARCHAR(191) NOT NULL DEFAULT '',
				tenant_id VARCHAR(64) NOT NULL DEFAULT '',
				assistant_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				cwd TEXT NULL,
				title TEXT NULL,
				record LONGTEXT NOT NULL,
				history LONGTEXT NOT NULL,
				created_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				updated_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				projection_state VARCHAR(16) NOT NULL DEFAULT 'pending',
				projected_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (session_id),
				KEY principal_tenant_updated (principal_id, tenant_id, updated_at),
				KEY updated_at (updated_at),
				KEY projection_state_updated (projection_state, updated_at)
			) {$charset_collate};";

			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}

			dbDelta( $sql );

			$ready = self::tables_exist();

			if ( $ready ) {
				update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, true );
			}

			self::$installed = $ready;

			return $ready;
		}

		/**
		 * Install the table when the recorded schema version is stale.
		 *
		 * @return void
		 */
		public static function maybe_install() {
			if ( self::$installed ) {
				return;
			}

			if ( self::SCHEMA_VERSION === (int) get_option( self::SCHEMA_OPTION, 0 ) ) {
				self::$installed = true;
				return;
			}

			self::install();
		}

		/**
		 * Whether the session table exists and is readable.
		 *
		 * Probes the table with a SELECT rather than SHOW TABLES so it also sees
		 * the temporary table WordPress swaps in during the PHPUnit run.
		 *
		 * @return bool
		 */
		public static function tables_exist() {
			global $wpdb;

			$table = self::table();

			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Existence probe on a custom plugin table; the table name is built from $wpdb->prefix and a class constant.
			$result = $wpdb->query( "SELECT 1 FROM {$table} LIMIT 1" );
			$wpdb->suppress_errors( $suppress );

			return false !== $result;
		}

		/**
		 * Persist a new session record.
		 *
		 * @param array $record Session fields.
		 * @return array Stored record.
		 */
		public function create( array $record ): array {
			$id = isset( $record['session_id'] ) ? (string) $record['session_id'] : '';

			if ( '' === $id ) {
				$id                   = 'sess_' . bin2hex( random_bytes( 16 ) );
				$record['session_id'] = $id;
			}

			$record['messages'] = array();
			$record             = $this->normalize_record( $record );

			if ( ! $this->persist( $record, array() ) ) {
				// Degrade to transients when the table cannot be created.
				set_transient( self::SESSION_PREFIX . $id, $record, $this->ttl() );
				set_transient( self::HISTORY_PREFIX . $id, array(), $this->ttl() );
			}

			$this->maybe_cleanup();

			return $record;
		}

		/**
		 * Find a session record.
		 *
		 * @param string $session_id Session ID.
		 * @return array|null
		 */
		public function find( string $session_id ): ?array {
			$session_id = (string) $session_id;
			$row        = $this->row( $session_id );

			if ( null !== $row ) {
				if ( $this->is_expired( absint( $row['updated_at'] ) ) ) {
					$this->delete_row( $session_id );
					return null;
				}

				return $this->record_from_row( $row );
			}

			return $this->migrate_legacy( $session_id );
		}

		/**
		 * Patch a session record.
		 *
		 * @param string $session_id Session ID.
		 * @param array  $patch      Fields to merge.
		 * @return array|null
		 */
		public function update( string $session_id, array $patch ): ?array {
			$record = $this->find( $session_id );

			if ( null === $record ) {
				return null;
			}

			if ( ! array_key_exists( 'updated_at', $patch ) ) {
				$patch['updated_at'] = time();
			}

			$record               = array_merge( $record, $patch );
			$record['session_id'] = (string) $session_id;
			$record               = $this->normalize_record( $record );

			if ( ! $this->persist( $record ) ) {
				set_transient( self::SESSION_PREFIX . $session_id, $record, $this->ttl() );
			}

			return $record;
		}

		/**
		 * Delete a session and its history.
		 *
		 * @param string $session_id Session ID.
		 */
		public function delete( string $session_id ): void {
			$this->delete_row( $session_id );

			delete_transient( self::SESSION_PREFIX . $session_id );
			delete_transient( self::HISTORY_PREFIX . $session_id );
			delete_transient( self::CANCEL_PREFIX . $session_id );
		}

		/**
		 * List sessions for one principal/tenant, newest first.
		 *
		 * @param string      $principal_id Principal identifier.
		 * @param string      $tenant_id    Tenant identifier.
		 * @param string|null $cwd          Optional cwd filter.
		 * @param string|null $cursor       Opaque offset cursor.
		 * @param int         $limit        Page size.
		 * @return array{sessions: list<array>, nextCursor?: string}
		 */
		public function listForPrincipal(
			string $principal_id,
			string $tenant_id,
			?string $cwd = null,
			?string $cursor = null,
			int $limit = 50
		): array {
			global $wpdb;

			if ( '' === $principal_id ) {
				return array( 'sessions' => array() );
			}

			$table  = self::table();
			$limit  = max( 1, $limit );
			$offset = null !== $cursor && ctype_digit( (string) $cursor ) ? (int) $cursor : 0;
			$cutoff = time() - $this->ttl();

			$where  = 'WHERE principal_id = %s AND tenant_id = %s AND updated_at >= %d';
			$params = array( $principal_id, $tenant_id, $cutoff );

			if ( null !== $cwd && '' !== $cwd ) {
				$where   .= ' AND cwd = %s';
				$params[] = $cwd;
			}

			$params[] = $limit + 1;
			$params[] = $offset;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} {$where} ORDER BY updated_at DESC, session_id ASC LIMIT %d OFFSET %d",
					$params
				),
				ARRAY_A
			);
			// phpcs:enable

			$rows     = is_array( $rows ) ? $rows : array();
			$has_more = count( $rows ) > $limit;

			if ( $has_more ) {
				array_pop( $rows );
			}

			$sessions = array();

			foreach ( $rows as $row ) {
				$sessions[] = $this->record_from_row( $row );
			}

			$out = array( 'sessions' => $sessions );

			if ( $has_more ) {
				$out['nextCursor'] = (string) ( $offset + $limit );
			}

			return $out;
		}

		/**
		 * Append a message to session history.
		 *
		 * @param string $session_id   Session ID.
		 * @param array  $message      Message record.
		 * @param int    $max_messages History cap.
		 */
		public function appendMessage( string $session_id, array $message, int $max_messages = 200 ): void {
			$record = $this->find( $session_id );

			if ( null === $record ) {
				return;
			}

			$history   = $this->getHistory( $session_id );
			$history[] = $message;

			$max_messages = max( 1, $max_messages );

			if ( count( $history ) > $max_messages ) {
				$history = array_slice( $history, -$max_messages );
			}

			$record['updated_at'] = time();
			$record               = $this->normalize_record( $record );

			if ( ! $this->persist( $record, $history ) ) {
				set_transient( self::SESSION_PREFIX . $session_id, $record, $this->ttl() );
				set_transient( self::HISTORY_PREFIX . $session_id, $history, $this->ttl() );
			}
		}

		/**
		 * Retrieve stored session history.
		 *
		 * @param string $session_id Session ID.
		 * @return list<array>
		 */
		public function getHistory( string $session_id ): array {
			$row = $this->row( $session_id );

			if ( null === $row ) {
				// Migrate a legacy transient-backed session (and its history).
				if ( null !== $this->migrate_legacy( (string) $session_id ) ) {
					$row = $this->row( $session_id );
				}
			}

			if ( null === $row ) {
				$legacy = get_transient( self::HISTORY_PREFIX . $session_id );

				return is_array( $legacy ) ? array_values( $legacy ) : array();
			}

			$history = json_decode( (string) $row['history'], true );

			return is_array( $history ) ? array_values( $history ) : array();
		}

		/**
		 * Set or clear the session cancellation flag.
		 *
		 * @param string $session_id Session ID.
		 * @param bool   $cancelled  Cancellation state.
		 */
		public function setCancel( string $session_id, bool $cancelled = true ): void {
			if ( $cancelled ) {
				set_transient( self::CANCEL_PREFIX . $session_id, 1, self::CANCEL_LIFETIME );
			} else {
				delete_transient( self::CANCEL_PREFIX . $session_id );
			}
		}

		/**
		 * Whether the session has an active cancellation flag.
		 *
		 * @param string $session_id Session ID.
		 * @return bool
		 */
		public function isCancelled( string $session_id ): bool {
			return (bool) get_transient( self::CANCEL_PREFIX . $session_id );
		}

		/**
		 * Record the transcript-projection state for a session row.
		 *
		 * Updates only the two state columns so a concurrent record write cannot
		 * be clobbered by a reconciliation pass.
		 *
		 * @param string $session_id Session ID.
		 * @param string $state      One of pending|synced|failed|skipped.
		 * @param int    $at         Unix timestamp of the transition.
		 */
		public function markProjectionState( string $session_id, string $state, int $at ): void {
			global $wpdb;

			$allowed = array(
				Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::PENDING,
				Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::SYNCED,
				Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::FAILED,
				Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::SKIPPED,
			);

			if ( ! in_array( $state, $allowed, true ) ) {
				return;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Targeted update on the plugin's own ACP session table.
			$wpdb->update(
				self::table(),
				array(
					'projection_state' => $state,
					'projected_at'     => max( 0, $at ),
				),
				array( 'session_id' => (string) $session_id ),
				array( '%s', '%d' ),
				array( '%s' )
			);
		}

		/**
		 * List sessions whose transcript projection is pending or failed, oldest first.
		 *
		 * @param int  $limit           Maximum rows to return.
		 * @param bool $include_skipped Also include rows previously recorded as skipped.
		 * @return list<array{session_id: string, updated_at: int, projection_state: string}>
		 */
		public function listUnprojected( int $limit = 100, bool $include_skipped = false ): array {
			global $wpdb;

			$table = self::table();
			$limit = max( 1, $limit );

			$states = array(
				Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::PENDING,
				Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::FAILED,
			);

			if ( $include_skipped ) {
				$states[] = Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::SKIPPED;
			}

			$placeholders = implode( ', ', array_fill( 0, count( $states ), '%s' ) );
			$params       = $states;
			$params[]     = time() - $this->ttl();
			$params[]     = $limit;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholder count comes from the interpolated IN list built above.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT session_id, updated_at, projection_state FROM {$table} WHERE projection_state IN ({$placeholders}) AND updated_at >= %d ORDER BY updated_at ASC, session_id ASC LIMIT %d",
					$params
				),
				ARRAY_A
			);
			// phpcs:enable

			$out = array();

			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$out[] = array(
					'session_id'       => isset( $row['session_id'] ) ? (string) $row['session_id'] : '',
					'updated_at'       => isset( $row['updated_at'] ) ? absint( $row['updated_at'] ) : 0,
					'projection_state' => isset( $row['projection_state'] ) ? (string) $row['projection_state'] : '',
				);
			}

			return $out;
		}

		/**
		 * Effective session retention in seconds.
		 *
		 * @return int
		 */
		private function ttl() {
			/**
			 * Filter the ACP session retention window in seconds.
			 *
			 * @param int $ttl Retention in seconds (default 30 days).
			 */
			$ttl = (int) apply_filters( 'wp_mcp_ai_acp_session_ttl', self::SESSION_LIFETIME );

			return max( 60, $ttl );
		}

		/**
		 * Whether a stored session is past its retention window.
		 *
		 * @param int $updated_at Last update timestamp.
		 * @return bool
		 */
		private function is_expired( $updated_at ) {
			return $updated_at > 0 && ( time() - $updated_at ) > $this->ttl();
		}

		/**
		 * Canonicalise a session record's field types.
		 *
		 * @param array $record Session record.
		 * @return array
		 */
		private function normalize_record( array $record ) {
			$record['session_id']   = isset( $record['session_id'] ) ? (string) $record['session_id'] : ( isset( $record['id'] ) ? (string) $record['id'] : '' );
			$record['principal_id'] = isset( $record['principal_id'] ) ? (string) $record['principal_id'] : '';
			$record['tenant_id']    = isset( $record['tenant_id'] ) ? (string) $record['tenant_id'] : '';
			$record['assistant_id'] = isset( $record['assistant_id'] ) ? absint( $record['assistant_id'] ) : 0;
			$record['cwd']          = isset( $record['cwd'] ) && is_string( $record['cwd'] ) ? $record['cwd'] : '/';
			$record['title']        = isset( $record['title'] ) && is_string( $record['title'] ) ? $record['title'] : '';
			$record['created_at']   = isset( $record['created_at'] ) ? absint( $record['created_at'] ) : time();
			$record['updated_at']   = isset( $record['updated_at'] ) ? absint( $record['updated_at'] ) : time();
			$record['messages']     = isset( $record['messages'] ) && is_array( $record['messages'] ) ? $record['messages'] : array();
			$record['config']       = isset( $record['config'] ) && is_array( $record['config'] ) ? $record['config'] : array();
			$record['cancelled']    = ! empty( $record['cancelled'] );
			$record['user_id']      = isset( $record['user_id'] ) ? absint( $record['user_id'] ) : 0;

			// Legacy records may predate the canonical user_id field; derive it
			// from the stable user principal when possible.
			if ( 0 === $record['user_id'] && preg_match( '/^wp:user:(\d+)$/', (string) $record['principal_id'], $matches ) ) {
				$record['user_id'] = (int) $matches[1];
			}

			return $record;
		}

		/**
		 * Decode a stored row into a session record.
		 *
		 * @param array $row Database row.
		 * @return array
		 */
		private function record_from_row( array $row ) {
			$record = json_decode( (string) $row['record'], true );

			if ( ! is_array( $record ) ) {
				$record = array();
			}

			// Scalar columns are authoritative for the indexed fields.
			$record['session_id']   = (string) $row['session_id'];
			$record['principal_id'] = (string) $row['principal_id'];
			$record['tenant_id']    = (string) $row['tenant_id'];
			$record['assistant_id'] = absint( $row['assistant_id'] );
			$record['cwd']          = isset( $row['cwd'] ) ? (string) $row['cwd'] : '/';
			$record['title']        = isset( $row['title'] ) ? (string) $row['title'] : '';
			$record['created_at']   = absint( $row['created_at'] );
			$record['updated_at']   = absint( $row['updated_at'] );

			return $this->normalize_record( $record );
		}

		/**
		 * Fetch the raw row for a session id.
		 *
		 * @param string $session_id Session ID.
		 * @return array|null
		 */
		private function row( $session_id ) {
			global $wpdb;

			$table = self::table();

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE session_id = %s", $session_id ),
				ARRAY_A
			);
			// phpcs:enable

			return is_array( $row ) ? $row : null;
		}

		/**
		 * Persist a record row.
		 *
		 * @param array      $record  Session record.
		 * @param array|null $history History list, or null to keep the stored history.
		 * @return bool
		 */
		private function persist( array $record, $history = null ) {
			global $wpdb;

			$record = $this->normalize_record( $record );
			$id     = $record['session_id'];

			if ( '' === $id ) {
				return false;
			}

			$encoded = wp_json_encode( $record, JSON_INVALID_UTF8_SUBSTITUTE );

			$data = array(
				'session_id'       => $id,
				'principal_id'     => $record['principal_id'],
				'tenant_id'        => $record['tenant_id'],
				'assistant_id'     => $record['assistant_id'],
				'cwd'              => $record['cwd'],
				'title'            => $record['title'],
				'record'           => is_string( $encoded ) ? $encoded : '{}',
				'created_at'       => $record['created_at'],
				'updated_at'       => $record['updated_at'],
				'projection_state' => Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::PENDING,
				'projected_at'     => 0,
			);

			$format = array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%d' );

			if ( null !== $history ) {
				$encoded_history = wp_json_encode( array_values( $history ), JSON_INVALID_UTF8_SUBSTITUTE );

				$data['history'] = is_string( $encoded_history ) ? $encoded_history : '[]';
				$format[]        = '%s';
			}

			$existing = $this->row( $id );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( null === $existing ) {
				if ( ! isset( $data['history'] ) ) {
					$data['history'] = '[]';
					$format[]        = '%s';
				}

				$saved = $wpdb->insert( self::table(), $data, $format );
			} else {
				$saved = $wpdb->update( self::table(), $data, array( 'session_id' => $id ), $format, array( '%s' ) );
			}
			// phpcs:enable

			return false !== $saved;
		}

		/**
		 * Delete a stored row.
		 *
		 * @param string $session_id Session ID.
		 */
		private function delete_row( $session_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( self::table(), array( 'session_id' => (string) $session_id ), array( '%s' ) );
		}

		/**
		 * Migrate a legacy transient-backed session into the table.
		 *
		 * Handles both the transient-era v2 records (`session_id` /
		 * `principal_id` / `tenant_id`) and the original pre-3.5 records
		 * (`id` / `user_id` / `messages`).
		 *
		 * @param string $session_id Session ID.
		 * @return array|null Session record, or null when no legacy record exists.
		 */
		private function migrate_legacy( $session_id ) {
			$legacy = get_transient( self::SESSION_PREFIX . $session_id );

			if ( ! is_array( $legacy ) ) {
				return null;
			}

			$history = array();
			$stored  = get_transient( self::HISTORY_PREFIX . $session_id );

			if ( is_array( $stored ) ) {
				$history = array_values( $stored );
			}

			if ( isset( $legacy['session_id'], $legacy['principal_id'] ) ) {
				$record = $legacy;
			} else {
				$user_id = isset( $legacy['user_id'] ) ? absint( $legacy['user_id'] ) : 0;

				$record = array(
					'session_id'   => $session_id,
					'principal_id' => $user_id > 0 ? 'wp:user:' . $user_id : '',
					'tenant_id'    => (string) get_current_blog_id(),
					'assistant_id' => 0,
					'cwd'          => '/',
					'title'        => '',
					'created_at'   => isset( $legacy['created_at'] ) ? absint( $legacy['created_at'] ) : time(),
					'updated_at'   => isset( $legacy['updated_at'] ) ? absint( $legacy['updated_at'] ) : time(),
					'messages'     => array(),
					'config'       => isset( $legacy['config'] ) && is_array( $legacy['config'] ) ? $legacy['config'] : array(),
					'cancelled'    => false,
				);

				if ( array() === $history && ! empty( $legacy['messages'] ) && is_array( $legacy['messages'] ) ) {
					foreach ( $legacy['messages'] as $message ) {
						if ( is_array( $message ) ) {
							$history[] = $message;
						}
					}
				}
			}

			$record['session_id'] = (string) $session_id;
			$record               = $this->normalize_record( $record );

			if ( $this->is_expired( $record['updated_at'] ) ) {
				delete_transient( self::SESSION_PREFIX . $session_id );
				delete_transient( self::HISTORY_PREFIX . $session_id );

				return null;
			}

			// Keep the legacy transient in place if the table write failed so
			// the session is not lost while the table is unavailable.
			if ( $this->persist( $record, $history ) ) {
				delete_transient( self::SESSION_PREFIX . $session_id );
				delete_transient( self::HISTORY_PREFIX . $session_id );
			}

			return $record;
		}

		/**
		 * Delete expired session rows, throttled to once per hour.
		 *
		 * @return void
		 */
		private function maybe_cleanup() {
			if ( get_transient( self::CLEANUP_LOCK ) ) {
				return;
			}

			set_transient( self::CLEANUP_LOCK, 1, HOUR_IN_SECONDS );

			global $wpdb;

			$table  = self::table();
			$cutoff = time() - $this->ttl();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE updated_at < %d", $cutoff ) );
		}
	}
}
