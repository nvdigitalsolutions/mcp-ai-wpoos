# Proposal 210 — Research Ledger: Robotics Training & Robot/Pit Assistance

**Date:** 2026-12-16
**Companion to:** [`210-robotics-training-pro-toolkit-proposal.md`](./210-robotics-training-pro-toolkit-proposal.md) · [`210-robotics-training-pro-toolkit-implementation-plan.md`](./210-robotics-training-pro-toolkit-implementation-plan.md)
**Method:** repository inspection (exact file/surface verification) + public web sources (official FIRST, WPILib, AdvantageKit, team curricula and standards). Web search returned rate-limit errors for part of this session; the sources below were collected in this research pass from the official pages/search results and are listed with URLs. No team-repository code or assets were copied; team curricula were studied for structure and practice only.

---

## 1. Questions this research answers

| # | Question |
|---|---|
| Q1 | How do leading FRC teams structure software training, pacing and checkoffs? |
| Q2 | What does FIRST itself recommend (Programming 101, Guided Experience, mentor onboarding, data privacy)? |
| Q3 | What are the canonical controls, SysId, logging and simulation references for the eleven-lesson sequence? |
| Q4 | Which practices make training stick (simulation, unit tests, logging, code review, style, AI-agent discipline)? |
| Q5 | How can NV oOS help while the robot is actually running — safely, off-robot (local models via Ollama/LM Studio, Cognition, log diagnostics, knowledge retrieval, coding agents)? |
| Q6 | What exists in the NV oOS repo today that the toolkit must reuse rather than duplicate? |

---

## 2. FIRST and FRC training standards

### 2.1 FIRST Team Management Resources

Source: <https://www.firstinspires.org/resources/library/frc/team-management-resources> (accessed 2026-12-16).

The FRC team-management library recommends structured pre-season training rather than ad-hoc mentoring. Notable programmes:

- **FRC Guided Experience** — a set of interactive modules with hands-on activities and downloadable resources, intended as a pre-season training path for students.
- **Mentor Ready Training Path** — short onboarding modules: *Welcome to FIRST*, *Youth Protection Training*, *Data Privacy for Mentors*, and *Role of a Mentor*.
- **Mentor Guide** (<https://www.firstinspires.org/sites/default/files/uploads/resource_library/frc/team-resources/frc_mentor_guide.pdf>) and **Effective Mentoring** (<https://info.firstinspires.org/hubfs/web/program/frc/resources/effective_mentoring.pdf>).
- **Team Organization Best Practices** and **Programming 101**.
- **Coach & Mentor Checklist** (<https://www.firstinspires.org/resources/library/coach-mentor-checklist>) — consent/release and season-start administration.
- **FRC Learning Toolkit / Work-Based Learning Toolkit** (<https://www.firstinspires.org/hubfs/Education_Resources/WorforceDevelopment/FRC-Work-Based-Learning-Toolkit3-27.pdf?hsLang=en>).

**Implication.** A training product should model programme/season, role (`student` / `mentor`), a consent/onboarding state, and explicit standards mapping to FIRST modules — not just a list of videos or documents.

### 2.2 FIRST Programming 101 (rev. September 2025)

Sources: <https://www.firstinspires.org/hubfs/web/program/frc/resources/programming-101.pdf?hsLang=en> · mirror: <https://www.firstinspires.org/sites/default/files/uploads/resource_library/frc/team-resources/tca/tca-programming.pdf> · index: <https://www.firstinspires.org/resources/library/frc/technical-resources>.

- FIRST currently **recommends Java** as the default language for teams without an existing language preference; C++ and LabVIEW are covered too.
- The guide emphasises **unit tests and simulation** as recommended techniques to combat compile-time and runtime errors, plus debugging discipline.
- It describes the robot program lifecycle (build, deploy, test, debug, version control).

**Implication.** Lesson checkoff criteria must include simulation/test evidence, not only explanation or screenshots. Lesson 10 (AI coding agents) must reinforce reviewed, tested changes.

### 2.3 Mentor onboarding, youth protection and data privacy

The Mentor Ready path includes **Youth Protection Training** and **Data Privacy for Mentors**. Combined with the fact that most FRC participants are minors, this drives concrete product requirements:

- consent recorded before participation records are created or sign-offs are made;
- data minimisation (handle/display name + optional WP user ID; no contact details or sensitive fields);
- reports are drafts for mentors/guardians — nothing is auto-sent to students;
- audit entries for sign-offs, consent changes and certificate issuance.

---

## 3. Team curricula scan

| Repository | Structure / pacing | Assessment / checkoff | What we adopt |
|---|---|---|---|
| **FRC 971 — `training-2026`** <https://github.com/frc971/training-2026> | Lesson directories 01 Software Intro/Tooling/Git → 02 Codebase Intro/WPILib Simulator/AdvantageScope → 03 Superstructure/PID/CTRE → 04 Superstructure Logic Task → 05 Drivetrain → 06 Autos/B-Line/XRP → 07–08 transition to software member. Suggested pacing: Java eval before week 1; weeks 1–6 one lesson per Saturday with a task/checkoff; weeks 7–8 transition to the real robot. | Task + mentor checkoff per lesson; explicit expectations: test in sim before review, branch/PR flow, debug actively, and **do not depend on GPT copy-paste loops as the main workflow**. | Weekly cadence; prerequisite graph; explicit transition track; AI-lesson rubric centred on reviewed PRs with tests. |
| **RoboLancers 321 — `FRC-Programming-training`** <https://github.com/RoboLancers/FRC-Programming-training> | Staged hands-on project work with mentor checkoffs: General Programming (Java, Git, team workflow) → Architecture (WPILib, electrical, command-based, AdvantageKit/logging, simulation) → Controls (PID/feedforward, motion profiling) → Swerve → libraries/tooling (Choreo/auto, PhotonVision). | Mentor checkoffs per stage. | Stage/audience on tracks; "evidence + checkoff" as the unit of progress. |
| **FRC 2713 — `software_training`** <https://github.com/FRC2713/software_training> | Lesson site with in-browser Java compilation; MIT licensed. | Exercises/lessons. | Lesson `explain` + `quiz` criteria can be lightweight and asynchronous. |
| **frc-emotion — `curriculum`** <https://github.com/frc-emotion/curriculum> | Community curriculum repository. | Lessons/exercises. | Cross-team curriculum data is viable as JSON (bundled seed). |
| **HighlanderRobotics — `Highlanders-Training`** <https://github.com/HighlanderRobotics/Highlanders-Training> | Team training curriculum. | Lessons/checkoffs. | Same. |
| **randomstring — `FRC-Programming-Curriculum`** <https://github.com/randomstring/FRC-Programming-Curriculum> | Team programming curriculum. | Lessons. | Same. |
| **Romi Programming Course** <https://github.com/czbeatty/FRC-Romi-Programming-Course> | Course using the Romi robot/simulator hardware. | Exercises. | Simulation-first evidence is available to every team even without a full robot. |

**Common pattern.** *lesson → demonstration → hands-on task → mentor checkoff*. Git, simulation and logging appear early (weeks 1–3). The missing piece across all of them is a durable per-trainee, per-competency record with evidence and consent state.

---

## 4. Controls, tuning and system identification (lessons 2–3)

### 4.1 WPILib tuning tutorials

Source: <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tutorial-intro.html> (and the sequence pages, e.g. <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tuning-vertical-arm.html>).

- Tuning is taught as a **systematic order**: characterise the plant, apply feedforward, then close the loop, then add motion profiling.
- The tutorials describe an **exponential search** approach — increase a gain until overshoot/oscillation appears, then split the difference — and sequence mechanisms from flywheel → turret → vertical arm → vertical elevator with motion profiling.
- System noise is introduced only after the deterministic tuning works.

### 4.2 WPILib System Identification (SysId)

Source: <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/system-identification/introduction.html>.

- SysId is **included with the WPILib Installer**.
- The simple motor model: `V = Ks·sgn(ḋ) + Kv·ḋ + Ka·d̈`.
- Elevators add gravity (`Kg`); arms add `Kg·cos(θ)`.
- The robot-side routine logs characterisation data; the PC application fits the parameters and produces diagnostic plots.
- Feedforward reference: <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/controllers/feedforward.html>.

**Implication.** Lessons 2–3 get rubric criteria and evidence types for a *characterisation/tuning artefact*: a SysId report, fitted constants, a plot, or a short tuning memo — and the Robot Companion run importer accepts SysId reports/logs as evidence.

---

## 5. Commands, logging, simulation and testing (lessons 4–6, 8)

### 5.1 WPILib Unit Testing

Source: <https://docs.wpilib.org/en/stable/docs/software/wpilib-tools/robot-simulation/unit-testing.html>.

- JUnit 5 (Java) / Google Test (C++).
- Simulation hardware classes let tests run without a robot.
- Tests run by default during builds/deploys unless skipped.

### 5.2 AdvantageKit

Source: <https://docs.advantagekit.org/getting-started/what-is-advantagekit/>.

- Logs **all data flowing into robot code**, not a limited manually chosen field set.
- Supports **log replay** in simulation; fields can be added after the fact and pipelines verified against recorded data.

### 5.3 AdvantageScope and Team 6328 tooling

Source: <https://www.littletonrobotics.org/software/> · docs <https://docs.advantagescope.org/>.

- **AdvantageScope** views WPILOG, Driver Station log, Hoot and RLOG files; features include graphs, 2D/3D field views, video synchronisation, joystick visualisation, swerve vectors, console review and exports. (AdvantageKit is a logging/telemetry/replay framework; AdvantageScope does not require it.)
- **AdvantageTrack** — Team 6328's student/mentor attendance system — is direct precedent that teams already build attendance tracking alongside their software tooling.
- The D-Bug syllabus also names **Elastic** (a dashboard alternative); no single canonical project URL was verified in this pass, so it is referenced by name only.

### 5.4 Simulation

The syllabus names **MapleSim** and **WPILib simulation**. WPILib's simulation docs (simulation hardware, `Test Robot Code`, WPILib simulator GUI) are the anchor; MapleSim is a physics-oriented simulator used by some teams. Lesson 8 rubric: a passing simulation test or JUnit test reference, not just a screenshot.

---

## 6. Code style, review and static analysis

Source: <http://www.team2052.com/wiki/Programming/Style_and_Best_Practices_Guide/> (Team 2052 KnightKrawler).

- Java naming conventions; **Spotless** with `googleJavaFormat`; trimming/EOF policy; Javadoc expectations.
- **Units wrapper classes**; avoid unbounded loops/recursion; per-subsystem constants classes (`IntakeConstants`, `FieldConstants`); a tested shared team library with attribution; singleton subsystems where appropriate.
- Static-analysis discussion: <https://www.chiefdelphi.com/t/static-analysis-for-frc-code/448775>.

**Implication.** `robotics_record_code_review` uses a reusable checklist vocabulary (`naming`, `formatting`, `docs`, `units`, `constants`, `tests`, `safety`, `attribution`) and stores per-item results plus an outcome. This gives mentors a consistent rubric without prescribing a single team's style-guide file.

---

## 7. Safety, safeguarding and cybersecurity adjacency

| Standard / programme | Relevance | Product consequence |
|---|---|---|
| **ISO 10218-1:2025** — robotics safety requirements for industrial robots (<https://www.iso.org/standard/73933.html>); overview noting the 2025 revision integrates collaborative-application requirements from ISO/TS 15066:2016 (<https://www.sciencedirect.com/science/article/pii/S2590123026015203>) | Safety vocabulary: limits, risk assessment, guarded operation, validated changes. Not an FRC rule. | Safety notes in lesson metadata; current-limit and brownout concepts in lesson 2/3 criteria; no robot actuation by the plugin. |
| **ISO 12100** | Risk-assessment methodology. | Pit checklist concepts; training reflection criteria. |
| **IEC 62443** | Industrial cyber-security roles/zones. | Credential hygiene, local-first pit deployment, no robot network writes, private log records. |
| **FIRST Youth Protection Training / Data Privacy for Mentors** | Safeguarding and data minimisation for adults working with minors. | Consent gate, minimal trainee schema, drafts-only reports, no auto-messaging, audit trail. |

### 7.1 FRC 2026 Game Manual rules cited (current-season review, 2026-12-16)

**Current-season manual:** *2026 FIRST Robotics Competition Game Manual — REBUILT presented by Haas*, Version **TU22** (final Team Update, 2026-04-21) — <https://firstfrc.blob.core.windows.net/frc2026/Manual/2026GameManual.pdf> (HTML: <https://firstfrc.blob.core.windows.net/frc2026/Manual/HTML/2026GameManual.htm>; Team Update 22 combined: <https://firstfrc.blob.core.windows.net/frc2026/Manual/TeamUpdates/REBUILT_TeamUpdate-Combined.pdf>). Rule numbers and wording change every season — re-review against the new manual at Kickoff before enabling any Phase B4 capability.

| Rule | What it says (summary) | Consequence for Robot Companion |
|---|---|---|
| **R701** *Control the ROBOT with a roboRIO* (§8.7) | ROBOTS must be controlled via 1 programmable roboRIO (image 2026_v1.2+). "There are no rules that prohibit co-processors, provided commands originate from the roboRIO to enable and disable all power regulating devices." | The plugin is not robot code and is not a controller. Co-processors are legal only as robot-side code with commands originating from the roboRIO; the toolkit does not sit on that path. |
| **R702** *Communicate with the ROBOT with the specified radio* (§8.7) | A Vivid Hosting VH-109 wireless bridge configured for the team is the only permitted device for communicating to and from the ROBOT during the MATCH. | No laptop/assistant radio link to the robot during a match. |
| **R704** *Only use allowed ports and bandwidth to communicate with the ROBOT* (§8.7) | Match communication ≤ 7.0 Mbit/s (VH-109) and restricted to the Table 8-5 ports (which include UDP/TCP 5800–5810 "Team use"). | Any robot link during a match is a scarce, enumerated channel owned by the robot/Driver Station; the toolkit must not contend for it. |
| **R706** *Don't bypass the ARENA network* (§8.7) | All signals must originate from the OPERATOR CONSOLE and be transmitted to the ROBOT via the ARENA Ethernet network. | An external assistant sending anything to the robot in-match bypasses the arena network — prohibited. |
| **R707** *Limited wireless allowed* (§8.7) | Only the R702/R706 links, event location tags and in-robot RFID/NFC are permitted wireless to/from/within the ROBOT. | No Wi-Fi/Bluetooth to the robot, ever. |
| **R710** *Only specified modifications to control system devices permitted* (§8.7) | Driver Station Software may not be modified; user programmable code in the roboRIO may be customized. | The toolkit never modifies the Driver Station or robot control-system devices. |
| **R714** *Control CAN motor controllers from the roboRIO* (§8.7) | CAN closed-loop features are allowed only while the roboRIO heartbeat is maintained and commands originate from the roboRIO. | No external tuning/control writes to motor controllers; read-only diagnostics only. |
| **R901** *Use the specified Driver Station Software* (§8.9) | The Driver Station Software is the only application permitted to specify and communicate operating mode (AUTO/TELEOP) and operating state (Enable/Disable) to the ROBOT (DS 26.0+). | The plugin never enables/disables the robot or selects modes. |
| **R905** *FIELD wireless only* (§8.9) | Other than the FIELD system, no other wireless communications to, from, or within the OPERATOR CONSOLE (includes active Wi-Fi cards and Bluetooth). | The OPERATOR CONSOLE is not a place to run a networked assistant during a match. |
| **§7.4.1 AUTO** and **G402** *Let the ROBOT do its thing* (§7.4.1) | AUTO is the first 20 s; FMS blocks DRIVER control, so ROBOTS operate with only pre-programmed instructions. In AUTO a DRIVE TEAM member may not directly or indirectly interact with a ROBOT or OPERATOR CONSOLE except for safety/E-Stop. | No assistant or live-tap interaction during AUTO or otherwise in-match. |
| **G207** *Don't abuse ARENA access* (§7.2) | Team members in restricted areas (other than DRIVERS, HUMAN PLAYERS, DRIVE COACHES) may not assist or use signaling devices during the MATCH. | No remote coaching/signalling channel into the ARENA. |
| **G302** *Limit what you use during a MATCH* (§7.3) | Equipment used during a match must fit the DRIVER STATION shelf, be worn/held or be an accommodation, and may not communicate with anything or anyone outside of the ARENA (medical equipment excepted); an item with wireless communications disabled complies. | Confirms in-match computing is confined and offline; the toolkit is for pit/after-action, not the match. |
| **G422** *DRIVE COACHES and other teams: hands off the controls* (§7.4.5) | A ROBOT shall be operated only by the DRIVERS and/or HUMAN PLAYERS of that team (E-Stop/A-Stop exception). | No external software or assistant operates the robot. |
| **G104** *Teams may not enable their ROBOTS on the FIELD* (§7.1) | No tethering/connection to energize or control the ROBOT on the FIELD except with express FTA/REFEREE permission; tethering includes any wired or wireless connection used to electrically energize/control robot elements. | No live connection on the field, in or around matches. |
| **E303** *Tethered operation outside FIELDS/PRACTICE AREAS* (§14.3) | ROBOTS may only be operated by tether when outside the FIELD or PRACTICE AREA. | Pit/bench work is tether-only — the B4 read-only tap's only permitted transport. |
| **E301** *No wireless communication* (§14.3) | Teams may not set up their own 802.11a/b/g/n/ac/ax/be wireless communication (e.g. access points or ad-hoc networks) in the venue. | No Wi-Fi hotspot or ad-hoc link for B4; tether only. |
| **E302** *Don't interfere with wireless networks* (§14.3) | Participants may not interfere, attempt to interfere, or attempt to connect with any other team or FIRST wireless communication except as expressly allowed for communicating with their own ROBOT on the FIELD or TEST/PRACTICE AREA. | B4 must never probe/scan or join other networks; connect only to the team's own tether-attached robot. |
| **E107** *Work in designated areas only* (§14.1) | Powered-on but not enabled ROBOTS (e.g. deploying code) need minimal precautions; enabling a ROBOT requires safe space for any mechanism to move unexpectedly to its full extent. | Pit capture v1 is disabled-only; any enabled bench test follows the team's own E107/E604/E605 safety process. |
| **E604 / E605** *Give ROBOTS space / Be ready to DISABLE* (§14.6) | Keep a safe distance (~72 in) from tethered robots and be ready to DISABLE on unexpected motion. | B4 runbook requires a spotter ready to disable before any capture. |
| **E109** *Don't arrange for additional utilities* (§14.1) | Do not arrange internet access or attempt to use venue internet connections reserved for event purposes. | B4 must work fully offline/local; no venue/internet dependency. |

**Bottom line.** Nothing here bans a team's own analysis software, dashboards, logging tools, robot-side coprocessors or training platforms off-robot. What is constrained is **control of and communication with the robot during a match**: only the Driver Station/robot code controls the robot, only the arena network/radio carries match signals, and anything in the ARENA must not talk to the outside. Robot Companion therefore stays off-robot, off the control path and out of matches — and any live telemetry tap (Phase B4) is gated on the conditions in the implementation plan Phase B4.

---

## 8. Robot-runtime assistance research (Feature B — Robot Companion)

### 8.1 What the robot stack is — and why the plugin is not on it

| Layer | What runs there |
|---|---|
| Robot | WPILib Java/C++ program on the roboRIO; vendor libraries (CTRE Phoenix 6, REV, PhotonVision, PathPlanner, etc.); real-time 20 ms control loop |
| Operator | Driver Station, gamepads, AdvantageScope/Elastic/Shuffleboard dashboards, Phoenix Tuner X, SysId |
| Desktop / dev | Robot simulator, unit tests, Git/PR flow, coding agents |
| Logs | AdvantageKit WPILOG files, Driver Station logs (`.dslog`/`.dsevents`), SysId logs, simulation/test output |

The plugin cannot run on the roboRIO, and putting an LLM or a WordPress HTTP call in the control loop would be unsafe, non-deterministic and rule-problematic (R701 — commands originate from the roboRIO; see §7.1). **Every Robot Companion capability is off-robot, read-only and human-in-the-loop.**

### 8.2 Where off-robot assistance is genuinely useful

| Need | Why it helps | Mechanism |
|---|---|---|
| "What does this Driver Station error mean?" | Error stacks are long and jargon-heavy for new students | Knowledge retrieval (OKF) + local LLM, quoted against team error glossary |
| "Why did the robot brown out / overrun?" | Raw logs are large; a deterministic summary highlights the numbers | Exported CSV/JSON ingestion + metric engine; LLM narrates only tool-computed values |
| "What changed since last match?" | Comparing two runs on shared channels finds regressions | `robotics_compare_runs` with coverage flags |
| Pit debrief capture | Mentors' hands are busy; typing notes does not happen | Cognition offline dictation → transcript → run/session note |
| Driver Station screenshot / error stack capture | Manual transcription is error-prone | Cognition OCR → text → note/evidence |
| Robot-code work with an assistant | FRC 971 explicitly warns against copy-paste agent loops; reviewed PRs + tests are the standard | MCP bridge lets coding agents call `robotics_*` tools (lesson criteria, code review record, run diagnostics) while staying in the repo |
| No venue Wi-Fi | Venues frequently have poor/restricted connectivity | Local models via Ollama (or LM Studio OpenAI-compatible endpoint) |

### 8.3 Local models — Ollama and LM Studio

- **Ollama** (<https://ollama.com/>) runs local models and exposes an OpenAI-compatible API; NV oOS already supports Ollama as a provider.
- **LM Studio** exposes an OpenAI-compatible local server; the Cognition app's Stage-2 polish providers already include `openai_compat`, LM Studio and Ollama (`examples/nvoos-dictate`).
- Model choice is hardware-bound (CPU RAM / GPU VRAM). The research pass does not pin a specific model; Phase B0 records the team's pit-laptop baseline and Phase B2 picks a default that fits it. Tool-only mode (no LLM) always works.

### 8.4 Cognition companion app (`examples/nvoos-dictate`)

From the repository's companion-app documentation (skill `mcp-ai-wpoos-dictation-app`):

- Tauri v2 + Rust desktop app; **local-first** speech engines (`parakeet`, `whisper`, `fastconformer`, `moonshine`, `silero-vad`); Stage-2 polish providers (`openai_compat`, `nvoos`, LM Studio, Ollama); camera detection + VLM relabeling; screen/document OCR (pdfium-render, DeepSeek-OCR); a CDP browser agent; test/clippy gates.

**Fit for the pit:** offline dictation of debriefs, OCR of Driver Station / AdvantageScope screenshots, camera capture of mechanism state, and document processing — all without sending student data to a cloud provider. Integration in B3 is a capture workflow (export/file-drop), not a robot link.

### 8.5 MCP bridge for coding agents

The repository already ships MCP surfaces (bridge/gateway/packages) that let coding agents call a site's assistant and tools. Lesson 10 and Robot Companion use that existing channel rather than inventing a new one: an agent working in the robot Java repo can fetch lesson criteria, record a code-review checklist result, attach PR/commit evidence and read run diagnostics.

### 8.6 Deterministic telemetry diagnostics — data contract sketch

B0 surveys real exports; B1 builds against synthetic fixtures of the same shapes.

| Input | Status | Notes |
|---|---|---|
| AdvantageScope CSV export | **Primary (B1)** | Tabular columns with timestamps; stable, human-readable |
| AdvantageScope JSON / structured export | **Primary (B1)** | Preserves channel names/types |
| SysId report (text/JSON/CSV) | **Primary (B1)** | Feeds tuning lessons and checkoff evidence |
| Driver Station log export | Secondary (B1) if export shape is stable; otherwise B4 | `.dslog`/`.dsevents` are binary — do not parse binary in PHP without a fixture and a dedicated adapter |
| Simulation/JUnit report | Secondary (B1) | Evidence for simulation lesson |
| Native `.wpilog` | **Gated (B4)** | Binary WPILOG with schema tables; parser or sidecar |
| Live NetworkTables 4 tap | **Gated (B4)** | Separate read-only, time-boxed, tether-only NT4 subscriber sidecar that writes a B1-format snapshot file; the plugin never connects to NT; never in-match; conditions in implementation plan Phase B4 and §7.1 |

**B4 live-tap condition summary (gated).** If the gated NT4 tap is ever enabled, a separate local sidecar subscribes to allowlisted topics for a bounded window on the pit laptop over a wired tether (robot DISABLED), writes a B1-format snapshot, and the operator imports that snapshot through the existing `robotics_import_run_data` tool. The WordPress plugin never opens a NetworkTables connection, the sidecar has no publisher/entry/RPC code paths, and nothing about the tap is reachable from a match workflow. Full gate conditions, rule anchors and acceptance tests: implementation plan Phase B4.

Candidate deterministic metrics (computed only when the required channels exist; every metric reports `available: true|false` and a coverage flag):

| Metric | Inputs | Definition |
|---|---|---|
| `sample_count`, `duration_s` | timestamp channel | Count and span; 0-safe |
| `voltage_min_v`, `voltage_p05_v`, `dips_below_threshold_count` | voltage channel | Threshold from settings (default configurable; no hardcoded rule claim) |
| `loop_time_p95_ms`, `loop_time_p99_ms`, `loop_overrun_count` | loop timing channel(s) | Overrun threshold from settings |
| `can_utilization_mean_pct`, `can_utilization_max_pct` | CAN util channel | Only if present |
| `motor_current_max_a[]` | per-motor current channels | Compare to configured stator limits from a settings map (lesson 2 tie-in) |
| `anomaly_list[]` | derived | Deterministic rules over the above: dips, overruns, CAN peaks, exceeds-limit, missing channels |
| `coverage` | schema/channels | Present vs expected channels declared by the import schema |

**Implication.** Robot Companion is a first-class, small, testable feature of the same toolkit (new `mcp_ai_rt_run` CPT, parser adapters, five tools) with a strict boundary: exported data in, deterministic numbers out, LLM narrative optional and never authoritative.

---

## 9. D-Bug 3316 Controls syllabus → curriculum seed mapping

Sources for references: WPILib docs, AdvantageKit docs, FIRST Programming 101, FRC 971. Competency codes and criteria are proposal vocabulary (to be frozen in Phase 0).

| # | Lesson | Core topics | Reference anchors | Competency | Suggested rubric criteria |
|---|---|---|---|---|---|
| 0 | Intro to control subteam | What controls does, robot architecture, workflow, safety | FIRST Team Management / Mentor Guide | `CTRL-00` | Explain the control loop and subteam role; set up GitHub/WPILib tooling; short intro quiz |
| 1 | Git & GitHub, WPILib, motors & sensors, Driver Station | Git/branch/PR flow, WPILib project structure, motor/sensor APIs, encoder/digital input/hall effect, DS error stack | FIRST Programming 101; WPILib docs; 971 lessons 01–02 | `CTRL-01` | Branch + PR with a sim-tested change; identify a DS error from the stack; explain one sensor |
| 2 | Control I | Duty Cycle, Voltage, TorqueCurrent; supply vs stator current; motor config/Phoenix Tuner X; units | WPILib motor/control docs; vendor Tuner X docs; WPILib units | `CTRL-02` | Configure a simulated motor with current limits; use unit-safe constants; explain supply vs stator |
| 3 | Control II | Open vs closed loop; bang-bang; PID; feedforward; motion profiling; SysId | WPILib tuning tutorials; SysId; feedforward docs | `CTRL-03` | SysId fit or tuning report; sim plot showing reduced error; explain the feedforward model |
| 4 | Commands | Scheduler, command classes, decorators, wrappers, joystick bindings, triggers, debounce, deadband | WPILib command-based docs | `CTRL-04` | Sim command sequence; trigger/binding wiring; debounce/deadband choice justified |
| 5 | Logging | AdvantageKit, AdvantageScope, Elastic, logged commands | AdvantageKit docs; AdvantageScope/Team 6328 tools | `CTRL-05` | Log a subsystem via AdvantageKit; open the log in AdvantageScope; identify a value |
| 6 | Swerve | Kinematics, chassis speeds, IMU, odometry, field vs robot relative | WPILib swerve docs; 971 lesson 05 | `CTRL-06` | Sim swerve with odometry; explain field vs robot relative; demonstrate IMU reset |
| 7 | Vision | AprilTags, object detection, PhotonVision, pipelines, calibration, pose estimator/alignment, multi-tag, Kalman filter, std dev | WPILib vision docs; PhotonVision docs; RoboLancers 321 / 971 curricula | `CTRL-07` | Camera calibration or recorded tag pipeline; explain pose std-dev/Kalman filtering; multi-tag alignment plan |
| 8 | Simulation | MapleSim, WPILib simulation | WPILib simulation + unit testing docs | `CTRL-08` | Passing simulation test with JUnit 5; reproduce a mechanism behaviour |
| 9 | Autonomous | Config, PathPlanner, named commands, auto factory, on-the-fly autonomous | WPILib autonomous docs; PathPlanner docs; 971 lesson 06 | `CTRL-09` | Autonomous path in sim with named commands; explain auto factory vs on-the-fly |
| 10 | AI coding agents | Coding agents, context, review discipline, safe workflow | FIRST Programming 101; 971 training expectations | `CTRL-10` | Reviewed PR with tests; documented AI-assisted workflow; reflection on risks |

---

## 10. NV oOS repository inventory and gap analysis

### 10.1 Existing surfaces (verified)

| Surface | Location | Verified detail |
|---|---|---|
| Tool-class toolkit exemplar | `addons/pro/includes/tools/food-beverage/` + `addons/pro/includes/admin/class-wp-mcp-ai-fnb-settings-page.php` | `init.php` settings-defaults filter + enable gate; settings page subclass under `nvoos-pro-dashboard`; `WP_MCP_AI_Fnb_Settings`; `enable_fnb_toolkit` |
| Pro Module Registry | `addons/pro/includes/class-wp-mcp-ai-pro-module-registry.php` | `$conditional_toolkits` derives `enable_<slug>_toolkit`; `$dir_map` maps slug → directory; standard loader requires `tools/<dir>/init.php` |
| Central tool map | `addons/pro/mcp-ai-wpoos-pro.php` (`wp_mcp_ai_pro_register_tools`) | Gated blocks such as `if ( ! empty( $settings['enable_fnb_toolkit'] ) ) { $pro_tools = array_merge( $pro_tools, $map ); }` |
| Tools admin section | `includes/admin/sections/class-wp-mcp-ai-section-tools.php` | Field definition + `features` subtab group list + `get_toolkit_memory_requirements()` + JS selector list in `render_features_footer()` |
| Pro settings status map | `includes/admin/class-wp-mcp-ai-pro-settings.php` | Label map in `get_individual_toolkit_status()` + details block in `get_toolkit_details()` |
| WP-CLI toolkit map | `addons/pro/includes/cli/class-wp-mcp-ai-pro-toolkit-settings-map.php` | Single `TOOLKITS` constant shared by `wp mcp-ai toolkit` and `wp mcp-ai pro status` (the CLI status command reads the same map) |
| Schedule presets | `addons/pro/includes/class-wp-mcp-ai-pro-schedule-presets.php` | `get_presets()` merges per-toolkit methods; presets carry `toolkit`, `schedule_type`, `schedule`, `schedule_data` |
| Workflow presets | `addons/pro/includes/class-wp-mcp-ai-pro-workflow-presets.php` | `get_presets()` merges per-toolkit methods; presets require `name, description, category, icon, tags, nodes, edges` |
| Schedule Anything manager | `addons/schedule-anything-platform/includes/class-sa-toolkit-manager.php` | `TOOLKIT_FLAGS` + `TOOLKIT_ORDER` (optional surface) |
| Quiz Management | `addons/pro/includes/tools/quiz-management/` | Enabled by **`enable_quiz_system`** (verified in `init.php`; the README's `enable_quiz_management` is stale). Tools `create_quiz`, `get_quiz`, `list_quizzes`, `submit_quiz_answer`, `grade_quiz`, `get_quiz_analytics`, `get_quiz_results`, `get_quiz_submissions`, `research_quiz_topic`; CPT `mcp_ai_quiz` |
| ECA Management | `addons/pro/includes/tools/eca-management/` | `enable_eca_management`; CPT `mcp_ai_student`; attendance/analytics/reports/sync tools; Classroom/iSAMS/SOCS sync |
| Project Management | `addons/pro/includes/tools/project-management/` | `enable_project_management`; tasks/projects/sprints/templates/PARA |
| Calendar/Google | `addons/pro/includes/tools/calendar-booking/`, `google-workspace/` | availability, appointments, events; Google Calendar list/check/create/delete |
| Document Generation | `addons/pro/includes/tools/document-generation/` | PDF/Word/Excel, OCR, docs hub |
| OKF | `includes/okf/` + `includes/tools/okf/` | parser/reader/writer; `okf_search`, `okf_browse`, `okf_read_concept`, `okf_write_concept`, `okf_traverse`, `okf_validate_bundle`; `skill-knowledge` is protected/generated |
| Paper Store | `addons/pro/includes/tools/paper-store/` | collection records import/export/search |
| Manifest console families | `addons/pro/includes/toolkits/manifests/*.json` | `analytics`, `crm`, `commerce`, `project-management`, … (data-only screens/entities; separate from tool-class toolkits) |
| Cognition | `examples/nvoos-dictate` | Tauri v2 + Rust; local engines; LM Studio/Ollama Stage-2 polish; OCR/vision; CDP browser agent |
| MCP bridge/gateway | `bin/mcp-bridge.js`, `packages/nvoos-acp`, `addons/mcp-gateway` | stdio/HTTP bridges; agent access to site tools |
| Capability flags | `lib/core/src/Domain/Service/Safety/ToolCapabilityFlagCatalogue.php` | Vocabulary includes `pro`, `read-only`, `write`, `database-read`, `database-write`, `local-only`, `idempotent`, `cacheable`, `requires-capability`, `state-changing`, `reversible`, `destructive`, `pii-data`, `requires-consent`; catalog generated from literal tool flags |
| CPT key limit | WordPress | Post type names are limited to 20 characters → `mcp_ai_rt_*` |

### 10.2 Settings key naming verified

| Feature | Actual key | Note |
|---|---|---|
| Quiz | `enable_quiz_system` | Use this in `robotics_generate_lesson_quiz` detection |
| ECA | `enable_eca_management` | Optional roster integration only |
| Project management | `enable_project_management` | Optional workflow task creation |
| Document generation | `enable_document_generation_toolkit` | Optional PDF drafts |
| F&B (pattern reference) | `enable_fnb_toolkit` | Derived from module registry slug `fnb` |
| **Robotics Training (proposed)** | `enable_robotics_training_toolkit` | Derived from module registry slug `robotics_training`; directory `robotics-training` |

### 10.3 Gap analysis

| Capability needed | Existing | Gap the toolkit fills |
|---|---|---|
| Programme/season + timezones | none | `mcp_ai_rt_program` |
| Track/lesson with objectives, prerequisites, rubric, standards tokens | OKF/Paper Store hold documents only | `mcp_ai_rt_track`, `mcp_ai_rt_lesson` + JSON import |
| Trainee with consent state (minimal PII) | ECA `mcp_ai_student` is school-oriented and PII-heavy | `mcp_ai_rt_trainee` with consent fields; optional ECA handle-only import later |
| Lesson × trainee sign-off with rubric + evidence + attempt | none | `mcp_ai_rt_checkoff` + `robotics_record_checkoff` |
| Deterministic progress / next lesson / competency coverage | none | Progress service + `robotics_get_trainee_progress`, `robotics_suggest_next_task`, `robotics_get_curriculum_coverage` |
| Sessions with dual-timezone display + attendance | Calendar has events, not trainee attendance tied to lessons | `mcp_ai_rt_session` + `robotics_schedule_session` / `robotics_list_sessions` / `robotics_mark_attendance` |
| Code review rubric record | none | `mcp_ai_rt_review` + `robotics_record_code_review` |
| Quiz generation from a lesson | Quiz engine exists, no lesson link | `robotics_generate_lesson_quiz` delegating to Quiz Management |
| Progress report / certificate | Document Generation exists, no domain data | `robotics_generate_progress_report`, `robotics_issue_certificate` |
| Exported-run diagnostics / pit assistance | none | Robot Companion: `mcp_ai_rt_run`, parser adapters, `robotics_import_run_data` / `robotics_list_runs` / `robotics_summarize_run` / `robotics_compare_runs` / `robotics_pit_report` |
| Pit knowledge retrieval | OKF engine exists, no robotics bundle/blueprint | Robot Companion OKF bundle `robotics-companion` + `robotics-companion-pit-assistant` blueprint (Ollama default) |
| Pit debrief/OCR capture | Cognition exists, no run/session import path | Robot Companion B3 capture workflow |

---

## 11. Implications and design recommendations

1. **A thin domain toolkit is the right shape.** The repo already has four of the six subsystems a training product needs (quiz, students, calendar, documents). The missing loop is curriculum → trainee → rubric checkoff → deterministic progress → next task; build exactly that.
2. **Seed the 11-lesson controls sequence as data.** It gives the pilot day-one value and makes the curriculum testable (oracle graph, cycle rejection, coverage matrix).
3. **Put consent at the centre of the trainee model.** Default-on gate, minimal fields, drafts-only reporting, audit entries — aligned with FIRST mentor data-privacy guidance.
4. **Keep numbers deterministic.** Progress, attendance and telemetry metrics are pure functions; LLMs only narrate tool output. This is also what makes the toolkit testable with fixtures.
5. **Treat the robot as off-limits for writes.** Robot Companion is exported logs in → deterministic diagnostics + optional local-model narrative out. No roboRIO code, no NT writes, no in-match dependency (2026 Game Manual anchors in §7.1; gated B4 tap conditions in the implementation plan).
6. **Local-first pit deployment.** Ollama/LM Studio are already supported surfaces; Cognition already runs offline engines and LM Studio/Ollama polish. Reuse them.
7. **AI-agent discipline is part of the curriculum.** FRC 971's explicit expectation and FIRST Programming 101's testing emphasis both point to "reviewed PR + tests" as the lesson 10 evidence, not agent output volume.
8. **Verify registration surfaces against the repo, not the skill text.** The toolkit-creation skill's CLI surface has moved to the shared `WP_MCP_AI_Pro_Toolkit_Settings_Map::TOOLKITS`; the Tools section's JS toggle selector list also needs the new key.

---

## 12. Source list

All URLs accessed 2026-12-16.

**FIRST**
- FRC Team Management Resources — <https://www.firstinspires.org/resources/library/frc/team-management-resources>
- FRC Technical Resources — <https://www.firstinspires.org/resources/library/frc/technical-resources>
- Programming 101 (rev. Sep 2025) — <https://www.firstinspires.org/hubfs/web/program/frc/resources/programming-101.pdf?hsLang=en> · <https://www.firstinspires.org/sites/default/files/uploads/resource_library/frc/team-resources/tca/tca-programming.pdf>
- FRC Mentor Guide — <https://www.firstinspires.org/sites/default/files/uploads/resource_library/frc/team-resources/frc_mentor_guide.pdf>
- Effective Mentoring — <https://info.firstinspires.org/hubfs/web/program/frc/resources/effective_mentoring.pdf>
- Coach & Mentor Checklist — <https://www.firstinspires.org/resources/library/coach-mentor-checklist>
- FRC Work-Based Learning Toolkit — <https://www.firstinspires.org/hubfs/Education_Resources/WorforceDevelopment/FRC-Work-Based-Learning-Toolkit3-27.pdf?hsLang=en>
- 2026 FRC Game Manual — REBUILT presented by Haas, Version TU22 (final) — <https://firstfrc.blob.core.windows.net/frc2026/Manual/2026GameManual.pdf> · HTML — <https://firstfrc.blob.core.windows.net/frc2026/Manual/HTML/2026GameManual.htm>
- 2026 FRC Team Updates (combined; Team Update 22 is final, 2026-04-21) — <https://firstfrc.blob.core.windows.net/frc2026/Manual/TeamUpdates/REBUILT_TeamUpdate-Combined.pdf>
- FRC Season Materials index — <https://www.firstinspires.org/resources/library/frc/season-materials>

**Team curricula**
- FRC 971 `training-2026` — <https://github.com/frc971/training-2026>
- RoboLancers 321 `FRC-Programming-training` — <https://github.com/RoboLancers/FRC-Programming-training>
- FRC 2713 `software_training` — <https://github.com/FRC2713/software_training>
- `frc-emotion/curriculum` — <https://github.com/frc-emotion/curriculum>
- `HighlanderRobotics/Highlanders-Training` — <https://github.com/HighlanderRobotics/Highlanders-Training>
- `randomstring/FRC-Programming-Curriculum` — <https://github.com/randomstring/FRC-Programming-Curriculum>
- `czbeatty/FRC-Romi-Programming-Course` — <https://github.com/czbeatty/FRC-Romi-Programming-Course>

**WPILib / robotics tooling**
- WPILib docs — <https://docs.wpilib.org/en/stable/>
- NetworkTables intro (publish/subscribe, robot-as-server, retained/persistent topics) — <https://docs.wpilib.org/en/stable/docs/software/networktables/networktables-intro.html>
- Creating a NetworkTables client-side program (startClient4, subscribers) — <https://docs.wpilib.org/en/stable/docs/software/networktables/client-side-program.html>
- Controls tuning tutorial intro — <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tutorial-intro.html>
- Tuning a vertical arm — <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tuning-vertical-arm.html>
- System Identification — <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/system-identification/introduction.html>
- Feedforward — <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/controllers/feedforward.html>
- Unit testing — <https://docs.wpilib.org/en/stable/docs/software/wpilib-tools/robot-simulation/unit-testing.html>
- AdvantageKit — <https://docs.advantagekit.org/getting-started/what-is-advantagekit/>
- AdvantageScope docs — <https://docs.advantagescope.org/>
- Team 6328 Software Tools — <https://www.littletonrobotics.org/software/>
- Team 2052 Style and Best Practices Guide — <http://www.team2052.com/wiki/Programming/Style_and_Best_Practices_Guide/>
- Chief Delphi — Static analysis for FRC code — <https://www.chiefdelphi.com/t/static-analysis-for-frc-code/448775>
- PhotonVision docs — <https://docs.photonvision.org/>
- PathPlanner docs — <https://pathplanner.dev/>
- Ollama — <https://ollama.com/>

**Standards / adjacency**
- ISO 10218-1:2025 — <https://www.iso.org/standard/73933.html>
- Robotics safety overview (ISO 10218 / ISO/TS 15066) — <https://www.sciencedirect.com/science/article/pii/S2590123026015203>

**Internal references**
- Proposal 062 F&B toolkit (registration/pattern exemplar) — `docs/project/proposals/062-food-beverage-management-pro-toolkit-proposal.md`
- Proposal 046 Google Classroom ↔ ECA — `docs/project/proposals/046-google-classroom-eca-integration.md`
- Cognition app — `examples/nvoos-dictate/`
- OKF engine — `includes/okf/`
- Toolkit creation skill — `.agents/skills/mcp-ai-wpoos-toolkit-creation/SKILL.md`

---

## 13. Open research questions carried into Phase 0 / B0

| # | Question | Where resolved |
|---|---|---|
| R-1 | Exact export shape of AdvantageScope CSV and JSON in the team's installed version | B0 (sample export + fixture) |
| R-2 | Which channels the D-Bug/ LionLanka robot logs actually contain (loop timing, CAN util, per-motor current) | B0 (real anonymised export) |
| R-3 | Whether Driver Station `.dslog`/`.dsevents` export is stable enough for a pure-PHP adapter or belongs in B4 | B0 |
| R-4 | Pit-laptop hardware baseline and a fitting Ollama model/quant | B0 → B2 |
| R-5 | What Cognition already exports for transcripts/OCR, and whether B3 needs an importer | B3 (spike in B0) |
| R-6 | Current FIRST/FRC documentation URLs for standards tokens (some pages move yearly) | Phase 0 seed review |
| R-7 | Whether the team wants an OKF bundle per programme or one shared `robotics-training` bundle | Phase 0 (recommend one shared bundle with programme subtrees) |
