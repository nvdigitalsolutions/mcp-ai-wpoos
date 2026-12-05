<?php

/**
 * Request parsing for the OpenAI facade.
 *
 * The parser is the authorisation-shaped half of the facade: a model selector
 * decides raw vs assistant mode, tool history is normalised, and anything the
 * provider clients cannot represent is refused before a network call.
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
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiChatRequestTest extends TestCase
{
    public function test_parses_the_raw_request_fixture(): void
    {
        $errors  = new ArrayErrorFactory();
        $request = OpenAiChatRequest::fromArray(self::fixture('request-raw-with-tools.json'), $errors);

        $this->assertInstanceOf(OpenAiChatRequest::class, $request);
        $this->assertSame('raw', $request->mode);
        $this->assertSame('nvoos/openai/gpt-4.1', $request->model);
        $this->assertSame('openai', $request->provider);
        $this->assertSame('gpt-4.1', $request->providerModel);
        $this->assertNull($request->assistantId);
        $this->assertSame("What is the weather\nin Kingston?", $request->messages[1]['content']);
        $this->assertSame('auto', $request->toolChoice);
        $this->assertSame(200, $request->providerOptions['max_tokens']);
        $this->assertSame(0.2, $request->providerOptions['temperature']);
        $this->assertTrue($request->stream);
        $this->assertTrue($request->includeUsage);
        $this->assertSame('s-1', $request->metadata['nvoos']['session_id']);
    }

    public function test_parses_assistant_selectors(): void
    {
        foreach (array( 'nvoos/assistant/42', 'nvoos/42', '42' ) as $model) {
            $request = $this->request(array( 'model' => $model ));

            $this->assertSame(OpenAiChatRequest::MODE_ASSISTANT, $request->mode);
            $this->assertSame(42, $request->assistantId);
        }
    }

    public function test_rejects_a_missing_model(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(array( 'messages' => $this->messages() ), $errors);

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('model', $result['error']['data']['errors']);
    }

    public function test_rejects_an_empty_message_list(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array( 'model' => 'nvoos/openai/gpt-4.1', 'messages' => array() ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('messages', $result['error']['data']['errors']);
    }

    public function test_rejects_a_tool_message_without_tool_call_id(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array(
                'model'    => 'nvoos/openai/gpt-4.1',
                'messages' => array(
                    array( 'role' => 'user', 'content' => 'ping' ),
                    array( 'role' => 'tool', 'content' => 'result' ),
                ),
            ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_rejects_non_text_content_parts(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array(
                'model'    => 'nvoos/openai/gpt-4.1',
                'messages' => array(
                    array(
                        'role'    => 'user',
                        'content' => array(
                            array(
                                'type'      => 'image_url',
                                'image_url' => array( 'url' => 'https://example.com/a.png' ),
                            ),
                        ),
                    ),
                ),
            ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_rejects_duplicate_tool_names(): void
    {
        $tool = array(
            'type'     => 'function',
            'function' => array(
                'name'       => 'get_weather',
                'parameters' => array( 'type' => 'object' ),
            ),
        );
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array(
                'model'    => 'nvoos/openai/gpt-4.1',
                'messages' => $this->messages(),
                'tools'    => array( $tool, $tool ),
            ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_rejects_an_unknown_tool_choice(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array(
                'model'       => 'nvoos/openai/gpt-4.1',
                'messages'    => $this->messages(),
                'tools'       => array(
                    array(
                        'type'     => 'function',
                        'function' => array( 'name' => 'get_weather', 'parameters' => array( 'type' => 'object' ) ),
                    ),
                ),
                'tool_choice' => array( 'type' => 'function', 'function' => array( 'name' => 'missing' ) ),
            ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_rejects_an_out_of_range_temperature(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array(
                'model'       => 'nvoos/openai/gpt-4.1',
                'messages'    => $this->messages(),
                'temperature' => 3,
            ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_rejects_n_greater_than_one(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array(
                'model'    => 'nvoos/openai/gpt-4.1',
                'messages' => $this->messages(),
                'n'        => 2,
            ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_ignores_unknown_fields(): void
    {
        $request = $this->request(array( 'some_future_field' => array( 'x' => 1 ) ));

        $this->assertSame('raw', $request->mode);
    }

    public function test_keeps_assistant_tool_call_history(): void
    {
        $request = $this->request(
            array(
                'messages' => array(
                    array( 'role' => 'user', 'content' => 'Weather?' ),
                    array(
                        'role'       => 'assistant',
                        'content'    => null,
                        'tool_calls' => array(
                            array(
                                'id'       => 'call_1',
                                'type'     => 'function',
                                'function' => array(
                                    'name'      => 'get_weather',
                                    'arguments' => array( 'city' => 'Kingston' ),
                                ),
                            ),
                        ),
                    ),
                    array( 'role' => 'tool', 'tool_call_id' => 'call_1', 'content' => 'Sunny' ),
                ),
            )
        );

        $this->assertSame('{"city":"Kingston"}', $request->messages[1]['tool_calls'][0]['function']['arguments']);
        $this->assertSame('call_1', $request->messages[2]['tool_call_id']);
    }

    public function test_rejects_a_malformed_model_selector(): void
    {
        $errors = new ArrayErrorFactory();
        $result = OpenAiChatRequest::fromArray(
            array( 'model' => '../etc/passwd', 'messages' => $this->messages() ),
            $errors
        );

        $this->assertTrue($errors->isError($result));
        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    /**
     * @param array<string, mixed> $overrides Body overrides.
     */
    private function request(array $overrides = array()): OpenAiChatRequest
    {
        $body = array_merge(
            array(
                'model'    => 'nvoos/openai/gpt-4.1',
                'messages' => $this->messages(),
            ),
            $overrides
        );

        $request = OpenAiChatRequest::fromArray($body, new ArrayErrorFactory());

        if (! $request instanceof OpenAiChatRequest) {
            $this->fail('Expected a parsed request.');
        }

        return $request;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function messages(): array
    {
        return array( array( 'role' => 'user', 'content' => 'ping' ) );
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
