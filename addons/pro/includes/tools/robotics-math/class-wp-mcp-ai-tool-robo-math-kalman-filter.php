<?php
/**
 * Robotics Mathematics tool: kalman_filter.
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
 * Kalman filter predict/update with Joseph-form covariance.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Kalman_Filter extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_kalman_filter';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Kalman Filter', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Estimate a system state from model predictions and noisy measurements: one Kalman predict/update step with Joseph-form covariance and PSD validation.', 'mcp-ai-wpoos-pro' );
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
				'model'         => array(
					'type'        => 'string',
					'description' => __( 'Model: 1d_position or 2d_constant_velocity.', 'mcp-ai-wpoos-pro' ),
				),
				'state'         => array(
					'type'        => 'object',
					'description' => __( 'State: { mean: [...], covariance: [[...]] }.', 'mcp-ai-wpoos-pro' ),
				),
				'F'             => array(
					'type'        => 'array',
					'description' => __( 'State transition matrix F.', 'mcp-ai-wpoos-pro' ),
				),
				'H'             => array(
					'type'        => 'array',
					'description' => __( 'Observation matrix H.', 'mcp-ai-wpoos-pro' ),
				),
				'Q'             => array(
					'type'        => 'array',
					'description' => __( 'Process noise covariance Q.', 'mcp-ai-wpoos-pro' ),
				),
				'R'             => array(
					'type'        => 'array',
					'description' => __( 'Measurement noise covariance R.', 'mcp-ai-wpoos-pro' ),
				),
				'measurement'   => array(
					'type'        => 'array',
					'description' => __( 'Measurement vector z.', 'mcp-ai-wpoos-pro' ),
				),
				'control_input' => array(
					'type'        => 'object',
					'description' => __( 'Optional { B, u } control input.', 'mcp-ai-wpoos-pro' ),
				),
				'step'          => array(
					'type'        => 'string',
					'description' => __( 'Step mode: predict, update or both.', 'mcp-ai-wpoos-pro' ),
				),
				'dt'            => array(
					'type'        => 'number',
					'description' => __( 'Time step for the constant-velocity model.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'state' ),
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

		return WP_MCP_AI_Robotics_Math_Sensing_Service::kalman_filter( $arguments );
	}
}
