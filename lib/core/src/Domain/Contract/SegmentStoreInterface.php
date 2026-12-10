<?php

/**
 * Persistence contract for CRM segments.
 *
 * A host implements this over its own storage (a WordPress option, a Laravel
 * table, the toolkit manifest). The rule itself is always a `SegmentRule`; the
 * store owns identity, naming and listing only.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\Crm\AudienceSnapshot;

interface SegmentStoreInterface
{
    /**
     * List saved segments, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function listSegments(int $limit = 50, int $offset = 0): array;

    /**
     * Read one segment by id.
     *
     * @return array<string, mixed>|null
     */
    public function getSegment(string $id): ?array;

    /**
     * Create or replace a segment.
     *
     * The row carries `id`, `name`, `description`, `rule` (a `SegmentRule`
     * array) and an optional `status`. A host may reject an unknown rule
     * vocabulary rather than storing a segment it cannot evaluate.
     *
     * @param array<string, mixed> $segment
     * @return array<string, mixed>|null The stored row, or null on refusal.
     */
    public function saveSegment(array $segment): ?array;

    /**
     * Delete a segment by id.
     */
    public function deleteSegment(string $id): bool;

    /**
     * Count and sample the segment as it would be evaluated now.
     *
     * @return array{count: int, sample: list<array<string, mixed>>, scanned: int, truncated: bool}|null
     */
    public function previewSegment(string $id, int $limit = 10, int $maxScan = 2000): ?array;

    /**
     * Freeze the segment as an audience snapshot.
     *
     * @return AudienceSnapshot|null Null when the segment does not exist.
     */
    public function snapshotSegment(string $id, int $limit = 10, int $maxScan = 2000): ?AudienceSnapshot;
}
