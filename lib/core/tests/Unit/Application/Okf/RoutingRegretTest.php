<?php

/**
 * Routing regret — is the first choice the right one?
 *
 * Regret is a rank distance: how many positions separate the router's chosen
 * source from the annotated best source in the router's own order. The
 * hand-computed cases below are the specification. They deliberately use three
 * different queries so the test cannot pass by applying one router order to
 * every row.
 *
 * Two honesty rules are pinned here:
 *
 *  - A malformed case is counted in `skipped`, not silently treated as regret
 *    zero. An evaluator that rewards unusable data is worse than no evaluator.
 *  - An empty set reports `null` for `mean_regret` and `oracle_share`. Zero
 *    would read as a perfect router.
 *
 * `relevant_ids` is carried into `per_query` for a future id-level evaluator,
 * but it must not influence the source-level regret: this class does not run
 * retrieval, so it cannot know whether the right document surfaced.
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
use Nvoos\Core\Application\Okf\RoutingRegret;
use PHPUnit\Framework\TestCase;

final class RoutingRegretTest extends TestCase
{
    public function testRegretIsTheRankDistanceToTheBestSource(): void
    {
        // All three cases share one query. Its order is OKF, vector, Paper.
        $query = 'what is the refund policy';

        $result = (new RoutingRegret())->evaluate(
            array(
                array('query' => $query, 'best_source' => 'okf'),
                array('query' => $query, 'best_source' => 'vector'),
                array('query' => $query, 'best_source' => 'paper'),
            )
        );

        $this->assertSame(3, $result['cases']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(array(0, 1, 2), array_column($result['per_query'], 'regret'));
        $this->assertSame(1.0, $result['mean_regret']);
        $this->assertSame(1 / 3, $result['oracle_share']);
        $this->assertSame(array('okf' => 1, 'vector' => 1, 'paper' => 1), $result['per_source_best']);
    }

    public function testRegretUsesEachQuerysOwnOrder(): void
    {
        $result = (new RoutingRegret())->evaluate(
            array(
                // Ordered OKF, vector, Paper; the best source is first.
                array('query' => 'what is the refund policy', 'best_source' => 'okf'),
                // Ordered Paper, OKF, vector; the best source is first.
                array('query' => 'list all incidents in the log', 'best_source' => 'paper'),
                // Ordered vector, OKF, Paper; the best source is second.
                array('query' => 'find documents similar to this one', 'best_source' => 'okf'),
            )
        );

        $this->assertSame(array(0, 0, 1), array_column($result['per_query'], 'regret'));
        $this->assertEqualsWithDelta(1 / 3, $result['mean_regret'], 1e-12);
        $this->assertEqualsWithDelta(2 / 3, $result['oracle_share'], 1e-12);
        $this->assertSame(array('okf' => 2, 'paper' => 1), $result['per_source_best']);

        $this->assertSame('vector', $result['per_query'][2]['chosen']);
        $this->assertSame(array('vector', 'okf', 'paper'), $result['per_query'][2]['ranked']);
    }

    public function testMalformedCasesAreCountedRatherThanRewarded(): void
    {
        $result = (new RoutingRegret())->evaluate(
            array(
                'not an array',
                array('best_source' => 'okf'),
                array('query' => 'banana'),
                array('query' => 'banana', 'best_source' => 'bogus'),
                array('query' => '   ', 'best_source' => 'okf'),
                array('query' => 'banana', 'best_source' => 'okf'),
            )
        );

        $this->assertSame(1, $result['cases']);
        $this->assertSame(5, $result['skipped']);
        $this->assertSame(0.0, $result['mean_regret']);
        $this->assertSame(1.0, $result['oracle_share']);
        $this->assertSame(array('okf' => 1), $result['per_source_best']);
    }

    public function testAnEmptySetReportsNoMeasurementRatherThanZero(): void
    {
        $result = (new RoutingRegret())->evaluate(array());

        $this->assertSame(0, $result['cases']);
        $this->assertSame(0, $result['skipped']);
        $this->assertNull($result['mean_regret']);
        $this->assertNull($result['oracle_share']);
        $this->assertSame(array(), $result['per_source_best']);
        $this->assertSame(array(), $result['per_query']);
    }

    public function testRelevantIdsAreCarriedThroughAsStrings(): void
    {
        $result = (new RoutingRegret())->evaluate(
            array(
                array(
                    'query'        => 'banana',
                    'best_source'  => 'okf',
                    'relevant_ids' => array('a', 5, null, array('nested')),
                ),
            )
        );

        $this->assertSame(array('a', '5'), $result['per_query'][0]['relevant_ids']);
        $this->assertSame('banana', $result['per_query'][0]['query']);
        $this->assertSame('okf', $result['per_query'][0]['best_source']);
    }

    public function testACustomRouterCanBeEvaluated(): void
    {
        $router = new HybridKnowledgeRouter(
            static fn (array $computed, array $context): array => $computed
        );

        $result = (new RoutingRegret($router))->evaluate(
            array(array('query' => 'what is the refund policy', 'best_source' => 'vector'))
        );

        $this->assertSame(1, $result['cases']);
        $this->assertSame(1, $result['per_query'][0]['regret']);
    }

    public function testTheAnnotatedCorpusInTheFixtureEvaluates(): void
    {
        $path = __DIR__ . '/../../../fixtures/okf-routing-cases.json';

        $this->assertFileExists($path);

        $cases = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($cases);
        $this->assertCount(12, $cases);

        $result = (new RoutingRegret())->evaluate($cases);

        $this->assertSame(12, $result['cases']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(0.25, $result['mean_regret']);
        $this->assertEqualsWithDelta(10 / 12, $result['oracle_share'], 1e-12);
        $this->assertSame(array('okf' => 3, 'paper' => 4, 'vector' => 5), $result['per_source_best']);

        // The two known misses are recorded, not rounded away: a structured
        // record asked for by code is routed to the fallback first, and a
        // policy-plus-semantic query is routed to curated knowledge first.
        $this->assertSame(2, $result['per_query'][10]['regret']);
        $this->assertSame(1, $result['per_query'][11]['regret']);

        $this->assertSame(array('policies/refunds'), $result['per_query'][0]['relevant_ids']);
    }
}
