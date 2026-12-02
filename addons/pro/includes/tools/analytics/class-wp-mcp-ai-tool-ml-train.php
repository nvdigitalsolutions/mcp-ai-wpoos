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
				'algorithm'       => array(
					'type'        => 'string',
					'enum'        => array( 'linear_regression', 'logistic_regression', 'decision_tree', 'random_forest', 'k_nearest_neighbors', 'support_vector_machine', 'k_means', 'naive_bayes' ),
					'description' => 'Algorithm to train.',
				),
				'source'          => array(
					'type'        => 'string',
					'enum'        => array( 'rows', 'woocommerce_orders', 'woocommerce_products', 'inventory', 'metric_events', 'crm_deals' ),
					'description' => 'Training-data source. Use rows (default) to supply rows directly, or a registered read-only provider.',
				),
				'source_limit'    => array(
					'type'        => 'integer',
					'description' => 'Maximum rows to read from a provider (1-5000, default 2000).',
				),
				'rows'            => array(
					'type'        => 'array',
					'description' => 'Row objects containing features and the label key.',
					'items'       => array( 'type' => 'object' ),
				),
				'label_key'       => array(
					'type'        => 'string',
					'description' => 'Key holding the target label.',
				),
				'feature_keys'    => array(
					'type'        => 'array',
					'description' => 'Optional numeric feature keys; defaults to every numeric key except the label.',
					'items'       => array( 'type' => 'string' ),
				),
				'params'          => array(
					'type'        => 'object',
					'description' => 'Algorithm hyperparameters.',
				),
				'seed'            => array(
					'type'        => 'integer',
					'description' => 'Random seed for reproducibility.',
				),
				'async'           => array(
					'type'        => 'boolean',
					'description' => 'Queue the training job instead of running it in this request.',
				),
				'priority'        => array(
					'type'        => 'string',
					'enum'        => array( 'low', 'normal', 'high' ),
					'description' => 'Queue priority when async is true.',
				),
				'idempotency_key' => array(
					'type'        => 'string',
					'description' => 'Optional de-duplication key for async jobs.',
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

		if ( 'rows' !== $source ) {
			if ( ! empty( $arguments['async'] ) ) {
				return new WP_Error( 'wp_mcp_ai_ml_async_source_unsupported', __( 'Async training requires explicit rows; provider sources run synchronously.', 'mcp-ai-wpoos-pro' ) );
			}

			$limit = isset( $arguments['source_limit'] ) ? absint( $arguments['source_limit'] ) : 2000;

			return $this->service()->train_from_source( $source, $algorithm, $params, $limit );
		}

		if ( '' === $label_key ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_label', __( 'A label key is required when source is rows.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! empty( $arguments['async'] ) ) {
			$priority = isset( $arguments['priority'] ) ? sanitize_key( (string) $arguments['priority'] ) : 'normal';
			$unique   = isset( $arguments['idempotency_key'] ) ? sanitize_text_field( (string) $arguments['idempotency_key'] ) : null;

			return $this->service()->enqueue_train( $rows, $label_key, $algorithm, $params, $feature_keys, $priority, $unique );
		}

		$result = $this->service()->train( $rows, $label_key, $algorithm, $params, $feature_keys );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'     => true,
			'model'       => $result['model'],
			'metrics'     => $result['metrics'],
			'evaluation'  => $result['evaluation'] ?? null,
			'model_card'  => $result['model_card'] ?? null,
			'calibration' => $result['calibration'] ?? null,
			'warnings'    => $result['warnings'],
			'message'     => $result['message'],
		);
	}
}
