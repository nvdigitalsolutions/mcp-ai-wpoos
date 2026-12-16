# Robotics Training Toolkit — Tool Index

| Tool | Purpose | Tier | Capability flags |
|---|---|---|---|
| `robotics_create_program` | Create/update a training programme | WRITE | pro, write, local-only, database-write, requires-capability, state-changing |
| `robotics_import_curriculum` | Import the seed or payload catalog into tracks/lessons (dry-run supported) | WRITE (idempotent) | pro, write, local-only, database-write, idempotent, requires-capability, state-changing |
| `robotics_list_lessons` | List lessons filtered by programme/track/status | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_get_lesson` | Get one lesson, prerequisites and next lesson | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_get_curriculum_coverage` | Lesson × competency × standard coverage matrix and gaps | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_enroll_trainee` | Enrol/update a trainee with consent recording | WRITE (PII) | pro, write, local-only, database-write, requires-capability, state-changing, pii-data |
| `robotics_list_trainees` | List trainees with minimal fields and filters | READ (PII) | pro, read-only, local-only, database-read, requires-capability, pii-data |
| `robotics_assign_lesson` | Create/refresh checkoff assignments for a lesson/track | WRITE (idempotent) | pro, write, local-only, database-write, idempotent, requires-capability, state-changing |
| `robotics_record_checkoff` | Record a checkoff transition with rubric and evidence | WRITE | pro, write, local-only, database-write, requires-capability, state-changing |
| `robotics_get_trainee_progress` | Deterministic progress summary for a trainee | READ (PII) | pro, read-only, local-only, database-read, requires-capability, pii-data |
| `robotics_get_my_progress` | Self-service progress (setting-gated, own record only) | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_suggest_next_task` | Suggest next action (resubmit, start lesson, all done) | READ (idempotent) | pro, read-only, local-only, database-read, requires-capability, idempotent |
| `robotics_schedule_session` | Schedule/update a session and return ICS | WRITE | pro, write, local-only, database-write, requires-capability, state-changing |
| `robotics_list_sessions` | List sessions in a display timezone | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_mark_attendance` | Record attendance and optional session completion | WRITE (idempotent) | pro, write, local-only, database-write, idempotent, requires-capability, state-changing |
| `robotics_record_code_review` | Record a code review with checklist and outcome | WRITE | pro, write, local-only, database-write, requires-capability, state-changing |
| `robotics_generate_progress_report` | Deterministic markdown/JSON progress reports | READ | pro, read-only, local-only, database-read, requires-capability, idempotent |
| `robotics_generate_lesson_quiz` | Create a lesson quiz in the Quiz System (draft-first) | WRITE | pro, write, local-only, database-write, requires-capability, state-changing |
| `robotics_issue_certificate` | Issue a certificate when eligibility is met | WRITE | pro, write, local-only, database-write, requires-capability, state-changing |
| `robotics_import_run_data` | Parse and store derived metrics from an exported telemetry run | WRITE (idempotent) | pro, write, local-only, database-write, idempotent, requires-capability, state-changing |
| `robotics_list_runs` | List imported robot runs | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_summarize_run` | Return stored metrics, anomalies and coverage for one run | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_compare_runs` | Compare two runs and return metric deltas | READ | pro, read-only, local-only, database-read, requires-capability |
| `robotics_pit_report` | Draft (and optionally save) a pit report across 1–5 runs | WRITE | pro, write, local-only, database-write, requires-capability, state-changing |

Feature B tools (last five) also require the `enable_robot_companion`
sub-toggle and return `robotics_robot_companion_disabled` when off.
