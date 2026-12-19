# Robot Companion

**Tier:** Pro only (Robotics Training Toolkit)
**Location:** `addons/pro/includes/tools/robotics-training/`
**Proposal:** `docs/project/proposals/210-robotics-training-pro-toolkit-proposal.md`

## Overview

Robot Companion is the pit-side half of the Robotics Training toolkit. It
ingests **exported** robot logs (AdvantageScope CSV/JSON, SysId or generic
JSON), computes **deterministic** run metrics and anomalies in pure PHP,
stores only the derived numbers plus a provenance hash, compares runs, and
drafts pit reports. It also installs a local OKF knowledge bundle
(`robotics-companion`) and an advisory pit assistant blueprint.

**Advisory only:** Robot Companion never writes to NetworkTables or CAN,
never sends commands to a robot, and is never used mid-match. Raw log rows
are never stored.

## Settings

NV oOS Pro → Robotics Training → *Robot Companion*:

- **Enable Robot Companion** (default on; turning it off hides the five
  Feature B tools and Robot Companion presets).
- **Model provider / model** for the pit assistant blueprint
  (`ollama`, `lm_studio`, or `nvoos`).
- **Voltage dip threshold** (default `11.5 V`, a coaching threshold — not the
  roboRIO brownout threshold of ~6.8 V).
- **Loop overrun threshold** (default `20 ms`).
- **CAN utilisation threshold** (default `80 %`).
- **Stator limits** map (`label=amps` per line) to flag over-limit motor
  currents.
- **Telemetry max rows** (default 50 000; min 100, max 200 000; payload cap
  1 MB).

## Workflow: export → import → summarize → compare → pit report

1. **Export a log** from AdvantageScope as CSV or JSON with one row per
   timestamp. Helpful channel names:
   `timestamp`, `voltage`, `loop_time_ms`, `can_utilization_pct`,
   `motor_current_<label>`.
2. **Import it** with `robotics_import_run_data`:
   - `format`: `advantagescope_csv`, `advantagescope_json`, `sysid_report`,
     `generic_json`.
   - `data`: the CSV text or JSON object.
   - `channel_map` (optional): map roles `voltage`, `loop_time`,
     `can_utilization`, `motor_currents{label: channel}` explicitly. Without
     it, roles are inferred deterministically from names and units.
   - `dry_run: true` computes and returns metrics without saving.
   - Re-importing the same payload is idempotent (matched by SHA-256 hash).
3. **Summarize** with `robotics_summarize_run` (metrics, anomalies,
   coverage, channel map).
4. **Compare** with `robotics_compare_runs` (base vs compare: deltas,
   shared metrics, metrics missing on either side).
5. **Draft a pit report** with `robotics_pit_report` across 1–5 runs
   (`save: false` returns the markdown without writing; saving attaches it to
   the run records). The pit assistant quotes only tool-returned numbers.
6. Optionally **list runs** with `robotics_list_runs`.

### Metrics and anomalies

- Duration, sample count, timestamps coverage.
- Voltage: min, mean, contiguous dip count below threshold, time below
  threshold, `voltage_below_threshold` anomaly.
- Loop time: nearest-rank p95 / p99 / max, overrun count above threshold,
  `loop_overrun` anomaly.
- CAN utilisation: mean / max, `can_utilization_high` anomaly at or above
  threshold.
- Motor currents: max per channel label, optional `motor_current_over_limit`
  against configured stator limits.
- `missing_channels` anomaly and `coverage` block when a role channel is
  absent.

## Knowledge bundle and pit assistant

On the robotics settings page:

- **Install Knowledge Bundle** writes 10 OKF v0.2 concepts into the local
  `robotics-companion` bundle (under the site's OKF knowledge root):
  `controls/pid-sysid`, `controls/feedforward`,
  `logging/advantagekit-advantagescope`, `vision/photonvision`,
  `autonomous/pathplanner`, `pit/tuner-x-checks`, `pit/error-glossary`,
  `pit/pre-match-checklist`, `pit/battery-and-brownout`,
  `rules/robot-safety`. Idempotent; no network calls.
- **Install Companion Assistant** creates (or updates, by slug meta) the
  `mcp_ai_assistant` post *Robot Companion — Pit Assistant* with the
  allowlisted tools `robotics_list_runs`, `robotics_summarize_run`,
  `robotics_compare_runs`, `okf_search`, `okf_read_concept`,
  `okf_browse` (plus `robotics_pit_report` only when the
  `wp_mcp_ai_robotics_companion_enable_pit_report_tool` filter opts in). The
  provider/model come from the settings. No network call is made during
  install.

### Ollama setup (local model, no cloud)

1. Install Ollama and pull a small coding model (e.g. `qwen2.5-coder:7b`).
2. In NV oOS → Settings → AI Providers, set the Ollama base URL
   (default `http://localhost:11434`).
3. Set the Robotics Training Robot Companion provider to `ollama` and the
   model to the pulled model name.
4. Install the companion assistant; assign it on a chat surface for pit
   debriefs.

## Cognition capture path

Robot Companion does not upload anything automatically — capture stays
local:

- **Dictated debrief:** record the post-run debrief in Cognition (the NV oOS
  desktop dictation app), copy the transcript, and paste it into the run
  `notes` (pass `notes` to `robotics_import_run_data` for an existing run
  with `run_id`, or store it in a session note / trainee note).
- **Driver Station screenshot:** OCR the screenshot (e.g. via the vision/OCR
  tools or Cognition's screen OCR), then ask the pit assistant to search the
  `pit/error-glossary` OKF concept with the message text.
- **No automatic sync:** capture text is only stored in private CPT meta on
  the WordPress site; nothing is sent to an external service by the capture
  workflow. Transcripts remain private (`_rt_run_notes` / session notes).

## Boundaries and safety

- Import is ingest-only: **no NT4 / NetworkTables connection**, no CAN
  writes, no robot commands, no mid-match use.
- Raw payloads are never persisted — only a SHA-256 hash, the channel map,
  coverage, derived metrics, anomalies and pit reports.
- Native `.wpilog` parsing and a live read-only NT4 tap are intentionally
  out of scope (Proposal 210 Phase B4 is gated and off by default). The
  planned B4 tap is a separate **pit-only, tether-only, time-boxed read-only
  NT4 capture sidecar** that writes a snapshot file for the existing import
  tool — the WordPress plugin never opens a NetworkTables connection. See
  the implementation plan Phase B4 for the full conditions.
- **FRC rules alignment (2026 Game Manual, Version TU22; verify each
  season):** the robot is controlled only through the roboRIO and the Driver
  Station Software (R701, R901); match signals travel only via the arena
  network and the team radio (R702, R704, R706, R707); no team-run wireless
  in the venue and tether-only outside FIELD/PRACTICE AREAS (E301–E303); no
  interaction during AUTO (G402) and only the team's drivers/human players
  operate the robot (G422). Rule-by-rule citations:
  `docs/project/proposals/210-robotics-training-pro-toolkit-research.md` §7.1.
- Follow FIRST safety rules and the current-season Game Manual in the pit;
  the `rules/robot-safety` concept is a reminder, not a rulebook.

## Troubleshooting

- **`robotics_robot_companion_disabled`** — the toolkit toggle or the
  `enable_robot_companion` sub-toggle is off.
- **`robotics_unsupported_format`** — JSON must be `{columns, rows}` or
  `{channels}`; CSV must have a header row with a timestamp column.
- **`robotics_run_too_large`** — the payload exceeds 1 MB or
  `telemetry_max_rows`.
- **`missing_channels` anomaly** — a role channel name did not match the
  heuristics; pass an explicit `channel_map` on import.
- **CSV import shows `non_numeric_samples` warning** — some cells were blank
  or non-numeric and were skipped.

## Related docs

- [Robotics Training (Team Academy)](robotics-training.md)
- Toolkit reference: `addons/pro/includes/tools/robotics-training/README.md`
- Knowledge bundle data: `addons/pro/includes/tools/robotics-training/data/robotics-companion-bundle.json`
