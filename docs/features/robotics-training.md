# Robotics Training Toolkit (Team Academy)

**Tier:** Pro only
**Location:** `addons/pro/includes/tools/robotics-training/`
**Proposal:** `docs/project/proposals/210-robotics-training-pro-toolkit-proposal.md`
**Implementation plan:** `docs/project/proposals/210-robotics-training-pro-toolkit-implementation-plan.md`

## Overview

Team Academy is the training side of the Robotics Training Pro Toolkit. It
turns a season's software curriculum into structured, mentor-signed records:
programmes, tracks, lessons, trainees, checkoffs, sessions with attendance,
code reviews, deterministic progress and next-task suggestions, progress
reports, optional quizzes and certificates.

It ships with the D-Bug 3316 / FRC controls training sequence as a seed
curriculum (`data/controls-foundations-2027.json`, 11 lessons from "Intro to
Control" through "AI coding agents"), but any robotics programme can be
created and any catalog imported.

## Quick start

1. **Enable the toolkit** — NV oOS → Tools → Pro Features → *Enable Robotics
   Training Toolkit* (or `wp option patch update wp_mcp_ai_settings enable_robotics_training_toolkit 1`).
2. **Configure settings** — NV oOS Pro → Robotics Training:
   - General: default programme, timezones (e.g. `Asia/Colombo` and
     `Asia/Jerusalem`).
   - Safeguarding: guardian consent required (default on), self-service
     progress (default off), evidence host allowlist (default `github.com`),
     max evidence URLs, retention days.
   - Team Academy: default quiz pass threshold.
3. **Create a programme** with `robotics_create_program`.
4. **Import the curriculum** with `robotics_import_curriculum`
   (`source: seed`, or `source: payload` with a catalog object, `dry_run: true`
   to preview). Re-imports are idempotent.
5. **Enrol trainees** with `robotics_enroll_trainee` (handle, display name,
   guardian consent method when consent is required).
6. **Assign lessons** with `robotics_assign_lesson` (creates checkoff records)
   and record outcomes with `robotics_record_checkoff` (assigned → in_progress
   → submitted → passed / returned / waived). Every required rubric criterion
   must be met to pass; returning a checkoff and resubmitting increments the
   attempt counter.
7. **Schedule sessions** with `robotics_schedule_session` (returns a
   deterministic `.ics`), mark attendance with `robotics_mark_attendance`, and
   record code reviews with `robotics_record_code_review`.
8. **Track progress** with `robotics_get_trainee_progress`,
   `robotics_suggest_next_task`, `robotics_get_curriculum_coverage`, and
   `robotics_generate_progress_report` (markdown + JSON, read-only).
9. Optionally **generate lesson quizzes** (`robotics_generate_lesson_quiz`,
   requires the Quiz System) and **issue certificates**
   (`robotics_issue_certificate`) once a track or set of competencies is
   complete.

## Tools

| Tool | What it does |
|---|---|
| `robotics_create_program` | Create/update a programme |
| `robotics_import_curriculum` | Import the seed or payload catalog (idempotent, dry-run) |
| `robotics_list_lessons` / `robotics_get_lesson` | Browse lessons and prerequisites |
| `robotics_get_curriculum_coverage` | Coverage matrix (lessons × competencies × standards) and gaps |
| `robotics_enroll_trainee` / `robotics_list_trainees` | Trainee records (minimal fields in lists) |
| `robotics_assign_lesson` | Create/refresh checkoff assignments |
| `robotics_record_checkoff` | Checkoff transition with rubric + evidence |
| `robotics_get_trainee_progress` | Deterministic progress summary |
| `robotics_get_my_progress` | Self-service progress (setting-gated, ownership-checked) |
| `robotics_suggest_next_task` | Next action: resubmit, start lesson, all done |
| `robotics_schedule_session` / `robotics_list_sessions` | Scheduling, timezone rendering, ICS |
| `robotics_mark_attendance` | Attendance + session completion |
| `robotics_record_code_review` | Code review checklist + outcome |
| `robotics_generate_progress_report` | Markdown/JSON progress reports |
| `robotics_generate_lesson_quiz` | Quiz System quiz for a lesson |
| `robotics_issue_certificate` | Eligibility-checked certificate |

## Data model

All records are private custom post types (no REST exposure):

- `mcp_ai_rt_program`, `mcp_ai_rt_track`, `mcp_ai_rt_lesson`
- `mcp_ai_rt_trainee`, `mcp_ai_rt_checkoff`
- `mcp_ai_rt_session`, `mcp_ai_rt_review`, `mcp_ai_rt_run`

Meta keys use the `_rt_*` prefix (see Proposals 210 §5). Enabling the toolkit
does not migrate anything; disabling it unregisters tools and CPTs but keeps
all stored records.

## Determinism and boundaries

- Every percentage, denominator, next-lesson selection and attendance figure
  is pure PHP computed in `WP_MCP_AI_Robotics_Training_Progress_Service`
  and unit-tested against `tests/fixtures/progress-fixture.php`.
- Timezones are validated as IANA identifiers; datetimes without an offset
  require a timezone argument; sessions are stored in UTC and rendered in the
  display timezone.
- Guardian consent gates checkoff, assignment and attendance actions for
  student trainees; mentors are exempt; consent methods are `written`,
  `electronic` and `in_person`.
- Reports are read-only; nothing is emailed or published automatically.
- Retention cleanup (`retention_days`) runs daily via the
  `wp_mcp_ai_robotics_training_retention_sweep` cron hook and only strips
  recording URLs and attendance notes from old completed sessions.

## Presets

Five schedule presets and four workflow presets are registered through the
Pro registries (`robotics_weekly_session_reminder`,
`robotics_weekly_checkoff_digest`, `robotics_weekly_readiness_digest`,
`robotics_monthly_progress_report`, `robotics_weekly_pit_run_review`;
`robotics_lesson_cycle`,
`robotics_weekly_mentor_brief`, `robotics_readiness_check`,
`robot_run_triage`). The Robot Companion presets disappear when the
`enable_robot_companion` sub-toggle is off.

## Troubleshooting

- **Tools missing from the assistant:** confirm the `enable_robotics_training_toolkit`
  toggle is on in NV oOS → Tools and that the assistant's tool list includes
  the `robotics_*` slugs.
- **Settings page missing:** the page lives under NV oOS Pro → Robotics
  Training and loads only when the toolkit is enabled.
- **Import errors:** `robotics_curriculum_cycle` means the catalog's
  prerequisites loop; `robotics_unknown_prerequisite` lists the missing slug.
- **Timezone errors:** a naive datetime requires the `timezone` argument; all
  offsets must be valid IANA identifiers.

## Related docs

- [Robot Companion](robot-companion.md)
- Seed data: `addons/pro/includes/tools/robotics-training/data/controls-foundations-2027.json`
- Tests: `addons/pro/tests/test-robotics-training-*.php`,
  `tests/pro/tools/robotics-training/smoke-run.php`
