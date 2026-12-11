<?php

/**
 * Confidence extractor chain.
 *
 * Composes the per-provider extractors into one collaborator, so a caller
 * that does not know the tier-1 provider up front (the cascade router picks
 * it per request) can inject a single extractor. The first extractor that
 * supports the serving provider handles the response; a provider no child
 * supports yields `unavailable`.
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

final class ConfidenceExtractorChain implements ConfidenceExtractorInterface
{
    /** @var list<ConfidenceExtractorInterface> */
    private array $extractors;

    /**
     * @param list<ConfidenceExtractorInterface> $extractors Extractors in
     *                                                       precedence order.
     */
    public function __construct(array $extractors)
    {
        $this->extractors = array_values($extractors);
    }

    public function supports(string $provider): bool
    {
        foreach ($this->extractors as $extractor) {
            if ($extractor->supports($provider)) {
                return true;
            }
        }

        return false;
    }

    public function extract(array $response, string $provider = '', string $model = ''): ResponseConfidence
    {
        foreach ($this->extractors as $extractor) {
            if ($extractor->supports($provider)) {
                return $extractor->extract($response, $provider, $model);
            }
        }

        return ResponseConfidence::unavailable($provider, $model, 'provider_does_not_support_logprobs');
    }
}
