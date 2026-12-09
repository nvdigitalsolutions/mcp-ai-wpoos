// SPDX-License-Identifier: LicenseRef-Proprietary
//! Markdown and JSON rendering.
//!
//! Rendering never computes: every value comes from the metric engine. The
//! Markdown report and `stats.json` are generated from the same `RunContext`,
//! so they cannot disagree.

use crate::builder::contract::{METRICS_VERSION, STATS_CONTRACT};
use crate::builder::error::BuilderError;
use crate::builder::metrics::{unit_for, MetricValue, ScopeFacts, Unit};
use crate::builder::model::Source;
use crate::builder::narrative::NarrativeRecord;
use crate::builder::RunContext;
use serde_json::{json, Map, Value};

/// Metric groups, in report order. Anything not listed lands in “Other”.
const GROUPS: &[(&str, &[&str])] = &[
    (
        "Volume",
        &[
            "sessions_total",
            "messages_total",
            "user_turns",
            "agent_turns",
            "tokens_input",
            "tokens_output",
            "active_days",
            "session_span_minutes",
        ],
    ),
    ("Sources", &["source_mix", "capability_coverage"]),
    (
        "Tools",
        &[
            "tool_calls_total",
            "tool_counts",
            "tool_diversity",
            "tool_error_rate",
            "read_edit_ratio",
            "terminal_share",
        ],
    ),
    (
        "Steering",
        &[
            "turns_per_session",
            "agent_turns_per_user_turn",
            "subagent_dispatches",
        ],
    ),
    (
        "Planning proxies",
        &[
            "explore_before_edit_share",
            "thinking_session_share",
            "ask_profile_share",
            "plan_mode_share",
        ],
    ),
    (
        "Engineering proxies",
        &[
            "edits_total",
            "distinct_files_edited",
            "edits_per_file",
            "write_vs_edit_ratio",
            "error_recovery_share",
            "diagnostics_calls",
        ],
    ),
    ("Models", &["model_counts", "token_share_by_model"]),
    ("Temporal", &["sessions_by_hour", "sessions_by_weekday"]),
];

fn thousands(n: u64) -> String {
    let digits = n.to_string();
    let mut out = String::with_capacity(digits.len() + digits.len() / 3);
    for (i, ch) in digits.chars().enumerate() {
        if i > 0 && (digits.len() - i).is_multiple_of(3) {
            out.push(',');
        }
        out.push(ch);
    }
    out
}

fn ratio_text(num: u64, den: u64) -> String {
    if den == 0 {
        return "n/a (denominator 0)".into();
    }
    format!("{:.0}% ({}/{})", num as f64 / den as f64 * 100.0, num, den)
}

/// Render one metric value for a human reader.
pub fn render_value(value: &MetricValue, unit: Unit) -> String {
    match value {
        MetricValue::Count(v) => thousands(*v),
        MetricValue::Number(v) => match unit {
            Unit::Entropy => format!("{v:.2}"),
            _ => format!("{v:.2}"),
        },
        MetricValue::Ratio { num, den } => ratio_text(*num, *den),
        MetricValue::Distribution { p50, p90, max, n } => format!(
            "p50 {:.0} · p90 {:.0} · max {:.0} (N = {})",
            p50,
            p90,
            max,
            thousands(*n as u64)
        ),
        MetricValue::Category(map) => {
            if map.is_empty() {
                return "—".into();
            }
            // A category map whose unit is already a percentage must not be
            // re-normalised into shares (that is how `capability_coverage`
            // 100/100/75 became 36/36/27).
            if unit == Unit::Percent {
                return map
                    .iter()
                    .map(|(key, value)| format!("{key} {value}%"))
                    .collect::<Vec<_>>()
                    .join(" · ");
            }
            let mut items: Vec<(&String, &u64)> = map.iter().collect();
            items.sort_by(|a, b| b.1.cmp(a.1).then(a.0.cmp(b.0)));
            let total: u64 = map.values().sum();
            items
                .into_iter()
                .take(12)
                .map(|(key, count)| {
                    let share = if total == 0 {
                        0.0
                    } else {
                        *count as f64 / total as f64 * 100.0
                    };
                    format!("{key} {:.0}% ({})", share, thousands(*count))
                })
                .collect::<Vec<_>>()
                .join(" · ")
        }
        MetricValue::Bool(v) => if *v { "yes" } else { "no" }.to_string(),
        MetricValue::Text(v) => v.clone(),
        MetricValue::Suppressed { n, minimum, reason } => format!(
            "insufficient data (N = {}, minimum {}, {})",
            thousands(*n as u64),
            minimum,
            reason
        ),
    }
}

fn range_text(ctx: &RunContext) -> String {
    match ctx.range {
        (Some(a), Some(b)) => format!("{} → {}", a.date_naive(), b.date_naive()),
        _ => "no sessions".into(),
    }
}

fn source_status_line(report: &crate::builder::SourceReport) -> String {
    match &report.status {
        crate::builder::SourceStatus::Ok => format!(
            "{} sessions analyzed of {} present",
            thousands(report.analyzed),
            thousands(report.records)
        ),
        crate::builder::SourceStatus::NoStore => "not found on this machine".into(),
        crate::builder::SourceStatus::UnsupportedSchema(detail) => {
            format!("unsupported schema: {detail}")
        }
        crate::builder::SourceStatus::Error(detail) => format!("read failed: {detail}"),
    }
}

pub fn render_markdown(ctx: &RunContext) -> String {
    let mut out = String::new();
    out.push_str(&format!("# Builder profile — {}\n\n", range_text(ctx)));
    out.push_str(&format!(
        "Generated {} by {} {}. Metric catalogue `{}`, stats contract `{}`.\n\n",
        ctx.generated_at
            .to_rfc3339_opts(chrono::SecondsFormat::Secs, true),
        ctx.tool_name,
        ctx.tool_version,
        METRICS_VERSION,
        STATS_CONTRACT
    ));

    out.push_str("## What this is, and what it is not\n\n");
    out.push_str(
        "This is a **descriptive mirror** of local agent sessions: counts, distributions, and \
ratios, each with its sample size. It is **not** a performance review, a score, a grade, or a \
comparison to anyone else. Observations are threshold-gated restatements of the facts below; \
they describe, they do not evaluate. Small samples are suppressed rather than caveated.\n\n",
    );

    out.push_str("## Sources\n\n");
    out.push_str("| Source | Status | Records | Path hash | Schema fingerprint |\n");
    out.push_str("|---|---|---|---|---|\n");
    for report in &ctx.sources {
        out.push_str(&format!(
            "| {} | {} | {} | {} | {} |\n",
            report.kind.display_name(),
            source_status_line(report),
            thousands(report.records),
            report.path_hash.as_deref().unwrap_or("—"),
            report.schema_fingerprint.as_deref().unwrap_or("—"),
        ));
    }
    out.push('\n');

    if ctx.sources.iter().any(|r| r.capabilities.is_some()) {
        out.push_str(
            "Per-source capabilities are recorded because they are not equivalent: a source \
without per-turn timestamps cannot support message-time metrics, and a source without a \
plan/approval mode cannot support plan-mode metrics.\n\n",
        );
    }

    out.push_str("## Data quality\n\n");
    out.push_str(&format!(
        "- Sessions present: {}\n- Sessions analyzed: {}\n- Unrecognised variants: {}\n",
        thousands(ctx.data_quality.sessions_total),
        thousands(ctx.data_quality.sessions_analyzed),
        thousands(ctx.data_quality.unknown_variants),
    ));
    if ctx.data_quality.skips.is_empty() {
        out.push_str("- Skipped: none\n");
    } else {
        out.push_str("- Skipped:\n");
        for (reason, count) in &ctx.data_quality.skips {
            out.push_str(&format!("  - `{reason}`: {}\n", thousands(*count)));
        }
    }
    out.push('\n');

    for scope in &ctx.scopes {
        render_scope_markdown(&mut out, scope);
    }

    if ctx.has_quotes() {
        out.push_str("> **LOCAL ONLY — CONTAINS TRANSCRIPT EXCERPTS.** ");
        out.push_str("Do not commit or share this report.\n\n");
        out.push_str("## Local excerpts (opt-in)\n\n");
        for (source, quote) in &ctx.quotes {
            let single_line = quote.replace(['\n', '\r'], " ");
            out.push_str(&format!("- *{}*: {}\n", source.display_name(), single_line));
        }
        out.push('\n');
    }

    if let Some(record) = &ctx.narrative {
        out.push_str(&render_narrative(ctx, record));
    }

    out.push_str("## Method and privacy\n\n");
    out.push_str(
        "- Sources are opened **read-only**; the builder never writes to a session store.\n",
    );
    out.push_str(
        "- Artifacts are **aggregate-only by default**. No prompt text, agent text, tool output, \
or file path is written unless `--include-quotes` is passed, and `stats.json` never contains \
text.\n",
    );
    out.push_str(
        "- There is **no upload path**, no account, and no telemetry. The only network call is an \
opt-in narrative, which receives the aggregate facts block and nothing else.\n",
    );
    out.push_str(
        "- Delete a report by deleting its output directory, or run the tool with `--purge`.\n",
    );
    if let Some(record) = &ctx.narrative {
        out.push_str(&format!(
            "- Narrative destination: `{}`, model `{}`, structured output `{}`, validation `{}`.\n",
            record.provider, record.model, record.structured_output, record.validation
        ));
    }
    out.push('\n');

    out
}

fn render_scope_markdown(out: &mut String, scope: &ScopeFacts) {
    let heading = match scope.source {
        Some(source) => format!("Source: {}", source.display_name()),
        None => "Union (labelled; sources are not equivalent)".to_string(),
    };
    out.push_str(&format!("## {heading}\n\n"));
    out.push_str(&format!(
        "{} sessions in scope.\n\n",
        thousands(scope.sessions as u64)
    ));

    let mut rendered: Vec<&str> = Vec::new();
    for (title, keys) in GROUPS {
        let rows: Vec<String> = keys
            .iter()
            .filter_map(|key| {
                scope.get(key).map(|value| {
                    let unit = unit_for(key).unwrap_or_else(|| value_unit(value));
                    format!("| `{key}` | {} |", render_value(value, unit))
                })
            })
            .collect();
        if rows.is_empty() {
            continue;
        }
        out.push_str(&format!("### {title}\n\n| Metric | Value |\n|---|---|\n"));
        for row in rows {
            out.push_str(&row);
            out.push('\n');
        }
        out.push('\n');
        rendered.extend(keys.iter().copied());
    }

    let others: Vec<String> = scope
        .metrics
        .iter()
        .filter(|(key, _)| !rendered.contains(&key.as_str()))
        .map(|(key, value)| {
            let unit = unit_for(key).unwrap_or_else(|| value_unit(value));
            format!("| `{key}` | {} |", render_value(value, unit))
        })
        .collect();
    if !others.is_empty() {
        out.push_str("### Other\n\n| Metric | Value |\n|---|---|\n");
        for row in others {
            out.push_str(&row);
            out.push('\n');
        }
        out.push('\n');
    }

    if !scope.observations.is_empty() {
        out.push_str("### Observations (descriptive, not evaluative)\n\n");
        for observation in &scope.observations {
            out.push_str(&format!("- {}\n", observation.statement));
        }
        out.push('\n');
    }

    if !scope.suppressed.is_empty() {
        out.push_str("### Suppressed\n\n");
        for suppressed in &scope.suppressed {
            out.push_str(&format!(
                "- `{}`: insufficient data (N = {}, minimum {}, {})\n",
                suppressed.key,
                thousands(suppressed.n as u64),
                suppressed.minimum,
                suppressed.reason
            ));
        }
        out.push('\n');
    }
}

fn value_unit(value: &MetricValue) -> Unit {
    match value {
        MetricValue::Count(_) => Unit::Count,
        MetricValue::Number(_) => Unit::Entropy,
        MetricValue::Ratio { .. } => Unit::Ratio,
        MetricValue::Distribution { .. } => Unit::Minutes,
        MetricValue::Category(_) => Unit::Category,
        MetricValue::Bool(_) => Unit::Bool,
        MetricValue::Text(_) => Unit::Text,
        MetricValue::Suppressed { .. } => Unit::Text,
    }
}

pub fn render_narrative(ctx: &RunContext, record: &NarrativeRecord) -> String {
    let mut out = String::new();
    out.push_str("## Generated narrative (opt-in)\n\n");
    out.push_str(&format!(
        "> Generated by `{}/{}` (local: {}), structured output `{}`, validation `{}`. \
This prose may be wrong. It is not a measurement; the facts above are.\n\n",
        record.provider, record.model, record.local, record.structured_output, record.validation
    ));

    match (&record.narrative, &record.error) {
        (Some(narrative), _) => {
            out.push_str(&format!("{}\n\n", narrative.summary));
            if !narrative.observations.is_empty() {
                out.push_str("**Observations**\n\n");
                for item in &narrative.observations {
                    out.push_str(&format!("- {item}\n"));
                }
                out.push('\n');
            }
            if !narrative.caveats.is_empty() {
                out.push_str("**Caveats**\n\n");
                for item in &narrative.caveats {
                    out.push_str(&format!("- {item}\n"));
                }
                out.push('\n');
            }
        }
        (None, Some(error)) => {
            out.push_str(&format!(
                "The narrative was not included: {error}. The deterministic report above is \
complete and unaffected.\n\n"
            ));
        }
        (None, None) => {
            out.push_str("No narrative was produced.\n\n");
        }
    }

    if ctx.has_quotes() {
        out.push_str(
            "> This run also contains opt-in transcript excerpts; see the banner above.\n\n",
        );
    }
    out
}

fn scope_to_json(scope: &ScopeFacts) -> Value {
    let mut metrics = Map::new();
    for (key, value) in &scope.metrics {
        metrics.insert(key.clone(), metric_to_json(value));
    }
    json!({
        "sessions": scope.sessions,
        "metrics": Value::Object(metrics),
        "capability_coverage": scope.coverage,
        "observations": scope.observations.iter().map(|o| json!({
            "key": o.key,
            "value": o.value,
            "n": o.n,
            "threshold": o.threshold,
            "statement": o.statement
        })).collect::<Vec<_>>(),
        "suppressed": scope.suppressed.iter().map(|s| json!({
            "key": s.key,
            "reason": s.reason,
            "n": s.n,
            "minimum": s.minimum
        })).collect::<Vec<_>>()
    })
}

fn metric_to_json(value: &MetricValue) -> Value {
    match value {
        MetricValue::Count(v) => json!(v),
        MetricValue::Number(v) => json!(v),
        MetricValue::Ratio { num, den } => json!({"numerator": num, "denominator": den}),
        MetricValue::Distribution { p50, p90, max, n } => {
            json!({"p50": p50, "p90": p90, "max": max, "n": n})
        }
        MetricValue::Category(map) => json!(map),
        MetricValue::Bool(v) => json!(v),
        MetricValue::Text(v) => json!(v),
        MetricValue::Suppressed { n, minimum, reason } => {
            json!({"suppressed": true, "n": n, "minimum": minimum, "reason": reason})
        }
    }
}

pub fn render_stats_json(ctx: &RunContext) -> Result<String, BuilderError> {
    let by_source: Map<String, Value> = ctx
        .scopes
        .iter()
        .filter_map(|scope| {
            scope
                .source
                .map(|s| (s.as_str().to_string(), scope_to_json(scope)))
        })
        .collect();

    let union = ctx.union_scope().map(scope_to_json).unwrap_or(Value::Null);

    let observations: Vec<Value> = ctx
        .scopes
        .iter()
        .filter(|scope| scope.source.is_some())
        .flat_map(|scope| {
            let source = scope
                .source
                .map(|s| s.as_str().to_string())
                .unwrap_or_default();
            scope
                .observations
                .iter()
                .map(move |o| {
                    json!({
                        "key": o.key,
                        "value": o.value,
                        "n": o.n,
                        "source": source,
                        "threshold": o.threshold,
                        "statement": o.statement
                    })
                })
                .collect::<Vec<_>>()
        })
        .collect();

    let suppressed: Vec<Value> = ctx
        .scopes
        .iter()
        .flat_map(|scope| {
            let source = scope.scope.clone();
            scope
                .suppressed
                .iter()
                .map(move |s| {
                    json!({
                        "key": s.key,
                        "source": source,
                        "reason": s.reason,
                        "n": s.n,
                        "minimum": s.minimum
                    })
                })
                .collect::<Vec<_>>()
        })
        .collect();

    let sources: Vec<Value> = ctx
        .sources
        .iter()
        .map(|report| {
            json!({
                "kind": report.kind.as_str(),
                "status": report.status.as_str(),
                "schema_fingerprint": report.schema_fingerprint.clone().unwrap_or_default(),
                "path_hash": report.path_hash.clone().unwrap_or_default(),
                "records": report.records,
                "analyzed": report.analyzed,
                "capabilities": report.capabilities.map(|c| json!({
                    "per_turn_timestamps": c.per_turn_timestamps,
                    "plan_mode": c.plan_mode,
                    "tool_results": c.tool_results,
                    "token_usage": c.token_usage,
                    "subagents": c.subagents
                })).unwrap_or(Value::Null)
            })
        })
        .collect();

    let mut root = Map::new();
    root.insert("contract".into(), json!(STATS_CONTRACT));
    root.insert(
        "generated_at".into(),
        json!(ctx
            .generated_at
            .to_rfc3339_opts(chrono::SecondsFormat::Secs, true)),
    );
    root.insert(
        "tool".into(),
        json!({"name": ctx.tool_name, "version": ctx.tool_version}),
    );
    root.insert("sources".into(), Value::Array(sources));
    root.insert(
        "range".into(),
        json!({
            "since": ctx.range.0.map(|d| d.date_naive().to_string()),
            "until": ctx.range.1.map(|d| d.date_naive().to_string())
        }),
    );
    root.insert("metrics_version".into(), json!(METRICS_VERSION));
    root.insert(
        "facts".into(),
        json!({"union": union, "by_source": by_source}),
    );
    root.insert("observations".into(), Value::Array(observations));
    root.insert("suppressed".into(), Value::Array(suppressed));
    if let Some(record) = &ctx.narrative {
        root.insert(
            "narrative".into(),
            json!({
                "requested": true,
                "provider": record.provider,
                "model": record.model,
                "local": record.local,
                "structured_output": record.structured_output,
                "validation": record.validation
            }),
        );
    }
    root.insert(
        "data_quality".into(),
        json!({
            "sessions_total": ctx.data_quality.sessions_total,
            "sessions_analyzed": ctx.data_quality.sessions_analyzed,
            "unknown_variants": ctx.data_quality.unknown_variants,
            "skips": ctx.data_quality.skips,
            "quotes_present": ctx.has_quotes()
        }),
    );

    serde_json::to_string_pretty(&Value::Object(root)).map_err(BuilderError::Json)
}

pub fn render_run_json(ctx: &RunContext) -> Result<String, BuilderError> {
    let sources: Vec<Value> = ctx
        .sources
        .iter()
        .map(|report| {
            json!({
                "kind": report.kind.as_str(),
                "status": report.status.as_str(),
                "detail": report.status.detail(),
                "path_hash": report.path_hash,
                "records": report.records,
                "analyzed": report.analyzed
            })
        })
        .collect();

    let value = json!({
        "tool": {"name": ctx.tool_name, "version": ctx.tool_version},
        "generated_at": ctx.generated_at.to_rfc3339_opts(chrono::SecondsFormat::Secs, true),
        "out_dir": ctx.out_dir.to_string_lossy(),
        "range": {
            "since": ctx.range.0.map(|d| d.to_rfc3339()),
            "until": ctx.range.1.map(|d| d.to_rfc3339())
        },
        "requested_since": ctx.since.map(|d| d.to_rfc3339()),
        "sources": sources,
        "sessions_analyzed": ctx.data_quality.sessions_analyzed,
        "quotes_present": ctx.has_quotes(),
        "narrative": ctx.narrative.as_ref().map(|record| json!({
            "provider": record.provider,
            "model": record.model,
            "local": record.local,
            "structured_output": record.structured_output,
            "validation": record.validation,
            "included": record.narrative.is_some(),
            "error": record.error
        }))
    });
    serde_json::to_string_pretty(&value).map_err(BuilderError::Json)
}

/// Source label used by the HTML renderer.
pub fn source_label(source: Option<Source>) -> String {
    source.map_or_else(|| "Union".to_string(), |s| s.display_name().to_string())
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::collections::BTreeMap;

    #[test]
    fn thousands_separators_are_readable() {
        assert_eq!(thousands(0), "0");
        assert_eq!(thousands(999), "999");
        assert_eq!(thousands(1000), "1,000");
        assert_eq!(thousands(2_869_000), "2,869,000");
    }

    #[test]
    fn ratios_handle_zero_denominators() {
        assert_eq!(ratio_text(3, 0), "n/a (denominator 0)");
        assert_eq!(ratio_text(1, 4), "25% (1/4)");
    }

    #[test]
    fn percent_categories_are_not_renormalised() {
        let mut map = BTreeMap::new();
        map.insert("timestamps".to_string(), 100u64);
        map.insert("tokens".to_string(), 75u64);
        assert_eq!(unit_for("capability_coverage"), Some(Unit::Percent));
        let rendered = render_value(&MetricValue::Category(map), Unit::Percent);
        assert_eq!(rendered, "timestamps 100% · tokens 75%");
    }

    #[test]
    fn suppressed_values_never_render_as_numbers() {
        let value = MetricValue::Suppressed {
            n: 5,
            minimum: 20,
            reason: "insufficient_n",
        };
        let rendered = render_value(&value, Unit::Ratio);
        assert!(rendered.contains("insufficient data"));
        assert!(rendered.contains("N = 5"));
        assert!(!rendered.contains('%'));
    }
}
