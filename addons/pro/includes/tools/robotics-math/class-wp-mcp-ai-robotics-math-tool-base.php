<?php
/**
 * Robotics Mathematics Pro Toolkit — Abstract Tool Base.
 *
 * Shared boilerplate for the 18 `robo_math_*` tools: capability gate, toolkit
 * enable gate, diagnostics envelope and the shared service requires.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-settings.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-standards.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-geometry-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-kinematics-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-sensing-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-planning-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-control-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-plot-service.php';

/**
 * Base class for Robotics Mathematics toolkit tools.
 *
 * @since 1.0.0
 */
abstract class WP_MCP_AI_Robotics_Math_Tool_Base implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * JSON-client safe integer ceiling.
	 *
	 * @var int
	 */
	const MAX_SAFE_INTEGER = 9007199254740991;

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_slug();

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_name();

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_description();

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_parameters_schema();

	/**
	 * {@inheritdoc}
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 */
	abstract public function execute( array $arguments = array(), array $context = array() );

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Computing deterministic robotics mathematics: rotations, transforms, kinematics, sensing, planning, trajectories, PID control and reinforcement-learning evaluation.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Actuating a robot, driving hardware, or symbolic algebra (use the Math toolkit for general algebra and Robotics Training for teaching records).', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'robo_math_rotation', 'robo_math_forward_kinematics', 'robo_math_inverse_kinematics' ),
			'notes'           => __( 'Every result is computed deterministically and carries a diagnostics block (units, conventions, tolerance, convergence). Quote the returned numbers.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Required WordPress capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'read';
	}

	/**
	 * Whether this tool requires the Pro addon.
	 *
	 * @return bool
	 */
	public function requires_base_pro() {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'read-only', 'local-only' );
	}

	/**
	 * Standard permission gate.
	 *
	 * @return WP_Error|null
	 */
	protected function guard() {
		// phpcs:ignore WordPress.WP.Capabilities.Undetermined -- Capability comes from get_required_capability(), which returns 'read'.
		if ( ! current_user_can( $this->get_required_capability() ) ) {
			return new WP_Error(
				'robo_math_forbidden',
				__( 'You do not have permission to use this robotics mathematics tool.', 'mcp-ai-wpoos-pro' )
			);
		}

		return null;
	}

	/**
	 * Toolkit enable gate.
	 *
	 * @return WP_Error|null
	 */
	protected function guard_enabled() {
		if ( ! WP_MCP_AI_Robotics_Math_Settings::is_enabled() ) {
			return new WP_Error(
				'robo_math_tool_disabled',
				__( 'The Robotics Mathematics toolkit is disabled. Enable it in NV oOS Pro settings.', 'mcp-ai-wpoos-pro' )
			);
		}

		return null;
	}

	/**
	 * Standard tool guard (capability + enabled).
	 *
	 * @return WP_Error|null
	 */
	protected function guard_toolkit() {
		$error = $this->guard();
		if ( $error ) {
			return $error;
		}

		return $this->guard_enabled();
	}
}
