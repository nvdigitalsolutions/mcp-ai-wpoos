<?php

/**
 * Raw-mode dispatch: model selection, estate authorisation, and provider options.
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
use Nvoos\Core\Application\OpenAi\OpenAiRawDispatcher;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\ModelRoutingCatalogueInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiRawDispatcherTest extends TestCase
{
    public function test_dispatches_a_raw_request_with_provider_options(): void
    {
        $recorder = new \ArrayObject();
        $router   = $this->router(true, array( 'id' => 'x', 'choices' => array() ), $recorder);
        $request  = $this->request(
            array(
                'temperature' => 0.2,
                'tools'       => array(
                    array(
                        'type'     => 'function',
                        'function' => array( 'name' => 'get_weather', 'parameters' => array( 'type' => 'object' ) ),
                    ),
                ),
                'tool_choice' => 'auto',
            )
        );

        $result = ( new OpenAiRawDispatcher($router, new ArrayErrorFactory()) )->dispatch($request);

        $this->assertIsArray($result);
        $this->assertSame('x', $result['id']);

        $call = $recorder[0];
        $this->assertIsArray($call);
        $this->assertIsArray($call['options']);
        $this->assertSame('openai', $call['options']['provider']);
        $this->assertSame('gpt-4.1', $call['options']['model']);
        $this->assertSame(0.2, $call['options']['temperature']);
        $this->assertSame('auto', $call['options']['tool_choice']);
        $this->assertArrayHasKey('tools', $call['options']);
    }

    public function test_refuses_assistant_mode_in_this_slice(): void
    {
        $recorder = new \ArrayObject();
        $router   = $this->router(true, array(), $recorder);
        $request  = $this->request(array( 'model' => 'nvoos/assistant/42' ));

        $result = ( new OpenAiRawDispatcher($router, new ArrayErrorFactory()) )->dispatch($request);

        $this->assertIsArray($result);
        $this->assertSame('assistant_mode_unavailable', $result['error']['code']);
        $this->assertCount(0, $recorder);
    }

    public function test_refuses_an_unknown_provider(): void
    {
        $recorder = new \ArrayObject();
        $router   = $this->router(false, array(), $recorder);

        $result = ( new OpenAiRawDispatcher($router, new ArrayErrorFactory()) )->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('model_not_found', $result['error']['code']);
        $this->assertCount(0, $recorder);
    }

    public function test_refuses_a_model_the_catalogue_retires(): void
    {
        $recorder  = new \ArrayObject();
        $router    = $this->router(true, array(), $recorder);
        $catalogue = new class () implements ModelRoutingCatalogueInterface {
            public function fallbackFor(string $provider, string $modelId): ?string
            {
                return null;
            }

            public function serves(string $provider, string $modelId): ?bool
            {
                return false;
            }
        };

        $result = ( new OpenAiRawDispatcher($router, new ArrayErrorFactory(), $catalogue) )
            ->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('model_not_found', $result['error']['code']);
        $this->assertCount(0, $recorder);
    }

    public function test_allows_a_model_the_catalogue_does_not_know(): void
    {
        $recorder  = new \ArrayObject();
        $router    = $this->router(true, array( 'choices' => array() ), $recorder);
        $catalogue = new class () implements ModelRoutingCatalogueInterface {
            public function fallbackFor(string $provider, string $modelId): ?string
            {
                return null;
            }

            public function serves(string $provider, string $modelId): ?bool
            {
                return null;
            }
        };

        $result = ( new OpenAiRawDispatcher($router, new ArrayErrorFactory(), $catalogue) )
            ->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertCount(1, $recorder);
    }

    public function test_returns_the_provider_error(): void
    {
        $errors   = new ArrayErrorFactory();
        $recorder = new \ArrayObject();
        $router   = $this->router(
            true,
            $errors->create('rate_limited', 'Slow down.', array( 'retry_after' => 5 )),
            $recorder
        );

        $result = ( new OpenAiRawDispatcher($router, $errors) )->dispatch($this->request());

        $this->assertSame('rate_limited', $result['error']['code']);
    }

    public function test_rejects_a_non_array_response(): void
    {
        $recorder = new \ArrayObject();
        $router   = $this->router(true, 'not-an-array', $recorder);

        $result = ( new OpenAiRawDispatcher($router, new ArrayErrorFactory()) )->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('provider_bad_response', $result['error']['code']);
    }

    /**
     * @param \ArrayObject<int, array<string, mixed>> $recorder Request recorder.
     */
    private function router(bool $hasProvider, mixed $response, \ArrayObject $recorder): ProviderRouter
    {
        $settings = $this->createMock(SettingsStoreInterface::class);

        return new class (
            $settings,
            new ArrayErrorFactory(),
            $hasProvider,
            $response,
            $recorder
        ) extends ProviderRouter {
            public function __construct(
                SettingsStoreInterface $settings,
                ErrorFactoryInterface $errors,
                private bool $hasProvider,
                private mixed $response,
                /** @var \ArrayObject<int, array<string, mixed>> */
                private \ArrayObject $recorder,
            ) {
                parent::__construct($settings, $errors);
            }

            public function has(string $slug): bool
            {
                return $this->hasProvider;
            }

            public function chat(array $messages, array $options = array(), array $assistantConfig = array()): mixed
            {
                $this->recorder->append(
                    array(
                        'messages' => $messages,
                        'options'  => $options,
                    )
                );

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
            ),
            $overrides
        );

        $request = OpenAiChatRequest::fromArray($body, new ArrayErrorFactory());

        if (! $request instanceof OpenAiChatRequest) {
            $this->fail('Expected a parsed request.');
        }

        return $request;
    }
}
