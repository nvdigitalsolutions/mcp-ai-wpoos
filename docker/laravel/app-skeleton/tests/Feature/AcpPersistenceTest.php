<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;
use Nvoos\Core\Domain\Contract\TranscriptStoreInterface;
use Nvoos\Laravel\Adapter\DatabaseAcpSessionStore;
use Tests\TestCase;

/**
 * ACP durable session persistence and transcript projection — Proposal 209.
 *
 * Pins the Laravel half: sessions survive a cache flush, writes project into
 * the console's transcript surface, metadata stays allowlisted, estates stay
 * isolated, and the reconcile/prune commands maintain projection state.
 */
class AcpPersistenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_acp_session_survives_a_cache_flush_and_projects_into_chat_transcripts(): void
    {
        Sanctum::actingAs($this->administrator());

        $sessionId = $this->createSession();
        $store = app(AcpSessionStoreInterface::class);
        $store->appendMessage($sessionId, array(
            'id' => 'msg_user_1',
            'role' => 'user',
            'content' => 'Hello from ACP',
        ));
        $store->appendMessage($sessionId, array(
            'id' => 'msg_assistant_1',
            'role' => 'assistant',
            'content' => array(array('type' => 'text', 'text' => 'Hello back')),
        ));

        Cache::flush();

        $this->assertSame(1, DB::table('nvoos_acp_sessions')->where('session_id', $sessionId)->count());

        $this->postJson('/api/v1/acp', $this->rpc('session/load', array('sessionId' => $sessionId)))
            ->assertOk()
            ->assertJsonPath('result.sessionId', $sessionId)
            ->assertJsonPath('result._meta.nvoos.replay.0.content.text', 'Hello from ACP')
            ->assertJsonPath('result._meta.nvoos.replay.1.content.text', 'Hello back');

        $this->getJson('/api/v1/chat-transcripts')
            ->assertOk()
            ->assertJsonPath('sessions.0.session_key', $sessionId)
            ->assertJsonPath('sessions.0.turn_count', 2)
            ->assertJsonPath('sessions.0.preview', 'Hello from ACP');

        $this->getJson('/api/v1/chat-transcripts/'.$sessionId)
            ->assertOk()
            ->assertJsonPath('session.session_key', $sessionId)
            ->assertJsonCount(2, 'session.messages')
            ->assertJsonPath('session.metadata.source', 'acp')
            ->assertJsonPath('session.metadata.acp.session_id', $sessionId);

        $this->postJson('/api/v1/acp', $this->rpc('session/delete', array('sessionId' => $sessionId)))
            ->assertOk();

        $this->assertSame(0, DB::table('nvoos_acp_sessions')->where('session_id', $sessionId)->count());
        $this->assertSame(0, DB::table('nvoos_transcripts')->where('session_id', $sessionId)->count());

        $this->getJson('/api/v1/chat-transcripts/'.$sessionId)
            ->assertOk()
            ->assertJsonPath('session', null);
    }

    public function test_projected_transcript_metadata_is_allowlisted(): void
    {
        Sanctum::actingAs($this->administrator());

        $sessionId = $this->createSession(array('title' => 'Secret test'));
        $store = app(AcpSessionStoreInterface::class);
        $secret = 'sk-live-SUPERSECRETTOKEN1234567890';

        $store->update($sessionId, array(
            'config' => array(
                'model' => 'gpt-5',
                'permission_decisions' => array('run_shell' => 'allow'),
                'api_key' => $secret,
                'mcp_servers' => array(
                    array(
                        'env' => array('MCP_SECRET' => 'env-secret-value'),
                        'headers' => array('Authorization' => 'Bearer header-secret'),
                    ),
                ),
            ),
        ));
        $store->appendMessage($sessionId, array(
            'role' => 'user',
            'content' => 'Visible message',
        ));
        $store->appendMessage($sessionId, array(
            'role' => 'system',
            'content' => 'NEVER EXPOSE THIS SYSTEM PROMPT',
        ));

        $session = $this->getJson('/api/v1/chat-transcripts/'.$sessionId)
            ->assertOk()
            ->json('session');

        $this->assertSame(array('source', 'acp'), array_keys($session['metadata']));
        $this->assertCount(1, $session['messages']);
        $this->assertSame('Visible message', $session['messages'][0]['content']);

        $encoded = json_encode($session);

        $this->assertStringNotContainsString($secret, $encoded);
        $this->assertStringNotContainsString('permission_decisions', $encoded);
        $this->assertStringNotContainsString('run_shell', $encoded);
        $this->assertStringNotContainsString('env-secret-value', $encoded);
        $this->assertStringNotContainsString('header-secret', $encoded);
        $this->assertStringNotContainsString('NEVER EXPOSE THIS SYSTEM PROMPT', $encoded);
        $this->assertStringNotContainsString('mcp_servers', $encoded);
    }

    public function test_acp_sessions_and_transcripts_are_isolated_by_estate(): void
    {
        Sanctum::actingAs($this->administrator());

        $sessionId = $this->createSession();
        app(AcpSessionStoreInterface::class)->appendMessage($sessionId, array(
            'role' => 'user',
            'content' => 'tenant default message',
        ));

        $this->assertSame(
            'default',
            DB::table('nvoos_transcripts')->where('session_id', $sessionId)->value('tenant_id')
        );

        TenantContext::set('estate-b');

        $this->assertNull(app(AcpSessionStoreInterface::class)->find($sessionId));
        $this->assertSame(
            0,
            app(TranscriptStoreInterface::class)->list(array('session_id' => $sessionId))['total']
        );

        TenantContext::set('default');
        $this->assertNotNull(app(AcpSessionStoreInterface::class)->find($sessionId));
    }

    public function test_reconcile_command_projects_pending_and_force_retries_skipped_sessions(): void
    {
        $store = app(DatabaseAcpSessionStore::class);

        $this->seedPendingSession($store, 'sess_reconcile_pending');

        $this->artisan('nvoos:reconcile-acp-projections', array('--dry-run' => true))
            ->expectsOutputToContain('sess_reconcile_pending')
            ->assertSuccessful();
        $this->assertSame(0, DB::table('nvoos_transcripts')->where('session_id', 'sess_reconcile_pending')->count());

        $this->artisan('nvoos:reconcile-acp-projections')->assertSuccessful();
        $this->assertSame(1, DB::table('nvoos_transcripts')->where('session_id', 'sess_reconcile_pending')->count());
        $this->assertSame(
            'synced',
            DB::table('nvoos_acp_sessions')->where('session_id', 'sess_reconcile_pending')->value('projection_state')
        );

        $this->seedPendingSession($store, 'sess_reconcile_skipped');
        $store->markProjectionState('sess_reconcile_skipped', 'skipped', time());

        $this->artisan('nvoos:reconcile-acp-projections')->assertSuccessful();
        $this->assertSame(0, DB::table('nvoos_transcripts')->where('session_id', 'sess_reconcile_skipped')->count());

        $this->artisan('nvoos:reconcile-acp-projections', array('--force' => true))->assertSuccessful();
        $this->assertSame(1, DB::table('nvoos_transcripts')->where('session_id', 'sess_reconcile_skipped')->count());
    }

    public function test_reconcile_command_is_a_no_op_for_the_cache_store(): void
    {
        config(array('oos.acp.store' => 'cache'));

        $this->artisan('nvoos:reconcile-acp-projections')
            ->expectsOutputToContain('cache store')
            ->assertSuccessful();
    }

    public function test_prune_command_deletes_expired_sessions_across_estates(): void
    {
        $old = time() - (40 * 86400);

        DB::table(DatabaseAcpSessionStore::TABLE)->insert(array(
            'session_id' => 'sess_old_expired',
            'tenant_id' => 'estate-b',
            'record' => '{}',
            'history' => '[]',
            'created_at' => $old,
            'updated_at' => $old,
        ));
        DB::table(DatabaseAcpSessionStore::TABLE)->insert(array(
            'session_id' => 'sess_fresh',
            'tenant_id' => 'default',
            'record' => '{}',
            'history' => '[]',
            'created_at' => time(),
            'updated_at' => time() - 60,
        ));

        $this->artisan('nvoos:prune-acp-sessions', array('--days' => 30, '--dry-run' => true))
            ->expectsOutputToContain('would be deleted')
            ->assertSuccessful();
        $this->assertSame(1, DB::table(DatabaseAcpSessionStore::TABLE)->where('session_id', 'sess_old_expired')->count());

        $this->artisan('nvoos:prune-acp-sessions', array('--days' => 30))->assertSuccessful();

        $this->assertSame(0, DB::table(DatabaseAcpSessionStore::TABLE)->where('session_id', 'sess_old_expired')->count());
        $this->assertSame(1, DB::table(DatabaseAcpSessionStore::TABLE)->where('session_id', 'sess_fresh')->count());
    }

    private function seedPendingSession(DatabaseAcpSessionStore $store, string $sessionId): void
    {
        $store->create(array(
            'session_id' => $sessionId,
            'principal_id' => 'laravel:user:1',
            'tenant_id' => 'default',
            'assistant_id' => 7,
            'cwd' => '/workspace',
            'title' => 'Reconcile '.$sessionId,
            'created_at' => time(),
            'updated_at' => time(),
        ));
        $store->appendMessage($sessionId, array(
            'role' => 'user',
            'content' => 'Needs projection '.$sessionId,
        ));
    }

    private function createSession(array $meta = array()): string
    {
        $created = $this->postJson('/api/v1/acp', $this->rpc('session/new', array(
            'cwd' => '/workspace',
            'mcpServers' => array(),
            '_meta' => array('nvoos' => $meta),
        )))->assertOk();

        return (string) $created->json('result.sessionId');
    }

    private function administrator(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function rpc(string $method, array $params = array(), int $id = 1): array
    {
        return array(
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => $method,
            'params' => $params,
        );
    }
}
