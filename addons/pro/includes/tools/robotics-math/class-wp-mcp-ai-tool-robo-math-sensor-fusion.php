<?php
/**
 * Robotics Mathematics tool: sensor_fusion.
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
 * Inverse-variance weighted fusion of independent estimates.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Sensor_Fusion extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_sensor_fusion';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Sensor Fusion', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Combine independent position estimates using inverse-variance weighted fusion; returns the fused estimate, variance and weights.', 'mcp-ai-wpoos-pro' );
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
				'estimates' => array(
					'type'        => 'array',
					'description' => __( 'Estimates: [{ value: [...], variance: number }, ...].', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'object' ),
				),
			),
			'required'             => array( 'estimates' ),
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

		return WP_MCP_AI_Robotics_Math_Sensing_Service::sensor_fusion( $arguments );
	}
}
