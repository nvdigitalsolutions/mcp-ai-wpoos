<?php

/**
 * Select a confidence extractor for a provider slug.
 *
 * The factory is deliberately explicit rather than magic: a provider that
 * is not known to return logprobs resolves to the null extractor, whose
 * answer is `unavailable`.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence;

final class ConfidenceExtractorFactory
{
    public static function create(string $provider): ConfidenceExtractorInterface
    {
        $provider   = strtolower(trim($provider));
        $extractors = array(
            new GeminiLogprobExtractor(),
            new HuggingFaceLogprobExtractor(),
            new OpenAiLogprobExtractor(),
        );

        foreach ($extractors as $extractor) {
            if ($extractor->supports($provider)) {
                return $extractor;
            }
        }

        return new NullConfidenceExtractor();
    }
}
