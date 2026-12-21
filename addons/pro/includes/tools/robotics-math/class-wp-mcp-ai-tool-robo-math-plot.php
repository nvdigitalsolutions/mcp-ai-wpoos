<?php
/**
 * Robotics Mathematics tool: plot.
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
 * Deterministic SVG plot for trajectory/frames/points results.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Plot extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_plot';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Plot', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Render a deterministic SVG of a trajectory, coordinate frames or point cloud (no AI, no external service).', 'mcp-ai-wpoos-pro' );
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
				'kind'   => array(
					'type'        => 'string',
					'description' => __( 'Plot kind: trajectory, frames or points.', 'mcp-ai-wpoos-pro' ),
				),
				'data'   => array(
					'type'        => 'object',
					'description' => __( 'Data from a prior tool result (samples / points / frames).', 'mcp-ai-wpoos-pro' ),
				),
				'width'  => array(
					'type'        => 'integer',
					'description' => __( 'SVG width in px.', 'mcp-ai-wpoos-pro' ),
				),
				'height' => array(
					'type'        => 'integer',
					'description' => __( 'SVG height in px.', 'mcp-ai-wpoos-pro' ),
				),
				'attach' => array(
					'type'        => 'boolean',
					'description' => __( 'When true, save the SVG as a WordPress attachment.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'kind', 'data' ),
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

		return WP_MCP_AI_Robotics_Math_Plot_Service::plot( $arguments );
	}
}
