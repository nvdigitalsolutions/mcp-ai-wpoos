<?php

/**
 * OpenAI SSE chunk encoding.
 *
 * @package Nvoos\Core\Tests
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\OpenAi;

use Nvoos\Core\Application\OpenAi\OpenAiChatRequest;
use Nvoos\Core\Application\OpenAi\OpenAiChatResponse;
use Nvoos\Core\Application\OpenAi\OpenAiSseEncoder;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiSseEncoderTest extends TestCase
{
    public function test_emits_role_tool_call_finish_and_usage_frames(): void
    {
        $encoder  = new OpenAiSseEncoder();
        $response = OpenAiChatResponse::fromProviderResponse(
            self::fixture('response-tool-calls.json'),
            $this->request()
        );

        $frames  = $encoder->framesFromResponse($response, true);
        $decoded = $this->decodeFrames($frames);

        $this->assertSame(OpenAiSseEncoder::DONE, $frames[ count($frames) - 1]);

        $this->assertSame('assistant', $decoded[0]['choices'][0]['delta']['role']);
        $this->assertSame('get_weather', $decoded[1]['choices'][0]['delta']['tool_calls'][0]['function']['name']);
        $this->assertSame('tool_calls', $decoded[2]['choices'][0]['finish_reason']);
        $this->assertSame(array(), $decoded[3]['choices']);
        $this->assertSame(138, $decoded[3]['usage']['total_tokens']);
        $this->assertCount(4, $decoded);
    }

    public function test_emits_a_content_frame(): void
    {
        $encoder  = new OpenAiSseEncoder();
        $response = OpenAiChatResponse::fromProviderResponse(
            array(
                'id'      => 'chatcmpl-1',
                'created' => 100,
                'choices' => array( array( 'message' => array( 'content' => 'Hello' ) ) ),
            ),
            $this->request()
        );

        $decoded = $this->decodeFrames($encoder->framesFromResponse($response, false));

        $this->assertSame('Hello', $decoded[1]['choices'][0]['delta']['content']);
        $this->assertSame('stop', $decoded[2]['choices'][0]['finish_reason']);
        $this->assertCount(3, $decoded);
    }

    public function test_empty_delta_encodes_as_an_object(): void
    {
        $encoder = new OpenAiSseEncoder();
        $frame   = $encoder->encode($encoder->chunk('chatcmpl-1', 'nvoos/openai/gpt-4.1', 100, array(), 'stop'));

        $this->assertStringContainsString('"delta":{}', $frame);
    }

    public function test_encode_is_valid_json_and_ends_with_a_blank_line(): void
    {
        $encoder = new OpenAiSseEncoder();
        $frame   = $encoder->encode(array( 'ok' => true ));

        $this->assertStringEndsWith("\n\n", $frame);
        $this->assertStringStartsWith('data: ', $frame);
        $this->assertTrue(is_array(json_decode(substr($frame, 6), true)));
    }

    private function request(): OpenAiChatRequest
    {
        $request = OpenAiChatRequest::fromArray(
            array(
                'model'    => 'nvoos/openai/gpt-4.1',
                'messages' => array( array( 'role' => 'user', 'content' => 'Weather?' ) ),
            ),
            new ArrayErrorFactory()
        );

        if (! $request instanceof OpenAiChatRequest) {
            $this->fail('Expected a parsed request.');
        }

        return $request;
    }

    /**
     * @param list<string> $frames SSE frames, including `[DONE]`.
     *
     * @return list<array<string, mixed>>
     */
    private function decodeFrames(array $frames): array
    {
        $decoded = array();

        foreach (array_slice($frames, 0, -1) as $frame) {
            $payload = substr($frame, 6, -2);
            $data    = json_decode($payload, true);

            if (! is_array($data)) {
                $this->fail('Frame is not a JSON object: ' . $frame);
            }

            $decoded[] = $data;
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private static function fixture(string $name): array
    {
        $raw  = file_get_contents(__DIR__ . '/../../../fixtures/openai/' . $name);
        $data = json_decode((string) $raw, true);

        if (! is_array($data)) {
            throw new \RuntimeException('Fixture is not a JSON object: ' . $name);
        }

        return $data;
    }
}
