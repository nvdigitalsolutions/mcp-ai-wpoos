<?php

/**
 * WorkspaceImportPlanner contract.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use InvalidArgumentException;
use Nvoos\Core\Application\Crm\WorkspaceImportPlanner;
use PHPUnit\Framework\TestCase;

final class WorkspaceImportPlannerTest extends TestCase
{
    public function test_skip_keeps_existing_and_creates_new(): void
    {
        $plan = ( new WorkspaceImportPlanner() )->plan(
            array('segments' => array( array('id' => 'vip'), array('id' => 'new') )),
            array('segments' => array('vip' => array('name' => 'Existing'))),
            WorkspaceImportPlanner::POLICY_SKIP
        );

        $this->assertSame(array('new'), $plan['plan']['segments']['create']);
        $this->assertSame(array('vip'), $plan['plan']['segments']['skip']);
        $this->assertSame(array(), $plan['plan']['segments']['update']);
        $this->assertSame(1, $plan['counts']['create']);
        $this->assertSame(1, $plan['counts']['skip']);
        $this->assertFalse($plan['writes']);
    }

    public function test_overwrite_updates_existing(): void
    {
        $plan = ( new WorkspaceImportPlanner() )->plan(
            array('segments' => array( array('id' => 'vip'), array('id' => 'new') )),
            array('segments' => array('vip' => array('name' => 'Existing'))),
            WorkspaceImportPlanner::POLICY_OVERWRITE
        );

        $this->assertSame(array('vip'), $plan['plan']['segments']['update']);
        $this->assertSame(array('new'), $plan['plan']['segments']['create']);
        $this->assertSame(1, $plan['counts']['update']);
    }

    public function test_merge_follows_the_overwrite_plan(): void
    {
        $plan = ( new WorkspaceImportPlanner() )->plan(
            array('tags' => array( array('slug' => 'vip') )),
            array('tags' => array('vip' => array())),
            WorkspaceImportPlanner::POLICY_MERGE
        );

        $this->assertSame(array('vip'), $plan['plan']['tags']['update']);
    }

    public function test_unknown_sections_are_reported_not_planned(): void
    {
        $plan = ( new WorkspaceImportPlanner() )->plan(
            array('unknown_family' => array( array('id' => 'x') )),
            array(),
            WorkspaceImportPlanner::POLICY_SKIP
        );

        $this->assertSame(array('unknown_family'), $plan['unknown']);
        $this->assertArrayNotHasKey('unknown_family', $plan['plan']);
    }

    public function test_keyed_records_without_an_id_use_the_key(): void
    {
        $plan = ( new WorkspaceImportPlanner() )->plan(
            array('tags' => array('vip' => array('label' => 'VIP'))),
            array(),
            WorkspaceImportPlanner::POLICY_SKIP
        );

        $this->assertSame(array('vip'), $plan['plan']['tags']['create']);
    }

    public function test_an_unknown_policy_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ( new WorkspaceImportPlanner() )->plan(array(), array(), 'sometimes');
    }
}
