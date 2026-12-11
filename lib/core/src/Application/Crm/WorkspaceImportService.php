<?php

/**
 * Imports a workspace snapshot: preview by default, persist on request.
 *
 * The service composes the planner and applier and adds the one rule the pure
 * pieces cannot express: under `merge`, a local record with a newer
 * `updated_at` than the bundle's is skipped and reported as a conflict. Only an
 * explicit `overwrite` may replace it. A dry run never writes.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\WorkspaceSnapshotStoreInterface;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;

final class WorkspaceImportService
{
    public function __construct(private readonly WorkspaceSnapshotStoreInterface $store)
    {
    }

    /**
     * @return array{
     *   policy: string,
     *   dry_run: bool,
     *   counts: array{create: int, update: int, skip: int},
     *   conflicts: list<string>,
     *   unknown: list<string>,
     *   writes: bool
     * }
     */
    public function import(
        string $workspaceId,
        WorkspaceSnapshot $snapshot,
        string $policy = WorkspaceImportPlanner::POLICY_SKIP,
        bool $dryRun = true
    ): array {
        $policy = strtolower(trim($policy));

        if (! in_array($policy, WorkspaceImportPlanner::POLICIES, true)) {
            throw new InvalidArgumentException('Unknown import policy.');
        }

        $bundle = $snapshot->sections;
        $local  = $this->store->sections($workspaceId);
        $plan   = ( new WorkspaceImportPlanner() )->plan($bundle, $local, $policy);

        $conflicts = array();

        if (WorkspaceImportPlanner::POLICY_MERGE === $policy) {
            foreach ($plan['plan'] as $section => &$sectionPlan) {
                $bundleRecords = isset($bundle[ $section ]) && is_array($bundle[ $section ]) ? $bundle[ $section ] : array();
                $byId          = $this->recordsById($bundleRecords);

                foreach ($sectionPlan['update'] as $index => $id) {
                    $localStamp  = $this->stamp($local[ $section ][ $id ]['updated_at'] ?? null);
                    $bundleStamp = $this->stamp($byId[ (string) $id ]['updated_at'] ?? null);

                    if ($localStamp > $bundleStamp) {
                        unset($sectionPlan['update'][ $index ]);
                        $sectionPlan['skip'][] = $id;
                        --$plan['counts']['update'];
                        ++$plan['counts']['skip'];
                        $conflicts[] = $section . '.' . $id;
                    }
                }

                $sectionPlan['update'] = array_values($sectionPlan['update']);
            }

            unset($sectionPlan);
        }

        $applied = ( new WorkspaceImportApplier() )->apply($bundle, $local, $plan);

        if (! $dryRun) {
            $this->store->persist($workspaceId, $applied['sections'], $applied['unknown']);
        }

        return array(
            'policy'    => $policy,
            'dry_run'   => $dryRun,
            'counts'    => $plan['counts'],
            'conflicts' => array_values(array_unique($conflicts)),
            'unknown'   => $plan['unknown'],
            'writes'    => ! $dryRun,
        );
    }

    /**
     * @param mixed $value Stored timestamp.
     */
    private function stamp(mixed $value): int
    {
        if (! is_string($value) || '' === $value) {
            return 0;
        }

        $stamp = strtotime($value);

        return false === $stamp ? 0 : $stamp;
    }

    /**
     * @param array<mixed, mixed> $records Bundle records.
     * @return array<string, mixed>
     */
    private function recordsById(array $records): array
    {
        $byId = array();

        foreach ($records as $key => $record) {
            if (is_array($record)) {
                foreach (array('id', 'slug') as $field) {
                    if (isset($record[ $field ]) && is_scalar($record[ $field ]) && '' !== (string) $record[ $field ]) {
                        $byId[ (string) $record[ $field ] ] = $record;
                        continue 2;
                    }
                }
            }

            if (is_string($key) && '' !== $key) {
                $byId[ $key ] = $record;
            }
        }

        return $byId;
    }
}
