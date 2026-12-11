<?php

/**
 * Build a semantic ruler from paired anchors.
 *
 * The construction is deliberately simple and stated in full, because a ruler
 * that cannot be explained is just a number with a nicer name:
 *
 *  1. Each block contributes one local direction: the mean positive vector
 *     minus the mean negative vector.
 *  2. That difference is L2-normalised, so a block cannot dominate by scale.
 *  3. The ruler vector is the mean of the normalised block directions. If the
 *     blocks disagree, the mean is shorter than a unit vector; that is the
 *     disagreement showing, not a bug.
 *  4. Every positive and negative anchor is scored against that vector, and the
 *     5th/95th percentiles of those scores become the calibration bounds.
 *
 * No vectors are produced here. The builder takes embeddings the caller has
 * already measured, which keeps `nvoos/core` free of provider dependencies and
 * makes the whole construction reproducible from stored anchors.
 *
 * ## Refusals
 *
 * A zero-length block difference has no direction; a ruler whose block
 * directions cancel has no direction; anchor scores with no spread cannot be
 * calibrated. Each of those is refused rather than returned as a ruler that
 * would produce a confident-looking score from no information.
 *
 * @package Nvoos\Core
 * @since   3.8.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Ml;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler;

final class ConceptRulerBuilder
{
    public const DEFAULT_VERSION = 1;

    /**
     * @param list<array{positive: list<list<float|int>>, negative: list<list<float|int>>}> $blocks
     *        Anchor blocks. Every block pairs one or more positive vectors with
     *        one or more negative vectors; all vectors across all blocks must
     *        share a dimension. Dimensions differ per embedding model, so no
     *        default is assumed.
     * @param int                                                                         $version Ruler version, incremented when anchors change.
     */
    public function build(
        string $concept,
        array $blocks,
        string $embedding_model,
        string $embedding_version,
        int $version = self::DEFAULT_VERSION,
        ?string $created_at = null
    ): ConceptRuler {
        $concept           = trim($concept);
        $embedding_model   = trim($embedding_model);
        $embedding_version = trim($embedding_version);

        if ('' === $concept) {
            throw new InvalidArgumentException('A concept is required.');
        }

        if ('' === $embedding_model) {
            throw new InvalidArgumentException('An embedding model is required.');
        }

        if ('' === $embedding_version) {
            throw new InvalidArgumentException('An embedding version is required.');
        }

        if ($version < 1) {
            throw new InvalidArgumentException('The ruler version must be >= 1.');
        }

        if (array() === $blocks) {
            throw new InvalidArgumentException('At least one anchor block is required.');
        }

        $parsed = $this->parseBlocks($blocks);
        $dimension = count($parsed[0]['positive'][0]);

        $normalised_blocks = array();

        foreach ($parsed as $index => $block) {
            $positive_mean = $this->meanVector($block['positive'], $dimension);
            $negative_mean = $this->meanVector($block['negative'], $dimension);

            $difference = array();

            for ($i = 0; $i < $dimension; ++$i) {
                $difference[] = $positive_mean[ $i ] - $negative_mean[ $i ];
            }

            $normalised_blocks[] = $this->normaliseVector(
                $difference,
                sprintf('Anchor block %d has no direction: its positive and negative means cancel.', $index + 1)
            );
        }

        $ruler_vector = array_fill(0, $dimension, 0.0);

        foreach ($normalised_blocks as $block) {
            for ($i = 0; $i < $dimension; ++$i) {
                $ruler_vector[ $i ] += $block[ $i ];
            }
        }

        $count = count($normalised_blocks);

        for ($i = 0; $i < $dimension; ++$i) {
            $ruler_vector[ $i ] /= $count;
        }

        if ($this->norm($ruler_vector) <= 0.0) {
            throw new InvalidArgumentException(
                'The anchor blocks cancel out: the ruler has no direction.'
            );
        }

        $scores = array();

        foreach ($parsed as $block) {
            foreach (array_merge($block['positive'], $block['negative']) as $anchor) {
                $scores[] = $this->dot($anchor, $ruler_vector);
            }
        }

        $sorted = array_values($scores);
        sort($sorted, SORT_NUMERIC);

        $q05 = $this->percentile($sorted, 0.05);
        $q95 = $this->percentile($sorted, 0.95);

        if ($q95 <= $q05) {
            throw new InvalidArgumentException(
                'The anchor scores have no spread; the ruler cannot be calibrated.'
            );
        }

        $id = sprintf('%s@%s/%s#%d', $concept, $embedding_model, $embedding_version, $version);

        return new ConceptRuler(
            $id,
            $concept,
            $ruler_vector,
            $embedding_model,
            $embedding_version,
            $q05,
            $q95,
            $this->anchorHash($concept, $embedding_model, $embedding_version, $version, $parsed),
            $created_at ?? gmdate('c'),
            $version
        );
    }

    /**
     * Validate the block shape and normalise every value to a float.
     *
     * @param list<array{positive: list<list<float|int>>, negative: list<list<float|int>>}> $blocks Blocks.
     *
     * @return list<array{positive: list<list<float>>, negative: list<list<float>>}>
     */
    private function parseBlocks(array $blocks): array
    {
        $parsed    = array();
        $dimension = null;

        foreach (array_values($blocks) as $index => $block) {
            if (! is_array($block)) {
                throw new InvalidArgumentException(
                    sprintf('Anchor block %d must be an array.', $index + 1)
                );
            }

            $positive = $this->parseVectors($block['positive'] ?? null, $index, 'positive');
            $negative = $this->parseVectors($block['negative'] ?? null, $index, 'negative');

            foreach (array_merge($positive, $negative) as $vector) {
                $width = count($vector);

                if (null === $dimension) {
                    $dimension = $width;
                } elseif ($dimension !== $width) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'Anchor block %d has dimension %d; expected %d.',
                            $index + 1,
                            $width,
                            $dimension
                        )
                    );
                }
            }

            $parsed[] = array(
                'positive' => $positive,
                'negative' => $negative,
            );
        }

        return $parsed;
    }

    /**
     * @param mixed  $vectors     Candidate list of vectors.
     * @param int    $block_index Zero-based block index.
     * @param string $side        "positive" or "negative".
     *
     * @return list<list<float>>
     */
    private function parseVectors(mixed $vectors, int $block_index, string $side): array
    {
        if (! is_array($vectors) || array() === $vectors) {
            throw new InvalidArgumentException(
                sprintf('Anchor block %d needs at least one %s vector.', $block_index + 1, $side)
            );
        }

        $parsed = array();

        foreach (array_values($vectors) as $vector_index => $vector) {
            if (! is_array($vector) || array() === $vector) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Anchor block %d %s vector %d must be a non-empty array.',
                        $block_index + 1,
                        $side,
                        $vector_index + 1
                    )
                );
            }

            $normalised = array();

            foreach (array_values($vector) as $position => $value) {
                if (! is_int($value) && ! is_float($value)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'Anchor block %d %s vector %d value %d is not numeric.',
                            $block_index + 1,
                            $side,
                            $vector_index + 1,
                            $position
                        )
                    );
                }

                $value = (float) $value;

                if (! is_finite($value)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'Anchor block %d %s vector %d value %d is not finite.',
                            $block_index + 1,
                            $side,
                            $vector_index + 1,
                            $position
                        )
                    );
                }

                $normalised[] = $value;
            }

            $parsed[] = $normalised;
        }

        return $parsed;
    }

    /**
     * @param list<list<float>> $vectors   Vectors.
     * @param int               $dimension Expected width.
     *
     * @return list<float>
     */
    private function meanVector(array $vectors, int $dimension): array
    {
        $mean  = array_fill(0, $dimension, 0.0);
        $count = count($vectors);

        foreach ($vectors as $vector) {
            for ($i = 0; $i < $dimension; ++$i) {
                $mean[ $i ] += $vector[ $i ];
            }
        }

        for ($i = 0; $i < $dimension; ++$i) {
            $mean[ $i ] /= $count;
        }

        return $mean;
    }

    /**
     * @param list<float> $vector Vector.
     * @param string      $error  Message used when the vector has no length.
     *
     * @return list<float>
     */
    private function normaliseVector(array $vector, string $error): array
    {
        $norm = $this->norm($vector);

        if ($norm <= 0.0) {
            throw new InvalidArgumentException($error);
        }

        $normalised = array();

        foreach ($vector as $value) {
            $normalised[] = $value / $norm;
        }

        return $normalised;
    }

    /** @param list<float> $vector Vector. */
    private function norm(array $vector): float
    {
        $sum = 0.0;

        foreach ($vector as $value) {
            $sum += $value * $value;
        }

        return sqrt($sum);
    }

    /**
     * @param list<float> $left  Left vector.
     * @param list<float> $right Right vector.
     */
    private function dot(array $left, array $right): float
    {
        $sum = 0.0;

        for ($i = 0, $count = count($left); $i < $count; ++$i) {
            $sum += $left[ $i ] * $right[ $i ];
        }

        return $sum;
    }

    /**
     * Linear-interpolated percentile over an ascending list.
     *
     * @param list<float> $sorted Ascending values.
     */
    private function percentile(array $sorted, float $p): float
    {
        $count = count($sorted);

        if (1 === $count) {
            return $sorted[0];
        }

        $rank = $p * ( $count - 1 );
        $low  = (int) floor($rank);
        $high = (int) ceil($rank);

        if ($low === $high) {
            return $sorted[ $low ];
        }

        $weight = $rank - $low;

        return $sorted[ $low ] * ( 1.0 - $weight ) + $sorted[ $high ] * $weight;
    }

    /**
     * A content hash over the anchors and the embedding space.
     *
     * @param list<array{positive: list<list<float>>, negative: list<list<float>>}> $blocks Parsed blocks.
     */
    private function anchorHash(
        string $concept,
        string $embedding_model,
        string $embedding_version,
        int $version,
        array $blocks
    ): string {
        $payload = array(
            'concept'           => $concept,
            'embedding_model'   => $embedding_model,
            'embedding_version' => $embedding_version,
            'version'           => $version,
            'blocks'            => $blocks,
        );

        $json = json_encode($payload, JSON_PRESERVE_ZERO_FRACTION);

        if (false === $json) {
            throw new InvalidArgumentException('The anchors could not be serialised for hashing.');
        }

        return hash('sha256', $json);
    }
}
