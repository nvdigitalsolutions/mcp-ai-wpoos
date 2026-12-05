<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\ModelRoutingCatalogueInterface;
use Tests\TestCase;

/**
 * OpenAI-compatible facade — Proposal 190, F1.
 *
 * Pins the Laravel host of the shared `lib/core` mapping: model listing, raw
 * dispatch with tools forwarded, the OpenAI error envelope, and the SSE replay.
 * The same JSON vectors drive the WordPress suite, so a drift in either host
 * fails here.
 */
class OpenAiFacadeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_refused(): void
    {
        $this->getJson('/api/v1/openai/v1/models')->assertUnauthorized();
        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body())->assertUnauthorized();
    }

    public function test_models_lists_raw_models(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $this->getJson('/api/v1/openai/v1/models')
            ->assertOk()
            ->assertJsonPath('object', 'list')
            ->assertJsonPath('data.0.id', 'nvoos/openai/gpt-4.1')
            ->assertJsonPath('data.0.owned_by', 'openai');
    }

    public function test_chat_forwards_tools_and_returns_tool_calls(): void
    {
        Sanctum::actingAs($this->administrator());
        $captured = array();
        $this->bindFacade($this->providerResponse(), $captured);

        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body())
            ->assertOk()
            ->assertJsonPath('object', 'chat.completion')
            ->assertJsonPath('model', 'nvoos/openai/gpt-4.1')
            ->assertJsonPath('choices.0.message.tool_calls.0.function.name', 'get_weather')
            ->assertJsonPath('choices.0.finish_reason', 'tool_calls')
            ->assertJsonPath('usage.total_tokens', 138);

        $this->assertSame('openai', $captured['options']['provider']);
        $this->assertSame('gpt-4.1', $captured['options']['model']);
        $this->assertSame('get_weather', $captured['options']['tools'][0]['function']['name']);
        $this->assertSame('auto', $captured['options']['tool_choice']);
        $this->assertCount(1, $captured['messages']);
    }

    public function test_an_unknown_provider_returns_404(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body(array('model' => 'nvoos/nope/x')))
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'model_not_found')
            ->assertJsonPath('error.type', 'not_found_error');
    }

    public function test_assistant_mode_is_unavailable(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body(array('model' => 'nvoos/assistant/12')))
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'assistant_mode_unavailable');
    }

    public function test_a_body_without_a_model_is_a_400(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $this->postJson('/api/v1/openai/v1/chat/completions', array(
            'messages' => array(array('role' => 'user', 'content' => 'ping')),
        ))
            ->assertStatus(400)
            ->assertJsonPath('error.type', 'invalid_request_error');
    }

    public function test_stream_emits_live_chunks(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $response = $this->postJson('/api/v1/openai/v1/chat/completions', $this->body(array(
            'stream' => true,
            'stream_options' => array('include_usage' => true),
        )));

        $response->assertOk();
        $this->assertStringStartsWith('text/event-stream', $response->headers->get('Content-Type'));

        $stream = $response->streamedContent();

        $this->assertStringContainsString('"role":"assistant"', $stream);
        $this->assertStringContainsString('"content":"Hel"', $stream);
        $this->assertStringContainsString('"content":"lo"', $stream);
        $this->assertStringContainsString('"name":"get_weather"', $stream);
        $this->assertStringContainsString('"finish_reason":"tool_calls"', $stream);
        $this->assertStringContainsString('"total_tokens":138', $stream);
        $this->assertStringEndsWith("data: [DONE]\n\n", $stream);
    }

    private function administrator(): User
    {
        // The factory attaches the user to the default estate, which
        // ResolveApiTenant needs on this route group.
        return User::factory()->admin()->create();
    }

    /**
     * Replace the estate's router and catalogue with deterministic doubles.
     *
     * @param array<string, mixed> $response Provider response the router returns.
     * @param array<string, mixed> $captured Receives the forwarded chat() arguments.
     */
    private function bindFacade(array $response, array &$captured = array()): void
    {
        $router = $this->createMock(ProviderRouter::class);
        $router->method('has')->willReturnCallback(static fn (string $slug): bool => 'openai' === $slug);
        $router->method('listAllModels')->willReturn(array('openai' => array('gpt-4.1')));
        $router->method('chat')->willReturnCallback(
            static function (array $messages, array $options = array()) use (&$captured, $response): array {
                $captured = array('messages' => $messages, 'options' => $options);

                return $response;
            }
        );
        $router->method('stream')->willReturnCallback(
            static function (array $messages, array $options = array(), array $assistant_config = array(), ?callable $onChunk = null) use (&$captured, $response): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed, Generic.CodeAnalysis.UnusedFunctionParameter -- Interface signature.
                $captured = array('messages' => $messages, 'options' => $options);

                if (null !== $onChunk) {
                    $onChunk('Hel');
                    $onChunk('lo');
                }

                return $response;
            }
        );

        $catalogue = new class implements ModelRoutingCatalogueInterface {
            public function fallbackFor(string $provider, string $modelId): ?string
            {
                return null;
            }

            public function serves(string $provider, string $modelId): ?bool
            {
                return ('openai' === $provider && 'gpt-4.1' === $modelId) ? true : null;
            }
        };

        $this->app->instance(ProviderRouter::class, $router);
        $this->app->instance(ModelRoutingCatalogueInterface::class, $catalogue);
    }

    /**
     * @param array<string, mixed> $overrides Body overrides.
     *
     * @return array<string, mixed>
     */
    private function body(array $overrides = array()): array
    {
        return array_merge(
            array(
                'model' => 'nvoos/openai/gpt-4.1',
                'messages' => array(
                    array('role' => 'user', 'content' => 'Weather in Kingston?'),
                ),
                'tools' => array(
                    array(
                        'type' => 'function',
                        'function' => array(
                            'name' => 'get_weather',
                            'description' => 'Current weather for a city',
                            'parameters' => array(
                                'type' => 'object',
                                'properties' => array('city' => array('type' => 'string')),
                                'required' => array('city'),
                            ),
                        ),
                    ),
                ),
                'tool_choice' => 'auto',
            ),
            $overrides
        );
    }

    /**
     * The shared tool-call vector from `lib/core/tests/fixtures/openai/`.
     *
     * @return array<string, mixed>
     */
    private function providerResponse(): array
    {
        $candidates = array(
            dirname(base_path(), 3).'/lib/core/tests/fixtures/openai/response-tool-calls.json',
            '/workspace/oos/lib/core/tests/fixtures/openai/response-tool-calls.json',
        );

        foreach ($candidates as $path) {
            if (is_file($path)) {
                $decoded = json_decode((string) file_get_contents($path), true);

                $this->assertIsArray($decoded);

                return $decoded;
            }
        }

        $this->fail('The shared OpenAI response fixture was not found.');
    }
}
