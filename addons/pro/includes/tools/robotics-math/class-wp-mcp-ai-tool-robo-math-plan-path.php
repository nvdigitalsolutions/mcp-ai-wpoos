<?php
/**
 * Robotics Mathematics tool: plan_path.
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
 * Grid/graph path planning (Dijkstra, A*, bounded RRT).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Plan_Path extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_plan_path';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Plan Path', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Find a collision-free path on an occupancy grid using Dijkstra, A* or bounded RRT; returns the path, cost and expanded-node count.', 'mcp-ai-wpoos-pro' );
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
				'planner'       => array(
					'type'        => 'string',
					'description' => __( 'Planner: dijkstra, astar or rrt.', 'mcp-ai-wpoos-pro' ),
				),
				'grid'          => array(
					'type'        => 'object',
					'description' => __( 'Grid: { rows, cols, occupancy, resolution, origin }.', 'mcp-ai-wpoos-pro' ),
				),
				'start'         => array(
					'type'        => 'array',
					'description' => __( 'Start cell [row, col].', 'mcp-ai-wpoos-pro' ),
				),
				'goal'          => array(
					'type'        => 'array',
					'description' => __( 'Goal cell [row, col].', 'mcp-ai-wpoos-pro' ),
				),
				'heuristic'     => array(
					'type'        => 'string',
					'description' => __( 'A* heuristic: euclidean, manhattan or chebyshev.', 'mcp-ai-wpoos-pro' ),
				),
				'max_samples'   => array(
					'type'        => 'integer',
					'description' => __( 'RRT sample cap.', 'mcp-ai-wpoos-pro' ),
				),
				'allow_unknown' => array(
					'type'        => 'boolean',
					'description' => __( 'Treat unknown (-1) cells as free.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'planner', 'grid', 'start', 'goal' ),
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

		return WP_MCP_AI_Robotics_Math_Planning_Service::plan_path( $arguments );
	}
}
