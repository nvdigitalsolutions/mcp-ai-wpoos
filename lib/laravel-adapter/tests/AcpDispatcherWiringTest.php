<?php
/**
 * ACP container wiring tests.
 *
 * The package provider must be able to build the dispatcher without an
 * assistant directory bound, and the app host's directory must flow through
 * when it is bound.
 *
 * @package Nvoos\Laravel\Tests
 * @since   1.2.36
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Nvoos\Core\Application\Acp\AcpConnectionContext;
use Nvoos\Core\Application\Acp\AcpJsonRpcDispatcher;
use Nvoos\Core\Application\Acp\AcpSessionManager;
use Nvoos\Core\Application\Acp\ProjectingAcpSessionStore;
use Nvoos\Core\Domain\Contract\AcpPermissionStoreInterface;
use Nvoos\Core\Domain\Contract\AcpSessionProjectorInterface;
use Nvoos\Core\Domain\Contract\AcpSessionStoreInterface;
use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;
use Nvoos\Core\Domain\Entity\AcpPrincipal;
use Nvoos\Laravel\Adapter\CacheAcpPermissionStore;
use Nvoos\Laravel\Adapter\CacheAcpSessionStore;
use Nvoos\Laravel\Adapter\DatabaseAcpSessionStore;
use Nvoos\Laravel\Adapter\TranscriptAcpSessionProjector;

final class AcpDispatcherWiringTest extends TestCase {

	use RefreshDatabase;

	protected function setUp(): void {
		parent::setUp();
		Cache::flush();
	}

	public function test_stores_and_dispatcher_resolve(): void {
		$store = $this->app->make( AcpSessionStoreInterface::class );

		$this->assertInstanceOf( AcpSessionStoreInterface::class, $store );
		$this->assertInstanceOf( ProjectingAcpSessionStore::class, $store );
		$this->assertInstanceOf( DatabaseAcpSessionStore::class, $store->inner() );
		$this->assertInstanceOf( TranscriptAcpSessionProjector::class, $store->projector() );
		$this->assertInstanceOf( AcpPermissionStoreInterface::class, $this->app->make( AcpPermissionStoreInterface::class ) );
		$this->assertInstanceOf( CacheAcpPermissionStore::class, $this->app->make( AcpPermissionStoreInterface::class ) );
		$this->assertInstanceOf( AcpSessionManager::class, $this->app->make( AcpSessionManager::class ) );
		$this->assertInstanceOf( AcpJsonRpcDispatcher::class, $this->app->make( AcpJsonRpcDispatcher::class ) );
		$this->assertInstanceOf( AcpSessionProjectorInterface::class, $this->app->make( AcpSessionProjectorInterface::class ) );
	}

	public function test_cache_store_is_used_when_configured(): void {
		$this->app['config']->set( 'oos.acp.store', 'cache' );

		$this->assertInstanceOf(
			CacheAcpSessionStore::class,
			$this->app->make( AcpSessionStoreInterface::class )
		);
	}

	public function test_transcript_projection_can_be_disabled(): void {
		$this->app['config']->set( 'oos.acp.transcript_projection', false );

		$store = $this->app->make( AcpSessionStoreInterface::class );

		$this->assertInstanceOf( DatabaseAcpSessionStore::class, $store );
		$this->assertNotInstanceOf( ProjectingAcpSessionStore::class, $store );
	}

	public function test_dispatcher_runs_initialize_and_session_lifecycle(): void {
		$dispatcher = $this->app->make( AcpJsonRpcDispatcher::class );
		$principal  = new AcpPrincipal( 'laravel:user:1', 'default', 1 );
		$context    = new AcpConnectionContext( $principal );

		$init = $dispatcher->dispatch(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'initialize',
				'params'  => array( 'protocolVersion' => 1 ),
			),
			$context,
		);

		$this->assertSame( 1, $init['result']['protocolVersion'] );
		$this->assertSame( 1, $init['result']['_meta']['nvoos']['bridgeVersion'] );
		$this->assertSame( 'nvoos-connect', $init['result']['authMethods'][0]['id'] );

		$created = $dispatcher->dispatch(
			array(
				'jsonrpc' => '2.0',
				'id'      => 2,
				'method'  => 'session/new',
				'params'  => array( 'cwd' => '/workspace' ),
			),
			$context,
		);

		$sessionId = $created['result']['sessionId'];
		$this->assertStringStartsWith( 'sess_', $sessionId );

		$listed = $dispatcher->dispatch(
			array(
				'jsonrpc' => '2.0',
				'id'      => 3,
				'method'  => 'session/list',
				'params'  => array(),
			),
			$context,
		);

		$this->assertSame( $sessionId, $listed['result']['sessions'][0]['sessionId'] );

		$dispatcher->dispatch(
			array(
				'jsonrpc' => '2.0',
				'id'      => 4,
				'method'  => 'session/delete',
				'params'  => array( 'sessionId' => $sessionId ),
			),
			$context,
		);

		$this->assertNull( $this->app->make( AcpSessionStoreInterface::class )->find( $sessionId ) );
	}

	public function test_session_manager_uses_bound_assistant_directory(): void {
		$directory = new class implements AssistantDirectoryInterface {
			public function assistantConfig( int $assistantId ): ?array {
				return $assistantId > 0 ? array( 'id' => $assistantId, 'name' => 'Allowed' ) : null;
			}

			public function assistantModels(): array {
				return array(
					array( 'id' => 5, 'name' => 'Five' ),
					array( 'id' => 6, 'name' => 'Six' ),
				);
			}
		};

		$this->app->instance( AssistantDirectoryInterface::class, $directory );
		$this->app->forgetInstance( AcpSessionManager::class );

		$manager = $this->app->make( AcpSessionManager::class );
		$session = $manager->create( new AcpPrincipal( 'laravel:user:1', 'default', 1 ), 5, '/workspace' );

		$options = $manager->configOptions( $session );
		$this->assertSame( 'assistant', $options[0]['id'] );
		$this->assertSame( '5', $options[0]['currentValue'] );
	}
}
