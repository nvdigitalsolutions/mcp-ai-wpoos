<?php
/**
 * Pro ML service: train, persist, predict, evaluate.
 *
 * Thin WordPress boundary over the shared framework-agnostic `MlService` in
 * `nvoos/core`. This class owns capability-facing error mapping and harness
 * recording; scheduling, splitting, calibration, and explainability live in
 * the core service.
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

use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Domain\Ml\Exception\ModelNotFoundException;
use Nvoos\Core\Domain\Ml\Exception\ModelSchemaException;
use Nvoos\Core\Domain\Ml\Exception\ResourceLimitException;
use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;
use Nvoos\Core\Domain\Ml\ValueObject\EvalEvidence;
use Nvoos\Core\Domain\Ml\ValueObject\EvaluationReport;
use Nvoos\Core\Domain\Ml\ValueObject\EvaluationRequest;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\PredictionRequest;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingResult;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\WordPress\Adapter\MlPayloadStore;

/**
 * ML service.
 */
class WP_MCP_AI_ML_Service {

	/**
	 * Model store.
	 *
	 * @var ModelStoreInterface|null
	 */
	private $store;

	/**
	 * Shared core service.
	 *
	 * @var MlService|null
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param ModelStoreInterface|null $store Optional store.
	 */
	public function __construct( $store = null ) {
		if ( $store instanceof ModelStoreInterface ) {
			$this->store = $store;
		} elseif ( class_exists( 'Nvoos\\WordPress\\Adapter\\MlModelStore' ) ) {
			$this->store = new \Nvoos\WordPress\Adapter\MlModelStore();
		} else {
			$this->store = null;
		}

		if ( $this->store instanceof ModelStoreInterface && class_exists( MlService::class ) ) {
			$metrics = class_exists( 'Nvoos\\WordPress\\Adapter\\MlMetricSink' )
				? new \Nvoos\WordPress\Adapter\MlMetricSink()
				: null;
			$cache   = class_exists( 'Nvoos\\WordPress\\Adapter\\CacheStore' )
				? new \Nvoos\WordPress\Adapter\CacheStore()
				: null;
			$queue   = class_exists( 'Nvoos\\WordPress\\Adapter\\QueueClient' )
				? new \Nvoos\WordPress\Adapter\QueueClient()
				: null;

			$this->service = new MlService( $this->store, null, $metrics, $cache, $queue );
		}
	}

	/**
	 * The shared core service, when available.
	 *
	 * @return MlService|null
	 */
	public function core() {
		return $this->service;
	}

	/**
	 * Whether the service can run.
	 *
	 * @return bool
	 */
	public function is_available() {
		return PHP_VERSION_ID >= 80200
			&& $this->service instanceof MlService
			&& class_exists( EstimatorFactory::class )
			&& (bool) apply_filters( 'wp_mcp_ai_ml_enabled', true );
	}

	/**
	 * Register the async training handler.
	 *
	 * Safe to call on every request; the handler is only bound once per hook.
	 *
	 * @return void
	 */
	public function register_async_handler() {
		if ( ! $this->service instanceof MlService || ! class_exists( 'Nvoos\\WordPress\\Adapter\\MlJobDispatcher' ) ) {
			return;
		}

		( new \Nvoos\WordPress\Adapter\MlJobDispatcher( $this->service ) )->register();
	}

	/**
	 * Train, evaluate, and persist a model.
	 *
	 * @param array                $rows             Row maps.
	 * @param string               $label_key        Label key.
	 * @param string               $algorithm        Algorithm key.
	 * @param array                $params           Hyperparameters.
	 * @param array                $feature_keys     Optional feature keys.
	 * @param FeatureSpec|null     $feature_spec     Pre-built feature specification.
	 * @param DatasetContract|null $dataset_contract Declarative population contract.
	 * @param array                $metric_baseline  Caller-supplied metric comparison map.
	 * @param string               $degradation      Robustness suite mode: none or standard.
	 * @return array|WP_Error
	 */
	public function train( array $rows, $label_key, $algorithm, array $params = array(), array $feature_keys = array(), $feature_spec = null, $dataset_contract = null, array $metric_baseline = array(), string $degradation = 'none' ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$algorithm = sanitize_key( (string) $algorithm );
		if ( ! EstimatorFactory::isSupported( $algorithm ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_unknown_algorithm', __( 'Unsupported ML algorithm.', 'mcp-ai-wpoos-pro' ) );
		}

		$request = new TrainingRequest(
			algorithm: $algorithm,
			rows: $rows,
			target: (string) $label_key,
			featureKeys: array_values( array_map( 'strval', $feature_keys ) ),
			params: $params,
			featureSpec: $feature_spec instanceof FeatureSpec ? $feature_spec : null,
			seed: isset( $params['seed'] ) ? (int) $params['seed'] : null,
			createdBy: get_current_user_id(),
			datasetContract: $dataset_contract instanceof DatasetContract ? $dataset_contract : null,
			metricBaseline: $metric_baseline,
			degradation: $degradation
		);

		try {
			$started = microtime( true );
			$result  = $this->service->train( $request );

			$this->audit(
				'ml.train.completed',
				array(
					'model_id'  => $result->model->id(),
					'algorithm' => $result->model->algorithm(),
					'version'   => $result->model->version(),
				)
			);
			$this->record_duration( 'ml.train', $started, array( 'model_id' => $result->model->id() ) );

			$harness  = array();
			$evidence = null;
			if ( class_exists( 'WP_MCP_AI_ML_Eval_Suite' ) ) {
				$rows_scored = (int) ( $result->evaluation?->dataset()['rows'] ?? count( $rows ) );
				$evidence    = $this->build_evidence( $result->model, $result->metrics, $result->evaluation );
				$harness     = WP_MCP_AI_ML_Eval_Suite::record_model_run( $result->model, $result->metrics, $rows_scored, 'train', $evidence );
			}

			$warnings = $result->warnings;
			if ( is_array( $harness ) && ! empty( $harness['regression']['is_regression'] ) ) {
				$warnings[] = 'eval_regression_detected';
			}

			return array(
				'success'     => true,
				'model'       => $this->model_summary( $result->model ),
				'metrics'     => $result->metrics,
				'evaluation'  => $result->evaluation?->toArray(),
				'model_card'  => $result->model->modelCard()?->toArray(),
				'calibration' => $result->model->calibration(),
				'evidence'    => null !== $evidence ? $evidence->toArray() : null,
				'harness'     => $harness,
				'warnings'    => array_values( array_unique( $warnings ) ),
				'message'     => __( 'Model trained and stored.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			$this->record_duration( 'ml.train.failed', $started, array( 'error' => get_class( $exception ) ) );
			return $this->to_error( $exception, 'wp_mcp_ai_ml_training_failed' );
		}
	}

	/**
	 * Predict with a stored model.
	 *
	 * @param string $model_id Model ID or alias.
	 * @param array  $rows     Row maps.
	 * @param bool   $explain  Include a model explanation.
	 * @return array|WP_Error
	 */
	public function predict( $model_id, array $rows, $explain = false ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		try {
			$started = microtime( true );
			$result  = $this->service->predict( new PredictionRequest( (string) $model_id, $rows, (bool) $explain ) );

			$this->audit(
				'ml.predict.completed',
				array(
					'model_id' => $result->model->id(),
					'rows'     => count( $rows ),
					'explain'  => (bool) $explain,
				)
			);
			$this->record_duration(
				'ml.predict',
				$started,
				array(
					'model_id' => $result->model->id(),
					'rows'     => count( $rows ),
				)
			);

			return array(
				'success'       => true,
				'model'         => $this->model_summary( $result->model ),
				'predictions'   => $result->predictions,
				'probabilities' => $result->probabilities,
				'explanations'  => $result->explanations,
				'warnings'      => $result->warnings,
				'message'       => __( 'Predictions generated.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			$this->record_duration( 'ml.predict.failed', $started ?? microtime( true ), array( 'error' => get_class( $exception ) ) );
			return $this->to_error( $exception, 'wp_mcp_ai_ml_prediction_failed' );
		}
	}

	/**
	 * Evaluate a stored model on labelled rows.
	 *
	 * @param string $model_id  Model ID or alias.
	 * @param array  $rows      Row maps.
	 * @param string $label_key Label key.
	 * @return array|WP_Error
	 */
	public function evaluate( $model_id, array $rows, $label_key ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		try {
			$started  = microtime( true );
			$artifact = $this->load_model( (string) $model_id );
			$report   = $this->service->evaluate(
				new EvaluationRequest( (string) $model_id, $rows, (string) $label_key, array(), true )
			);

			$this->audit(
				'ml.evaluate.completed',
				array(
					'model_id' => $artifact->id(),
					'rows'     => count( $rows ),
				)
			);
			$this->record_duration(
				'ml.evaluate',
				$started,
				array(
					'model_id' => $artifact->id(),
					'rows'     => count( $rows ),
				)
			);

			$harness = null;
			if ( class_exists( 'WP_MCP_AI_ML_Eval_Suite' ) ) {
				$harness = WP_MCP_AI_ML_Eval_Suite::record_model_run(
					$artifact,
					$report->metrics(),
					count( $rows ),
					'evaluate'
				);
			}

			return array(
				'success'     => true,
				'model'       => $this->model_summary( $artifact ),
				'metrics'     => $report->metrics(),
				'evaluation'  => $report->toArray(),
				'confusion'   => $report->confusion(),
				'baseline'    => $report->baseline(),
				'ci95'        => $report->ci95(),
				'dataset'     => $report->dataset(),
				'calibration' => $report->calibration()?->toArray(),
				'harness'     => $harness,
				'warnings'    => $report->warnings(),
				'message'     => __( 'Model evaluated.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			$this->record_duration( 'ml.evaluate.failed', $started ?? microtime( true ), array( 'error' => get_class( $exception ) ) );
			return $this->to_error( $exception, 'wp_mcp_ai_ml_evaluation_failed' );
		}
	}

	/**
	 * List stored models.
	 *
	 * @param string $algorithm Optional algorithm filter.
	 * @param int    $limit     Limit.
	 * @return array
	 */
	public function list_models( $algorithm = '', $limit = 20 ) {
		if ( ! $this->is_available() ) {
			return array();
		}

		$models = array();
		foreach ( $this->service->listModels( sanitize_key( (string) $algorithm ), max( 1, min( 100, (int) $limit ) ) ) as $artifact ) {
			$summary                = $this->model_summary( $artifact );
			$summary['metrics']     = $artifact->metrics();
			$summary['model_card']  = $artifact->modelCard()?->toArray();
			$summary['calibration'] = $artifact->calibration();
			$models[]               = $summary;
		}

		return $models;
	}

	/**
	 * Train from a registered read-only data source.
	 *
	 * @param string               $source           Provider key.
	 * @param string               $algorithm        Algorithm key.
	 * @param array                $params           Hyperparameters.
	 * @param int                  $limit            Row limit.
	 * @param DatasetContract|null $dataset_contract Declarative population contract.
	 * @param array                $metric_baseline  Caller-supplied metric comparison map.
	 * @param string               $degradation      Robustness suite mode: none or standard.
	 * @return array|WP_Error
	 */
	public function train_from_source( $source, $algorithm, array $params = array(), $limit = 2000, $dataset_contract = null, array $metric_baseline = array(), string $degradation = 'none' ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-training-data.php';

		$registry = new WP_MCP_AI_ML_Training_Data();
		$dataset  = $registry->dataset( $source, $limit );
		if ( is_wp_error( $dataset ) ) {
			return $dataset;
		}

		$spec   = $dataset['spec'];
		$target = (string) ( $spec->targetKey() ?? '' );

		$result = $this->train(
			$dataset['rows'],
			$target,
			$algorithm,
			$params,
			$spec->names(),
			$spec,
			$dataset_contract,
			$metric_baseline,
			$degradation
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['source'] = sanitize_key( (string) $source );

		return $result;
	}

	/**
	 * Queue an asynchronous training request.
	 *
	 * The contract and degradation config travel inside the serialised request,
	 * so the worker validates the same population the caller declared.
	 *
	 * @param array                $rows             Row maps.
	 * @param string               $label_key        Label key.
	 * @param string               $algorithm        Algorithm key.
	 * @param array                $params           Hyperparameters.
	 * @param array                $feature_keys     Optional feature keys.
	 * @param string               $priority         low, normal, or high.
	 * @param string|null          $idempotency_key  Optional de-duplication key.
	 * @param DatasetContract|null $dataset_contract Declarative population contract.
	 * @param array                $metric_baseline  Caller-supplied metric comparison map.
	 * @param string               $degradation      Robustness suite mode: none or standard.
	 * @return array|WP_Error
	 */
	public function enqueue_train( array $rows, $label_key, $algorithm, array $params = array(), array $feature_keys = array(), $priority = 'normal', $idempotency_key = null, $dataset_contract = null, array $metric_baseline = array(), string $degradation = 'none' ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$algorithm = sanitize_key( (string) $algorithm );
		if ( ! EstimatorFactory::isSupported( $algorithm ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_unknown_algorithm', __( 'Unsupported ML algorithm.', 'mcp-ai-wpoos-pro' ) );
		}

		$priority = sanitize_key( (string) $priority );
		if ( ! in_array( $priority, array( 'low', 'normal', 'high' ), true ) ) {
			$priority = 'normal';
		}

		$request = new TrainingRequest(
			algorithm: $algorithm,
			rows: $rows,
			target: (string) $label_key,
			featureKeys: array_values( array_map( 'strval', $feature_keys ) ),
			params: $params,
			seed: isset( $params['seed'] ) ? (int) $params['seed'] : null,
			async: true,
			idempotencyKey: is_string( $idempotency_key ) && '' !== $idempotency_key ? sanitize_text_field( $idempotency_key ) : null,
			createdBy: get_current_user_id(),
			datasetContract: $dataset_contract instanceof DatasetContract ? $dataset_contract : null,
			metricBaseline: $metric_baseline,
			degradation: $degradation
		);

		try {
			$job_id = $this->service->enqueueTraining( $request, $priority );

			$this->audit(
				'ml.train.enqueued',
				array(
					'job_id'    => $job_id,
					'algorithm' => $algorithm,
					'priority'  => $priority,
				)
			);

			return array(
				'success' => true,
				'job_id'  => $job_id,
				'status'  => 'queued',
				'message' => __( 'Training job queued.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			return $this->to_error( $exception, 'wp_mcp_ai_ml_enqueue_failed' );
		}
	}

	/**
	 * Report the status of an async training job.
	 *
	 * @param string $job_id Job identifier returned by the queue client.
	 * @return array|WP_Error
	 */
	public function job_status( $job_id ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$job_id = sanitize_text_field( (string) $job_id );
		if ( '' === $job_id ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_job_id', __( 'A job id is required.', 'mcp-ai-wpoos-pro' ) );
		}

		try {
			$status = $this->service->jobStatus( $job_id );

			return array(
				'success' => true,
				'job'     => $status->jsonSerialize(),
				'message' => __( 'Job status retrieved.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			return $this->to_error( $exception, 'wp_mcp_ai_ml_job_status_failed' );
		}
	}

	/**
	 * Alias map (alias to model id), when the store exposes one.
	 *
	 * @return array<string,string>
	 */
	public function aliases() {
		if ( ! $this->is_available() || ! method_exists( $this->store, 'aliases' ) ) {
			return array();
		}

		$aliases = $this->store->aliases();

		return is_array( $aliases ) ? $aliases : array();
	}

	/**
	 * Fetch a stored artifact by id or alias.
	 *
	 * @param string $model_id Model id or alias.
	 * @return \Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact|WP_Error
	 */
	public function model( $model_id ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		try {
			return $this->load_model( (string) $model_id );
		} catch ( Throwable $exception ) {
			return $this->to_error( $exception, 'wp_mcp_ai_ml_model_not_found' );
		}
	}

	/**
	 * Check feature drift for a stored model.
	 *
	 * @param string $model_id       Model id or alias.
	 * @param array  $reference_rows Training-time rows.
	 * @param array  $current_rows   Current rows.
	 * @param int    $bins           Numeric bin count.
	 * @return array|WP_Error
	 */
	public function drift_check( $model_id, array $reference_rows, array $current_rows, $bins = 10 ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		require_once __DIR__ . '/class-wp-mcp-ai-ml-drift-monitor.php';

		return ( new WP_MCP_AI_ML_Drift_Monitor( $this ) )->check( $model_id, $reference_rows, $current_rows, $bins );
	}

	/**
	 * Load a model by ID or alias.
	 *
	 * @param string $model_id Model ID or alias.
	 * @return ModelArtifact
	 *
	 * @throws ModelNotFoundException When the model does not exist.
	 */
	private function load_model( $model_id ) {
		$resolved = (string) $model_id;
		if ( ! ctype_digit( $resolved ) && method_exists( $this->store, 'resolveAlias' ) ) {
			$alias = $this->store->resolveAlias( $resolved );
			if ( null !== $alias ) {
				$resolved = $alias;
			}
		}

		$artifact = $this->store->load( $resolved );
		if ( ! $artifact instanceof ModelArtifact ) {
			throw new ModelNotFoundException( esc_html( (string) $model_id ) );
		}

		return $artifact;
	}

	/**
	 * Build and freeze evidence for a completed training run.
	 *
	 * The record is frozen before it is written: a promotion decision may cite
	 * it, and a mutable record could be changed after the decision.
	 *
	 * @param ModelArtifact         $artifact   Saved artifact.
	 * @param array                 $metrics    Measured metrics.
	 * @param EvaluationReport|null $evaluation Evaluation report.
	 * @return EvalEvidence
	 */
	private function build_evidence( ModelArtifact $artifact, array $metrics, $evaluation ) {
		$contract = $artifact->datasetContract();

		$record = new EvalEvidence(
			'train-' . $artifact->id() . '-' . bin2hex( random_bytes( 4 ) ),
			$artifact->id(),
			$artifact->contentHash(),
			$artifact->trainingDataHash(),
			null !== $contract ? $contract->contentHash() : null,
			class_exists( 'WP_MCP_AI_ML_Eval_Suite' ) ? WP_MCP_AI_ML_Eval_Suite::METRIC_VERSION : '1.0.0',
			$metrics,
			$evaluation instanceof EvaluationReport ? $evaluation->baseline() : array(),
			$evaluation instanceof EvaluationReport ? $evaluation->degradation() : array(),
			$evaluation instanceof EvaluationReport ? $evaluation->runtimeMs() : 0,
			MlService::CODE_VERSION,
			gmdate( 'c' )
		);

		return $record->freeze();
	}

	/**
	 * Stable model summary for tool responses.
	 *
	 * @param ModelArtifact $artifact Model artifact.
	 * @return array<string,mixed>
	 */
	private function model_summary( ModelArtifact $artifact ) {
		return array(
			'id'            => $artifact->id(),
			'algorithm'     => $artifact->algorithm(),
			'version'       => $artifact->version(),
			'features'      => $artifact->featureSpec()->names(),
			'seed'          => $artifact->seed(),
			'created_at'    => $artifact->createdAt(),
			'contract_hash' => null !== $artifact->datasetContract() ? $artifact->datasetContract()->contentHash() : null,
		);
	}

	/**
	 * Emit a non-PII ML audit event.
	 *
	 * @param string $event   Event name.
	 * @param array  $context Scalar context.
	 * @return void
	 */
	private function audit( $event, array $context = array() ) {
		do_action( 'wp_mcp_ai_ml_event', (string) $event, $context );
	}

	/**
	 * Emit an SLO sample for an ML operation.
	 *
	 * @param string $operation Operation name.
	 * @param float  $started   microtime(true) at operation start.
	 * @param array  $context   Scalar context.
	 * @return void
	 */
	private function record_duration( $operation, $started, array $context = array() ) {
		$duration_ms = (int) round( ( microtime( true ) - (float) $started ) * 1000 );

		do_action( 'wp_mcp_ai_ml_slo', (string) $operation, $duration_ms, $context );
	}

	/**
	 * Map a typed core exception to a stable WP_Error.
	 *
	 * @param Throwable $exception  Core exception.
	 * @param string    $fallback   Fallback error code.
	 * @return WP_Error
	 */
	private function to_error( Throwable $exception, $fallback ) {
		if ( $exception instanceof ModelNotFoundException ) {
			return new WP_Error( 'wp_mcp_ai_ml_model_not_found', __( 'Model not found.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( $exception instanceof ResourceLimitException ) {
			return new WP_Error( 'wp_mcp_ai_ml_budget_exceeded', $exception->getMessage() );
		}

		if ( $exception instanceof ModelSchemaException ) {
			if ( 0 === strpos( $exception->getMessage(), MlPayloadStore::ERROR_TOO_LARGE ) ) {
				return new WP_Error( 'ml_model_too_large', $exception->getMessage() );
			}

			return new WP_Error( 'wp_mcp_ai_ml_model_schema', $exception->getMessage() );
		}

		if ( $exception instanceof InvalidTrainingDataException ) {
			return new WP_Error( 'wp_mcp_ai_ml_invalid_training_data', $exception->getMessage() );
		}

		return new WP_Error( $fallback, $exception->getMessage() );
	}
}
