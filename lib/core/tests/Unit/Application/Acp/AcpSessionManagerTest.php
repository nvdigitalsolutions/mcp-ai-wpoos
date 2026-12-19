<?php

/**
 * Session lifecycle, ownership and assistant-binding tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpProtocolException;
use Nvoos\Core\Application\Acp\AcpSessionManager;
use Nvoos\Core\Domain\Entity\AcpPrincipal;
use PHPUnit\Framework\TestCase;

final class AcpSessionManagerTest extends TestCase
{
    private InMemoryAcpSessionStore $store;

    private AcpSessionManager $manager;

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
    }

    private function principal(string $id = 'wp:user:1', int $assistantId = 0, array $metadata = array()): AcpPrincipal
    {
        return new AcpPrincipal(
            id: $id,
            tenantId: 'site-1',
            userId: 1,
            assistantId: $assistantId,
            tokenType: 'bearer',
            metadata: $metadata,
        );
    }

    public function test_create_binds_principal_and_timestamps(): void
    {
        $session = $this->manager->create($this->principal(), 7, '/work', 'Test');

        $this->assertStringStartsWith('sess_', $session['session_id']);
        $this->assertSame('wp:user:1', $session['principal_id']);
        $this->assertSame('site-1', $session['tenant_id']);
        $this->assertSame(1, $session['user_id']);
        $this->assertSame(7, $session['assistant_id']);
        $this->assertSame('/work', $session['cwd']);
        $this->assertSame('Test', $session['title']);
        $this->assertFalse($session['cancelled']);
    }

    public function test_create_uses_metadata_default_assistant_when_unset(): void
    {
        $session = $this->manager->create(
            $this->principal('wp:user:2', 0, array('default_assistant_id' => 8)),
            null,
            '/work'
        );

        $this->assertSame(8, $session['assistant_id']);
    }

    public function test_create_uses_credential_assistant_binding(): void
    {
        $session = $this->manager->create($this->principal('wp:cred:9', 7), null, '/work');

        $this->assertSame(7, $session['assistant_id']);
    }

    public function test_create_records_zero_user_id_for_token_only_principals(): void
    {
        $tokenPrincipal = new AcpPrincipal(
            id: 'laravel:token:9',
            tenantId: 'site-1',
            userId: 0,
            assistantId: 0,
            tokenType: 'sanctum',
        );

        $session = $this->manager->create($tokenPrincipal, 7, '/work');

        $this->assertSame(0, $session['user_id']);
    }

    public function test_create_rejects_unknown_assistant(): void
    {
        try {
            $this->manager->create($this->principal(), 999, '/work');
            $this->fail('Expected AcpProtocolException');
        } catch (AcpProtocolException $e) {
            $this->assertSame(-32002, $e->jsonRpcCode);
            $this->assertSame(999, $e->data['assistantId']);
        }
    }

    public function test_assistant_bound_credential_cannot_select_another_assistant(): void
    {
        try {
            $this->manager->create($this->principal('wp:cred:9', 7), 8, '/work');
            $this->fail('Expected AcpProtocolException');
        } catch (AcpProtocolException $e) {
            $this->assertSame(-32002, $e->jsonRpcCode);
        }
    }

    public function test_load_is_scoped_to_principal_and_tenant(): void
    {
        $session = $this->manager->create($this->principal(), 7, '/work');
        $owner   = $this->principal();

        $this->assertSame($session['session_id'], $this->manager->load($owner, $session['session_id'])['session_id']);

        try {
            $this->manager->load($this->principal('wp:user:2'), $session['session_id']);
            $this->fail('Expected AcpProtocolException');
        } catch (AcpProtocolException $e) {
            $this->assertSame(-32002, $e->jsonRpcCode);
            $this->assertSame('Resource not found', $e->getMessage());
            $this->assertSame($session['session_id'], $e->data['sessionId']);
        }

        $otherTenant = new AcpPrincipal(id: 'wp:user:1', tenantId: 'site-2', userId: 1);

        $this->expectException(AcpProtocolException::class);
        $this->manager->load($otherTenant, $session['session_id']);
    }

    public function test_list_returns_only_owned_sessions_and_paginates(): void
    {
        $owner = $this->principal();
        $first = $this->manager->create($owner, 7, '/work');
        $this->store->update($first['session_id'], array('updated_at' => 100));

        $second = $this->manager->create($owner, 7, '/work');
        $this->store->update($second['session_id'], array('updated_at' => 200));

        $this->manager->create($this->principal('wp:user:2'), 7, '/work');

        $page = $this->manager->list($owner, null, null, 1);

        $this->assertCount(1, $page['sessions']);
        $this->assertSame($second['session_id'], $page['sessions'][0]['session_id']);
        $this->assertSame('1', $page['nextCursor']);
    }

    public function test_delete_is_idempotent_and_never_deletes_foreign_sessions(): void
    {
        $session = $this->manager->create($this->principal(), 7, '/work');

        $this->manager->delete($this->principal('wp:user:2'), $session['session_id']);
        $this->assertNotNull($this->store->find($session['session_id']));

        $this->manager->delete($this->principal(), $session['session_id']);
        $this->assertNull($this->store->find($session['session_id']));

        $this->manager->delete($this->principal(), 'sess_missing');
        $this->manager->delete($this->principal(), $session['session_id']);
    }

    public function test_cancel_close_and_resume_manage_cancel_flag(): void
    {
        $owner   = $this->principal();
        $session = $this->manager->create($owner, 7, '/work');

        $this->manager->cancel($owner, $session['session_id']);
        $this->assertTrue($this->manager->isCancelled($session['session_id']));

        $resumed = $this->manager->resume($owner, $session['session_id']);
        $this->assertFalse($this->manager->isCancelled($session['session_id']));
        $this->assertSame($session['session_id'], $resumed['session_id']);

        $this->manager->close($owner, $session['session_id']);
        $this->assertTrue($this->manager->isCancelled($session['session_id']));
    }

    public function test_remembered_permission_decisions_are_session_and_tool_scoped(): void
    {
        $owner   = $this->principal();
        $session = $this->manager->create($owner, 7, '/work');
        $id      = $session['session_id'];

        $this->assertNull($this->manager->rememberedDecision($id, 'send_email'));

        $this->manager->rememberDecision($id, 'send_email', 'allow');
        $this->assertSame('allow', $this->manager->rememberedDecision($id, 'send_email'));
        $this->assertNull($this->manager->rememberedDecision($id, 'delete_post'));

        $this->manager->rememberDecision($id, 'send_email', 'bogus');
        $this->assertSame('allow', $this->manager->rememberedDecision($id, 'send_email'));
    }

    public function test_config_options_listed_only_with_multiple_accessible_assistants(): void
    {
        $session = $this->manager->create($this->principal(), 7, '/work');
        $options = $this->manager->configOptions($session);

        $this->assertCount(1, $options);
        $this->assertSame('assistant', $options[0]['id']);
        $this->assertSame('7', $options[0]['currentValue']);
        $this->assertCount(2, $options[0]['options']);

        $single = new AcpSessionManager(
            $this->store,
            new FakeAssistantDirectory(array(7 => array('name' => 'Writer')))
        );
        $sessionSingle = $single->create($this->principal(), 7, '/work');

        $this->assertSame(array(), $single->configOptions($sessionSingle));
    }

    public function test_set_assistant_updates_session(): void
    {
        $owner   = $this->principal();
        $session = $this->manager->create($owner, 7, '/work');

        $updated = $this->manager->setAssistant($owner, $session['session_id'], 8);

        $this->assertSame(8, $updated['assistant_id']);

        $this->expectException(AcpProtocolException::class);
        $this->manager->setAssistant($owner, $session['session_id'], 999);
    }
}
