<?php

/**
 * Google Gemini provider client.
 *
 * Uses the Gemini API (not OpenAI-compatible). Chat endpoint:
 * POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent
 *
 * @package Nvoos\Core
 * @since   1.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Provider;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\ValueObject\ProviderConnectivity;

class GeminiClient extends AbstractProviderClient
{
    private const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    public function __construct(
        SettingsStoreInterface $settings,
        HttpClientInterface $http,
        ErrorFactoryInterface $errors,
    ) {
        parent::__construct($settings, $http, $errors);
        $this->providerSlug = 'gemini';
    }

    protected function getDefaultBaseUrl(): string
    {
        return self::DEFAULT_BASE_URL;
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @param array<string, mixed> $options
     */
    public function chat(array $messages, array $options = array()): mixed
    {
        $apiKey = $this->getApiKey();

        if ('' === $apiKey) {
            return $this->missingApiKeyError();
        }

        $model   = $this->resolveModel($options);
        $baseUrl = $this->getBaseUrl();

        // Convert OpenAI-format messages to Gemini format.
        $contents   = $this->convertMessages($messages);
        $systemText = $this->extractSystemInstruction($messages);

        $payload = array(
            'contents' => $contents,
        );

        if ('' !== $systemText) {
            $payload['systemInstruction'] = array(
                'parts' => array( array( 'text' => $systemText ) ),
            );
        }

        if (! empty($options['tools'])) {
            $payload['tools'] = $this->convertToolsToGemini($options['tools']);
        }

        $generationConfig = array();
        if (isset($options['temperature'])) {
            $generationConfig['temperature'] = (float) $options['temperature'];
        }
        if (isset($options['max_tokens'])) {
            $generationConfig['maxOutputTokens'] = (int) $options['max_tokens'];
        }
        if (isset($options['top_p'])) {
            $generationConfig['topP'] = (float) $options['top_p'];
        }

        // Opt-in: logprobs feed the confidence extractor. Gemini's
        // `logprobs` is the number of top candidates and is only valid
        // alongside `responseLogprobs`, in the range 1..20; a lower value is
        // omitted rather than sent as an invalid 0.
        if (! empty($options['response_logprobs'])) {
            $generationConfig['responseLogprobs'] = true;

            $top = isset($options['logprobs']) && is_numeric($options['logprobs'])
                ? (int) $options['logprobs']
                : 0;

            if ($top >= 1) {
                $generationConfig['logprobs'] = min(20, $top);
            }
        }

        if (array() !== $generationConfig) {
            $payload['generationConfig'] = $generationConfig;
        }

        $url = $baseUrl . '/models/' . \urlencode($model) . ':generateContent?key=' . \urlencode($apiKey);

        try {
            $body = \json_encode($payload, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->errors->create('json_encode_failed', $e->getMessage());
        }

        try {
            $response   = $this->http->send('POST', $url, array( 'Content-Type' => 'application/json' ), $body);
            $statusCode = $response->statusCode;
            $respBody   = $response->body;

            if ($statusCode >= 400) {
                return $this->errors->create("http_{$statusCode}", $respBody, array( 'status' => $statusCode ));
            }

            return $this->normalizeResponse(\json_decode($respBody, true) ?: array(), $model);
        } catch (\Exception $e) {
            return $this->errors->create('http_request_failed', $e->getMessage());
        }
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @param array<string, mixed> $options
     */
    public function stream(array $messages, array $options = array(), ?callable $onChunk = null): mixed
    {
        $apiKey = $this->getApiKey();

        if ('' === $apiKey) {
            return $this->missingApiKeyError();
        }

        $model   = $this->resolveModel($options);
        $baseUrl = $this->getBaseUrl();

        // Convert OpenAI-format messages to Gemini format.
        $contents   = $this->convertMessages($messages);
        $systemText = $this->extractSystemInstruction($messages);

        $payload = array(
            'contents' => $contents,
        );

        if ('' !== $systemText) {
            $payload['systemInstruction'] = array(
                'parts' => array( array( 'text' => $systemText ) ),
            );
        }

        $generationConfig = array();
        if (isset($options['temperature'])) {
            $generationConfig['temperature'] = (float) $options['temperature'];
        }
        if (isset($options['max_tokens'])) {
            $generationConfig['maxOutputTokens'] = (int) $options['max_tokens'];
        }
        if (array() !== $generationConfig) {
            $payload['generationConfig'] = $generationConfig;
        }

        if (! empty($options['tools'])) {
            $payload['tools'] = $this->convertToolsToGemini($options['tools']);
        }

        $url = $baseUrl . '/models/' . \urlencode($model) . ':streamGenerateContent?alt=sse&key=' . \urlencode($apiKey);

        try {
            $body = \json_encode($payload, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $this->errors->create('json_encode_failed', $e->getMessage());
        }

        try {
            $response   = $this->http->send('POST', $url, array( 'Content-Type' => 'application/json' ), $body);
            $statusCode = $response->statusCode;
            $respBody   = $response->body;

            if ($statusCode >= 400) {
                return $this->errors->create("http_{$statusCode}", $respBody, array( 'status' => $statusCode ));
            }

            // Parse Gemini SSE stream.
            $assembled    = '';
            $functionParts = array();
            $usage        = array();
            $finishReason = 'STOP';

            foreach (( \preg_split("/\r?\n/", $respBody) ?: array() ) as $line) {
                $line = \trim($line);
                if ('' === $line || 0 !== \strpos($line, 'data: ')) {
                    continue;
                }
                $data = \substr($line, 6);
                $chunk = \json_decode($data, true);
                if (! is_array($chunk)) {
                    continue;
                }

                if (isset($chunk['usageMetadata']) && \is_array($chunk['usageMetadata'])) {
                    $usage = $chunk['usageMetadata'];
                }

                if (isset($chunk['candidates'][0]['finishReason'])) {
                    $finishReason = (string) $chunk['candidates'][0]['finishReason'];
                }

                if (isset($chunk['candidates'][0]['content']['parts'])) {
                    foreach ($chunk['candidates'][0]['content']['parts'] as $part) {
                        if (isset($part['text'])) {
                            $assembled .= $part['text'];
                            if (null !== $onChunk) {
                                $onChunk($part['text']);
                            }
                        }

                        if (isset($part['functionCall'])) {
                            $functionParts[] = array( 'functionCall' => $part['functionCall'] );
                        }
                    }
                }
            }

            $parts = array();
            if ('' !== $assembled) {
                $parts[] = array( 'text' => $assembled );
            }
            foreach ($functionParts as $part) {
                $parts[] = $part;
            }

            return $this->normalizeResponse(
                array(
                    'candidates' => array(
                        array(
                            'content' => array(
                                'parts' => $parts,
                            ),
                            'finishReason' => $finishReason,
                        ),
                    ),
                    'usageMetadata' => $usage,
                ),
                $model,
            );
        } catch (\Exception $e) {
            return $this->errors->create('http_request_failed', $e->getMessage());
        }
    }

    /**
     * Authenticated `GET /models` — proves reachability and key validity
     * without spending completion tokens.
     *
     * Gemini carries the key in the query string, so the result detail names
     * the host only; echoing the URL would put the key in the panel.
     */
    public function connectivity(): ProviderConnectivity
    {
        $apiKey = $this->getApiKey();

        if ('' === $apiKey) {
            return ProviderConnectivity::failed(null, 'No API key is configured for gemini.');
        }

        try {
            $response = $this->http->send(
                'GET',
                $this->getBaseUrl() . '/models?key=' . \urlencode($apiKey)
            );
        } catch (\Exception $e) {
            return ProviderConnectivity::failed(null, $e->getMessage());
        }

        $decoded = \json_decode($response->body, true);
        $count   = 0;

        if (is_array($decoded) && isset($decoded['models']) && is_array($decoded['models'])) {
            foreach ($decoded['models'] as $model) {
                if (is_array($model) && isset($model['name'])) {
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
        if ('' === $apiKey) {
            return $this->missingApiKeyError();
        }

        $url = $this->getBaseUrl() . '/models?key=' . \urlencode($apiKey);

        try {
            $response = $this->http->send('GET', $url);
            $data     = \json_decode($response->body, true);

            if (! is_array($data) || ! isset($data['models'])) {
                return array();
            }

            $models = array();
            foreach ($data['models'] as $m) {
                if (is_array($m) && isset($m['name'])) {
                    // Extract model ID from "models/gemini-pro"
                    $models[] = \str_replace('models/', '', $m['name']);
                }
            }
            \sort($models);
            return $models;
        } catch (\Exception $e) {
            return $this->errors->create('list_models_failed', $e->getMessage());
        }
    }

    // ─── Gemini-specific message conversion ──────────────────────────

    /**
     * Convert OpenAI-format messages to Gemini contents array.
     * @param array<int, array<string, mixed>> $messages
     * @return array<int, array<string, mixed>>
     */
    private function convertMessages(array $messages): array
    {
        $contents = array();

        foreach ($messages as $msg) {
            $role = $msg['role'] ?? 'user';

            // Skip system messages — handled separately.
            if ('system' === $role) {
                continue;
            }

            $geminiRole = 'assistant' === $role ? 'model' : 'user';

            // Build the parts array.
            $parts = array();

            if (is_string($msg['content'] ?? null)) {
                $parts[] = array( 'text' => $msg['content'] );
            } elseif (is_array($msg['content'] ?? null)) {
                foreach ($msg['content'] as $segment) {
                    if (isset($segment['text'])) {
                        $parts[] = array( 'text' => $segment['text'] );
                    } elseif (isset($segment['image_url']['url'])) {
                        $parts[] = array(
                            'inlineData' => array(
                                'mimeType' => self::mediaType($segment['image_url']['url']),
                                'data'     => \preg_replace(
                                    '#^data:image/[a-z0-9.+-]+;base64,#i',
                                    '',
                                    $segment['image_url']['url'],
                                ),
                            ),
                        );
                    }
                }
            }

            if (array() === $parts) {
                continue;
            }

            // Merge consecutive messages from the same role.
            $last = \count($contents) - 1;
            if ($last >= 0 && ( $contents[ $last ]['role'] ?? null ) === $geminiRole) {
                $contents[ $last ]['parts'] = \array_merge(
                    $contents[ $last ]['parts'],
                    $parts,
                );
            } else {
                $contents[] = array(
                    'role'  => $geminiRole,
                    'parts' => $parts,
                );
            }
        }

        return $contents;
    }

    /**
     * The media type a data URI declares.
     *
     * `inlineData` carries bytes and nothing else, so the declared type is the
     * only evidence of what they are. Answering `image/jpeg` unconditionally
     * (which this did) mislabelled every PNG and WebP, and the previous pattern
     * could not have matched `image/svg+xml` or `image/x-icon` even if it had
     * looked — `\w+` stops at `+` and `.`.
     */
    private static function mediaType(string $url): string
    {
        $pattern = '#^data:(image/[a-z0-9.+-]+);base64,#i';

        return 1 === \preg_match($pattern, $url, $matches) ? \strtolower($matches[1]) : 'image/jpeg';
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     */
    private function extractSystemInstruction(array $messages): string
    {
        foreach ($messages as $msg) {
            if (( 'system' === ( $msg['role'] ?? '' ) ) && is_string($msg['content'] ?? null)) {
                return $msg['content'];
            }
        }
        return '';
    }

    /**
     * Convert OpenAI tool definitions to Gemini function declarations.
     * @param array<int, array<string, mixed>> $tools
     * @return array<int, array<string, mixed>>
     */
    private function convertToolsToGemini(array $tools): array
    {
        $declarations = array();

        foreach ($tools as $tool) {
            if (isset($tool['function'])) {
                $declarations[] = array(
                    'name'        => $tool['function']['name'],
                    'description' => $tool['function']['description'] ?? '',
                    'parameters'  => $tool['function']['parameters'] ?? array(),
                );
            }
        }

        return array( array( 'functionDeclarations' => $declarations ) );
    }

    /**
     * Normalize Gemini response to the OpenAI-compatible shape expected
     * by the agentic loop and frontend.
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalizeResponse(array $data, string $model): array
    {
        $text      = '';
        $toolCalls = array();

        if (isset($data['candidates'][0]['content']['parts'])) {
            foreach ($data['candidates'][0]['content']['parts'] as $part) {
                if (isset($part['text'])) {
                    $text .= $part['text'];
                }

                if (isset($part['functionCall']) && \is_array($part['functionCall'])) {
                    $function = $part['functionCall'];
                    $args     = $function['args'] ?? array();

                    $toolCalls[] = array(
                        'id'       => 'call_' . \count($toolCalls),
                        'type'     => 'function',
                        'function' => array(
                            'name'      => (string) ( $function['name'] ?? '' ),
                            'arguments' => (string) \json_encode(\is_array($args) ? $args : array()),
                        ),
                    );
                }
            }
        }

        $finishReason = $data['candidates'][0]['finishReason'] ?? 'STOP';

        // Map Gemini finish reasons to OpenAI.
        $reasonMap = array(
            'STOP'                    => 'stop',
            'MAX_TOKENS'              => 'length',
            'SAFETY'                  => 'content_filter',
            'RECITATION'              => 'content_filter',
            'MALFORMED_FUNCTION_CALL' => 'tool_calls',
        );

        $usage = array();
        if (isset($data['usageMetadata'])) {
            $usage = array(
                'prompt_tokens'     => $data['usageMetadata']['promptTokenCount'] ?? 0,
                'completion_tokens' => $data['usageMetadata']['candidatesTokenCount'] ?? 0,
                'total_tokens'      => $data['usageMetadata']['totalTokenCount'] ?? 0,
            );
        }

        $finish = $reasonMap[ $finishReason ] ?? 'stop';
        if (array() !== $toolCalls) {
            $finish = 'tool_calls';
        }

        $message = array(
            'role'    => 'assistant',
            'content' => $text,
        );
        if (array() !== $toolCalls) {
            $message['tool_calls'] = $toolCalls;
        }

        return array(
            'id'      => $data['candidates'][0]['content']['parts'][0]['text'] ?? '',
            'object'  => 'chat.completion',
            'model'   => $model,
            'choices' => array(
                array(
                    'index'         => 0,
                    'message'       => $message,
                    'finish_reason' => $finish,
                ),
            ),
            'usage'   => $usage,
        );
    }
}
