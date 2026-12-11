<?php

/**
 * Routing regret — is the router's first choice the right one?
 *
 * A router earns its keep only if it can be measured. This evaluator takes
 * annotated cases (`query`, `best_source`) and reports how far the router's
 * chosen source sits from the best one in its own order. Regret is a rank
 * distance, not a score distance: a router that puts the right store second is
 * one step worse than one that puts it first, whatever the retrieval scores
 * would have been.
 *
 * ## What this does not measure
 *
 * `relevant_ids` is carried through to `per_query` for a later id-level
 * evaluator, but it does not affect the source-level regret. Measuring whether
 * the right *document* surfaced needs the retrieval results, which this class
 * deliberately does not run. Reporting a number that pretends otherwise would
 * be the kind of metric that looks precise and means nothing.
 *
 * ## No cases is not regret zero
 *
 * With no usable cases, `mean_regret` and `oracle_share` are `null`. A zero
 * would read as a perfect router on an empty set.
 *
 * @package Nvoos\Core
 * @since   3.7.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Okf;

final class RoutingRegret
{
    private readonly HybridKnowledgeRouter $router;

    public function __construct(?HybridKnowledgeRouter $router = null)
    {
        $this->router = $router ?? new HybridKnowledgeRouter();
    }

    /**
     * Evaluate annotated cases.
     *
     * @param list<array{query?: string, best_source?: string, relevant_ids?: list<string>}> $cases Cases.
     *
     * @return array{
     *     cases: int,
     *     skipped: int,
     *     mean_regret: float|null,
     *     oracle_share: float|null,
     *     per_source_best: array<string,int>,
     *     per_query: list<array<string,mixed>>
     * }
     */
    public function evaluate(array $cases): array
    {
        $per_query       = array();
        $regrets         = array();
        $per_source_best = array();
        $oracle          = 0;
        $skipped         = 0;

        foreach ($cases as $case) {
            if (! is_array($case)) {
                ++$skipped;
                continue;
            }

            $query = isset($case['query']) && is_string($case['query']) ? trim($case['query']) : '';
            $best  = isset($case['best_source']) && is_string($case['best_source']) ? $case['best_source'] : '';

            if ('' === $query || ! in_array($best, HybridKnowledgeRouter::CANONICAL_SOURCES, true)) {
                ++$skipped;
                continue;
            }

            $plan        = $this->router->classify($query);
            $ordered     = array();

            foreach ($plan['sources'] as $row) {
                $ordered[] = $row['source'];
            }

            $chosen_rank = array_search($plan['primary'], $ordered, true);
            $best_rank   = array_search($best, $ordered, true);

            if (false === $chosen_rank || false === $best_rank) {
                ++$skipped;
                continue;
            }

            // Regret is the distance from the chosen source forward to the
            // best one. Chosen minus best would be negative — the primary is
            // always rank 0 — and the clamp would turn every miss into zero.
            $regret    = max(0, (int) $best_rank - (int) $chosen_rank);
            $regrets[] = $regret;

            if (0 === $regret) {
                ++$oracle;
            }

            $per_source_best[ $best ] = ( $per_source_best[ $best ] ?? 0 ) + 1;

            $relevant_ids = array();

            if (isset($case['relevant_ids']) && is_array($case['relevant_ids'])) {
                foreach ($case['relevant_ids'] as $id) {
                    if (is_scalar($id)) {
                        $relevant_ids[] = (string) $id;
                    }
                }
            }

            $per_query[] = array(
                'query'        => $query,
                'best_source'  => $best,
                'chosen'       => $plan['primary'],
                'regret'       => $regret,
                'ranked'       => $ordered,
                'relevant_ids' => $relevant_ids,
            );
        }

        $count = count($regrets);

        return array(
            'cases'           => $count,
            'skipped'         => $skipped,
            'mean_regret'     => $count > 0 ? (float) ( array_sum($regrets) / $count ) : null,
            'oracle_share'    => $count > 0 ? (float) ( $oracle / $count ) : null,
            'per_source_best' => $per_source_best,
            'per_query'       => $per_query,
        );
    }
}
