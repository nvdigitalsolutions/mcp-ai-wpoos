<?php

/**
 * Audience snapshot identity and serialisation.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Crm;

use DateTimeImmutable;
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\SegmentRule;
use PHPUnit\Framework\TestCase;

final class AudienceSnapshotTest extends TestCase
{
    private function rule(string $stage = 'lead'): SegmentRule
    {
        return SegmentRule::fromArray(
            array(
                'conditions' => array(
                    array( 'field' => 'lifecycle_stage', 'operator' => 'equals', 'value' => $stage ),
                ),
            )
        );
    }

    public function test_it_copies_the_preview(): void
    {
        $snapshot = AudienceSnapshot::fromRule(
            'seg_vip',
            $this->rule(),
            array(
                'count'     => 12,
                'sample'    => array( array( 'id' => 3 ), array( 'id' => 7 ) ),
                'scanned'   => 200,
                'truncated' => true,
            ),
            new DateTimeImmutable( '2026-12-10T10:00:00Z' )
        );

        $this->assertSame( 'seg_vip', $snapshot->segmentId );
        $this->assertSame( 12, $snapshot->count );
        $this->assertSame( array( array( 'id' => 3 ), array( 'id' => 7 ) ), $snapshot->sample );
        $this->assertSame( 200, $snapshot->scanned );
        $this->assertTrue( $snapshot->truncated );
        $this->assertSame( 64, strlen( $snapshot->ruleHash ) );
    }

    public function test_the_rule_hash_is_stable_for_the_same_definition(): void
    {
        $this->assertSame(
            AudienceSnapshot::hashRule( $this->rule() ),
            AudienceSnapshot::hashRule( $this->rule() )
        );
    }

    public function test_the_rule_hash_changes_when_the_definition_changes(): void
    {
        $this->assertNotSame(
            AudienceSnapshot::hashRule( $this->rule( 'lead' ) ),
            AudienceSnapshot::hashRule( $this->rule( 'customer' ) )
        );
    }

    public function test_to_array_round_trips(): void
    {
        $snapshot = AudienceSnapshot::fromRule(
            'seg_a',
            $this->rule(),
            array( 'count' => 2, 'sample' => array(), 'scanned' => 5, 'truncated' => false ),
            new DateTimeImmutable( '2026-12-10T10:00:00Z' )
        );

        $array = $snapshot->toArray();
        $again = AudienceSnapshot::fromArray( $array );

        $this->assertSame( $array, $again->toArray() );
        $this->assertSame( '2026-12-10T10:00:00Z', $array['taken_at'] );
    }

    public function test_from_array_defaults_missing_fields(): void
    {
        $snapshot = AudienceSnapshot::fromArray( array( 'segment_id' => 'seg_x' ) );

        $this->assertSame( 'seg_x', $snapshot->segmentId );
        $this->assertSame( '', $snapshot->ruleHash );
        $this->assertSame( 0, $snapshot->count );
        $this->assertSame( array(), $snapshot->sample );
        $this->assertSame( 0, $snapshot->scanned );
        $this->assertFalse( $snapshot->truncated );
        $this->assertNull( $snapshot->takenAt );
    }
}
