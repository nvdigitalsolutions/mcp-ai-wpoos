<?php

/**
 * OpenAI-compatible token-logprob extractor.
 *
 * Reads the content-token probabilities returned when `logprobs` is
 * requested. It also accepts the legacy `token_logprobs` list. A response
 * without usable logprobs yields `unavailable`; it never yields a guessed
 * value.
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

final class OpenAiLogprobExtractor implements ConfidenceExtractorInterface
{
    /** Providers that speak the OpenAI chat-completions dialect. */
    private const PROVIDERS = array(
        'openai',
        'openai_compatible',
        'openai-compatible',
        'azure',
        'azure_openai',
        'deepseek',
        'openrouter',
        'baseten',
        'nvidia',
        'nvidia_nim',
        'cloudflare',
        'digitalocean',
        'kimi',
        'lmstudio',
        'lm_studio',
        'unsloth',
        'unsloth_studio',
        'unsloth-studio',
        'ollama',
        'huggingface',
        'hf',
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
        // The caller may not know the model (a provider default was used).
        // The response names what actually answered, which is the key a
        // calibration must match.
        if ('' === $model) {
            $response_model = $response['model'] ?? null;

            if (is_string($response_model)) {
                $model = $response_model;
            }
        }

        $choice = $response['choices'][0] ?? null;

        if (! is_array($choice)) {
            return ResponseConfidence::unavailable($provider, $model, 'missing_choice');
        }

        $logprobs = $choice['logprobs'] ?? null;

        if (! is_array($logprobs)) {
            return ResponseConfidence::unavailable($provider, $model, 'logprobs_missing');
        }

        $probabilities = $this->contentProbabilities($logprobs);

        if ($probabilities === array()) {
            $probabilities = $this->legacyProbabilities($logprobs);
        }

        if ($probabilities === array()) {
            return ResponseConfidence::unavailable($provider, $model, 'logprobs_empty');
        }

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

    /**
     * @param array<string, mixed> $logprobs Choice logprobs.
     *
     * @return list<float>
     */
    private function contentProbabilities(array $logprobs): array
    {
        $content = $logprobs['content'] ?? null;

        if (! is_array($content)) {
            return array();
        }

        $probabilities = array();

        foreach ($content as $entry) {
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
     * @param array<string, mixed> $logprobs Choice logprobs.
     *
     * @return list<float>
     */
    private function legacyProbabilities(array $logprobs): array
    {
        $token_logprobs = $logprobs['token_logprobs'] ?? null;

        if (! is_array($token_logprobs)) {
            return array();
        }

        $probabilities = array();

        foreach ($token_logprobs as $logprob) {
            if (is_numeric($logprob)) {
                $probabilities[] = exp((float) $logprob);
            }
        }

        return $probabilities;
    }
}
