<?php

/**
 * WorkspaceImportService contract.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use Nvoos\Core\Application\Crm\WorkspaceImportPlanner;
use Nvoos\Core\Application\Crm\WorkspaceImportService;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;
use Nvoos\Core\Tests\Support\InMemoryWorkspaceSnapshotStore;
use PHPUnit\Framework\TestCase;

final class WorkspaceImportServiceTest extends TestCase
{
    public function test_it_previews_without_writing_by_default(): void
    {
        $store  = new InMemoryWorkspaceSnapshotStore();
        $result = ( new WorkspaceImportService($store) )->import(
            'estate-a',
            WorkspaceSnapshot::export(array('tags' => array( array('slug' => 'vip') )))
        );

        $this->assertTrue($result['dry_run']);
        $this->assertFalse($result['writes']);
        $this->assertSame(1, $result['counts']['create']);
        $this->assertSame(0, $store->persists);
    }

    public function test_it_persists_when_asked(): void
    {
        $store  = new InMemoryWorkspaceSnapshotStore();
        $result = ( new WorkspaceImportService($store) )->import(
            'estate-a',
            WorkspaceSnapshot::export(array('tags' => array( array('slug' => 'vip') ))),
            WorkspaceImportPlanner::POLICY_SKIP,
            false
        );

        $this->assertTrue($result['writes']);
        $this->assertSame(1, $store->persists);
        $this->assertSame('vip', $store->sectionsByWorkspace['estate-a']['tags']['vip']['slug']);
    }

    public function test_merge_skips_a_newer_local_record(): void
    {
        $store = new InMemoryWorkspaceSnapshotStore();
        $store->sectionsByWorkspace['estate-a'] = array(
            'tags' => array(
                'vip' => array('slug' => 'vip', 'label' => 'Local newer', 'updated_at' => '2026-06-02T00:00:00Z'),
            ),
        );

        $result = ( new WorkspaceImportService($store) )->import(
            'estate-a',
            WorkspaceSnapshot::export(array('tags' => array( array('slug' => 'vip', 'label' => 'Bundle older', 'updated_at' => '2026-06-01T00:00:00Z') ))),
            WorkspaceImportPlanner::POLICY_MERGE
        );

        $this->assertSame(array('tags.vip'), $result['conflicts']);
        $this->assertSame(0, $result['counts']['update']);
        $this->assertSame(1, $result['counts']['skip']);
    }

    public function test_overwrite_replaces_a_newer_local_record(): void
    {
        $store = new InMemoryWorkspaceSnapshotStore();
        $store->sectionsByWorkspace['estate-a'] = array(
            'tags' => array(
                'vip' => array('slug' => 'vip', 'label' => 'Local newer', 'updated_at' => '2026-06-02T00:00:00Z'),
            ),
        );

        $result = ( new WorkspaceImportService($store) )->import(
            'estate-a',
            WorkspaceSnapshot::export(array('tags' => array( array('slug' => 'vip', 'label' => 'Bundle older', 'updated_at' => '2026-06-01T00:00:00Z') ))),
            WorkspaceImportPlanner::POLICY_OVERWRITE
        );

        $this->assertSame(array(), $result['conflicts']);
        $this->assertSame(1, $result['counts']['update']);
    }
}
