<?php

/**
 * Gemini token-logprob extractor.
 *
 * Accepts either the normalised `choices[0].logprobs.content` shape produced
 * by {@see \Nvoos\Core\Infrastructure\Provider\GeminiClient} or a raw
 * `candidates[0].logprobsResult.chosenCandidates` response.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence;

use InvalidArgumentException;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;

final class GeminiLogprobExtractor implements ConfidenceExtractorInterface
{
    private const PROVIDERS = array(
        'gemini',
        'google',
        'google_gemini',
        'vertex',
        'vertex_ai',
    );

    private ConfidenceAggregator $aggregator;

    private string $method;

    public function __construct(
        ?ConfidenceAggregator $aggregator = null,
        string $method = ResponseConfidence::METHOD_MIN
    ) {
        if (! in_array($method, ResponseConfidence::METHODS, true)) {
            throw new InvalidArgumentException('Confidence aggregation method is not supported.');
        }

        $this->aggregator = $aggregator ?? new ConfidenceAggregator();
        $this->method     = $method;
    }

    public function supports(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), self::PROVIDERS, true);
    }

    public function extract(array $response, string $provider = '', string $model = ''): ResponseConfidence
    {
        // Fall back to the model named in the response; a calibration is
        // keyed by what actually answered, not by what was requested.
        if ('' === $model) {
            $response_model = $response['model'] ?? $response['modelVersion'] ?? null;

            if (is_string($response_model)) {
                $model = $response_model;
            }
        }

        $choice = $response['choices'][0] ?? null;

        if (is_array($choice)) {
            $probabilities = $this->candidateProbabilities($choice['logprobsResult'] ?? null);

            if ($probabilities === array()) {
                $probabilities = $this->normalizedProbabilities($choice['logprobs'] ?? null);
            }

            if ($probabilities !== array()) {
                return $this->fromProbabilities($probabilities, $provider, $model);
            }
        }

        $raw = $response['candidates'][0]['logprobsResult'] ?? null;
        $probabilities = $this->candidateProbabilities($raw);

        if ($probabilities === array()) {
            return ResponseConfidence::unavailable($provider, $model, 'logprobs_missing');
        }

        return $this->fromProbabilities($probabilities, $provider, $model);
    }

    /**
     * @param mixed $result Raw logprobsResult.
     *
     * @return list<float>
     */
    private function candidateProbabilities(mixed $result): array
    {
        if (! is_array($result)) {
            return array();
        }

        $candidates = $result['chosenCandidates'] ?? null;

        if (! is_array($candidates)) {
            return array();
        }

        $probabilities = array();

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            $logprob = $candidate['logProbability'] ?? null;

            if (is_numeric($logprob)) {
                $probabilities[] = exp((float) $logprob);
            }
        }

        return $probabilities;
    }

    /**
     * @param mixed $logprobs Normalised OpenAI-style logprobs.
     *
     * @return list<float>
     */
    private function normalizedProbabilities(mixed $logprobs): array
    {
        if (! is_array($logprobs['content'] ?? null)) {
            return array();
        }

        $probabilities = array();

        foreach ($logprobs['content'] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $logprob = $entry['logprob'] ?? null;

            if (is_numeric($logprob)) {
                $probabilities[] = exp((float) $logprob);
            }
        }

        return $probabilities;
    }

    /**
     * @param list<float> $probabilities Token probabilities.
     */
    private function fromProbabilities(array $probabilities, string $provider, string $model): ResponseConfidence
    {
        $aggregate = $this->aggregator->aggregate($probabilities, $this->method);

        if ($aggregate['sample_size'] < 1) {
            return ResponseConfidence::unavailable($provider, $model, 'logprobs_empty');
        }

        return new ResponseConfidence(
            $aggregate['value'],
            ResponseConfidence::SOURCE_LOGPROB,
            $this->method,
            $aggregate['sample_size'],
            '',
            $model,
            $provider,
            true
        );
    }
}
