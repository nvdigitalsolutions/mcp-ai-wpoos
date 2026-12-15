<?php
/**
 * ACP permission store + stream emitter backed by WordPress transients.
 *
 * Declared only when lib/core's contracts are available (PHP 8.2+).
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

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Paired store/emitter loaded together.
if ( interface_exists( 'Nvoos\\Core\\Domain\\Contract\\AcpPermissionStoreInterface' ) ) {

	/**
	 * Transient-backed ACP permission store.
	 */
	class WP_MCP_AI_ACP_Permission_Store implements Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface {

		/**
		 * Transient key prefix.
		 */
		const PREFIX = 'acp_perm_';

		/**
		 * Register a pending permission request.
		 *
		 * @param string $session_id   Session ID.
		 * @param string $request_id   Permission request ID.
		 * @param array  $request      Request payload.
		 * @param int    $ttl_seconds  TTL.
		 */
		public function open( string $session_id, string $request_id, array $request, int $ttl_seconds = 180 ): void {
			set_transient(
				$this->key( $session_id, $request_id ),
				array(
					'state'   => 'pending',
					'request' => $request,
				),
				max( 1, $ttl_seconds )
			);
		}

		/**
		 * Record an outcome for an open request.
		 *
		 * @param string $session_id Session ID.
		 * @param string $request_id Request ID.
		 * @param array  $outcome    ACP RequestPermissionOutcome.
		 * @return bool
		 */
		public function answer( string $session_id, string $request_id, array $outcome ): bool {
			$key    = $this->key( $session_id, $request_id );
			$status = get_transient( $key );

			if ( ! is_array( $status ) || 'pending' !== ( $status['state'] ?? '' ) ) {
				return false;
			}

			$status['state']   = 'answered';
			$status['outcome'] = $outcome;

			set_transient( $key, $status, 180 );

			return true;
		}

		/**
		 * Current state of a request.
		 *
		 * @param string $session_id Session ID.
		 * @param string $request_id Request ID.
		 * @return array|null
		 */
		public function status( string $session_id, string $request_id ): ?array {
			$status = get_transient( $this->key( $session_id, $request_id ) );

			return is_array( $status ) ? $status : null;
		}

		/**
		 * Remove a request.
		 *
		 * @param string $session_id Session ID.
		 * @param string $request_id Request ID.
		 */
		public function close( string $session_id, string $request_id ): void {
			delete_transient( $this->key( $session_id, $request_id ) );
		}

		/**
		 * Transient key for a session/request pair.
		 *
		 * @param string $session_id Session ID.
		 * @param string $request_id Request ID.
		 * @return string
		 */
		private function key( string $session_id, string $request_id ): string {
			return self::PREFIX . md5( $session_id . '|' . $request_id );
		}
	}
}

if ( interface_exists( 'Nvoos\\Core\\Domain\\Contract\\AcpPermissionEmitterInterface' ) ) {

	/**
	 * Emits permission requests through a host callback.
	 */
	class WP_MCP_AI_ACP_Permission_Emitter implements Nvoos\Core\Domain\Contract\AcpPermissionEmitterInterface {

		/**
		 * Callback invoked with (sessionId, requestId, request).
		 *
		 * @var callable
		 */
		private $emitter;

		/**
		 * Constructor.
		 *
		 * @param callable $emitter Emitter callback.
		 */
		public function __construct( $emitter ) {
			$this->emitter = $emitter;
		}

		/**
		 * Emit a permission request.
		 *
		 * @param string $session_id Session ID.
		 * @param string $request_id Request ID.
		 * @param array  $request    Request payload.
		 */
		public function emit( string $session_id, string $request_id, array $request ): void {
			if ( is_callable( $this->emitter ) ) {
				call_user_func( $this->emitter, $session_id, $request_id, $request );
			}
		}
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
