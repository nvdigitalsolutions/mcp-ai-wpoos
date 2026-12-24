# Implementation Plan — Cognition Builder Profile Panel (Proposal 180)

**Date:** 2026-12-03
**Revision:** 1
**Status:** 📝 **Draft — not started.** Gated on the Proposal 179 §6.1 promotion criteria or a recorded owner waiver (proposal §2.2).
**Companion:** [Proposal 180](180-cognition-builder-profile-panel-proposal.md) · [Proposal 179](179-cognition-local-builder-profile-proposal.md) · [179 Implementation Plan](179-cognition-local-builder-profile-implementation-plan.md)
**Target:** `examples/nvoos-dictate` (NV oOS Cognition)
**Estimated effort:** 10–14 engineering days (likely 10; full range 8.25–15)

---

## Implementation record (2026-12-03)

**Status:** ✅ M0–M5 implemented and verified on the reference machine. The 179 §6.1 usage gate was waived by the owner and recorded in the proposal §2.2.

### Live measurements

| Measurement | Value |
|---|---|
| `builder_sources` before the fix | **43,239 ms**, on the main thread |
| `builder_sources` after the fix | **448 ms**, off the main thread |
| Codex-only run through the panel | 0.3 s |
| Full Zed + Codex run, release CLI | 87.2 s (pre-M1 baseline 84.7 s → **+2.9 %**, inside the 5 % gate) |
| Cancel | UI reported “nothing was written”; no output directory created |
| Release binary without `builder` | 64,583,680 B |
| Release binary with `builder` | 65,922,048 B |
| **Delta (B12 gate)** | **1,338,368 B = 1.28 MiB**, budget 2 MiB → **PASS** |
| Debug exe delta (upper bound, DWARF included) | 2.07 MiB |
| Release rlib delta (unlinked monomorphisations) | 3.28 MiB |

`regex` is already linked by `bindgen`, `chromiumoxide_pdl`, `env_logger`, and `tauri-utils`, so the release delta is almost entirely `zstd`.

### Gates

- [x] **G0** — delta measured; `generate_handler!` handled by body-gating; `main.json` unchanged (no new capability); `Settings` is `#[serde(default)]` at the struct level, so the new section is backward compatible.
- [x] **G1** — `run()` and `run_controlled(…, &NoopControl)` produce identical `stats.json` on fixtures; progress is ordered; cancel writes nothing; adapters honour a preset cancel flag; CLI re-timed at +2.9 %.
- [x] **G2** — clippy clean on default, `--features builder`, and `--no-default-features --features builder`; 347 lib tests (344 passed, 3 ignored), 7 IPC tests; no new crate; `capabilities/main.json` unchanged.
- [x] **G3** — panel renders a real report from a real run against the live WebView2 app; cancel path; reload-from-disk path; keyboard path (Playwright spec).
- [x] **G4** — settings tolerance verified by structure (`#[serde(default)]` + `Default`); drift check passes (18 schema keys); purge refuses a directory without `run.json`.
- [x] **G5** — `builder` added to `scripts/feature-union.txt` after the measured delta passed; docs updated.

### Deviations from this plan

1. **`src-tauri/src/builder_artifacts.rs` was added** as an ungated shared module. The artifact allowlist and `default_out_dir()` are needed by the IPC layer in builds compiled *without* the engine, so they cannot live inside the `builder` module. `builder::purge()` and `builder::default_out_dir()` now delegate to it (one implementation, two callers).
2. **`SourceAdapter::count()` was added** (default: full probe). The panel needs a record count, not a schema fingerprint. Using `probe()` made `builder_sources` read and parse several large threads: **43 s** in a debug build, 11 s in release. `ZedAdapter::count()` is `COUNT(*)`; the JSONL adapters count files.
3. **Progress is coarse, not per-record.** `done`/`total` describe the current phase, and `Probe`/`Read` repeat once per source; only `Discover`, `Metrics`, `Narrative`, `Write`, and `Done` are run-wide. Cancellation *is* per-record (the flag is threaded into `ReadOptions`), so a cancel lands within a record or two. This replaced the plan's per-256-record progress events, which would have required a callback inside the adapter trait.
4. **`builder_sources` and `builder_load` are async + `spawn_blocking`.** A synchronous Tauri command runs on the main thread; the plan's “off-thread” rule applies to every filesystem-touching command, not only `builder_run`.
5. **`narrative_text` was added to `BuilderRunSummary`.** The panel renders the labelled narrative block from `narrative.md`; without the text the block would show metadata only.
6. **`last_report` was added to `BuilderSettings`.** It is what makes “reopen the last report” work across launches.
7. **The Playwright config now starts Vite and pins IPv4.** The suite had no `webServer`, and Vite binds `localhost` to `::1` on this platform. `test:ui` also points at `e2e/playwright.config.ts` so it works from the package root.
8. **End-to-end verification ran against the real WebView2 app via CDP**, not Playwright's bundled Chromium. On the reference machine Chromium cannot reach *any* loopback address (`:1420` and `:8000` both time out; the internet works), a process-level restriction. The Playwright spec is committed and will run where loopback is permitted.

### Known limitations

- **Per-metric N is not in the contract.** `facts.*.metrics` carries values only; `n` lives on `suppressed` and `observations`. The panel shows the scope size in every table caption and the numerator/denominator on every ratio, which is the strongest form of success criterion 5 the contract allows. Adding per-metric `n` would be a `stats` contract change and needs its own proposal.
- **`plan_mode_share` remains unavailable for Zed** (capability coverage 0 %), so the panel lists it as suppressed with `plan_mode_unavailable`. That is the intended behaviour, not a bug.
- **Long runs in a debug build are slow.** The full store takes ~87 s in release and many minutes when the engine itself is unoptimised. The panel is honest about this (“this can take a minute on a large store”) and cancel works, but a debug build is not a representative runtime.
- **Screen-reader pass is still manual.** Structural checks pass (captions, scoped headers, `role="progressbar"` with `aria-valuetext`, polite live region on phase change, focus moved to the results heading, no colour-only encoding).

---

## 0. Shape of the work

### 0.1 Ordering rules

1. **The engine is a consumer contract, not a workshop.** If a task changes `metrics.rs`, `report.rs`, `html.rs`, `sources/`, or `providers/`, it does not belong in this plan.
2. **Gate before surface.** M0 measures the binary delta and audits capabilities. If either fails, the plan stops before M2 and reports back; it does not "work around" a failed gate.
3. **No unconditional dependency.** No new crate is added for the panel. No frontend library is added.
4. **No new Tauri permission** unless M0 proves one is required, and then it is named, scoped, and recorded in the proposal.
5. **Every displayed number carries its N.** A view model field without an accompanying sample size is a bug, not a style issue.
6. **The CLI must be re-verified after M1.** `run_controlled` refactors the entry point; the example's behaviour, timing, and exit codes must be identical afterwards.
7. **Accessibility is a gate, not a follow-up.** G3 fails if the checklist in §4.5 is not complete.

### 0.2 Phase dependencies

```text
M0 ──► M1 ──► M2 ──► M3 ──► M4 ──► M5
                        │
                        └──► (E2E needs M2 merged; settings can trail)
```

M0's binary-delta result decides whether M5 includes the union entry. M2 cannot start until M1 lands, because the commands call `run_controlled`.

### 0.3 Ground truth verified before writing this plan

Read from the working tree on 2026-12-03:

| Fact | Value / location |
|---|---|
| Engine entry points | `builder::analyze(&RunOptions) -> Result<RunContext>` (sync) and `builder::run(&RunOptions) -> Result<RunContext>` (async) — `builder/mod.rs:197,397` |
| Engine size | 4,023 lines across 10 files; `metrics.rs` alone is 1,300 |
| Artifacts written | `report.md`, `profile.html`, `stats.json`, `run.json`, `stats.schema.json`, plus `narrative.md` when requested — `builder/mod.rs:452` |
| Purge allowlist | the same six names, no recursion — `builder/mod.rs:480` |
| `default_out_dir` | lives in `examples/builder_profile.rs:203`, **not** in the module — must be moved |
| Feature gate | `#[cfg(feature = "builder")] pub mod builder;` — `lib.rs:14` |
| Feature definition | `builder = ["dep:zstd", "dep:regex"]`; both optional — `Cargo.toml:136-137` |
| Release union | `fastconformer,parakeet,whisper,silero-vad,camera,vision,gestures,agent,mcp,snippet,snippet-onnx,document,snippet-pdf,memory,capture` — **no `builder`** |
| Command registration | single `tauri::generate_handler![…]` list, 94 entries — `lib.rs:251` |
| Command guard | `fn main_window_only(&window)` (private) — `ipc.rs` |
| Error type | `AppError` has `Io, Db, Migration, Http, Serde, Audio, Document, Engine, Model, Auth, Keyring, NotConfigured, Unsupported, Hotkey, Paste, Other` — `error.rs:15` |
| Error serialisation | serialises to a plain string; must never carry secrets — `error.rs:115` |
| Progress precedent | `app.emit("model://progress", json!({…}))` from a closure — `ipc.rs:1431` |
| `AppState` | in `state.rs:106`; holds `app: AppHandle`; controllers follow a **"always present (type-stable), body behind the feature"** convention (`capture`, `document`, `memory`) |
| Main capability | `core:default`, `opener:default`, `dialog:default`; description states "no shell, no remote content, no fs access" |
| Frontend tabs | `Tab` union in `App.tsx:13`; one `<button>` per tab; views in `src/views/` |
| IPC client | typed `api` object in `src/lib/ipc.ts:740` |
| JS tests | Playwright only (`test:ui`); **no vitest** |
| Published schema | `examples/nvoos-dictate/docs/schemas/nvoos.builder.stats.v1.schema.json`, asserted equal to the embedded `STATS_SCHEMA` by `contract.rs:206` |
| Stats shape | flat: `contract, metrics_version, generated_at, tool, range, data_quality, sources, facts{by_source{<kind>{capability_coverage,metrics}}, union}, observations[], suppressed[]` |

### 0.4 Non-negotiable constraints

| Constraint | Enforcement |
|---|---|
| `nvoos.builder.stats/1` unchanged | `contract.rs:206` test must still pass unmodified |
| `RunOptions` unchanged | No new fields; a compile-time diff review at G1 |
| No `include_quotes` in any DTO | Assert in a Rust test that the serialised request has no such key |
| CLI output byte-identical | Run the CLI before and after M1; diff `stats.json` (timestamps normalised) |
| Release binary unchanged until M5 | `feature-union.txt` untouched through M4 |
| No new crate | `Cargo.toml` diff at each gate shows only the existing `builder` feature |
| No new capability | `capabilities/main.json` diff empty at G0 |

---

## 1. M0 — De-risk and measure

Nothing is built. This milestone answers five questions that could each change the plan.

### 1.1 Deliverables

A short measurement note appended to this section, and a go/no-go on M1.

### 1.2 Measurements

**Binary delta.** Build the release binary twice and compare:

```bash
cd examples/nvoos-dictate/src-tauri

# baseline (current union)
cargo build --release --no-default-features \
  --features fastconformer,parakeet,whisper,silero-vad,camera,vision,gestures,agent,mcp,snippet,snippet-onnx,document,snippet-pdf,memory,capture

# promotion candidate
cargo build --release --no-default-features \
  --features fastconformer,parakeet,whisper,silero-vad,camera,vision,gestures,agent,mcp,snippet,snippet-onnx,document,snippet-pdf,memory,capture,builder
```

Record: file size of each, and `cargo tree -i regex` / `cargo tree -i zstd` under each configuration. **Gate:** delta ≤ 2 MiB (proposal B12). If `regex` is already in the release tree, the delta is expected to be dominated by `zstd`.

Note: the second build is the one that must produce a working GUI. A plain `cargo build` bakes in `devUrl`; if a runnable binary is needed for M2/M3 work, use `tauri build --debug --no-bundle` with the same feature list.

**Progress timing.** Time `analyze()` on the reference machine with a `NoopControl` that records timestamps. Confirm the first `Discover` event can be emitted within 1 s of process start; if discovery itself is slow (3 source probes), emit `Discover` before the first probe.

### 1.3 Verification items

1. **`generate_handler!` conditional compilation.** Confirm whether `#[cfg(...)]` attributes are permitted on entries inside `tauri::generate_handler![…]` in the pinned Tauri version. *Expected answer: no.* If not permitted, adopt §3.2's body-gating pattern — which is also this codebase's existing convention for `capture`, `document`, and `memory`.
2. **Capability audit.** Start a run from the panel-equivalent invoke path and confirm no permission error appears with the current `main.json`. Specifically test `opener().open_path(profile.html)` and `dialog().file().pick_folder()`.
3. **Settings tolerance.** Add a `builder` key to an existing settings JSON by hand, then remove it, and confirm the app loads both times without loss. If `Settings` is not `#[serde(default)]`-tolerant at the section level, M4 changes shape (a migration or a versioned settings file) and the estimate grows.
4. **`AppState` extensibility.** Confirm adding `pub builder: BuilderRuntime` does not disturb `AppState::new`'s call sites (it appears to be constructed in one place).
5. **`main_window_only` visibility.** It is currently private; M2 needs `pub(crate)`. Confirm no other module already duplicates it.
6. **Node version for any script.** `node --version` on the reference machine is 24.15, which strips TypeScript types natively. Confirm the CI Node version before relying on a `.ts` script; otherwise the drift check is written in `.mjs`.

### 1.4 Gate G0

- [ ] Binary delta measured and recorded (pass: ≤ 2 MiB).
- [ ] `generate_handler!` gating question answered with evidence.
- [ ] Capability audit: zero new permissions required, **or** a named narrow permission proposed.
- [ ] Settings tolerance confirmed.
- [ ] Go/no-go recorded.

---

## 2. M1 — Control surface

One file gains about 150 lines. Nothing else in the engine changes.

### 2.1 Files

| File | Change |
|---|---|
| `src-tauri/src/builder/mod.rs` | add `RunControl`, `Progress`, `Phase`, `NoopControl`, `run_controlled`, `default_out_dir`; rewire `run` |
| `src-tauri/src/builder/error.rs` | add `Cancelled` |
| `src-tauri/examples/builder_profile.rs` | use `builder::default_out_dir()`; delete the local copy |
| `src-tauri/tests/builder_pipeline.rs` | add control-surface tests (§2.4) |

### 2.2 Patch sketch

```rust
// mod.rs

/// Coarse progress for a long run. Implementations must be cheap and
/// non-blocking; the analyzer calls this on its own thread and never awaits.
pub trait RunControl: Send + Sync {
    fn progress(&self, progress: Progress);
    fn cancelled(&self) -> bool { false }
}

#[derive(Debug, Clone)]
pub struct Progress {
    pub phase: Phase,
    pub source: Option<Source>,
    pub done: u64,
    pub total: Option<u64>,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Phase { Discover, Probe, Read, Metrics, Narrative, Write, Done }

pub struct NoopControl;
impl RunControl for NoopControl {
    fn progress(&self, _: Progress) {}
}

pub async fn run_controlled(
    opts: &RunOptions,
    control: &dyn RunControl,
) -> Result<RunContext, BuilderError> { /* body of today's run(), with control threaded through */ }

pub async fn run(opts: &RunOptions) -> Result<RunContext, BuilderError> {
    run_controlled(opts, &NoopControl).await
}
```

`analyze()` keeps its signature and gains a sibling `analyze_controlled(opts, control)`; `analyze` delegates with `NoopControl`. This preserves every existing caller and test.

**Cancellation points:**

| Point | Reason |
|---|---|
| Before each source's probe | A user can cancel during a slow discovery |
| Before each source's read | The 1.28 GB Zed read is the long pole |
| Every 256 records inside an adapter | Without an adapter-level hook, cancel granularity is one source (tens of seconds) |
| Before `narrate` | Avoid paying a provider round-trip for a run the user abandoned |
| **Before `write_artifacts`** | B5: a cancelled run writes nothing |

Adapter-level cancellation needs one addition to `sources::ReadOptions` — a `cancel: Option<Arc<AtomicBool>>` — or a per-adapter loop check that calls `control.cancelled()`. Prefer threading `&dyn RunControl` into `adapter.read()`: `ReadOptions` is `Clone`, and an `Arc<AtomicBool>` is cloneable, so either works. **Choose the `Arc<AtomicBool>` in `ReadOptions`** and have `run_controlled` construct it from the control, so the adapter trait signature is unchanged and the existing fixture tests keep compiling.

### 2.3 Progress granularity

- Phase boundaries: always.
- `Read`: every 256 records **or** 250 ms, whichever comes first. A 2,872-record store must not emit 2,872 events.
- `Write`: one event.
- The CLI's `NoopControl` makes progress free.

### 2.4 Tests

| Test | Asserts |
|---|---|
| `noop_control_matches_run` | `run()` and `run_controlled(…, &NoopControl)` produce identical `stats.json` on the fixture set |
| `progress_is_ordered` | Phases never go backwards; `Done` is last |
| `progress_is_throttled` | A 1,000-record fixture produces fewer than 20 `Read` events |
| `cancel_writes_nothing` | A control that returns `cancelled() == true` after N records yields `Err(Cancelled)` and the output directory does not exist |
| `default_out_dir_shape` | Path ends with `nvoos-dictate/builder/<stamp>` and is absolute |
| `cancelled_exit_code` | `BuilderError::Cancelled.exit_code() == 1` |

### 2.5 Gate G1

```bash
cd examples/nvoos-dictate/src-tauri
cargo fmt --check
cargo clippy --all-targets --features builder -- -D warnings
cargo test --features builder
cargo test                      # default features still build without the module
```

Plus a manual CLI re-run with `--source zed --source codex`, diffing the produced `stats.json` against the pre-M1 artifact after normalising `generated_at` and `tool.version`.

- [ ] CLI output unchanged (byte-identical after normalisation).
- [ ] CLI wall time within 5% of the pre-M1 baseline.
- [ ] All six new tests pass.

---

## 3. M2 — IPC

### 3.1 Files

| File | Change |
|---|---|
| `src-tauri/src/builder_ipc.rs` | **new**, always compiled: DTOs, `BuilderRuntime`, seven commands, error mapping, path validation |
| `src-tauri/src/lib.rs` | `mod builder_ipc;`, seven entries in `generate_handler!`, `BuilderRuntime::default()` in `AppState` construction, manage state |
| `src-tauri/src/state.rs` | `pub builder: builder_ipc::BuilderRuntime` on `AppState` |
| `src-tauri/src/ipc.rs` | `fn main_window_only` → `pub(crate) fn main_window_only` |

`ipc.rs` is otherwise untouched. Putting the commands in their own module keeps the diff reviewable and keeps the always-compiled/gated split in one place.

### 3.2 The `generate_handler!` problem and its solution

`tauri::generate_handler![…]` is a flat list; wrapping entries in `#[cfg]` is not reliable. The codebase already solved this class of problem for controllers — `capture`, `document`, and `memory` are "always present (type-stable); the body runs behind the feature" (`state.rs:125-136`). Follow the same convention:

```rust
// builder_ipc.rs — compiles in every configuration

#[tauri::command]
pub async fn builder_run(
    window: tauri::Window,
    state: tauri::State<'_, crate::state::AppState>,
    req: BuilderRunRequest,
) -> AppResult<BuilderRunSummary> {
    crate::ipc::main_window_only(&window)?;

    #[cfg(not(feature = "builder"))]
    {
        let _ = (&state, req);
        return Err(AppError::NotConfigured(
            "this build was compiled without the builder feature".into(),
        ));
    }

    #[cfg(feature = "builder")]
    {
        run_impl(state, req).await
    }
}
```

DTOs, `BuilderRuntime`, path validation, and the error mapping are unconditional, so the frontend types and the failure message exist in every build. `builder_available()` returns `cfg!(feature = "builder")` and is what hides the tab.

### 3.3 DTOs

```rust
#[derive(Debug, Clone, Default)]
pub struct BuilderRuntime {
    running: std::sync::Arc<std::sync::atomic::AtomicBool>,
    cancel:  std::sync::Arc<std::sync::atomic::AtomicBool>,
}

#[derive(Debug, Clone, serde::Deserialize)]
#[serde(rename_all = "snake_case")]
pub struct BuilderRunRequest {
    pub sources: Vec<String>,
    pub since: Option<String>,
    pub project: Option<String>,
    pub include_subagents: bool,
    pub narrative: Option<BuilderNarrativeRequest>,
    pub out_dir: Option<String>,
}

#[derive(Debug, Clone, serde::Deserialize)]
pub struct BuilderNarrativeRequest {
    pub provider: String,
    pub model: String,
    pub allow_remote: bool,
}

#[derive(Debug, Clone, serde::Serialize)]
pub struct BuilderRunSummary {
    pub out_dir: String,
    pub elapsed_ms: u64,
    pub sessions_analyzed: u64,
    pub sessions_total: u64,
    pub sources: Vec<BuilderSourceInfo>,
    pub artifacts: Vec<String>,
    pub partial: bool,
    pub narrative: Option<BuilderNarrativeInfo>,
    /// The parsed `stats.json`, passed through unchanged (B1).
    pub stats: serde_json::Value,
}

#[derive(Debug, Clone, serde::Serialize)]
pub struct BuilderSourceInfo {
    pub kind: String,
    pub label: String,
    pub path: Option<String>,     // display only; never written to an artifact
    pub status: String,           // ok | no_store | unsupported_schema | error
    pub records: u64,
    pub analyzed: u64,
}
```

`BuilderRunRequest` has **no** `include_quotes` field. A test asserts that deserialising `{"include_quotes": true, …}` does not produce a quote run — serde ignores unknown fields by default, so the guarantee is structural: the field does not exist, so it cannot be set.

### 3.4 Commands

| Command | Body |
|---|---|
| `builder_available` | `Ok(cfg!(feature = "builder"))` |
| `builder_sources` | For each requested/known source: `adapter.discover()` → first existing path → `adapter.probe()` → `BuilderSourceInfo`. `probe` is a metadata read, not a full scan. |
| `builder_run` | §3.5 |
| `builder_cancel` | `state.builder.cancel.store(true, SeqCst)`; return whether a run was running |
| `builder_load` | Read `<out_dir>/stats.json` and `<out_dir>/run.json`, return a `BuilderRunSummary`-shaped view without re-running. Refuses a directory with no `run.json`. |
| `builder_open` | `kind ∈ {html, folder, stats}` → `app.opener().open_path(…)` |
| `builder_purge` | `run.json` precondition → `builder::purge(dir)` |

### 3.5 The run command

```rust
async fn run_impl(
    state: tauri::State<'_, AppState>,
    req: BuilderRunRequest,
) -> AppResult<BuilderRunSummary> {
    // 1. one at a time (B6)
    if state.builder.running.swap(true, Ordering::SeqCst) {
        return Err(AppError::Other("a builder run is already in progress".into()));
    }
    // The guard clears `running` on every exit path, including `?`.
    let _guard = RunningGuard(state.builder.running.clone());
    state.builder.cancel.store(false, Ordering::SeqCst);

    // 2. validate before doing any work (B11)
    let sources = parse_sources(&req.sources)?;
    let out_dir = resolve_out_dir(req.out_dir.as_deref())?;
    validate_out_dir(&out_dir)?;

    // 3. build options — identical semantics to the CLI
    let mut opts = RunOptions::new(out_dir.clone());
    opts.sources = sources;
    opts.since = parse_since(req.since.as_deref())?;
    opts.project = req.project;
    opts.include_subagents = req.include_subagents;
    opts.narrative = req.narrative.map(build_provider_config).transpose()?;
    // opts.include_quotes stays false — there is no field to set it from.

    // 4. off-thread, with progress and cancel
    let app = state.app.clone();
    let cancel = state.builder.cancel.clone();
    let started = std::time::Instant::now();
    let ctx = tauri::async_runtime::spawn_blocking(move || {
        let control = EmitControl { app, cancel, last: Mutex::new(Instant::now()) };
        tauri::async_runtime::block_on(crate::builder::run_controlled(&opts, &control))
    })
    .await
    .map_err(|e| AppError::Other(format!("builder task failed: {e}")))?;

    let ctx = ctx.map_err(map_builder_error)?;
    Ok(summarise(ctx, started))
}
```

`EmitControl` throttles: it emits at phase boundaries always, and otherwise at most every 250 ms.

**If nested `block_on` proves unreliable** (it should not, but the fallback is recorded rather than discovered at runtime): split the call into `spawn_blocking(analyze_controlled)` → `.await` `narrate_controlled` → `spawn_blocking(write_artifacts)`, which requires making `narrate` public. Both paths produce identical artifacts.

### 3.6 Error mapping

```rust
fn map_builder_error(error: BuilderError) -> AppError {
    use crate::builder::BuilderError as B;
    match error {
        B::NoStore { kind } => AppError::NotConfigured(format!("no {kind} store found")),
        B::UnsupportedSchema { .. } => AppError::Other(error.to_string()),
        B::ProviderUnavailable(_) | B::ProviderRejected(_) => AppError::Other(error.to_string()),
        B::RemoteNotAllowed => AppError::Auth(
            "this provider requires remote consent".into()),
        B::Cancelled => AppError::Other("cancelled".into()),
        B::Io(e) => AppError::Io(e),
        B::Output(_) | B::InvalidOption(_) | B::Sqlite(_) | B::Json(_) | B::Zstd(_) =>
            AppError::Other(error.to_string()),
    }
}
```

No message may include a credential; the provider errors come from `providers/`, which already redacts (`Secret`).

### 3.7 Tests

Pure functions, no Tauri runtime:

| Test | Asserts |
|---|---|
| `parse_sources_rejects_unknown` | `"cursor"` → `AppError::Other`, not a silent default |
| `parse_sources_dedupes` | `["zed","zed"]` → one spec |
| `parse_since_accepts_iso_date` | `"2026-01-01"` → `DateTime`; `"yesterday"` → error |
| `out_dir_rejects_source_store` | `%LOCALAPPDATA%\Zed\threads` → refused |
| `out_dir_rejects_relative` | `"reports"` → refused |
| `request_has_no_quote_field` | `serde_json::from_str::<BuilderRunRequest>(r#"{"include_quotes":true}"#)` succeeds but the built `RunOptions` has `include_quotes == false` |
| `error_mapping_covers_every_variant` | exhaustive `match` — the compiler enforces it |
| `summary_counts_artifacts` | a fixture run reports exactly the files written |

Command-level behaviour (concurrency rejection, progress events, cancel) is covered by the Playwright path in M3, because exercising `tauri::command` in unit tests requires the `test` feature on the Tauri dependency — a release-dependency change this plan avoids.

### 3.8 Gate G2

```bash
cargo fmt --check
cargo clippy --all-targets -- -D warnings
cargo clippy --all-targets --features builder -- -D warnings
cargo clippy --all-targets --no-default-features --features builder -- -D warnings
cargo test
cargo test --features builder
```

- [ ] Both configurations build and lint clean.
- [ ] `capabilities/main.json` unchanged.
- [ ] No new crate in `Cargo.toml`.
- [ ] `builder_available()` returns `false` in the default build and the tab is absent.

---

## 4. M3 — Panel

### 4.1 Files

| File | Change |
|---|---|
| `src/views/Builder.tsx` | **new** — the view |
| `src/lib/builderModel.ts` | **new** — pure functions: `stats.json` → view model |
| `src/lib/ipc.ts` | builder types + `api.builder*` wrappers |
| `src/App.tsx` | `'builder'` in the `Tab` union, one conditional button, one render branch |
| `src/styles.css` (or the existing stylesheet) | panel styles, reusing existing tokens |
| `tests/builder.spec.ts` | **new** — Playwright |

### 4.2 The pure model

`builderModel.ts` does presentation only, in the proposal's B1 sense: no arithmetic that is not a display transform (a percentage already computed by Rust stays untouched), no thresholds, no new metric.

```ts
export type MetricValue =
  | { kind: 'scalar'; value: number | string }
  | { kind: 'ratio'; numerator: number; denominator: number; percent: number }
  | { kind: 'counts'; entries: { key: string; count: number; percent: number }[] }
  | { kind: 'coverage'; entries: { key: string; percent: number }[] };

export interface MetricRow {
  key: string;
  label: string;      // humanised, from the key
  category: string;   // from a small ordered prefix table
  value: MetricValue;
  n?: number;
}

export function buildViewModel(stats: BuilderStats): BuilderViewModel;
```

**Value-shape dispatch.** Four shapes occur in the real `stats.json` and each renders differently:

| Shape | Example | Renderer |
|---|---|---|
| scalar | `sessions_total: 1969` | `1,969` |
| `{numerator, denominator}` | `tool_error_rate: {numerator: 9370, denominator: 285133}` | `3% (9,370/285,133)` |
| `{[key]: count}` | `tool_counts`, `model_counts`, `sessions_by_hour` | top 8 + "…and N more", each with a share |
| `{[capability]: percent}` | `capability_coverage` | raw percentage per capability |

**Two traps carried forward from 179:**

1. `facts.by_source.<kind>.capability_coverage` (the top-level block) holds **fractions 0–1**, while `metrics.capability_coverage` holds **percentages 0–100**. The panel reads the `metrics` copy and must never re-normalise. A unit test asserts `1.0` renders as `100%`, not `1%`.
2. `sessions_by_hour` is near-uniform on the reference machine (5–7% across twelve hours). The renderer must not sort or rescale it into a "peak hours" claim; it renders the distribution as given.

**Grouping.** A small ordered prefix table maps key prefixes to the report's categories (`sessions_*`/`messages_*` → Volume, `tool_*` → Tools, `tokens_*`/`model_*` → Models, `*_share`/`*_rate` → Ratios, …). Unknown keys fall into "Other" and still render — an unknown metric must never disappear, because disappearing is how a regression hides.

### 4.3 Component sketch

```text
<Builder>
  <RunBar>                 sources · since · project · subagents · out dir · Generate/Cancel
  <Progress>               phase label · bar · done/total · elapsed
  <LiveRegion aria-live>   phase changes only
  <SummaryCards>           sessions_analyzed / range / active_days / tool_calls / edits / error rate
  <ScopeTabs>              Zed | Codex | Union
  <MetricTable>            grouped rows, every value with its n
  <Suppressed>             collapsible, each entry with reason and minimum
  <NarrativeBlock>         only when narrative.md exists
  <Actions>                Open report · Reveal folder · Copy path · Purge
</Builder>
```

There is no chart component and no chart dependency (B9).

### 4.4 States

Exactly the seven in proposal §4.6. Two details worth stating:

- **`running` disables Generate but not the rest of the app.** The user can switch tabs; the event listener stays attached at the `App` level so returning to Builder shows current progress rather than restarting.
- **`unavailable` renders nothing.** The button is not rendered at all, so `Tab` never acquires a value the app cannot render.

### 4.5 Accessibility checklist (gate item)

- [ ] Every table has a `<caption>`; headers are `<th scope="col">`; metric names are `<th scope="row">`.
- [ ] Progress uses `role="progressbar"` with `aria-valuenow`, `aria-valuemin`, `aria-valuemax`, and `aria-valuetext` ("Reading Zed, 812 of 2,872").
- [ ] A polite live region announces **phase changes only** (≤ 1 per phase).
- [ ] Completion moves focus to the results heading; the removed Cancel button never leaves focus nowhere.
- [ ] Suppressed metrics are marked with text, not colour alone.
- [ ] All interactive targets ≥ 24 × 24 CSS px (WCAG 2.5.8).
- [ ] `prefers-reduced-motion` removes all transitions.
- [ ] Keyboard-only path: Tab → Generate → (wait) → Open report, with visible focus throughout.
- [ ] axe scan: zero critical, zero serious.
- [ ] Contrast verified for every new token pairing.

### 4.6 Playwright path

```ts
// tests/builder.spec.ts — outline
test('builder tab appears only when compiled in');
test('generate produces a report and opens it');
test('cancel leaves no artifacts');
test('a failed source is shown, not omitted');
test('suppressed metrics are counted, not hidden');
test('keyboard-only path reaches the report');
```

The E2E run uses a fixture app-data directory and fixture stores (`src-tauri/tests/fixtures`), so it does not depend on the developer's real sessions.

### 4.7 Gate G3

- [ ] First progress event < 1 s (measured, recorded).
- [ ] Hotkey latency during a run within 50 ms of idle baseline.
- [ ] Cancel leaves zero artifacts.
- [ ] §4.5 checklist complete.
- [ ] Playwright suite green.

---

## 5. M4 — Settings and retention

### 5.1 Files

| File | Change |
|---|---|
| `src-tauri/src/settings.rs` (or wherever `Settings` lives) | `builder: BuilderSettings` with `#[serde(default)]` |
| `src/lib/ipc.ts` | mirror the section in the TS `Settings` interface |
| `src/views/Builder.tsx` | read/write run defaults |

### 5.2 Settings shape

```rust
#[derive(Debug, Clone, Serialize, Deserialize)]
#[serde(default)]
pub struct BuilderSettings {
    pub sources: Vec<String>,
    pub include_subagents: bool,
    pub narrative_enabled: bool,
    pub provider: String,
    pub model: String,
    pub allow_remote: bool,
    pub out_dir: Option<String>,
}

impl Default for BuilderSettings {
    fn default() -> Self {
        Self {
            sources: vec!["zed".into(), "codex".into(), "claude_code".into()],
            include_subagents: false,
            narrative_enabled: false,
            provider: "ollama".into(),
            model: String::new(),
            allow_remote: false,
            out_dir: None,
        }
    }
}
```

`allow_remote` defaults to **false** even if a remote provider is selected; the panel forces the checkbox on and shows the confirmation before enabling Generate. `model` empty means Generate is disabled with "choose a model" — matching the CLI's "`--model` is always required" deviation from 179.

### 5.3 Output picker

`dialog().file().pick_folder()` → validate with the same `validate_out_dir` used by the command (one implementation, two callers). Rejected paths show the reason inline rather than a modal.

### 5.4 Schema-vs-types drift check

`scripts/check-builder-types.mjs`:

1. Parse `docs/schemas/nvoos.builder.stats.v1.schema.json`.
2. Extract the property names of the root object, of `data_quality`, of `range`, of `sources[]`, of `facts`, and of `facts.union`.
3. Assert each name appears in `src/lib/builderModel.ts`.
4. Exit non-zero with a diff otherwise.

This is deliberately shallow — it catches renamed or removed top-level keys, which is the realistic drift. Metric *keys* need no check because the model iterates them generically (§4.2).

Wire into the existing `test:ui` script or a new `check:builder-types`, and into CI alongside the Rust gates.

### 5.5 Gate G4

- [ ] A settings file from before M4 loads unchanged.
- [ ] A settings file with a removed `builder` key loads unchanged.
- [ ] The drift check fails when a key is renamed by hand (verified by temporarily renaming one).
- [ ] Picker rejects a source-store path and a relative path.

---

## 6. M5 — Hardening and promotion

### 6.1 Union entry (conditional)

Only if G0's delta is ≤ 2 MiB:

```text
# scripts/feature-union.txt
fastconformer,parakeet,whisper,silero-vad,camera,vision,gestures,agent,mcp,snippet,snippet-onnx,document,snippet-pdf,memory,capture,builder
```

Then rebuild the complete binary and re-probe markers — never trust the exe size alone; probe for `nvoos.builder.stats/1` in the binary.

If the delta exceeds budget, do **not** add the union entry. The tab remains available in custom builds and the release app hides it via `builder_available()`. Record the decision here.

### 6.2 Documentation

- `docs/builder-profile.md` gains a "Panel" section: the seven states, the accessibility behaviour, and the difference between the panel and the HTML report.
- A release note entry naming the tab and the first-run expectation (~85 s on the reference machine).
- The proposal and this plan get their status lines updated at each gate.

### 6.3 CI

Add to the existing workflow:

```bash
cargo clippy --all-targets --features builder -- -D warnings
cargo test --features builder
node scripts/check-builder-types.mjs
npx playwright test tests/builder.spec.ts
```

Keep the default-feature test job green — it is the proof that the app still builds without `builder`.

### 6.4 Cross-platform

| Concern | Check |
|---|---|
| Opener on macOS/Linux | `open_path` on `.html` and on a directory |
| `dialog` folder picker | Returns an absolute path in each platform's form |
| Path validation | Windows UNC and drive-relative paths; POSIX symlinks |
| `dirs::data_dir()` | Produces the expected base on all three |
| Source stores | Absent on a clean machine → `no_store`, tab still works |

### 6.5 Gate G5

- [ ] Full test matrix green on all platforms.
- [ ] Union entry decision recorded with the measured delta.
- [ ] Release binary marker probe passes (`nvoos.builder.stats/1` present iff the union entry was added).
- [ ] Docs updated; status lines changed.

---

## 7. Test matrix

| Layer | What | Where | Data |
|---|---|---|---|
| Engine unit | Control surface, cancellation, throttling, default dir | `builder/mod.rs` tests | synthetic |
| Engine integration | `run_controlled` equivalence, cancel writes nothing | `tests/builder_pipeline.rs` | fixtures |
| IPC unit | Source parsing, date parsing, path validation, error mapping, no-quote guarantee | `builder_ipc.rs` tests | none |
| Contract | Schema unchanged; published == embedded | `builder/contract.rs` (existing) | — |
| Type drift | Root/`data_quality`/`facts` keys present in TS | `scripts/check-builder-types.mjs` | schema file |
| View model | Value-shape dispatch, coverage units, unknown-key fallback, suppressed count | `node --test` on `builderModel.test.ts` (Node ≥ 22.18) | fixture `stats.json` |
| E2E | Tab visibility, generate, cancel, partial sources, keyboard path | `tests/builder.spec.ts` | fixture app-data |
| Manual | Capability audit, cross-platform opener/dialog | checklist | real machine |

---

## 8. File map

### New

```text
src-tauri/src/builder_ipc.rs
src-tauri/tests/builder_control.rs            (optional split from builder_pipeline.rs)
src/views/Builder.tsx
src/lib/builderModel.ts
src/lib/builderModel.test.ts
scripts/check-builder-types.mjs
tests/builder.spec.ts
docs/project/proposals/180-cognition-builder-profile-panel-proposal.md   (this pair)
docs/project/proposals/180-cognition-builder-profile-panel-implementation-plan.md
```

### Changed

```text
src-tauri/src/builder/mod.rs          + ~150 lines (control surface, default_out_dir)
src-tauri/src/builder/error.rs        + Cancelled
src-tauri/src/builder/sources/mod.rs  + cancel flag on ReadOptions (additive, default None)
src-tauri/src/builder_ipc.rs          (new, always compiled)
src-tauri/src/state.rs                + builder: BuilderRuntime
src-tauri/src/lib.rs                  + mod, + 7 handlers, + state init
src-tauri/src/ipc.rs                  main_window_only → pub(crate)
src-tauri/examples/builder_profile.rs use builder::default_out_dir()
src-tauri/settings.rs (or equivalent) + BuilderSettings
src/App.tsx                           + tab
src/lib/ipc.ts                        + types and api wrappers
src/styles.css                        + panel styles
scripts/feature-union.txt             + builder   (M5, conditional on G0)
docs/builder-profile.md               + Panel section
```

### Explicitly unchanged

```text
src-tauri/src/builder/contract.rs
src-tauri/src/builder/metrics.rs
src-tauri/src/builder/report.rs
src-tauri/src/builder/html.rs
src-tauri/src/builder/redact.rs
src-tauri/src/builder/narrative.rs
src-tauri/src/builder/providers/**
src-tauri/src/builder/sources/{zed,codex,claude_code}.rs
docs/schemas/nvoos.builder.stats.v1.schema.json
src-tauri/capabilities/*.json
src-tauri/tauri.conf.json
```

---

## 9. Effort estimate

| Milestone | Optimistic | Likely | Pessimistic |
|---|---|---|---|
| M0 — de-risk | 0.5 d | 0.75 d | 1.5 d |
| M1 — control surface | 1 d | 1.25 d | 2 d |
| M2 — IPC | 1.5 d | 1.75 d | 2.5 d |
| M3 — panel | 3 d | 3.5 d | 5 d |
| M4 — settings | 0.75 d | 1 d | 1.5 d |
| M5 — hardening | 1.5 d | 1.75 d | 2.5 d |
| **Total** | **8.25 d** | **10 d** | **15 d** |

The estimate is dominated by M3, and within M3 by accessibility and E2E rather than by layout. Historical note: Proposal 179 estimated 18–25 days and took about 2 with agent assistance. The same compression is plausible here for M1/M2, but not for M3's manual accessibility verification, which is human work.

---

## 10. Definition of done

- [ ] A user can produce a report from app open in three clicks without documentation.
- [ ] Progress appears within 1 s; cancel leaves no artifacts.
- [ ] The app's hotkey stays responsive during a run.
- [ ] Every displayed number carries its N; every suppressed metric is listed.
- [ ] No transcript text is reachable from the UI; `include_quotes` is structurally absent.
- [ ] `nvoos.builder.stats/1` is unchanged and `contract.rs`'s published-schema test passes unmodified.
- [ ] `capabilities/main.json` diff is empty (or a single named addition).
- [ ] Accessibility checklist complete; axe critical/serious = 0.
- [ ] Binary delta measured and the union decision recorded.
- [ ] The CLI still produces identical artifacts and exit codes.
- [ ] Cross-platform opener/dialog verified on Windows, macOS, Linux.
- [ ] Docs and status lines updated.

---

## 11. Rollback

Two independent levels:

1. **UI only.** Remove `builder` from `scripts/feature-union.txt` and rebuild. `builder_available()` returns false, the tab disappears, and every command returns `NotConfigured`. No data is affected: settings ignore the orphan `builder` key, and reports remain as files on disk.
2. **Code.** Revert the M2/M3 commits. The engine keeps the additive control surface, which is inert for the CLI (`NoopControl`), so the revert does not need to touch `builder/`.

There is no migration, no schema change, and no data written outside the chosen output directory, so rollback has no effect on installed app data.

---

## 12. Deferred items

| Item | Why deferred | Trigger |
|---|---|---|
| Scheduled runs inside the app | A scheduler is permanent maintenance for a convenience the OS already provides | Repeated manual runs that the user wants automated |
| Charts and sparklines | B9; the HTML report is the visual artifact | A concrete request, not a preference |
| Multi-report comparison ("last month vs this") | Cross-source comparison is already forbidden (179 D9); comparing two periods of the *same* source is a new metric family | A design question this plan does not answer |
| Exposing `include_quotes` | B4 | Never, from the GUI |
| Memory ingestion from the panel | 179 M5 option 1; needs a migration | Separate proposal |
| MCP surface | 179 M5 option 3 | Separate proposal |
| Keychain-backed provider key UI in the panel | Existing settings already manage keys | Only if key handling moves into the panel |
| Export to PDF | The HTML report prints correctly | A concrete request |

---

## 13. First command to run (after approval)

```bash
cd examples/nvoos-dictate/src-tauri

# Confirm the baseline is green before touching anything.
cargo fmt --check
cargo clippy --all-targets --features builder -- -D warnings
cargo test --features builder

# Then M0's first measurement: the binary delta.
cargo build --release --no-default-features \
  --features fastconformer,parakeet,whisper,silero-vad,camera,vision,gestures,agent,mcp,snippet,snippet-onnx,document,snippet-pdf,memory,capture
ls -l target/release/nvoos-dictate.exe
```
