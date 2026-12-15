<?php
/**
 * ACP transcript projector tests (Proposal 209).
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
use Mockery;
use Nvoos\Core\Domain\Contract\TranscriptStoreInterface;
use Nvoos\Laravel\Adapter\TranscriptAcpSessionProjector;
use Nvoos\Laravel\Adapter\TranscriptStore;
use RuntimeException;

final class TranscriptAcpSessionProjectorTest extends TestCase {

	use RefreshDatabase;

	protected function setUp(): void {
		parent::setUp();
		Cache::flush();
	}

	/**
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private function acpSession( array $overrides = array() ): array {
		return array_merge(
			array(
				'session_id'   => 'sess_a7d845fd10a3cdb96342cff74432834b',
				'principal_id' => 'laravel:user:1',
				'tenant_id'    => 'default',
				'user_id'      => 1,
				'assistant_id' => 42,
				'cwd'          => '/home/me/project',
				'title'        => 'Fix failing tests',
				'created_at'   => 1765800000,
				'updated_at'   => 1765800600,
				'config'       => array(),
			),
			$overrides
		);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function history(): array {
		return array(
			array(
				'id'      => 'msg_1',
				'role'    => 'user',
				'content' => 'Why is this test failing?',
			),
			array(
				'id'      => 'msg_2',
				'role'    => 'assistant',
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'The fixture is missing the tenant column.',
					),
				),
			),
			array(
				'id'      => 'msg_3',
				'role'    => 'system',
				'content' => 'SECRET SYSTEM PROMPT',
			),
		);
	}

	public function test_project_maps_history_and_allowlisted_metadata(): void {
		$store     = new TranscriptStore();
		$projector = new TranscriptAcpSessionProjector( $store );

		$this->assertSame( 'synced', $projector->project( $this->acpSession(), $this->history() ) );

		$list = $store->list( array( 'session_id' => 'sess_a7d845fd10a3cdb96342cff74432834b' ) );
		$this->assertSame( 1, $list['total'] );
		$transcript = $list['transcripts'][0];

		$this->assertSame( '42', $transcript['assistant_id'] );
		$this->assertCount( 2, $transcript['messages'] );
		$this->assertSame( 'user', $transcript['messages'][0]['role'] );
		$this->assertSame( 'Why is this test failing?', $transcript['messages'][0]['content'] );
		$this->assertSame( 'assistant', $transcript['messages'][1]['role'] );
		$this->assertSame( 'The fixture is missing the tenant column.', $transcript['messages'][1]['content'] );

		$metadata = $transcript['metadata'];
		$this->assertSame( array( 'source', 'acp' ), array_keys( $metadata ) );
		$this->assertSame( 'acp', $metadata['source'] );
		$this->assertSame( 'sess_a7d845fd10a3cdb96342cff74432834b', $metadata['acp']['session_id'] );
		$this->assertSame( 'laravel:user:1', $metadata['acp']['principal_id'] );
		$this->assertSame( 'default', $metadata['acp']['tenant_id'] );
		$this->assertSame( 1, $metadata['acp']['user_id'] );
		$this->assertSame( 42, $metadata['acp']['assistant_id'] );
		$this->assertSame( '/home/me/project', $metadata['acp']['cwd'] );
		$this->assertSame( 'Fix failing tests', $metadata['acp']['title'] );
		$this->assertSame( 2, $metadata['acp']['message_count'] );
		$this->assertSame( 1765800000, $metadata['acp']['created_at'] );
		$this->assertSame( 1765800600, $metadata['acp']['updated_at'] );

		// Projecting again updates the same transcript row instead of duplicating it.
		$projector->project( $this->acpSession( array( 'title' => 'Renamed' ) ), $this->history() );
		$again = $store->list( array( 'session_id' => 'sess_a7d845fd10a3cdb96342cff74432834b' ) );
		$this->assertSame( 1, $again['total'] );
		$this->assertSame( 'Renamed', $again['transcripts'][0]['metadata']['acp']['title'] );
	}

	public function test_project_skips_invalid_ids_unavailable_store_and_other_tenant(): void {
		$store     = new TranscriptStore();
		$projector = new TranscriptAcpSessionProjector( $store );

		$this->assertSame( 'skipped', $projector->project( $this->acpSession( array( 'session_id' => 'bad id!' ) ), array() ) );
		$this->assertSame( 'skipped', $projector->project( $this->acpSession( array( 'session_id' => str_repeat( 'a', 129 ) ) ), array() ) );

		$unavailable = Mockery::mock( TranscriptStoreInterface::class );
		$unavailable->shouldReceive( 'isAvailable' )->once()->andReturnFalse();
		$unavailableProjector = new TranscriptAcpSessionProjector( $unavailable );
		$this->assertSame( 'skipped', $unavailableProjector->project( $this->acpSession(), array() ) );

		$tenantA = new TranscriptAcpSessionProjector(
			$store,
			static function (): string {
				return 'estate-a';
			}
		);
		$this->assertSame( 'skipped', $tenantA->project( $this->acpSession( array( 'tenant_id' => 'estate-b' ) ), $this->history() ) );

		$this->assertSame( 'synced', $tenantA->project( $this->acpSession( array( 'tenant_id' => 'estate-a' ) ), $this->history() ) );
		$this->assertSame( 1, $store->list( array( 'session_id' => 'sess_a7d845fd10a3cdb96342cff74432834b' ) )['total'] );
	}

	public function test_projection_metadata_is_allowlisted(): void {
		$store     = new TranscriptStore();
		$projector = new TranscriptAcpSessionProjector( $store );

		$secret  = 'sk-live-SUPERSECRETTOKEN1234567890';
		$session = $this->acpSession(
			array(
				'config'         => array(
					'model'                => 'gpt-5',
					'permission_decisions' => array( 'run_shell' => 'allow' ),
					'api_key'              => $secret,
					'mcp_servers'          => array(
						array(
							'env'     => array( 'MCP_SECRET' => 'env-secret-value' ),
							'headers' => array( 'Authorization' => 'Bearer header-secret' ),
						),
					),
				),
				'principal_meta' => array( 'token' => $secret ),
				'system_prompt'  => 'NEVER EXPOSE THIS SYSTEM PROMPT',
			)
		);

		$projector->project( $session, $this->history() );

		$transcript = $store->list( array( 'session_id' => 'sess_a7d845fd10a3cdb96342cff74432834b' ) )['transcripts'][0];
		$encoded    = json_encode( array( 'messages' => $transcript['messages'], 'metadata' => $transcript['metadata'] ) );

		$this->assertStringNotContainsString( $secret, $encoded );
		$this->assertStringNotContainsString( 'permission_decisions', $encoded );
		$this->assertStringNotContainsString( 'run_shell', $encoded );
		$this->assertStringNotContainsString( 'env-secret-value', $encoded );
		$this->assertStringNotContainsString( 'header-secret', $encoded );
		$this->assertStringNotContainsString( 'NEVER EXPOSE THIS SYSTEM PROMPT', $encoded );
		$this->assertStringNotContainsString( 'SECRET SYSTEM PROMPT', $encoded );
		$this->assertStringNotContainsString( 'principal_meta', $encoded );
		$this->assertStringNotContainsString( 'system_prompt', $encoded );
	}

	public function test_project_scrubs_invalid_utf8_and_skips_empty_messages(): void {
		$store     = new TranscriptStore();
		$projector = new TranscriptAcpSessionProjector( $store );

		$history = array(
			array(
				'role'    => 'user',
				'content' => "bad\xC3\x28bytes",
			),
			array(
				'role'    => 'assistant',
				'content' => '   ',
			),
			array(
				'role'    => 'tool',
				'content' => 'ignored tool output',
			),
		);

		$this->assertSame( 'synced', $projector->project( $this->acpSession(), $history ) );

		$transcript = $store->list( array( 'session_id' => 'sess_a7d845fd10a3cdb96342cff74432834b' ) )['transcripts'][0];
		$this->assertCount( 1, $transcript['messages'] );
		$this->assertSame( 'user', $transcript['messages'][0]['role'] );
		$this->assertTrue( mb_check_encoding( (string) $transcript['messages'][0]['content'], 'UTF-8' ) );
	}

	public function test_project_throws_when_transcript_store_rejects_write(): void {
		$store = Mockery::mock( TranscriptStoreInterface::class );
		$store->shouldReceive( 'isAvailable' )->andReturnTrue();
		$store->shouldReceive( 'save' )->andReturn(
			array(
				'success' => false,
				'transcript_id' => '',
				'error' => 'Transcript store unavailable.',
			)
		);

		$projector = new TranscriptAcpSessionProjector( $store );

		try {
			$projector->project( $this->acpSession(), $this->history() );
			$this->fail( 'Expected RuntimeException' );
		} catch ( RuntimeException $e ) {
			$this->assertStringContainsString( 'Transcript store unavailable.', $e->getMessage() );
		}
	}

	public function test_forget_removes_projection_and_is_idempotent(): void {
		$store     = new TranscriptStore();
		$projector = new TranscriptAcpSessionProjector( $store );
		$sessionId = 'sess_a7d845fd10a3cdb96342cff74432834b';

		$projector->project( $this->acpSession(), $this->history() );
		$this->assertSame( 1, $store->list( array( 'session_id' => $sessionId ) )['total'] );

		$projector->forget( $sessionId );
		$this->assertSame( 0, $store->list( array( 'session_id' => $sessionId ) )['total'] );

		// Idempotent repeat and invalid id are no-ops.
		$projector->forget( $sessionId );
		$projector->forget( 'bad id!' );
		$this->assertSame( 0, $store->list( array( 'session_id' => $sessionId ) )['total'] );

		$unavailable = Mockery::mock( TranscriptStoreInterface::class );
		$unavailable->shouldReceive( 'isAvailable' )->once()->andReturnFalse();
		( new TranscriptAcpSessionProjector( $unavailable ) )->forget( $sessionId );
	}
}
