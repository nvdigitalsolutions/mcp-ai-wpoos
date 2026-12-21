# Proposal 220 — Research Ledger: Robotics Mathematics & Control Verification

**Date:** 2026-12-21
**Companion to:** [`220-robotics-mathematics-pro-toolkit-proposal.md`](./220-robotics-mathematics-pro-toolkit-proposal.md) · [`220-robotics-mathematics-pro-toolkit-implementation-plan.md`](./220-robotics-mathematics-pro-toolkit-implementation-plan.md)
**Method:** repository inspection (exact file/surface verification) + public web sources (ROS REP 103, Robotics Toolbox for Python, WPILib controls, path-planning and trajectory references, ISO 10218/13482 safety vocabulary, Probabilistic Robotics). Web sources were collected from the official pages / search results and are listed with URLs. No external code or assets were copied; textbooks and libraries were studied for *conventions and equations* only.

---

## 1. Questions this research answers

| # | Question |
|---|---|
| Q1 | What are the industry-standard **units and coordinate conventions** for robotics, and which does the toolkit adopt as defaults? |
| Q2 | What **notations** are used to describe a robot (DH, modified DH, ETS, URDF), and what should the input model accept? |
| Q3 | What are the canonical **equations** for forward/inverse kinematics, rotations, transforms and the Jacobian? |
| Q4 | How do **triangulation, LiDAR mapping, sensor fusion and the Kalman filter** work, and what accuracy/covariance contracts apply? |
| Q5 | What are the standard **path-planning, obstacle-avoidance and trajectory-planning** approaches? |
| Q6 | What is the standard **PID control** definition (with feedforward/anti-windup) and the step-response metrics? |
| Q7 | How is **reinforcement-learning** behaviour *evaluated* (return, value) without training? |
| Q8 | What exists in the NV oOS repo today that the toolkit must reuse or avoid duplicating? |

---

## 2. Units and coordinate conventions — ROS 2 REP 103

Source: <https://www.ros.org/reps/rep-0103.html> · <https://reps.openrobotics.org/rep-0103/> · <https://raw.githubusercontent.com/ros-infrastructure/rep/master/rep-0103.rst>.

- **SI units** are preferred: metres (length), kilograms (mass), seconds (time), radians (angle), newtons (force).
- **Right-handed** coordinate frames.
- **Rotation representation preference**: quaternion (compact, no singularities) first; alternatives are rotation matrix and Euler angles — but Euler requires an explicit axis order (e.g. `xyz`).
- Quaternion convention used by ROS: `(x, y, z, w)` order.

**Implication.** The toolkit defaults to SI, right-handed frames, `angle_unit` = radians, quaternion `(x,y,z,w)`, and **echoes** the convention block on every result so a caller cannot silently mix conventions. Euler must carry an explicit order.

### 2.1 Frame handedness

Most robotics texts and REP 103 use a right-handed frame; up-axis conventions differ by domain (Z-up common in ROS/WPILib; Y-up in some graphics tooling). The toolkit takes an explicit `frame_convention` argument (default `z_up_right_handed`) and returns it in the result.

---

## 3. Robot model notations — Robotics Toolbox for Python

Source: <https://petercorke.github.io/robotics-toolbox-python/intro.html>.

The Robotics Toolbox for Python models a robot using:

- **Standard Denavit–Hartenberg (DH)** — four parameters per link (`a`, `alpha`, `d`, `theta`).
- **Modified DH (MDH)** — the Craig convention, with a different parameter placement.
- **Elementary Transform Sequence (ETS)** — a sequence that can describe branched robots.
- **URDF** — a link/joint XML description.

**Implication.** `robo_math_forward_kinematics` accepts a **DH table** (standard or modified), a **transform chain**, or (later) a URDF link list. The MVP supports `dh`, `mdh` and `chain`; URDF parsing is a non-goal for the MVP (a flattened chain is the bridge).

---

## 4. Kinematics — forward, inverse, Jacobian

### 4.1 Forward kinematics

For a serial chain with joint angles `θ`, each link contributes a homogeneous transform `Tᵢ(θᵢ)`. The end-effector pose is the composition:

`T_0n = T_01(θ₁) · T_12(θ₂) · … · T_(n-1)n(θₙ)`

over a base transform and optional tool transform. A rotation is represented as an orthonormal matrix `R` with `RᵀR = I` and `det(R) = +1`.

### 4.2 Inverse kinematics

- **Closed form** exists for common cases (e.g. a planar two-link arm — law of cosines). The toolkit ships closed-form solutions where they exist.
- **General solutions** use an iterative method. A robust choice is **damped least-squares** (Levenberg–Marquardt-style) around the geometric Jacobian:

  `Δθ = Jᵀ (J Jᵀ + λ² I)⁻¹ e`

  with an iteration cap, a tolerance on the residual `e`, and a `converged` flag.
- **Multiple solutions / singularities.** IK may have multiple solutions or none; joint limits must be checked and singular configurations flagged (source: robotics-fundamentals guidance).

**Implication.** `robo_math_inverse_kinematics` returns the solution (or best attempt) with `iterations`, `residual`, `converged`; checks joint limits (`robo_math_joint_limit`); flags singularity (`robo_math_singularity`); flags unreachable target (`robo_math_unreachable`).

### 4.3 Jacobian

The **geometric Jacobian** maps joint velocities to end-effector linear/angular velocity: `v = J(θ)·θ̇`. It also underpins IK (above) and the workspace/velocity tools.

---

## 5. Sensing: triangulation, LiDAR, sensor fusion, Kalman

### 5.1 Triangulation

Given two (or more) **bearing rays** (a known origin and a direction, or two known camera positions and pixel bearings), the position is the point that best intersects the lines of sight. For two rays `p₁ + t₁d₁ = p₂ + t₂d₂`, the closed-form least-squares intersection is the midpoint of the common perpendicular; for ≥3 rays, solve the linear least-squares problem.

### 5.2 LiDAR mapping

A 2D LiDAR reports `(range, angle)` per ray. Converting to the sensor frame is polar→Cartesian: `x = r·cos(θ)`, `y = r·sin(θ)`, then the sensor pose transforms the point into the world frame. A "map" is the accumulated point cloud.

### 5.3 Sensor fusion

Independent position estimates `xᵢ` with variances `σᵢ²` are combined by the **inverse-variance weighted mean**: `x̂ = Σ (xᵢ/σᵢ²) / Σ (1/σᵢ²)`, with posterior variance `1 / Σ(1/σᵢ²)`. This is the scalar case of the Kalman update and is exact for independent Gaussian estimates.

### 5.4 Kalman filter

Sources: Thrun/Burgard/Fox *Probabilistic Robotics*; Welch & Bishop *An Introduction to the Kalman Filter*.

**Predict:** `x̄ = A x + B u`; `P̄ = A P Aᵀ + Q`.
**Update:** `K = P̄ Hᵀ (H P̄ Hᵀ + R)⁻¹`; `x = x̄ + K (z − H x̄)`; `P = (I − K H) P̄`.

Conventions: `x` state mean, `P` state covariance (symmetric positive semi-definite), `Q` process noise, `R` measurement noise, `K` Kalman gain, `z − H x̄` innovation (residual).

**Implication.** `robo_math_kalman_filter` implements the predict/update cycle, validates that `P`, `Q`, `R` are symmetric PSD (tolerance-checked), and returns `posterior`, `gain`, `innovation`, `converged`. Supports a 1D constant-position model and a 2D constant-velocity model (the classic teaching cases).

---

## 6. Planning: path, obstacle avoidance, trajectory

### 6.1 Path planning

- **Dijkstra** — shortest path on a graph/grid (uniform-cost search).
- **A\*** — Dijkstra plus an admissible heuristic; stops exploring unnecessary nodes.
- **RRT** — sampling-based; useful in higher dimensions or continuous space. Bounded samples in the toolkit.

**Implication.** `robo_math_plan_path` supports `dijkstra`, `astar` (grid/graph costmap) and a bounded `rrt`; returns `nodes`, `cost`, `collision_free`, and a `reachable` flag; no path → `robo_math_no_path`.

### 6.2 Obstacle avoidance

A **reactive** method given the current pose/velocity and nearby obstacles: e.g. a potential-field / repulsive-vector proposal that steers velocity away from obstacles while preserving the goal direction. The toolkit returns a **proposed safe velocity** (advisory) — it never actuates.

### 6.3 Trajectory planning

Time-parameterise a path so `pos(t)`, `vel(t)`, `acc(t)` are defined:

- **Trapezoidal velocity profile** — accelerate, cruise, decelerate, with bounded `v_max` and `a_max`.
- **Cubic polynomial** — matches endpoint positions and velocities.
- **Quintic (minimum-jerk) polynomial** — matches endpoint position, velocity *and* acceleration (zero at both ends); the lowest-degree closed form satisfying those boundary conditions.

**Implication.** `robo_math_trajectory` returns sampled `t, pos, vel, acc, jerk` and asserts the endpoint boundary conditions (`theta(0)=0`, `theta(T)=1`, `thetȧ=0`, `thetä=0` for the quintic).

---

## 7. Control: PID and step response

Source: WPILib controls tutorials <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tutorial-intro.html>.

**Discrete PID:** `u(k) = Kp·e(k) + Ki·Σ e + Kd·(e(k) − e(k−1))`, where `e = setpoint − measurement`. Practical additions:

- **Feedforward** terms (e.g. `Ks·sgn(v) + Kv·v + Ka·a`) added to the feedback output.
- **Anti-windup** (clamp the integral, or back-calculation).
- **Output limits** (`out_min`, `out_max`).

**Step-response metrics** from a simulated closed-loop run: **rise time** (10 %→90 %), **overshoot** (% beyond setpoint), **settling time** (within ±2 % band and staying there), and steady-state error.

**Implication.** `robo_math_pid_step` returns one control output (and the controller state for continuity); `robo_math_simulate_step_response` runs a discrete first-order plant over a horizon and returns the metrics (`overshoot_pct`, `rise_time`, `settling_time`, `steady_state_error`, `samples`).

---

## 8. Reinforcement-learning evaluation (not training)

A policy is evaluated without changing it. For a discount factor `γ` and a reward sequence `r₀, r₁, …`, the **discounted return** is `G = Σ γᵗ rₜ` (optionally truncated). For a Q-table (state-action values), the **value** of a state under a policy is `V(s) = Σₐ π(a|s)·Q(s,a)`.

**Implication.** `robo_math_evaluate_policy` consumes a Q-table + policy (greedy/stochastic) or an episode model and returns `return`, `value`, `terminated` and a `converged` flag where iteration is used; `robo_math_reward_aggregate` aggregates per-step rewards into episode returns and discounted returns. **Training** is explicitly delegated to the classical ML engine (Proposal 176) — no second trainer.

---

## 9. What exists in the NV oOS repo today

| Surface | File | Relationship |
|---|---|---|
| **Pro Math toolkit** (general maths) | `addons/pro/includes/tools/math/` — `calculate_derivative`, `calculate_integral`, `evaluate_logic_gate`, `generate_truth_table`, `graph_function`, `matrix_operations`, `render_math_equation`, `simplify_expression`, `solve_equation` | General-purpose symbolic/algebraic; **not** robotics-aware. The two toolkits are independent and complement each other. |
| **Robotics Training Pro Toolkit** (Proposal 210) | `addons/pro/includes/tools/robotics-training/` — 24 `robotics_*` tools | *Teaches* and *records* the controls curriculum; does not compute the maths. 220 is its numeric companion. |
| **Classical ML Engine** (Proposal 176) | ML toolkit / `lib/core` ML domain | *Trains* models; 220 delegates RL training and only *evaluates*. |
| **Toolkit-creation conventions** | `.agents/skills/mcp-ai-wpoos-toolkit-creation/SKILL.md` | Eleven registration surfaces; canonical envelope; two-gate sanitisation; literal capability flags; coverage manifests; phpcs gotchas. |
| **Toolkit-audit** | `.agents/skills/mcp-ai-wpoos-toolkit-audit/SKILL.md` | The four failure classes to scan before the PR. |

**Not found in the repo:** any existing kinematics / rotation / Kalman / PID / path-planning / trajectory / RL-evaluation tool under `includes/` or `addons/pro/`. The robotics-math vertical is unclaimed.

---

## 10. Repo-local facts to respect

- **Pro toolkit folder**: `addons/pro/includes/tools/robotics-math/` with `init.php`, `README.md`, `TOOLS_LIST.txt`, `TOOL_INDEX.md`, services, one tool class per slug.
- **Slug / toggle**: registry slug `robotics_math`, toggle `enable_robotics_math_toolkit` (default `false`), option `wp_mcp_ai_robotics_math_settings`, settings page `class-wp-mcp-ai-robotics-math-settings-page.php` under `addons/pro/includes/admin/`.
- **Tool prefix**: `robo_math_*` (`WP_MCP_AI_Tool_Robo_Math_*`) to stay distinct from `robotics_*` (210) and `calculate_*`/`matrix_operations` (math toolkit).
- **Canonical envelope**: success array or `WP_Error` — never `array('success' => false)`.
- **Literal capability flags**: `array( 'pro', 'read-only', 'local-only' )` (plus `upload_files` only for the SVG render attachment) — never inherited.
- **No new composer dependency**; `phpoffice/phpspreadsheet` and `smalot/pdfparser` are already Pro deps, guarded via `class_exists`.

---

## 11. Sources

- ROS 2 REP 103 — <https://www.ros.org/reps/rep-0103.html> · <https://reps.openrobotics.org/rep-0103/>
- Robotics Toolbox for Python — <https://petercorke.github.io/robotics-toolbox-python/intro.html>
- Denavit–Hartenberg parameters (standard vs modified/Craig) — <https://en.wikipedia.org/wiki/Denavit%E2%80%93Hartenberg_parameters> · Craig, *Introduction to Robotics* (modified DH, proximal frames) · Corke, *A simple and systematic approach to assigning Denavit–Hartenberg parameters* — <https://petercorke.com/doc/simple_systematic.pdf>
- Quaternion/Euler conventions and gimbal lock — <https://en.wikipedia.org/wiki/Conversion_between_quaternions_and_Euler_angles> · <https://en.wikipedia.org/wiki/Gimbal_lock>
- Inverse kinematics — Jacobian transpose, pseudo-inverse and damped least squares (Levenberg–Marquardt) — <https://www.cs.cmu.edu/~15464-s13/lectures/lecture6/iksurvey.pdf> · <https://courses.cs.washington.edu/courses/cse599j/12sp/papers/DampedLeastSquares.pdf>
- Kalman filter numerical stability and the Joseph form — <https://kalman-filter.com/joseph-form/> · <https://en.wikipedia.org/wiki/Kalman_filter>
- Path planning (Dijkstra / A\* / RRT, admissible heuristics) — <https://fab.cba.mit.edu/classes/865.21/topics/path_planning/robotic.html> · <https://mlq.ai/academy/how-robots-work/motion-planning/>
- Obstacle avoidance — artificial potential fields — <https://pmc.ncbi.nlm.nih.gov/articles/PMC11175283/>
- PID anti-windup (clamping / back-calculation) and step-response metrics — <https://www.scilab.org/pid-anti-windup-schemes> · <https://arxiv.org/html/2606.01959v1>
- WPILib controls tutorials — <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tutorial-intro.html>
- WPILib System Identification — <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/system-identification/introduction.html>
- Trajectory Generation (quadratic/quintic, minimum jerk) — <https://opentextbooks.clemson.edu/wangrobotics/chapter/trajectory-generation/>
- Probabilistic Robotics (Thrun, Burgard, Fox) and An Introduction to the Kalman Filter (Welch & Bishop) — Kalman predict/update equations
- ISO 10218-1:2025 — <https://www.iso.org/standard/73933.html>
- ISO 10218-2:2025 — <https://www.iso.org/standard/73934.html>
- ISO 13482 — Personal care robots (safety vocabulary)
- NV oOS Robotics Training Pro Toolkit (Proposal 210) — [`210-robotics-training-pro-toolkit-proposal.md`](./210-robotics-training-pro-toolkit-proposal.md)
- NV oOS Classical ML Engine (Proposal 176) — [`176-classical-ml-engine-gap-analysis-proposal.md`](./176-classical-ml-engine-gap-analysis-proposal.md)
- NV oOS Pro toolkit creation skill — `.agents/skills/mcp-ai-wpoos-toolkit-creation/SKILL.md`

---

## 12. Numerical-stability notes (from the sources above)

- **Rotation matrix → quaternion:** use Shepperd's method (choose the largest of the four diagonal-based branches) instead of the naive trace-based formula, to avoid division by a near-zero.
- **Euler extraction:** detect gimbal lock (`|sin pitch| ≥ 1−ε`) and return a flag; never silently emit NaN.
- **IK:** damped least squares `Δθ = Jᵀ(JJᵀ + λ²I)⁻¹e` stays bounded near singularities (the damping factor limits joint-velocity norm); report `residual`, `iterations`, `converged`.
- **Kalman covariance:** use the **Joseph form** `P = (I−KH)P̄(I−KH)ᵀ + K R Kᵀ` so the posterior stays symmetric PSD even with a non-optimal gain; validate `P`/`Q`/`R` symmetry and definiteness on input.
- **Path planning heuristics:** A\* is optimal with an *admissible* heuristic (never overestimates); a consistent heuristic avoids re-expansion.
- **PID:** clamp or back-calculate the integrator when the output saturates — the #1 real-world PID bug is integrator windup; report overshoot, rise time and settling time.
- **Trajectories:** the quintic polynomial is the lowest-degree closed form satisfying position, velocity and acceleration boundary conditions (zero velocity/acceleration at both ends).
