// SPDX-License-Identifier: LicenseRef-Proprietary
//! `builder_profile` — one-shot local builder profile (Proposal 179).
//!
//! ```text
//! cargo run --features builder --example builder_profile -- --probe
//! cargo run --features builder --example builder_profile -- --out ./builder-report
//! cargo run --features builder --example builder_profile -- \
//!     --narrative --provider ollama --model llama3.2
//! ```
//!
//! This binary reads local agent session stores read-only, computes a
//! deterministic metric catalogue, and writes `report.md`, `stats.json`, and
//! `profile.html`. It is a one-shot process: nothing stays resident, nothing
//! watches files, and nothing is uploaded.

use chrono::{NaiveDate, TimeZone, Utc};
use nvoos_dictate_lib::builder::model::Source;
use nvoos_dictate_lib::builder::providers::Provider;
use nvoos_dictate_lib::builder::{
    contract, purge, run, sources, DataQuality, RunOptions, SourceSpec,
};
use std::path::PathBuf;
use std::process::ExitCode;

struct Cli {
    probe: bool,
    purge: bool,
    options: RunOptions,
}

fn main() -> ExitCode {
    let cli = match parse_args() {
        Ok(Some(cli)) => cli,
        Ok(None) => {
            print_help();
            return ExitCode::SUCCESS;
        }
        Err(message) => {
            eprintln!("error: {message}");
            eprintln!("Run with --help for usage.");
            return ExitCode::from(1);
        }
    };

    if cli.purge {
        match purge(&cli.options.out_dir) {
            Ok(removed) => {
                println!(
                    "purged {removed} artifact(s) from {}",
                    cli.options.out_dir.display()
                );
                return ExitCode::SUCCESS;
            }
            Err(error) => {
                eprintln!("error: {error}");
                return ExitCode::from(error.exit_code() as u8);
            }
        }
    }

    if cli.probe {
        return probe(&cli.options);
    }

    let runtime = match tokio::runtime::Builder::new_multi_thread()
        .enable_all()
        .build()
    {
        Ok(runtime) => runtime,
        Err(error) => {
            eprintln!("error: could not start runtime: {error}");
            return ExitCode::from(1);
        }
    };

    let started = std::time::Instant::now();
    match runtime.block_on(run(&cli.options)) {
        Ok(ctx) => {
            let union = ctx.union_scope();
            println!(
                "builder profile: {} session(s) analyzed across {} source scope(s)",
                ctx.data_quality.sessions_analyzed,
                ctx.scopes.len()
            );
            if let Some(union) = union {
                println!("union scope: {} sessions", union.sessions);
            }
            if let Some(record) = &ctx.narrative {
                match (&record.narrative, &record.error) {
                    (Some(_), _) => println!(
                        "narrative: {} ({}) via {}",
                        record.validation, record.structured_output, record.provider
                    ),
                    (None, Some(error)) => {
                        println!("narrative: not included ({error})")
                    }
                    _ => {}
                }
            }
            if ctx.has_quotes() {
                println!("WARNING: this report contains opt-in transcript excerpts (LOCAL ONLY)");
            }
            println!("wrote artifacts to {}", ctx.out_dir.display());
            println!("elapsed: {:.1}s", started.elapsed().as_secs_f64());

            let partial = has_parse_failures(&ctx.data_quality);
            if partial {
                ExitCode::from(4)
            } else {
                ExitCode::SUCCESS
            }
        }
        Err(error) => {
            eprintln!("error: {error}");
            ExitCode::from(error.exit_code() as u8)
        }
    }
}

/// `4` means “succeeded, with unparseable records”. Deliberate exclusions
/// (subagents, non-interactive runs) do not make a run partial.
fn has_parse_failures(quality: &DataQuality) -> bool {
    quality.skips.iter().any(|(reason, count)| {
        *count > 0 && reason != "excluded_subagent" && reason != "excluded_non_interactive"
    })
}

fn probe(options: &RunOptions) -> ExitCode {
    println!("builder profile probe");
    println!("tool: {} {}", contract::TOOL_NAME, contract::tool_version());
    println!("contract: {}", contract::STATS_CONTRACT);
    println!();

    let mut found = 0usize;
    for spec in &options.sources {
        let adapter = sources::adapter(spec.kind);
        let candidates = adapter.discover();
        let path = spec
            .path
            .clone()
            .or_else(|| candidates.iter().find(|c| c.exists()).cloned());

        let Some(path) = path else {
            println!(
                "{}: not found\n  candidates: {}",
                spec.kind.as_str(),
                candidates
                    .iter()
                    .map(|c| c.display().to_string())
                    .collect::<Vec<_>>()
                    .join(", ")
            );
            println!();
            continue;
        };

        match adapter.probe(&path) {
            Ok(probe) => {
                found += 1;
                println!("{}:", spec.kind.as_str());
                println!("  selected: {}", path.display());
                println!("  records: {}", probe.records);
                println!("  sampled: {}", probe.sampled);
                println!("  schema_fingerprint: {}", probe.schema_fingerprint);
                if let Some((from, to)) = probe.date_range {
                    println!("  date_range: {} → {}", from.to_rfc3339(), to.to_rfc3339());
                }
                println!(
                    "  capabilities: timestamps={} plan_mode={} tool_results={} tokens={} subagents={}",
                    probe.capabilities.per_turn_timestamps,
                    probe.capabilities.plan_mode,
                    probe.capabilities.tool_results,
                    probe.capabilities.token_usage,
                    probe.capabilities.subagents
                );
                for (key, value) in &probe.details {
                    println!("  {key}: {value}");
                }
                if !probe.shape.is_empty() {
                    let shown: Vec<&str> =
                        probe.shape.iter().take(24).map(String::as_str).collect();
                    println!("  shape: {}", shown.join(", "));
                }
                println!();
            }
            Err(error) => {
                println!("{}: {}", spec.kind.as_str(), error);
                println!("  path: {}", path.display());
                println!();
            }
        }
    }

    if found == 0 {
        println!("probe_result: no readable source");
        ExitCode::from(2)
    } else {
        println!("probe_result: ok");
        ExitCode::SUCCESS
    }
}

fn default_out_dir() -> PathBuf {
    let stamp = Utc::now().format("%Y%m%dT%H%M%SZ").to_string();
    dirs::data_dir()
        .unwrap_or_else(std::env::temp_dir)
        .join("nvoos-dictate")
        .join("builder")
        .join(stamp)
}

fn next_value(args: &mut impl Iterator<Item = String>, flag: &str) -> Result<String, String> {
    args.next()
        .filter(|v| !v.trim().is_empty())
        .ok_or_else(|| format!("{flag} needs a value"))
}

fn parse_args() -> Result<Option<Cli>, String> {
    let mut args = std::env::args().skip(1);
    let mut out_dir: Option<PathBuf> = None;
    let mut since: Option<NaiveDate> = None;
    let mut project: Option<String> = None;
    let mut include_subagents = false;
    let mut include_quotes = false;
    let mut max_record_bytes: Option<usize> = None;
    let mut max_total_bytes: Option<u64> = None;
    let mut narrative = false;
    let mut provider: Option<String> = None;
    let mut model: Option<String> = None;
    let mut allow_remote = false;
    let mut probe_only = false;
    let mut purge_only = false;
    let mut explicit_sources: Vec<SourceSpec> = Vec::new();
    let mut sources_overridden = false;

    while let Some(arg) = args.next() {
        match arg.as_str() {
            "--help" | "-h" => return Ok(None),
            "--probe" => probe_only = true,
            "--purge" => purge_only = true,
            "--out" => out_dir = Some(PathBuf::from(next_value(&mut args, "--out")?)),
            "--since" => {
                let value = next_value(&mut args, "--since")?;
                let date = NaiveDate::parse_from_str(&value, "%Y-%m-%d")
                    .map_err(|_| format!("--since must be YYYY-MM-DD, got {value}"))?;
                since = Some(date);
            }
            "--project" => project = Some(next_value(&mut args, "--project")?),
            "--include-subagents" => include_subagents = true,
            "--include-quotes" => include_quotes = true,
            "--max-record-bytes" => {
                let value = next_value(&mut args, "--max-record-bytes")?;
                max_record_bytes =
                    Some(value.parse().map_err(|_| {
                        format!("--max-record-bytes must be a number, got {value}")
                    })?);
            }
            "--max-total-bytes" => {
                let value = next_value(&mut args, "--max-total-bytes")?;
                max_total_bytes = Some(
                    value
                        .parse()
                        .map_err(|_| format!("--max-total-bytes must be a number, got {value}"))?,
                );
            }
            "--narrative" => narrative = true,
            "--provider" => provider = Some(next_value(&mut args, "--provider")?),
            "--model" => model = Some(next_value(&mut args, "--model")?),
            "--allow-remote" => allow_remote = true,
            "--db" => {
                let value = next_value(&mut args, "--db")?;
                if !sources_overridden {
                    explicit_sources.clear();
                    sources_overridden = true;
                }
                explicit_sources.push(SourceSpec {
                    kind: Source::Zed,
                    path: Some(PathBuf::from(value)),
                });
            }
            "--source" => {
                let value = next_value(&mut args, "--source")?;
                let (kind, path) = match value.split_once('=') {
                    Some((kind, path)) => (kind.to_string(), Some(PathBuf::from(path))),
                    None => (value, None),
                };
                let kind = Source::parse(&kind)
                    .ok_or_else(|| format!("unknown source `{kind}` (zed|codex|claude_code)"))?;
                if !sources_overridden {
                    explicit_sources.clear();
                    sources_overridden = true;
                }
                explicit_sources.push(SourceSpec { kind, path });
            }
            other if other.starts_with("--") => {
                return Err(format!("unknown flag `{other}`"));
            }
            other => return Err(format!("unexpected positional argument `{other}`")),
        }
    }

    if narrative && provider.is_none() {
        return Err("--narrative needs --provider (ollama|lmstudio|openai|anthropic)".into());
    }
    if narrative && model.is_none() {
        return Err("--narrative needs --model".into());
    }

    let narrative_config = if narrative {
        let provider = Provider::parse(&provider.unwrap_or_default())
            .ok_or_else(|| "unknown provider (ollama|lmstudio|openai|anthropic)".to_string())?;
        Some(nvoos_dictate_lib::builder::providers::ProviderConfig {
            provider,
            model: model.unwrap_or_default(),
            allow_remote,
        })
    } else {
        None
    };

    let out = out_dir.unwrap_or_else(default_out_dir);
    let mut options = RunOptions::new(out);
    if sources_overridden {
        options.sources = explicit_sources;
    }
    if let Some(date) = since {
        options.since = Some(
            Utc.from_utc_datetime(&date.and_hms_opt(0, 0, 0).expect("midnight is always valid")),
        );
    }
    options.project = project;
    options.include_subagents = include_subagents;
    options.include_quotes = include_quotes;
    if let Some(value) = max_record_bytes {
        options.max_record_bytes = value;
    }
    if let Some(value) = max_total_bytes {
        options.max_total_bytes = value;
    }
    options.narrative = narrative_config;

    Ok(Some(Cli {
        probe: probe_only,
        purge: purge_only,
        options,
    }))
}

fn print_help() {
    println!(
        "\
builder_profile — local builder profile (one-shot, read-only)

USAGE:
  builder_profile [--probe] [--out <dir>] [--source <kind>[=<path>]] …
  builder_profile --narrative --provider <name> --model <name> [--allow-remote]
  builder_profile --purge --out <dir>

SOURCES:
  --source zed|codex|claude_code[=<path>]   Select a source (repeatable)
  --db <path>                               Alias for --source zed=<path>
  --since YYYY-MM-DD                        Only sessions created on/after
  --project <substring>                     Filter by workspace path
  --include-subagents                       Include child sessions

OUTPUT:
  --out <dir>                 Output directory (default: app data dir + timestamp)
  --include-quotes            Add up to 20 redacted user excerpts (LOCAL ONLY)
  --max-record-bytes <n>      Per-record decompressed cap (default 64 MiB)
  --max-total-bytes <n>       Total decompressed cap (default 16 GiB)
  --purge                     Delete known artifacts from --out and exit

NARRATIVE (opt-in; aggregate facts only):
  --narrative                 Generate a labelled prose summary
  --provider <name>           ollama | lmstudio | openai | anthropic
  --model <name>              Model id
  --allow-remote              Required for OpenAI, Anthropic, or a non-loopback URL

EXIT CODES:
  0 success · 2 no data · 3 unsupported schema · 4 partial (unparseable records)
  5 provider unavailable · 6 remote not allowed · 1 other

PRIVACY:
  Sources are read-only. Artifacts are aggregate-only by default. There is no
  upload path, no account, and no telemetry. Remote providers receive the
  computed facts block only, and only with --allow-remote.

HTTP:
  Ollama      http://localhost:11434/v1   (OLLAMA_BASE_URL)
  LM Studio   http://localhost:1234/v1    (LMSTUDIO_BASE_URL)
  OpenAI      https://api.openai.com/v1   (OPENAI_API_KEY)
  Anthropic   https://api.anthropic.com/v1 (ANTHROPIC_API_KEY)"
    );
}
