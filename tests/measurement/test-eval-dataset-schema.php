<?php
/**
 * Tests for `WP_MCP_AI_Eval_Dataset_Schema`.
 *
 * The schema is the persistence half of the dataset foundry, so these pin the
 * things a later repository depends on: all three tables exist, the schema
 * version is recorded, content hashes are unique per dataset, items can be
 * archived rather than deleted, and teardown removes everything.
 *
 * @package WP_MCP_AI
 */

/**
 * Class Test_WP_MCP_AI_Eval_Dataset_Schema.
 */
class Test_WP_MCP_AI_Eval_Dataset_Schema extends WP_UnitTestCase {

	/**
	 * Install a clean schema before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		WP_MCP_AI_Eval_Dataset_Schema::install();
	}

	/**
	 * Remove the schema after each test.
	 */
	public function tearDown(): void {
		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();

		parent::tearDown();
	}

	/**
	 * All three tables exist and use the site prefix.
	 */
	public function test_all_tables_exist() {
		global $wpdb;

		$this->assertTrue( WP_MCP_AI_Eval_Dataset_Schema::tables_exist() );

		foreach ( WP_MCP_AI_Eval_Dataset_Schema::get_tables() as $table ) {
			$this->assertStringStartsWith( $wpdb->prefix, $table );
		}
	}

	/**
	 * The installed schema version is recorded.
	 */
	public function test_install_records_the_schema_version() {
		$this->assertSame(
			(int) WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_VERSION,
			(int) get_option( WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_OPTION )
		);
	}

	/**
	 * A repeat install is a no-op that still reports success.
	 */
	public function test_install_is_idempotent() {
		$this->assertTrue( WP_MCP_AI_Eval_Dataset_Schema::install() );
		$this->assertTrue( WP_MCP_AI_Eval_Dataset_Schema::tables_exist() );
		$this->assertSame(
			(int) WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_VERSION,
			(int) get_option( WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_OPTION )
		);
	}

	/**
	 * The per-request check does nothing when the version already matches.
	 */
	public function test_maybe_install_is_a_no_op_when_the_version_matches() {
		WP_MCP_AI_Eval_Dataset_Schema::maybe_install();

		$this->assertTrue( WP_MCP_AI_Eval_Dataset_Schema::tables_exist() );
		$this->assertSame(
			(int) WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_VERSION,
			(int) get_option( WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_OPTION )
		);
	}

	/**
	 * Installing from a stale version recreates a dropped table.
	 */
	public function test_maybe_install_runs_when_the_version_is_stale() {
		global $wpdb;

		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		update_option( WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_OPTION, 0, false );

		WP_MCP_AI_Eval_Dataset_Schema::maybe_install();

		$this->assertTrue( WP_MCP_AI_Eval_Dataset_Schema::tables_exist() );
		$this->assertSame(
			(int) WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_VERSION,
			(int) get_option( WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_OPTION )
		);
	}

	/**
	 * The item hash is unique inside a dataset.
	 */
	public function test_items_reject_a_duplicate_hash_in_the_same_dataset() {
		global $wpdb;

		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();
		$row   = $this->item_row( 1, 'case-01' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$this->assertNotFalse( $wpdb->insert( $table, $row ) );

		$previous = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$second = $wpdb->insert( $table, $row );
		$wpdb->suppress_errors( $previous );

		$this->assertFalse( $second );
	}

	/**
	 * The same content hash is allowed in a different dataset.
	 */
	public function test_items_allow_the_same_hash_in_a_different_dataset() {
		global $wpdb;

		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$this->assertNotFalse( $wpdb->insert( $table, $this->item_row( 1, 'case-01' ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$this->assertNotFalse( $wpdb->insert( $table, $this->item_row( 2, 'case-01' ) ) );
	}

	/**
	 * Items are archived, not deleted.
	 */
	public function test_items_can_be_archived() {
		global $wpdb;

		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$this->assertNotFalse( $wpdb->insert( $table, $this->item_row( 1, 'case-01' ) ) );

		$id = (int) $wpdb->insert_id;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$updated = $wpdb->update(
			$table,
			array( 'archived_at' => '2026-12-03 00:00:00' ),
			array( 'id' => $id )
		);

		$this->assertNotFalse( $updated );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Direct query on a custom plugin table in a test.
		$archived_at = $wpdb->get_var( "SELECT archived_at FROM {$table} WHERE id = {$id}" );

		$this->assertSame( '2026-12-03 00:00:00', $archived_at );
	}

	/**
	 * Teardown removes every table and forgets the version.
	 */
	public function test_drop_tables_removes_everything() {
		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();

		$this->assertFalse( WP_MCP_AI_Eval_Dataset_Schema::tables_exist() );
		$this->assertSame( 0, (int) get_option( WP_MCP_AI_Eval_Dataset_Schema::SCHEMA_OPTION, 0 ) );
	}

	/**
	 * Build a minimal item row.
	 *
	 * @param int    $dataset_id Dataset id.
	 * @param string $item_id    Eval item id.
	 * @return array<string,mixed>
	 */
	private function item_row( $dataset_id, $item_id ) {
		return array(
			'dataset_id'         => $dataset_id,
			'item_hash'          => 'sha256:' . str_repeat( 'a', 64 ),
			'item_id'            => $item_id,
			'split'              => 'train',
			'input_payload'      => '{"question":"how?"}',
			'expected_payload'   => '{"answer":"so."}',
			'metadata_payload'   => '{"flow":"booking"}',
			'provenance_payload' => '{"source":"synthetic"}',
		);
	}
}
