// SPDX-License-Identifier: LicenseRef-Proprietary
//! Claude Code transcript adapter.
//!
//! **Status: unverified on the reference machine** (Claude Code is not
//! installed). The shape below follows the documented/community-reader format
//! and is fixture-tested. Because the format is unverified, the adapter is
//! deliberately tolerant: unknown record or block types are counted and
//! skipped, never guessed. A probe that finds no store returns `NoStore`.
//!
//! Expected layout: `~/.claude/projects/<project-slug>/<session>.jsonl`, one
//! session per file, one JSON record per line, with `type` in
//! `user | assistant | summary | system` and `message.content` either a string
//! or an array of `{type: text|thinking|tool_use|tool_result, …}` blocks.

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

pub struct ClaudeCodeAdapter;

impl SourceAdapter for ClaudeCodeAdapter {
    fn kind(&self) -> Source {
        Source::ClaudeCode
    }

    fn discover(&self) -> Vec<PathBuf> {
        dirs::home_dir()
            .map(|home| vec![home.join(".claude").join("projects")])
            .unwrap_or_default()
    }

    fn probe(&self, path: &Path) -> Result<SourceProbe, BuilderError> {
        probe_impl(path)
    }

    /// File count only: one session per project transcript file.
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
            kind: Source::ClaudeCode,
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

fn probe_impl(path: &Path) -> Result<SourceProbe, BuilderError> {
    let files = jsonl_files(path)?;
    let mut record_types: BTreeMap<String, u64> = BTreeMap::new();
    let mut block_types: BTreeMap<String, u64> = BTreeMap::new();
    let mut shape: Vec<String> = Vec::new();
    let mut models: Vec<String> = Vec::new();
    let mut first_ts: Option<DateTime<Utc>> = None;
    let mut last_ts: Option<DateTime<Utc>> = None;
    let mut saw_sidechain = false;
    let mut sampled = 0u64;

    for file in files.iter().take(PROBE_SAMPLE_FILES) {
        sampled += 1;
        let reader = BufReader::new(File::open(file)?);
        for line in reader.lines().take(20_000) {
            let Ok(line) = line else { break };
            let Ok(value) = serde_json::from_str::<Value>(&line) else {
                continue;
            };
            let kind = value.get("type").and_then(Value::as_str).unwrap_or("?");
            *record_types.entry(kind.to_string()).or_insert(0) += 1;
            if !shape.iter().any(|s| s == kind) {
                shape.push(kind.to_string());
            }
            if let Some(ts) = value
                .get("timestamp")
                .and_then(Value::as_str)
                .and_then(parse_ts)
            {
                first_ts = Some(first_ts.map_or(ts, |a| a.min(ts)));
                last_ts = Some(last_ts.map_or(ts, |a| a.max(ts)));
            }
            if value.get("isSidechain").and_then(Value::as_bool) == Some(true) {
                saw_sidechain = true;
            }
            let message = value.get("message").unwrap_or(&Value::Null);
            if let Some(model) = message.get("model").and_then(Value::as_str) {
                if !models.iter().any(|m| m == model) {
                    models.push(model.to_string());
                }
            }
            if let Some(blocks) = message.get("content").and_then(Value::as_array) {
                for block in blocks {
                    if let Some(kind) = block.get("type").and_then(Value::as_str) {
                        *block_types.entry(kind.to_string()).or_insert(0) += 1;
                    }
                }
            }
        }
    }

    shape.sort();
    shape.dedup();
    models.sort();

    let mut details = vec![
        ("files".into(), files.len().to_string()),
        ("sampled_files".into(), sampled.to_string()),
        ("record_types".into(), render_counts(&record_types)),
        ("content_block_types".into(), render_counts(&block_types)),
    ];
    if !models.is_empty() {
        details.push(("models".into(), models.join(" ")));
    }

    Ok(SourceProbe {
        kind: Source::ClaudeCode,
        path: path.to_path_buf(),
        schema_fingerprint: schema_fingerprint(Source::ClaudeCode, &shape, &models),
        records: files.len() as u64,
        sampled,
        date_range: match (first_ts, last_ts) {
            (Some(a), Some(b)) => Some((a, b)),
            _ => None,
        },
        capabilities: SourceCapabilities {
            per_turn_timestamps: true,
            // Not confirmed from a live store; a plan-mode record type would
            // need its own evidence before any metric claims it.
            plan_mode: false,
            tool_results: true,
            token_usage: true,
            subagents: saw_sidechain,
        },
        shape,
        format_versions: models,
        details,
    })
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
        let reader = BufReader::new(File::open(&file)?);
        for line in reader.lines() {
            let Ok(line) = line else {
                builder.corrupt_lines += 1;
                continue;
            };
            if line.trim().is_empty() {
                continue;
            }
            total_bytes = total_bytes.saturating_add(line.len() as u64);
            if line.len() > opts.max_record_bytes {
                builder.oversized_lines += 1;
                continue;
            }
            builder.ingest_line(&line);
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
    is_sidechain: bool,
    tokens_input: u64,
    tokens_output: u64,
    saw_usage: bool,
    turns: Vec<Turn>,
    quotes: Vec<String>,
    want_quotes: bool,
    max_quotes: usize,
    corrupt_lines: u64,
    oversized_lines: u64,
    unknown_records: u64,
    unknown_blocks: u64,
}

impl SessionBuilder {
    fn new(opts: &ReadOptions) -> Self {
        Self {
            want_quotes: opts.include_quotes,
            max_quotes: opts.max_quotes,
            ..Self::default()
        }
    }
    fn ingest_line(&mut self, line: &str) {
        let Ok(value) = serde_json::from_str::<Value>(line) else {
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
        if let Some(id) = value.get("sessionId").and_then(Value::as_str) {
            self.id = Some(id.to_string());
        }
        if let Some(cwd) = value.get("cwd").and_then(Value::as_str) {
            self.cwd = Some(cwd.to_string());
        }
        if value.get("isSidechain").and_then(Value::as_bool) == Some(true) {
            self.is_sidechain = true;
        }

        let message = value.get("message").unwrap_or(&Value::Null);
        if self.model.is_none() {
            if let Some(model) = message.get("model").and_then(Value::as_str) {
                self.model = Some(model.to_string());
            }
        }
        if let Some(usage) = message.get("usage") {
            let input = usage
                .get("input_tokens")
                .and_then(Value::as_u64)
                .unwrap_or(0);
            let output = usage
                .get("output_tokens")
                .and_then(Value::as_u64)
                .unwrap_or(0);
            if input > 0 || output > 0 {
                self.saw_usage = true;
                self.tokens_input = self.tokens_input.saturating_add(input);
                self.tokens_output = self.tokens_output.saturating_add(output);
            }
        }

        match value.get("type").and_then(Value::as_str).unwrap_or("") {
            "user" => self.ingest_user(message, ts),
            "assistant" => self.ingest_assistant(message, ts),
            // `summary` and `system` are metadata, not conversation.
            "summary" | "system" => {}
            _ => self.unknown_records += 1,
        }
    }

    fn ingest_user(&mut self, message: &Value, ts: Option<DateTime<Utc>>) {
        match message.get("content") {
            Some(Value::String(text)) => {
                if self.want_quotes
                    && self.quotes.len() < self.max_quotes
                    && !text.trim().is_empty()
                {
                    self.quotes.push(redact_capped(text, 200));
                }
                self.push_conversational(Role::User, char_len(text), ts);
            }
            Some(Value::Array(blocks)) => {
                let mut text_len = 0u32;
                let mut results = Vec::new();
                let mut other_blocks = false;
                for block in blocks {
                    match block.get("type").and_then(Value::as_str).unwrap_or("") {
                        "text" => {
                            if let Some(text) = block.get("text").and_then(Value::as_str) {
                                text_len = text_len.saturating_add(char_len(text));
                                other_blocks = true;
                                if self.want_quotes
                                    && self.quotes.len() < self.max_quotes
                                    && !text.trim().is_empty()
                                {
                                    self.quotes.push(redact_capped(text, 200));
                                }
                            }
                        }
                        "tool_result" => {
                            results.push(ToolResult {
                                tool_use_id: block
                                    .get("tool_use_id")
                                    .and_then(Value::as_str)
                                    .map(str::to_string),
                                name: "tool_result".into(),
                                is_error: block
                                    .get("is_error")
                                    .and_then(Value::as_bool)
                                    .unwrap_or(false),
                                output_bytes: block
                                    .get("content")
                                    .and_then(|c| serde_json::to_string(c).ok())
                                    .map(|s| s.len() as u64)
                                    .unwrap_or(0),
                            });
                        }
                        "" => {}
                        _ => {
                            other_blocks = true;
                            self.unknown_blocks += 1;
                        }
                    }
                }
                let had_results = !results.is_empty();
                if had_results {
                    let index = self.turns.len() as u32;
                    self.turns.push(Turn {
                        index,
                        role: Role::Agent,
                        ts,
                        text_len: 0,
                        thinking: false,
                        tool_only: true,
                        tools: Vec::new(),
                        results,
                    });
                }
                if text_len > 0 || (other_blocks && !had_results) {
                    self.push_conversational(Role::User, text_len, ts);
                }
            }
            _ => {}
        }
    }

    fn ingest_assistant(&mut self, message: &Value, ts: Option<DateTime<Utc>>) {
        let Some(blocks) = message.get("content").and_then(Value::as_array) else {
            return;
        };
        let mut text_len = 0u32;
        let mut thinking = false;
        let mut tools = Vec::new();
        for block in blocks {
            match block.get("type").and_then(Value::as_str).unwrap_or("") {
                "text" => {
                    if let Some(text) = block.get("text").and_then(Value::as_str) {
                        text_len = text_len.saturating_add(char_len(text));
                    }
                }
                "thinking" => thinking = true,
                "tool_use" => {
                    let name = block
                        .get("name")
                        .and_then(Value::as_str)
                        .unwrap_or("unknown")
                        .to_string();
                    let input = block.get("input").filter(|v| !v.is_null());
                    let input_bytes = input
                        .and_then(|v| serde_json::to_string(v).ok())
                        .map(|s| s.len() as u64)
                        .unwrap_or(0);
                    let summary = input.and_then(|v| {
                        let obj = v.as_object()?;
                        for key in ["path", "file_path", "command", "pattern", "query", "url"] {
                            if let Some(inner) = obj.get(key) {
                                let text = match inner {
                                    Value::String(s) => s.clone(),
                                    other => other.to_string(),
                                };
                                if !text.is_empty() {
                                    return Some(redact_capped(&text, 200));
                                }
                            }
                        }
                        None
                    });
                    let fp = input
                        .and_then(|v| v.as_object())
                        .and_then(|o| o.get("path").or_else(|| o.get("file_path")))
                        .and_then(Value::as_str)
                        .map(path_fingerprint);
                    tools.push(ToolCall {
                        name,
                        input_bytes,
                        input_summary: summary,
                        path_fingerprint: fp,
                    });
                }
                "" => {}
                _ => self.unknown_blocks += 1,
            }
        }
        let tool_only = text_len == 0 && !thinking && !tools.is_empty();
        let index = self.turns.len() as u32;
        self.turns.push(Turn {
            index,
            role: Role::Agent,
            ts,
            text_len,
            thinking,
            tool_only,
            tools,
            results: Vec::new(),
        });
    }

    fn push_conversational(&mut self, role: Role, text_len: u32, ts: Option<DateTime<Utc>>) {
        let index = self.turns.len() as u32;
        self.turns.push(Turn {
            index,
            role,
            ts,
            text_len,
            thinking: false,
            tool_only: false,
            tools: Vec::new(),
            results: Vec::new(),
        });
    }

    fn finish(self, file: &Path, opts: &ReadOptions) -> Result<Option<Session>, SkipReason> {
        if self.turns.is_empty() {
            return Ok(None);
        }
        if self.is_sidechain && !opts.include_subagents {
            return Err(SkipReason::ExcludedSubagent);
        }
        let created_at = self.created_at.ok_or(SkipReason::TimestampInvalid)?;
        let updated_at = self.updated_at.unwrap_or(created_at);
        let id = self
            .id
            .clone()
            .or_else(|| file.file_stem().map(|s| s.to_string_lossy().to_string()))
            .ok_or(SkipReason::MissingField)?;

        let tokens = if self.saw_usage {
            Some(TokenUsage {
                input: self.tokens_input,
                output: self.tokens_output,
            })
        } else {
            None
        };

        Ok(Some(Session {
            source: Source::ClaudeCode,
            id,
            created_at,
            updated_at,
            model: self.model.map(|model| {
                ModelRef::new(
                    self.provider.clone().unwrap_or_else(|| "anthropic".into()),
                    model,
                )
            }),
            profile: None,
            plan_mode: None,
            tokens,
            folder_paths: self.cwd.into_iter().collect(),
            is_subagent: self.is_sidechain,
            capabilities: SourceCapabilities {
                per_turn_timestamps: true,
                plan_mode: false,
                tool_results: true,
                token_usage: tokens.is_some(),
                subagents: self.is_sidechain,
            },
            turns: self.turns,
            quotes: self.quotes,
            format_version: None,
        }))
    }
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
        builder.ingest_line(&value.to_string());
    }

    fn builder() -> SessionBuilder {
        SessionBuilder::new(&ReadOptions::default())
    }

    #[test]
    fn parses_the_documented_shape() {
        let mut b = builder();
        ingest(
            &mut b,
            json!({"type":"user","sessionId":"s1","cwd":"/w","timestamp":"2026-11-01T10:00:00Z",
                   "message":{"role":"user","content":"hello"}}),
        );
        ingest(
            &mut b,
            json!({"type":"assistant","sessionId":"s1","timestamp":"2026-11-01T10:00:05Z",
                   "message":{"role":"assistant","model":"claude-sonnet-4-6",
                              "content":[{"type":"thinking","thinking":"plan"},
                                         {"type":"text","text":"reading"},
                                         {"type":"tool_use","id":"t1","name":"Read","input":{"file_path":"/w/a.rs"}}],
                              "usage":{"input_tokens":100,"output_tokens":20}}}),
        );
        ingest(
            &mut b,
            json!({"type":"user","sessionId":"s1","timestamp":"2026-11-01T10:00:06Z",
                   "message":{"role":"user","content":[{"type":"tool_result","tool_use_id":"t1",
                              "content":"0123456789","is_error":false}]}}),
        );

        let session = b
            .finish(Path::new("s1.jsonl"), &ReadOptions::default())
            .unwrap()
            .unwrap();
        assert_eq!(session.source, Source::ClaudeCode);
        assert_eq!(
            session.model.as_ref().unwrap().display(),
            "anthropic/claude-sonnet-4-6"
        );
        assert_eq!(session.tokens.unwrap().input, 100);
        assert_eq!(session.user_turns(), 1);
        assert_eq!(session.agent_turns(), 1);
        assert_eq!(session.tool_calls().count(), 1);
        assert_eq!(session.tool_results().count(), 1);
        assert!(session
            .tool_calls()
            .next()
            .unwrap()
            .path_fingerprint
            .is_some());
    }

    #[test]
    fn unknown_records_are_counted_not_guessed() {
        let mut b = builder();
        ingest(
            &mut b,
            json!({"type":"mystery","timestamp":"2026-11-01T10:00:00Z"}),
        );
        ingest(
            &mut b,
            json!({"type":"user","timestamp":"2026-11-01T10:00:01Z","message":{"content":"hi"}}),
        );
        assert_eq!(b.unknown_records, 1);
        let session = b
            .finish(Path::new("x.jsonl"), &ReadOptions::default())
            .unwrap()
            .unwrap();
        assert_eq!(session.user_turns(), 1);
    }

    #[test]
    fn sidechains_are_excluded_by_default() {
        let mut b = builder();
        ingest(
            &mut b,
            json!({"type":"user","timestamp":"2026-11-01T10:00:00Z","isSidechain":true,
                   "message":{"content":"sub"}}),
        );
        assert_eq!(
            b.finish(Path::new("y.jsonl"), &ReadOptions::default())
                .unwrap_err(),
            SkipReason::ExcludedSubagent
        );
    }
}
