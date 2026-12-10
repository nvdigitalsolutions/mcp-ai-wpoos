<?php

/**
 * Segment rule vocabulary and matching.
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
use Nvoos\Core\Domain\Crm\SegmentCondition;
use Nvoos\Core\Domain\Crm\SegmentGroup;
use Nvoos\Core\Domain\Crm\SegmentRule;
use PHPUnit\Framework\TestCase;

final class SegmentRuleTest extends TestCase
{
    public function test_it_builds_nested_groups(): void
    {
        $rule = SegmentRule::fromArray(
            array(
                'match'  => 'all',
                'groups' => array(
                    array(
                        'match'      => 'all',
                        'conditions' => array(
                            array( 'field' => 'lifecycle_stage', 'operator' => 'equals', 'value' => 'lead' ),
                            array( 'field' => 'consent_email', 'operator' => 'equals', 'value' => true ),
                        ),
                    ),
                    array(
                        'match'      => 'any',
                        'conditions' => array(
                            array( 'field' => 'lead_score', 'operator' => 'gte', 'value' => '80' ),
                            array( 'field' => 'tags', 'operator' => 'contains', 'value' => 'vip' ),
                        ),
                    ),
                ),
            )
        );

        $this->assertCount( 2, $rule->groups );
        $this->assertSame( 4, $rule->conditionCount() );
        $this->assertSame( SegmentGroup::MATCH_ANY, $rule->groups[1]->match );
    }

    public function test_a_flat_conditions_list_becomes_one_all_group(): void
    {
        $rule = SegmentRule::fromArray(
            array(
                'conditions' => array(
                    array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' ),
                ),
            )
        );

        $this->assertCount( 1, $rule->groups );
        $this->assertSame( SegmentGroup::MATCH_ALL, $rule->groups[0]->match );
        $this->assertSame( 1, $rule->conditionCount() );
    }

    public function test_it_rejects_an_unknown_field(): void
    {
        $this->expectException( InvalidArgumentException::class );

        SegmentRule::fromArray(
            array(
                'conditions' => array(
                    array( 'field' => 'password', 'operator' => 'equals', 'value' => 'x' ),
                ),
            )
        );
    }

    public function test_it_rejects_an_unknown_operator(): void
    {
        $this->expectException( InvalidArgumentException::class );

        SegmentRule::fromArray(
            array(
                'conditions' => array(
                    array( 'field' => 'source', 'operator' => 'regex', 'value' => '.*' ),
                ),
            )
        );
    }

    public function test_it_rejects_a_numeric_operator_on_a_text_field(): void
    {
        $this->expectException( InvalidArgumentException::class );

        SegmentCondition::fromArray(
            array( 'field' => 'source', 'operator' => 'gte', 'value' => 3 )
        );
    }

    public function test_it_caps_the_group_count(): void
    {
        $this->expectException( InvalidArgumentException::class );

        SegmentRule::fromArray(
            array(
                'groups' => array(
                    array( 'conditions' => array() ),
                    array( 'conditions' => array() ),
                    array( 'conditions' => array() ),
                    array( 'conditions' => array() ),
                ),
            )
        );
    }

    public function test_it_caps_the_condition_count(): void
    {
        $conditions = array();

        for ($i = 0; $i < SegmentRule::MAX_CONDITIONS + 1; $i++) {
            $conditions[] = array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' );
        }

        $this->expectException( InvalidArgumentException::class );

        SegmentRule::fromArray( array( 'conditions' => $conditions ) );
    }

    public function test_an_invalid_group_match_falls_back_to_all(): void
    {
        $rule = SegmentRule::fromArray(
            array(
                'groups' => array(
                    array(
                        'match'      => 'most',
                        'conditions' => array(
                            array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' ),
                        ),
                    ),
                ),
            )
        );

        $this->assertSame( SegmentGroup::MATCH_ALL, $rule->groups[0]->match );
    }

    public function test_all_and_any_combine_groups(): void
    {
        $contact = array(
            'lifecycle_stage' => 'lead',
            'lead_score'      => 85,
            'tags'            => array( 'vip', 'newsletter' ),
            'consent_email'   => true,
        );

        $all = SegmentRule::fromArray(
            array(
                'match'  => 'all',
                'groups' => array(
                    array( 'conditions' => array( array( 'field' => 'lifecycle_stage', 'operator' => 'equals', 'value' => 'lead' ) ) ),
                    array( 'conditions' => array( array( 'field' => 'lead_score', 'operator' => 'gte', 'value' => 50 ) ) ),
                ),
            )
        );

        $any = SegmentRule::fromArray(
            array(
                'match'  => 'any',
                'groups' => array(
                    array( 'conditions' => array( array( 'field' => 'lifecycle_stage', 'operator' => 'equals', 'value' => 'customer' ) ) ),
                    array( 'conditions' => array( array( 'field' => 'lead_score', 'operator' => 'gte', 'value' => 50 ) ) ),
                ),
            )
        );

        $this->assertTrue( $all->matches( $contact ) );
        $this->assertTrue( $any->matches( $contact ) );
    }

    public function test_a_group_any_matches_one_condition(): void
    {
        $rule = SegmentRule::fromArray(
            array(
                'conditions' => array(
                    array( 'field' => 'source', 'operator' => 'equals', 'value' => 'web' ),
                ),
            )
        );

        $this->assertFalse( $rule->matches( array( 'source' => 'phone' ) ) );
        $this->assertTrue( $rule->matches( array( 'source' => 'web' ) ) );
    }

    public function test_tags_accept_a_comma_separated_string(): void
    {
        $condition = SegmentCondition::fromArray(
            array( 'field' => 'tags', 'operator' => 'contains', 'value' => 'vip' )
        );

        $this->assertTrue( $condition->matches( array( 'tags' => 'newsletter, vip, wholesale' ) ) );
        $this->assertFalse( $condition->matches( array( 'tags' => 'newsletter' ) ) );
        $this->assertFalse( $condition->matches( array( 'tags' => '' ) ) );
    }

    public function test_numeric_ranges_inclusive(): void
    {
        $condition = SegmentCondition::fromArray(
            array( 'field' => 'last_activity_days', 'operator' => 'between', 'value' => array( 7, 30 ) )
        );

        $this->assertTrue( $condition->matches( array( 'last_activity_days' => 7 ) ) );
        $this->assertTrue( $condition->matches( array( 'last_activity_days' => 30 ) ) );
        $this->assertFalse( $condition->matches( array( 'last_activity_days' => 31 ) ) );
        $this->assertFalse( $condition->matches( array() ) );
    }

    public function test_exists_and_not_exists(): void
    {
        $exists = SegmentCondition::fromArray(
            array( 'field' => 'source', 'operator' => 'exists' )
        );
        $tags_exists = SegmentCondition::fromArray(
            array( 'field' => 'tags', 'operator' => 'exists' )
        );
        $missing = SegmentCondition::fromArray(
            array( 'field' => 'source', 'operator' => 'not_exists' )
        );

        $this->assertTrue( $exists->matches( array( 'source' => 'web' ) ) );
        $this->assertFalse( $exists->matches( array( 'source' => '' ) ) );
        $this->assertFalse( $exists->matches( array() ) );
        $this->assertTrue( $tags_exists->matches( array( 'tags' => array( 'vip' ) ) ) );
        $this->assertFalse( $tags_exists->matches( array( 'tags' => array() ) ) );
        $this->assertTrue( $missing->matches( array( 'live' ) ) );
    }

    public function test_boolean_comparison_is_strict(): void
    {
        $condition = SegmentCondition::fromArray(
            array( 'field' => 'consent_email', 'operator' => 'equals', 'value' => true )
        );

        $this->assertTrue( $condition->matches( array( 'consent_email' => true ) ) );
        $this->assertFalse( $condition->matches( array( 'consent_email' => false ) ) );
        $this->assertFalse( $condition->matches( array() ) );
    }

    public function test_in_matches_a_scalar_against_a_list(): void
    {
        $condition = SegmentCondition::fromArray(
            array( 'field' => 'lead_status', 'operator' => 'in', 'value' => array( 'new', 'working' ) )
        );

        $this->assertTrue( $condition->matches( array( 'lead_status' => 'working' ) ) );
        $this->assertFalse( $condition->matches( array( 'lead_status' => 'won' ) ) );
    }

    public function test_an_empty_all_rule_matches_everyone_but_an_empty_any_rule_matches_nobody(): void
    {
        $all = SegmentRule::fromArray( array( 'match' => 'all', 'groups' => array() ) );
        $any = SegmentRule::fromArray( array( 'match' => 'any', 'groups' => array() ) );

        $this->assertTrue( $all->matches( array() ) );
        $this->assertFalse( $any->matches( array() ) );
    }

    public function test_an_empty_any_group_matches_nobody(): void
    {
        $group = new SegmentGroup( SegmentGroup::MATCH_ANY, array() );

        $this->assertFalse( $group->matches( array( 'source' => 'web' ) ) );
    }

    public function test_to_array_round_trips(): void
    {
        $rule = SegmentRule::fromArray(
            array(
                'match'  => 'all',
                'groups' => array(
                    array(
                        'match'      => 'any',
                        'conditions' => array(
                            array( 'field' => 'lead_score', 'operator' => 'gte', 'value' => 50 ),
                            array( 'field' => 'tags', 'operator' => 'in', 'value' => array( 'vip' ) ),
                        ),
                    ),
                ),
            )
        );

        $again = SegmentRule::fromArray( $rule->toArray() );

        $this->assertSame( $rule->toArray(), $again->toArray() );
        $this->assertSame( 2, $again->conditionCount() );
    }

    public function test_a_segment_match_must_be_all_or_any(): void
    {
        $this->expectException( InvalidArgumentException::class );

        new SegmentRule( 'most', array() );
    }
}
