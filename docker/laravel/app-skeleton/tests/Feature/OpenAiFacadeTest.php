<?php

namespace Tests\Feature;

use App\Models\Assistant;
use App\Models\User;
use App\Support\Settings\SettingsService;
use App\Support\Streaming\SseConnectionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\ModelRoutingCatalogueInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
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

    public function test_a_guest_gets_the_openai_error_envelope(): void
    {
        $this->getJson('/api/v1/openai/v1/models')
            ->assertUnauthorized()
            ->assertJsonPath('error.type', 'authentication_error')
            ->assertJsonPath('error.code', 'authentication_failed')
            ->assertJsonStructure(array(
                'error' => array('message', 'type', 'param', 'code'),
            ));

        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body())
            ->assertUnauthorized()
            ->assertJsonPath('error.type', 'authentication_error');
    }

    public function test_a_scoped_machine_token_can_read_models(): void
    {
        $this->bindFacade($this->providerResponse());

        $user = $this->administrator();
        $token = $user->createToken('oos-machine:contract-smoke', array('estate:default'))->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/openai/v1/models')
            ->assertOk()
            ->assertJsonPath('object', 'list')
            ->assertJsonPath('data.0.id', 'nvoos/openai/gpt-4.1');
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

    public function test_models_lists_assistants(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $assistant = $this->makeAssistant();

        $this->getJson('/api/v1/openai/v1/models')
            ->assertOk()
            ->assertJsonFragment(array(
                'id' => 'nvoos/assistant/'.$assistant->id,
                'owned_by' => 'nvoos',
            ));
    }

    public function test_assistant_mode_runs_the_orchestrator_and_hides_tools(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $assistant = $this->makeAssistant();
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->expects($this->once())->method('handleChat')->willReturn(array(
            'response' => $this->assistantResponse(),
            'iterations' => 2,
        ));
        $this->app->instance(ChatOrchestrator::class, $orchestrator);

        $response = $this->postJson('/api/v1/openai/v1/chat/completions', $this->body(array(
            'model' => 'nvoos/assistant/'.$assistant->id,
        )));

        $response->assertOk()
            ->assertJsonPath('model', 'nvoos/assistant/'.$assistant->id)
            ->assertJsonPath('choices.0.message.content', 'Hello from the assistant.')
            ->assertJsonPath('choices.0.finish_reason', 'stop')
            ->assertJsonPath('nvoos.assistant_id', (int) $assistant->id)
            ->assertJsonPath('nvoos.iterations', 2)
            ->assertJsonPath('nvoos.tools_ignored', true)
            ->assertHeader('X-NV-oOS-Tools-Ignored', 'true');

        $this->assertArrayNotHasKey('tool_calls', $response->json('choices.0.message'));
    }

    public function test_assistant_mode_refuses_a_credential_bound_to_another_assistant(): void
    {
        $this->bindFacade($this->providerResponse());

        $assistant = $this->makeAssistant();
        $user = $this->administrator();
        $token = $user->createToken('oos-assistant-999')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/openai/v1/chat/completions', $this->body(array(
                'model' => 'nvoos/assistant/'.$assistant->id,
            )))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'assistant_mismatch')
            ->assertJsonPath('error.type', 'permission_error');
    }

    public function test_assistant_mode_returns_404_for_another_estate(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $foreign = $this->makeAssistant('tenant-b');

        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body(array(
            'model' => 'nvoos/assistant/'.$foreign->id,
        )))
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'assistant_not_found')
            ->assertJsonPath('error.type', 'not_found_error');
    }

    public function test_assistant_mode_streams_the_answer(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $assistant = $this->makeAssistant();
        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->method('handleChat')->willReturn(array(
            'response' => $this->assistantResponse(),
            'iterations' => 1,
        ));
        $this->app->instance(ChatOrchestrator::class, $orchestrator);

        $response = $this->postJson('/api/v1/openai/v1/chat/completions', $this->body(array(
            'model' => 'nvoos/assistant/'.$assistant->id,
            'stream' => true,
            'stream_options' => array('include_usage' => true),
        )));

        $response->assertOk();
        $this->assertStringStartsWith('text/event-stream', $response->headers->get('Content-Type'));

        $stream = $response->streamedContent();

        $this->assertStringContainsString('"role":"assistant"', $stream);
        $this->assertStringContainsString('"content":"Hello from the assistant."', $stream);
        $this->assertStringContainsString('"finish_reason":"stop"', $stream);
        $this->assertStringNotContainsString('get_weather', $stream);
        $this->assertStringEndsWith("data: [DONE]\n\n", $stream);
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

    public function test_embeddings_return_the_openai_envelope(): void
    {
        Sanctum::actingAs($this->administrator());

        $http = $this->createMock(HttpClientInterface::class);
        $http->method('send')->willReturn(new HttpResponse(200, json_encode(array(
            'data' => array(
                array('index' => 0, 'embedding' => array(0.1, 0.2, 0.3)),
                array('index' => 1, 'embedding' => array(0.4, 0.5, 0.6)),
            ),
            'usage' => array('prompt_tokens' => 8, 'total_tokens' => 8),
        ))));

        $settings = $this->createMock(SettingsStoreInterface::class);
        $settings->method('getApiKey')->willReturn('sk-test');
        $settings->method('getApiBaseUrl')->willReturn('https://api.example.test/v1');

        $this->app->instance(HttpClientInterface::class, $http);
        $this->app->instance(SettingsStoreInterface::class, $settings);

        $this->postJson('/api/v1/openai/v1/embeddings', array(
            'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
            'input' => array('alpha', 'beta'),
        ))
            ->assertOk()
            ->assertJsonPath('object', 'list')
            ->assertJsonPath('model', 'nvoos/embeddings/openai/text-embedding-3-small')
            ->assertJsonPath('data.0.embedding.0', 0.1)
            ->assertJsonPath('data.1.index', 1)
            ->assertJsonPath('usage.prompt_tokens', 8);
    }

    public function test_embeddings_refuse_a_batch_over_the_cap(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->postJson('/api/v1/openai/v1/embeddings', array(
            'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
            'input' => array_fill(0, 97, 'x'),
        ))
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_stream_is_refused_at_the_connection_cap(): void
    {
        $user = $this->administrator();
        Sanctum::actingAs($user);
        $this->bindFacade($this->providerResponse());

        $applied = $this->app->make(SettingsService::class)->write(
            array('max_sse_connections_per_user' => 1),
            SettingsService::SURFACE_OPS
        );

        $this->assertSame(array('max_sse_connections_per_user'), $applied);

        // Prime the counter as though this user already holds the one slot.
        Cache::put('sse-connections:'.$user->id, 1, SseConnectionRegistry::TTL);

        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body(array('stream' => true)))
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30')
            ->assertJsonPath('code', 'sse_connection_limit');
    }

    public function test_chat_writes_an_audit_row_without_content(): void
    {
        Sanctum::actingAs($this->administrator());
        $this->bindFacade($this->providerResponse());

        $this->postJson('/api/v1/openai/v1/chat/completions', $this->body())->assertOk();

        $row = DB::table('nvoos_activity_events')->where('type', 'openai.request')->first();

        $this->assertNotNull($row);

        $context = json_decode((string) $row->context, true);

        $this->assertIsArray($context);
        $this->assertSame('raw', $context['mode']);
        $this->assertSame('nvoos/openai/gpt-4.1', $context['model']);
        $this->assertSame('ok', $context['status']);
        $this->assertArrayHasKey('request_id', $context);
        $this->assertArrayNotHasKey('messages', $context);
        $this->assertStringNotContainsString('Weather in Kingston', (string) $row->context);
    }

    private function administrator(): User
    {
        // The factory attaches the user to the default estate, which
        // ResolveApiTenant needs on this route group.
        return User::factory()->admin()->create();
    }

    /**
     * Create an assistant in an estate.
     */
    private function makeAssistant(string $tenant = 'default'): Assistant
    {
        $assistant = new Assistant(array(
            'title' => 'Facade Assistant',
            'slug' => 'facade-assistant-'.uniqid(),
            'status' => 'publish',
            'provider' => 'openai',
            'model' => 'gpt-4.1',
            'system_prompt' => 'Be brief.',
            'tools' => array('get_weather'),
        ));

        // Not mass-assignable on purpose: the tenant never comes from a payload.
        $assistant->tenant_id = $tenant;
        $assistant->save();

        return $assistant;
    }

    /**
     * An assistant response whose final turn still carries a tool call.
     *
     * @return array<string, mixed>
     */
    private function assistantResponse(): array
    {
        return array(
            'id' => 'chatcmpl-assistant-1',
            'object' => 'chat.completion',
            'created' => 1700000000,
            'choices' => array(
                array(
                    'index' => 0,
                    'message' => array(
                        'role' => 'assistant',
                        'content' => 'Hello from the assistant.',
                        'tool_calls' => array(
                            array(
                                'id' => 'call_1',
                                'type' => 'function',
                                'function' => array('name' => 'get_weather', 'arguments' => '{}'),
                            ),
                        ),
                    ),
                    'finish_reason' => 'tool_calls',
                ),
            ),
            'usage' => array(
                'prompt_tokens' => 12,
                'completion_tokens' => 8,
                'total_tokens' => 20,
            ),
        );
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
