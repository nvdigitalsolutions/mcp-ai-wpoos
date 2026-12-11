<?php

/**
 * Whether a lead got its first response inside the SLA.
 *
 * `met` and `breached` are decided by the first response relative to the due
 * time; `pending` means no response yet and the due time has not passed. The
 * status is computed, never stored as a mutable flag.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use DateTimeImmutable;
use DateTimeZone;

final class SpeedToLeadStatus
{
    public const MET      = 'met';
    public const BREACHED = 'breached';
    public const PENDING  = 'pending';

    public const DEFAULT_SLA_MINUTES = 5;

    public function __construct(
        public readonly DateTimeImmutable $dueAt,
        public readonly ?DateTimeImmutable $firstResponseAt = null,
    ) {
    }

    public static function fromLead(
        DateTimeImmutable $createdAt,
        int $slaMinutes = self::DEFAULT_SLA_MINUTES
    ): self {
        $minutes = max(1, min(10080, $slaMinutes));

        return new self(
            $createdAt->setTimezone(new DateTimeZone('UTC'))->modify("+{$minutes} minutes")
        );
    }

    public function state(DateTimeImmutable $now): string
    {
        if (null !== $this->firstResponseAt) {
            return $this->firstResponseAt <= $this->dueAt ? self::MET : self::BREACHED;
        }

        return $now > $this->dueAt ? self::BREACHED : self::PENDING;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(DateTimeImmutable $now): array
    {
        $state    = $this->state($now);
        $dueAt    = $this->dueAt->setTimezone(new DateTimeZone('UTC'));
        $response = null === $this->firstResponseAt
            ? null
            : $this->firstResponseAt->setTimezone(new DateTimeZone('UTC'));

        $remaining = self::PENDING === $state
            ? max(0, (int) ceil(( $dueAt->getTimestamp() - $now->getTimestamp() ) / 60))
            : null;

        return array(
            'state'              => $state,
            'due_at'             => $dueAt->format('Y-m-d\TH:i:s\Z'),
            'first_response_at'  => null === $response ? null : $response->format('Y-m-d\TH:i:s\Z'),
            'minutes_remaining'  => $remaining,
            'breached'           => self::BREACHED === $state,
        );
    }
}
