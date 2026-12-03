<?php

/**
 * One policy rule: a priority, an effect, and a condition map.
 *
 * Conditions are deliberately data, not code. Each entry in `$when` addresses
 * a subject or resource field and applies one operator (`any`, `none`,
 * `contains`, `in`, `exists`); all entries must match. The loader validates
 * the vocabulary, and the evaluator never evaluates PHP embedded in a profile.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject\Policy;

final readonly class PolicyRule
{
    public const EFFECT_ALLOW            = 'allow';
    public const EFFECT_DENY             = 'deny';
    public const EFFECT_REQUIRE_APPROVAL = 'require_approval';

    /**
     * @param string               $id          Stable rule identifier, named in the audit entry.
     * @param int                  $priority    Lower numbers are evaluated first.
     * @param string               $effect      One of the EFFECT_* constants.
     * @param array<string, mixed> $when        Field path to condition map; all must match.
     * @param string|null          $reason      Human-readable reason for the decision.
     * @param array<string, mixed> $obligations Obligations attached to an allow (e.g. tenant_filter).
     *
     * @throws \InvalidArgumentException When a field is outside its domain.
     */
    public function __construct(
        public string $id,
        public int $priority,
        public string $effect,
        public array $when,
        public ?string $reason = null,
        public array $obligations = array(),
    ) {
        if (1 !== \preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $id)) {
            throw new \InvalidArgumentException(
                \sprintf('Rule id "%s" must be 2–64 lowercase characters (a-z, 0-9, dot, underscore, dash).', $id)
            );
        }

        if ($priority < 0) {
            throw new \InvalidArgumentException('A rule priority cannot be negative.');
        }

        if (! \in_array($effect, array(self::EFFECT_ALLOW, self::EFFECT_DENY, self::EFFECT_REQUIRE_APPROVAL), true)) {
            throw new \InvalidArgumentException(
                \sprintf('Rule "%s" has an unknown effect "%s".', $id, $effect)
            );
        }

        if (array() === $when) {
            throw new \InvalidArgumentException(
                \sprintf('Rule "%s" needs at least one condition.', $id)
            );
        }
    }
}
