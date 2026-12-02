<?php
/**
 * Report async ML training job status.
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
 * ML job status tool.
 */
class WP_MCP_AI_Tool_ML_Job_Status implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	use WP_MCP_AI_ML_Tool_Trait;

	/**
	 * Tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'ml_job_status';
	}

	/**
	 * Tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'ML Job Status', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Check the status and result of an asynchronous ML training job started with ml_train async=true.', 'mcp-ai-wpoos-pro' );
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
				'job_id' => array(
					'type'        => 'string',
					'description' => 'Job identifier returned when the async training request was queued.',
				),
			),
			'required'   => array( 'job_id' ),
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
			'when_to_use'     => __( 'Polling a training job queued with ml_train async=true.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Synchronous training or scoring; use ml_train, ml_predict, or ml_evaluate.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'ml_train', 'ml_list_models' ),
			'notes'           => __( 'Completed jobs include the model id, metrics, warnings, and evaluation report.', 'mcp-ai-wpoos-pro' ),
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

		$job_id = isset( $arguments['job_id'] ) ? sanitize_text_field( (string) $arguments['job_id'] ) : '';
		if ( '' === $job_id ) {
			return new WP_Error( 'wp_mcp_ai_ml_missing_job_id', __( 'A job id is required.', 'mcp-ai-wpoos-pro' ) );
		}

		return $this->service()->job_status( $job_id );
	}
}
