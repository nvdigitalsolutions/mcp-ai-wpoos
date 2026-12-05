<?php

/**
 * Assistant-mode dispatch: binding, the orchestrator hand-off, presentation.
 *
 * @package Nvoos\Core\Tests
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\OpenAi;

use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Application\OpenAi\OpenAiAssistantDispatcher;
use Nvoos\Core\Application\OpenAi\OpenAiChatRequest;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiAssistantDispatcherTest extends TestCase
{
    public function test_dispatches_an_assistant_turn_and_hides_internal_tool_calls(): void
    {
        $captured     = array();
        $orchestrator = $this->orchestrator(
            array(
                'response'   => $this->providerResponse(),
                'iterations' => 2,
            ),
            $captured
        );
        $dispatcher = new OpenAiAssistantDispatcher(
            $orchestrator,
            $this->directory(42),
            new ArrayErrorFactory()
        );

        $body = $dispatcher->dispatch(
            $this->request(
                array(
                    'tools' => array(
                        array(
                            'type'     => 'function',
                            'function' => array( 'name' => 'get_weather', 'parameters' => array( 'type' => 'object' ) ),
                        ),
                    ),
                    'tool_choice' => 'auto',
                    'temperature' => 0.4,
                )
            ),
            7
        );

        $this->assertIsArray($body);
        $this->assertSame('chat.completion', $body['object']);
        $this->assertSame('nvoos/assistant/42', $body['model']);
        $this->assertSame('Hello from the assistant.', $body['choices'][0]['message']['content']);

        // NV oOS owns the tool loop: the assistant's tool calls never surface.
        $this->assertArrayNotHasKey('tool_calls', $body['choices'][0]['message']);
        $this->assertSame('stop', $body['choices'][0]['finish_reason']);

        $this->assertSame(42, $body['nvoos']['assistant_id']);
        $this->assertSame(2, $body['nvoos']['iterations']);
        $this->assertTrue($body['nvoos']['tools_ignored']);

        $this->assertIsArray($captured);
        $this->assertSame('Assistant instructions.', $captured['config']['system_prompt']);
        $this->assertSame(7, $captured['user_id']);
        $this->assertSame(42, $captured['assistant_id']);
        $this->assertSame(0.4, $captured['options']['temperature']);

        // Caller tools are not forwarded: the orchestrator builds the
        // assistant's own definitions instead.
        $this->assertArrayNotHasKey('tools', $captured['options']);
        $this->assertArrayNotHasKey('tool_choice', $captured['options']);
    }

    public function test_refuses_a_credential_bound_to_another_assistant(): void
    {
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->expects($this->never())->method('handleChat');

        $dispatcher = new OpenAiAssistantDispatcher(
            $orchestrator,
            $this->directory(42),
            new ArrayErrorFactory()
        );

        $result = $dispatcher->dispatch($this->request(), 0, 99);

        $this->assertIsArray($result);
        $this->assertSame('assistant_mismatch', $result['error']['code']);
        $this->assertSame(403, $result['error']['data']['status']);
    }

    public function test_refuses_an_unknown_assistant(): void
    {
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->expects($this->never())->method('handleChat');

        $dispatcher = new OpenAiAssistantDispatcher(
            $orchestrator,
            $this->directory(42),
            new ArrayErrorFactory()
        );

        $result = $dispatcher->dispatch($this->request(array( 'model' => 'nvoos/assistant/77' )));

        $this->assertIsArray($result);
        $this->assertSame('assistant_not_found', $result['error']['code']);
        $this->assertSame(404, $result['error']['data']['status']);
    }

    public function test_refuses_a_raw_selector(): void
    {
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->expects($this->never())->method('handleChat');

        $dispatcher = new OpenAiAssistantDispatcher(
            $orchestrator,
            $this->directory(42),
            new ArrayErrorFactory()
        );

        $result = $dispatcher->dispatch($this->request(array( 'model' => 'nvoos/openai/gpt-4.1' )));

        $this->assertIsArray($result);
        $this->assertSame('raw_mode_required', $result['error']['code']);
        $this->assertSame(400, $result['error']['data']['status']);
    }

    public function test_returns_an_orchestrator_error_unchanged(): void
    {
        $errors       = new ArrayErrorFactory();
        $orchestrator = $this->orchestrator(
            array( 'response' => $errors->create('rate_limited', 'Slow down.', array( 'retry_after' => 5 )) )
        );
        $dispatcher = new OpenAiAssistantDispatcher($orchestrator, $this->directory(42), $errors);

        $result = $dispatcher->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('rate_limited', $result['error']['code']);
    }

    public function test_converts_an_orchestrator_exception_into_a_server_error(): void
    {
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->method('handleChat')->willThrowException(new \RuntimeException('database gone'));

        $dispatcher = new OpenAiAssistantDispatcher(
            $orchestrator,
            $this->directory(42),
            new ArrayErrorFactory()
        );

        $result = $dispatcher->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('orchestrator_failed', $result['error']['code']);

        // The internal exception message never reaches the caller.
        $this->assertStringNotContainsString('database gone', $result['error']['message']);
    }

    public function test_streams_the_answer_without_tool_call_frames(): void
    {
        $orchestrator = $this->orchestrator(
            array(
                'response'   => $this->providerResponse(),
                'iterations' => 1,
            )
        );
        $dispatcher = new OpenAiAssistantDispatcher(
            $orchestrator,
            $this->directory(42),
            new ArrayErrorFactory()
        );

        $frames = array();
        $body   = $dispatcher->stream(
            $this->request(array( 'stream' => true, 'stream_options' => array( 'include_usage' => true ) )),
            static function (string $frame) use (&$frames): void {
                $frames[] = $frame;
            }
        );

        $this->assertIsArray($body);
        $this->assertNotSame(array(), $frames);

        $stream = implode('', $frames);

        $this->assertStringContainsString('"role":"assistant"', $stream);
        $this->assertStringContainsString('"content":"Hello from the assistant."', $stream);
        $this->assertStringContainsString('"finish_reason":"stop"', $stream);
        $this->assertStringContainsString('"total_tokens":20', $stream);
        $this->assertStringNotContainsString('get_weather', $stream);
        $this->assertStringEndsWith("data: [DONE]\n\n", $stream);
    }

    public function test_stream_emits_an_error_frame_for_a_bad_binding(): void
    {
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->expects($this->never())->method('handleChat');

        $dispatcher = new OpenAiAssistantDispatcher(
            $orchestrator,
            $this->directory(42),
            new ArrayErrorFactory()
        );

        $frames = array();
        $result = $dispatcher->stream(
            $this->request(array( 'stream' => true )),
            static function (string $frame) use (&$frames): void {
                $frames[] = $frame;
            },
            0,
            99
        );

        $this->assertIsArray($result);
        $this->assertSame('assistant_mismatch', $result['error']['code']);

        $stream = implode('', $frames);

        $this->assertStringContainsString('"code":"assistant_mismatch"', $stream);
        $this->assertStringEndsWith("data: [DONE]\n\n", $stream);
    }

    /**
     * @param array<string, mixed> $return Orchestrator return value.
     * @param array<string, mixed> $captured Receives the orchestrator arguments.
     */
    private function orchestrator(array $return, array &$captured = array()): ChatOrchestrator
    {
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->method('handleChat')->willReturnCallback(
            static function (
                array $messages,
                array $assistantConfig,
                int $userId = 0,
                int $assistantId = 0,
                array $options = array()
            ) use (
                &$captured,
                $return
            ): array {
                $captured = array(
                    'messages'     => $messages,
                    'config'       => $assistantConfig,
                    'user_id'      => $userId,
                    'assistant_id' => $assistantId,
                    'options'      => $options,
                );

                return $return;
            }
        );

        return $orchestrator;
    }

    private function directory(int $knownId): AssistantDirectoryInterface
    {
        return new class ($knownId) implements AssistantDirectoryInterface {
            public function __construct(private readonly int $knownId)
            {
            }

            public function assistantConfig(int $assistantId): ?array
            {
                if ($assistantId !== $this->knownId) {
                    return null;
                }

                return array(
                    'id'            => $assistantId,
                    'title'         => 'Test assistant',
                    'provider'      => 'openai',
                    'model'         => 'gpt-4.1',
                    'system_prompt' => 'Assistant instructions.',
                    'tools'         => array( 'get_weather' ),
                );
            }

            public function assistantModels(): array
            {
                return array( array( 'id' => $this->knownId, 'name' => 'Test assistant' ) );
            }
        };
    }

    /**
     * @param array<string, mixed> $overrides Body overrides.
     */
    private function request(array $overrides = array()): OpenAiChatRequest
    {
        $body = array_merge(
            array(
                'model'    => 'nvoos/assistant/42',
                'messages' => array( array( 'role' => 'user', 'content' => 'ping' ) ),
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
     * A provider response whose final turn still carries a tool call.
     *
     * @return array<string, mixed>
     */
    private function providerResponse(): array
    {
        return array(
            'id'      => 'chatcmpl-assistant-1',
            'object'  => 'chat.completion',
            'created' => 1700000000,
            'choices' => array(
                array(
                    'index'         => 0,
                    'message'       => array(
                        'role'       => 'assistant',
                        'content'    => 'Hello from the assistant.',
                        'tool_calls' => array(
                            array(
                                'id'       => 'call_1',
                                'type'     => 'function',
                                'function' => array( 'name' => 'get_weather', 'arguments' => '{"city":"Kingston"}' ),
                            ),
                        ),
                    ),
                    'finish_reason' => 'tool_calls',
                ),
            ),
            'usage'   => array(
                'prompt_tokens'     => 12,
                'completion_tokens' => 8,
                'total_tokens'      => 20,
            ),
        );
    }
}
