<?php
/**
 * Pro ML service: train, persist, predict, evaluate.
 *
 * The service is the only place that combines the framework-agnostic engine
 * with WordPress storage. Tools stay thin and call this class.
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

use Nvoos\Core\Domain\Contract\ClassifierInterface;
use Nvoos\Core\Domain\Contract\ClustererInterface;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Contract\RegressorInterface;
use Nvoos\Core\Domain\Ml\Service\ClassificationMetrics;
use Nvoos\Core\Domain\Ml\Service\ClusteringMetrics;
use Nvoos\Core\Domain\Ml\Service\RegressionMetrics;
use Nvoos\Core\Domain\Ml\Service\TrainTestSplitter;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;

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
	 * Constructor.
	 *
	 * @param ModelStoreInterface|null $store Optional store.
	 */
	public function __construct( $store = null ) {
		if ( $store instanceof ModelStoreInterface ) {
			$this->store = $store;
			return;
		}

		if ( class_exists( 'Nvoos\\WordPress\\Adapter\\MlModelStore' ) ) {
			$this->store = new \Nvoos\WordPress\Adapter\MlModelStore();
			return;
		}

		$this->store = null;
	}

	/**
	 * Whether the service can run.
	 *
	 * @return bool
	 */
	public function is_available() {
		return PHP_VERSION_ID >= 80200
			&& class_exists( 'Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' )
			&& $this->store instanceof ModelStoreInterface;
	}

	/**
	 * Train, evaluate, and persist a model.
	 *
	 * @param array  $rows        Row maps.
	 * @param string $label_key   Label key.
	 * @param string $algorithm   Algorithm key.
	 * @param array  $params      Hyperparameters.
	 * @param array  $feature_keys Optional feature keys.
	 * @return array|WP_Error
	 */
	public function train( array $rows, $label_key, $algorithm, array $params = array(), array $feature_keys = array() ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$algorithm = sanitize_key( (string) $algorithm );
		if ( ! EstimatorFactory::is_supported( $algorithm ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_unknown_algorithm', __( 'Unsupported ML algorithm.', 'mcp-ai-wpoos-pro' ) );
		}

		$extracted = $this->extract( $rows, (string) $label_key, $feature_keys );
		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}

		list( $samples, $labels, $features ) = $extracted;

		if ( count( $samples ) < 2 ) {
			return new WP_Error( 'wp_mcp_ai_ml_insufficient_rows', __( 'At least two complete rows are required.', 'mcp-ai-wpoos-pro' ) );
		}

		$seed = isset( $params['seed'] ) ? (int) $params['seed'] : null;

		try {
			$estimator = EstimatorFactory::create( $algorithm, $params );
			$metrics   = array();
			$warnings  = array();

			if ( count( $samples ) >= 20 && ! ( $estimator instanceof ClustererInterface ) ) {
				list( $train_rows, $test_rows ) = TrainTestSplitter::random( $this->rows_from_samples( $samples, $labels, (string) $label_key ), 0.2, $seed );
				$train_extracted                = $this->extract( $train_rows, (string) $label_key );
				$test_extracted                 = $this->extract( $test_rows, (string) $label_key );

				if ( ! is_wp_error( $train_extracted ) && ! is_wp_error( $test_extracted ) ) {
					$estimator->fit( $train_extracted[0], $train_extracted[1] );
					$metrics    = $this->metrics( $estimator, $test_extracted[0], $test_extracted[1] );
					$warnings[] = 'holdout_evaluation';
				}
			}

			$estimator->fit( $samples, $labels );

			if ( array() === $metrics ) {
				$metrics    = $this->metrics( $estimator, $samples, $labels );
				$warnings[] = 'training_metrics_only';
			}

			if ( $estimator instanceof ClustererInterface ) {
				$metrics['inertia']    = $estimator->get_inertia();
				$metrics['silhouette'] = ClusteringMetrics::silhouette( $samples, $estimator->predict( $samples ) );
			}

			$artifact = new ModelArtifact(
				'pending-' . uniqid( '', true ),
				$algorithm,
				1,
				$params,
				$seed,
				new FeatureSpec( $features, array_fill_keys( $features, 'numeric' ) ),
				$metrics,
				EstimatorFactory::export( $estimator ),
				gmdate( 'c' )
			);

			$saved = $this->store->save( $artifact );

			$harness = array();
			if ( class_exists( 'WP_MCP_AI_ML_Eval_Suite' ) ) {
				$harness = WP_MCP_AI_ML_Eval_Suite::record_model_run( $saved, $metrics, count( $samples ), 'train' );
				if ( is_array( $harness ) && ! empty( $harness['regression']['is_regression'] ) ) {
					$warnings[] = 'eval_regression_detected';
				}
			}

			return array(
				'success'  => true,
				'model'    => array(
					'id'        => $saved->id(),
					'algorithm' => $saved->algorithm(),
					'version'   => $saved->version(),
					'features'  => $features,
					'seed'      => $saved->seed(),
				),
				'metrics'  => $metrics,
				'harness'  => $harness,
				'warnings' => array_values( array_unique( $warnings ) ),
				'message'  => __( 'Model trained and stored.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			return new WP_Error( 'wp_mcp_ai_ml_training_failed', $exception->getMessage() );
		}
	}

	/**
	 * Predict with a stored model.
	 *
	 * @param string $model_id Model ID or alias.
	 * @param array  $rows     Row maps.
	 * @return array|WP_Error
	 */
	public function predict( $model_id, array $rows ) {
		$artifact = $this->load_model( (string) $model_id );
		if ( is_wp_error( $artifact ) ) {
			return $artifact;
		}

		$clean = $this->numeric_rows( $rows, $artifact->feature_spec()->names() );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		try {
			$estimator     = EstimatorFactory::import( $artifact->algorithm(), $artifact->payload() );
			$predictions   = $estimator->predict( $clean );
			$probabilities = $estimator instanceof ClassifierInterface ? $estimator->predict_proba( $clean ) : array();

			return array(
				'success'       => true,
				'model'         => array(
					'id'        => $artifact->id(),
					'algorithm' => $artifact->algorithm(),
					'version'   => $artifact->version(),
				),
				'predictions'   => $predictions,
				'probabilities' => $probabilities,
				'message'       => __( 'Predictions generated.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			return new WP_Error( 'wp_mcp_ai_ml_prediction_failed', $exception->getMessage() );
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
		$artifact = $this->load_model( (string) $model_id );
		if ( is_wp_error( $artifact ) ) {
			return $artifact;
		}

		$extracted = $this->extract( $rows, (string) $label_key, $artifact->feature_spec()->names() );
		if ( is_wp_error( $extracted ) ) {
			return $extracted;
		}

		list( $samples, $labels ) = $extracted;

		try {
			$estimator = EstimatorFactory::import( $artifact->algorithm(), $artifact->payload() );
			$metrics   = $this->metrics( $estimator, $samples, $labels );

			$harness = null;
			if ( class_exists( 'WP_MCP_AI_ML_Eval_Suite' ) ) {
				$harness = WP_MCP_AI_ML_Eval_Suite::record_model_run( $artifact, $metrics, count( $samples ), 'evaluate' );
			}

			return array(
				'success' => true,
				'model'   => array(
					'id'        => $artifact->id(),
					'algorithm' => $artifact->algorithm(),
					'version'   => $artifact->version(),
				),
				'metrics' => $metrics,
				'harness' => $harness,
				'message' => __( 'Model evaluated.', 'mcp-ai-wpoos-pro' ),
			);
		} catch ( Throwable $exception ) {
			return new WP_Error( 'wp_mcp_ai_ml_evaluation_failed', $exception->getMessage() );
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
		foreach ( $this->store->list( sanitize_key( (string) $algorithm ), max( 1, min( 100, (int) $limit ) ) ) as $artifact ) {
			$models[] = array(
				'id'         => $artifact->id(),
				'algorithm'  => $artifact->algorithm(),
				'version'    => $artifact->version(),
				'created_at' => $artifact->created_at(),
				'seed'       => $artifact->seed(),
				'metrics'    => $artifact->metrics(),
			);
		}

		return $models;
	}

	/**
	 * Load a model by ID or alias.
	 *
	 * @param string $model_id Model ID or alias.
	 * @return ModelArtifact|WP_Error
	 */
	private function load_model( $model_id ) {
		if ( ! $this->is_available() ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$resolved = $model_id;
		if ( ! ctype_digit( $model_id ) && method_exists( $this->store, 'resolveAlias' ) ) {
			$alias = $this->store->resolveAlias( $model_id );
			if ( null !== $alias ) {
				$resolved = $alias;
			}
		}

		$artifact = $this->store->load( $resolved );
		if ( ! $artifact instanceof ModelArtifact ) {
			return new WP_Error( 'wp_mcp_ai_ml_model_not_found', __( 'Model not found.', 'mcp-ai-wpoos-pro' ) );
		}

		return $artifact;
	}

	/**
	 * Extract numeric samples and labels.
	 *
	 * @param array  $rows         Rows.
	 * @param string $label_key    Label key.
	 * @param array  $feature_keys Optional feature keys.
	 * @return array|WP_Error
	 */
	private function extract( array $rows, $label_key, array $feature_keys = array() ) {
		if ( array() === $rows ) {
			return new WP_Error( 'wp_mcp_ai_ml_no_rows', __( 'No rows were supplied.', 'mcp-ai-wpoos-pro' ) );
		}

		$first = $rows[0];
		if ( ! is_array( $first ) || ! array_key_exists( $label_key, $first ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_label', __( 'The label key is missing from the rows.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( array() === $feature_keys ) {
			foreach ( array_keys( $first ) as $key ) {
				if ( (string) $key !== (string) $label_key && is_numeric( $first[ $key ] ) ) {
					$feature_keys[] = (string) $key;
				}
			}
		}

		if ( array() === $feature_keys ) {
			return new WP_Error( 'wp_mcp_ai_ml_no_features', __( 'At least one numeric feature is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$samples = array();
		$labels  = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! array_key_exists( $label_key, $row ) ) {
				continue;
			}

			$sample = array();
			$valid  = true;
			foreach ( $feature_keys as $feature ) {
				if ( ! array_key_exists( $feature, $row ) || ! is_numeric( $row[ $feature ] ) ) {
					$valid = false;
					break;
				}
				$sample[ $feature ] = (float) $row[ $feature ];
			}

			if ( ! $valid ) {
				continue;
			}

			$samples[] = $sample;
			$labels[]  = $row[ $label_key ];
		}

		if ( array() === $samples ) {
			return new WP_Error( 'wp_mcp_ai_ml_no_complete_rows', __( 'No rows contained every feature and the label.', 'mcp-ai-wpoos-pro' ) );
		}

		return array( $samples, $labels, array_values( $feature_keys ) );
	}

	/**
	 * Convert extracted samples/labels back to rows for splitting.
	 *
	 * @param array  $samples  Samples.
	 * @param array  $labels   Labels.
	 * @param string $label_key Label key.
	 * @return array
	 */
	private function rows_from_samples( array $samples, array $labels, $label_key ) {
		$rows = array();
		foreach ( $samples as $index => $sample ) {
			$row               = $sample;
			$row[ $label_key ] = $labels[ $index ];
			$rows[]            = $row;
		}

		return $rows;
	}

	/**
	 * Validate prediction rows against a feature spec.
	 *
	 * @param array $rows     Rows.
	 * @param array $features Feature names.
	 * @return array|WP_Error
	 */
	private function numeric_rows( array $rows, array $features ) {
		if ( array() === $rows ) {
			return new WP_Error( 'wp_mcp_ai_ml_no_rows', __( 'No rows were supplied.', 'mcp-ai-wpoos-pro' ) );
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$sample = array();
			foreach ( $features as $feature ) {
				if ( ! array_key_exists( $feature, $row ) || ! is_numeric( $row[ $feature ] ) ) {
					return new WP_Error( 'wp_mcp_ai_ml_missing_feature', sprintf( 'Row is missing numeric feature %s.', $feature ) );
				}
				$sample[ $feature ] = (float) $row[ $feature ];
			}
			$clean[] = $sample;
		}

		if ( array() === $clean ) {
			return new WP_Error( 'wp_mcp_ai_ml_no_rows', __( 'No valid rows were supplied.', 'mcp-ai-wpoos-pro' ) );
		}

		return $clean;
	}

	/**
	 * Metrics for the fitted estimator.
	 *
	 * @param object $estimator Estimator.
	 * @param array  $samples   Samples.
	 * @param array  $labels    Labels.
	 * @return array
	 */
	private function metrics( $estimator, array $samples, array $labels ) {
		$metrics = array();

		if ( $estimator instanceof ClassifierInterface ) {
			$predictions         = $estimator->predict( $samples );
			$metrics['accuracy'] = ClassificationMetrics::accuracy( $labels, $predictions );

			$classes = array_values( array_unique( $labels ) );
			if ( count( $classes ) === 2 ) {
				$positive             = $classes[1];
				$metrics['precision'] = ClassificationMetrics::precision( $labels, $predictions, $positive );
				$metrics['recall']    = ClassificationMetrics::recall( $labels, $predictions, $positive );
				$metrics['f1']        = ClassificationMetrics::f1( $labels, $predictions, $positive );

				$confusion     = ClassificationMetrics::confusion_matrix( $labels, $predictions, $positive );
				$metrics['tp'] = $confusion['tp'];
				$metrics['fp'] = $confusion['fp'];
				$metrics['tn'] = $confusion['tn'];
				$metrics['fn'] = $confusion['fn'];

				$probabilities   = $estimator->predict_proba( $samples );
				$positive_scores = array();
				foreach ( $probabilities as $row ) {
					$positive_scores[] = $row[ (string) $positive ] ?? 0.0;
				}
				$metrics['roc_auc'] = ClassificationMetrics::roc_auc( $labels, $positive_scores, $positive );
			}

			return $metrics;
		}

		if ( $estimator instanceof RegressorInterface ) {
			$predictions     = $estimator->predict( $samples );
			$metrics['r2']   = RegressionMetrics::r2( $labels, $predictions );
			$metrics['rmse'] = RegressionMetrics::rmse( $labels, $predictions );
			$metrics['mae']  = RegressionMetrics::mae( $labels, $predictions );

			return $metrics;
		}

		if ( $estimator instanceof ClustererInterface ) {
			$metrics['inertia'] = $estimator->get_inertia();
		}

		return $metrics;
	}
}
