# Proposal 220 — Robotics Mathematics Pro Toolkit: A Deterministic Math & Control Verification Engine

**Status:** 📋 PROPOSED (2026-12-21) — documentation only; no code started
**Date:** 2026-12-21
**Estimated effort:** 13–20 dev-days across five phases (Phase 0 discovery → Phase 4 hardening)
**Priority:** MEDIUM — the computational core the Robotics Training toolkit (210) already teaches but cannot *verify*. Anchors a "robotics mathematics" vertical no other NV oOS toolkit owns.
**Scope:** A Pro toolkit that turns the maths behind robotics into **deterministic, testable, callable operations** — kinematics, 3D frames/rotations, triangulation, LiDAR mapping, sensor fusion, Kalman filtering, path planning, obstacle avoidance, trajectory generation, PID control, and reinforcement-learning-adjacent evaluation — with a single shared contract: *pure PHP or thin numerical core, declared denominators and units, no model-computed numbers, advisory output only.*
**Author:** NV oOS coding agent (Zed)
**Relates to:** 210 (Robotics Training — the teaching layer) · 062 (Food & Beverage — the worked tool-class toolkit pattern) · 176 (classical ML engine) · 078 (open-format ingestion) · `lib/core` polyglot boundary (174)
**Skills:** `mcp-ai-wpoos-toolkit-creation` · `mcp-ai-wpoos-toolkit-audit` · `mcp-ai-wpoos-test-suite` · `wp-security-audit` · `wp-plugin-architecture`
**Research ledger:** [`220-robotics-mathematics-pro-toolkit-research.md`](./220-robotics-mathematics-pro-toolkit-research.md)
**Implementation plan:** [`220-robotics-mathematics-pro-toolkit-implementation-plan.md`](./220-robotics-mathematics-pro-toolkit-implementation-plan.md)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **A tool-class Pro toolkit, not a manifest console family.** Folder `addons/pro/includes/tools/robotics-math/`, registry slug `robotics_math`, toggle `enable_robotics_math_toolkit` (default `false`). | The toolkit owns numeric domain logic (frames, solvers, filters, planners) a data-only manifest cannot express. A console dashboard can be added later as a follow-on. |
| D-2 | **Deterministic maths only; the LLM never computes a number.** Every solver, matrix product, filter update and planner result is pure PHP (or a guarded numerical core) with declared units, tolerances and convergence flags. Assistants may call the tools and narrate; they may not invent or override a result. | Same input → same output. Testable against an oracle. No hallucinated kinematics. |
| D-3 | **Complements, never duplicates, Proposal 210.** 210 *teaches* the controls curriculum and records training; 220 *computes and verifies* the mathematics. Lesson metadata can reference 220 tool slugs (`_rt_lesson_math_tool`) to "check your work". | No overlap; the two toolkits share one mental model (`robotics_*` vs `robo_math_*`). |
| D-4 | **The existing Math toolkit stays untouched.** `addons/pro/includes/tools/math/` (9 tools: derivatives, integrals, matrix operations, solve equation, …) is general-purpose symbolic/algebraic. Robotics maths needs *domain* contracts (frames, joints, covariances, poses) with validated schemas and robotics-specific error semantics. | No cross-toolkit coupling; the math toolkit's `matrix_operations` is not stretched into kinematics. |
| D-5 | **Reuse the format stack, add no dependency.** CSV/JSON/JSONL ingest, XLSX/ODS via `phpoffice/phpspreadsheet` and PDF via `smalot/pdfparser` are already Pro dependencies; invoked through `class_exists` guards. No new composer requirement. | Works on a stock WordPress + Pro install. |
| D-6 | **Conventions follow ROS 2 REP 103.** SI units (metres, radians, seconds, kilograms, newtons), right-handed frames, Z-up default with an explicit `frame_convention` argument, quaternion `(x,y,z,w)` order, `q`/`R`/`q_dot` naming. | Results map onto ROS/WPILib/any textbook without silent convention drift. Every output echoes the convention it used. |
| D-7 | **Advisory and off-robot — same safety posture as 210.** Nothing here actuates hardware, writes to a robot bus, or is used in-match. Outputs are numbers, tables, plots (SVG/PNG) and drafts. | Safety review is trivial: no side effects beyond a returned value or a saved attachment. |
| D-8 | **Numerical accuracy budgets are explicit.** Every numerical tool returns a `tolerance`/`residual`/`converged` block; an iterative solver that does not converge returns a structured `WP_Error` (`robo_math_not_converged`) or a `converged:false` envelope — never a silently wrong answer. | Callers and tests can assert accuracy. Degenerate inputs fail loudly. |
| D-9 | **Degrees/radians are an explicit contract.** Angles are radians internally; `angle_unit` (`rad`/`deg`) is accepted at entry and every output states its unit. | No implicit unit mixing (the classic robotics bug). |
| D-10 | **Tool naming.** Tools `robo_math_*` (`WP_MCP_AI_Tool_Robo_Math_*`). One abstract base + one service per domain family. | Distinct from `robotics_*` (210) and from `calculate_*`/`matrix_operations` (math toolkit). |
| D-11 | **Phased delivery with an oracle gate.** Each phase must pass a committed oracle fixture (analytical closed-form values, not another implementation of the same code) before the next phase starts. | Correctness is proven per domain, not assumed. |
| D-12 | **The tool surface is grouped into five families**, each a self-contained service class: Core geometry & rotations; Kinematics; Sensing (triangulation, LiDAR, sensor fusion, Kalman); Planning & trajectories; Control & learning evaluation. | Small classes, testable in isolation, no giant monolith. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | Toolkit label: **Robotics Mathematics Toolkit** or **Robotics Math & Control Toolkit**? | Robotics Mathematics Toolkit — matches the "mathematics behind robotics" framing; slug `robotics_math`. | Phase 0 |
| OQ-2 | Should the toolkit also read/write 210's lesson records to attach a "worked example" to a checkoff? | Yes — one optional pointer field `_rt_lesson_math_example` (slug + inputs + expected) that 210 may reference; no new cross-toolkit dependency in the MVP. | Phase 1 |
| OQ-3 | Numerical core: pure PHP float math or `lib/core` MIT classes? | Start **pure PHP** in `addons/pro/includes/tools/robotics-math/` (no new autoload surface). A `lib/core` extraction is a later option if the Laravel/Craft runtimes want it (follows the 174 polyglot boundary). | Phase 0 |
| OQ-4 | Machine-learning scope: train models or **evaluate** them? | **Evaluate only** in the MVP: Q-function / policy evaluation, reward aggregation, episode metrics, convergence read-outs. Training is delegated to the classical ML engine (Proposal 176) — no second trainer. | Phase 3 |
| OQ-5 | Solvers: closed-form only, or also numerical (Newton / Levenberg–Marquardt)? | Closed-form where it exists (2-link IK, rotation composition, Kalman update); a bounded iterative solver (damped least-squares / Newton) with explicit iteration caps + convergence flags for general IK where no closed form exists. | Phase 2 |
| OQ-6 | Should there be a render/plot tool (SVG trajectory/frame plot)? | Yes — a **deterministic** SVG render (no AI, no external service), reusing the existing render conventions. Useful for teaching and for reports. | Phase 4 |
| OQ-7 | Delivery format for a "worked example" — JSON only, or JSON + a Markdown explanation? | JSON result + a `document_hint`; Markdown/PDF hints delegate to Document Generation if enabled (same pattern as 210). | Phase 4 |

---

## 1. Executive Summary

The amount of mathematics behind robotics is genuinely large. Picking up an object and placing it somewhere else already involves several branches: **forward kinematics** (where is the gripper given joint angles?), **inverse kinematics** (which joint angles reach a target?), **rotation matrices** (how is a body oriented in space?), **triangulation** (position from intersecting lines of sight), **LiDAR mapping** (distance and angle → spatial coordinates), **sensor fusion** (combine noisy observations), **path planning** (a collision-free route), **obstacle avoidance** (respond to collisions), **trajectory planning** (position, velocity, acceleration over time), **PID control** (feedback correction), **Kalman filtering** (state from predictions and noisy measurements), and **reinforcement learning** (improve behaviour from experience and reward).

Today none of this is a first-class, callable, verifiable operation in NV oOS. The **Math toolkit** (9 tools) is general-purpose symbolic algebra; the **Robotics Training toolkit** (Proposal 210) *teaches* the controls curriculum (PID, feedforward, SysId, kinematics, vision, filtering) and records checkoffs, but it does **not compute** the mathematics — a trainee cannot ask "is my IK answer right?" or "does my PID settle in 0.8 s?" and get a deterministic check. Large models can *talk* about kinematics but will confidently produce a wrong matrix.

**Recommendation: build a Pro toolkit — the Robotics Mathematics Toolkit — as a deterministic math and control verification engine.** It exposes a grouped **`robo_math_*` MCP tool surface** over five self-contained services:

| Family | Tools (draft) | What it computes |
|---|---|---|
| **Geometry & rotations** | `robo_math_rotation` (compose/invert/convert R↔quaternion↔Euler↔axis-angle), `robo_math_transform` (4×4 homogeneous transforms, frame changes, invert) | Orientation and frame composition with REP 103 conventions |
| **Kinematics** | `robo_math_forward_kinematics` (DH / MDH / transform chain), `robo_math_inverse_kinematics` (closed-form 2-link + bounded numerical general), `robo_math_jacobian`, `robo_math_workspace` | Joint angles ↔ end-effector pose, Jacobian, reachable workspace |
| **Sensing** | `robo_math_triangulate`, `robo_math_lidar_to_points`, `robo_math_sensor_fusion`, `robo_math_kalman_filter` (1D + multi-axis constant-velocity) | Position from bearings, LiDAR scan → Cartesian cloud, fused estimate, filtered state |
| **Planning & trajectories** | `robo_math_plan_path` (Dijkstra / A* / RRT on a grid or graph), `robo_math_avoid_obstacles`, `robo_math_trajectory` (trapezoidal / minimum-jerk quintic / cubic) | Collision-free path, reactive avoidance, time-parameterised motion profile |
| **Control & learning evaluation** | `robo_math_pid_step` (discrete PID with anti-windup, settling metrics), `robo_math_simulate_step_response`, `robo_math_evaluate_policy` (Q-value / return / episode metrics), `robo_math_reward_aggregate` | Feedback-loop behaviour, settling/overshoot/rise time, RL evaluation metrics |

Every tool returns the canonical envelope (`success` array or `WP_Error`), declares literal capability flags, sanitises at entry, escapes at exit, states its **units**, **conventions** and **tolerance/convergence** block, and is *advisory and off-robot* — it computes numbers, it never actuates anything.

The design is grounded in published practice (research ledger): **ROS 2 REP 103** (standard units and coordinate conventions — SI, right-handed, quaternion order), the **Robotics Toolbox for Python** (Denavit–Hartenberg / modified DH / ETS / URDF notations), **Probabilistic Robotics** (Kalman filter and sensor fusion), the **WPILib** controls tutorials and SysId (PID, feedforward, tuning order), and the **ISO 10218-1/-2:2025** and ISO 13482 safety vocabulary (as a teaching token, not a certification claim). The path-planning and trajectory references are Dijkstra/A*/RRT grid planning and trapezoidal / minimum-jerk quintic time-parameterisation.

**What ships when:** Phase 0 (1–2 d) resolves conventions and freezes oracle fixtures; Phase 1 (3–4 d) delivers scaffold + registration + geometry & rotations; Phase 2 (4–6 d) delivers kinematics; Phase 3 (3–5 d) delivers sensing (triangulation, LiDAR, fusion, Kalman); Phase 4 (3–4 d) delivers planning/trajectories/control/RL-evaluation + hardening and docs. **Total 13–20 dev-days.**

---

## 2. Problem Statement

### 2.1 The maths is taught but never verified

Proposal 210's seed curriculum (the D-Bug 3316 eleven-lesson controls sequence) covers PID, feedforward, SysId, swerve kinematics, vision/pose estimation and the Kalman filter. But every checkoff is *narrative + evidence*: "explain the Jacobian", "submit a sim log". There is no deterministic way to say "given these joint angles, here is the correct end-effector pose" or "your PID gains produce 12 % overshoot and a 0.9 s settling time". A trainee who writes the wrong rotation order gets the same green checkoff as one who is right.

### 2.2 The existing Math toolkit is general-purpose, not robotics-aware

`addons/pro/includes/tools/math/` provides symbolic derivatives, integrals, equation solving, matrix arithmetic, logic gates, graph-function plots and equation rendering. It has no frame conventions, no joint/pose schema, no covariance or filter state, no path-planning graph, no controller state — and it is intentionally the general maths surface.

### 2.3 Large models talk about robotics maths but do not compute it reliably

An assistant asked "what are the joint angles to reach (x, y)?" will produce a plausible derivation and frequently an arithmetic or sign error. The plugin's own doctrine is already *deterministic numbers, LLM narration only* (210 D-5, 176 ML engine). Robotics maths is exactly the case where that doctrine belongs: the computation must be code, the assistant narrates the result.

### 2.4 The domain has sharp correctness edges

Units (radians vs degrees), frame conventions (Z-up vs Y-up), quaternion order (w-first vs x-first), rotation composition order, singularity handling, joint limits, covariance positive-definiteness, anti-windup, convergence thresholds — each is a silent-wrong-answer trap. A robotics math toolkit is only valuable if it is **explicit** about all of these and fails loudly on degenerate input.

### 2.5 The teaching audience is already engaged

The source material for this proposal (a widely-shared "the sheer amount of mathematics behind robotics" overview) demonstrates that learners *want* to see the maths laid out branch by branch and to be able to *try it*. A callable, verifiable set of operations turns the overview into practice.

---

## 3. What the Standards Require (verified summary)

Full citations in the research ledger. The constraints that shape the design:

| Source / standard | What it establishes | Consequence for the toolkit |
|---|---|---|
| **ROS 2 REP 103** — Standard Units of Measure and Coordinate Conventions | SI units; right-handed frames; preferred rotation representation is a quaternion; consistency across messages. | Defaults: metres, radians, seconds, kg, N; quaternion `(x,y,z,w)`; explicit `frame_convention` (default Z-up); every output echoes the convention. |
| **Robotics Toolbox for Python** (Peter Corke) | Robot models via Denavit–Hartenberg, modified DH, ETS sequences, or URDF; kinematics and trajectory utilities. | `forward_kinematics` accepts a textbook DH/MDH table (JSON), a transform chain, or (later) a URDF link list; no URDF parser in MVP. |
| **Probabilistic Robotics** (Thrun, Burgard, Fox) | Kalman filter prediction/update equations; sensor models; state estimation from noisy measurements. | `kalman_filter` implements the predict/update cycle with explicit `Q`, `R`, `P`; returns `posterior`, `K` (gain), `innov` (residual) and `converged`. |
| **WPILib controls tutorials & SysId** | Feedforward model `V = Ks·sgn(ḋ) + Kv·ḋ + Ka·d̈`; PID tuning order; closed-loop sim. | `pid_step` and `simulate_step_response` accept `P/I/D`, feedforward terms and optional anti-windup; report overshoot, rise time, settling time. |
| **Dijkstra / A\* / RRT** — path planning references | Grid/graph shortest path with a heuristic; sampling-based planning for higher-dimensional spaces. | `plan_path` supports `dijkstra`, `astar` (grid/graph + costmap) and a bounded `rrt`; returns a path, cost and a `collision_free` flag. |
| **Trapezoidal & minimum-jerk quintic trajectories** | Time-parameterised motion with bounded velocity/acceleration; quintic with zero endpoint vel/acc. | `trajectory` returns sampled `t, pos, vel, acc, jerk` with endpoint boundary conditions asserted. |
| **ISO 10218-1/-2:2025 and ISO 13482** (industry-adjacent) | Safety requirements for industrial and personal-care robots; risk vocabulary. | Not a certification claim — a teaching token on safety-relevant lessons; reinforces the *advisory, off-robot* posture (no actuation). |
| **NV oOS tool contract (Pro)** (toolkit-creation skill) | Canonical envelope; two-gate sanitisation; literal capability flags; eleven registration surfaces. | Every `robo_math_*` tool declares literal flags, returns success or `WP_Error`, and lands with full registration in the same PR. |

---

## 4. Goals and Non-Goals

### Goals

1. **Make robotics maths verifiable.** Given inputs, return the mathematically correct output (within a stated tolerance) and a convergence/accuracy block.
2. **Cover the twelve concepts.** Forward kinematics, inverse kinematics, rotation matrices, triangulation, LiDAR mapping, sensor fusion, path planning, obstacle avoidance, trajectory planning, PID control, Kalman filtering and RL evaluation each have at least one tool.
3. **Be explicit about conventions.** Units, frame handedness, angle units, quaternion order, composition order, tolerances — stated on every call and echoed on every result.
4. **Fail loudly.** Degenerate input (singularity, non-positive-definite covariance, unreachable target, no path) returns a structured `WP_Error`, never a plausible-looking wrong number.
5. **Compose with Robotic Training (210) and the Math toolkit.** 210 lesson metadata can point at a `robo_math_*` worked example; general algebra stays in the Math toolkit.
6. **Stay off-robot and advisory.** No actuation, no bus writes, no in-match use. Outputs are numbers, tables, deterministically rendered SVG and drafts.
7. **Work on stock WordPress + Pro.** No new composer dependency; pure PHP math in the MVP.
8. **Ship small.** One toggle (`enable_robotics_math_toolkit`), one settings page, one folder, five service classes, one abstract tool base.

### Non-Goals (for this proposal)

- Robot control, actuation, hardware drivers, or anything on the control path.
- A ROS/WPILib runtime, a URDF/SDF parser, or a physics engine (a URDF link list is a possible later input format only).
- Symbolic math or general algebra (that is the Math toolkit).
- Training reinforcement-learning models (evaluation only in the MVP; training is Proposal 176's classical ML engine if it ever fits).
- Real sensor hardware integration, live LiDAR streams, or in-match telemetry (210's Robot Companion covers exported-log diagnostics).
- A general-purpose scientific computing / linear-algebra stack (Matlab/NumPy parity is not the goal — the goal is robotics-domain contracts).
- A Laravel console/manifest surface (deferred follow-on).
- Certification against ISO 10218/13482 — the standards are a vocabulary source only.

---

## 5. Proposed Solution

### 5.1 Shape

```mermaid
flowchart TD
    A[robo_math_* MCP tools] --> B[Geometry & Rotations Service]
    A --> C[Kinematics Service]
    A --> D[Sensing Service]
    A --> E[Planning & Trajectory Service]
    A --> F[Control & Learning Evaluation Service]
    B --> G[(pure PHP numeric core)]
    C --> G
    D --> G
    E --> G
    F --> G
    A -. optional .-> H[Math toolkit: general algebra]
    A -. optional .-> I[Robotics Training 210: worked-example pointer]
    A -. optional .-> J[Document Generation: report hints]
    B -. render .-> K[SVG plot / frame diagram]
```

- **Tool-class Pro toolkit** under `addons/pro/includes/tools/robotics-math/`, enabled by `enable_robotics_math_toolkit`.
- **Services** are plain PHP classes with no WordPress REST surface; tools are thin (sanitise → service → canonical envelope). No new REST controller.
- **No custom tables.** Input/output are returned directly (or saved as a WordPress attachment for the SVG render). Worked examples can be stored as a CPT `mcp_ai_rm_example` (optional, Phase 4) — the toolkit computes without persistence.
- **One abstract tool base** `WP_MCP_AI_Robotics_Math_Tool_Base` requires the services so tools work when the registry loads them directly.

### 5.2 Domain model (shared contracts, not CPTs)

The toolkit's "records" are **value objects** validated by one standards class `WP_MCP_AI_Robotics_Math_Standards`:

| Contract | Shape | Notes |
|---|---|---|
| `Rotation` | `{ format: "matrix"\|"quaternion"\|"euler"\|"axis_angle"\|"rodrigues", values: [...], angle_unit: "rad"\|"deg" }` | Conversion is lossless to tolerance; Euler requires an explicit order (`xyz` default) |
| `Transform` | `{ rotation: Rotation, translation: [x,y,z], frame: "…" }` | 4×4 homogeneous; invertible; composition is right-to-left (child→parent) |
| `JointAngles` | `{ values: [θ1..θn], angle_unit, joint_limits?: [[lo,hi],…] }` | Limits checked; out-of-range → `WP_Error` |
| `RobotModel` | `{ type: "dh"\|"mdh"\|"chain", params: [...], base?: Transform, tool?: Transform }` | DH table: `{a, alpha, d, theta_offset, type: "revolute"\|"prismatic"}` |
| `Pose` | `{ position: [x,y,z], orientation: Rotation }` | End-effector / target |
| `State` | `{ mean: [...], covariance: [[…]] }` | Kalman; covariance must be symmetric PSD (tolerance-checked) |
| `Map` / `Costmap` | `{ rows, cols, occupancy: [[0..1]] , resolution, origin }` | Grid planner input; `-1`/`1` for unknown/occupied |
| `Path` | `{ nodes: [[x,y],…], cost, collision_free }` | Planner output |
| `Trajectory` | `{ samples: [{t,pos,vel,acc,jerk}], t0, t1 }` | Time-parameterised |
| `ControllerConfig` | `{ kp, ki, kd, feedforward?: {ks,kv,ka}, anti_windup?: "clamp"\|"back_calc", limits?: {out_min,out_max} }` | PID |
| `Episode` / `PolicyResult` | `{ rewards: [...], returns, q_values?, terminated }` | RL evaluation |

Vocabularies are **string enums** in the standards class (exposed to schemas via `array_map('strval', …)` — never numeric-keyed maps, per the toolkit-creation skill §3).

### 5.3 Tool surface (18 tools across 5 families)

All tools are `pro`, declare literal capability flags, require `WP_MCP_AI_Pro` active, and return the canonical envelope. Full argument/return/error contracts are in the implementation plan §3.

| Family | Slug | Purpose | Capability |
|---|---|---|---|
| **Geometry** | `robo_math_rotation` | Convert/compose/invert rotations between matrix, quaternion, Euler, axis-angle | `read` |
| | `robo_math_transform` | Build/compose/invert 4×4 homogeneous transforms; change frame of a point | `read` |
| **Kinematics** | `robo_math_forward_kinematics` | Joint angles → end-effector pose for a DH/MDH/chain model | `read` |
| | `robo_math_inverse_kinematics` | Target pose → joint angles (closed-form 2-link; bounded numerical general) | `read` |
| | `robo_math_jacobian` | Geometric Jacobian of a model at a joint configuration | `read` |
| | `robo_math_workspace` | Sample reachable workspace / reachability of a target | `read` |
| **Sensing** | `robo_math_triangulate` | Position from ≥2 bearing rays (intersecting lines of sight) | `read` |
| | `robo_math_lidar_to_points` | LiDAR `(range, angle)` scan → Cartesian point cloud (with frame/origin) | `read` |
| | `robo_math_sensor_fusion` | Weighted fusion of independent position estimates (inverse-variance) | `read` |
| | `robo_math_kalman_filter` | Predict/update state estimation (1D or constant-velocity multi-axis) | `read` |
| **Planning** | `robo_math_plan_path` | Dijkstra / A\* / bounded RRT on a grid/graph → path + cost | `read` |
| | `robo_math_avoid_obstacles` | Reactive avoidance: given pose, velocity and obstacle set, propose a safe velocity | `read` |
| | `robo_math_trajectory` | Time-parameterised trajectory (trapezoidal / cubic / min-jerk quintic) | `read` |
| **Control** | `robo_math_pid_step` | One discrete PID step (with feedforward + anti-windup) returning control output | `read` |
| | `robo_math_simulate_step_response` | Closed-loop step response over a horizon → overshoot, rise time, settling time | `read` |
| **Learning** | `robo_math_evaluate_policy` | Evaluate a policy against a Q-table/env model: return, value, converged flag | `read` |
| | `robo_math_reward_aggregate` | Aggregate per-step rewards into episode returns / discounted return | `read` |
| **Render** (Phase 4) | `robo_math_plot` | Deterministic SVG of a trajectory/frames/points (no AI) | `read` |

All read-only by default — the toolkit computes and returns; the only write is a deterministically rendered SVG attachment for `robo_math_plot` (a `read` tool that may attach a file, gated by `upload_files`).

### 5.4 Accuracy and convergence contract

Every numerical tool returns a `diagnostics` block:

```json
{
  "units": { "length": "m", "angle": "rad", "time": "s" },
  "convention": { "frame": "z_up_right_handed", "quaternion_order": "xyzw", "angle_unit": "rad" },
  "tolerance": 1e-6,
  "residual": 2.1e-9,
  "converged": true,
  "iterations": 0
}
```

- Closed-form results: `converged: true`, `iterations: 0`, `residual` is the residual of the defining equation (where applicable).
- Iterative results (general IK): `iterations`, `converged`, `residual`; failure to converge within the cap returns `converged:false` with the best attempt **and** a `robo_math_not_converged` notice in the envelope (never a silent wrong answer).
- Degenerate input (singular Jacobian, non-PSD covariance, unreachable target, no path) returns `WP_Error` with a specific code: `robo_math_singularity`, `robo_math_invalid_covariance`, `robo_math_unreachable`, `robo_math_no_path`, `robo_math_joint_limit`, `robo_math_invalid_units`.

### 5.5 Reuse map

| Existing surface | How the toolkit uses it | When unavailable |
|---|---|---|
| **Math toolkit** (`addons/pro/includes/tools/math/`) | General algebraic evaluation stays there; a tool may `document_hint` to `solve_equation`/`matrix_operations` for non-robotics algebra. | Not required. |
| **Robotics Training (210)** | Optional `_rt_lesson_math_example` pointer from a lesson to a `robo_math_*` worked example; `robo_math_*` results can evidence a checkoff. | Not required; pointer simply unused. |
| **Document Generation** (`enable_document_generation_toolkit`) | Optional report hint for a worked example or step-response summary. | JSON + Markdown returned; `pdf_available:false`. |
| **Classical ML engine (176)** | RL *training* is delegated (not in this toolkit); `evaluate_policy` can consume a Q-table exported by it. | Evaluation works on a supplied table. |
| **Office format stack** (`phpspreadsheet`, `smalot/pdfparser`) | Future: import calibration/measurement tables (CSV/XLSX) for fusion/estimation. | CSV/JSON ingest only. |
| **Logger** (`WP_MCP_AI_Logger::log_event`) | Audit entries for render-attachment creation and errors. | No-op with debug notice. |

### 5.6 Seed worked examples (versioned data, not PHP)

A bundled JSON catalog `data/worked-examples.json` pairs each of the twelve concepts with a small, deterministic example: inputs, expected output, and the tool slug that reproduces it. This doubles as the oracle fixture for tests and as the "try it" content for the teaching layer. No personal data, no team names.

Example shape:

```json
{
  "id": "ik-two-link-reach",
  "concept": "inverse_kinematics",
  "tool": "robo_math_inverse_kinematics",
  "inputs": { "model": { "type": "chain", "links": [{ "length": 1.0 }, { "length": 1.0 }] }, "target": [1.2, 0.8], "elbow": "up" },
  "expected": { "joints": [0.5209, 0.1234], "tolerance": 1e-4 }
}
```

### 5.7 Admin surface

- A single settings page `WP_MCP_AI_Robotics_Math_Settings_Page` — submenu **Robotics Mathematics** under the NV oOS Pro dashboard, `manage_options`, Settings API form for `wp_mcp_ai_robotics_math_settings` (default `angle_unit`, default frame convention, IK iteration cap, accuracy tolerance preset, max RRT samples, SVG output size).
- A read-only **Tool overview** panel: the 18 tool slugs grouped by family, with the active convention and tolerance.

### 5.8 Presets

- **Schedule presets** (`WP_MCP_AI_Pro_Schedule_Presets`): optional weekly *Worked-example digest* (assistant_run) — not required for the MVP.
- **Workflow presets** (`WP_MCP_AI_Pro_Workflow_Presets`): `robo_math_kinematics_check` (input model+target → forward kinematics → inverse kinematics → jacobian → output), `robo_math_pid_tune_check` (input gains → pid step / step response → output). Every preset carries `name, description, category, icon, tags, nodes, edges` with edges referencing existing node IDs.

### 5.9 Governance, safety and privacy

- **Advisory only:** no actuation, no robot-bus writes, no side effect beyond a returned value or an SVG attachment.
- **Conventions echoed:** every result carries its `units`/`convention` block so a caller can never silently mix units.
- **Two-gate sanitisation** on every argument at entry and escaping at exit; capability checks enforced by the registry and re-checked in services.
- **No PII:** inputs are numeric geometry, poses, models and configs. A worked example stores no personal data.
- **Literal capability flags in every tool** (never inherited — the read-only profile guard silently denies inherited flags).
- **Resource bounds:** CSPRNG-free, pure compute with explicit caps (IK iterations, RRT samples, trajectory sample count, point-cloud size) to prevent runaway loops; oversize inputs return `WP_Error`.

### 5.10 The math map (how each concept is covered)

| Concept | Tool | Family | Verified against |
|---|---|---|---|
| Forward kinematics | `robo_math_forward_kinematics` | Kinematics | DH/MDH textbook example + chain composition |
| Inverse kinematics | `robo_math_inverse_kinematics` | Kinematics | Closed-form 2-link + Jacobian residual |
| Rotation matrices | `robo_math_rotation` | Geometry | Orthonormality `RᵀR = I`, quaternion round-trip |
| Triangulation | `robo_math_triangulate` | Sensing | Intersection of two rays (closed form) |
| LiDAR mapping | `robo_math_lidar_to_points` | Sensing | Polar→Cartesian round-trip |
| Sensor fusion | `robo_math_sensor_fusion` | Sensing | Inverse-variance weighted mean |
| Path planning | `robo_math_plan_path` | Planning | Dijkstra/A\* optimal cost on a fixture grid |
| Obstacle avoidance | `robo_math_avoid_obstacles` | Planning | Safe-velocity proposal on a fixture |
| Trajectory planning | `robo_math_trajectory` | Planning | Endpoint boundary conditions + trapezoid profile |
| PID control | `robo_math_pid_step` | Control | Discrete PID equation + anti-windup |
| Kalman filtering | `robo_math_kalman_filter` | Sensing | 1D constant-position + 2-axis constant-velocity |
| Reinforcement learning | `robo_math_evaluate_policy` / `robo_math_reward_aggregate` | Learning | Discounted return on a fixture episode |

---

## 6. Alternatives Considered

| Option | Pros | Cons | Verdict |
|---|---|---|---|
| **A. Extend the Math toolkit's `matrix_operations`** | One toolkit, less surface | General-purpose surface; no frames/joints/covariance/planner contracts; would bloat a stable toolkit and blur its identity | **Rejected** |
| **B. Fold into Robotics Training (210)** | One robotics toggle | 210 is a *teaching/records* toolkit; mixing maths compute into it couples the checkoff loop to numerical code and doubles its scope | **Rejected**; they compose via a pointer |
| **C. Call an external robotics library (Python/ROS) over HTTP** | Full numerical stack | Network + runtime dependency; violates "no new dependency, stock WP+Pro"; SSRF/transport risk; unusable offline | **Rejected** for MVP |
| **D. Pure LLM derivation** | Zero build | Unreliable arithmetic/signs; not deterministic; no convergence/tolerance semantics | **Rejected** (contradicts 210 D-5) |
| **E. Small deterministic Pro toolkit (this proposal)** | Owns the numeric contracts; pure PHP; testable via oracles; off-robot; composes with 210 | One more toolkit toggle and registration surfaces | **Selected** |
| **F. Render-only visual calculator** | Pretty teaching aid | No verifiable numbers | **Rejected** as primary; `robo_math_plot` is a Phase 4 addition |

---

## 7. Success Metrics

| Metric | Target | How measured |
|---|---|---|
| Oracle accuracy | Every closed-form tool matches its analytical oracle within `tolerance` | Fixture/oracle tests (per concept) |
| Convention explicitness | 100 % of numerical results carry `units` + `convention` | Schema test on every result |
| Degenerate-input handling | 100 % of documented degenerate cases return the specific `WP_Error` | Negative-case fixtures |
| Convergence honesty | No `converged:false` result is presented as a final answer | Unit tests assert the notice is present |
| Coverage of the twelve concepts | 12/12 concepts have ≥1 tool | `§5.10` map + tests |
| Determinism | Identical input → identical output (byte-identical JSON) | Snapshot test |
| Toolkit-audit scan | 0 unguarded shell calls, 0 inherited capability flags, phpcs clean, all CI gates green | Validation gate §8 (toolkit-creation skill) |
| No robot write surface | 0 actuation/bus/NT calls | Code review + toolkit-audit scan |
| Registration completeness | All eleven registration surfaces present in the PR | Settings-page + init-gate + preset + coverage-manifest tests |

---

## 8. Phased Delivery and Effort

| Phase | Scope | Est. |
|---|---|---|
| **0 — Decisions, conventions, oracle fixtures** | Resolve OQ-1…OQ-7; freeze REP 103 defaults (units, frames, quaternion order, angle unit), the accuracy-tolerance presets, and the oracle fixtures for all twelve concepts | 1–2 d |
| **1 — Scaffold + registration + geometry & rotations** | Folder layout, settings class/page, init gate; all registration surfaces; `robo_math_rotation`, `robo_math_transform`; settings-page + init-gate tests | 3–4 d |
| **2 — Kinematics** | `robo_math_forward_kinematics` (DH/MDH/chain), `robo_math_inverse_kinematics` (closed-form 2-link + bounded numerical), `robo_math_jacobian`, `robo_math_workspace`; singularity/joint-limit errors | 4–6 d |
| **3 — Sensing** | `robo_math_triangulate`, `robo_math_lidar_to_points`, `robo_math_sensor_fusion`, `robo_math_kalman_filter`; covariance checks; 1D + constant-velocity models | 3–5 d |
| **4 — Planning, trajectories, control, RL evaluation + hardening** | `robo_math_plan_path` (Dijkstra/A\*/RRT), `robo_math_avoid_obstacles`, `robo_math_trajectory`, `robo_math_pid_step`, `robo_math_simulate_step_response`, `robo_math_evaluate_policy`, `robo_math_reward_aggregate`, `robo_math_plot` (SVG); phpcs, Docker PHPUnit, capability-flag catalogue, coverage manifests, toolkit-audit scan, docs | 3–4 d |
| **Total** | | **13–20 d** |

Detailed tasks, schemas, oracle values and acceptance criteria are in the implementation plan.

---

## 9. Risks and Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Silent unit/convention mix along the pipeline | Medium | High | `angle_unit` explicit at entry; every result echoes `units`/`convention`; tests assert the echoed block |
| Wrong answer from an iterative solver | Medium | High | Iteration cap + `converged` flag + residual; never a silent final answer; oracle tests on convergence |
| Numerical precision limits in pure PHP floats | Low | Medium | Explicit tolerances; documented precision; closed-form where possible; `tolerance` in every result |
| Scope creep into a full scientific stack | Medium | Medium | Non-goals §4; five bounded families; no general linear-algebra ambitions |
| JavaScript/math rendering dependency creep | Low | Medium | SVG render is deterministic PHP (no new library); Math toolkit's `render_math_equation` stays separate |
| Capability flag inheritance silently denied under read-only profile | Medium | High | Literal `get_capability_flags()` in every tool; regenerate catalogue; CI `--check` |
| Registration surfaces missed | Medium | Medium | Follow the eleven-surface checklist; settings-page + init-gate + preset + coverage-manifest tests in the same PR |
| Confusion with the existing Math toolkit / 210 | Low | Medium | Distinct slug (`robotics_math`), tool prefix (`robo_math_*`), documented reuse map §5.5 |
| Degenerate covariance / non-PSD input | Medium | Medium | Symmetric-PSD check with explicit `robo_math_invalid_covariance` error |
| Path planner performance on large grids | Low | Medium | Grid caps, max RRT samples, costmap resolution limits; oversize → `WP_Error` |

---

## 10. References

Primary sources and citations are collected in [`220-robotics-mathematics-pro-toolkit-research.md`](./220-robotics-mathematics-pro-toolkit-research.md). Key references:

- ROS 2 REP 103 — Standard Units of Measure and Coordinate Conventions: <https://www.ros.org/reps/rep-0103.html> · <https://reps.openrobotics.org/rep-0103/>
- Robotics Toolbox for Python (Peter Corke): <https://petercorke.github.io/robotics-toolbox-python/intro.html>
- Probabilistic Robotics (Thrun, Burgard, Fox) — Kalman filter and sensor models
- WPILib — Introduction to Controls tuning tutorials: <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tutorial-intro.html>
- WPILib — System Identification: <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/system-identification/introduction.html>
- An Introduction to the Kalman Filter (Welch & Bishop) — predict/update cycle
- Path planning: Dijkstra / A\* / RRT — e.g. MIT 6.141 Robotic Path Planning: <https://fab.cba.mit.edu/classes/865.21/topics/path_planning/robotic.html>
- Trajectory generation (quadratic/quintic, minimum jerk): <https://opentextbooks.clemson.edu/wangrobotics/chapter/trajectory-generation/>
- ISO 10218-1:2025 — Robotics safety requirements: <https://www.iso.org/standard/73933.html>
- ISO 10218-2:2025 — Robot applications and cells: <https://www.iso.org/standard/73934.html>
- ISO 13482 — Personal care robots (safety vocabulary)
- NV oOS Robotics Training Pro Toolkit (Proposal 210): [`210-robotics-training-pro-toolkit-proposal.md`](./210-robotics-training-pro-toolkit-proposal.md)
- NV oOS Classical ML Engine (Proposal 176): [`176-classical-ml-engine-gap-analysis-proposal.md`](./176-classical-ml-engine-gap-analysis-proposal.md)
