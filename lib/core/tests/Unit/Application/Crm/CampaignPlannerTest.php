<?php

/**
 * Campaign batching, caps and admissibility.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use Nvoos\Core\Application\Crm\CampaignPlanner;
use PHPUnit\Framework\TestCase;

final class CampaignPlannerTest extends TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function recipients(): array
    {
        return array(
            array( 'id' => 1, 'consent_email' => true ),
            array( 'id' => 2, 'consent_email' => false ),
            array( 'id' => 3, 'consent_email' => true ),
        );
    }

    public function test_it_expands_recipients_across_channels_in_order(): void
    {
        $plan = ( new CampaignPlanner() )->plan( $this->recipients(), array( 'email', 'sms' ), 2 );

        $this->assertSame( 6, $plan['planned'] );
        $this->assertSame( array( 'email', 'sms' ), $plan['channels'] );
        $this->assertCount( 3, $plan['batches'] );
        $this->assertSame( 1, $plan['batches'][0][0]['recipient']['id'] );
        $this->assertSame( 'email', $plan['batches'][0][0]['channel'] );
        $this->assertSame( 'sms', $plan['batches'][0][1]['channel'] );
    }

    public function test_channel_slugs_are_normalised_and_deduplicated(): void
    {
        $plan = ( new CampaignPlanner() )->plan( array( array( 'id' => 1 ) ), array( ' Email ', 'email', '', 'SMS' ) );

        $this->assertSame( array( 'email', 'sms' ), $plan['channels'] );
        $this->assertSame( 2, $plan['planned'] );
    }

    public function test_no_channels_plans_nothing(): void
    {
        $plan = ( new CampaignPlanner() )->plan( $this->recipients(), array() );

        $this->assertSame( 0, $plan['planned'] );
        $this->assertSame( array(), $plan['batches'] );
    }

    public function test_inadmissible_units_are_skipped_with_a_boolean_reason(): void
    {
        $plan = ( new CampaignPlanner() )->plan(
            $this->recipients(),
            array( 'email' ),
            100,
            0,
            static fn ( array $recipient, string $channel ): bool => ! empty( $recipient['consent_email'] )
        );

        $this->assertSame( 2, $plan['planned'] );
        $this->assertCount( 1, $plan['skipped'] );
        $this->assertSame( 2, $plan['skipped'][0]['recipient_id'] );
        $this->assertSame( 'inadmissible', $plan['skipped'][0]['reason'] );
    }

    public function test_a_string_verdict_becomes_the_skip_reason(): void
    {
        $plan = ( new CampaignPlanner() )->plan(
            $this->recipients(),
            array( 'email' ),
            100,
            0,
            static fn ( array $recipient ): string|bool => 2 === $recipient['id'] ? 'do_not_contact' : true
        );

        $this->assertSame( 'do_not_contact', $plan['skipped'][0]['reason'] );
    }

    public function test_a_cap_defers_the_remainder(): void
    {
        $plan = ( new CampaignPlanner() )->plan( $this->recipients(), array( 'email', 'sms' ), 100, 4 );

        $this->assertSame( 4, $plan['planned'] );
        $this->assertSame( 2, $plan['deferred'] );
        $this->assertSame( 4, array_sum( array_map( 'count', $plan['batches'] ) ) );
    }

    public function test_batches_respect_the_batch_size(): void
    {
        $plan = ( new CampaignPlanner() )->plan( $this->recipients(), array( 'email', 'sms' ), 4 );

        $this->assertCount( 2, $plan['batches'] );
        $this->assertCount( 4, $plan['batches'][0] );
        $this->assertCount( 2, $plan['batches'][1] );
    }

    public function test_a_zero_batch_size_becomes_one(): void
    {
        $plan = ( new CampaignPlanner() )->plan( array( array( 'id' => 1 ) ), array( 'email' ), 0 );

        $this->assertCount( 1, $plan['batches'] );
        $this->assertCount( 1, $plan['batches'][0] );
    }

    public function test_an_invalid_recipient_is_reported_not_fatal(): void
    {
        $plan = ( new CampaignPlanner() )->plan( array( 'nope', array( 'id' => 1 ) ), array( 'email' ) );

        $this->assertSame( 1, $plan['planned'] );
        $this->assertSame( 'invalid_recipient', $plan['skipped'][0]['reason'] );
    }

    public function test_the_recipient_identity_can_be_a_lead_or_contact_id(): void
    {
        $plan = ( new CampaignPlanner() )->plan(
            array( array( 'lead_id' => 11 ), array( 'contact_id' => 12 ) ),
            array( 'email' ),
            100
        );

        $this->assertSame( 11, $plan['batches'][0][0]['recipient']['lead_id'] );
        $this->assertSame( 12, $plan['batches'][0][1]['recipient']['contact_id'] );
    }
}
