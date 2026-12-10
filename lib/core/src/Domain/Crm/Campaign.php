<?php

/**
 * A one-off campaign record.
 *
 * A campaign is not a sequence: it sends one message (or one per channel) to
 * an audience snapshot and stops. The state machine is separate.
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
use DateTimeZone;
use Exception;

final class Campaign
{
    /**
     * Channels a campaign can target. Delivery support is the host's call.
     */
    public const CHANNELS = array(
        'email',
        'sms',
        'whatsapp',
        'linkedin_dm',
        'instagram_dm',
        'phone_call',
    );

    /**
     * @param list<string>         $channels
     * @param array<string, mixed> $counters
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $segmentId,
        public readonly array $channels,
        public readonly string $status,
        public readonly ?DateTimeImmutable $scheduledAt = null,
        public readonly int $audienceCount = 0,
        public readonly array $counters = array(),
        public readonly array $meta = array(),
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $channels = $row['channels'] ?? array();

        if (! is_array( $channels )) {
            $channels = array();
        }

        return new self(
            id: (string) ( $row['id'] ?? '' ),
            name: (string) ( $row['name'] ?? '' ),
            segmentId: isset( $row['segment_id'] ) && '' !== (string) $row['segment_id'] ? (string) $row['segment_id'] : null,
            channels: array_values( array_map( 'strval', $channels ) ),
            status: CampaignStateMachine::normalise( (string) ( $row['status'] ?? CampaignStateMachine::DRAFT ) ),
            scheduledAt: self::date( $row['scheduled_at'] ?? null ),
            audienceCount: (int) ( $row['audience_count'] ?? 0 ),
            counters: is_array( $row['counters'] ?? null ) ? $row['counters'] : array(),
            meta: is_array( $row['meta'] ?? null ) ? $row['meta'] : array(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'id'             => $this->id,
            'name'           => $this->name,
            'segment_id'     => $this->segmentId,
            'channels'       => $this->channels,
            'status'         => $this->status,
            'scheduled_at'   => null !== $this->scheduledAt
                ? $this->scheduledAt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' )
                : null,
            'audience_count' => $this->audienceCount,
            'counters'       => $this->counters,
            'meta'           => $this->meta,
        );
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if ( $value instanceof DateTimeImmutable ) {
            return $value;
        }

        if ( is_string( $value ) && '' !== trim( $value ) ) {
            try {
                return new DateTimeImmutable( $value );
            } catch ( Exception ) {
                return null;
            }
        }

        return null;
    }
}
