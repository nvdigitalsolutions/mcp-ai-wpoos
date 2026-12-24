<?php
/**
 * Robotics Mathematics tool: pid_step.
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
 * One discrete PID control step.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Pid_Step extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_pid_step';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math PID Step', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Run one discrete PID control step with optional feedforward and anti-windup; returns the control output, its terms and the next state.', 'mcp-ai-wpoos-pro' );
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
				'config'       => array(
					'type'        => 'object',
					'description' => __( 'Controller config: { kp, ki, kd, feedforward?, anti_windup?, limits? }.', 'mcp-ai-wpoos-pro' ),
				),
				'setpoint'     => array(
					'type'        => 'number',
					'description' => __( 'Desired value.', 'mcp-ai-wpoos-pro' ),
				),
				'measurement'  => array(
					'type'        => 'number',
					'description' => __( 'Measured value.', 'mcp-ai-wpoos-pro' ),
				),
				'state'        => array(
					'type'        => 'object',
					'description' => __( 'Controller state from the previous step.', 'mcp-ai-wpoos-pro' ),
				),
				'dt'           => array(
					'type'        => 'number',
					'description' => __( 'Time step.', 'mcp-ai-wpoos-pro' ),
				),
				'velocity'     => array(
					'type'        => 'number',
					'description' => __( 'Velocity for feedforward.', 'mcp-ai-wpoos-pro' ),
				),
				'acceleration' => array(
					'type'        => 'number',
					'description' => __( 'Acceleration for feedforward.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'config', 'setpoint', 'measurement', 'dt' ),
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

		return WP_MCP_AI_Robotics_Math_Control_Service::pid_step( $arguments );
	}
}
