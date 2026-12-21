<?php
/**
 * Robotics Mathematics tool: avoid_obstacles.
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
 * Reactive obstacle avoidance (potential field).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Avoid_Obstacles extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_avoid_obstacles';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Avoid Obstacles', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Propose a safe velocity given the current pose, velocity and nearby obstacles (advisory only).', 'mcp-ai-wpoos-pro' );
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
				'pose'             => array(
					'type'        => 'object',
					'description' => __( 'Current pose { position: [x, y] }.', 'mcp-ai-wpoos-pro' ),
				),
				'position'         => array(
					'type'        => 'array',
					'description' => __( 'Current position [x, y] (alternative to pose).', 'mcp-ai-wpoos-pro' ),
				),
				'velocity'         => array(
					'type'        => 'array',
					'description' => __( 'Current velocity [x, y].', 'mcp-ai-wpoos-pro' ),
				),
				'goal'             => array(
					'type'        => 'array',
					'description' => __( 'Goal position [x, y].', 'mcp-ai-wpoos-pro' ),
				),
				'obstacles'        => array(
					'type'        => 'array',
					'description' => __( 'Obstacles: [{ position: [x, y], radius }].', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'object' ),
				),
				'max_speed'        => array(
					'type'        => 'number',
					'description' => __( 'Maximum speed.', 'mcp-ai-wpoos-pro' ),
				),
				'influence_radius' => array(
					'type'        => 'number',
					'description' => __( 'Obstacle influence radius.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'pose', 'obstacles' ),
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

		return WP_MCP_AI_Robotics_Math_Planning_Service::avoid_obstacles( $arguments );
	}
}
