<?php

/**
 * Hugging Face token-logprob extractor.
 *
 * Hugging Face's OpenAI-compatible endpoint uses the same response shape as
 * OpenAI, so this extractor delegates to {@see OpenAiLogprobExtractor} and
 * only narrows the provider match.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence;

use Nvoos\Core\Domain\ValueObject\ResponseConfidence;

final class HuggingFaceLogprobExtractor implements ConfidenceExtractorInterface
{
    private OpenAiLogprobExtractor $delegate;

    public function __construct(?OpenAiLogprobExtractor $delegate = null)
    {
        $this->delegate = $delegate ?? new OpenAiLogprobExtractor();
    }

    public function supports(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), array( 'huggingface', 'hf' ), true);
    }

    public function extract(array $response, string $provider = '', string $model = ''): ResponseConfidence
    {
        return $this->delegate->extract($response, $provider, $model);
    }
}
