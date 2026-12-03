// SPDX-License-Identifier: LicenseRef-Proprietary
//! Static, accessible HTML report.
//!
//! Constraints: no JavaScript, no external requests, no external fonts, no
//! images. WCAG 2.2 AA contrast in the palette, semantic landmarks, table
//! captions and scoped headers, text labels in addition to colour.

use crate::builder::metrics::{MetricValue, ScopeFacts, Unit};
use crate::builder::model::Source;
use crate::builder::narrative::NarrativeRecord;
use crate::builder::report::{render_value, source_label};
use crate::builder::RunContext;

/// Escape every dynamic value. One helper, used everywhere.
fn esc(input: &str) -> String {
    let mut out = String::with_capacity(input.len());
    for ch in input.chars() {
        match ch {
            '&' => out.push_str("&amp;"),
            '<' => out.push_str("&lt;"),
            '>' => out.push_str("&gt;"),
            '"' => out.push_str("&quot;"),
            '\'' => out.push_str("&#39;"),
            _ => out.push(ch),
        }
    }
    out
}

const STYLE: &str = r#"
:root {
  color-scheme: light;
  --bg: #ffffff;
  --fg: #1a1a1a;
  --muted: #4a4a4a;
  --accent: #0b5cad;
  --border: #d0d0d0;
  --head: #f2f2f2;
  --warn-bg: #fff4e5;
  --warn-fg: #5c3200;
  --warn-border: #8a4b00;
}
* { box-sizing: border-box; }
body {
  margin: 0;
  background: var(--bg);
  color: var(--fg);
  font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
}
main { max-width: 72rem; margin: 0 auto; padding: 1.5rem 1rem 4rem; }
h1 { font-size: 1.75rem; line-height: 1.2; margin: 0 0 .25rem; }
h2 { font-size: 1.3rem; margin: 2.25rem 0 .5rem; border-bottom: 2px solid var(--border); padding-bottom: .25rem; }
h3 { font-size: 1.05rem; margin: 1.5rem 0 .4rem; }
p, li { max-width: 90ch; }
.meta { color: var(--muted); margin: .25rem 0 1rem; }
.lede { border-left: 4px solid var(--accent); padding: .5rem .9rem; background: #f7faff; }
.warn {
  background: var(--warn-bg); color: var(--warn-fg);
  border: 2px solid var(--warn-border); border-radius: 4px;
  padding: .6rem .9rem; margin: 1rem 0; font-weight: 600;
}
.note { background: #f7f7f7; border: 1px solid var(--border); border-radius: 4px; padding: .6rem .9rem; }
table { width: 100%; border-collapse: collapse; margin: .5rem 0 1rem; }
caption { text-align: left; font-weight: 600; padding: .25rem 0; }
th, td { text-align: left; padding: .4rem .6rem; border-bottom: 1px solid var(--border); vertical-align: top; }
thead th { background: var(--head); }
tbody th { font-weight: 600; width: 40%; }
code { font-family: ui-monospace, "Cascadia Mono", Consolas, monospace; font-size: .92em; }
.suppressed { color: var(--muted); }
footer { margin-top: 3rem; color: var(--muted); font-size: .9rem; }
@media (min-width: 60rem) { body { font-size: 17px; } }
"#;

fn scope_heading(scope: &ScopeFacts) -> String {
    match scope.source {
        Some(source) => format!("Source: {}", source.display_name()),
        None => "Union (labelled; sources are not equivalent)".to_string(),
    }
}

fn render_scope(out: &mut String, scope: &ScopeFacts, index: usize) {
    out.push_str(&format!(
        "<section aria-labelledby=\"scope-{index}\">\n<h2 id=\"scope-{index}\">{}</h2>\n",
        esc(&scope_heading(scope))
    ));
    out.push_str(&format!(
        "<p class=\"meta\">{} sessions in scope.</p>\n",
        scope.sessions
    ));

    if !scope.metrics.is_empty() {
        out.push_str("<table>\n<caption>Metrics for this scope</caption>\n<thead><tr><th scope=\"col\">Metric</th><th scope=\"col\">Value</th></tr></thead>\n<tbody>\n");
        for (key, value) in &scope.metrics {
            let unit = crate::builder::metrics::unit_for(key).unwrap_or_else(|| unit_of(value));
            out.push_str(&format!(
                "<tr><th scope=\"row\"><code>{}</code></th><td>{}</td></tr>\n",
                esc(key),
                esc(&render_value(value, unit))
            ));
        }
        out.push_str("</tbody>\n</table>\n");
    }

    if !scope.observations.is_empty() {
        out.push_str("<h3>Observations (descriptive, not evaluative)</h3>\n<ul>\n");
        for observation in &scope.observations {
            out.push_str(&format!("<li>{}</li>\n", esc(&observation.statement)));
        }
        out.push_str("</ul>\n");
    }

    if !scope.suppressed.is_empty() {
        out.push_str("<h3>Suppressed</h3>\n<ul class=\"suppressed\">\n");
        for suppressed in &scope.suppressed {
            out.push_str(&format!(
                "<li><code>{}</code>: insufficient data (N = {}, minimum {}, {})</li>\n",
                esc(&suppressed.key),
                suppressed.n,
                suppressed.minimum,
                esc(suppressed.reason)
            ));
        }
        out.push_str("</ul>\n");
    }

    out.push_str("</section>\n");
}

fn unit_of(value: &MetricValue) -> Unit {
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

fn status_text(report: &crate::builder::SourceReport) -> String {
    match &report.status {
        crate::builder::SourceStatus::Ok => {
            format!("{} analyzed of {} present", report.analyzed, report.records)
        }
        crate::builder::SourceStatus::NoStore => "not found on this machine".into(),
        crate::builder::SourceStatus::UnsupportedSchema(detail) => {
            format!("unsupported schema: {detail}")
        }
        crate::builder::SourceStatus::Error(detail) => format!("read failed: {detail}"),
    }
}

fn render_narrative(out: &mut String, record: &NarrativeRecord) {
    out.push_str("<section aria-labelledby=\"narrative\">\n<h2 id=\"narrative\">Generated narrative (opt-in)</h2>\n");
    out.push_str(&format!(
        "<p class=\"note\">Generated by <code>{}/{}</code> (local: {}), structured output <code>{}</code>, validation <code>{}</code>. This prose may be wrong. It is not a measurement; the facts above are.</p>\n",
        esc(&record.provider),
        esc(&record.model),
        record.local,
        esc(&record.structured_output),
        esc(&record.validation)
    ));
    match (&record.narrative, &record.error) {
        (Some(narrative), _) => {
            out.push_str(&format!("<p>{}</p>\n", esc(&narrative.summary)));
            if !narrative.observations.is_empty() {
                out.push_str("<h3>Observations</h3>\n<ul>\n");
                for item in &narrative.observations {
                    out.push_str(&format!("<li>{}</li>\n", esc(item)));
                }
                out.push_str("</ul>\n");
            }
            if !narrative.caveats.is_empty() {
                out.push_str("<h3>Caveats</h3>\n<ul>\n");
                for item in &narrative.caveats {
                    out.push_str(&format!("<li>{}</li>\n", esc(item)));
                }
                out.push_str("</ul>\n");
            }
        }
        (None, Some(error)) => out.push_str(&format!(
            "<p>The narrative was not included: {}. The deterministic report above is complete and unaffected.</p>\n",
            esc(error)
        )),
        (None, None) => out.push_str("<p>No narrative was produced.</p>\n"),
    }
    out.push_str("</section>\n");
}

pub fn render_html(ctx: &RunContext) -> String {
    let mut out = String::new();
    out.push_str("<!doctype html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n");
    out.push_str("<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n");
    out.push_str("<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'\">\n");
    out.push_str(&format!(
        "<title>Builder profile — {}</title>\n",
        esc(&date_range(ctx))
    ));
    out.push_str(&format!(
        "<style>{STYLE}</style>\n</head>\n<body>\n<main>\n"
    ));

    out.push_str(&format!(
        "<h1>Builder profile — {}</h1>\n",
        esc(&date_range(ctx))
    ));
    out.push_str(&format!(
        "<p class=\"meta\">Generated {} by {} {}. Metric catalogue <code>{}</code>.</p>\n",
        esc(&ctx
            .generated_at
            .to_rfc3339_opts(chrono::SecondsFormat::Secs, true)),
        esc(ctx.tool_name),
        esc(&ctx.tool_version),
        esc(crate::builder::contract::METRICS_VERSION)
    ));

    out.push_str("<p class=\"lede\">This is a <strong>descriptive mirror</strong> of local agent sessions: counts, distributions, and ratios, each with its sample size. It is <strong>not</strong> a performance review, a score, a grade, or a comparison to anyone else. Observations describe; they do not evaluate. Small samples are suppressed rather than caveated.</p>\n");

    if ctx.has_quotes() {
        out.push_str("<div class=\"warn\" role=\"note\">LOCAL ONLY — CONTAINS TRANSCRIPT EXCERPTS. Do not commit or share this file.</div>\n");
    }

    out.push_str("<section aria-labelledby=\"sources\">\n<h2 id=\"sources\">Sources</h2>\n");
    out.push_str("<table>\n<caption>Stores read in this run</caption>\n<thead><tr><th scope=\"col\">Source</th><th scope=\"col\">Status</th><th scope=\"col\">Path hash</th><th scope=\"col\">Schema fingerprint</th></tr></thead>\n<tbody>\n");
    for report in &ctx.sources {
        out.push_str(&format!(
            "<tr><th scope=\"row\">{}</th><td>{}</td><td><code>{}</code></td><td><code>{}</code></td></tr>\n",
            esc(report.kind.display_name()),
            esc(&status_text(report)),
            esc(report.path_hash.as_deref().unwrap_or("—")),
            esc(report.schema_fingerprint.as_deref().unwrap_or("—"))
        ));
    }
    out.push_str("</tbody>\n</table>\n</section>\n");

    out.push_str(
        "<section aria-labelledby=\"quality\">\n<h2 id=\"quality\">Data quality</h2>\n<ul>\n",
    );
    out.push_str(&format!(
        "<li>Sessions present: {}</li><li>Sessions analyzed: {}</li><li>Unrecognised variants: {}</li>\n",
        ctx.data_quality.sessions_total,
        ctx.data_quality.sessions_analyzed,
        ctx.data_quality.unknown_variants
    ));
    if ctx.data_quality.skips.is_empty() {
        out.push_str("<li>Skipped: none</li>\n");
    } else {
        for (reason, count) in &ctx.data_quality.skips {
            out.push_str(&format!(
                "<li>Skipped <code>{}</code>: {}</li>\n",
                esc(reason),
                count
            ));
        }
    }
    out.push_str("</ul>\n</section>\n");

    for (index, scope) in ctx.scopes.iter().enumerate() {
        render_scope(&mut out, scope, index);
    }

    if ctx.has_quotes() {
        out.push_str("<section aria-labelledby=\"quotes\">\n<h2 id=\"quotes\">Local excerpts (opt-in)</h2>\n<ul>\n");
        for (source, quote) in &ctx.quotes {
            let single_line = quote.replace(['\n', '\r'], " ");
            out.push_str(&format!(
                "<li><em>{}</em>: {}</li>\n",
                esc(source.display_name()),
                esc(&single_line)
            ));
        }
        out.push_str("</ul>\n</section>\n");
    }

    if let Some(record) = &ctx.narrative {
        render_narrative(&mut out, record);
    }

    out.push_str(
        "<section aria-labelledby=\"method\">\n<h2 id=\"method\">Method and privacy</h2>\n<ul>\n",
    );
    out.push_str("<li>Sources are opened <strong>read-only</strong>; the builder never writes to a session store.</li>\n");
    out.push_str("<li>Artifacts are <strong>aggregate-only by default</strong>. No prompt text, agent text, tool output, or file path is written unless <code>--include-quotes</code> is passed, and <code>stats.json</code> never contains text.</li>\n");
    out.push_str("<li>There is <strong>no upload path</strong>, no account, and no telemetry. The only network call is an opt-in narrative, which receives the aggregate facts block and nothing else.</li>\n");
    out.push_str("<li>Delete a report by deleting its output directory, or run the tool with <code>--purge</code>.</li>\n");
    out.push_str("</ul>\n</section>\n");

    out.push_str(&format!(
        "<footer>Sources: {}. Metric catalogue <code>{}</code>. Stats contract <code>{}</code>.</footer>\n",
        esc(
            &ctx.sources
                .iter()
                .map(|r| r.kind.display_name().to_string())
                .collect::<Vec<_>>()
                .join(", ")
        ),
        esc(crate::builder::contract::METRICS_VERSION),
        esc(crate::builder::contract::STATS_CONTRACT)
    ));

    out.push_str("</main>\n</body>\n</html>\n");
    out
}

fn date_range(ctx: &RunContext) -> String {
    match ctx.range {
        (Some(a), Some(b)) => format!("{} to {}", a.date_naive(), b.date_naive()),
        _ => "no sessions".into(),
    }
}

/// Convenience for tests and the CLI banner.
pub fn source_heading(source: Option<Source>) -> String {
    source_label(source)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn escaping_covers_markup_characters() {
        assert_eq!(
            esc("<script>alert('x') & \"y\"</script>"),
            "&lt;script&gt;alert(&#39;x&#39;) &amp; &quot;y&quot;&lt;/script&gt;"
        );
    }
}
