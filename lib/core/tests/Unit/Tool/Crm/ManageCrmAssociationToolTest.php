<?php

/**
 * The `manage_crm_association` tool surface.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Crm;

use Nvoos\Core\Application\Crm\AssociationService;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Tests\Support\InMemoryAssociationRegistry;
use Nvoos\Core\Tool\Crm\ManageCrmAssociationTool;
use PHPUnit\Framework\TestCase;

final class ManageCrmAssociationToolTest extends TestCase
{
    private ErrorFactoryInterface $errors;
    private InMemoryAssociationRegistry $registry;

    protected function setUp(): void
    {
        $this->errors   = $this->createMock(ErrorFactoryInterface::class);
        $this->registry = new InMemoryAssociationRegistry();

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );
    }

    private function tool(): ManageCrmAssociationTool
    {
        return new ManageCrmAssociationTool($this->errors, new AssociationService($this->registry));
    }

    public function test_it_keeps_the_association_surface(): void
    {
        $tool   = $this->tool();
        $schema = $tool->getParametersSchema();

        $this->assertSame('manage_crm_association', $tool->getSlug());
        $this->assertSame('edit_posts', $tool->getRequiredCapability());
        $this->assertSame(array('types', 'list', 'link', 'unlink'), $schema['properties']['action']['enum']);
        $this->assertSame(array('action'), $schema['required']);
    }

    public function test_types_returns_the_code_pack(): void
    {
        $result = $this->tool()->execute(array('action' => 'types'), array('user_id' => 7));

        $this->assertTrue($result['success']);
        $this->assertSame(5, $result['data']['total']);
        $this->assertSame('works_for', $result['data']['items'][0]['relation']);
    }

    public function test_list_requires_a_type_and_id(): void
    {
        $result = $this->tool()->execute(array('action' => 'list'), array('user_id' => 7));

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('type', $result['error']['data']);
    }

    public function test_link_and_list_round_trip(): void
    {
        $link = $this->tool()->execute(
            array(
                'action'    => 'link',
                'from_type' => 'contact',
                'from_id'   => 1,
                'to_type'   => 'deal',
                'to_id'     => 2,
                'relation'  => 'associated_with',
                'meta'      => array('role' => 'champion'),
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($link['success']);
        $this->assertSame('champion', $link['data']['association']['meta']['role']);

        $list = $this->tool()->execute(
            array('action' => 'list', 'type' => 'contact', 'id' => 1),
            array('user_id' => 7)
        );

        $this->assertTrue($list['success']);
        $this->assertSame(1, $list['data']['total']);
    }

    public function test_an_unregistered_relation_is_a_validation_error(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'    => 'link',
                'from_type' => 'contact',
                'from_id'   => 1,
                'to_type'   => 'company',
                'to_id'     => 2,
                'relation'  => 'invented',
            ),
            array('user_id' => 7)
        );

        $this->assertFalse($result['success']);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_unlink_reports_a_missing_edge(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'    => 'unlink',
                'from_type' => 'contact',
                'from_id'   => 1,
                'to_type'   => 'deal',
                'to_id'     => 2,
                'relation'  => 'associated_with',
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['data']['deleted']);
    }

    public function test_a_dry_run_does_not_write(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'    => 'link',
                'from_type' => 'contact',
                'from_id'   => 1,
                'to_type'   => 'deal',
                'to_id'     => 2,
                'relation'  => 'associated_with',
                'dry_run'   => true,
            ),
            array('user_id' => 7)
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['data']['dry_run']);
        $this->assertSame(array(), $this->registry->rows);
    }
}
