<?php

namespace Tests\Feature;

use App\Models\Assistant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;
use Tests\TestCase;

/**
 * ACP private HTTP bridge — Proposal 208, Laravel host parity.
 *
 * Pins the unary JSON-RPC endpoint and session lifecycle against the same
 * lib/core dispatcher WordPress uses: initialize shape, auth methods, the
 * unary method table, assistant binding and ownership isolation.
 */
class AcpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_a_guest_gets_401(): void
    {
        $this->postJson('/api/v1/acp', $this->rpc('initialize', array('protocolVersion' => 1)))
            ->assertUnauthorized();

        $this->postJson('/api/v1/acp/prompt', array('sessionId' => 'sess_x', 'prompt' => array()))
            ->assertUnauthorized();

        $this->postJson('/api/v1/acp/permission', array())->assertUnauthorized();
    }

    public function test_initialize_returns_the_bridge_contract_shape(): void
    {
        Sanctum::actingAs($this->administrator());

        $response = $this->postJson('/api/v1/acp', $this->rpc('initialize', array('protocolVersion' => 1)));

        $response->assertOk()
            ->assertJsonPath('jsonrpc', '2.0')
            ->assertJsonPath('id', 1)
            ->assertJsonPath('result.protocolVersion', 1)
            ->assertJsonPath('result.agentInfo.name', 'nv-oos')
            ->assertJsonPath('result._meta.nvoos.bridgeVersion', 1)
            ->assertJsonPath('result.agentCapabilities.loadSession', true)
            ->assertJsonPath('result.agentCapabilities.promptCapabilities.embeddedContext', true)
            ->assertJsonPath('result.authMethods.0.id', 'nvoos-connect')
            ->assertJsonPath('result.authMethods.0.type', 'agent')
            ->assertJsonCount(1, 'result.authMethods');

        $this->assertArrayNotHasKey('images', $response->json('result.agentCapabilities.promptCapabilities'));
        $this->assertArrayNotHasKey('audio', $response->json('result.agentCapabilities.promptCapabilities'));
    }

    public function test_terminal_auth_method_is_advertised_only_when_supported(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->postJson('/api/v1/acp', $this->rpc('initialize', array(
            'protocolVersion' => 1,
            'clientCapabilities' => array('auth' => array('terminal' => true)),
        )))
            ->assertOk()
            ->assertJsonPath('result.authMethods.1.id', 'nvoos-setup')
            ->assertJsonPath('result.authMethods.1.type', 'terminal')
            ->assertJsonPath('result.authMethods.1.args.0', '--setup');
    }

    public function test_invalid_json_body_is_a_parse_error_envelope(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->call('POST', '/api/v1/acp', array(), array(), array(), array('CONTENT_TYPE' => 'application/json'), '{not json')
            ->assertOk()
            ->assertJsonPath('error.code', -32700);

        $this->postJson('/api/v1/acp', array())
            ->assertOk()
            ->assertJsonPath('error.code', -32700);
    }

    public function test_notifications_return_204(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'method' => 'session/cancel',
            'params' => array('sessionId' => 'sess_missing'),
        ))->assertNoContent();
    }

    public function test_scoped_token_without_estate_or_assistant_scope_is_refused(): void
    {
        $user = $this->administrator();
        $token = $user->createToken('oos-machine:other', array('tools:list'))->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/acp', $this->rpc('initialize', array('protocolVersion' => 1)))
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'principal_scope_required');

        $estateToken = $user->createToken('oos-machine:estate', array('estate:default'))->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->withToken($estateToken)
            ->postJson('/api/v1/acp', $this->rpc('initialize', array('protocolVersion' => 1)))
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', 1);
    }

    public function test_session_lifecycle_and_config_options(): void
    {
        Sanctum::actingAs($this->administrator());
        $first = $this->makeAssistant();
        $second = $this->makeAssistant();

        $this->postJson('/api/v1/acp', $this->rpc('initialize', array('protocolVersion' => 1)))->assertOk();

        $created = $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'session/new',
            'params' => array(
                'cwd' => '/workspace',
                'mcpServers' => array(),
                '_meta' => array('nvoos' => array(
                    'assistant_id' => (int) $first->id,
                    'title' => '<b>ACP session</b>',
                )),
            ),
        ))->assertOk();

        $sessionId = (string) $created->json('result.sessionId');
        $this->assertStringStartsWith('sess_', $sessionId);
        $created->assertJsonPath('result.configOptions.0.id', 'assistant')
            ->assertJsonPath('result.configOptions.0.currentValue', (string) $first->id)
            ->assertJsonCount(2, 'result.configOptions.0.options');

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'session/set_config_option',
            'params' => array(
                'sessionId' => $sessionId,
                'configId' => 'assistant',
                'value' => (string) $second->id,
            ),
        ))->assertOk()
            ->assertJsonPath('result.configOptions.0.currentValue', (string) $second->id);

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'session/list',
            'params' => array(),
        ))->assertOk()
            ->assertJsonPath('result.sessions.0.sessionId', $sessionId)
            ->assertJsonPath('result.sessions.0.cwd', '/workspace')
            ->assertJsonPath('result.sessions.0.title', 'ACP session');

        app(AcpSessionStoreInterface::class)->appendMessage($sessionId, array(
            'id' => 'msg_user_1',
            'role' => 'user',
            'content' => 'hello',
        ));

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'session/load',
            'params' => array('sessionId' => $sessionId),
        ))->assertOk()
            ->assertJsonPath('result.sessionId', $sessionId)
            ->assertJsonPath('result._meta.nvoos.replay.0.sessionUpdate', 'user_message_chunk')
            ->assertJsonPath('result._meta.nvoos.replay.0.content.text', 'hello');

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 6,
            'method' => 'session/resume',
            'params' => array('sessionId' => $sessionId),
        ))->assertOk()->assertJsonPath('result.sessionId', $sessionId);

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'session/cancel',
            'params' => array('sessionId' => $sessionId),
        ))->assertOk();

        $this->assertTrue(app(AcpSessionStoreInterface::class)->isCancelled($sessionId));

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 8,
            'method' => 'session/close',
            'params' => array('sessionId' => $sessionId),
        ))->assertOk();

        $this->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 9,
            'method' => 'session/delete',
            'params' => array('sessionId' => $sessionId),
        ))->assertOk();

        $this->assertNull(app(AcpSessionStoreInterface::class)->find($sessionId));
    }

    public function test_session_creation_validates_cwd_mcp_servers_and_assistant(): void
    {
        Sanctum::actingAs($this->administrator());
        $assistant = $this->makeAssistant();

        $this->postJson('/api/v1/acp', $this->rpc('session/new', array('cwd' => 'relative/path')))
            ->assertOk()
            ->assertJsonPath('error.code', -32602);

        $this->postJson('/api/v1/acp', $this->rpc('session/new', array(
            'cwd' => '/workspace',
            'mcpServers' => array(array('name' => 'fs')),
        )))
            ->assertOk()
            ->assertJsonPath('error.code', -32602);

        $this->postJson('/api/v1/acp', $this->rpc('session/new', array(
            'cwd' => '/workspace',
            '_meta' => array('nvoos' => array('assistant_id' => (int) $assistant->id)),
        )))->assertOk()->assertJsonStructure(array('result' => array('sessionId')));

        $foreign = new Assistant(array(
            'title' => 'Foreign',
            'slug' => 'foreign-'.uniqid(),
            'status' => 'publish',
            'provider' => 'openai',
            'model' => 'gpt-4.1',
        ));
        $foreign->tenant_id = 'estate-b';
        $foreign->save();

        $this->postJson('/api/v1/acp', $this->rpc('session/new', array(
            'cwd' => '/workspace',
            '_meta' => array('nvoos' => array('assistant_id' => (int) $foreign->id)),
        )))
            ->assertOk()
            ->assertJsonPath('error.code', -32002);
    }

    public function test_assistant_bound_token_pins_the_session_to_that_assistant(): void
    {
        $user = $this->administrator();
        $assistant = $this->makeAssistant();
        $other = $this->makeAssistant();
        $token = $user->createToken('oos-assistant-'.$assistant->id)->plainTextToken;

        $created = $this->withToken($token)->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'session/new',
            'params' => array('cwd' => '/workspace'),
        ))->assertOk();

        $sessionId = (string) $created->json('result.sessionId');
        $this->assertSame(
            (int) $assistant->id,
            (int) app(AcpSessionStoreInterface::class)->find($sessionId)['assistant_id']
        );

        $this->withToken($token)->postJson('/api/v1/acp', array(
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'session/new',
            'params' => array(
                'cwd' => '/workspace',
                '_meta' => array('nvoos' => array('assistant_id' => (int) $other->id)),
            ),
        ))
            ->assertOk()
            ->assertJsonPath('error.code', -32002);
    }

    public function test_sessions_are_isolated_by_principal(): void
    {
        $owner = $this->administrator();
        $other = User::factory()->admin()->create();

        Sanctum::actingAs($owner);
        $sessionId = (string) $this->postJson('/api/v1/acp', $this->rpc('session/new', array('cwd' => '/workspace')))
            ->assertOk()
            ->json('result.sessionId');

        Sanctum::actingAs($other);

        $this->postJson('/api/v1/acp', $this->rpc('session/list'))
            ->assertOk()
            ->assertJsonPath('result.sessions', array());

        $this->postJson('/api/v1/acp', $this->rpc('session/load', array('sessionId' => $sessionId)))
            ->assertOk()
            ->assertJsonPath('error.code', -32002)
            ->assertJsonPath('error.data.sessionId', $sessionId);

        $this->postJson('/api/v1/acp', $this->rpc('session/resume', array('sessionId' => $sessionId)))
            ->assertOk()
            ->assertJsonPath('error.code', -32002);
    }

    public function test_scoped_tokens_keep_their_own_session_listing(): void
    {
        $user = $this->administrator();
        $tokenA = $user->createToken('oos-machine:a', array('estate:default'))->plainTextToken;
        $tokenB = $user->createToken('oos-machine:b', array('estate:default'))->plainTextToken;

        $sessionId = (string) $this->withToken($tokenA)
            ->postJson('/api/v1/acp', $this->rpc('session/new', array('cwd' => '/workspace')))
            ->assertOk()
            ->json('result.sessionId');

        $this->withToken($tokenA)->postJson('/api/v1/acp', $this->rpc('session/list'))
            ->assertOk()
            ->assertJsonPath('result.sessions.0.sessionId', $sessionId);

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenB)->postJson('/api/v1/acp', $this->rpc('session/list'))
            ->assertOk()
            ->assertJsonPath('result.sessions', array());

        // A session-authenticated user is a different principal from a token.
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
        $this->postJson('/api/v1/acp', $this->rpc('session/list'))
            ->assertOk()
            ->assertJsonPath('result.sessions', array());
    }

    public function test_authenticate_and_logout_round_trip(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->postJson('/api/v1/acp', $this->rpc('authenticate', array('methodId' => 'nvoos-connect')))
            ->assertOk()
            ->assertExactJson(array(
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => array(),
            ));

        $this->postJson('/api/v1/acp', $this->rpc('authenticate', array('methodId' => 'nvoos-setup')))
            ->assertOk()
            ->assertJsonPath('error.code', -32602);

        $this->postJson('/api/v1/acp', $this->rpc('logout'))
            ->assertOk()
            ->assertJsonPath('result', array());
    }

    public function test_unknown_methods_and_prompt_on_the_unary_endpoint_are_rejected(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->postJson('/api/v1/acp', $this->rpc('nope/method'))
            ->assertOk()
            ->assertJsonPath('error.code', -32601);

        $this->postJson('/api/v1/acp', $this->rpc('session/prompt', array('sessionId' => 'sess_x')))
            ->assertOk()
            ->assertJsonPath('error.code', -32601);
    }

    public function test_reserved_and_deprecated_routes_answer_as_documented(): void
    {
        Sanctum::actingAs($this->administrator());

        $this->postJson('/api/v1/acp/tool-result', array())
            ->assertStatus(404)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', -32601);

        $this->getJson('/api/v1/acp/sse')
            ->assertStatus(410)
            ->assertJsonPath('code', 'acp_sse_deprecated');
    }

    private function administrator(): User
    {
        return User::factory()->admin()->create();
    }

    private function makeAssistant(string $tenant = 'default'): Assistant
    {
        $assistant = new Assistant(array(
            'title' => 'ACP Assistant',
            'slug' => 'acp-assistant-'.uniqid(),
            'status' => 'publish',
            'provider' => 'openai',
            'model' => 'gpt-4.1',
            'system_prompt' => 'Be brief.',
            'tools' => array(),
        ));

        $assistant->tenant_id = $tenant;
        $assistant->save();

        return $assistant;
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
