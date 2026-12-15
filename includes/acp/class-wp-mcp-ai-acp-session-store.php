<?php
/**
 * ACP session store backed by WordPress transients.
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

if ( interface_exists( 'Nvoos\\Core\\Domain\\Contract\\AcpSessionStoreInterface' ) ) {

	/**
	 * Transient-backed ACP session store.
	 */
	class WP_MCP_AI_ACP_Session_Store implements Nvoos\Core\Domain\Contract\AcpSessionStoreInterface {

		/**
		 * Session record transient prefix.
		 */
		const SESSION_PREFIX = 'acp_sess_';

		/**
		 * Session history transient prefix.
		 */
		const HISTORY_PREFIX = 'acp_hist_';

		/**
		 * Per-principal index transient prefix.
		 */
		const INDEX_PREFIX = 'acp_idx_';

		/**
		 * Cancellation flag transient prefix.
		 */
		const CANCEL_PREFIX = 'acp_cancel_';

		/**
		 * Session lifetime in seconds (24 hours).
		 */
		const SESSION_LIFETIME = 86400;

		/**
		 * Maximum sessions retained per principal index.
		 */
		const MAX_INDEX_ENTRIES = 200;

		/**
		 * Persist a new session record.
		 *
		 * @param array $record Session fields.
		 * @return array Stored record.
		 */
		public function create( array $record ): array {
			$id = isset( $record['session_id'] ) ? (string) $record['session_id'] : '';

			if ( '' === $id ) {
				$id                = 'sess_' . bin2hex( random_bytes( 16 ) );
				$record['session_id'] = $id;
			}

			$record['messages'] = array();

			set_transient( self::SESSION_PREFIX . $id, $record, self::SESSION_LIFETIME );
			set_transient( self::HISTORY_PREFIX . $id, array(), self::SESSION_LIFETIME );

			$this->add_to_index( (string) ( $record['principal_id'] ?? '' ), (string) ( $record['tenant_id'] ?? '' ), $id );

			return $record;
		}

		/**
		 * Find a session record.
		 *
		 * @param string $session_id Session ID.
		 * @return array|null
		 */
		public function find( string $session_id ): ?array {
			$record = get_transient( self::SESSION_PREFIX . $session_id );

			return is_array( $record ) ? $record : null;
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

			$record = array_merge( $record, $patch );

			set_transient( self::SESSION_PREFIX . $session_id, $record, self::SESSION_LIFETIME );

			return $record;
		}

		/**
		 * Delete a session and its history.
		 *
		 * @param string $session_id Session ID.
		 */
		public function delete( string $session_id ): void {
			$record = $this->find( $session_id );

			delete_transient( self::SESSION_PREFIX . $session_id );
			delete_transient( self::HISTORY_PREFIX . $session_id );
			delete_transient( self::CANCEL_PREFIX . $session_id );

			if ( null !== $record ) {
				$this->remove_from_index( (string) ( $record['principal_id'] ?? '' ), (string) ( $record['tenant_id'] ?? '' ), $session_id );
			}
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
			$index_key = $this->index_key( $principal_id, $tenant_id );
			$ids       = get_transient( $index_key );

			if ( ! is_array( $ids ) ) {
				return array( 'sessions' => array() );
			}

			$rows    = array();
			$live    = array();
			$changed = false;

			foreach ( $ids as $id ) {
				$record = $this->find( (string) $id );

				if ( null === $record ) {
					$changed = true;
					continue;
				}

				$live[] = (string) $id;

				if ( (string) ( $record['principal_id'] ?? '' ) !== $principal_id || (string) ( $record['tenant_id'] ?? '' ) !== $tenant_id ) {
					continue;
				}

				if ( null !== $cwd && '' !== $cwd && (string) ( $record['cwd'] ?? '' ) !== $cwd ) {
					continue;
				}

				$rows[] = $record;
			}

			if ( $changed ) {
				set_transient( $index_key, $live, self::SESSION_LIFETIME );
			}

			usort(
				$rows,
				static function ( $a, $b ) {
					return (int) ( $b['updated_at'] ?? 0 ) <=> (int) ( $a['updated_at'] ?? 0 );
				}
			);

			$limit  = max( 1, $limit );
			$offset = null !== $cursor && ctype_digit( (string) $cursor ) ? (int) $cursor : 0;
			$page   = array_slice( $rows, $offset, $limit );
			$out    = array( 'sessions' => $page );

			if ( $offset + $limit < count( $rows ) ) {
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
			$history = get_transient( self::HISTORY_PREFIX . $session_id );

			if ( ! is_array( $history ) ) {
				$history = array();
			}

			$history[] = $message;

			if ( count( $history ) > $max_messages ) {
				$history = array_slice( $history, -$max_messages );
			}

			set_transient( self::HISTORY_PREFIX . $session_id, $history, self::SESSION_LIFETIME );

			$record = $this->find( $session_id );

			if ( null !== $record ) {
				$record['updated_at'] = time();
				set_transient( self::SESSION_PREFIX . $session_id, $record, self::SESSION_LIFETIME );
			}
		}

		/**
		 * Retrieve stored session history.
		 *
		 * @param string $session_id Session ID.
		 * @return list<array>
		 */
		public function getHistory( string $session_id ): array {
			$history = get_transient( self::HISTORY_PREFIX . $session_id );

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
				set_transient( self::CANCEL_PREFIX . $session_id, 1, 3600 );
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
		 * Index transient key for a principal/tenant pair.
		 *
		 * @param string $principal_id Principal identifier.
		 * @param string $tenant_id    Tenant identifier.
		 * @return string
		 */
		private function index_key( string $principal_id, string $tenant_id ): string {
			return self::INDEX_PREFIX . md5( $principal_id . '|' . $tenant_id );
		}

		/**
		 * Add a session id to the principal index.
		 *
		 * @param string $principal_id Principal identifier.
		 * @param string $tenant_id    Tenant identifier.
		 * @param string $session_id   Session ID.
		 */
		private function add_to_index( string $principal_id, string $tenant_id, string $session_id ): void {
			if ( '' === $principal_id ) {
				return;
			}

			$key  = $this->index_key( $principal_id, $tenant_id );
			$ids  = get_transient( $key );
			$ids  = is_array( $ids ) ? $ids : array();
			$ids[] = $session_id;
			$ids   = array_values( array_unique( $ids ) );

			if ( count( $ids ) > self::MAX_INDEX_ENTRIES ) {
				$ids = array_slice( $ids, -self::MAX_INDEX_ENTRIES );
			}

			set_transient( $key, $ids, self::SESSION_LIFETIME );
		}

		/**
		 * Remove a session id from the principal index.
		 *
		 * @param string $principal_id Principal identifier.
		 * @param string $tenant_id    Tenant identifier.
		 * @param string $session_id   Session ID.
		 */
		private function remove_from_index( string $principal_id, string $tenant_id, string $session_id ): void {
			if ( '' === $principal_id ) {
				return;
			}

			$key = $this->index_key( $principal_id, $tenant_id );
			$ids = get_transient( $key );

			if ( ! is_array( $ids ) ) {
				return;
			}

			$ids = array_values( array_filter( $ids, static fn ( $id ) => (string) $id !== $session_id ) );

			set_transient( $key, $ids, self::SESSION_LIFETIME );
		}
	}
}
