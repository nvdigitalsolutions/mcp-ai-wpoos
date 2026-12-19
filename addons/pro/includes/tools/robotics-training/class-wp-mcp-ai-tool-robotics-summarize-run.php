<?php
/**
 * Robotics tool: summarize one run.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-tool-base.php';

/**
 * Returns the stored metrics, anomalies and coverage for one run.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Summarize_Run extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_summarize_run';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Summarize Run', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Return the deterministic metrics, anomalies and channel coverage for one imported run.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'read';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'read-only', 'local-only', 'database-read', 'requires-capability' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'run_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Run ID.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'run_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$error = $this->guard();
		if ( $error ) {
			return $error;
		}

		$companion = $this->guard_robot_companion();
		if ( $companion ) {
			return $companion;
		}

		$run = WP_MCP_AI_Robotics_Training_Run_CPT::format_run( isset( $arguments['run_id'] ) ? absint( $arguments['run_id'] ) : 0 );
		if ( null === $run ) {
			return new WP_Error(
				'robotics_run_not_found',
				__( 'The requested run was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'run_id' => isset( $arguments['run_id'] ) ? absint( $arguments['run_id'] ) : 0 )
			);
		}

		$metadata = array(
			'id'             => $run['id'],
			'label'          => $run['label'],
			'program_id'     => $run['program_id'],
			'recorded_at'    => $run['recorded_at'],
			'robot_revision' => $run['robot_revision'],
			'battery'        => $run['battery'],
			'notes'          => $run['notes'],
			'lesson_id'      => $run['lesson_id'],
			'format'         => $run['format'],
		);

		return array(
			'success'   => true,
			'run'       => $metadata,
			'metrics'   => $run['metrics'],
			'anomalies' => $run['anomalies'],
			'coverage'  => $run['coverage'],
		);
	}
}
