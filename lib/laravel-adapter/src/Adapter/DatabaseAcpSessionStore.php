<?php

/**
 * Laravel adapter: database-backed ACP session store.
 *
 * Durable replacement for the cache-backed ACP session store (Proposal 209).
 * Session metadata, message history and the transcript-projection state live in
 * `nvoos_acp_sessions`; only the short-lived cancellation flag stays in the
 * cache because it is never replayed after a cache flush.
 *
 * The tenant resolver scopes every query to the current estate, exactly like
 * `TranscriptStore`: null means unscoped (single-estate/package tests), a
 * closure is invoked per query so an Octane worker reads the current request's
 * estate rather than the first one it saw.
 *
 * @package Nvoos\Laravel
 * @since   1.8.1
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;

class DatabaseAcpSessionStore implements AcpSessionStoreInterface, AcpProjectionStateInterface {

	/**
	 * Table name.
	 */
	public const TABLE = 'nvoos_acp_sessions';

	/**
	 * Cancellation flag key prefix.
	 */
	private const CANCEL_PREFIX = 'nvoos_acp_cancel_';

	/**
	 * Cancellation flag TTL in seconds.
	 */
	private const CANCEL_TTL = 3600;

	/**
	 * Session lifetime in seconds.
	 */
	private int $sessionTtl;

	/**
	 * Resolves the estate every query is scoped to.
	 *
	 * Null means "unscoped": single-estate installs and package tests.
	 *
	 * @var Closure():string|null
	 */
	private ?Closure $tenant;

	/**
	 * @param int                   $sessionTtl Session lifetime in seconds.
	 * @param Closure():string|null $tenant     Estate resolver.
	 */
	public function __construct( int $sessionTtl = 2592000, ?Closure $tenant = null ) {
		$this->sessionTtl = max( 1, $sessionTtl );
		$this->tenant     = $tenant;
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
		$record             = $this->applyTenantConstraint( $this->normalizeRecord( $record ) );

		$this->persist( $record, array() );

		return $record;
	}

	/**
	 * Find a session by id, or null when absent/expired.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find( string $sessionId ): ?array {
		$row = $this->row( $sessionId );

		if ( null === $row ) {
			return null;
		}

		if ( $this->isExpired( (int) $row->updated_at ) ) {
			$this->deleteRow( $sessionId );

			return null;
		}

		return $this->recordFromRow( $row );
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

		$record               = array_merge( $record, $patch );
		$record['session_id'] = $sessionId;
		$record               = $this->applyTenantConstraint( $this->normalizeRecord( $record ) );

		$this->persist( $record );

		return $record;
	}

	/**
	 * Delete a session and its history.
	 */
	public function delete( string $sessionId ): void {
		$this->deleteRow( $sessionId );
		Cache::forget( $this->cancelKey( $sessionId ) );
	}

	/**
	 * List sessions for one principal/tenant, newest first.
	 *
	 * The cursor is an offset because the ordering is deterministic
	 * (`updated_at DESC, session_id ASC`) and bounded by the retention window.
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
		if ( '' === $principalId ) {
			return array( 'sessions' => array() );
		}

		$limit  = max( 1, $limit );
		$offset = null !== $cursor && ctype_digit( (string) $cursor ) ? (int) $cursor : 0;
		$cutoff = time() - $this->sessionTtl;

		$query = $this->query()
			->where( 'principal_id', $principalId )
			->where( 'tenant_id', $tenantId )
			->where( 'updated_at', '>=', $cutoff );

		if ( null !== $cwd && '' !== $cwd ) {
			$query->where( 'cwd', $cwd );
		}

		$rows = $query
			->orderByDesc( 'updated_at' )
			->orderBy( 'session_id' )
			->offset( $offset )
			->limit( $limit + 1 )
			->get();

		$hasMore = $rows->count() > $limit;

		if ( $hasMore ) {
			$rows->pop();
		}

		$sessions = array();

		foreach ( $rows as $row ) {
			$sessions[] = $this->recordFromRow( $row );
		}

		$out = array( 'sessions' => $sessions );

		if ( $hasMore ) {
			$out['nextCursor'] = (string) ( $offset + $limit );
		}

		return $out;
	}

	/**
	 * Append a message to session history, trimming the oldest entries past the cap.
	 *
	 * @param array<string, mixed> $message
	 */
	public function appendMessage( string $sessionId, array $message, int $maxMessages = 200 ): void {
		$record = $this->find( $sessionId );

		if ( null === $record ) {
			return;
		}

		$history   = $this->getHistory( $sessionId );
		$history[] = $message;

		$maxMessages = max( 1, $maxMessages );

		if ( count( $history ) > $maxMessages ) {
			$history = array_slice( $history, -$maxMessages );
		}

		$record['updated_at'] = time();
		$record               = $this->applyTenantConstraint( $this->normalizeRecord( $record ) );

		$this->persist( $record, $history );
	}

	/**
	 * Retrieve stored session history.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function getHistory( string $sessionId ): array {
		$row = $this->row( $sessionId );

		if ( null === $row ) {
			return array();
		}

		$history = json_decode( (string) $row->history, true );

		return is_array( $history ) ? array_values( $history ) : array();
	}

	/**
	 * Set or clear the session cancellation flag.
	 */
	public function setCancel( string $sessionId, bool $cancelled = true ): void {
		if ( $cancelled ) {
			Cache::put( $this->cancelKey( $sessionId ), 1, self::CANCEL_TTL );
		} else {
			Cache::forget( $this->cancelKey( $sessionId ) );
		}
	}

	/**
	 * Whether the session has an active cancellation flag.
	 */
	public function isCancelled( string $sessionId ): bool {
		return (bool) Cache::get( $this->cancelKey( $sessionId ) );
	}

	/**
	 * Record the transcript-projection state for a session row.
	 *
	 * Updates only the two state columns so a concurrent record write cannot be
	 * clobbered by a reconciliation pass.
	 */
	public function markProjectionState( string $sessionId, string $state, int $at ): void {
		$allowed = array(
			AcpProjectionStateInterface::PENDING,
			AcpProjectionStateInterface::SYNCED,
			AcpProjectionStateInterface::FAILED,
			AcpProjectionStateInterface::SKIPPED,
		);

		if ( ! in_array( $state, $allowed, true ) ) {
			return;
		}

		$this->query()->where( 'session_id', $sessionId )->update(
			array(
				'projection_state' => $state,
				'projected_at'     => max( 0, $at ),
			)
		);
	}

	/**
	 * List sessions whose transcript projection is pending or failed, oldest first.
	 *
	 * @return list<array{session_id: string, updated_at: int, projection_state: string}>
	 */
	public function listUnprojected( int $limit = 100, bool $includeSkipped = false ): array {
		$limit  = max( 1, $limit );
		$cutoff = time() - $this->sessionTtl;

		$states = array(
			AcpProjectionStateInterface::PENDING,
			AcpProjectionStateInterface::FAILED,
		);

		if ( $includeSkipped ) {
			$states[] = AcpProjectionStateInterface::SKIPPED;
		}

		$rows = $this->query()
			->whereIn( 'projection_state', $states )
			->where( 'updated_at', '>=', $cutoff )
			->orderBy( 'updated_at' )
			->orderBy( 'session_id' )
			->limit( $limit )
			->get();

		$out = array();

		foreach ( $rows as $row ) {
			$out[] = array(
				'session_id'       => (string) $row->session_id,
				'updated_at'       => (int) $row->updated_at,
				'projection_state' => (string) $row->projection_state,
			);
		}

		return $out;
	}

	// ─── Private helpers ──────────────────────────────────────────────

	/**
	 * The estate to scope to, or null when this instance is unscoped.
	 */
	private function tenantId(): ?string {
		if ( null === $this->tenant ) {
			return null;
		}

		$tenantId = ( $this->tenant )();

		return is_string( $tenantId ) && '' !== $tenantId ? $tenantId : null;
	}

	/**
	 * Base query, including the estate scope when one is configured.
	 */
	private function query(): Builder {
		$query  = DB::table( self::TABLE );
		$tenant = $this->tenantId();

		if ( null !== $tenant ) {
			$query->where( 'tenant_id', $tenant );
		}

		return $query;
	}

	/**
	 * Fetch the raw row for a session id within the current estate.
	 */
	private function row( string $sessionId ): ?object {
		$row = $this->query()->where( 'session_id', $sessionId )->first();

		return is_object( $row ) ? $row : null;
	}

	/**
	 * Whether a stored session is past its retention window.
	 */
	private function isExpired( int $updatedAt ): bool {
		return $updatedAt > 0 && ( time() - $updatedAt ) > $this->sessionTtl;
	}

	/**
	 * Canonicalise a session record's field types.
	 *
	 * @param array<string, mixed> $record Session record.
	 * @return array<string, mixed>
	 */
	private function normalizeRecord( array $record ): array {
		$record['session_id']   = isset( $record['session_id'] ) ? (string) $record['session_id'] : ( isset( $record['id'] ) ? (string) $record['id'] : '' );
		$record['principal_id'] = isset( $record['principal_id'] ) ? (string) $record['principal_id'] : '';
		$record['tenant_id']    = isset( $record['tenant_id'] ) ? (string) $record['tenant_id'] : '';
		$record['assistant_id'] = isset( $record['assistant_id'] ) ? max( 0, (int) $record['assistant_id'] ) : 0;
		$record['cwd']          = isset( $record['cwd'] ) && is_string( $record['cwd'] ) ? $record['cwd'] : '/';
		$record['title']        = isset( $record['title'] ) && is_string( $record['title'] ) ? $record['title'] : '';
		$record['created_at']   = isset( $record['created_at'] ) ? max( 0, (int) $record['created_at'] ) : time();
		$record['updated_at']   = isset( $record['updated_at'] ) ? max( 0, (int) $record['updated_at'] ) : time();
		$record['messages']     = isset( $record['messages'] ) && is_array( $record['messages'] ) ? $record['messages'] : array();
		$record['config']       = isset( $record['config'] ) && is_array( $record['config'] ) ? $record['config'] : array();
		$record['cancelled']    = ! empty( $record['cancelled'] );
		$record['user_id']      = isset( $record['user_id'] ) ? max( 0, (int) $record['user_id'] ) : 0;

		// Legacy cache-era records may predate the canonical user_id field;
		// derive it from the user principal when possible.
		if ( 0 === $record['user_id'] && preg_match( '/^(?:laravel|wp):user:(\d+)$/', (string) $record['principal_id'], $matches ) ) {
			$record['user_id'] = (int) $matches[1];
		}

		return $record;
	}

	/**
	 * Force writes into the current estate when a resolver is configured.
	 *
	 * @param array<string, mixed> $record Session record.
	 * @return array<string, mixed>
	 */
	private function applyTenantConstraint( array $record ): array {
		$tenant = $this->tenantId();

		if ( null !== $tenant ) {
			$record['tenant_id'] = $tenant;
		}

		return $record;
	}

	/**
	 * Decode a stored row into a session record.
	 *
	 * @return array<string, mixed>
	 */
	private function recordFromRow( object $row ): array {
		$record = json_decode( (string) ( $row->record ?? '' ), true );

		if ( ! is_array( $record ) ) {
			$record = array();
		}

		// Scalar columns are authoritative for the indexed fields.
		$record['session_id']   = (string) $row->session_id;
		$record['principal_id'] = (string) ( $row->principal_id ?? '' );
		$record['tenant_id']    = (string) ( $row->tenant_id ?? '' );
		$record['assistant_id'] = (int) ( $row->assistant_id ?? 0 );
		$record['cwd']          = isset( $row->cwd ) ? (string) $row->cwd : '/';
		$record['title']        = isset( $row->title ) ? (string) $row->title : '';
		$record['created_at']   = (int) ( $row->created_at ?? 0 );
		$record['updated_at']   = (int) ( $row->updated_at ?? 0 );

		return $this->normalizeRecord( $record );
	}

	/**
	 * Persist a record row and optionally replace its history.
	 *
	 * Content writes reset the projection state to pending so the projector and
	 * reconciler pick the row up again.
	 *
	 * @param array<string, mixed> $record  Session record.
	 * @param list<array<string, mixed>>|null $history History list, or null to keep the stored history.
	 */
	private function persist( array $record, ?array $history = null ): void {
		$record = $this->normalizeRecord( $record );
		$id     = $record['session_id'];

		if ( '' === $id ) {
			return;
		}

		$record['messages'] = array();
		$encoded            = json_encode(
			$record,
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
		);

		$data = array(
			'principal_id'     => $record['principal_id'],
			'tenant_id'        => $record['tenant_id'],
			'assistant_id'     => $record['assistant_id'],
			'cwd'              => $record['cwd'],
			'title'            => $record['title'],
			'record'           => is_string( $encoded ) ? $encoded : '{}',
			'created_at'       => $record['created_at'],
			'updated_at'       => $record['updated_at'],
			'projection_state' => AcpProjectionStateInterface::PENDING,
			'projected_at'     => 0,
		);

		if ( null !== $history ) {
			$encodedHistory  = json_encode(
				array_values( $history ),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
			);
			$data['history'] = is_string( $encodedHistory ) ? $encodedHistory : '[]';
		}

		$existing = $this->row( $id );

		if ( null === $existing ) {
			if ( ! isset( $data['history'] ) ) {
				$data['history'] = '[]';
			}

			$data['session_id'] = $id;
			DB::table( self::TABLE )->insert( $data );

			return;
		}

		$this->query()->where( 'session_id', $id )->update( $data );
	}

	/**
	 * Delete a stored row within the current estate.
	 */
	private function deleteRow( string $sessionId ): void {
		$this->query()->where( 'session_id', $sessionId )->delete();
	}

	/**
	 * Cancellation flag cache key.
	 */
	private function cancelKey( string $sessionId ): string {
		return self::CANCEL_PREFIX . $sessionId;
	}
}
