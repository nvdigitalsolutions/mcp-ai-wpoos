<?php

/**
 * The `get_crm_campaign_performance` tool surface.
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
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\SegmentRule;
use Nvoos\Core\Tests\Support\InMemoryCampaignStore;
use Nvoos\Core\Tool\Crm\GetCrmCampaignPerformanceTool;
use PHPUnit\Framework\TestCase;

final class GetCrmCampaignPerformanceToolTest extends TestCase
{
    private ErrorFactoryInterface $errors;

    private InMemoryCampaignStore $campaigns;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);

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

    private function tool(): GetCrmCampaignPerformanceTool
    {
        return new GetCrmCampaignPerformanceTool( $this->errors, $this->campaigns );
    }

    /**
     * @return array<string, mixed>
     */
    private function context(): array
    {
        return array( 'user_id' => 7 );
    }

    private function seed(): void
    {
        $this->campaigns->campaigns = array(
            'spring' => array(
                'id'     => 'spring',
                'name'   => 'Spring',
                'status' => 'completed',
            ),
        );

        $this->campaigns->counters = array(
            'spring' => array( 'sent' => 9, 'failed' => 1, 'skipped' => 2, 'deferred' => 0 ),
        );

        $rule = SegmentRule::fromArray(
            array(
                'conditions' => array(
                    array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' ),
                ),
            )
        );

        $this->campaigns->snapshots = array(
            'spring' => AudienceSnapshot::fromRule(
                'web-leads',
                $rule,
                array( 'count' => 12, 'sample' => array(), 'scanned' => 50, 'truncated' => false ),
                new DateTimeImmutable( '2026-03-01T08:00:00Z' )
            ),
        );
    }

    public function test_it_is_a_read_tool(): void
    {
        $tool = $this->tool();

        $this->assertSame( 'get_crm_campaign_performance', $tool->getSlug() );
        $this->assertSame( 'read', $tool->getRequiredCapability() );
        $this->assertSame( array( 'campaign_id' ), $tool->getParametersSchema()['required'] );
    }

    public function test_a_campaign_id_is_required(): void
    {
        $result = $this->tool()->execute( array(), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'validation_failed', $result['error']['code'] );
    }

    public function test_a_missing_campaign_is_not_found(): void
    {
        $result = $this->tool()->execute( array( 'campaign_id' => 'nope' ), $this->context() );

        $this->assertFalse( $result['success'] );
        $this->assertSame( 'not_found', $result['error']['code'] );
    }

    public function test_it_returns_counters_and_the_snapshot(): void
    {
        $this->seed();

        $result = $this->tool()->execute( array( 'campaign_id' => 'spring' ), $this->context() );

        $this->assertTrue( $result['success'] );
        $this->assertSame( 9, $result['data']['performance']['sent'] );
        $this->assertSame( 12, $result['data']['snapshot']['count'] );
        $this->assertSame( 'web-leads', $result['data']['snapshot']['segment_id'] );
        $this->assertSame( '2026-03-01T08:00:00Z', $result['data']['snapshot']['taken_at'] );
        $this->assertSame( 'completed', $result['data']['campaign']['status'] );
    }

    public function test_the_snapshot_can_be_omitted(): void
    {
        $this->seed();

        $result = $this->tool()->execute(
            array( 'campaign_id' => 'spring', 'include_snapshot' => false ),
            $this->context()
        );

        $this->assertTrue( $result['success'] );
        $this->assertArrayNotHasKey( 'snapshot', $result['data'] );
    }

    public function test_a_campaign_without_a_snapshot_reports_null(): void
    {
        $this->campaigns->campaigns = array(
            'draft' => array( 'id' => 'draft', 'name' => 'Draft', 'status' => 'draft' ),
        );

        $result = $this->tool()->execute( array( 'campaign_id' => 'draft' ), $this->context() );

        $this->assertTrue( $result['success'] );
        $this->assertNull( $result['data']['snapshot'] );
        $this->assertSame( 0, $result['data']['performance']['sent'] );
    }
}
