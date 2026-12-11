<?php

/**
 * WorkspaceImportApplier contract.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use Nvoos\Core\Application\Crm\WorkspaceImportApplier;
use Nvoos\Core\Application\Crm\WorkspaceImportPlanner;
use PHPUnit\Framework\TestCase;

final class WorkspaceImportApplierTest extends TestCase
{
    public function test_skip_keeps_the_local_record_and_creates_new_ones(): void
    {
        $bundle = array('tags' => array( array('slug' => 'vip', 'label' => 'Bundle'), array('slug' => 'new', 'label' => 'New') ));
        $local  = array('tags' => array('vip' => array('label' => 'Local')));
        $plan   = ( new WorkspaceImportPlanner() )->plan($bundle, $local, WorkspaceImportPlanner::POLICY_SKIP);

        $result = ( new WorkspaceImportApplier() )->apply($bundle, $local, $plan);

        $this->assertSame('Local', $result['sections']['tags']['vip']['label']);
        $this->assertSame('New', $result['sections']['tags']['new']['label']);
    }

    public function test_overwrite_replaces_the_local_record(): void
    {
        $bundle = array('tags' => array( array('slug' => 'vip', 'label' => 'Bundle') ));
        $local  = array('tags' => array('vip' => array('label' => 'Local')));
        $plan   = ( new WorkspaceImportPlanner() )->plan($bundle, $local, WorkspaceImportPlanner::POLICY_OVERWRITE);

        $result = ( new WorkspaceImportApplier() )->apply($bundle, $local, $plan);

        $this->assertSame('Bundle', $result['sections']['tags']['vip']['label']);
    }

    public function test_unknown_sections_are_returned_verbatim(): void
    {
        $bundle = array('future_family' => array( array('id' => 'x', 'keep' => true) ));
        $plan   = ( new WorkspaceImportPlanner() )->plan($bundle, array(), WorkspaceImportPlanner::POLICY_SKIP);

        $result = ( new WorkspaceImportApplier() )->apply($bundle, array(), $plan);

        $this->assertSame($bundle['future_family'], $result['unknown']['future_family']);
        $this->assertArrayNotHasKey('future_family', $result['sections']);
    }

    public function test_a_planned_id_missing_from_the_bundle_is_ignored(): void
    {
        $plan = array(
            'plan'    => array('tags' => array('create' => array('ghost'), 'update' => array(), 'skip' => array())),
            'unknown' => array(),
        );

        $result = ( new WorkspaceImportApplier() )->apply(array('tags' => array()), array(), $plan);

        $this->assertSame(array(), $result['sections']['tags']);
    }
}
