<?php

/**
 * One entry in a contact's unified timeline.
 *
 * The entry is deliberately host-neutral: every source (activity, message,
 * channel thread, sequence event, stage change, consent event, campaign send)
 * projects onto this shape, so the console and the tools render one model.
 *
 * `id` is the source-scoped identifier. The aggregator dedupes on
 * `source:id`, so an id only has to be unique inside its source.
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

final class TimelineEntry
{
    public const TYPE_EMAIL    = 'email';
    public const TYPE_SMS      = 'sms';
    public const TYPE_WHATSAPP = 'whatsapp';
    public const TYPE_DM       = 'dm';
    public const TYPE_CALL     = 'call';
    public const TYPE_MEETING  = 'meeting';
    public const TYPE_NOTE     = 'note';
    public const TYPE_TASK     = 'task';
    public const TYPE_SEQUENCE = 'sequence';
    public const TYPE_CAMPAIGN = 'campaign';
    public const TYPE_STAGE    = 'stage';
    public const TYPE_CONSENT  = 'consent';
    public const TYPE_DEAL     = 'deal';

    public const TYPES = array(
        self::TYPE_EMAIL,
        self::TYPE_SMS,
        self::TYPE_WHATSAPP,
        self::TYPE_DM,
        self::TYPE_CALL,
        self::TYPE_MEETING,
        self::TYPE_NOTE,
        self::TYPE_TASK,
        self::TYPE_SEQUENCE,
        self::TYPE_CAMPAIGN,
        self::TYPE_STAGE,
        self::TYPE_CONSENT,
        self::TYPE_DEAL,
    );

    public const DIRECTION_INBOUND  = 'inbound';
    public const DIRECTION_OUTBOUND = 'outbound';
    public const DIRECTION_INTERNAL = 'internal';

    public const DIRECTIONS = array(
        self::DIRECTION_INBOUND,
        self::DIRECTION_OUTBOUND,
        self::DIRECTION_INTERNAL,
    );

    public const ACTOR_CONTACT = 'contact';
    public const ACTOR_USER    = 'user';
    public const ACTOR_SYSTEM  = 'system';
    public const ACTOR_AGENT   = 'agent';

    public const ACTORS = array(
        self::ACTOR_CONTACT,
        self::ACTOR_USER,
        self::ACTOR_SYSTEM,
        self::ACTOR_AGENT,
    );

    public const SOURCE_ACTIVITY = 'activity';
    public const SOURCE_MESSAGE  = 'message';
    public const SOURCE_CHANNEL  = 'channel';
    public const SOURCE_SEQUENCE = 'sequence';
    public const SOURCE_STAGE    = 'stage';
    public const SOURCE_CONSENT  = 'consent';
    public const SOURCE_CAMPAIGN = 'campaign';

    public const SOURCES = array(
        self::SOURCE_ACTIVITY,
        self::SOURCE_MESSAGE,
        self::SOURCE_CHANNEL,
        self::SOURCE_SEQUENCE,
        self::SOURCE_STAGE,
        self::SOURCE_CONSENT,
        self::SOURCE_CAMPAIGN,
    );

    /** Summary and excerpt caps keep a timeline page bounded. */
    public const SUMMARY_MAX = 200;
    public const EXCERPT_MAX = 500;

    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public readonly string $id,
        public readonly int $contactId,
        public readonly DateTimeImmutable $occurredAt,
        public readonly string $type,
        public readonly string $direction,
        public readonly string $channel,
        public readonly string $summary,
        public readonly string $bodyExcerpt,
        public readonly string $actor,
        public readonly string $source,
        public readonly string $sourceId,
        public readonly ?string $threadId = null,
        public readonly bool $read = false,
        public readonly ?string $url = null,
        public readonly array $meta = array(),
    ) {
    }

    /**
     * Build an entry from a source row.
     *
     * Unknown enum values fall back to the safe neutral (`note`, `internal`,
     * `system`, `activity`) rather than throwing: a timeline must not fail
     * because one source added a new type.
     *
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $source   = self::oneOf($row['source'] ?? null, self::SOURCES, self::SOURCE_ACTIVITY);
        $sourceId = self::text($row['source_id'] ?? $row['id'] ?? '');
        $id       = self::text($row['id'] ?? $sourceId);

        if ('' === $id) {
            $id = $source . ':' . $sourceId;
        }

        return new self(
            id: $id,
            contactId: (int) ( $row['contact_id'] ?? 0 ),
            occurredAt: self::date($row['occurred_at'] ?? null),
            type: self::oneOf($row['type'] ?? null, self::TYPES, self::TYPE_NOTE),
            direction: self::oneOf($row['direction'] ?? null, self::DIRECTIONS, self::DIRECTION_INTERNAL),
            channel: self::text($row['channel'] ?? ''),
            summary: self::truncate(self::text($row['summary'] ?? ''), self::SUMMARY_MAX),
            bodyExcerpt: self::truncate(self::text($row['body_excerpt'] ?? $row['body'] ?? ''), self::EXCERPT_MAX),
            actor: self::oneOf($row['actor'] ?? null, self::ACTORS, self::ACTOR_SYSTEM),
            source: $source,
            sourceId: $sourceId,
            threadId: self::nullableText($row['thread_id'] ?? null),
            read: (bool) ( $row['read'] ?? false ),
            url: self::nullableText($row['url'] ?? null),
            meta: is_array($row['meta'] ?? null) ? $row['meta'] : array(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'id'           => $this->id,
            'contact_id'   => $this->contactId,
            'occurred_at'  => $this->occurredAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'type'         => $this->type,
            'direction'    => $this->direction,
            'channel'      => $this->channel,
            'summary'      => $this->summary,
            'body_excerpt' => $this->bodyExcerpt,
            'actor'        => $this->actor,
            'source'       => $this->source,
            'source_id'    => $this->sourceId,
            'thread_id'    => $this->threadId,
            'read'         => $this->read,
            'url'          => $this->url,
            'meta'         => $this->meta,
        );
    }

    /**
     * The dedupe key: the source plus its own id.
     */
    public function dedupeKey(): string
    {
        return $this->source . ':' . $this->sourceId;
    }

    /**
     * The opaque cursor for this entry.
     */
    public function cursor(): string
    {
        return base64_encode(
            (string) json_encode(
                array(
                    'occurred_at' => $this->occurredAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s'),
                    'source'      => $this->source,
                    'source_id'   => $this->sourceId,
                )
            )
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function nullableText(mixed $value): ?string
    {
        $text = self::text($value);

        return '' === $text ? null : $text;
    }

    /**
     * @param list<string> $allowed
     */
    private static function oneOf(mixed $value, array $allowed, string $fallback): string
    {
        $text = is_scalar($value) ? strtolower(trim((string) $value)) : '';

        return in_array($text, $allowed, true) ? $text : $fallback;
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if (is_string($value) && '' !== trim($value)) {
            try {
                return new DateTimeImmutable($value);
            } catch (Exception) {
                // Fall through to now.
            }
        }

        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private static function truncate(string $value, int $max): string
    {
        if (strlen($value) <= $max) {
            return $value;
        }

        return function_exists('mb_substr')
            ? mb_substr($value, 0, $max)
            : substr($value, 0, $max);
    }
}
