<?php

/**
 * The `manage_crm_segment` tool surface.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Crm;

use DateTimeImmutable;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Error\AccessDeniedException;
use Nvoos\Core\Tests\Support\InMemorySegmentStore;
use Nvoos\Core\Tool\Crm\ManageCrmSegmentTool;
use PHPUnit\Framework\TestCase;

final class ManageCrmSegmentToolTest extends TestCase
{
    private ErrorFactoryInterface $errors;

    private InMemorySegmentStore $segments;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);

        $this->errors->method('create')->willReturnCallback(
            static fn (string $code, string $message, array $data = array()): array => array(
                'success' => false,
                'error'   => array( 'code' => $code, 'message' => $message, 'data' => $data ),
            )
        );

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array( 'code' => 'validation_failed', 'message' => $message, 'data' => $fields ),
            )
        );

        $this->errors->method('notFound')->willReturnCallback(
            static fn (string $message = 'Resource not found.'): array => array(
                'success' => false,
                'error'   => array( 'code' => 'not_found', 'message' => $message, 'data' => array() ),
            )
        );

        $this->segments = new InMemorySegmentStore();
    }

    private function tool(): ManageCrmSegmentTool
    {
        return new ManageCrmSegmentTool( $this->errors, $this->segments );
    }

    /**
     * @return array<string, mixed>
     */
    private function context(): array
    {
        return array( 'user_id' => 7 );
    }

    public function test_it_exposes_the_segment_surface(): void
    {
        $tool = $this->tool();

        $this->assertSame( 'manage_crm_segment', $tool->getSlug() );
        $this->assertSame( 'edit_posts', $tool->getRequiredCapability() );

        $schema = $tool->getParametersSchema();

        $this->assertSame( array( 'action' ), $schema['required'] );
        $this->assertSame( ManageCrmSegmentTool::ACTIONS, $schema['properties']['action']['enum'] );
        $this->assertSame( 'all', $schema['properties']['match']['default'] );
    }

    public function test_it_requires_a_logged_in_user(): void
    {
        $this->expectException( AccessDeniedException::class );

        $this->tool()->execute( array( 'action' => 'list' ), array() );
    }

    public function test_it_rejects_an_unknown_action(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'explode' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
    }

    public function test_it_lists_segments(): void
    {
        $this->segments->segments = array(
            'vip' => array( 'id' => 'vip', 'name' => 'VIP' ),
        );

        $result = $this->tool()->execute( array( 'action' => 'list' ), $this->context() );

        $this->assertTrue( $result['success'] );
        $this->assertSame( 1, $result['data']['total'] );
        $this->assertSame( 'vip', $result['data']['items'][0]['id'] );
    }

    public function test_it_reads_one_segment(): void
    {
        $this->segments->segments = array( 'vip' => array( 'id' => 'vip', 'name' => 'VIP' ) );

        $result = $this->tool()->execute( array( 'action' => 'get', 'id' => 'vip' ), $this->context() );

        $this->assertTrue( $result['success'] );
        $this->assertSame( 'vip', $result['data']['segment']['id'] );
    }

    public function test_a_missing_segment_is_not_found(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'get', 'id' => 'nope' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'not_found', $result['error']['code'] );
    }

    public function test_get_requires_an_id(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'get' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
        $this->assertArrayHasKey( 'id', $result['error']['data'] );
    }

    public function test_save_normalises_the_id_and_rule(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'     => 'save',
                'name'       => 'VIP Buyers',
                'conditions' => array(
                    array( 'field' => 'lead_score', 'operator' => 'gte', 'value' => 80 ),
                ),
            ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertArrayHasKey( 'vip-buyers', $this->segments->segments );

        $stored = $this->segments->segments['vip-buyers'];
        $this->assertSame( 'all', $stored['rule']['match'] );
        $this->assertSame( 'lead_score', $stored['rule']['groups'][0]['conditions'][0]['field'] );
        $this->assertSame( 80.0, $stored['rule']['groups'][0]['conditions'][0]['value'] );
    }

    public function test_save_uses_an_explicit_id(): void
    {
        $this->tool()->execute(
            array(
                'action'     => 'save',
                'id'         => 'Custom ID!!',
                'name'       => 'Whatever',
                'conditions' => array(
                    array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' ),
                ),
            ),
            $this->context()
        );

        $this->assertArrayHasKey( 'custom-id', $this->segments->segments );
    }

    public function test_save_refuses_an_unknown_field(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'     => 'save',
                'name'       => 'Bad',
                'conditions' => array(
                    array( 'field' => 'password', 'operator' => 'equals', 'value' => 'x' ),
                ),
            ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
        $this->assertSame( array(), $this->segments->segments );
    }

    public function test_save_refuses_an_empty_rule(): void
    {
        $result = $this->tool()->execute(
            array( 'action' => 'save', 'name' => 'Everyone' ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
        $this->assertSame( array(), $this->segments->segments );
    }

    public function test_save_requires_a_name(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'save' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertArrayHasKey( 'name', $result['error']['data'] );
    }

    public function test_save_dry_run_writes_nothing(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'     => 'save',
                'name'       => 'Dry',
                'dry_run'    => true,
                'conditions' => array(
                    array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' ),
                ),
            ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertTrue( $result['data']['dry_run'] );
        $this->assertFalse( $result['data']['writes'] );
        $this->assertSame( 'create', $result['data']['action'] );
        $this->assertSame( array(), $this->segments->segments );
    }

    public function test_a_store_refusal_is_reported(): void
    {
        $this->segments->refuse = true;

        $result = $this->tool()->execute(
            array(
                'action'     => 'save',
                'name'       => 'Refused',
                'conditions' => array(
                    array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' ),
                ),
            ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'segment_rejected', $result['error']['code'] );
    }

    public function test_delete_needs_an_existing_segment(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'delete', 'id' => 'nope' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'not_found', $result['error']['code'] );
    }

    public function test_delete_dry_run_writes_nothing(): void
    {
        $this->segments->segments = array( 'vip' => array( 'id' => 'vip', 'name' => 'VIP' ) );

        $result = $this->tool()->execute(
            array( 'action' => 'delete', 'id' => 'vip', 'dry_run' => true ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertSame( 'delete', $result['data']['action'] );
        $this->assertArrayHasKey( 'vip', $this->segments->segments );
    }

    public function test_delete_removes_the_segment(): void
    {
        $this->segments->segments = array( 'vip' => array( 'id' => 'vip', 'name' => 'VIP' ) );

        $result = $this->tool()->execute( array( 'action' => 'delete', 'id' => 'vip' ), $this->context() );

        $this->assertTrue( $result['success'] );
        $this->assertArrayNotHasKey( 'vip', $this->segments->segments );
    }

    public function test_preview_returns_a_snapshot(): void
    {
        $this->segments->segments = array(
            'vip' => array(
                'id'   => 'vip',
                'name' => 'VIP',
                'rule' => array(
                    'match'  => 'all',
                    'groups' => array(
                        array(
                            'match'      => 'all',
                            'conditions' => array(
                                array( 'field' => 'lead_score', 'operator' => 'gte', 'value' => 80 ),
                            ),
                        ),
                    ),
                ),
            ),
        );

        $this->segments->preview = array(
            'count'     => 12,
            'sample'    => array( array( 'id' => 3 ) ),
            'scanned'   => 120,
            'truncated' => false,
        );

        $this->segments->takenAt = new DateTimeImmutable( '2026-12-10T10:00:00Z' );

        $result = $this->tool()->execute(
            array( 'action' => 'preview', 'id' => 'vip', 'limit' => 1 ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertSame( 12, $result['data']['count'] );
        $this->assertSame( 64, strlen( $result['data']['rule_hash'] ) );
        $this->assertSame( '2026-12-10T10:00:00Z', $result['data']['taken_at'] );
        $this->assertCount( 1, $result['data']['sample'] );
    }

    public function test_preview_of_a_missing_segment_is_not_found(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'preview', 'id' => 'nope' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'not_found', $result['error']['code'] );
    }
}
