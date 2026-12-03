<?php

/**
 * The authenticated principal a policy decision is made about.
 *
 * Claims are normalised into this shape by the host adapter, so the evaluator
 * never reads a raw JWT. `attributes` carries deployment-specific claims
 * without widening the value object.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject\Policy;

final readonly class PolicySubject
{
    /**
     * @param bool                 $authenticated Whether the token was validated.
     * @param list<string>         $roles         Coarse role names.
     * @param list<string>         $scopes        OAuth scopes.
     * @param list<string>         $capabilities  Host capabilities (e.g. manage_options).
     * @param string|null          $tenantId      Verified tenant claim, not a request header.
     * @param array<string, mixed> $attributes    Additional normalised claims.
     *
     * @throws \InvalidArgumentException When a list contains a non-string.
     */
    public function __construct(
        public bool $authenticated,
        public array $roles = array(),
        public array $scopes = array(),
        public array $capabilities = array(),
        public ?string $tenantId = null,
        public array $attributes = array(),
    ) {
        foreach (array('roles' => $roles, 'scopes' => $scopes, 'capabilities' => $capabilities) as $name => $values) {
            foreach ($values as $value) {
                if (! \is_string($value)) {
                    throw new \InvalidArgumentException(
                        \sprintf('Policy subject "%s" must contain strings only.', $name)
                    );
                }
            }
        }
    }
}
