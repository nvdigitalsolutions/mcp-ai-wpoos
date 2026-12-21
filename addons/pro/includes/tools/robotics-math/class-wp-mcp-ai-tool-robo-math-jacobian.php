<?php
/**
 * Robotics Mathematics tool: jacobian.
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
 * Compute the geometric Jacobian at a joint configuration.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Jacobian extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_jacobian';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Jacobian', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Compute the geometric Jacobian (linear + angular) of a robot model at a joint configuration, with rank and singularity flag.', 'mcp-ai-wpoos-pro' );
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
				'model'  => array(
					'type'        => 'object',
					'description' => __( 'Robot model.', 'mcp-ai-wpoos-pro' ),
				),
				'joints' => array(
					'type'        => 'object',
					'description' => __( 'Joint configuration: { values: [...], angle_unit? }.', 'mcp-ai-wpoos-pro' ),
				),
				'strict' => array(
					'type'        => 'boolean',
					'description' => __( 'Return an error when the Jacobian is singular.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'model', 'joints' ),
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

		return WP_MCP_AI_Robotics_Math_Kinematics_Service::jacobian( $arguments );
	}
}
