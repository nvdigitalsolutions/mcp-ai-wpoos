// SPDX-License-Identifier: LicenseRef-Proprietary
//! IPC surface for the Builder Profile panel (Proposal 180).
//!
//! This module is compiled **unconditionally**; the `builder` engine is not.
//! Every command therefore gates its *body* rather than its registration, so
//! the flat `generate_handler!` list in `lib.rs` stays valid in both
//! configurations. This mirrors the "always present (type-stable); the body
//! runs behind the feature" convention already used by `capture`, `document`,
//! and `memory` in `state.rs`.
//!
//! Trust-boundary rules inherited from `ipc.rs`: every command is main-window
//! only, inputs are validated in Rust, and no credential crosses IPC. There is
//! deliberately **no** `include_quotes` field: the GUI cannot produce an
//! artifact containing transcript text.

use serde::{Deserialize, Serialize};
use std::path::{Path, PathBuf};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::Arc;
#[cfg(feature = "builder")]
use tauri::Emitter;
use tauri::State;

use crate::builder_artifacts as artifacts;
use crate::error::{AppError, AppResult};
use crate::state::AppState;

#[cfg(feature = "builder")]
use crate::builder::Progress as BuilderProgress;
#[cfg(feature = "builder")]
use crate::builder::{Phase, RunControl};

/// Progress event name. `<domain>://<event>` matches `model://progress`.
pub const PROGRESS_EVENT: &str = "builder://progress";

/// Process-wide run state: one run at a time, cooperative cancellation.
#[derive(Debug, Clone, Default)]
pub struct BuilderRuntime {
    running: Arc<AtomicBool>,
    cancel: Arc<AtomicBool>,
}

impl BuilderRuntime {
    pub fn is_running(&self) -> bool {
        self.running.load(Ordering::SeqCst)
    }

    /// Signal the active run to stop. Returns whether a run was in progress.
    pub fn request_cancel(&self) -> bool {
        let was_running = self.running.load(Ordering::SeqCst);
        self.cancel.store(true, Ordering::SeqCst);
        was_running
    }
}

/// Clears the running flag on every exit path, including `?`.
#[cfg(feature = "builder")]
struct RunningGuard(Arc<AtomicBool>);

#[cfg(feature = "builder")]
impl Drop for RunningGuard {
    fn drop(&mut self) {
        self.0.store(false, Ordering::SeqCst);
    }
}

// ---------------------------------------------------------------------------
// DTOs
// ---------------------------------------------------------------------------

#[derive(Debug, Clone, Deserialize)]
#[serde(rename_all = "snake_case")]
pub struct BuilderRunRequest {
    /// `["zed", "codex", "claude_code"]`.
    pub sources: Vec<String>,
    /// `YYYY-MM-DD`.
    pub since: Option<String>,
    pub project: Option<String>,
    #[serde(default)]
    pub include_subagents: bool,
    pub narrative: Option<BuilderNarrativeRequest>,
    /// Defaults to `builder_artifacts::default_out_dir()`.
    pub out_dir: Option<String>,
}

#[derive(Debug, Clone, Deserialize)]
pub struct BuilderNarrativeRequest {
    pub provider: String,
    pub model: String,
    #[serde(default)]
    pub allow_remote: bool,
}

#[derive(Debug, Clone, Serialize, PartialEq, Eq)]
pub struct BuilderSourceInfo {
    pub kind: String,
    pub label: String,
    /// Local display only. Never written to an artifact.
    pub path: Option<String>,
    /// `ok`, `no_store`, `unsupported_schema`, or `error`.
    pub status: String,
    pub records: u64,
    pub analyzed: u64,
}

#[derive(Debug, Clone, Serialize)]
pub struct BuilderNarrativeInfo {
    pub provider: String,
    pub model: String,
    pub local: bool,
    pub structured_output: String,
    pub validation: String,
    pub error: Option<String>,
}

#[derive(Debug, Clone, Serialize)]
pub struct BuilderRunSummary {
    pub out_dir: String,
    pub elapsed_ms: u64,
    pub sessions_analyzed: u64,
    pub sessions_total: u64,
    pub sources: Vec<BuilderSourceInfo>,
    pub artifacts: Vec<String>,
    /// True when at least one record was skipped.
    pub partial: bool,
    pub narrative: Option<BuilderNarrativeInfo>,
    /// Rendered `narrative.md`, when one was produced. Aggregate facts only.
    pub narrative_text: Option<String>,
    /// The parsed `stats.json`, passed through unchanged (Proposal 180 B1).
    pub stats: serde_json::Value,
}

/// Stable label for a source key.
pub fn label_for_kind(kind: &str) -> &'static str {
    match kind {
        "zed" => "Zed",
        "codex" => "Codex CLI",
        "claude_code" => "Claude Code",
        _ => "Unknown source",
    }
}

// ---------------------------------------------------------------------------
// Helpers (ungated)
// ---------------------------------------------------------------------------

fn validate_out_dir(dir: &Path) -> AppResult<()> {
    if !dir.is_absolute() {
        return Err(AppError::Other(format!(
            "the output directory must be an absolute path: {}",
            dir.display()
        )));
    }
    if artifacts::is_inside_source_store(dir) {
        return Err(AppError::Other(format!(
            "refusing to write a report inside a source store: {}",
            dir.display()
        )));
    }
    Ok(())
}

#[cfg(feature = "builder")]
fn resolve_out_dir(raw: Option<&str>) -> PathBuf {
    match raw.map(str::trim).filter(|s| !s.is_empty()) {
        Some(value) => PathBuf::from(value),
        None => artifacts::default_out_dir(),
    }
}

// ---------------------------------------------------------------------------
// Commands
// ---------------------------------------------------------------------------

/// Whether this build contains the builder engine. The webview hides the tab
/// when this is false (Proposal 180 B8).
#[tauri::command]
pub fn builder_available() -> bool {
    cfg!(feature = "builder")
}

/// Discoverable sources and their current status.
///
/// Runs off the main thread: even the cheap `count()` opens a SQLite store,
/// and a synchronous Tauri command would block the UI thread while it does.
#[tauri::command]
pub async fn builder_sources(window: tauri::Window) -> AppResult<Vec<BuilderSourceInfo>> {
    crate::ipc::main_window_only(&window)?;
    tauri::async_runtime::spawn_blocking(collect_sources)
        .await
        .map_err(|error| AppError::Other(format!("source probe failed: {error}")))
}

/// Run the analysis and write the artifacts.
#[tauri::command]
pub async fn builder_run(
    window: tauri::Window,
    state: State<'_, AppState>,
    req: BuilderRunRequest,
) -> AppResult<BuilderRunSummary> {
    crate::ipc::main_window_only(&window)?;

    #[cfg(not(feature = "builder"))]
    {
        let _ = (&state, req);
        Err(AppError::NotConfigured(
            "this build was compiled without the builder feature".into(),
        ))
    }

    #[cfg(feature = "builder")]
    {
        run_impl(state, req).await
    }
}

/// Ask the active run to stop. Returns whether one was running.
#[tauri::command]
pub fn builder_cancel(window: tauri::Window, state: State<'_, AppState>) -> AppResult<bool> {
    crate::ipc::main_window_only(&window)?;
    Ok(state.builder.request_cancel())
}

/// Load an existing report from disk without re-running.
#[tauri::command]
pub async fn builder_load(window: tauri::Window, out_dir: String) -> AppResult<BuilderRunSummary> {
    crate::ipc::main_window_only(&window)?;
    let dir = PathBuf::from(&out_dir);
    validate_out_dir(&dir)?;
    tauri::async_runtime::spawn_blocking(move || load_summary(&dir))
        .await
        .map_err(|error| AppError::Other(format!("report load failed: {error}")))?
}

/// Open the HTML report, the stats file, or the containing folder.
#[tauri::command]
pub fn builder_open(
    window: tauri::Window,
    app: tauri::AppHandle,
    out_dir: String,
    kind: String,
) -> AppResult<()> {
    use tauri_plugin_opener::OpenerExt;

    crate::ipc::main_window_only(&window)?;
    let dir = PathBuf::from(&out_dir);

    let target = match kind.as_str() {
        "folder" => dir.clone(),
        "html" => dir.join("profile.html"),
        "stats" => dir.join("stats.json"),
        other => {
            return Err(AppError::Other(format!(
                "unknown artifact '{other}' (expected html, folder, or stats)"
            )))
        }
    };

    if !target.exists() {
        return Err(AppError::Other(format!(
            "{} does not exist",
            target.display()
        )));
    }

    app.opener()
        .open_path(target.to_string_lossy().into_owned(), None::<String>)
        .map_err(|e| AppError::Other(format!("could not open the artifact: {e}")))
}

/// Delete the known artifacts of one report. Refuses a directory that is not a
/// builder report.
#[tauri::command]
pub fn builder_purge(window: tauri::Window, out_dir: String) -> AppResult<u32> {
    crate::ipc::main_window_only(&window)?;
    let dir = PathBuf::from(&out_dir);
    validate_out_dir(&dir)?;
    if !dir.join(artifacts::MARKER).exists() {
        return Err(AppError::Other(format!(
            "{} is not a builder report (no {})",
            dir.display(),
            artifacts::MARKER
        )));
    }
    let removed = artifacts::purge_known(&dir)?;
    Ok(removed as u32)
}

// ---------------------------------------------------------------------------
// Gated implementation
// ---------------------------------------------------------------------------

fn collect_sources() -> Vec<BuilderSourceInfo> {
    #[cfg(not(feature = "builder"))]
    {
        Vec::new()
    }

    #[cfg(feature = "builder")]
    {
        use crate::builder::model::Source;
        use crate::builder::sources;

        fn info(
            kind: Source,
            path: Option<PathBuf>,
            status: &str,
            records: u64,
        ) -> BuilderSourceInfo {
            BuilderSourceInfo {
                kind: kind.as_str().to_string(),
                label: label_for_kind(kind.as_str()).to_string(),
                path: path.map(|p| p.to_string_lossy().into_owned()),
                status: status.to_string(),
                records,
                analyzed: 0,
            }
        }

        Source::all()
            .iter()
            .map(|kind| {
                let adapter = sources::adapter(*kind);
                let Some(path) = adapter.discover().into_iter().find(|p| p.exists()) else {
                    return info(*kind, None, "no_store", 0);
                };
                match adapter.count(&path) {
                    Ok(records) => info(*kind, Some(path), "ok", records),
                    Err(crate::builder::BuilderError::UnsupportedSchema { .. }) => {
                        info(*kind, Some(path), "unsupported_schema", 0)
                    }
                    Err(crate::builder::BuilderError::NoStore { .. }) => {
                        info(*kind, None, "no_store", 0)
                    }
                    Err(_) => info(*kind, Some(path), "error", 0),
                }
            })
            .collect()
    }
}

#[cfg(feature = "builder")]
fn parse_sources(values: &[String]) -> AppResult<Vec<crate::builder::SourceSpec>> {
    use crate::builder::model::Source;
    use crate::builder::SourceSpec;

    if values.is_empty() {
        return Err(AppError::Other("select at least one source".into()));
    }

    let mut specs: Vec<SourceSpec> = Vec::new();
    for value in values {
        let kind = match value.trim().to_ascii_lowercase().as_str() {
            "zed" => Source::Zed,
            "codex" => Source::Codex,
            "claude_code" | "claude-code" | "claude" => Source::ClaudeCode,
            other => {
                return Err(AppError::Other(format!(
                    "unknown source '{other}' (expected zed, codex, or claude_code)"
                )))
            }
        };
        if specs.iter().all(|spec| spec.kind != kind) {
            specs.push(SourceSpec::new(kind));
        }
    }
    Ok(specs)
}

#[cfg(feature = "builder")]
fn parse_since(raw: Option<&str>) -> AppResult<Option<chrono::DateTime<chrono::Utc>>> {
    use chrono::{NaiveDate, TimeZone, Utc};

    let Some(raw) = raw.map(str::trim).filter(|value| !value.is_empty()) else {
        return Ok(None);
    };
    let date = NaiveDate::parse_from_str(raw, "%Y-%m-%d")
        .map_err(|_| AppError::Other(format!("'since' must be YYYY-MM-DD, got '{raw}'")))?;
    let at = date.and_hms_opt(0, 0, 0).expect("midnight is valid");
    Ok(Some(Utc.from_utc_datetime(&at)))
}

#[cfg(feature = "builder")]
fn map_builder_error(error: crate::builder::BuilderError) -> AppError {
    use crate::builder::BuilderError as B;

    match error {
        B::NoStore { kind } => AppError::NotConfigured(format!("no {} store found", kind.as_str())),
        B::RemoteNotAllowed => {
            AppError::Auth("this provider requires the remote-consent checkbox".into())
        }
        B::Cancelled => AppError::Other("cancelled".into()),
        B::Io(e) => AppError::Io(e),
        B::UnsupportedSchema { .. }
        | B::ProviderUnavailable(_)
        | B::ProviderRejected(_)
        | B::InvalidOption(_)
        | B::Output(_)
        | B::Sqlite(_)
        | B::Json(_)
        | B::Zstd(_) => AppError::Other(error.to_string()),
    }
}

/// Emits `builder://progress`, throttled to at most one event per 250 ms
/// except at phase boundaries.
#[cfg(feature = "builder")]
struct EmitControl {
    app: tauri::AppHandle,
    cancel: Arc<AtomicBool>,
    last: std::sync::Mutex<std::time::Instant>,
}

#[cfg(feature = "builder")]
impl RunControl for EmitControl {
    fn progress(&self, progress: BuilderProgress) {
        let boundary = matches!(
            progress.phase,
            Phase::Discover | Phase::Metrics | Phase::Narrative | Phase::Write | Phase::Done
        );

        if !boundary {
            let mut last = self.last.lock().unwrap();
            if last.elapsed() < std::time::Duration::from_millis(250) {
                return;
            }
            *last = std::time::Instant::now();
        }

        let _ = self.app.emit(
            PROGRESS_EVENT,
            serde_json::json!({
                "phase": progress.phase.as_str(),
                "source": progress.source.map(|source| source.as_str()),
                "done": progress.done,
                "total": progress.total,
            }),
        );
    }

    fn cancel_flag(&self) -> Option<Arc<AtomicBool>> {
        Some(self.cancel.clone())
    }
}

#[cfg(feature = "builder")]
async fn run_impl(
    state: State<'_, AppState>,
    req: BuilderRunRequest,
) -> AppResult<BuilderRunSummary> {
    use crate::builder::providers::{Provider, ProviderConfig};
    use crate::builder::{run_controlled, RunOptions};

    if state.builder.running.swap(true, Ordering::SeqCst) {
        return Err(AppError::Other(
            "a builder run is already in progress".into(),
        ));
    }
    let _guard = RunningGuard(state.builder.running.clone());
    state.builder.cancel.store(false, Ordering::SeqCst);

    let sources = parse_sources(&req.sources)?;
    let out_dir = resolve_out_dir(req.out_dir.as_deref());
    validate_out_dir(&out_dir)?;

    let mut options = RunOptions::new(&out_dir);
    options.sources = sources;
    options.since = parse_since(req.since.as_deref())?;
    options.project = req
        .project
        .map(|value| value.trim().to_string())
        .filter(|value| !value.is_empty());
    options.include_subagents = req.include_subagents;
    // No field exists to set this: the GUI cannot request quotes (B4).
    options.include_quotes = false;
    options.narrative = match req.narrative {
        Some(narrative) => {
            let provider = Provider::parse(&narrative.provider).ok_or_else(|| {
                AppError::Other(format!(
                    "unknown provider '{}' (expected ollama, lmstudio, openai, or anthropic)",
                    narrative.provider
                ))
            })?;
            let model = narrative.model.trim().to_string();
            if model.is_empty() {
                return Err(AppError::Other("a narrative requires a model id".into()));
            }
            Some(ProviderConfig {
                provider,
                model,
                allow_remote: narrative.allow_remote,
            })
        }
        None => None,
    };

    let app = state.app.clone();
    let cancel = state.builder.cancel.clone();
    let started = std::time::Instant::now();

    let result = tauri::async_runtime::spawn_blocking(move || {
        let control = EmitControl {
            app,
            cancel,
            last: std::sync::Mutex::new(std::time::Instant::now()),
        };
        tauri::async_runtime::block_on(run_controlled(&options, &control))
    })
    .await
    .map_err(|e| AppError::Other(format!("builder task failed: {e}")))?;

    let ctx = result.map_err(map_builder_error)?;
    Ok(summarise(ctx, started.elapsed().as_millis() as u64))
}

#[cfg(feature = "builder")]
fn summarise(ctx: crate::builder::RunContext, elapsed_ms: u64) -> BuilderRunSummary {
    use crate::builder::report;

    let stats: serde_json::Value =
        serde_json::from_str(&report::render_stats_json(&ctx).unwrap_or_default())
            .unwrap_or(serde_json::Value::Null);

    let sources = ctx
        .sources
        .iter()
        .map(|report| BuilderSourceInfo {
            kind: report.kind.as_str().to_string(),
            label: label_for_kind(report.kind.as_str()).to_string(),
            path: report
                .path
                .as_ref()
                .map(|path| path.to_string_lossy().into_owned()),
            status: report.status.as_str().to_string(),
            records: report.records,
            analyzed: report.analyzed,
        })
        .collect();

    let narrative = ctx.narrative.as_ref().map(|record| BuilderNarrativeInfo {
        provider: record.provider.clone(),
        model: record.model.clone(),
        local: record.local,
        structured_output: record.structured_output.clone(),
        validation: record.validation.clone(),
        error: record.error.clone(),
    });

    BuilderRunSummary {
        out_dir: ctx.out_dir.to_string_lossy().into_owned(),
        elapsed_ms,
        sessions_analyzed: ctx.data_quality.sessions_analyzed,
        sessions_total: ctx.data_quality.sessions_total,
        sources,
        artifacts: artifacts::artifacts_present(&ctx.out_dir),
        partial: ctx.data_quality.skips.values().any(|count| *count > 0),
        narrative,
        narrative_text: std::fs::read_to_string(ctx.out_dir.join("narrative.md")).ok(),
        stats,
    }
}

fn load_summary(dir: &Path) -> AppResult<BuilderRunSummary> {
    let marker = dir.join(artifacts::MARKER);
    if !marker.exists() {
        return Err(AppError::Other(format!(
            "{} is not a builder report (no {})",
            dir.display(),
            artifacts::MARKER
        )));
    }

    let stats: serde_json::Value =
        serde_json::from_str(&std::fs::read_to_string(dir.join("stats.json"))?)?;
    let run: serde_json::Value = serde_json::from_str(&std::fs::read_to_string(&marker)?)?;

    let sources = run
        .get("sources")
        .and_then(|value| value.as_array())
        .map(|entries| {
            entries
                .iter()
                .map(|entry| {
                    let kind = entry
                        .get("kind")
                        .and_then(|value| value.as_str())
                        .unwrap_or("unknown");
                    BuilderSourceInfo {
                        kind: kind.to_string(),
                        label: label_for_kind(kind).to_string(),
                        path: None,
                        status: entry
                            .get("status")
                            .and_then(|value| value.as_str())
                            .unwrap_or("error")
                            .to_string(),
                        records: entry
                            .get("records")
                            .and_then(|value| value.as_u64())
                            .unwrap_or(0),
                        analyzed: entry
                            .get("analyzed")
                            .and_then(|value| value.as_u64())
                            .unwrap_or(0),
                    }
                })
                .collect()
        })
        .unwrap_or_default();

    let narrative = run.get("narrative").and_then(|value| {
        if value.is_null() {
            return None;
        }
        Some(BuilderNarrativeInfo {
            provider: string_at(value, "provider"),
            model: string_at(value, "model"),
            local: value
                .get("local")
                .and_then(|v| v.as_bool())
                .unwrap_or(false),
            structured_output: string_at(value, "structured_output"),
            validation: string_at(value, "validation"),
            error: value
                .get("error")
                .and_then(|v| v.as_str())
                .map(str::to_string),
        })
    });

    let skips_present = stats
        .get("data_quality")
        .and_then(|value| value.get("skips"))
        .and_then(|value| value.as_object())
        .map(|skips| skips.values().any(|count| count.as_u64().unwrap_or(0) > 0))
        .unwrap_or(false);

    Ok(BuilderRunSummary {
        out_dir: dir.to_string_lossy().into_owned(),
        elapsed_ms: 0,
        sessions_analyzed: u64_at(&stats, "sessions_analyzed"),
        sessions_total: u64_at(&stats, "sessions_total"),
        sources,
        artifacts: artifacts::artifacts_present(dir),
        partial: skips_present,
        narrative,
        narrative_text: std::fs::read_to_string(dir.join("narrative.md")).ok(),
        stats,
    })
}

fn string_at(value: &serde_json::Value, key: &str) -> String {
    value
        .get(key)
        .and_then(|inner| inner.as_str())
        .unwrap_or("")
        .to_string()
}

fn u64_at(value: &serde_json::Value, key: &str) -> u64 {
    value
        .get("data_quality")
        .and_then(|inner| inner.get(key))
        .and_then(|inner| inner.as_u64())
        .unwrap_or(0)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn labels_cover_every_source() {
        assert_eq!(label_for_kind("zed"), "Zed");
        assert_eq!(label_for_kind("codex"), "Codex CLI");
        assert_eq!(label_for_kind("claude_code"), "Claude Code");
        assert_eq!(label_for_kind("cursor"), "Unknown source");
    }

    #[test]
    fn relative_output_directories_are_rejected() {
        let error = validate_out_dir(Path::new("reports")).unwrap_err();
        assert!(error.to_string().contains("absolute"), "{error}");
    }

    #[test]
    fn an_absolute_temporary_directory_is_accepted() {
        let dir = std::env::temp_dir().join("nvoos-builder-test");
        assert!(validate_out_dir(&dir).is_ok());
    }

    #[cfg(feature = "builder")]
    #[test]
    fn a_zero_length_out_dir_falls_back_to_the_default() {
        let resolved = resolve_out_dir(Some("   "));
        assert!(resolved.is_absolute());
    }

    #[test]
    fn requests_cannot_ask_for_quotes() {
        // `include_quotes` is not a field, so serde drops it. This is the
        // structural guarantee behind Proposal 180 B4.
        let request: BuilderRunRequest = serde_json::from_str(
            r#"{"sources":["zed"],"include_quotes":true}
               "#,
        )
        .unwrap();
        assert_eq!(request.sources, vec!["zed".to_string()]);
        assert!(request.narrative.is_none());
    }

    #[test]
    fn load_refuses_a_directory_without_a_marker() {
        let dir = tempfile::tempdir().unwrap();
        let error = load_summary(dir.path()).unwrap_err();
        assert!(
            error.to_string().contains("not a builder report"),
            "{error}"
        );
    }

    #[test]
    fn load_reads_a_minimal_report() {
        let dir = tempfile::tempdir().unwrap();
        std::fs::write(
            dir.path().join("stats.json"),
            r#"{"data_quality":{"sessions_total":3,"sessions_analyzed":2,"skips":{"too_large":1}}}"#,
        )
        .unwrap();
        std::fs::write(
            dir.path().join("run.json"),
            r#"{"sources":[{"kind":"zed","status":"ok","records":3,"analyzed":2}],"narrative":null}"#,
        )
        .unwrap();

        let summary = load_summary(dir.path()).unwrap();
        assert_eq!(summary.sessions_analyzed, 2);
        assert_eq!(summary.sessions_total, 3);
        assert!(summary.partial);
        assert_eq!(summary.sources.len(), 1);
        assert_eq!(summary.sources[0].label, "Zed");
        assert!(summary.artifacts.contains(&"run.json".to_string()));
    }
}
