<?php

/**
 * The result of evaluating a channel's messaging window.
 *
 * WhatsApp is the only channel with a hard server-side window today: a
 * free-form service message is allowed for 24 hours after the user's last
 * inbound message or call, and only a pre-approved template is allowed after
 * that. The value object keeps the verdict, the evidence and the reason code
 * together so the gate, the preview tool and the audit log cannot disagree.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use DateTimeImmutable;

final class ChannelWindowStatus
{
    public const STATE_OPEN    = 'open';
    public const STATE_CLOSED  = 'closed';
    public const STATE_UNKNOWN = 'unknown';

    public function __construct(
        public readonly string $state,
        public readonly string $channel,
        public readonly ?DateTimeImmutable $lastInboundAt = null,
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly string $reasonCode = '',
    ) {
    }

    public static function open(
        string $channel,
        ?DateTimeImmutable $lastInboundAt = null,
        ?DateTimeImmutable $expiresAt = null,
        string $reasonCode = '',
    ): self {
        return new self(self::STATE_OPEN, $channel, $lastInboundAt, $expiresAt, $reasonCode);
    }

    public static function closed(
        string $channel,
        DateTimeImmutable $lastInboundAt,
        DateTimeImmutable $expiresAt,
        string $reasonCode,
    ): self {
        return new self(self::STATE_CLOSED, $channel, $lastInboundAt, $expiresAt, $reasonCode);
    }

    public static function unknown(string $channel, string $reasonCode): self
    {
        return new self(self::STATE_UNKNOWN, $channel, null, null, $reasonCode);
    }

    public function isOpen(): bool
    {
        return self::STATE_OPEN === $this->state;
    }

    public function isClosed(): bool
    {
        return self::STATE_CLOSED === $this->state;
    }

    public function isUnknown(): bool
    {
        return self::STATE_UNKNOWN === $this->state;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'state'             => $this->state,
            'channel'           => $this->channel,
            'last_inbound_at'   => null !== $this->lastInboundAt
                ? $this->lastInboundAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
                : null,
            'expires_at'        => null !== $this->expiresAt
                ? $this->expiresAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
                : null,
            'reason_code'       => $this->reasonCode,
            'is_open'           => $this->isOpen(),
            'is_closed'         => $this->isClosed(),
            'is_unknown'        => $this->isUnknown(),
        );
    }
}
