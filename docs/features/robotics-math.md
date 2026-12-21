# Robotics Mathematics Pro Toolkit

**Tier:** Pro only
**Location:** `addons/pro/includes/tools/robotics-math/`
**Proposal:** `docs/project/proposals/220-robotics-mathematics-pro-toolkit-proposal.md`
**Research:** `docs/project/proposals/220-robotics-mathematics-pro-toolkit-research.md`
**Implementation plan:** `docs/project/proposals/220-robotics-mathematics-pro-toolkit-implementation-plan.md`

## Overview

Robotics Mathematics is a pure-PHP computation layer that turns the mathematics
behind robotics into callable, verifiable, oracle-tested operations. It covers
rotations and transforms, forward and inverse kinematics, the Jacobian,
triangulation, LiDAR mapping, sensor fusion, Kalman filtering, path planning,
obstacle avoidance, trajectory generation, PID control, reinforcement-learning
evaluation, and a deterministic SVG plot.

Every result is **computed in code, never by a model**, and carries a
`diagnostics` block (units, conventions, tolerance, residual, converged,
iterations). The toolkit is **advisory and off-robot**: it computes and reports,
it never actuates and never writes to a robot bus.

## Quick start

1. **Enable the toolkit** — NV oOS → Tools → Pro Features → *Enable Robotics
   Mathematics Toolkit* (or `wp option patch update wp_mcp_ai_settings enable_robotics_math_toolkit 1`).
2. **Configure settings** — NV oOS Pro → Robotics Mathematics:
   - Conventions: default angle unit (`rad` or `deg`), right-handed frames.
   - Solvers: tolerance, max iterations, damping for least-squares IK.
   - Limits: maximum scan/waypoint size (oversize input is rejected, not
     silently truncated).
3. **Call a tool** — every tool is `read` capability with literal flags
   `['pro', 'read-only', 'local-only']`. Inputs are sanitised at entry and
   outputs escaped on return (two-gate rule).

## Tools (18)

### Geometry & rotations

| Tool | What it does |
|---|---|
| `robo_math_rotation` | Convert between rotation representations (matrix, quaternion, Euler angles) with round-trip fidelity |
| `robo_math_transform` | Compose/invert rigid transforms (rotation + translation) |

### Kinematics

| Tool | What it does |
|---|---|
| `robo_math_forward_kinematics` | Joint angles → end-effector pose for a serial-revolute chain |
| `robo_math_inverse_kinematics` | Desired pose → joint angles (closed-form two-link, damped least squares general) |
| `robo_math_jacobian` | Geometric Jacobian at a configuration |
| `robo_math_workspace` | Reachable workspace sampling and bounds |

### Sensing & estimation

| Tool | What it does |
|---|---|
| `robo_math_triangulate` | Estimate a 3-D position from intersecting bearing rays |
| `robo_math_lidar_to_points` | Convert LiDAR distance/angle scan to spatial `(x, y)` coordinates |
| `robo_math_sensor_fusion` | Combine per-sensor estimates using inverse-variance weighting |
| `robo_math_kalman_filter` | Linear Kalman filter update (Joseph form) from model prediction + noisy measurement |

### Planning & control

| Tool | What it does |
|---|---|
| `robo_math_plan_path` | Search for a collision-free grid route to a destination |
| `robo_math_avoid_obstacles` | Evaluate clearance and return a repulsion/avoidance vector |
| `robo_math_trajectory` | Position/velocity/acceleration over time (trapezoidal and cubic profiles) |
| `robo_math_pid_step` | PID controller output from error and gains |
| `robo_math_simulate_step_response` | Simulate a closed-loop step response |

### Reinforcement-learning evaluation

| Tool | What it does |
|---|---|
| `robo_math_evaluate_policy` | Deterministic policy scoring: discounted return and episode statistics |
| `robo_math_reward_aggregate` | Roll up per-step rewards into summary metrics |

### Deterministic plot

| Tool | What it does |
|---|---|
| `robo_math_plot` | Render a deterministic SVG from a series; optional `attach` saves it to the Media Library |

## Conventions

- **Units:** SI, right-handed frames (REP 103 defaults). `angle_unit` (`rad` or
  `deg`) is explicit on every rotation input.
- **Quaternion order:** `(x, y, z, w)`.
- **Euler convention:** extrinsic x-y-z, `R = Rz · Ry · Rx` (round-trip
  lossless).
- **Diagnostics:** every result carries `units`, `convention`, `tolerance`,
  `residual`, `converged`, `iterations`.
- **Canonical envelope:** success array or `WP_Error`, never
  `array( 'success' => false )`.

## Error codes

The toolkit fails loudly with structured `WP_Error` codes:

| Code | Meaning |
|---|---|
| `robo_math_invalid_units` | Unknown or missing `angle_unit`/unit string |
| `robo_math_invalid_rotation` | Malformed rotation (matrix, quaternion, or Euler) |
| `robo_math_singularity` | Configuration is singular for the requested operation |
| `robo_math_joint_limit` | Solution violates a joint limit |
| `robo_math_unreachable` | Target pose is outside the reachable workspace |
| `robo_math_not_converged` | Iterative solver hit its cap without converging |
| `robo_math_invalid_covariance` | Covariance matrix is not symmetric positive definite |
| `robo_math_no_path` | No collision-free path exists |
| `robo_math_oversize` | Input exceeds the configured size limit |
| `robo_math_dimension` | Dimension mismatch between inputs |
| `robo_math_tool_disabled` | Toolkit is not enabled (`enable_robotics_math_toolkit` off) |
| `robo_math_forbidden` | Capability or flag check failed |

## Worked examples

The oracle catalog `addons/pro/includes/tools/robotics-math/data/worked-examples.json`
holds 20 worked examples with exact expected outputs. They double as
documentation and as the fixture set for the service tests.

Example — forward kinematics of a two-link planar arm:

```json
{
  "tool": "robo_math_forward_kinematics",
  "arguments": {
    "links": [ { "length": 1.0, "offset": 0.0 }, { "length": 1.0, "offset": 0.0 } ],
    "joints": [ 0.0, 1.5707963267948966 ],
    "angle_unit": "rad"
  }
}
```

## Presets

The toolkit ships with one Schedule preset and two Workflow presets:

- **Schedule** — periodic self-check / report run over the worked-example
  catalog.
- **Workflow** — inverse-kinematics → trajectory → step-response pipeline.
- **Workflow** — LiDAR scan → point cloud → path-planning pipeline.

Access them via the Pro Schedule Manager and Pro Workflow Builder.

## Tests

| File | Purpose |
|---|---|
| `tests/fixtures/robotics-math/worked-examples.json` | 20 oracle fixtures |
| `tests/pro/tools/robotics-math/smoke-run.php` | Standalone harness (20/20, no WordPress) |
| `addons/pro/tests/test-robotics-math-services.php` | Service oracle tests |
| `addons/pro/tests/test-robotics-math-toolkit-toggle.php` | Tools-section toggle + settings page |
| `addons/pro/tests/test-robotics-math-presets.php` | Schedule/workflow presets |
| `tests/basepro/test-basepro-robotics-math-init.php` | Base+Pro init gate |

Run the standalone oracle harness with:

```bash
php tests/pro/tools/robotics-math/smoke-run.php
```

## See also

- `addons/pro/includes/tools/robotics-math/README.md` — toolkit folder README
- `addons/pro/includes/tools/robotics-math/TOOL_INDEX.md` — tool index by family
- `docs/features/robotics-training.md` — Robotics Training Pro Toolkit (Team Academy)
