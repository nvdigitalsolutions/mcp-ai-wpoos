<?php
/**
 * Robotics Mathematics tool: forward kinematics.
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
 * Compute the end-effector pose given joint angles.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robo_Math_Forward_Kinematics extends WP_MCP_AI_Robotics_Math_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robo_math_forward_kinematics';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robo Math Forward Kinematics', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Compute the end-effector pose from joint angles for a DH, modified-DH or transform-chain robot model.', 'mcp-ai-wpoos-pro' );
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
				'model'        => array(
					'type'        => 'object',
					'description' => __( 'Robot model: { type: dh|mdh|chain, params|links, base?, tool? }.', 'mcp-ai-wpoos-pro' ),
				),
				'joints'       => array(
					'type'        => 'object',
					'description' => __( 'Joint angles: { values: [...], angle_unit?: rad|deg }.', 'mcp-ai-wpoos-pro' ),
				),
				'joint_limits' => array(
					'type'        => 'array',
					'description' => __( 'Optional per-joint limits [[lo, hi], ...].', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'model', 'joints' ),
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

		return WP_MCP_AI_Robotics_Math_Kinematics_Service::forward_kinematics( $arguments );
	}
}
