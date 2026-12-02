<?php
/**
 * Predict with a stored ML model.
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
 * ML predict tool.
 */
class WP_MCP_AI_Tool_ML_Predict implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	use WP_MCP_AI_ML_Tool_Trait;

	/**
	 * Tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'ml_predict';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Predict with ML Model', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Load a stored model by ID or alias and generate predictions, with class probabilities for classifiers.', 'mcp-ai-wpoos-pro' );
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
				'model_id' => array(
					'type'        => 'string',
					'description' => 'Model ID or alias such as champion.',
				),
				'rows'     => array(
					'type'        => 'array',
					'description' => 'Row objects containing the model features.',
					'items'       => array( 'type' => 'object' ),
				),
				'explain'  => array(
					'type'        => 'boolean',
					'description' => 'Include a model-level explanation (coefficients, importances, centroids, or permutation importance).',
				),
			),
			'required'   => array( 'model_id', 'rows' ),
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
		$flags              = $this->base_capability_flags();
		$flags['read-only'] = true;

		return $flags;
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Scoring new rows with an existing model, including probabilities for classification.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Training a new model; use ml_train. Evaluating on labelled rows; use ml_evaluate.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'ml_train', 'ml_evaluate', 'ml_list_models' ),
			'notes'           => __( 'Rows are capped at 5,000 and must contain every feature recorded at training time.', 'mcp-ai-wpoos-pro' ),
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

		$model_id = isset( $arguments['model_id'] ) ? sanitize_text_field( (string) $arguments['model_id'] ) : '';
		$rows     = $this->clamp_rows( $this->sanitize_rows( $arguments['rows'] ?? array() ) );

		if ( '' === $model_id ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_model', __( 'A model ID or alias is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$explain = ! empty( $arguments['explain'] );

		return $this->service()->predict( $model_id, $rows, $explain );
	}
}
