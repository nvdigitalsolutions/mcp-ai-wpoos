# Proposal 220 — Implementation Plan: Robotics Mathematics Pro Toolkit

**Status:** 📋 PROPOSED (2026-12-21) — not implemented
**Date:** 2026-12-21
**Effort:** 13–20 dev-days across Phases 0–4
**Companion to:** [`220-robotics-mathematics-pro-toolkit-proposal.md`](./220-robotics-mathematics-pro-toolkit-proposal.md) · [`220-robotics-mathematics-pro-toolkit-research.md`](./220-robotics-mathematics-pro-toolkit-research.md)
**Skills to load:** `mcp-ai-wpoos-toolkit-creation` · `mcp-ai-wpoos-toolkit-audit` · `mcp-ai-wpoos-test-suite` · `wp-security-audit` · `wp-plugin-architecture` · `mcp-ai-wpoos-git-ops`

---

## 0. Execution principles

1. **Deterministic numbers only.** Every solver/matrix/filter/planner output is pure PHP with declared units, conventions and tolerances. No model computes or overrides a number.
2. **Conventions are explicit and echoed.** SI units, right-handed frames, quaternion `(x,y,z,w)`, `angle_unit` at entry, a `diagnostics` block on every result.
3. **Fail loudly, never silently.** Degenerate input returns a specific `WP_Error`; an iterative solver that does not converge returns `converged:false` with a notice — never a plausible wrong number.
4. **One toolkit, five families.** Five self-contained service classes; one abstract tool base; thin tools (sanitise → service → envelope).
5. **Advisory and off-robot.** No actuation, no bus writes, no in-match use. The only write is a deterministic SVG attachment.
6. **Registration completeness is one PR.** Every surface in §7 lands with the tools.
7. **Literal capability flags in every tool** (never inherited — the read-only profile guard silently denies inherited flags).
8. **Small, scoped PRs.** PR sequence: (1) scaffold + registration + geometry; (2) kinematics; (3) sensing; (4) planning/trajectory/control/learning; (5) render + hardening/docs.
9. **Every phase has an oracle gate.** A phase is done when its oracle fixtures in `data/worked-examples.json` reproduce analytically-correct values within tolerance.

### 0.1 Standard operating procedure per phase

1. **Read** the phase's formulas in this plan (§4) and confirm against the research ledger.
2. **Write the oracle fixtures first** (expected values from the closed-form formula, *not* from the code).
3. **Write the service method** (pure PHP, no WordPress calls inside the service).
4. **Write the tool** (sanitise → service → canonical envelope + `diagnostics`).
5. **Write the tests** (happy path, degenerate path, determinism snapshot).
6. **Run** `php -l`, phpcs, the smoke harness, Docker PHPUnit, the audit scan.
7. **Update** the coverage manifest + capability-flag catalogue; commit with a conventional commit subject.

### 0.2 Definition of done (per phase)

- [ ] All phase tasks complete.
- [ ] Oracle fixtures PASS in `tests/pro/tools/robotics-math/smoke-run.php`.
- [ ] PHPUnit suites green (Docker), including the phase's negative cases.
- [ ] `phpcs` clean on explicit PHP paths.
- [ ] No inherited capability flags; no unguarded shell calls.
- [ ] Coverage manifest + capability-flag catalogue regenerated.
- [ ] Docs (README/`TOOL_INDEX.md`/`docs/features/robotics-math.md`) updated.

---

## Phase 0 — Decisions, conventions and oracle fixtures (1–2 d)

| # | Task | Output |
|---|---|---|
| 0.1 | Resolve OQ-1…OQ-7 in proposal §0.2; confirm slug `robotics_math`, toggle `enable_robotics_math_toolkit`, prefix `robo_math_`, and that no `robotics_math` toolkit/setting exists today | Updated proposal §0 |
| 0.2 | Freeze REP 103 defaults: SI units, right-handed, `frame_convention` default `z_up_right_handed`, `quaternion_order: xyzw`, `angle_unit` `rad` | `WP_MCP_AI_Robotics_Math_Standards` constants |
| 0.3 | Freeze accuracy-tolerance presets and the iterative caps (IK iterations, RRT samples, trajectory samples, point-cloud size) | Settings defaults |
| 0.4 | Freeze the oracle fixtures for the twelve concepts in `data/worked-examples.json` (analytical closed-form values) | JSON fixture committed |
| 0.5 | Confirm the registration surfaces list (§7) and that `phpoffice/phpspreadsheet` / `smalot/pdfparser` are present (optional, guarded) | Spike notes |

**Exit criteria:** the fixture exists with 12 concepts, each with inputs + expected + tolerance; every open question answered or explicitly defaulted; the smoke-run validator rejects a malformed fixture.

---

## 1. Folders and files

```text
addons/pro/includes/tools/robotics-math/
├── init.php                                         # defaults filter + enable gate + service requires
├── README.md
├── TOOLS_LIST.txt
├── TOOL_INDEX.md
├── data/worked-examples.json                        # 12-concept oracle catalog
├── class-wp-mcp-ai-robotics-math-settings.php       # wp_mcp_ai_robotics_math_settings wrapper
├── class-wp-mcp-ai-robotics-math-standards.php      # vocabularies, conventions, validation, schema enums
├── class-wp-mcp-ai-robotics-math-geometry-service.php    # Family 1: rotations, transforms
├── class-wp-mcp-ai-robotics-math-kinematics-service.php  # Family 2: FK/IK/Jacobian/workspace
├── class-wp-mcp-ai-robotics-math-sensing-service.php     # Family 3: triangulate/LiDAR/fusion/Kalman
├── class-wp-mcp-ai-robotics-math-planning-service.php    # Family 4: path/avoid/trajectory
├── class-wp-mcp-ai-robotics-math-control-service.php     # Family 5: PID/step response/RL eval
├── class-wp-mcp-ai-robotics-math-plot-service.php        # deterministic SVG render (Phase 4)
├── class-wp-mcp-ai-robotics-math-tool-base.php           # abstract base: guard(), arg helpers, requires services
└── class-wp-mcp-ai-tool-robo-math-*.php                  # one file per tool (18 tools)

addons/pro/includes/admin/
└── class-wp-mcp-ai-robotics-math-settings-page.php  # submenu under NV oOS Pro dashboard

tests/fixtures/robotics-math/
├── worked-examples.json                             # mirror of data/ (or symlink-by-copy)
└── expected-values.php                              # golden values for the oracle harness

tests/pro/tools/robotics-math/
├── smoke-run.php                                    # standalone oracle harness (excluded from PHPUnit discovery)
└── test-*.php                                       # PHPUnit suites
```

Conventions: every file has the ABSPATH guard + PHPDoc header (`@package WP_MCP_AI_Pro`, text domain `mcp-ai-wpoos-pro` for Pro-toolkit strings). Every method has a doc comment (WPCS WordPress-Docs). No two object structures in one file.

---

## 2. Service architecture

| Class | Responsibility |
|---|---|
| `WP_MCP_AI_Robotics_Math_Settings` | wraps `wp_mcp_ai_robotics_math_settings` option with defaults + sanitisation |
| `WP_MCP_AI_Robotics_Math_Standards` | vocabulary constants, convention defaults, validators, schema enums (`array_map('strval', …)`) |
| `WP_MCP_AI_Robotics_Math_Geometry_Service` | rotations (`rotation()`) and transforms (`transform()`) |
| `WP_MCP_AI_Robotics_Math_Kinematics_Service` | forward kinematics, inverse kinematics, Jacobian, workspace |
| `WP_MCP_AI_Robotics_Math_Sensing_Service` | triangulate, lidar_to_points, sensor_fusion, kalman |
| `WP_MCP_AI_Robotics_Math_Planning_Service` | plan_path, avoid_obstacles, trajectory |
| `WP_MCP_AI_Robotics_Math_Control_Service` | pid_step, simulate_step_response, evaluate_policy, reward_aggregate |
| `WP_MCP_AI_Robotics_Math_Plot_Service` | deterministic SVG render |
| `WP_MCP_AI_Robotics_Math_Tool_Base` | `guard()` (capability + `requires_base_pro()`), argument helpers, `diagnostics()` builder, `require_once` of services |

### 2.1 Numeric helpers (private, `class-wp-mcp-ai-robotics-math-standards.php` or a `…-numeric.php` helper)

Pure PHP has no matrix type; the toolkit ships a small, well-tested numeric core **inside the toolkit** (not a new composer package):

| Helper | Contract |
|---|---|
| `matmul(A, B)` | matrix × matrix, dimensions checked |
| `matvec(A, v)` | matrix × vector |
| `transpose(A)` | transpose |
| `identity(n)` | ⩵ |
| `inverse(A)` | Gauss–Jordan with partial pivoting; throws on singularity |
| `solve(A, b)` | linear solve (Gaussian elimination) |
| `determinant(A)` | determinant (LU) |
| `is_symmetric(A, tol)` | symmetry check |
| `is_positive_definite(A)` | Cholesky or eigenvalue check |
| `rotation_is_orthonormal(R, tol)` | `RᵀR ≈ I` and `det(R) ≈ +1` |
| `quaternion_normalize(q)` | unit norm |
| `wrap_angle(a)` | wrap to `(−π, π]` |

Every helper returns `WP_Error` on a dimension mismatch or singular matrix (never a silent `0`).

### 2.2 `diagnostics` builder

```php
'diagnostics' => array(
    'units'      => array( 'length' => 'm', 'angle' => 'rad', 'time' => 's' ),
    'convention' => array(
        'frame'            => 'z_up_right_handed',
        'quaternion_order' => 'xyzw',
        'angle_unit'       => 'rad',
    ),
    'tolerance'  => 1e-6,
    'residual'   => 0.0,
    'converged'  => true,
    'iterations' => 0,
),
```

### 2.3 Error codes

| Code | Cause |
|---|---|
| `robo_math_invalid_units` | Unknown `angle_unit` / non-numeric value / malformed vector |
| `robo_math_invalid_rotation` | Non-orthonormal matrix / non-unit quaternion (outside tolerance) |
| `robo_math_singularity` | Singular Jacobian / greedy IK singular configuration |
| `robo_math_joint_limit` | Joint angle outside `joint_limits` |
| `robo_math_unreachable` | Target outside reachable workspace |
| `robo_math_not_converged` | Iterative solver hit the iteration cap |
| `robo_math_invalid_covariance` | `P`/`Q`/`R` not symmetric PSD |
| `robo_math_no_path` | Planner found no collision-free path |
| `robo_math_oversize` | Input exceeds a configured cap |
| `robo_math_dimension` | Matrix/vector dimension mismatch |
| `robo_math_tool_disabled` | Toolkit toggle off / service unavailable |

---

## 3. Tool contracts (arguments, returns, errors)

All tools: `get_required_capability()` = `read`; `requires_base_pro()` = `true`; literal capability flags `array( 'pro', 'read-only', 'local-only' )` (plus `'uploads'` for the SVG render); canonical envelope; sanitise at entry, escape at exit.

### Family 1 — Geometry

**`robo_math_rotation`**
- Args: `operation` (`convert` | `compose` | `invert`), `format` (`matrix`|`quaternion`|`euler`|`axis_angle`), `values`, `to_format` (for `convert`), `order` (Euler order, default `xyz`), `angle_unit`.
- Returns: `rotation` (in `to_format`), `matrix` (always), `quaternion`, `euler` (if requested), `diagnostics`.
- Errors: `robo_math_invalid_rotation`, `robo_math_invalid_units`.

**`robo_math_transform`**
- Args: `operation` (`compose` | `invert` | `apply_point` | `from_pose`), `transforms` (or `rotation` + `translation`), `point`, `frame`.
- Returns: `transform` (rotation + translation + 4×4 matrix), `point` (for `apply_point`), `diagnostics`.
- Errors: `robo_math_invalid_rotation`, `robo_math_dimension`.

### Family 2 — Kinematics

**`robo_math_forward_kinematics`**
- Args: `model` (`type`: `dh`|`mdh`|`chain`; `params`/`links`; optional `base`, `tool`), `joints` (`values`, `angle_unit`), optional `joint_limits`.
- Returns: `pose` (position + orientation), `transform` (4×4), `joints_used`, `diagnostics`.
- Errors: `robo_math_joint_limit`, `robo_math_invalid_units`.

**`robo_math_inverse_kinematics`**
- Args: `model`, `target` (pose), `seed` (initial joints), optional `elbow` (`up`|`down`), `max_iterations`, `tolerance`, `joint_limits`.
- Returns: `joints`, `pose` (achieved), `residual`, `converged`, `iterations`, `solutions` (closed-form multi-solution), `diagnostics`.
- Errors: `robo_math_unreachable`, `robo_math_singularity`, `robo_math_joint_limit`, `robo_math_not_converged` (notice + `converged:false`).

**`robo_math_jacobian`**
- Args: `model`, `joints`, optional `strict`.
- Returns: `jacobian` (6×n), `linear` (3×n), `angular` (3×n), `rank`, `singular`, `diagnostics`.
- Errors: `robo_math_singularity` (only when `strict`), `robo_math_dimension`.

**`robo_math_workspace`**
- Args: `model`, `joint_limits`, `samples` (cap), `target` (optional reachability query).
- Returns: `reachable` (bool for a target), `workspace` (sampled bounds/points), `min`, `max`, `diagnostics`.
- Errors: `robo_math_oversize`.

### Family 3 — Sensing

**`robo_math_triangulate`**
- Args: `rays` (`[{origin:[x,y,z], direction:[x,y,z]}…]`), `min_rays` (default 2).
- Returns: `position`, `residual`, `method` (`intersection`|`least_squares`), `diagnostics`.
- Errors: `robo_math_invalid_units` (degenerate/near-parallel rays), `robo_math_singularity`.

**`robo_math_lidar_to_points`**
- Args: `scan` (`[{range, angle}]`), `sensor_pose` (transform), `angle_unit`.
- Returns: `points` (`[[x,y]…]`), `count`, `frame`, `diagnostics`.
- Errors: `robo_math_invalid_units`, `robo_math_oversize`.

**`robo_math_sensor_fusion`**
- Args: `estimates` (`[{value:[…], variance: number}…]`).
- Returns: `estimate`, `variance`, `weights`, `diagnostics`.
- Errors: `robo_math_invalid_covariance` (non-positive variance).

**`robo_math_kalman_filter`**
- Args: `model` (`1d_position` | `2d_constant_velocity`), `state` (`mean`, `covariance`), `F`/`A`, `H`, `Q`, `R`, `measurement` (optional), `control_input` (optional), `step` (`predict`|`update`|`both`).
- Returns: `posterior` (`mean`, `covariance`), `prior`, `gain` (`K`), `innovation`, `converged`, `diagnostics`.
- Errors: `robo_math_invalid_covariance`.

### Family 4 — Planning & trajectories

**`robo_math_plan_path`**
- Args: `planner` (`dijkstra`|`astar`|`rrt`), `grid` (`rows`, `cols`, `occupancy`, `resolution`, `origin`), `start`, `goal`, `max_samples` (RRT cap), `heuristic` (for A\*).
- Returns: `path` (`nodes`, `cost`, `collision_free`), `reachable`, `expanded` (node count), `diagnostics`.
- Errors: `robo_math_no_path`, `robo_math_oversize`.

**`robo_math_avoid_obstacles`**
- Args: `pose`, `velocity`, `obstacles` (`[{position, radius}…]`), `goal` (optional), `max_speed`, `influence_radius`.
- Returns: `safe_velocity`, `repulsive` (vector), `attractive` (vector), `min_clearance`, `diagnostics`.
- Errors: `robo_math_invalid_units`.

**`robo_math_trajectory`**
- Args: `type` (`trapezoidal`|`cubic`|`quintic`), `start` (`pos`, optional `vel`, `acc`), `end`, `duration` or `v_max`/`a_max`, `samples`.
- Returns: `samples` (`[{t,pos,vel,acc,jerk}]`), `duration`, `boundary_check` (bool), `diagnostics`.
- Errors: `robo_math_oversize`, `robo_math_invalid_units` (impossible duration/limits).

### Family 5 — Control & learning evaluation

**`robo_math_pid_step`**
- Args: `config` (`kp`, `ki`, `kd`, `feedforward?`, `anti_windup?`, `limits?`), `setpoint`, `measurement`, `state` (optional — previous error, integral, derivative), `dt`.
- Returns: `output`, `terms` (`p`, `i`, `d`, `ff`), `state` (for the next step), `diagnostics`.
- Errors: `robo_math_invalid_units`.

**`robo_math_simulate_step_response`**
- Args: `plant` (`first_order`: `gain`, `time_constant`, optional `delay`), `config` (PID), `setpoint`, `duration`, `dt`, `band` (settling band, default 0.02).
- Returns: `samples`, `overshoot_pct`, `rise_time`, `settling_time`, `steady_state_error`, `converged`, `diagnostics`.
- Errors: `robo_math_invalid_units`.

**`robo_math_evaluate_policy`**
- Args: `q_table` (or `episode`), `policy` (`greedy`|`stochastic` with probabilities), `discount` (γ), `terminated`.
- Returns: `value`, `return`, `q_values`, `terminated`, `converged`, `diagnostics`.
- Errors: `robo_math_invalid_units`.

**`robo_math_reward_aggregate`**
- Args: `rewards` (`[r…]`), `discount` (γ), `truncate` (optional).
- Returns: `return`, `discounted_return`, `steps`, `diagnostics`.
- Errors: `robo_math_invalid_units`.

### Render (Phase 4)

**`robo_math_plot`**
- Args: `kind` (`trajectory`|`frames`|`points`), `data` (from a prior tool result), `width`, `height`.
- Returns: `svg` (string) or `attachment_id` (deterministic `wp_upload_bits`/`wp_insert_attachment`), `mime` (`image/svg+xml`), `diagnostics`.
- Capability: `read` (+ `uploads` when attaching). No AI, no external service.

---

## 4. Algorithms and formulas (the code contract)

Every formula below is the *definition the tests assert against*. Sources are in the research ledger.

### 4.1 Rotation conversions (Geometry)

| Operation | Formula |
|---|---|
| Quaternion → rotation matrix | `R = [[1−2(y²+z²), 2(xy−zw), 2(xz+yw)], [2(xy+zw), 1−2(x²+z²), 2(yz−xw)], [2(xz−yw), 2(yz+xw), 1−2(x²+y²)]]` for `q=(x,y,z,w)` |
| Rotation matrix → quaternion | Shepperd's method: pick the largest of `trace`, `R00`, `R11`, `R22` to choose the numerically stable branch (never divide by a near-zero) |
| Axis-angle → matrix | Rodrigues: `R = I + sinθ [u]ₓ + (1−cosθ)[u]ₓ²` |
| Euler → matrix | compose the three elementary rotations in the declared order (`Rz·Ry·Rx` for `xyz` intrinsic) |
| Matrix → Euler | atan2 extraction with **gimbal-lock detection** (`|sin(pitch)| ≥ 1−ε` → return a `gimbal_lock` flag; do not silently produce NaN) |
| Compose | `R = R₁ · R₂` (right-to-left; child→parent) |
| Invert | `R⁻¹ = Rᵀ`; quaternion inverse `(x,y,z,w)⁻¹ = (−x,−y,−z,w)` |

**Validation:** `rotation_is_orthonormal` (`‖RᵀR − I‖_∞ < tol`, `det(R) > 0`); quaternion unit norm within `tol`.

### 4.2 Homogeneous transforms (Geometry)

- 4×4 `T = [[R, t], [0, 1]]`.
- Compose: `T₁·T₂` (matrix multiply).
- Invert: `T⁻¹ = [[Rᵀ, −Rᵀt], [0, 1]]`.
- Apply to a point: `p′ = R·p + t`.

### 4.3 Forward kinematics (Kinematics)

**Standard DH** (distal convention): link `i` transform `Tᵢ = Rz(θᵢ)·Tz(dᵢ)·Tx(aᵢ)·Rx(αᵢ)`:
`Tᵢ = [[cosθ, −sinθ·cosα, sinθ·sinα, a·cosθ], [sinθ, cosθ·cosα, −cosθ·sinα, a·sinθ], [0, sinα, cosα, d], [0,0,0,1]]`.

**Modified DH** (Craig, proximal): `Tᵢ = Rx(αᵢ₋₁)·Tx(aᵢ₋₁)·Rz(θᵢ)·Tz(dᵢ)`.

**Chain** model: each link is `{type: "revolute"|"prismatic", theta_offset?, d?, a?, alpha?}` or a direct `(rotation, translation)` pair; end-effector `T = base · T₁ · … · Tₙ · tool`.

### 4.4 Inverse kinematics (Kinematics)

- **Closed-form 2-link planar arm** (links `l₁, l₂`, target `(x, y)`, elbow `up|down`):
  `cos θ₂ = (x²+y²−l₁²−l₂²)/(2 l₁ l₂)`; `θ₂ = ±acos(cos θ₂)` (sign per elbow);
  `θ₁ = atan2(y, x) − atan2(l₂ sin θ₂, l₁ + l₂ cos θ₂)`.
  Unreachable if `cos θ₂` outside `[−1, 1]` (allow tolerance) → `robo_math_unreachable`.
- **General numerical** — **damped least squares** (Levenberg–Marquardt style):
  `Δθ = Jᵀ (J Jᵀ + λ² I)⁻¹ e`, `e = target − current pose error` (position error + orientation error as a rotation vector);
  `θ ← θ + Δθ`; loop until `‖e‖ < tolerance` or `iterations == max_iterations`.
  `λ` defaults to `1e-3` and may be increased when the residual stalls. Returns `residual`, `iterations`, `converged`.
- **Joint limits**: every candidate `θᵢ` is checked against `joint_limits[i]`; out-of-range → clamp with a `robo_math_joint_limit` notice or error (caller flag `strict`).
- **Singularity**: `rank(J) < n` or `σ_min(J) < tol` → `singular:true`; in `strict` mode → `robo_math_singularity`.

### 4.5 Jacobian (Kinematics)

Geometric Jacobian for a serial chain: for revolute joint `i`, column `i` = `[ zᵢ × (p_e − pᵢ) ; zᵢ ]`; for prismatic, `[ zᵢ ; 0 ]`, where `zᵢ` is the joint axis and `pᵢ` the joint origin in the base frame. Numeric fallback (central difference of FK) is used when a model is a `chain` without explicit axes. Returns `linear` (3×n), `angular` (3×n) and the full `jacobian` (6×n), plus `rank` and `singular`.

### 4.6 Workspace (Kinematics)

Sample joint space over `joint_limits` at `samples` points per joint (cap), compute FK for each, return the bounding box (`min`, `max`) and (optionally) whether a `target` pose is within `tolerance` of any sampled point (reachability). Deterministic sampling (a fixed grid or a seeded low-discrepancy sequence — the seed is fixed so results are reproducible).

### 4.7 Triangulation (Sensing)

Two rays `p₁ + t₁d₁`, `p₂ + t₂d₂`: solve the closest-point pair
`[d₁·d₁, −d₁·d₂; d₂·d₁, −d₂·d₂] [t₁; t₂] = [d₁·(p₂−p₁); d₂·(p₂−p₁)]` (2×2 linear solve); the intersection is the midpoint.
For ≥3 rays: linear least squares on `[Σ(I−dᵢdᵢᵀ)] x = Σ(I−dᵢdᵢᵀ)pᵢ`; residual = RMS distance to the rays.
Near-parallel rays (determinant below `tol`) → `robo_math_singularity`.

### 4.8 LiDAR mapping (Sensing)

Polar → Cartesian: `x = r·cos θ`, `y = r·sin θ`; then transform by `sensor_pose` (`p_world = R·p_sensor + t`). Ranges `≤ 0` or `NaN` are dropped (recorded in `diagnostics.dropped`).

### 4.9 Sensor fusion (Sensing)

Inverse-variance weighted mean: `x̂ = Σ(xᵢ/σᵢ²) / Σ(1/σᵢ²)`, posterior variance `σ̂² = 1 / Σ(1/σᵢ²)`, weights `wᵢ = (1/σᵢ²)/Σ(1/σⱼ²)`. Each variance must be `> 0` → else `robo_math_invalid_covariance`.

### 4.10 Kalman filter (Sensing)

**Predict:** `x̄ = F x + B u`; `P̄ = F P Fᵀ + Q`.
**Update:** `y = z − H x̄` (innovation); `S = H P̄ Hᵀ + R`; `K = P̄ Hᵀ S⁻¹`; `x = x̄ + K y`; `P = (I − K H) P̄ (I − K H)ᵀ + K R Kᵀ` (the **Joseph form**, symmetric PSD by construction).
Models: `1d_position` (`F=[[1]]`, `H=[[1]]`); `2d_constant_velocity` (`F=[[1,dt],[0,1]]`, `H=[[1,0]]`).
Input checks: `P`, `Q`, `R` symmetric and positive semidefinite (tolerance `1e-9`); `S` invertible.
Returns `prior`, `posterior`, `gain`, `innovation`, `converged`; a measurement outside a configurable gate is flagged in `diagnostics.gated`.

### 4.11 Path planning (Planning)

Grid `rows × cols`, `occupancy` (0 free, 1 occupied, −1 unknown; unknown treated as occupied unless `allow_unknown`), 4- or 8-connected (8-connected with diagonal cost `√2`).
- **Dijkstra** — uniform-cost search on the grid, cost = path length.
- **A\*** — Dijkstra + admissible heuristic (`euclidean` or `manhattan`); heuristic must be ≤ true cost (the tool validates admissibility for the chosen metric and warns otherwise).
- **RRT** — bounded samples: sample a random free node (seeded PRNG for determinism), extend toward it by a step, connect to the nearest node; stop when within `goal_tolerance` of the goal or at `max_samples` (→ `robo_math_no_path`).
Returns `path.nodes` (grid or world coordinates via `resolution`/`origin`), `cost`, `collision_free`, `expanded`. No path → `robo_math_no_path`.

### 4.12 Obstacle avoidance (Planning)

Potential-field reactive proposal: attractive vector toward the goal `k_a (g − p)`, repulsive vector away from each obstacle within `influence_radius` `k_r (1/d − 1/r₀) (1/d²) (p − o)/d`; `v_desired = normalize(attractive + repulsive) · max_speed`. Returns `safe_velocity`, `repulsive`, `attractive`, `min_clearance`. **Advisory only** — the caller decides.

### 4.13 Trajectory planning (Planning)

- **Trapezoidal** — accelerate at `a_max` to `v_max`, cruise, decelerate; duration `T = d/v_max + v_max/a_max` (if the distance is shorter, a triangular profile is used: `T = 2√(d/a_max)`). `samples` are time-uniform.
- **Cubic** — `s(t)=a₀+a₁t+a₂t²+a₃t³` matching `s(0)=p₀, s(T)=p₁, ṡ(0)=v₀, ṡ(T)=v₁`.
- **Quintic (minimum jerk)** — `s(t)=a₀+…+a₅t⁵` with `s(0)=p₀, s(T)=p₁` and `ṡ=s̈=0` at both ends; `jerk` is the third derivative.
Returns sampled `{t, pos, vel, acc, jerk}`, `duration`, `boundary_check` (asserts the endpoint boundary conditions within `tolerance`).

### 4.14 PID control (Control)

`e(k) = setpoint − measurement`; `P = Kp·e`; `I = Ki·Σ e·dt` (clamped or back-calculated); `D = Kd·(e(k) − e(k−1))/dt` (optionally filtered); `FF = Ks·sgn(v) + Kv·v + Ka·a` when supplied; `u = clamp(P + I + D + FF, out_min, out_max)`.
**Anti-windup:** `clamp` — do not accumulate the integral when the output is saturated and the error would push it further; `back_calc` — subtract a correction proportional to the saturation excess.
Returns `output`, `terms` (`p`, `i`, `d`, `ff`), `state` (`prev_error`, `integral`, `prev_derivative`) for the next call.

### 4.15 Step-response metrics (Control)

Simulate a first-order plant `ẏ = (K·u − y)/τ` (discrete Euler or exact discretisation, chosen by `dt`) with the PID controller over `duration` at step `dt`. Metrics:
- **overshoot_pct** = `(peak − setpoint)/setpoint · 100` (0 for monotonic response);
- **rise_time** = time from 10 % to 90 % of setpoint;
- **settling_time** = the first time after which `|y − setpoint| ≤ band·setpoint` for the rest of the horizon;
- **steady_state_error** = `|setpoint − y(T)|`.
`converged:false` if the horizon is too short to settle.

### 4.16 RL evaluation (Learning)

- **Discounted return** `G = Σ_{t=0}^{T−1} γᵗ rₜ` (optionally truncated at `truncate` steps).
- **Value under a policy**: `V(s) = Σₐ π(a|s)·Q(s,a)`; greedy `π(a|s)=1` for the argmax.
- Iterative policy evaluation (if an episode model is supplied): `V ← r + γ P V` to a residual tolerance, `converged` flag, `iterations`.
Returns `return`, `discounted_return`, `value`, `q_values`, `terminated`, `converged`.

### 4.17 Deterministic SVG render (Render)

Sanitised SVG (`<svg xmlns=… viewBox=…>`) built as a string with numeric coordinates only — no user text is interpolated without `esc_html`/numeric casting. `kind: trajectory` plots `pos` vs `t`; `frames` draws the coordinate axes; `points` scatters a point cloud. Width/height come from the settings and are clamped to `plot_max_width`/`plot_max_height`.

---

## 5. Oracle fixtures (`data/worked-examples.json`)

Each fixture is `{ id, concept, tool, inputs, expected }`. Golden values are analytical (closed form) or fixed by the textbook definition — never produced by the same code path.

| id | concept | tool | Fixture / exact expected value |
|---|---|---|---|
| `rot-roundtrip` | rotation matrices | `robo_math_rotation` | `Rz(90°)` → quaternion `(0,0,0.7071068,0.7071068)`; `RᵀR = I`; round-trip to matrix within `1e-9` |
| `rot-compose` | rotation matrices | `robo_math_rotation` | `Rz(90°)·Rx(90°)` → expected 3×3 |
| `tf-compose` | rotation matrices | `robo_math_transform` | two transforms composed → expected 4×4; `apply_point` → expected point |
| `tf-invert` | rotation matrices | `robo_math_transform` | `T·T⁻¹ = I` (within `1e-9`) |
| `fk-two-link` | forward kinematics | `robo_math_forward_kinematics` | planar 2-link (`a₁=1, a₂=1, d=0, α=0`): `θ=(0,0)` → `(2,0,0)`; `θ=(90°,0)` → `(0,2,0)` (verify against the standard-DH matrix in §4.3) |
| `fk-dh` | forward kinematics | `robo_math_forward_kinematics` | a 2-DOF DH table → known 4×4 |
| `ik-two-link-reach` | inverse kinematics | `robo_math_inverse_kinematics` | target `(1.2,0.8)`, links 1,1 → `θ₂=±acos(0.44)`, `θ₁` per elbow; FK(θ) = target within `1e-6` |
| `ik-unreachable` | inverse kinematics | `robo_math_inverse_kinematics` | target `(5,0)` → `robo_math_unreachable` |
| `jac-two-link` | inverse kinematics | `robo_math_jacobian` | known 6×2 Jacobian at a configuration |
| `triangulate-2ray` | triangulation | `robo_math_triangulate` | rays from `(0,0)` along `+x` and from `(3,5)` along `−y`/`−x` → intersection point; residual `0` |
| `lidar-90deg` | LiDAR mapping | `robo_math_lidar_to_points` | `[(1,0),(1,90°)]` → `[(1,0),(0,1)]` |
| `fusion-2est` | sensor fusion | `robo_math_sensor_fusion` | `(10,σ²=1) + (12,σ²=1)` → `11`, var `0.5`, weights `[0.5,0.5]` |
| `fusion-asym` | sensor fusion | `robo_math_sensor_fusion` | `(10,σ²=1) + (12,σ²=9)` → `10.2`, weights `[0.9,0.1]` |
| `kalman-1d` | Kalman filtering | `robo_math_kalman_filter` | 1D predict/update with known gain `K` and posterior mean |
| `kalman-cv` | Kalman filtering | `robo_math_kalman_filter` | 2-axis constant-velocity predict stage `F=[[1,dt],[0,1]]` |
| `astar-grid` | path planning | `robo_math_plan_path` | 5×5 grid with one obstacle → optimal cost and node count |
| `dijkstra-grid` | path planning | `robo_math_plan_path` | same grid, Dijkstra → same cost as A\* (consistency check) |
| `plan-no-path` | path planning | `robo_math_plan_path` | fully blocked goal → `robo_math_no_path` |
| `avoid-1obs` | obstacle avoidance | `robo_math_avoid_obstacles` | one obstacle directly ahead → repulsive vector along −x, `min_clearance` |
| `traj-quintic` | trajectory planning | `robo_math_trajectory` | quintic `0→1` over `T=1`: `s(0)=0, s(1)=1, ṡ=0, s̈=0` at both ends |
| `traj-trapezoid` | trajectory planning | `robo_math_trajectory` | `v_max=1, a_max=1, d=2` → `T=3`; triangular case `d=0.5` → `T=2√0.5` |
| `pid-step` | PID control | `robo_math_pid_step` | `e=2`, `kp=1,ki=0.5,kd=0.1,dt=0.1` → expected `output` and `terms` |
| `pid-response` | PID control | `robo_math_simulate_step_response` | first-order plant `K=1,τ=0.5`, `kp=2` → expected overshoot/rise/settle (assert ranges) |
| `rl-return` | reinforcement learning | `robo_math_reward_aggregate` | rewards `[1,1,1]`, `γ=0.9` → `G = 1+0.9+0.81 = 2.71` |
| `rl-value` | reinforcement learning | `robo_math_evaluate_policy` | Q-table `[[1,2],[3,4]]`, greedy → `V=[2,4]` |

> Numbers in the table are the contract to check; the fixture file holds full precision. A fixture whose `expected` has `"error": "robo_math_unreachable"` asserts the error path.

The smoke harness (`tests/pro/tools/robotics-math/smoke-run.php`) stubs WP functions (`WP_Error`, `is_wp_error`, `get_option`, `__`, sanitizers, `wp_parse_args`, …), defines `ABSPATH` first, loads the services, and prints PASS/FAIL per fixture (exit code 1 on any FAIL).

---

## 6. Testing

**PHPUnit suites** (`tests/pro/tools/robotics-math/test-*.php`, `WP_UnitTestCase`; `require` the class files in `setUp()`; admin user factory for capability checks):

| Suite | Covers |
|---|---|
| `test-robotics-math-geometry.php` | rotations, transforms, orthonormality, gimbal lock, invalid rotation |
| `test-robotics-math-kinematics.php` | FK (DH/MDH/chain), IK closed-form + numerical, Jacobian, workspace, joint limits |
| `test-robotics-math-sensing.php` | triangulate, LiDAR, fusion, Kalman, covariance errors |
| `test-robotics-math-planning.php` | Dijkstra/A\*/RRT, no-path, avoidance, trajectory boundary checks |
| `test-robotics-math-control.php` | PID step, anti-windup, step-response metrics, RL evaluation |
| `test-robotics-math-tool-disabled.php` | tools return `robo_math_tool_disabled` when the toggle is off |
| `test-robotics-math-settings-page-registration.php` | submenu + Settings API + sanitiser round-trip (mirror 210's) |
| `test-robotics-math-toolkit-toggle.php` | Tools-section field + Features subtab group + memory estimate (mirror 210's) |
| `tests/basepro/test-basepro-robotics-math-init.php` | base+pro init-gate pin |
| `test-robotics-math-presets.php` | workflow presets (required keys incl. `edges`) |

**Negative cases** — one test per error code in §2.3: `invalid_units`, `invalid_rotation`, `singularity`, `joint_limit`, `unreachable`, `not_converged`, `invalid_covariance`, `no_path`, `oversize`, `dimension`.

**Determinism** — a snapshot test asserts byte-identical JSON for identical inputs (including the RRT seed).

**Convention echo** — a schema test asserts every numerical result carries the `diagnostics` block.

**Smoke harness exclusion** — `phpunit.xml.dist` scans `tests/` by `.php` suffix, so add `<exclude>tests/pro/tools/robotics-math/smoke-run.php</exclude>` next to the `robotics-training` exclude.

---

## 7. Admin settings page

`WP_MCP_AI_Robotics_Math_Settings_Page::init()` — submenu **Robotics Mathematics** under the NV oOS Pro dashboard, `manage_options`, Settings API form for `wp_mcp_ai_robotics_math_settings`:

| Field | Default |
|---|---|
| `default_angle_unit` | `rad` |
| `default_frame_convention` | `z_up_right_handed` |
| `accuracy_tolerance` | `1e-6` |
| `ik_max_iterations` | `200` |
| `ik_damping` | `1e-3` |
| `rrt_max_samples` | `5000` |
| `trajectory_max_samples` | `1000` |
| `point_cloud_max` | `100000` |
| `plot_max_width` / `plot_max_height` | `1024` |

A read-only **Tool overview** panel lists the 18 slugs grouped by family with the active convention and tolerance.

---

## 8. Registration surfaces (one PR)

| Surface | File | Entry |
|---|---|---|
| Pro Module Registry loader | `addons/pro/includes/class-wp-mcp-ai-pro-module-registry.php` | `'robotics_math'` in `$conditional_toolkits` and `$dir_map` |
| Central registry | `addons/pro/mcp-ai-wpoos-pro.php` | gated `if ( ! empty( $settings['enable_robotics_math_toolkit'] ) )` block with class → file pairs |
| Admin Tools section | `includes/admin/sections/class-wp-mcp-ai-section-tools.php` | `enable_robotics_math_toolkit` checkbox + **features** subtab group + memory estimate |
| Admin settings page | `addons/pro/includes/admin/class-wp-mcp-ai-robotics-math-settings-page.php` | submenu + Settings API form |
| Status map | `includes/admin/class-wp-mcp-ai-pro-settings.php` | label + status block |
| CLI toolkit command | `addons/pro/includes/cli/class-wp-mcp-ai-pro-cli-toolkit-command.php` | `TOOLKITS` entry |
| CLI status command | `addons/pro/includes/cli/class-wp-mcp-ai-pro-cli-status-command.php` | `$toolkit_keys` entry |
| Schedule presets | `addons/pro/includes/class-wp-mcp-ai-pro-schedule-presets.php` | `get_robotics_math_presets()` merged |
| Workflow presets | `addons/pro/includes/class-wp-mcp-ai-pro-workflow-presets.php` | `robo_math_kinematics_check`, `robo_math_pid_tune_check` (with `edges`) |
| Coverage manifests | `addons/pro/tests/tools/.coverage-manifest.txt` | run `bin/generate-tool-coverage-manifest.sh` |
| Capability-flag catalogue | `lib/core/src/Domain/Service/Safety/ToolCapabilityFlagCatalogue.php` | run `bin/generate-tool-capability-flags.php` |

---

## 9. Validation gate

1. `php -l` every new/changed file.
2. `vendor/bin/phpcs --report=summary <explicit PHP paths>` clean (phpcbf first).
3. `php tests/pro/tools/robotics-math/smoke-run.php` → all oracle fixtures PASS.
4. Docker PHPUnit green (per `mcp-ai-wpoos-test-suite`) — preset contract, registry coverage, settings-page registration; run `tests/basepro/` init-gate pin.
5. Admin-surface smoke: toggle on → settings page loads + `has_action('admin_menu', …)`; module registry defines the toolkit; Tools-section checkbox renders (field in `get_fields()` and the `features` subtab group).
6. `mcp-ai-wpoos-toolkit-audit` four-failure-class scan: 0 unguarded shell calls, 0 inherited capability flags, array-safe parsing, provider enums intact.
7. Regenerate capability-flag catalogue + coverage manifests; CI `--check` green.

---

## 10. Risks, open questions and follow-ons

**Open questions carried from the proposal:** OQ-1 label; OQ-2 lesson pointer; OQ-3 pure PHP vs `lib/core`; OQ-4 evaluation-only; OQ-5 closed-form + bounded numerical; OQ-6 SVG render; OQ-7 worked-example format.

**Follow-ons (tracked, not in MVP):**
- URDF link-list input (a flattened `chain` is the MVP bridge).
- `lib/core` extraction if the Laravel/Craft runtimes need these contracts (Proposal 174 polyglot boundary).
- Laravel console/manifest surface.
- Calibration-table import via the office format stack (`phpspreadsheet`/`pdfparser`).
- An `evaluate_policy` consumer for Proposal 176's Q-table export.
- Slerp / quaternion interpolation in `robo_math_rotation` (`compose` currently; slerp is a small add).

**Rollout:** toggle default `false`; docs `docs/features/robotics-math.md` + folder README + `TOOL_INDEX.md`; minor Pro release (+18 Pro tools).
