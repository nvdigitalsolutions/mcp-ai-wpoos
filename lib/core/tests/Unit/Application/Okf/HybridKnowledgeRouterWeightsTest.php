<?php

/**
 * Router weights and fusion — a plan that can explain itself.
 *
 * The old router answered one question: which store first? Weights add a second
 * answer, and this suite protects both. `classify()` must remain byte-identical
 * for the historical fixtures, because the tool that consumes it is a stable
 * contract. The weights must remain a pure function of the query features, so a
 * surprising share can be traced to an identifier or a question form instead of
 * being a number nobody can explain.
 *
 * The enforcement order is the part most likely to regress:
 *
 *  - Features add deltas to a fixed base.
 *  - An optional filter may replace the result.
 *  - Normalisation drops unknown sources, drops non-positive shares, and puts
 *    the rounding residual on the largest share so the total is 1.0.
 *
 * Weights never reorder the plan. They shape fusion only, which is why the
 * ordering test asserts against `classify()` rather than against the weights.
 *
 * @package Nvoos\Core\Tests
 * @since   3.7.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Okf;

use Nvoos\Core\Application\Okf\HybridKnowledgeRouter;
use Nvoos\Core\Application\Okf\RoutingPlan;
use PHPUnit\Framework\TestCase;

final class HybridKnowledgeRouterWeightsTest extends TestCase
{
    /** @var array<string,string> */
    private const REASONS = array(
        'okf'    => 'Curated, authoritative knowledge match (policies, procedures, definitions).',
        'paper'  => 'Structured records or event history match (incidents, logs, entries).',
        'vector' => 'Semantic similarity needed; ranked embedding search.',
    );

    public function testClassifyOutputIsUnchangedForTheHistoricalFixtures(): void
    {
        $router = new HybridKnowledgeRouter();

        $policy = $router->classify('what is the refund policy');

        $this->assertSame(
            array(
                'sources' => array(
                    array('source' => 'okf', 'reason' => self::REASONS['okf']),
                    array('source' => 'vector', 'reason' => self::REASONS['vector']),
                    array('source' => 'paper', 'reason' => self::REASONS['paper']),
                ),
                'primary' => 'okf',
                'signals' => array('okf'),
            ),
            $policy
        );

        $records = $router->classify('list all incidents in the log');

        $this->assertSame('paper', $records['primary']);
        $this->assertSame(array('paper'), $records['signals']);
        $this->assertSame(array('paper', 'okf', 'vector'), array_column($records['sources'], 'source'));

        $semantic = $router->classify('find documents similar to this one');

        $this->assertSame('vector', $semantic['primary']);
        $this->assertSame(array('vector'), $semantic['signals']);
        $this->assertSame(array('vector', 'okf', 'paper'), array_column($semantic['sources'], 'source'));

        $unmatched = $router->classify('banana');

        $this->assertSame('okf', $unmatched['primary']);
        $this->assertSame(array(), $unmatched['signals']);
        $this->assertSame(array('okf', 'vector', 'paper'), array_column($unmatched['sources'], 'source'));
    }

    public function testWeightsDoNotReorderThePlan(): void
    {
        $router = new HybridKnowledgeRouter();

        $queries = array(
            'what is the refund policy',
            'list all incidents in the log',
            'find documents similar to this one',
            'banana',
            'SKU-12 gpt4 camelCase',
            'how do I reset my password step by step for the admin console',
            'recommend documents related to onboarding',
            'what is GDPR',
            '12345',
            '退款政策',
        );

        foreach ($queries as $query) {
            $plan      = $router->plan($query);
            $classify  = $router->classify($query);
            $ordered   = array_column($classify['sources'], 'source');

            $this->assertSame($classify, $plan->toClassifyArray(), $query);
            $this->assertSame($ordered, $plan->orderedSources(), $query);
            $this->assertSame($plan->primary, $ordered[0], $query);
        }
    }

    public function testWeightsSumToOneAcrossQueryShapes(): void
    {
        $router = new HybridKnowledgeRouter();

        $queries = array(
            'banana',
            'what is the refund policy',
            'SKU-12 gpt4 camelCase',
            '12345',
            'recommend documents related to onboarding',
            'how do I reset my password step by step for the admin console',
            '退款政策',
        );

        foreach ($queries as $query) {
            $weights = $router->plan($query)->weights;

            $this->assertSame(HybridKnowledgeRouter::CANONICAL_SOURCES, array_keys($weights), $query);
            $this->assertEqualsWithDelta(1.0, array_sum($weights), 1e-9, $query);
            $this->assertSame(1.0, round(array_sum($weights), 12), $query);

            foreach ($weights as $source => $weight) {
                $this->assertGreaterThanOrEqual(0.0, $weight, $source . ' in ' . $query);
            }
        }
    }

    public function testFeatureDeltasAreAppliedBeforeNormalisation(): void
    {
        // Base weights are OKF 0.40, vector 0.35, Paper 0.25. Each case below
        // states the deltas its features must produce, exactly, before the
        // shares are normalised. The cases are a list rather than a map because
        // a numeric-string query such as "12345" would become an integer key.
        $cases = array(
            // "what is" → definition: OKF +0.15, vector −0.10.
            array('what is the refund policy', array(0.55, 0.25, 0.25)),
            // Definition plus an acronym exact term (OKF +0.10, Paper +0.15, vector −0.15).
            array('what is GDPR', array(0.65, 0.10, 0.40)),
            // Three identifiers: exact terms and identifier density both fire once.
            array('SKU-12 gpt4 camelCase', array(0.50, 0.15, 0.50)),
            // Digits only: Paper +0.10, vector −0.05.
            array('12345', array(0.40, 0.30, 0.35)),
            // Long procedural: OKF +0.10, then +0.10 more and vector −0.05.
            array('how do I reset my password step by step for the admin console', array(0.60, 0.30, 0.25)),
            // Semantic markers: vector +0.25, OKF −0.10.
            array('recommend documents related to onboarding', array(0.30, 0.60, 0.25)),
            // No feature fires.
            array('banana', array(0.40, 0.35, 0.25)),
        );

        foreach ($cases as $case) {
            $query   = $case[0];
            $expected = $case[1];
            $weights = $this->preNormalisedWeights($query);

            $this->assertEqualsWithDelta($expected[0], $weights['okf'], 1e-12, $query);
            $this->assertEqualsWithDelta($expected[1], $weights['vector'], 1e-12, $query);
            $this->assertEqualsWithDelta($expected[2], $weights['paper'], 1e-12, $query);
        }
    }

    public function testTheFilterReceivesTheComputedWeightsAndTheEvidence(): void
    {
        $captured = array();
        $router   = new HybridKnowledgeRouter(
            static function (array $computed, array $context) use (&$captured): array {
                $captured = array('weights' => $computed, 'context' => $context);

                return $computed;
            }
        );

        $router->plan('what is the refund policy');

        $this->assertArrayHasKey('weights', $captured, 'The filter was not called.');

        $this->assertEqualsWithDelta(0.55, $captured['weights']['okf'], 1e-12);
        $this->assertEqualsWithDelta(0.25, $captured['weights']['vector'], 1e-12);
        $this->assertEqualsWithDelta(0.25, $captured['weights']['paper'], 1e-12);

        $this->assertSame('definition', $captured['context']['features']['question_form']);
        $this->assertSame(array('okf'), $captured['context']['signals']);
        $this->assertSame(array('okf', 'vector', 'paper'), $captured['context']['sources']);
    }

    public function testTheFilterCanReplaceTheWeightsAndUnknownSourcesAreDropped(): void
    {
        $router = new HybridKnowledgeRouter(
            static fn (array $computed, array $context): array => array('okf' => 1.0, 'bogus' => 4.0)
        );

        $plan = $router->plan('banana');

        $this->assertSame(array('okf'), array_keys($plan->weights));
        $this->assertSame(1.0, $plan->weight('okf'));
        $this->assertSame(0.0, $plan->weight('bogus'));
    }

    public function testAFilterThatZeroesEverySourceFallsBackToTheBaseWeights(): void
    {
        $router = new HybridKnowledgeRouter(
            static fn (array $computed, array $context): array => array('okf' => 0.0, 'vector' => 0.0, 'paper' => 0.0)
        );

        $this->assertSame(HybridKnowledgeRouter::BASE_WEIGHTS, $router->plan('banana')->weights);
    }

    public function testThePlanCarriesItsEvidence(): void
    {
        $plan = (new HybridKnowledgeRouter())->plan('what is the refund policy');

        $this->assertInstanceOf(RoutingPlan::class, $plan);

        $array = $plan->toArray();

        $this->assertSame(array('weights', 'features', 'signals', 'primary', 'sources'), array_keys($array));
        $this->assertSame(
            array(
                'length',
                'token_count',
                'identifier_ratio',
                'digit_ratio',
                'question_form',
                'language',
                'has_exact_terms',
                'semantic_markers',
            ),
            array_keys($array['features'])
        );
        $this->assertSame('okf', $array['primary']);
        $this->assertSame(array('okf'), $array['signals']);
        $this->assertSame('definition', $array['features']['question_form']);
        $this->assertSame(array('okf', 'vector', 'paper'), $plan->orderedSources());
        $this->assertSame(0.0, $plan->weight('not-a-source'));
    }

    public function testFuseNormalisesWithinASourceAndBreaksTiesByCanonicalOrder(): void
    {
        $router = new HybridKnowledgeRouter();

        $ranked = array(
            'okf'    => array(
                array('id' => 'a', 'score' => 0.8),
                array('id' => 'b', 'score' => 0.2),
            ),
            'vector' => array(
                array('id' => 'c', 'score' => 100.0),
            ),
        );

        $weights = array('okf' => 0.5, 'vector' => 0.5);
        $out     = $router->fuse($ranked, $weights);

        $this->assertSame(array('a', 'c', 'b'), array_column($out, 'id'));
        $this->assertEqualsWithDelta(0.5, $out[0]['fused_score'], 1e-12);
        $this->assertEqualsWithDelta(
            0.5,
            $out[1]['fused_score'],
            1e-12,
            'A single-item source normalises to 1.0; a raw score of 100 must not outrank.'
        );
        $this->assertEqualsWithDelta(0.0, $out[2]['fused_score'], 1e-12);

        $this->assertSame($out, $router->fuse($ranked, $weights), 'Fusion is deterministic.');
    }

    public function testFuseMergesDuplicatesAndKeepsProvenance(): void
    {
        $router = new HybridKnowledgeRouter();

        $ranked = array(
            'okf'   => array(array('id' => 'doc-1', 'score' => 0.9)),
            'paper' => array(array('id' => 'doc-1', 'score' => 0.4)),
        );

        $out = $router->fuse($ranked, array('okf' => 0.5, 'paper' => 0.5));

        $this->assertCount(1, $out);
        $this->assertSame('doc-1', $out[0]['id']);
        $this->assertSame(array('okf', 'paper'), $out[0]['sources']);
        $this->assertEqualsWithDelta(1.0, $out[0]['fused_score'], 1e-12);
        $this->assertEqualsWithDelta(1.0, $out[0]['source_scores']['okf'], 1e-12);
        $this->assertEqualsWithDelta(1.0, $out[0]['source_scores']['paper'], 1e-12);
    }

    public function testFuseTreatsConceptIdAsIdentityWhenIdIsAbsent(): void
    {
        $router = new HybridKnowledgeRouter();

        $ranked = array(
            'okf'    => array(array('concept_id' => 'policy/refunds', 'score' => 1.0)),
            'vector' => array(array('concept_id' => 'policy/refunds', 'score' => 5.0)),
        );

        $out = $router->fuse($ranked, array('okf' => 0.5, 'vector' => 0.5));

        $this->assertCount(1, $out);
        $this->assertSame('policy/refunds', $out[0]['concept_id']);
        $this->assertSame(array('okf', 'vector'), $out[0]['sources']);
    }

    public function testFuseDoesNotCollapseAnonymousItems(): void
    {
        $router = new HybridKnowledgeRouter();

        $ranked = array(
            'okf' => array(
                array('title' => 'one', 'score' => 1.0),
                array('title' => 'two', 'score' => 0.5),
            ),
        );

        $out = $router->fuse($ranked, array('okf' => 1.0));

        $this->assertCount(2, $out);
        $this->assertSame(array('one', 'two'), array_column($out, 'title'));
    }

    public function testFuseHonoursTheTopLimitAndIgnoresUnscoredItems(): void
    {
        $router = new HybridKnowledgeRouter();

        $ranked = array(
            'okf' => array(
                array('id' => 'first', 'score' => 9),
                'not an item',
                array('id' => 'second', 'score' => 5),
                array('id' => 'unscored'),
                array('id' => 'third', 'score' => 1),
            ),
        );

        $out = $router->fuse($ranked, array('okf' => 1.0), 2);

        $this->assertSame(array('first', 'second'), array_column($out, 'id'));

        $this->assertSame(
            array(),
            $router->fuse(array('okf' => array(array('id' => 'a'))), array('okf' => 1.0)),
            'An item without a numeric score contributes nothing and is not invented.'
        );
    }

    public function testFuseReturnsNothingForEmptyOrUnusableInput(): void
    {
        $router = new HybridKnowledgeRouter();
        $ranked = array('okf' => array(array('id' => 'a', 'score' => 1.0)));

        $this->assertSame(array(), $router->fuse(array(), array()), 'No weights, no result.');
        $this->assertSame(array(), $router->fuse(array(), HybridKnowledgeRouter::BASE_WEIGHTS), 'No items, no result.');
        $this->assertSame(
            array(),
            $router->fuse($ranked, array('bogus' => 1.0)),
            'A weights map with no canonical source normalises to nothing.'
        );
        $this->assertSame(array(), $router->fuse($ranked, HybridKnowledgeRouter::BASE_WEIGHTS, 0), 'A zero limit returns nothing.');
    }

    /**
     * The weights the router computes before normalisation, captured by a
     * filter that otherwise passes them through.
     *
     * @return array<string,float>
     */
    private function preNormalisedWeights(string $query): array
    {
        $captured = array();
        $router   = new HybridKnowledgeRouter(
            static function (array $computed, array $context) use (&$captured): array {
                $captured = $computed;

                return $computed;
            }
        );

        $router->plan($query);

        return $captured;
    }
}
