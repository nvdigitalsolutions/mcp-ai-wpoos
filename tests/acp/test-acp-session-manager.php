<?php
/**
 * Class Test_ACP_Session_Manager
 *
 * @package WP_MCP_AI
 */
class Test_ACP_Session_Manager extends WP_UnitTestCase {

	/**
	 * Manager instance.
	 *
	 * @var WP_MCP_AI_ACP_Session_Manager
	 */
	protected $manager;

	/**
	 * Store instance.
	 *
	 * @var WP_MCP_AI_ACP_Session_Store
	 */
	protected $store;

	/**
	 * Current user ID for testing.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-store.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-transcript-projector.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-principal.php';
		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-manager.php';

		$this->store   = new WP_MCP_AI_ACP_Session_Store();
		$this->manager = new WP_MCP_AI_ACP_Session_Manager( $this->store );
		$this->user_id = $this->factory->user->create();
		wp_set_current_user( $this->user_id );
	}

	/**
	 * Resolve the current test principal.
	 *
	 * @return Nvoos\Core\Domain\Entity\AcpPrincipal
	 */
	protected function principal() {
		return WP_MCP_AI_ACP_Principal::from_auth_context(
			array(
				'user_id'             => $this->user_id,
				'token_authenticated' => false,
			)
		);
	}

	/**
	 * Test creating a new session.
	 */
	public function test_create_session() {
		$this->assertNotNull( $this->manager->core(), 'Shared ACP core should be available.' );

		$result = $this->manager->create_session( array() );

		$this->assertArrayHasKey( 'sessionId', $result );
		$this->assertStringStartsWith( 'sess_', $result['sessionId'] );

		$record = $this->store->find( $result['sessionId'] );
		$this->assertIsArray( $record );
		$this->assertSame( 'wp:user:' . $this->user_id, $record['principal_id'] );
		$this->assertSame( (string) get_current_blog_id(), $record['tenant_id'] );
		$this->assertSame( '/', $record['cwd'] );
		$this->assertIsArray( $record['config'] );
	}

	/**
	 * Test loading an existing session.
	 */
	public function test_load_session() {
		$created = $this->manager->create_session( array( 'cwd' => '/work' ) );

		$result = $this->manager->load_session( $created['sessionId'] );

		$this->assertNotWPError( $result );
		$this->assertEquals( $created['sessionId'], $result['sessionId'] );
	}

	/**
	 * Test loading session belonging to another user.
	 */
	public function test_load_session_unauthorized() {
		$other_user_id = $this->factory->user->create();
		wp_set_current_user( $other_user_id );
		$created = $this->manager->create_session( array() );

		wp_set_current_user( $this->user_id );

		$result = $this->manager->load_session( $created['sessionId'] );

		$this->assertWPError( $result );
		$this->assertEquals( -32002, $result->get_error_code() );
	}

	/**
	 * Test session cancellation flag.
	 */
	public function test_cancel_session() {
		$created    = $this->manager->create_session( array() );
		$session_id = $created['sessionId'];

		$this->assertFalse( $this->manager->is_cancelled( $session_id ) );

		$this->manager->cancel_session( $session_id );

		$this->assertTrue( $this->manager->is_cancelled( $session_id ) );

		$this->manager->clear_cancellation( $session_id );

		$this->assertFalse( $this->manager->is_cancelled( $session_id ) );
	}

	/**
	 * Sessions are isolated per principal and expose the shared SessionInfo shape.
	 */
	public function test_list_sessions_scopes_and_reports_metadata() {
		$principal = $this->principal();
		$core      = $this->manager->core();

		$first  = $core->create( $principal, null, '/work', 'First session' );
		$second = $core->create( $principal, null, '/other', 'Second session' );

		$this->store->update( $first['session_id'], array( 'updated_at' => time() - 200 ) );
		$this->store->update( $second['session_id'], array( 'updated_at' => time() - 10 ) );

		// Another user's session must never appear.
		$other_user = $this->factory->user->create();
		wp_set_current_user( $other_user );
		$other_principal = WP_MCP_AI_ACP_Principal::from_auth_context(
			array(
				'user_id'             => $other_user,
				'token_authenticated' => false,
			)
		);
		$core->create( $other_principal, null, '/work' );

		wp_set_current_user( $this->user_id );

		$page = $core->list( $principal, null, null, 10 );

		$this->assertCount( 2, $page['sessions'] );
		$this->assertSame( $second['session_id'], $page['sessions'][0]['session_id'] );
		$this->assertSame( 'Second session', $page['sessions'][0]['title'] );

		$filtered = $core->list( $principal, '/work', null, 10 );
		$this->assertCount( 1, $filtered['sessions'] );
		$this->assertSame( $first['session_id'], $filtered['sessions'][0]['session_id'] );
	}

	/**
	 * History is stored separately and replayed for session/load.
	 */
	public function test_history_is_persisted_for_replay() {
		$principal = $this->principal();
		$core      = $this->manager->core();
		$session   = $core->create( $principal, null, '/work' );

		$core->appendMessage(
			$session,
			array(
				'id'      => 'msg_u1',
				'role'    => 'user',
				'content' => 'Hello',
			)
		);
		$core->appendMessage(
			$session,
			array(
				'id'      => 'msg_a1',
				'role'    => 'assistant',
				'content' => 'Hi there',
			)
		);

		$history = $this->store->getHistory( $session['session_id'] );
		$this->assertCount( 2, $history );
		$this->assertSame( 'Hello', $history[0]['content'] );

		$loaded = $core->load( $principal, $session['session_id'] );
		$this->assertSame( $session['session_id'], $loaded['session_id'] );
	}

	/**
	 * Remembered permission decisions live on the session config.
	 */
	public function test_remembered_decisions_are_stored_on_session() {
		$principal = $this->principal();
		$core      = $this->manager->core();
		$session   = $core->create( $principal, null, '/work' );

		$this->assertNull( $core->rememberedDecision( $session['session_id'], 'send_email' ) );

		$core->rememberDecision( $session['session_id'], 'send_email', 'allow' );

		$record = $this->store->find( $session['session_id'] );
		$this->assertSame( 'allow', $record['config']['permission_decisions']['send_email'] );
	}

	/**
	 * Deleting a session removes the record, history and cancellation flag.
	 */
	public function test_delete_removes_session_data() {
		$principal = $this->principal();
		$core      = $this->manager->core();
		$session   = $core->create( $principal, null, '/work' );

		$this->store->setCancel( $session['session_id'], true );
		$core->delete( $principal, $session['session_id'] );

		$this->assertNull( $this->store->find( $session['session_id'] ) );
		$this->assertSame( array(), $this->store->getHistory( $session['session_id'] ) );
		$this->assertFalse( $this->store->isCancelled( $session['session_id'] ) );

		// Deleting again is idempotent.
		$core->delete( $principal, $session['session_id'] );
	}

	/**
	 * Sessions live in the custom table, not in volatile transients.
	 *
	 * A cache flush (Breeze purge, plugin update, Redis eviction) used to wipe
	 * every session, so `session/load` answered -32002 for a previous
	 * conversation. The table row must survive and no session transient is used.
	 */
	public function test_session_is_stored_in_the_database_table() {
		global $wpdb;

		$created    = $this->manager->create_session( array() );
		$session_id = $created['sessionId'];
		$table      = WP_MCP_AI_ACP_Session_Store::table();

		$this->assertTrue( WP_MCP_AI_ACP_Session_Store::tables_exist() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test asserts the persisted row on the plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT session_id, principal_id FROM {$table} WHERE session_id = %s", $session_id ), ARRAY_A );

		$this->assertIsArray( $row );
		$this->assertSame( $session_id, $row['session_id'] );
		$this->assertSame( 'wp:user:' . $this->user_id, $row['principal_id'] );

		// New sessions must not be written to the legacy transient store.
		$this->assertFalse( get_transient( WP_MCP_AI_ACP_Session_Store::SESSION_PREFIX . $session_id ) );

		// Simulate a cache flush and reload the conversation.
		wp_cache_flush();
		$loaded = $this->manager->load_session( $session_id );
		$this->assertNotWPError( $loaded );
		$this->assertSame( $session_id, $loaded['sessionId'] );
	}

	/**
	 * Sessions from the transient-backed store are migrated on first access.
	 */
	public function test_legacy_transient_session_migrates_on_load() {
		$session_id = 'sess_legacy1234567890abcdef12345678';
		set_transient(
			WP_MCP_AI_ACP_Session_Store::SESSION_PREFIX . $session_id,
			array(
				'id'         => $session_id,
				'user_id'    => $this->user_id,
				'created_at' => time(),
				'updated_at' => time(),
				'messages'   => array(
					array(
						'id'      => 'msg_legacy',
						'role'    => 'user',
						'content' => 'Old conversation',
					),
				),
				'config'     => array(),
			),
			HOUR_IN_SECONDS
		);

		$result = $this->manager->load_session( $session_id );

		$this->assertNotWPError( $result );
		$this->assertSame( $session_id, $result['sessionId'] );
		$this->assertFalse( get_transient( WP_MCP_AI_ACP_Session_Store::SESSION_PREFIX . $session_id ) );

		$record = $this->store->find( $session_id );
		$this->assertIsArray( $record );
		$this->assertSame( 'wp:user:' . $this->user_id, $record['principal_id'] );

		$history = $this->store->getHistory( $session_id );
		$this->assertCount( 1, $history );
		$this->assertSame( 'Old conversation', $history[0]['content'] );
	}

	/**
	 * Sessions past the retention window are treated as expired.
	 */
	public function test_expired_sessions_are_not_found() {
		$principal = $this->principal();
		$core      = $this->manager->core();
		$session   = $core->create( $principal, null, '/work' );

		$this->store->update( $session['session_id'], array( 'updated_at' => time() - ( 31 * DAY_IN_SECONDS ) ) );

		$this->assertNull( $this->store->find( $session['session_id'] ) );
		$this->assertWPError( $this->manager->load_session( $session['session_id'] ) );
	}

	/**
	 * The default store is wrapped with the transcript-projection decorator.
	 */
	public function test_default_manager_wraps_store_in_projecting_decorator() {
		$default = new WP_MCP_AI_ACP_Session_Manager();

		$this->assertInstanceOf(
			'Nvoos\\Core\\Application\\Acp\\ProjectingAcpSessionStore',
			$default->store()
		);

		add_filter( 'wp_mcp_ai_acp_transcript_projection', '__return_false' );
		$plain = new WP_MCP_AI_ACP_Session_Manager();
		remove_filter( 'wp_mcp_ai_acp_transcript_projection', '__return_false' );

		$this->assertInstanceOf( 'WP_MCP_AI_ACP_Session_Store', $plain->store() );
		$this->assertNotInstanceOf(
			'Nvoos\\Core\\Application\\Acp\\ProjectingAcpSessionStore',
			$plain->store()
		);
	}

	/**
	 * Sessions record the canonical user_id and projection stays best-effort.
	 */
	public function test_default_manager_records_user_id_and_projection_never_fails() {
		$default   = new WP_MCP_AI_ACP_Session_Manager();
		$principal = $this->principal();
		$created   = $default->core()->create( $principal, null, '/work', 'Projected?' );

		$record = $default->store()->find( $created['session_id'] );
		$this->assertIsArray( $record );
		$this->assertSame( $this->user_id, $record['user_id'] );

		$default->core()->appendMessage(
			$created,
			array(
				'role'    => 'user',
				'content' => 'hello',
			)
		);
		$default->core()->appendMessage(
			$created,
			array(
				'role'    => 'assistant',
				'content' => 'hi',
			)
		);

		$history = $default->store()->getHistory( $created['session_id'] );
		$this->assertCount( 2, $history );
		$this->assertSame( 'hello', $history[0]['content'] );

		global $wpdb;
		$table = WP_MCP_AI_ACP_Session_Store::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$state = $wpdb->get_var( $wpdb->prepare( "SELECT projection_state FROM {$table} WHERE session_id = %s", $created['session_id'] ) );
		$this->assertContains( (string) $state, array( 'synced', 'skipped', 'failed' ) );
	}

	/**
	 * The reconcile helper always returns the documented counts shape.
	 */
	public function test_reconcile_projections_returns_counts_shape() {
		$result = WP_MCP_AI_ACP_Session_Manager::reconcile_projections( 10 );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'scanned', $result );
		$this->assertArrayHasKey( 'synced', $result );
		$this->assertArrayHasKey( 'skipped', $result );
		$this->assertArrayHasKey( 'failed', $result );
		$this->assertIsInt( $result['scanned'] );
		$this->assertIsInt( $result['failed'] );
	}
}
