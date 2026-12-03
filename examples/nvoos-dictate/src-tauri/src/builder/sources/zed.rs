// SPDX-License-Identifier: LicenseRef-Proprietary
//! Zed thread-store adapter.
//!
//! Verified layout (2026-12-03, Zed thread format `0.3.0`):
//!
//! - `%LOCALAPPDATA%\Zed\threads\threads.db` — SQLite.
//! - `threads(id, summary, updated_at, data_type, data, parent_id,
//!   folder_paths, folder_paths_order, created_at)`.
//! - `data` is a Zstandard frame containing a JSON object whose `messages`
//!   array holds externally tagged enums: `{"User": …}` / `{"Agent": …}`.
//! - Agent messages carry `content[]` (`Text`, `Thinking`, `ToolUse`,
//!   `Mention`) **and** `tool_results`, a map keyed by tool-use id whose values
//!   are `{tool_use_id, tool_name, is_error, content, output}`.
//! - `Compaction` messages carry a generated handoff `Summary`. They are
//!   recorded but excluded from conversational ratios.
//! - No per-message timestamps. `profile` is `write`/`ask`, not plan mode.
//! - `version` is per thread (observed `0.3.0`), so it belongs in the
//!   fingerprint.

use super::{
    char_len, path_fingerprint, token_usage_from, ReadOptions, SourceAdapter, SourceProbe,
};
use crate::builder::contract::{path_hash, schema_fingerprint};
use crate::builder::error::BuilderError;
use crate::builder::model::{
    ModelRef, Role, Session, SkipReason, Source, SourceCapabilities, SourceRead, ToolCall,
    ToolResult, Turn,
};
use crate::builder::redact::redact_capped;
use chrono::{DateTime, Utc};
use rusqlite::{Connection, OpenFlags};
use serde_json::Value;
use std::io::Read;
use std::path::{Path, PathBuf};

/// Cap for shape-discovery samples during a probe (small rows only).
const PROBE_SAMPLE_BYTES: usize = 8 * 1024 * 1024;
/// How many small rows a probe inspects for keys and variants.
const PROBE_SAMPLE_ROWS: usize = 12;

pub struct ZedAdapter;

impl SourceAdapter for ZedAdapter {
    fn kind(&self) -> Source {
        Source::Zed
    }

    fn discover(&self) -> Vec<PathBuf> {
        let mut bases: Vec<PathBuf> = Vec::new();
        for base in [dirs::data_local_dir(), dirs::data_dir()]
            .into_iter()
            .flatten()
        {
            bases.push(base);
        }
        let mut out: Vec<PathBuf> = Vec::new();
        for base in bases {
            for vendor in ["Zed", "zed"] {
                let candidate = base.join(vendor).join("threads").join("threads.db");
                if !out.contains(&candidate) {
                    out.push(candidate);
                }
            }
        }
        out
    }

    fn probe(&self, path: &Path) -> Result<SourceProbe, BuilderError> {
        probe_impl(path)
    }

    /// `COUNT(*)` only. A full probe of this store reads and parses several
    /// large threads (seconds of I/O, and multiples of that in a debug build),
    /// which the source list does not need.
    fn count(&self, path: &Path) -> Result<u64, BuilderError> {
        let conn = open_read_only(path)?;
        require_columns(&conn)?;
        let count: i64 = conn.query_row(
            "SELECT COUNT(*) FROM threads WHERE data_type = 'zstd'",
            [],
            |row| row.get(0),
        )?;
        Ok(count.max(0) as u64)
    }

    fn read(&self, path: &Path, opts: &ReadOptions) -> Result<SourceRead, BuilderError> {
        read_impl(path, opts)
    }
}

fn open_read_only(path: &Path) -> Result<Connection, BuilderError> {
    if !path.exists() {
        return Err(BuilderError::NoStore { kind: Source::Zed });
    }
    let conn = Connection::open_with_flags(path, OpenFlags::SQLITE_OPEN_READ_ONLY)?;
    Ok(conn)
}

fn columns(conn: &Connection) -> Result<Vec<String>, BuilderError> {
    let mut stmt = conn.prepare("PRAGMA table_info(threads)")?;
    let rows = stmt.query_map([], |row| row.get::<_, String>(1))?;
    Ok(rows.collect::<Result<Vec<_>, _>>()?)
}

fn require_columns(conn: &Connection) -> Result<Vec<String>, BuilderError> {
    let table: i64 = conn.query_row(
        "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'threads'",
        [],
        |row| row.get(0),
    )?;
    if table == 0 {
        return Err(BuilderError::UnsupportedSchema {
            kind: Source::Zed,
            detail: "table `threads` is missing".into(),
        });
    }
    let cols = columns(conn)?;
    for required in ["id", "data", "data_type", "created_at", "updated_at"] {
        if !cols.iter().any(|c| c == required) {
            return Err(BuilderError::UnsupportedSchema {
                kind: Source::Zed,
                detail: format!("column `{required}` is missing"),
            });
        }
    }
    Ok(cols)
}

/// Decompress a Zstandard frame into a buffer capped at `cap` bytes.
fn decompress_capped(bytes: &[u8], cap: usize) -> Result<Vec<u8>, DecodeError> {
    let decoder =
        zstd::stream::read::Decoder::new(bytes).map_err(|e| DecodeError::Zstd(e.to_string()))?;
    let mut limited = decoder.take(cap as u64 + 1);
    let mut out = Vec::new();
    limited
        .read_to_end(&mut out)
        .map_err(|e| DecodeError::Zstd(e.to_string()))?;
    if out.len() > cap {
        return Err(DecodeError::TooLarge);
    }
    Ok(out)
}

#[derive(Debug)]
enum DecodeError {
    Zstd(String),
    TooLarge,
}

fn parse_ts(value: &str) -> Option<DateTime<Utc>> {
    DateTime::parse_from_rfc3339(value)
        .ok()
        .map(|dt| dt.with_timezone(&Utc))
}

fn probe_impl(path: &Path) -> Result<SourceProbe, BuilderError> {
    let conn = open_read_only(path)?;
    let cols = require_columns(&conn)?;

    let (records, min_blob, max_blob, min_created, max_created): (
        i64,
        Option<i64>,
        Option<i64>,
        Option<String>,
        Option<String>,
    ) = conn.query_row(
        "SELECT COUNT(*), MIN(length(data)), MAX(length(data)), \
         MIN(created_at), MAX(created_at) FROM threads",
        [],
        |row| {
            Ok((
                row.get(0)?,
                row.get(1)?,
                row.get(2)?,
                row.get(3)?,
                row.get(4)?,
            ))
        },
    )?;

    let mut data_types: Vec<(String, i64)> = Vec::new();
    {
        let mut stmt =
            conn.prepare("SELECT data_type, COUNT(*) FROM threads GROUP BY data_type")?;
        let rows = stmt.query_map([], |row| {
            Ok((row.get::<_, String>(0)?, row.get::<_, i64>(1)?))
        })?;
        for row in rows {
            data_types.push(row?);
        }
    }

    let mut shape: Vec<String> = cols.clone();
    let mut format_versions: Vec<String> = Vec::new();
    let mut message_variants: std::collections::BTreeMap<String, u64> = Default::default();
    let mut content_variants: std::collections::BTreeMap<String, u64> = Default::default();
    let mut saw_results = false;
    let mut saw_tokens = false;
    let mut saw_subagent = false;
    let mut sampled = 0u64;

    {
        // Sample two size buckets: the smallest rows (cheap shape discovery)
        // and the median bucket (where tool-using threads actually live).
        // Sampling only the smallest rows systematically misses tool results.
        let per_bucket = (PROBE_SAMPLE_ROWS / 2).max(1) as i64;
        let mid = (records / 2).max(0);
        for offset in [0i64, mid] {
            let mut stmt = conn.prepare(
                "SELECT data FROM threads WHERE data_type = 'zstd' \
                 ORDER BY length(data) ASC LIMIT ?1 OFFSET ?2",
            )?;
            let mut rows = stmt.query([per_bucket, offset])?;
            while let Some(row) = rows.next()? {
                let blob: Vec<u8> = row.get(0)?;
                let Ok(raw) = decompress_capped(&blob, PROBE_SAMPLE_BYTES) else {
                    continue;
                };
                let Ok(value) = serde_json::from_slice::<Value>(&raw) else {
                    continue;
                };
                sampled += 1;
                if let Some(obj) = value.as_object() {
                    for key in obj.keys() {
                        if !shape.iter().any(|k| k == key) {
                            shape.push(key.clone());
                        }
                    }
                }
                if let Some(version) = value.get("version").and_then(Value::as_str) {
                    if !format_versions.iter().any(|v| v == version) {
                        format_versions.push(version.to_string());
                    }
                }
                if value.get("subagent_context").is_some_and(|v| !v.is_null()) {
                    saw_subagent = true;
                }
                if token_usage_from(value.get("cumulative_token_usage")).is_some() {
                    saw_tokens = true;
                }
                for message in value
                    .get("messages")
                    .and_then(Value::as_array)
                    .into_iter()
                    .flatten()
                {
                    let Some(obj) = message.as_object() else {
                        continue;
                    };
                    let Some(kind) = obj.keys().next() else {
                        continue;
                    };
                    *message_variants.entry(kind.clone()).or_insert(0) += 1;
                    let Some(body) = obj.get(kind) else { continue };
                    if body
                        .get("tool_results")
                        .is_some_and(|v| v.as_object().is_some_and(|m| !m.is_empty()))
                    {
                        saw_results = true;
                    }
                    for block in body
                        .get("content")
                        .and_then(Value::as_array)
                        .into_iter()
                        .flatten()
                    {
                        if let Some(block_obj) = block.as_object() {
                            if let Some(content_kind) = block_obj.keys().next() {
                                *content_variants.entry(content_kind.clone()).or_insert(0) += 1;
                            }
                        }
                    }
                }
            }
        }
    }

    shape.sort();
    shape.dedup();
    format_versions.sort();

    let fingerprint = schema_fingerprint(Source::Zed, &shape, &format_versions);
    let date_range = match (
        min_created.as_deref().and_then(parse_ts),
        max_created.as_deref().and_then(parse_ts),
    ) {
        (Some(a), Some(b)) => Some((a, b)),
        _ => None,
    };

    let capabilities = SourceCapabilities {
        per_turn_timestamps: false,
        plan_mode: false,
        tool_results: saw_results,
        token_usage: saw_tokens,
        subagents: cols.iter().any(|c| c == "parent_id") || saw_subagent,
    };

    let mut details = Vec::new();
    details.push(("rows".into(), records.to_string()));
    details.push((
        "data_type".into(),
        data_types
            .iter()
            .map(|(k, v)| format!("{k}={v}"))
            .collect::<Vec<_>>()
            .join(" "),
    ));
    details.push((
        "blob_bytes".into(),
        format!(
            "min {} · max {}",
            min_blob.unwrap_or(0),
            max_blob.unwrap_or(0)
        ),
    ));
    if let Some((a, b)) = date_range {
        details.push((
            "date_range".into(),
            format!("{} → {}", a.to_rfc3339(), b.to_rfc3339()),
        ));
    }
    details.push(("message_variants".into(), render_counts(&message_variants)));
    details.push(("content_variants".into(), render_counts(&content_variants)));
    if !format_versions.is_empty() {
        details.push(("format_versions".into(), format_versions.join(" ")));
    }

    Ok(SourceProbe {
        kind: Source::Zed,
        path: path.to_path_buf(),
        schema_fingerprint: fingerprint,
        records: records.max(0) as u64,
        sampled,
        date_range,
        capabilities,
        shape,
        format_versions,
        details,
    })
}

fn render_counts(map: &std::collections::BTreeMap<String, u64>) -> String {
    if map.is_empty() {
        return "(none)".into();
    }
    map.iter()
        .map(|(k, v)| format!("{k}={v}"))
        .collect::<Vec<_>>()
        .join(" ")
}

fn read_impl(path: &Path, opts: &ReadOptions) -> Result<SourceRead, BuilderError> {
    let conn = open_read_only(path)?;
    let _ = require_columns(&conn)?;

    let since_string = opts.since.map(|s| s.to_rfc3339());
    let mut sql = String::from(
        "SELECT id, data, created_at, updated_at, parent_id, folder_paths \
         FROM threads WHERE data_type = 'zstd'",
    );
    if since_string.is_some() {
        sql.push_str(" AND created_at >= ?1");
    }
    sql.push_str(" ORDER BY created_at ASC");

    let mut read = SourceRead::default();
    let mut total_bytes: u64 = 0;
    let mut stmt = conn.prepare(&sql)?;
    let mut rows = match since_string.as_deref() {
        Some(since) => stmt.query([since])?,
        None => stmt.query([])?,
    };

    let project = opts.project.as_ref().map(|p| p.to_ascii_lowercase());

    while let Some(row) = rows.next()? {
        if opts.is_cancelled() {
            return Err(BuilderError::Cancelled);
        }
        read.records_seen += 1;
        let id: String = row.get(0)?;
        let blob: Vec<u8> = row.get(1)?;
        let created_raw: Option<String> = row.get(2)?;
        let updated_raw: Option<String> = row.get(3)?;
        let parent_id: Option<String> = row.get(4)?;
        let folder_paths_raw: Option<String> = row.get(5)?;

        let Some(created_at) = created_raw.as_deref().and_then(parse_ts) else {
            read.record_skip(SkipReason::TimestampInvalid);
            continue;
        };
        let updated_at = updated_raw
            .as_deref()
            .and_then(parse_ts)
            .unwrap_or(created_at);

        let raw = match decompress_capped(&blob, opts.max_record_bytes) {
            Ok(raw) => raw,
            Err(DecodeError::TooLarge) => {
                read.record_skip(SkipReason::TooLarge);
                continue;
            }
            Err(DecodeError::Zstd(message)) => {
                tracing::debug!("zed: zstd decode failed: {message}");
                read.record_skip(SkipReason::CorruptRecord);
                continue;
            }
        };
        total_bytes = total_bytes.saturating_add(raw.len() as u64);
        if total_bytes > opts.max_total_bytes {
            read.record_skip(SkipReason::TooLarge);
            break;
        }

        let value: Value = match serde_json::from_slice(&raw) {
            Ok(value) => value,
            Err(_) => {
                read.record_skip(SkipReason::CorruptRecord);
                continue;
            }
        };

        let parsed = parse_messages(&value, opts.include_quotes, opts.max_quotes);
        for _ in 0..parsed.unknown_message_variants {
            read.record_skip(SkipReason::UnsupportedVariant);
        }

        let folder_paths: Vec<String> = folder_paths_raw
            .as_deref()
            .map(|raw| {
                raw.split(['\n', ';'])
                    .map(str::trim)
                    .filter(|p| !p.is_empty())
                    .map(str::to_string)
                    .collect()
            })
            .unwrap_or_default();

        if let Some(project) = project.as_deref() {
            let matches = folder_paths
                .iter()
                .any(|p| p.to_ascii_lowercase().contains(project));
            if !matches {
                continue;
            }
        }

        let is_subagent =
            parent_id.is_some() || value.get("subagent_context").is_some_and(|v| !v.is_null());
        if is_subagent && !opts.include_subagents {
            read.record_skip(SkipReason::ExcludedSubagent);
            continue;
        }

        let tokens = token_usage_from(value.get("cumulative_token_usage"));
        let has_results = parsed.turns.iter().any(|t| !t.results.is_empty());

        let session = Session {
            source: Source::Zed,
            id,
            created_at,
            updated_at,
            model: parse_model(&value),
            profile: value
                .get("profile")
                .and_then(Value::as_str)
                .map(str::to_string),
            plan_mode: None,
            tokens,
            folder_paths,
            is_subagent,
            capabilities: SourceCapabilities {
                per_turn_timestamps: false,
                plan_mode: false,
                // The field exists on every agent message; a session with no
                // tool calls counts as covered because nothing is missing.
                tool_results: has_results || parsed.turns.iter().all(|t| t.tools.is_empty()),
                token_usage: tokens.is_some(),
                subagents: true,
            },
            turns: parsed.turns,
            quotes: parsed.quotes,
            format_version: value
                .get("version")
                .and_then(Value::as_str)
                .map(str::to_string),
        };
        read.sessions.push(session);
    }

    Ok(read)
}

fn parse_model(value: &Value) -> Option<ModelRef> {
    let model = value.get("model")?.as_object()?;
    let provider = model.get("provider")?.as_str()?.to_string();
    let name = model.get("model")?.as_str()?.to_string();
    Some(ModelRef::new(provider, name))
}

struct ParsedMessages {
    turns: Vec<Turn>,
    quotes: Vec<String>,
    unknown_message_variants: u64,
}

fn parse_messages(value: &Value, want_quotes: bool, max_quotes: usize) -> ParsedMessages {
    let mut turns = Vec::new();
    let mut quotes = Vec::new();
    let mut unknown_message_variants = 0u64;

    for message in value
        .get("messages")
        .and_then(Value::as_array)
        .into_iter()
        .flatten()
    {
        let Some(obj) = message.as_object() else {
            unknown_message_variants += 1;
            continue;
        };
        let Some((kind, body)) = obj.iter().next() else {
            unknown_message_variants += 1;
            continue;
        };

        let role = match kind.as_str() {
            "User" => Role::User,
            "Agent" => Role::Agent,
            "Compaction" => {
                // A compaction message carries a generated handoff summary, not
                // a model turn. Record its length but keep it out of the
                // conversational ratios.
                let text_len = body
                    .get("Summary")
                    .and_then(Value::as_str)
                    .map(char_len)
                    .unwrap_or(0);
                let index = turns.len() as u32;
                turns.push(Turn {
                    index,
                    role: Role::Agent,
                    ts: None,
                    text_len,
                    thinking: false,
                    tool_only: true,
                    tools: Vec::new(),
                    results: Vec::new(),
                });
                continue;
            }
            _ => {
                unknown_message_variants += 1;
                continue;
            }
        };

        let mut text_len = 0u32;
        let mut thinking = false;
        let mut tools = Vec::new();

        for block in body
            .get("content")
            .and_then(Value::as_array)
            .into_iter()
            .flatten()
        {
            let Some(block_obj) = block.as_object() else {
                continue;
            };
            let Some((content_kind, payload)) = block_obj.iter().next() else {
                continue;
            };
            match content_kind.as_str() {
                "Text" => {
                    if let Some(text) = payload.as_str() {
                        text_len = text_len.saturating_add(char_len(text));
                        if want_quotes
                            && role == Role::User
                            && quotes.len() < max_quotes
                            && !text.trim().is_empty()
                        {
                            quotes.push(redact_capped(text, 200));
                        }
                    }
                }
                "Thinking" => thinking = true,
                "ToolUse" => {
                    let name = payload
                        .get("name")
                        .and_then(Value::as_str)
                        .unwrap_or("unknown")
                        .to_string();
                    let input = payload.get("input").filter(|v| !v.is_null());
                    let input_bytes = input
                        .and_then(|v| serde_json::to_string(v).ok())
                        .map(|s| s.len() as u64)
                        .unwrap_or(0);
                    tools.push(ToolCall {
                        name,
                        input_bytes,
                        input_summary: summarise_input(input),
                        path_fingerprint: input.and_then(extract_path_fingerprint),
                    });
                }
                // Mentions and unknown variants carry no metric signal.
                _ => {}
            }
        }

        let results = if role == Role::Agent {
            parse_tool_results(body)
        } else {
            Vec::new()
        };

        let tool_only = role == Role::Agent
            && text_len == 0
            && !thinking
            && (!tools.is_empty() || !results.is_empty());

        let index = turns.len() as u32;
        turns.push(Turn {
            index,
            role,
            ts: None,
            text_len,
            thinking,
            tool_only,
            tools,
            results,
        });
    }

    ParsedMessages {
        turns,
        quotes,
        unknown_message_variants,
    }
}

fn parse_tool_results(body: &Value) -> Vec<ToolResult> {
    let Some(map) = body.get("tool_results").and_then(Value::as_object) else {
        return Vec::new();
    };
    let mut out = Vec::with_capacity(map.len());
    for (id, result) in map {
        let name = result
            .get("tool_name")
            .and_then(Value::as_str)
            .unwrap_or("unknown")
            .to_string();
        let is_error = result
            .get("is_error")
            .and_then(Value::as_bool)
            .unwrap_or(false);
        let output_bytes = ["output", "content"]
            .iter()
            .find_map(|key| {
                result
                    .get(*key)
                    .filter(|v| !v.is_null())
                    .and_then(|v| serde_json::to_string(v).ok())
                    .map(|s| s.len() as u64)
            })
            .unwrap_or(0);
        out.push(ToolResult {
            tool_use_id: Some(id.clone()),
            name,
            is_error,
            output_bytes,
        });
    }
    out
}

/// Summarise the first allowlisted field of a tool input. Redacted and capped.
fn summarise_input(input: Option<&Value>) -> Option<String> {
    let obj = input?.as_object()?;
    for key in [
        "path",
        "file_path",
        "command",
        "cmd",
        "pattern",
        "query",
        "url",
    ] {
        let Some(value) = obj.get(key) else { continue };
        let text = match value {
            Value::String(s) => s.clone(),
            other => other.to_string(),
        };
        if !text.is_empty() {
            return Some(redact_capped(&text, 200));
        }
    }
    None
}

/// Fingerprint a path exposed by an allowlisted input field.
fn extract_path_fingerprint(input: &Value) -> Option<String> {
    let obj = input.as_object()?;
    let path = obj
        .get("path")
        .or_else(|| obj.get("file_path"))
        .and_then(Value::as_str)?;
    Some(path_fingerprint(path))
}

/// Path hash for the report header (never the path itself).
pub fn store_path_hash(path: &Path) -> String {
    path_hash(path)
}

#[cfg(test)]
mod tests {
    use super::*;
    use serde_json::json;

    #[test]
    fn parses_a_minimal_user_agent_thread() {
        let value = json!({
            "title": "t",
            "messages": [
                {"User": {"id": "u1", "content": [{"Text": "hello"}]}},
                {"Agent": {"content": [{"Text": "hi"}], "tool_results": {}, "reasoning_details": null}}
            ],
            "model": {"provider": "deepseek", "model": "deepseek-v4-pro"},
            "profile": "write",
            "subagent_context": null,
            "cumulative_token_usage": {"input_tokens": 10, "output_tokens": 2},
            "version": "0.3.0"
        });
        let parsed = parse_messages(&value, false, 0);
        assert_eq!(parsed.turns.len(), 2);
        assert_eq!(parsed.turns[0].role, Role::User);
        assert_eq!(parsed.turns[0].text_len, 5);
        assert_eq!(parsed.turns[1].role, Role::Agent);
        assert!(!parsed.turns[1].tool_only);
        assert_eq!(
            parse_model(&value).unwrap().display(),
            "deepseek/deepseek-v4-pro"
        );
        assert_eq!(
            token_usage_from(value.get("cumulative_token_usage"))
                .unwrap()
                .input,
            10
        );
    }

    #[test]
    fn tool_use_and_results_are_normalized() {
        let value = json!({
            "messages": [
                {"Agent": {
                    "content": [
                        {"Thinking": {"text": "plan", "signature": null}},
                        {"ToolUse": {"id": "call_1", "name": "read_file", "input": {"path": "F:\\p\\a.rs"}}}
                    ],
                    "tool_results": {
                        "call_1": {"tool_use_id": "call_1", "tool_name": "read_file",
                                   "is_error": false, "content": [{"Text": "0123456789"}], "output": null}
                    }
                }}
            ]
        });
        let parsed = parse_messages(&value, false, 0);
        let turn = &parsed.turns[0];
        assert!(turn.thinking);
        assert!(!turn.tool_only, "thinking makes it conversational");
        assert_eq!(turn.tools.len(), 1);
        assert_eq!(turn.tools[0].name, "read_file");
        assert!(turn.tools[0].path_fingerprint.is_some());
        assert_eq!(turn.results.len(), 1);
        assert!(!turn.results[0].is_error);
    }

    #[test]
    fn tool_only_turn_is_flagged() {
        let value = json!({
            "messages": [
                {"Agent": {"content": [{"ToolUse": {"id": "c", "name": "terminal", "input": {"command": "ls"}}}],
                           "tool_results": {"c": {"tool_name": "terminal", "is_error": true, "output": "boom"}}}}
            ]
        });
        let parsed = parse_messages(&value, false, 0);
        assert!(parsed.turns[0].tool_only);
        assert!(parsed.turns[0].results[0].is_error);
        assert!(parsed.turns[0].tools[0].input_summary.is_some());
    }

    #[test]
    fn unknown_message_variants_are_counted_not_guessed() {
        let value = json!({"messages": [{"System": {}}, {"User": {"content": []}}]});
        let parsed = parse_messages(&value, false, 0);
        assert_eq!(parsed.unknown_message_variants, 1);
        assert_eq!(parsed.turns.len(), 1);
    }

    #[test]
    fn compaction_messages_are_recorded_but_not_conversational() {
        let value = json!({"messages": [
            {"Compaction": {"Summary": "handoff text"}},
            {"User": {"content": [{"Text": "next"}]}}
        ]});
        let parsed = parse_messages(&value, false, 0);
        assert_eq!(parsed.unknown_message_variants, 0);
        assert_eq!(parsed.turns.len(), 2);
        assert!(parsed.turns[0].tool_only);
        assert_eq!(parsed.turns[0].text_len, 12);
        assert_eq!(parsed.turns[1].role, Role::User);
    }

    #[test]
    fn decompression_cap_is_enforced() {
        let payload = vec![b'a'; 4096];
        let compressed = zstd::encode_all(payload.as_slice(), 3).unwrap();
        assert!(matches!(
            decompress_capped(&compressed, 1024),
            Err(DecodeError::TooLarge)
        ));
        assert_eq!(decompress_capped(&compressed, 8192).unwrap().len(), 4096);
    }
}
