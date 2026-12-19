<?php

/**
 * ProjectingAcpSessionStore unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\ProjectingAcpSessionStore;
use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use PHPUnit\Framework\TestCase;

final class ProjectingAcpSessionStoreTest extends TestCase
{
    private function sessionRecord(string $id = 'sess_one', string $title = 'Test'): array
    {
        return array(
            'session_id'   => $id,
            'principal_id' => 'wp:user:1',
            'tenant_id'    => 'site-1',
            'user_id'      => 1,
            'assistant_id' => 7,
            'cwd'          => '/work',
            'title'        => $title,
            'created_at'   => 100,
            'updated_at'   => 100,
            'messages'     => array(),
            'config'       => array(),
            'cancelled'    => false,
        );
    }

    public function test_pass_through_without_projector(): void
    {
        $store = new ProjectingAcpSessionStore(new InMemoryAcpSessionStore());

        $created = $store->create($this->sessionRecord());
        $this->assertSame('sess_one', $created['session_id']);

        $updated = $store->update('sess_one', array('title' => 'Renamed'));
        $this->assertSame('Renamed', $updated['title']);

        $store->appendMessage('sess_one', array('role' => 'user', 'content' => 'hello'));
        $this->assertCount(1, $store->getHistory('sess_one'));

        $page = $store->listForPrincipal('wp:user:1', 'site-1');
        $this->assertCount(1, $page['sessions']);

        $store->setCancel('sess_one');
        $this->assertTrue($store->isCancelled('sess_one'));

        $store->delete('sess_one');
        $this->assertNull($store->find('sess_one'));
    }

    public function test_create_projects_and_marks_synced(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $store = new ProjectingAcpSessionStore($inner, $projector);

        $record = $store->create($this->sessionRecord());

        $this->assertSame('sess_one', $record['session_id']);
        $this->assertCount(1, $projector->projected);
        $this->assertSame('sess_one', $projector->projected[0]['session']['session_id']);
        $this->assertSame(array(), $projector->projected[0]['history']);
        $this->assertSame(AcpProjectionStateInterface::SYNCED, $inner->projectionStates['sess_one']['state']);
    }

    public function test_update_and_append_project_with_history(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $store = new ProjectingAcpSessionStore($inner, $projector);

        $store->create($this->sessionRecord());
        $store->update('sess_one', array('title' => 'Renamed'));
        $this->assertCount(2, $projector->projected);
        $this->assertSame('Renamed', $projector->projected[1]['session']['title']);

        $store->appendMessage('sess_one', array('id' => 'm1', 'role' => 'user', 'content' => 'hi'));
        $this->assertCount(3, $projector->projected);
        $this->assertCount(1, $projector->projected[2]['history']);
        $this->assertSame('hi', $projector->projected[2]['history'][0]['content']);
    }

    public function test_update_missing_row_does_not_project(): void
    {
        $projector = new RecordingAcpSessionProjector();
        $store = new ProjectingAcpSessionStore(new InMemoryAcpSessionStore(), $projector);

        $this->assertNull($store->update('sess_missing', array('title' => 'x')));
        $this->assertSame(array(), $projector->projected);
    }

    public function test_skipped_result_is_recorded(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $projector->projectReturnQueue = array(AcpProjectionStateInterface::SKIPPED);
        $store = new ProjectingAcpSessionStore($inner, $projector);

        $store->create($this->sessionRecord());

        $this->assertSame(AcpProjectionStateInterface::SKIPPED, $inner->projectionStates['sess_one']['state']);
    }

    public function test_failure_marks_failed_reports_content_free_and_never_throws(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $projector->projectError = new \RuntimeException('projection exploded');
        $reports = array();
        $store = new ProjectingAcpSessionStore(
            $inner,
            $projector,
            static function (string $sessionId, string $operation, \Throwable $error) use (&$reports): void {
                $reports[] = array($sessionId, $operation, \get_class($error));
            }
        );

        $record = $store->create($this->sessionRecord());
        $this->assertSame('sess_one', $record['session_id']);
        $this->assertSame(AcpProjectionStateInterface::FAILED, $inner->projectionStates['sess_one']['state']);
        $this->assertSame(array(array('sess_one', 'create', \RuntimeException::class)), $reports);

        $store->appendMessage('sess_one', array('id' => 'm1', 'role' => 'user', 'content' => 'hi'));
        $this->assertCount(2, $reports);
        $this->assertSame('append', $reports[1][1]);
        $this->assertSame('hi', $inner->history['sess_one'][0]['content']);
    }

    public function test_reporter_failure_is_swallowed(): void
    {
        $projector = new RecordingAcpSessionProjector();
        $projector->projectError = new \RuntimeException('boom');
        $store = new ProjectingAcpSessionStore(
            new InMemoryAcpSessionStore(),
            $projector,
            static function (): void {
                throw new \LogicException('reporter broken');
            }
        );

        $record = $store->create($this->sessionRecord());
        $this->assertSame('sess_one', $record['session_id']);
    }

    public function test_delete_snapshots_then_forgets(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $store = new ProjectingAcpSessionStore($inner, $projector);

        $store->create($this->sessionRecord());
        $store->delete('sess_one');

        $this->assertNull($inner->find('sess_one'));
        $this->assertCount(1, $projector->forgotten);
        $this->assertSame('sess_one', $projector->forgotten[0]['sessionId']);
        $this->assertSame('Test', $projector->forgotten[0]['session']['title']);
    }

    public function test_delete_forget_failure_is_reported_and_primary_still_deleted(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $projector->forgetError = new \RuntimeException('forget failed');
        $reports = array();
        $store = new ProjectingAcpSessionStore(
            $inner,
            $projector,
            static function (string $sessionId, string $operation, \Throwable $error) use (&$reports): void {
                $reports[] = array($sessionId, $operation, \get_class($error));
            }
        );

        $store->create($this->sessionRecord());
        $store->delete('sess_one');

        $this->assertNull($inner->find('sess_one'));
        $this->assertSame(array(array('sess_one', 'delete', \RuntimeException::class)), $reports);
    }

    public function test_delete_unknown_session_still_calls_forget_with_empty_snapshot(): void
    {
        $projector = new RecordingAcpSessionProjector();
        $store = new ProjectingAcpSessionStore(new InMemoryAcpSessionStore(), $projector);

        $store->delete('sess_missing');

        $this->assertCount(1, $projector->forgotten);
        $this->assertSame(array(), $projector->forgotten[0]['session']);
    }

    public function test_projection_state_methods_delegate_to_inner(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $store = new ProjectingAcpSessionStore($inner, new RecordingAcpSessionProjector());

        $store->create($this->sessionRecord());
        $store->markProjectionState('sess_one', AcpProjectionStateInterface::FAILED, 123);

        $this->assertSame(AcpProjectionStateInterface::FAILED, $inner->projectionStates['sess_one']['state']);
        $this->assertSame(123, $inner->projectionStates['sess_one']['at']);

        $rows = $store->listUnprojected(10);
        $this->assertCount(1, $rows);
        $this->assertSame('sess_one', $rows[0]['session_id']);
    }

    public function test_store_without_projection_state_still_projects(): void
    {
        $inner = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $store = new ProjectingAcpSessionStore(new NonProjectionAcpSessionStore($inner), $projector);

        $record = $store->create($this->sessionRecord());

        $this->assertSame('sess_one', $record['session_id']);
        $this->assertCount(1, $projector->projected);
        $this->assertSame(array(), $store->listUnprojected(10));
        $store->markProjectionState('sess_one', AcpProjectionStateInterface::SYNCED, 1);
    }
}
