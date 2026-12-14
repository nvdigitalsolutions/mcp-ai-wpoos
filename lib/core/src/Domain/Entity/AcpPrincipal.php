<?php

/**
 * Immutable ACP principal — the authenticated caller behind a bridge request.
 *
 * The host builds this from its own auth context (WordPress REST authenticator
 * or Laravel Sanctum/tenant resolution) and the core keeps every session
 * ownership decision keyed on it.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

final readonly class AcpPrincipal
{
    /**
     * @param string               $id            Stable principal identifier used to scope sessions.
     * @param string               $tenantId      Tenant/estate identifier ('' on single-site).
     * @param int                  $userId        Host user id (0 when token-only).
     * @param int                  $assistantId   Assistant binding carried by the credential (0 = none).
     * @param bool                 $authenticated Whether the host authenticated the caller.
     * @param string               $tokenType     Host token type (`bearer`, `nonce`, `sanctum`, …).
     * @param list<string>         $capabilities  Capabilities granted to the principal.
     * @param array<string, mixed> $metadata      Additional host metadata (never contains secrets).
     */
    public function __construct(
        public string $id,
        public string $tenantId = '',
        public int $userId = 0,
        public int $assistantId = 0,
        public bool $authenticated = true,
        public string $tokenType = '',
        public array $capabilities = array(),
        public array $metadata = array(),
    ) {
    }

    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    public function withAssistantId(int $assistantId): self
    {
        return new self(
            id: $this->id,
            tenantId: $this->tenantId,
            userId: $this->userId,
            assistantId: $assistantId,
            authenticated: $this->authenticated,
            tokenType: $this->tokenType,
            capabilities: $this->capabilities,
            metadata: $this->metadata,
        );
    }
}
