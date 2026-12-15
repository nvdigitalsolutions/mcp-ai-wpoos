<?php
/**
 * ACP session store (schema v2 + projection state) tests.
 *
 * @package WP_MCP_AI
 */
class Test_ACP_Session_Store extends WP_UnitTestCase {

	/**
	 * Store instance.
	 *
	 * @var WP_MCP_AI_ACP_Session_Store
	 */
	protected $store;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-store.php';
		$this->store = new WP_MCP_AI_ACP_Session_Store();
	}

	/**
	 * Build a session record fixture.
	 *
	 * @param string $id Session ID.
	 * @return array
	 */
	private function record( $id = 'sess_store_test' ) {
		return array(
			'session_id'   => $id,
			'principal_id' => 'wp:user:12',
			'tenant_id'    => '1',
			'user_id'      => 12,
			'assistant_id' => 7,
			'cwd'          => '/work',
			'title'        => 'Store test',
			'created_at'   => time(),
			'updated_at'   => time(),
			'messages'     => array(),
			'config'       => array(),
			'cancelled'    => false,
		);
	}

	/**
	 * Schema v2 columns and index exist and the version option is bumped.
	 */
	public function test_schema_v2_columns_and_option() {
		global $wpdb;

		$this->assertTrue( WP_MCP_AI_ACP_Session_Store::tables_exist() );
		$this->assertSame( 2, WP_MCP_AI_ACP_Session_Store::SCHEMA_VERSION );
		$this->assertSame( 2, (int) get_option( WP_MCP_AI_ACP_Session_Store::SCHEMA_OPTION, 0 ) );

		$table = WP_MCP_AI_ACP_Session_Store::table();
		$cols  = $wpdb->get_col( "DESCRIBE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$this->assertContains( 'projection_state', $cols );
		$this->assertContains( 'projected_at', $cols );
	}

	/**
	 * Content writes reset projection state to pending and projected_at to zero.
	 */
	public function test_content_writes_reset_projection_state() {
		$this->store->create( $this->record() );

		$this->store->markProjectionState( 'sess_store_test', 'synced', 555 );
		$this->assertSame( 'synced', $this->projection_row( 'sess_store_test' )['projection_state'] );
		$this->assertSame( 555, (int) $this->projection_row( 'sess_store_test' )['projected_at'] );

		$this->store->update( 'sess_store_test', array( 'title' => 'Renamed' ) );
		$row = $this->projection_row( 'sess_store_test' );
		$this->assertSame( 'pending', $row['projection_state'] );
		$this->assertSame( 0, (int) $row['projected_at'] );

		$this->store->markProjectionState( 'sess_store_test', 'synced', 777 );
		$this->store->appendMessage(
			'sess_store_test',
			array(
				'role'    => 'user',
				'content' => 'hi',
			)
		);
		$this->assertSame( 'pending', $this->projection_row( 'sess_store_test' )['projection_state'] );
	}

	/**
	 * Marking projection state does not clobber the record or history.
	 */
	public function test_mark_projection_state_only_touches_state_columns() {
		$this->store->create( $this->record() );
		$this->store->appendMessage(
			'sess_store_test',
			array(
				'role'    => 'user',
				'content' => 'keep me',
			)
		);

		$this->store->markProjectionState( 'sess_store_test', 'failed', 900 );

		$record = $this->store->find( 'sess_store_test' );
		$this->assertSame( 'Store test', $record['title'] );
		$this->assertSame( 12, $record['user_id'] );
		$this->assertSame( 'keep me', $this->store->getHistory( 'sess_store_test' )[0]['content'] );
		$this->assertSame( 'failed', $this->projection_row( 'sess_store_test' )['projection_state'] );
	}

	/**
	 * Invalid projection states are ignored.
	 */
	public function test_invalid_projection_state_is_ignored() {
		$this->store->create( $this->record() );
		$this->store->markProjectionState( 'sess_store_test', 'bogus', 123 );

		$this->assertSame( 'pending', $this->projection_row( 'sess_store_test' )['projection_state'] );
	}

	/**
	 * Verifies listUnprojected returns pending/failed oldest first and includes skipped only when asked.
	 */
	public function test_list_unprojected_orders_and_filters() {
		$this->store->create( array_merge( $this->record( 'sess_new' ), array( 'updated_at' => time() - 10 ) ) );
		$this->store->create( array_merge( $this->record( 'sess_old' ), array( 'updated_at' => time() - 200 ) ) );
		$this->store->create( array_merge( $this->record( 'sess_skip' ), array( 'updated_at' => time() - 300 ) ) );
		$this->store->create( array_merge( $this->record( 'sess_synced' ), array( 'updated_at' => time() - 400 ) ) );

		$this->store->markProjectionState( 'sess_new', 'failed', time() );
		$this->store->markProjectionState( 'sess_skip', 'skipped', time() );
		$this->store->markProjectionState( 'sess_synced', 'synced', time() );

		$rows = $this->store->listUnprojected( 10 );
		$this->assertSame( array( 'sess_old', 'sess_new' ), array_column( $rows, 'session_id' ) );
		$this->assertSame( 'pending', $rows[0]['projection_state'] );
		$this->assertSame( 'failed', $rows[1]['projection_state'] );

		$limited = $this->store->listUnprojected( 1 );
		$this->assertCount( 1, $limited );
		$this->assertSame( 'sess_old', $limited[0]['session_id'] );

		$with_skipped = $this->store->listUnprojected( 10, true );
		$this->assertSame( array( 'sess_skip', 'sess_old', 'sess_new' ), array_column( $with_skipped, 'session_id' ) );
	}

	/**
	 * Expired rows are excluded from listUnprojected.
	 */
	public function test_list_unprojected_excludes_expired_rows() {
		$this->store->create( array_merge( $this->record( 'sess_expired' ), array( 'updated_at' => time() - ( 40 * DAY_IN_SECONDS ) ) ) );

		$this->assertSame( array(), $this->store->listUnprojected( 10 ) );
	}

	/**
	 * Records preserve the canonical user_id (and derive it for legacy records).
	 */
	public function test_normalize_record_preserves_user_id() {
		$this->store->create(
			array(
				'session_id'   => 'sess_legacy_user',
				'principal_id' => 'wp:user:33',
				'tenant_id'    => '1',
				'assistant_id' => 0,
				'cwd'          => '/',
				'title'        => '',
				'created_at'   => time(),
				'updated_at'   => time(),
			)
		);

		$record = $this->store->find( 'sess_legacy_user' );
		$this->assertSame( 33, $record['user_id'] );
	}

	/**
	 * Fetch the projection columns for a session.
	 *
	 * @param string $session_id Session ID.
	 * @return array
	 */
	private function projection_row( $session_id ) {
		global $wpdb;

		$table = WP_MCP_AI_ACP_Session_Store::table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( "SELECT projection_state, projected_at FROM {$table} WHERE session_id = %s", $session_id ), ARRAY_A );
	}
}
