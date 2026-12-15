<?php

namespace Nvoos\Laravel\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Nvoos\Core\Domain\Contract\WorkspaceSnapshotStoreInterface;
use Nvoos\Laravel\Support\TenantScope;

/**
 * Proposal 194 P2-A — the Laravel workspace snapshot store.
 */
final class WorkspaceSnapshotStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantScope::resolveUsing(null);

        parent::tearDown();
    }

    public function test_sections_round_trip(): void
    {
        $store = $this->app->make(WorkspaceSnapshotStoreInterface::class);

        $this->assertSame(array(), $store->sections('estate-a'));

        $sections = array('tags' => array('vip' => array('slug' => 'vip')));

        $store->persist('estate-a', $sections, array('future' => array('x' => 1)));

        $this->assertSame($sections, $store->sections('estate-a'));
        $this->assertSame(
            array('future' => array('x' => 1)),
            \Nvoos\Laravel\Models\CrmWorkspaceSnapshot::query()->first()->getAttribute('unknown')
        );
    }

    public function test_persist_replaces_the_map(): void
    {
        $store = $this->app->make(WorkspaceSnapshotStoreInterface::class);

        $store->persist('estate-a', array('tags' => array('vip' => array())), array());
        $store->persist('estate-a', array('tags' => array('priority' => array())), array());

        $this->assertSame(array('tags' => array('priority' => array())), $store->sections('estate-a'));
    }

    public function test_another_estate_cannot_read_the_snapshot(): void
    {
        $store = $this->app->make(WorkspaceSnapshotStoreInterface::class);

        $store->persist('estate-a', array('tags' => array('vip' => array())), array());

        TenantScope::resolveUsing(static fn (): string => 'estate-b');

        $this->assertSame(array(), $store->sections('estate-a'));
    }
}
