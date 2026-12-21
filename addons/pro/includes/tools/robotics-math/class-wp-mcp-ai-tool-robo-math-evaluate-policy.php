<?php
/**
 * Robotics Mathematics tool: evaluate_policy.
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
 * Evaluate a policy against a Q-table or episode (no training).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Evaluate_Policy extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_evaluate_policy';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Evaluate Policy', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Evaluate a reinforcement-learning policy without training: compute state values from a Q-table (greedy) or a discounted return from a reward episode.', 'mcp-ai-wpoos-pro' );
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
				'q_table'    => array(
					'type'        => 'array',
					'description' => __( 'Q-table: rows are states, columns are action values.', 'mcp-ai-wpoos-pro' ),
				),
				'rewards'    => array(
					'type'        => 'array',
					'description' => __( 'Reward sequence for an episode-based evaluation.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'number' ),
				),
				'policy'     => array(
					'type'        => 'string',
					'description' => __( 'Policy: greedy or stochastic.', 'mcp-ai-wpoos-pro' ),
				),
				'discount'   => array(
					'type'        => 'number',
					'description' => __( 'Discount factor γ.', 'mcp-ai-wpoos-pro' ),
				),
				'terminated' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the episode terminated.', 'mcp-ai-wpoos-pro' ),
				),
			),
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

		return WP_MCP_AI_Robotics_Math_Control_Service::evaluate_policy( $arguments );
	}
}
