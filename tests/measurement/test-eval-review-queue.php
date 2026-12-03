<?php
/**
 * Tests for `WP_MCP_AI_Eval_Review_Queue` (Proposal 177, E2-5).
 *
 * A review decision is an event, so these pin the properties that makes the
 * queue defensible: an acceptance without a rubric version is refused, the
 * latest decision wins without erasing the earlier one, pending means "never
 * reviewed" rather than "not accepted", and a reversal moves the counts rather
 * than double-counting.
 *
 * @package WP_MCP_AI
 */

use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;

/**
 * Class Test_WP_MCP_AI_Eval_Review_Queue.
 */
class Test_WP_MCP_AI_Eval_Review_Queue extends WP_UnitTestCase {

	/**
	 * Fresh schema before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		WP_MCP_AI_Eval_Dataset_Schema::install();
		WP_MCP_AI_Eval_Dataset_Repository::reset_table_cache();
		WP_MCP_AI_Eval_Review_Queue::reset_table_cache();
	}

	/**
	 * Remove the schema after each test.
	 */
	public function tearDown(): void {
		WP_MCP_AI_Eval_Dataset_Schema::drop_tables();
		WP_MCP_AI_Eval_Dataset_Repository::reset_table_cache();
		WP_MCP_AI_Eval_Review_Queue::reset_table_cache();

		parent::tearDown();
	}

	/**
	 * A stored item can be accepted, and the rubric version comes back with it.
	 */
	public function test_an_acceptance_is_recorded_with_its_rubric() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );

		$id = WP_MCP_AI_Eval_Review_Queue::record(
			$dataset,
			$item->contentHash(),
			WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED,
			'rubric-1.0',
			7
		);

		$this->assertIsInt( $id );
		$this->assertGreaterThan( 0, $id );

		$decision = WP_MCP_AI_Eval_Review_Queue::decision( $dataset, $item->contentHash() );

		$this->assertIsArray( $decision );
		$this->assertSame( 'accepted', $decision['decision'] );
		$this->assertSame( 'rubric-1.0', $decision['rubric_version'] );
		$this->assertSame( '7', (string) $decision['reviewer_id'] );
	}

	/**
	 * An acceptance without a rubric version says nothing reproducible.
	 */
	public function test_an_acceptance_without_a_rubric_is_refused() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );

		$result = WP_MCP_AI_Eval_Review_Queue::record(
			$dataset,
			$item->contentHash(),
			WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED,
			'',
			7
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_eval_review_rubric_required', $result->get_error_code() );
	}

	/**
	 * A rejection does not need a rubric: the item is out.
	 */
	public function test_a_rejection_without_a_rubric_is_allowed() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );

		$result = WP_MCP_AI_Eval_Review_Queue::record(
			$dataset,
			$item->contentHash(),
			WP_MCP_AI_Eval_Review_Queue::DECISION_REJECTED,
			null,
			7,
			'Expected output is ambiguous.'
		);

		$this->assertIsInt( $result );
	}

	/**
	 * An unknown decision string is refused rather than stored as a typo.
	 */
	public function test_a_bad_decision_is_refused() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );

		$result = WP_MCP_AI_Eval_Review_Queue::record( $dataset, $item->contentHash(), 'approved', 'rubric-1.0', 7 );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_eval_review_bad_decision', $result->get_error_code() );
	}

	/**
	 * A decision needs a reviewer: an unattributable review cannot be adjudicated.
	 */
	public function test_a_reviewer_is_required() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );

		$result = WP_MCP_AI_Eval_Review_Queue::record(
			$dataset,
			$item->contentHash(),
			WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED,
			'rubric-1.0',
			0
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_eval_review_reviewer_required', $result->get_error_code() );
	}

	/**
	 * An item that is not in the dataset cannot be reviewed.
	 */
	public function test_an_unknown_item_is_refused() {
		$dataset = $this->dataset();

		$result = WP_MCP_AI_Eval_Review_Queue::record(
			$dataset,
			'sha256:' . str_repeat( 'a', 64 ),
			WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED,
			'rubric-1.0',
			7
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_eval_review_unknown_item', $result->get_error_code() );
	}

	/**
	 * A reversal is a new event; the earlier decision is kept.
	 */
	public function test_the_latest_decision_wins_and_history_survives() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );
		$hash    = $item->contentHash();

		WP_MCP_AI_Eval_Review_Queue::record( $dataset, $hash, WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED, 'rubric-1.0', 7 );
		WP_MCP_AI_Eval_Review_Queue::record( $dataset, $hash, WP_MCP_AI_Eval_Review_Queue::DECISION_REJECTED, 'rubric-1.1', 8, 'Rubric changed.' );

		$latest = WP_MCP_AI_Eval_Review_Queue::decision( $dataset, $hash );
		$all    = WP_MCP_AI_Eval_Review_Queue::history( $dataset, $hash );

		$this->assertSame( 'rejected', $latest['decision'] );
		$this->assertSame( 'Rubric changed.', $latest['note'] );
		$this->assertCount( 2, $all );
		$this->assertSame( 'rejected', $all[0]['decision'] );
		$this->assertSame( 'accepted', $all[1]['decision'] );
	}

	/**
	 * Pending means "never reviewed", not "not accepted".
	 */
	public function test_pending_excludes_reviewed_items() {
		$dataset = $this->dataset();
		$one     = $this->store_item( $dataset, 'case-01' );
		$this->store_item( $dataset, 'case-02' );
		$this->store_item( $dataset, 'case-03' );

		WP_MCP_AI_Eval_Review_Queue::record(
			$dataset,
			$one->contentHash(),
			WP_MCP_AI_Eval_Review_Queue::DECISION_REJECTED,
			null,
			7
		);

		$pending = WP_MCP_AI_Eval_Review_Queue::pending( $dataset );

		$this->assertCount( 2, $pending );
		$this->assertNotContains( $one->contentHash(), array_column( $pending, 'item_hash' ) );
	}

	/**
	 * Counts report the current state of the dataset.
	 */
	public function test_counts_report_the_current_state() {
		$dataset = $this->dataset();
		$one     = $this->store_item( $dataset, 'case-01' );
		$two     = $this->store_item( $dataset, 'case-02' );
		$this->store_item( $dataset, 'case-03' );

		WP_MCP_AI_Eval_Review_Queue::record( $dataset, $one->contentHash(), WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED, 'rubric-1.0', 7 );
		WP_MCP_AI_Eval_Review_Queue::record( $dataset, $two->contentHash(), WP_MCP_AI_Eval_Review_Queue::DECISION_REJECTED, null, 7 );

		$counts = WP_MCP_AI_Eval_Review_Queue::counts( $dataset );

		$this->assertSame( 1, $counts['pending'] );
		$this->assertSame( 1, $counts['accepted'] );
		$this->assertSame( 1, $counts['rejected'] );
	}

	/**
	 * A reversal moves an item between buckets rather than counting twice.
	 */
	public function test_a_reversal_moves_the_counts() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );
		$hash    = $item->contentHash();

		WP_MCP_AI_Eval_Review_Queue::record( $dataset, $hash, WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED, 'rubric-1.0', 7 );
		WP_MCP_AI_Eval_Review_Queue::record( $dataset, $hash, WP_MCP_AI_Eval_Review_Queue::DECISION_REJECTED, null, 8 );

		$counts = WP_MCP_AI_Eval_Review_Queue::counts( $dataset );

		$this->assertSame( 0, $counts['accepted'] );
		$this->assertSame( 1, $counts['rejected'] );
		$this->assertSame( 0, $counts['pending'] );
	}

	/**
	 * An archived item is not reviewable and does not appear in the queue.
	 */
	public function test_an_archived_item_leaves_the_queue() {
		$dataset = $this->dataset();
		$item    = $this->store_item( $dataset, 'case-01' );

		WP_MCP_AI_Eval_Dataset_Repository::archive_item( $dataset, $item->contentHash() );

		$this->assertCount( 0, WP_MCP_AI_Eval_Review_Queue::pending( $dataset ) );

		$result = WP_MCP_AI_Eval_Review_Queue::record(
			$dataset,
			$item->contentHash(),
			WP_MCP_AI_Eval_Review_Queue::DECISION_ACCEPTED,
			'rubric-1.0',
			7
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_eval_review_unknown_item', $result->get_error_code() );
	}

	/**
	 * The dataset used by these tests.
	 *
	 * @return int
	 */
	private function dataset() {
		return WP_MCP_AI_Eval_Dataset_Repository::ensure_dataset( 'pilot/review', 'Pilot review' );
	}

	/**
	 * Store one item and return it.
	 *
	 * @param int    $dataset Dataset id.
	 * @param string $id      Item id.
	 * @return EvalItem
	 */
	private function store_item( $dataset, $id ) {
		$item = new EvalItem(
			$id,
			array( 'question' => 'question for ' . $id ),
			array( 'answer' => 'answer for ' . $id ),
			EvalItem::SPLIT_TRAIN,
			array(
				'source'       => 'synthetic',
				'source_id'    => 'seed-' . $id,
				'created_at'   => '2026-12-01T00:00:00Z',
				'pii_scrubbed' => true,
			),
			array( 'flow' => 'booking' )
		);

		WP_MCP_AI_Eval_Dataset_Repository::save_item( $dataset, $item );

		return $item;
	}
}
