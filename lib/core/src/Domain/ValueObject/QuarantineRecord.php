<?php

/**
 * Quarantine record — one principal's trust state and its expiry.
 *
 * A quarantine is always time-bounded. An unbounded "this assistant is
 * untrusted" flag is an outage waiting for a forgotten release, so the
 * constructor refuses a non-active state without an expiry. The expiry is
 * stored as an absolute unix timestamp rather than a duration because a
 * duration is only meaningful at the moment it is read.
 *
 * The three states are deliberately distinct:
 *
 *  - `active`      — normal operation.
 *  - `quarantined` — write-class and high-risk tools are refused; reads stay.
 *  - `probation`   — only destructive/irreversible tools are refused, so an
 *                    assistant can keep working while an operator watches it.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

use InvalidArgumentException;

final class QuarantineRecord
{
    public const STATE_ACTIVE      = 'active';
    public const STATE_QUARANTINED = 'quarantined';
    public const STATE_PROBATION   = 'probation';

    /** @var list<string> */
    public const STATES = array(
        self::STATE_ACTIVE,
        self::STATE_QUARANTINED,
        self::STATE_PROBATION,
    );

    public function __construct(
        public readonly string $principal,
        public readonly string $state,
        public readonly string $reason = '',
        public readonly int $expires_at = 0,
        public readonly int $created_at = 0,
        public readonly int|string|null $created_by = null,
        public readonly ?int $released_at = null,
        public readonly int|string|null $released_by = null,
    ) {
        if ('' === trim($this->principal)) {
            throw new InvalidArgumentException('QuarantineRecord principal must not be empty.');
        }

        if (! in_array($this->state, self::STATES, true)) {
            throw new InvalidArgumentException('QuarantineRecord state is not supported.');
        }

        if (self::STATE_ACTIVE !== $this->state && $this->expires_at <= 0) {
            throw new InvalidArgumentException('QuarantineRecord requires an expiry for a non-active state.');
        }
    }

    public function isActive(int $now = 0): bool
    {
        if (self::STATE_ACTIVE === $this->state) {
            return true;
        }

        return $this->isExpired($now);
    }

    public function isExpired(int $now = 0): bool
    {
        $now = $now > 0 ? $now : time();

        return $this->expires_at > 0 && $this->expires_at <= $now;
    }

    /**
     * The state as of now, with expiry applied.
     */
    public function effectiveState(int $now = 0): string
    {
        return $this->isExpired($now) ? self::STATE_ACTIVE : $this->state;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'principal'   => $this->principal,
            'state'       => $this->state,
            'reason'      => $this->reason,
            'expires_at'  => $this->expires_at,
            'created_at'  => $this->created_at,
            'created_by'  => $this->created_by,
            'released_at' => $this->released_at,
            'released_by' => $this->released_by,
        );
    }

    /**
     * @param array<string,mixed> $data Serialised record.
     */
    public static function fromArray(array $data): self
    {
                $created_by = null;
                if (array_key_exists('created_by', $data) && (is_int($data['created_by']) || is_string($data['created_by']))) {
                    $created_by = $data['created_by'];
                }

                $released_by = null;
                if (array_key_exists('released_by', $data) && (is_int($data['released_by']) || is_string($data['released_by']))) {
                    $released_by = $data['released_by'];
                }

                return new self(
                    isset($data['principal']) ? (string) $data['principal'] : '',
                    isset($data['state']) ? (string) $data['state'] : self::STATE_ACTIVE,
                    isset($data['reason']) ? (string) $data['reason'] : '',
                    isset($data['expires_at']) ? (int) $data['expires_at'] : 0,
                    isset($data['created_at']) ? (int) $data['created_at'] : 0,
                    $created_by,
                    isset($data['released_at']) ? (int) $data['released_at'] : null,
                    $released_by
                );
    }
}
