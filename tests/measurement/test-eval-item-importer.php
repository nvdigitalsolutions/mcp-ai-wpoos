<?php
/**
 * Tests for `WP_MCP_AI_Eval_Item_Importer`.
 *
 * @package WP_MCP_AI
 */

/**
 * Class Test_WP_MCP_AI_Eval_Item_Importer.
 */
class Test_WP_MCP_AI_Eval_Item_Importer extends WP_UnitTestCase {

	/**
	 * Target dataset id.
	 *
	 * @var int
	 */
	private $dataset_id = 0;

	/**
	 * Temp files to remove.
	 *
	 * @var list<string>
	 */
	private $files = array();

	/**
	 * Clean schema and dataset.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		WP_MCP_AI_Eval_Dataset_Schema::install();
		WP_MCP_AI_Eval_Dataset_Repository::reset_table_cache();

		$this->dataset_id = WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( 'pilot/import', 'Import' );
	}

	/**
	 * Remove temp files and schema.
	 */
	public function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removing a temp file created by this test.
			}
		}

		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		WP_MCP_AI_Eval_Dataset_Repository::reset_table_cache();

		parent::tearDown();
	}

	/**
	 * LangSmith examples are stored with provenance and a scrub report.
	 */
	public function test_langsmith_examples_are_imported_with_provenance() {
		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_langsmith(
			array(
				$this->example( 'ex-1', array( 'question' => 'how?' ), array( 'answer' => 'so.' ), array( 'flow' => 'booking' ) ),
				$this->example( 'ex-2', array( 'question' => 'who?' ), array( 'answer' => 'jane@example.com' ) ),
			),
			$this->dataset_id
		);

		$this->assertSame( 2, $report['imported'] );
		$this->assertCount( 0, $report['errors'] );
		$this->assertSame( 1, $report['redactions'] );
		$this->assertSame( 1, $report['categories']['email'] );
		$this->assertCount( 2, $report['item_hashes'] );

		$items = WP_MCP_AI_Eval_Dataset_Repository::active_items( $this->dataset_id );

		$this->assertCount( 2, $items );

		$first = $this->find_by_example_id( $items, 'ex-1' );

		$this->assertNotNull( $first );
		$this->assertSame( 'langsmith', $first->provenance['source'] );
		$this->assertSame( 'ex-1', $first->provenance['source_id'] );
		$this->assertSame( 'trace-ex-1', $first->provenance['source_trace_id'] );
		$this->assertTrue( $first->provenance['pii_scrubbed'] );
		$this->assertSame( 'booking', $first->metadata['flow'] );
	}

	/**
	 * An example without an expected output is reported, not stored.
	 */
	public function test_an_example_without_outputs_is_reported() {
		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_langsmith(
			array( $this->example( 'ex-1', array( 'question' => 'how?' ), null ) ),
			$this->dataset_id
		);

		$this->assertSame( 0, $report['imported'] );
		$this->assertCount( 1, $report['errors'] );
		$this->assertStringContainsString( 'outputs', $report['errors'][0]['message'] );
		$this->assertCount( 0, WP_MCP_AI_Eval_Dataset_Repository::active_items( $this->dataset_id ) );
	}

	/**
	 * Re-importing the same page is idempotent.
	 */
	public function test_reimporting_langsmith_examples_is_idempotent() {
		$importer = new WP_MCP_AI_Eval_Item_Importer();
		$items    = array( $this->example( 'ex-1', array( 'q' => 'a' ), array( 'a' => 'b' ) ) );

		$first  = $importer->import_langsmith( $items, $this->dataset_id );
		$second = $importer->import_langsmith( $items, $this->dataset_id );

		$this->assertSame( 1, $first['imported'] );
		$this->assertSame( 0, $second['imported'] );
		$this->assertSame( 1, $second['duplicates'] );
	}

	/**
	 * Strict mode refuses any redaction.
	 */
	public function test_strict_mode_refuses_any_redaction() {
		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_langsmith(
			array( $this->example( 'ex-1', array( 'q' => 'mail jane@example.com' ), array( 'a' => 'ok' ) ) ),
			$this->dataset_id,
			array( 'strict' => true )
		);

		$this->assertSame( 1, $report['refused'] );
		$this->assertSame( 0, $report['imported'] );
		$this->assertCount( 1, $report['errors'] );
		$this->assertCount( 0, WP_MCP_AI_Eval_Dataset_Repository::active_items( $this->dataset_id ) );
	}

	/**
	 * A payment-card shape refuses the item even without strict mode.
	 */
	public function test_a_card_number_is_refused_and_not_stored() {
		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_langsmith(
			array( $this->example( 'ex-1', array( 'card' => '4111 1111 1111 1111' ), array( 'a' => 'ok' ) ) ),
			$this->dataset_id
		);

		$this->assertSame( 1, $report['refused'] );
		$this->assertSame( 1, $report['categories']['card'] );
		$this->assertCount( 0, WP_MCP_AI_Eval_Dataset_Repository::active_items( $this->dataset_id ) );
	}

	/**
	 * JSONL import counts good lines and reports bad ones.
	 */
	public function test_jsonl_import_counts_and_reports_line_errors() {
		$file = $this->temp_file(
			implode(
				"\n",
				array(
					(string) wp_json_encode(
						array(
							'id'              => 'case-01',
							'input'           => array( 'q' => 'how?' ),
							'expected_output' => array( 'a' => 'so.' ),
						)
					),
					'{bad json',
					(string) wp_json_encode( array( 'id' => 'case-03' ) ),
				)
			) . "\n"
		);

		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_jsonl( $file, $this->dataset_id );

		$this->assertSame( 3, $report['lines'] );
		$this->assertSame( 1, $report['imported'] );
		$this->assertCount( 2, $report['errors'] );

		$items = WP_MCP_AI_Eval_Dataset_Repository::active_items( $this->dataset_id );

		$this->assertCount( 1, $items );
		$this->assertSame( 'case-01', $items[0]->id );
		$this->assertSame( 'annotation', $items[0]->provenance['source'] );
	}

	/**
	 * JSONL accepts the LangSmith field names.
	 */
	public function test_jsonl_accepts_langsmith_field_names() {
		$file = $this->temp_file(
			(string) wp_json_encode(
				array(
					'inputs'  => array( 'q' => 'how?' ),
					'outputs' => array( 'a' => 'so.' ),
				)
			) . "\n"
		);

		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_jsonl( $file, $this->dataset_id );

		$this->assertSame( 1, $report['imported'] );

		$items = WP_MCP_AI_Eval_Dataset_Repository::active_items( $this->dataset_id );

		$this->assertStringStartsWith( 'item-', $items[0]->id );
	}

	/**
	 * A derived JSONL id is stable across imports.
	 */
	public function test_jsonl_derives_a_stable_id() {
		$file = $this->temp_file(
			(string) wp_json_encode(
				array(
					'input'           => array( 'q' => 'how?' ),
					'expected_output' => array( 'a' => 'so.' ),
				)
			) . "\n"
		);

		$importer = new WP_MCP_AI_Eval_Item_Importer();

		$first  = $importer->import_jsonl( $file, $this->dataset_id );
		$second = $importer->import_jsonl( $file, $this->dataset_id );

		$this->assertSame( 1, $first['imported'] );
		$this->assertSame( 1, $second['duplicates'] );
	}

	/**
	 * An unknown provenance source is reported.
	 */
	public function test_jsonl_rejects_an_unknown_source() {
		$file = $this->temp_file(
			(string) wp_json_encode(
				array(
					'input'           => array( 'q' => 'how?' ),
					'expected_output' => array( 'a' => 'so.' ),
					'provenance'      => array( 'source' => 'bogus' ),
				)
			) . "\n"
		);

		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_jsonl( $file, $this->dataset_id );

		$this->assertSame( 0, $report['imported'] );
		$this->assertCount( 1, $report['errors'] );
		$this->assertStringContainsString( 'Unknown provenance source', $report['errors'][0]['message'] );
	}

	/**
	 * A JSONL record without an expected output is reported.
	 */
	public function test_jsonl_rejects_a_record_without_output() {
		$file = $this->temp_file(
			(string) wp_json_encode( array( 'input' => array( 'q' => 'how?' ) ) ) . "\n"
		);

		$report = ( new WP_MCP_AI_Eval_Item_Importer() )->import_jsonl( $file, $this->dataset_id );

		$this->assertSame( 0, $report['imported'] );
		$this->assertCount( 1, $report['errors'] );
	}

	/**
	 * Build a LangSmith example.
	 *
	 * @param string                   $id       Example id.
	 * @param array<string,mixed>      $inputs Inputs.
	 * @param array<string,mixed>|null $outputs Outputs.
	 * @param array<string,mixed>      $metadata Metadata.
	 * @return array<string,mixed>
	 */
	private function example( $id, array $inputs, $outputs, array $metadata = array() ) {
		return array(
			'id'              => $id,
			'dataset_id'      => 'ds-1',
			'name'            => 'Case ' . $id,
			'inputs'          => $inputs,
			'outputs'         => $outputs,
			'metadata'        => $metadata,
			'source_trace_id' => 'trace-' . $id,
			'created_at'      => '2026-12-01T00:00:00Z',
		);
	}

	/**
	 * Find an item by its LangSmith example id.
	 *
	 * @param array<int,mixed> $items Stored items.
	 * @param string           $example_id Example id.
	 * @return mixed|null
	 */
	private function find_by_example_id( array $items, $example_id ) {
		foreach ( $items as $item ) {
			if (
				isset( $item->metadata['langsmith']['example_id'] )
				&& $example_id === $item->metadata['langsmith']['example_id']
			) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Create a temp file.
	 *
	 * @param string $contents Contents.
	 * @return string
	 */
	private function temp_file( $contents ) {
		$file = wp_tempnam( 'eval-items' );
		file_put_contents( $file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing a temp fixture.
		$this->files[] = $file;

		return $file;
	}
}
