<?php
/**
 * ML model quality eval suite.
 *
 * Registers the `ml-model-quality` suite so model runs are visible in the
 * harness dashboard, and records run summaries into the existing eval run
 * store. The regression detector consumes those summaries unchanged.
 *
 * The suite intentionally has no static cases: a model run is a batch of
 * labelled rows, not a prompt/verifier pair. The suite is the discoverability
 * and storage surface; `record_model_run()` is the execution path.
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

use Nvoos\Core\Domain\Ml\ValueObject\EvalEvidence;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;

/**
 * ML model quality suite.
 */
class WP_MCP_AI_ML_Eval_Suite {

	public const SLUG = 'ml-model-quality';

	/**
	 * Metric definition version reported on every run.
	 *
	 * Bump when a metric formula changes. Evidence records carry the version
	 * they were measured under, so a later comparison cannot silently mix two
	 * definitions.
	 */
	public const METRIC_VERSION = '1.0.0';

	/**
	 * Register the suite with the harness registry.
	 *
	 * @param mixed $registry Eval suite registry.
	 * @return void
	 */
	public static function register( $registry ) {
		if ( ! $registry instanceof WP_MCP_AI_Eval_Suite_Registry ) {
			return;
		}

		$registry->register(
			array(
				'slug'          => self::SLUG,
				'label'         => __( 'ML Model Quality', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Classical ML model quality runs recorded by ml_train and ml_evaluate. Pass rate maps accuracy, R², or silhouette into the regression detector.', 'mcp-ai-wpoos-pro' ),
				'artifact_type' => 'ml_model',
				'tags'          => array( 'ml', 'model-quality', 'predictive' ),
				'cases'         => array(),
			)
		);
	}

	/**
	 * Record a model run and compare it with the trailing baseline.
	 *
	 * @param ModelArtifact     $artifact Model artifact.
	 * @param array             $metrics  Evaluation metrics.
	 * @param int               $samples  Number of evaluated rows.
	 * @param string            $source   `train` or `evaluate`.
	 * @param EvalEvidence|null $evidence Frozen evidence for this run.
	 * @return array|null
	 */
	public static function record_model_run( ModelArtifact $artifact, array $metrics, $samples, $source = 'train', ?EvalEvidence $evidence = null ) {
		if ( ! class_exists( 'WP_MCP_AI_Eval_Run_Store' ) || ! class_exists( 'WP_MCP_AI_Eval_Regression_Detector' ) ) {
			return null;
		}

		$store    = WP_MCP_AI_Eval_Run_Store::get_instance();
		$baseline = $store->get_recent( self::SLUG, 20 );
		$summary  = self::summary( $artifact, $metrics, (int) $samples, $source, $evidence );

		$store->record(
			self::SLUG,
			$summary,
			time(),
			array(
				'artifact_type' => 'ml_model',
				'artifact_id'   => $artifact->id(),
			)
		);

		$regression = WP_MCP_AI_Eval_Regression_Detector::detect( $summary, $baseline );

		return array(
			'summary'    => $summary,
			'regression' => $regression,
			'evidence'   => null !== $evidence ? $evidence->toArray() : null,
		);
	}

	/**
	 * Build the run summary consumed by the store and detector.
	 *
	 * The detector reads only `pass_rate`, `error_rate`, and
	 * `abstention_rate`; every other key is provenance for operators and for
	 * the evidence store.
	 *
	 * @param ModelArtifact     $artifact Model artifact.
	 * @param array             $metrics  Metrics.
	 * @param int               $samples  Row count.
	 * @param string            $source   Source.
	 * @param EvalEvidence|null $evidence Frozen evidence.
	 * @return array
	 */
	private static function summary( ModelArtifact $artifact, array $metrics, $samples, $source, ?EvalEvidence $evidence = null ) {
		$pass_rate   = self::pass_rate( $artifact->algorithm(), $metrics );
		$contract    = $artifact->datasetContract();
		$degradation = null !== $evidence ? $evidence->degradation() : array();

		return array(
			'pass_rate'         => $pass_rate,
			'error_rate'        => 1.0 - $pass_rate,
			'abstention_rate'   => 0.0,
			'model_id'          => $artifact->id(),
			'algorithm'         => $artifact->algorithm(),
			'samples'           => $samples,
			'source'            => sanitize_key( (string) $source ),
			'recorded_at'       => time(),
			'metrics'           => $metrics,
			'baseline_metrics'  => null !== $evidence ? $evidence->baseline() : array(),
			'dataset_hash'      => $artifact->trainingDataHash(),
			'contract_hash'     => null !== $contract ? $contract->contentHash() : null,
			'metric_version'    => null !== $evidence ? $evidence->metricVersion() : self::METRIC_VERSION,
			'runtime_ms'        => null !== $evidence ? $evidence->runtimeMs() : 0,
			'degradation_worst' => isset( $degradation['worst_case'] ) ? $degradation['worst_case'] : null,
			'degradation_delta' => isset( $degradation['worst_delta'] ) ? $degradation['worst_delta'] : null,
			'evidence'          => null !== $evidence ? $evidence->toArray() : null,
		);
	}

	/**
	 * Map a model metric to a 0..1 pass rate.
	 *
	 * @param string $algorithm Algorithm key.
	 * @param array  $metrics   Metrics.
	 * @return float
	 */
	private static function pass_rate( $algorithm, array $metrics ) {
		unset( $algorithm );

		if ( isset( $metrics['accuracy'] ) ) {
			return self::clamp( (float) $metrics['accuracy'] );
		}

		if ( isset( $metrics['r2'] ) ) {
			return self::clamp( (float) $metrics['r2'] );
		}

		if ( isset( $metrics['silhouette'] ) && null !== $metrics['silhouette'] ) {
			return self::clamp( (float) $metrics['silhouette'] );
		}

		return 0.0;
	}

	/**
	 * Clamp to 0..1.
	 *
	 * @param float $value Value.
	 * @return float
	 */
	private static function clamp( $value ) {
		return max( 0.0, min( 1.0, $value ) );
	}
}
