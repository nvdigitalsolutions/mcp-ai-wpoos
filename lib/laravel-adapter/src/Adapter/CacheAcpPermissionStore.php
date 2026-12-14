<?php

/**
 * Laravel adapter: cache-backed ACP permission store.
 *
 * Bridges the open prompt stream (which emits a permission request and waits)
 * and the separate `POST /api/v1/acp/permission` request that answers it.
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
use Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface;

class CacheAcpPermissionStore implements AcpPermissionStoreInterface {

	/**
	 * Permission request key prefix.
	 */
	private const PREFIX = 'nvoos_acp_perm_';

	/**
	 * TTL for an answered request before it is evicted.
	 */
	private const ANSWERED_TTL = 180;

	/**
	 * Cache store name, or null for the application default.
	 */
	private ?string $storeName;

	/**
	 * @param string $storeName Laravel cache store name; empty means default.
	 */
	public function __construct( string $storeName = '' ) {
		$this->storeName = '' !== $storeName ? $storeName : null;
	}

	/**
	 * Register a pending permission request.
	 *
	 * @param array<string, mixed> $request Request payload (`toolCall`, `options`).
	 */
	public function open( string $sessionId, string $requestId, array $request, int $ttlSeconds = 180 ): void {
		$this->store()->put(
			$this->key( $sessionId, $requestId ),
			array(
				'state'   => 'pending',
				'request' => $request,
			),
			max( 1, $ttlSeconds )
		);
	}

	/**
	 * Record an outcome for an open request.
	 *
	 * @param array<string, mixed> $outcome ACP RequestPermissionOutcome.
	 */
	public function answer( string $sessionId, string $requestId, array $outcome ): bool {
		$key    = $this->key( $sessionId, $requestId );
		$status = $this->store()->get( $key );

		if ( ! is_array( $status ) || 'pending' !== ( $status['state'] ?? '' ) ) {
			return false;
		}

		$status['state']   = 'answered';
		$status['outcome'] = $outcome;

		$this->store()->put( $key, $status, self::ANSWERED_TTL );

		return true;
	}

	/**
	 * Current state of a request.
	 *
	 * @return array<string, mixed>|null
	 */
	public function status( string $sessionId, string $requestId ): ?array {
		$status = $this->store()->get( $this->key( $sessionId, $requestId ) );

		return is_array( $status ) ? $status : null;
	}

	/**
	 * Remove a request.
	 */
	public function close( string $sessionId, string $requestId ): void {
		$this->store()->forget( $this->key( $sessionId, $requestId ) );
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
	 * Key for a session/request pair.
	 */
	private function key( string $sessionId, string $requestId ): string {
		return self::PREFIX . md5( $sessionId . '|' . $requestId );
	}
}
