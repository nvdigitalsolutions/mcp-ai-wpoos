<?php

/**
 * Null confidence extractor.
 *
 * Used for providers that do not expose token probabilities. It always
 * returns `unavailable` so callers can fall back to the validator instead
 * of inventing a confidence value.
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

final class NullConfidenceExtractor implements ConfidenceExtractorInterface
{
    public function supports(string $provider): bool
    {
        return false;
    }

    public function extract(array $response, string $provider = '', string $model = ''): ResponseConfidence
    {
        return ResponseConfidence::unavailable($provider, $model, 'provider_does_not_support_logprobs');
    }
}
