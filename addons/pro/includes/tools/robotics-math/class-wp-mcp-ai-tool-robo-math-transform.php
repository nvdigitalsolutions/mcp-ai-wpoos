<?php
/**
 * Robotics Mathematics tool: transform.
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
 * Compose, invert and apply 4×4 homogeneous transforms.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Transform extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_transform';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Transform', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Build, compose, invert and apply 4×4 homogeneous transforms; change the frame of a point.', 'mcp-ai-wpoos-pro' );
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
				'operation'   => array(
					'type'        => 'string',
					'description' => __( 'Operation: compose, invert, apply_point or from_pose.', 'mcp-ai-wpoos-pro' ),
				),
				'transforms'  => array(
					'type'        => 'array',
					'description' => __( 'List of transforms to compose.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'object' ),
				),
				'transform'   => array(
					'type'        => 'object',
					'description' => __( 'A single transform (rotation + translation or matrix).', 'mcp-ai-wpoos-pro' ),
				),
				'rotation'    => array(
					'type'        => 'array',
					'description' => __( 'Rotation quaternion [x, y, z, w] or {format, values}.', 'mcp-ai-wpoos-pro' ),
				),
				'translation' => array(
					'type'        => 'array',
					'description' => __( 'Translation [x, y, z].', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'number' ),
				),
				'point'       => array(
					'type'        => 'array',
					'description' => __( 'Point [x, y, z] to apply the transform to.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'number' ),
				),
				'matrix'      => array(
					'type'        => 'array',
					'description' => __( '4×4 transform matrix.', 'mcp-ai-wpoos-pro' ),
				),
				'angle_unit'  => array(
					'type'        => 'string',
					'description' => __( 'Angle unit: rad or deg.', 'mcp-ai-wpoos-pro' ),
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

		return WP_MCP_AI_Robotics_Math_Geometry_Service::transform( $arguments );
	}
}
