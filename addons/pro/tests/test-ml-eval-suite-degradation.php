<?php
/**
 * ML eval-suite degradation, baseline, and runtime reporting tests.
 *
 * Proposal 198 §4.4: the run summary must carry the degradation suite's worst
 * case and delta, the simple-model baseline metrics, and the measured runtime,
 * so the promotion gate can read them without re-deriving anything. The two
 * opt-in policy gates (`require_baseline_gain`, `max_runtime_ms`) must stay off
 * by default and fail with typed, honest reasons when enabled but unverifiable.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

use Nvoos\Core\Domain\Ml\ValueObject\EvalEvidence;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\ModelCard;

/**
 * Eval summary and optional policy gate tests.
 */
class WP_MCP_AI_ML_Eval_Suite_Degradation_Test extends WP_UnitTestCase {

	/**
	 * Load the suite, the gate and the run store.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$base = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH
			: dirname( __DIR__ ) . '/';

		$files = array(
			$base . 'includes/ml/class-wp-mcp-ai-ml-eval-suite.php',
			$base . 'includes/ml/class-wp-mcp-ai-ml-promotion-gate.php',
			dirname( __DIR__, 2 ) . '/includes/measurement/eval/class-wp-mcp-ai-eval-run-store.php',
			dirname( __DIR__, 2 ) . '/includes/measurement/eval/class-wp-mcp-ai-eval-regression-detector.php',
		);

		foreach ( $files as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	}

	/**
	 * Reset filters and the run store.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_ml_require_baseline_gain' );
		remove_all_filters( 'wp_mcp_ai_ml_max_runtime_ms' );
		remove_all_filters( 'wp_mcp_ai_ml_event' );

		if ( class_exists( 'WP_MCP_AI_Eval_Run_Store' ) && method_exists( 'WP_MCP_AI_Eval_Run_Store', 'reset_instance' ) ) {
			WP_MCP_AI_Eval_Run_Store::reset_instance();
		}

		parent::tearDown();
	}

	/**
	 * The summary reads `worst_case`/`worst_delta`, not the old `worst` key.
	 */
	public function test_the_summary_carries_the_suite_worst_case_and_delta(): void {
		$artifact = $this->artifact( 'suite-1' );
		$evidence = $this->evidence(
			$artifact,
			array(
				'worst_case'           => 'gaussian_0.10',
				'worst_delta'          => 0.21,
				'primary_metric'       => 'accuracy',
				'metrics_by_condition' => array(
					'clean'         => array( 'accuracy' => 0.9 ),
					'gaussian_0.10' => array( 'accuracy' => 0.69 ),
				),
			)
		);

		$result  = WP_MCP_AI_ML_Eval_Suite::record_model_run(
			$artifact,
			array( 'accuracy' => 0.9 ),
			120,
			'train',
			$evidence
		);
		$summary = $result['summary'];

		$this->assertSame( 'gaussian_0.10', $summary['degradation_worst'] );
		$this->assertSame( 0.21, $summary['degradation_delta'] );
	}

	/**
	 * Baseline metrics and runtime travel from evidence into the summary.
	 */
	public function test_the_summary_carries_baseline_metrics_and_runtime(): void {
		$artifact = $this->artifact( 'suite-2' );
		$evidence = $this->evidence(
			$artifact,
			array(),
			array( 'accuracy' => 0.71 ),
			34
		);

		$summary = WP_MCP_AI_ML_Eval_Suite::record_model_run(
			$artifact,
			array( 'accuracy' => 0.9 ),
			120,
			'train',
			$evidence
		)['summary'];

		$this->assertSame( array( 'accuracy' => 0.71 ), $summary['baseline_metrics'] );
		$this->assertSame( 34, $summary['runtime_ms'] );
	}

	/**
	 * Without evidence the suite keys are null, never a zero.
	 */
	public function test_a_run_without_evidence_reports_nulls(): void {
		$summary = WP_MCP_AI_ML_Eval_Suite::record_model_run(
			$this->artifact( 'suite-3' ),
			array( 'accuracy' => 0.9 ),
			10,
			'evaluate'
		)['summary'];

		$this->assertNull( $summary['degradation_worst'] );
		$this->assertNull( $summary['degradation_delta'] );
		$this->assertSame( array(), $summary['baseline_metrics'] );
		$this->assertIsInt( $summary['runtime_ms'] );
		$this->assertGreaterThanOrEqual( 0, $summary['runtime_ms'] );
	}

	/**
	 * The runtime cap is off unless a filter sets it.
	 */
	public function test_the_policy_gates_are_off_by_default(): void {
		$admission = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact(
				'policy-1',
				array(
					'gain'       => -0.5,
					'runtime_ms' => 999999,
				)
			)
		);

		$this->assertTrue( $admission['admitted'] );
		$this->assertSame( 'not_required', $admission['baseline_gain_status'] );
		$this->assertSame( 'not_required', $admission['runtime_status'] );
	}

	/**
	 * A candidate below its simple-model baseline is rejected when required.
	 */
	public function test_a_below_baseline_candidate_is_rejected(): void {
		add_filter( 'wp_mcp_ai_ml_require_baseline_gain', '__return_true' );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'policy-2', array( 'gain' => -0.01 ) )
		);

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'below_baseline', $admission['reason'] );
		$this->assertSame( 'below_baseline', $admission['baseline_gain_status'] );
		$this->assertFalse( $admission['checks']['baseline_gain'] );
	}

	/**
	 * A candidate that beats its baseline passes the same gate.
	 */
	public function test_a_candidate_with_positive_gain_passes(): void {
		add_filter( 'wp_mcp_ai_ml_require_baseline_gain', '__return_true' );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'policy-3', array( 'gain' => 0.05 ) )
		);

		$this->assertTrue( $admission['admitted'] );
		$this->assertSame( 'verified', $admission['baseline_gain_status'] );
		$this->assertSame( 0.05, $admission['baseline_gain'] );
		$this->assertTrue( $admission['checks']['baseline_gain'] );
	}

	/**
	 * An artifact with no recorded baseline is unavailable, not zero.
	 */
	public function test_a_missing_baseline_is_unavailable(): void {
		add_filter( 'wp_mcp_ai_ml_require_baseline_gain', '__return_true' );

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $this->artifact( 'policy-4' ) );

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'baseline_unavailable', $admission['reason'] );
		$this->assertNull( $admission['baseline_gain'] );
	}

	/**
	 * A run over the configured budget is rejected.
	 */
	public function test_a_run_over_the_runtime_cap_is_rejected(): void {
		add_filter(
			'wp_mcp_ai_ml_max_runtime_ms',
			static function () {
				return 10;
			}
		);

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'policy-5', array( 'runtime_ms' => 12 ) )
		);

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'runtime_exceeded', $admission['reason'] );
		$this->assertSame( 'exceeded', $admission['runtime_status'] );
		$this->assertSame( 12, $admission['runtime_ms'] );
		$this->assertSame( 10, $admission['max_runtime_ms'] );
	}

	/**
	 * A run within the budget passes.
	 */
	public function test_a_run_within_the_runtime_cap_passes(): void {
		add_filter(
			'wp_mcp_ai_ml_max_runtime_ms',
			static function () {
				return 50;
			}
		);

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'policy-6', array( 'runtime_ms' => 50 ) )
		);

		$this->assertTrue( $admission['admitted'] );
		$this->assertSame( 'verified', $admission['runtime_status'] );
	}

	/**
	 * An unmeasured runtime cannot be shown to fit the budget.
	 */
	public function test_a_missing_runtime_is_unavailable_when_capped(): void {
		add_filter(
			'wp_mcp_ai_ml_max_runtime_ms',
			static function () {
				return 10;
			}
		);

		$admission = WP_MCP_AI_ML_Promotion_Gate::admit( $this->artifact( 'policy-7' ) );

		$this->assertFalse( $admission['admitted'] );
		$this->assertSame( 'runtime_unavailable', $admission['reason'] );
		$this->assertNull( $admission['runtime_ms'] );
	}

	/**
	 * Build a model card carrying the policy metadata.
	 *
	 * @param array $evaluation Extra evaluation-data keys.
	 * @return ModelCard
	 */
	private function card( array $evaluation = array() ) {
		return new ModelCard(
			'Test use',
			'Test scope',
			array( 'features' => array( 'x' ) ),
			array(),
			100,
			1,
			'y',
			array( 'accuracy' => 0.9 ),
			array(),
			array(),
			$evaluation
		);
	}

	/**
	 * Build an artifact.
	 *
	 * @param string $id         Artifact id.
	 * @param array  $evaluation `model_baseline` and `runtime_ms` overrides.
	 * @return ModelArtifact
	 */
	private function artifact( $id, array $evaluation = array() ) {
		$data = array();
		if ( isset( $evaluation['gain'] ) ) {
			$data['model_baseline'] = array( 'gain' => $evaluation['gain'] );
		}

		if ( isset( $evaluation['runtime_ms'] ) ) {
			$data['runtime_ms'] = $evaluation['runtime_ms'];
		}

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
			model_card: $this->card( $data )
		);
	}

	/**
	 * Build frozen evidence.
	 *
	 * @param ModelArtifact $artifact    Artifact.
	 * @param array         $degradation Degradation suite result.
	 * @param array         $baseline    Baseline metrics.
	 * @param int           $runtime_ms  Measured runtime.
	 * @return EvalEvidence
	 */
	private function evidence( ModelArtifact $artifact, array $degradation = array(), array $baseline = array(), $runtime_ms = 0 ) {
		return new EvalEvidence(
			'run-1',
			$artifact->id(),
			$artifact->contentHash(),
			$artifact->trainingDataHash(),
			null,
			'1.0.0',
			array( 'accuracy' => 0.9 ),
			$baseline,
			$degradation,
			$runtime_ms,
			'3.5.0',
			'2026-01-01T00:00:00+00:00',
			'2026-01-01T00:05:00+00:00'
		);
	}
}
