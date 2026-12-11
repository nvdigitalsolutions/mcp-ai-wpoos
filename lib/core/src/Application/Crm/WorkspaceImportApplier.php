<?php

/**
 * Applies an import plan to local sections.
 *
 * Pure: it builds the next section map from the bundle, the local records and
 * the planner's decisions, and returns unknown sections for `_unknown`
 * persistence. The host persists the result; nothing is written here.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

final class WorkspaceImportApplier
{
    /**
     * @param array<string, mixed>                $bundle Snapshot sections.
     * @param array<string, array<string, mixed>> $local  Local records by section and id.
     * @param array<string, mixed>                $plan   Output of WorkspaceImportPlanner::plan().
     * @return array{sections: array<string, array<string, mixed>>, unknown: array<string, mixed>}
     */
    public function apply(array $bundle, array $local, array $plan): array
    {
        $sections = $local;
        $decisions = isset($plan['plan']) && is_array($plan['plan']) ? $plan['plan'] : array();

        foreach ($decisions as $section => $sectionPlan) {
            $bundleRecords = isset($bundle[ $section ]) && is_array($bundle[ $section ]) ? $bundle[ $section ] : array();
            $byId          = $this->recordsById($bundleRecords);

            if (! isset($sections[ $section ]) || ! is_array($sections[ $section ])) {
                $sections[ $section ] = array();
            }

            foreach (array('create', 'update') as $action) {
                $ids = isset($sectionPlan[ $action ]) && is_array($sectionPlan[ $action ]) ? $sectionPlan[ $action ] : array();

                foreach ($ids as $id) {
                    if (isset($byId[ (string) $id ])) {
                        $sections[ $section ][ (string) $id ] = $byId[ (string) $id ];
                    }
                }
            }
        }

        $unknown = array();

        foreach (isset($plan['unknown']) && is_array($plan['unknown']) ? $plan['unknown'] : array() as $section) {
            if (isset($bundle[ $section ])) {
                $unknown[ (string) $section ] = $bundle[ $section ];
            }
        }

        return array(
            'sections' => $sections,
            'unknown'  => $unknown,
        );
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
