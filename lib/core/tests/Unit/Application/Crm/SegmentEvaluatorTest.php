<?php

/**
 * Bounded segment evaluation.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use Nvoos\Core\Application\Crm\SegmentEvaluator;
use Nvoos\Core\Domain\Crm\SegmentRule;
use PHPUnit\Framework\TestCase;

final class SegmentEvaluatorTest extends TestCase
{
    private function rule(): SegmentRule
    {
        return SegmentRule::fromArray(
            array(
                'conditions' => array(
                    array( 'field' => 'lifecycle_stage', 'operator' => 'equals', 'value' => 'lead' ),
                ),
            )
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function contacts(): array
    {
        return array(
            array( 'id' => 1, 'lifecycle_stage' => 'lead' ),
            array( 'id' => 2, 'lifecycle_stage' => 'customer' ),
            array( 'id' => 3, 'lifecycle_stage' => 'lead' ),
            array( 'id' => 4, 'lifecycle_stage' => 'lead' ),
        );
    }

    public function test_count_returns_the_number_of_matches(): void
    {
        $evaluator = new SegmentEvaluator();

        $this->assertSame( 3, $evaluator->count( $this->contacts(), $this->rule() ) );
    }

    public function test_preview_caps_the_sample(): void
    {
        $result = ( new SegmentEvaluator() )->preview( $this->contacts(), $this->rule(), 2 );

        $this->assertSame( 3, $result['count'] );
        $this->assertCount( 2, $result['sample'] );
        $this->assertSame( 1, $result['sample'][0]['id'] );
        $this->assertSame( 3, $result['sample'][1]['id'] );
        $this->assertSame( 4, $result['scanned'] );
        $this->assertFalse( $result['truncated'] );
    }

    public function test_a_zero_limit_returns_no_sample(): void
    {
        $result = ( new SegmentEvaluator() )->preview( $this->contacts(), $this->rule(), 0 );

        $this->assertSame( 3, $result['count'] );
        $this->assertSame( array(), $result['sample'] );
    }

    public function test_a_bounded_scan_reports_truncation(): void
    {
        $result = ( new SegmentEvaluator() )->preview( $this->contacts(), $this->rule(), 10, 2 );

        $this->assertSame( 2, $result['scanned'] );
        $this->assertSame( 1, $result['count'] );
        $this->assertTrue( $result['truncated'] );
    }

    public function test_an_exactly_consumed_scan_is_not_truncated(): void
    {
        $result = ( new SegmentEvaluator() )->preview( $this->contacts(), $this->rule(), 10, 4 );

        $this->assertSame( 4, $result['scanned'] );
        $this->assertFalse( $result['truncated'] );
    }

    public function test_non_array_rows_are_scanned_but_never_matched(): void
    {
        $contacts = array_merge( array( 'nope' ), $this->contacts() );

        $result = ( new SegmentEvaluator() )->preview( $contacts, $this->rule(), 10 );

        $this->assertSame( 5, $result['scanned'] );
        $this->assertSame( 3, $result['count'] );
    }

    public function test_an_empty_list_matches_nothing(): void
    {
        $result = ( new SegmentEvaluator() )->preview( array(), $this->rule() );

        $this->assertSame( 0, $result['count'] );
        $this->assertSame( 0, $result['scanned'] );
        $this->assertFalse( $result['truncated'] );
    }
}
