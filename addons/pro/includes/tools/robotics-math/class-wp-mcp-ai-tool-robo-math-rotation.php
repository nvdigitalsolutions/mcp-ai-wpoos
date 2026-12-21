<?php
/**
 * Robotics Mathematics tool: rotation.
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
 * Convert, compose and invert rotations.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Rotation extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_rotation';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Rotation', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Convert, compose or invert rotations between matrix, quaternion (xyzw), Euler angles and axis-angle, using REP 103 conventions.', 'mcp-ai-wpoos-pro' );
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
				'operation'       => array(
					'type'        => 'string',
					'description' => __( 'Operation: convert, compose or invert.', 'mcp-ai-wpoos-pro' ),
				),
				'format'          => array(
					'type'        => 'string',
					'description' => __( 'Input rotation format: matrix, quaternion, euler or axis_angle.', 'mcp-ai-wpoos-pro' ),
				),
				'values'          => array(
					'type'        => 'array',
					'description' => __( 'Rotation values in the declared format.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'number' ),
				),
				'to_format'       => array(
					'type'        => 'string',
					'description' => __( 'Target format for convert.', 'mcp-ai-wpoos-pro' ),
				),
				'order'           => array(
					'type'        => 'string',
					'description' => __( 'Euler axis order (default xyz).', 'mcp-ai-wpoos-pro' ),
				),
				'angle_unit'      => array(
					'type'        => 'string',
					'description' => __( 'Angle unit: rad or deg.', 'mcp-ai-wpoos-pro' ),
				),
				'transformations' => array(
					'type'        => 'array',
					'description' => __( 'List of rotations to compose.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'object' ),
				),
			),
			'required'             => array( 'operation' ),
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

		return WP_MCP_AI_Robotics_Math_Geometry_Service::rotation( $arguments );
	}
}
