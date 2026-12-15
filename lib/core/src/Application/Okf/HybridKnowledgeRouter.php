<?php

/**
 * Hybrid knowledge router — which store should answer this question first?
 *
 * The runtime keeps curated knowledge in three places that answer different kinds
 * of question: OKF bundles hold authored, citable concepts; Paper Store holds
 * structured records; the vector store answers "what is like this". An agent with
 * all three available has no way to choose, so it usually picks the one it used
 * last — which is why this router exists.
 *
 * ## Deterministic on purpose
 *
 * The classifier is a keyword table, not a model call. Routing is cheap and
 * happens on every knowledge turn, so spending a completion to decide where to
 * spend a completion is the wrong trade. A caller that wants a smarter decision
 * can implement its own router; this one is the floor, and it says what it
 * matched so the decision is auditable.
 *
 * ## The fallback order is not arbitrary
 *
 * When nothing matches, the order is OKF, then vector, then Paper. Curated
 * knowledge answers most questions correctly and cheaply; semantic search answers
 * the rest of the prose questions; structured records answer the specific ones.
 * That is the order that spends the least before it finds an answer.
 *
 * ## Weights are a plan, not a second classifier
 *
 * `plan()` keeps the keyword order — `classify()` still returns exactly what it
 * always did — and adds per-query weights for fusing ranked lists
 * (`fuse()`). The weights are hand-set deltas over a base, normalised to 1.0.
 * They never reorder the plan: a query that matches the Paper patterns stays
 * Paper-first even if a semantic marker pushed the vector weight higher. Mixing
 * "which source first" with "how much each contributes" into one ordering is
 * how a router becomes unexplainable.
 *
 * ## The weight filter
 *
 * A host can adjust the weights through the constructor callable. A WordPress
 * host can pass a closure that calls `apply_filters(
 * 'wp_mcp_ai_okf_router_weights', $weights, $context )`; Laravel reads
 * `oos.okf.router_weights`. No WordPress binding ships in this repository. The
 * filter can only reshape known sources; unknown keys and non-positive values
 * are dropped, because a weight is a share of a whole.
 *
 * @package Nvoos\Core
 * @since   2.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Okf;

use Closure;
use Nvoos\Core\Domain\Okf\OkfReaderInterface;

final class HybridKnowledgeRouter
{
    public const SOURCE_OKF = 'okf';

    public const SOURCE_VECTOR = 'vector';

    public const SOURCE_PAPER = 'paper';

    /**
     * Canonical order for weights and fused output.
     *
     * @var list<string>
     */
    public const CANONICAL_SOURCES = array(
        self::SOURCE_OKF,
        self::SOURCE_VECTOR,
        self::SOURCE_PAPER,
    );

    /**
     * Order in which matched sources are listed: the historical `classify()` order.
     *
     * @var list<string>
     */
    private const CLASSIFY_ORDER = array(
        self::SOURCE_OKF,
        self::SOURCE_PAPER,
        self::SOURCE_VECTOR,
    );

    /**
     * Order used to fill the sources a query did not match.
     *
     * @var list<string>
     */
    private const FALLBACK_ORDER = array(
        self::SOURCE_OKF,
        self::SOURCE_VECTOR,
        self::SOURCE_PAPER,
    );

    /**
     * Starting weights before query features adjust them.
     *
     * Reflects the fallback priority: curated knowledge first, semantic search
     * next, structured records last. The deltas in {@see self::weightsFor()}
     * move these, then the result is normalised.
     *
     * @var array<string,float>
     */
    public const BASE_WEIGHTS = array(
        self::SOURCE_OKF    => 0.40,
        self::SOURCE_VECTOR => 0.35,
        self::SOURCE_PAPER  => 0.25,
    );

    /** Curated, authoritative knowledge: policies, procedures, how-tos. */
    private const OKF_PATTERNS = array(
        'policy',
        'procedure',
        'how do',
        'how to',
        'how-to',
        'compute',
        'definition',
        'what is',
        'what are',
        'refund',
        'guide',
        'steps',
        'playbook',
        'reference',
        'standard',
        'rule',
        'protocol',
        'formula',
    );

    /** Structured records and event history. */
    private const PAPER_PATTERNS = array(
        'incident',
        'ticket',
        'log',
        'history',
        'record',
        'past ',
        'list all',
        'find all',
        'entry',
        'events',
        'inventory',
        'transaction',
        'entries',
        'report of',
    );

    /** Semantic similarity and unstructured discovery. */
    private const VECTOR_PATTERNS = array(
        'similar to',
        'semantic',
        'recommend',
        'related to',
        'something like',
        'unstructured',
        'resembles',
    );

    private const REASONS = array(
        self::SOURCE_OKF => 'Curated, authoritative knowledge match (policies, procedures, definitions).',
        self::SOURCE_PAPER => 'Structured records or event history match (incidents, logs, entries).',
        self::SOURCE_VECTOR => 'Semantic similarity needed; ranked embedding search.',
    );

    /**
     * @var Closure(array<string,float>, array<string,mixed>): array<string,float>|null
     */
    private readonly ?Closure $weightFilter;

    /**
     * @param callable(array<string,float>, array<string,mixed>): array<string,float>|null $weightFilter Optional weight override.
     */
    public function __construct(?callable $weightFilter = null)
    {
        $this->weightFilter = null !== $weightFilter ? Closure::fromCallable($weightFilter) : null;
    }

    /**
     * Classify a query into an ordered routing plan.
     *
     * Kept byte-identical to its pre-3.7 output. Delegates to {@see self::plan()}
     * so the decision and its weights cannot drift apart.
     *
     * @return array{
     *     sources: list<array{source: string, reason: string}>,
     *     primary: string,
     *     signals: list<string>
     * }
     */
    public function classify(string $query): array
    {
        return $this->plan($query)->toClassifyArray();
    }

    /**
     * Build the full plan: ordered sources, weights, features and signals.
     */
    public function plan(string $query): RoutingPlan
    {
        $features = QueryFeatures::fromQuery($query);
        $matched  = $this->matchedSources($query);
        $ordered  = $this->orderedSources($matched);
        $sources  = array();

        foreach ($ordered as $source) {
            $sources[] = array(
                'source' => $source,
                'reason' => self::REASONS[ $source ],
            );
        }

        $signals = array_keys($matched);

        return new RoutingPlan(
            $this->weightsFor($features, $signals, $ordered),
            $features,
            $signals,
            $ordered[0],
            $sources
        );
    }

    /**
     * Fuse ranked lists from several sources into one deterministic ranking.
     *
     * Min–max normalisation happens **within** a source, so a source that scores
     * on a different scale cannot dominate by scale alone. The weighted sum then
     * merges duplicates by id, keeping every contributing source in the
     * provenance.
     *
     * Ties break by the canonical source order, then by the item's rank in that
     * source, then by id. That is what makes the output stable enough to test and
     * to compare across runs.
     *
     * @param array<string, list<array<string,mixed>>> $rankedBySource Ranked items per source.
     * @param array<string, float>                     $weights        Source weights; normalised here.
     * @param int                                      $top            Maximum results.
     *
     * @return list<array<string,mixed>>
     */
    public function fuse(array $rankedBySource, array $weights, int $top = 10): array
    {
        $weights = $this->normaliseWeights($weights);

        if (array() === $weights || $top <= 0) {
            return array();
        }

        /** @var array<string, array<string,mixed>> $fused */
        $fused = array();

        foreach (self::CANONICAL_SOURCES as $source) {
            $weight = $weights[ $source ] ?? 0.0;

            if ($weight <= 0.0) {
                continue;
            }

            $items = $rankedBySource[ $source ] ?? null;

            if (! is_array($items) || array() === $items) {
                continue;
            }

            $numeric = array();

            foreach (array_values($items) as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $score = $item['score'] ?? null;

                if (! is_numeric($score)) {
                    continue;
                }

                $numeric[] = array(
                    'item'  => $item,
                    'score' => (float) $score,
                    'rank'  => $index,
                );
            }

            if (array() === $numeric) {
                continue;
            }

            $scores = array();
            foreach ($numeric as $entry) {
                $scores[] = $entry['score'];
            }

            $min  = min($scores);
            $max  = max($scores);
            $span = $max - $min;

            foreach ($numeric as $entry) {
                $normalised = $span > 0.0 ? ( $entry['score'] - $min ) / $span : 1.0;
                $id         = $this->itemId($entry['item'], $source, (int) $entry['rank']);

                if (! isset($fused[ $id ])) {
                    $fused[ $id ] = array(
                        'item'         => $entry['item'],
                        'fused_score'  => $weight * $normalised,
                        'sources'      => array( $source ),
                        'source_scores' => array( $source => round($normalised, 12) ),
                        'first_source' => $source,
                        'first_rank'   => (int) $entry['rank'],
                        'id'           => $id,
                    );

                    continue;
                }

                $fused[ $id ]['fused_score']                    += $weight * $normalised;
                $fused[ $id ]['sources'][]                       = $source;
                $fused[ $id ]['source_scores'][ $source ]        = round($normalised, 12);
            }
        }

        if (array() === $fused) {
            return array();
        }

        $canonical = array_flip(self::CANONICAL_SOURCES);

        uasort(
            $fused,
            static function (array $left, array $right) use ($canonical): int {
                $score = $right['fused_score'] <=> $left['fused_score'];

                if (0 !== $score) {
                    return $score;
                }

                $source = $canonical[ $left['first_source'] ] <=> $canonical[ $right['first_source'] ];

                if (0 !== $source) {
                    return $source;
                }

                $rank = $left['first_rank'] <=> $right['first_rank'];

                if (0 !== $rank) {
                    return $rank;
                }

                return strcmp((string) $left['id'], (string) $right['id']);
            }
        );

        $out = array();

        foreach (array_slice($fused, 0, $top) as $entry) {
            /** @var array<string,mixed> $item */
            $item = $entry['item'];

            $item['fused_score']   = round((float) $entry['fused_score'], 12);
            $item['sources']       = $entry['sources'];
            $item['source_scores'] = $entry['source_scores'];

            $out[] = $item;
        }

        return $out;
    }

    /**
     * Weights for one query: base, feature deltas, filter, normalise.
     *
     * @param list<string> $signals Matched sources.
     * @param list<string> $ordered Ordered plan sources.
     *
     * @return array<string,float>
     */
    public function weightsFor(QueryFeatures $features, array $signals = array(), array $ordered = self::CANONICAL_SOURCES): array
    {
        $weights = self::BASE_WEIGHTS;

        if ($features->identifier_ratio >= 0.34 || $features->has_exact_terms) {
            $weights[ self::SOURCE_OKF ]    += 0.10;
            $weights[ self::SOURCE_PAPER ]  += 0.15;
            $weights[ self::SOURCE_VECTOR ] -= 0.15;
        }

        if ($features->digit_ratio >= 0.10) {
            $weights[ self::SOURCE_PAPER ]  += 0.10;
            $weights[ self::SOURCE_VECTOR ] -= 0.05;
        }

        if (QueryFeatures::QUESTION_DEFINITION === $features->question_form) {
            $weights[ self::SOURCE_OKF ]    += 0.15;
            $weights[ self::SOURCE_VECTOR ] -= 0.10;
        }

        if (QueryFeatures::QUESTION_PROCEDURAL === $features->question_form) {
            $weights[ self::SOURCE_OKF ] += 0.10;

            if ($features->token_count >= 8) {
                $weights[ self::SOURCE_OKF ]    += 0.10;
                $weights[ self::SOURCE_VECTOR ] -= 0.05;
            }
        }

        if (array() !== $features->semantic_markers) {
            $weights[ self::SOURCE_VECTOR ] += 0.25;
            $weights[ self::SOURCE_OKF ]    -= 0.10;
        }

        if (null !== $this->weightFilter) {
            $filtered = ( $this->weightFilter )(
                $weights,
                array(
                    'features' => $features->toArray(),
                    'signals'  => $signals,
                    'sources'  => $ordered,
                )
            );

            if (is_array($filtered)) {
                $weights = $filtered;
            }
        }

        $normalised = $this->normaliseWeights($weights);

        return array() === $normalised ? self::BASE_WEIGHTS : $normalised;
    }

    /**
     * Search one bundle by token overlap — deterministic, no model call.
     *
     * The score is the summed length of the query tokens found in a concept's
     * title and description, which rewards matching a long, specific word over
     * matching several short ones. That is a heuristic, and it is stated as one:
     * this is a routing aid, not a ranked retrieval engine.
     *
     * @return list<array{concept_id: string, title: string, description: string, trust_tier: string, stale: bool, score: int}>
     */
    public function search(OkfReaderInterface $reader, string $query, int $top = 5): array
    {
        $tokens = $this->tokens($query);

        if (array() === $tokens) {
            return array();
        }

        $scored = array();

        foreach ($reader->search(array()) as $concept) {
            $haystack = strtolower(
                (string) ($concept['title'] ?? '') . ' ' . (string) ($concept['description'] ?? ''),
            );

            $score = 0;

            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $score += strlen($token);
                }
            }

            if ($score <= 0) {
                continue;
            }

            $scored[] = array(
                'concept_id' => (string) ($concept['concept_id'] ?? ''),
                'title' => (string) ($concept['title'] ?? ''),
                'description' => (string) ($concept['description'] ?? ''),
                'trust_tier' => (string) ($concept['trust_tier'] ?? ''),
                'stale' => (bool) ($concept['stale'] ?? false),
                'score' => $score,
            );
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, max(1, min(10, $top)));
    }

    /**
     * Sources whose patterns matched, in the historical classify order.
     *
     * @return array<string, true>
     */
    private function matchedSources(string $query): array
    {
        $needle  = strtolower(trim($query));
        $matched = array();

        foreach (self::OKF_PATTERNS as $pattern) {
            if ('' !== $needle && str_contains($needle, $pattern)) {
                $matched[ self::SOURCE_OKF ] = true;
            }
        }

        foreach (self::PAPER_PATTERNS as $pattern) {
            if ('' !== $needle && str_contains($needle, $pattern)) {
                $matched[ self::SOURCE_PAPER ] = true;
            }
        }

        foreach (self::VECTOR_PATTERNS as $pattern) {
            if ('' !== $needle && str_contains($needle, $pattern)) {
                $matched[ self::SOURCE_VECTOR ] = true;
            }
        }

        return $matched;
    }

    /**
     * Matched sources first, then the fallback order.
     *
     * @param array<string, true> $matched Matched sources.
     *
     * @return list<string>
     */
    private function orderedSources(array $matched): array
    {
        $ordered = array();

        foreach (self::CLASSIFY_ORDER as $source) {
            if (isset($matched[ $source ])) {
                $ordered[] = $source;
            }
        }

        foreach (self::FALLBACK_ORDER as $source) {
            if (! in_array($source, $ordered, true)) {
                $ordered[] = $source;
            }
        }

        return $ordered;
    }

    /**
     * Clamp, drop unknown sources, and make the shares sum to exactly 1.0.
     *
     * @param array<string,float> $weights Candidate weights.
     *
     * @return array<string,float>
     */
    private function normaliseWeights(array $weights): array
    {
        $known = array();

        foreach (self::CANONICAL_SOURCES as $source) {
            if (! isset($weights[ $source ]) || ! is_numeric($weights[ $source ])) {
                continue;
            }

            $value = (float) $weights[ $source ];

            if ($value > 0.0) {
                $known[ $source ] = $value;
            }
        }

        $total = array_sum($known);

        if ($total <= 0.0) {
            return array();
        }

        $normalised = array();
        $sum        = 0.0;

        foreach (self::CANONICAL_SOURCES as $source) {
            if (! isset($known[ $source ])) {
                continue;
            }

            $share                = round($known[ $source ] / $total, 12);
            $normalised[ $source ] = $share;
            $sum                  += $share;
        }

        // Rounding can leave 1 − sum at the twelfth decimal. Put the residual on
        // the largest share so `array_sum()` is exactly 1.0 for callers that
        // validate the contract.
        $residual = round(1.0 - $sum, 12);

        if (0.0 !== $residual && array() !== $normalised) {
            $largest = array_keys($normalised, max($normalised), true);

            if (array() !== $largest) {
                $key                = (string) $largest[0];
                $normalised[ $key ] = round($normalised[ $key ] + $residual, 12);
            }
        }

        return $normalised;
    }

    /**
     * Stable identity for de-duplication.
     *
     * Items that carry neither `id` nor `concept_id` are keyed by source and rank,
     * so two anonymous items never collapse into one.
     *
     * @param array<string,mixed> $item Item.
     */
    private function itemId(array $item, string $source, int $rank): string
    {
        foreach (array('id', 'concept_id') as $key) {
            if (isset($item[ $key ]) && is_scalar($item[ $key ]) && '' !== (string) $item[ $key ]) {
                return (string) $item[ $key ];
            }
        }

        return $source . ':' . $rank;
    }

    /**
     * Lowercase words of at least three characters, de-duplicated.
     *
     * @return list<string>
     */
    private function tokens(string $query): array
    {
        $words = preg_split('/[^a-z0-9]+/i', strtolower(trim($query)));

        if (! is_array($words)) {
            return array();
        }

        $kept = array();

        foreach (array_unique($words) as $word) {
            if (strlen((string) $word) >= 3) {
                $kept[] = (string) $word;
            }
        }

        return $kept;
    }
}
