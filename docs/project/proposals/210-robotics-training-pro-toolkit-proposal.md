# Proposal 210 — Robotics Training Pro Toolkit: Team Academy + Robot Companion

**Status:** 📋 PROPOSED (2026-12-16) — documentation only; no code started
**Date:** 2026-12-16
**Estimated effort:** 17–27 dev-days across two first-class features — **Feature A: Team Academy** (curriculum/competency/checkoff toolkit, 11–17 d) + **Feature B: Robot Companion** (pit/robot-runtime assistance, 6–10 d; Phase B4 gated). A 2-week content pilot using existing tools runs alongside Feature A Phase 0 at near-zero build cost.
**Priority:** MEDIUM–HIGH — education/community vertical with a concrete pilot (FRC LionLanka × Team 3316 D-Bug), plus **Robot Companion**, a first-class feature that makes the plugin useful *while the robot is built, tuned and run*, not only for training records.
**Scope:** **Team Academy** — curriculum, competency, checkoff, session and reporting toolkit. **Robot Companion** — off-robot, human-in-the-loop assistance for the running robot: local-model pit assistant (Ollama/LM Studio), deterministic log/telemetry diagnostics, Cognition capture, robot-code assistant via MCP. The plugin never runs on the roboRIO and is never on the robot control path.
**Author:** NV oOS coding agent (Zed)
**Relates to:** 046 (Google Classroom ↔ ECA) · 062 (Food & Beverage — the worked tool-class toolkit pattern) · 078 (open-format ingestion) · 090-B (manifest-driven console families) · 149 (Laravel admin parity) · 174 (polyglot boundary)
**Skills:** `mcp-ai-wpoos-toolkit-creation` · `mcp-ai-wpoos-toolkit-audit` · `mcp-ai-wpoos-test-suite` · `design-pro-workflow-builder` · `design-pro-schedule-manager` · `wp-security-audit` · `wp-plugin-lifecycle`
**Research ledger:** [`210-robotics-training-pro-toolkit-research.md`](./210-robotics-training-pro-toolkit-research.md)
**Implementation plan:** [`210-robotics-training-pro-toolkit-implementation-plan.md`](./210-robotics-training-pro-toolkit-implementation-plan.md)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **A tool-class Pro toolkit, not a manifest-driven console family.** Folder `addons/pro/includes/tools/robotics-training/`, registry slug `robotics_training`, toggle `enable_robotics_training_toolkit` (default `false`). | The toolkit owns domain logic (prerequisite graph, checkoff gating, deterministic progress) that a data-only manifest cannot express. A console-family manifest can be added later if a dashboard surface is wanted; the two surfaces are independent. |
| D-2 | **Integration-first: the toolkit is a curriculum + competency + checkoff layer, not an LMS.** It owns programs, tracks, lessons, trainees (minimal), sessions, checkoffs and reviews. It delegates quizzes to **Quiz Management**, documents/PDF to **Document Generation**, calendar events to **Calendar Booking / Google Workspace**, knowledge content to **OKF/Paper Store**, optional roster import to **ECA Management**, and task plans to **Project Management**. | No duplicate quiz engine, student SIS, calendar store or document renderer. Every delegation is optional and returns an actionable `WP_Error` when the host surface is disabled. |
| D-3 | **The seed curriculum is versioned data, not PHP.** A bundled JSON catalog describes the 11-lesson FRC controls sequence (0–10) with objectives, prerequisites, tasks, rubric criteria, competencies and standards tokens; `robotics_import_curriculum` upserts by slug (`dry_run` supported). | Teams can start from the D-Bug 3316 sequence and edit it in WordPress. The bundled seed omits instructor names, contact details and any personal data; team-specific metadata is entered by the org. |
| D-4 | **Safeguarding by default.** Most FRC participants are minors. Guardian consent is recorded on the trainee record; when `consent_required` is on (default) checkoff sign-off and attendance marking are blocked with `robotics_consent_required`. The trainee record stores a handle/display name and an optional WP user ID — no email, phone, address or date of birth. Reports and certificates are generated as drafts/attachments and are never auto-sent to students. | Consent-gated data flow, minimal PII footprint, no outbound messaging to minors. A future SMS/email channel is a separate, consent-gated feature. |
| D-5 | **Deterministic progress, AI narration only.** All completion percentages, next-lesson recommendations and attendance rates come from a pure progress service with declared denominators. Assistants may narrate or summarise a report, but they may not produce or override the numbers. | Same input records always yield the same report. Testable with fixtures; no denominator gaps (the audit lesson from Pro toolkit builds). |
| D-6 | **Timezone-correct scheduling.** Sessions store UTC instants (`_rt_session_start_utc`, `_rt_session_end_utc`) plus the organiser IANA timezone; read tools render in the requester's timezone (the pilot spans `Asia/Jerusalem` and `Asia/Colombo`, 3.5 h apart in winter, 2.5 h in summer). Google Calendar sync is an optional delegation, never the source of truth. | Training slots survive DST changes and dual-continent mentors. |
| D-7 | **Explicit capability model and literal capability flags on every tool.** Mentor write tools require `edit_posts`; read-only mentor views require `read` with an ownership check for self-service (`robotics_get_my_progress` resolves the trainee from the current WP user and is gated by `allow_self_service_progress`); the settings page requires `manage_options`. Every tool declares its own literal `get_capability_flags()` array. | No inherited flags (the read-only profile guard silently denies tools that inherit flags). Student self-service cannot enumerate other trainees. |
| D-8 | **No new external dependency and no network requirement in the MVP.** Everything works on a stock WordPress + Pro install; GitHub/Calendar/Quiz/OKF integrations are optional and detected at runtime. | Works in the pilot environment (WordPress + Pro) without Google credentials. Evidence URLs are validated against an allowlist and never fetched by default. |
| D-9 | **Naming.** Tools `robotics_*` (`WP_MCP_AI_Tool_Robotics_*`), CPTs `mcp_ai_rt_*` (the 20-character WordPress post-type limit rules out `mcp_ai_robotics_*`), meta `_rt_*`, option `wp_mcp_ai_robotics_training_settings`, page slug `wp-mcp-ai-robotics-training`. | Consistent with F&B (`fnb_*`) and avoids collisions with ECA's `mcp_ai_student` and Quiz's `mcp_ai_quiz`. |
| D-10 | **Phased delivery with a pilot gate.** Phase 0 runs a 2-week content pilot using existing tools only (OKF bundle + Quiz + Project + Calendar). Phases 1–2 deliver the core curriculum/checkoff loop; Phases 3–4 add sessions, reviews, reports and integrations behind the same toggle; Phase 5 is hardening and release. | The pilot validates the data shape before the build and produces reusable content. MVP value ships at Phase 2. |
| D-11 | **Two first-class features, one toolkit.** **Feature A — Team Academy** (curriculum/competency/checkoff/sessions/reports). **Feature B — Robot Companion** (off-robot runtime assistance: run diagnostics, pit assistant, knowledge bundle, Cognition capture, coding-agent helpers). Both are registered under `enable_robotics_training_toolkit`; Robot Companion has its own first-class feature toggle `enable_robot_companion` (default `true`) plus its own settings section, five tools, run CPT, presets, assistant blueprint and OKF bundle. | Robot Companion can be shipped, demoed, documented and disabled independently — a real feature, not an appendix — without doubling the toolkit registration surface. |
| D-12 | **Never on the robot control path.** The plugin does not run on the roboRIO, does not write to NetworkTables or actuators, and is not used during a match. Robot Companion is build-season, pit and after-action only — read-only and advisory (human decides). | Safety and FRC-rules compliance (2026 Game Manual R701/R706/R707/R901–R905, G402/G422, E301–E303 — see research §7.1); LLM output can never move a mechanism. |
| D-13 | **Local-first pit assistant.** Ollama (and LM Studio's OpenAI-compatible endpoint) through the existing provider layer; no outbound internet required. Cloud providers remain optional. | Works in venues with no usable Wi-Fi; reuses the provider layer and Cognition's existing LM Studio/Ollama Stage-2 polish. |
| D-14 | **Deterministic telemetry diagnostics; LLM narrates only.** B1 ingests **exported** AdvantageScope CSV/JSON, SysId reports and exported Driver Station logs; metrics are pure PHP with declared denominators, units and coverage flags. Native `.wpilog` parsing and a live read-only NT4 tap are Phase B4, gated on demand and a rules review. | Numbers cannot be hallucinated; binary/live integration is not a first-cut risk. |
| D-15 | **Cognition is the pit capture device.** `examples/nvoos-dictate` supplies offline dictation, OCR and vision; transcripts and OCR text land in run/session notes (manual/file-drop first; a tiny importer only if B0 shows it is needed). | Reuses an existing companion app instead of building a new capture UI. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | Toolkit label: **Robotics Training Toolkit** (covers FRC, FTC, VEX, school robotics) or **FRC Team Academy**? | **Robotics Training Toolkit** — the records are sport-agnostic; the FRC controls seed is content, not the product identity. | Phase 0 |
| OQ-2 | Ship the D-Bug 3316 Controls syllabus sequence as the bundled seed? | Ship a clean 11-lesson controls sequence aligned to the D-Bug outline (lessons 0–10), with no instructor names or personal contact details; the team adds mentor names in its own program record. | Phase 0 |
| OQ-3 | Is the guardian-consent gate on by default? | **Yes** (`consent_required = true`). Adult-only or mentor-track programs can turn it off per site. | Phase 2 |
| OQ-4 | Student self-service login in the MVP? | Phase 2: `robotics_get_my_progress` read-only for a WP user linked to a trainee record, behind `allow_self_service_progress` (default `false`). Start mentor-driven. | Phase 2 |
| OQ-5 | Quiz generation coupling | Optional runtime delegation to Quiz Management (`enable_quiz_system` + `mcp_ai_quiz` CPT); primary path is manual quiz creation or `create_quiz` from an assistant. Return `robotics_quiz_system_disabled` when unavailable. | Phase 4 |
| OQ-6 | ECA roster import | Defer to Phase 4 as a one-way, handle-only import (no grades, no contacts, no medical data). The trainee CPT remains the robotics source of truth. | Phase 4 |
| OQ-7 | Certificates | Phase 4: generate an HTML/Markdown certificate and, when Document Generation is enabled, a PDF draft. Never auto-send. | Phase 4 |
| OQ-8 | Add a console-family manifest (dashboard cards, record CRUD screens) after MVP? | Defer. Revisit only if teams want a shared Laravel/SPA console surface; track as follow-up. | Post-Phase 5 |
| OQ-9 | Telemetry input format for B1: exported CSV/JSON first, native `.wpilog` later? | **Yes** — start with AdvantageScope CSV/JSON exports and SysId reports (stable, documented); native `.wpilog` or a live NT4 tap is Phase B4, gated. | B0 |
| OQ-10 | Where does the pit assistant run: the WordPress site assistant using Ollama on the same box, or a local-only assistant on the pit laptop? | Site assistant with an Ollama provider on the pit laptop (or a local Pro install); cloud optional. | B2 |
| OQ-11 | Cognition capture path: manual paste/file drop vs a small importer? | Verify what Cognition already exports in B0; build a tiny importer only if the manual path is too slow. | B3 |
| OQ-12 | Should Robot Companion include match scouting/strategy notes? | No — run/pit diagnostics and debrief capture only for now. | — |

---

## 1. Executive Summary

FRC software subteams teach a dense, practical curriculum — Git and WPILib fundamentals, motor control and system identification, command-based architecture, logging, swerve kinematics, vision/pose estimation, simulation, autonomous and (now) AI coding agents. Teams run this training as a mix of slide decks, Google Docs, a shared repo of lesson directories, chat threads and one-to-one mentor checkoffs. The content usually exists; **the progress record does not.** Nobody can answer, at a glance, which trainee has passed which competency, who has guardian consent on file, what evidence backs a sign-off, or which lesson is the next unblocked one.

The pilot context is concrete: the owner's son is joining **FRC LionLanka** (Sri Lanka's first FRC team) and the owner has arranged software training with **FRC Team 3316 D-Bug** (Tel Aviv, Israel). The D-Bug syllabus is an eleven-part controls curriculum:

| # | Lesson | Instructor (pilot syllabus) |
|---|---|---|
| 0 | Intro to control — what the subteam is about | Gil Levy |
| 1 | Git & GitHub, WPILib structure, motors & sensors, Driver Station error stack | Michael Krispin Ben-Dov |
| 2 | Control I — motors, control modes (Duty Cycle, Voltage, TorqueCurrent), supply/stator current, Phoenix Tuner X, units | Gil Levy |
| 3 | Control II — open vs closed loop, bang-bang, PID, feedforward, motion profiling, SysId | Gil Levy |
| 4 | Commands — scheduler, command classes, decorators, wrappers, joystick bindings, triggers, debounce, deadband | Tzuf Barzilay |
| 5 | Logging — AdvantageKit, AdvantageScope, Elastic, logged commands | amir.im.ayin@gmail.com |
| 6 | Swerve — kinematics, chassis speeds, IMU, odometry, field vs robot relative | Gil Levy, Tzuf Barzilay |
| 7 | Vision — AprilTags, object detection, PhotonVision, pipelines, calibration, pose estimator/alignment, multi-tag, Kalman filter, standard deviation | Tzuf Barzilay |
| 8 | Simulation — MapleSim, WPILib simulation | amir.im.ayin@gmail.com |
| 9 | Autonomous — config, PathPlanner, named commands, auto factory, on-the-fly autonomous | Michael Krispin Ben-Dov |
| 10 | AI coding agents | Michael Krispin Ben-Dov |

**Recommendation: build a Pro toolkit — the Robotics Training Toolkit — as a thin, integration-first curriculum and competency layer**, not an LMS and not a console dashboard. It models seven core records (`program`, `track`, `lesson`, `trainee`, `session`, `checkoff`, `review`); **Feature A (Team Academy)** exposes **19 MCP tools** (`robotics_*`) for importing curricula, enrolling trainees (with a consent gate), assigning lessons, recording rubric-based checkoffs with evidence, computing deterministic progress and next-task suggestions, scheduling multi-timezone sessions, marking attendance, recording code reviews, and generating progress reports, quizzes and certificates through the existing Pro surfaces (Quiz Management, Document Generation, Calendar/Google Workspace, OKF, Project Management, ECA). **Feature B (Robot Companion)** adds a run record (`mcp_ai_rt_run`) and **five Robot Companion tools** for imported-log diagnostics, run comparison and pit reporting — **24 tools in total**.

The design is grounded in published FRC practice (research ledger): FIRST's own **Programming 101** (rev. Sep 2025) and Team Management / Mentor Ready resources; mature team curricula (FRC 971, RoboLancers 321, FRC 2713, frc-emotion, Highlanders, Romi course); WPILib's controls tuning tutorials and **System Identification**; **AdvantageKit/AdvantageScope** logging and replay; Team 2052's style guide; and Team 6328's tooling page (including **AdvantageTrack**, a student/mentor attendance system — precedent that teams already build tracking tools). Industry-adjacent safety standards (ISO 10218-1:2025, ISO 12100) and FIRST's youth-protection and mentor data-privacy material map to concrete product choices: consent gate, minimal PII, no auto-messaging to minors, reviewed and evidence-backed sign-offs.

**Robot Companion is a first-class feature, not an appendix.** The plugin cannot run on the roboRIO and must never sit on the control path — FRC robots run WPILib Java/C++ and match rules constrain robot communications. But NV oOS can genuinely help while the robot *runs*, and that capability deserves its own named feature: **Robot Companion** delivers a **pit-side assistant** on local models (Ollama / LM Studio) via the existing provider layer, retrieval over an OKF knowledge bundle (WPILib/AdvantageKit/PhotonVision/PathPlanner/team runbooks), **deterministic diagnostics** over exported AdvantageScope/Driver Station/SysId data, **Cognition** (`examples/nvoos-dictate`) for offline dictation/OCR of pit debriefs and error-stack screenshots, and a **robot-code assistant** for coding agents over the existing MCP bridge. It has its own toggle (`enable_robot_companion`), settings section, five tools, run CPT, assistant blueprint, OKF bundle, workflow/schedule presets and acceptance criteria. Robot Companion is 6–10 dev-days and explicitly read-only/advisory: no actuation, no writes to NetworkTables, no in-match dependence.

**What ships when:** **Team Academy** — Phase 0 (1–2 days) formalises the seed curriculum JSON and runs a content pilot on existing tools; Phase 1–2 (4–6 days) deliver the registered toolkit, records, imports, consent, checkoffs and deterministic progress; Phase 3–4 (4–6 days) add sessions/attendance, code review, reports, quiz delegation and certificates; Phase 5 (2–3 days) is hardening, tests, docs and release. **Robot Companion** — B0 (1 d) surveys export formats and local-model hardware; B1 (3–4 d) adds run records + deterministic log diagnostics; B2 (1–2 d) adds the OKF pit knowledge bundle, local Ollama pit-assistant blueprint and the Robot Companion settings panel; B3 (1–2 d) documents the Cognition capture path; B4 (gated) is a native `.wpilog` parser or read-only NT4 tap. Suggested first cut: Team Academy Phases 0–2 + Robot Companion B0–B2 = **10–15 dev-days** (B0–B1 alone = 8–12). Combined total **17–27 dev-days**.

---

## 2. Problem Statement

### 2.1 The training content is strong; the record-keeping is not

Across the FRC team-curriculum ecosystem the pattern is consistent: lesson directories in a GitHub repo, a README per lesson, a simulator task and a checkoff with a mentor. FRC 971's `training-2026` repository, for example, pairs weekly lessons with a task/checkoff and a week 7–8 "transition to software member" phase; RoboLancers 321 uses staged hands-on projects with mentor checkoffs; FRC 2713 publishes a lesson site with in-browser Java. What none of these repos provide is a *team-operable system of record*: who is enrolled, who has consent on file, which competency each trainee has signed off, with what evidence, which lesson is unblocked next, and when the next session is in both mentors' and students' timezones.

### 2.2 The pilot runs across two countries and two timezones

Team 3316 D-Bug is in Israel (`Asia/Jerusalem`; UTC+2 in winter, UTC+3 in summer); FRC LionLanka is in Sri Lanka (`Asia/Colombo`; UTC+5:30). The offset is 3.5 hours in December and 2.5 hours in summer. A scheduling record that stores local strings without a timezone will silently drift; the toolkit must store UTC instants and an IANA timezone per session and render in a requester-chosen timezone.

### 2.3 Existing NV oOS toolkits cover pieces, but not this loop

| Capability needed | Existing surface | Gap |
|---|---|---|
| Student/cohort roster and attendance | ECA Management (`mcp_ai_student`, attendance tools, `enable_eca_management`) | School-co-curricular semantics; tied to iSAMS/SOCS/Classroom sync; no competency/checkoff rubric; PII-heavy by design |
| Quizzes and grading | Quiz Management (`mcp_ai_quiz` CPT, `create_quiz`, `grade_quiz`, `enable_quiz_system`) | No linkage to a lesson/prerequisite graph or mentor sign-off |
| Lesson knowledge | OKF (`includes/okf/`, `okf_*` tools) + Paper Store | Stores documents, not trainee progress or sign-off state |
| Tasks and projects | Project Management (`enable_project_management`) | Generic task tracking; no rubric gate or evidence requirement |
| Sessions | Calendar Booking / Google Workspace / Pro Schedules | Scheduling only; no attendance roster tied to a curriculum |
| Reports and PDFs | Document Generation (`enable_document_generation_toolkit`) | No domain data to report on |
| Code review practice | none | No checklist/outcome record linked to a trainee and lesson |

Building the FRC loop inside ECA would force a school-grade student model onto a community team and couple the feature to `enable_eca_management`; building it as an LMS duplicates Quiz, Documents and Calendar. A dedicated, thin toolkit that **composes** these surfaces is the smallest correct shape.

### 2.4 Safeguarding is a product requirement, not a footnote

FIRST's mentor materials (Mentor Guide, Effective Mentoring, Mentor Ready training path) include **Youth Protection Training** and **Data Privacy for Mentors**. Most trainees are minors. Therefore: guardian consent is a first-class field and gate; records hold a handle and optional WP user ID rather than contact details; reports are generated as drafts for a mentor/guardian and are never sent automatically to students; and evidence links are stored as opaque references rather than fetched.

### 2.5 What the pilot wants on day one

The owner wants to run the D-Bug 3316 sessions and track his son's (and future trainees') progress: which lessons are done, which simulator/repo tasks were evidenced (PR, commit, sim log), and what comes next. The toolkit should make that possible on the first day after enabling — hence a bundled 11-lesson seed and a `robotics_import_curriculum` tool.

---

## 3. What the Standards Require (verified summary)

Full citations and notes are in the research ledger. The constraints that shape the design:

| Source / standard | What it establishes | Consequence for the toolkit |
|---|---|---|
| **FIRST Programming 101** (rev. Sep 2025) | Java is FIRST's recommended language; the guide covers programming basics, tooling and recommends **unit tests and simulation** to fight compile/runtime errors. | Checkoff rubrics include an explicit *simulation/test* criterion; lesson metadata carries a `standards` token so FIRST module coverage is visible. |
| **FIRST Team Management Resources** (FRC Guided Experience, Mentor Ready Training Path, Mentor Guide, Effective Mentoring) | Teams are expected to use structured pre-season training paths, mentor onboarding (Youth Protection, Data Privacy, Role of a Mentor) and team organisation best practices. | Programs have a season and status; trainees have roles (`student`/`mentor`); mentor onboarding can be a track; consent gate and minimal PII reflect the data-privacy material. |
| **FRC 971 `training-2026`** | Lesson-per-week pacing with tasks and checkoffs; weeks 7–8 transition into the real robot; explicit expectation to test in sim before review and *not* to depend on AI copy-paste loops. | Prerequisite graph and "next unblocked lesson" logic; a `robot_transition` track; the AI-lesson rubric requires a reviewed PR with tests, not a pasted answer. |
| **RoboLancers 321, FRC 2713, frc-emotion, Highlanders, Romi course** | Staged curricula with hands-on tasks, mentor checkoffs, in-browser/Java/sim paths. | The track/lesson model separates understanding (`explain`), simulation (`sim_task`) and repository (`repo_task`) criteria; quizzes are optional per lesson. |
| **WPILib controls tutorials + System Identification** | Systematic tuning order; feedforward model `V = Ks·sgn(ḋ) + Kv·ḋ + Ka·d̈` (plus `Kg` for elevator, `Kg·cos θ` for arm) and the SysId robot/PC workflow. | Lessons 2–3 carry source URLs to WPILib tutorials/SysId and a rubric item for a tuning/SysId artefact (plot, fitted constants or report). |
| **WPILib Unit Testing** | JUnit 5 / Google Test against simulation hardware classes; tests run by default during builds/deploys. | The simulation lesson's evidence types include a test file or test run reference, not only screenshots. |
| **AdvantageKit / AdvantageScope / Team 6328 tools** | Log all data flowing into robot code; replay in simulation; AdvantageScope views WPILOG/logs with field, joystick, swerve-vector and video sync; AdvantageTrack is a student/mentor attendance system. | Logging lesson aligns to AdvantageKit/AdvantageScope; checkoff evidence supports URLs; sessions + attendance mirror the AdvantageTrack precedent. |
| **Team 2052 style guide; static-analysis discussion** | Naming conventions, formatter (Spotless/google-java-format), Javadoc, units wrapper classes, per-subsystem constants, tested shared libraries; CI/lint/static analysis. | `robotics_record_code_review` uses a reusable checklist (`naming`, `formatting`, `docs`, `units`, `constants`, `tests`, `safety`) attached to the review record. |
| **ISO 10218-1:2025 / ISO 12100 / IEC 62443 (industry-adjacent)** | Safety requirements and risk assessment for industrial robots; industrial cyber-security. Not FRC rules, but the vocabulary informs how we teach current limits, brownout management, e-stops and reviewed deploys. | Lesson metadata may carry safety notes and `standards` tokens; the toolkit never drives hardware — it records training. |
| **FIRST youth protection & mentor data privacy** | Safeguarding and data minimisation expectations for adults working with minors. | Consent gate, minimal PII schema, no auto-messaging, audit trail on sign-offs and consent changes, drafts-only reports. |

---

## 4. Goals and Non-Goals

### Goals

1. **Make the training legible.** One query returns a trainee's status per lesson, competencies earned, attendance, and the next unblocked lesson with a rationale.
2. **Make sign-offs auditable.** Every passed checkoff stores rubric results, evidence references, the mentor, the attempt number and a UTC timestamp.
3. **Make the seed immediate.** Enable the toolkit → import the 11-lesson controls seed → enrol trainees → assign lessons in minutes.
4. **Compose, don't duplicate.** Use Quiz Management, Document Generation, Calendar/Google Workspace, OKF and Project Management where they already solve the problem.
5. **Be safe for minors by default.** Consent gate on, minimal PII, drafts-only reports, no outbound messaging.
6. **Work across timezones.** Dual-timezone session display and UTC storage for an Israel ↔ Sri Lanka pilot.
7. **Stay operator-friendly.** A single `enable_robotics_training_toolkit` toggle, one Pro admin page, three schedule presets and three workflow presets.
8. **Ship Robot Companion as a first-class feature.** Give mentors and students an offline pit assistant on local models, deterministic diagnostics over exported logs/telemetry, a capture path for pit observations via Cognition and an MCP channel for robot-code assistants — with its own toggle, settings, tools, presets and acceptance criteria, and never in the control loop.

### Non-Goals (for this proposal)

- An LMS, gradebook or SCORM player; quizzes remain in Quiz Management.
- School SIS integration, or storing contacts, medical data, birthdates or addresses.
- Running robot code, actuating hardware, writing to the robot/NetworkTables, or sitting on the control path. Reading **exported** logs/telemetry for diagnostics is in scope (Robot Companion); live in-match telemetry, native `.wpilog` parsing and any NT4 tap are gated.
- In-match use or replacing AdvantageScope, the Driver Station, Elastic or Phoenix Tuner X.
- Recruiting/team-management CRM features or finance.
- Automatic email/SMS/WhatsApp delivery to trainees or guardians.
- A Laravel console/manifest surface (deferred; see OQ-8).
- AI grading of code or rubric criteria; AI may narrate a report but never compute or override scores.

---

## 5. Proposed Solution

### 5.1 Shape

```mermaid
flowchart TD
    A[robotics_* MCP tools] --> B[Curriculum Service]
    A --> C[Progress Service]
    A --> D[Session Service]
    A --> E[Review Service]
    B --> F[(mcp_ai_rt_* CPTs)]
    C --> F
    D --> F
    E --> F
    B -. optional .-> G[Quiz Management]
    C -. optional .-> H[OKF / Paper Store]
    D -. optional .-> I[Calendar / Google Workspace]
    C -. optional .-> J[Document Generation]
    F -. optional .-> K[Project Management]
    F -. optional .-> L[ECA roster]
```

- **Tool-class Pro toolkit** under `addons/pro/includes/tools/robotics-training/`, enabled by `enable_robotics_training_toolkit`.
- **Services** are plain PHP classes with no WordPress REST surface of their own; tools are thin (sanitise → service → canonical envelope). No new REST controller is required for the MVP.
- **Storage** is WordPress CPTs with meta (no custom tables), so the toolkit installs with no migration, works on multisite per-site, and is trivially exportable. A future manifest console family can read the same CPTs.

### 5.2 Domain model (CPTs + meta)

| CPT (≤20 chars) | Purpose | Key meta |
|---|---|---|
| `mcp_ai_rt_program` | A team/season programme (e.g. "FRC LionLanka 2027 — Controls") | `_rt_program_slug`, `_rt_program_season`, `_rt_team_number`, `_rt_team_name`, `_rt_program_timezone`, `_rt_mentor_timezone`, `_rt_program_status` |
| `mcp_ai_rt_track` | A unit inside a programme (e.g. "Control Foundations", "Swerve & Vision") | `_rt_track_program_id`, `_rt_track_slug`, `_rt_track_order`, `_rt_track_audience`, `_rt_track_prerequisites` |
| `mcp_ai_rt_lesson` | A lesson with objectives, tasks, rubric, standards tokens | `_rt_lesson_program_id`, `_rt_lesson_track_id`, `_rt_lesson_slug`, `_rt_lesson_order`, `_rt_lesson_status`, `_rt_lesson_prerequisites`, `_rt_lesson_objectives`, `_rt_lesson_source_urls`, `_rt_lesson_standards`, `_rt_lesson_competencies`, `_rt_lesson_sim_task`, `_rt_lesson_repo_task`, `_rt_lesson_checkoff_criteria`, `_rt_lesson_quiz_id`, `_rt_lesson_okf_concept` |
| `mcp_ai_rt_trainee` | A trainee or mentor (minimal PII) | `_rt_trainee_program_id`, `_rt_trainee_handle`, `_rt_trainee_user_id`, `_rt_trainee_role`, `_rt_trainee_cohort`, `_rt_trainee_status`, `_rt_trainee_guardian_consent`, `_rt_trainee_consent_at`, `_rt_trainee_consent_by`, `_rt_trainee_consent_method` |
| `mcp_ai_rt_session` | A scheduled delivery of a lesson (or office hours) | `_rt_session_program_id`, `_rt_session_lesson_id`, `_rt_session_start_utc`, `_rt_session_end_utc`, `_rt_session_timezone`, `_rt_session_mode`, `_rt_session_meeting_url`, `_rt_session_mentors`, `_rt_session_status`, `_rt_session_recording_url`, `_rt_session_attendance` |
| `mcp_ai_rt_checkoff` | One trainee × lesson sign-off attempt | `_rt_checkoff_program_id`, `_rt_checkoff_trainee_id`, `_rt_checkoff_lesson_id`, `_rt_checkoff_status`, `_rt_checkoff_rubric`, `_rt_checkoff_evidence`, `_rt_checkoff_mentor_id`, `_rt_checkoff_signed_at`, `_rt_checkoff_attempt` |
| `mcp_ai_rt_review` | A code/design review against a checklist | `_rt_review_program_id`, `_rt_review_trainee_id`, `_rt_review_checkoff_id`, `_rt_review_repo`, `_rt_review_ref`, `_rt_review_checklist`, `_rt_review_outcome`, `_rt_review_reviewer_id` |

Vocabularies (constants in one standards class, exposed to schemas as string enums):
- checkoff status: `assigned`, `in_progress`, `submitted`, `returned`, `passed`, `waived`
- attendance: `present`, `late`, `absent`, `excused`
- session status: `scheduled`, `completed`, `cancelled`
- review outcome: `approved`, `changes_requested`, `commented`
- lesson status: `draft`, `published`, `retired`
- rubric criterion type: `explain`, `sim_task`, `repo_task`, `quiz`, `custom`

### 5.3 Feature A tool surface (19 tools)

All tools are `pro`, declare literal capability flags, require `WP_MCP_AI_Pro` active, and return the canonical envelope. Full contracts (arguments, returns, error codes) are in the implementation plan §3.

| Group | Slug | Purpose | Capability |
|---|---|---|---|
| Programme | `robotics_create_program` | Create/update a programme (team, season, timezones) | `edit_posts` |
| Curriculum | `robotics_import_curriculum` | Upsert tracks/lessons/competencies from a JSON catalog (bundled seed or supplied payload), `dry_run` | `edit_posts` |
| | `robotics_list_lessons` | List tracks/lessons with status and prerequisites | `read` |
| | `robotics_get_lesson` | Lesson detail: objectives, tasks, criteria, sources, next unblocked lesson | `read` |
| | `robotics_get_curriculum_coverage` | Coverage matrix lesson × competency × standards token | `edit_posts` |
| Trainees | `robotics_enroll_trainee` | Create/update a trainee (handle, optional WP user, role, cohort) and record guardian consent | `edit_posts` |
| | `robotics_list_trainees` | List trainees/cohorts with status and consent state (minimal fields) | `edit_posts` |
| Assignment | `robotics_assign_lesson` | Assign a lesson or track to trainee(s) (creates `assigned` checkoffs) | `edit_posts` |
| Checkoff | `robotics_record_checkoff` | Record rubric results + evidence and set status/pass; mentor sign-off | `edit_posts` |
| Progress | `robotics_get_trainee_progress` | Progress summary for any trainee (mentor view) | `edit_posts` |
| | `robotics_get_my_progress` | Self-service progress for the WP user's linked trainee record | `read` |
| | `robotics_suggest_next_task` | Deterministic next lesson/task recommendation with rationale | `edit_posts` |
| Sessions | `robotics_schedule_session` | Create a session (UTC + IANA timezone, optional calendar delegation) | `edit_posts` |
| | `robotics_list_sessions` | Upcoming/past sessions rendered in a requested timezone | `read` |
| | `robotics_mark_attendance` | Mark attendance per trainee for a completed session | `edit_posts` |
| Review | `robotics_record_code_review` | Record a checklist-based code review linked to trainee/checkoff | `edit_posts` |
| Reporting | `robotics_generate_progress_report` | Build a deterministic report (Markdown/JSON; optional PDF draft) | `edit_posts` |
| | `robotics_generate_lesson_quiz` | Delegate a lesson-derived quiz to Quiz Management | `edit_posts` |
| | `robotics_issue_certificate` | Issue a track/competency completion record (optional PDF draft) | `edit_posts` |

### 5.4 Deterministic progress engine

All numbers are computed by `WP_MCP_AI_Robotics_Training_Progress_Service` from CPT records with explicit denominators:

| Metric | Formula | Empty denominator |
|---|---|---|
| `completion_pct` | passed published lessons in programme ÷ published lessons in programme | `0.0` |
| `assigned_completion_pct` | passed assigned lessons ÷ assigned lessons with a checkoff record | `0.0` |
| `attendance_pct` | (`present` + `late`) ÷ trainee attendance rows on `completed` sessions | `0.0` |
| `next_lesson` | lowest-order published lesson whose prerequisites are all `passed` or `waived`, and whose checkoff is not `passed`/`waived` | `null` |
| `competencies_earned` | set union of `_rt_lesson_competencies` over passed/waived lessons | `[]` |
| `open_returns` | checkoffs in `returned` status | `[]` |
| `evidence_count` | checkoffs with ≥1 evidence reference | `0` |

Prerequisite evaluation is a topological pass over `_rt_lesson_prerequisites` (lesson IDs resolved from slugs at import). Cycles are rejected at import with `robotics_curriculum_cycle`. `suggest_next_task` returns the `next_lesson` plus the unmet criteria of any `returned` checkoff, and is always accompanied by a machine-readable `rationale` array.

### 5.5 Reuse map

| Existing surface | How the toolkit uses it | When unavailable |
|---|---|---|
| **Quiz Management** (`enable_quiz_system`, `mcp_ai_quiz`) | `robotics_generate_lesson_quiz` creates a quiz draft from lesson objectives/criteria via the `create_quiz` tool/service and stores `_rt_lesson_quiz_id`. | `WP_Error` `robotics_quiz_system_disabled` with actionable message. |
| **Document Generation** (`enable_document_generation_toolkit`) | Optional PDF for `robotics_generate_progress_report` / `robotics_issue_certificate`; default is structured data + Markdown. | Returns Markdown/JSON + `pdf_available: false`. |
| **Calendar Booking / Google Workspace** | Optional event creation for `robotics_schedule_session` when a connection exists; stores the external event id. | Session still created locally. |
| **OKF** (`includes/okf/`, `okf_*` tools) | Optional lesson knowledge: `_rt_lesson_okf_concept` points to a concept; `robotics_get_lesson` echoes the pointer. Robot Companion ships its own OKF bundle `robotics-companion` (Phase B2) installable from the settings page. | Pointer stored and returned; no error. |
| **ECA Management** | Optional Phase 4 handle-only roster import (`robotics_import_roster` candidate; not one of the 24 tools). | Not required. |
| **Project Management** | Optional workflow preset creates a per-trainee task set from lesson repo tasks. | Not required. |
| **Security audit logger** | Sign-offs, consent changes and certificate issuance are written to the existing activity/error log. | No-op with debug notice. |

### 5.6 Seed curriculum

The bundled JSON catalog (`data/controls-foundations-2027.json`) mirrors the D-Bug 3316 sequence as one track **"Controls Foundations"** with 11 lessons (0–10), each with 3–4 rubric criteria (`explain`, `sim_task`, `repo_task`, optional `quiz`), 1–3 source URLs (FIRST/WPILib/AdvantageKit/PhotonVision/PathPlanner), competency codes (`CTRL-00` … `CTRL-10`) and standards tokens (`first-guided-experience:*`, `wpilib:*`, `frc-971:lesson-*`). The exact lesson catalogue, objectives and criteria are specified in the implementation plan §6.

### 5.7 Admin surface

- A single settings page `WP_MCP_AI_Robotics_Training_Settings_Page` — submenu **Robotics Training** under `nvoos-pro-dashboard`, `manage_options`, Settings API form for `wp_mcp_ai_robotics_training_settings` (defaults, timezones, consent gate, quiz threshold, retention, evidence allowlist).
- A read-only **Programme overview** panel on the same page: programme selector, lesson coverage count, trainee count, consent-pending count, upcoming sessions.
- CPT list tables are available to mentors (`edit_posts`) with meta column summaries (status, consent, signed date).

### 5.8 Presets

- **Schedule presets** (`WP_MCP_AI_Pro_Schedule_Presets`): weekly *Session reminder* (T-24h, assistant_run), weekly *Missing checkoff digest* (mentor assistant_run), weekly *Programme readiness digest* (assistant_run).
- **Workflow presets** (`WP_MCP_AI_Pro_Workflow_Presets`): `robotics_lesson_cycle` (input lesson/trainee → fetch lesson → suggest next task → create task/report → output), `robotics_weekly_mentor_brief` (input programme → progress/report tools → output), `robotics_readiness_check` (input programme → coverage → missing checkoffs → output). Every preset carries `name, description, category, icon, tags, nodes, edges` with edges referencing existing node IDs.

### 5.9 Governance, privacy and safety

- **Consent gate:** `robotics_enroll_trainee` stores consent method/time/by; `robotics_assign_lesson`, `robotics_record_checkoff` and `robotics_mark_attendance` refuse with `robotics_consent_required` when `consent_required` is on and the trainee is a `student` without consent.
- **Data minimisation:** no email/phone/address/DOB fields exist in the schema. `_rt_trainee_notes` is mentor-only. `robotics_list_trainees` returns handle, role, cohort, status and consent boolean — nothing else.
- **Evidence URL safety:** evidence URLs must be `http(s)`, pass the site's URL-guard / host allowlist, and are stored as text — never fetched by the toolkit.
- **Ownership:** `robotics_get_my_progress` resolves the trainee by `_rt_trainee_user_id === get_current_user_id()`; a mismatch returns `robotics_forbidden`. No student tool accepts a `trainee_id`.
- **Auditability:** checkoff sign-off, consent changes, report generation and certificate issuance write an audit entry with actor, UTC timestamp and object IDs (no PII).
- **Two-gate sanitisation** on every argument at entry and escaping at exit; capability checks enforced by the tool registry and re-checked in services.
- **Retention:** optional `retention_days` prunes session attendance notes and recordings links for completed sessions older than N days via a daily hook; default `0` keeps data. Trainee/checkoff records are never auto-deleted.

### 5.10 Feature B — Robot Companion (off-robot runtime assistance)

**Feature brief.**

- **What it is.** A named feature of the Robotics Training Pro Toolkit that turns NV oOS into an offline, read-only *pit companion*: it ingests exported robot logs, computes deterministic diagnostics, answers debugging questions from a curated knowledge bundle on local models, captures pit observations through Cognition, and gives coding agents a toolkit-aware MCP channel.
- **Who it is for.** Mentors and students doing build-season debugging, pit setup, tuning reviews and post-match debriefs — especially teams with unreliable venue Wi-Fi.
- **Why it matters.** The robot's own dashboards (AdvantageScope, Elastic, Driver Station) show raw data; they do not summarise a run, compare two runs, connect a tuning artefact to a lesson checkoff, or hold a team knowledge base. Robot Companion fills that off-robot gap while reusing the existing provider layer, OKF, Cognition and MCP bridge.
- **What it is not.** Not robot code, not a dashboard replacement, not an actuator or NetworkTables writer, and never in the control path or used during a match.

**Boundary first.** The robot runs WPILib Java/C++ on a roboRIO; the Driver Station, AdvantageScope, Elastic, Phoenix Tuner X and SysId are the operational tools, and FRC match rules constrain robot communications (cited rule-by-rule in research §7.1). NV oOS therefore never runs on the robot, never writes to NetworkTables or actuators, and is never a dependency during a match. Robot Companion is **off-robot, read-only, human-in-the-loop** assistance for the build season, pit and after-action review. LLM output is advisory; numeric diagnostics come from deterministic code.

| Capability | What it does | NV oOS surfaces reused | Phase |
|---|---|---|---|
| **Pit assistant (offline)** | Answers concept and troubleshooting questions (Driver Station error stack, loop overrun meaning, SysId fit interpretation, tuning order) with retrieval over team knowledge; runs on local models when there is no venue network. | Assistant + tool registry, Ollama/LM Studio provider (OpenAI-compatible `openai_compat`), OKF search/read tools | B2 |
| **Knowledge bundle** | Curated OKF concepts for WPILib controls/SysId, AdvantageKit logging, PhotonVision, PathPlanner, Phoenix Tuner X, team runbooks, pre-match checklist, error-code glossary. | OKF engine (`includes/okf/`), `okf_search` / `okf_read_concept`, optional vector store | B2 |
| **Run records & deterministic diagnostics** | Import **exported** AdvantageScope CSV/JSON and SysId reports (binary Driver Station logs are B4-gated); record each run with robot revision, battery, notes; compute metrics — min voltage / dip counts, loop timing (p95/p99, overruns) when present, CAN utilisation when present, per-motor current peaks vs stator limits when present; compare two runs. | New CPT `mcp_ai_rt_run` + parser adapters + `robotics_import_run_data`, `robotics_list_runs`, `robotics_summarize_run`, `robotics_compare_runs`, `robotics_pit_report` | B1 |
| **Cognition capture** | Pit debriefs dictated on the laptop (offline engines, Stage-2 polish via Ollama/LM Studio); OCR of Driver Station error-stack screenshots and AdvantageScope captures; photos of mechanism state; transcript/OCR text lands as a run note or session note. | Cognition desktop app `examples/nvoos-dictate` (dictation, OCR, vision, document pipeline) | B3 |
| **Robot-code assistant** | Coding agents (Zed etc.) connect over the existing MCP bridge to use `robotics_*` tools and the OKF knowledge bundle while working on the Java/C++ robot repo: fetch lesson criteria, record code reviews, attach PR/commit evidence, fetch run diagnostics for a failing subsystem. | MCP bridge/gateway, `robotics_record_code_review`, `robotics_get_lesson`, Robot Companion run tools | B1–B2 |
| **Pit report** | One-page pit/after-action brief (structured + Markdown, optional PDF draft via Document Generation): battery/voltage summary, top anomalies with numbers, changed robot revision, open checkoffs, next actions. | `robotics_pit_report` + Document Generation | B1 |
| **Gated: live telemetry tap / native `.wpilog`** | Native binary WPILOG parser offline, or a separate **pit-only, tether-only, time-boxed read-only NT4 capture sidecar** that writes a B1-format snapshot file (the plugin never connects to NT). Never writes to the robot; not used in-match; requires a current-season rules and safety review (research §7.1; conditions in implementation plan Phase B4). | Sidecar (Node/Python `ntcore`) or a Java helper; evaluate only | B4 (gated) |

**Data flow**

```mermaid
flowchart LR
    R[roboRIO / WPILib robot] -->|DS log export; AdvantageKit log on DS laptop| L[Pit laptop: AdvantageScope / Driver Station / Tuner X]
    L -->|exported CSV / JSON / report| N[NV oOS WordPress + Pro toolkit]
    L -->|voice, screenshot OCR, photos| C[Cognition desktop app]
    C -->|transcripts, notes, evidence| N
    N -->|OKF retrieval + deterministic metrics + local model| A[Pit Assistant]
    A -->|advisory answer, draft report| M[Mentors / students]
    D[Coding agent] <-->|MCP bridge| N
```

**Feature B surface.**

| Surface | Robot Companion specifics |
|---|---|
| Toggle | `enable_robot_companion` — boolean in `wp_mcp_ai_robotics_training_settings`, default `true`; the toolkit toggle (`enable_robotics_training_toolkit`) still gates everything |
| Tools (5) | `robotics_import_run_data`, `robotics_list_runs`, `robotics_summarize_run`, `robotics_compare_runs`, `robotics_pit_report` — same conventions as Feature A (literal capability flags, sanitise-at-entry/escape-at-exit, canonical envelope) |
| Record | `mcp_ai_rt_run` CPT — run/log import with robot revision, source, battery, notes, parsed metrics, coverage flags and anomaly list |
| Settings section | "Robot Companion" on the toolkit settings page: default model provider (`ollama` / `lm_studio` / `nvoos`), model name, voltage-dip threshold, loop-overrun threshold, CAN-util anomaly threshold, per-motor stator-limit map, max upload rows |
| Knowledge | OKF bundle `robotics-companion`: WPILib controls/SysId, AdvantageKit logging, PhotonVision, PathPlanner, Phoenix Tuner X, team runbooks, error-code glossary, pre-match checklist |
| Assistant blueprint | `robotics-companion-pit-assistant` — allowlisted read tools + run tools; Ollama default; system prompt forbids inventing numeric readings |
| Presets | Schedule: weekly *Pit run review* (`assistant_run`). Workflow: `robot_run_triage` (input → summarize run → compare runs → pit report → output) |
| Docs | `docs/features/robot-companion.md` + a README section in the toolkit folder |

| Slug | Purpose | Capability |
|---|---|---|
| `robotics_import_run_data` | Import an exported run/log payload (CSV/JSON) into a run record; `dry_run` + idempotency key | `edit_posts` |
| `robotics_list_runs` | List run records for a programme / lesson / date range with metric coverage flags | `read` |
| `robotics_summarize_run` | Deterministic summary of a run: declared metrics, anomalies, missing channels | `read` |
| `robotics_compare_runs` | Compare two runs on shared channels; deltas with units and coverage | `read` |
| `robotics_pit_report` | Build a pit/after-action brief (Markdown/JSON + `document_hint` for optional PDF via Document Generation) and optionally link it to a checkoff or session | `edit_posts` |

**Local-model profile.** Default the pit assistant to an Ollama model on the pit laptop (Ollama is already a supported provider); LM Studio's OpenAI-compatible endpoint is the alternative Cognition already uses for Stage-2 polish. Cloud providers remain selectable for teams that want them, but nothing in Robot Companion requires outbound internet. The pit assistant's system prompt must forbid inventing numeric readings — it may only quote values returned by the deterministic tools, and numeric answers include the tool call that produced them.

**Safety and rules notes.** (1) No actuation and no writes to robot or NetworkTables. (2) No in-match dependence — verify the current-season FRC rules before any live telemetry feature; Robot Companion is build-season, pit and after-action. (3) Numeric diagnostics are pure code; the LLM narrates only. (4) Uploaded logs may contain team or student identifiers — run records are private CPTs, reports are drafts and nothing is uploaded off-site by default.

---

## 6. Alternatives Considered

| Option | Pros | Cons | Verdict |
|---|---|---|---|
| **A. Manifest-driven console family only** (`toolkits/manifests/robotics-training.json`) | Fast CRUD/dashboard screens on WP + Laravel | Data-only; no prerequisite logic, checkoff gate, consent enforcement or deterministic report engine; still needs tools for assistants | **Rejected** as primary; revisit post-MVP (OQ-8) |
| **B. Extend ECA Management** | Reuses students, attendance, parent reports | Couples robotics training to a school-centric toolkit; `mcp_ai_student` carries school semantics/PII; no rubric/competency model; one toggle controls both | **Rejected** |
| **C. External LMS / Google Classroom** | Mature content delivery | Accounts for minors, network dependency, no WPILib/FRC rubric semantics, no offline/local-first, weak assistant/MCP integration; Calendar/Classroom already exist in ECA for teams that want them | **Rejected** for MVP; optional export path later |
| **D. Pilot with existing tools only (OKF + Quiz + Project + Calendar + docs)** | Zero build; validates content | No progress record, no consent gate, no next-task logic, no rubric-linked sign-off | **Recommended as a parallel 2-week pilot**, not as the product |
| **E. Tool-class Pro toolkit (this proposal)** | Owns the missing loop; reuses everything else; small footprint; no new REST surface; testable | One more toolkit toggle and registration surfaces | **Selected** |
| **F. Real-time robot integration** — WordPress reading NetworkTables/logs live, or generating robot code that controls actuators | Would feel like "the plugin runs the robot" | Impossible on roboRIO (Java/C++), unsafe, conflicts with FRC rules and with the plugin's advisory posture; parsers/sidecars for live NT are heavy and fragile in a match | **Rejected**; a read-only, out-of-match NT4 tap is gated in Phase B4 only if demanded |

---

## 7. Success Metrics

| Metric | Target (first pilot term) | How measured |
|---|---|---|
| Time from enable → first imported curriculum | < 10 minutes | Tool call sequence in pilot log |
| Trainees enrolled with consent recorded before first checkoff | 100% | Consent gate rejects without it; audit entries |
| Lessons with rubric + ≥1 evidence reference at pass | 100% of passes | `robotics_get_trainee_progress` |
| Mentor time to record a checkoff | < 2 minutes | Tool call timing |
| Next-lesson recommendation correctness | 100% on fixture graph (including cycles rejected) | Unit/oracle tests |
| Progress report reproducibility | identical output for identical records | Fixture test + snapshot |
| Dual-timezone session display | correct for Dec (3.5 h) and Jul (2.5 h) offsets | Unit test with `Asia/Jerusalem`/`Asia/Colombo` |
| PII fields in trainee schema | 0 | Schema review/test |
| Tool audits | 0 unguarded shell calls, 0 inherited capability flags, phpcs clean, all CI gates green | Validation gate §8 of toolkit-creation skill |
| Robot Companion — pit diagnostics determinism | identical metrics for identical export fixtures | fixture/oracle tests (B1) |
| Robot Companion — local-first pit assistant works with no internet | retrieval + answer succeed with Ollama only | B2 no-network smoke test |
| Robot Companion — run data reused as training evidence | SysId/sim log attached to a checkoff | progress payload |
| Robot Companion — zero robot-side dependency | no Robot Companion call touches the robot, NT or actuators | code review + toolkit-audit scan |

---

## 8. Phased Delivery and Effort

### Feature A — Team Academy

| Phase | Scope | Est. |
|---|---|---|
| **0 — Decisions + seed content + pilot** | Resolve OQ-1…OQ-8; freeze the lesson catalog JSON (11 lessons, criteria, competencies, standards); run the parallel content pilot on OKF/Quiz/Project/Calendar; confirm reuse settings keys and registration surfaces | 1–2 d |
| **1 — Scaffold + registration + curriculum** | Folder layout, settings class/page, init gate; all registration surfaces; CPTs (programme, track, lesson); `robotics_create_program`, `robotics_import_curriculum`, `robotics_list_lessons`, `robotics_get_lesson`, `robotics_get_curriculum_coverage`; settings-page + init-gate tests | 2–3 d |
| **2 — Trainees, checkoffs, progress** | Trainee + checkoff CPTs, consent gate; `robotics_enroll_trainee`, `robotics_list_trainees`, `robotics_assign_lesson`, `robotics_record_checkoff`, `robotics_get_trainee_progress`, `robotics_get_my_progress`, `robotics_suggest_next_task`; progress engine + oracle fixtures | 2–3 d |
| **3 — Sessions, attendance, code review** | Session + review CPTs; `robotics_schedule_session`, `robotics_list_sessions`, `robotics_mark_attendance`, `robotics_record_code_review`; timezone tests; schedule + workflow presets | 2–3 d |
| **4 — Reporting + delegations** | `robotics_generate_progress_report`, `robotics_generate_lesson_quiz`, `robotics_issue_certificate`; optional Document Generation/Quiz/Calendar/OKF hooks; privacy tests | 2–3 d |
| **5 — Hardening + release** | phpcs, Docker PHPUnit, capability-flag catalogue regeneration, coverage manifests, toolkit-audit scan, docs (README, TOOL_INDEX, user guide), changelog | 2–3 d |
| **Feature A total** | | **11–17 d** |

### Feature B — Robot Companion

| Phase | Scope | Est. |
|---|---|---|
| **B0 — Pit requirements + data survey** | Resolve OQ-9…OQ-12; collect sample AdvantageScope CSV/JSON export, SysId report and exported DS log; confirm channel coverage and units; pick synthetic fixtures; confirm local-model hardware (Ollama baseline) and what Cognition already exports | 1 d |
| **B1 — Run records + deterministic diagnostics** | `mcp_ai_rt_run` CPT; CSV/JSON parser adapters; metric engine with declared denominators/units/coverage; `robotics_import_run_data`, `robotics_list_runs`, `robotics_summarize_run`, `robotics_compare_runs`, `robotics_pit_report`; fixture/oracle tests; evidence link from a run to a checkoff | 3–4 d |
| **B2 — Knowledge bundle + pit assistant + admin panel** | OKF bundle `robotics-companion` (WPILib/AdvantageKit/PhotonVision/PathPlanner/team runbooks/error glossary); assistant blueprint with allowlisted read tools and an Ollama default; "Robot Companion" settings section (provider/model/thresholds/retention); weekly pit-run-review schedule preset; no-network smoke test | 1–2 d |
| **B3 — Cognition capture** | Documented pit-capture workflow; optional file-drop/CLI import of Cognition transcripts/OCR into session/run notes (build the importer only if B0 shows it is needed) | 1–2 d |
| **B4 — Gated: native `.wpilog` / read-only NT4 pit capture** | Only if B0–B3 show demand; offline `.wpilog` parser and/or pit-only, tether-only, time-boxed read-only NT4 capture sidecar writing a B1 snapshot; current-season rules review; never in-match (conditions in implementation plan Phase B4) | 2–4 d (gated) |
| **Feature B total** | | **6–10 d** (excl. B4) |

**Combined:** Feature A + Feature B = **17–27 dev-days**. Suggested first cut: Team Academy Phases 0–2 + Robot Companion B0–B2 = **10–15 dev-days** (B0–B1 alone = 8–12) — the checkoff loop plus deterministic pit diagnostics, local-model assistant and knowledge bundle.

Detailed tasks, schemas and acceptance criteria are in the implementation plan.

---

## 9. Risks and Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Minor-safety/compliance gap (consent, PII) | Medium | High | Consent gate default on; minimal PII schema; drafts-only reports; audit entries; privacy tests in CI |
| Curriculum content drifts from upstream (WPILib/FIRST URLs) | Medium | Medium | Store source URLs as data; add a `source_checked_at` field; yearly review workflow preset; tests assert URL shape only (no network) |
| Over-coupling to optional toolkits | Medium | Medium | Runtime detection; actionable `WP_Error` codes; MVP works without any optional integration |
| Toolkit lookup/menu not appearing | Low | Medium | Follow the eleven registration surfaces checklist and the F&B regression tests (`settings-page-registration`, base+pro init gate, tools toggle) |
| Capability flag inheritance silently denied under read-only profile | Medium | High | Literal `get_capability_flags()` in every tool; regenerate catalogue; CI `--check` |
| Timezone bugs across DST | Medium | Medium | Store UTC + IANA; explicit winter/summer tests; never parse local strings as UTC |
| Consent gate breaks the pilot's first session | Low | Low | `consent_required` per-site toggle; enrollment records consent in one call; pending-consent list on the settings page |
| Scope creep into LMS/SIS | Medium | Medium | Non-goals in §4; reuse map in §5.5; manifest console deferred |
| Binary `.wpilog` / live NT4 complexity and match rules | Medium | High | Start with exported CSV/JSON only; B4 gated on demand and a rules review; read-only sidecar, never in-match |
| Local model quality / hallucinated numbers | Medium | Medium | Deterministic metrics quoted by tools; system prompt forbids invented readings; answers cite the tool value |
| Pit laptop cannot run a useful local model | Medium | Low | Document a minimum Ollama model size/quant; allow cloud fallback when online; tool-only mode always works |
| Log exports contain PII/team identifiers | Low | Medium | Private CPT, drafts-only reports, no off-site upload by default, retention setting |

---

## 10. References

Primary sources and citations are collected in [`210-robotics-training-pro-toolkit-research.md`](./210-robotics-training-pro-toolkit-research.md). Key references:

- FIRST Robotics Competition — Team Management Resources: <https://www.firstinspires.org/resources/library/frc/team-management-resources>
- FIRST — Programming 101 (rev. Sep 2025): <https://www.firstinspires.org/hubfs/web/program/frc/resources/programming-101.pdf?hsLang=en>
- FIRST — Technical Resources: <https://www.firstinspires.org/resources/library/frc/technical-resources>
- FRC 971 `training-2026`: <https://github.com/frc971/training-2026>
- RoboLancers 321 training: <https://github.com/RoboLancers/FRC-Programming-training>
- FRC 2713 software training: <https://github.com/FRC2713/software_training>
- WPILib — Introduction to Controls tuning tutorials: <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/introduction/tutorial-intro.html>
- WPILib — System Identification: <https://docs.wpilib.org/en/stable/docs/software/advanced-controls/system-identification/introduction.html>
- WPILib — Unit Testing: <https://docs.wpilib.org/en/stable/docs/software/wpilib-tools/robot-simulation/unit-testing.html>
- AdvantageKit — What is AdvantageKit: <https://docs.advantagekit.org/getting-started/what-is-advantagekit/>
- Team 6328 — Software Tools (AdvantageScope, AdvantageTrack): <https://www.littletonrobotics.org/software/>
- Team 2052 — Style and Best Practices Guide: <http://www.team2052.com/wiki/Programming/Style_and_Best_Practices_Guide/>
- ISO 10218-1:2025 — Robotics safety requirements: <https://www.iso.org/standard/73933.html>
- AdvantageScope — documentation: <https://docs.advantagescope.org/>
- WPILib — Robot Simulation / logs & telemetry docs: <https://docs.wpilib.org/en/stable/>
- Ollama — local model runtime: <https://ollama.com/>
- Cognition companion app (local dictation, OCR, vision, LM Studio/Ollama polish): [`examples/nvoos-dictate`](../../../examples/nvoos-dictate/README.md)
