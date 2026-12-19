<?php

/**
 * Laravel adapter: cache-backed ACP session store.
 *
 * Implements the framework-agnostic `AcpSessionStoreInterface` from lib/core
 * over Laravel's Cache facade. Session records, message history, the
 * per-principal index and cancellation flags mirror the WordPress transient
 * store so both hosts answer the ACP bridge contract identically.
 *
 * @package Nvoos\Laravel
 * @since   1.2.36
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Illuminate\Support\Facades\Cache;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;

class CacheAcpSessionStore implements AcpSessionStoreInterface {

	/**
	 * Session record key prefix.
	 */
	private const SESSION_PREFIX = 'nvoos_acp_sess_';

	/**
	 * Session history key prefix.
	 */
	private const HISTORY_PREFIX = 'nvoos_acp_hist_';

	/**
	 * Per-principal index key prefix.
	 */
	private const INDEX_PREFIX = 'nvoos_acp_idx_';

	/**
	 * Cancellation flag key prefix.
	 */
	private const CANCEL_PREFIX = 'nvoos_acp_cancel_';

	/**
	 * Maximum sessions retained per principal index.
	 */
	private const MAX_INDEX_ENTRIES = 200;

	/**
	 * Cancellation flag TTL in seconds.
	 */
	private const CANCEL_TTL = 3600;

	/**
	 * Cache store name, or null for the application default.
	 */
	private ?string $storeName;

	/**
	 * Session lifetime in seconds.
	 */
	private int $sessionTtl;

	/**
	 * @param string $storeName  Laravel cache store name; empty means default.
	 * @param int    $sessionTtl Session lifetime in seconds.
	 */
	public function __construct( string $storeName = '', int $sessionTtl = 2592000 ) {
		$this->storeName  = '' !== $storeName ? $storeName : null;
		$this->sessionTtl = max( 1, $sessionTtl );
	}

	/**
	 * Persist a new session record.
	 *
	 * @param array<string, mixed> $record Session fields.
	 * @return array<string, mixed>
	 */
	public function create( array $record ): array {
		$id = isset( $record['session_id'] ) ? (string) $record['session_id'] : '';

		if ( '' === $id ) {
			$id                   = 'sess_' . bin2hex( random_bytes( 16 ) );
			$record['session_id'] = $id;
		}

		$record['messages'] = array();

		$this->store()->put( $this->sessionKey( $id ), $record, $this->sessionTtl );
		$this->store()->put( $this->historyKey( $id ), array(), $this->sessionTtl );

		$this->addToIndex(
			(string) ( $record['principal_id'] ?? '' ),
			(string) ( $record['tenant_id'] ?? '' ),
			$id
		);

		return $record;
	}

	/**
	 * Find a session record.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find( string $sessionId ): ?array {
		$record = $this->store()->get( $this->sessionKey( $sessionId ) );

		return is_array( $record ) ? $record : null;
	}

	/**
	 * Patch a session record.
	 *
	 * @param array<string, mixed> $patch
	 * @return array<string, mixed>|null
	 */
	public function update( string $sessionId, array $patch ): ?array {
		$record = $this->find( $sessionId );

		if ( null === $record ) {
			return null;
		}

		if ( ! array_key_exists( 'updated_at', $patch ) ) {
			$patch['updated_at'] = time();
		}

		$record = array_merge( $record, $patch );

		$this->store()->put( $this->sessionKey( $sessionId ), $record, $this->sessionTtl );

		return $record;
	}

	/**
	 * Delete a session and its history.
	 */
	public function delete( string $sessionId ): void {
		$record = $this->find( $sessionId );

		$this->store()->forget( $this->sessionKey( $sessionId ) );
		$this->store()->forget( $this->historyKey( $sessionId ) );
		$this->store()->forget( $this->cancelKey( $sessionId ) );

		if ( null !== $record ) {
			$this->removeFromIndex(
				(string) ( $record['principal_id'] ?? '' ),
				(string) ( $record['tenant_id'] ?? '' ),
				$sessionId
			);
		}
	}

	/**
	 * List sessions for one principal/tenant, newest first.
	 *
	 * @param string      $principalId Principal identifier.
	 * @param string      $tenantId    Tenant identifier.
	 * @param string|null $cwd         Optional cwd filter.
	 * @param string|null $cursor      Opaque offset cursor.
	 * @param int         $limit       Page size.
	 * @return array{sessions: list<array<string, mixed>>, nextCursor?: string}
	 */
	public function listForPrincipal(
		string $principalId,
		string $tenantId,
		?string $cwd = null,
		?string $cursor = null,
		int $limit = 50
	): array {
		$indexKey = $this->indexKey( $principalId, $tenantId );
		$ids      = $this->store()->get( $indexKey );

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

			if ( (string) ( $record['principal_id'] ?? '' ) !== $principalId || (string) ( $record['tenant_id'] ?? '' ) !== $tenantId ) {
				continue;
			}

			if ( null !== $cwd && '' !== $cwd && (string) ( $record['cwd'] ?? '' ) !== $cwd ) {
				continue;
			}

			$rows[] = $record;
		}

		if ( $changed ) {
			$this->store()->put( $indexKey, $live, $this->sessionTtl );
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
	 * @param array<string, mixed> $message
	 */
	public function appendMessage( string $sessionId, array $message, int $maxMessages = 200 ): void {
		$history = $this->store()->get( $this->historyKey( $sessionId ) );

		if ( ! is_array( $history ) ) {
			$history = array();
		}

		$history[] = $message;

		if ( count( $history ) > $maxMessages ) {
			$history = array_slice( $history, -$maxMessages );
		}

		$this->store()->put( $this->historyKey( $sessionId ), $history, $this->sessionTtl );

		$record = $this->find( $sessionId );

		if ( null !== $record ) {
			$record['updated_at'] = time();
			$this->store()->put( $this->sessionKey( $sessionId ), $record, $this->sessionTtl );
		}
	}

	/**
	 * Retrieve stored session history.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function getHistory( string $sessionId ): array {
		$history = $this->store()->get( $this->historyKey( $sessionId ) );

		return is_array( $history ) ? array_values( $history ) : array();
	}

	/**
	 * Set or clear the session cancellation flag.
	 */
	public function setCancel( string $sessionId, bool $cancelled = true ): void {
		if ( $cancelled ) {
			$this->store()->put( $this->cancelKey( $sessionId ), 1, self::CANCEL_TTL );
		} else {
			$this->store()->forget( $this->cancelKey( $sessionId ) );
		}
	}

	/**
	 * Whether the session has an active cancellation flag.
	 */
	public function isCancelled( string $sessionId ): bool {
		return (bool) $this->store()->get( $this->cancelKey( $sessionId ) );
	}

	/**
	 * The configured cache repository.
	 *
	 * @return \Illuminate\Contracts\Cache\Repository
	 */
	private function store() {
		return Cache::store( $this->storeName );
	}

	/**
	 * Session record key.
	 */
	private function sessionKey( string $sessionId ): string {
		return self::SESSION_PREFIX . $sessionId;
	}

	/**
	 * Session history key.
	 */
	private function historyKey( string $sessionId ): string {
		return self::HISTORY_PREFIX . $sessionId;
	}

	/**
	 * Cancellation flag key.
	 */
	private function cancelKey( string $sessionId ): string {
		return self::CANCEL_PREFIX . $sessionId;
	}

	/**
	 * Index key for a principal/tenant pair.
	 */
	private function indexKey( string $principalId, string $tenantId ): string {
		return self::INDEX_PREFIX . md5( $principalId . '|' . $tenantId );
	}

	/**
	 * Add a session id to the principal index.
	 */
	private function addToIndex( string $principalId, string $tenantId, string $sessionId ): void {
		if ( '' === $principalId ) {
			return;
		}

		$key = $this->indexKey( $principalId, $tenantId );
		$ids = $this->store()->get( $key );
		$ids = is_array( $ids ) ? $ids : array();

		$ids[] = $sessionId;
		$ids   = array_values( array_unique( $ids ) );

		if ( count( $ids ) > self::MAX_INDEX_ENTRIES ) {
			$ids = array_slice( $ids, -self::MAX_INDEX_ENTRIES );
		}

		$this->store()->put( $key, $ids, $this->sessionTtl );
	}

	/**
	 * Remove a session id from the principal index.
	 */
	private function removeFromIndex( string $principalId, string $tenantId, string $sessionId ): void {
		if ( '' === $principalId ) {
			return;
		}

		$key = $this->indexKey( $principalId, $tenantId );
		$ids = $this->store()->get( $key );

		if ( ! is_array( $ids ) ) {
			return;
		}

		$ids = array_values( array_filter( $ids, static fn ( $id ) => (string) $id !== $sessionId ) );

		$this->store()->put( $key, $ids, $this->sessionTtl );
	}
}
