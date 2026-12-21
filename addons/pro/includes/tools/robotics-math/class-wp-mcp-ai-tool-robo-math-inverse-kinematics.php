<?php
/**
 * Robotics Mathematics tool: inverse kinematics.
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
 * Compute joint angles for a target end-effector pose.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Inverse_Kinematics extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_inverse_kinematics';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Inverse Kinematics', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Compute joint angles that reach a target position (closed-form for 2-link planar arms, bounded damped-least-squares otherwise).', 'mcp-ai-wpoos-pro' );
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
				'model'          => array(
					'type'        => 'object',
					'description' => __( 'Robot model.', 'mcp-ai-wpoos-pro' ),
				),
				'target'         => array(
					'type'        => 'array',
					'description' => __( 'Target position [x, y] or [x, y, z], or a pose object with position.', 'mcp-ai-wpoos-pro' ),
				),
				'seed'           => array(
					'type'        => 'array',
					'description' => __( 'Initial joint guess for the numerical solver.', 'mcp-ai-wpoos-pro' ),
				),
				'elbow'          => array(
					'type'        => 'string',
					'description' => __( 'Closed-form elbow configuration: up or down.', 'mcp-ai-wpoos-pro' ),
				),
				'max_iterations' => array(
					'type'        => 'integer',
					'description' => __( 'Iteration cap for the numerical solver.', 'mcp-ai-wpoos-pro' ),
				),
				'tolerance'      => array(
					'type'        => 'number',
					'description' => __( 'Position tolerance.', 'mcp-ai-wpoos-pro' ),
				),
				'damping'        => array(
					'type'        => 'number',
					'description' => __( 'Damping factor λ for damped least squares.', 'mcp-ai-wpoos-pro' ),
				),
				'joint_limits'   => array(
					'type'        => 'array',
					'description' => __( 'Optional per-joint limits.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'model', 'target' ),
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

		return WP_MCP_AI_Robotics_Math_Kinematics_Service::inverse_kinematics( $arguments );
	}
}
