<?php

/**
 * The `import_workspace_snapshot` tool surface.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Crm;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\WorkspaceSnapshot;
use Nvoos\Core\Tests\Support\InMemoryWorkspaceSnapshotStore;
use Nvoos\Core\Tool\Crm\ImportWorkspaceSnapshotTool;
use PHPUnit\Framework\TestCase;

final class ImportWorkspaceSnapshotToolTest extends TestCase
{
    private ErrorFactoryInterface $errors;
    private InMemoryWorkspaceSnapshotStore $store;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);
        $this->store  = new InMemoryWorkspaceSnapshotStore();

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );
    }

    private function tool(): ImportWorkspaceSnapshotTool
    {
        return new ImportWorkspaceSnapshotTool($this->errors, $this->store);
    }

    private function bundle(array $sections = array()): array
    {
        return WorkspaceSnapshot::export($sections)->toArray();
    }

    public function test_it_keeps_the_import_surface(): void
    {
        $tool = $this->tool();

        $this->assertSame('import_workspace_snapshot', $tool->getSlug());
        $this->assertSame('edit_posts', $tool->getRequiredCapability());
        $this->assertSame(true, $tool->getParametersSchema()['properties']['dry_run']['default']);
    }

    public function test_dry_run_is_the_default_and_writes_nothing(): void
    {
        $result = $this->tool()->execute(
            array(
                'workspace_id' => 'estate-a',
                'bundle'       => $this->bundle(array('tags' => array( array('slug' => 'vip') ))),
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['writes']);
        $this->assertSame(0, $this->store->persists);
    }

    public function test_an_explicit_apply_persists(): void
    {
        $result = $this->tool()->execute(
            array(
                'workspace_id' => 'estate-a',
                'bundle'       => $this->bundle(array('tags' => array( array('slug' => 'vip') ))),
                'dry_run'      => false,
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['writes']);
        $this->assertSame(1, $this->store->persists);
    }

    public function test_an_unknown_bundle_kind_is_a_validation_error(): void
    {
        $result = $this->tool()->execute(
            array(
                'workspace_id' => 'estate-a',
                'bundle'       => array('kind' => 'other', 'schema_version' => 1, 'sections' => array()),
            ),
            array('user_id' => 7)
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
    }
}
