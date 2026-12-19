<?php

/**
 * OpenAI-compatible provider client base.
 *
 * Many AI providers (DeepSeek, OpenRouter, Kimi, DigitalOcean, NVIDIA NIM,
 * Cloudflare, HuggingFace, Ollama, LM Studio) expose OpenAI-compatible
 * `/chat/completions` endpoints. This base class eliminates duplication
 * across those providers — each only needs to set its slug and default URL.
 *
 * Providers that diverge from the OpenAI schema (Gemini, Anthropic)
 * extend AbstractProviderClient directly.
 *
 * @package Nvoos\Core
 * @since   1.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Provider;

use Nvoos\Core\Domain\ValueObject\ProviderConnectivity;

/**
 * Base for providers whose API is compatible with OpenAI's /v1/chat/completions.
 */
abstract class OpenAiCompatibleClient extends AbstractProviderClient
{
    /**
     * Whether this provider requires an API key.
     *
     * Local providers (Ollama, LM Studio) override to return false.
     */
    protected function requiresApiKey(): bool
    {
        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @param array<string, mixed> $options
     */
    public function chat(array $messages, array $options = array()): mixed
    {
        $apiKey = $this->getApiKey();

        if ($this->requiresApiKey() && '' === $apiKey) {
            return $this->missingApiKeyError();
        }

        $model   = $this->resolveModel($options);
        $baseUrl = $this->getBaseUrl();

        $payload = array(
            'model'    => $model,
            'messages' => $messages,
        );

        if (isset($options['temperature'])) {
            $payload['temperature'] = (float) $options['temperature'];
        }
        // Accept both caller conventions; applyModelConstraints() emits the
        // key the resolved model accepts (`max_tokens` or
        // `max_completion_tokens`).
        if (isset($options['max_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_tokens'];
        } elseif (isset($options['max_completion_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_completion_tokens'];
        }
        if (! empty($options['tools'])) {
            $payload['tools'] = $options['tools'];
        }
        if (! empty($options['tool_choice'])) {
            $payload['tool_choice'] = $options['tool_choice'];
        }
        if (isset($options['top_p'])) {
            $payload['top_p'] = (float) $options['top_p'];
        }
        if (! empty($options['stream'])) {
            $payload['stream'] = (bool) $options['stream'];
        }

        $payload = $this->applyLogprobOptions($payload, $options);

        // Model-specific parameter constraints — reasoning models (o-series)
        // and the gpt-5 family reject `max_tokens` and (o-series) `temperature`.
        $payload = $this->applyModelConstraints($payload, $model);
        $payload = $this->applyProviderPayloadOptions($payload, $options);

        // Pre-flight context-window validation.
        $preflight = $this->validateContextWindow($payload, $model);
        if (null !== $preflight && ! empty($preflight['data']['warning'])) {
            // Soft warning — log but do not block.
            // Platforms may hook here for observability.
        }
        if (null !== $preflight && empty($preflight['data']['warning'])) {
            return $this->contextWindowError($preflight);
        }

        try {
            $body = \json_encode($payload, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->errors->create(
                'json_encode_failed',
                'Failed to encode chat request payload.',
                array( 'error' => $e->getMessage() ),
            );
        }

        $headers = $this->buildAuthHeaders($apiKey);

        try {
            return $this->sendWithParameterCorrection(
                $baseUrl . '/chat/completions',
                $headers,
                $payload,
                function (string $respBody): mixed {
                    $data = \json_decode($respBody, true);

                    return is_array($data) ? $data : $this->errors->create(
                        'invalid_response',
                        'Provider returned an unexpected response format.',
                        array( 'raw' => $respBody ),
                    );
                }
            );
        } catch (\Exception $e) {
            return $this->errors->create(
                'http_request_failed',
                "API request failed: {$e->getMessage()}",
            );
        }
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @param array<string, mixed> $options
     */
    public function stream(array $messages, array $options = array(), ?callable $onChunk = null): mixed
    {
        $apiKey = $this->getApiKey();

        if ($this->requiresApiKey() && '' === $apiKey) {
            return $this->missingApiKeyError();
        }

        $model   = $this->resolveModel($options);
        $baseUrl = $this->getBaseUrl();

        $payload = array(
            'model'    => $model,
            'messages' => $messages,
            'stream'   => true,
        );

        if (isset($options['temperature'])) {
            $payload['temperature'] = (float) $options['temperature'];
        }
        // Accept both caller conventions; applyModelConstraints() emits the
        // key the resolved model accepts.
        if (isset($options['max_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_tokens'];
        } elseif (isset($options['max_completion_tokens'])) {
            $payload['max_tokens'] = (int) $options['max_completion_tokens'];
        }
        if (! empty($options['tools'])) {
            $payload['tools'] = $options['tools'];
        }
        if (! empty($options['tool_choice'])) {
            $payload['tool_choice'] = $options['tool_choice'];
        }
        if (isset($options['top_p'])) {
            $payload['top_p'] = (float) $options['top_p'];
        }
        if (! empty($options['stream_options']) && \is_array($options['stream_options'])) {
            $payload['stream_options'] = $options['stream_options'];
        }

        $payload = $this->applyLogprobOptions($payload, $options);

        // Model-specific parameter constraints (o-series / gpt-5 family).
        $payload = $this->applyModelConstraints($payload, $model);
        $payload = $this->applyProviderPayloadOptions($payload, $options);

        // Pre-flight context-window validation.
        $preflight = $this->validateContextWindow($payload, $model);
        if (null !== $preflight && ! empty($preflight['data']['warning'])) {
            // Soft warning — log but do not block.
        }
        if (null !== $preflight && empty($preflight['data']['warning'])) {
            return $this->contextWindowError($preflight);
        }

        $headers = $this->buildAuthHeaders($apiKey);

        try {
            return $this->sendWithParameterCorrection(
                $baseUrl . '/chat/completions',
                $headers,
                $payload,
                function (string $streamBody) use ($model, $onChunk): mixed {
                    // Parse SSE stream.
                    $assembled  = '';
                    $finish     = 'stop';
                    $toolCalls  = array();
                    $responseId = '';
                    $usage      = array();

                    foreach (( \preg_split("/\r?\n/", $streamBody) ?: array() ) as $line) {
                        $line = \trim($line);

                        if ('' === $line || 0 === \strpos($line, ':')) {
                            continue;
                        }

                        if (0 === \strpos($line, 'data: ')) {
                            $data = \substr($line, 6);

                            if ('[DONE]' === $data) {
                                break;
                            }

                            $chunk = \json_decode($data, true);
                            if (! is_array($chunk)) {
                                continue;
                            }

                            $delta      = $chunk['choices'][0]['delta'] ?? array();
                            $token      = $delta['content'] ?? '';
                            $reason     = $chunk['choices'][0]['finish_reason'] ?? null;
                            $responseId = \is_string($chunk['id'] ?? null) ? $chunk['id'] : $responseId;

                            if (null !== $reason) {
                                $finish = (string) $reason;
                            }

                            if (isset($chunk['usage']) && \is_array($chunk['usage'])) {
                                $usage = $chunk['usage'];
                            }

                            if ('' !== $token) {
                                $assembled .= $token;

                                if (null !== $onChunk) {
                                    $onChunk($token);
                                }
                            }

                            // Accumulate tool call deltas.
                            if (! empty($delta['tool_calls'])) {
                                foreach ($delta['tool_calls'] as $tc) {
                                    $idx = (int) ( $tc['index'] ?? 0 );
                                    if (! isset($toolCalls[ $idx ])) {
                                        $toolCalls[ $idx ] = array(
                                            'id'       => $tc['id'] ?? '',
                                            'type'     => 'function',
                                            'function' => array(
                                                'name'      => '',
                                                'arguments' => '',
                                            ),
                                        );
                                    }
                                    if (! empty($tc['id'])) {
                                        $toolCalls[ $idx ]['id'] = $tc['id'];
                                    }
                                    if (! empty($tc['function']['name'])) {
                                        $toolCalls[ $idx ]['function']['name'] = $tc['function']['name'];
                                    }
                                    if (isset($tc['function']['arguments'])) {
                                        $toolCalls[ $idx ]['function']['arguments'] .= $tc['function']['arguments'];
                                    }
                                }
                            }
                        }
                    }

                    // Build the final normalised message.
                    $message = array(
                        'role'    => 'assistant',
                        'content' => $assembled,
                    );

                    // Re-index tool calls.
                    $toolCalls = \array_values($toolCalls);
                    if (array() !== $toolCalls) {
                        $message['tool_calls'] = $toolCalls;
                    }

                    $result = array(
                        'id'      => '' !== $responseId ? $responseId : 'chatcmpl-stream',
                        'object'  => 'chat.completion',
                        'created' => \time(),
                        'model'   => $model,
                        'choices' => array(
                            array(
                                'index'         => 0,
                                'message'       => $message,
                                'finish_reason' => $finish,
                            ),
                        ),
                    );

                    if (array() !== $usage) {
                        $result['usage'] = $usage;
                    }

                    return $result;
                }
            );
        } catch (\Exception $e) {
            return $this->errors->create(
                'http_request_failed',
                "Stream request failed: {$e->getMessage()}",
            );
        }
    }

    // ─── Model parameter compatibility ─────────────────────────────

    /**
     * Send a request, transparently correcting model-incompatible
     * parameters once when the API rejects them with a 400.
     *
     * OpenAI reasoning models (o-series) and the gpt-5 family reject
     * `max_tokens` in favor of `max_completion_tokens`; o-series also
     * reject `temperature`. Rather than hardcoding every future model,
     * the API's own "Unsupported parameter" error drives a single
     * correction attempt.
     *
     * @param string   $url          Endpoint URL.
     * @param array<string, string>    $headers      Request headers.
     * @param array<string, mixed>    $payload      Request payload.
     * @param callable $parseSuccess Body parser for a 2xx response.
     * @return mixed  Parsed result or error.
     */
    private function sendWithParameterCorrection(string $url, array $headers, array $payload, callable $parseSuccess): mixed
    {
        $attempt = 0;

        while (true) {
            try {
                $body = \json_encode($payload, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                return $this->errors->create(
                    'json_encode_failed',
                    'Failed to encode request payload.',
                    array( 'error' => $e->getMessage() ),
                );
            }

            $response   = $this->http->send('POST', $url, $headers, $body);
            $statusCode = $response->statusCode;
            $respBody   = $response->body;

            if ($statusCode >= 400) {
                if (0 === $attempt) {
                    $corrected = $this->correctUnsupportedParameter($statusCode, $respBody, $payload);
                    if (null !== $corrected) {
                        $payload = $corrected;
                        ++$attempt;
                        continue;
                    }
                }

                return $this->parseError($statusCode, $respBody);
            }

            return $parseSuccess($respBody);
        }
    }

    /**
     * Forward opt-in logprob options to the provider.
     *
     * Logprobs are a confidence/diagnostic signal, not a default: they add a
     * per-token payload (and, on OpenAI, an optional top-token list), so the
     * caller must ask for them explicitly. `top_logprobs` is clamped to
     * OpenAI's valid 0..20 range and is only sent alongside `logprobs`.
     *
     * @since 3.5.0
     *
     * @param array<string, mixed> $payload Request payload.
     * @param array<string, mixed> $options Request options.
     * @return array<string, mixed>
     */
    private function applyLogprobOptions(array $payload, array $options): array
    {
        if (empty($options['logprobs'])) {
            return $payload;
        }

        $payload['logprobs'] = true;

        if (isset($options['top_logprobs']) && is_numeric($options['top_logprobs'])) {
            $payload['top_logprobs'] = max(0, min(20, (int) $options['top_logprobs']));
        }

        return $payload;
    }

    /**
     * Parse an OpenAI-style "Unsupported parameter" 400 and return a
     * corrected payload, or null when no correction applies.
     *
     * @param int    $statusCode HTTP status.
     * @param string $respBody   Raw response body.
     * @param array<string, mixed>  $payload    Request payload that was rejected.
     * @return array<string, mixed>|null Corrected payload, or null.
     */
    private function correctUnsupportedParameter(int $statusCode, string $respBody, array $payload): ?array
    {
        if (400 !== $statusCode) {
            return null;
        }

        $data = \json_decode($respBody, true);
        $msg  = is_array($data) && isset($data['error']['message'])
            ? (string) $data['error']['message']
            : '';

        if ('' === $msg || false === \strpos($msg, 'Unsupported parameter')) {
            return null;
        }

        if (! \preg_match("/Unsupported parameter: '([^']+)'/", $msg, $m)) {
            return null;
        }

        $bad = $m[1];

        switch ($bad) {
            case 'max_tokens':
                if (isset($payload['max_tokens'])) {
                    $payload['max_completion_tokens'] = $payload['max_tokens'];
                    unset($payload['max_tokens']);
                    return $payload;
                }
                return null;

            case 'max_completion_tokens':
                if (isset($payload['max_completion_tokens'])) {
                    $payload['max_tokens'] = $payload['max_completion_tokens'];
                    unset($payload['max_completion_tokens']);
                    return $payload;
                }
                return null;

            default:
                // Drop the offending parameter entirely (e.g. temperature,
                // top_p on models that reject them).
                if (isset($payload[ $bad ])) {
                    unset($payload[ $bad ]);
                    return $payload;
                }
                return null;
        }
    }

    /**
     * Apply known model-specific parameter constraints up front, so the
     * first request already carries the parameters the model accepts.
     *
     * Mirrors the base plugin's reasoning-model handling
     * (WP_MCP_AI_OpenAI_Client::is_reasoning_model): o-series models use
     * `max_completion_tokens` and reject `temperature`; the gpt-5 family
     * also requires `max_completion_tokens`.
     *
     * @param array<string, mixed>  $payload Request payload.
     * @param string $model   Resolved model id.
     * @return array<string, mixed>
     */
    protected function applyModelConstraints(array $payload, string $model): array
    {
        if ($this->requiresMaxCompletionTokens($model) && isset($payload['max_tokens'])) {
            $payload['max_completion_tokens'] = $payload['max_tokens'];
            unset($payload['max_tokens']);
        }

        if ($this->isReasoningModel($model)) {
            // o-series reasoning models do not accept temperature.
            unset($payload['temperature']);
        }

        return $payload;
    }

    /**
     * Apply last-mile provider-specific payload adjustments.
     *
     * Subclasses override this to add or sanitise provider-specific fields
     * without duplicating the chat()/stream() transport logic. The default is
     * a no-op, so existing providers are unaffected.
     *
     * @since 3.9.0
     *
     * @param array<string, mixed> $payload Request payload.
     * @param array<string, mixed> $options Request options.
     * @return array<string, mixed>
     */
    protected function applyProviderPayloadOptions(array $payload, array $options): array
    {
        return $payload;
    }

    /**
     * Whether a model id is an OpenAI o-series reasoning model.
     *
     * Same detection as the base plugin's WP_MCP_AI_OpenAI_Client:
     * o1, o1-mini, o3, o4-mini, dated variants, etc.
     *
     * @param string $model Model id.
     * @return bool
     */
    private function isReasoningModel(string $model): bool
    {
        return (bool) \preg_match('/^o[0-9]+(-|$)/i', $model);
    }

    /**
     * Whether a model requires `max_completion_tokens` instead of
     * `max_tokens` (o-series reasoning models and the gpt-5 family).
     *
     * @param string $model Model id.
     * @return bool
     */
    private function requiresMaxCompletionTokens(string $model): bool
    {
        return $this->isReasoningModel($model) || 0 === \strpos($model, 'gpt-5');
    }

    /**
     * Authenticated `GET /models` — proves reachability and key validity
     * without spending completion tokens.
     *
     * Unlike listModels(), this reads the HTTP status: a 401 is a failure, not
     * an empty catalogue. That distinction is the whole point of a probe, and
     * it is why listModels() is left alone — its callers want a list and
     * already treat an error object as "no list".
     */
    public function connectivity(): ProviderConnectivity
    {
        $apiKey = $this->getApiKey();

        if ($this->requiresApiKey() && '' === $apiKey) {
            return ProviderConnectivity::failed(
                null,
                'No API key is configured for ' . $this->providerSlug . '.'
            );
        }

        try {
            $response = $this->http->send(
                'GET',
                $this->getBaseUrl() . '/models',
                $this->buildAuthHeaders($apiKey)
            );
        } catch (\Exception $e) {
            return ProviderConnectivity::failed(null, $e->getMessage());
        }

        $decoded = \json_decode($response->body, true);
        $count   = 0;

        if (is_array($decoded) && isset($decoded['data']) && is_array($decoded['data'])) {
            foreach ($decoded['data'] as $model) {
                if (is_array($model) && isset($model['id'])) {
                    ++$count;
                }
            }
        }

        if ($response->statusCode < 200 || $response->statusCode >= 300) {
            return ProviderConnectivity::failed(
                $response->statusCode,
                $this->probeFailure($response->statusCode, $decoded)
            );
        }

        return ProviderConnectivity::ok(
            $response->statusCode,
            $count,
            \sprintf('%s answered %d with %d model(s).', $this->probeHost(), $response->statusCode, $count)
        );
    }

    public function listModels(): mixed
    {
        $apiKey = $this->getApiKey();

        if ($this->requiresApiKey() && '' === $apiKey) {
            return $this->missingApiKeyError();
        }

        $baseUrl = $this->getBaseUrl();
        $headers = $this->buildAuthHeaders($apiKey);

        try {
            $response = $this->http->send('GET', $baseUrl . '/models', $headers);
            $data     = \json_decode($response->body, true);

            if (! is_array($data) || ! isset($data['data'])) {
                return array();
            }

            $models = array();
            foreach ($data['data'] as $m) {
                if (is_array($m) && isset($m['id'])) {
                    $models[] = $m['id'];
                }
            }
            \sort($models);
            return $models;
        } catch (\Exception $e) {
            return $this->errors->create('list_models_failed', $e->getMessage());
        }
    }

    protected function parseError(int $statusCode, string $body): mixed
    {
        $data = \json_decode($body, true);
        $msg  = is_array($data) && isset($data['error']['message'])
            ? $data['error']['message']
            : 'API returned status ' . $statusCode;

        if (429 === $statusCode) {
            return $this->errors->rateLimited($msg);
        }

        return $this->errors->create("http_{$statusCode}", $msg, array( 'status' => $statusCode ));
    }
}
