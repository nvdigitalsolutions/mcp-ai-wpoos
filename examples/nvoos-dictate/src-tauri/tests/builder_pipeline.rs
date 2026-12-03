// SPDX-License-Identifier: LicenseRef-Proprietary
//! End-to-end tests for the builder profile (Proposal 179).
//!
//! Every fixture is generated in a temp directory from literals in this file.
//! No real transcript, database, prompt, or report is committed or read: the
//! tests never touch a live store.
#![cfg(feature = "builder")]

use nvoos_dictate_lib::builder::model::Source;
use nvoos_dictate_lib::builder::{
    analyze, contract, html, report, run, run_controlled, write_artifacts, BuilderError,
    NoopControl, Phase, Progress, RunContext, RunControl, RunOptions, SourceSpec, SourceStatus,
};
use rusqlite::Connection;
use serde_json::{json, Value};
use std::fs;
use std::path::{Path, PathBuf};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::{Arc, Mutex};

const MARKER: &str = "PLANTED_PROMPT_MARKER_9f3c";

// ---------------------------------------------------------------------------
// Fixtures
// ---------------------------------------------------------------------------

fn zed_thread_json(user_text: &str, tool: &str, path: &str, is_error: bool) -> String {
    json!({
        "title": "fixture",
        "messages": [
            {"User": {"id": "u1", "content": [{"Text": user_text}]}},
            {"Agent": {
                "content": [
                    {"Thinking": {"text": "deliberating", "signature": null}},
                    {"ToolUse": {"id": "c1", "name": tool, "input": {"path": path}}}
                ],
                "tool_results": {
                    "c1": {
                        "tool_use_id": "c1",
                        "tool_name": tool,
                        "is_error": is_error,
                        "content": [{"Text": "tool output"}],
                        "output": null
                    }
                },
                "reasoning_details": null
            }}
        ],
        "model": {"provider": "deepseek", "model": "deepseek-v4-pro"},
        "profile": "write",
        "subagent_context": null,
        "cumulative_token_usage": {"input_tokens": 100, "output_tokens": 20},
        "version": "0.3.0"
    })
    .to_string()
}

fn create_zed_fixture(path: &Path, sessions: usize) {
    let conn = Connection::open(path).unwrap();
    conn.execute_batch(
        "CREATE TABLE threads (
            id TEXT PRIMARY KEY,
            summary TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            data_type TEXT NOT NULL,
            data BLOB NOT NULL,
            parent_id TEXT,
            folder_paths TEXT,
            folder_paths_order TEXT,
            created_at TEXT
        );",
    )
    .unwrap();

    let mut insert = conn
        .prepare(
            "INSERT INTO threads (id, summary, updated_at, data_type, data, parent_id,
                                  folder_paths, folder_paths_order, created_at)
             VALUES (?1, ?2, ?3, 'zstd', ?4, ?5, ?6, NULL, ?7)",
        )
        .unwrap();

    for i in 0..sessions {
        let user_text = format!("{MARKER} please read the file and then edit it ({i})");
        let tool = if i % 4 == 0 { "read_file" } else { "edit_file" };
        let file = format!("/workspace/src/file_{i}.rs");
        let is_error = i % 5 == 0;
        let raw = zed_thread_json(&user_text, tool, &file, is_error);
        let compressed = zstd::encode_all(raw.as_bytes(), 3).unwrap();
        let created = format!("2026-09-{:02}T09:00:00.000000000Z", (i % 28) + 1);
        let updated = format!("2026-09-{:02}T10:00:00.000000000Z", (i % 28) + 1);
        insert
            .execute(rusqlite::params![
                format!("zed-{i}"),
                "",
                updated,
                compressed,
                Option::<String>::None,
                "/workspace".to_string(),
                created
            ])
            .unwrap();
    }
}

fn create_codex_fixture(root: &Path, sessions: usize, include_exec: bool) {
    fs::create_dir_all(root.join("2026")).unwrap();
    for i in 0..sessions {
        let file = root.join("2026").join(format!("rollout-{i}.jsonl"));
        let lines = [
            json!({"timestamp":"2026-09-01T09:00:00.000Z","ordinal":0,"type":"session_meta",
                   "payload":{"session_id":format!("codex-{i}"),"source":"vscode","thread_source":"user",
                              "model_provider":"openai","cli_version":"0.163.0","cwd":"/workspace"}}),
            json!({"timestamp":"2026-09-01T09:00:01.000Z","ordinal":1,"type":"event_msg",
                   "payload":{"type":"thread_settings_applied",
                              "thread_settings":{"model":"gpt-6.1-sol","model_provider_id":"openai"}}}),
            json!({"timestamp":"2026-09-01T09:00:02.000Z","ordinal":2,"type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"UserMessage",
                              "content":[{"type":"text","text":format!("{MARKER} codex user turn")}]}}}),
            json!({"timestamp":"2026-09-01T09:00:03.000Z","ordinal":3,"type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"Reasoning","summary_text":[]}}}),
            json!({"timestamp":"2026-09-01T09:00:04.000Z","ordinal":4,"type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"AgentMessage",
                              "content":[{"type":"Text","text":"working on it"}]}}}),
            json!({"timestamp":"2026-09-01T09:00:05.000Z","ordinal":5,"type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"CommandExecution",
                              "command":["/bin/bash","-lc","cat a.rs"],"status":"completed","exit_code":0,
                              "parsed_cmd":[{"type":"read","path":"/workspace/a.rs"}],
                              "aggregated_output":"contents"}}}),
            json!({"timestamp":"2026-09-01T09:00:06.000Z","ordinal":6,"type":"token_usage_record",
                   "payload":{"thread_token_usage":{"input_tokens":500,"output_tokens":50}}}),
        ];
        let body = lines
            .iter()
            .map(|line| line.to_string())
            .collect::<Vec<_>>()
            .join("\n")
            + "\n";
        fs::write(file, body).unwrap();
    }

    if include_exec {
        let file = root.join("2026").join("rollout-exec.jsonl");
        let lines = [
            json!({"timestamp":"2026-09-01T09:00:00.000Z","ordinal":0,"type":"session_meta",
                   "payload":{"session_id":"exec-1","source":"exec","thread_source":"exec",
                              "model_provider":"openai","cwd":"/workspace"}}),
            json!({"timestamp":"2026-09-01T09:00:02.000Z","ordinal":1,"type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"UserMessage",
                              "content":[{"type":"text","text":"automation"}]}}}),
        ];
        let body = lines
            .iter()
            .map(|line| line.to_string())
            .collect::<Vec<_>>()
            .join("\n")
            + "\n";
        fs::write(file, body).unwrap();
    }
}

fn create_claude_fixture(root: &Path, sessions: usize) {
    fs::create_dir_all(root.join("project-a")).unwrap();
    for i in 0..sessions {
        let file = root.join("project-a").join(format!("session-{i}.jsonl"));
        let lines = [
            json!({"type":"user","sessionId":format!("claude-{i}"),"cwd":"/workspace",
                   "timestamp":"2026-09-02T10:00:00Z",
                   "message":{"role":"user","content":format!("{MARKER} claude user turn")}}),
            json!({"type":"assistant","sessionId":format!("claude-{i}"),
                   "timestamp":"2026-09-02T10:00:05Z",
                   "message":{"role":"assistant","model":"claude-sonnet-4-6",
                              "content":[{"type":"text","text":"reading"},
                                         {"type":"tool_use","id":"t1","name":"Read",
                                          "input":{"file_path":"/workspace/a.rs"}}],
                              "usage":{"input_tokens":200,"output_tokens":30}}}),
            json!({"type":"user","sessionId":format!("claude-{i}"),
                   "timestamp":"2026-09-02T10:00:06Z",
                   "message":{"role":"user","content":[{"type":"tool_result","tool_use_id":"t1",
                              "content":"contents","is_error":false}]}}),
        ];
        let body = lines
            .iter()
            .map(|line| line.to_string())
            .collect::<Vec<_>>()
            .join("\n")
            + "\n";
        fs::write(file, body).unwrap();
    }
}

struct Fixtures {
    _dir: tempfile::TempDir,
    zed: PathBuf,
    codex: PathBuf,
    claude: PathBuf,
    out: PathBuf,
}

impl Fixtures {
    fn new() -> Self {
        let dir = tempfile::tempdir().unwrap();
        let zed = dir.path().join("threads.db");
        let codex = dir.path().join("codex");
        let claude = dir.path().join("claude");
        let out = dir.path().join("out");
        create_zed_fixture(&zed, 30);
        create_codex_fixture(&codex, 3, true);
        create_claude_fixture(&claude, 3);
        Self {
            _dir: dir,
            zed,
            codex,
            claude,
            out,
        }
    }

    fn options(&self) -> RunOptions {
        let mut options = RunOptions::new(&self.out);
        options.sources = vec![
            SourceSpec {
                kind: Source::Zed,
                path: Some(self.zed.clone()),
            },
            SourceSpec {
                kind: Source::Codex,
                path: Some(self.codex.clone()),
            },
            SourceSpec {
                kind: Source::ClaudeCode,
                path: Some(self.claude.clone()),
            },
        ];
        options
    }
}

// ---------------------------------------------------------------------------
// Tests
// ---------------------------------------------------------------------------

#[test]
fn end_to_end_writes_three_artifacts_and_a_contract_valid_stats_file() {
    let fixtures = Fixtures::new();
    let ctx = analyze(&fixtures.options()).unwrap();
    write_artifacts(&ctx).unwrap();

    for name in [
        "report.md",
        "stats.json",
        "profile.html",
        "run.json",
        "stats.schema.json",
    ] {
        assert!(fixtures.out.join(name).exists(), "missing {name}");
    }

    let stats: Value =
        serde_json::from_str(&fs::read_to_string(fixtures.out.join("stats.json")).unwrap())
            .unwrap();
    assert_eq!(stats["contract"], contract::STATS_CONTRACT);
    assert_eq!(stats["metrics_version"], contract::METRICS_VERSION);
    for key in [
        "contract",
        "generated_at",
        "tool",
        "sources",
        "range",
        "metrics_version",
        "facts",
        "observations",
        "suppressed",
        "data_quality",
    ] {
        assert!(stats.get(key).is_some(), "missing top-level key {key}");
    }
    assert_eq!(stats["sources"].as_array().unwrap().len(), 3);
    assert_eq!(stats["data_quality"]["sessions_analyzed"], 36u64);
    // Two sources or more produce a labelled union.
    assert!(stats["facts"]["union"].is_object());
    assert!(stats["facts"]["by_source"]["zed"].is_object());
}

#[test]
fn analysis_is_deterministic_apart_from_generated_at() {
    let fixtures = Fixtures::new();
    let a = analyze(&fixtures.options()).unwrap();
    let b = analyze(&fixtures.options()).unwrap();
    let a: Value = serde_json::from_str(&report::render_stats_json(&a).unwrap()).unwrap();
    let b: Value = serde_json::from_str(&report::render_stats_json(&b).unwrap()).unwrap();
    assert_eq!(a["facts"], b["facts"]);
    assert_eq!(a["observations"], b["observations"]);
    assert_eq!(a["suppressed"], b["suppressed"]);
}

#[test]
fn the_source_database_is_never_written() {
    let fixtures = Fixtures::new();
    let before = fs::metadata(&fixtures.zed).unwrap().modified().unwrap();
    let _ = analyze(&fixtures.options()).unwrap();
    let after = fs::metadata(&fixtures.zed).unwrap().modified().unwrap();
    assert_eq!(before, after, "source mtime changed");
    let wal = PathBuf::from(format!("{}-wal", fixtures.zed.display()));
    let shm = PathBuf::from(format!("{}-shm", fixtures.zed.display()));
    assert!(!wal.exists(), "-wal was created next to the fixture");
    assert!(!shm.exists(), "-shm was created next to the fixture");
}

#[test]
fn no_transcript_text_reaches_artifacts_by_default() {
    let fixtures = Fixtures::new();
    let ctx = analyze(&fixtures.options()).unwrap();
    write_artifacts(&ctx).unwrap();

    for name in ["report.md", "profile.html", "stats.json", "run.json"] {
        let body = fs::read_to_string(fixtures.out.join(name)).unwrap();
        assert!(!body.contains(MARKER), "planted marker leaked into {name}");
    }
    assert!(!ctx.has_quotes());
}

#[test]
fn opt_in_quotes_reach_the_report_but_never_stats_json() {
    let fixtures = Fixtures::new();
    let mut options = fixtures.options();
    options.include_quotes = true;
    let ctx = analyze(&options).unwrap();
    write_artifacts(&ctx).unwrap();

    assert!(ctx.has_quotes());
    let markdown = fs::read_to_string(fixtures.out.join("report.md")).unwrap();
    assert!(markdown.contains(MARKER));
    assert!(markdown.contains("LOCAL ONLY"));
    let stats = fs::read_to_string(fixtures.out.join("stats.json")).unwrap();
    assert!(!stats.contains(MARKER), "quotes leaked into stats.json");
    assert!(
        !stats.contains("tool output"),
        "tool output leaked into stats.json"
    );
}

#[test]
fn codex_exec_sessions_are_excluded_and_counted() {
    let fixtures = Fixtures::new();
    let ctx = analyze(&fixtures.options()).unwrap();
    let codex = ctx
        .sources
        .iter()
        .find(|report| report.kind == Source::Codex)
        .unwrap();
    assert_eq!(codex.status, SourceStatus::Ok);
    assert_eq!(codex.analyzed, 3);
    assert_eq!(
        codex.skipped.get("excluded_non_interactive").copied(),
        Some(1)
    );
}

#[test]
fn a_missing_source_is_reported_not_fatal() {
    let dir = tempfile::tempdir().unwrap();
    let zed = dir.path().join("threads.db");
    create_zed_fixture(&zed, 25);

    let mut options = RunOptions::new(dir.path().join("out"));
    options.sources = vec![
        SourceSpec {
            kind: Source::Zed,
            path: Some(zed),
        },
        SourceSpec {
            kind: Source::Codex,
            path: Some(dir.path().join("no-codex")),
        },
        SourceSpec {
            kind: Source::ClaudeCode,
            path: Some(dir.path().join("no-claude")),
        },
    ];
    let ctx = analyze(&options).unwrap();

    let missing: Vec<_> = ctx
        .sources
        .iter()
        .filter(|report| report.status == SourceStatus::NoStore)
        .collect();
    assert_eq!(missing.len(), 2);
    // The run still produced a scope from the source that exists.
    assert_eq!(ctx.scopes.len(), 1);
    assert_eq!(ctx.scopes[0].source, Some(Source::Zed));
}

#[test]
fn unsupported_schema_is_typed() {
    let dir = tempfile::tempdir().unwrap();
    let path = dir.path().join("broken.db");
    let conn = Connection::open(&path).unwrap();
    conn.execute_batch("CREATE TABLE something_else (id TEXT);")
        .unwrap();
    drop(conn);

    let mut options = RunOptions::new(dir.path().join("out"));
    options.sources = vec![SourceSpec {
        kind: Source::Zed,
        path: Some(path),
    }];
    let error = analyze(&options).unwrap_err();
    assert!(matches!(error, BuilderError::UnsupportedSchema { .. }));
    assert_eq!(error.exit_code(), 3, "unsupported schema must exit 3");
}

#[test]
fn suppression_is_visible_for_small_sources() {
    let fixtures = Fixtures::new();
    let ctx = analyze(&fixtures.options()).unwrap();
    let codex = ctx.source_scope(Source::Codex).unwrap();
    // Three Codex sessions cannot support a minimum-N of 20.
    assert!(codex.get("turns_per_session").is_none());
    assert!(codex
        .suppressed
        .iter()
        .any(|s| s.key == "turns_per_session" && s.reason == "insufficient_n"));
    let stats: Value = serde_json::from_str(&report::render_stats_json(&ctx).unwrap()).unwrap();
    assert!(stats["suppressed"]
        .as_array()
        .unwrap()
        .iter()
        .any(|s| s["source"] == "codex"));
}

#[test]
fn html_is_self_contained_and_escaped() {
    let fixtures = Fixtures::new();
    let ctx = analyze(&fixtures.options()).unwrap();
    let page = html::render_html(&ctx);

    assert!(page.starts_with("<!doctype html>"));
    assert!(page.contains("<html lang=\"en\">"));
    assert!(page.contains("Content-Security-Policy"));
    assert!(page.contains("default-src 'none'"));
    assert!(!page.contains("<script"), "no script elements allowed");
    assert!(!page.contains("http://"), "no external asset references");
    assert!(!page.contains("https://"), "no external asset references");
    assert!(page.contains("<caption>"), "tables need captions");
    assert!(page.contains("scope=\"col\""), "tables need scoped headers");
}

#[test]
fn report_states_what_it_is_and_is_not() {
    let fixtures = Fixtures::new();
    let ctx = analyze(&fixtures.options()).unwrap();
    let markdown = report::render_markdown(&ctx);
    assert!(markdown.contains("not** a performance review"));
    assert!(markdown.contains("descriptive mirror"));
    assert!(markdown.contains("read-only"));
}

#[tokio::test]
async fn run_without_a_narrative_makes_no_network_call() {
    let fixtures = Fixtures::new();
    let options = fixtures.options();
    assert!(options.narrative.is_none());
    let ctx = run(&options).await.unwrap();
    assert!(ctx.narrative.is_none());
    assert!(fixtures.out.join("report.md").exists());
    assert!(!fixtures.out.join("narrative.md").exists());
}

#[test]
fn purge_removes_only_known_artifacts() {
    let fixtures = Fixtures::new();
    let ctx = analyze(&fixtures.options()).unwrap();
    write_artifacts(&ctx).unwrap();
    let keep = fixtures.out.join("keep-me.txt");
    fs::write(&keep, "user file").unwrap();

    let removed = nvoos_dictate_lib::builder::purge(&fixtures.out).unwrap();
    assert_eq!(removed, 5); // report, html, stats, run, schema
    assert!(!fixtures.out.join("report.md").exists());
    assert!(keep.exists(), "purge must not delete unknown files");
}

// ---------------------------------------------------------------------------
// Control surface (Proposal 180, M1)
// ---------------------------------------------------------------------------

fn normalised_stats(ctx: &RunContext) -> Value {
    let mut value: Value = serde_json::from_str(&report::render_stats_json(ctx).unwrap()).unwrap();
    value["generated_at"] = Value::String("normalised".into());
    value
}

#[derive(Default)]
struct Recorder {
    events: Mutex<Vec<Progress>>,
    cancel: Arc<AtomicBool>,
}

impl RunControl for Recorder {
    fn progress(&self, progress: Progress) {
        self.events.lock().unwrap().push(progress);
    }

    fn cancel_flag(&self) -> Option<Arc<AtomicBool>> {
        Some(self.cancel.clone())
    }
}

#[tokio::test]
async fn noop_control_produces_identical_stats() {
    let fixtures = Fixtures::new();
    let options = fixtures.options();

    let plain = run(&options).await.unwrap();
    let controlled = run_controlled(&options, &NoopControl).await.unwrap();

    assert_eq!(normalised_stats(&plain), normalised_stats(&controlled));
}

#[tokio::test]
async fn progress_is_ordered_and_ends_in_done() {
    let fixtures = Fixtures::new();
    let recorder = Recorder::default();

    run_controlled(&fixtures.options(), &recorder)
        .await
        .unwrap();

    let events = recorder.events.lock().unwrap().clone();
    assert!(!events.is_empty(), "a run must report progress");

    // `done`/`total` describe the current phase and must stay within it.
    for event in &events {
        if let Some(total) = event.total {
            assert!(
                event.done <= total,
                "{:?}: done {} exceeds total {total}",
                event.phase,
                event.done
            );
        }
    }

    // Probe/Read repeat per source; everything run-wide comes after them.
    let first_metrics = events
        .iter()
        .position(|e| e.phase == Phase::Metrics)
        .expect("a run must reach Metrics");
    for event in &events[first_metrics..] {
        assert!(
            matches!(
                event.phase,
                Phase::Metrics | Phase::Narrative | Phase::Write | Phase::Done
            ),
            "source-level phase after Metrics: {:?}",
            event.phase
        );
    }

    assert_eq!(events.first().unwrap().phase, Phase::Discover);
    let last = events.last().unwrap();
    assert_eq!(last.phase, Phase::Done);
    assert_eq!(last.done, 1);
    assert_eq!(last.total, Some(1));
}

#[tokio::test]
async fn progress_is_coarse_not_per_record() {
    let fixtures = Fixtures::new(); // 30 + 3 + 3 records
    let recorder = Recorder::default();

    run_controlled(&fixtures.options(), &recorder)
        .await
        .unwrap();

    let count = recorder.events.lock().unwrap().len();
    assert!(
        count <= 16,
        "three sources must not produce a per-record event stream (got {count})"
    );
}

#[tokio::test]
async fn a_cancelled_run_writes_nothing() {
    let fixtures = Fixtures::new();
    let recorder = Recorder::default();
    recorder.cancel.store(true, Ordering::Relaxed);

    let error = run_controlled(&fixtures.options(), &recorder)
        .await
        .unwrap_err();

    assert!(matches!(error, BuilderError::Cancelled), "{error}");
    assert!(
        !fixtures.out.exists(),
        "cancel must happen before write_artifacts"
    );
}

#[test]
fn adapters_honour_a_preset_cancel_flag() {
    let fixtures = Fixtures::new();
    let read_options = nvoos_dictate_lib::builder::sources::ReadOptions {
        cancel: Some(Arc::new(AtomicBool::new(true))),
        ..Default::default()
    };

    let adapter = nvoos_dictate_lib::builder::sources::adapter(Source::Zed);
    let error = adapter.read(&fixtures.zed, &read_options).unwrap_err();

    assert!(matches!(error, BuilderError::Cancelled), "{error}");
}

#[test]
fn default_out_dir_is_absolute_and_named() {
    let dir = nvoos_dictate_lib::builder::default_out_dir();
    assert!(dir.is_absolute(), "{}", dir.display());
    let text = dir.to_string_lossy().replace('\\', "/");
    assert!(text.contains("nvoos-dictate"), "{text}");
    assert!(text.contains("/builder/"), "{text}");
}
