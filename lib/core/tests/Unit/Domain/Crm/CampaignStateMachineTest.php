<?php

/**
 * Campaign lifecycle transitions and serialisation.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Crm\Campaign;
use Nvoos\Core\Domain\Crm\CampaignStateMachine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CampaignStateMachineTest extends TestCase
{
    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function legalTransitions(): array
    {
        return array(
            array( CampaignStateMachine::DRAFT, CampaignStateMachine::SCHEDULED ),
            array( CampaignStateMachine::DRAFT, CampaignStateMachine::CANCELLED ),
            array( CampaignStateMachine::SCHEDULED, CampaignStateMachine::RUNNING ),
            array( CampaignStateMachine::SCHEDULED, CampaignStateMachine::PAUSED ),
            array( CampaignStateMachine::SCHEDULED, CampaignStateMachine::CANCELLED ),
            array( CampaignStateMachine::RUNNING, CampaignStateMachine::COMPLETED ),
            array( CampaignStateMachine::RUNNING, CampaignStateMachine::PAUSED ),
            array( CampaignStateMachine::RUNNING, CampaignStateMachine::CANCELLED ),
            array( CampaignStateMachine::PAUSED, CampaignStateMachine::RUNNING ),
            array( CampaignStateMachine::PAUSED, CampaignStateMachine::CANCELLED ),
        );
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function illegalTransitions(): array
    {
        return array(
            array( CampaignStateMachine::DRAFT, CampaignStateMachine::RUNNING ),
            array( CampaignStateMachine::DRAFT, CampaignStateMachine::COMPLETED ),
            array( CampaignStateMachine::SCHEDULED, CampaignStateMachine::COMPLETED ),
            array( CampaignStateMachine::PAUSED, CampaignStateMachine::COMPLETED ),
            array( CampaignStateMachine::COMPLETED, CampaignStateMachine::RUNNING ),
            array( CampaignStateMachine::COMPLETED, CampaignStateMachine::CANCELLED ),
            array( CampaignStateMachine::CANCELLED, CampaignStateMachine::RUNNING ),
            array( CampaignStateMachine::CANCELLED, CampaignStateMachine::PAUSED ),
        );
    }

    #[DataProvider( 'legalTransitions' )]
    public function test_legal_transitions_are_accepted(string $from, string $to): void
    {
        $machine = new CampaignStateMachine();

        $this->assertTrue( $machine->canTransition( $from, $to ) );
        $machine->assertTransition( $from, $to );
        $this->addToAssertionCount( 1 );
    }

    #[DataProvider( 'illegalTransitions' )]
    public function test_illegal_transitions_are_refused(string $from, string $to): void
    {
        $machine = new CampaignStateMachine();

        $this->assertFalse( $machine->canTransition( $from, $to ) );

        $this->expectException( InvalidArgumentException::class );
        $machine->assertTransition( $from, $to );
    }

    public function test_a_failed_transition_names_both_states(): void
    {
        $machine = new CampaignStateMachine();

        try {
            $machine->assertTransition( CampaignStateMachine::COMPLETED, CampaignStateMachine::RUNNING );
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString( 'completed', $exception->getMessage() );
            $this->assertStringContainsString( 'running', $exception->getMessage() );
            return;
        }

        $this->fail( 'A completed campaign must not resume.' );
    }

    public function test_terminal_states_have_no_exits(): void
    {
        $machine = new CampaignStateMachine();

        $this->assertTrue( $machine->isTerminal( CampaignStateMachine::COMPLETED ) );
        $this->assertTrue( $machine->isTerminal( CampaignStateMachine::CANCELLED ) );
        $this->assertFalse( $machine->isTerminal( CampaignStateMachine::RUNNING ) );
        $this->assertSame( array(), $machine->nextStates( CampaignStateMachine::COMPLETED ) );
        $this->assertSame( array(), $machine->nextStates( CampaignStateMachine::CANCELLED ) );
    }

    public function test_unknown_states_normalise_to_draft(): void
    {
        $this->assertSame( CampaignStateMachine::DRAFT, CampaignStateMachine::normalise( 'bogus' ) );
        $this->assertSame( CampaignStateMachine::RUNNING, CampaignStateMachine::normalise( '  RUNNING ' ) );
    }

    public function test_next_states_are_declared_in_order(): void
    {
        $machine = new CampaignStateMachine();

        $this->assertSame(
            array(
                CampaignStateMachine::COMPLETED,
                CampaignStateMachine::PAUSED,
                CampaignStateMachine::CANCELLED,
            ),
            $machine->nextStates( CampaignStateMachine::RUNNING )
        );
    }

    public function test_a_campaign_hydrates_from_a_row(): void
    {
        $campaign = Campaign::fromArray(
            array(
                'id'             => 'cmp_1',
                'name'           => 'Spring launch',
                'segment_id'     => 'seg_vip',
                'channels'       => array( 'email', 'whatsapp' ),
                'status'         => 'scheduled',
                'scheduled_at'   => '2026-03-01T09:00:00Z',
                'audience_count' => 240,
                'counters'       => array( 'sent' => 200 ),
                'meta'           => array( 'subject' => 'Hello' ),
            )
        );

        $this->assertSame( 'cmp_1', $campaign->id );
        $this->assertSame( 'seg_vip', $campaign->segmentId );
        $this->assertSame( array( 'email', 'whatsapp' ), $campaign->channels );
        $this->assertSame( CampaignStateMachine::SCHEDULED, $campaign->status );
        $this->assertSame( 240, $campaign->audienceCount );
        $this->assertSame( '2026-03-01T09:00:00Z', $campaign->toArray()['scheduled_at'] );
    }

    public function test_an_unknown_status_hydrates_as_draft(): void
    {
        $campaign = Campaign::fromArray(
            array(
                'name'   => 'Broken row',
                'status' => 'exploded',
            )
        );

        $this->assertSame( CampaignStateMachine::DRAFT, $campaign->status );
        $this->assertNull( $campaign->segmentId );
        $this->assertNull( $campaign->scheduledAt );
        $this->assertSame( array(), $campaign->channels );
    }

    public function test_a_bad_date_is_ignored(): void
    {
        $campaign = Campaign::fromArray(
            array(
                'name'         => 'Bad date',
                'scheduled_at' => 'not-a-date',
            )
        );

        $this->assertNull( $campaign->scheduledAt );
        $this->assertNull( $campaign->toArray()['scheduled_at'] );
    }

    public function test_a_scheduled_campaign_serialises_utc(): void
    {
        $campaign = Campaign::fromArray(
            array(
                'name'         => 'Timezone',
                'scheduled_at' => '2026-03-01T11:00:00+02:00',
            )
        );

        $this->assertSame( '2026-03-01T09:00:00Z', $campaign->toArray()['scheduled_at'] );
    }
}
