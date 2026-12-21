<?php
/**
 * Robotics Mathematics tool: trajectory.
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
 * Trajectory generation (trapezoidal, cubic, quintic).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Trajectory extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_trajectory';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Trajectory', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Generate a time-parameterised trajectory (trapezoidal, cubic or minimum-jerk quintic) with samples of position, velocity, acceleration and jerk.', 'mcp-ai-wpoos-pro' );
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
				'type'     => array(
					'type'        => 'string',
					'description' => __( 'Trajectory type: trapezoidal, cubic or quintic.', 'mcp-ai-wpoos-pro' ),
				),
				'start'    => array(
					'type'        => 'array',
					'description' => __( 'Start position (scalar or vector).', 'mcp-ai-wpoos-pro' ),
				),
				'end'      => array(
					'type'        => 'array',
					'description' => __( 'End position (scalar or vector).', 'mcp-ai-wpoos-pro' ),
				),
				'duration' => array(
					'type'        => 'number',
					'description' => __( 'Trajectory duration T.', 'mcp-ai-wpoos-pro' ),
				),
				'v_max'    => array(
					'type'        => 'number',
					'description' => __( 'Max velocity (trapezoidal).', 'mcp-ai-wpoos-pro' ),
				),
				'a_max'    => array(
					'type'        => 'number',
					'description' => __( 'Max acceleration (trapezoidal).', 'mcp-ai-wpoos-pro' ),
				),
				'samples'  => array(
					'type'        => 'integer',
					'description' => __( 'Number of samples.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'type', 'start', 'end' ),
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

		return WP_MCP_AI_Robotics_Math_Planning_Service::trajectory( $arguments );
	}
}
