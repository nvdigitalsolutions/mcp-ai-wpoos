// SPDX-License-Identifier: LicenseRef-Proprietary
//! Deterministic metric engine.
//!
//! Rules that hold by construction:
//!
//! - There is no `Score`, `Grade`, `Rank`, or `Archetype` variant. That is a
//!   compile-time guarantee, not a convention.
//! - Every metric declares a minimum N and a caveat. Below the minimum the
//!   value is replaced by `Suppressed`, never printed as a number.
//! - Metrics that need a capability are gated on that capability's coverage
//!   across the source; a missing capability suppresses, never defaults.
//! - Computation is pure and ordered (`BTreeMap`), so two runs over the same
//!   input produce identical output.

use crate::builder::model::{Capability, ModelRef, Session, Source};
use std::collections::{BTreeMap, BTreeSet};

/// What a metric's number means.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Unit {
    Count,
    Ratio,
    Percent,
    Minutes,
    Entropy,
    Bool,
    Text,
    Category,
}

impl Unit {
    pub fn as_str(self) -> &'static str {
        match self {
            Unit::Count => "count",
            Unit::Ratio => "ratio",
            Unit::Percent => "percent",
            Unit::Minutes => "minutes",
            Unit::Entropy => "entropy",
            Unit::Bool => "bool",
            Unit::Text => "text",
            Unit::Category => "category",
        }
    }
}

/// A computed metric. Deliberately closed: no evaluation-shaped variants.
#[derive(Debug, Clone, PartialEq)]
pub enum MetricValue {
    Count(u64),
    Number(f64),
    Ratio {
        num: u64,
        den: u64,
    },
    Distribution {
        p50: f64,
        p90: f64,
        max: f64,
        n: usize,
    },
    Category(BTreeMap<String, u64>),
    Bool(bool),
    Text(String),
    Suppressed {
        n: usize,
        minimum: usize,
        reason: &'static str,
    },
}

impl MetricValue {
    pub fn is_suppressed(&self) -> bool {
        matches!(self, MetricValue::Suppressed { .. })
    }

    /// Ratio as a fraction, when the denominator is non-zero.
    pub fn ratio(&self) -> Option<f64> {
        match self {
            MetricValue::Ratio { num, den } if *den > 0 => Some(*num as f64 / *den as f64),
            _ => None,
        }
    }

    pub fn number(&self) -> Option<f64> {
        match self {
            MetricValue::Number(v) => Some(*v),
            MetricValue::Count(v) => Some(*v as f64),
            MetricValue::Distribution { p90, .. } => Some(*p90),
            MetricValue::Bool(v) => Some(if *v { 1.0 } else { 0.0 }),
            _ => None,
        }
    }

    pub fn p90(&self) -> Option<f64> {
        match self {
            MetricValue::Distribution { p90, .. } => Some(*p90),
            _ => None,
        }
    }

    /// Share of the largest category, when the category map is non-empty.
    pub fn top_share(&self) -> Option<f64> {
        let MetricValue::Category(map) = self else {
            return None;
        };
        let total: u64 = map.values().sum();
        if total == 0 {
            return None;
        }
        let top = map.values().copied().max().unwrap_or(0);
        Some(top as f64 / total as f64)
    }
}

/// One registry entry.
pub struct MetricDef {
    pub key: &'static str,
    pub unit: Unit,
    pub min_n: usize,
    pub caveat: &'static str,
    /// Capability the metric needs, plus the coverage (0–1) it requires.
    pub requires: Option<(Capability, f64)>,
    /// Returns the value and the effective N.
    pub compute: fn(&[Session]) -> (MetricValue, usize),
}

/// A metric that was not printed, with the reason.
#[derive(Debug, Clone, PartialEq)]
pub struct SuppressedMetric {
    pub key: String,
    pub scope: String,
    pub reason: &'static str,
    pub n: usize,
    pub minimum: usize,
}

/// A threshold-gated statement. Tier 1 in the interpretation policy.
#[derive(Debug, Clone, PartialEq)]
pub struct Observation {
    pub key: String,
    pub value: f64,
    pub n: usize,
    pub scope: String,
    pub threshold: f64,
    pub statement: String,
}

/// Everything computed for one scope (a source, or the labelled union).
#[derive(Debug, Clone)]
pub struct ScopeFacts {
    /// `Some` for a source scope, `None` for the union.
    pub source: Option<Source>,
    pub scope: String,
    pub sessions: usize,
    pub metrics: BTreeMap<String, MetricValue>,
    pub suppressed: Vec<SuppressedMetric>,
    pub observations: Vec<Observation>,
    pub coverage: BTreeMap<String, f64>,
}

impl ScopeFacts {
    pub fn get(&self, key: &str) -> Option<&MetricValue> {
        self.metrics.get(key)
    }
}

/// Compute every metric for one scope.
pub fn compute_scope(source: Option<Source>, sessions: &[Session]) -> ScopeFacts {
    let scope = source.map_or_else(|| "union".to_string(), |s| s.as_str().to_string());
    let coverage = coverage_map(sessions);
    let mut metrics = BTreeMap::new();
    let mut suppressed = Vec::new();

    for def in registry() {
        if let Some((capability, required_coverage)) = def.requires {
            let actual = coverage
                .get(capability_label(capability))
                .copied()
                .unwrap_or(0.0);
            if actual + f64::EPSILON < required_coverage {
                let reason = if actual == 0.0 {
                    capability.missing_reason()
                } else {
                    "capability_partial"
                };
                suppressed.push(SuppressedMetric {
                    key: def.key.to_string(),
                    scope: scope.clone(),
                    reason,
                    n: sessions.len(),
                    minimum: def.min_n,
                });
                continue;
            }
        }

        let (value, n) = (def.compute)(sessions);
        if n < def.min_n {
            suppressed.push(SuppressedMetric {
                key: def.key.to_string(),
                scope: scope.clone(),
                reason: "insufficient_n",
                n,
                minimum: def.min_n,
            });
            continue;
        }
        if matches!(value, MetricValue::Ratio { den: 0, .. }) {
            suppressed.push(SuppressedMetric {
                key: def.key.to_string(),
                scope: scope.clone(),
                reason: "zero_denominator",
                n,
                minimum: def.min_n,
            });
            continue;
        }
        metrics.insert(def.key.to_string(), value);
    }

    let observations = observations_from(&metrics, &scope, sessions.len());
    ScopeFacts {
        source,
        scope,
        sessions: sessions.len(),
        metrics,
        suppressed,
        observations,
        coverage,
    }
}

fn capability_label(capability: Capability) -> &'static str {
    match capability {
        Capability::PerTurnTimestamps => "per_turn_timestamps",
        Capability::PlanMode => "plan_mode",
        Capability::ToolResults => "tool_results",
        Capability::TokenUsage => "token_usage",
        Capability::Subagents => "subagents",
    }
}

/// Share of sessions that actually carry each capability.
pub fn coverage_map(sessions: &[Session]) -> BTreeMap<String, f64> {
    let mut out = BTreeMap::new();
    let total = sessions.len();
    for capability in [
        Capability::PerTurnTimestamps,
        Capability::PlanMode,
        Capability::ToolResults,
        Capability::TokenUsage,
        Capability::Subagents,
    ] {
        let hits = sessions
            .iter()
            .filter(|s| capability.satisfied_by(&s.capabilities))
            .count();
        let share = if total == 0 {
            0.0
        } else {
            hits as f64 / total as f64
        };
        out.insert(capability_label(capability).to_string(), share);
    }
    out
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

fn percentile(sorted: &[f64], p: f64) -> f64 {
    if sorted.is_empty() {
        return 0.0;
    }
    let last = sorted.len() as f64 - 1.0;
    let rank = ((p / 100.0) * last).round() as usize;
    sorted[rank.min(sorted.len() - 1)]
}

fn distribution(mut values: Vec<f64>) -> (MetricValue, usize) {
    let n = values.len();
    if values.is_empty() {
        return (
            MetricValue::Distribution {
                p50: 0.0,
                p90: 0.0,
                max: 0.0,
                n: 0,
            },
            0,
        );
    }
    values.sort_by(|a, b| a.partial_cmp(b).unwrap_or(std::cmp::Ordering::Equal));
    let max = values.last().copied().unwrap_or(0.0);
    (
        MetricValue::Distribution {
            p50: percentile(&values, 50.0),
            p90: percentile(&values, 90.0),
            max,
            n,
        },
        n,
    )
}

fn entropy(counts: &BTreeMap<String, u64>) -> f64 {
    let total: u64 = counts.values().sum();
    if total == 0 {
        return 0.0;
    }
    let total = total as f64;
    counts
        .values()
        .filter(|v| **v > 0)
        .map(|v| {
            let p = *v as f64 / total;
            -p * p.log2()
        })
        .sum()
}

fn tool_counts(sessions: &[Session]) -> BTreeMap<String, u64> {
    let mut counts = BTreeMap::new();
    for call in sessions.iter().flat_map(Session::tool_calls) {
        *counts.entry(call.name.clone()).or_insert(0) += 1;
    }
    counts
}

fn normalise(name: &str) -> String {
    name.to_ascii_lowercase()
}

pub fn is_read_tool(name: &str) -> bool {
    matches!(
        normalise(name).as_str(),
        "read_file"
            | "filesystem_read_file"
            | "read_text_file"
            | "grep"
            | "find_path"
            | "search_files"
            | "list_directory"
            | "list_directory_with_sizes"
            | "filesystem_list_directory"
            | "directory_tree"
            | "list_allowed_directories"
            | "semantic_content_search"
            | "web_search"
            | "brave_web_search"
            | "fetch"
            | "exec:read"
    )
}

pub fn is_edit_tool(name: &str) -> bool {
    matches!(
        normalise(name).as_str(),
        "edit_file"
            | "filesystem_edit_file"
            | "write_file"
            | "filesystem_write_file"
            | "apply_patch"
            | "exec:write"
    )
}

fn is_write_tool(name: &str) -> bool {
    matches!(
        normalise(name).as_str(),
        "write_file" | "filesystem_write_file"
    )
}

fn is_edit_only_tool(name: &str) -> bool {
    matches!(
        normalise(name).as_str(),
        "edit_file" | "filesystem_edit_file"
    )
}

fn is_terminal_tool(name: &str) -> bool {
    matches!(
        normalise(name).as_str(),
        "terminal" | "exec" | "exec_command" | "shell" | "bash" | "exec:read" | "exec:write"
    )
}

fn is_diagnostics_tool(name: &str) -> bool {
    matches!(
        normalise(name).as_str(),
        "diagnostics" | "get_diagnostics" | "ide_diagnostics"
    )
}

fn is_subagent_tool(name: &str) -> bool {
    matches!(
        normalise(name).as_str(),
        "spawn_agent" | "dispatch_agent" | "subagent" | "task"
    )
}

fn model_label(model: &Option<ModelRef>) -> Option<String> {
    model.as_ref().map(ModelRef::display)
}

// ---------------------------------------------------------------------------
// Registry
// ---------------------------------------------------------------------------

pub fn registry() -> &'static [MetricDef] {
    &[
        MetricDef {
            key: "sessions_total",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Includes sessions that were parsed; skips are reported separately.",
            requires: None,
            compute: |sessions| (MetricValue::Count(sessions.len() as u64), sessions.len()),
        },
        MetricDef {
            key: "messages_total",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Conversational turns only; tool-only records are excluded.",
            requires: None,
            compute: |sessions| {
                let total: usize = sessions.iter().map(|s| s.conversational_turns().count()).sum();
                (MetricValue::Count(total as u64), sessions.len())
            },
        },
        MetricDef {
            key: "user_turns",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Conversational turns only.",
            requires: None,
            compute: |sessions| {
                let total: usize = sessions.iter().map(Session::user_turns).sum();
                (MetricValue::Count(total as u64), sessions.len())
            },
        },
        MetricDef {
            key: "agent_turns",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Conversational turns only.",
            requires: None,
            compute: |sessions| {
                let total: usize = sessions.iter().map(Session::agent_turns).sum();
                (MetricValue::Count(total as u64), sessions.len())
            },
        },
        MetricDef {
            key: "tokens_input",
            unit: Unit::Count,
            min_n: 20,
            caveat: "Sessions that report usage only; Zed is cumulative per thread, Claude Code is summed per response.",
            requires: None,
            compute: |sessions| {
                let with_usage: Vec<&Session> =
                    sessions.iter().filter(|s| s.tokens.is_some()).collect();
                let total: u64 = with_usage
                    .iter()
                    .filter_map(|s| s.tokens.as_ref())
                    .map(|t| t.input)
                    .sum();
                (MetricValue::Count(total), with_usage.len())
            },
        },
        MetricDef {
            key: "tokens_output",
            unit: Unit::Count,
            min_n: 20,
            caveat: "Sessions that report usage only; accounting differs by source.",
            requires: None,
            compute: |sessions| {
                let with_usage: Vec<&Session> =
                    sessions.iter().filter(|s| s.tokens.is_some()).collect();
                let total: u64 = with_usage
                    .iter()
                    .filter_map(|s| s.tokens.as_ref())
                    .map(|t| t.output)
                    .sum();
                (MetricValue::Count(total), with_usage.len())
            },
        },
        MetricDef {
            key: "active_days",
            unit: Unit::Count,
            min_n: 20,
            caveat: "Distinct UTC dates of session creation, not message time.",
            requires: None,
            compute: |sessions| {
                let days: BTreeSet<String> = sessions
                    .iter()
                    .map(|s| s.created_at.format("%Y-%m-%d").to_string())
                    .collect();
                (MetricValue::Count(days.len() as u64), sessions.len())
            },
        },
        MetricDef {
            key: "session_span_minutes",
            unit: Unit::Minutes,
            min_n: 20,
            caveat: "Wall-clock span including idle gaps.",
            requires: None,
            compute: |sessions| distribution(sessions.iter().map(Session::span_minutes).collect()),
        },
        MetricDef {
            key: "source_mix",
            unit: Unit::Category,
            min_n: 1,
            caveat: "Always shown; never suppressed.",
            requires: None,
            compute: |sessions| {
                let mut counts: BTreeMap<String, u64> = BTreeMap::new();
                for session in sessions {
                    *counts.entry(session.source.as_str().to_string()).or_insert(0) += 1;
                }
                (MetricValue::Category(counts), sessions.len())
            },
        },
        MetricDef {
            key: "capability_coverage",
            unit: Unit::Percent,
            min_n: 1,
            caveat: "Share of sessions carrying each capability, rounded to a percent.",
            requires: None,
            compute: |sessions| {
                let coverage = coverage_map(sessions);
                let mut out: BTreeMap<String, u64> = BTreeMap::new();
                for (key, share) in coverage {
                    out.insert(key, (share * 100.0).round() as u64);
                }
                (MetricValue::Category(out), sessions.len())
            },
        },
        MetricDef {
            key: "tool_calls_total",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Every tool invocation, including tool-only turns.",
            requires: None,
            compute: |sessions| {
                let total: usize = sessions.iter().map(|s| s.tool_calls().count()).sum();
                (MetricValue::Count(total as u64), sessions.len())
            },
        },
        MetricDef {
            key: "tool_counts",
            unit: Unit::Category,
            min_n: 1,
            caveat: "Tool names are normalised per source; `exec:read`/`exec:write` classify shell intent.",
            requires: None,
            compute: |sessions| (MetricValue::Category(tool_counts(sessions)), sessions.len()),
        },
        MetricDef {
            key: "tool_diversity",
            unit: Unit::Entropy,
            min_n: 20,
            caveat: "Shannon entropy over tool counts. Describes breadth, not skill.",
            requires: None,
            compute: |sessions| {
                let counts = tool_counts(sessions);
                (MetricValue::Number(entropy(&counts)), sessions.len())
            },
        },
        MetricDef {
            key: "tool_error_rate",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Errors as reported by tools. Missing results reduce N, not the rate.",
            requires: None,
            compute: |sessions| {
                let mut num = 0u64;
                let mut den = 0u64;
                for result in sessions.iter().flat_map(Session::tool_results) {
                    den += 1;
                    if result.is_error {
                        num += 1;
                    }
                }
                (MetricValue::Ratio { num, den }, den as usize)
            },
        },
        MetricDef {
            key: "read_edit_ratio",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Tool-name dependent; the mapping is documented in the method notes.",
            requires: None,
            compute: |sessions| {
                let mut reads = 0u64;
                let mut edits = 0u64;
                let mut total = 0u64;
                for call in sessions.iter().flat_map(Session::tool_calls) {
                    total += 1;
                    if is_read_tool(&call.name) {
                        reads += 1;
                    } else if is_edit_tool(&call.name) {
                        edits += 1;
                    }
                }
                (
                    MetricValue::Ratio {
                        num: reads,
                        den: edits,
                    },
                    total as usize,
                )
            },
        },
        MetricDef {
            key: "terminal_share",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Shell-heavy builders are not worse.",
            requires: None,
            compute: |sessions| {
                let total: u64 = sessions.iter().map(|s| s.tool_calls().count() as u64).sum();
                let terminal: u64 = sessions
                    .iter()
                    .flat_map(Session::tool_calls)
                    .filter(|c| is_terminal_tool(&c.name))
                    .count() as u64;
                (
                    MetricValue::Ratio {
                        num: terminal,
                        den: total,
                    },
                    total as usize,
                )
            },
        },
        MetricDef {
            key: "turns_per_session",
            unit: Unit::Count,
            min_n: 20,
            caveat: "Conversational turns per session. Describes cadence, no good/bad end.",
            requires: None,
            compute: |sessions| {
                distribution(
                    sessions
                        .iter()
                        .map(|s| s.conversational_turns().count() as f64)
                        .collect(),
                )
            },
        },
        MetricDef {
            key: "agent_turns_per_user_turn",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Not autonomy and not control.",
            requires: None,
            compute: |sessions| {
                let agent: u64 = sessions.iter().map(|s| s.agent_turns() as u64).sum();
                let user: u64 = sessions.iter().map(|s| s.user_turns() as u64).sum();
                (
                    MetricValue::Ratio {
                        num: agent,
                        den: user,
                    },
                    sessions.len(),
                )
            },
        },
        MetricDef {
            key: "subagent_dispatches",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Only where the source exposes a dispatch tool.",
            requires: None,
            compute: |sessions| {
                let count = sessions
                    .iter()
                    .flat_map(Session::tool_calls)
                    .filter(|c| is_subagent_tool(&c.name))
                    .count() as u64;
                (MetricValue::Count(count), sessions.len())
            },
        },
        MetricDef {
            key: "explore_before_edit_share",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "A proxy for exploration, not a plan-mode claim.",
            requires: None,
            compute: |sessions| {
                let with_tools: Vec<&Session> = sessions
                    .iter()
                    .filter(|s| s.tool_calls().next().is_some())
                    .collect();
                let explored = with_tools
                    .iter()
                    .filter(|s| {
                        s.tool_calls()
                            .next()
                            .is_some_and(|c| is_read_tool(&c.name))
                    })
                    .count();
                (
                    MetricValue::Ratio {
                        num: explored as u64,
                        den: with_tools.len() as u64,
                    },
                    with_tools.len(),
                )
            },
        },
        MetricDef {
            key: "thinking_session_share",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Presence only; no quality claim.",
            requires: None,
            compute: |sessions| {
                let with_thinking = sessions
                    .iter()
                    .filter(|s| s.turns.iter().any(|t| t.thinking))
                    .count();
                (
                    MetricValue::Ratio {
                        num: with_thinking as u64,
                        den: sessions.len() as u64,
                    },
                    sessions.len(),
                )
            },
        },
        MetricDef {
            key: "ask_profile_share",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Zed-specific `profile = ask`. Not plan mode.",
            requires: None,
            compute: |sessions| {
                let with_profile: Vec<&Session> =
                    sessions.iter().filter(|s| s.profile.is_some()).collect();
                let ask = with_profile
                    .iter()
                    .filter(|s| s.profile.as_deref() == Some("ask"))
                    .count();
                (
                    MetricValue::Ratio {
                        num: ask as u64,
                        den: with_profile.len() as u64,
                    },
                    with_profile.len(),
                )
            },
        },
        MetricDef {
            key: "plan_mode_share",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Only sources that expose a plan/approval mode.",
            requires: Some((Capability::PlanMode, 0.99)),
            compute: |sessions| {
                let known: Vec<&Session> =
                    sessions.iter().filter(|s| s.plan_mode.is_some()).collect();
                let planned = known
                    .iter()
                    .filter(|s| s.plan_mode == Some(true))
                    .count();
                (
                    MetricValue::Ratio {
                        num: planned as u64,
                        den: known.len() as u64,
                    },
                    known.len(),
                )
            },
        },
        MetricDef {
            key: "edits_total",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Tool-name dependent.",
            requires: None,
            compute: |sessions| {
                let count = sessions
                    .iter()
                    .flat_map(Session::tool_calls)
                    .filter(|c| is_edit_tool(&c.name))
                    .count() as u64;
                (MetricValue::Count(count), sessions.len())
            },
        },
        MetricDef {
            key: "distinct_files_edited",
            unit: Unit::Count,
            min_n: 20,
            caveat: "Distinct path fingerprints from edit tool inputs; never the paths.",
            requires: None,
            compute: |sessions| {
                let mut files = BTreeSet::new();
                let mut sessions_with_fp = 0usize;
                for session in sessions {
                    let mut saw_fp = false;
                    for call in session.tool_calls() {
                        if is_edit_tool(&call.name) {
                            if let Some(fp) = &call.path_fingerprint {
                                files.insert(fp.clone());
                                saw_fp = true;
                            }
                        }
                    }
                    if saw_fp {
                        sessions_with_fp += 1;
                    }
                }
                (MetricValue::Count(files.len() as u64), sessions_with_fp)
            },
        },
        MetricDef {
            key: "edits_per_file",
            unit: Unit::Count,
            min_n: 20,
            caveat: "High values mean thrash or iteration; described, not judged.",
            requires: None,
            compute: |sessions| {
                let mut per_file: BTreeMap<String, u64> = BTreeMap::new();
                for call in sessions.iter().flat_map(Session::tool_calls) {
                    if is_edit_tool(&call.name) {
                        if let Some(fp) = &call.path_fingerprint {
                            *per_file.entry(fp.clone()).or_insert(0) += 1;
                        }
                    }
                }
                distribution(per_file.values().map(|v| *v as f64).collect())
            },
        },
        MetricDef {
            key: "write_vs_edit_ratio",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Style, not quality. Only `write_file` and `edit_file` are counted.",
            requires: None,
            compute: |sessions| {
                let mut writes = 0u64;
                let mut edits = 0u64;
                let mut total = 0u64;
                for call in sessions.iter().flat_map(Session::tool_calls) {
                    if is_write_tool(&call.name) {
                        writes += 1;
                        total += 1;
                    } else if is_edit_only_tool(&call.name) {
                        edits += 1;
                        total += 1;
                    }
                }
                (
                    MetricValue::Ratio {
                        num: writes,
                        den: edits,
                    },
                    total as usize,
                )
            },
        },
        MetricDef {
            key: "error_recovery_share",
            unit: Unit::Ratio,
            min_n: 20,
            caveat: "Ordering-based approximation: same tool, later non-error result.",
            requires: None,
            compute: |sessions| {
                let with_error: Vec<&Session> = sessions
                    .iter()
                    .filter(|s| s.tool_results().any(|r| r.is_error))
                    .collect();
                let recovered = with_error
                    .iter()
                    .filter(|s| {
                        let results: Vec<&crate::builder::model::ToolResult> =
                            s.tool_results().collect();
                        let mut ok = false;
                        for (i, result) in results.iter().enumerate() {
                            if !result.is_error {
                                continue;
                            }
                            if results[i + 1..]
                                .iter()
                                .any(|later| later.name == result.name && !later.is_error)
                            {
                                ok = true;
                                break;
                            }
                        }
                        ok
                    })
                    .count();
                (
                    MetricValue::Ratio {
                        num: recovered as u64,
                        den: with_error.len() as u64,
                    },
                    with_error.len(),
                )
            },
        },
        MetricDef {
            key: "diagnostics_calls",
            unit: Unit::Count,
            min_n: 1,
            caveat: "Tool-name dependent.",
            requires: None,
            compute: |sessions| {
                let count = sessions
                    .iter()
                    .flat_map(Session::tool_calls)
                    .filter(|c| is_diagnostics_tool(&c.name))
                    .count() as u64;
                (MetricValue::Count(count), sessions.len())
            },
        },
        MetricDef {
            key: "model_counts",
            unit: Unit::Category,
            min_n: 1,
            caveat: "Sessions with a recorded model.",
            requires: None,
            compute: |sessions| {
                let mut counts: BTreeMap<String, u64> = BTreeMap::new();
                for session in sessions {
                    if let Some(label) = model_label(&session.model) {
                        *counts.entry(label).or_insert(0) += 1;
                    }
                }
                let n = counts.values().sum::<u64>() as usize;
                (MetricValue::Category(counts), n)
            },
        },
        MetricDef {
            key: "token_share_by_model",
            unit: Unit::Category,
            min_n: 20,
            caveat: "Percent of reported tokens per model; rounding may not total 100.",
            requires: None,
            compute: |sessions| {
                let mut per_model: BTreeMap<String, u64> = BTreeMap::new();
                let mut with_usage = 0usize;
                for session in sessions {
                    let (Some(model), Some(tokens)) = (model_label(&session.model), session.tokens)
                    else {
                        continue;
                    };
                    with_usage += 1;
                    *per_model.entry(model).or_insert(0) += tokens.input + tokens.output;
                }
                let total: u64 = per_model.values().sum();
                if total == 0 {
                    return (MetricValue::Category(BTreeMap::new()), 0);
                }
                let out = per_model
                    .into_iter()
                    .map(|(k, v)| (k, (v as f64 / total as f64 * 100.0).round() as u64))
                    .collect();
                (MetricValue::Category(out), with_usage)
            },
        },
        MetricDef {
            key: "sessions_by_hour",
            unit: Unit::Category,
            min_n: 40,
            caveat: "Session start hour (local display label uses UTC). Thread-level for Zed.",
            requires: None,
            compute: |sessions| {
                let mut counts: BTreeMap<String, u64> = BTreeMap::new();
                for session in sessions {
                    let hour = session.created_at.format("%H").to_string();
                    *counts.entry(hour).or_insert(0) += 1;
                }
                (MetricValue::Category(counts), sessions.len())
            },
        },
        MetricDef {
            key: "sessions_by_weekday",
            unit: Unit::Category,
            min_n: 40,
            caveat: "Session creation weekday; thread-level for Zed.",
            requires: None,
            compute: |sessions| {
                let mut counts: BTreeMap<String, u64> = BTreeMap::new();
                for session in sessions {
                    let day = session.created_at.format("%a").to_string();
                    *counts.entry(day).or_insert(0) += 1;
                }
                (MetricValue::Category(counts), sessions.len())
            },
        },
    ]
}

/// The declared unit for a metric key, if it is in the catalogue.
pub fn unit_for(key: &str) -> Option<Unit> {
    registry()
        .iter()
        .find(|def| def.key == key)
        .map(|def| def.unit)
}

// ---------------------------------------------------------------------------
// Observations
// ---------------------------------------------------------------------------

fn pct(value: f64) -> String {
    format!("{:.0}%", value * 100.0)
}

fn observations_from(
    metrics: &BTreeMap<String, MetricValue>,
    scope: &str,
    sessions_len: usize,
) -> Vec<Observation> {
    let mut out = Vec::new();

    if let Some(value) = metrics
        .get("explore_before_edit_share")
        .and_then(MetricValue::ratio)
    {
        if value >= 0.50 {
            let n = ratio_den(metrics, "explore_before_edit_share");
            out.push(Observation {
                key: "explore_first".into(),
                value,
                n,
                scope: scope.into(),
                threshold: 0.50,
                statement: format!(
                    "Exploration precedes the first edit in {} of sessions with tool calls (N = {n}, scope: {scope}).",
                    pct(value)
                ),
            });
        }
    }

    if let Some(value) = metrics.get("tool_error_rate").and_then(MetricValue::ratio) {
        if value >= 0.05 {
            let n = ratio_den(metrics, "tool_error_rate");
            out.push(Observation {
                key: "tool_error_burden".into(),
                value,
                n,
                scope: scope.into(),
                threshold: 0.05,
                statement: format!(
                    "{} of tool results are errors (N = {n}, scope: {scope}).",
                    pct(value)
                ),
            });
        }
    }

    if let Some(value) = metrics.get("tool_diversity").and_then(MetricValue::number) {
        if value >= 2.0 {
            let n = sessions_len;
            out.push(Observation {
                key: "tool_breadth".into(),
                value,
                n,
                scope: scope.into(),
                threshold: 2.0,
                statement: format!(
                    "Tool use spans an effective {value:.1} categories (N = {n}, scope: {scope})."
                ),
            });
        }
    }

    if let Some(value) = metrics.get("edits_per_file").and_then(MetricValue::p90) {
        if value >= 10.0 {
            let n = distribution_n(metrics, "edits_per_file");
            out.push(Observation {
                key: "edit_concentration".into(),
                value,
                n,
                scope: scope.into(),
                threshold: 10.0,
                statement: format!(
                    "The top decile of edited files receives at least {value:.0} edits (N = {n}, scope: {scope})."
                ),
            });
        }
    }

    if let Some(value) = metrics
        .get("session_span_minutes")
        .and_then(MetricValue::p90)
    {
        if value >= 120.0 {
            let n = distribution_n(metrics, "session_span_minutes");
            out.push(Observation {
                key: "long_sessions".into(),
                value,
                n,
                scope: scope.into(),
                threshold: 120.0,
                statement: format!(
                    "The longest decile of sessions spans at least {value:.0} minutes (N = {n}, scope: {scope})."
                ),
            });
        }
    }

    if let Some(value) = metrics.get("model_counts").and_then(MetricValue::top_share) {
        if value >= 0.70 {
            let n = category_total(metrics, "model_counts");
            out.push(Observation {
                key: "model_mix".into(),
                value,
                n,
                scope: scope.into(),
                threshold: 0.70,
                statement: format!(
                    "One model accounts for {} of sessions (N = {n}, scope: {scope}).",
                    pct(value)
                ),
            });
        }
    }

    out
}

fn ratio_den(metrics: &BTreeMap<String, MetricValue>, key: &str) -> usize {
    match metrics.get(key) {
        Some(MetricValue::Ratio { den, .. }) => *den as usize,
        _ => 0,
    }
}

fn distribution_n(metrics: &BTreeMap<String, MetricValue>, key: &str) -> usize {
    match metrics.get(key) {
        Some(MetricValue::Distribution { n, .. }) => *n,
        _ => 0,
    }
}

fn category_total(metrics: &BTreeMap<String, MetricValue>, key: &str) -> usize {
    match metrics.get(key) {
        Some(MetricValue::Category(map)) => map.values().sum::<u64>() as usize,
        _ => 0,
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::builder::model::{Role, SourceCapabilities, ToolCall, Turn};
    use chrono::{TimeZone, Utc};

    fn call(name: &str, path: Option<&str>, input_bytes: u64) -> ToolCall {
        ToolCall {
            name: name.into(),
            input_bytes,
            input_summary: None,
            path_fingerprint: path.map(super::super::sources::path_fingerprint),
        }
    }

    fn result(name: &str, is_error: bool) -> crate::builder::model::ToolResult {
        crate::builder::model::ToolResult {
            tool_use_id: None,
            name: name.into(),
            is_error,
            output_bytes: 1,
        }
    }

    fn session(index: i64, caps: SourceCapabilities) -> Session {
        Session {
            source: Source::Zed,
            id: format!("s{index}"),
            created_at: Utc.with_ymd_and_hms(2026, 11, 1, 9, 0, 0).unwrap(),
            updated_at: Utc.with_ymd_and_hms(2026, 11, 1, 10, 0, 0).unwrap(),
            model: Some(ModelRef::new("deepseek", "deepseek-v4-pro")),
            profile: Some("write".into()),
            plan_mode: None,
            tokens: Some(crate::builder::model::TokenUsage {
                input: 100,
                output: 10,
            }),
            folder_paths: vec![],
            is_subagent: false,
            capabilities: caps,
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
                    tools: vec![call("read_file", Some("/w/a.rs"), 4)],
                    results: vec![result("read_file", false)],
                },
                Turn {
                    index: 2,
                    role: Role::Agent,
                    ts: None,
                    text_len: 0,
                    thinking: false,
                    tool_only: true,
                    tools: vec![call("edit_file", Some("/w/a.rs"), 4)],
                    results: vec![result("edit_file", true)],
                },
            ],
            quotes: vec![],
            format_version: Some("0.3.0".into()),
        }
    }

    #[test]
    fn registry_has_no_evaluation_variants() {
        // The guarantee is structural: this test documents it and guards
        // against a future variant being added without review.
        let source = include_str!("metrics.rs");
        for forbidden in ["Score(", "Grade(", "Rank(", "Archetype("] {
            assert!(
                !source.contains(&format!("    {forbidden}")),
                "evaluation-shaped variant found: {forbidden}"
            );
        }
    }

    #[test]
    fn small_samples_are_suppressed_not_printed() {
        // 5 sessions x 2 results = 10 results, below the metric's minimum of 20.
        let sessions: Vec<Session> = (0..5)
            .map(|i| session(i, SourceCapabilities::default()))
            .collect();
        let facts = compute_scope(Some(Source::Zed), &sessions);
        assert!(facts.get("tool_error_rate").is_none());
        assert!(facts
            .suppressed
            .iter()
            .any(|s| s.key == "tool_error_rate" && s.reason == "insufficient_n"));
        // Session-scoped metrics are suppressed at the session count, too.
        assert!(facts.get("explore_before_edit_share").is_none());
    }

    #[test]
    fn exact_tool_metrics_over_a_passing_sample() {
        let caps = SourceCapabilities {
            tool_results: true,
            ..SourceCapabilities::default()
        };
        let sessions: Vec<Session> = (0..25).map(|i| session(i, caps)).collect();
        let facts = compute_scope(Some(Source::Zed), &sessions);
        match facts.get("tool_calls_total") {
            Some(MetricValue::Count(n)) => assert_eq!(*n, 50),
            other => panic!("unexpected {other:?}"),
        }
        match facts.get("tool_error_rate") {
            Some(MetricValue::Ratio { num, den }) => {
                assert_eq!(*num, 25);
                assert_eq!(*den, 50);
            }
            other => panic!("unexpected {other:?}"),
        }
        assert!(facts.observations.iter().any(|o| o.key == "explore_first"));
    }

    #[test]
    fn capability_gate_suppresses_plan_mode_without_the_field() {
        let sessions: Vec<Session> = (0..30)
            .map(|i| session(i, SourceCapabilities::default()))
            .collect();
        let facts = compute_scope(Some(Source::Zed), &sessions);
        assert!(facts.get("plan_mode_share").is_none());
        assert!(facts
            .suppressed
            .iter()
            .any(|s| s.key == "plan_mode_share" && s.reason == "plan_mode_unavailable"));
    }

    #[test]
    fn computation_is_deterministic() {
        let sessions: Vec<Session> = (0..30)
            .map(|i| session(i, SourceCapabilities::default()))
            .collect();
        let a = compute_scope(Some(Source::Zed), &sessions);
        let b = compute_scope(Some(Source::Zed), &sessions);
        assert_eq!(format!("{:?}", a.metrics), format!("{:?}", b.metrics));
    }
}
