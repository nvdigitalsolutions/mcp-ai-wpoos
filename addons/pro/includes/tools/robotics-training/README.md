# Robotics Training Toolkit (Team Academy + Robot Companion)

## Purpose

FRC team training and pit-run analysis toolkit built from Proposal 210. Two
features share one Pro toggle (`enable_robotics_training_toolkit`):

- **Feature A — Team Academy:** programmes, tracks, lessons, trainees,
  checkoffs, sessions with ICS export, code reviews, deterministic progress
  and next-task suggestions, progress reports, lesson quizzes and
  certificates. Built for the D-Bug 3316 Controls Foundations sequence but
  universal (any robotics programme).
- **Feature B — Robot Companion:** ingest exported robot telemetry
  (AdvantageScope CSV/JSON, SysId, generic JSON), compute deterministic run
  metrics and anomalies, compare runs, draft pit reports, provide an OKF
  knowledge bundle and a pit assistant blueprint. Advisory only — never
  writes to a robot and never stores raw log payloads.

## Tier

| | |
|---|---|
| **Distribution** | Pro |
| **PHP target** | 8.1+ |
| **Loaded by** | Pro module registry → `init.php` (gated by `enable_robotics_training_toolkit`); tools register in `mcp-ai-wpoos-pro.php` |
| **Optional dependencies** | Quiz System (`enable_quiz_system`, lesson quizzes); OKF core (knowledge bundle install); Document Generation (manual PDF hint) |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_Robotics_Training_Settings` | `class-wp-mcp-ai-robotics-training-settings.php` | all tools, presets, admin page |
| `WP_MCP_AI_Robotics_Training_Standards` | `class-wp-mcp-ai-robotics-training-standards.php` | schemas, validation |
| `WP_MCP_AI_Robotics_Training_{Program,Track,Lesson,Trainee,Checkoff,Session,Review,Run}_CPT` | `class-wp-mcp-ai-robotics-training-*-cpt.php` | storage (`mcp_ai_rt_*` post types) |
| `WP_MCP_AI_Robotics_Training_Curriculum_Service` | `class-wp-mcp-ai-robotics-training-curriculum-service.php` | catalog validation/import, coverage, topological order |
| `WP_MCP_AI_Robotics_Training_Progress_Service` | `class-wp-mcp-ai-robotics-training-progress-service.php` | deterministic progress oracle, next-task, checkoffs |
| `WP_MCP_AI_Robotics_Training_Session_Service` | `class-wp-mcp-ai-robotics-training-session-service.php` | UTC storage, dual-timezone render, ICS, retention sweep |
| `WP_MCP_AI_Robotics_Training_Review_Service` | `class-wp-mcp-ai-robotics-training-review-service.php` | URL/ref validation, code review records |
| `WP_MCP_AI_Robotics_Training_Report_Builder` | `class-wp-mcp-ai-robotics-training-report-builder.php` | progress markdown, pit report |
| `WP_MCP_AI_Robotics_Training_Run_Parser{,_CSV,_JSON}` | `class-wp-mcp-ai-robotics-training-run-parser*.php` | telemetry normalisation |
| `WP_MCP_AI_Robotics_Training_Run_Metrics` | `class-wp-mcp-ai-robotics-training-run-metrics.php` | role resolution, metric/anomaly engine, compare |
| `WP_MCP_AI_Robotics_Training_Presets` | `class-wp-mcp-ai-robotics-training-presets.php` | 4 schedule + 4 workflow presets |
| `WP_MCP_AI_Robotics_Training_Tool_Base` | `class-wp-mcp-ai-robotics-training-tool-base.php` | all 24 `robotics_*` tools |
| `WP_MCP_AI_Tool_Robotics_*` | `class-wp-mcp-ai-tool-robotics-*.php` | tool registry (24 tools) |
| `WP_MCP_AI_Robotics_Training_Settings_Page` | `addons/pro/includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php` | settings page under NV oOS Pro; install OKF bundle / companion assistant |

Seed data lives in `data/controls-foundations-2027.json` (11-lesson seed
curriculum), `data/robot-companion-assistant.json` (pit assistant blueprint)
and `data/robotics-companion-bundle.json` (10 OKF concepts).

## Inputs / Outputs / Neighbors

- **Reads from:** `wp_mcp_ai_settings` (`enable_robotics_training_toolkit`),
  `wp_mcp_ai_robotics_training_settings` (timezones, consent, thresholds,
  stator limits, allowlist, retention), the `mcp_ai_rt_*` CPTs, and OKF
  bundles when the assistant reads them.
- **Writes to:** `mcp_ai_rt_*` CPT posts/meta; derived run metrics only
  (never raw rows); OKF bundle files under the knowledge root when the
  operator clicks "Install Knowledge Bundle"; the `mcp_ai_assistant`
  companion post when the operator clicks "Install Companion Assistant".
- **Upstream callers:** Pro tool registry, Pro Schedule Manager presets,
  Pro Workflow Builder presets, admins via the settings page.
- **Downstream collaborators:** Quiz System (`mcp_ai_quiz`), OKF reader/writer,
  logger (`WP_MCP_AI_Logger::log_event`).

## Conventions

- Canonical envelope: success array or `WP_Error`; two-gate sanitisation
  (sanitise at entry, escape at output); literal capability flags.
- All percentages, metrics, anomalies, deltas and ICS output are pure PHP
  and unit-tested against fixtures in `tests/fixtures/`.
- PII boundary: trainee records stay on the WordPress site; `list_trainees`
  returns minimal fields; run imports store only a hash + derived metrics.
- Advisory boundary: no robot writes, no NetworkTables, no auto-sending.
- Drafts only: reports return markdown + `document_hint`; nothing is sent or
  published automatically.

## Tests

- `tests/fixtures/` — curriculum, cycle, progress diamond, run CSV/JSON
  fixtures and `expected-values.php`.
- `tests/pro/tools/robotics-training/smoke-run.php` — standalone oracle
  harness (103 checks, no WordPress).
- `addons/pro/tests/test-robotics-training-*.php` — PHPUnit suites.
- `tests/basepro/test-basepro-robotics-training-init.php` — base+pro gate.
