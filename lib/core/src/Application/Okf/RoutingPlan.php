<?php

/**
 * Routing plan — the ordered sources, the weights, and the evidence.
 *
 * `classify()` answers "which store first?". A plan answers that *and* "how
 * much should each store contribute if results are fused?", with the features
 * that produced both answers attached. Keeping the two on one object is what
 * makes the weights auditable: a surprising weight can be traced to the
 * identifier density or the question form that caused it, instead of being a
 * number nobody can explain.
 *
 * `weights` is ordered canonically (OKF, vector, Paper) and sums to 1.0. It is
 * computed even when the caller only wants `classify()`; the computation is
 * arithmetic over a short string, not a model call.
 *
 * @package Nvoos\Core
 * @since   3.7.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Okf;

final class RoutingPlan
{
    /**
     * @param array<string,float>                 $weights  Source → weight, sum 1.0.
     * @param QueryFeatures                       $features Query features.
     * @param list<string>                        $signals  Sources whose patterns matched.
     * @param string                              $primary  First source.
     * @param list<array{source:string,reason:string}> $sources Ordered plan with reasons.
     */
    public function __construct(
        public readonly array $weights,
        public readonly QueryFeatures $features,
        public readonly array $signals,
        public readonly string $primary,
        public readonly array $sources,
    ) {
    }

    public function weight(string $source): float
    {
        return $this->weights[ $source ] ?? 0.0;
    }

    /**
     * The ordered source slugs.
     *
     * @return list<string>
     */
    public function orderedSources(): array
    {
        $sources = array();

        foreach ($this->sources as $row) {
            $sources[] = $row['source'];
        }

        return $sources;
    }

    /**
     * The exact shape `classify()` has always returned.
     *
     * @return array{
     *     sources: list<array{source: string, reason: string}>,
     *     primary: string,
     *     signals: list<string>
     * }
     */
    public function toClassifyArray(): array
    {
        return array(
            'sources' => $this->sources,
            'primary' => $this->primary,
            'signals' => $this->signals,
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'weights'  => $this->weights,
            'features' => $this->features->toArray(),
            'signals'  => $this->signals,
            'primary'  => $this->primary,
            'sources'  => $this->sources,
        );
    }
}
