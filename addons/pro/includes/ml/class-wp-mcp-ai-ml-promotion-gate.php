<?php
/**
 * ML model promotion gate.
 *
 * Implements the Proposal 176 Epic 5 lifecycle: a candidate must pass a
 * structural/PII/marginal-gain admission gate and an eval-history verification
 * gate before the `champion` or `tool-scorer` alias moves. Promotion uses the
 * existing model store and eval run store; it does not add a deployment system.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.1.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Ml\Service\MetricDirection;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;

/**
 * Promotion admission and verification gates.
 */
class WP_MCP_AI_ML_Promotion_Gate {

	/**
	 * Option holding the alias → admitted model id map.
	 */
	const ADMITTED_OPTION = 'wp_mcp_ai_ml_admitted_aliases';

	/**
	 * Option holding the append-only promotion log.
	 */
	const LOG_OPTION = 'wp_mcp_ai_ml_promotion_log';

	/**
	 * Maximum promotion log entries retained.
	 */
	const MAX_LOG = 50;

	/**
	 * Metrics where a lower value is better.
	 *
	 * Retained for callers that referenced it. Admission itself now delegates
	 * to `MetricDirection`, so a prefixed metric such as `val_rmse` is also
	 * read as lower-is-better.
	 */
	const LOWER_IS_BETTER = array( 'rmse', 'mae', 'mape', 'log_loss', 'brier', 'brier_score' );

	/**
	 * Whether promotion must be backed by frozen evidence.
	 *
	 * An artifact trained under a dataset contract always needs evidence: the
	 * contract is a claim about the population, and evidence is what makes the
	 * claim checkable. Artifacts without one keep the pre-contract path, so an
	 * upgrade does not strand models that were never trained under a contract.
	 *
	 * The filter exists for estates that want evidence required everywhere
	 * before every model carries a contract.
	 *
	 * @param ModelArtifact $artifact Candidate artifact.
	 * @return bool
	 */
	private static function evidence_required( ModelArtifact $artifact ) {
		if ( null !== $artifact->datasetContract() ) {
			return true;
		}

		/**
		 * Filter whether every promotion requires frozen evidence.
		 *
		 * @param bool          $required Default false.
		 * @param ModelArtifact $artifact Candidate artifact.
		 */
		return (bool) apply_filters( 'wp_mcp_ai_ml_require_evidence', false, $artifact );
	}

	/**
	 * Verify that frozen evidence backs a candidate.
	 *
	 * @param ModelArtifact $artifact Candidate artifact.
	 * @return array{ok:bool,reason:string,errors:list<string>,run_id:string|null}
	 */
	private static function evidence_check( ModelArtifact $artifact ) {
		$report = array(
			'ok'     => false,
			'reason' => 'evidence_unavailable',
			'errors' => array(),
			'run_id' => null,
		);

		if ( ! class_exists( 'WP_MCP_AI_ML_Evidence_Store' ) ) {
			return $report;
		}

		$evidence = WP_MCP_AI_ML_Evidence_Store::latest_for_artifact( $artifact->id() );
		if ( null === $evidence ) {
			$report['reason'] = 'missing_evidence';

			return $report;
		}

		$report['run_id'] = $evidence->runId();
		$verdict          = $evidence->verify( $artifact );
		$report['errors'] = $verdict['errors'];

		if ( empty( $verdict['valid'] ) ) {
			$report['reason'] = 'evidence_mismatch';

			return $report;
		}

		$report['ok']     = true;
		$report['reason'] = 'verified';

		return $report;
	}

	/**
	 * Whether a candidate must beat its simple-model baseline.
	 *
	 * The baseline policy already records a reference model's holdout metrics on
	 * every supervised run. Requiring a positive gain is still opt-in: on a small
	 * or noisy holdout a legitimate candidate can lose to the simpler model by a
	 * hair, and blocking promotion on that would teach operators to disable the
	 * gate. Estates that want the stricter reading turn it on deliberately.
	 *
	 * @param ModelArtifact $artifact Candidate artifact.
	 * @return bool
	 */
	private static function baseline_gain_required( ModelArtifact $artifact ) {
		/**
		 * Filter whether promotion requires a positive gain over the simple-model baseline.
		 *
		 * @param bool          $required Default false.
		 * @param ModelArtifact $artifact Candidate artifact.
		 */
		return (bool) apply_filters( 'wp_mcp_ai_ml_require_baseline_gain', false, $artifact );
	}

	/**
	 * Maximum acceptable full-run runtime in milliseconds.
	 *
	 * Zero means the check is disabled. The cap is read from the model card,
	 * not the eval run store, because the card travels with the artifact and is
	 * what an operator reads.
	 *
	 * @param ModelArtifact $artifact Candidate artifact.
	 * @return int
	 */
	private static function max_runtime_ms( ModelArtifact $artifact ) {
		/**
		 * Filter the maximum acceptable full-run runtime, in milliseconds.
		 *
		 * @param int           $max_runtime_ms Default 0 (disabled).
		 * @param ModelArtifact $artifact       Candidate artifact.
		 */
		return max( 0, (int) apply_filters( 'wp_mcp_ai_ml_max_runtime_ms', 0, $artifact ) );
	}

	/**
	 * Run the opt-in policy checks: baseline gain and runtime cap.
	 *
	 * Both are off by default. When enabled but unverifiable, the result is a
	 * distinct reason (`baseline_unavailable`, `runtime_unavailable`) rather
	 * than a pass: an operator who asked for the gate is entitled to know the
	 * evidence was not there. Never reports a zero in place of a missing value.
	 *
	 * @param ModelArtifact $artifact Candidate artifact.
	 * @return array{ok:bool,reason:string,baseline_gain:float|null,baseline_gain_status:string,runtime_ms:int|null,runtime_status:string,max_runtime_ms:int}
	 */
	private static function policy_check( ModelArtifact $artifact ) {
		$card = $artifact->modelCard();
		$data = null !== $card ? $card->toArray() : array();
		$data = isset( $data['evaluation_data'] ) && is_array( $data['evaluation_data'] )
			? $data['evaluation_data']
			: array();

		$report = array(
			'ok'                   => true,
			'reason'               => 'ok',
			'baseline_gain'        => null,
			'baseline_gain_status' => 'not_required',
			'runtime_ms'           => null,
			'runtime_status'       => 'not_required',
			'max_runtime_ms'       => self::max_runtime_ms( $artifact ),
		);

		if ( $report['max_runtime_ms'] > 0 ) {
			$report['runtime_ms'] = isset( $data['runtime_ms'] ) && is_numeric( $data['runtime_ms'] )
				? max( 0, (int) $data['runtime_ms'] )
				: null;

			if ( null === $report['runtime_ms'] ) {
				$report['ok']             = false;
				$report['reason']         = 'runtime_unavailable';
				$report['runtime_status'] = 'unavailable';

				return $report;
			}

			if ( $report['runtime_ms'] > $report['max_runtime_ms'] ) {
				$report['ok']             = false;
				$report['reason']         = 'runtime_exceeded';
				$report['runtime_status'] = 'exceeded';

				return $report;
			}

			$report['runtime_status'] = 'verified';
		}

		if ( ! self::baseline_gain_required( $artifact ) ) {
			return $report;
		}

		$baseline = isset( $data['model_baseline'] ) && is_array( $data['model_baseline'] )
			? $data['model_baseline']
			: array();
		$gain     = isset( $baseline['gain'] ) && is_numeric( $baseline['gain'] )
			? (float) $baseline['gain']
			: null;

		$report['baseline_gain'] = $gain;

		if ( null === $gain ) {
			$report['ok']                   = false;
			$report['reason']               = 'baseline_unavailable';
			$report['baseline_gain_status'] = 'unavailable';

			return $report;
		}

		if ( $gain <= 0.0 ) {
			$report['ok']                   = false;
			$report['reason']               = 'below_baseline';
			$report['baseline_gain_status'] = 'below_baseline';

			return $report;
		}

		$report['baseline_gain_status'] = 'verified';

		return $report;
	}

	/**
	 * Run the admission gate.
	 *
	 * @param mixed $candidate Candidate artifact.
	 * @param mixed $incumbent Current alias holder, when one exists.
	 * @param array $options   `metric`, `min_gain`.
	 * @return array Admission report.
	 */
	public static function admit( $candidate, $incumbent = null, array $options = array() ) {
		$report = array(
			'admitted'             => false,
			'reason'               => 'ok',
			'checks'               => array(
				'structural'    => false,
				'pii'           => false,
				'evidence'      => false,
				'baseline_gain' => false,
				'runtime'       => false,
				'marginal_gain' => false,
			),
			'metric'               => null,
			'candidate_metric'     => null,
			'incumbent_metric'     => null,
			'marginal_gain'        => null,
			'min_gain'             => max( 0.0, (float) ( $options['min_gain'] ?? 0.0 ) ),
			'incumbent_id'         => null,
			'evidence_status'      => 'not_required',
			'evidence_errors'      => array(),
			'evidence_run_id'      => null,
			'baseline_gain'        => null,
			'baseline_gain_status' => 'not_required',
			'runtime_ms'           => null,
			'runtime_status'       => 'not_required',
			'max_runtime_ms'       => 0,
		);

		if ( ! $candidate instanceof ModelArtifact ) {
			$report['reason'] = 'invalid_candidate';

			return $report;
		}

		if ( $incumbent instanceof ModelArtifact ) {
			$report['incumbent_id'] = $incumbent->id();
		}

		$structural = self::structural_check( $candidate );
		if ( true !== $structural ) {
			$report['reason'] = $structural;

			return $report;
		}
		$report['checks']['structural'] = true;

		$pii = self::pii_check( $candidate );
		if ( true !== $pii ) {
			$report['reason'] = $pii;

			return $report;
		}
		$report['checks']['pii'] = true;

		// Rollback re-admits a previously approved model. The candidate is
		// expected to be weaker than the current alias holder, so the gain and
		// verification checks are skipped; structural and PII checks still run.
		if ( ! empty( $options['rollback'] ) ) {
			$report['checks']['marginal_gain'] = true;
			$report['evidence_status']         = 'bypassed_rollback';
			$report['reason']                  = 'rollback';
			$report['admitted']                = true;

			return $report;
		}

		// A catalogued population is a claim; frozen evidence is what makes it
		// checkable, so a candidate trained under a contract cannot be admitted
		// on its metrics alone.
		if ( self::evidence_required( $candidate ) ) {
			$evidence                  = self::evidence_check( $candidate );
			$report['evidence_status'] = $evidence['reason'];
			$report['evidence_errors'] = $evidence['errors'];
			$report['evidence_run_id'] = $evidence['run_id'];

			if ( ! $evidence['ok'] ) {
				$report['reason'] = $evidence['reason'];

				return $report;
			}

			$report['checks']['evidence'] = true;
		}

		// Opt-in policy checks sit after evidence because a hash mismatch means
		// the card's numbers describe a different artifact, and before marginal
		// gain because "is this model even good enough" precedes "is it better
		// than the incumbent".
		$policy                         = self::policy_check( $candidate );
		$report['baseline_gain']        = $policy['baseline_gain'];
		$report['baseline_gain_status'] = $policy['baseline_gain_status'];
		$report['runtime_ms']           = $policy['runtime_ms'];
		$report['runtime_status']       = $policy['runtime_status'];
		$report['max_runtime_ms']       = $policy['max_runtime_ms'];

		if ( ! $policy['ok'] ) {
			$report['reason'] = $policy['reason'];

			return $report;
		}

		$report['checks']['baseline_gain'] = true;
		$report['checks']['runtime']       = true;

		$metric                     = self::metric_name( $candidate, $options );
		$candidate_meta             = self::metric_value( $candidate, $metric );
		$report['metric']           = $metric;
		$report['candidate_metric'] = $candidate_meta;

		if ( null === $candidate_meta ) {
			$report['reason'] = 'missing_candidate_metric';

			return $report;
		}

		// Cold start: the first model for an alias has no incumbent to beat.
		if ( ! $incumbent instanceof ModelArtifact ) {
			$report['checks']['marginal_gain'] = true;
			$report['reason']                  = 'no_incumbent';
			$report['admitted']                = true;

			return $report;
		}

		$incumbent_meta             = self::metric_value( $incumbent, $metric );
		$report['incumbent_metric'] = $incumbent_meta;

		if ( null === $incumbent_meta ) {
			$report['reason'] = 'missing_incumbent_metric';

			return $report;
		}

		// Positive gain means the candidate is better, whichever direction the
		// metric runs in. One rule for baseline, comparison, suite and gate.
		$gain = MetricDirection::gain( $metric, (float) $incumbent_meta, (float) $candidate_meta );

		$report['marginal_gain'] = round( $gain, 6 );

		if ( $gain < $report['min_gain'] ) {
			$report['reason'] = 'marginal_gain_below_threshold';

			return $report;
		}

		$report['checks']['marginal_gain'] = true;
		$report['reason']                  = 'admitted';
		$report['admitted']                = true;

		return $report;
	}

	/**
	 * Run the verification gate against eval run history.
	 *
	 * The newest recorded run is the current summary; every older run for the
	 * same artifact forms the baseline. The existing regression detector decides.
	 *
	 * @param mixed $candidate Candidate artifact.
	 * @param array $options   Optional detector threshold overrides.
	 * @return array Verification report.
	 */
	public static function verify( $candidate, array $options = array() ) {
		$report = array(
			'verified'        => false,
			'reason'          => 'ok',
			'runs'            => 0,
			'detector'        => array(),
			'evidence_status' => 'not_required',
			'evidence_errors' => array(),
			'evidence_run_id' => null,
		);

		if ( ! $candidate instanceof ModelArtifact ) {
			$report['reason'] = 'invalid_candidate';

			return $report;
		}

		// A rollback is escaping a regression, so the eval-history gate must
		// not block it. Structural and PII admission already ran.
		if ( ! empty( $options['rollback'] ) ) {
			$report['verified']        = true;
			$report['reason']          = 'rollback';
			$report['evidence_status'] = 'bypassed_rollback';

			return $report;
		}

		// Evidence is checked before run history: a hash mismatch means the
		// metrics describe a different artifact, so comparing them with this
		// artifact's history would be meaningless.
		if ( self::evidence_required( $candidate ) ) {
			$evidence                  = self::evidence_check( $candidate );
			$report['evidence_status'] = $evidence['reason'];
			$report['evidence_errors'] = $evidence['errors'];
			$report['evidence_run_id'] = $evidence['run_id'];

			if ( ! $evidence['ok'] ) {
				$report['reason'] = $evidence['reason'];

				return $report;
			}
		}

		if ( ! class_exists( 'WP_MCP_AI_Eval_Run_Store' ) || ! class_exists( 'WP_MCP_AI_Eval_Regression_Detector' ) ) {
			$report['reason'] = 'eval_subsystem_unavailable';

			return $report;
		}

		$runs           = WP_MCP_AI_Eval_Run_Store::get_instance()->get_runs_for_artifact( 'ml_model', $candidate->id() );
		$report['runs'] = count( $runs );

		if ( count( $runs ) < 2 ) {
			// Cold start: the detector treats an empty baseline as no regression.
			$report['verified'] = true;
			$report['reason']   = 0 === count( $runs ) ? 'no_history' : 'insufficient_history';

			return $report;
		}

		$current  = self::normalize_summary( $runs[0] );
		$baseline = array();
		foreach ( array_slice( $runs, 1 ) as $run ) {
			$baseline[] = self::normalize_summary( $run );
		}

		$thresholds = $options;
		unset( $thresholds['actor_id'], $thresholds['system'], $thresholds['reason'], $thresholds['metric'], $thresholds['min_gain'] );

		$detector           = WP_MCP_AI_Eval_Regression_Detector::detect( $current, $baseline, $thresholds );
		$report['detector'] = $detector;

		if ( ! empty( $detector['is_regression'] ) ) {
			$report['reason'] = 'regression_detected';

			return $report;
		}

		$report['verified'] = true;
		$report['reason']   = 'within_thresholds';

		return $report;
	}

	/**
	 * Admit, verify, and promote a model to an alias.
	 *
	 * @param string $model_id Model id or alias.
	 * @param string $alias    Target alias.
	 * @param array  $options  `actor_id`, `system`, `metric`, `min_gain`, `rollback`, `reason`.
	 * @return array|WP_Error Promotion report.
	 */
	public static function promote( $model_id, $alias, array $options = array() ) {
		$actor = array_key_exists( 'actor_id', $options ) ? (int) $options['actor_id'] : get_current_user_id();
		if ( $actor > 0 && ! user_can( $actor, 'manage_options' ) ) {
			return new WP_Error(
				'wp_mcp_ai_ml_promotion_forbidden',
				__( 'You are not allowed to promote ML models.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( $actor <= 0 && empty( $options['system'] ) ) {
			return new WP_Error(
				'wp_mcp_ai_ml_promotion_forbidden',
				__( 'A promotion needs an authorized user or an explicit system context.', 'mcp-ai-wpoos-pro' )
			);
		}

		$alias    = sanitize_key( (string) $alias );
		$model_id = sanitize_text_field( (string) $model_id );

		if ( '' === $alias || '' === $model_id ) {
			return new WP_Error(
				'wp_mcp_ai_ml_promotion_invalid',
				__( 'A model id and alias are required to promote a model.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( ! class_exists( '\\Nvoos\\WordPress\\Adapter\\MlModelStore' ) ) {
			return new WP_Error(
				'wp_mcp_ai_ml_promotion_store_unavailable',
				__( 'The ML model store is not loaded.', 'mcp-ai-wpoos-pro' )
			);
		}

		$store     = new \Nvoos\WordPress\Adapter\MlModelStore();
		$resolved  = $store->resolveAlias( $model_id );
		$candidate = $store->load( null !== $resolved ? $resolved : $model_id );

		if ( ! $candidate instanceof ModelArtifact ) {
			return new WP_Error(
				'wp_mcp_ai_ml_promotion_model_not_found',
				__( 'The candidate model could not be loaded.', 'mcp-ai-wpoos-pro' )
			);
		}

		$incumbent_id = $store->resolveAlias( $alias );
		$incumbent    = null !== $incumbent_id ? $store->load( $incumbent_id ) : null;

		$admission = self::admit( $candidate, $incumbent, $options );
		if ( empty( $admission['admitted'] ) ) {
			return new WP_Error(
				'wp_mcp_ai_ml_promotion_not_admitted',
				sprintf(
					/* translators: %s: admission failure reason */
					__( 'The candidate failed admission: %s.', 'mcp-ai-wpoos-pro' ),
					(string) $admission['reason']
				),
				$admission
			);
		}

		$verification = self::verify( $candidate, $options );
		if ( empty( $verification['verified'] ) ) {
			return new WP_Error(
				'wp_mcp_ai_ml_promotion_verification_failed',
				sprintf(
					/* translators: %s: verification failure reason */
					__( 'The candidate failed verification: %s.', 'mcp-ai-wpoos-pro' ),
					(string) $verification['reason']
				),
				$verification
			);
		}

		$promoted = $store->promote( $candidate->id(), $alias );

		$card  = $candidate->modelCard();
		$entry = array(
			'model_id'        => $candidate->id(),
			'alias'           => $alias,
			'previous_id'     => $incumbent instanceof ModelArtifact ? $incumbent->id() : null,
			'algorithm'       => $candidate->algorithm(),
			'version'         => $candidate->version(),
			'seed'            => $candidate->seed(),
			'row_count'       => null !== $card ? (int) $card->toArray()['row_count'] : null,
			'approver'        => $actor,
			'metric'          => $admission['metric'],
			'marginal_gain'   => $admission['marginal_gain'],
			'verification'    => $verification['reason'],
			'evidence'        => $verification['evidence_status'] ?? 'not_required',
			'evidence_run_id' => $verification['evidence_run_id'] ?? null,
			'reason'          => sanitize_key( (string) ( $options['reason'] ?? ( ! empty( $options['rollback'] ) ? 'rollback' : 'manual' ) ) ),
			'promoted_at'     => time(),
		);

		self::record_promotion( $entry );

		/**
		 * Fires after a model passes both gates and an alias moves.
		 *
		 * @param string $alias Model alias.
		 * @param string $model_id Promoted model id.
		 * @param array  $entry Learning-log entry.
		 */
		do_action( 'wp_mcp_ai_ml_model_promoted', $alias, $candidate->id(), $entry );

		return array(
			'promoted'     => true,
			'model_id'     => $candidate->id(),
			'alias'        => $alias,
			'previous_id'  => $entry['previous_id'],
			'admission'    => $admission,
			'verification' => $verification,
			'approver'     => $actor,
			'version'      => $promoted->version(),
		);
	}

	/**
	 * Roll an alias back to a previously admitted model.
	 *
	 * A rollback is expected to be weaker than the model it replaces, so this
	 * skips the marginal-gain and eval-history verification gates while still
	 * enforcing authorization, structural validity, and PII compliance. The
	 * admitted-alias map is updated, so a rolled-back tool scorer stays active.
	 *
	 * @param string $alias    Target alias.
	 * @param string $model_id Model id to restore.
	 * @param array  $options  Promotion options.
	 * @return array|WP_Error Promotion report.
	 */
	public static function rollback( $alias, $model_id, array $options = array() ) {
		$options['rollback'] = true;

		if ( empty( $options['reason'] ) ) {
			$options['reason'] = 'rollback';
		}

		return self::promote( $model_id, $alias, $options );
	}

	/**
	 * Whether an alias currently points at an admitted model.
	 *
	 * @param string $alias    Alias name.
	 * @param string $model_id Optional expected model id.
	 * @return bool
	 */
	public static function is_approved( $alias, $model_id = '' ) {
		$map = get_option( self::ADMITTED_OPTION, array() );
		if ( ! is_array( $map ) ) {
			return false;
		}

		$alias = sanitize_key( (string) $alias );
		if ( '' === $alias || ! isset( $map[ $alias ] ) ) {
			return false;
		}

		if ( '' !== (string) $model_id && (string) $map[ $alias ] !== (string) $model_id ) {
			return false;
		}

		return true;
	}

	/**
	 * Structural validity check.
	 *
	 * @param ModelArtifact $artifact Artifact.
	 * @return true|string Failure reason, or true.
	 */
	private static function structural_check( ModelArtifact $artifact ) {
		if ( '' === $artifact->id() ) {
			return 'invalid_id';
		}

		if ( $artifact->featureSpec()->names() === array() ) {
			return 'invalid_features';
		}

		if ( $artifact->payload() === array() ) {
			return 'invalid_payload';
		}

		if ( ! in_array( $artifact->schemaVersion(), ModelArtifact::SUPPORTED_SCHEMA_VERSIONS, true ) ) {
			return 'unsupported_schema';
		}

		if ( ! class_exists( '\\Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' ) ) {
			return 'engine_unavailable';
		}

		if ( ! \Nvoos\Core\Infrastructure\Ml\EstimatorFactory::isSupported( $artifact->algorithm() ) ) {
			return 'unsupported_algorithm';
		}

		return true;
	}

	/**
	 * PII compliance check.
	 *
	 * @param ModelArtifact $artifact Artifact.
	 * @return true|string Failure reason, or true.
	 */
	private static function pii_check( ModelArtifact $artifact ) {
		$card = $artifact->modelCard();
		if ( null === $card ) {
			return 'missing_model_card';
		}

		$card_data = $card->toArray();
		$visible   = isset( $card_data['factors']['features'] ) && is_array( $card_data['factors']['features'] )
			? $card_data['factors']['features']
			: array();
		$pii       = isset( $card_data['pii_flags'] ) && is_array( $card_data['pii_flags'] ) ? $card_data['pii_flags'] : array();
		$caveats   = isset( $card_data['caveats'] ) && is_array( $card_data['caveats'] ) ? $card_data['caveats'] : array();
		$leaked    = array_intersect( $pii, $visible );

		if ( array() !== $leaked ) {
			return 'pii_features_not_redacted';
		}

		if ( array() !== $pii && ! in_array( 'pii_features_redacted', $caveats, true ) ) {
			return 'pii_caveat_missing';
		}

		return true;
	}

	/**
	 * Resolve the comparison metric.
	 *
	 * @param ModelArtifact $artifact Artifact.
	 * @param array         $options  Options.
	 * @return string
	 */
	private static function metric_name( ModelArtifact $artifact, array $options ) {
		if ( isset( $options['metric'] ) && '' !== (string) $options['metric'] ) {
			return sanitize_key( (string) $options['metric'] );
		}

		$algorithm = $artifact->algorithm();
		if ( 'linear_regression' === $algorithm ) {
			return 'r2';
		}

		if ( 'k_means' === $algorithm ) {
			return 'silhouette';
		}

		return 'accuracy';
	}

	/**
	 * Read a numeric metric from an artifact.
	 *
	 * @param ModelArtifact $artifact Artifact.
	 * @param string        $metric   Metric key.
	 * @return float|null
	 */
	private static function metric_value( ModelArtifact $artifact, $metric ) {
		$metrics = $artifact->metrics();
		if ( ! isset( $metrics[ $metric ] ) || ! is_numeric( $metrics[ $metric ] ) ) {
			return null;
		}

		return (float) $metrics[ $metric ];
	}

	/**
	 * Normalise an eval run into detector fields.
	 *
	 * @param array $run Stored run.
	 * @return array
	 */
	private static function normalize_summary( $run ) {
		$summary = isset( $run['summary'] ) && is_array( $run['summary'] ) ? $run['summary'] : array();

		return array(
			'pass_rate'       => isset( $summary['pass_rate'] ) ? (float) $summary['pass_rate'] : 0.0,
			'error_rate'      => isset( $summary['error_rate'] ) ? (float) $summary['error_rate'] : 0.0,
			'abstention_rate' => isset( $summary['abstention_rate'] ) ? (float) $summary['abstention_rate'] : 0.0,
		);
	}

	/**
	 * Persist the admitted alias map and the learning log.
	 *
	 * @param array $entry Learning-log entry.
	 * @return void
	 */
	private static function record_promotion( array $entry ) {
		$map = get_option( self::ADMITTED_OPTION, array() );
		if ( ! is_array( $map ) ) {
			$map = array();
		}

		$map[ $entry['alias'] ] = $entry['model_id'];
		update_option( self::ADMITTED_OPTION, $map, false );

		$log = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift( $log, $entry );
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::MAX_LOG ), false );

		do_action( 'wp_mcp_ai_ml_event', 'ml.model.promoted', $entry );
	}
}
