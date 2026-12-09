// SPDX-License-Identifier: LicenseRef-Proprietary
//! Source adapters: one trait, one normalized output.
//!
//! Each adapter owns its own discovery, probing, and parsing. The metric
//! engine never knows which source it is reading, and a metric may only depend
//! on a capability the probe confirmed.

pub mod claude_code;
pub mod codex;
pub mod zed;

use crate::builder::error::BuilderError;
use crate::builder::model::{Source, SourceCapabilities, SourceRead, TokenUsage};
use chrono::{DateTime, Utc};
use std::path::{Path, PathBuf};

/// Bounds applied to every read. Exceeding a bound is a typed skip, not a
/// crash, and never a partial object treated as success.
#[derive(Debug, Clone)]
pub struct ReadOptions {
    /// Only records created at or after this instant.
    pub since: Option<DateTime<Utc>>,
    /// Case-insensitive substring match against a session's project/workspace
    /// paths. `None` includes every project.
    pub project: Option<String>,
    /// Include child/subagent sessions in the returned set.
    pub include_subagents: bool,
    /// Collect a small, redacted set of user-authored excerpts.
    pub include_quotes: bool,
    /// Maximum excerpts kept per source.
    pub max_quotes: usize,
    /// Decompressed bytes allowed for a single record.
    pub max_record_bytes: usize,
    /// Total decompressed bytes allowed for the whole run.
    pub max_total_bytes: u64,
    /// Cooperative cancellation, shared with the caller. Adapters check this
    /// between records so a long read can stop without producing a partial
    /// result. `None` means "never cancelled" (the CLI path).
    pub cancel: Option<std::sync::Arc<std::sync::atomic::AtomicBool>>,
}

impl ReadOptions {
    /// True when the caller has asked the run to stop.
    pub fn is_cancelled(&self) -> bool {
        self.cancel
            .as_ref()
            .is_some_and(|flag| flag.load(std::sync::atomic::Ordering::Relaxed))
    }
}

impl Default for ReadOptions {
    fn default() -> Self {
        Self {
            since: None,
            project: None,
            include_subagents: false,
            include_quotes: false,
            max_quotes: 20,
            max_record_bytes: 64 * 1024 * 1024,
            max_total_bytes: 4 * 1024 * 1024 * 1024,
            cancel: None,
        }
    }
}

/// What a probe learned about a store, without any transcript content.
#[derive(Debug, Clone)]
pub struct SourceProbe {
    pub kind: Source,
    pub path: PathBuf,
    pub schema_fingerprint: String,
    /// Records present in the store (before filters).
    pub records: u64,
    /// Records sampled for shape discovery.
    pub sampled: u64,
    pub date_range: Option<(DateTime<Utc>, DateTime<Utc>)>,
    pub capabilities: SourceCapabilities,
    /// Ordered shape (column names, or observed JSON key paths).
    pub shape: Vec<String>,
    /// Format versions recorded by the store, if any.
    pub format_versions: Vec<String>,
    /// Printable detail lines. Values are counts, sizes, and names only.
    pub details: Vec<(String, String)>,
}

/// One adapter per source.
pub trait SourceAdapter {
    fn kind(&self) -> Source;

    /// Candidate store paths, most specific first. The last candidate may not
    /// exist; callers report `NoStore` when none does.
    fn discover(&self) -> Vec<PathBuf>;

    fn probe(&self, path: &Path) -> Result<SourceProbe, BuilderError>;

    /// Cheap record count for the source list.
    ///
    /// The default is a full probe. Adapters override it when a probe is
    /// expensive: the Zed store is ~1.3 GB and a shape probe there samples
    /// and parses multiple large threads, which is far more work than the
    /// panel needs to display a source row.
    fn count(&self, path: &Path) -> Result<u64, BuilderError> {
        Ok(self.probe(path)?.records)
    }

    fn read(&self, path: &Path, opts: &ReadOptions) -> Result<SourceRead, BuilderError>;
}

/// Construct the adapter for a source.
pub fn adapter(kind: Source) -> Box<dyn SourceAdapter> {
    match kind {
        Source::Zed => Box::new(zed::ZedAdapter),
        Source::Codex => Box::new(codex::CodexAdapter),
        Source::ClaudeCode => Box::new(claude_code::ClaudeCodeAdapter),
    }
}

/// Total token usage from a `{input_tokens, output_tokens}` object, if present
/// and non-zero.
pub(crate) fn token_usage_from(value: Option<&serde_json::Value>) -> Option<TokenUsage> {
    let obj = value?.as_object()?;
    let input = obj
        .get("input_tokens")
        .and_then(serde_json::Value::as_u64)
        .unwrap_or(0);
    let output = obj
        .get("output_tokens")
        .and_then(serde_json::Value::as_u64)
        .unwrap_or(0);
    let usage = TokenUsage { input, output };
    if usage.is_zero() {
        None
    } else {
        Some(usage)
    }
}

/// Truncated, case-normalised fingerprint of a path. Windows paths are
/// case-insensitive; POSIX paths are not.
pub(crate) fn path_fingerprint(path: &str) -> String {
    let normalised = path.replace('\\', "/");
    let normalised = if cfg!(windows) {
        normalised.to_ascii_lowercase()
    } else {
        normalised
    };
    let full = crate::builder::contract::fingerprint(&["path", &normalised]);
    full.trim_start_matches("sha256:")
        .chars()
        .take(16)
        .collect()
}

/// Count characters without allocating the whole string length in bytes.
pub(crate) fn char_len(text: &str) -> u32 {
    text.chars().count().min(u32::MAX as usize) as u32
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn token_usage_ignores_empty_objects() {
        let empty = serde_json::json!({});
        assert!(token_usage_from(Some(&empty)).is_none());

        let zero = serde_json::json!({"input_tokens": 0, "output_tokens": 0});
        assert!(token_usage_from(Some(&zero)).is_none());

        let real = serde_json::json!({"input_tokens": 12, "output_tokens": 3});
        let usage = token_usage_from(Some(&real)).unwrap();
        assert_eq!(usage.input, 12);
        assert_eq!(usage.output, 3);
    }

    #[test]
    fn path_fingerprints_are_stable_and_short() {
        let a = path_fingerprint("/tmp/a/b.rs");
        let b = path_fingerprint("/tmp/a\\b.rs");
        assert_eq!(a.len(), 16);
        assert_eq!(a, b);
        assert_ne!(a, path_fingerprint("/tmp/a/c.rs"));
    }
}
