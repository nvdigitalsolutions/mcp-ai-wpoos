<?php

/**
 * Live streaming: frame order, forwarded options, and late-failure frames.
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
use Nvoos\Core\Application\OpenAi\OpenAiLiveStreamer;
use Nvoos\Core\Application\OpenAi\OpenAiSseEncoder;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiLiveStreamerTest extends TestCase
{
    public function test_streams_role_content_tool_calls_and_usage(): void
    {
        $recorder = new \ArrayObject();
        $router   = $this->router($this->response(), $recorder);
        $frames   = array();

        $result = ( new OpenAiLiveStreamer($router, new ArrayErrorFactory()) )->stream(
            $this->request(
                array(
                    'stream'         => true,
                    'stream_options' => array( 'include_usage' => true ),
                )
            ),
            static function (string $frame) use (&$frames): void {
                $frames[] = $frame;
            }
        );

        $this->assertIsArray($result);
        $this->assertCount(7, $frames);

        $this->assertStringContainsString('"role":"assistant"', $frames[0]);
        $this->assertStringContainsString('"content":"Hel"', $frames[1]);
        $this->assertStringContainsString('"content":"lo"', $frames[2]);
        $this->assertStringContainsString('"name":"get_weather"', $frames[3]);
        $this->assertStringContainsString('"finish_reason":"tool_calls"', $frames[4]);
        $this->assertStringContainsString('"total_tokens":138', $frames[5]);
        $this->assertSame(OpenAiSseEncoder::DONE, $frames[6]);

        $call = $recorder[0];
        $this->assertSame('openai', $call['options']['provider']);
        $this->assertSame('gpt-4.1', $call['options']['model']);
        $this->assertSame('get_weather', $call['options']['tools'][0]['function']['name']);
        $this->assertSame(array( 'include_usage' => true ), $call['options']['stream_options']);
    }

    public function test_a_provider_failure_becomes_one_error_frame_then_done(): void
    {
        $recorder = new \ArrayObject();
        $error    = ( new ArrayErrorFactory() )->create(
            'rate_limited',
            'Slow down.',
            array( 'status' => 429, 'retry_after' => 30 )
        );

        $router = $this->router($error, $recorder);
        $frames = array();

        $result = ( new OpenAiLiveStreamer($router, new ArrayErrorFactory()) )->stream(
            $this->request(array( 'stream' => true )),
            static function (string $frame) use (&$frames): void {
                $frames[] = $frame;
            }
        );

        $this->assertIsArray($result);
        $this->assertCount(5, $frames);
        $this->assertStringContainsString('"code":"rate_limited"', $frames[3]);
        $this->assertSame(OpenAiSseEncoder::DONE, $frames[4]);
    }

    /**
     * @param array<string, mixed>|mixed              $response Router response.
     * @param \ArrayObject                            $recorder Call recorder.
     */
    private function router(mixed $response, \ArrayObject $recorder): ProviderRouter
    {
        $settings = $this->createMock(SettingsStoreInterface::class);
        $errors   = new ArrayErrorFactory();

        return new class (
            $settings,
            $errors,
            $response,
            $recorder
        ) extends ProviderRouter {
            public function __construct(
                SettingsStoreInterface $settings,
                ArrayErrorFactory $errors,
                private mixed $response,
                private \ArrayObject $recorder,
            ) {
                parent::__construct($settings, $errors);
            }

            public function has(string $slug): bool
            {
                return 'openai' === $slug;
            }

            public function listAllModels(): array
            {
                return array( 'openai' => array( 'gpt-4.1' ) );
            }

            public function stream(
                array $messages,
                array $options = array(),
                array $assistantConfig = array(),
                ?callable $onChunk = null,
            ): mixed {
                $this->recorder->append(
                    array(
                        'messages' => $messages,
                        'options'  => $options,
                    )
                );

                if (is_callable($onChunk)) {
                    $onChunk('Hel');
                    $onChunk('lo');
                }

                return $this->response;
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
                'model'    => 'nvoos/openai/gpt-4.1',
                'messages' => array( array( 'role' => 'user', 'content' => 'ping' ) ),
                'tools'    => array(
                    array(
                        'type'     => 'function',
                        'function' => array( 'name' => 'get_weather', 'parameters' => array( 'type' => 'object' ) ),
                    ),
                ),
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
     * @return array<string, mixed>
     */
    private function response(): array
    {
        return array(
            'id'      => 'chatcmpl-provider-1',
            'object'  => 'chat.completion',
            'model'   => 'gpt-4.1',
            'choices' => array(
                array(
                    'index'         => 0,
                    'message'       => array(
                        'role'       => 'assistant',
                        'content'    => 'Hello',
                        'tool_calls' => array(
                            array(
                                'id'       => 'call_1',
                                'type'     => 'function',
                                'function' => array(
                                    'name'      => 'get_weather',
                                    'arguments' => '{"city":"Kingston"}',
                                ),
                            ),
                        ),
                    ),
                    'finish_reason' => 'tool_calls',
                ),
            ),
            'usage'   => array(
                'prompt_tokens'     => 120,
                'completion_tokens' => 18,
                'total_tokens'      => 138,
            ),
        );
    }
}
