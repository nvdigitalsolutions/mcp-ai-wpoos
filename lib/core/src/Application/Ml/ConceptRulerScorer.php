<?php

/**
 * Score an embedding against a semantic ruler.
 *
 * The score is a dot product, then a quantile calibration against the ruler's
 * anchor bounds, then a clip to [0, 1]. Nothing else. That restraint is the
 * point: the ruler carries all the judgement that went into the direction and
 * its bounds, and the scorer only applies it.
 *
 * ## Refusals
 *
 * - A different embedding model or version is refused with
 *   {@see \Nvoos\Core\Domain\Ml\Exception\RulerMismatchException}. The axes are
 *   different, so the dot product would be noise.
 * - A different dimension is refused.
 * - A ruler with a zero calibration span is refused; it cannot map a raw score
 *   to a value, and a default would be fiction.
 *
 * ## Out of bounds
 *
 * A raw score outside q05..q95 is flagged (`in_bounds = false`) and clipped.
 * The flag is what callers act on; the clip only keeps the value in its
 * documented range.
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
use Nvoos\Core\Domain\Ml\Exception\RulerMismatchException;
use Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler;
use Nvoos\Core\Domain\Ml\ValueObject\ConceptScore;

final class ConceptRulerScorer
{
    /**
     * @param list<float|int> $embedding         Query embedding.
     * @param string          $embedding_model   Model that produced the embedding.
     * @param string          $embedding_version Version of that model.
     */
    public function score(
        ConceptRuler $ruler,
        array $embedding,
        string $embedding_model,
        string $embedding_version
    ): ConceptScore {
        $embedding_model   = trim($embedding_model);
        $embedding_version = trim($embedding_version);

        if (! $ruler->sameEmbedding($embedding_model, $embedding_version)) {
            throw new RulerMismatchException(
                $ruler->embeddingModel(),
                $ruler->embeddingVersion(),
                $embedding_model,
                $embedding_version
            );
        }

        $vector = $this->normaliseEmbedding($embedding);

        if (count($vector) !== $ruler->dimensions()) {
            throw new InvalidArgumentException(
                sprintf(
                    'Embedding dimension %d does not match the ruler dimension %d.',
                    count($vector),
                    $ruler->dimensions()
                )
            );
        }

        $span = $ruler->q95() - $ruler->q05();

        if ($span <= 0.0) {
            throw new InvalidArgumentException(
                'The ruler has no calibration span; the score cannot be calibrated.'
            );
        }

        $raw = $this->dot($vector, $ruler->vector());

        $value = ( $raw - $ruler->q05() ) / $span;
        $value = max(0.0, min(1.0, $value));

        return new ConceptScore(
            $ruler->concept(),
            $value,
            $raw,
            true,
            $raw >= $ruler->q05() && $raw <= $ruler->q95(),
            $ruler->id(),
            $ruler->version(),
            $embedding_model,
            $embedding_version
        );
    }

    /**
     * @param list<float|int> $embedding Candidate embedding.
     *
     * @return list<float>
     */
    private function normaliseEmbedding(array $embedding): array
    {
        if (array() === $embedding) {
            throw new InvalidArgumentException('An embedding vector is required.');
        }

        $normalised = array();

        foreach (array_values($embedding) as $index => $value) {
            if (! is_int($value) && ! is_float($value)) {
                throw new InvalidArgumentException(
                    sprintf('Embedding value at %d is not numeric.', $index)
                );
            }

            $value = (float) $value;

            if (! is_finite($value)) {
                throw new InvalidArgumentException(
                    sprintf('Embedding value at %d is not finite.', $index)
                );
            }

            $normalised[] = $value;
        }

        return $normalised;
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
}
