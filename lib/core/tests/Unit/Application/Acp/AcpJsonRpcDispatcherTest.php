<?php

/**
 * Dispatcher envelope validation, method routing and error-shape tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpConnectionContext;
use Nvoos\Core\Application\Acp\AcpJsonRpcDispatcher;
use Nvoos\Core\Application\Acp\AcpSessionManager;
use Nvoos\Core\Domain\Entity\AcpPrincipal;
use PHPUnit\Framework\TestCase;

final class AcpJsonRpcDispatcherTest extends TestCase
{
    private InMemoryAcpSessionStore $store;

    private AcpSessionManager $manager;

    private AcpJsonRpcDispatcher $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store   = new InMemoryAcpSessionStore();
        $this->manager = new AcpSessionManager(
            $this->store,
            new FakeAssistantDirectory(array(
                7 => array('name' => 'Writer'),
                8 => array('name' => 'Editor'),
            ))
        );
        $this->dispatcher = new AcpJsonRpcDispatcher($this->manager);
    }

    private function principal(string $id = 'wp:user:1'): AcpPrincipal
    {
        return new AcpPrincipal(id: $id, tenantId: 'site-1', userId: 1);
    }

    private function context(bool $initialized = true, ?AcpPrincipal $principal = null): AcpConnectionContext
    {
        return new AcpConnectionContext($principal ?? $this->principal(), array(), array(), $initialized);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function call(string $method, array $params = array(), ?AcpConnectionContext $context = null, int $id = 1): array
    {
        $response = $this->dispatcher->dispatch(
            array(
                'jsonrpc' => '2.0',
                'id'      => $id,
                'method'  => $method,
                'params'  => $params,
            ),
            $context ?? $this->context()
        );

        $this->assertIsArray($response);

        return $response;
    }

    public function test_initialize_returns_protocol_and_auth_methods(): void
    {
        $response = $this->call('initialize', array(
            'protocolVersion'    => 1,
            'clientCapabilities' => array('auth' => array('terminal' => true)),
            'clientInfo'         => array('name' => 'test'),
        ), $this->context(false));

        $this->assertSame(1, $response['result']['protocolVersion']);
        $this->assertCount(2, $response['result']['authMethods']);
        $this->assertSame('nvoos-connect', $response['result']['authMethods'][0]['id']);
        $this->assertSame('nvoos-setup', $response['result']['authMethods'][1]['id']);
        $this->assertSame(1, $response['result']['_meta']['nvoos']['bridgeVersion']);
    }

    public function test_pre_initialize_methods_are_rejected(): void
    {
        $response = $this->call('session/new', array('cwd' => '/work'), $this->context(false));

        $this->assertSame(-32600, $response['error']['code']);
    }

    public function test_invalid_envelope_and_batch_are_rejected(): void
    {
        $badVersion = $this->dispatcher->dispatch(
            array('jsonrpc' => '1.0', 'id' => 1, 'method' => 'initialize'),
            $this->context()
        );
        $this->assertSame(-32600, $badVersion['error']['code']);

        $batch = $this->dispatcher->dispatch(
            array(array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize')),
            $this->context()
        );
        $this->assertSame(-32600, $batch['error']['code']);

        $badParams = $this->dispatcher->dispatch(
            array('jsonrpc' => '2.0', 'id' => 2, 'method' => 'initialize', 'params' => 'nope'),
            $this->context()
        );
        $this->assertSame(-32602, $badParams['error']['code']);
    }

    public function test_unknown_method_returns_method_not_found(): void
    {
        $response = $this->call('nope/nope');

        $this->assertSame(-32601, $response['error']['code']);
    }

    public function test_prompt_methods_are_not_accepted_on_unary_endpoint(): void
    {
        $this->assertSame(-32601, $this->call('session/prompt', array('sessionId' => 's'))['error']['code']);
        $this->assertSame(-32601, $this->call('sessions/prompt', array('sessionId' => 's'))['error']['code']);
    }

    public function test_authenticate_supports_connect_and_rejects_unknown(): void
    {
        $ok = $this->call('authenticate', array('methodId' => 'nvoos-connect'));
        $this->assertInstanceOf(\stdClass::class, $ok['result']);

        $this->assertSame(-32602, $this->call('authenticate', array('methodId' => 'nvoos-setup'))['error']['code']);
        $this->assertSame(-32602, $this->call('authenticate', array('methodId' => 'other'))['error']['code']);
    }

    public function test_logout_returns_empty_object(): void
    {
        $response = $this->call('logout');

        $this->assertInstanceOf(\stdClass::class, $response['result']);
    }

    public function test_session_new_validates_cwd_and_mcp_servers(): void
    {
        $this->assertSame(-32602, $this->call('session/new', array())['error']['code']);
        $this->assertSame(-32602, $this->call('session/new', array('cwd' => 'relative/path'))['error']['code']);
        $this->assertSame(-32602, $this->call('session/new', array(
            'cwd'        => '/work',
            'mcpServers' => array(array('name' => 'x')),
        ))['error']['code']);

        $ok = $this->call('session/new', array('cwd' => 'C:\\work'));
        $this->assertStringStartsWith('sess_', $ok['result']['sessionId']);
    }

    public function test_session_new_binds_assistant_from_meta_and_returns_config_options(): void
    {
        $response = $this->call('session/new', array(
            'cwd'   => '/work',
            'title' => 'ignored',
            '_meta' => array(
                'nvoos' => array(
                    'assistant_id' => 7,
                    'title'        => '<b>My session</b>',
                ),
            ),
        ));

        $sessionId = $response['result']['sessionId'];
        $session   = $this->store->find($sessionId);

        $this->assertSame(7, $session['assistant_id']);
        $this->assertSame('My session', $session['title']);
        $this->assertSame('assistant', $response['result']['configOptions'][0]['id']);
        $this->assertSame('7', $response['result']['configOptions'][0]['currentValue']);
    }

    public function test_session_new_rejects_invalid_meta_assistant(): void
    {
        $response = $this->call('session/new', array(
            'cwd'   => '/work',
            '_meta' => array('nvoos' => array('assistant_id' => 'seven')),
        ));

        $this->assertSame(-32602, $response['error']['code']);
    }

    public function test_session_new_rejects_foreign_assistant(): void
    {
        $response = $this->call('session/new', array(
            'cwd'   => '/work',
            '_meta' => array('nvoos' => array('assistant_id' => 999)),
        ));

        $this->assertSame(-32002, $response['error']['code']);
    }

    public function test_session_lifecycle_list_load_set_config_resume_close_delete(): void
    {
        $created = $this->call('session/new', array(
            'cwd'   => '/work',
            '_meta' => array('nvoos' => array('assistant_id' => 7)),
        ));
        $sessionId = $created['result']['sessionId'];
        $session   = $this->store->find($sessionId);

        $this->manager->appendMessage($session, array('id' => 'msg_u1', 'role' => 'user', 'content' => 'Hello'));
        $this->manager->appendMessage($session, array('id' => 'msg_a1', 'role' => 'assistant', 'content' => 'Hi there'));

        $list = $this->call('session/list', array('cwd' => '/work'));
        $this->assertCount(1, $list['result']['sessions']);
        $this->assertSame($sessionId, $list['result']['sessions'][0]['sessionId']);
        $this->assertSame('/work', $list['result']['sessions'][0]['cwd']);

        $load = $this->call('session/load', array('sessionId' => $sessionId));
        $this->assertSame($sessionId, $load['result']['sessionId']);
        $replay = $load['result']['_meta']['nvoos']['replay'];
        $this->assertCount(2, $replay);
        $this->assertSame('user_message_chunk', $replay[0]['sessionUpdate']);
        $this->assertSame('agent_message_chunk', $replay[1]['sessionUpdate']);
        $this->assertSame('msg_u1', $replay[0]['messageId']);

        $set = $this->call('session/set_config_option', array(
            'sessionId' => $sessionId,
            'configId'  => 'assistant',
            'value'     => '8',
        ));
        $this->assertSame('8', $set['result']['configOptions'][0]['currentValue']);

        $badConfig = $this->call('session/set_config_option', array(
            'sessionId' => $sessionId,
            'configId'  => 'model',
            'value'     => 'x',
        ));
        $this->assertSame(-32602, $badConfig['error']['code']);

        $resume = $this->call('session/resume', array('sessionId' => $sessionId));
        $this->assertSame($sessionId, $resume['result']['sessionId']);

        $close = $this->call('session/close', array('sessionId' => $sessionId));
        $this->assertInstanceOf(\stdClass::class, $close['result']);

        $delete = $this->call('session/delete', array('sessionId' => $sessionId));
        $this->assertInstanceOf(\stdClass::class, $delete['result']);
        $this->assertNull($this->store->find($sessionId));

        // Deleting again is idempotent.
        $again = $this->call('session/delete', array('sessionId' => $sessionId));
        $this->assertInstanceOf(\stdClass::class, $again['result']);
    }

    public function test_foreign_or_unknown_session_answers_resource_not_found(): void
    {
        $created   = $this->call('session/new', array('cwd' => '/work'));
        $sessionId = $created['result']['sessionId'];

        $foreign = $this->call(
            'session/load',
            array('sessionId' => $sessionId),
            $this->context(true, $this->principal('wp:user:2'))
        );

        $this->assertSame(-32002, $foreign['error']['code']);
        $this->assertSame('Resource not found', $foreign['error']['message']);
        $this->assertSame($sessionId, $foreign['error']['data']['sessionId']);

        $missing = $this->call('session/load', array('sessionId' => 'sess_missing'));
        $this->assertSame(-32002, $missing['error']['code']);
    }

    public function test_session_cancel_is_a_working_notification(): void
    {
        $created   = $this->call('session/new', array('cwd' => '/work'));
        $sessionId = $created['result']['sessionId'];

        $response = $this->dispatcher->dispatch(
            array(
                'jsonrpc' => '2.0',
                'method'  => 'session/cancel',
                'params'  => array('sessionId' => $sessionId),
            ),
            $this->context()
        );

        $this->assertNull($response);
        $this->assertTrue($this->manager->isCancelled($sessionId));

        // Invalid notifications never produce a response either.
        $bad = $this->dispatcher->dispatch(
            array('jsonrpc' => '2.0', 'method' => 'does/not/exist'),
            $this->context()
        );
        $this->assertNull($bad);
    }

    public function test_list_limit_is_validated_and_clamped(): void
    {
        $this->assertSame(-32602, $this->call('session/list', array('limit' => 'ten'))['error']['code']);

        $ok = $this->call('session/list', array('limit' => 500));
        $this->assertSame(array(), $ok['result']['sessions']);
    }
}
