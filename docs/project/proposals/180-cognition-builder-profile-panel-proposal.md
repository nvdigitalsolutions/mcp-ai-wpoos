# Proposal 180 — NV oOS Cognition: In-App Builder Profile Panel

**Date:** 2026-12-03
**Revision:** 1 — promotion of Proposal 179's CLI surface to a first-class tab
**Status:** ✅ **Implemented (M0–M4), 2026-12-03.** The Proposal 179 §6.1 usage gate was waived by the owner (§2.2). `builder` joined the release union after the measured binary delta passed — **1.28 MiB**, against a 2 MiB budget (§4.9).
**Owner:** TBD
**Estimated effort:** 10–14 engineering days (likely 10; full range 8.25–15)
**Priority:** MEDIUM — discoverability of a capability that already works; no production dependency
**Depends on:** [Proposal 179](179-cognition-local-builder-profile-proposal.md) (✅ M0–M4 implemented 2026-12-03) and the frozen `nvoos.builder.stats/1` contract
**Research:** [179 — Research](179-cognition-local-builder-profile-research.md) is inherited wholesale; the new material is §3 of this document
**Implementation plan:** [180 — Implementation Plan](180-cognition-builder-profile-panel-implementation-plan.md)
**Related:** Proposal 127 (Cognition Memory Layer) · Proposal 175 (Capture Studio) · Proposal 109 (Document OCR) · Proposal 179 (Local Builder Profile) · Proposal 174 (Polyglot boundary)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| ID | Decision | Rationale |
|---|---|---|
| **B1** | **The panel is a pure consumer of `nvoos.builder.stats/1`.** It reads the `stats.json` that the existing engine writes and renders it. It computes no metric, applies no threshold, and holds no duplicate metric catalogue. | One source of truth. A panel that re-implements a formula will drift from the CLI and from `profile.html`, and the drift will be invisible because both look plausible. Rendering the on-disk contract also proves the contract round-trips. |
| **B2** | **Promotion follows the 179 §6.1 gate, not this document.** This proposal is written early so the design is settled if the gate passes; it does not itself justify scheduling. | The gate exists to stop a once-used tool from acquiring permanent surface area. Writing the plan early is cheap; building early is not. An owner waiver is permitted but must be recorded in this file (§2.2). |
| **B3** | **The only change to the 179 engine is an additive control surface.** A `RunControl` trait, a `run_controlled()` entry point, a `Cancelled` error variant, and a shared `default_out_dir()`. `RunOptions` is unchanged; the stats contract is unchanged; no version bump. | The engine was designed as a pure function over options. Progress and cancellation are the two things a GUI needs and a CLI does not. Adding them as a sibling entry point keeps the CLI path byte-identical. |
| **B4** | **The GUI cannot produce a transcript-bearing artifact.** `--include-quotes` has no UI path, no setting, and no IPC field. The panel exposes only the aggregate run. | D5 in 179 made the shareable artifacts aggregate-only by default. "By default" is a weaker promise than "impossible", and a desktop app is where an accidental quote-producing click would happen. The CLI keeps the escape hatch for the operator who asks for it explicitly. |
| **B5** | **The run is off-thread, reports coarse progress, and cancels cooperatively.** Analysis runs on a blocking thread; progress emits at ≤ 4 Hz; cancel returns a typed result and **writes nothing**. | The measured run is ~85 s on the reference machine. A synchronous command would freeze the dictation app, which is unacceptable for a utility whose hotkey must stay responsive. A half-written report directory is worse than no report. |
| **B6** | **One run at a time, process-wide.** A second concurrent `builder_run` is rejected with a typed error rather than queued. | Two runs share no state but would contend for the same source stores and the same output directory. Rejecting is honest; queueing implies an ordering the user did not ask for. |
| **B7** | **No new Tauri capability.** The panel uses only the permissions the `main` window already holds: `core:default`, `opener:default`, `dialog:default`. | Verified against `src-tauri/capabilities/main.json`. `invoke` is covered by `core:default`; opening the report and revealing the folder are covered by `opener:default`; choosing an output directory is covered by `dialog:default`. If M0 finds that a narrower opener permission is required, it is added explicitly and recorded — not widened implicitly. |
| **B8** | **Tab visibility follows compilation, not a settings toggle.** `builder_available()` returns `cfg!(feature = "builder")`, and the tab renders only when it is true. | A hidden-but-present feature generates "my tab disappeared" support questions. Feature presence is the flag; there is no second switch to get out of sync. DTOs and commands compile unconditionally so `generate_handler!` stays simple (see the implementation plan §2.2). |
| **B9** | **No chart library.** Bars are CSS, exactly as in `profile.html`. The HTML report remains the "pretty" artifact; the panel is the operating surface. | A chart dependency for a panel that shows counts and percentages would add bundle weight, a11y debt, and a second rendering model for the same numbers. |
| **B10** | **A remote narrative requires a checkbox and a confirmation naming the host.** Local providers (Ollama, LM Studio) require neither. | 179's D6 made remote an explicit act on the command line, where a flag *is* the consent. In a GUI, a toggle is not consent; the host name must be visible at the moment of the click. |
| **B11** | **Output directories are validated, not trusted.** Absolute path, outside every source store, created if absent. | Writing a report into `%LOCALAPPDATA%\Zed\threads` would be the worst possible outcome for a read-only tool. Validation is cheap; the failure mode is not. |
| **B12** | **The release-union entry is gated on a measured binary delta.** `builder` joins `scripts/feature-union.txt` only if M0 shows the delta is within budget (proposed ≤ 2 MiB compressed). | The 179 design deliberately kept the shipping binary untouched. Promotion should pay for itself in a measured number, not an assumption. |

### 0.2 Open questions for the owner

1. **Does the panel replace `profile.html` or link to it?** Proposed: both — the panel summarises, "Open report" opens the HTML in the default browser. **Recommendation:** both; the HTML is the shareable artifact and re-implementing its layout in React would double the surface for no gain.
2. **Should the panel auto-run on first open?** Proposed: no. **Recommendation:** no. An 85-second CPU-bound run triggered by clicking a tab is a surprising cost; the empty state explains what will happen and offers one button.
3. **Where do reports live by default?** Proposed: the existing `dirs::data_dir()/nvoos-dictate/builder/<UTC timestamp>/`, shared with the CLI via one function. **Recommendation:** share the function; divergence here would scatter reports across two trees.
4. **Retention.** Proposed: keep every report until the user purges; show the count and total size in the panel. **Recommendation:** keep, with a visible purge action. No hidden rotation.
5. **Narrative in the panel at all?** Proposed: yes, but only as a labelled block rendered from `narrative.md`, with provider, model, and validation status shown. **Recommendation:** yes — it is the feature the owner asked for by name, and it costs one read.
6. **Should the panel show the source path?** Proposed: yes, for the local user only, never serialised into an artifact. **Recommendation:** yes; trust in a reader of local stores depends on seeing what it reads.

---

## 1. Executive Summary

Proposal 179 shipped a working, tested local builder profile: three read-only source adapters, a 34-metric catalogue with minimum-N suppression, and five artifacts including a static accessible HTML report. It also shipped **without a user interface**, deliberately, as a `builder`-gated example binary.

The result is a capability that works and that almost nobody will find. On the reference machine it produced a real report in 84.7 s over 1,974 sessions and 285,129 tool calls — from a command line, in a repository, by an operator who already knew the command existed.

This proposal adds **one tab** to NV oOS Cognition. The tab lists the sources it can see, runs the analysis with progress and a cancel button, and renders the numbers the engine already computed. It computes nothing itself, adds no new Tauri permission, and cannot produce an artifact containing transcript text.

The work is small in the engine and medium in the app: one additive control surface in `builder/` (roughly 150 lines), six IPC commands, and one React view. The estimate is 10–14 engineering days, most of it in the panel and its accessibility.

**It is not scheduled.** Proposal 179 §6.1 set four promotion criteria — three uses per month for two consecutive months, one request from another user, no privacy incidents, maintenance under one day per quarter — and none of them is satisfied today. This document exists so that the design is settled when the gate passes, not so that the gate can be skipped. §2.2 records the position honestly and describes what an owner waiver would require.

---

## 2. Problem Statement

### 2.1 A working capability behind a command line

The CLI is not a stopgap. It is the correct v1 shape: scriptable, testable, and impossible to reach by accident. But three specific costs come with it that only a UI removes:

1. **Discovery.** Nothing in the app mentions that the profile exists. A user who has not read `docs/builder-profile.md` will never run it.
2. **Parameter recall.** Six flags and four provider names is a manual the user must hold in their head. The most common invocation — "Zed, everything, no narrative" — is three flags long.
3. **Location.** The default output is a timestamped directory under the app data dir. Without a "reveal" action, finding the report means knowing the path convention.

None of these is a defect in 179. They are the expected cost of the decision D2 made, and D2 was right for a first release.

### 2.2 Why this is written before the gate is met

Proposal 179 §6.1:

- Used at least three times per month for two consecutive months by the owner.
- At least one request from another user.
- No privacy incidents and no security findings in the builder module.
- Maintenance cost below one day per quarter.

**Current position: 1 run, 0 external requests, 0 incidents, maintenance untested by time.** Three of four criteria are unmeasurable yet and the fourth is one sixth of the way there.

This proposal therefore takes the position that:

- It is **a design document, not a work order.** No milestone starts until the gate passes.
- If the owner chooses to waive the gate, the waiver is recorded here with a date and a reason, because the gate's value is that bypassing it leaves a trace.
- The design is written now because the reasoning is fresh and the contract is frozen; a design written in three months would have to re-derive the same conclusions.

Writing the plan early costs nothing. Building early spends the maintenance budget that the gate exists to protect.

**Waiver recorded (2026-12-03).** The owner requested the implementation directly, before the usage criteria could be met (the profile had been run twice, not six times). The waiver is recorded here rather than left implicit: the gate was bypassed deliberately, not by drifting past it. The protective intent is preserved by a different gate — the measured binary-delta budget in §4.9 — and by the fact that the panel cannot produce a transcript-bearing artifact (B4) whatever the usage level.

### 2.3 Non-goals

| Non-goal | Why |
|---|---|
| Editing or annotating sessions | The sources are read-only by contract; the panel must not imply otherwise. |
| Scoring, grading, or comparing | 179 D4 and D9. The panel inherits both without modification. |
| A dashboard, watcher, or daemon | The run is one-shot by design. No auto-refresh, no file watching, no background schedule in the app. |
| Charts beyond CSS bars | B9. |
| Quotes, excerpts, or transcript preview | B4. |
| Memory ingestion | That is 179 M5 option 1, a separate proposal with a migration. |
| An MCP surface | That is 179 M5 option 3, a separate proposal. |
| Multi-machine or team comparison | 179 D9 forbids it, and the panel has no transport. |
| Reworking the HTML report | The panel links to it. |

---

## 3. New Research (beyond Proposal 179)

The 179 research covers measurement validity (SPACE, DORA, DX), privacy (GDPR, local-first), OWASP LLM guidance, provider contracts, and the Zed store evidence. It is not repeated. Three subjects are new here.

### 3.1 Tauri v2 command and event patterns

| Finding | Consequence |
|---|---|
| Tauri v2 commands are registered through a single `generate_handler!` list, and the app already has 94 entries in `src-tauri/src/lib.rs`. | Adding commands is routine, but conditional compilation *inside* the macro is not reliable across versions. Gate the command **body**, not its registration (implementation plan §2.2). |
| Async commands run on the async runtime; blocking work inside them starves the runtime rather than the UI thread, which still stalls other commands. | The analyzer is synchronous CPU + file IO. It must run on a blocking thread (`spawn_blocking` or a dedicated `std::thread`), with the async command awaiting a channel. |
| The app already emits fine-grained progress this way: `app.emit("model://progress", json!({...}))` from a closure passed into a long download (`ipc.rs`, `download_vision_model`). | Reuse the pattern exactly. The naming convention is `<domain>://<event>`, so the builder event is `builder://progress`. |
| Every privileged command in `ipc.rs` calls `main_window_only(&window)?` before doing work. | The six new commands follow the same guard. The overlay and snippet windows must not be able to start a run. |
| `capabilities/main.json` grants `core:default`, `opener:default`, `dialog:default` and explicitly states "no shell, no remote content, no fs access — everything privileged happens in the Rust core behind typed IPC commands". | The panel needs no new permission; opening the report and revealing the folder are `opener`, choosing a directory is `dialog`. This keeps the capability review to a confirmation rather than an addition. |

### 3.2 Long-running task UX

| Finding | Consequence |
|---|---|
| Nielsen Norman and the WAI-ARIA Authoring Practices both treat a determinate progress indicator as mandatory once a wait exceeds ~10 s, and a cancel affordance as mandatory once it exceeds ~10 s. | 85 s is well past both thresholds. Phase + count + cancel are not polish. |
| Screen readers announce `aria-live` updates verbatim. A progress bar that updates at 10 Hz produces an unusable stream. | `aria-valuenow` on the progressbar; phase changes only in a polite live region, throttled to at most one announcement per phase. |
| Cooperative cancellation is the only safe option for a read-only analyzer writing multiple files: an abrupt kill leaves a partial directory. | Cancel is checked between records; on cancel the run returns before `write_artifacts`, so the output directory is either complete or absent. |
| Perceived performance improves more from an accurate phase label than from a faster bar. | Phase label is the primary text; the numeric counter is secondary. |

### 3.3 Data-table accessibility (WCAG 2.2 AA)

| Requirement | Application |
|---|---|
| 1.3.1 Info and Relationships | Every metric table has a `<caption>`; header cells are `<th scope="col">`; row labels are `<th scope="row">`. |
| 1.4.1 Use of Colour | Suppressed metrics are marked with the text "insufficient data", never a red/grey distinction alone. |
| 1.4.3 / 1.4.11 Contrast | Values and labels use existing NDS tokens; no new palette entries. |
| 2.4.3 Focus Order | Focus moves to the results heading when a run completes, so keyboard users are not stranded at a removed Cancel button. |
| 4.1.3 Status Messages | Completion and failure are announced in a polite live region. |
| 2.2.2 Pause, Stop, Hide | Cancel is always reachable while running. Nothing animates indefinitely. |
| 2.3.3 Animation from Interactions | Any transition respects `prefers-reduced-motion`. |

The 179 `profile.html` already models these rules; the panel is held to the same standard rather than a lower one.

---

## 4. Proposed Design

### 4.1 Architecture

```text
┌───────────────────────── webview (untrusted) ─────────────────────────┐
│  BuilderView.tsx                                                       │
│    ├─ builderModel.ts   pure functions: stats.json → view model        │
│    └─ api.builder*      typed invoke wrappers (src/lib/ipc.ts)          │
└───────────────────────────────┬────────────────────────────────────────┘
                                │ IPC (typed commands + one event)
┌───────────────────────────────▼────────────────────────────────────────┐
│  src-tauri/src/ipc.rs        builder_run / builder_cancel / …           │
│  src-tauri/src/builder/      analyze() · run_controlled() · artifacts   │
└───────────────────────────────┬────────────────────────────────────────┘
                                │ read-only
        %LOCALAPPDATA%\Zed\threads\threads.db
        %USERPROFILE%\.codex\sessions\**
        %USERPROFILE%\.claude\projects\**   (when present)
```

There is no server, no queue, no migration, and no new dependency. The panel adds **one** long-lived piece of state: an `AtomicBool` cancel token and a run-in-progress flag, both in a `BuilderRuntime` on `AppState`.

### 4.2 The only engine change: a control surface

The 179 engine is a pure function over `RunOptions` that returns a `RunContext`. That shape is what made it testable, and it is preserved. Progress and cancellation are added as a **sibling entry point**, not as fields on `RunOptions` (which would break `Clone` and `Debug` and force every test to construct a sink).

```rust
// builder/mod.rs — additive

/// Coarse progress for a long run. Implementations must be cheap and
/// non-blocking; the analyzer calls this on its own thread.
pub trait RunControl: Send + Sync {
    fn progress(&self, progress: Progress);
    fn cancelled(&self) -> bool { false }
}

/// Emitted at most a few times per second, and at every phase boundary.
#[derive(Debug, Clone)]
pub struct Progress {
    pub phase: Phase,
    pub source: Option<Source>,
    pub done: u64,
    pub total: Option<u64>,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Phase { Discover, Probe, Read, Metrics, Narrative, Write, Done }

/// Same result as `run`, with progress and cooperative cancellation.
pub async fn run_controlled(
    opts: &RunOptions,
    control: &dyn RunControl,
) -> Result<RunContext, BuilderError>;
```

`run()` becomes `run_controlled(opts, &NoopControl).await`, so the CLI's behaviour and timing are unchanged. `NoopControl` returns `false` and discards progress.

A new error variant carries cancellation:

```rust
#[error("cancelled")]
Cancelled,
```

`BuilderError::exit_code()` already ends in `_ => 1`, so the variant is additive for every existing caller. The CLI never produces it; a `SIGINT` still terminates the process.

`default_out_dir()` moves from `examples/builder_profile.rs` into the module so the CLI and the panel cannot diverge:

```rust
pub fn default_out_dir() -> PathBuf {
    let stamp = Utc::now().format("%Y%m%dT%H%M%SZ").to_string();
    dirs::data_dir()
        .unwrap_or_else(std::env::temp_dir)
        .join("nvoos-dictate")
        .join("builder")
        .join(stamp)
}
```

Nothing else in `builder/` changes. `contract.rs`, `metrics.rs`, `report.rs`, `html.rs`, `redact.rs`, `narrative.rs`, `providers/`, and `sources/` are untouched.

### 4.3 IPC contract

Seven commands, all `main_window_only`, all named with the existing snake_case convention.

| Command | Signature | Notes |
|---|---|---|
| `builder_available` | `() -> bool` | `cfg!(feature = "builder")`. Always compiles. |
| `builder_sources` | `() -> Vec<BuilderSourceInfo>` | `{ kind, label, path, status }`. `path` is for local display only and is never written to an artifact. `status` ∈ `ok · no_store · unsupported_schema · error`. |
| `builder_run` | `(req: BuilderRunRequest) -> BuilderRunSummary` | Async. Rejects if a run is in progress. Returns the parsed `stats.json` alongside the summary, so the panel needs one round trip. |
| `builder_cancel` | `() -> bool` | `true` if a run was signalled, `false` if none was running. |
| `builder_load` | `(out_dir: String) -> BuilderRunSummary` | Reads an existing `stats.json` + `run.json` without re-running. Refuses a directory with no `run.json`. Powers the idle state's "last report". |
| `builder_open` | `(kind: String) -> ()` | `kind` ∈ `html · folder · stats`. Uses `opener`. |
| `builder_purge` | `(out_dir: String) -> u32` | Deletes only the six known artifact names; refuses any directory that does not contain `run.json`. |

Request and response DTOs live in `src-tauri/src/ipc.rs` (or a small `builder_dto` module) and compile **unconditionally**, so the frontend types exist in every build:

```rust
pub struct BuilderRunRequest {
    pub sources: Vec<String>,           // "zed" | "codex" | "claude_code"
    pub since: Option<String>,          // "YYYY-MM-DD"
    pub project: Option<String>,
    pub include_subagents: bool,
    pub narrative: Option<BuilderNarrativeRequest>,
    pub out_dir: Option<String>,        // default: builder::default_out_dir()
}

pub struct BuilderNarrativeRequest {
    pub provider: String,               // ollama | lmstudio | openai | anthropic
    pub model: String,                  // always required, matching the CLI
    pub allow_remote: bool,             // ignored for loopback providers
}

pub struct BuilderRunSummary {
    pub out_dir: String,
    pub elapsed_ms: u64,
    pub sessions_analyzed: u64,
    pub sessions_total: u64,
    pub sources: Vec<BuilderSourceReportDto>,
    pub artifacts: Vec<String>,         // names actually written
    pub partial: bool,                  // true when skips > 0
    pub narrative: Option<BuilderNarrativeDto>,
}
```

`include_quotes` is deliberately absent (B4).

Progress event:

```text
builder://progress
{ "phase": "read", "source": "zed", "done": 812, "total": 2872 }
```

Emitted at every phase boundary and otherwise at most every 250 ms.

Error mapping:

| `BuilderError` | `AppError` | User-facing message |
|---|---|---|
| `NoStore` | `NotConfigured` | "No Zed sessions were found on this machine." |
| `UnsupportedSchema` | `Other` | carries the adapter's detail verbatim |
| `ProviderUnavailable` / `ProviderRejected` | `Other` | names the provider and model |
| `RemoteNotAllowed` | `Auth` | "This provider requires the remote-consent checkbox." |
| `Cancelled` | `Other("cancelled")` | "Cancelled — nothing was written." |
| `Io` / `Output` | `Io` | path included |
| `InvalidOption` | `Other` | verbatim |

### 4.4 Concurrency, cancellation, and lifecycle

- **State.** `AppState` gains one field: `builder: BuilderRuntime { running: AtomicBool, cancel: AtomicBool }`.
- **Start.** `builder_run` compares `running` false→true atomically; a lost race returns `AppError::Other("a builder run is already in progress")`. No queue.
- **Thread.** Analysis runs on `spawn_blocking`; the async command awaits a oneshot channel. The webview and the dictation hotkey stay responsive — this is the property that M3 measures.
- **Cancel.** `builder_cancel` sets `cancel`. The control's `cancelled()` is checked between records (and before each phase). On cancel, the run returns `BuilderError::Cancelled` **before** `write_artifacts`, so the output directory is never partially populated.
- **Finish.** Both outcomes clear `running`; `cancel` is reset at start, not at finish, so a late cancel cannot poison the next run.
- **No persistence across launches.** A run is not resumable and is not resumed. The app never restarts a run it did not start.

### 4.5 Output directory, retention, and purge

- Default: `builder::default_out_dir()`, shared with the CLI (`dirs::data_dir()/nvoos-dictate/builder/<UTC stamp>/`).
- The picker (`dialog:default`) may choose any absolute directory satisfying B11: outside every known source store, and either existing or creatable.
- A run writes the same five artifacts as the CLI, plus `narrative.md` when a narrative was requested.
- Retention is unbounded until the user acts. The panel shows the number of reports and their combined size, plus a Purge action scoped to the selected report.
- `builder_purge` refuses a directory without `run.json`. Deleting artifacts by name inside an arbitrary path is the one operation here that could destroy something unexpected, so the guard is a precondition, not a warning.

### 4.6 Panel UI

One view: `src/views/Builder.tsx`, registered in the `App.tsx` tab list as **Builder** between *Meetings* and *Diagnostics*, rendered only when `builder_available()` resolves true.

**State machine.**

| State | Content | Primary action |
|---|---|---|
| `checking` | nothing (≤ 1 frame) | — |
| `idle` | what the profile is (two sentences), the source checklist with live availability, the run options, the last report if one exists | **Generate report** |
| `running` | phase label, determinate bar or indeterminate when `total` is unknown, record counter, elapsed time | **Cancel** |
| `done` | summary cards, per-source tables, suppressed list, actions | **Open report** · **Reveal folder** |
| `cancelled` | one line: nothing was written | **Generate report** |
| `error` | the typed message verbatim | **Try again** |
| `unavailable` | not rendered (B8) | — |

**Source checklist.** Three rows, each showing the label, the discovered path (truncated with the full path in `title`), and a status chip. A source with `no_store` is disabled with the reason inline — "Claude Code: not installed" — rather than silently omitted, because an omitted source looks like a bug.

**Summary cards.** Sessions analysed (of present), date range, active days, tool calls, edits, tool error rate. Every card carries its **N** in the label or as a subline. A card whose sample is below minimum-N shows "insufficient data" and the metric name, never a zero.

**Tables.** Three scopes as tabs — Zed · Codex · Union — mirroring `report.md`. Each table: metric, value, N. Grouped by the same six categories the report uses (Volume, Sources, Tools, Steering, Planning proxies, Engineering proxies, Models, Temporal).

**Suppressed.** A collapsible section listing every suppressed metric with its reason (`insufficient_n`, `zero_denominator`, `capability_partial`, `plan_mode_unavailable`). This is presented as a feature, not a failure: it is the evidence that the numbers above are trustworthy.

**Narrative.** When present, rendered as a labelled block: provider, model, whether it ran locally, structured-output mode, and validation status (`passed` / `failed` / `not_run`). A failed narrative shows its error and does not suppress the factual report.

**Actions.** Open report (`opener` → `profile.html`), Reveal folder, Copy path, Purge. All four are available in both `done` and — for a previously selected report — `idle`.

**Accessibility.** As specified in §3.3: captions on every table, scoped headers, `role="progressbar"` with `aria-valuetext`, phase changes only in a polite live region, focus moved to the results heading on completion, `prefers-reduced-motion` respected, no colour-only encoding.

### 4.7 Settings

A `builder` section is added to `Settings` with `#[serde(default)]` so existing settings files load unchanged:

```rust
pub struct BuilderSettings {
    pub sources: Vec<String>,      // default ["zed", "codex", "claude_code"]
    pub include_subagents: bool,   // default false
    pub narrative_enabled: bool,   // default false
    pub provider: String,          // default "ollama"
    pub model: String,             // default "" (must be chosen)
    pub allow_remote: bool,        // default false
    pub out_dir: Option<String>,   // default None → builder::default_out_dir()
}
```

These are **run defaults**, not feature flags (B8). Provider keys reuse the existing secret store and the existing `test_*_connection` commands; the panel never displays a key and never passes one through the webview.

### 4.8 Security invariants

1. **Read-only sources.** Unchanged from 179: the analyzer opens stores read-only and writes only under the chosen output directory.
2. **No transcript text in the webview.** The panel receives `stats.json` and `run.json` content only. Both are aggregate by construction; `include_quotes` is unreachable from the UI (B4).
3. **No new capability.** `core:default` + `opener:default` + `dialog:default` (B7). M0 confirms; any addition is explicit and documented.
4. **Main-window only.** All six commands call `main_window_only`.
5. **No secrets cross IPC.** Provider credentials stay in the Rust core and the OS secret store.
6. **Remote consent is explicit.** `allow_remote` must be true and the confirmation dialog must name the host. A loopback provider never triggers it.
7. **Path validation before write.** B11, enforced in the command, not only in the UI.
8. **Purge is guarded.** A directory must contain `run.json` before any file is removed.
9. **No auto-run.** The app never analyses at launch, on a timer, or on tab focus.

### 4.9 Feature gating and the release union

- `builder` remains an optional feature: `builder = ["dep:zstd", "dep:regex"]`.
- The IPC commands and DTOs compile unconditionally; only their bodies are gated (implementation plan §2.2). `builder_available()` reports the truth.
- The example keeps `required-features = ["builder"]`.
- **Promotion is the union entry.** `builder` was added to `scripts/feature-union.txt` on 2026-12-03 after the B12 measurement passed. Measured release binary: **64,583,680 B without `builder`, 65,922,048 B with it — a delta of 1,338,368 B (1.28 MiB)** against a 2 MiB budget. `regex` was already linked by `bindgen`, `chromiumoxide`, `env_logger`, and `tauri-utils`, so the cost is almost entirely `zstd`. Before promotion, a custom build with `--features builder` shows the panel and the release build hides it via `builder_available()`.

### 4.10 What is deliberately excluded

| Excluded | Reason |
|---|---|
| Charts, sparklines, heatmaps | B9. |
| Auto-refresh or a watch mode | Non-goal; the run is one-shot. |
| Scheduling inside the app | 179 documents `cron`/Task Scheduler as the supported path. A scheduler in a dictation app is scope that has to be maintained forever. |
| History of runs inside the panel beyond the artifacts on disk | The directory listing *is* the history. A database would be a migration and a new source of truth. |
| Editing metric thresholds or minimum N | D9 in 179 fixed them at ≥ 20. Configurable thresholds invite tuning until the answer is comfortable. |
| Anything that ranks sources against each other | 179 D9 forbids comparison. |

---

## 5. Alternatives Considered

| Option | Why rejected |
|---|---|
| **Leave it CLI-only** | Cheapest and defensible. Rejected only because discovery is the entire purpose of promotion; if the gate never passes, this remains the correct answer and nothing is lost. |
| **A "Run" button in Settings, no tab** | Avoids a tab but buries the surface inside a settings page, where destructive-adjacent controls already live and where nobody looks for a report. Worse discoverability than the CLI, not better. |
| **A tray-menu action** | Runs without showing what will be read, and produces no surface to display progress or results. Fails B5 and the transparency goal. |
| **Embed the HTML report in a webview iframe** | Would need `unsafe-inline` or a custom protocol and a CSP exception for local files. Expands the webview's trust boundary to display the same numbers a React view can render natively. |
| **Re-implement the metric engine in TypeScript** | Two implementations of 34 formulas, guaranteed to diverge, and it would move file reading into the webview. Directly contradicts B1. |
| **A separate small Tauri app for the profile** | A second binary, a second installer, a second updater, and a second place to patch. The builder exists *inside* Cognition because it reads the stores Cognition's users already have. |
| **Web-based dashboard served on localhost** | Reintroduces a server and a port, and puts transcript-adjacent data behind an HTTP surface. Contradicts 179 D1. |
| **Auto-run on launch and show the last report** | 85 s of CPU at startup in a dictation app whose hotkey must work immediately. Non-negotiable. |
| **Expose `include_quotes` in the UI** | B4. The desktop app is where an accidental quote-producing click would happen. |

---

## 6. Risks and Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Scope creep back into the engine (new metrics, new sources) | Medium | Medium | B1 and B3: the panel is a consumer; any engine change needs its own proposal. |
| 85 s run feels broken on a slow machine | Medium | Medium | Phase label + counter + Cancel; measure time-to-first-progress-event in M3 and require < 1 s. |
| Blocking the runtime and stalling dictation | Medium | High | B5: blocking thread; M3 gate measures hotkey latency during a run. |
| Token/key leakage through a new IPC path | Low | High | §4.8.5: keys never cross IPC; existing secret-store commands are reused unchanged. |
| Partial output after a kill | Low | Medium | B5: cancel writes nothing; the directory is only created at `write_artifacts`. |
| Purge deleting a user directory | Low | High | §4.5: `run.json` precondition, name allowlist, no recursive delete. |
| Binary growth after union entry | Medium | Low | B12: measured in M0 against a ≤ 2 MiB budget. |
| Accessibility debt shipped as "good enough" | Medium | Medium | §3.3 checklist is a gate item (G3), not a follow-up. |
| Tab confusion: "why is my tab empty?" | Low | Low | Explicit empty state naming the sources found and the one action to take. |
| Drift between `stats.json` and the TS view model | Medium | Medium | A schema-vs-types check in CI (implementation plan §5.4). |

---

## 7. Success Criteria

| # | Criterion | Measurement |
|---|---|---|
| 1 | A new user can produce a report without reading documentation | Three clicks from app open: Builder → Generate → Open report. Verified in a Playwright path. |
| 2 | The app stays usable during a run | Dictation hotkey latency during a run within 50 ms of idle baseline; other tabs switch without a visible stall. |
| 3 | Progress appears promptly | First `builder://progress` event within 1 s of the click on the reference machine. |
| 4 | Cancel is honest | After cancel, the output directory does not exist or contains zero artifacts. |
| 5 | Every displayed number carries its N | Automated: the view model has no numeric field without an accompanying `n`. |
| 6 | Suppression is visible, not hidden | Every suppressed metric in `stats.json` appears in the panel's suppressed list. Count equality asserted in a test. |
| 7 | The panel cannot emit transcript text | `include_quotes` absent from the DTO; a test asserts no quote-bearing key reaches the webview. |
| 8 | No new Tauri capability | `capabilities/main.json` diff is empty. |
| 9 | WCAG 2.2 AA | Manual checklist plus axe scan of the rendered view; zero critical/serious. |
| 10 | Binary delta within budget | Release build with and without `builder` in the union; delta ≤ 2 MiB compressed. |
| 11 | The contract is unchanged | `nvoos.builder.stats/1` schema file is byte-identical to the 179 version. |

---

## 8. Milestones (summary)

| Milestone | Outcome | Effort |
|---|---|---|
| **M0 — De-risk and measure** | Binary delta with `builder` in the union; capability audit; `generate_handler!` gating verified; settings tolerance verified; opener/dialog behaviour on all three platforms | 0.5–1 d |
| **M1 — Control surface** | `RunControl`, `run_controlled`, `Cancelled`, `default_out_dir`, progress granularity, tests; CLI unchanged and re-timed | 1–1.5 d |
| **M2 — IPC** | Seven commands, DTOs, error mapping, concurrency guard, cancel token, progress event, Rust unit tests | 1.5–2 d |
| **M3 — Panel** | `Builder.tsx`, pure `builderModel.ts`, seven states, accessibility, Playwright E2E | 3–4 d |
| **M4 — Settings and retention** | `BuilderSettings`, `serde(default)`, output picker, last-report pointer, purge | 1 d |
| **M5 — Hardening and promotion** | Union entry (if the delta gate passes), CI matrix, docs, cross-platform paths, release note | 1.5–2 d |
| **Total** | | **8.25–15 d** — likely **10 d**, quoted as **10–14 d** |

---

## 9. Open Questions

1. Should the panel warn when the last report is older than 30 days, or silently show its date? (Proposed: show the date, no warning. Staleness is not an error.)
2. Should `builder_sources` probe the stores on every tab focus, or once per launch? (Proposed: on tab focus, because installing an editor mid-session is common; the probe is a `stat` plus a `SELECT count(*)`.)
3. Should a partially-successful run (some sources `no_store`, some `ok`) be presented as success? (Proposed: yes, with the source statuses visible. Failing the whole run because Claude Code is absent would be wrong on every machine that does not have it.)
4. Does the reference machine's `regex` dependency already exist in the release tree via another crate? (M0 answers this; it changes the delta estimate, not the design.)

---

## 10. References

- [Proposal 179 — Local Builder Profile](179-cognition-local-builder-profile-proposal.md) — the engine and the contract this panel consumes.
- [179 — Implementation Plan](179-cognition-local-builder-profile-implementation-plan.md) — M5 §6.1 promotion criteria; §6.2 lists the UI tab as this option.
- [179 — Research](179-cognition-local-builder-profile-research.md) — measurement validity, privacy, OWASP LLM guidance, provider contracts.
- `examples/nvoos-dictate/src-tauri/capabilities/main.json` — the capability set the panel relies on.
- `examples/nvoos-dictate/src-tauri/src/ipc.rs` — `main_window_only`, `download_vision_model` progress pattern, error serialisation.
- `examples/nvoos-dictate/src-tauri/src/error.rs` — `AppError` variants and the no-secrets-in-messages rule.
- `examples/nvoos-dictate/src-tauri/src/builder/mod.rs` — `RunOptions`, `analyze`, `run`, `write_artifacts`, `purge`.
- W3C, *Web Content Accessibility Guidelines 2.2* — 1.3.1, 1.4.1, 1.4.3, 2.2.2, 2.3.3, 2.4.3, 4.1.3.
- W3C, *WAI-ARIA Authoring Practices* — progressbar pattern, live-region politeness.
- Tauri v2 documentation — commands, events, capabilities, `opener` and `dialog` plugins.
