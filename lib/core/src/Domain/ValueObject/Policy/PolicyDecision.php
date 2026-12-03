<?php

/**
 * The outcome of one policy evaluation.
 *
 * A decision is data: the caller may allow it, refuse it, or route it to the
 * approval surface. `decisionId` is deterministic for the same policy version
 * and input, which makes replay tests and shadow-mode comparisons possible.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject\Policy;

final readonly class PolicyDecision
{
    public const ALLOW            = 'allow';
    public const DENY             = 'deny';
    public const REQUIRE_APPROVAL = 'require_approval';

    /**
     * @param string               $effect        One of the effect constants.
     * @param string|null          $ruleId        Matched rule, or null for the default.
     * @param string               $reason        Human-readable reason.
     * @param array<string, mixed> $obligations   Obligations attached to an allow.
     * @param string               $decisionId    Deterministic id for this input and policy version.
     * @param int                  $policyVersion Profile version that produced the decision.
     * @param string               $profile       Profile slug.
     *
     * @throws \InvalidArgumentException When a field is outside its domain.
     */
    public function __construct(
        public string $effect,
        public ?string $ruleId,
        public string $reason,
        public array $obligations,
        public string $decisionId,
        public int $policyVersion,
        public string $profile,
    ) {
        if (! \in_array($effect, array(self::ALLOW, self::DENY, self::REQUIRE_APPROVAL), true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown policy effect "%s".', $effect));
        }

        if ('' === \trim($decisionId)) {
            throw new \InvalidArgumentException('A policy decision needs a non-empty decision id.');
        }

        if ($policyVersion < 1) {
            throw new \InvalidArgumentException('A policy decision needs a version of at least 1.');
        }

        if ('' === \trim($profile)) {
            throw new \InvalidArgumentException('A policy decision needs a profile slug.');
        }
    }

    public function isAllowed(): bool
    {
        return self::ALLOW === $this->effect;
    }

    public function isDenied(): bool
    {
        return self::DENY === $this->effect;
    }

    public function requiresApproval(): bool
    {
        return self::REQUIRE_APPROVAL === $this->effect;
    }
}
