<?php

/**
 * A validated policy profile — the document the evaluator reads.
 *
 * The profile is immutable. A change to a rule is a new document with a new
 * version, so a decision can always name the version that produced it.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject\Policy;

final readonly class PolicyProfile
{
    public const DEFAULT_ALLOW = 'allow';
    public const DEFAULT_DENY  = 'deny';

    /**
     * @param int              $version       Monotonic profile version.
     * @param string           $profile       Profile slug.
     * @param string           $defaultEffect Effect when no rule matches (`allow` or `deny`).
     * @param list<PolicyRule> $rules         Rule list; evaluation sorts by priority.
     *
     * @throws \InvalidArgumentException When a field is outside its domain.
     */
    public function __construct(
        public int $version,
        public string $profile,
        public string $defaultEffect,
        public array $rules,
    ) {
        if ($version < 1) {
            throw new \InvalidArgumentException('A policy profile version must be at least 1.');
        }

        if ('' === \trim($profile)) {
            throw new \InvalidArgumentException('A policy profile needs a non-empty slug.');
        }

        if (! \in_array($defaultEffect, array(self::DEFAULT_ALLOW, self::DEFAULT_DENY), true)) {
            throw new \InvalidArgumentException(
                \sprintf('A default effect must be "%s" or "%s".', self::DEFAULT_ALLOW, self::DEFAULT_DENY)
            );
        }

        foreach ($rules as $rule) {
            if (! $rule instanceof PolicyRule) {
                throw new \InvalidArgumentException('Policy profile rules must be PolicyRule instances.');
            }
        }
    }
}
