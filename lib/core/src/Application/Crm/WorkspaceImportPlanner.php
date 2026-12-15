<?php

/**
 * Plans a workspace import without writing.
 *
 * The planner compares a bundle's sections with the local records and returns
 * create/update/skip decisions for the chosen policy. It never writes; the host
 * applies the plan. Unknown sections are preserved for the caller to store under
 * `_unknown` rather than dropped.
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
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;

final class WorkspaceImportPlanner
{
    public const POLICY_SKIP      = 'skip';
    public const POLICY_OVERWRITE = 'overwrite';
    public const POLICY_MERGE     = 'merge';

    public const POLICIES = array(
        self::POLICY_SKIP,
        self::POLICY_OVERWRITE,
        self::POLICY_MERGE,
    );

    /**
     * @param array<string, mixed>                $bundle Snapshot sections.
     * @param array<string, array<string, mixed>> $local  Local records by section and id.
     * @param string                              $policy One of POLICIES.
     * @return array{
     *   policy: string,
     *   plan: array<string, array{create: list<string>, update: list<string>, skip: list<string>}>,
     *   counts: array{create: int, update: int, skip: int},
     *   unknown: list<string>,
     *   writes: false
     * }
     */
    public function plan(array $bundle, array $local, string $policy = self::POLICY_SKIP): array
    {
        $policy = strtolower(trim($policy));

        if (! in_array($policy, self::POLICIES, true)) {
            throw new InvalidArgumentException('Unknown import policy.');
        }

        $plan    = array();
        $unknown = array();
        $counts  = array('create' => 0, 'update' => 0, 'skip' => 0);

        foreach ($bundle as $section => $records) {
            if (! in_array($section, WorkspaceSnapshot::INCLUDED_SECTIONS, true)) {
                $unknown[] = (string) $section;
                continue;
            }

            if (! is_array($records)) {
                continue;
            }

            $plan[ $section ] = array('create' => array(), 'update' => array(), 'skip' => array());
            $existing         = isset($local[ $section ]) && is_array($local[ $section ]) ? $local[ $section ] : array();

            foreach ($records as $key => $record) {
                $id = $this->recordId($key, $record);

                if ('' === $id) {
                    continue;
                }

                if (! array_key_exists($id, $existing)) {
                    $plan[ $section ]['create'][] = $id;
                    ++$counts['create'];
                    continue;
                }

                if (self::POLICY_SKIP === $policy) {
                    $plan[ $section ]['skip'][] = $id;
                    ++$counts['skip'];
                    continue;
                }

                $plan[ $section ]['update'][] = $id;
                ++$counts['update'];
            }
        }

        return array(
            'policy'  => $policy,
            'plan'    => $plan,
            'counts'  => $counts,
            'unknown' => array_values(array_unique($unknown)),
            'writes'  => false,
        );
    }

    /**
     * @param mixed $record Bundle record.
     */
    private function recordId(int|string $key, mixed $record): string
    {
        if (is_array($record)) {
            foreach (array('id', 'slug') as $field) {
                if (isset($record[ $field ]) && is_scalar($record[ $field ]) && '' !== (string) $record[ $field ]) {
                    return (string) $record[ $field ];
                }
            }
        }

        return is_string($key) ? $key : '';
    }
}
