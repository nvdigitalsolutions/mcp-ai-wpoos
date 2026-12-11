<?php

/**
 * Confidence extractor contract.
 *
 * A dialect-specific extractor reads the provider response and returns a
 * {@see \Nvoos\Core\Domain\ValueObject\ResponseConfidence}. An extractor
 * MUST return `unavailable` rather than a fabricated value when the
 * provider did not return token probabilities.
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

interface ConfidenceExtractorInterface
{
    /**
     * Whether this extractor understands the provider dialect.
     */
    public function supports(string $provider): bool;

    /**
     * Extract a confidence signal from a provider response.
     *
     * @param array<string, mixed> $response Provider response.
     * @param string               $provider Provider slug, when known.
     * @param string               $model    Model id, when known.
     */
    public function extract(array $response, string $provider = '', string $model = ''): ResponseConfidence;
}
