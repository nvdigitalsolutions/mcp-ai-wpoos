# Proposal 210 — Implementation Plan: Robotics Training Pro Toolkit (Team Academy + Robot Companion)

**Status:** 📋 PROPOSED (2026-12-16) — not implemented
**Date:** 2026-12-16
**Effort:** Feature A (Team Academy) 11–17 dev-days across Phases 0–5 · Feature B (Robot Companion) 6–10 dev-days across Phases B0–B3 (+ B4 gated 2–4 d)
**Companion to:** [`210-robotics-training-pro-toolkit-proposal.md`](./210-robotics-training-pro-toolkit-proposal.md) · [`210-robotics-training-pro-toolkit-research.md`](./210-robotics-training-pro-toolkit-research.md)
**Skills to load:** `mcp-ai-wpoos-toolkit-creation` · `mcp-ai-wpoos-toolkit-audit` · `mcp-ai-wpoos-test-suite` · `design-pro-workflow-builder` · `design-pro-schedule-manager` · `wp-security-audit` · `mcp-ai-wpoos-git-ops` · `mcp-ai-wpoos-dictation-app` (B3)

---

## 0. Execution principles

1. **Reuse before building.** Quiz, Document Generation, Calendar/Google, OKF, Project Management and ECA are delegated to, never reimplemented. Each optional delegation detects availability at runtime and returns an actionable `WP_Error` when disabled.
2. **Two first-class features, one toolkit.** Feature A (Team Academy) and Feature B (Robot Companion) share the toolkit toggle, settings page and tool base. Robot Companion has its own sub-toggle `enable_robot_companion` (default `true`), own tools, own CPT, own settings section, own presets, own blueprint, own docs and own acceptance criteria.
3. **Deterministic numbers, LLM narration only.** Progress, attendance, coverage and run metrics are pure PHP functions with declared denominators/units/coverage. No model computes or overrides a number.
4. **Safeguarding by default.** Consent gate on; minimal PII; drafts-only reports; no auto-messaging; audit entries for sign-off/consent/certificate events.
5. **No robot writes, ever.** Robot Companion ingests **exported** data only; never roboRIO code, never NetworkTables writes, never actuate, never in-match.
6. **Registration completeness is one PR.** Every surface in §7 (module registry, central map, admin Tools section incl. JS selector and subtab group, settings page, status map, CLI map, presets, coverage manifests, capability catalogue) lands with the tools.
7. **Literal capability flags in every tool** (never inherited — the read-only profile guard silently denies inherited flags).
8. **Small, scoped PRs.** Suggested PR sequence: (1) scaffold + registration + settings + curriculum tools; (2) trainees + checkoffs + progress; (3) sessions + review + presets; (4) reporting + delegations; (5) Robot Companion B1; (6) Robot Companion B2–B3; (7) hardening/docs.
9. **Every phase has an exit test.** A phase is done when its acceptance checks in this plan pass locally (or the environment limitation is recorded).

---

## Phase 0 — Decisions, seed content and pilot (1–2 d)

| # | Task | Output |
|---|---|---|
| 0.1 | Resolve OQ-1…OQ-12 in proposal §0.2; confirm names/slug/toggles (`robotics_training`, `enable_robotics_training_toolkit`, `enable_robot_companion`), `enable_quiz_system` (not `enable_quiz_management`), and that no `robotics` toolkit/setting exists today | Updated proposal §0 |
| 0.2 | Freeze the seed catalog `data/controls-foundations-2027.json` (§8) from the 11-lesson D-Bug sequence; no instructor names/contacts in the bundled seed | JSON fixture committed |
| 0.3 | Map each lesson to FIRST/WPILib/AdvantageKit/PhotonVision/PathPlanner references and standards tokens; verify URLs resolve | Research ledger §9 updated |
| 0.4 | Run the optional 2-week content pilot on existing tools only (OKF bundle + Quiz + Project + Calendar) to validate objectives/criteria language | Pilot notes (inform Phase 1 rubric field names) |
| 0.5 | Confirm `WP_MCP_AI_OKF_Writer` / bundle API for the `robotics-companion` bundle (B2) and what Cognition exports for transcripts/OCR (B3) | Spike notes in research §13 (R-5, R-7) |

**Exit criteria:** catalog fixture exists with 11 lessons and passing schema validation (a standalone PHP validator in the smoke harness); open questions answered or explicitly defaulted.

---

## 1. Feature A — Team Academy

### Phase 1 — Scaffold, registration and curriculum (2–3 d)

#### 1.1 Files

```text
addons/pro/includes/tools/robotics-training/
├── init.php                                      # defaults filter + enable gate + service requires
├── README.md
├── TOOLS_LIST.txt
├── TOOL_INDEX.md
├── data/controls-foundations-2027.json
├── class-wp-mcp-ai-robotics-training-settings.php
├── class-wp-mcp-ai-robotics-training-standards.php
├── class-wp-mcp-ai-robotics-training-program-cpt.php
├── class-wp-mcp-ai-robotics-training-track-cpt.php
├── class-wp-mcp-ai-robotics-training-lesson-cpt.php
├── class-wp-mcp-ai-robotics-training-curriculum-service.php
├── class-wp-mcp-ai-robotics-training-tool-base.php
├── class-wp-mcp-ai-tool-robotics-create-program.php
├── class-wp-mcp-ai-tool-robotics-import-curriculum.php
├── class-wp-mcp-ai-tool-robotics-list-lessons.php
├── class-wp-mcp-ai-tool-robotics-get-lesson.php
└── class-wp-mcp-ai-tool-robotics-get-curriculum-coverage.php
```

Plus `addons/pro/includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php` (§7.4) and the registration edits in §7.

#### 1.2 `init.php` shape (mirror `food-beverage/init.php`)

```php
add_filter( 'wp_mcp_ai_settings_defaults', 'wp_mcp_ai_robotics_training_settings_defaults' ); // sets enable_robotics_training_toolkit = false

$settings      = get_option( 'wp_mcp_ai_settings', array() );
$is_enabled    = ! empty( $settings['enable_robotics_training_toolkit'] );
$is_base       = function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version();
$is_pro_active = defined( 'WP_MCP_AI_PRO_VERSION' );

if ( $is_enabled && ( ! $is_base || $is_pro_active ) ) {
    // require settings, standards, CPT classes, services
    // register CPTs (program/track/lesson now; others in later phases)
    // if ( is_admin() ) { require settings page; WP_MCP_AI_Robotics_Training_Settings_Page::init(); }
}
```

#### 1.3 CPT registration rules

- `public => false`, `show_ui => true`, `show_in_rest => false`, `supports => array( 'title', 'editor' )` for program/track/lesson (title only for records added later), `capability_type => 'post'`, `map_meta_cap => true`, `menu_icon` dashicons.
- Register on `init` at priority 12; check `WP_MCP_AI_Robotics_Training_Settings::is_enabled()` defensively inside `register()`.
- Two required helper methods per CPT: `register()` and `get_post_type()`; meta saved with `update_post_meta` after sanitising (no REST exposure).

#### 1.4 `WP_MCP_AI_Robotics_Training_Standards` (vocabularies)

Constants/arrays exposed via static getters (returning string values, never numeric-key enums — schema enums built from `array_values()`):
`PROGRAM_STATUS`, `LESSON_STATUS`, `LESSON_DELIVERY`, `TRACK_AUDIENCE`, `TRAINEE_ROLE`, `TRAINEE_STATUS`, `CONSENT_METHODS`, `CHECKOFF_STATUS`, `ATTENDANCE_STATUS`, `SESSION_STATUS`, `SESSION_MODE`, `REVIEW_OUTCOME`, `REVIEW_CHECKLIST_ITEMS`, `EVIDENCE_TYPES`, `RUN_FORMATS`.

#### 1.5 Curriculum service

`WP_MCP_AI_Robotics_Training_Curriculum_Service`:
- `import( int $program_id, array $catalog, bool $dry_run ): array|WP_Error`
  - validates schema (`version`, `tracks[].slug/title/lessons[].slug/title`), unique slugs per program, prerequisite slugs exist, topological cycle check;
  - upserts `mcp_ai_rt_track` and `mcp_ai_rt_lesson` by `(program_id, slug)`;
  - resolves prerequisite slugs → lesson IDs (second pass), stores `_rt_lesson_prerequisites` as int[];
  - returns `{ created: {tracks:int, lessons:int}, updated: int, skipped: int, warnings: string[] }`.
- `list_lessons( int $program_id, array $filters ): array`
- `get_lesson( int $lesson_id ): array|null`
- `coverage( int $program_id ): array` (matrix + gaps)
- `topological_order( int $program_id ): int[]|WP_Error`

#### 1.6 Acceptance (Phase 1)

- `php -l` clean; `vendor/bin/phpcs --standard=WordPress` clean on new paths.
- Settings page registration test + base+pro init-gate pin pass (§11).
- Tools section shows the checkbox in the `features` subtab and the JS toggle includes the key.
- Smoke: import seed twice → second run `updated`/`skipped`, zero duplicates; cycle fixture returns `robotics_curriculum_cycle`; `dry_run` writes nothing.

---

### Phase 2 — Trainees, checkoffs and progress (2–3 d)

#### 2.1 New files

`class-wp-mcp-ai-robotics-training-trainee-cpt.php`, `class-wp-mcp-ai-robotics-training-checkoff-cpt.php`, `class-wp-mcp-ai-robotics-training-progress-service.php`, and tools: `robotics-enroll-trainee`, `robotics-list-trainees`, `robotics-assign-lesson`, `robotics-record-checkoff`, `robotics-get-trainee-progress`, `robotics-get-my-progress`, `robotics-suggest-next-task`.

#### 2.2 Consent gate (single helper on the tool base)

```php
protected function require_trainee_consent( int $trainee_id ): true|WP_Error
```
- Reads trainee meta; if `consent_required` is off → `true`.
- If `_rt_trainee_role` is `mentor` → `true`.
- If `_rt_trainee_guardian_consent` is truthy → `true`.
- Otherwise `WP_Error( 'robotics_consent_required', ..., array( 'trainee_id' => $id ) )`.

Called by `robotics_assign_lesson`, `robotics_record_checkoff`, `robotics_mark_attendance` (and certificate issuance).

#### 2.3 Checkoff state machine

```text
assigned ──▶ in_progress ──▶ submitted ──▶ passed
                  │               │
                  └───────────────┴──▶ returned ──▶ submitted (attempt + 1)
assigned/in_progress/submitted/returned ──▶ waived (mentor, with note)
```

Rules:
- `passed` requires every rubric criterion with `required: true` to be `met: true`; `waived` bypasses rubric but requires `notes`.
- Only `returned` can transition to `submitted`/`passed` with `attempt` incremented; `assign_lesson` reuses an existing non-terminal checkoff instead of creating a duplicate.
- `rubric` keys must be a subset of the lesson's `_rt_lesson_checkoff_criteria[].id`; unknown ids → `robotics_rubric_mismatch`.
- Evidence item schema: `{ type: pr|commit|sim_log|run|video|doc|url, url?: string, label?: string, ref?: string }`. `url` is required for `pr|commit|video|doc|url`; `ref` (e.g. `run:123`) is required for `run|sim_log` when `url` is empty. URL validation: `esc_url_raw`, scheme `http|https`, host in `evidence_host_allowlist` when non-empty (exact or subdomain match: `github.com` allows `gist.github.com`? — exact match; document), max `max_evidence_urls` items.
- Sign-off stores `_rt_checkoff_mentor_id` (current user, or explicit `mentor_id` if the current user has `edit_others_posts`), `_rt_checkoff_signed_at` UTC (`gmdate('c')`), `_rt_checkoff_attempt`.

#### 2.4 Progress service (oracle)

`WP_MCP_AI_Robotics_Training_Progress_Service::summary( int $trainee_id, int $program_id ): array`

```text
published_lessons = lessons with _rt_lesson_status = published, ordered by (_rt_lesson_order, ID)
passed_ids        = checkoff lesson ids with status passed|waived for this trainee
assigned_ids      = checkoff lesson ids with status assigned|in_progress|submitted|returned
completion_pct    = count(passed_ids ∩ published) / count(published) * 100   (0.0 when denominator 0)
assigned_completion_pct = count(passed_ids ∩ assigned_ids) / count(assigned_ids) * 100 (0.0 when 0)
attendance        = rows for trainee on sessions with _rt_session_status = completed
attendance_pct    = (present + late) / count(attendance rows) * 100 (0.0 when 0)
next_lesson       = first published lesson (ordered) where all prerequisite ids ∈ passed_ids
                    AND lesson id ∉ passed_ids; null when none
competencies      = union of _rt_lesson_competencies for passed lessons (sorted)
open_returns      = checkoffs with status returned (lesson_id, attempt, notes)
evidence_count    = passed checkoffs with ≥1 evidence item
```

Rounded to 1 decimal place (`round( $x, 1 )`). The result includes a `denominators` object (`published_lessons`, `assigned_lessons`, `completed_sessions_with_attendance`) so reports can be audited. Percentile-free; cycle-free by import validation; if legacy data contains a cycle, `next_lesson` stops after visiting each lesson once.

`robotics_suggest_next_task` returns:
- `suggested_action`: `resubmit_checkoff` (if an open return exists) → `start_lesson` (next_lesson) → `all_done`;
- `next_lesson` expanded with objectives/sim_task/repo_task/criteria;
- `rationale`: `prerequisites_met[], missing_prerequisites[], open_returns[]`.

#### 2.5 Trainee PII boundary

Allowed meta: `_rt_trainee_program_id`, `_rt_trainee_handle`, `_rt_trainee_user_id`, `_rt_trainee_role`, `_rt_trainee_cohort`, `_rt_trainee_status`, `_rt_trainee_guardian_consent`, `_rt_trainee_consent_at`, `_rt_trainee_consent_by`, `_rt_trainee_consent_method`, `_rt_trainee_joined_at`, `_rt_trainee_notes`. **No email, phone, address, birthdate or guardian-contact meta keys.** `list_trainees` returns `id, handle, display_name, role, cohort, status, consent_recorded` only.

#### 2.6 Acceptance (Phase 2)

- Progress fixtures (§11.2): empty programme → 0.0; 3 lessons/2 passed; attendance with no completed sessions → 0.0; next_lesson ordering with parallel branch; competency union.
- Consent gate rejects assign/checkoff/attendance without consent when on; passes when off or mentor role; no partial writes on rejection.
- `robotics_get_my_progress`: linked user succeeds; different user / unlinked user / self-service disabled produce the three distinct errors; no `trainee_id` argument exists on the tool.

---

### Phase 3 — Sessions, attendance, code review and presets (2–3 d)

#### 3.1 New files

`...-session-cpt.php`, `...-review-cpt.php`, `...-session-service.php`, `...-review-service.php`, `...-presets.php`, tools: `robotics-schedule-session`, `robotics-list-sessions`, `robotics-mark-attendance`, `robotics-record-code-review`.

#### 3.2 Timezone contract

- `robotics_schedule_session` parses `start` / `end` with `DateTimeImmutable` (accepts offset or `Z`; a naive string is interpreted in the supplied `timezone` argument and rejected if it has no timezone and no `timezone` argument).
- Stores `_rt_session_start_utc` and `_rt_session_end_utc` as `gmdate( 'c' )` strings (UTC) plus `_rt_session_timezone` (IANA).
- Validates the IANA identifier with `DateTimeZone`; `end > start`; duration ≤ 8 h.
- Response includes `start_local` / `end_local` in session timezone, and an `ics` string (`BEGIN:VCALENDAR` … `END:VCALENDAR`, CRLF, `DTSTART`/`DTEND` in UTC `Ymd\THis\Z`, summary/text escaped) for local calendar import — no network call.
- `robotics_list_sessions` renders each session's `start_local`/`end_local` in the requester `timezone` (default: settings `default_timezone` → site timezone) and additionally echoes `program_timezone_local` and `mentor_timezone_local` when configured.
- Tests: December (`Asia/Jerusalem` UTC+2 vs `Asia/Colombo` UTC+5:30 → +3.5 h) and July (UTC+3 vs UTC+5:30 → +2.5 h).

#### 3.3 Attendance

- `_rt_session_attendance` stored as `array<{ trainee_id:int, status:string, minutes?:int, note?:string }>` (sanitised, unique trainee IDs).
- `robotics_mark_attendance` requires consent per student; `session_status` arg optionally flips the session to `completed`/`cancelled`; returns counts `{ present, late, absent, excused }`.
- Attendance only counts in `attendance_pct` for sessions in `completed` status (denominator documented in `denominators`).

#### 3.4 Code review record

- Checklist vocabulary: `naming`, `formatting`, `docs`, `units`, `constants`, `tests`, `safety`, `attribution`, `custom`; each item `{ item, met, comment }`.
- `ref` and `repo` sanitised text; URLs in `ref` validated with the evidence URL rules when they look like URLs; non-URL refs (`#123`, SHA) allowed as safe text (`sanitize_text_field`, max 200 chars).
- Outcome `approved|changes_requested|commented`; optional `checkoff_id` must belong to the same trainee/programme or → `robotics_invalid_argument`.

#### 3.5 Presets (`WP_MCP_AI_Robotics_Training_Presets`)

`static schedules(): array` — 5 presets: `robotics_weekly_session_reminder`, `robotics_weekly_checkoff_digest`, `robotics_weekly_readiness_digest`, `robotics_monthly_progress_report`, `robotics_weekly_pit_run_review` (the last belongs to Robot Companion and is filtered when `enable_robot_companion` is off). Each: `name, description, toolkit => 'robotics_training', category, icon, schedule_type => 'assistant_run', schedule, tags, schedule_data => array( 'assistant_config' => array( 'message' => '...' ) )`. Messages instruct the assistant to end without sending anything.

`static workflows(): array` — 4 presets: `robotics_lesson_cycle`, `robotics_weekly_mentor_brief`, `robotics_readiness_check`, `robot_run_triage`. Each has `name, description, category => 'robotics_training', icon, tags, nodes, edges`. Node types only `input` / `tool` / `condition` / `output`; tool nodes carry `toolSlug` + `arguments` with `{{input.key}}` templates; edges use `{ id, source, target, sourceHandle }` referencing existing node IDs (enforced by `tests/test-pro-workflow-presets.php`).

Main preset classes require the helper and return `WP_MCP_AI_Robotics_Training_Presets::schedules()` / `::workflows()` (mirroring the database presets pattern).

#### 3.6 Acceptance (Phase 3)

- Timezone tests green for Dec/Jul offsets; ICS text matches the fixture (deterministic `DTSTAMP` argument).
- Attendance consent gate; attendance totals; `completed`-only denominator.
- `tests/test-pro-workflow-presets.php` passes with the new presets; schedule preset retrieval returns robotics presets.

---

### Phase 4 — Reporting, delegations and certificates (2–3 d)

#### 4.1 Tools

- `robotics_generate_progress_report` — deterministic structured + Markdown report per trainee/cohort. No persistence; returns `reports[]`, `generated_at`, `denominators`, and `document_hint` (a suggested Document Generation tool call, not executed).
- `robotics_generate_lesson_quiz` — checks `enable_quiz_system` and CPT/class availability; builds a **draft** quiz with deterministic question stubs from lesson objectives/criteria; stores `_rt_lesson_quiz_id`; returns `robotics_quiz_system_disabled` when the quiz system is off. Verify the exact `create_quiz` question schema in `class-wp-mcp-ai-tool-create-quiz.php` before coding (do not guess the array keys).
- `robotics_issue_certificate` — eligibility check (all published lessons in track passed/waived, or all lessons carrying the requested competency codes); stores `_rt_trainee_certificates` meta entry `{ id, track_id, competencies[], title, issued_on, issued_by, issued_at }`; returns escaped HTML + Markdown (no PDF, no send).

#### 4.2 Optional integrations (all runtime-detected)

| Integration | Hook | Unavailable behaviour |
|---|---|---|
| Quiz Management | `enable_quiz_system` + `class_exists( 'WP_MCP_AI_Tool_Create_Quiz' )` / `get_post_type_object('mcp_ai_quiz')` | `robotics_quiz_system_disabled` |
| OKF | `class_exists( 'WP_MCP_AI_OKF_Reader' )` (verify name in Phase 4) | `okf_available: false` in `get_lesson`; no error |
| ECA | `enable_eca_management` (optional roster import — deferred unless Phase 0 pilot asks) | not called |
| Document Generation | Not called by tools; `document_hint` + workflow preset calls `create_*` tools separately | n/a |
| Calendar/Google | Not called by `schedule_session`; the `ics` string and workflow presets cover it | n/a |

#### 4.3 Acceptance (Phase 4)

- Report fixture snapshot identical across runs; denominators present; no model call in the code path.
- Quiz disabled → exact error code; enabled → quiz draft created once (idempotent per lesson unless `regenerate` true).
- Certificate ineligible → `robotics_certificate_not_eligible` with missing lesson IDs; eligible → record persisted, second issuance idempotent or versioned (`certificate_id` stable per trainee+track).

---

### Phase 5 — Hardening, docs and release (2–3 d)

- `vendor/bin/phpcs --standard=WordPress` clean; `php -l` every file.
- `php bin/generate-tool-capability-flags.php` → commit `ToolCapabilityFlagCatalogue.php`; `--check` passes.
- `bin/generate-tool-coverage-manifest.sh` → commit both coverage manifests (all `class-*.php` basenames, helper classes included).
- Docker PHPUnit: new suites + settings-page registration + base+pro init gate + `test-pro-workflow-presets.php` + `test-tool-registry-coverage.php` + tool schema contract.
- Toolkit-audit four-failure-class scan on the new folder.
- Docs: toolkit `README.md`, `TOOL_INDEX.md`, `TOOLS_LIST.txt`, `docs/features/robot-companion.md`, `docs/features/robotics-training.md` (or a section in the Pro docs index), changelog entry.
- Admin smoke script (settings page class loaded, `admin_menu` hooked, module registry module present, Tools checkbox in `get_fields()` + `features` subtab).

---

## 2. Feature B — Robot Companion

### Phase B0 — Pit requirements and data survey (1 d)

| # | Task | Output |
|---|---|---|
| B0.1 | Collect one real AdvantageScope CSV export, one JSON export (or equivalent), one SysId report and one exported Driver Station log (anonymise/redact team identifiers) | Sample fixtures or documented shapes |
| B0.2 | Decide the canonical import contract for B1 (Phase B1.2) and which formats are B1 vs B4 | Frozen contract in this plan §2 (Phase B1.2) |
| B0.3 | Record channel names present in the team's logs (battery voltage, loop time, CAN util, per-motor current) and their units | Channel map examples |
| B0.4 | Confirm pit-laptop hardware and an Ollama model/quant baseline (RAM/VRAM, latency) | Model baseline note in research §13 |
| B0.5 | Confirm what Cognition exports for transcripts/OCR and whether B3 needs an importer | B3 scope decision |
| B0.6 | Confirm assistant seeding pattern (mirror F&B `handle_seed_submission`) and OKF bundle write API | Task notes |

**Exit criteria:** canonical contract + fixtures committed under `tests/fixtures/run/`; B1 acceptance numbers agreed.

### Phase B1 — Run records, parsers, metrics and tools (3–4 d)

#### B1.1 Files

```text
class-wp-mcp-ai-robotics-training-run-cpt.php        # mcp_ai_rt_run
class-wp-mcp-ai-robotics-training-run-parser.php     # interface: parse( array|string $payload ): array|WP_Error
class-wp-mcp-ai-robotics-training-run-parser-csv.php
class-wp-mcp-ai-robotics-training-run-parser-json.php
class-wp-mcp-ai-robotics-training-run-metrics.php
class-wp-mcp-ai-tool-robotics-import-run-data.php
class-wp-mcp-ai-tool-robotics-list-runs.php
class-wp-mcp-ai-tool-robotics-summarize-run.php
class-wp-mcp-ai-tool-robotics-compare-runs.php
class-wp-mcp-ai-tool-robotics-pit-report.php
```

(`run-parser.php` is the interface file — one object structure per file.)

#### B1.2 Canonical import contract

Accepted `format` values: `advantagescope_csv`, `advantagescope_json`, `sysid_report`, `generic_json`. `data` is either a JSON string/object for JSON formats or CSV text (≤ `telemetry_max_rows`, default 50 000 rows, payload ≤ 1 MB) for CSV.

Normalised model after parsing:

```php
array(
    'format'   => 'advantagescope_csv',
    'channels' => array(
        '<channel name>' => array(
            'unit'         => 'V',          // normalised unit string
            'timestamps_s' => array( 0.02, 0.04, ... ), // optional per channel; shared time channel is duplicated in
            'values'       => array( 12.06, 11.98, ... ),
        ),
    ),
)
```

`channel_map` (optional argument): `{ "voltage": "<channel>", "loop_time": "<channel>", "can_utilization": "<channel>", "motor_currents": { "FL drive": "<channel>", "FR drive": "<channel>" } }`. When omitted, deterministic name/unit heuristics apply (documented in the parser): channel names matching `voltage|battery` with unit `V`; `loop.?time` with unit `ms`; `can.*util` with unit `%`; `current` with unit `A`. Channel-role discovery is echoed in the result so callers can pass an explicit `channel_map` next time.

CSV adapter details:
- first row = headers; delimiter `,` (auto-detect `;`/tab); UTF-8 only (`wp_check_invalid_utf8`/scrub);
- a timestamp column is detected by header regex `^(timestamp|time)(\s*\((s|ms)\))?$` case-insensitive; ms converted to s;
- numeric cells parsed with `floatval` after trimming; non-numeric cells become `null` and are skipped for stats with a `non_numeric_samples` warning;
- no raw payload is persisted (only the derived metrics + hash).

JSON adapter: accepts `{ columns: [...], rows: [...] }` or `{ channels: {...} }`; validates finite floats; rejects unknown shape with `robotics_unsupported_format`.

#### B1.3 Deterministic metrics (pure PHP, unit-tested)

Let `values[i]`, `ts[i]` (seconds) per role channel. Every metric result is `{ value, unit, available }` or `null` when the role channel is absent. Thresholds come from settings.

| Metric | Definition |
|---|---|
| `duration_s` | `max(ts) - min(ts)` when timestamps exist, else unavailable |
| `sample_count` | `count(values)` |
| `voltage_min_v` | `min(values)` |
| `voltage_mean_v` | `array_sum(values)/count(values)` |
| `voltage_dip_count` | number of contiguous runs of samples with `value < voltage_dip_threshold_v` |
| `voltage_time_below_threshold_s` | sum of `dt` over samples below threshold (needs timestamps; unavailable otherwise) |
| `loop_time_p95_ms` / `loop_time_p99_ms` | nearest-rank percentile: sort ascending; `idx = max(0, ceil(p/100 * n) - 1)`; `sorted[idx]` |
| `loop_time_max_ms` | `max(values)` |
| `loop_overrun_count` | count of samples `> loop_overrun_threshold_ms` (default 20.0) |
| `can_utilization_mean_pct` / `can_utilization_max_pct` | mean / max |
| `motor_current_max_a.<label>` | max per mapped motor channel |
| `motor_current_over_limit.<label>` | boolean when a stator limit is configured for that label in `stator_limits_a` |

Anomaly rules (deterministic, returned as `array<{ code, metric, value, unit, message }>`):
- `voltage_below_threshold` (dip_count > 0)
- `loop_overrun` (overrun_count > 0)
- `can_utilization_high` (max_pct ≥ `can_util_threshold_pct`, default 80)
- `motor_current_over_limit` (per label)
- `missing_channels` (role absent — one entry listing roles)

`coverage` object: `{ timestamps: bool, voltage: bool, loop_time: bool, can_utilization: bool, motor_currents: int, missing_roles: string[] }`.

Import idempotency: `hash = sha256( program_id . '|' . format . '|' . canonical_json(normalised_channels) )`; if a run with `_rt_run_hash = hash` exists and `run_id` is omitted → return the existing run with `created: false` (no duplicate).

#### B1.4 Run CPT meta

`_rt_run_program_id`, `_rt_run_label`, `_rt_run_recorded_at` (UTC `c`), `_rt_run_robot_revision`, `_rt_run_battery`, `_rt_run_notes`, `_rt_run_lesson_id`, `_rt_run_format`, `_rt_run_source_label`, `_rt_run_hash`, `_rt_run_channel_map`, `_rt_run_coverage`, `_rt_run_metrics` (array), `_rt_run_anomalies` (array), `_rt_run_pit_report` (array `{ markdown, generated_at, generated_by }`).

#### B1.5 Pit report

`robotics_pit_report` builds deterministic Markdown from 1–5 runs: header (programme, runs, revisions, dates), metrics table with units and coverage, anomalies list, comparison deltas when >1 run (via the compare service), and a "Next checks" section derived only from anomaly codes (e.g. voltage dips → check battery/connectors; loop overruns → check blocking calls). Saves `_rt_run_pit_report` on the first run when `save` is true; optional `checkoff_id` appends an evidence item `{ type: 'run', ref: 'run:<primary_run_id>', label: 'Pit report: <label>' }` after the consent + rubric gates. Returns `{ report_markdown, report_data, saved_to_run_ids }`.

#### B1.6 Acceptance (Phase B1)

- Fixture oracle (`tests/fixtures/run/expected-values.php`) reproduces every metric for a synthetic CSV and JSON (identical values ±1e-6; integer counts exact).
- Coverage: fixture missing loop-time channel → `coverage.loop_time === false`, anomaly `missing_channels` lists `loop_time`, no fatal.
- Idempotent re-import returns same run ID, `created: false`; different payload creates a new run.
- `robotics_robot_companion_disabled` when `enable_robot_companion` is false on all 5 tools.
- Compare fixture: delta signs, shared channels, missing-in-base/compare lists, no division by zero.

### Phase B2 — Knowledge bundle, pit assistant and settings panel (1–2 d)

| # | Task | Output |
|---|---|---|
| B2.1 | Create OKF bundle `robotics-companion` concepts: `controls/pid-sysid`, `controls/feedforward`, `logging/advantagekit-advantagescope`, `vision/photonvision`, `autonomous/pathplanner`, `pit/tuner-x-checks`, `pit/error-glossary`, `pit/pre-match-checklist`, `pit/battery-and-brownout`, `rules/robot-safety` (all `type: Procedure|Concept`, `status: stable`, `sources` with URLs) | Seed routine or bundled JSON called via `WP_MCP_AI_OKF_Writer` (verify API in B0); settings-page "Install knowledge bundle" action |
| B2.2 | Assistant blueprint `data/robot-companion-assistant.json` + settings-page install action (`admin_post_wp_mcp_ai_robotics_install_companion_assistant`) — assistant title "Robot Companion — Pit Assistant", tools allowlist `[robotics_list_runs, robotics_summarize_run, robotics_compare_runs, okf_search, okf_read_concept, okf_browse]` (+ `robotics_pit_report` opt-in), provider/model default from settings, system prompt rules: advisory only, quote tool-returned numbers, cite run IDs, never fabricate readings, never claim robot control, ask before saving | Blueprint JSON + admin_post handler + test |
| B2.3 | "Robot Companion" settings section on the toolkit settings page (provider, model, thresholds, stator limits map, save/validate) | Fields + sanitiser round-trip test |
| B2.4 | Add the weekly *Pit run review* schedule preset and the `robot_run_triage` workflow preset (filtered when the sub-toggle is off) | Preset entries + tests |
| B2.5 | `docs/features/robot-companion.md` (workflow: export log → import → summarize → compare → pit report → save/debrief; Ollama setup; rules/boundaries; troubleshooting) | Doc |

Assistant seeding mirrors `WP_MCP_AI_Fnb_Settings_Page::handle_seed_submission()` (inspect the exact assistant meta keys before coding — do not guess).

#### B2 acceptance

- No-network smoke: load the settings page handler; with an Ollama-configured model base URL in settings the assistant install succeeds; the rendered docs/instructions require no outbound call.
- Installing twice is idempotent (same assistant ID updated, not duplicated).
- Settings sanitiser rejects non-IANA timezone, negative thresholds, non-numeric stator limits.

### Phase B3 — Cognition capture path (1–2 d)

| # | Task | Output |
|---|---|---|
| B3.1 | Document the pit capture workflow: dictate debrief in Cognition → export/copy transcript → paste into a run note (`robotics_import_run_data` `notes` update or a small `wp mcp-ai robotics note` helper) or session note; OCR a Driver Station screenshot → text → error-glossary lookup via the pit assistant | `docs/features/robot-companion.md` §Cognition |
| B3.2 | If B0 showed Cognition exports are hard to move manually, add a minimal CLI/importer (`wp mcp-ai robotics import-capture --file=... --run=<id>`) that appends transcript/OCR text to `_rt_run_notes` / session notes (no new tool slug; WP-CLI command class under `addons/pro/includes/cli/` or a tiny admin_post on the settings page — decide in B3 based on B0) | Only if needed |
| B3.3 | Verify no automatic upload: capture text stays local; run notes remain private CPT meta | Test asserting no HTTP call in the capture path |

### Phase B4 — Gated: native `.wpilog` / read-only NT4 pit capture (2–4 d, only if demanded)

Two independent, separately gated sub-items. Neither is part of the 17–27 dev-day total; both start only on an explicit owner decision.

#### B4a — Native binary `.wpilog` parser (offline)

- Optional pure-PHP (or fixture-backed) WPILOG reader producing the same B1 run-record shape from an exported `.wpilog` file. No connection to the robot; all Phase B1 boundaries and privacy rules apply unchanged.

#### B4b — Read-only NT4 pit capture sidecar (conditions sketch)

The WordPress plugin still **never connects to NetworkTables**. A separate, optional, open-source sidecar performs a **time-boxed, read-only NT4 subscriber capture** on the pit laptop and writes a **B1-format snapshot file** (CSV/JSON, same schema as an AdvantageScope export). The operator then imports that snapshot with the existing `robotics_import_run_data` — so the plugin's attack surface, data path and AI tool surface do not change.

**Gate conditions (all required before the feature can be enabled):**

1. **Rules review, per season.** A written review against the *current-season* FRC Game Manual (today: 2026 REBUILT, Version TU22, rule-by-rule table in research §7.1) is signed off in `docs/features/robot-companion.md`; re-review at every Kickoff before enabling. If any rule makes the tap ambiguous at an event, the feature stays off.
2. **Never in-match / never on the field.** Pit-laptop use only, robot tethered per E303 and outside FIELD/PRACTICE AREAS; never on the OPERATOR CONSOLE, never over the arena network, never during AUTO or a MATCH (R702, R704, R706, R707, R901, R905, G104, G402, G422, G207, G302). No match workflow calls the capture path.
3. **Transport: wired tether only, local only.** Direct Ethernet between the pit laptop and the team's own robot/radio tether; no Wi-Fi, no hotspot/ad-hoc AP (E301), no connecting to other teams/FIRST networks (E302), no venue/internet dependency (E109). Sidecar binds loopback only; the WordPress side only reads a local snapshot file the operator imports.
4. **Read-only by construction.** Subscriber-only NT4 client (`startClient4` + topic subscriptions only). No publisher/entry/set APIs, no RPC, no command topics. NT4 has no per-client write restriction, so a static denylist test + code review + process isolation enforce it; an NT simulator test asserts zero publishes. Allowlisted topic prefixes only (e.g. telemetry/log tables), bounded capture window (default 60 s, hard cap) and bounded sample count.
5. **Disabled-only by default.** v1 captures while the ROBOT is DISABLED (robot code still publishes telemetry); enabled capture is out of scope — teams that need enabled live views use AdvantageScope/Elastic. Any enabled bench test is the team's own E107/E604/E605 process, not the tool's.
6. **Explicit, off-by-default activation.** New setting `enable_robot_companion_live_tap` (default off) nested under `enable_robot_companion`; operator confirmation checkbox ("Pit only — robot tethered, disabled, on blocks, spotter ready at the disable switch"); UI banner in settings/reports; no auto-start, no scheduled capture, auto-stop at window end; hard kill on `Stop`.
7. **Data handling unchanged.** Snapshot imports as a normal B1 run (SHA-256 only, capped metrics, private `mcp_ai_rt_run` meta, retention setting); no raw stream stored; no off-site upload; LLM still only narrates deterministic tool output.
8. **Distribution and rollback.** Sidecar is a separately installed optional tool (documented pinned version, no plugin ZIP bloat), no telemetry; disabling the setting removes all launch/UI hooks and leaves B1–B3 untouched.

**Acceptance tests (B4b):** static scan that the sidecar source contains no NT publish/set/entry/RPC API calls; loopback-only binding; time-box and sample caps; B1 schema round-trip from the snapshot; zero robot-write assertions against a local NT4 test server; UI gate tests (setting off → no capture surface, no tool exposure).

---

## 3. Feature A tool contracts (19 tools)

Conventions for every tool: implements `WP_MCP_AI_Tool_Interface`, `WP_MCP_AI_Tool_Capability_Flags_Interface`, `WP_MCP_AI_Tool_Usage_Guidance_Interface`; extends `WP_MCP_AI_Robotics_Training_Tool_Base`; `requires_base_pro()` returns `true`; literal `get_capability_flags()`; canonical envelope; sanitise at entry (`sanitize_text_field`, `sanitize_key`, `absint`, `sanitize_textarea_field`, `esc_url_raw`) and escape at output; `get_parameters_schema()` uses `additionalProperties => false` where practical; string enums built from `array_values()` of the standards vocabularies.

Capability shorthand used below: **M** = `edit_posts`; **R** = `read`; **S** = self-service (`read` + ownership check + `allow_self_service_progress`).

| # | Slug | Cap. | Literal flags | Key args | Returns (success envelope) | Principal errors |
|---|---|---|---|---|---|---|
| 1 | `robotics_create_program` | M | pro, write, local-only, database-write, requires-capability, state-changing | `program_id?`, `name`, `slug?`, `season?`, `team_number?`, `team_name?`, `timezone?`, `mentor_timezone?`, `source_url?`, `status?` | `{ program }` | `robotics_invalid_timezone`, `robotics_program_exists` |
| 2 | `robotics_import_curriculum` | M | pro, write, local-only, database-write, idempotent, requires-capability, state-changing | `program_id`, `source` = `seed\|payload`, `catalog?`, `dry_run?` | `{ created, updated, skipped, warnings, dry_run }` | `robotics_invalid_catalog`, `robotics_curriculum_cycle`, `robotics_unknown_prerequisite`, `robotics_program_not_found` |
| 3 | `robotics_list_lessons` | R | pro, read-only, local-only, database-read, requires-capability | `program_id?`, `track_id?`, `status?`, `limit?` | `{ lessons[], total }` | `robotics_program_not_found` |
| 4 | `robotics_get_lesson` | R | pro, read-only, local-only, database-read, requires-capability | `lesson_id` or `slug` (+ `program_id?`) | `{ lesson, prerequisites[], next_lesson?, okf_available }` | `robotics_lesson_not_found` |
| 5 | `robotics_get_curriculum_coverage` | M | pro, read-only, local-only, database-read, requires-capability | `program_id`, `format?` = `json\|markdown` | `{ lessons_count, competencies{}, standards{}, gaps{} , markdown? }` | `robotics_program_not_found` |
| 6 | `robotics_enroll_trainee` | M | pro, write, local-only, database-write, requires-capability, state-changing, pii-data | `program_id?`, `trainee_id?`, `handle`, `display_name?`, `role?`, `cohort?`, `status?`, `user_id?`, `guardian_consent?`, `consent_method?`, `consent_date?` | `{ trainee }` | `robotics_trainee_exists`, `robotics_consent_method_required`, `robotics_user_not_found` |
| 7 | `robotics_list_trainees` | M | pro, read-only, local-only, database-read, requires-capability, pii-data | `program_id?`, `cohort?`, `role?`, `status?`, `consent?` = `any\|recorded\|pending`, `limit?` | `{ trainees[], total }` (minimal fields) | `robotics_program_not_found` |
| 8 | `robotics_assign_lesson` | M | pro, write, local-only, database-write, idempotent, requires-capability, state-changing | `lesson_id` or `track_id`; `trainee_ids[]` or `cohort`; `due_at?` | `{ assigned, skipped, checkoffs[] }` | `robotics_consent_required`, `robotics_lesson_not_found`, `robotics_trainee_not_found` |
| 9 | `robotics_record_checkoff` | M | pro, write, local-only, database-write, requires-capability, state-changing | `checkoff_id` or (`trainee_id` + `lesson_id`); `status`; `rubric?`; `evidence?[]`; `notes?`; `mentor_id?` | `{ checkoff, progress }` | `robotics_consent_required`, `robotics_rubric_mismatch`, `robotics_required_criteria_unmet`, `robotics_invalid_evidence_url`, `robotics_evidence_limit_exceeded`, `robotics_invalid_status` |
| 10 | `robotics_get_trainee_progress` | M | pro, read-only, local-only, database-read, requires-capability, pii-data | `trainee_id`, `program_id?` | `{ trainee, program_id, completion_pct, assigned_completion_pct, attendance_pct, lessons{}, competencies_earned[], next_lesson?, evidence_count, open_returns[], denominators{} }` | `robotics_trainee_not_found` |
| 11 | `robotics_get_my_progress` | S | pro, read-only, local-only, database-read, requires-capability | `program_id?` | same summary as #10 | `robotics_self_service_disabled`, `robotics_trainee_not_linked` |
| 12 | `robotics_suggest_next_task` | M | pro, read-only, local-only, database-read, requires-capability, idempotent | `trainee_id`, `program_id?` | `{ suggested_action, next_lesson?, open_returns[], rationale{} }` | `robotics_trainee_not_found` |
| 13 | `robotics_schedule_session` | M | pro, write, local-only, database-write, requires-capability, state-changing | `session_id?`, `program_id?`, `lesson_id?`, `title?`, `start`, `end`, `timezone?`, `mode?`, `location?`, `meeting_url?`, `mentor_ids?[]` | `{ session, ics }` | `robotics_invalid_timezone`, `robotics_invalid_time_range`, `robotics_lesson_not_found` |
| 14 | `robotics_list_sessions` | R | pro, read-only, local-only, database-read, requires-capability | `program_id?`, `from?`, `to?`, `timezone?`, `status?`, `limit?` | `{ sessions[], timezone, program_timezone }` | `robotics_invalid_timezone`, `robotics_program_not_found` |
| 15 | `robotics_mark_attendance` | M | pro, write, local-only, database-write, idempotent, requires-capability, state-changing | `session_id`, `records[]` (`trainee_id`, `status`, `minutes?`, `note?`), `session_status?` | `{ session_id, counts{}, attendance[] }` | `robotics_consent_required`, `robotics_session_not_found`, `robotics_trainee_not_found` |
| 16 | `robotics_record_code_review` | M | pro, write, local-only, database-write, requires-capability, state-changing | `program_id?`, `trainee_id`, `checkoff_id?`, `repo`, `ref`, `items[]`, `outcome`, `comment?` | `{ review }` | `robotics_trainee_not_found`, `robotics_invalid_argument` |
| 17 | `robotics_generate_progress_report` | M | pro, read-only, local-only, database-read, requires-capability, idempotent | `program_id?`, `trainee_ids[]` or `cohort`; `format?` = `json\|markdown\|both`, `include_attendance?`, `include_evidence?` | `{ reports[], generated_at, denominators{}, document_hint }` | `robotics_trainee_not_found` |
| 18 | `robotics_generate_lesson_quiz` | M | pro, write, local-only, database-write, requires-capability, state-changing | `lesson_id`, `question_count?`, `passing_score?`, `dry_run?`, `regenerate?` | `{ quiz_id, lesson_id, questions_created, linked }` | `robotics_quiz_system_disabled`, `robotics_lesson_not_found` |
| 19 | `robotics_issue_certificate` | M | pro, write, local-only, database-write, requires-capability, state-changing | `trainee_id`, `track_id` or `competency_codes[]`, `title?`, `issued_on?`, `dry_run?` | `{ certificate }` | `robotics_certificate_not_eligible`, `robotics_consent_required`, `robotics_trainee_not_found` |

## 4. Feature B tool contracts (5 tools)

All Feature B tools first check `WP_MCP_AI_Robotics_Training_Settings::is_robot_companion_enabled()`; if false → `WP_Error( 'robotics_robot_companion_disabled' )`.

| # | Slug | Cap. | Literal flags | Key args | Returns | Principal errors |
|---|---|---|---|---|---|---|
| 20 | `robotics_import_run_data` | M | pro, write, local-only, database-write, idempotent, requires-capability, state-changing | `program_id?`, `run_id?`, `label`, `robot_revision?`, `recorded_at?`, `battery?`, `notes?`, `lesson_id?`, `format` (`advantagescope_csv\|advantagescope_json\|sysid_report\|generic_json`), `data` (string/object), `channel_map?`, `dry_run?` | `{ run_id, created, summary{}, coverage{}, anomalies[], warnings[] }` | `robotics_robot_companion_disabled`, `robotics_unsupported_format`, `robotics_invalid_run_data`, `robotics_run_too_large` |
| 21 | `robotics_list_runs` | R | pro, read-only, local-only, database-read, requires-capability | `program_id?`, `lesson_id?`, `from?`, `to?`, `limit?` | `{ runs[], total }` | `robotics_robot_companion_disabled` |
| 22 | `robotics_summarize_run` | R | pro, read-only, local-only, database-read, requires-capability | `run_id` | `{ run, metrics, anomalies[], coverage{} }` | `robotics_run_not_found`, `robotics_robot_companion_disabled` |
| 23 | `robotics_compare_runs` | R | pro, read-only, local-only, database-read, requires-capability | `base_run_id`, `compare_run_id` | `{ base, compare, deltas[], shared_metrics[], missing_in_base[], missing_in_compare[] }` | `robotics_run_not_found`, `robotics_robot_companion_disabled` |
| 24 | `robotics_pit_report` | M | pro, write, local-only, database-write, requires-capability, state-changing | `program_id?`, `run_ids[]` (1–5), `title?`, `save?` (default true), `checkoff_id?` | `{ report_markdown, report_data, saved_to_run_ids[], checkoff_id? }` | `robotics_run_not_found`, `robotics_consent_required`, `robotics_robot_companion_disabled` |

---

## 5. Data schema (CPTs + meta)

All CPTs: `public => false`, `show_ui => true`, `show_in_rest => false`, `supports => array( 'title' )` unless noted; capability_type `post`; one class per CPT with `register()` + `get_post_type()`.

### 5.1 `mcp_ai_rt_program` (supports title, editor)

| Meta | Type | Sanitise | Notes |
|---|---|---|---|
| `_rt_program_slug` | string | `sanitize_title` | unique per site |
| `_rt_program_season` | string | `sanitize_text_field` | e.g. `2027` |
| `_rt_team_number` | string | `sanitize_text_field` | |
| `_rt_team_name` | string | `sanitize_text_field` | |
| `_rt_program_timezone` | string IANA | validated `DateTimeZone` | default settings/site |
| `_rt_mentor_timezone` | string IANA | validated | optional |
| `_rt_program_status` | enum | standards | `draft\|active\|archived` |
| `_rt_program_source_url` | url | `esc_url_raw` | optional |

### 5.2 `mcp_ai_rt_track` (supports title, editor)

`_rt_track_program_id` int · `_rt_track_slug` sanitize_title · `_rt_track_order` int · `_rt_track_audience` enum `basic|intermediate|advanced` · `_rt_track_estimated_minutes` int · `_rt_track_prerequisites` string[] (track/lesson slugs, informational).

### 5.3 `mcp_ai_rt_lesson` (supports title, editor)

| Meta | Type | Notes |
|---|---|---|
| `_rt_lesson_program_id` | int | |
| `_rt_lesson_track_id` | int | |
| `_rt_lesson_slug` | string | unique per programme |
| `_rt_lesson_order` | int | |
| `_rt_lesson_status` | enum | `draft\|published\|retired` |
| `_rt_lesson_delivery` | enum | `live\|async\|both` |
| `_rt_lesson_duration_minutes` | int | |
| `_rt_lesson_objectives` | string[] | |
| `_rt_lesson_prerequisites` | int[] | resolved lesson IDs |
| `_rt_lesson_source_urls` | string[] | `esc_url_raw` |
| `_rt_lesson_standards` | string[] | tokens (`first:*`, `wpilib:*`, `frc-971:*`) |
| `_rt_lesson_competencies` | string[] | codes (`CTRL-xx`) |
| `_rt_lesson_sim_task` | string | `sanitize_textarea_field` |
| `_rt_lesson_repo_task` | string | `sanitize_textarea_field` |
| `_rt_lesson_checkoff_criteria` | array<{id,label,type,required,weight}> | `type` ∈ `explain\|sim_task\|repo_task\|quiz\|custom` |
| `_rt_lesson_quiz_id` | int | 0 = none |
| `_rt_lesson_okf_concept` | string | optional pointer |

### 5.4 `mcp_ai_rt_trainee` (supports title only)

`_rt_trainee_program_id` int · `_rt_trainee_handle` string (unique per programme) · `_rt_trainee_user_id` int (0 = none) · `_rt_trainee_role` enum `student|mentor` · `_rt_trainee_cohort` string · `_rt_trainee_status` enum `active|inactive|graduated` · `_rt_trainee_guardian_consent` bool · `_rt_trainee_consent_at` UTC `c` · `_rt_trainee_consent_by` int · `_rt_trainee_consent_method` enum `written|electronic|in_person` · `_rt_trainee_joined_at` UTC `c` · `_rt_trainee_notes` textarea (mentor-only) · `_rt_trainee_certificates` array<{id,track_id,competencies[],title,issued_on,issued_by,issued_at}>.

### 5.5 `mcp_ai_rt_checkoff` (supports title only)

`_rt_checkoff_program_id` int · `_rt_checkoff_trainee_id` int · `_rt_checkoff_lesson_id` int · `_rt_checkoff_status` enum · `_rt_checkoff_rubric` array<{criterion_id,met,comment}> · `_rt_checkoff_evidence` array<{type,url?,label?,ref?}> · `_rt_checkoff_mentor_id` int · `_rt_checkoff_assigned_at` UTC `c` · `_rt_checkoff_signed_at` UTC `c` · `_rt_checkoff_attempt` int (≥1) · `_rt_checkoff_notes` textarea · `_rt_checkoff_due_at` UTC `c` (optional).

### 5.6 `mcp_ai_rt_session` (supports title, editor)

`_rt_session_program_id` int · `_rt_session_lesson_id` int (0 = office hours) · `_rt_session_start_utc` UTC `c` · `_rt_session_end_utc` UTC `c` · `_rt_session_timezone` string IANA · `_rt_session_mode` enum `online|in_person|hybrid` · `_rt_session_location` string · `_rt_session_meeting_url` url · `_rt_session_mentors` int[] · `_rt_session_status` enum `scheduled|completed|cancelled` · `_rt_session_recording_url` url · `_rt_session_attendance` array<{trainee_id,status,minutes?,note?}> · `_rt_session_external_event_id` string.

### 5.7 `mcp_ai_rt_review` (supports title only)

`_rt_review_program_id` int · `_rt_review_trainee_id` int · `_rt_review_checkoff_id` int (0 = none) · `_rt_review_repo` string · `_rt_review_ref` string · `_rt_review_checklist` array<{item,met,comment}> · `_rt_review_outcome` enum `approved|changes_requested|commented` · `_rt_review_reviewer_id` int · `_rt_review_comment` textarea · `_rt_review_created_at` UTC `c`.

### 5.8 `mcp_ai_rt_run` (Feature B; supports title only)

`_rt_run_program_id` int · `_rt_run_label` string · `_rt_run_recorded_at` UTC `c` · `_rt_run_robot_revision` string · `_rt_run_battery` string · `_rt_run_notes` textarea · `_rt_run_lesson_id` int · `_rt_run_format` enum run formats · `_rt_run_source_label` string · `_rt_run_hash` sha256 · `_rt_run_channel_map` array · `_rt_run_coverage` array · `_rt_run_metrics` array · `_rt_run_anomalies` array · `_rt_run_pit_report` array{markdown,generated_at,generated_by}.

**Never persisted:** raw CSV/JSON rows, raw log payloads, file uploads. Only the hash + derived metrics/anomalies/coverage.

### 5.9 Audit events

When the existing activity/error logger is available (`WP_MCP_AI_Logger` or equivalent — verify name in Phase 2), write an entry (no PII) for: `checkoff_signed`, `checkoff_returned`, `consent_recorded`, `certificate_issued`, `report_generated`, `run_imported`, `pit_report_saved`. Include actor ID, object IDs, UTC time.

---

## 6. Settings schema

Option: `wp_mcp_ai_robotics_training_settings` (group `wp_mcp_ai_robotics_training_settings_group`, page `wp-mcp-ai-robotics-training`).

| Key | Type | Default | Sanitise | Used by |
|---|---|---|---|---|
| `default_program_id` | int | 0 | `absint` | tools omitting `program_id` |
| `default_timezone` | string IANA | `''` (site) | `DateTimeZone` validate | session rendering |
| `mentor_timezone` | string IANA | `''` | `DateTimeZone` validate | dual display |
| `consent_required` | bool | `true` | `(bool)` | consent gate |
| `allow_self_service_progress` | bool | `false` | `(bool)` | `robotics_get_my_progress` |
| `default_quiz_pass_threshold` | int 0–100 | `80` | clamp | quiz generation |
| `evidence_host_allowlist` | string[] | `['github.com']` | host normalise, drop invalid; empty = allow any http(s) | evidence validation |
| `max_evidence_urls` | int 1–50 | `10` | clamp | evidence validation |
| `retention_days` | int ≥0 | `0` (keep) | `absint` | daily prune of session `_rt_session_recording_url` + attendance notes on completed sessions older than N days |
| `enable_robot_companion` | bool | `true` | `(bool)` | Feature B gate |
| `pit_model_provider` | enum `ollama\|lm_studio\|nvoos` | `ollama` | allowlist | blueprint/settings hints |
| `pit_model` | string | `''` | `sanitize_text_field` | blueprint/settings hints |
| `voltage_dip_threshold_v` | float | `11.5` | `floatval` ≥0 | run metrics |
| `loop_overrun_threshold_ms` | float | `20.0` | `floatval` ≥0 | run metrics |
| `can_util_threshold_pct` | float | `80.0` | `floatval` 0–100 | run anomalies |
| `stator_limits_a` | map<string,float> | `{}` | label `sanitize_text_field`, value `floatval` ≥0 | run metrics |
| `telemetry_max_rows` | int 100–200000 | `50000` | clamp | import guard |

`WP_MCP_AI_Robotics_Training_Settings::get_all()`, `get( $key, $fallback )`, `is_enabled()` (reads `wp_mcp_ai_settings['enable_robotics_training_toolkit']`), `is_robot_companion_enabled()` (toolkit enabled + `enable_robot_companion`), `defaults()`.

---

## 7. Registration checklist (every surface, exact files)

| # | File | Change |
|---|---|---|
| 1 | `addons/pro/includes/class-wp-mcp-ai-pro-module-registry.php` | `$conditional_toolkits['robotics_training'] = 'Robotics Training';` and `$dir_map['robotics_training'] = 'robotics-training';` |
| 2 | `addons/pro/mcp-ai-wpoos-pro.php` (`wp_mcp_ai_pro_register_tools`) | Gated block: `if ( ! empty( $settings['enable_robotics_training_toolkit'] ) ) { $robotics_tools = array( 'WP_MCP_AI_Tool_Robotics_Create_Program' => WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-tool-robotics-create-program.php', … all 24 … ); $pro_tools = array_merge( $pro_tools, $robotics_tools ); }` |
| 3 | `includes/admin/sections/class-wp-mcp-ai-section-tools.php` | (a) `get_fields()` checkbox `enable_robotics_training_toolkit`; (b) add key to `get_subtab_groups()['features']['fields']`; (c) `get_toolkit_memory_requirements()` → `48` (24 tools + CPTs + parsers); (d) `render_features_footer()` JS selector list `input[name="wp_mcp_ai_settings[enable_robotics_training_toolkit]"]` |
| 4 | `addons/pro/includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php` | `init()` hooks `admin_menu` + `admin_init` + `admin_post_wp_mcp_ai_robotics_install_companion_assistant` + `admin_post_wp_mcp_ai_robotics_install_knowledge`; `add_submenu_page( 'nvoos-pro-dashboard', …, 'wp-mcp-ai-robotics-training', … )`; sections General/Safeguarding/Team Academy/Robot Companion/Knowledge & Evidence; read-only Programme overview panel; loaded from `init.php` inside the enable gate |
| 5 | `includes/admin/class-wp-mcp-ai-pro-settings.php` | Label in `get_individual_toolkit_status()` (`enable_robotics_training_toolkit => 'Robotics Training Toolkit'`) + details block `'robotics_training_toolkit' => array( name, description, enabled, category 'specialized', tools_count 24, tools[] )` |
| 6 | `addons/pro/includes/cli/class-wp-mcp-ai-pro-toolkit-settings-map.php` | `'enable_robotics_training_toolkit' => 'Robotics Training Toolkit'` in `TOOLKITS` (shared by `wp mcp-ai toolkit` and `wp mcp-ai pro status`; verify no separate literal list remains in the status command) |
| 7 | `addons/pro/includes/class-wp-mcp-ai-pro-schedule-presets.php` | Merge `self::get_robotics_training_presets()` in `get_presets()`; method requires `class-wp-mcp-ai-robotics-training-presets.php` and returns `schedules()` |
| 8 | `addons/pro/includes/class-wp-mcp-ai-pro-workflow-presets.php` | Merge `self::get_robotics_training_presets()` in `get_presets()`; returns `workflows()` (all presets have `edges`) |
| 9 | `addons/schedule-anything-platform/includes/class-sa-toolkit-manager.php` (optional) | `TOOLKIT_FLAGS['robotics-training'] = 'enable_robotics_training_toolkit'` + `TOOLKIT_ORDER` entry (only if SA exposure is wanted) |
| 10 | `bin/generate-tool-coverage-manifest.sh` | Run and commit `tests/tools/.coverage-manifest.txt` + `addons/pro/tests/tools/.coverage-manifest.txt` (every `class-*.php` basename, helpers included) |
| 11 | `php bin/generate-tool-capability-flags.php` | Regenerate `lib/core/src/Domain/Service/Safety/ToolCapabilityFlagCatalogue.php`; `--check` green |
| 12 | `addons/pro/includes/admin/class-wp-mcp-ai-unified-blueprints-page.php` (optional) | Only if blueprint examples are shipped: add `'robotics-training' => array( 'enable_robotics_training_toolkit' )` |

Also run `php bin/sync-toolkit-manifests.php --check` (no manifest family is added, so this should remain a no-op) and `php bin/audit-admin-manifests.php`.

---

## 8. Seed curriculum (`data/controls-foundations-2027.json`)

### 8.1 JSON schema

```json
{
  "version": "1.0.0",
  "program_defaults": { "timezone": "Asia/Colombo", "mentor_timezone": "Asia/Jerusalem" },
  "tracks": [
    {
      "slug": "controls-foundations",
      "title": "Controls Foundations",
      "order": 0,
      "audience": "basic",
      "estimated_minutes": 660,
      "prerequisites": [],
      "lessons": [
        {
          "slug": "00-intro-control",
          "title": "Intro to Control — What the Subteam Does",
          "order": 0,
          "duration_minutes": 60,
          "delivery": "live",
          "status": "published",
          "objectives": [ "Explain what the controls subteam owns", "Describe the robot control loop" ],
          "prerequisites": [],
          "source_urls": [ "https://www.firstinspires.org/resources/library/frc/team-management-resources" ],
          "standards": [ "first:team-management", "frc-971:lesson-01" ],
          "competencies": [ "CTRL-00" ],
          "sim_task": "Run the WPILib simulator and drive a differential drivetrain.",
          "repo_task": "Create a branch, add a one-line README update, open a PR.",
          "checkoff_criteria": [
            { "id": "explain", "label": "Explains the control loop and subteam role", "type": "explain", "required": true, "weight": 1.0 },
            { "id": "repo", "label": "Branch + PR created and reviewed", "type": "repo_task", "required": true, "weight": 1.0 },
            { "id": "quiz", "label": "Intro quiz passed", "type": "quiz", "required": false, "weight": 1.0 }
          ]
        }
      ]
    }
  ]
}
```

### 8.2 Lesson catalogue (11 lessons; prerequisites are slugs, resolved to IDs at import)

| Order | Slug | Title | Prereqs (slugs) | Competency | Standards tokens (examples) |
|---|---|---|---|---|---|
| 0 | `00-intro-control` | Intro to Control — What the Subteam Does | — | `CTRL-00` | `first:team-management`, `frc-971:lesson-01` |
| 1 | `01-git-wpilib-hardware` | Git & GitHub, WPILib, Motors, Sensors, Driver Station | `00-intro-control` | `CTRL-01` | `first:programming-101`, `wpilib:basics`, `frc-971:lesson-01` |
| 2 | `02-control-i-motors` | Control I — Motors, Control Modes, Current Limits, Tuner X, Units | `01-git-wpilib-hardware` | `CTRL-02` | `wpilib:motor-control`, `wpilib:units` |
| 3 | `03-control-ii-pid-sysid` | Control II — PID, Feedforward, Motion Profiling, SysId | `02-control-i-motors` | `CTRL-03` | `wpilib:controls-tuning`, `wpilib:sysid` |
| 4 | `04-commands` | Commands — Scheduler, Bindings, Triggers, Debounce | `03-control-ii-pid-sysid` | `CTRL-04` | `wpilib:command-based` |
| 5 | `05-logging` | Logging — AdvantageKit, AdvantageScope, Elastic | `04-commands` | `CTRL-05` | `advantagekit:logging`, `frc-971:lesson-02` |
| 6 | `06-swerve` | Swerve — Kinematics, IMU, Odometry, Field vs Robot Relative | `05-logging` | `CTRL-06` | `wpilib:swerve`, `frc-971:lesson-05` |
| 7 | `07-vision` | Vision — AprilTags, PhotonVision, Pose Estimation, Multi-tag | `06-swerve` | `CTRL-07` | `wpilib:vision`, `photonvision:pipelines` |
| 8 | `08-simulation` | Simulation — WPILib Simulation, MapleSim, Unit Tests | `05-logging` | `CTRL-08` | `wpilib:simulation`, `wpilib:unit-testing`, `frc-971:lesson-02` |
| 9 | `09-autonomous` | Autonomous — PathPlanner, Named Commands, Auto Factory | `06-swerve`, `08-simulation` | `CTRL-09` | `wpilib:autonomous`, `pathplanner:basics`, `frc-971:lesson-06` |
| 10 | `10-ai-coding-agents` | AI Coding Agents — Reviewer Discipline and Safe Workflow | `01-git-wpilib-hardware` | `CTRL-10` | `first:programming-101`, `frc-971:expectations` |

Every lesson carries the 4 standard criteria ids (`explain` required, `sim` required, `repo` required, `quiz` optional); lesson 0 replaces `sim` with `repo`-style setup, documented in the JSON.

---

## 9. Presets specification

### 9.1 Schedule presets (`toolkit => 'robotics_training'`)

| ID | Cadence | Message intent (assistant_run) |
|---|---|---|
| `robotics_weekly_session_reminder` | weekly | `robotics_list_sessions` for the next 7 days; draft a reminder in the trainee/mentor timezones. Do not send. |
| `robotics_weekly_checkoff_digest` | weekly | `robotics_list_trainees` (cohort), `robotics_get_trainee_progress` + `robotics_suggest_next_task`; summarise open returns and next lessons. Do not send. |
| `robotics_weekly_readiness_digest` | weekly | `robotics_get_curriculum_coverage` + progress; list missing checkoffs and upcoming sessions. Do not send. |
| `robotics_monthly_progress_report` | monthly | `robotics_list_trainees` (cohort) → `robotics_generate_progress_report` (markdown) + `robotics_get_curriculum_coverage`; present figures and coverage gaps as a draft. Do not send. |
| `robotics_weekly_pit_run_review` (Feature B) | weekly | `robotics_list_runs` (last 7 days) → `robotics_summarize_run` / `robotics_compare_runs` → `robotics_pit_report` draft. Do not send. |

### 9.2 Workflow presets (`category => 'robotics_training'`)

| ID | Nodes (ids) | Edges |
|---|---|---|
| `robotics_lesson_cycle` | `input` (lesson_id, trainee_ids) → `tool` `robotics_get_lesson` → `tool` `robotics_suggest_next_task` → `tool` `robotics_generate_progress_report` → `output` | `e1: input→get_lesson`, `e2: get_lesson→suggest`, `e3: suggest→report`, `e4: report→output` |
| `robotics_weekly_mentor_brief` | `input` (program_id, cohort) → `tool` `robotics_get_curriculum_coverage` → `tool` `robotics_generate_progress_report` → `output` | `e1`, `e2`, `e3` |
| `robotics_readiness_check` | `input` (program_id, cohort) → `tool` `robotics_get_curriculum_coverage` → `tool` `robotics_list_lessons` → `output` | `e1`, `e2`, `e3` |
| `robot_run_triage` (Feature B) | `input` (program_id, run_ids) → `tool` `robotics_summarize_run` → `tool` `robotics_compare_runs` → `tool` `robotics_pit_report` → `output` | `e1`, `e2`, `e3`, `e4` |

Each node: `id`, `type`, `position`, `data` (`label`, and for tool nodes `toolSlug` + `arguments` using `{{input.key}}`). `sourceHandle` on edges uses the default output handle. Validated by `tests/test-pro-workflow-presets.php`.

---

## 10. Robot Companion assistant blueprint (`data/robot-companion-assistant.json`)

```json
{
  "slug": "robotics-companion-pit-assistant",
  "title": "Robot Companion — Pit Assistant",
  "description": "Offline pit assistant for FRC robot runs: deterministic run summaries, comparisons and team knowledge.",
  "provider": "ollama",
  "model": "",
  "temperature": 0.2,
  "tools": [
    "robotics_list_runs",
    "robotics_summarize_run",
    "robotics_compare_runs",
    "okf_search",
    "okf_read_concept",
    "okf_browse"
  ],
  "optional_tools": [ "robotics_pit_report" ],
  "system_prompt": "You are the pit assistant for a robotics team. You are advisory only: you never control a robot, never claim to send commands, and never invent sensor values. Every number you quote must come from a tool result (robotics_summarize_run, robotics_compare_runs, okf_read_concept) and you cite the run ID or concept it came from. If a channel is missing, say so. When asked to save a report, confirm first unless the mentor has already asked. Keep answers short, use units, and suggest the next check.",
  "knowledge_bundle": "robotics-companion"
}
```

The install action (`admin_post_wp_mcp_ai_robotics_install_companion_assistant`) creates/updates one assistant (idempotent by slug meta) using the same assistant meta pattern as F&B's `handle_seed_submission()` (verify keys in B0).

---

## 11. Tests and CI gates

### 11.1 Test files

| File | Covers |
|---|---|
| `addons/pro/tests/test-robotics-training-settings-page-registration.php` | submenu under `nvoos-pro-dashboard`; settings registered; sanitiser round-trip; init-gate loads page when enabled (mirror `test-fnb-settings-page-registration.php`) |
| `tests/basepro/test-basepro-robotics-training-init.php` | base+pro init gate (mirror `test-basepro-fnb-init.php`) |
| `addons/pro/tests/test-robotics-training-toolkit-toggle.php` | `enable_robotics_training_toolkit` in `get_fields()` and in the `features` subtab group + memory estimate |
| `addons/pro/tests/test-robotics-training-curriculum.php` | seed import, idempotent re-import, dry-run, cycle rejection, unknown prerequisite, coverage matrix |
| `addons/pro/tests/test-robotics-training-progress.php` | progress oracle fixtures (§11.2), next-lesson, attendance denominator, rounding |
| `addons/pro/tests/test-robotics-training-checkoff.php` | consent gate, rubric required criteria, waiver, attempt increment, evidence allowlist/scheme/count |
| `addons/pro/tests/test-robotics-training-sessions.php` | UTC storage, Dec/Jul Asia/Jerusalem ↔ Asia/Colombo rendering, ICS fixture, attendance gate |
| `addons/pro/tests/test-robotics-training-privacy.php` | self-service ownership, disabled error, minimal `list_trainees` fields, no PII meta keys, drafts-only report |
| `addons/pro/tests/test-robotics-training-robot-companion.php` | CSV/JSON parse, metric oracle, coverage, idempotency by hash, compare deltas, sub-toggle disabled |
| `addons/pro/tests/test-robotics-training-presets.php` | schedule/workflow preset retrieval + required keys (in addition to `tests/test-pro-workflow-presets.php`) |
| `tests/pro/tools/robotics-training/smoke-run.php` | standalone stubs harness printing PASS/FAIL per oracle row (progress + run metrics), like F&B |
| `addons/pro/includes/tools/robotics-training/tests/fixtures/` | `curriculum.json`, `progress-fixture.php`, `run/*.csv|json`, `expected-values.php` |

### 11.2 Oracle fixtures (minimum)

- Curriculum: the seed catalog + a 3-lesson mini catalog + a cycle catalog (`a → b → a`).
- Progress: 4 published lessons in a diamond graph (`a → b`, `a → c`, `b+c → d`); trainee passed `a,b` → completion 50.0, next `c`, competencies union of `a,b`; empty program → 0.0; returned checkoff → `suggested_action = resubmit_checkoff`.
- Run metrics: a 100-sample CSV with known voltage dip (5 consecutive samples below 11.5 V → `voltage_dip_count = 1`, `voltage_time_below_threshold_s` known), loop times with known p95/p99 via nearest-rank, CAN util max 84 → `can_utilization_high` anomaly; a JSON with same channels produces identical metrics; a CSV missing loop-time produces coverage false + `missing_channels`.
- Compare: base vs compare with voltage min 11.2 → 11.8 → delta +0.6 V; metric present only in compare listed in `missing_in_base`.
- Timezones: `2026-12-16T14:00:00+02:00` (`Asia/Jerusalem`) → `Asia/Colombo` 17:30 (+3.5 h); `2026-07-16T14:00:00+03:00` → 16:30 (+2.5 h).

### 11.3 CI gates

1. `php -l` every new/changed file.
2. `vendor/bin/phpcs --standard=WordPress` clean (run `phpcbf` first).
3. `php bin/generate-tool-capability-flags.php --check` (catalogue regenerated from literal flags).
4. `bin/generate-tool-coverage-manifest.sh` → manifests committed; `Test_Tool_Registry_Coverage` green.
5. `tests/test-tool-schema-contract.php` green (enums are string values, no numeric-key arrays).
6. `tests/test-pro-workflow-presets.php` green (required keys incl. `edges` referencing existing nodes).
7. `php bin/sync-toolkit-manifests.php --check` and `php bin/audit-admin-manifests.php` (unchanged; run to confirm no drift).
8. Docker PHPUnit: new suites + settings-page registration + base+pro init-gate pin (`phpunit-basepro.xml.dist`).
9. Toolkit-audit four-failure-class scan (no unguarded shell calls, no nonexistent client methods, array-safe provider parsing, provider enums).
10. Admin smoke: enable toggle → require `init.php` → assert `class_exists('WP_MCP_AI_Robotics_Training_Settings_Page')`, `has_action('admin_menu', ...)`, module registry contains `toolkit_robotics_training`, Tools section field exists in `get_fields()` and in the `features` subtab.
11. Preset smoke with minimal stubs (`ABSPATH`, `__`, `sanitize_key`, `get_option`).

---

## 12. Rollout, rollback and documentation

- **Feature flag on:** `enable_robotics_training_toolkit = true` in `wp_mcp_ai_settings` → tools register, CPTs register, settings page appears.
- **First-run flow:** Tools → enable → Settings → Robotics Training → set `default_program_id`/timezones/consent → `robotics_create_program` → `robotics_import_curriculum` (seed) → `robotics_enroll_trainee` → `robotics_assign_lesson` → `robotics_record_checkoff`. Robot Companion: settings provider/model → export a log → `robotics_import_run_data` → `robotics_summarize_run` → `robotics_pit_report` → install knowledge bundle + assistant (B2).
- **Rollback:** disable the toggle (tools unregister; CPT data remains). Disable `enable_robot_companion` to hide Feature B without touching training. No schema migrations. No destructive uninstall in this proposal (cleanup deferred; document that CPT data is retained on deactivate).
- **Docs deliverables:** toolkit `README.md` (folder-README convention: purpose, public surface, inputs/outputs, neighbours, conventions, tests), `TOOL_INDEX.md`, `TOOLS_LIST.txt`, `docs/features/robot-companion.md`, `docs/features/robotics-training.md`, changelog entry, and the proposals-README entry.

---

## 13. Validation commands

```bash
# lint syntax
find addons/pro/includes/tools/robotics-training addons/pro/includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php -name '*.php' -print0 | xargs -0 -n1 php -l

# WPCS
vendor/bin/phpcbf --standard=WordPress addons/pro/includes/tools/robotics-training addons/pro/includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php
vendor/bin/phpcs --standard=WordPress addons/pro/includes/tools/robotics-training addons/pro/includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php

# registered tool surfaces
php bin/generate-tool-capability-flags.php
php bin/generate-tool-capability-flags.php --check
bin/generate-tool-coverage-manifest.sh

# standalone oracle harness
php tests/pro/tools/robotics-training/smoke-run.php

# Docker PHPUnit (per mcp-ai-wpoos-test-suite)
vendor/bin/phpunit addons/pro/tests/test-robotics-training-*.php
vendor/bin/phpunit tests/test-pro-workflow-presets.php tests/test-tool-registry-coverage.php tests/test-tool-schema-contract.php
vendor/bin/phpunit -c phpunit-basepro.xml.dist tests/basepro/test-basepro-robotics-training-init.php
```

---

## 14. File inventory (summary)

```text
addons/pro/includes/tools/robotics-training/               # 30 PHP files + data + fixtures
├── init.php, README.md, TOOLS_LIST.txt, TOOL_INDEX.md
├── data/controls-foundations-2027.json
├── data/robot-companion-assistant.json
├── class-wp-mcp-ai-robotics-training-settings.php
├── class-wp-mcp-ai-robotics-training-standards.php
├── class-wp-mcp-ai-robotics-training-{program,track,lesson,trainee,checkoff,session,review,run}-cpt.php
├── class-wp-mcp-ai-robotics-training-{curriculum,progress,session,review}-service.php
├── class-wp-mcp-ai-robotics-training-report-builder.php
├── class-wp-mcp-ai-robotics-training-run-parser.php            # interface
├── class-wp-mcp-ai-robotics-training-run-parser-{csv,json}.php
├── class-wp-mcp-ai-robotics-training-run-metrics.php
├── class-wp-mcp-ai-robotics-training-presets.php
├── class-wp-mcp-ai-robotics-training-tool-base.php
├── class-wp-mcp-ai-tool-robotics-*.php                          # 24 tools
└── tests/fixtures/...
addons/pro/includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php
addons/pro/tests/test-robotics-training-*.php                    # 9 files
tests/basepro/test-basepro-robotics-training-init.php
tests/pro/tools/robotics-training/smoke-run.php
docs/features/robot-companion.md
docs/features/robotics-training.md
```

## 15. Appendices

### 15.1 Error codes

`robotics_invalid_argument`, `robotics_program_not_found`, `robotics_program_exists`, `robotics_invalid_timezone`, `robotics_invalid_catalog`, `robotics_curriculum_cycle`, `robotics_unknown_prerequisite`, `robotics_lesson_not_found`, `robotics_trainee_not_found`, `robotics_trainee_exists`, `robotics_consent_required`, `robotics_consent_method_required`, `robotics_checkoff_not_found`, `robotics_invalid_status`, `robotics_rubric_mismatch`, `robotics_required_criteria_unmet`, `robotics_invalid_evidence_url`, `robotics_evidence_limit_exceeded`, `robotics_self_service_disabled`, `robotics_trainee_not_linked`, `robotics_forbidden`, `robotics_invalid_time_range`, `robotics_session_not_found`, `robotics_quiz_system_disabled`, `robotics_certificate_not_eligible`, `robotics_robot_companion_disabled`, `robotics_invalid_run_data`, `robotics_run_too_large`, `robotics_unsupported_format`, `robotics_run_not_found`.

### 15.2 Capability flags used

Read tools: `pro`, `read-only`, `local-only`, `database-read`, `requires-capability` (+ `pii-data` where trainee data is returned).
Write tools: `pro`, `write`, `local-only`, `database-read` (where read-modify-write), `database-write`, `requires-capability`, `state-changing` (+ `idempotent` for import/assign/attendance; `pii-data` for trainee enrollment/list).

### 15.3 Glossary

- **Checkoff** — one trainee × lesson sign-off record carrying rubric results, evidence, mentor and attempt.
- **Competency** — a code (`CTRL-xx`) attached to lessons; earned by passing. Not a separate CPT in this plan.
- **Coverage** — for curriculum: lesson × competency × standard matrix; for runs: which metric role-channels were present.
- **Robot Companion** — Feature B; off-robot pit/run assistance (run records, deterministic metrics, OKF knowledge, assistant blueprint, Cognition capture).
- **Run** — one imported exported-log dataset (`mcp_ai_rt_run`) with derived metrics only; raw payload never stored.
- **Team Academy** — Feature A; programme/track/lesson/trainee/checkoff/session/review records and reporting.
