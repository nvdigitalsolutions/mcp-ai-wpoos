<?php

/**
 * AcpSessionProjectorReconciler unit tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.6.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Application\Acp\AcpSessionProjectorReconciler;
use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use PHPUnit\Framework\TestCase;

final class AcpSessionProjectorReconcilerTest extends TestCase
{
    private function record(string $id, int $updatedAt): array
    {
        return array(
            'session_id'   => $id,
            'principal_id' => 'wp:user:1',
            'tenant_id'    => 'site-1',
            'user_id'      => 1,
            'assistant_id' => 7,
            'cwd'          => '/work',
            'title'        => 'Title ' . $id,
            'created_at'   => 100,
            'updated_at'   => $updatedAt,
            'messages'     => array(),
            'config'       => array(),
            'cancelled'    => false,
        );
    }

    public function test_reconciles_pending_and_failed_oldest_first(): void
    {
        $store = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $reconciler = new AcpSessionProjectorReconciler($store, $projector);

        $store->create($this->record('sess_new', 200));
        $store->create($this->record('sess_old', 50));
        $store->create($this->record('sess_mid', 100));
        $store->create($this->record('sess_done', 120));
        $store->markProjectionState('sess_done', AcpProjectionStateInterface::SYNCED, 130);
        $store->markProjectionState('sess_mid', AcpProjectionStateInterface::FAILED, 130);

        $result = $reconciler->reconcile(2);

        $this->assertSame(
            array('scanned' => 2, 'synced' => 2, 'skipped' => 0, 'failed' => 0),
            $result
        );
        $this->assertCount(2, $projector->projected);
        $this->assertSame('sess_old', $projector->projected[0]['session']['session_id']);
        $this->assertSame('sess_mid', $projector->projected[1]['session']['session_id']);
        $this->assertSame(AcpProjectionStateInterface::SYNCED, $store->projectionStates['sess_old']['state']);
        $this->assertSame(AcpProjectionStateInterface::SYNCED, $store->projectionStates['sess_mid']['state']);
        $this->assertSame(AcpProjectionStateInterface::SYNCED, $store->projectionStates['sess_done']['state']);

        $remaining = $reconciler->reconcile(10);
        $this->assertSame(1, $remaining['scanned']);
        $this->assertSame('sess_new', $projector->projected[2]['session']['session_id']);
    }

    public function test_skipped_rows_are_excluded_unless_requested(): void
    {
        $store = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $reconciler = new AcpSessionProjectorReconciler($store, $projector);

        $store->create($this->record('sess_skip', 100));
        $store->markProjectionState('sess_skip', AcpProjectionStateInterface::SKIPPED, 100);

        $this->assertSame(
            array('scanned' => 0, 'synced' => 0, 'skipped' => 0, 'failed' => 0),
            $reconciler->reconcile(10)
        );

        $result = $reconciler->reconcile(10, true);
        $this->assertSame(
            array('scanned' => 1, 'synced' => 1, 'skipped' => 0, 'failed' => 0),
            $result
        );
        $this->assertSame('sess_skip', $projector->projected[0]['session']['session_id']);
    }

    public function test_skipped_projection_is_counted_as_skipped(): void
    {
        $store = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $projector->projectReturnQueue = array(AcpProjectionStateInterface::SKIPPED);
        $reconciler = new AcpSessionProjectorReconciler($store, $projector);

        $store->create($this->record('sess_skip', 100));

        $result = $reconciler->reconcile(10);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, $result['synced']);
        $this->assertSame(AcpProjectionStateInterface::SKIPPED, $store->projectionStates['sess_skip']['state']);
    }

    public function test_failure_is_isolated_marked_failed_and_reported(): void
    {
        $store = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $projector->failForSessionIds = array('sess_bad');
        $reports = array();
        $reconciler = new AcpSessionProjectorReconciler(
            $store,
            $projector,
            static function (string $sessionId, string $operation, \Throwable $error) use (&$reports): void {
                $reports[] = array($sessionId, $operation, \get_class($error));
            }
        );

        $store->create($this->record('sess_bad', 10));
        $store->create($this->record('sess_good', 20));

        $result = $reconciler->reconcile(10);

        $this->assertSame(
            array('scanned' => 2, 'synced' => 1, 'skipped' => 0, 'failed' => 1),
            $result
        );
        $this->assertSame(AcpProjectionStateInterface::FAILED, $store->projectionStates['sess_bad']['state']);
        $this->assertSame(AcpProjectionStateInterface::SYNCED, $store->projectionStates['sess_good']['state']);
        $this->assertSame(array(array('sess_bad', 'reconcile', \RuntimeException::class)), $reports);
    }

    public function test_dry_run_lists_candidates_without_writing(): void
    {
        $store = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $reconciler = new AcpSessionProjectorReconciler($store, $projector);

        $store->create($this->record('sess_b', 20));
        $store->create($this->record('sess_a', 10));

        $result = $reconciler->reconcile(10, false, true);

        $this->assertSame(2, $result['scanned']);
        $this->assertSame(0, $result['synced']);
        $this->assertSame(array('sess_a', 'sess_b'), $result['candidates']);
        $this->assertSame(array(), $projector->projected);
        $this->assertSame(AcpProjectionStateInterface::PENDING, $store->projectionStates['sess_a']['state']);
    }

    public function test_reconcile_tolerates_candidate_row_deleted_between_list_and_load(): void
    {
        $store = new InMemoryAcpSessionStore();
        $projector = new RecordingAcpSessionProjector();
        $reconciler = new AcpSessionProjectorReconciler($store, $projector);

        $store->create($this->record('sess_gone', 10));
        $store->delete('sess_gone');

        $result = $reconciler->reconcile(10);

        $this->assertSame(0, $result['scanned']);
        $this->assertSame(0, $result['failed']);
    }

    public function test_constructor_rejects_store_without_projection_state(): void
    {
        $store = new NonProjectionAcpSessionStore(new InMemoryAcpSessionStore());

        $this->expectException(\InvalidArgumentException::class);
        new AcpSessionProjectorReconciler($store, new RecordingAcpSessionProjector());
    }
}
