<?php
/**
 * Train, evaluate, and persist a classical ML model.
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

use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;

if ( ! trait_exists( 'WP_MCP_AI_ML_Tool_Trait' ) ) {
	require_once WP_MCP_AI_PRO_PATH . 'includes/ml/trait-wp-mcp-ai-ml-tool.php';
}

if ( ! class_exists( 'WP_MCP_AI_ML_Service' ) ) {
	require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-service.php';
}

/**
 * ML train tool.
 */
class WP_MCP_AI_Tool_ML_Train implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	use WP_MCP_AI_ML_Tool_Trait;

	/**
	 * Tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'ml_train';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Train ML Model', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Train one of the eight classical ML algorithms on labelled rows, evaluate it on a holdout, and persist a versioned model artifact.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'algorithm'        => array(
					'type'        => 'string',
					'enum'        => array( 'linear_regression', 'logistic_regression', 'decision_tree', 'random_forest', 'k_nearest_neighbors', 'support_vector_machine', 'k_means', 'naive_bayes' ),
					'description' => 'Algorithm to train.',
				),
				'source'           => array(
					'type'        => 'string',
					'enum'        => array( 'rows', 'woocommerce_orders', 'woocommerce_products', 'inventory', 'metric_events', 'crm_deals' ),
					'description' => 'Training-data source. Use rows (default) to supply rows directly, or a registered read-only provider.',
				),
				'source_limit'     => array(
					'type'        => 'integer',
					'description' => 'Maximum rows to read from a provider (1-5000, default 2000).',
				),
				'rows'             => array(
					'type'        => 'array',
					'description' => 'Row objects containing features and the label key.',
					'items'       => array( 'type' => 'object' ),
				),
				'label_key'        => array(
					'type'        => 'string',
					'description' => 'Key holding the target label.',
				),
				'feature_keys'     => array(
					'type'        => 'array',
					'description' => 'Optional numeric feature keys; defaults to every numeric key except the label.',
					'items'       => array( 'type' => 'string' ),
				),
				'params'           => array(
					'type'        => 'object',
					'description' => 'Algorithm hyperparameters.',
				),
				'seed'             => array(
					'type'        => 'integer',
					'description' => 'Random seed for reproducibility.',
				),
				'async'            => array(
					'type'        => 'boolean',
					'description' => 'Queue the training job instead of running it in this request.',
				),
				'priority'         => array(
					'type'        => 'string',
					'enum'        => array( 'low', 'normal', 'high' ),
					'description' => 'Queue priority when async is true.',
				),
				'idempotency_key'  => array(
					'type'        => 'string',
					'description' => 'Optional de-duplication key for async jobs.',
				),
				'dataset_contract' => array(
					'type'        => 'object',
					'description' => 'Declarative population contract. Training is rejected when the rows violate it, and the contract hash is stored on the model.',
					'properties'  => array(
						'id'             => array( 'type' => 'string' ),
						'version'        => array( 'type' => 'integer' ),
						'declared_rows'  => array( 'type' => 'integer' ),
						'label_source'   => array(
							'type' => 'string',
							'enum' => array( 'execution', 'human', 'import' ),
						),
						'label_time_key' => array( 'type' => 'string' ),
						'entity_key'     => array( 'type' => 'string' ),
						'population'     => array(
							'type'       => 'object',
							'properties' => array(
								'required_fields' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'features'        => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'target'          => array( 'type' => 'string' ),
								'label_source'    => array(
									'type' => 'string',
									'enum' => array( 'execution', 'human', 'import' ),
								),
								'time_key'        => array( 'type' => 'string' ),
								'label_time_key'  => array( 'type' => 'string' ),
								'entity_key'      => array( 'type' => 'string' ),
								'min_rows'        => array( 'type' => 'integer' ),
							),
						),
					),
				),
				'metric_baseline'  => array(
					'type'        => 'object',
					'description' => 'Optional comparison against caller-supplied reference metrics. `baseline` maps metric names to reference values; `tolerance` sets a permitted adverse delta per metric; `direction` overrides higher/lower-is-better.',
					'properties'  => array(
						'baseline'  => array( 'type' => 'object' ),
						'tolerance' => array( 'type' => 'object' ),
						'direction' => array( 'type' => 'object' ),
					),
				),
				'degradation'      => array(
					'type'        => 'string',
					'enum'        => array( 'none', 'standard' ),
					'description' => 'Robustness suite: `none` (default) or `standard`, which re-scores the fitted model under seven seeded degradations and records the worst case. Never corrupts the target column.',
				),
			),
			'required'   => array( 'algorithm' ),
		);
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'manage_options';
	}

	/**
	 * Capability flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		$flags                   = $this->base_capability_flags();
		$flags['write']          = true;
		$flags['state-changing'] = true;
		$flags['reversible']     = true;

		return $flags;
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Training a model when labelled rows are available and the goal is prediction, scoring, or clustering.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Descriptive reporting or charting; use the analytics reporting tools instead.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'ml_predict', 'ml_evaluate', 'ml_list_models' ),
			'notes'           => __( 'Rows are capped at 5,000 and features must be numeric. Models require PHP 8.2+ and the Advanced Analytics toolkit.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		unset( $context );

		$algorithm = isset( $arguments['algorithm'] ) ? sanitize_key( (string) $arguments['algorithm'] ) : '';
		$label_key = isset( $arguments['label_key'] ) ? sanitize_text_field( (string) $arguments['label_key'] ) : '';
		$source    = isset( $arguments['source'] ) ? sanitize_key( (string) $arguments['source'] ) : 'rows';
		$rows      = $this->clamp_rows( $this->sanitize_rows( $arguments['rows'] ?? array() ) );

		$feature_keys = array();
		if ( isset( $arguments['feature_keys'] ) && is_array( $arguments['feature_keys'] ) ) {
			foreach ( $arguments['feature_keys'] as $feature ) {
				$feature_keys[] = sanitize_text_field( (string) $feature );
			}
		}

		$params = $this->sanitize_params( $arguments['params'] ?? array() );
		if ( isset( $arguments['seed'] ) ) {
			$params['seed'] = (int) $arguments['seed'];
		}

		if ( '' === $algorithm ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_algorithm', __( 'An algorithm is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$dataset_contract = null;
		if ( isset( $arguments['dataset_contract'] ) && is_array( $arguments['dataset_contract'] ) ) {
			$dataset_contract = $this->sanitize_dataset_contract( $arguments['dataset_contract'] );
			if ( is_wp_error( $dataset_contract ) ) {
				return $dataset_contract;
			}
		}

		$metric_baseline = $this->sanitize_metric_baseline( $arguments['metric_baseline'] ?? array() );
		$degradation     = isset( $arguments['degradation'] ) ? sanitize_key( (string) $arguments['degradation'] ) : 'none';
		if ( ! in_array( $degradation, array( 'none', 'standard' ), true ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_degradation_invalid', __( 'The degradation mode must be none or standard.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( 'rows' !== $source ) {
			if ( ! empty( $arguments['async'] ) ) {
				return new WP_Error( 'wp_mcp_ai_ml_async_source_unsupported', __( 'Async training requires explicit rows; provider sources run synchronously.', 'mcp-ai-wpoos-pro' ) );
			}

			$limit = isset( $arguments['source_limit'] ) ? absint( $arguments['source_limit'] ) : 2000;

			return $this->service()->train_from_source( $source, $algorithm, $params, $limit, $dataset_contract, $metric_baseline, $degradation );
		}

		if ( '' === $label_key ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_label', __( 'A label key is required when source is rows.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! empty( $arguments['async'] ) ) {
			$priority = isset( $arguments['priority'] ) ? sanitize_key( (string) $arguments['priority'] ) : 'normal';
			$unique   = isset( $arguments['idempotency_key'] ) ? sanitize_text_field( (string) $arguments['idempotency_key'] ) : null;

			return $this->service()->enqueue_train( $rows, $label_key, $algorithm, $params, $feature_keys, $priority, $unique, $dataset_contract, $metric_baseline, $degradation );
		}

		$result = $this->service()->train( $rows, $label_key, $algorithm, $params, $feature_keys, null, $dataset_contract, $metric_baseline, $degradation );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'          => true,
			'model'            => $result['model'],
			'metrics'          => $result['metrics'],
			'evaluation'       => $result['evaluation'] ?? null,
			'model_card'       => $result['model_card'] ?? null,
			'calibration'      => $result['calibration'] ?? null,
			'dataset_contract' => $dataset_contract instanceof DatasetContract
				? array(
					'id'      => $dataset_contract->id(),
					'version' => $dataset_contract->version(),
					'hash'    => $result['model']['contract_hash'] ?? null,
				)
				: null,
			'evidence'         => $result['evidence'] ?? null,
			'warnings'         => $result['warnings'],
			'message'          => $result['message'],
		);
	}

	/**
	 * Sanitise a dataset contract argument.
	 *
	 * Population keys are allowlisted rather than stored wholesale: the
	 * contract is an artefact other systems read, so it must not become a place
	 * to smuggle arbitrary data into a model record.
	 *
	 * @param array $input Raw argument.
	 * @return DatasetContract|WP_Error
	 */
	private function sanitize_dataset_contract( array $input ) {
		if ( ! class_exists( DatasetContract::class ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_contract_unavailable', __( 'The dataset contract type is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$population = array();
		if ( isset( $input['population'] ) && is_array( $input['population'] ) ) {
			$raw = $input['population'];

			if ( isset( $raw['required_fields'] ) ) {
				$population['required_fields'] = $this->sanitize_string_list( $raw['required_fields'] );
			}

			if ( isset( $raw['features'] ) ) {
				$population['features'] = $this->sanitize_string_list( $raw['features'] );
			}

			foreach ( array( 'target', 'time_key', 'label_time_key', 'entity_key' ) as $key ) {
				if ( isset( $raw[ $key ] ) ) {
					$population[ $key ] = sanitize_text_field( (string) $raw[ $key ] );
				}
			}

			if ( isset( $raw['label_source'] ) ) {
				$population['label_source'] = sanitize_key( (string) $raw['label_source'] );
			}

			if ( isset( $raw['min_rows'] ) ) {
				$population['min_rows'] = absint( $raw['min_rows'] );
			}
		}

		$label_source = isset( $input['label_source'] ) ? sanitize_key( (string) $input['label_source'] ) : '';
		if ( '' !== $label_source && ! in_array( $label_source, DatasetContract::LABEL_SOURCES, true ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_contract_invalid', __( 'The dataset contract label source is not recognised.', 'mcp-ai-wpoos-pro' ) );
		}

		try {
			return new DatasetContract(
				isset( $input['id'] ) ? sanitize_text_field( (string) $input['id'] ) : '',
				isset( $input['version'] ) ? max( 1, absint( $input['version'] ) ) : 1,
				$population,
				isset( $input['declared_rows'] ) ? absint( $input['declared_rows'] ) : 0,
				'' !== $label_source ? $label_source : null,
				isset( $input['label_time_key'] ) ? sanitize_text_field( (string) $input['label_time_key'] ) : null,
				isset( $input['entity_key'] ) ? sanitize_text_field( (string) $input['entity_key'] ) : null
			);
		} catch ( InvalidArgumentException $exception ) {
			return new WP_Error( 'wp_mcp_ai_ml_contract_invalid', $exception->getMessage() );
		}
	}

	/**
	 * Sanitise a caller-supplied metric baseline configuration.
	 *
	 * @param mixed $input Raw argument.
	 * @return array
	 */
	private function sanitize_metric_baseline( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}

		$config = array();

		if ( isset( $input['baseline'] ) && is_array( $input['baseline'] ) ) {
			$config['baseline'] = $this->sanitize_numeric_map( $input['baseline'] );
		}

		if ( isset( $input['tolerance'] ) && is_array( $input['tolerance'] ) ) {
			$config['tolerance'] = $this->sanitize_numeric_map( $input['tolerance'] );
		}

		if ( isset( $input['direction'] ) && is_array( $input['direction'] ) ) {
			$direction = array();
			foreach ( $input['direction'] as $metric => $value ) {
				$value = sanitize_key( (string) $value );
				if ( in_array( $value, array( 'higher', 'lower' ), true ) ) {
					$direction[ sanitize_key( (string) $metric ) ] = $value;
				}
			}

			$config['direction'] = $direction;
		}

		return $config;
	}

	/**
	 * Sanitise a string list.
	 *
	 * @param mixed $value Candidate list.
	 * @return array
	 */
	private function sanitize_string_list( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $item ) {
			$item = sanitize_text_field( (string) $item );
			if ( '' !== $item ) {
				$result[] = $item;
			}
		}

		return array_values( array_unique( $result ) );
	}

	/**
	 * Sanitise a metric-name → numeric map.
	 *
	 * @param array $values Candidate map.
	 * @return array
	 */
	private function sanitize_numeric_map( array $values ) {
		$result = array();
		foreach ( $values as $key => $value ) {
			if ( ! is_numeric( $value ) ) {
				continue;
			}

			$result[ sanitize_key( (string) $key ) ] = (float) $value;
		}

		return $result;
	}
}
