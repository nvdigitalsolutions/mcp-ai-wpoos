<?php
/**
 * Robotics Mathematics tool: lidar_to_points.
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
 * Convert a LiDAR polar scan into Cartesian points.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Lidar_To_Points extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_lidar_to_points';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math LiDAR to Points', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Convert LiDAR (range, angle) scan measurements into Cartesian points in the world frame using the sensor pose.', 'mcp-ai-wpoos-pro' );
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
				'scan'        => array(
					'type'        => 'array',
					'description' => __( 'Scan points: [{ range, angle }, ...].', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'object' ),
				),
				'sensor_pose' => array(
					'type'        => 'object',
					'description' => __( 'Sensor pose transform { rotation, translation, frame? }.', 'mcp-ai-wpoos-pro' ),
				),
				'angle_unit'  => array(
					'type'        => 'string',
					'description' => __( 'Angle unit: rad or deg.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'scan' ),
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

		return WP_MCP_AI_Robotics_Math_Sensing_Service::lidar_to_points( $arguments );
	}
}
