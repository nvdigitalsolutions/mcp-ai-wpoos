<?php

/**
 * Emits a permission request onto the active ACP prompt stream.
 *
 * The host transport provides the implementation: WordPress writes an SSE
 * `permission` frame on the open prompt response, Laravel does the same through
 * its streamed response.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface AcpPermissionEmitterInterface
{
    /**
     * @param array<string, mixed> $request `{requestId, toolCall, options}`.
     */
    public function emit(string $sessionId, string $requestId, array $request): void;
}
