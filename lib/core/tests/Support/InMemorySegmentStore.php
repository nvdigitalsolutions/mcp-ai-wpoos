<?php

/**
 * In-memory segment store for tool tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use DateTimeImmutable;
use Nvoos\Core\Domain\Contract\SegmentStoreInterface;
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\SegmentRule;

final class InMemorySegmentStore implements SegmentStoreInterface
{
    /** @var array<string, array<string, mixed>> */
    public array $segments = array();

    public bool $refuse = false;

    /** @var array{count: int, sample: list<array<string, mixed>>, scanned: int, truncated: bool} */
    public array $preview = array(
        'count'     => 0,
        'sample'    => array(),
        'scanned'   => 0,
        'truncated' => false,
    );

    public ?DateTimeImmutable $takenAt = null;

    /**
     * @return list<array<string, mixed>>
     */
    public function listSegments(int $limit = 50, int $offset = 0): array
    {
        return array_slice( array_values( $this->segments ), $offset, $limit );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSegment(string $id): ?array
    {
        return $this->segments[ $id ] ?? null;
    }

    /**
     * @param array<string, mixed> $segment
     * @return array<string, mixed>|null
     */
    public function saveSegment(array $segment): ?array
    {
        if ( $this->refuse ) {
            return null;
        }

        $id = (string) ( $segment['id'] ?? '' );

        if ( '' === $id ) {
            return null;
        }

        $this->segments[ $id ] = $segment;

        return $segment;
    }

    public function deleteSegment(string $id): bool
    {
        if (! isset( $this->segments[ $id ] ) ) {
            return false;
        }

        unset( $this->segments[ $id ] );

        return true;
    }

    /**
     * @return array{count: int, sample: list<array<string, mixed>>, scanned: int, truncated: bool}|null
     */
    public function previewSegment(string $id, int $limit = 10, int $maxScan = 2000): ?array
    {
        if (! isset( $this->segments[ $id ] ) ) {
            return null;
        }

        return array(
            'count'     => $this->preview['count'],
            'sample'    => array_slice( $this->preview['sample'], 0, max( 0, $limit ) ),
            'scanned'   => $this->preview['scanned'],
            'truncated' => $this->preview['truncated'],
        );
    }

    public function snapshotSegment(string $id, int $limit = 10, int $maxScan = 2000): ?AudienceSnapshot
    {
        $preview = $this->previewSegment( $id, $limit, $maxScan );

        if ( null === $preview ) {
            return null;
        }

        $rule = SegmentRule::fromArray( $this->segments[ $id ]['rule'] ?? array() );

        return AudienceSnapshot::fromRule( $id, $rule, $preview, $this->takenAt );
    }
}
