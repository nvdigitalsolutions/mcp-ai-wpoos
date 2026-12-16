<?php
/**
 * Robotics tool: compare two runs.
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
 * Compares deterministic metrics between two stored runs.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Compare_Runs extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_compare_runs';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Compare Runs', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Compare deterministic metrics between a base run and a comparison run: deltas, shared metrics and missing-in-base/compare lists.', 'mcp-ai-wpoos-pro' );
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
				'base_run_id'    => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Base run ID.', 'mcp-ai-wpoos-pro' ),
				),
				'compare_run_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Comparison run ID.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'base_run_id', 'compare_run_id' ),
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

		$base_id    = isset( $arguments['base_run_id'] ) ? absint( $arguments['base_run_id'] ) : 0;
		$compare_id = isset( $arguments['compare_run_id'] ) ? absint( $arguments['compare_run_id'] ) : 0;

		$base = WP_MCP_AI_Robotics_Training_Run_CPT::format_run( $base_id );
		if ( null === $base ) {
			return new WP_Error(
				'robotics_run_not_found',
				__( 'The requested base run was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'run_id' => $base_id )
			);
		}

		$compare = WP_MCP_AI_Robotics_Training_Run_CPT::format_run( $compare_id );
		if ( null === $compare ) {
			return new WP_Error(
				'robotics_run_not_found',
				__( 'The requested comparison run was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'run_id' => $compare_id )
			);
		}

		$diff = WP_MCP_AI_Robotics_Training_Run_Metrics::compare( $base['metrics'], $compare['metrics'] );

		return array(
			'success'            => true,
			'base'               => array(
				'run_id'  => (int) $base['id'],
				'label'   => $base['label'],
				'metrics' => $base['metrics'],
			),
			'compare'            => array(
				'run_id'  => (int) $compare['id'],
				'label'   => $compare['label'],
				'metrics' => $compare['metrics'],
			),
			'deltas'             => $diff['deltas'],
			'shared_metrics'     => $diff['shared_metrics'],
			'missing_in_base'    => $diff['missing_in_base'],
			'missing_in_compare' => $diff['missing_in_compare'],
		);
	}
}
