<?php
/**
 * ML promotion gate tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\ModelCard;

/**
 * Promotion admission and verification gate tests.
 */
class WP_MCP_AI_ML_Promotion_Gate_Test extends WP_UnitTestCase {

	/**
	 * Load the gate and create the payload spill table.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$gate_path = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-promotion-gate.php'
			: dirname( __DIR__ ) . '/includes/ml/class-wp-mcp-ai-ml-promotion-gate.php';

		if ( file_exists( $gate_path ) ) {
			require_once $gate_path;
		}

		if ( class_exists( '\\Nvoos\\WordPress\\Adapter\\MlPayloadStore' ) ) {
			( new \Nvoos\WordPress\Adapter\MlPayloadStore() )->install();
		}
	}

	/**
	 * Reset filters and the eval run store.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_ml_event' );
		if ( class_exists( 'WP_MCP_AI_Eval_Run_Store' ) && method_exists( 'WP_MCP_AI_Eval_Run_Store', 'reset_instance' ) ) {
			WP_MCP_AI_Eval_Run_Store::reset_instance();
		}
		parent::tearDown();
	}

	/**
	 * Build a model card.
	 *
	 * @param array $features Visible feature names.
	 * @param array $pii      PII flags.
	 * @param array $caveats  Caveats.
	 * @param array $metrics  Metrics.
	 * @return ModelCard
	 */
	private function card( array $features, array $pii = array(), array $caveats = array(), array $metrics = array() ) {
		return new ModelCard(
			'Test use',
			'Test scope',
			array( 'features' => $features ),
			array(),
			100,
			count( $features ),
			'y',
			$metrics,
			array(),
			array(),
			array(),
			$caveats,
			$pii
		);
	}

	/**
	 * Build an artifact.
	 *
	 * @param string         $id        Artifact id.
	 * @param array          $metrics   Metrics.
	 * @param ModelCard|null $card      Model card.
	 * @param string         $algorithm Algorithm.
	 * @param array          $payload   Payload.
	 * @return ModelArtifact
	 */
	private function artifact( $id, array $metrics, $card, $algorithm = 'logistic_regression', array $payload = array( 'weights' => array( 1.0 ) ) ) {
		return new ModelArtifact(
			$id,
			$algorithm,
			1,
			array(),
			7,
			new FeatureSpec( array( 'x' ) ),
			$metrics,
			$payload,
			'2026-01-01',
			ModelArtifact::SCHEMA_VERSION,
			null,
			null,
			'3.1.0',
			null,
			$card
		);
	}

	/**
	 * The first model for an alias is admitted without a gain comparison.
	 */
	public function test_admit_accepts_first_model(): void {
		$metrics = array( 'accuracy' => 0.9 );
		$report  = WP_MCP_AI_ML_Promotion_Gate::admit( $this->artifact( 'm1', $metrics, $this->card( array( 'x' ), array(), array(), $metrics ) ) );

		$this->assertTrue( $report['admitted'] );
		$this->assertSame( 'no_incumbent', $report['reason'] );
		$this->assertSame( 'accuracy', $report['metric'] );
	}

	/**
	 * Structural failures fail closed.
	 */
	public function test_admit_rejects_invalid_artifacts(): void {
		$metrics = array( 'accuracy' => 0.9 );
		$card    = $this->card( array( 'x' ), array(), array(), $metrics );

		$no_payload = WP_MCP_AI_ML_Promotion_Gate::admit( $this->artifact( 'm1', $metrics, $card, 'logistic_regression', array() ) );
		$this->assertFalse( $no_payload['admitted'] );
		$this->assertSame( 'invalid_payload', $no_payload['reason'] );

		$no_card = WP_MCP_AI_ML_Promotion_Gate::admit( $this->artifact( 'm1', $metrics, null ) );
		$this->assertFalse( $no_card['admitted'] );
		$this->assertSame( 'missing_model_card', $no_card['reason'] );

		$bad_algorithm = WP_MCP_AI_ML_Promotion_Gate::admit( $this->artifact( 'm1', $metrics, $card, 'not_an_algorithm' ) );
		$this->assertFalse( $bad_algorithm['admitted'] );
		$this->assertSame( 'unsupported_algorithm', $bad_algorithm['reason'] );
	}

	/**
	 * PII flags must be redacted from the visible factors.
	 */
	public function test_admit_rejects_unredacted_pii(): void {
		$metrics = array( 'accuracy' => 0.9 );

		$leaked = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'm1', $metrics, $this->card( array( 'x', 'email' ), array( 'email' ), array( 'pii_features_redacted' ), $metrics ) )
		);
		$this->assertFalse( $leaked['admitted'] );
		$this->assertSame( 'pii_features_not_redacted', $leaked['reason'] );

		$missing_caveat = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'm1', $metrics, $this->card( array( 'x' ), array( 'email' ), array(), $metrics ) )
		);
		$this->assertFalse( $missing_caveat['admitted'] );
		$this->assertSame( 'pii_caveat_missing', $missing_caveat['reason'] );

		$clean = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'm1', $metrics, $this->card( array( 'x' ), array( 'email' ), array( 'pii_features_redacted' ), $metrics ) )
		);
		$this->assertTrue( $clean['admitted'] );
	}

	/**
	 * A candidate must beat the incumbent on the comparison metric.
	 */
	public function test_admit_requires_marginal_gain(): void {
		$incumbent_metrics = array( 'accuracy' => 0.9 );
		$incumbent         = $this->artifact( 'm1', $incumbent_metrics, $this->card( array( 'x' ), array(), array(), $incumbent_metrics ) );

		$worse_metrics = array( 'accuracy' => 0.8 );
		$worse         = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'm2', $worse_metrics, $this->card( array( 'x' ), array(), array(), $worse_metrics ) ),
			$incumbent
		);
		$this->assertFalse( $worse['admitted'] );
		$this->assertSame( 'marginal_gain_below_threshold', $worse['reason'] );
		$this->assertEqualsWithDelta( -0.1, $worse['marginal_gain'], 1.0e-9 );

		$better_metrics = array( 'accuracy' => 0.95 );
		$better         = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'm3', $better_metrics, $this->card( array( 'x' ), array(), array(), $better_metrics ) ),
			$incumbent
		);
		$this->assertTrue( $better['admitted'] );
		$this->assertEqualsWithDelta( 0.05, $better['marginal_gain'], 1.0e-9 );
	}

	/**
	 * Lower-is-better metrics invert the gain direction.
	 */
	public function test_admit_handles_lower_is_better_metric(): void {
		$incumbent_metrics = array( 'rmse' => 1.0 );
		$incumbent         = $this->artifact( 'm1', $incumbent_metrics, $this->card( array( 'x' ), array(), array(), $incumbent_metrics ) );

		$candidate_metrics = array( 'rmse' => 0.9 );
		$report            = WP_MCP_AI_ML_Promotion_Gate::admit(
			$this->artifact( 'm2', $candidate_metrics, $this->card( array( 'x' ), array(), array(), $candidate_metrics ) ),
			$incumbent,
			array( 'metric' => 'rmse' )
		);

		$this->assertTrue( $report['admitted'] );
		$this->assertEqualsWithDelta( 0.1, $report['marginal_gain'], 1.0e-9 );
	}

	/**
	 * Verification fails when the latest run regressed against the baseline.
	 */
	public function test_verify_detects_regression(): void {
		if ( ! class_exists( 'WP_MCP_AI_Eval_Run_Store' ) ) {
			$this->markTestSkipped( 'Eval run store is not loaded.' );
		}

		$store = WP_MCP_AI_Eval_Run_Store::get_instance();
		$slug  = 'ml-model-quality';
		$now   = time();

		foreach ( array( 30, 20, 10 ) as $offset ) {
			$store->record(
				$slug,
				array(
					'pass_rate'       => 0.9,
					'error_rate'      => 0.1,
					'abstention_rate' => 0.0,
				),
				$now - $offset,
				array(
					'artifact_type' => 'ml_model',
					'artifact_id'   => 'm1',
				)
			);
		}

		$store->record(
			$slug,
			array(
				'pass_rate'       => 0.1,
				'error_rate'      => 0.9,
				'abstention_rate' => 0.0,
			),
			$now,
			array(
				'artifact_type' => 'ml_model',
				'artifact_id'   => 'm1',
			)
		);

		$metrics = array( 'accuracy' => 0.95 );
		$report  = WP_MCP_AI_ML_Promotion_Gate::verify( $this->artifact( 'm1', $metrics, $this->card( array( 'x' ), array(), array(), $metrics ) ) );

		$this->assertFalse( $report['verified'] );
		$this->assertSame( 'regression_detected', $report['reason'] );
		$this->assertSame( 4, $report['runs'] );
	}

	/**
	 * Verification passes on stable history and on cold start.
	 */
	public function test_verify_passes_stable_and_cold_start(): void {
		if ( ! class_exists( 'WP_MCP_AI_Eval_Run_Store' ) ) {
			$this->markTestSkipped( 'Eval run store is not loaded.' );
		}

		$metrics  = array( 'accuracy' => 0.95 );
		$artifact = $this->artifact( 'm1', $metrics, $this->card( array( 'x' ), array(), array(), $metrics ) );

		$cold = WP_MCP_AI_ML_Promotion_Gate::verify( $artifact );
		$this->assertTrue( $cold['verified'] );
		$this->assertSame( 'no_history', $cold['reason'] );

		$store = WP_MCP_AI_Eval_Run_Store::get_instance();
		$now   = time();
		foreach ( array( 20, 10, 0 ) as $offset ) {
			$store->record(
				'ml-model-quality',
				array(
					'pass_rate'       => 0.9,
					'error_rate'      => 0.1,
					'abstention_rate' => 0.0,
				),
				$now - $offset,
				array(
					'artifact_type' => 'ml_model',
					'artifact_id'   => 'm1',
				)
			);
		}

		$stable = WP_MCP_AI_ML_Promotion_Gate::verify( $artifact );
		$this->assertTrue( $stable['verified'] );
		$this->assertSame( 'within_thresholds', $stable['reason'] );
	}

	/**
	 * Promotion requires an authorized actor or an explicit system context.
	 */
	public function test_promote_requires_authorization(): void {
		$no_context = WP_MCP_AI_ML_Promotion_Gate::promote( 'm1', 'champion', array( 'actor_id' => 0 ) );
		$this->assertWPError( $no_context );
		$this->assertSame( 'wp_mcp_ai_ml_promotion_forbidden', $no_context->get_error_code() );

		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$forbidden  = WP_MCP_AI_ML_Promotion_Gate::promote( 'm1', 'champion', array( 'actor_id' => $subscriber ) );
		$this->assertWPError( $forbidden );
		$this->assertSame( 'wp_mcp_ai_ml_promotion_forbidden', $forbidden->get_error_code() );
	}

	/**
	 * The is_approved helper ties an alias to the admitted model id.
	 */
	public function test_is_approved_tracks_alias_target(): void {
		update_option( WP_MCP_AI_ML_Promotion_Gate::ADMITTED_OPTION, array( 'champion' => 'm1' ), false );

		$this->assertTrue( WP_MCP_AI_ML_Promotion_Gate::is_approved( 'champion' ) );
		$this->assertTrue( WP_MCP_AI_ML_Promotion_Gate::is_approved( 'champion', 'm1' ) );
		$this->assertFalse( WP_MCP_AI_ML_Promotion_Gate::is_approved( 'champion', 'm2' ) );
		$this->assertFalse( WP_MCP_AI_ML_Promotion_Gate::is_approved( 'candidate' ) );
	}

	/**
	 * A gated promotion moves the alias and records the learning log.
	 */
	public function test_promote_moves_alias_after_gates(): void {
		if ( ! class_exists( '\\Nvoos\\WordPress\\Adapter\\MlModelStore' ) || ! class_exists( '\\Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' ) ) {
			$this->markTestSkipped( 'ML store or engine is not loaded.' );
		}

		$store = new \Nvoos\WordPress\Adapter\MlModelStore();

		$incumbent_metrics = array( 'accuracy' => 0.7 );
		$incumbent         = $this->artifact( 'incumbent', $incumbent_metrics, $this->card( array( 'x' ), array(), array(), $incumbent_metrics ) );
		$saved_incumbent   = $store->save( $incumbent );
		$store->promote( $saved_incumbent->id(), 'champion' );

		$candidate_metrics = array( 'accuracy' => 0.95 );
		$candidate         = $this->artifact( 'candidate', $candidate_metrics, $this->card( array( 'x' ), array(), array(), $candidate_metrics ) );
		$saved_candidate   = $store->save( $candidate );

		$result = WP_MCP_AI_ML_Promotion_Gate::promote(
			$saved_candidate->id(),
			'champion',
			array(
				'system' => true,
				'reason' => 'test',
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['promoted'] );
		$this->assertSame( $saved_incumbent->id(), $result['previous_id'] );
		$this->assertSame( $saved_candidate->id(), $store->resolveAlias( 'champion' ) );
		$this->assertTrue( WP_MCP_AI_ML_Promotion_Gate::is_approved( 'champion', $saved_candidate->id() ) );

		$log = get_option( WP_MCP_AI_ML_Promotion_Gate::LOG_OPTION, array() );
		$this->assertIsArray( $log );
		$this->assertSame( $saved_candidate->id(), $log[0]['model_id'] );
		$this->assertSame( 'test', $log[0]['reason'] );
	}

	/**
	 * Rollback restores a weaker previous model and keeps it admitted.
	 */
	public function test_rollback_restores_previous_model(): void {
		if ( ! class_exists( '\\Nvoos\\WordPress\\Adapter\\MlModelStore' ) || ! class_exists( '\\Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' ) ) {
			$this->markTestSkipped( 'ML store or engine is not loaded.' );
		}

		$store = new \Nvoos\WordPress\Adapter\MlModelStore();

		$incumbent_metrics = array( 'accuracy' => 0.7 );
		$incumbent         = $this->artifact( 'incumbent', $incumbent_metrics, $this->card( array( 'x' ), array(), array(), $incumbent_metrics ) );
		$saved_incumbent   = $store->save( $incumbent );
		$store->promote( $saved_incumbent->id(), 'champion' );

		$candidate_metrics = array( 'accuracy' => 0.95 );
		$candidate         = $this->artifact( 'candidate', $candidate_metrics, $this->card( array( 'x' ), array(), array(), $candidate_metrics ) );
		$saved_candidate   = $store->save( $candidate );

		$promoted = WP_MCP_AI_ML_Promotion_Gate::promote(
			$saved_candidate->id(),
			'champion',
			array( 'system' => true )
		);
		$this->assertIsArray( $promoted );

		// A plain re-promotion of the weaker model is refused.
		$refused = WP_MCP_AI_ML_Promotion_Gate::promote(
			$saved_incumbent->id(),
			'champion',
			array( 'system' => true )
		);
		$this->assertWPError( $refused );
		$this->assertSame( 'wp_mcp_ai_ml_promotion_not_admitted', $refused->get_error_code() );

		$result = WP_MCP_AI_ML_Promotion_Gate::rollback(
			'champion',
			$saved_incumbent->id(),
			array( 'system' => true )
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['promoted'] );
		$this->assertSame( 'rollback', $result['admission']['reason'] );
		$this->assertSame( 'rollback', $result['verification']['reason'] );
		$this->assertSame( $saved_candidate->id(), $result['previous_id'] );
		$this->assertSame( $saved_incumbent->id(), $store->resolveAlias( 'champion' ) );
		$this->assertTrue( WP_MCP_AI_ML_Promotion_Gate::is_approved( 'champion', $saved_incumbent->id() ) );

		$log = get_option( WP_MCP_AI_ML_Promotion_Gate::LOG_OPTION, array() );
		$this->assertSame( 'rollback', $log[0]['reason'] );
		$this->assertSame( $saved_incumbent->id(), $log[0]['model_id'] );
	}
}
