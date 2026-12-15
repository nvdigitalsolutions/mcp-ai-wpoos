<?php
/**
 * ML promotion gate evidence tests.
 *
 * Proposal 198 §2.6: a candidate trained under a dataset contract may not be
 * admitted or verified without frozen evidence whose hashes match the
 * artifact. Artifacts without a contract keep the pre-contract path, and a
 * rollback still bypasses both gates.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;
use Nvoos\Core\Domain\Ml\ValueObject\EvalEvidence;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\ModelCard;

/**
 * Evidence admission and verification tests.
 */
class WP_MCP_AI_ML_Promotion_Gate_Evidence_Test extends WP_UnitTestCase {

	/**
	 * Load the gate, the evidence store and the eval run store.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$base = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH
			: dirname( __DIR__ ) . '/';

		$files = array(
			$base . 'includes/ml/class-wp-mcp-ai-ml-promotion-gate.php',
			$base . 'includes/ml/class-wp-mcp-ai-ml-evidence-store.php',
			$base . 'includes/ml/class-wp-mcp-ai-ml-eval-suite.php',
			dirname( __DIR__, 2 ) . '/includes/measurement/eval/class-wp-mcp-ai-eval-run-store.php',
			dirname( __DIR__, 2 ) . '/includes/measurement/eval/class-wp-mcp-ai-eval-regression-detector.php',
		);

		foreach ( $files as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}

		if ( class_exists( '\\Nvoos\\WordPress\\Adapter\\MlPayloadStore' ) ) {
			( new \Nvoos\WordPress\Adapter\MlPayloadStore() )->install();
		}
	}

	/**
	 * Reset filters and the run store.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_ml_event' );
		remove_all_filters( 'wp_mcp_ai_ml_require_evidence' );

		if ( class_exists( 'WP_MCP_AI_Eval_Run_Store' ) && method_exists( 'WP_MCP_AI_Eval_Run_Store', 'reset_instance' ) ) {
			WP_MCP_AI_Eval_Run_Store::reset_instance();
		}

		parent::tearDown();
	}

	/**
	 * A frozen record that matches the artifact admits and verifies.
	 */
	public function test_matching_evidence_is_admitted_and_verified(): void {
		$artifact = $this->artifact( 'm1', $this->contract() );
		$this->store_evidence( $artifact );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $artifact );

		$this->assertTrue( $admission['admitted'] );
		$this->assertSame( 'no_incumbent', $admission['reason'] );
		$this->assertTrue( $admission['checks']['evidence'] );
		$this->assertSame( 'verified', $admission['evidence_status'] );
		$this->assertSame( 'run-1', $admission['evidence_run_id'] );

		$verification = WP_MCP_AI_ML_Promotion_Gate::verify( $artifact );

		$this->assertTrue( $verification['verified'] );
		$this->assertSame( 'verified', $verification['evidence_status'] );
		$this->assertSame( array(), $verification['evidence_errors'] );
	}

	/**
	 * A catalogued artifact without evidence is rejected.
	 */
	public function test_missing_evidence_blocks_admission(): void {
		$artifact = $this->artifact( 'm2', $this->contract() );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $artifact );

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'missing_evidence', $admission['reason'] );
		$this->assertFalse( $admission['checks']['evidence'] );
		$this->assertSame( 'missing_evidence', $admission['evidence_status'] );
	}

	/**
	 * A hash mismatch means the evidence describes another artifact.
	 */
	public function test_a_hash_mismatch_blocks_admission(): void {
		$artifact = $this->artifact( 'm3', $this->contract() );
		$this->store_evidence( $artifact, true, str_repeat( 'f', 64 ) );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $artifact );

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'evidence_mismatch', $admission['reason'] );
		$this->assertContains( 'model_content_hash_mismatch', $admission['evidence_errors'] );
	}

	/**
	 * An unfrozen record cannot back a promotion decision.
	 */
	public function test_unfrozen_evidence_is_rejected(): void {
		$artifact = $this->artifact( 'm4', $this->contract() );
		$this->store_evidence( $artifact, false );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $artifact );

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'evidence_mismatch', $admission['reason'] );
		$this->assertContains( 'evidence_not_frozen', $admission['evidence_errors'] );
	}

	/**
	 * Artifacts without a contract keep the pre-contract path.
	 */
	public function test_legacy_artifacts_need_no_evidence(): void {
		$artifact = $this->artifact( 'm5' );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $artifact );

		$this->assertTrue( $admission['admitted'] );
		$this->assertSame( 'not_required', $admission['evidence_status'] );
	}

	/**
	 * The filter extends the requirement to every artifact.
	 */
	public function test_the_filter_requires_evidence_everywhere(): void {
		add_filter( 'wp_mcp_ai_ml_require_evidence', '__return_true' );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $this->artifact( 'm6' ) );

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'missing_evidence', $admission['reason'] );
	}

	/**
	 * A rollback bypasses both gates and records why.
	 */
	public function test_rollback_bypasses_evidence(): void {
		$artifact = $this->artifact( 'm7', $this->contract() );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $artifact, null, array( 'rollback' => true ) );

		$this->assertTrue( $admission['admitted'] );
		$this->assertSame( 'rollback', $admission['reason'] );
		$this->assertSame( 'bypassed_rollback', $admission['evidence_status'] );

		$verification = WP_MCP_AI_ML_Promotion_Gate::verify( $artifact, array( 'rollback' => true ) );

		$this->assertTrue( $verification['verified'] );
		$this->assertSame( 'bypassed_rollback', $verification['evidence_status'] );
	}

	/**
	 * The store returns the newest hydratable record.
	 */
	public function test_the_store_reads_the_recorded_evidence(): void {
		$artifact = $this->artifact( 'm8', $this->contract() );
		$this->store_evidence( $artifact );

		$evidence = WP_MCP_AI_ML_Evidence_Store::latest_for_artifact( $artifact->id() );

		$this->assertInstanceOf( EvalEvidence::class, $evidence );
		$this->assertSame( 'run-1', $evidence->runId() );
		$this->assertTrue( $evidence->isFrozen() );
	}

	/**
	 * An unknown artifact resolves to null rather than throwing.
	 */
	public function test_the_store_returns_null_for_an_unknown_artifact(): void {
		$this->assertNull( WP_MCP_AI_ML_Evidence_Store::latest_for_artifact( 'does-not-exist' ) );
	}

	/**
	 * Build a dataset contract.
	 *
	 * @return DatasetContract
	 */
	private function contract() {
		return ( new DatasetContract(
			'orders-churn',
			1,
			array(
				'required_fields' => array( 'x' ),
				'features'        => array( 'x' ),
				'target'          => 'y',
				'min_rows'        => 20,
			),
			100,
			'execution',
			'created_at'
		) )->withContentHash( str_repeat( 'c', 64 ) );
	}

	/**
	 * Build a model card.
	 *
	 * @param array $metrics Metrics.
	 * @return ModelCard
	 */
	private function card( array $metrics = array( 'accuracy' => 0.9 ) ) {
		return new ModelCard(
			'Test use',
			'Test scope',
			array( 'features' => array( 'x' ) ),
			array(),
			100,
			1,
			'y',
			$metrics
		);
	}

	/**
	 * Build an artifact.
	 *
	 * @param string               $id       Artifact id.
	 * @param DatasetContract|null $contract Optional contract.
	 * @return ModelArtifact
	 */
	private function artifact( $id, $contract = null ) {
		return new ModelArtifact(
			id: $id,
			algorithm: 'logistic_regression',
			version: 1,
			params: array(),
			seed: 7,
			feature_spec: new FeatureSpec( array( 'x' ) ),
			metrics: array( 'accuracy' => 0.9 ),
			payload: array( 'weights' => array( 1.0 ) ),
			created_at: '2026-01-01',
			content_hash: str_repeat( 'a', 64 ),
			training_data_hash: str_repeat( 'b', 64 ),
			code_version: '3.5.0',
			model_card: $this->card(),
			dataset_contract: $contract
		);
	}

	/**
	 * Record a run and attach evidence to it.
	 *
	 * @param ModelArtifact $artifact     Artifact.
	 * @param bool          $frozen       Whether to freeze the record.
	 * @param string|null   $content_hash Optional content hash override.
	 * @return void
	 */
	private function store_evidence( ModelArtifact $artifact, $frozen = true, $content_hash = null ) {
		$store = WP_MCP_AI_Eval_Run_Store::get_instance();
		$store->record(
			WP_MCP_AI_ML_Eval_Suite::SLUG,
			array(
				'pass_rate'       => 0.9,
				'error_rate'      => 0.1,
				'abstention_rate' => 0.0,
			),
			time(),
			array(
				'artifact_type' => 'ml_model',
				'artifact_id'   => $artifact->id(),
			)
		);

		$contract = $artifact->datasetContract();
		$evidence = new EvalEvidence(
			'run-1',
			$artifact->id(),
			null !== $content_hash ? $content_hash : $artifact->contentHash(),
			$artifact->trainingDataHash(),
			null !== $contract ? $contract->contentHash() : null,
			'1.0.0',
			array( 'accuracy' => 0.9 ),
			array(),
			array(),
			10,
			'3.5.0',
			'2026-01-01T00:00:00+00:00',
			$frozen ? '2026-01-01T00:05:00+00:00' : null
		);

		WP_MCP_AI_ML_Evidence_Store::record( $evidence );
	}
}
