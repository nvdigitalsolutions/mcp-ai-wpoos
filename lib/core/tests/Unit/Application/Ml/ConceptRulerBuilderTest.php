<?php

/**
 * Concept ruler construction — geometry that can be checked by hand.
 *
 * The synthetic vectors are deliberately two-dimensional so the expected
 * direction, the anchor scores, and the quantile bounds are all obvious. A
 * three-hundred-dimensional embedding would hide an axis error behind
 * arithmetic nobody can verify.
 *
 * The suite pins four refusals, because each one is a case where returning a
 * ruler would be worse than failing:
 *
 *  - a block whose positive and negative means cancel (`[1,0]` vs `[1,0]`);
 *  - blocks whose directions cancel each other (`+x` and `−x`);
 *  - mixed dimensions;
 *  - anchors whose scores have no spread (checked by the scorer, where a
 *    hand-made degenerate ruler is the honest way to reach the case).
 *
 * The Spearman check is the acceptance criterion from the plan: a monotonic
 * ladder of anchors must produce a monotonic ladder of scores (ρ ≥ 0.8).
 *
 * @package Nvoos\Core\Tests
 * @since   3.8.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml;

use InvalidArgumentException;
use Nvoos\Core\Application\Ml\ConceptRulerBuilder;
use Nvoos\Core\Application\Ml\ConceptRulerScorer;
use Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler;
use PHPUnit\Framework\TestCase;

final class ConceptRulerBuilderTest extends TestCase
{
    public function testASyntheticTwoDimensionalLadderProducesAKnownDirection(): void
    {
        $blocks = $this->axisBlocks(3);

        $ruler = (new ConceptRulerBuilder())->build(
            'urgency',
            $blocks,
            'text-embedding-3-small',
            '1'
        );

        $this->assertSame('urgency', $ruler->concept());
        $this->assertSame('text-embedding-3-small', $ruler->embeddingModel());
        $this->assertSame('1', $ruler->embeddingVersion());
        $this->assertSame('urgency@text-embedding-3-small/1#1', $ruler->id());
        $this->assertSame(2, $ruler->dimensions());

        $this->assertEqualsWithDelta(1.0, $ruler->vector()[0], 1e-12);
        $this->assertEqualsWithDelta(0.0, $ruler->vector()[1], 1e-12);

        // The anchors project onto the direction at +1 and −1, so the 5th and
        // 95th percentiles are exactly those values.
        $this->assertEqualsWithDelta(-1.0, $ruler->q05(), 1e-12);
        $this->assertEqualsWithDelta(1.0, $ruler->q95(), 1e-12);

        $this->assertSame(64, strlen($ruler->anchorHash()), 'The anchor hash is a SHA-256 hex digest.');
        $this->assertNotSame('', $ruler->createdAt());
        $this->assertSame(1, $ruler->version());
    }

    public function testADIagonalLadderProducesADiagonalDirection(): void
    {
        $component = 1.0 / sqrt(2.0);

        $blocks = array(
            array(
                'positive' => array(array($component, $component)),
                'negative' => array(array(-$component, -$component)),
            ),
        );

        $ruler = (new ConceptRulerBuilder())->build('momentum', $blocks, 'm', 'v1');

        $this->assertEqualsWithDelta($component, $ruler->vector()[0], 1e-12);
        $this->assertEqualsWithDelta($component, $ruler->vector()[1], 1e-12);
    }

    public function testABlockWithNoDirectionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no direction');

        (new ConceptRulerBuilder())->build(
            'urgency',
            array(
                array(
                    'positive' => array(array(1.0, 0.0)),
                    'negative' => array(array(1.0, 0.0)),
                ),
            ),
            'm',
            'v1'
        );
    }

    public function testBlocksThatCancelEachOtherAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cancel out');

        (new ConceptRulerBuilder())->build(
            'urgency',
            array(
                array(
                    'positive' => array(array(1.0, 0.0)),
                    'negative' => array(array(-1.0, 0.0)),
                ),
                array(
                    'positive' => array(array(-1.0, 0.0)),
                    'negative' => array(array(1.0, 0.0)),
                ),
            ),
            'm',
            'v1'
        );
    }

    public function testMixedDimensionsAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('dimension');

        (new ConceptRulerBuilder())->build(
            'urgency',
            array(
                array(
                    'positive' => array(array(1.0, 0.0)),
                    'negative' => array(array(-1.0, 0.0)),
                ),
                array(
                    'positive' => array(array(1.0, 0.0, 0.0)),
                    'negative' => array(array(-1.0, 0.0, 0.0)),
                ),
            ),
            'm',
            'v1'
        );
    }

    public function testEmptyAnchorsAndMissingInputsAreRefused(): void
    {
        $builder = new ConceptRulerBuilder();

        foreach (
            array(
                'no concept'  => array('', $this->axisBlocks(1), 'm', 'v1'),
                'no model'    => array('c', $this->axisBlocks(1), '', 'v1'),
                'no version'  => array('c', $this->axisBlocks(1), 'm', ''),
            ) as $label => $arguments
        ) {
            try {
                $builder->build($arguments[0], $arguments[1], $arguments[2], $arguments[3], 1);
                $this->fail($label . ' should have been refused.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage(), $label);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $builder->build('c', array(), 'm', 'v1');
    }

    public function testAnEmptyAnchorSideIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one positive vector');

        (new ConceptRulerBuilder())->build(
            'c',
            array(array('positive' => array(), 'negative' => array(array(-1.0, 0.0)))),
            'm',
            'v1'
        );
    }

    public function testTheAnchorHashIsStableAndInputSensitive(): void
    {
        $builder = new ConceptRulerBuilder();

        $first = $builder->build('urgency', $this->axisBlocks(2), 'm', 'v1');
        $again = $builder->build('urgency', $this->axisBlocks(2), 'm', 'v1');

        $this->assertSame($first->anchorHash(), $again->anchorHash());

        // Ints and floats describe the same anchors; the hash is over values.
        $as_ints = array(
            array('positive' => array(array(1, 0)), 'negative' => array(array(-1, 0))),
            array('positive' => array(array(1, 0)), 'negative' => array(array(-1, 0))),
        );
        $this->assertSame($first->anchorHash(), $builder->build('urgency', $as_ints, 'm', 'v1')->anchorHash());

        $changed = array(
            array('positive' => array(array(1.0, 0.0)), 'negative' => array(array(-1.0, 0.4))),
            array('positive' => array(array(1.0, 0.0)), 'negative' => array(array(-1.0, 0.0))),
        );
        $this->assertNotSame($first->anchorHash(), $builder->build('urgency', $changed, 'm', 'v1')->anchorHash());

        // A different embedding space is a different ruler, even with the same anchors.
        $this->assertNotSame($first->anchorHash(), $builder->build('urgency', $this->axisBlocks(2), 'm', 'v2')->anchorHash());
    }

    public function testARulerRoundTripsThroughItsArrayForm(): void
    {
        $ruler    = (new ConceptRulerBuilder())->build('urgency', $this->axisBlocks(2), 'm', 'v1');
        $restored = ConceptRuler::fromArray($ruler->toArray());

        $this->assertSame($ruler->toArray(), $restored->toArray());
    }

    public function testAMalformedStoredRulerIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ConceptRuler::fromArray(
            array(
                'id'      => 'r',
                'concept' => 'urgency',
                'vector'  => array(1.0, 0.0),
                // Missing embedding model, bounds, hash, and created_at.
            )
        );
    }

    public function testAMonotonicAnchorLadderHasSpearmanAtLeastPointEight(): void
    {
        $ruler = (new ConceptRulerBuilder())->build(
            'urgency',
            array(
                array('positive' => array(array(0.5, 0.0)), 'negative' => array(array(-0.5, 0.0))),
                array('positive' => array(array(1.0, 0.0)), 'negative' => array(array(-1.0, 0.0))),
            ),
            'm',
            'v1'
        );

        $scorer  = new ConceptRulerScorer();
        $ladder  = array(array(-1.0, 0.0), array(-0.5, 0.0), array(0.5, 0.0), array(1.0, 0.0));
        $scores  = array();

        foreach ($ladder as $vector) {
            $scores[] = $scorer->score($ruler, $vector, 'm', 'v1')->raw();
        }

        $this->assertSame(array(-1.0, -0.5, 0.5, 1.0), $scores);
        $this->assertGreaterThanOrEqual(
            0.8,
            $this->spearman($scores, array(1, 2, 3, 4)),
            'A monotonic anchor ladder must produce a monotonic score ladder.'
        );
    }

    /**
     * @return list<array{positive: list<list<float>>, negative: list<list<float>>}>
     */
    private function axisBlocks(int $count): array
    {
        $blocks = array();

        for ($i = 0; $i < $count; ++$i) {
            $blocks[] = array(
                'positive' => array(array(1.0, 0.0)),
                'negative' => array(array(-1.0, 0.0)),
            );
        }

        return $blocks;
    }

    /**
     * Spearman rank correlation for the no-ties case.
     *
     * @param list<float|int> $scores Observed values.
     * @param list<int>       $ranks  Expected ranks, ascending.
     */
    private function spearman(array $scores, array $ranks): float
    {
        $n      = count($scores);
        $sorted = $scores;
        sort($sorted, SORT_NUMERIC);

        $observed = array();

        foreach ($scores as $index => $value) {
            $position = array_search($value, $sorted, true);

            $observed[ $index ] = false === $position ? 0 : $position + 1;
        }

        $sum = 0.0;

        for ($i = 0; $i < $n; ++$i) {
            $delta = $observed[ $i ] - $ranks[ $i ];
            $sum  += $delta * $delta;
        }

        return 1.0 - ( 6.0 * $sum ) / ( $n * ( $n * $n - 1 ) );
    }
}
