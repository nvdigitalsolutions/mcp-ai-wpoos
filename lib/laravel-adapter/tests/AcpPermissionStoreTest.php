<?php
/**
 * Cache-backed ACP permission store tests.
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
use Nvoos\Laravel\Adapter\CacheAcpPermissionStore;

final class AcpPermissionStoreTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Cache::flush();
	}

	public function test_open_status_answer_close_flow(): void {
		$store = new CacheAcpPermissionStore();
		$store->open(
			'sess_one',
			'perm_one',
			array(
				'toolCall' => array( 'toolCallId' => 'call_1', 'title' => 'Run tool' ),
				'options'  => array( array( 'optionId' => 'allow_once' ) ),
			),
			180,
		);

		$status = $store->status( 'sess_one', 'perm_one' );
		$this->assertIsArray( $status );
		$this->assertSame( 'pending', $status['state'] );
		$this->assertSame( 'call_1', $status['request']['toolCall']['toolCallId'] );

		$this->assertTrue( $store->answer( 'sess_one', 'perm_one', array( 'outcome' => 'selected', 'optionId' => 'allow_once' ) ) );
		$this->assertFalse( $store->answer( 'sess_one', 'perm_one', array( 'outcome' => 'selected', 'optionId' => 'reject_once' ) ) );

		$answered = $store->status( 'sess_one', 'perm_one' );
		$this->assertSame( 'answered', $answered['state'] );
		$this->assertSame( 'allow_once', $answered['outcome']['optionId'] );

		$store->close( 'sess_one', 'perm_one' );
		$this->assertNull( $store->status( 'sess_one', 'perm_one' ) );
	}

	public function test_answer_for_unknown_request_is_false(): void {
		$store = new CacheAcpPermissionStore();

		$this->assertFalse( $store->answer( 'sess_x', 'perm_x', array( 'outcome' => 'cancelled' ) ) );
		$this->assertNull( $store->status( 'sess_x', 'perm_x' ) );
	}
}
