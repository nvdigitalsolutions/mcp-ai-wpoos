<?php
/**
 * Robotics Mathematics tool: workspace.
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

require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-tool-base.php';

/**
 * Sample the reachable workspace and query target reachability.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Workspace extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_workspace';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Workspace', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Sample the reachable workspace of a robot model over joint limits and optionally test whether a target pose is reachable.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'read-only', 'local-only' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'model'        => array(
					'type'        => 'object',
					'description' => __( 'Robot model.', 'mcp-ai-wpoos-pro' ),
				),
				'joint_limits' => array(
					'type'        => 'array',
					'description' => __( 'Per-joint limits [[lo, hi], ...].', 'mcp-ai-wpoos-pro' ),
				),
				'samples'      => array(
					'type'        => 'integer',
					'description' => __( 'Samples per joint (capped at 2000).', 'mcp-ai-wpoos-pro' ),
				),
				'target'       => array(
					'type'        => 'array',
					'description' => __( 'Optional target position to test reachability.', 'mcp-ai-wpoos-pro' ),
				),
				'tolerance'    => array(
					'type'        => 'number',
					'description' => __( 'Reachability tolerance.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'model' ),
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
		$error = $this->guard_toolkit();
		if ( $error ) {
			return $error;
		}

		return WP_MCP_AI_Robotics_Math_Kinematics_Service::workspace( $arguments );
	}
}
