# Robotics Mathematics Toolkit — Tool Index

18 deterministic `robo_math_*` Pro tools. Every tool computes in pure PHP
(never by a model), is advisory and off-robot, and returns a `diagnostics`
block alongside its result.

## Geometry & Rotations

| Slug | Class | Service |
|---|---|---|
| `robo_math_rotation` | `WP_MCP_AI_Tool_Robo_Math_Rotation` | `WP_MCP_AI_Robotics_Math_Geometry_Service` |
| `robo_math_transform` | `WP_MCP_AI_Tool_Robo_Math_Transform` | `WP_MCP_AI_Robotics_Math_Geometry_Service` |

- Quaternion convention: `(x, y, z, w)`.
- Euler convention: extrinsic x-y-z, `R = Rz · Ry · Rx` (round-trip lossless).
- Explicit `angle_unit` (`rad` or `deg`) on every rotation input.

## Kinematics

| Slug | Class | Service |
|---|---|---|
| `robo_math_forward_kinematics` | `WP_MCP_AI_Tool_Robo_Math_Forward_Kinematics` | `WP_MCP_AI_Robotics_Math_Kinematics_Service` |
| `robo_math_inverse_kinematics` | `WP_MCP_AI_Tool_Robo_Math_Inverse_Kinematics` | `WP_MCP_AI_Robotics_Math_Kinematics_Service` |
| `robo_math_jacobian` | `WP_MCP_AI_Tool_Robo_Math_Jacobian` | `WP_MCP_AI_Robotics_Math_Kinematics_Service` |
| `robo_math_workspace` | `WP_MCP_AI_Tool_Robo_Math_Workspace` | `WP_MCP_AI_Robotics_Math_Kinematics_Service` |

- Serial-revolute chains described by DH-style link parameters.
- Two-link IK solved in closed form; general IK uses damped least squares.
- Singularity, joint-limit and unreachability are reported as structured errors.

## Sensing & Estimation

| Slug | Class | Service |
|---|---|---|
| `robo_math_triangulate` | `WP_MCP_AI_Tool_Robo_Math_Triangulate` | `WP_MCP_AI_Robotics_Math_Sensing_Service` |
| `robo_math_lidar_to_points` | `WP_MCP_AI_Tool_Robo_Math_Lidar_To_Points` | `WP_MCP_AI_Robotics_Math_Sensing_Service` |
| `robo_math_sensor_fusion` | `WP_MCP_AI_Tool_Robo_Math_Sensor_Fusion` | `WP_MCP_AI_Robotics_Math_Sensing_Service` |
| `robo_math_kalman_filter` | `WP_MCP_AI_Tool_Robo_Math_Kalman_Filter` | `WP_MCP_AI_Robotics_Math_Sensing_Service` |

- Triangulation from bearing rays; LiDAR scans to `(x, y)` points.
- Sensor fusion combines per-sensor estimates with inverse-variance weighting.
- Kalman filter update uses the Joseph form for numerical stability.

## Planning & Control

| Slug | Class | Service |
|---|---|---|
| `robo_math_plan_path` | `WP_MCP_AI_Tool_Robo_Math_Plan_Path` | `WP_MCP_AI_Robotics_Math_Planning_Service` |
| `robo_math_avoid_obstacles` | `WP_MCP_AI_Tool_Robo_Math_Avoid_Obstacles` | `WP_MCP_AI_Robotics_Math_Planning_Service` |
| `robo_math_trajectory` | `WP_MCP_AI_Tool_Robo_Math_Trajectory` | `WP_MCP_AI_Robotics_Math_Planning_Service` |
| `robo_math_pid_step` | `WP_MCP_AI_Tool_Robo_Math_Pid_Step` | `WP_MCP_AI_Robotics_Math_Control_Service` |
| `robo_math_simulate_step_response` | `WP_MCP_AI_Tool_Robo_Math_Simulate_Step_Response` | `WP_MCP_AI_Robotics_Math_Control_Service` |

- Grid path planning searches for a collision-free route; `robo_math_no_path`
  when none exists.
- Obstacle avoidance evaluates clearance and suggests a repulsion vector.
- Trapezoidal and cubic trajectory profiles in position, velocity, acceleration.
- PID step returns the controller output; step-response simulates the closed loop.

## Reinforcement-Learning Evaluation

| Slug | Class | Service |
|---|---|---|
| `robo_math_evaluate_policy` | `WP_MCP_AI_Tool_Robo_Math_Evaluate_Policy` | `WP_MCP_AI_Robotics_Math_Control_Service` |
| `robo_math_reward_aggregate` | `WP_MCP_AI_Tool_Robo_Math_Reward_Aggregate` | `WP_MCP_AI_Robotics_Math_Control_Service` |

- Deterministic policy scoring: discounted return, episode statistics.
- Reward aggregation rolls up per-step rewards into summary metrics.

## Deterministic Plot

| Slug | Class | Service |
|---|---|---|
| `robo_math_plot` | `WP_MCP_AI_Tool_Robo_Math_Plot` | `WP_MCP_AI_Robotics_Math_Plot_Service` |

- Renders a deterministic SVG from a series (no randomness, stable bytes).
- Optional `attach` flag saves the SVG as a WordPress media attachment.
