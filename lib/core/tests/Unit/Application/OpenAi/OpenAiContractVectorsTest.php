<?php

/**
 * Contract conformance for the OpenAI-compatible facade.
 *
 * The vectors in `tests/fixtures/openai/chat-contract-cases.json` are the
 * normative subset of the OpenAI chat-completions contract the facade promises
 * to Flow/LiteLLM. They assert *messages*, not model behaviour: envelope shape,
 * tool-call normalisation, usage semantics, the SSE frame sequence, request
 * rejection and the error mapping. No case asserts generated text beyond the
 * fixture the provider "returned".
 *
 * Sources for the shapes: the OpenAI OpenAPI `components.schemas`
 * (`CreateChatCompletionRequest`, `CreateChatCompletionResponse`,
 * `ChatCompletionMessageToolCall`, `ChatCompletionMessageToolCallChunk`,
 * `ChatCompletionStreamOptions`, `CompletionUsage`, `Error`). The SSE framing is
 * the WHATWG `text/event-stream` format plus OpenAI's `[DONE]` terminator.
 *
 * The WordPress and Laravel facade suites load the same request/response
 * fixtures; `bin/openai-contract-smoke.mjs` applies these invariants to a live
 * deployment before Flow is pointed at it.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\OpenAi;

use Nvoos\Core\Application\OpenAi\OpenAiChatRequest;
use Nvoos\Core\Application\OpenAi\OpenAiChatResponse;
use Nvoos\Core\Application\OpenAi\OpenAiError;
use Nvoos\Core\Application\OpenAi\OpenAiSseEncoder;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenAiContractVectorsTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function completionCases(): array
    {
        return self::cases('completion');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function requestCases(): array
    {
        return self::cases('request');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidRequestCases(): array
    {
        return self::cases('invalid-request');
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function errorCases(): array
    {
        return self::cases('error');
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('completionCases')]
    public function test_completion_vectors(array $case): void
    {
        $errors  = new ArrayErrorFactory();
        $request = OpenAiChatRequest::fromArray($case['request'], $errors);

        $this->assertInstanceOf(OpenAiChatRequest::class, $request, $case['name'] . ': request did not parse');
        $this->assertRequest($case['expect_request'] ?? array(), $request);

        $response = OpenAiChatResponse::fromProviderResponse($case['provider'], $request);
        $this->assertResponse($case['expect_response'] ?? array(), $response);

        if (isset($case['expect_frames'])) {
            $frames = ( new OpenAiSseEncoder() )->framesFromResponse($response, $request->includeUsage);
            $this->assertFrames($case['expect_frames'], $frames, $response);
        }
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('requestCases')]
    public function test_request_vectors(array $case): void
    {
        $request = OpenAiChatRequest::fromArray($case['request'], new ArrayErrorFactory());

        $this->assertInstanceOf(OpenAiChatRequest::class, $request, $case['name'] . ': request did not parse');
        $this->assertRequest($case['expect_request'], $request);
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('invalidRequestCases')]
    public function test_invalid_request_vectors(array $case): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray($case['request'], $errors);

        $this->assertTrue($errors->isError($result), $case['name'] . ': expected a validation error');
        $this->assertSame($case['expect_error']['code'], $result['error']['code']);

        if (isset($case['expect_error']['param'])) {
            $fields = $result['error']['data']['errors'] ?? array();
            $this->assertSame($case['expect_error']['param'], array_key_first($fields), $case['name'] . ': wrong field');
        }
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('errorCases')]
    public function test_error_vectors(array $case): void
    {
        $errors  = new ArrayErrorFactory();
        $payload = $case['error'];
        $created = $errors->create($payload['code'], $payload['message'], $payload['data'] ?? array());
        $mapped  = OpenAiError::fromError($created, $errors);
        $expect  = $case['expect_error'];

        $this->assertSame($expect['status'], $mapped['status'], $case['name'] . ': status');

        $body = $mapped['body']['error'];
        $this->assertSame($expect['type'], $body['type'], $case['name'] . ': type');
        $this->assertSame($expect['code'], $body['code'], $case['name'] . ': code');

        foreach (array( 'message', 'type', 'param', 'code' ) as $key) {
            $this->assertArrayHasKey($key, $body, $case['name'] . ': error must carry ' . $key);
        }

        if (isset($expect['param'])) {
            $this->assertSame($expect['param'], $body['param'], $case['name'] . ': param');
        }

        if (isset($expect['header'])) {
            $this->assertSame($expect['header'], $mapped['headers']['Retry-After'] ?? null, $case['name'] . ': Retry-After');
        }

        foreach ($expect['message_absent'] ?? array() as $secret) {
            $this->assertStringNotContainsString($secret, $body['message'], $case['name'] . ': secret was echoed');
        }
    }

    /**
     * @param array<string, mixed> $expect
     */
    private function assertRequest(array $expect, OpenAiChatRequest $request): void
    {
        foreach (array( 'mode', 'provider', 'provider_model', 'assistant_id', 'stream', 'include_usage' ) as $key) {
            if (! array_key_exists($key, $expect)) {
                continue;
            }

            $property = match ($key) {
                'provider_model' => $request->providerModel,
                'assistant_id'   => $request->assistantId,
                'include_usage'  => $request->includeUsage,
                default          => $request->{$key},
            };

            $this->assertSame($expect[$key], $property, 'request.' . $key);
        }

        if (isset($expect['provider_options'])) {
            foreach ($expect['provider_options'] as $key => $value) {
                $this->assertSame($value, $request->providerOptions[$key] ?? null, 'provider option ' . $key);
            }
        }

        if (isset($expect['first_message_content'])) {
            $this->assertSame($expect['first_message_content'], $request->messages[0]['content'] ?? null);
        }
    }

    /**
     * @param array<string, mixed> $expect
     * @param array<string, mixed> $response
     */
    private function assertResponse(array $expect, array $response): void
    {
        $this->assertSame('chat.completion', $response['object']);

        foreach (array( 'id', 'created', 'model', 'system_fingerprint' ) as $key) {
            if (array_key_exists($key, $expect)) {
                $this->assertSame($expect[$key], $response[$key] ?? null, 'response.' . $key);
            }
        }

        $choices = $response['choices'] ?? array();
        $this->assertCount($expect['choice_count'] ?? 1, $choices);

        $choice  = $choices[0];
        $message = $choice['message'];

        $this->assertSame(0, $choice['index']);
        $this->assertSame('assistant', $message['role']);
        $this->assertArrayHasKey('logprobs', $choice, 'choice.logprobs must be present (nullable)');

        if (isset($expect['finish_reason'])) {
            $this->assertSame($expect['finish_reason'], $choice['finish_reason']);
        }

        if (array_key_exists('content', $expect)) {
            $this->assertSame($expect['content'], $message['content']);
        }

        $toolCalls = $message['tool_calls'] ?? array();
        $this->assertCount($expect['tool_call_count'] ?? count($expect['tool_calls'] ?? array()), $toolCalls);

        foreach ($expect['tool_calls'] ?? array() as $index => $expectedCall) {
            $call     = $toolCalls[$index];
            $function = $call['function'];

            $this->assertSame('function', $call['type']);
            $this->assertIsString($call['id']);
            $this->assertNotSame('', $call['id']);
            $this->assertSame($expectedCall['name'], $function['name']);
            $this->assertIsString($function['arguments'], 'arguments must be a JSON string');
            $this->assertSame($expectedCall['arguments'], $function['arguments']);
            $this->assertNotNull(json_decode($function['arguments'], true), 'arguments must be valid JSON');

            if (isset($expectedCall['id'])) {
                $this->assertSame($expectedCall['id'], $call['id']);
            }
        }

        if (isset($expect['usage'])) {
            $this->assertSame($expect['usage'], $response['usage']);
        }

        if (array_key_exists('usage_unavailable', $expect)) {
            $this->assertSame(
                $expect['usage_unavailable'],
                isset($response['nvoos']['usage_unavailable']) && true === $response['nvoos']['usage_unavailable']
            );
        }
    }

    /**
     * @param array<string, mixed>            $expect
     * @param list<string>                    $frames
     * @param array<string, mixed>            $response
     */
    private function assertFrames(array $expect, array $frames, array $response): void
    {
        $this->assertNotEmpty($frames);
        $this->assertSame("data: [DONE]\n\n", $frames[ array_key_last($frames) ]);

        $chunks = array();
        $raws   = array();

        foreach (array_slice($frames, 0, -1) as $frame) {
            $this->assertStringStartsWith('data: ', $frame);
            $this->assertStringEndsWith("\n\n", $frame);

            $raw = substr($frame, 6, -2);
            $chunk = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame('chat.completion.chunk', $chunk['object']);
            $this->assertSame($response['id'], $chunk['id']);
            $this->assertSame($response['model'], $chunk['model']);
            $this->assertSame($response['created'], $chunk['created']);

            $chunks[] = $chunk;
            $raws[]   = $raw;
        }

        $this->assertSame($expect['sequence'], array_map(array( $this, 'frameKind' ), $chunks));

        foreach ($chunks as $index => $chunk) {
            $kind = $this->frameKind($chunk);

            if ('usage' === $kind) {
                $this->assertSame(array(), $chunk['choices']);
                $this->assertSame($expect['usage'], $chunk['usage']);
                continue;
            }

            $this->assertArrayHasKey('choices', $chunk);
            $this->assertNotEmpty($chunk['choices']);

            $choice = $chunk['choices'][0];
            $delta  = $choice['delta'];

            $this->assertArrayHasKey('index', $choice);
            $this->assertIsArray($delta);

            if ('role' === $kind) {
                $this->assertSame('assistant', $delta['role']);
            }

            if ('content' === $kind && isset($expect['content'])) {
                $this->assertSame($expect['content'], $delta['content']);
            }

            if ('finish' === $kind) {
                $this->assertSame($expect['finish_reason'], $choice['finish_reason']);
                $this->assertStringContainsString('"delta":{}', $raws[ $index ], 'an empty delta must serialise as {}');
            }

            if ('tool_calls' === $kind) {
                $this->assertCount(count($expect['tool_calls']), $delta['tool_calls']);

                foreach ($expect['tool_calls'] as $position => $expectedCall) {
                    $call = $delta['tool_calls'][ $position ];

                    $this->assertSame($expectedCall['index'], $call['index']);
                    $this->assertSame('function', $call['type']);
                    $this->assertSame($expectedCall['name'], $call['function']['name']);
                    $this->assertSame($expectedCall['arguments'], $call['function']['arguments']);
                    $this->assertNotNull(json_decode($call['function']['arguments'], true));

                    if (isset($expectedCall['id'])) {
                        $this->assertSame($expectedCall['id'], $call['id']);
                    }
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $chunk
     */
    private function frameKind(array $chunk): string
    {
        $choices = $chunk['choices'] ?? array();

        if (array() === $choices) {
            return 'usage';
        }

        $delta = $choices[0]['delta'] ?? array();

        if (isset($delta['role'])) {
            return 'role';
        }

        if (array_key_exists('tool_calls', $delta)) {
            return 'tool_calls';
        }

        if (array_key_exists('content', $delta) && '' !== (string) $delta['content']) {
            return 'content';
        }

        return 'finish';
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    private static function cases(string $kind): array
    {
        static $document = null;

        if (null === $document) {
            $path = dirname(__DIR__, 3) . '/fixtures/openai/chat-contract-cases.json';
            $raw  = file_get_contents($path);

            if (false === $raw) {
                throw new \RuntimeException('Contract vectors are missing: ' . $path);
            }

            $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        }

        $cases = array();

        foreach ($document['cases'] as $case) {
            if ($kind === ( $case['kind'] ?? '' )) {
                $cases[ $case['name'] ] = array( $case );
            }
        }

        return $cases;
    }
}
