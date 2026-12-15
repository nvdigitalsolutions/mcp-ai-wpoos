<?php
/**
 * Cache-backed ACP session store tests.
 *
 * @package Nvoos\Laravel\Tests
 * @since   1.2.36
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Illuminate\Support\Facades\Cache;
use Nvoos\Laravel\Adapter\CacheAcpSessionStore;

final class AcpSessionStoreTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Cache::flush();
	}

	public function test_create_and_find_round_trip(): void {
		$store  = new CacheAcpSessionStore();
		$record = $store->create(
			array(
				'session_id'   => 'sess_one',
				'principal_id' => 'laravel:user:1',
				'tenant_id'    => 'default',
				'assistant_id' => 7,
				'cwd'          => '/workspace',
				'title'        => 'Test session',
				'updated_at'   => 100,
			)
		);

		$this->assertSame( 'sess_one', $record['session_id'] );
		$this->assertSame( array(), $record['messages'] );

		$found = $store->find( 'sess_one' );
		$this->assertIsArray( $found );
		$this->assertSame( 7, $found['assistant_id'] );
		$this->assertSame( '/workspace', $found['cwd'] );
	}

	public function test_update_patches_and_stamps_updated_at(): void {
		$store = new CacheAcpSessionStore();
		$store->create(
			array(
				'session_id'   => 'sess_two',
				'principal_id' => 'laravel:user:1',
				'tenant_id'    => 'default',
				'updated_at'   => 10,
				'config'       => array(),
			)
		);

		$updated = $store->update( 'sess_two', array( 'title' => 'Renamed' ) );

		$this->assertIsArray( $updated );
		$this->assertSame( 'Renamed', $updated['title'] );
		$this->assertGreaterThan( 10, $updated['updated_at'] );
		$this->assertNull( $store->update( 'missing', array( 'title' => 'x' ) ) );
	}

	public function test_list_is_newest_first_and_pages_with_cursor(): void {
		$store = new CacheAcpSessionStore();

		foreach ( array( 'a' => 10, 'b' => 30, 'c' => 20 ) as $name => $updated ) {
			$store->create(
				array(
					'session_id'   => 'sess_' . $name,
					'principal_id' => 'laravel:user:1',
					'tenant_id'    => 'default',
					'cwd'          => 'a' === $name ? '/one' : '/workspace',
					'updated_at'   => $updated,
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
		$store = new CacheAcpSessionStore();
		$store->create(
			array(
				'session_id'   => 'sess_owner',
				'principal_id' => 'laravel:user:1',
				'tenant_id'    => 'default',
				'updated_at'   => 10,
			)
		);

		$this->assertSame( array(), $store->listForPrincipal( 'laravel:user:2', 'default' )['sessions'] );
		$this->assertSame( array(), $store->listForPrincipal( 'laravel:user:1', 'estate-b' )['sessions'] );
	}

	public function test_history_caps_and_cancel_flag_round_trip(): void {
		$store = new CacheAcpSessionStore();
		$store->create(
			array(
				'session_id'   => 'sess_hist',
				'principal_id' => 'laravel:user:1',
				'tenant_id'    => 'default',
				'updated_at'   => 10,
			)
		);

		for ( $i = 0; $i < 5; $i++ ) {
			$store->appendMessage( 'sess_hist', array( 'role' => 'user', 'content' => 'm' . $i ), 3 );
		}

		$history = $store->getHistory( 'sess_hist' );
		$this->assertCount( 3, $history );
		$this->assertSame( 'm2', $history[0]['content'] );
		$this->assertSame( 'm4', $history[2]['content'] );

		$this->assertFalse( $store->isCancelled( 'sess_hist' ) );
		$store->setCancel( 'sess_hist' );
		$this->assertTrue( $store->isCancelled( 'sess_hist' ) );
		$store->setCancel( 'sess_hist', false );
		$this->assertFalse( $store->isCancelled( 'sess_hist' ) );
	}

	public function test_delete_removes_session_history_and_index_entry(): void {
		$store = new CacheAcpSessionStore();
		$store->create(
			array(
				'session_id'   => 'sess_del',
				'principal_id' => 'laravel:user:1',
				'tenant_id'    => 'default',
				'updated_at'   => 10,
			)
		);
		$store->appendMessage( 'sess_del', array( 'role' => 'user', 'content' => 'hi' ) );
		$store->setCancel( 'sess_del' );

		$store->delete( 'sess_del' );

		$this->assertNull( $store->find( 'sess_del' ) );
		$this->assertSame( array(), $store->getHistory( 'sess_del' ) );
		$this->assertFalse( $store->isCancelled( 'sess_del' ) );
		$this->assertSame( array(), $store->listForPrincipal( 'laravel:user:1', 'default' )['sessions'] );
	}
}
