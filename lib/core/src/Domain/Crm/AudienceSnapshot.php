<?php

/**
 * An immutable audience snapshot.
 *
 * A campaign targets the audience as it was when the campaign was scheduled,
 * not the audience as it is at send time. The snapshot records the rule hash,
 * the counted total and a bounded sample, so a later send can prove it planned
 * against a known definition even after the segment was edited.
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

final class AudienceSnapshot
{
    /**
     * @param list<array<string, mixed>> $sample
     */
    public function __construct(
        public readonly string $segmentId,
        public readonly string $ruleHash,
        public readonly int $count,
        public readonly array $sample = array(),
        public readonly int $scanned = 0,
        public readonly bool $truncated = false,
        public readonly ?DateTimeImmutable $takenAt = null,
    ) {
    }

    /**
     * Build a snapshot from a preview the evaluator already produced.
     *
     * @param array{count?: int, sample?: list<array<string, mixed>>, scanned?: int, truncated?: bool} $preview
     */
    public static function fromRule(
        string $segmentId,
        SegmentRule $rule,
        array $preview,
        ?DateTimeImmutable $takenAt = null
    ): self {
        $sample = $preview['sample'] ?? array();

        return new self(
            segmentId: $segmentId,
            ruleHash: self::hashRule($rule),
            count: max(0, (int) ( $preview['count'] ?? 0 )),
            sample: is_array($sample) ? array_values($sample) : array(),
            scanned: max(0, (int) ( $preview['scanned'] ?? 0 )),
            truncated: (bool) ( $preview['truncated'] ?? false ),
            takenAt: $takenAt ?? new DateTimeImmutable('now', new DateTimeZone('UTC')),
        );
    }

    /**
     * A stable hash of the rule definition, independent of PHP array order
     * inside each condition.
     */
    public static function hashRule(SegmentRule $rule): string
    {
        $encoded = json_encode(
            $rule->toArray(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return hash('sha256', is_string($encoded) ? $encoded : '');
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $sample = $row['sample'] ?? array();

        return new self(
            segmentId: (string) ( $row['segment_id'] ?? '' ),
            ruleHash: (string) ( $row['rule_hash'] ?? '' ),
            count: max(0, (int) ( $row['count'] ?? 0 )),
            sample: is_array($sample) ? array_values($sample) : array(),
            scanned: max(0, (int) ( $row['scanned'] ?? 0 )),
            truncated: (bool) ( $row['truncated'] ?? false ),
            takenAt: self::date($row['taken_at'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'segment_id' => $this->segmentId,
            'rule_hash'  => $this->ruleHash,
            'count'      => $this->count,
            'sample'     => $this->sample,
            'scanned'    => $this->scanned,
            'truncated'  => $this->truncated,
            'taken_at'   => null !== $this->takenAt
                ? $this->takenAt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' )
                : null,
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
