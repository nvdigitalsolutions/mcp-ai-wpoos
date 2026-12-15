<?php

/**
 * Concept scoring — calibration, bounds, and refusals.
 *
 * The ruler here is built by the real builder from one synthetic block, so the
 * expected numbers are the geometry: a query on the positive axis scores 1, its
 * opposite scores 0, and an orthogonal query scores 0.5 because the bounds are
 * symmetric.
 *
 * The refusals are the safety half of the suite. A different model, a different
 * version, a different dimension, or an embedding with a non-finite value must
 * fail rather than produce a plausible-looking number. The out-of-bounds case
 * is pinned separately: the value is clipped, but `in_bounds` is false, and that
 * flag is what a re-ranker acts on.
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
use Nvoos\Core\Domain\Ml\Exception\RulerMismatchException;
use Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler;
use Nvoos\Core\Domain\Ml\ValueObject\ConceptScore;
use PHPUnit\Framework\TestCase;

final class ConceptRulerScorerTest extends TestCase
{
    public function testTheValueIsTheCalibratedDotProduct(): void
    {
        $ruler  = $this->symmetricRuler();
        $scorer = new ConceptRulerScorer();

        $positive = $scorer->score($ruler, array(1.0, 0.0), 'm', 'v1');
        $orthogonal = $scorer->score($ruler, array(0.0, 1.0), 'm', 'v1');
        $negative = $scorer->score($ruler, array(-1.0, 0.0), 'm', 'v1');

        $this->assertEqualsWithDelta(1.0, $positive->raw(), 1e-12);
        $this->assertEqualsWithDelta(1.0, $positive->value(), 1e-12);
        $this->assertTrue($positive->inBounds());

        $this->assertEqualsWithDelta(0.0, $orthogonal->raw(), 1e-12);
        $this->assertEqualsWithDelta(0.5, $orthogonal->value(), 1e-12);
        $this->assertTrue($orthogonal->inBounds());

        $this->assertEqualsWithDelta(-1.0, $negative->raw(), 1e-12);
        $this->assertEqualsWithDelta(0.0, $negative->value(), 1e-12);
        $this->assertTrue($negative->inBounds());
    }

    public function testOutOfBoundsScoresAreFlaggedAndClipped(): void
    {
        $ruler = (new ConceptRulerBuilder())->build(
            'urgency',
            $this->halfAxisBlocks(3),
            'm',
            'v1'
        );

        $scorer = new ConceptRulerScorer();

        $high = $scorer->score($ruler, array(1.0, 0.0), 'm', 'v1');
        $low  = $scorer->score($ruler, array(-1.0, 0.0), 'm', 'v1');

        $this->assertEqualsWithDelta(1.0, $high->raw(), 1e-12);
        $this->assertEqualsWithDelta(1.0, $high->value(), 1e-12);
        $this->assertFalse($high->inBounds(), 'Above q95 is outside the measured anchor range.');

        $this->assertEqualsWithDelta(-1.0, $low->raw(), 1e-12);
        $this->assertEqualsWithDelta(0.0, $low->value(), 1e-12);
        $this->assertFalse($low->inBounds(), 'Below q05 is outside the measured anchor range.');
    }

    public function testTheBoundaryValuesAreInBounds(): void
    {
        $ruler = (new ConceptRulerBuilder())->build(
            'urgency',
            $this->halfAxisBlocks(3),
            'm',
            'v1'
        );

        $scorer = new ConceptRulerScorer();
        $on_q05 = $scorer->score($ruler, array(-0.5, 0.0), 'm', 'v1');
        $on_q95 = $scorer->score($ruler, array(0.5, 0.0), 'm', 'v1');

        $this->assertTrue($on_q05->inBounds());
        $this->assertTrue($on_q95->inBounds());
    }

    public function testADifferentEmbeddingVersionIsRefused(): void
    {
        $ruler = $this->symmetricRuler();

        try {
            (new ConceptRulerScorer())->score($ruler, array(1.0, 0.0), 'm', 'v2');
            $this->fail('A version mismatch must be refused.');
        } catch (RulerMismatchException $exception) {
            $this->assertSame('m', $exception->expectedModel());
            $this->assertSame('v1', $exception->expectedVersion());
            $this->assertSame('m', $exception->actualModel());
            $this->assertSame('v2', $exception->actualVersion());
        }
    }

    public function testADifferentEmbeddingModelIsRefused(): void
    {
        $this->expectException(RulerMismatchException::class);

        (new ConceptRulerScorer())->score($this->symmetricRuler(), array(1.0, 0.0), 'other-model', 'v1');
    }

    public function testADifferentDimensionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('dimension');

        (new ConceptRulerScorer())->score($this->symmetricRuler(), array(1.0, 0.0, 0.0), 'm', 'v1');
    }

    public function testNonFiniteEmbeddingValuesAreRefused(): void
    {
        $scorer = new ConceptRulerScorer();

        foreach (array(array(NAN, 0.0), array(INF, 0.0), array(-INF, 0.0)) as $vector) {
            try {
                $scorer->score($this->symmetricRuler(), $vector, 'm', 'v1');
                $this->fail('A non-finite embedding must be refused.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('not finite', $exception->getMessage());
            }
        }
    }

    public function testAHandMadeRulerWithNoSpanIsRefused(): void
    {
        $ruler = new ConceptRuler(
            'r',
            'urgency',
            array(1.0, 0.0),
            'm',
            'v1',
            0.0,
            0.0,
            str_repeat('a', 64),
            '2026-12-11T00:00:00+00:00'
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no calibration span');

        (new ConceptRulerScorer())->score($ruler, array(1.0, 0.0), 'm', 'v1');
    }

    public function testTheScoreCarriesItsProvenance(): void
    {
        $ruler = $this->symmetricRuler();
        $score = (new ConceptRulerScorer())->score($ruler, array(1.0, 0.0), 'm', 'v1');

        $this->assertSame('urgency', $score->concept());
        $this->assertSame($ruler->id(), $score->rulerId());
        $this->assertSame($ruler->version(), $score->rulerVersion());
        $this->assertSame('m', $score->model());
        $this->assertSame('v1', $score->modelVersion());
        $this->assertTrue($score->calibrated());
    }

    public function testTheScoreArrayExposesTheClosedShape(): void
    {
        $score = (new ConceptRulerScorer())->score($this->symmetricRuler(), array(1.0, 0.0), 'm', 'v1');
        $array = $score->toArray();

        $this->assertSame(
            array(
                'concept',
                'value',
                'raw',
                'calibrated',
                'in_bounds',
                'ruler_id',
                'ruler_version',
                'model',
                'model_version',
            ),
            array_keys($array)
        );
        $this->assertInstanceOf(ConceptScore::class, $score);
        $this->assertTrue($array['in_bounds']);
        $this->assertSame(1.0, $array['value']);
    }

    private function symmetricRuler(): ConceptRuler
    {
        $blocks = array();

        for ($i = 0; $i < 3; ++$i) {
            $blocks[] = array(
                'positive' => array(array(1.0, 0.0)),
                'negative' => array(array(-1.0, 0.0)),
            );
        }

        return (new ConceptRulerBuilder())->build('urgency', $blocks, 'm', 'v1');
    }

    /**
     * Three identical half-axis blocks, so the 5th/95th percentiles reach the
     * anchors' own ±0.5 extremes rather than an interpolated value between two.
     *
     * @return list<array{positive: list<list<float>>, negative: list<list<float>>}>
     */
    private function halfAxisBlocks(int $count): array
    {
        $blocks = array();

        for ($i = 0; $i < $count; ++$i) {
            $blocks[] = array(
                'positive' => array(array(0.5, 0.0)),
                'negative' => array(array(-0.5, 0.0)),
            );
        }

        return $blocks;
    }
}
