<?php
/**
 * Tests for `WP_MCP_AI_Eval_Dataset_Repository`.
 *
 * The repository is the bridge between the core value objects and the custom
 * tables, so these pin the integrity rules the pilot depends on: versions
 * cannot reference unstored items, stored manifests are re-validated on read,
 * runs cannot be recorded without an exact pin, run ids cannot be reused for a
 * different version, and archiving does not break historical versions.
 *
 * @package WP_MCP_AI
 */

use Nvoos\Core\Domain\Service\Eval\DatasetVersioner;
use Nvoos\Core\Domain\ValueObject\Eval\DatasetVersion;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;
use Nvoos\Core\Domain\ValueObject\Eval\EvalRunRecord;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core eval value objects expose PSR-4 camelCase properties.

/**
 * Class Test_WP_MCP_AI_Eval_Dataset_Repository.
 */
class Test_WP_MCP_AI_Eval_Dataset_Repository extends WP_UnitTestCase {

	/**
	 * Clean schema before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		WP_MCP_AI_Eval_Dataset_Schema::install();
		WP_MCP_AI_Eval_Dataset_Repository::reset_table_cache();
	}

	/**
	 * Remove the schema after each test.
	 */
	public function tearDown(): void {
		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		WP_MCP_AI_Eval_Dataset_Repository::reset_table_cache();

		parent::tearDown();
	}

	/**
	 * A dataset is created once and found by key thereafter.
	 */
	public function test_ensure_dataset_is_idempotent() {
		$first  = WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( 'support-agent/golden', 'Golden' );
		$second = WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( 'support-agent/golden' );

		$this->assertGreaterThan( 0, $first );
		$this->assertSame( $first, $second );

		$row = WP_MCP_AI_Eval_Dataset_Repository::get_dataset( 'support-agent/golden' );

		$this->assertIsArray( $row );
		$this->assertSame( 'Golden', $row['label'] );
	}

	/**
	 * Malformed dataset keys are refused.
	 */
	public function test_invalid_dataset_key_is_rejected() {
		$this->expectException( \InvalidArgumentException::class );

		WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( 'Not A Key' );
	}

	/**
	 * Saving the same item twice returns the same row.
	 */
	public function test_save_item_is_idempotent() {
		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );

		$first  = WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );
		$second = WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );

		$this->assertGreaterThan( 0, $first );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, WP_MCP_AI_Eval_Dataset_Repository::active_items( $dataset ) );
	}

	/**
	 * A stored item round-trips through the contract.
	 */
	public function test_get_item_round_trips() {
		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );

		$loaded = WP_MCP_AI_Eval_Dataset_Repository::get_item( $dataset, $item->contentHash() );

		$this->assertInstanceOf( EvalItem::class, $loaded );
		$this->assertSame( $item->id, $loaded->id );
		$this->assertSame( $item->input, $loaded->input );
		$this->assertSame( $item->expectedOutput, $loaded->expectedOutput );
		$this->assertSame( 'booking', $loaded->metadata['flow'] );
	}

	/**
	 * A version cannot reference items that are not stored.
	 */
	public function test_save_version_requires_stored_items() {
		$dataset = $this->dataset();
		$version = $this->make_version( array( $this->make_item( 'case-01', 'how?', 'so.' ) ) );

		$this->expectException( \InvalidArgumentException::class );

		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );
	}

	/**
	 * A version round-trips by tag and by content hash.
	 */
	public function test_save_and_get_version_round_trips() {
		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );
		$version = $this->make_version( array( $item ) );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );
		$row_id = WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );

		$this->assertGreaterThan( 0, $row_id );

		$by_tag  = WP_MCP_AI_Eval_Dataset_Repository::get_version( $dataset, 'prod' );
		$by_hash = WP_MCP_AI_Eval_Dataset_Repository::get_version( $dataset, '', $version->contentHash );

		$this->assertInstanceOf( DatasetVersion::class, $by_tag );
		$this->assertSame( $version->contentHash, $by_tag->contentHash );
		$this->assertSame( $version->itemHashes, $by_tag->itemHashes );
		$this->assertSame( $version->contentHash, $by_hash->contentHash );
	}

	/**
	 * A version lookup without a filter is a caller error.
	 */
	public function test_get_version_requires_a_filter() {
		$this->expectException( \InvalidArgumentException::class );

		WP_MCP_AI_Eval_Dataset_Repository::get_version( $this->dataset() );
	}

	/**
	 * A version with a manifest that does not match its hash fails closed.
	 */
	public function test_get_version_rejects_a_tampered_manifest() {
		global $wpdb;

		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );
		$version = $this->make_version( array( $item ) );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );

		$manifest                 = $version->toArray();
		$manifest['content_hash'] = 'sha256:' . str_repeat( 'b', 64 );
		$table                    = WP_MCP_AI_Eval_Dataset_Schema::versions_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$wpdb->update(
			$table,
			array( 'manifest' => wp_json_encode( $manifest ) ),
			array( 'content_hash' => $version->contentHash )
		);

		$this->expectException( \RuntimeException::class );

		WP_MCP_AI_Eval_Dataset_Repository::get_version( $dataset, '', $version->contentHash );
	}

	/**
	 * The items behind a version are returned in id order.
	 */
	public function test_items_for_version_round_trips() {
		$dataset = $this->dataset();
		$first   = $this->make_item( 'case-01', 'how?', 'so.' );
		$second  = $this->make_item( 'case-02', 'when?', 'now.' );
		$version = $this->make_version( array( $first, $second ) );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $first );
		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $second );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );

		$loaded = WP_MCP_AI_Eval_Dataset_Repository::items_for_version( $dataset, $version );

		$this->assertCount( 2, $loaded );
		$this->assertSame( 'case-01', $loaded[0]->id );
		$this->assertSame( 'case-02', $loaded[1]->id );
		$this->assertSame( $first->input, $loaded[0]->input );
	}

	/**
	 * A run must pin the exact version passed in.
	 */
	public function test_save_run_requires_a_pinned_version() {
		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );
		$version = $this->make_version( array( $item ) );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );

		$unpinned = $this->make_run( $version, 'run-002', 'sha256:' . str_repeat( 'c', 64 ) );

		$this->expectException( \InvalidArgumentException::class );

		WP_MCP_AI_Eval_Dataset_Repository::save_run( $dataset, $version, $unpinned );
	}

	/**
	 * A run pin round-trips and still pins the version.
	 */
	public function test_save_and_get_run_round_trips() {
		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );
		$version = $this->make_version( array( $item ) );
		$run     = $this->make_run( $version );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );

		$row_id = WP_MCP_AI_Eval_Dataset_Repository::save_run( $dataset, $version, $run );

		$this->assertGreaterThan( 0, $row_id );

		$loaded = WP_MCP_AI_Eval_Dataset_Repository::get_run( 'run-001' );

		$this->assertInstanceOf( EvalRunRecord::class, $loaded );
		$this->assertTrue( $loaded->pins( $version ) );
		$this->assertSame( array( 'temperature' => '0.2' ), $loaded->decoding );
		$this->assertSame( '2026-12-03T10:00:00+00:00', $loaded->startedAt );
	}

	/**
	 * Re-saving the same run is a no-op.
	 */
	public function test_save_run_is_idempotent() {
		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );
		$version = $this->make_version( array( $item ) );
		$run     = $this->make_run( $version );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );

		$first  = WP_MCP_AI_Eval_Dataset_Repository::save_run( $dataset, $version, $run );
		$second = WP_MCP_AI_Eval_Dataset_Repository::save_run( $dataset, $version, $run );

		$this->assertSame( $first, $second );
	}

	/**
	 * A run id cannot be reused for a different dataset version.
	 */
	public function test_save_run_refuses_reusing_a_run_id_for_another_version() {
		$dataset = $this->dataset();
		$first   = $this->make_item( 'case-01', 'how?', 'so.' );
		$second  = $this->make_item( 'case-02', 'when?', 'now.' );
		$v1      = $this->make_version( array( $first ) );
		$v2      = $this->make_version( array( $first, $second ) );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $first );
		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $second );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $v1 );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $v2 );

		WP_MCP_AI_Eval_Dataset_Repository::save_run( $dataset, $v1, $this->make_run( $v1 ) );

		$this->expectException( \InvalidArgumentException::class );

		WP_MCP_AI_Eval_Dataset_Repository::save_run( $dataset, $v2, $this->make_run( $v2 ) );
	}

	/**
	 * Archiving hides an item from the active set but not from its version.
	 */
	public function test_archive_item_keeps_historical_versions_resolvable() {
		$dataset = $this->dataset();
		$first   = $this->make_item( 'case-01', 'how?', 'so.' );
		$second  = $this->make_item( 'case-02', 'when?', 'now.' );
		$version = $this->make_version( array( $first, $second ) );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $first );
		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $second );
		WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );

		$this->assertTrue( WP_MCP_AI_Eval_Dataset_Repository::archive_item( $dataset, $first->contentHash() ) );

		$active = WP_MCP_AI_Eval_Dataset_Repository::active_items( $dataset );

		$this->assertCount( 1, $active );
		$this->assertSame( 'case-02', $active[0]->id );

		$this->assertCount( 2, WP_MCP_AI_Eval_Dataset_Repository::items_for_version( $dataset, $version ) );
	}

	/**
	 * Runs can be listed for a version row.
	 */
	public function test_runs_for_version_lists_pins() {
		$dataset = $this->dataset();
		$item    = $this->make_item( 'case-01', 'how?', 'so.' );
		$version = $this->make_version( array( $item ) );
		$run     = $this->make_run( $version );

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );
		$version_id = WP_MCP_AI_Eval_Dataset_Repository::save_version( $dataset, $version );
		WP_MCP_AI_Eval_Dataset_Repository::save_run( $dataset, $version, $run );

		$rows = WP_MCP_AI_Eval_Dataset_Repository::runs_for_version( $version_id );

		$this->assertCount( 1, $rows );
		$this->assertSame( 'run-001', $rows[0]['run_id'] );
	}

	/**
	 * Create the test dataset.
	 *
	 * @return int
	 */
	private function dataset() {
		return WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( 'pilot/support', 'Pilot support' );
	}

	/**
	 * Build a valid eval item.
	 *
	 * @param string $id       Item id.
	 * @param string $question Input question.
	 * @param string $answer   Expected answer.
	 * @return EvalItem
	 */
	private function make_item( $id, $question, $answer ) {
		return new EvalItem(
			$id,
			array( 'question' => $question ),
			array( 'answer' => $answer ),
			EvalItem::SPLIT_TRAIN,
			array(
				'source'       => 'synthetic',
				'source_id'    => 'seed-' . $id,
				'created_at'   => '2026-12-01T00:00:00Z',
				'pii_scrubbed' => true,
			),
			array( 'flow' => 'booking' )
		);
	}

	/**
	 * Version a list of items.
	 *
	 * @param EvalItem[] $items Items.
	 * @return DatasetVersion
	 */
	private function make_version( array $items ) {
		return ( new DatasetVersioner() )->version(
			$items,
			'sha256:' . str_repeat( 'a', 64 ),
			'prod',
			'2026-12-03T00:00:00Z'
		);
	}

	/**
	 * Build a run pin.
	 *
	 * @param DatasetVersion $version      Version to pin.
	 * @param string         $run_id       Run id.
	 * @param string|null    $dataset_hash Override hash, or null to pin the version.
	 * @return EvalRunRecord
	 */
	private function make_run( DatasetVersion $version, $run_id = 'run-001', $dataset_hash = null ) {
		return new EvalRunRecord(
			$run_id,
			$version->tag,
			null === $dataset_hash ? $version->contentHash : $dataset_hash,
			'prompt-v1',
			'openai',
			'gpt-5.2',
			array( 'temperature' => '0.2' ),
			EvalRunRecord::JUDGE_DETERMINISTIC,
			1,
			'2026-12-03T10:00:00Z',
			'trace-001'
		);
	}
}
