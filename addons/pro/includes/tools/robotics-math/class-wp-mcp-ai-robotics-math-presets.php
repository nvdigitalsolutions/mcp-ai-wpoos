<?php
/**
 * Robotics Mathematics — Schedule and Workflow Presets.
 *
 * One weekly schedule preset and two workflow presets. Every message
 * instructs the assistant to quote only tool-returned numbers.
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

/**
 * Preset definitions for the Robotics Mathematics toolkit.
 *
 * @since 1.0.0
 */
final class WP_MCP_AI_Robotics_Math_Presets {

	/**
	 * Schedule presets.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules() {
		return array(
			'robo_math_weekly_worked_example' => array(
				'name'          => __( 'Weekly Robotics Math Worked Example', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Runs one worked example per concept through the deterministic robo_math tools and presents the numbers. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_math',
				'category'      => 'education',
				'icon'          => 'dashicons-calculator',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'math', 'weekly', 'worked-example' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robo_math_forward_kinematics and robo_math_inverse_kinematics for a 2-link arm with links 1,1 and target (1.2,0.8), then robo_math_pid_step with kp=1, ki=0.5, kd=0.1, dt=0.1, setpoint 2, measurement 0. Summarise the returned values only and end without sending anything.',
					),
				),
			),
			'robo_math_weekly_sensing_check'  => array(
				'name'          => __( 'Weekly Robotics Math Sensing Check', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Runs triangulation, LiDAR mapping, sensor fusion and a Kalman filter step over fixed inputs and presents the returned numbers. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_math',
				'category'      => 'education',
				'icon'          => 'dashicons-visibility',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'math', 'sensing', 'weekly' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robo_math_triangulate for two rays, robo_math_lidar_to_points for a short scan, robo_math_sensor_fusion for two estimates and robo_math_kalman_filter for one 1D step. Summarise the returned values only and end without sending anything.',
					),
				),
			),
			'robo_math_weekly_planning_check' => array(
				'name'          => __( 'Weekly Robotics Math Planning Check', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Runs path planning, obstacle avoidance and trajectory generation over fixed inputs and presents the returned numbers. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_math',
				'category'      => 'education',
				'icon'          => 'dashicons-editor-ol',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'math', 'planning', 'weekly' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robo_math_plan_path on a small grid, robo_math_avoid_obstacles for one obstacle and robo_math_trajectory for a trapezoidal profile. Summarise the returned values only and end without sending anything.',
					),
				),
			),
			'robo_math_weekly_control_check'  => array(
				'name'          => __( 'Weekly Robotics Math Control Check', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Runs a PID step and a step-response simulation over fixed inputs and presents the returned numbers. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_math',
				'category'      => 'education',
				'icon'          => 'dashicons-admin-generic',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'math', 'control', 'weekly' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robo_math_pid_step with kp=1, ki=0.5, kd=0.1, dt=0.1, setpoint 2, measurement 0 and robo_math_simulate_step_response for a short horizon. Summarise the returned values only and end without sending anything.',
					),
				),
			),
			'robo_math_weekly_rl_check'       => array(
				'name'          => __( 'Weekly Robotics Math RL Check', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Evaluates a deterministic policy and aggregates rewards over fixed inputs and presents the returned numbers. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_math',
				'category'      => 'education',
				'icon'          => 'dashicons-chart-line',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'math', 'rl', 'weekly' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robo_math_evaluate_policy for a short reward sequence and robo_math_reward_aggregate over fixed per-step rewards. Summarise the returned values only and end without sending anything.',
					),
				),
			),
		);
	}

	/**
	 * Workflow presets.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function workflows() {
		return array(
			'robo_math_kinematics_check' => array(
				'name'        => __( 'Robo Math Kinematics Check', 'mcp-ai-wpoos-pro' ),
				'description' => __( 'Loads a robot model and joint angles, computes forward kinematics, inverse kinematics and the Jacobian, then outputs the collected payloads.', 'mcp-ai-wpoos-pro' ),
				'category'    => 'robotics_math',
				'icon'        => 'dashicons-networking',
				'tags'        => array( 'robotics', 'kinematics', 'math' ),
				'nodes'       => array(
					array(
						'id'       => 'input',
						'type'     => 'input',
						'position' => array(
							'x' => 250,
							'y' => 0,
						),
						'data'     => array(
							'label'       => __( 'Model & Target', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'model, joints and target for the kinematics check.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'fk',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 100,
						),
						'data'     => array(
							'label'       => __( 'Forward Kinematics', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robo_math_forward_kinematics',
							'arguments'   => array(
								'model'  => '{{input.model}}',
								'joints' => '{{input.joints}}',
							),
							'description' => __( 'Compute the end-effector pose from joint angles.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'ik',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 200,
						),
						'data'     => array(
							'label'       => __( 'Inverse Kinematics', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robo_math_inverse_kinematics',
							'arguments'   => array(
								'model'  => '{{input.model}}',
								'target' => '{{input.target}}',
							),
							'description' => __( 'Recover joint angles for the target pose.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'jacobian',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 300,
						),
						'data'     => array(
							'label'       => __( 'Jacobian', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robo_math_jacobian',
							'arguments'   => array(
								'model'  => '{{input.model}}',
								'joints' => '{{input.joints}}',
							),
							'description' => __( 'Geometric Jacobian and singularity check.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'output',
						'type'     => 'output',
						'position' => array(
							'x' => 250,
							'y' => 400,
						),
						'data'     => array(
							'label'       => __( 'Kinematics Result', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'Collected forward/inverse kinematics and Jacobian payloads.', 'mcp-ai-wpoos-pro' ),
						),
					),
				),
				'edges'       => array(
					array(
						'id'           => 'e1',
						'source'       => 'input',
						'target'       => 'fk',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e2',
						'source'       => 'fk',
						'target'       => 'ik',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e3',
						'source'       => 'ik',
						'target'       => 'jacobian',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e4',
						'source'       => 'jacobian',
						'target'       => 'output',
						'sourceHandle' => 'output',
					),
				),
			),
			'robo_math_pid_tune_check'   => array(
				'name'        => __( 'Robo Math PID Tune Check', 'mcp-ai-wpoos-pro' ),
				'description' => __( 'Evaluates a PID controller on a first-order plant and reports overshoot, rise time, settling time and steady-state error.', 'mcp-ai-wpoos-pro' ),
				'category'    => 'robotics_math',
				'icon'        => 'dashicons-controls-play',
				'tags'        => array( 'robotics', 'control', 'pid', 'math' ),
				'nodes'       => array(
					array(
						'id'       => 'input',
						'type'     => 'input',
						'position' => array(
							'x' => 250,
							'y' => 0,
						),
						'data'     => array(
							'label'       => __( 'Plant & Gains', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'plant, config and setpoint for the tuning check.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'step',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 100,
						),
						'data'     => array(
							'label'       => __( 'PID Step', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robo_math_pid_step',
							'arguments'   => array(
								'config'      => '{{input.config}}',
								'setpoint'    => '{{input.setpoint}}',
								'measurement' => 0,
								'dt'          => 0.01,
							),
							'description' => __( 'One discrete PID step.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'response',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 200,
						),
						'data'     => array(
							'label'       => __( 'Step Response', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robo_math_simulate_step_response',
							'arguments'   => array(
								'plant'    => '{{input.plant}}',
								'config'   => '{{input.config}}',
								'setpoint' => '{{input.setpoint}}',
								'duration' => 5,
								'dt'       => 0.01,
							),
							'description' => __( 'Closed-loop step-response metrics.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'output',
						'type'     => 'output',
						'position' => array(
							'x' => 250,
							'y' => 300,
						),
						'data'     => array(
							'label'       => __( 'Tuning Result', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'Collected PID step and step-response payloads.', 'mcp-ai-wpoos-pro' ),
						),
					),
				),
				'edges'       => array(
					array(
						'id'           => 'e1',
						'source'       => 'input',
						'target'       => 'step',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e2',
						'source'       => 'step',
						'target'       => 'response',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e3',
						'source'       => 'response',
						'target'       => 'output',
						'sourceHandle' => 'output',
					),
				),
			),
		);
	}
}
