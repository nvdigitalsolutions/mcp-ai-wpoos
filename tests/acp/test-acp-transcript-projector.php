<?php
/**
 * ACP transcript projector tests (Proposal 209).
 *
 * @package WP_MCP_AI
 */

require_once __DIR__ . '/../helpers/class-wp-mcp-ai-test-acp-cct-handler.php';

/**
 * Tests for the ACP transcript projector.
 */
class Test_ACP_Transcript_Projector extends WP_UnitTestCase {

	/**
	 * Load the projector class.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-transcript-projector.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-store.php';
	}

	/**
	 * Build a session fixture.
	 *
	 * @param array $overrides Overrides.
	 * @return array
	 */
	private function session( $overrides = array() ) {
		return array_merge(
			array(
				'session_id'   => 'sess_a7d845fd10a3cdb96342cff74432834b',
				'principal_id' => 'wp:user:12',
				'tenant_id'    => '1',
				'user_id'      => 12,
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
	 * Build a history fixture.
	 *
	 * @return array
	 */
	private function history() {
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

	/**
	 * Build a projector with injectable fakes.
	 *
	 * @param array $overrides       Overrides for dependency closures.
	 * @param array $calls           Recorded resolver/deleter calls (by reference).
	 * @return array{0: WP_MCP_AI_ACP_Transcript_Projector, 1: WP_MCP_AI_Test_ACP_CCT_Handler}
	 */
	private function projector_with_fakes( $overrides = array(), &$calls = null ) {
		$handler = new WP_MCP_AI_Test_ACP_CCT_Handler();
		$calls   = array(
			'existing_id' => null,
			'deleted'     => array(),
		);

		$deps = array_merge(
			array(
				'storage_checker'      => static function () {
					return true;
				},
				'handler_provider'     => static function () use ( $handler ) {
					return $handler;
				},
				// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature required by the resolver dependency.
				'existing_id_resolver' => static function ( $session_key, $user_id ) use ( &$calls ) {
					return $calls['existing_id'];
				},
				'deleter'              => static function ( $session_key, $user_id ) use ( &$calls ) {
					$calls['deleted'][] = array( $session_key, $user_id );
					return 1;
				},
			),
			$overrides
		);

		return array( new WP_MCP_AI_ACP_Transcript_Projector( $deps ), $handler );
	}

	/**
	 * Projecting maps history and allowlisted metadata into one CCT row.
	 */
	public function test_project_maps_session_and_history() {
		$calls                       = array();
		list( $projector, $handler ) = $this->projector_with_fakes( array(), $calls );
		$calls['existing_id']        = 77;

		$state = $projector->project( $this->session(), $this->history() );

		$this->assertSame( 'synced', $state );
		$this->assertCount( 1, $handler->records );

		$record = $handler->records[0];
		$this->assertSame( 'sess_a7d845fd10a3cdb96342cff74432834b', $record['session_key'] );
		$this->assertSame( 12, $record['user_id'] );
		$this->assertSame( 12, $record['cct_author_id'] );
		$this->assertSame( '42', $record['assistant_id'] );
		$this->assertSame( 'unknown-model', $record['assistant_model'] );
		$this->assertSame( 77, $record['_ID'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', 1765800000 ), $record['request_started_at'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', 1765800600 ), $record['response_completed_at'] );

		$request = json_decode( $record['request_payload'], true );
		$this->assertCount( 2, $request['messages'] );
		$this->assertSame( 'user', $request['messages'][0]['role'] );
		$this->assertSame( 'Why is this test failing?', $request['messages'][0]['content'] );
		$this->assertSame( 'assistant', $request['messages'][1]['role'] );
		$this->assertSame( 'The fixture is missing the tenant column.', $request['messages'][1]['content'] );
		$this->assertSame( 'acp', $request['options']['source'] );
		$this->assertSame( '/home/me/project', $request['options']['cwd'] );

		$this->assertSame( array( 'source' => 'acp' ), json_decode( $record['response_payload'], true ) );

		$metadata = json_decode( $record['metadata'], true );
		$this->assertSame( 'acp', $metadata['source'] );
		$this->assertSame( 'sess_a7d845fd10a3cdb96342cff74432834b', $metadata['acp']['session_id'] );
		$this->assertSame( 'wp:user:12', $metadata['acp']['principal_id'] );
		$this->assertSame( '1', $metadata['acp']['tenant_id'] );
		$this->assertSame( 12, $metadata['acp']['user_id'] );
		$this->assertSame( 42, $metadata['acp']['assistant_id'] );
		$this->assertSame( 'Fix failing tests', $metadata['acp']['title'] );
		$this->assertSame( 2, $metadata['acp']['message_count'] );
		$this->assertSame( 1765800000, $metadata['acp']['created_at'] );
		$this->assertSame( 1765800600, $metadata['acp']['updated_at'] );
	}

	/**
	 * Projection uses config.model for assistant_model when present.
	 */
	public function test_project_uses_configured_model_name() {
		list( $projector, $handler ) = $this->projector_with_fakes();

		$projector->project( $this->session( array( 'config' => array( 'model' => 'gpt-5' ) ) ), array() );

		$this->assertSame( 'gpt-5', $handler->records[0]['assistant_model'] );
	}

	/**
	 * Skips malformed ids, token-only sessions and unavailable JetEngine storage.
	 */
	public function test_project_skips_when_not_projectable() {
		list( $projector, $handler ) = $this->projector_with_fakes();
		$this->assertSame( 'skipped', $projector->project( $this->session( array( 'session_id' => 'bad id!' ) ), array() ) );
		$this->assertSame( 'skipped', $projector->project( $this->session( array( 'user_id' => 0 ) ), array() ) );
		$this->assertSame( 'skipped', $projector->project( $this->session( array( 'session_id' => str_repeat( 'a', 97 ) ) ), array() ) );

		list( $unavailable_projector, $unavailable_handler ) = $this->projector_with_fakes(
			array(
				'storage_checker' => static function () {
					return false;
				},
			)
		);
		$this->assertSame( 'skipped', $unavailable_projector->project( $this->session(), array() ) );

		$this->assertSame( array(), $handler->records );
		$this->assertSame( array(), $unavailable_handler->records );
	}

	/**
	 * Projection never copies config, permission decisions, secrets or extra session data.
	 */
	public function test_projection_metadata_is_allowlisted() {
		list( $projector, $handler ) = $this->projector_with_fakes();

		$secret  = 'sk-live-SUPERSECRETTOKEN1234567890';
		$session = $this->session(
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

		$encoded = wp_json_encode( $handler->records[0] );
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

	/**
	 * A failing handler write throws a retryable error without leaking content.
	 */
	public function test_project_throws_on_handler_failures() {
		list( $projector, $handler ) = $this->projector_with_fakes();
		$handler->result             = new WP_Error( 'cct_write_failed', 'Database error with secret text' );

		try {
			$projector->project( $this->session(), $this->history() );
			$this->fail( 'Expected RuntimeException' );
		} catch ( RuntimeException $e ) {
			$this->assertStringContainsString( 'cct_write_failed', $e->getMessage() );
			$this->assertStringNotContainsString( 'secret text', $e->getMessage() );
		}

		list( $throwing_projector, $throwing_handler ) = $this->projector_with_fakes();
		$throwing_handler->throw                       = new RuntimeException( 'sensitive handler detail' );

		try {
			$throwing_projector->project( $this->session(), $this->history() );
			$this->fail( 'Expected RuntimeException' );
		} catch ( RuntimeException $e ) {
			$this->assertStringContainsString( 'RuntimeException', $e->getMessage() );
			$this->assertStringNotContainsString( 'sensitive handler detail', $e->getMessage() );
		}

		list( $missing_projector ) = $this->projector_with_fakes(
			array(
				'handler_provider' => static function () {
					return null;
				},
			)
		);

		$this->expectException( RuntimeException::class );
		$missing_projector->project( $this->session(), $this->history() );
	}

	/**
	 * Verifies forget() deletes the projected row and is a no-op when not projectable.
	 */
	public function test_forget_deletes_projected_row() {
		$calls             = array();
		list( $projector ) = $this->projector_with_fakes( array(), $calls );

		$projector->forget( 'sess_a7d845fd10a3cdb96342cff74432834b', $this->session() );

		$this->assertSame(
			array( array( 'sess_a7d845fd10a3cdb96342cff74432834b', 12 ) ),
			$calls['deleted']
		);

		$projector->forget( 'bad id!', $this->session() );
		$projector->forget( 'sess_ok', array( 'user_id' => 0 ) );
		$this->assertCount( 1, $calls['deleted'] );

		$unavailable_calls             = array();
		list( $unavailable_projector ) = $this->projector_with_fakes(
			array(
				'storage_checker' => static function () {
					return false;
				},
			),
			$unavailable_calls
		);
		$unavailable_projector->forget( 'sess_a7d845fd10a3cdb96342cff74432834b', $this->session() );
		$this->assertSame( array(), $unavailable_calls['deleted'] );
	}

	/**
	 * Verifies forget() throws when the deleter reports a storage error.
	 */
	public function test_forget_throws_on_deleter_error() {
		list( $projector ) = $this->projector_with_fakes(
			array(
				'deleter' => static function () {
					return false;
				},
			)
		);

		$this->expectException( RuntimeException::class );
		$projector->forget( 'sess_a7d845fd10a3cdb96342cff74432834b', $this->session() );
	}
}
