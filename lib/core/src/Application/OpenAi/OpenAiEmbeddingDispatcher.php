<?php

/**
 * Dispatch an OpenAI Embeddings request to an OpenAI-compatible provider.
 *
 * The facade does not own an embedding model; it forwards the batch to the
 * provider the estate has configured and returns the OpenAI list envelope.
 * That is the shape Flow's knowledge embedder (`litellm.embedding`), the
 * OpenAI SDKs and `text-embedding-3-*` clients all read.
 *
 * Only OpenAI-compatible `/embeddings` endpoints are addressed. Providers with
 * a different wire shape (Gemini, Anthropic) are refused by name rather than
 * asked for a response this class cannot parse.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

final readonly class OpenAiEmbeddingDispatcher
{
    /**
     * Providers whose embedding endpoint is not the OpenAI `/embeddings` shape.
     */
    private const INCOMPATIBLE_PROVIDERS = array( 'gemini', 'anthropic', 'claude' );

    /**
     * @var array<string, string>
     */
    private const DEFAULT_BASE_URLS = array(
        'openai' => 'https://api.openai.com/v1',
    );

    private const MAX_ERROR_BODY = 300;

    public function __construct(
        private HttpClientInterface $http,
        private SettingsStoreInterface $settings,
        private ErrorFactoryInterface $errors,
    ) {
    }

    /**
     * Send a validated request and return the OpenAI list envelope.
     *
     * @return array<string, mixed>|mixed The response body, or the host error object.
     */
    public function dispatch(OpenAiEmbeddingRequest $request): mixed
    {
        if (in_array($request->provider, self::INCOMPATIBLE_PROVIDERS, true)) {
            return $this->errors->create(
                'unsupported_provider',
                sprintf(
                    '%s does not expose an OpenAI-compatible /embeddings endpoint.',
                    $request->provider
                ),
                array(
                    'status'   => 400,
                    'provider' => $request->provider,
                )
            );
        }

        $apiKey = (string) ( $this->settings->getApiKey($request->provider) ?? '' );

        if ('' === $apiKey) {
            return $this->errors->create(
                'provider_not_configured',
                sprintf('No %s API key is configured, so no embedding can be requested.', $request->provider),
                array(
                    'status'   => 503,
                    'provider' => $request->provider,
                )
            );
        }

        $baseUrl = (string) (
            $this->settings->getApiBaseUrl($request->provider)
                ?? ( self::DEFAULT_BASE_URLS[ $request->provider ] ?? '' )
        );

        if ('' === $baseUrl) {
            return $this->errors->create(
                'provider_not_configured',
                sprintf('No %s API base URL is configured, so no embedding can be requested.', $request->provider),
                array(
                    'status'   => 503,
                    'provider' => $request->provider,
                )
            );
        }

        $payload = array(
            'model' => $request->providerModel,
            'input' => $request->inputs,
        );

        if (null !== $request->dimensions) {
            $payload['dimensions'] = $request->dimensions;
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (false === $encoded) {
            return $this->errors->create(
                'json_encode_failed',
                'The embedding request could not be encoded.',
                array( 'status' => 400 )
            );
        }

        try {
            $response = $this->http->send(
                'POST',
                rtrim($baseUrl, '/') . '/embeddings',
                array(
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type'  => 'application/json',
                ),
                $encoded
            );
        } catch (\Throwable) {
            return $this->errors->create(
                'upstream_error',
                'The embedding provider could not be reached.',
                array( 'status' => 502 )
            );
        }

        if (429 === $response->statusCode) {
            return $this->errors->create(
                'rate_limited',
                'The embedding provider is rate limiting requests. Retry shortly.',
                array(
                    'status'      => 429,
                    'retry_after' => 30,
                )
            );
        }

        if (200 > $response->statusCode || 300 <= $response->statusCode) {
            return $this->errors->create(
                'upstream_error',
                sprintf(
                    'The embedding provider answered %d: %s',
                    $response->statusCode,
                    mb_substr(trim($response->body), 0, self::MAX_ERROR_BODY)
                ),
                array( 'status' => 502 )
            );
        }

        $decoded = json_decode($response->body, true);

        if (! is_array($decoded) || ! isset($decoded['data']) || ! is_array($decoded['data'])) {
            return $this->errors->create(
                'invalid_response',
                'The embedding provider returned JSON without a data array.',
                array( 'status' => 502 )
            );
        }

        $data = array();

        foreach (array_values($decoded['data']) as $position => $row) {
            if (! is_array($row) || ! isset($row['embedding']) || ! is_array($row['embedding'])) {
                continue;
            }

            $vector = array();

            foreach ($row['embedding'] as $value) {
                if (! is_numeric($value)) {
                    continue 2;
                }

                $vector[] = (float) $value;
            }

            if (array() === $vector) {
                continue;
            }

            $data[] = array(
                'object'    => 'embedding',
                'embedding' => $vector,
                'index'     => isset($row['index']) && is_numeric($row['index']) ? (int) $row['index'] : $position,
            );
        }

        if (count($data) !== count($request->inputs)) {
            return $this->errors->create(
                'invalid_response',
                sprintf(
                    'The embedding provider returned %d vectors for %d inputs.',
                    count($data),
                    count($request->inputs)
                ),
                array( 'status' => 502 )
            );
        }

        $usage = isset($decoded['usage']) && is_array($decoded['usage']) ? $decoded['usage'] : array();
        $promptTokens = isset($usage['prompt_tokens']) && is_numeric($usage['prompt_tokens'])
            ? (int) $usage['prompt_tokens']
            : 0;

        return array(
            'object' => 'list',
            'data'   => $data,
            'model'  => $request->model,
            'usage'  => array(
                'prompt_tokens' => $promptTokens,
                'total_tokens'  => isset($usage['total_tokens']) && is_numeric($usage['total_tokens'])
                    ? (int) $usage['total_tokens']
                    : $promptTokens,
            ),
        );
    }
}
