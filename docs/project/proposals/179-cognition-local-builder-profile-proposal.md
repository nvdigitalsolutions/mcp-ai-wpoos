# Proposal 179 — NV oOS Cognition: Local Builder Profile (Multi-Source Session Analytics)

**Date:** 2026-12-03
**Revision:** 2 — three sources, four providers, one-shot report
**Status:** ✅ **Implemented (M0–M4), 2026-12-03** — verified against the live Zed and Codex stores on the reference machine; M5 remains deferred
**Owner:** TBD
**Estimated effort:** 18–25 engineering days (one engineer, part-time)
**Actual effort:** ~2 engineering days for M0–M4
**Priority:** MEDIUM — developer insight; no production dependency
**Research:** [179 — Research: Local Builder Profile for Agent Sessions](179-cognition-local-builder-profile-research.md)
**Implementation plan:** [179 — Cognition Local Builder Profile: Implementation Plan](179-cognition-local-builder-profile-implementation-plan.md)
**Related:** Proposal 127 (Cognition Memory Layer), Proposal 175 (Capture Studio), Proposal 109 (Document OCR), Proposal 174 (Polyglot boundary)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| ID | Decision | Rationale |
|---|---|---|
| **D1** | **Local analysis is the product. There is no upload path and no account.** Analysis runs on the machine that holds the sessions; there is no server component, no sync, no telemetry. | The Paxel episode showed that “analysis runs locally” is heard as “nothing leaves my machine.” The only defensible version of that promise is to have no upload code at all. |
| **D2** | **Ship as a `builder`-gated example binary** (`cargo run --example builder_profile`), not a UI tab, IPC command, or database migration. | Keeps the shipping app unchanged, avoids a new capability surface, and lets the idea earn promotion on evidence. Precedent: `agent_probe`, `capture_probe`, `embed_probe`. |
| **D3** | **Read-only, versioned source adapters with a schema fingerprint.** Probe each store, fingerprint its shape, and fail soft with a typed reason on drift. | Zed has at least two reported storage layouts (`threads.db` SQLite and `threads-db.1.mdb`); JSONL formats also drift. Guessing is worse than declining. |
| **D4** | **Facts first; no composite score.** The report contains measured counts and distributions, plus rule-based *observations* that state their own evidence. Interpretive narratives are opt-in and labelled. | SPACE, DORA, and DX all warn against single metrics, targets, and individual evaluation. `paxel-local` documented a reversed scoring axis that rated a senior engineer 1/10. |
| **D5** | **Shareable artifacts are aggregate-only by default.** No raw prompt text, agent text, file contents, or tool output appears in `report.md`, `stats.json`, or `profile.html`. Quotes require an explicit local-only flag. | Transcripts are sensitive personal data and may contain client work, credentials, or third-party data. A report that is safe to share by default removes an entire class of accidents. |
| **D6** | **Narratives are opt-in, receive aggregate facts only, and are **localhost by default**.** Remote providers (OpenAI, Anthropic) require an explicit `--allow-remote` plus a provider selection. No transcript text reaches any model in v2. No tools, no function calling, no agency. | Keeps the useful case (a local model writing prose about numbers) cheap and safe, while making the opt-in to a remote endpoint a deliberate, visible act rather than a default. |
| **D7** | **One new optional dependency: `zstd`.** Gated behind `builder = ["dep:zstd"]`; **not** added to `examples/nvoos-dictate/scripts/feature-union.txt`. HTTP reuses the existing `reqwest`. | Zed compresses every thread with Zstandard. The release binary and its complete-build union stay unchanged. |
| **D8** | **Versioned data contracts.** `stats.json` conforms to `nvoos.builder.stats/1` with a published JSON Schema; metric formula changes are breaking changes. The metric catalogue carries a `source` dimension from day one. | Matches the repo's contract convention (`nvoos.capture.session/1`) and makes results reproducible across releases and across adapters. |
| **D9** | **Minimum-N suppression and no comparison.** Each metric declares a minimum N (never lower than 20); below it, the report says “insufficient data.” Suppression applies per source as well as to the union. There is no cross-person, cross-team, cross-machine, or cross-source ranking. | Small samples produce confident nonsense. DORA explicitly warns against disparate comparisons. Three sources with different field coverage are not a league table. |
| **D10** | **One normalized model; no false equivalence.** Every source maps into the same `Session`/`Turn` shape, and every session records which fields its source actually provides. Cross-source totals are labelled with the source mix. | A user turn in Zed (no timestamp, no plan mode) is not the same object as a turn in Claude Code (timestamped). Pretending otherwise would corrupt every aggregate. |
| **D11** | **Provider capability is negotiated, never assumed.** `json_schema` → `json_object` → prompt-only, in that order. A provider that cannot constrain output is downgraded for the run, not trusted. | Ollama's `response_format` is documented as JSON mode, LM Studio's small models may not support grammars, and OpenAI accepts only a JSON-Schema subset. Silent degradation is the failure mode to design out. |
| **D12** | **Promotion is a separate decision.** A UI tab, memory-layer ingestion, or MCP surface is only considered after the M5 usage criteria are met. | Prevents feature creep in a dictation/OCR app and keeps the first release cheap. |

### 0.2 Open questions for the owner

1. **Output location.** Proposed default: `dirs::data_dir()/nvoos-dictate/builder/<UTC timestamp>/`, consistent with the app's existing data directory. Alternative: require `--out`. **Recommendation:** default to the app data dir, allow `--out`.
2. **Quote support in v1.** Proposed: ship `--include-quotes` but keep it off and watermark any artifact that contains quotes as `LOCAL ONLY — contains transcript excerpts`. Alternative: defer quotes entirely to M5. **Recommendation:** ship it, because the option is cheap and the default is safe.
3. **Subagent threads.** Zed and Codex both have child-session concepts. Proposed: exclude child threads from headline totals, report them in a separate `subagent` block. **Recommendation:** do this in M1.
4. **Default narrative provider.** Proposed: no default; `--narrative` requires `--provider`, and `--provider ollama|lmstudio` is the only pair accepted without `--allow-remote`. **Recommendation:** require an explicit provider so no run silently picks an endpoint.
5. **Key storage.** Proposed: environment variables only in v2 (`OPENAI_API_KEY`, `ANTHROPIC_API_KEY`), no keychain dependency. **Recommendation:** env-only; keychain is an M5 refinement if the feature is promoted.
6. **Report retention.** Proposed: keep all reports until the user runs `--purge`. **Recommendation:** keep all; no hidden cache.
7. **Source version detection.** No source records a reliable version. Proposed: fingerprint the schema and payload keys, and print that fingerprint in the report. **Recommendation:** do not attempt to infer a version number.
8. **Cross-source union policy.** Proposed: print per-source blocks always; print a union only when at least two sources pass the minimum N, and label it. **Recommendation:** adopt, because one source dominating the union is the normal case on this machine.

---

## 1. Executive Summary

Agent work happens in more than one place. On the reference machine, **Zed holds 2,872 threads and 1.28 GB of real sessions** — prompts, tool calls, tool errors, model choices, and token usage — while the Codex CLI holds five sessions and Claude Code holds none. Every existing “builder profile” tool (YC Paxel and both open-source recreations) reads Claude Code, Codex, Cursor, or Gemini stores; **none reads Zed**. The result is that the editor where nearly all the work happens is invisible to every tool that claims to describe how the work happens.

This proposal adds a **local builder profile** to NV oOS Cognition. It reads three sources read-only — **Zed, Claude Code, and Codex CLI** — normalises each into a small, content-free event model, computes a descriptive metric catalogue, and writes `report.md` (human), `stats.json` (machine, versioned), and `profile.html` (static, accessible, share-safe). An optional narrative is generated by one of four providers: **Ollama** or **LM Studio** locally, or **OpenAI** or **Anthropic** with an explicit `--allow-remote`. There is no account, no telemetry, and no network call unless the operator asks for a narrative. The report contains **facts and labelled observations, not scores**.

**It is a one-shot tool, not a service.** One command reads the stores, writes the artifacts, and exits. Nothing runs in the background, nothing watches for changes, and nothing needs to stay resident. Re-running is cheap (seconds), so there is no reason to keep it running. A scheduled weekly run is a supported convenience, not an architectural requirement.

**Why this shape.** The measurement literature is consistent: multi-dimensional, context-aware, non-evaluative measurement helps; single scores, targets, and cross-person comparisons harm. The prior art is consistent too: the most honest open-source clone removed a scoring axis after it ran backwards. So the product is a mirror, not a report card.

**Why Zed matters and why it is not a provider.** Zed stores the richest local session history on this machine, and it exposes no model API to other applications. Zed is therefore a **source**. When the operator wants “the same model Zed uses,” the builder is pointed at the same underlying provider (Ollama, LM Studio, OpenAI, Anthropic) — not at Zed.

---

## 2. Problem Statement

### 2.1 The blind spot

The operator's real agent history lives in Zed. Paxel supports Claude Code, Codex CLI, Cursor, opencode, Gemini CLI, VS Code Copilot, and Antigravity — **not Zed** (verified on the project page, 2026-12-03). On the reference machine, Paxel would find five Codex sessions and one Gemini chat, while 2,872 Zed threads remain unread. Any “how do I build?” answer derived from those six sessions would be noise.

The reverse problem also exists: a Zed-only tool would report a single-source picture and call it the whole. Three sources, normalised and labelled, is the smallest honest scope.

### 2.2 Why measure at all

Developers using agents have very little feedback on their own working style. They can see the output (code, commits) but not the process (exploration before editing, tool mix, error recovery, model choices, context burn). A local mirror answers questions such as:

- Do I explore before editing, or edit first and read later?
- Which tools carry my work, and which do I call once and abandon?
- How often do tool errors derail a session, and how quickly do I recover?
- How much of my work is terminal-driven versus structured tool calls?
- Which models do I actually use, and how do tokens split across them?
- When do I start sessions, and how long do they run? (Thread-level for Zed; per-message elsewhere.)
- Does one editor get different work from another? (Descriptively, with the source mix stated.)

These are descriptive questions. None of them requires a score.

### 2.3 Why not use Paxel

| Reason | Detail |
|---|---|
| **No Zed support** | The store that contains the work is not read. |
| **Uploads excerpts** | Paxel's own data-handling page lists narratives, prompt excerpts, file paths, truncated command text, and git metadata in the upload payload, retained indefinitely and visible to allowlisted admins. |
| **Closed rubric** | The scoring model is not published; the report cannot be reproduced or audited. |
| **Controversy** | The launch's “your code never leaves my machine” framing did not survive scrutiny; a verification weakness was later documented. |
| **Wrong unit** | It is an application signal for a programme the operator is not applying to. |

### 2.4 One shot or always on

**One shot.** The measurement target changes only when the operator works, and the artifacts are snapshots. A resident process would add a supervisor, a file watcher, a window of inconsistency while reading a live SQLite database, and a new failure mode on every launch — for no analytical gain. On-demand execution also makes the privacy story auditable: if the process is not running, it cannot send anything.

A weekly or monthly run is a scheduling decision the operator makes outside the tool. It does not change the architecture.

### 2.5 Non-goals

- **Not a performance-review or hiring tool.** No manager export, no ranking, no “candidate score,” no cross-person comparison.
- **Not a productivity target system.** No goals, streaks, quotas, or nudges.
- **Not a cloud service.** No account, sync, sharing backend, or telemetry. Remote *model inference* is an opt-in disclosure, not a service.
- **Does not read ChatGPT consumer data.** A ChatGPT Plus/Pro subscription is not an API and not a data source; the OpenAI provider is used only for inference on aggregate facts.
- **Not a code-quality judge.** No claim that session behaviour predicts code quality; no coverage claims.
- **Not a git/PR velocity tool.** No commit or deployment analysis in v1.
- **Not a real-time monitor.** It runs on demand, for minutes, and exits.
- **Not a transcript reader for its own sake.** It reads sessions to compute aggregates; it does not build a searchable transcript archive (that is Proposal 127's territory).

---

## 3. Industry Standards Review (summary)

The full review, sources, and evidence tags are in the [research document](179-cognition-local-builder-profile-research.md). This section records only the constraints that shaped the design.

### 3.1 Measurement validity

- **SPACE** (ACM Queue, 2021): productivity has five dimensions (satisfaction, performance, activity, communication/collaboration, efficiency/flow); no single metric suffices. → multi-dimensional, no composite.
- **DORA** (dora.dev, 2026): five delivery metrics, with explicit warnings against setting metrics as goals (Goodhart), having one metric to rule them all, making disparate comparisons, and competing. → no targets, no league tables, no claims about delivery performance.
- **DX AI Measurement Framework** (2026): utilization, impact, and cost; direct plus longitudinal indirect measures; do not use metrics for individual performance evaluation; code-generation volume is easy to game; treat agents as extensions of the operator. → usage metrics are safe; impact claims are out of scope; the operator owns agent work.

### 3.2 Privacy

- **GDPR Article 5**: purpose limitation, data minimisation, storage limitation, integrity/confidentiality, accountability. → read only what the report needs; keep artifacts local; delete on request; document the flow.
- **Local-first** (Ink & Switch, 2019): security and privacy by default; the user retains ownership and control. → no network by default; plain files; explicit export.
- **Tauri trust boundaries**: Rust core versus capability-scoped webview. → analysis in the core; static, CSP-restricted HTML; no new IPC.

### 3.3 LLM safety

- **OWASP LLM Top 10 (2025)**: prompt injection (LLM01), sensitive information disclosure (LLM02), improper output handling (LLM05), excessive agency (LLM06), system prompt leakage (LLM07), misinformation (LLM09), unbounded consumption (LLM10). → transcripts are untrusted data; redact before the model; no tools; validate output; cap tokens; label generated text.
- **LLM-as-a-judge** (Zheng et al., NeurIPS 2023): position, verbosity, and self-enhancement biases; ~80% human agreement. → the model never produces metrics; deterministic code does.

### 3.4 Provider and source contracts

- **OpenAI structured outputs**: `response_format: { type: "json_schema", json_schema: { name, strict: true, schema } }`, with a documented JSON-Schema subset (root object, all fields required, `additionalProperties: false`). → the narrative schema is written to that subset; `refusal` and `finish_reason: "length"` are handled explicitly.
- **Anthropic Messages**: `POST /v1/messages`, `x-api-key`, `anthropic-version`, required `max_tokens`, `output_config.format` for JSON Schema. → a dedicated adapter rather than assuming OpenAI compatibility.
- **Ollama / LM Studio**: both expose an OpenAI-compatible surface on localhost. Ollama documents JSON mode rather than guaranteed schema adherence; LM Studio supports `json_schema` via grammars but warns that small models may not. → capability negotiation (D11).
- **Cross-source**: formats and field coverage differ. → one normalized model with per-session capability flags (D10).

### 3.5 Contracts and accessibility

- **JSON Schema 2020-12** and the repo's `…/1` contract convention. → `nvoos.builder.stats/1` with a schema test.
- **OpenTelemetry GenAI semantic conventions** (now in `semantic-conventions-genai`). → vendor-neutral field naming; no conformance claim.
- **WCAG 2.2 AA**. → semantic HTML, contrast, text labels, keyboard access, no JavaScript required.

---

## 4. Proposed Design

### 4.1 Architecture

```text
┌───────────────────┐  ┌───────────────────┐  ┌───────────────────┐
│ Zed               │  │ Claude Code       │  │ Codex CLI         │
│ threads.db (sqlite│  │ ~/.claude/        │  │ ~/.codex/         │
│ + zstd)           │  │ projects/**/*.jsonl│ │ sessions/**/*.jsonl│
└─────────┬─────────┘  └─────────┬─────────┘  └─────────┬─────────┘
          │ read-only            │ read-only            │ read-only
          ▼                      ▼                      ▼
┌──────────────────────────────────────────────────────────────────┐
│ source adapters (one trait)                                      │
│ discover → probe → fingerprint → decode → normalize              │
│ per-session capability flags; typed skip reasons                 │
└──────────────────────────────┬───────────────────────────────────┘
                               │ Session / Turn (no raw text)
                               ▼
┌──────────────────────────────────────────────────────────────────┐
│ metric engine (deterministic)                                    │
│ per-source + labelled union · counts, distributions,             │
│ rule-gated observations · minimum-N suppression                  │
└───────────────┬──────────────────────────────┬───────────────────┘
                │                              │ aggregates only
                │                              ▼
                │                 ┌──────────────────────────────┐
                │                 │ optional narrative           │
                │                 │ Ollama · LM Studio (local)   │
                │                 │ OpenAI · Anthropic (opt-in)  │
                │                 │ capability negotiation       │
                │                 └──────────────┬───────────────┘
                ▼                                │
┌─────────────────────────────────────────────── ▼───────────────┐
│ artifacts                                                       │
│ report.md · stats.json · profile.html · narrative.md · run.json │
└─────────────────────────────────────────────────────────────────┘
```

There is no server, no queue, no IPC, no migration, and no daemon. The binary is a one-shot process that exits when the artifacts are written.

### 4.2 Data flow

1. **Discover** each source's data directory (platform candidates), or use `--source <kind>=<path>` overrides.
2. **Probe** each selected source: confirm the table/JSONL shape; compute a schema fingerprint (SHA-256 of the column list plus a sample of payload keys, or of the observed JSONL key sets).
3. **Select** sessions: `--since`, `--project`, `--source`, `--include-subagents`, and size caps.
4. **Decode** each record: streaming Zstandard for Zed, line-delimited JSON for the others, both into bounded buffers.
5. **Parse** into the normalized model; on failure, record a typed skip reason and continue.
6. **Compute** metrics from the normalized model, per source and for the union. No model call is made in this stage.
7. **Redact** any text destined for an artifact or a model call (two-gate rule).
8. **Render** `report.md`, `stats.json`, and optionally `profile.html`.
9. **Optionally** generate a narrative through a selected provider, then re-render with a clearly labelled generated section.
10. **Exit** with a status code that distinguishes success, no data, unsupported schema, partial success, and provider unavailable.

### 4.3 Source adapters and the normalized model

Each adapter implements one trait and owns its own discovery, probe, and parse logic. The metric engine sees only the normalized model.

```rust
pub trait SourceAdapter {
    fn kind(&self) -> Source;
    fn discover(&self) -> Vec<PathBuf>;
    fn probe(&self, path: &Path) -> Result<SourceProbe, BuilderError>;
    fn read(&self, path: &Path, opts: &ReadOptions)
        -> Result<Vec<Session>, BuilderError>;
}

pub struct SourceProbe {
    pub kind: Source,
    pub schema_fingerprint: String,   // sha256:…
    pub records: u64,
    pub date_range: Option<(DateTime<Utc>, DateTime<Utc>)>,
    pub capabilities: SourceCapabilities,
}

pub struct SourceCapabilities {
    pub per_turn_timestamps: bool,
    pub plan_mode: bool,
    pub tool_results: bool,
    pub token_usage: bool,
    pub subagents: bool,
}
```

The normalized model is deliberately small and content-free.

```rust
pub struct Session {
    pub source: Source,              // Zed | ClaudeCode | Codex
    pub id: String,
    pub created_at: DateTime<Utc>,
    pub updated_at: DateTime<Utc>,
    pub model: Option<ModelRef>,     // provider + model
    pub profile: Option<String>,     // Zed: "write" | "ask" — NOT plan mode
    pub tokens: Option<TokenUsage>,  // input, output
    pub folder_paths: Vec<String>,   // workspace attribution
    pub is_subagent: bool,
    pub capabilities: SourceCapabilities,
    pub turns: Vec<Turn>,
    pub skips: Vec<SkipReason>,
}

pub struct Turn {
    pub index: u32,
    pub role: Role,                  // User | Agent
    pub ts: Option<DateTime<Utc>>,   // None for Zed today
    pub text_len: u32,
    pub thinking: bool,
    pub tool: Option<ToolCall>,      // name + bounded input summary
    pub tool_result: Option<ToolResult>, // name + is_error
}

pub struct ToolCall {
    pub name: String,
    pub input_bytes: u32,
    pub input_summary: Option<String>, // redacted, capped
}

pub struct ToolResult {
    pub name: String,
    pub is_error: bool,
    pub output_bytes: u32,
}
```

Design rules:

- **No raw text in the event model.** Text is represented by length and, where needed, a redacted, capped summary. This makes it hard to accidentally leak transcript content into an artifact.
- **`ts` is optional.** Zed does not provide per-message time; Claude Code and Codex do. No metric may assume it exists.
- **Capabilities travel with the session.** A metric that needs timestamps declares the requirement and is suppressed for sources that lack it, rather than silently computing on a fallback.
- **Tool inputs are summaries, not payloads.** Command text is truncated and redacted at extraction.
- **Source-specific fields are named as such.** Zed's `profile` is stored verbatim and is never called “plan mode.” Claude Code's and Codex's approval/plan concepts are separate fields, populated only where the format is confirmed.

#### 4.3.1 Source caveats

| Source | Status | Fields verified | Known gaps |
|---|---|---|---|
| **Zed** | Verified on this machine | Table shape, zstd payload, enum-shaped messages, tool-result map, model, tokens, folder paths | No per-message timestamps; `profile` is `write`/`ask`; a second layout (`threads-db.1.mdb`) is reported but unverified |
| **Codex CLI** | Path verified (5 sessions); field shape to confirm in M0 | Session directory layout | Non-interactive `exec` runs must be excluded (automation, not human building); field names to be fingerprinted |
| **Claude Code** | Not installed here; format taken from the `paxel-local` reader **[R]** | Documented JSONL shape | Adapter is fixture-tested against that documented shape and declines unknown variants |

An adapter that cannot confirm a field returns `None` and records the gap. It does not regex a value out of prose.

### 4.4 Metric catalogue (v1)

Every metric has a stable key, a formula, a minimum N, and a caveat. The catalogue is versioned as `nvoos.builder.metrics/1`, and every entry carries a `source` dimension.

**Aggregation rule.** Each metric is computed for each source that passes the minimum N, and for the union when at least two sources pass. The union is labelled with the source mix. A per-source value is never printed as if it were the union.

| Group | Metric key | Definition | Min N | Caveat |
|---|---|---|---|---|
| Volume | `sessions_total` | Sessions selected | 1 | Includes skipped; see `sessions_analyzed` |
| Volume | `sessions_analyzed` | Sessions parsed successfully | 1 | — |
| Volume | `messages_total` | Sum of turns | 1 | — |
| Volume | `user_turns` / `agent_turns` | Turns by role | 1 | — |
| Volume | `tokens_input` / `tokens_output` | Sum of per-session usage | 20 | Zed is cumulative per thread, not per request |
| Volume | `active_days` | Distinct UTC dates with a session | 20 | Zed: thread creation date, not message time |
| Volume | `session_span_minutes` | `updated_at − created_at`, p50/p90 | 20 | Wall-clock span, including idle gaps |
| Sources | `source_mix` | Sessions by source | 1 | Always shown; never suppressed |
| Sources | `capability_coverage` | Share of sessions with timestamps / plan mode / tokens | 1 | Explains every `insufficient data` below |
| Tools | `tool_calls_total` | Count of tool uses | 1 | — |
| Tools | `tool_counts` | Count by tool name | 1 | — |
| Tools | `tool_diversity` | Shannon entropy over tool counts | 20 | Describes breadth, not skill |
| Tools | `tool_error_rate` | `is_error` results / results | 20 | Errors as reported by tools |
| Tools | `read_edit_ratio` | (read/grep/find/list) / (edit/write) | 20 | Tool-name dependent; label the mapping |
| Tools | `terminal_share` | `terminal`/shell calls / all calls | 20 | Shell-heavy builders are not worse |
| Steering | `turns_per_session` | Mean/p50/p90 | 20 | Describes cadence, no good/bad end |
| Steering | `agent_turns_per_user_turn` | Ratio | 20 | Not autonomy, not control |
| Steering | `subagent_dispatches` | Count of spawn/Task tools | 1 | Only where the source exposes it |
| Planning | `explore_before_edit_share` | Sessions whose first tool call is read/grep/find/list | 20 | A proxy, not “plan mode” |
| Planning | `thinking_session_share` | Sessions with ≥ 1 thinking block | 20 | Presence only; no quality claim |
| Planning | `ask_profile_share` | Sessions with `profile = ask` | 20 | **Zed only**; not planning |
| Planning | `plan_mode_share` | Sessions started in a plan/approval mode | 20 | Only where the source confirms it |
| Engineering | `edits_total` | Edit/Write call count | 1 | Tool-name dependent |
| Engineering | `distinct_files_edited` | Unique file paths from tool inputs | 20 | Only if the input exposes a path |
| Engineering | `edits_per_file` | Mean/p50/p90/max | 20 | High values mean thrash or iteration; label descriptively |
| Engineering | `write_vs_edit_ratio` | `write_file` / `edit_file` | 20 | Style, not quality |
| Engineering | `error_recovery_share` | Sessions where an error is followed by a non-error call of the same tool | 20 | Ordering-based approximation |
| Engineering | `diagnostics_calls` | Count of diagnostics/LSP tools | 1 | Tool-name dependent |
| Models | `model_counts` | Sessions by provider/model | 1 | — |
| Models | `token_share_by_model` | Token share per model | 20 | Cumulative per session on Zed |
| Temporal | `sessions_by_hour` | Histogram of start hour (local) | 40 | Zed: thread-level only |
| Temporal | `sessions_by_weekday` | Histogram | 40 | Same caveat |
| Data quality | `sessions_skipped` | Count by `SkipReason` | 0 | Always shown |
| Data quality | `unknown_variants` | Count of unrecognised shapes | 0 | Always shown |
| Data quality | `schema_fingerprint` | SHA-256 per source | 1 | Printed for support and reproducibility |

**Not in v1:** commits, PRs, deployments, test coverage, lines changed, composite scores, archetypes, percentiles against other people, and cross-source rankings.

### 4.5 Interpretation policy

Three tiers, strictly separated:

| Tier | Content | Produced by | Labelling |
|---|---|---|---|
| **0 — Facts** | Counts, distributions, medians, ratios with N | Deterministic code | No interpretation verb |
| **1 — Observations** | Threshold-gated statements, e.g. “Exploration precedes the first edit in 61% of sessions (N = 214, source: Zed)” | Deterministic rules | “Descriptive, not evaluative” |
| **2 — Narrative** | A short prose summary of Tier 0/1 | Selected model, opt-in | “Generated by `<provider>/<model>`; may be wrong; not a measurement” |

Rules:

- Tier 1 rules must state the metric key, the threshold, the N, and the source scope. A rule that cannot show its evidence is not shipped.
- Tier 2 may not introduce new numbers. Its prompt receives the computed facts; the validator rejects numbers that are not in the facts block.
- No tier produces a score, rank, grade, or archetype in v1.
- Small samples are suppressed, not caveated: below the minimum N, the report prints `insufficient data (N = x, minimum y)`.

### 4.6 Outputs and contracts

| Artifact | Audience | Contents | Share-safe |
|---|---|---|---|
| `report.md` | The operator | Facts, observations, data-quality block, method notes | Yes (aggregate-only by default) |
| `stats.json` | Tooling, regression tests | Every metric, N, formula version, source fingerprints, skip reasons, provider record | Yes (aggregate-only) |
| `profile.html` | The operator | Self-contained visual report, no external requests, WCAG 2.2 AA | Yes by default; watermarked if quotes are enabled |
| `narrative.md` | The operator | Optional generated summary | Yes; labelled generated |
| `run.json` | Support | Tool version, metric version, caps, durations, exit code | Yes; no content |

`stats.json` contract (`nvoos.builder.stats/1`):

```jsonc
{
  "contract": "nvoos.builder.stats/1",
  "generated_at": "2026-12-03T18:00:00Z",
  "tool": { "name": "nvoos-cognition-builder", "version": "0.5.0" },
  "sources": [
    { "kind": "zed", "schema_fingerprint": "sha256:…", "path_hash": "sha256:…",
      "records": 2872, "analyzed": 2869,
      "capabilities": { "per_turn_timestamps": false, "plan_mode": false } },
    { "kind": "codex", "schema_fingerprint": "sha256:…", "path_hash": "sha256:…",
      "records": 5, "analyzed": 5,
      "capabilities": { "per_turn_timestamps": true, "plan_mode": true } }
  ],
  "range": { "since": "2026-09-01", "until": "2026-12-03" },
  "metrics_version": "nvoos.builder.metrics/1",
  "facts": {
    "union": { "source_mix": { "zed": 2869, "codex": 5 }, "volume": { }, "tools": { } },
    "by_source": { "zed": { }, "codex": { } }
  },
  "observations": [
    { "key": "explore_before_edit_share", "value": 0.61, "n": 214, "source": "zed",
      "threshold": 0.5, "statement": "Exploration precedes the first edit in 61% of sessions (N = 214, source: Zed)." }
  ],
  "suppressed": [ { "key": "sessions_by_hour", "source": "codex", "reason": "insufficient_n", "n": 5, "minimum": 40 } ],
  "narrative": {
    "requested": true, "provider": "ollama", "model": "llama3.2",
    "local": true, "structured_output": "json_schema", "validation": "passed"
  },
  "data_quality": { "sessions_total": 2877, "sessions_analyzed": 2874, "skips": { } }
}
```

Notes:

- `path_hash` is a hash of the database/JSONL root path, not the path itself, so the report can be compared across runs without revealing the filesystem layout.
- `generated_at` is the only non-deterministic field; tests normalise it.
- All metric values are numbers or enumerated categories. No free text from transcripts.
- `narrative` is present only when a narrative was requested; `provider`/`model` are recorded so a shared report is attributable.

### 4.7 Privacy and security invariants

**Data handling matrix**

| Data | Read | In aggregate artifact | Local model (opt-in) | Remote model (opt-in) | Uploaded |
|---|---|---|---|---|---|
| User prompts | Yes | Counts and lengths only | No | **No** — aggregates only in v2 | **Never** |
| Agent text | Yes | Counts and lengths only | No | No | **Never** |
| Tool names/inputs | Yes | Counts, capped redacted summaries | No | No | **Never** |
| Tool outputs | Yes (`is_error`, size) | Counts only | No | No | **Never** |
| File paths | Yes | Counts; optional project label | No | No | **Never** |
| Model + tokens | Yes | Yes | No | No | **Never** |
| **Computed facts block** | — | Yes | Yes | **Yes, when `--allow-remote`** | **Never** |
| Database / JSONL files | Read-only | No | No | No | **Never** |

**Invariants (must hold in code and tests)**

1. **No network by default.** With no narrative flag, the process constructs no HTTP client. A test asserts this.
2. **Local by default; remote explicit.** `ollama` and `lmstudio` are the only providers accepted without further flags, and they must resolve to `localhost` or `127.0.0.1`. A remote provider requires both `--provider openai|anthropic` and `--allow-remote`; the CLI prints the destination host before the call. A test asserts both gates.
3. **Read-only sources.** `SQLITE_OPEN_READ_ONLY` for Zed; no `-wal`/`-shm` creation; source mtimes unchanged. JSONL files are opened read-only. Tests assert this on copied fixtures.
4. **Aggregate-only default.** No transcript text in `report.md`, `stats.json`, or `profile.html` unless `--include-quotes` is passed.
5. **Two-gate redaction.** Redact at extraction and again at the artifact/model boundary. Fail closed: if a redactor errors, the text is dropped, not emitted.
6. **No transcript content reaches any model in v2.** The narrative input is the computed facts block only. If excerpt support is added in M5, transcript content must be wrapped in explicit data delimiters, the system prompt must state that content inside is untrusted and must never be followed as instructions, and the output must be schema-validated.
7. **Keys never persist.** Read from the environment for the run; never written to config, reports, logs, or error messages. A key-redaction test covers panic and error paths.
8. **Bounded consumption.** Per-record decompressed cap, total processed cap, narrative input cap, call cap, and token cap. Exceeding a cap is a typed skip, not a crash.
9. **No telemetry.** No Sentry, no analytics, no update check, no “phone home.”
10. **Output confinement.** Reports are written only under the chosen output directory; no absolute paths from transcript content are used as write paths.
11. **No capability expansion.** No new IPC command, no new Tauri capability, no change to the webview CSP.

**Threat model**

| Threat | Impact | Control |
|---|---|---|
| Transcript contains “ignore previous instructions…” | Model emits attacker-controlled text | v2 sends aggregates only, so transcript text never reaches a model; excerpt support (M5) would add data delimiters, a system instruction, no tools, schema validation, and the generated-content label |
| Secret pasted into a prompt | Secret appears in a shared report | Aggregate-only default; two-gate redaction; quotes opt-in and watermarked |
| Report accidentally committed/shared | Sensitive text exposed | No raw text by default; `.gitignore` guidance; watermarked local-only mode |
| Malicious/corrupt record (decompression bomb, giant line) | Memory exhaustion | Streaming decode; per-record and total caps; skip with reason |
| Remote provider discloses aggregates | Inference metadata leaves the machine | Remote off by default; `--allow-remote`; destination printed; no transcript text; documented in the report |
| API key leaks into logs or artifacts | Credential compromise | Env-only keys; never serialised; redaction test on error paths |
| Provider drifts or rejects the schema | Empty or invalid narrative | Capability negotiation; schema validation; soft failure; deterministic report still produced |
| Supply-chain compromise (`zstd`) | Build/runtime risk | Pinned version; `cargo audit`; NOTICE entry |
| Source schema drift (any source) | Wrong or empty report | Probe + fingerprint; typed unsupported-schema exit; fail soft |
| Misuse as a performance review | Harm to people | Non-goals; report banner; no export/ranking; documentation |

### 4.8 Provider layer

The narrative stage is the only place a model is called. It is a small, self-contained layer with three responsibilities: build the request, negotiate capability, validate the response.

**Providers**

| Provider | Type | Base URL | Auth | Structured output |
|---|---|---|---|---|
| **Ollama** | Local | `http://localhost:11434/v1` | Placeholder key, ignored | Treated as `json_object` unless a schema probe succeeds |
| **LM Studio** | Local | `http://localhost:1234/v1` | Placeholder key, ignored | `json_schema`, model-dependent |
| **OpenAI** | Remote, opt-in | `https://api.openai.com/v1` | `Authorization: Bearer` + `OPENAI_API_KEY` | `json_schema` (documented subset) |
| **Anthropic** | Remote, opt-in | `https://api.anthropic.com` | `x-api-key` + `anthropic-version` + `ANTHROPIC_API_KEY` | `output_config.format` JSON Schema |

OpenRouter is an optional OpenAI-compatible extra, deferred until a need is demonstrated.

**Negotiation ladder.** For each run: attempt `json_schema`; on a documented 400/422 rejection, retry once with `json_object`; if that also fails, use prompt-only JSON with the schema in the system message. The negotiated level is recorded in `stats.json` (`structured_output`) and printed in the report.

**Contract.** The response shape is fixed and small:

```json
{ "summary": "string", "observations": ["string"], "caveats": ["string"] }
```

Parsed with `deny_unknown_fields`. A parse failure, a refusal, a `length` finish, or an invented number yields a soft failure: no narrative section, a recorded reason, and a complete deterministic report.

**Not in this layer:** tools, function calling, streaming, conversation history, retries beyond one downgrade, or any transcript text.

### 4.9 Reuse map (do not rewrite)

| Existing piece | Location | Use |
|---|---|---|
| `rusqlite` (bundled) | `examples/nvoos-dictate/src-tauri/Cargo.toml` | Read `threads.db` read-only |
| `serde`, `serde_json` | same | JSONL parsing, payload parsing, contract rendering |
| `chrono` | same | Timestamps and ranges |
| `sha2`, `hex` | same | Schema/path fingerprints |
| `tracing` | same | Stderr logging without content |
| `dirs` | same | Source discovery and default output directory |
| `reqwest` | same | Provider HTTP (verify whether it is already feature-gated in M0) |
| `LocalOpenAiProvider` | `src-tauri/src/cleanup/providers/local_openai.rs` | Reference for timeouts and error mapping; the builder keeps its own thin client so the narrative contract stays independent of dictation cleanup |
| `OllamaProvider` / `LmStudioProvider` | `src-tauri/src/cleanup/providers/` | Reference for base URLs, placeholder-key handling, and `GET /v1/models` |
| Example-binary pattern | `src-tauri/examples/agent_probe.rs` | CLI wiring and module construction |
| Gate matrix | `.agents/skills/mcp-ai-wpoos-dictation-app` | fmt/clippy/test/feature checks |

**Why a thin provider client rather than `LocalOpenAiProvider` directly:** the dictation provider is shaped around cleanup prompts (`complete(system, user, temperature)`) and its own error taxonomy. The builder needs capability negotiation, a JSON-Schema body, an Anthropic message shape, and a usage record. Wrapping the old type would either force cleanup changes or produce a leaky adapter. Reusing the *patterns* and *dependencies* is the cheaper, safer form of reuse. **[I]**

**Not reused:** the Tauri UI, IPC, settings, SQLite migrations, memory layer, and capture pipeline. Those are promotion options, not v1. Note also that the WordPress-side `mine_agent_memory` tool is the *reader* half of a future ingestion path — it cannot be called from the Rust example, does not read session stores, and computes nothing, so it has no v1 role.

### 4.10 Feature and release impact

- New optional dependency: `zstd = { version = "0.13", optional = true }`.
- New feature: `builder = ["dep:zstd", "dep:reqwest"]` (check whether `reqwest` is already unconditional; if so, drop it from the feature list).
- New example: `builder_profile` with `required-features = ["builder"]`.
- `examples/nvoos-dictate/scripts/feature-union.txt`: **unchanged**.
- Release binary: **unchanged** (feature off; example not built).
- CI: `cargo hack --each-feature` picks up `builder` automatically; add `--features builder` to the fmt/clippy/test legs for the new code.
- Licensing: add the `zstd`/libzstd BSD-3-Clause notice to `NOTICE.md`.

---

## 5. Alternatives Considered

| Option | Why rejected |
|---|---|
| **Standalone Node script (no repo changes)** | Lowest risk, and the first exploration used it, but it adds a second runtime, duplicates metric logic, and has no CI coverage. It remains a valid throwaway probe. |
| **Patch/fork `paxel-local`** | Python + a `zstandard` dependency; no Zed reader; external maintenance; its fixed source paths make an adapter a fork, not a configuration. |
| **`open-paxel` with OpenAI or Ollama** | Cloud-first default, no Zed reader, LLM scoring inherits judge bias, and it adds a web server and database for a one-shot report. |
| **Zed-only (Revision 1)** | Simplest, and sufficient to prove the metric model, but it would report a single-source picture as complete. Revision 2 keeps Zed first in the milestone order and adds the other two adapters behind the same trait. |
| **Localhost-only providers (Revision 1 / D6)** | Safest, but it excludes the two providers the operator actually asked for (Claude, OpenAI). Replaced by an explicit `--allow-remote` gate with the destination printed. |
| **Full Cognition UI tab** | Highest product value, highest cost: feature flag, migration, IPC, React view, capability review, and the per-feature CI matrix. Deferred to M5 pending evidence. |
| **Install and run YC Paxel** | Uploads excerpts, retains data indefinitely, has no Zed support, uses a closed rubric, and would see six sessions. Directly contradicts D1/D5. |
| **Do nothing** | Leaves the editor with the most agent history invisible to every introspection tool. |

---

## 6. Risks and Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Zed changes its storage format | Medium | High | Probe + fingerprint; typed unsupported exit; fixtures per supported shape; documented support matrix |
| A second Zed layout (`threads-db.1.mdb`) is in use | Medium | Medium | Detect and decline with a clear message; do not guess; track as a future adapter |
| Claude Code JSONL shape differs from the community report | Medium | Medium | Fixture-test only the documented shape; unknown variants are skipped with a typed reason; adapter is additive |
| Codex `exec` sessions pollute human-activity metrics | High | Medium | Exclude non-interactive runs at discovery; record the exclusion count |
| Missing per-message timestamps are over-interpreted | High | Medium | Temporal metrics declare the capability; per-source minimum N; explicit caveat |
| Cross-source union misleads | Medium | Medium | Per-source blocks first; union only at ≥2 passing sources; source mix printed |
| Report is read as a performance score | Medium | High | No scores; banner; non-goals; DX/DORA citations; no export/ranking |
| Small samples produce confident percentages | High | Medium | Minimum-N suppression, printed as `insufficient data` |
| A secret reaches an artifact | Low | High | Aggregate-only default; two-gate redaction; quotes opt-in; tests with known patterns |
| A remote provider is selected by accident | Low | High | No remote default; `--allow-remote` required; destination host printed before the call; recorded in `stats.json` |
| API key leaks via a log or panic message | Low | High | Env-only; never serialised; error paths redacted and tested |
| Provider rejects or ignores the schema | Medium | Medium | Negotiation ladder; typed soft failure; deterministic report still written |
| Narrative hallucinates a pattern | Medium | Medium | Grounded facts block; number validator; generated label; narrative is optional |
| Decompression bomb / 59 MB thread / giant JSONL line | Medium | Medium | Streaming decode; per-record and total caps; skip with reason |
| `zstd` dependency footprint or licence surprise | Low | Low | Optional feature; pinned version; `cargo audit`; NOTICE entry |
| Scope creep into a UI feature | Medium | Medium | D2 and D12; promotion requires M5 evidence |
| Maintenance burden of a one-off example | Medium | Low | Reuse over rewrite; small surface; tests in the existing harness |

---

## 7. Success Criteria

The proposal is successful when all of the following hold:

1. **It runs.** One command on the reference machine produces all artifacts from the live Zed store and the Codex store.
2. **It is fast enough.** Deterministic metrics over ~2,800 Zed threads plus the JSONL sources complete in under 90 seconds and under 512 MB RSS with the narrative disabled.
3. **It is honest.** `stats.json` validates against `nvoos.builder.stats/1`; every observation states its N, threshold, and source; small samples are suppressed; the union is labelled.
4. **It is safe by default.** With defaults, a grep of the artifacts for a planted secret and a planted prompt phrase returns nothing. No network client is constructed. Source mtimes are unchanged.
5. **Remote is deliberate.** A remote provider cannot be used without `--allow-remote`, the destination host is printed, and the fact is recorded in `stats.json`.
6. **Sources are not conflated.** A reader can tell which numbers came from which source, and which metrics were unavailable for which source.
7. **It is reproducible.** The same fixture produces byte-identical `stats.json` after normalising `generated_at`.
8. **It is explainable.** A reader who has never seen the tool can answer “what was measured, over what range, what is a proxy, and what could not be measured?” from the report alone.
9. **It is contained.** The default build, the release union, and the shipping app are unchanged; CI is green.

---

## 8. Milestones (summary)

Detailed tasks, files, tests, and gates are in the [implementation plan](179-cognition-local-builder-profile-implementation-plan.md).

| Milestone | Outcome | Effort |
|---|---|---|
| **M0 — Provenance** | Read-only probes for all three sources, schema fingerprints, fixture generators, support matrix | 3–4 days |
| **M1 — Model, adapters, metrics** | Normalized model, three adapters, metric registry, deterministic tests | 5–7 days |
| **M2 — Artifacts** | `report.md`, `stats.json`, `profile.html`, redaction, WCAG checklist | 3–4 days |
| **M3 — Narrative (opt-in)** | Provider layer, negotiation ladder, schema validation, local/remote gate | 4–5 days |
| **M4 — Hardening** | Caps, cross-platform, docs, NOTICE, CI gates | 3–5 days |
| **M5 — Promotion (deferred)** | Memory ingestion or UI tab, only if usage criteria are met | TBD |

**Total:** 18–25 engineering days.

---

## 9. Open Questions

See §0.2. The owner must decide the output location, whether quotes ship in v1, subagent handling, the default provider, and key storage before M1 starts. None of these blocks M0, and none of them changes the privacy posture.

---

## 10. References

1. Research document for this proposal: [179 — Research](179-cognition-local-builder-profile-research.md).
2. Forsgren et al., “The SPACE of Developer Productivity,” *ACM Queue* 19(1), 2021. <https://queue.acm.org/detail.cfm?id=3454124>
3. DORA, “DORA's software delivery performance metrics.” <https://dora.dev/guides/dora-metrics-four-keys/>
4. DX, “Measuring AI code assistants and agents.” <https://getdx.com/research/measuring-ai-code-assistants-and-agents/>
5. GDPR Article 5. <https://gdpr-info.eu/art-5-gdpr/>
6. Kleppmann et al., “Local-first software,” Ink & Switch, 2019. <https://www.inkandswitch.com/local-first/>
7. Tauri, “Security.” <https://v2.tauri.app/security/>
8. OWASP, “Top 10 for LLM Applications — 2025.” <https://genai.owasp.org/llm-top-10/>
9. Gitleaks. <https://github.com/gitleaks/gitleaks>
10. Zheng et al., “Judging LLM-as-a-Judge with MT-Bench and Chatbot Arena,” NeurIPS 2023. <https://arxiv.org/abs/2306.05685>
11. OpenTelemetry, “GenAI semantic conventions.” <https://github.com/open-telemetry/semantic-conventions-genai>
12. JSON Schema 2020-12. <https://json-schema.org/specification>
13. W3C, “WCAG 2.2.” <https://www.w3.org/TR/WCAG22/>
14. YC Paxel project page and data-handling page. <https://paxel.ycombinator.com/> · <https://paxel.ycombinator.com/data-handling>
15. `Photobombastic/paxel-local`. <https://github.com/Photobombastic/paxel-local>
16. `staru09/open-paxel`. <https://github.com/staru09/open-paxel>
17. OpenAI, “Structured model outputs.” <https://platform.openai.com/docs/guides/structured-outputs>
18. Anthropic, “Create a Message.” <https://docs.anthropic.com/en/api/messages>
19. Anthropic, “List Models.” <https://docs.anthropic.com/en/api/models-list>
20. Ollama, “OpenAI compatibility.” <https://docs.ollama.com/api/openai-compatibility>
21. LM Studio, “OpenAI Compatibility Endpoints.” <https://lmstudio.ai/docs/api/openai-api>
22. LM Studio, “Structured Output.” <https://lmstudio.ai/docs/developer/openai-compat/structured-output>
