<?php
/**
 * Database-backed ACP session store tests (Proposal 209).
 *
 * @package Nvoos\Laravel\Tests
 * @since   1.8.1
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Laravel\Adapter\DatabaseAcpSessionStore;

final class DatabaseAcpSessionStoreTest extends TestCase {

	use RefreshDatabase;

	protected function setUp(): void {
		parent::setUp();
		Cache::flush();
	}

	/**
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private function sessionRecord( array $overrides = array() ): array {
		return array_merge(
			array(
				'session_id'   => 'sess_db_one',
				'principal_id' => 'laravel:user:1',
				'tenant_id'    => 'default',
				'user_id'      => 1,
				'assistant_id' => 7,
				'cwd'          => '/workspace',
				'title'        => 'Database session',
				'created_at'   => time(),
				'updated_at'   => time(),
				'config'       => array(),
			),
			$overrides
		);
	}

	public function test_create_and_find_round_trip(): void {
		$store  = new DatabaseAcpSessionStore();
		$record = $store->create( $this->sessionRecord() );

		$this->assertSame( 'sess_db_one', $record['session_id'] );
		$this->assertSame( array(), $record['messages'] );

		$found = $store->find( 'sess_db_one' );
		$this->assertIsArray( $found );
		$this->assertSame( 7, $found['assistant_id'] );
		$this->assertSame( '/workspace', $found['cwd'] );
		$this->assertSame( 'Database session', $found['title'] );
		$this->assertSame( 1, $found['user_id'] );

		$row = DB::table( DatabaseAcpSessionStore::TABLE )->where( 'session_id', 'sess_db_one' )->first();
		$this->assertNotNull( $row );
		$this->assertSame( AcpProjectionStateInterface::PENDING, $row->projection_state );
		$this->assertSame( 0, (int) $row->projected_at );
	}

	public function test_update_patches_and_resets_projection_state(): void {
		$store   = new DatabaseAcpSessionStore();
		$initial = time() - 100;
		$store->create( $this->sessionRecord( array( 'updated_at' => $initial ) ) );
		$store->markProjectionState( 'sess_db_one', AcpProjectionStateInterface::SYNCED, 555 );

		$updated = $store->update( 'sess_db_one', array( 'title' => 'Renamed' ) );

		$this->assertIsArray( $updated );
		$this->assertSame( 'Renamed', $updated['title'] );
		$this->assertGreaterThan( $initial, $updated['updated_at'] );
		$this->assertNull( $store->update( 'missing', array( 'title' => 'x' ) ) );

		$row = DB::table( DatabaseAcpSessionStore::TABLE )->where( 'session_id', 'sess_db_one' )->first();
		$this->assertSame( AcpProjectionStateInterface::PENDING, $row->projection_state );
		$this->assertSame( 0, (int) $row->projected_at );
	}

	public function test_append_message_caps_history_and_resets_projection_state(): void {
		$store = new DatabaseAcpSessionStore();
		$store->create( $this->sessionRecord() );
		$store->markProjectionState( 'sess_db_one', AcpProjectionStateInterface::SYNCED, 555 );

		for ( $i = 0; $i < 5; $i++ ) {
			$store->appendMessage(
				'sess_db_one',
				array(
					'role' => 'user',
					'content' => 'm' . $i,
				),
				3
			);
		}

		$history = $store->getHistory( 'sess_db_one' );
		$this->assertCount( 3, $history );
		$this->assertSame( 'm2', $history[0]['content'] );
		$this->assertSame( 'm4', $history[2]['content'] );

		$row = DB::table( DatabaseAcpSessionStore::TABLE )->where( 'session_id', 'sess_db_one' )->first();
		$this->assertSame( AcpProjectionStateInterface::PENDING, $row->projection_state );
		$this->assertSame( 0, (int) $row->projected_at );
	}

	public function test_list_is_newest_first_pages_and_filters_by_cwd(): void {
		$store = new DatabaseAcpSessionStore();
		$base  = time();

		foreach ( array( 'a' => 30, 'b' => 10, 'c' => 20 ) as $name => $ago ) {
			$store->create(
				$this->sessionRecord(
					array(
						'session_id'   => 'sess_' . $name,
						'cwd'          => 'a' === $name ? '/one' : '/workspace',
						'updated_at'   => $base - $ago,
					)
				)
			);
		}

		$page = $store->listForPrincipal( 'laravel:user:1', 'default', null, null, 2 );

		$this->assertCount( 2, $page['sessions'] );
		$this->assertSame( 'sess_b', $page['sessions'][0]['session_id'] );
		$this->assertSame( 'sess_c', $page['sessions'][1]['session_id'] );
		$this->assertSame( '2', $page['nextCursor'] );

		$next = $store->listForPrincipal( 'laravel:user:1', 'default', null, $page['nextCursor'], 2 );
		$this->assertCount( 1, $next['sessions'] );
		$this->assertSame( 'sess_a', $next['sessions'][0]['session_id'] );
		$this->assertArrayNotHasKey( 'nextCursor', $next );

		$filtered = $store->listForPrincipal( 'laravel:user:1', 'default', '/workspace', null, 50 );
		$this->assertCount( 2, $filtered['sessions'] );
	}

	public function test_list_is_isolated_by_principal_and_tenant(): void {
		$store = new DatabaseAcpSessionStore();
		$store->create( $this->sessionRecord() );

		$this->assertSame( array(), $store->listForPrincipal( 'laravel:user:2', 'default' )['sessions'] );
		$this->assertSame( array(), $store->listForPrincipal( 'laravel:user:1', 'estate-b' )['sessions'] );
	}

	public function test_expired_sessions_are_removed_lazily_and_excluded_from_list(): void {
		$store = new DatabaseAcpSessionStore();
		$store->create( $this->sessionRecord( array( 'updated_at' => time() - ( 40 * 86400 ) ) ) );

		$this->assertSame( array(), $store->listForPrincipal( 'laravel:user:1', 'default' )['sessions'] );
		$this->assertNull( $store->find( 'sess_db_one' ) );
		$this->assertSame(
			0,
			DB::table( DatabaseAcpSessionStore::TABLE )->where( 'session_id', 'sess_db_one' )->count()
		);
	}

	public function test_delete_removes_row_history_and_cancel_flag(): void {
		$store = new DatabaseAcpSessionStore();
		$store->create( $this->sessionRecord() );
		$store->appendMessage( 'sess_db_one', array( 'role' => 'user', 'content' => 'hi' ) );
		$store->setCancel( 'sess_db_one' );

		$this->assertTrue( $store->isCancelled( 'sess_db_one' ) );

		$store->delete( 'sess_db_one' );

		$this->assertNull( $store->find( 'sess_db_one' ) );
		$this->assertSame( array(), $store->getHistory( 'sess_db_one' ) );
		$this->assertFalse( $store->isCancelled( 'sess_db_one' ) );
	}

	public function test_projection_state_mark_and_list_unprojected(): void {
		$store = new DatabaseAcpSessionStore();
		$now   = time();

		$store->create( $this->sessionRecord( array( 'session_id' => 'sess_new', 'updated_at' => $now - 10 ) ) );
		$store->create( $this->sessionRecord( array( 'session_id' => 'sess_old', 'updated_at' => $now - 200 ) ) );
		$store->create( $this->sessionRecord( array( 'session_id' => 'sess_skip', 'updated_at' => $now - 300 ) ) );
		$store->create( $this->sessionRecord( array( 'session_id' => 'sess_synced', 'updated_at' => $now - 400 ) ) );

		$store->markProjectionState( 'sess_new', AcpProjectionStateInterface::FAILED, $now );
		$store->markProjectionState( 'sess_skip', AcpProjectionStateInterface::SKIPPED, $now );
		$store->markProjectionState( 'sess_synced', AcpProjectionStateInterface::SYNCED, $now );
		$store->markProjectionState( 'sess_synced', 'bogus', $now );

		$rows = $store->listUnprojected( 10 );
		$this->assertSame( array( 'sess_old', 'sess_new' ), array_column( $rows, 'session_id' ) );
		$this->assertSame( AcpProjectionStateInterface::PENDING, $rows[0]['projection_state'] );
		$this->assertSame( AcpProjectionStateInterface::FAILED, $rows[1]['projection_state'] );

		$limited = $store->listUnprojected( 1 );
		$this->assertCount( 1, $limited );
		$this->assertSame( 'sess_old', $limited[0]['session_id'] );

		$withSkipped = $store->listUnprojected( 10, true );
		$this->assertSame( array( 'sess_skip', 'sess_old', 'sess_new' ), array_column( $withSkipped, 'session_id' ) );

		$synced = $store->find( 'sess_synced' );
		$this->assertSame( 'Database session', $synced['title'] );
		$row = DB::table( DatabaseAcpSessionStore::TABLE )->where( 'session_id', 'sess_synced' )->first();
		$this->assertSame( AcpProjectionStateInterface::SYNCED, $row->projection_state );
	}

	public function test_tenant_resolver_scopes_reads_and_writes(): void {
		$unscoped = new DatabaseAcpSessionStore();
		$unscoped->create( $this->sessionRecord( array( 'session_id' => 'sess_other', 'tenant_id' => 'estate-b' ) ) );

		$estateA = new DatabaseAcpSessionStore(
			2592000,
			static function (): string {
				return 'estate-a';
			}
		);

		$this->assertNull( $estateA->find( 'sess_other' ) );
		$this->assertSame( array(), $estateA->listForPrincipal( 'laravel:user:1', 'estate-a' )['sessions'] );

		// A write is pinned to the current estate regardless of the passed tenant.
		$created = $estateA->create( $this->sessionRecord( array( 'session_id' => 'sess_pinned', 'tenant_id' => 'estate-b' ) ) );
		$this->assertSame( 'estate-a', $created['tenant_id'] );
		$this->assertNotSame( null, $estateA->find( 'sess_pinned' ) );
		$this->assertSame( array( 'sess_pinned' ), array_column( $estateA->listForPrincipal( 'laravel:user:1', 'estate-a' )['sessions'], 'session_id' ) );

		$rows = $estateA->listUnprojected( 10 );
		$this->assertSame( array( 'sess_pinned' ), array_column( $rows, 'session_id' ) );
	}
}
