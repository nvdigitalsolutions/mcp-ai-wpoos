<?php

/**
 * The `export_workspace_snapshot` tool surface.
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
use Nvoos\Core\Tool\Crm\ExportWorkspaceSnapshotTool;
use PHPUnit\Framework\TestCase;

final class ExportWorkspaceSnapshotToolTest extends TestCase
{
    private ErrorFactoryInterface $errors;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );
    }

    private function tool(): ExportWorkspaceSnapshotTool
    {
        return new ExportWorkspaceSnapshotTool($this->errors);
    }

    public function test_it_keeps_the_export_surface(): void
    {
        $tool = $this->tool();

        $this->assertSame('export_workspace_snapshot', $tool->getSlug());
        $this->assertSame('edit_posts', $tool->getRequiredCapability());
        $this->assertSame(array('workspace_id', 'sections'), $tool->getParametersSchema()['required']);
    }

    public function test_a_workspace_id_is_required(): void
    {
        $result = $this->tool()->execute(array('sections' => array()), array('user_id' => 7));

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('workspace_id', $result['error']['data']);
    }

    public function test_it_filters_sections_and_redacts_secrets(): void
    {
        $result = $this->tool()->execute(
            array(
                'workspace_id' => 'estate-a',
                'sections'     => array(
                    'settings'    => array('from_name' => 'Sales', 'smtp' => array('password' => 'hunter2')),
                    'credentials' => array(array('login' => 'x')),
                ),
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertSame('estate-a', $result['data']['workspace_id']);
        $this->assertSame(array('settings'), array_keys($result['data']['sections']));
        $this->assertSame('[redacted]', $result['data']['sections']['settings']['smtp']['password']);
        $this->assertSame('Sales', $result['data']['sections']['settings']['from_name']);
    }
}
