// SPDX-License-Identifier: LicenseRef-Proprietary
//! Codex CLI session adapter.
//!
//! Verified layout (2026-12-03, `cli_version 0.163.0-alpha.10.2`):
//!
//! - `~/.codex/sessions/YYYY/MM/DD/rollout-*.jsonl`, one session per file.
//! - Each line is `{timestamp, ordinal, type, payload}`.
//! - Top-level `type`: `session_meta`, `event_msg`, `response_item`,
//!   `world_state`, `turn_context`, `token_usage_record`.
//! - `event_msg.payload.type`: `task_started`, `thread_settings_applied`,
//!   `item_completed`, `token_count`, `task_complete`.
//! - `item_completed.payload.item.type`: `UserMessage`, `AgentMessage`,
//!   `CommandExecution`, `Reasoning`, `McpToolCall`, `Extension`, `ImageView`.
//!
//! The adapter reads `item_completed` events (the clean, post-execution view)
//! and ignores `response_item` records, which duplicate the same content in
//! raw model shape. Non-interactive runs (`thread_source != "user"` or
//! `source == "exec"`) are excluded: they are automation, not human building.

use super::{char_len, path_fingerprint, ReadOptions, SourceAdapter, SourceProbe};
use crate::builder::contract::{path_hash, schema_fingerprint};
use crate::builder::error::BuilderError;
use crate::builder::model::{
    ModelRef, Role, Session, SkipReason, Source, SourceCapabilities, SourceRead, TokenUsage,
    ToolCall, ToolResult, Turn,
};
use crate::builder::redact::redact_capped;
use chrono::{DateTime, Utc};
use serde_json::Value;
use std::collections::BTreeMap;
use std::fs::File;
use std::io::{BufRead, BufReader};
use std::path::{Path, PathBuf};

const PROBE_SAMPLE_FILES: usize = 8;

pub struct CodexAdapter;

impl SourceAdapter for CodexAdapter {
    fn kind(&self) -> Source {
        Source::Codex
    }

    fn discover(&self) -> Vec<PathBuf> {
        dirs::home_dir()
            .map(|home| vec![home.join(".codex").join("sessions")])
            .unwrap_or_default()
    }

    fn probe(&self, path: &Path) -> Result<SourceProbe, BuilderError> {
        probe_impl(path)
    }

    /// File count only: one session per rollout file.
    fn count(&self, path: &Path) -> Result<u64, BuilderError> {
        Ok(jsonl_files(path)?.len() as u64)
    }

    fn read(&self, path: &Path, opts: &ReadOptions) -> Result<SourceRead, BuilderError> {
        read_impl(path, opts)
    }
}

fn parse_ts(value: &str) -> Option<DateTime<Utc>> {
    DateTime::parse_from_rfc3339(value)
        .ok()
        .map(|dt| dt.with_timezone(&Utc))
}

fn jsonl_files(root: &Path) -> Result<Vec<PathBuf>, BuilderError> {
    if !root.is_dir() {
        return Err(BuilderError::NoStore {
            kind: Source::Codex,
        });
    }
    let mut out = Vec::new();
    let mut stack = vec![root.to_path_buf()];
    while let Some(dir) = stack.pop() {
        for entry in std::fs::read_dir(&dir)? {
            let entry = entry?;
            let path = entry.path();
            if entry.file_type()?.is_dir() {
                stack.push(path);
            } else if path.extension().and_then(|e| e.to_str()) == Some("jsonl") {
                out.push(path);
            }
        }
    }
    out.sort();
    Ok(out)
}

/// Iterate lines with a hard byte cap. An oversized line is reported as
/// `None` (counted as `TooLarge`) and skipped without buffering the whole file.
fn for_each_line<F>(path: &Path, cap: usize, mut f: F) -> Result<(), BuilderError>
where
    F: FnMut(&[u8], bool),
{
    let file = File::open(path)?;
    let mut reader = BufReader::new(file);
    let mut buf = Vec::new();
    loop {
        buf.clear();
        let read = reader.read_until(b'\n', &mut buf)?;
        if read == 0 {
            break;
        }
        let truncated = buf.len() > cap;
        if truncated {
            // `read_until` already consumed the delimiter, so the next call
            // starts on the following line. Report and continue.
            f(&[], true);
            continue;
        }
        f(&buf, false);
    }
    Ok(())
}

fn probe_impl(path: &Path) -> Result<SourceProbe, BuilderError> {
    let files = jsonl_files(path)?;
    let mut top_types: BTreeMap<String, u64> = BTreeMap::new();
    let mut item_types: BTreeMap<String, u64> = BTreeMap::new();
    let mut shape: Vec<String> = Vec::new();
    let mut versions: Vec<String> = Vec::new();
    let mut sources: BTreeMap<String, u64> = BTreeMap::new();
    let mut thread_sources: BTreeMap<String, u64> = BTreeMap::new();
    let mut saw_tokens = false;
    let mut saw_plan = false;
    let mut saw_task_started = false;
    let mut sampled = 0u64;
    let mut first_ts: Option<DateTime<Utc>> = None;
    let mut last_ts: Option<DateTime<Utc>> = None;
    let mut lines_total = 0u64;

    for file in files.iter().take(PROBE_SAMPLE_FILES) {
        sampled += 1;
        let mut file_lines = 0u64;
        for_each_line(file, 8 * 1024 * 1024, |line, truncated| {
            if truncated || line.is_empty() {
                return;
            }
            file_lines += 1;
            let Ok(value) = serde_json::from_slice::<Value>(line) else {
                return;
            };
            let kind = value.get("type").and_then(Value::as_str).unwrap_or("?");
            *top_types.entry(kind.to_string()).or_insert(0) += 1;
            if let Some(ts) = value
                .get("timestamp")
                .and_then(Value::as_str)
                .and_then(parse_ts)
            {
                first_ts = Some(first_ts.map_or(ts, |a| a.min(ts)));
                last_ts = Some(last_ts.map_or(ts, |a| a.max(ts)));
            }
            let payload = value.get("payload").unwrap_or(&Value::Null);
            match kind {
                "session_meta" => {
                    for key in [
                        "source",
                        "thread_source",
                        "model_provider",
                        "originator",
                        "cli_version",
                    ] {
                        push_shape(&mut shape, &format!("session_meta.{key}"));
                    }
                    if let Some(v) = payload.get("source").and_then(Value::as_str) {
                        *sources.entry(v.to_string()).or_insert(0) += 1;
                    }
                    if let Some(v) = payload.get("thread_source").and_then(Value::as_str) {
                        *thread_sources.entry(v.to_string()).or_insert(0) += 1;
                    }
                    if let Some(v) = payload.get("cli_version").and_then(Value::as_str) {
                        if !versions.iter().any(|x| x == v) {
                            versions.push(v.to_string());
                        }
                    }
                }
                "event_msg" => {
                    let event = payload.get("type").and_then(Value::as_str).unwrap_or("?");
                    push_shape(&mut shape, &format!("event_msg.{event}"));
                    match event {
                        "item_completed" => {
                            if let Some(item) = payload.get("item") {
                                let item_type =
                                    item.get("type").and_then(Value::as_str).unwrap_or("?");
                                *item_types.entry(item_type.to_string()).or_insert(0) += 1;
                                push_shape(&mut shape, &format!("item.{item_type}"));
                            }
                        }
                        "token_count" => saw_tokens = true,
                        "task_started" => {
                            saw_task_started = true;
                            if payload
                                .get("collaboration_mode_kind")
                                .and_then(Value::as_str)
                                == Some("plan")
                            {
                                saw_plan = true;
                            }
                        }
                        _ => {}
                    }
                }
                "token_usage_record" => saw_tokens = true,
                _ => {}
            }
        })?;
        lines_total += file_lines;
    }

    shape.sort();
    shape.dedup();
    versions.sort();

    let capabilities = SourceCapabilities {
        per_turn_timestamps: true,
        plan_mode: saw_task_started,
        tool_results: true,
        token_usage: saw_tokens,
        subagents: thread_sources.keys().any(|k| k == "subagent"),
    };

    let mut details = vec![
        ("files".into(), files.len().to_string()),
        ("sampled_files".into(), sampled.to_string()),
        ("lines_sampled".into(), lines_total.to_string()),
        ("top_types".into(), render_counts(&top_types)),
        ("item_types".into(), render_counts(&item_types)),
        ("session_source".into(), render_counts(&sources)),
        ("thread_source".into(), render_counts(&thread_sources)),
    ];
    if !versions.is_empty() {
        details.push(("cli_versions".into(), versions.join(" ")));
    }
    details.push(("plan_mode_observed".into(), saw_plan.to_string()));

    Ok(SourceProbe {
        kind: Source::Codex,
        path: path.to_path_buf(),
        schema_fingerprint: schema_fingerprint(Source::Codex, &shape, &versions),
        records: files.len() as u64,
        sampled,
        date_range: match (first_ts, last_ts) {
            (Some(a), Some(b)) => Some((a, b)),
            _ => None,
        },
        capabilities,
        shape,
        format_versions: versions,
        details,
    })
}

fn push_shape(shape: &mut Vec<String>, value: &str) {
    if !shape.iter().any(|s| s == value) {
        shape.push(value.to_string());
    }
}

fn render_counts(map: &BTreeMap<String, u64>) -> String {
    if map.is_empty() {
        return "(none)".into();
    }
    map.iter()
        .map(|(k, v)| format!("{k}={v}"))
        .collect::<Vec<_>>()
        .join(" ")
}

fn read_impl(path: &Path, opts: &ReadOptions) -> Result<SourceRead, BuilderError> {
    let files = jsonl_files(path)?;
    let mut read = SourceRead::default();
    let mut total_bytes = 0u64;

    for file in files {
        if opts.is_cancelled() {
            return Err(BuilderError::Cancelled);
        }
        read.records_seen += 1;

        // Cheap pre-filter: a file whose mtime predates `since` cannot carry a
        // newer session.
        if let Some(since) = opts.since {
            if let Ok(meta) = std::fs::metadata(&file) {
                if let Ok(modified) = meta.modified() {
                    let modified: DateTime<Utc> = modified.into();
                    if modified < since {
                        continue;
                    }
                }
            }
        }

        let mut builder = SessionBuilder::new(opts);
        let mut oversized = false;
        for_each_line(&file, opts.max_record_bytes, |line, truncated| {
            if truncated {
                oversized = true;
                return;
            }
            if line.is_empty() {
                return;
            }
            total_bytes = total_bytes.saturating_add(line.len() as u64);
            builder.ingest_line(line);
        })?;

        if oversized {
            read.record_skip(SkipReason::TooLarge);
        }
        if total_bytes > opts.max_total_bytes {
            read.record_skip(SkipReason::TooLarge);
            break;
        }

        match builder.finish(&file, opts) {
            Ok(Some(session)) => {
                if let Some(since) = opts.since {
                    if session.updated_at < since {
                        continue;
                    }
                }
                if let Some(project) = opts.project.as_deref() {
                    let needle = project.to_ascii_lowercase();
                    let matches = session
                        .folder_paths
                        .iter()
                        .any(|p| p.to_ascii_lowercase().contains(&needle));
                    if !matches {
                        continue;
                    }
                }
                read.sessions.push(session);
            }
            Ok(None) => {}
            Err(reason) => read.record_skip(reason),
        }
    }

    Ok(read)
}

#[derive(Default)]
struct SessionBuilder {
    id: Option<String>,
    provider: Option<String>,
    model: Option<String>,
    created_at: Option<DateTime<Utc>>,
    updated_at: Option<DateTime<Utc>>,
    cwd: Option<String>,
    workspace_roots: Vec<String>,
    source_kind: Option<String>,
    thread_source: Option<String>,
    tokens: Option<TokenUsage>,
    plan_mode: bool,
    turns: Vec<Turn>,
    quotes: Vec<String>,
    want_quotes: bool,
    max_quotes: usize,
    thinking_pending: bool,
    corrupt_lines: u64,
    unknown_items: u64,
}

impl SessionBuilder {
    fn new(opts: &ReadOptions) -> Self {
        Self {
            want_quotes: opts.include_quotes,
            max_quotes: opts.max_quotes,
            ..Self::default()
        }
    }
    fn ingest_line(&mut self, line: &[u8]) {
        let Ok(value) = serde_json::from_slice::<Value>(line) else {
            self.corrupt_lines += 1;
            return;
        };
        let ts = value
            .get("timestamp")
            .and_then(Value::as_str)
            .and_then(parse_ts);
        if let Some(ts) = ts {
            self.created_at = Some(self.created_at.map_or(ts, |a| a.min(ts)));
            self.updated_at = Some(self.updated_at.map_or(ts, |a| a.max(ts)));
        }
        let payload = value.get("payload").unwrap_or(&Value::Null);

        match value.get("type").and_then(Value::as_str).unwrap_or("") {
            "session_meta" => {
                self.id = payload
                    .get("session_id")
                    .or_else(|| payload.get("id"))
                    .and_then(Value::as_str)
                    .map(str::to_string);
                self.provider = payload
                    .get("model_provider")
                    .and_then(Value::as_str)
                    .map(str::to_string);
                self.cwd = payload
                    .get("cwd")
                    .and_then(Value::as_str)
                    .map(str::to_string);
                self.source_kind = payload
                    .get("source")
                    .and_then(Value::as_str)
                    .map(str::to_string);
                self.thread_source = payload
                    .get("thread_source")
                    .and_then(Value::as_str)
                    .map(str::to_string);
                if let Some(roots) = payload
                    .get("runtime_workspace_roots")
                    .and_then(Value::as_array)
                {
                    self.workspace_roots = roots
                        .iter()
                        .filter_map(Value::as_str)
                        .map(str::to_string)
                        .collect();
                }
            }
            "world_state" => {
                if self.model.is_none() {
                    self.model = payload
                        .get("state")
                        .and_then(|s| s.get("collaboration_mode"))
                        .and_then(|c| c.get("model"))
                        .and_then(Value::as_str)
                        .map(str::to_string);
                }
            }
            "event_msg" => match payload.get("type").and_then(Value::as_str).unwrap_or("") {
                "task_started" => {
                    if payload
                        .get("collaboration_mode_kind")
                        .and_then(Value::as_str)
                        == Some("plan")
                    {
                        self.plan_mode = true;
                    }
                }
                "thread_settings_applied" => {
                    if let Some(settings) = payload.get("thread_settings") {
                        if let Some(model) = settings.get("model").and_then(Value::as_str) {
                            self.model = Some(model.to_string());
                        }
                        if let Some(provider) =
                            settings.get("model_provider_id").and_then(Value::as_str)
                        {
                            self.provider = Some(provider.to_string());
                        }
                    }
                }
                "item_completed" => {
                    if let Some(item) = payload.get("item") {
                        self.ingest_item(item, ts);
                    }
                }
                _ => {}
            },
            "token_usage_record" => {
                if let Some(usage) = payload
                    .get("thread_token_usage")
                    .or_else(|| payload.get("usage"))
                {
                    let input = usage
                        .get("input_tokens")
                        .and_then(Value::as_u64)
                        .unwrap_or(0);
                    let output = usage
                        .get("output_tokens")
                        .and_then(Value::as_u64)
                        .unwrap_or(0);
                    self.tokens = Some(TokenUsage { input, output });
                }
            }
            _ => {}
        }
    }

    fn ingest_item(&mut self, item: &Value, ts: Option<DateTime<Utc>>) {
        let kind = item.get("type").and_then(Value::as_str).unwrap_or("");
        match kind {
            "UserMessage" => {
                let text_len = sum_text_blocks(item.get("content"));
                if self.want_quotes && self.quotes.len() < self.max_quotes {
                    if let Some(text) = first_text_block(item.get("content")) {
                        if !text.trim().is_empty() {
                            self.quotes.push(redact_capped(text, 200));
                        }
                    }
                }
                self.push_conversational(Role::User, text_len, ts);
            }
            "AgentMessage" => {
                let text_len = sum_text_blocks(item.get("content"));
                self.push_conversational(Role::Agent, text_len, ts);
            }
            "Reasoning" => {
                // Reasoning is not a conversational turn; it only proves that
                // thinking occurred. Attach it to the next agent message when
                // one arrives, otherwise keep a tool-only marker.
                self.thinking_pending = true;
            }
            "CommandExecution" => {
                let command = item
                    .get("command")
                    .map(|c| match c {
                        Value::Array(parts) => parts
                            .iter()
                            .filter_map(Value::as_str)
                            .collect::<Vec<_>>()
                            .join(" "),
                        other => other.to_string(),
                    })
                    .unwrap_or_default();
                let status = item.get("status").and_then(Value::as_str);
                let exit_code = item.get("exit_code").and_then(Value::as_i64);
                let is_error = status_is_error(status, exit_code);
                let intent = item
                    .get("parsed_cmd")
                    .and_then(Value::as_array)
                    .and_then(|a| a.first())
                    .and_then(|c| c.get("type"))
                    .and_then(Value::as_str);
                let name = match intent {
                    Some("read") => "exec:read",
                    Some("write") | Some("edit") => "exec:write",
                    _ => "exec",
                };
                let output_bytes = item
                    .get("aggregated_output")
                    .and_then(Value::as_str)
                    .map(|s| s.len() as u64)
                    .unwrap_or(0);
                let path_fp = item
                    .get("parsed_cmd")
                    .and_then(Value::as_array)
                    .and_then(|a| a.first())
                    .and_then(|c| c.get("path"))
                    .and_then(Value::as_str)
                    .map(path_fingerprint);
                self.push_tool(
                    name,
                    command.len() as u64,
                    (!command.is_empty()).then(|| redact_capped(&command, 200)),
                    path_fp,
                    is_error,
                    output_bytes,
                    ts,
                );
            }
            "McpToolCall" => {
                let server = item.get("server").and_then(Value::as_str).unwrap_or("mcp");
                let tool = item
                    .get("tool")
                    .and_then(Value::as_str)
                    .unwrap_or("unknown");
                let name = format!("{server}.{tool}");
                let arguments = item.get("arguments").cloned().unwrap_or(Value::Null);
                let input_bytes = serde_json::to_string(&arguments)
                    .map(|s| s.len() as u64)
                    .unwrap_or(0);
                let summary = summarise_object(&arguments);
                let path_fp = arguments
                    .as_object()
                    .and_then(|o| o.get("path").or_else(|| o.get("file_path")))
                    .and_then(Value::as_str)
                    .map(path_fingerprint);
                let status = item.get("status").and_then(Value::as_str);
                let is_error = status_is_error(status, None);
                self.push_tool(name, input_bytes, summary, path_fp, is_error, 0, ts);
            }
            "Extension" => {
                let ext = item
                    .get("kind")
                    .and_then(Value::as_str)
                    .unwrap_or("extension");
                self.push_tool(format!("ext.{ext}"), 0, None, None, false, 0, ts);
            }
            "ImageView" => {
                self.push_tool("image_view".to_string(), 0, None, None, false, 0, ts);
            }
            _ => self.unknown_items += 1,
        }
    }

    fn push_conversational(&mut self, role: Role, text_len: u32, ts: Option<DateTime<Utc>>) {
        let thinking = std::mem::take(&mut self.thinking_pending);
        let index = self.turns.len() as u32;
        self.turns.push(Turn {
            index,
            role,
            ts,
            text_len,
            thinking,
            tool_only: false,
            tools: Vec::new(),
            results: Vec::new(),
        });
    }

    #[allow(clippy::too_many_arguments)]
    fn push_tool(
        &mut self,
        name: impl Into<String>,
        input_bytes: u64,
        input_summary: Option<String>,
        path_fingerprint: Option<String>,
        is_error: bool,
        output_bytes: u64,
        ts: Option<DateTime<Utc>>,
    ) {
        let name = name.into();
        let index = self.turns.len() as u32;
        self.turns.push(Turn {
            index,
            role: Role::Agent,
            ts,
            text_len: 0,
            thinking: false,
            tool_only: true,
            tools: vec![ToolCall {
                name: name.clone(),
                input_bytes,
                input_summary,
                path_fingerprint,
            }],
            results: vec![ToolResult {
                tool_use_id: None,
                name,
                is_error,
                output_bytes,
            }],
        });
    }

    fn finish(mut self, file: &Path, opts: &ReadOptions) -> Result<Option<Session>, SkipReason> {
        if self.turns.is_empty() && self.tokens.is_none() {
            return Ok(None);
        }
        // A leftover reasoning marker still means thinking happened.
        if self.thinking_pending {
            let index = self.turns.len() as u32;
            self.turns.push(Turn {
                index,
                role: Role::Agent,
                ts: self.updated_at,
                text_len: 0,
                thinking: true,
                tool_only: true,
                tools: Vec::new(),
                results: Vec::new(),
            });
            self.thinking_pending = false;
        }

        let is_subagent = self.thread_source.as_deref() == Some("subagent");
        let is_non_interactive = self
            .thread_source
            .as_deref()
            .is_some_and(|s| s != "user" && s != "subagent")
            || self.source_kind.as_deref() == Some("exec");
        if is_non_interactive {
            return Err(SkipReason::ExcludedNonInteractive);
        }
        if is_subagent && !opts.include_subagents {
            return Err(SkipReason::ExcludedSubagent);
        }

        let created_at = self.created_at.ok_or(SkipReason::TimestampInvalid)?;
        let updated_at = self.updated_at.unwrap_or(created_at);
        let id = self
            .id
            .clone()
            .or_else(|| file.file_stem().map(|s| s.to_string_lossy().to_string()))
            .ok_or(SkipReason::MissingField)?;

        let mut folder_paths = Vec::new();
        if let Some(cwd) = self.cwd.clone() {
            folder_paths.push(cwd);
        }
        folder_paths.extend(self.workspace_roots.clone());
        folder_paths.sort();
        folder_paths.dedup();

        let saw_tokens = self.tokens.is_some();
        Ok(Some(Session {
            source: Source::Codex,
            id,
            created_at,
            updated_at,
            model: match (self.provider, self.model) {
                (Some(provider), Some(model)) => Some(ModelRef::new(provider, model)),
                (None, Some(model)) => Some(ModelRef::new("unknown", model)),
                _ => None,
            },
            profile: None,
            plan_mode: Some(self.plan_mode),
            tokens: self.tokens,
            folder_paths,
            is_subagent,
            capabilities: SourceCapabilities {
                per_turn_timestamps: true,
                plan_mode: true,
                tool_results: true,
                token_usage: saw_tokens,
                subagents: true,
            },
            turns: self.turns,
            quotes: self.quotes,
            format_version: None,
        }))
    }
}

fn sum_text_blocks(content: Option<&Value>) -> u32 {
    let Some(blocks) = content.and_then(Value::as_array) else {
        return 0;
    };
    let mut total = 0u32;
    for block in blocks {
        if let Some(text) = block.get("text").and_then(Value::as_str) {
            total = total.saturating_add(char_len(text));
        }
    }
    total
}

/// First non-empty text block, used only for opt-in excerpts.
fn first_text_block(content: Option<&Value>) -> Option<&str> {
    let blocks = content?.as_array()?;
    blocks
        .iter()
        .filter_map(|block| block.get("text").and_then(Value::as_str))
        .find(|text| !text.trim().is_empty())
}

fn status_is_error(status: Option<&str>, exit_code: Option<i64>) -> bool {
    match status {
        Some(s) => !matches!(s, "completed" | "success" | "ok" | "succeeded"),
        None => exit_code.is_some_and(|code| code != 0),
    }
}

fn summarise_object(value: &Value) -> Option<String> {
    let obj = value.as_object()?;
    for key in [
        "path",
        "file_path",
        "command",
        "cmd",
        "pattern",
        "query",
        "url",
    ] {
        let Some(v) = obj.get(key) else { continue };
        let text = match v {
            Value::String(s) => s.clone(),
            other => other.to_string(),
        };
        if !text.is_empty() {
            return Some(redact_capped(&text, 200));
        }
    }
    None
}

/// Path hash for the report header (never the path itself).
pub fn store_path_hash(path: &Path) -> String {
    path_hash(path)
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    fn ingest(builder: &mut SessionBuilder, value: Value) {
        let line = serde_json::to_vec(&value).unwrap();
        builder.ingest_line(&line);
    }

    fn builder() -> SessionBuilder {
        SessionBuilder::new(&ReadOptions::default())
    }

    #[test]
    fn parses_user_agent_and_tool_items() {
        let mut b = builder();
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:28.597Z","type":"session_meta",
                   "payload":{"session_id":"s1","source":"vscode","thread_source":"user",
                              "model_provider":"openai","cli_version":"0.163.0","cwd":"/w"}}),
        );
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:29.000Z","type":"event_msg",
                   "payload":{"type":"thread_settings_applied",
                              "thread_settings":{"model":"gpt-6.1-sol","model_provider_id":"openai"}}}),
        );
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:30.088Z","type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"UserMessage",
                              "content":[{"type":"text","text":"hello"}]}}}),
        );
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:31.000Z","type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"Reasoning","summary_text":[]}}}),
        );
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:32.000Z","type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"AgentMessage",
                              "content":[{"type":"Text","text":"working"}]}}}),
        );
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:33.000Z","type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"CommandExecution",
                              "command":["/bin/bash","-lc","cat a.rs"],"status":"failed",
                              "exit_code":101,"parsed_cmd":[{"type":"read","path":"/w/a.rs"}],
                              "aggregated_output":"boom"}}}),
        );
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:34.000Z","type":"token_usage_record",
                   "payload":{"thread_token_usage":{"input_tokens":100,"output_tokens":20}}}),
        );

        let session = b
            .finish(Path::new("rollout-x.jsonl"), &ReadOptions::default())
            .unwrap()
            .unwrap();
        assert_eq!(session.source, Source::Codex);
        assert_eq!(session.id, "s1");
        assert_eq!(
            session.model.as_ref().unwrap().display(),
            "openai/gpt-6.1-sol"
        );
        assert_eq!(session.tokens.unwrap().input, 100);
        // user + agent conversational; reasoning folded into the agent turn.
        assert_eq!(session.user_turns(), 1);
        assert_eq!(session.agent_turns(), 1);
        assert!(session.turns[1].thinking);
        let tool_turn = session.turns.iter().find(|t| t.tool_only).unwrap();
        assert_eq!(tool_turn.tools[0].name, "exec:read");
        assert!(tool_turn.results[0].is_error);
        assert!(tool_turn.tools[0].path_fingerprint.is_some());
    }

    #[test]
    fn excludes_non_interactive_runs() {
        let mut b = builder();
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:28.597Z","type":"session_meta",
                   "payload":{"session_id":"s2","source":"exec","thread_source":"exec",
                              "model_provider":"openai","cwd":"/w"}}),
        );
        ingest(
            &mut b,
            json!({"timestamp":"2026-11-01T16:30:30.000Z","type":"event_msg",
                   "payload":{"type":"item_completed","item":{"type":"UserMessage","content":[]}}}),
        );
        let result = b.finish(Path::new("rollout-y.jsonl"), &ReadOptions::default());
        assert_eq!(result.unwrap_err(), SkipReason::ExcludedNonInteractive);
    }

    #[test]
    fn status_mapping_is_conservative() {
        assert!(!status_is_error(Some("completed"), None));
        assert!(status_is_error(Some("failed"), None));
        assert!(status_is_error(None, Some(2)));
        assert!(!status_is_error(None, Some(0)));
        assert!(!status_is_error(None, None));
    }
}
