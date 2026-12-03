// SPDX-License-Identifier: LicenseRef-Proprietary
//! Local builder profile (Proposal 179).
//!
//! A one-shot, read-only analyser over agent session stores. It reads three
//! sources (Zed, Codex CLI, Claude Code), computes a deterministic metric
//! catalogue, and writes `report.md`, `stats.json`, and `profile.html`.
//!
//! There is no server, no queue, no IPC, no migration, and no telemetry. The
//! only network call in the whole module is an optional narrative through a
//! user-selected provider; local providers are the default and remote
//! providers require explicit consent.
//!
//! # Guarantees
//!
//! - **Read-only.** Sources are opened read-only; nothing is written outside
//!   the chosen output directory.
//! - **Aggregate-only by default.** No prompt text, agent text, tool output, or
//!   file path appears in an artifact unless `--include-quotes` is passed.
//! - **No composite score.** The metric engine has no evaluation-shaped
//!   variant; observations state their own N, threshold, and scope.
//! - **Minimum-N suppression.** Under-sampled metrics print
//!   `insufficient data`, never a confident percentage.

pub mod contract;
pub mod error;
pub mod html;
pub mod metrics;
pub mod model;
pub mod narrative;
pub mod providers;
pub mod redact;
pub mod report;
pub mod sources;

pub use error::BuilderError;
pub use model::Source;

use chrono::{DateTime, Utc};
use metrics::ScopeFacts;
use model::{Session, SourceCapabilities, SourceRead};
use providers::ProviderConfig;
use std::collections::BTreeMap;
use std::path::{Path, PathBuf};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::Arc;

/// Which stage a run is in. Emitted with [`Progress`] so a caller can label a
/// progress bar without knowing the analyzer's internals.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Phase {
    Discover,
    Probe,
    Read,
    Metrics,
    Narrative,
    Write,
    Done,
}

impl Phase {
    /// Stable lowercase name for IPC payloads.
    pub fn as_str(&self) -> &'static str {
        match self {
            Phase::Discover => "discover",
            Phase::Probe => "probe",
            Phase::Read => "read",
            Phase::Metrics => "metrics",
            Phase::Narrative => "narrative",
            Phase::Write => "write",
            Phase::Done => "done",
        }
    }
}

/// Coarse progress for a long run.
///
/// `done`/`total` describe the **current phase's** work and reset when the
/// phase changes:
///
/// | Phase | `done` / `total` |
/// |---|---|
/// | `Discover`, `Metrics`, `Narrative`, `Write` | a single step, `0..1` |
/// | `Probe`, `Read` | the source index, `0..n` (one event per source) |
/// | `Done` | `1 / 1` |
///
/// `Probe` and `Read` **repeat once per source**; only `Discover`, `Metrics`,
/// `Narrative`, `Write`, and `Done` are run-wide. Callers should render a
/// determinate bar only when `phase` is `Probe`/`Read` and `total > 0`, and an
/// indeterminate bar otherwise.
#[derive(Debug, Clone, Copy)]
pub struct Progress {
    pub phase: Phase,
    pub source: Option<Source>,
    pub done: u64,
    pub total: Option<u64>,
}

/// Progress and cooperative cancellation for a run.
///
/// Implementations must be cheap and non-blocking; the analyzer calls
/// `progress` on its own thread and never awaits the result.
pub trait RunControl: Send + Sync {
    fn progress(&self, progress: Progress);

    /// Shared cancellation flag. Adapters poll it between records, so a long
    /// read can stop without producing a partial result. `None` disables
    /// cancellation (the CLI path).
    fn cancel_flag(&self) -> Option<Arc<AtomicBool>> {
        None
    }

    fn cancelled(&self) -> bool {
        self.cancel_flag()
            .is_some_and(|flag| flag.load(Ordering::Relaxed))
    }
}

/// The default control: discards progress and never cancels.
pub struct NoopControl;

impl RunControl for NoopControl {
    fn progress(&self, _: Progress) {}
}

/// Default artifact directory, shared by the CLI and the panel so reports do
/// not scatter across two trees.
pub fn default_out_dir() -> PathBuf {
    crate::builder_artifacts::default_out_dir()
}

/// True when the module is compiled (it is feature-gated).
pub fn available() -> bool {
    true
}

/// One source to read, with an optional explicit path.
#[derive(Debug, Clone)]
pub struct SourceSpec {
    pub kind: Source,
    pub path: Option<PathBuf>,
}

impl SourceSpec {
    pub fn new(kind: Source) -> Self {
        Self { kind, path: None }
    }
}

/// Everything a run needs. The CLI builds this; tests build it directly.
#[derive(Debug, Clone)]
pub struct RunOptions {
    pub sources: Vec<SourceSpec>,
    pub out_dir: PathBuf,
    pub since: Option<DateTime<Utc>>,
    pub project: Option<String>,
    pub include_subagents: bool,
    pub include_quotes: bool,
    pub max_record_bytes: usize,
    pub max_total_bytes: u64,
    pub narrative: Option<ProviderConfig>,
}

impl RunOptions {
    pub fn new(out_dir: impl Into<PathBuf>) -> Self {
        Self {
            sources: Source::all().into_iter().map(SourceSpec::new).collect(),
            out_dir: out_dir.into(),
            since: None,
            project: None,
            include_subagents: false,
            include_quotes: false,
            max_record_bytes: 64 * 1024 * 1024,
            max_total_bytes: 16 * 1024 * 1024 * 1024,
            narrative: None,
        }
    }

    fn read_options(&self, cancel: Option<Arc<AtomicBool>>) -> sources::ReadOptions {
        sources::ReadOptions {
            since: self.since,
            project: self.project.clone(),
            include_subagents: self.include_subagents,
            include_quotes: self.include_quotes,
            max_quotes: 20,
            max_record_bytes: self.max_record_bytes,
            max_total_bytes: self.max_total_bytes,
            cancel,
        }
    }
}

/// Outcome of reading one source.
#[derive(Debug, Clone, PartialEq, Eq)]
pub enum SourceStatus {
    Ok,
    NoStore,
    UnsupportedSchema(String),
    Error(String),
}

impl SourceStatus {
    pub fn as_str(&self) -> &'static str {
        match self {
            SourceStatus::Ok => "ok",
            SourceStatus::NoStore => "no_store",
            SourceStatus::UnsupportedSchema(_) => "unsupported_schema",
            SourceStatus::Error(_) => "error",
        }
    }

    pub fn detail(&self) -> Option<&str> {
        match self {
            SourceStatus::UnsupportedSchema(detail) | SourceStatus::Error(detail) => Some(detail),
            _ => None,
        }
    }
}

/// Per-source record for the report and `stats.json`.
#[derive(Debug, Clone)]
pub struct SourceReport {
    pub kind: Source,
    pub status: SourceStatus,
    pub path: Option<PathBuf>,
    pub path_hash: Option<String>,
    pub schema_fingerprint: Option<String>,
    pub records: u64,
    pub analyzed: u64,
    pub capabilities: Option<SourceCapabilities>,
    pub details: Vec<(String, String)>,
    pub skipped: BTreeMap<String, u64>,
}

/// Run-level data quality.
#[derive(Debug, Clone, Default)]
pub struct DataQuality {
    pub sessions_total: u64,
    pub sessions_analyzed: u64,
    pub skips: BTreeMap<String, u64>,
    pub unknown_variants: u64,
}

/// Everything the renderers need.
#[derive(Debug, Clone)]
pub struct RunContext {
    pub generated_at: DateTime<Utc>,
    pub tool_name: &'static str,
    pub tool_version: String,
    pub range: (Option<DateTime<Utc>>, Option<DateTime<Utc>>),
    pub since: Option<DateTime<Utc>>,
    pub sources: Vec<SourceReport>,
    pub scopes: Vec<ScopeFacts>,
    pub data_quality: DataQuality,
    pub narrative: Option<narrative::NarrativeRecord>,
    pub quotes: Vec<(Source, String)>,
    pub out_dir: PathBuf,
}

impl RunContext {
    pub fn has_quotes(&self) -> bool {
        !self.quotes.is_empty()
    }

    pub fn union_scope(&self) -> Option<&ScopeFacts> {
        self.scopes.iter().find(|s| s.source.is_none())
    }

    pub fn source_scope(&self, source: Source) -> Option<&ScopeFacts> {
        self.scopes.iter().find(|s| s.source == Some(source))
    }
}

fn resolve_path(adapter: &dyn sources::SourceAdapter, spec: &SourceSpec) -> Option<PathBuf> {
    if let Some(path) = &spec.path {
        return path.exists().then(|| path.clone());
    }
    adapter
        .discover()
        .into_iter()
        .find(|candidate| candidate.exists())
}

/// Read every selected source and compute deterministic metrics.
pub fn analyze(opts: &RunOptions) -> Result<RunContext, BuilderError> {
    analyze_controlled(opts, &NoopControl)
}

/// Same as [`analyze`], with progress and cooperative cancellation.
pub fn analyze_controlled(
    opts: &RunOptions,
    control: &dyn RunControl,
) -> Result<RunContext, BuilderError> {
    let generated_at = Utc::now();
    let mut source_reports: Vec<SourceReport> = Vec::new();
    let mut scope_inputs: Vec<(Source, Vec<Session>)> = Vec::new();
    let mut data_quality = DataQuality::default();
    let mut quotes: Vec<(Source, String)> = Vec::new();
    let mut first_error: Option<BuilderError> = None;
    let mut non_empty = 0usize;
    let cancel = control.cancel_flag();
    let total_sources = opts.sources.len() as u64;

    control.progress(Progress {
        phase: Phase::Discover,
        source: None,
        done: 0,
        total: Some(1),
    });

    for (index, spec) in opts.sources.iter().enumerate() {
        if control.cancelled() {
            return Err(BuilderError::Cancelled);
        }
        control.progress(Progress {
            phase: Phase::Probe,
            source: Some(spec.kind),
            done: index as u64,
            total: Some(total_sources),
        });
        let adapter = sources::adapter(spec.kind);
        let Some(path) = resolve_path(adapter.as_ref(), spec) else {
            source_reports.push(SourceReport {
                kind: spec.kind,
                status: SourceStatus::NoStore,
                path: None,
                path_hash: None,
                schema_fingerprint: None,
                records: 0,
                analyzed: 0,
                capabilities: None,
                details: Vec::new(),
                skipped: BTreeMap::new(),
            });
            continue;
        };

        let probe = match adapter.probe(&path) {
            Ok(probe) => probe,
            Err(BuilderError::UnsupportedSchema { kind, detail }) => {
                if first_error.is_none() {
                    first_error = Some(BuilderError::UnsupportedSchema {
                        kind,
                        detail: detail.clone(),
                    });
                }
                source_reports.push(SourceReport {
                    kind: spec.kind,
                    status: SourceStatus::UnsupportedSchema(detail),
                    path: Some(path.clone()),
                    path_hash: Some(contract::path_hash(&path)),
                    schema_fingerprint: None,
                    records: 0,
                    analyzed: 0,
                    capabilities: None,
                    details: Vec::new(),
                    skipped: BTreeMap::new(),
                });
                continue;
            }
            Err(error) => {
                if first_error.is_none() {
                    first_error = Some(match error {
                        BuilderError::NoStore { kind } => BuilderError::NoStore { kind },
                        other => BuilderError::UnsupportedSchema {
                            kind: spec.kind,
                            detail: other.to_string(),
                        },
                    });
                }
                source_reports.push(SourceReport {
                    kind: spec.kind,
                    status: SourceStatus::Error("probe failed".into()),
                    path: Some(path.clone()),
                    path_hash: Some(contract::path_hash(&path)),
                    schema_fingerprint: None,
                    records: 0,
                    analyzed: 0,
                    capabilities: None,
                    details: Vec::new(),
                    skipped: BTreeMap::new(),
                });
                continue;
            }
        };

        control.progress(Progress {
            phase: Phase::Read,
            source: Some(spec.kind),
            done: index as u64,
            total: Some(total_sources),
        });

        let read: SourceRead = match adapter.read(&path, &opts.read_options(cancel.clone())) {
            Ok(read) => read,
            Err(error) => {
                if let BuilderError::Cancelled = &error {
                    return Err(error);
                }
                source_reports.push(SourceReport {
                    kind: spec.kind,
                    status: SourceStatus::Error(error.to_string()),
                    path: Some(path.clone()),
                    path_hash: Some(contract::path_hash(&path)),
                    schema_fingerprint: Some(probe.schema_fingerprint.clone()),
                    records: probe.records,
                    analyzed: 0,
                    capabilities: Some(probe.capabilities),
                    details: probe.details.clone(),
                    skipped: BTreeMap::new(),
                });
                continue;
            }
        };

        let analyzed = read.sessions.len() as u64;
        data_quality.sessions_total = data_quality.sessions_total.saturating_add(probe.records);
        data_quality.sessions_analyzed = data_quality.sessions_analyzed.saturating_add(analyzed);
        for (reason, count) in &read.skipped {
            *data_quality
                .skips
                .entry(reason.as_str().to_string())
                .or_insert(0) += count;
            if *reason == model::SkipReason::UnsupportedVariant {
                data_quality.unknown_variants =
                    data_quality.unknown_variants.saturating_add(*count);
            }
        }

        for session in &read.sessions {
            quotes.extend(
                session
                    .quotes
                    .iter()
                    .map(|quote| (session.source, quote.clone())),
            );
        }

        if !read.sessions.is_empty() {
            non_empty += 1;
            scope_inputs.push((spec.kind, read.sessions));
        }

        let skipped = read
            .skipped
            .iter()
            .map(|(reason, count)| (reason.as_str().to_string(), *count))
            .collect();

        source_reports.push(SourceReport {
            kind: spec.kind,
            status: SourceStatus::Ok,
            path: Some(path.clone()),
            path_hash: Some(contract::path_hash(&path)),
            schema_fingerprint: Some(probe.schema_fingerprint.clone()),
            records: probe.records,
            analyzed,
            capabilities: Some(probe.capabilities),
            details: probe.details.clone(),
            skipped,
        });
    }

    if non_empty == 0 {
        if let Some(error) = first_error {
            return Err(error);
        }
        if let Some(spec) = opts.sources.first() {
            return Err(BuilderError::NoStore { kind: spec.kind });
        }
        return Err(BuilderError::InvalidOption(
            "no sources were selected".into(),
        ));
    }

    // Per-source scopes.
    control.progress(Progress {
        phase: Phase::Metrics,
        source: None,
        done: 0,
        total: Some(1),
    });
    let mut scopes: Vec<ScopeFacts> = Vec::new();
    for (kind, sessions) in &scope_inputs {
        scopes.push(metrics::compute_scope(Some(*kind), sessions));
    }

    // Labelled union, only when at least two sources pass.
    if scope_inputs.len() >= 2 {
        let all: Vec<Session> = scope_inputs
            .iter()
            .flat_map(|(_, sessions)| sessions.iter().cloned())
            .collect();
        scopes.push(metrics::compute_scope(None, &all));
    }

    let range = range_of(&scope_inputs);

    Ok(RunContext {
        generated_at,
        tool_name: contract::TOOL_NAME,
        tool_version: contract::tool_version().to_string(),
        range,
        since: opts.since,
        sources: source_reports,
        scopes,
        data_quality,
        narrative: None,
        quotes,
        out_dir: opts.out_dir.clone(),
    })
}

fn range_of(inputs: &[(Source, Vec<Session>)]) -> (Option<DateTime<Utc>>, Option<DateTime<Utc>>) {
    let mut first: Option<DateTime<Utc>> = None;
    let mut last: Option<DateTime<Utc>> = None;
    for (_, sessions) in inputs {
        for session in sessions {
            first = Some(first.map_or(session.created_at, |a| a.min(session.created_at)));
            last = Some(last.map_or(session.updated_at, |a| a.max(session.updated_at)));
        }
    }
    (first, last)
}

/// Analyze, optionally narrate, and write every artifact.
pub async fn run(opts: &RunOptions) -> Result<RunContext, BuilderError> {
    run_controlled(opts, &NoopControl).await
}

/// Same as [`run`], with progress and cooperative cancellation.
///
/// Cancellation is checked before the narrative and, critically, **before**
/// `write_artifacts`: a cancelled run leaves an empty or absent output
/// directory rather than a partial report.
pub async fn run_controlled(
    opts: &RunOptions,
    control: &dyn RunControl,
) -> Result<RunContext, BuilderError> {
    let mut ctx = analyze_controlled(opts, control)?;

    if control.cancelled() {
        return Err(BuilderError::Cancelled);
    }

    if let Some(config) = &opts.narrative {
        control.progress(Progress {
            phase: Phase::Narrative,
            source: None,
            done: 0,
            total: Some(1),
        });
        ctx.narrative = Some(narrate(&ctx, config).await);
    }

    if control.cancelled() {
        return Err(BuilderError::Cancelled);
    }

    control.progress(Progress {
        phase: Phase::Write,
        source: None,
        done: 0,
        total: Some(1),
    });
    write_artifacts(&ctx)?;
    control.progress(Progress {
        phase: Phase::Done,
        source: None,
        done: 1,
        total: Some(1),
    });
    Ok(ctx)
}

async fn narrate(ctx: &RunContext, config: &ProviderConfig) -> narrative::NarrativeRecord {
    let facts = narrative::facts_block(&ctx.scopes, ctx.data_quality.sessions_analyzed);
    let (facts, rendered) = narrative::fit_facts(facts);
    let (system, user) = narrative::build_prompts(&rendered);
    let schema: serde_json::Value = serde_json::from_str(narrative::NARRATIVE_SCHEMA)
        .unwrap_or_else(|_| serde_json::json!({"type": "object"}));

    let local =
        config.provider.is_local() && providers::is_loopback_url(&config.provider.base_url());

    match providers::narrate(config, &system, &user, &schema).await {
        Ok((raw, mode)) => match narrative::validate(&raw, &facts) {
            Ok(parsed) => narrative::NarrativeRecord {
                provider: config.provider.as_str().to_string(),
                model: config.model.clone(),
                local,
                structured_output: mode.as_str().to_string(),
                validation: "passed".to_string(),
                narrative: Some(parsed),
                error: None,
            },
            Err(error) => narrative::NarrativeRecord {
                provider: config.provider.as_str().to_string(),
                model: config.model.clone(),
                local,
                structured_output: mode.as_str().to_string(),
                validation: "failed".to_string(),
                narrative: None,
                error: Some(error),
            },
        },
        Err(error) => narrative::NarrativeRecord {
            provider: config.provider.as_str().to_string(),
            model: config.model.clone(),
            local,
            structured_output: "none".to_string(),
            validation: "not_run".to_string(),
            narrative: None,
            error: Some(error.to_string()),
        },
    }
}

/// Write every artifact under `ctx.out_dir`.
pub fn write_artifacts(ctx: &RunContext) -> Result<(), BuilderError> {
    std::fs::create_dir_all(&ctx.out_dir)
        .map_err(|e| BuilderError::Output(format!("create output directory: {e}")))?;

    write_file(&ctx.out_dir, "report.md", &report::render_markdown(ctx))?;
    write_file(&ctx.out_dir, "profile.html", &html::render_html(ctx))?;
    write_file(&ctx.out_dir, "stats.json", &report::render_stats_json(ctx)?)?;
    write_file(&ctx.out_dir, "run.json", &report::render_run_json(ctx)?)?;
    write_file(&ctx.out_dir, "stats.schema.json", contract::STATS_SCHEMA)?;

    if let Some(record) = &ctx.narrative {
        write_file(
            &ctx.out_dir,
            "narrative.md",
            &report::render_narrative(ctx, record),
        )?;
    }

    Ok(())
}

fn write_file(dir: &Path, name: &str, contents: &str) -> Result<(), BuilderError> {
    let path = dir.join(name);
    std::fs::write(&path, contents)
        .map_err(|e| BuilderError::Output(format!("write {}: {e}", path.display())))
}

/// Purge previously generated reports under `dir` (only known artifact names).
pub fn purge(dir: &Path) -> Result<usize, BuilderError> {
    crate::builder_artifacts::purge_known(dir)
        .map_err(|error| BuilderError::Output(error.to_string()))
}
