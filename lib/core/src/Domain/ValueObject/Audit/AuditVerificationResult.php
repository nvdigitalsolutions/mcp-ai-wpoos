<?php

/**
 * The result of verifying an audit chain.
 *
 * `firstInvalidSequence` names the entry where verification stopped, so a
 * tamper at sequence 500 fails at 500 rather than at the head.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject\Audit;

final readonly class AuditVerificationResult
{
    public function __construct(
        public bool $valid,
        public int $total,
        public ?int $firstInvalidSequence = null,
        public ?string $reason = null,
    ) {
        if ($valid && null !== $firstInvalidSequence) {
            throw new \InvalidArgumentException('A valid chain cannot have an invalid sequence.');
        }

        if (! $valid && (null === $firstInvalidSequence || null === $reason || '' === \trim($reason))) {
            throw new \InvalidArgumentException('An invalid chain needs a sequence and a reason.');
        }
    }

    public static function valid(int $total): self
    {
        return new self(true, $total);
    }

    public static function invalid(int $total, ?int $sequence, string $reason): self
    {
        return new self(false, $total, $sequence, $reason);
    }
}
