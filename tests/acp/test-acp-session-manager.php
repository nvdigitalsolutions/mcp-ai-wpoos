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

		$this->store->update( $first['session_id'], array( 'updated_at' => 100 ) );
		$this->store->update( $second['session_id'], array( 'updated_at' => 200 ) );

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
}
