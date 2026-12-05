<?php

/**
 * Provider-response normalisation for the OpenAI facade.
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
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiChatResponseTest extends TestCase
{
    public function test_normalises_the_tool_call_fixture(): void
    {
        $response = OpenAiChatResponse::fromProviderResponse(
            self::fixture('response-tool-calls.json'),
            $this->request()
        );

        $this->assertSame('chat.completion', $response['object']);
        $this->assertSame('nvoos/openai/gpt-4.1', $response['model']);
        $this->assertSame('chatcmpl-provider-1', $response['id']);
        $this->assertSame('tool_calls', $response['choices'][0]['finish_reason']);
        $toolCall = $response['choices'][0]['message']['tool_calls'][0];
        $this->assertSame('get_weather', $toolCall['function']['name']);
        $this->assertSame('{"city":"Kingston"}', $toolCall['function']['arguments']);
        $this->assertSame(120, $response['usage']['prompt_tokens']);
        $this->assertSame(138, $response['usage']['total_tokens']);
        $this->assertArrayNotHasKey('nvoos', $response);
    }

    public function test_generates_an_id_when_the_provider_omits_one(): void
    {
        $response = OpenAiChatResponse::fromProviderResponse(
            array( 'choices' => array( array( 'message' => array( 'content' => 'Hi' ) ) ) ),
            $this->request()
        );

        $this->assertStringStartsWith('chatcmpl-', $response['id']);
        $this->assertSame('stop', $response['choices'][0]['finish_reason']);
    }

    public function test_maps_tool_use_to_tool_calls(): void
    {
        $response = OpenAiChatResponse::fromProviderResponse(
            array(
                'choices' => array(
                    array(
                        'message'       => array(
                            'role'       => 'assistant',
                            'content'    => null,
                            'tool_calls' => array(
                                array(
                                    'id'       => 'call_1',
                                    'type'     => 'function',
                                    'function' => array( 'name' => 'ping', 'arguments' => '{}' ),
                                ),
                            ),
                        ),
                        'finish_reason' => 'tool_use',
                    ),
                ),
            ),
            $this->request()
        );

        $this->assertSame('tool_calls', $response['choices'][0]['finish_reason']);
    }

    public function test_marks_missing_usage_as_unavailable(): void
    {
        $response = OpenAiChatResponse::fromProviderResponse(
            array( 'choices' => array( array( 'message' => array( 'content' => 'Hi' ) ) ) ),
            $this->request()
        );

        $this->assertSame(0, $response['usage']['prompt_tokens']);
        $this->assertSame(0, $response['usage']['completion_tokens']);
        $this->assertSame(0, $response['usage']['total_tokens']);
        $this->assertTrue($response['nvoos']['usage_unavailable']);
    }

    public function test_preserves_reasoning_content(): void
    {
        $response = OpenAiChatResponse::fromProviderResponse(
            array(
                'choices' => array(
                    array(
                        'message' => array(
                            'role'              => 'assistant',
                            'content'           => 'Answer',
                            'reasoning_content' => 'Thinking',
                        ),
                    ),
                ),
            ),
            $this->request()
        );

        $this->assertSame('Thinking', $response['choices'][0]['message']['reasoning_content']);
    }

    public function test_encodes_array_arguments_as_a_json_string(): void
    {
        $response = OpenAiChatResponse::fromProviderResponse(
            array(
                'choices' => array(
                    array(
                        'message' => array(
                            'role'       => 'assistant',
                            'content'    => null,
                            'tool_calls' => array(
                                array(
                                    'id'       => 'call_1',
                                    'type'     => 'function',
                                    'function' => array(
                                        'name'      => 'ping',
                                        'arguments' => array( 'city' => 'Kingston' ),
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
            $this->request()
        );

        $toolCall = $response['choices'][0]['message']['tool_calls'][0];
        $this->assertSame('{"city":"Kingston"}', $toolCall['function']['arguments']);
    }

    public function test_falls_back_when_choices_are_empty(): void
    {
        $response = OpenAiChatResponse::fromProviderResponse(array(), $this->request());

        $this->assertCount(1, $response['choices']);
        $this->assertSame('assistant', $response['choices'][0]['message']['role']);
        $this->assertSame('stop', $response['choices'][0]['finish_reason']);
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
