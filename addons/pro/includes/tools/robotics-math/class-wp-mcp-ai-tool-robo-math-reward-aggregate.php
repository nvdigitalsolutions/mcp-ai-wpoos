<?php
/**
 * Robotics Mathematics tool: reward_aggregate.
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
 * Aggregate per-step rewards into episode returns.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Reward_Aggregate extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_reward_aggregate';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Reward Aggregate', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Aggregate per-step rewards into an undiscounted episode return and a discounted return Σ γᵗ rₜ.', 'mcp-ai-wpoos-pro' );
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
				'rewards'  => array(
					'type'        => 'array',
					'description' => __( 'Per-step rewards.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'number' ),
				),
				'discount' => array(
					'type'        => 'number',
					'description' => __( 'Discount factor γ.', 'mcp-ai-wpoos-pro' ),
				),
				'truncate' => array(
					'type'        => 'integer',
					'description' => __( 'Optional truncation length (0 = no truncation).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'rewards' ),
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

		return WP_MCP_AI_Robotics_Math_Control_Service::reward_aggregate( $arguments );
	}
}
