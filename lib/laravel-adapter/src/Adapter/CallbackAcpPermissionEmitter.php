<?php

/**
 * Laravel adapter: callback-backed ACP permission emitter.
 *
 * The host transport supplies a closure that writes the `permission` SSE frame
 * on the open prompt response.
 *
 * @package Nvoos\Laravel
 * @since   1.2.36
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Nvoos\Core\Domain\Contract\AcpPermissionEmitterInterface;

class CallbackAcpPermissionEmitter implements AcpPermissionEmitterInterface {

	/**
	 * Callback invoked with (sessionId, requestId, request).
	 *
	 * @var callable
	 */
	private $emitter;

	/**
	 * @param callable $emitter Emitter callback.
	 */
	public function __construct( callable $emitter ) {
		$this->emitter = $emitter;
	}

	/**
	 * Emit a permission request.
	 *
	 * @param array<string, mixed> $request
	 */
	public function emit( string $sessionId, string $requestId, array $request ): void {
		( $this->emitter )( $sessionId, $requestId, $request );
	}
}
