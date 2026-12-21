# Robotics Mathematics Toolkit

## Purpose

Deterministic robotics mathematics built from Proposal 220. A pure-PHP
computation layer that turns the maths behind robotics into callable,
verifiable, oracle-tested operations: rotations and transforms, forward and
inverse kinematics, the Jacobian, triangulation, LiDAR mapping, sensor fusion,
Kalman filtering, path planning, obstacle avoidance, trajectory generation,
PID control, reinforcement-learning evaluation, and a deterministic SVG plot.

Every result is computed in code (never by a model) and carries a `diagnostics`
block (units, conventions, tolerance, residual, convergence). Advisory and
off-robot — no actuation, no robot-bus writes.

## Tier

| | |
|---|---|
| **Distribution** | Pro |
| **PHP target** | 8.1+ |
| **Loaded by** | Pro module registry → `init.php` (gated by `enable_robotics_math_toolkit`); tools register in `mcp-ai-wpoos-pro.php` |
| **Optional dependencies** | None. `phpoffice/phpspreadsheet` / `smalot/pdfparser` are not used by the MVP. |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_Robotics_Math_Settings` | `class-wp-mcp-ai-robotics-math-settings.php` | all tools, presets, admin page |
| `WP_MCP_AI_Robotics_Math_Standards` | `class-wp-mcp-ai-robotics-math-standards.php` | vocabularies, conventions, numeric helpers, diagnostics |
| `WP_MCP_AI_Robotics_Math_Geometry_Service` | `class-wp-mcp-ai-robotics-math-geometry-service.php` | rotations, transforms |
| `WP_MCP_AI_Robotics_Math_Kinematics_Service` | `class-wp-mcp-ai-robotics-math-kinematics-service.php` | FK, IK, Jacobian, workspace |
| `WP_MCP_AI_Robotics_Math_Sensing_Service` | `class-wp-mcp-ai-robotics-math-sensing-service.php` | triangulate, LiDAR, fusion, Kalman |
| `WP_MCP_AI_Robotics_Math_Planning_Service` | `class-wp-mcp-ai-robotics-math-planning-service.php` | path planning, avoidance, trajectories |
| `WP_MCP_AI_Robotics_Math_Control_Service` | `class-wp-mcp-ai-robotics-math-control-service.php` | PID, step response, RL evaluation |
| `WP_MCP_AI_Robotics_Math_Plot_Service` | `class-wp-mcp-ai-robotics-math-plot-service.php` | deterministic SVG render |
| `WP_MCP_AI_Robotics_Math_Presets` | `class-wp-mcp-ai-robotics-math-presets.php` | 1 schedule + 2 workflow presets |
| `WP_MCP_AI_Robotics_Math_Tool_Base` | `class-wp-mcp-ai-robotics-math-tool-base.php` | all 18 `robo_math_*` tools |
| `WP_MCP_AI_Tool_Robo_Math_*` | `class-wp-mcp-ai-tool-robo-math-*.php` | tool registry (18 tools) |
| `WP_MCP_AI_Robotics_Math_Settings_Page` | `addons/pro/includes/admin/class-wp-mcp-ai-robotics-math-settings-page.php` | settings page under NV oOS Pro |

Seed data lives in `data/worked-examples.json` (the 20-fixture oracle catalog).

## Inputs / Outputs / Neighbors

- **Reads from:** `wp_mcp_ai_settings` (`enable_robotics_math_toolkit`),
  `wp_mcp_ai_robotics_math_settings` (conventions, tolerance, solver caps).
- **Writes to:** nothing (computation only); the optional `attach` flag on
  `robo_math_plot` saves a deterministically rendered SVG attachment.
- **Upstream callers:** Pro tool registry, Pro Schedule Manager presets,
  Pro Workflow Builder presets, admins via the settings page.
- **Downstream collaborators:** the Math toolkit (general algebra), Robotics
  Training (optional worked-example pointer), Document Generation (report
  hints).

## Conventions

- Canonical envelope: success array or `WP_Error`; two-gate sanitisation
  (sanitise at entry, escape at output); literal capability flags.
- SI units, right-handed frames, quaternion `(x, y, z, w)`, `angle_unit` at
  entry — REP 103 defaults.
- Every numerical result carries `diagnostics` (units, convention, tolerance,
  residual, converged, iterations).
- Fails loudly: `robo_math_invalid_units`, `robo_math_invalid_rotation`,
  `robo_math_singularity`, `robo_math_joint_limit`, `robo_math_unreachable`,
  `robo_math_not_converged`, `robo_math_invalid_covariance`,
  `robo_math_no_path`, `robo_math_oversize`, `robo_math_dimension`,
  `robo_math_tool_disabled`.
- Advisory and off-robot: no actuation, no robot-bus writes.

## Tests

- `tests/fixtures/robotics-math/worked-examples.json` — 20 oracle fixtures.
- `tests/pro/tools/robotics-math/smoke-run.php` — standalone harness (20/20,
  no WordPress); excluded from PHPUnit discovery.
- `addons/pro/tests/test-robotics-math-services.php` — service oracle tests.
- `addons/pro/tests/test-robotics-math-toolkit-toggle.php` — Tools-section
  toggle + settings page.
- `addons/pro/tests/test-robotics-math-presets.php` — schedule/workflow presets.
- `tests/basepro/test-basepro-robotics-math-init.php` — base+pro init gate.
