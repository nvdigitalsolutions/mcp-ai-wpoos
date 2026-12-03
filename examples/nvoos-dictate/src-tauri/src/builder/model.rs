// SPDX-License-Identifier: LicenseRef-Proprietary
//! Normalized session model shared by every source adapter.
//!
//! The model is deliberately content-free: message text is represented by its
//! length, tool inputs by byte counts and (at most) a redacted, capped summary.
//! That makes it hard to leak transcript content into an artifact by accident.

use chrono::{DateTime, Utc};
use serde::{Deserialize, Serialize};

/// Where a session came from. A source is a *store*, never a model provider.
#[derive(Debug, Clone, Copy, PartialEq, Eq, PartialOrd, Ord, Hash, Serialize, Deserialize)]
#[serde(rename_all = "snake_case")]
pub enum Source {
    Zed,
    Codex,
    ClaudeCode,
}

impl Source {
    /// Every source the builder knows how to probe, in report order.
    pub fn all() -> [Source; 3] {
        [Source::Zed, Source::Codex, Source::ClaudeCode]
    }

    /// Stable contract key (`stats.json` uses this spelling).
    pub fn as_str(self) -> &'static str {
        match self {
            Source::Zed => "zed",
            Source::Codex => "codex",
            Source::ClaudeCode => "claude_code",
        }
    }

    /// Human label used in the Markdown and HTML reports.
    pub fn display_name(self) -> &'static str {
        match self {
            Source::Zed => "Zed",
            Source::Codex => "Codex CLI",
            Source::ClaudeCode => "Claude Code",
        }
    }

    /// Parse a CLI value. Accepts the contract spelling plus common aliases.
    pub fn parse(value: &str) -> Option<Source> {
        match value.trim().to_ascii_lowercase().as_str() {
            "zed" => Some(Source::Zed),
            "codex" | "codex_cli" | "codex-cli" => Some(Source::Codex),
            "claude" | "claude_code" | "claude-code" | "claudecode" => Some(Source::ClaudeCode),
            _ => None,
        }
    }
}

impl std::fmt::Display for Source {
    fn fmt(&self, f: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        f.write_str(self.display_name())
    }
}

/// Speaker for one normalized turn.
#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "lowercase")]
pub enum Role {
    User,
    Agent,
}

/// What a source actually exposes. Populated from the probe, not from
/// documentation, so a metric can be suppressed instead of defaulted.
#[derive(Debug, Clone, Copy, Default, PartialEq, Eq, Serialize, Deserialize)]
pub struct SourceCapabilities {
    pub per_turn_timestamps: bool,
    pub plan_mode: bool,
    pub tool_results: bool,
    pub token_usage: bool,
    pub subagents: bool,
}

/// A capability a metric depends on.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Capability {
    PerTurnTimestamps,
    PlanMode,
    ToolResults,
    TokenUsage,
    Subagents,
}

impl Capability {
    /// Does this capability set satisfy the requirement?
    pub fn satisfied_by(self, caps: &SourceCapabilities) -> bool {
        match self {
            Capability::PerTurnTimestamps => caps.per_turn_timestamps,
            Capability::PlanMode => caps.plan_mode,
            Capability::ToolResults => caps.tool_results,
            Capability::TokenUsage => caps.token_usage,
            Capability::Subagents => caps.subagents,
        }
    }

    /// Machine-readable reason recorded when the capability is missing.
    pub fn missing_reason(self) -> &'static str {
        match self {
            Capability::PerTurnTimestamps => "timestamps_unavailable",
            Capability::PlanMode => "plan_mode_unavailable",
            Capability::ToolResults => "tool_results_unavailable",
            Capability::TokenUsage => "token_usage_unavailable",
            Capability::Subagents => "subagents_unavailable",
        }
    }
}

/// Provider-neutral model identity.
#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct ModelRef {
    pub provider: String,
    pub model: String,
}

impl ModelRef {
    pub fn new(provider: impl Into<String>, model: impl Into<String>) -> Self {
        Self {
            provider: provider.into(),
            model: model.into(),
        }
    }

    /// `provider/model`, the spelling used in every artifact.
    pub fn display(&self) -> String {
        format!("{}/{}", self.provider, self.model)
    }
}

/// Cumulative token usage for a session. Never a per-request time series.
#[derive(Debug, Clone, Copy, Default, PartialEq, Eq, Serialize, Deserialize)]
pub struct TokenUsage {
    pub input: u64,
    pub output: u64,
}

impl TokenUsage {
    pub fn is_zero(&self) -> bool {
        self.input == 0 && self.output == 0
    }
}

/// One tool invocation.
#[derive(Debug, Clone, PartialEq, Eq)]
pub struct ToolCall {
    pub name: String,
    pub input_bytes: u64,
    /// Redacted, capped, allowlisted-field summary. Never serialised into an
    /// artifact; used only for data-quality accounting and future excerpts.
    pub input_summary: Option<String>,
    /// SHA-256 (truncated) of the normalised path when the input exposes one.
    /// Identity without disclosure: distinct-file metrics work, paths do not.
    pub path_fingerprint: Option<String>,
}

/// The outcome of a tool invocation, when the source reports one.
#[derive(Debug, Clone, PartialEq, Eq)]
pub struct ToolResult {
    pub tool_use_id: Option<String>,
    pub name: String,
    pub is_error: bool,
    pub output_bytes: u64,
}

/// One normalized turn. A turn may carry several tool calls (Zed packs them
/// into one agent message); `tool_only` marks a turn that exists only because
/// of a tool interaction, so conversational ratios stay comparable.
#[derive(Debug, Clone, PartialEq, Eq)]
pub struct Turn {
    pub index: u32,
    pub role: Role,
    pub ts: Option<DateTime<Utc>>,
    pub text_len: u32,
    pub thinking: bool,
    pub tool_only: bool,
    pub tools: Vec<ToolCall>,
    pub results: Vec<ToolResult>,
}

impl Turn {
    /// A conversational turn (text or thinking), not a bare tool record.
    pub fn is_conversational(&self) -> bool {
        !self.tool_only
    }
}

/// One analyzed session.
#[derive(Debug, Clone)]
pub struct Session {
    pub source: Source,
    pub id: String,
    pub created_at: DateTime<Utc>,
    pub updated_at: DateTime<Utc>,
    pub model: Option<ModelRef>,
    /// Source-specific profile value. Zed: `write` | `ask`. Never "plan mode".
    pub profile: Option<String>,
    /// True/false only where the source exposes a plan or approval mode.
    pub plan_mode: Option<bool>,
    pub tokens: Option<TokenUsage>,
    pub folder_paths: Vec<String>,
    pub is_subagent: bool,
    pub capabilities: SourceCapabilities,
    pub turns: Vec<Turn>,
    /// Opt-in user-authored excerpts. Empty unless `--include-quotes` was
    /// passed; each item is redacted and capped at extraction.
    pub quotes: Vec<String>,
    /// Source format version, when the store records one (Zed does).
    pub format_version: Option<String>,
}

impl Session {
    /// Conversational turns by role.
    pub fn conversational_turns(&self) -> impl Iterator<Item = &Turn> {
        self.turns.iter().filter(|t| t.is_conversational())
    }

    pub fn user_turns(&self) -> usize {
        self.conversational_turns()
            .filter(|t| t.role == Role::User)
            .count()
    }

    pub fn agent_turns(&self) -> usize {
        self.conversational_turns()
            .filter(|t| t.role == Role::Agent)
            .count()
    }

    /// Every tool call in the session, regardless of turn shape.
    pub fn tool_calls(&self) -> impl Iterator<Item = &ToolCall> {
        self.turns.iter().flat_map(|t| t.tools.iter())
    }

    /// Every reported tool result in the session.
    pub fn tool_results(&self) -> impl Iterator<Item = &ToolResult> {
        self.turns.iter().flat_map(|t| t.results.iter())
    }

    /// Wall-clock span in minutes (`updated_at - created_at`), never negative.
    pub fn span_minutes(&self) -> f64 {
        let delta = self.updated_at.signed_duration_since(self.created_at);
        (delta.num_milliseconds() as f64 / 60_000.0).max(0.0)
    }
}

/// Why a record could not become a session, or was deliberately excluded.
#[derive(Debug, Clone, Copy, PartialEq, Eq, PartialOrd, Ord, Hash)]
pub enum SkipReason {
    CorruptRecord,
    TooLarge,
    TimestampInvalid,
    UnsupportedVariant,
    MissingField,
    ExcludedNonInteractive,
    ExcludedSubagent,
}

impl SkipReason {
    pub fn as_str(self) -> &'static str {
        match self {
            SkipReason::CorruptRecord => "corrupt_record",
            SkipReason::TooLarge => "too_large",
            SkipReason::TimestampInvalid => "timestamp_invalid",
            SkipReason::UnsupportedVariant => "unsupported_variant",
            SkipReason::MissingField => "missing_field",
            SkipReason::ExcludedNonInteractive => "excluded_non_interactive",
            SkipReason::ExcludedSubagent => "excluded_subagent",
        }
    }
}

/// What one adapter produced for one store.
#[derive(Debug, Clone, Default)]
pub struct SourceRead {
    pub sessions: Vec<Session>,
    /// Skip counts keyed by reason, deterministic order.
    pub skipped: std::collections::BTreeMap<SkipReason, u64>,
    pub records_seen: u64,
}

impl SourceRead {
    pub fn record_skip(&mut self, reason: SkipReason) {
        *self.skipped.entry(reason).or_insert(0) += 1;
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn source_keys_are_stable() {
        assert_eq!(Source::Zed.as_str(), "zed");
        assert_eq!(Source::Codex.as_str(), "codex");
        assert_eq!(Source::ClaudeCode.as_str(), "claude_code");
        assert_eq!(Source::parse("claude-code"), Some(Source::ClaudeCode));
        assert_eq!(Source::parse(" nope "), None);
    }

    #[test]
    fn conversational_turns_ignore_tool_only_records() {
        let session = Session {
            source: Source::Codex,
            id: "s".into(),
            created_at: Utc::now(),
            updated_at: Utc::now(),
            model: None,
            profile: None,
            plan_mode: None,
            tokens: None,
            folder_paths: vec![],
            is_subagent: false,
            capabilities: SourceCapabilities::default(),
            turns: vec![
                Turn {
                    index: 0,
                    role: Role::User,
                    ts: None,
                    text_len: 10,
                    thinking: false,
                    tool_only: false,
                    tools: vec![],
                    results: vec![],
                },
                Turn {
                    index: 1,
                    role: Role::Agent,
                    ts: None,
                    text_len: 0,
                    thinking: false,
                    tool_only: true,
                    tools: vec![ToolCall {
                        name: "read_file".into(),
                        input_bytes: 4,
                        input_summary: None,
                        path_fingerprint: None,
                    }],
                    results: vec![],
                },
            ],
            quotes: vec![],
            format_version: None,
        };
        assert_eq!(session.user_turns(), 1);
        assert_eq!(session.agent_turns(), 0);
        assert_eq!(session.tool_calls().count(), 1);
    }
}
