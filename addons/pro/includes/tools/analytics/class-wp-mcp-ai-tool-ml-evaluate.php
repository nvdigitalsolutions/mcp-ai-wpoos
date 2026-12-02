<?php
/**
 * Evaluate a stored ML model on labelled rows.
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
 * ML evaluate tool.
 */
class WP_MCP_AI_Tool_ML_Evaluate implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	use WP_MCP_AI_ML_Tool_Trait;

	/**
	 * Tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'ml_evaluate';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Evaluate ML Model', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Score a stored model on labelled rows and return regression, classification, or clustering metrics.', 'mcp-ai-wpoos-pro' );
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
				'model_id'  => array(
					'type'        => 'string',
					'description' => 'Model ID or alias such as champion.',
				),
				'rows'      => array(
					'type'        => 'array',
					'description' => 'Labelled row objects.',
					'items'       => array( 'type' => 'object' ),
				),
				'label_key' => array(
					'type'        => 'string',
					'description' => 'Key holding the target label.',
				),
			),
			'required'   => array( 'model_id', 'rows', 'label_key' ),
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
			'when_to_use'     => __( 'Measuring model quality on a holdout or newly labelled batch.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Scoring unlabelled rows; use ml_predict.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'ml_train', 'ml_predict', 'ml_list_models' ),
			'notes'           => __( 'Binary metrics use the second sorted class as the positive label.', 'mcp-ai-wpoos-pro' ),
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

		$model_id  = isset( $arguments['model_id'] ) ? sanitize_text_field( (string) $arguments['model_id'] ) : '';
		$label_key = isset( $arguments['label_key'] ) ? sanitize_text_field( (string) $arguments['label_key'] ) : '';
		$rows      = $this->clamp_rows( $this->sanitize_rows( $arguments['rows'] ?? array() ) );

		if ( '' === $model_id || '' === $label_key ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_argument', __( 'A model ID and label key are required.', 'mcp-ai-wpoos-pro' ) );
		}

		return $this->service()->evaluate( $model_id, $rows, $label_key );
	}
}
