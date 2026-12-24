<?php
/**
 * Robotics Mathematics tool: simulate_step_response.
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
 * Closed-loop step response of a first-order plant with a PID controller.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Simulate_Step_Response extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_simulate_step_response';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Simulate Step Response', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Simulate a closed-loop first-order plant with a PID controller and report overshoot, rise time, settling time and steady-state error.', 'mcp-ai-wpoos-pro' );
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
				'plant'    => array(
					'type'        => 'object',
					'description' => __( 'Plant: { gain, time_constant, delay? }.', 'mcp-ai-wpoos-pro' ),
				),
				'config'   => array(
					'type'        => 'object',
					'description' => __( 'PID controller config.', 'mcp-ai-wpoos-pro' ),
				),
				'setpoint' => array(
					'type'        => 'number',
					'description' => __( 'Setpoint.', 'mcp-ai-wpoos-pro' ),
				),
				'duration' => array(
					'type'        => 'number',
					'description' => __( 'Simulation duration.', 'mcp-ai-wpoos-pro' ),
				),
				'dt'       => array(
					'type'        => 'number',
					'description' => __( 'Time step.', 'mcp-ai-wpoos-pro' ),
				),
				'band'     => array(
					'type'        => 'number',
					'description' => __( 'Settling band fraction (default 0.02).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'plant', 'config', 'setpoint' ),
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

		return WP_MCP_AI_Robotics_Math_Control_Service::simulate_step_response( $arguments );
	}
}
