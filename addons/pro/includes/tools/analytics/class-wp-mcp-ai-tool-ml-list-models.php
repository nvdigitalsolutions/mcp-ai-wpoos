<?php
/**
 * List stored ML models.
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
 * ML list models tool.
 */
class WP_MCP_AI_Tool_ML_List_Models implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	use WP_MCP_AI_ML_Tool_Trait;

	/**
	 * Tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'ml_list_models';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'List ML Models', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'List stored models with their algorithm, version, creation time, seed, and evaluation metrics.', 'mcp-ai-wpoos-pro' );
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
				'algorithm' => array(
					'type'        => 'string',
					'description' => 'Optional algorithm filter.',
				),
				'limit'     => array(
					'type'        => 'integer',
					'description' => 'Maximum models to return (1-100, default 20).',
				),
			),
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
			'when_to_use'     => __( 'Discovering model IDs, versions, and aliases before prediction or evaluation.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Training or scoring; use ml_train, ml_predict, or ml_evaluate.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'ml_train', 'ml_predict', 'ml_evaluate' ),
			'notes'           => __( 'Returns metrics as recorded at training time; use ml_evaluate for fresh metrics.', 'mcp-ai-wpoos-pro' ),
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
		$limit     = isset( $arguments['limit'] ) ? absint( $arguments['limit'] ) : 20;

		$models = $this->service()->list_models( $algorithm, $limit );

		return array(
			'success' => true,
			'models'  => $models,
			'count'   => count( $models ),
			'message' => sprintf(
				/* translators: %d: model count */
				__( 'Found %d model(s).', 'mcp-ai-wpoos-pro' ),
				count( $models )
			),
		);
	}
}
