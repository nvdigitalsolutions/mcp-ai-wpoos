<?php

/**
 * The `manage_crm_campaign` tool surface.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool\Crm;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Crm\CampaignStateMachine;
use Nvoos\Core\Domain\Error\AccessDeniedException;
use Nvoos\Core\Tests\Support\InMemoryCampaignStore;
use Nvoos\Core\Tool\Crm\ManageCrmCampaignTool;
use PHPUnit\Framework\TestCase;

final class ManageCrmCampaignToolTest extends TestCase
{
    private ErrorFactoryInterface $errors;

    private InMemoryCampaignStore $campaigns;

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

        $this->campaigns = new InMemoryCampaignStore();
    }

    private function tool(): ManageCrmCampaignTool
    {
        return new ManageCrmCampaignTool( $this->errors, $this->campaigns );
    }

    /**
     * @return array<string, mixed>
     */
    private function context(): array
    {
        return array( 'user_id' => 7 );
    }

    public function test_it_exposes_the_campaign_surface(): void
    {
        $tool   = $this->tool();
        $schema = $tool->getParametersSchema();

        $this->assertSame( 'manage_crm_campaign', $tool->getSlug() );
        $this->assertSame( 'edit_posts', $tool->getRequiredCapability() );
        $this->assertSame( ManageCrmCampaignTool::ACTIONS, $schema['properties']['action']['enum'] );
        $this->assertContains( 'email', $schema['properties']['channels']['items']['enum'] );
        $this->assertSame( CampaignStateMachine::STATES, $schema['properties']['to']['enum'] );
    }

    public function test_it_requires_a_logged_in_user(): void
    {
        $this->expectException( AccessDeniedException::class );

        $this->tool()->execute( array( 'action' => 'list' ), array() );
    }

    public function test_it_lists_and_reads_campaigns(): void
    {
        $this->campaigns->campaigns = array(
            'spring' => array( 'id' => 'spring', 'name' => 'Spring', 'status' => 'draft' ),
        );

        $list = $this->tool()->execute( array( 'action' => 'list' ), $this->context() );

        $this->assertSame( 1, $list['data']['total'] );
        $this->assertSame( 'spring', $list['data']['items'][0]['id'] );

        $get = $this->tool()->execute( array( 'action' => 'get', 'id' => 'spring' ), $this->context() );

        $this->assertTrue( $get['success'] );
        $this->assertSame( 'Spring', $get['data']['campaign']['name'] );
    }

    public function test_a_missing_campaign_is_not_found(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'get', 'id' => 'nope' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'not_found', $result['error']['code'] );
    }

    public function test_save_requires_a_name(): void
    {
        $result = $this->tool()->execute( array( 'action' => 'save' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertArrayHasKey( 'name', $result['error']['data'] );
    }

    public function test_save_normalises_channels_and_id(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'   => 'save',
                'name'     => 'Spring Launch',
                'channels' => array( 'email', 'SMS', 'email', 'bogus' ),
            ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertArrayHasKey( 'spring-launch', $this->campaigns->campaigns );
        $this->assertSame( array( 'email', 'sms' ), $this->campaigns->campaigns['spring-launch']['channels'] );
        $this->assertSame( 'draft', $this->campaigns->campaigns['spring-launch']['status'] );
    }

    public function test_save_refuses_channels_that_are_all_unknown(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'   => 'save',
                'name'     => 'Bad',
                'channels' => array( 'carrier-pigeon' ),
            ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
        $this->assertSame( array(), $this->campaigns->campaigns );
    }

    public function test_save_keeps_the_scheduled_time_in_utc(): void
    {
        $this->tool()->execute(
            array(
                'action'       => 'save',
                'name'         => 'Timed',
                'channels'     => array( 'email' ),
                'scheduled_at' => '2026-03-01T11:00:00+02:00',
            ),
            $this->context()
        );

        $this->assertSame( '2026-03-01T09:00:00Z', $this->campaigns->campaigns['timed']['scheduled_at'] );
    }

    public function test_save_refuses_an_invalid_scheduled_time(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'       => 'save',
                'name'         => 'Broken',
                'channels'     => array( 'email' ),
                'scheduled_at' => 'soon',
            ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertArrayHasKey( 'scheduled_at', $result['error']['data'] );
    }

    public function test_save_dry_run_writes_nothing(): void
    {
        $result = $this->tool()->execute(
            array(
                'action'   => 'save',
                'name'     => 'Dry',
                'channels' => array( 'email' ),
                'dry_run'  => true,
            ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertTrue( $result['data']['dry_run'] );
        $this->assertSame( 'create', $result['data']['action'] );
        $this->assertSame( array(), $this->campaigns->campaigns );
    }

    public function test_a_legal_transition_is_applied(): void
    {
        $this->campaigns->campaigns = array(
            'spring' => array( 'id' => 'spring', 'name' => 'Spring', 'status' => 'draft' ),
        );

        $result = $this->tool()->execute(
            array( 'action' => 'transition', 'id' => 'spring', 'to' => 'scheduled' ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertSame( 'scheduled', $this->campaigns->campaigns['spring']['status'] );
    }

    public function test_an_illegal_transition_is_refused(): void
    {
        $this->campaigns->campaigns = array(
            'done' => array( 'id' => 'done', 'name' => 'Done', 'status' => 'completed' ),
        );

        $result = $this->tool()->execute(
            array( 'action' => 'transition', 'id' => 'done', 'to' => 'running' ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
        $this->assertSame( 'completed', $this->campaigns->campaigns['done']['status'] );
    }

    public function test_an_illegal_dry_run_transition_is_refused_too(): void
    {
        $this->campaigns->campaigns = array(
            'done' => array( 'id' => 'done', 'name' => 'Done', 'status' => 'completed' ),
        );

        $result = $this->tool()->execute(
            array( 'action' => 'transition', 'id' => 'done', 'to' => 'running', 'dry_run' => true ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
    }

    public function test_a_transition_needs_a_known_state(): void
    {
        $result = $this->tool()->execute(
            array( 'action' => 'transition', 'id' => 'x', 'to' => 'exploded' ),
            $this->context()
        );

        $this->assertFalse( $result['success'] );
        $this->assertArrayHasKey( 'to', $result['error']['data'] );
    }

    public function test_delete_removes_the_campaign(): void
    {
        $this->campaigns->campaigns = array(
            'spring' => array( 'id' => 'spring', 'name' => 'Spring', 'status' => 'draft' ),
        );

        $result = $this->tool()->execute( array( 'action' => 'delete', 'id' => 'spring' ), $this->context() );

        $this->assertTrue( $result['success'] );
        $this->assertArrayNotHasKey( 'spring', $this->campaigns->campaigns );
    }
}
