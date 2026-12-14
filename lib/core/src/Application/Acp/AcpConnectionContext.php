<?php

/**
 * Per-connection ACP state the dispatcher needs: the authenticated principal
 * and the client's advertised capabilities.
 *
 * The HTTP bridge is stateless per request, so hosts build one of these per
 * request from the authenticated context. The `initialized` flag lets unit
 * tests (and stricter hosts) reject pre-initialize traffic; bridge hosts set
 * it to true because the adapter enforces initialize ordering on its side.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

use Nvoos\Core\Domain\Entity\AcpPrincipal;

final class AcpConnectionContext
{
    /**
     * @param array<string, mixed> $clientCapabilities
     * @param array<string, mixed> $clientInfo
     */
    public function __construct(
        public readonly AcpPrincipal $principal,
        public readonly array $clientCapabilities = array(),
        public readonly array $clientInfo = array(),
        public readonly bool $initialized = true,
    ) {
    }
}
