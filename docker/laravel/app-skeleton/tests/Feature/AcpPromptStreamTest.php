<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ACP streaming prompt turn — Proposal 208, Laravel host parity.
 *
 * Covers pre-stream refusal shapes (JSON-RPC envelope inside HTTP 200), SSE
 * frame framing through the shared AcpChatBridge, permission answering, the
 * connection cap and the feature gate on the streaming route.
 */
class AcpPromptStreamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_prompt_stream_emits_update_and_done_frames(): void
    {
        $user = $this->administrator();
        Sanctum::actingAs($user);

        $sessionId = $this->createSession();

        $orchestrator = $this->createMock(ChatOrchestrator::class);
        $orchestrator->method('handleChatStreaming')->willReturn(array(
            'response' => array(
                'choices' => array(
                    array('message' => array('role' => 'assistant', 'content' => 'Hello from ACP')),
                ),
            ),
            'iterations' => 1,
        ));
        $this->app->instance(ChatOrchestrator::class, $orchestrator);

        $response = $this->postJson('/api/v1/acp/prompt', array(
            'sessionId' => $sessionId,
            'prompt' => array(array('type' => 'text', 'text' => 'Say hello')),
        ));

        $response->assertOk();
        $this->assertStringStartsWith('text/event-stream', $response->headers->get('Content-Type'));

        $stream = $response->streamedContent();

        $this->assertStringContainsString('event: update', $stream);
        $this->assertStringContainsString('"sessionUpdate":"agent_message_chunk"', $stream);
        $this->assertStringContainsString('Hello from ACP', $stream);
        $this->assertStringContainsString('event: done', $stream);
        $this->assertStringContainsString('"stopReason":"end_turn"', $stream);
    }

    public function test_prompt_stream_rejects_missing_params_and_unknown_sessions_before_streaming(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->postJson('/api/v1/acp/prompt', array('sessionId' => 'sess_x'))
            ->assertOk()
            ->assertJsonPath('error.code', -32602);

        $this->postJson('/api/v1/acp/prompt', array(
            'sessionId' => 'sess_missing',
            'prompt' => array(array('type' => 'text', 'text' => 'hi')),
        ))
            ->assertOk()
            ->assertJsonPath('error.code', -32002);

        $sessionId = $this->createSession();

        $this->postJson('/api/v1/acp/prompt', array(
            'sessionId' => $sessionId,
            'prompt' => array(array('type' => 'image', 'data' => 'abc', 'mimeType' => 'image/png')),
        ))
            ->assertOk()
            ->assertJsonPath('error.code', -32602);
    }

    public function test_permission_endpoint_answers_and_rejects_bad_requests(): void
    {
        Sanctum::actingAs($this->administrator());
        $sessionId = $this->createSession();
        $store = $this->app->make(AcpPermissionStoreInterface::class);
        $store->open($sessionId, 'perm_one', array(
            'toolCall' => array('toolCallId' => 'call_1', 'title' => 'Run tool'),
            'options' => array(array('optionId' => 'allow_once')),
        ));

        $this->postJson('/api/v1/acp/permission', array(
            'sessionId' => $sessionId,
            'requestId' => 'perm_one',
            'outcome' => array('outcome' => 'selected', 'optionId' => 'allow_once'),
        ))->assertOk()->assertJsonPath('ok', true);

        $status = $store->status($sessionId, 'perm_one');
        $this->assertSame('answered', $status['state']);
        $this->assertSame('allow_once', $status['outcome']['optionId']);

        // A second answer for the same request is refused as not found.
        $this->postJson('/api/v1/acp/permission', array(
            'sessionId' => $sessionId,
            'requestId' => 'perm_one',
            'outcome' => array('outcome' => 'selected', 'optionId' => 'reject_once'),
        ))->assertStatus(404)->assertJsonPath('error.code', -32002);

        // Malformed body.
        $this->postJson('/api/v1/acp/permission', array('sessionId' => $sessionId))
            ->assertStatus(422)
            ->assertJsonPath('error.code', -32602);

        // Unknown option / outcome.
        $this->postJson('/api/v1/acp/permission', array(
            'sessionId' => $sessionId,
            'requestId' => 'perm_two',
            'outcome' => array('outcome' => 'selected'),
        ))->assertStatus(422)->assertJsonPath('error.code', -32602);

        $this->postJson('/api/v1/acp/permission', array(
            'sessionId' => $sessionId,
            'requestId' => 'perm_two',
            'outcome' => array('outcome' => 'something'),
        ))->assertStatus(422)->assertJsonPath('error.code', -32602);
    }

    public function test_permission_endpoint_hides_foreign_sessions(): void
    {
        $owner = $this->administrator();
        $other = User::factory()->admin()->create();

        Sanctum::actingAs($owner);
        $sessionId = $this->createSession();
        $this->app->make(AcpPermissionStoreInterface::class)->open($sessionId, 'perm_x', array('toolCall' => array(), 'options' => array()));

        Sanctum::actingAs($other);

        $this->postJson('/api/v1/acp/permission', array(
            'sessionId' => $sessionId,
            'requestId' => 'perm_x',
            'outcome' => array('outcome' => 'cancelled'),
        ))->assertStatus(404)
            ->assertJsonPath('error.code', -32002)
            ->assertJsonPath('error.data.sessionId', $sessionId);
    }

    public function test_stream_is_refused_at_the_connection_cap(): void
    {
        $user = $this->administrator();
        Sanctum::actingAs($user);
        $sessionId = $this->createSession();

        $this->app->make(SettingsService::class)->write(
            array('max_sse_connections_per_user' => 1),
            SettingsService::SURFACE_OPS
        );

        Cache::put('sse-connections:'.$user->id, 1, 600);

        $this->postJson('/api/v1/acp/prompt', array(
            'sessionId' => $sessionId,
            'prompt' => array(array('type' => 'text', 'text' => 'hi')),
        ))
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30')
            ->assertJsonPath('code', 'sse_connection_limit');
    }

    public function test_stream_is_refused_when_the_feature_is_disabled_or_budget_exceeded(): void
    {
        $user = $this->administrator();
        Sanctum::actingAs($user);
        $sessionId = $this->createSession();

        $this->app->make(SettingsService::class)->write(
            array('enable_acp_server' => false),
            SettingsService::SURFACE_ADMIN
        );

        $this->postJson('/api/v1/acp/prompt', array(
            'sessionId' => $sessionId,
            'prompt' => array(array('type' => 'text', 'text' => 'hi')),
        ))->assertStatus(404)->assertJsonPath('code', 'acp_disabled');

        $this->app->make(SettingsService::class)->write(
            array('enable_acp_server' => true),
            SettingsService::SURFACE_ADMIN
        );

        DB::table('nvoos_budgets')->insert(array(
            'tenant_id' => 'default',
            'assistant_id' => 0,
            'window' => 'daily',
            'limit_usd' => 0.01,
            'warn_at' => 0.8,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ));

        DB::table('nvoos_token_usage')->insert(array(
            'tenant_id' => 'default',
            'assistant_id' => 0,
            'user_id' => $user->id,
            'model_id' => 'test-model',
            'prompt_tokens' => 1,
            'completion_tokens' => 1,
            'total_tokens' => 2,
            'cost' => 1.0,
            'created_at' => now(),
        ));

        $this->postJson('/api/v1/acp/prompt', array(
            'sessionId' => $sessionId,
            'prompt' => array(array('type' => 'text', 'text' => 'hi')),
        ))->assertStatus(429)->assertJsonPath('code', 'budget_exceeded');
    }

    private function administrator(): User
    {
        return User::factory()->admin()->create();
    }

    private function createSession(): string
    {
        return (string) $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'session/new',
            'params' => array('cwd' => '/workspace'),
        ))
            ->assertOk()
            ->json('result.sessionId');
    }
}
