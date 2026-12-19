# 179 — Research: Local Builder Profile for Zed Agent Sessions

**Date:** 2026-12-03
**Status:** Research complete — feeds Proposal 179
**Scope:** Standards, prior art, and empirical findings for a local-only analyzer of AI coding-agent sessions, with Zed as the first source.
**Related:** Proposal 127 (Cognition Memory Layer), Proposal 175 (Capture Studio), Proposal 174 (Polyglot boundary)

---

## 0. Method and evidence standard

This research combines three kinds of evidence, tagged throughout:

| Tag | Meaning |
|---|---|
| **[V]** | Verified directly: official specification fetched on 2026-12-03, or measured on the reference machine. |
| **[R]** | Reported: secondary source or community report; directionally reliable, not independently reproduced. |
| **[I]** | Inferred: a design consequence drawn from the evidence, not a claim about the world. |

Empirical measurements were taken on the reference PC (Windows 11) against Zed's live agent store while Zed was running. The database was opened **read-only** (`file:…?mode=ro`); no writes, no migrations, no network calls. Nothing in this document required uploading session content.

The purpose of the tag system is to keep the proposal honest: the measurement-standards literature is explicit that conflating observation with interpretation is how developer-metrics tools go wrong (see §4).

---

## 1. The measurement target: Zed's local session store

### 1.1 Locations

| Platform | Path | Evidence |
|---|---|---|
| Windows | `%LOCALAPPDATA%\Zed\threads\threads.db` | **[V]** verified on the reference machine |
| macOS | `~/Library/Application Support/Zed/threads/threads.db` | **[R]** community reports and Zed data-location discussion |
| Linux | `$XDG_DATA_HOME/zed/threads/threads.db`, else `~/.local/share/zed/threads/threads.db` | **[R]** community reports and Zed data-location discussion |

**Drift warning.** A 2026 Zed discussion reports some builds storing agent history as `threads-db.1.mdb` (an LMDB-style store) rather than the SQLite `threads.db` **[R]**. The adapter must therefore **probe, fingerprint, and fail soft**; it must never assume the SQLite layout is universal. This is a first-class risk, not an edge case.

### 1.2 SQLite schema (verified)

```sql
CREATE TABLE threads (
    id                 TEXT,
    summary            TEXT,
    updated_at         TEXT,
    data_type          TEXT,
    data               BLOB,
    parent_id          TEXT,
    folder_paths       TEXT,
    folder_paths_order TEXT,
    created_at         TEXT
);
```

Measured on the reference machine, 2026-12-03 **[V]**:

| Property | Value |
|---|---|
| Threads | 2,872 |
| Database size | 1.28 GB |
| `data_type` values | `zstd` for 2,872 / 2,872 |
| Blob size (compressed) | min 498 B · avg 436,636 B · max 59,377,779 B |
| Date range (`created_at`) | 2026-01-14 → 2026-12-03 |
| Threads with `folder_paths` | 2,865 / 2,872 |

The 59 MB maximum matters: a naive “decompress everything into memory” design will fail on real data. Streaming decode plus a hard cap is required (see implementation plan, M4).

### 1.3 Payload encoding and shape (verified)

`data` is Zstandard-compressed (`28 b5 2f fd`), not JSON. Decompressed, a thread is a JSON object with these top-level keys:

```text
title, messages, updated_at, detailed_summary, initial_project_snapshot,
cumulative_token_usage, request_token_usage, model, profile, subagent_context,
speed, thinking_enabled, thinking_effort, draft_prompt, ui_scroll_position,
sandboxed_terminal_temp_dir, sandbox_grants, version
```

`messages` is an array of **externally tagged Rust enums**, not `{role, content}` objects:

```jsonc
{ "User":  { "id": "…", "content": [ … ] } }
{ "Agent": { "content": [ … ], "tool_results": { … }, "reasoning_details": [ … ] } }
```

Content variants observed **[V]**:

| Variant | Shape | Notes |
|---|---|---|
| `Text` | JSON string | User prompts and agent replies |
| `Thinking` | `{ text, signature }` | Presence is a useful signal; text is model reasoning |
| `ToolUse` | `{ id, name, raw_input, input, is_input_complete, thought_signature }` | `input` is a tagged value; tool name is stable |
| `Mention` | object | 6 occurrences in the 300-thread sample |

Tool results are a **map**, not an array **[V]**:

```jsonc
{ "tool_use_id": "…", "tool_name": "directory_tree", "is_error": true, "content": …, "output": … }
```

This is the single most valuable field for engineering-quality signals: `is_error` gives an error rate directly, and `tool_name` lets errors be attributed to a tool.

Other verified fields:

- `model`: `{ provider, model }` — e.g. `{ "provider": "deepseek", "model": "deepseek-v4-pro" }`.
- `profile`: `write` or `ask`. In the 300-thread sample: 288 `write`, 12 `ask`. **This is not Zed “plan mode.”** It must not be labelled as planning.
- `cumulative_token_usage`: `{ input_tokens, output_tokens }`; present on 300/300 sampled threads.
- `folder_paths`: repo/workspace attribution; present on 2,865/2,872 threads **[V]**.
- `request_token_usage`: an object, **not** a timestamped series **[V]**. It cannot be used for per-message timing.
- `detailed_summary`: present on only 2/300 sampled threads **[V]** — do not depend on it.

### 1.4 What the data supports — and what it does not

**Supported [V]:**

- User prompts and agent text (with lengths and ordering).
- Tool calls: name, input, completeness.
- Tool outcomes: `tool_name`, `is_error`, output.
- Model and provider mix per thread.
- Input/output tokens per thread.
- Thread-level span (`created_at` → `updated_at`).
- Workspace/repo attribution via `folder_paths`.
- Presence of reasoning (`Thinking`) and subagent context.

**Not supported [V]:**

- **Per-message timestamps.** No `timestamp`/`created_at` field exists at message or content level. Temporal metrics are therefore thread-level only. “Night owl” claims would be an artefact of thread creation time, not actual working hours.
- **Plan mode.** `profile` is `write`/`ask`; there is no plan artefact to detect.
- **Commits, PRs, deployment outcomes.** The store contains no git history. Any velocity claim tied to shipped code requires a separate git adapter, which is out of scope for v1.
- **Test coverage.** Test *runs* may be inferred from terminal command text; coverage cannot.

### 1.5 Volume sample

A random sample of 300 threads (blobs < 2 MB compressed) **[V]**:

| Metric | Value |
|---|---|
| Parsed successfully | 300 / 300 |
| Threads with > 10 messages | 246 / 300 |
| Threads with at least one `ToolUse` | 292 / 300 |
| Messages | 25,982 |
| User-authored text | 9,354,026 characters |
| Threads with token usage | 300 / 300 |

Top tools across the sample: `terminal` (11,479), `read_file` (6,605), `edit_file` (3,836), `grep` (3,397), `write_file` (1,042). This is a genuinely tool-heavy corpus — unlike the six Codex/Gemini sessions Paxel would find on the same machine.

### 1.6 Sensitivity of the source

The store contains prompts, agent reasoning, command text, file paths, and tool outputs. It may contain credentials pasted by a user, client names, customer data, or unreleased product details. Treat every blob as **sensitive personal data** even though it lives on the same machine. Redaction and aggregate-only artifacts are not optional hardening; they are part of the data model.

---

## 2. Prior art

### 2.1 YC Paxel

**What it does.** A free YC experiment that reads local Claude Code, Codex CLI, Cursor, opencode, Gemini CLI, VS Code Copilot, and Antigravity transcripts, runs an analysis in Docker, and produces a “builder profile” with archetypes, scores, decision patterns, and a growth edge. It is primarily a signal for YC Startup School applications **[V]** (project page, 2026-12-03).

**Data handling.** YC's own page states that file bodies stay local, but the upload includes per-session narratives, bounded tool-use summaries (file paths, truncated command text, action types), first-prompt excerpts, user-highlight quotes, steering traces, behavioural signals, git metadata (commit subjects/authors, numstat, remotes), and session metadata. Upload data is stored **indefinitely**, and allowlisted YC admins can access all uploads **[V]** (Paxel data-handling page, last updated October 2026).

**Controversy.** The launch framed the tool as “your code never leaves your machine.” Security researchers and HN commenters argued that prompt excerpts and tool-call payloads are source-adjacent IP, and that `curl | bash` plus a home-directory mount is an unusually broad trust request **[R]**. A later front-page post documented a verification weakness in the scoring pipeline **[R]**. Reporting also described deleted promotional posts **[R]**. Regardless of intent, the episode established a durable lesson: **“local analysis” is not the same promise as “no upload,” and users read the first phrase as the second.**

**Zed coverage.** None. Zed is absent from the supported-tools list **[V]**. On the reference machine, Paxel would find roughly five Codex sessions and one Gemini session — not the ~2,872 Zed threads where the actual work happened.

### 2.2 `Photobombastic/paxel-local`

A stdlib-only Python recreation: no network calls, no LLM required, rule-based metrics, `profile.html` / `report.md` / `stats.json` outputs, MIT, with an adversarial test suite **[V]** (README, 2026-12-03).

Two lessons are directly transferable:

1. **A reversed metric is worse than no metric.** The author documents a former “Steering” axis computed as `15 − actions_per_prompt`, which scored a highly autonomous senior engineer 1/10. The fix was to stop scoring steering and **describe** it instead. This proposal adopts that rule.
2. **The counts are facts; the verdicts are opinions.** The README explicitly separates measured counts from interpretive labels, and keeps adversarial profiles (“a spammer must not out-score a shipper”) as regression tests. This proposal adopts both.

Its limitation for this task: it reads fixed source paths and has no Zed reader; extending it means a Python + zstd path and a fork to maintain.

### 2.3 `staru09/open-paxel`

A Python + FastAPI + React app that reads Claude Code sessions and uses an OpenAI-compatible model (OpenAI, OpenRouter, or Ollama) for narratives and decision extraction, storing results locally in SQLite **[V]** (README, 2026-12-03). It demonstrates that local-model narratives are practical, but it adds an LLM dependency, a web server, and a scoring layer that inherits LLM-judge bias. It also has no Zed reader.

### 2.4 The transferable conclusion

No existing tool measures Zed. The two credible open-source clones agree on the important parts — **local-first, facts before verdicts, adversarial invariants** — and disagree on whether to add LLM scoring. This proposal sides with the rule-based core plus an **opt-in** narrative layer.

---

## 3. Why measure at all

The original motivation is introspection: an individual developer wants to see how they actually work with agents, not how they imagine they work. That is a legitimate use of personal data and a very different use from performance evaluation.

The standards reviewed below repeatedly warn that the same data becomes harmful the moment it is used to rank people, set targets, or feed a management dashboard. The design therefore has to encode the intended use, not merely state it.

---

## 4. Measurement standards

### 4.1 SPACE framework

Forsgren, Storey, Maddila, Zimmermann, Houck, and Butler, “The SPACE of Developer Productivity” (ACM Queue, 2021; Communications of the ACM) **[V]**.

SPACE defines five dimensions — **S**atisfaction and well-being, **P**erformance, **A**ctivity, **C**ommunication and collaboration, and **E**fficiency and flow — and argues explicitly that productivity cannot be captured by a single metric. It also distinguishes individual, team, and system levels of analysis.

**Design consequence [I]:** report multiple dimensions, never a composite; make the unit of analysis explicit (the individual operator); never present activity counts as performance.

### 4.2 DORA software-delivery metrics

DORA's current model has five metrics: change lead time, deployment frequency, failed deployment recovery time, change fail rate, and deployment rework rate. The guide lists explicit “common pitfalls,” including **setting metrics as a goal** (explicitly invoking Goodhart's law), **having one metric to rule them all**, **making disparate comparisons**, and **competing** against other teams **[V]** (dora.dev, updated 2026-01-05).

**Design consequence [I]:** no targets, no league tables, no cross-person comparison, and no claim that session metrics measure delivery performance. Where a proxy is used, label it as a proxy.

### 4.3 DX AI Measurement Framework

DX proposes three dimensions for AI tooling — **utilization, impact, and cost** — combining direct measures (e.g. time saved) with indirect longitudinal measures. Its rollout guidance is unusually direct: do not use these metrics for individual performance evaluation; do not issue top-down mandates; code-generation volume is especially easy to game; and treat agents as extensions of the teams that direct them **[V]** (getdx.com research article, 2026).

**Design consequence [I]:** utilization/usage metrics are safe to report; impact claims require longitudinal data this tool does not have; the report must carry an explicit “not for performance evaluation” statement; agent work should be attributed to the operator, not scored separately.

### 4.4 Synthesis: six rules for this tool

| Rule | Statement | Source |
|---|---|---|
| R1 | **Facts before verdicts.** Counts and distributions are measured; interpretations are labelled and opt-in. | SPACE, paxel-local |
| R2 | **No composite score.** No 0–10, no single “builder score,” no archetype ranking. | SPACE, DORA, DX |
| R3 | **Suppress small samples.** Below a minimum N, report “insufficient data,” not a percentage. | paxel-local caveats |
| R4 | **No cross-person comparison.** The tool profiles its own operator only. | DORA, DX |
| R5 | **Version the metrics.** Formula changes are breaking changes. | Repo contract convention |
| R6 | **No targets and no evaluation export.** The report is not a performance review. | DORA, DX |

---

## 5. Privacy and security standards

### 5.1 GDPR Article 5

The six principles: lawfulness/fairness/transparency, purpose limitation, data minimisation, accuracy, storage limitation, and integrity/confidentiality, plus accountability **[V]** (gdpr-info.eu/art-5-gdpr, fetched 2026-12-03).

**Design consequence [I]:** define the purpose (personal introspection), read only what the report needs, keep reports local, delete on request, and document the data flow in the artifact itself. Note that the tool never acts as a data controller for a third party because there is no upload path.

### 5.2 Local-first software

Kleppmann et al., “Local-first software: you own your data, in spite of the cloud” (Ink & Switch, 2019) **[V]** (essay). The seven ideals include: no spinners, work is not trapped on one device, the network is optional, seamless collaboration, the long now, **security and privacy by default**, and **you retain ultimate ownership and control**.

**Design consequence [I]:** the network is not merely optional — in v1 it is absent unless the operator explicitly enables a localhost model. Ownership means plain files the user can inspect, move, diff, and delete.

### 5.3 Tauri trust boundaries

Tauri's security model separates the Rust core (full system access) from the webview (access only through capability-scoped IPC), with CSP and an optional isolation pattern **[V]** (v2.tauri.app/security, fetched 2026-12-03).

**Design consequence [I]:** the analyzer lives in the Rust core, not the webview. The HTML report is a static file with a restrictive CSP meta tag and no external requests. No new IPC command is added in v1, so no new capability surface is created.

### 5.4 OWASP Top 10 for LLM Applications (2025)

The 2025 list: LLM01 Prompt Injection, LLM02 Sensitive Information Disclosure, LLM03 Supply Chain, LLM04 Data and Model Poisoning, LLM05 Improper Output Handling, LLM06 Excessive Agency, LLM07 System Prompt Leakage, LLM08 Vector and Embedding Weaknesses, LLM09 Misinformation, LLM10 Unbounded Consumption **[V]** (genai.owasp.org/llm-top-10, fetched 2026-12-03).

Mapping to this design:

| Risk | Relevance | Mitigation |
|---|---|---|
| LLM01 Prompt Injection | Transcripts contain tool outputs that may contain adversarial text | Treat all transcript text as untrusted data; delimit it; instruct the model that data is not instructions; no tools; validate output |
| LLM02 Sensitive Information Disclosure | Prompts may contain secrets | Redact before any artifact or model call; aggregate-only default |
| LLM05 Improper Output Handling | Model output could contain HTML/script | Escape everything; no model output in HTML without sanitisation |
| LLM06 Excessive Agency | Narrative model must not act | No tool/function calling; display-only text |
| LLM07 System Prompt Leakage | Do not put secrets in system prompts | No secrets or keys in prompts |
| LLM08 Vector/Embedding Weaknesses | Only if memory ingestion is added in M5 | Defer; treat embeddings as sensitive |
| LLM09 Misinformation | Model may invent patterns | Ground in computed aggregates; label as generated; no new numbers |
| LLM10 Unbounded Consumption | Token cost/latency | Caps on input chars, calls, and total tokens |

### 5.5 Secret redaction

Gitleaks is a widely used SAST secret scanner built from regex rules for API keys, tokens, private keys, and connection strings **[V]** (github.com/gitleaks/gitleaks). Its rule families are a useful baseline even if the implementation ships a smaller curated set.

**Design consequence [I]:** apply redaction at extraction time and again at the output boundary (fail-closed), matching the two-gate pattern used elsewhere in this repo. Never rely on the LLM to redact.

---

## 6. LLM quality standards

### 6.1 LLM-as-a-judge is biased

Zheng et al., “Judging LLM-as-a-Judge with MT-Bench and Chatbot Arena” (NeurIPS 2023 Datasets & Benchmarks) documents **position bias, verbosity bias, and self-enhancement bias**, plus limited reasoning ability. Strong judges reach over 80% agreement with human preferences — roughly human–human agreement, but not infallible **[V]** (arXiv:2306.05685).

**Design consequence [I]:** never let an LLM produce the metrics. If a narrative is generated, it is a summary of already-computed facts, clearly labelled, with the deterministic report remaining the source of truth. Long, verbose sessions must not be rewarded for verbosity.

### 6.2 OpenTelemetry GenAI semantic conventions

The GenAI conventions have moved to `open-telemetry/semantic-conventions-genai`; semantic-conventions v1.42.0 deprecated the `gen_ai.*` definitions in the main repository **[R]** (DEV Community summary; GitHub repository). The attribute family (`gen_ai.operation.name`, `gen_ai.request.model`, `gen_ai.usage.input_tokens`, `gen_ai.usage.output_tokens`, and related fields) is the closest vendor-neutral vocabulary for agent telemetry.

**Design consequence [I]:** borrow the naming discipline — stable, vendor-neutral field names, explicit units, and a versioned schema — without claiming OTel conformance.

### 6.3 JSON Schema 2020-12

JSON Schema draft 2020-12 is the current specification for validating JSON documents **[V]** (json-schema.org). The repo already uses namespaced contract IDs such as `nvoos.capture.session/1`; this proposal follows that convention with `nvoos.builder.stats/1`.

**Design consequence [I]:** publish a JSON Schema for `stats.json` and enforce it in CI with a contract test.

### 6.4 Accessibility

WCAG 2.2 (W3C Recommendation) defines the POUR principles and three conformance levels; AA is the usual organisational target **[V]** (w3.org/TR/WCAG22).

**Design consequence [I]:** the HTML report uses semantic HTML, a language attribute, keyboard-reachable disclosure elements, text labels in addition to colour, and AA contrast. No JavaScript is required to read the report.

---

## 7. Decision implications

| Standard | Decision | Enforcement point |
|---|---|---|
| SPACE / DORA / DX | No composite score; facts + labelled observations | Metric engine and report renderer |
| DORA / DX | No targets, no cross-person comparison, no evaluation export | CLI surface; report banner; docs |
| paxel-local | Steering described, not scored | Metric catalogue |
| GDPR Art. 5 | Purpose limitation, minimisation, storage limitation | Read-only adapter; aggregate-only artifacts; `--purge` |
| Local-first | Network absent unless explicitly enabled | Provider gate; no telemetry |
| Cross-source | One normalized model; no false equivalence | Adapter trait; per-source caveats in every report |
| Tauri | Core-side analysis; static CSP-restricted HTML | Module placement; report template |
| OWASP LLM | Transcripts untrusted; redaction; no tools; output validation | Narrative module; redaction module |
| LLM-as-judge | Model never produces metrics | Narrative contract |
| OTel GenAI / JSON Schema | Stable, versioned, vendor-neutral contracts | `nvoos.builder.stats/1` + schema test |
| WCAG 2.2 AA | Accessible static report | HTML template + manual checklist |

---

## 8. Provider and source standards (Revision 2)

Revision 2 widens the scope from one source (Zed) and two local providers (Ollama, LM Studio) to **three sources** (Zed, Claude Code, Codex CLI) and **four providers** (Ollama, LM Studio, OpenAI, Anthropic), with OpenRouter as an optional OpenAI-compatible extra. The constraints below are taken from the providers' current documentation, fetched 2026-12-03.

### 8.1 Source matrix

| Source | Location | Format | Status | Notes |
|---|---|---|---|---|
| **Zed** | Windows `%LOCALAPPDATA%\Zed\threads\threads.db`; macOS `~/Library/Application Support/Zed/threads/threads.db`; Linux `$XDG_DATA_HOME/zed/threads/threads.db` | SQLite + Zstandard | v2, verified | Payload is a Rust-serialised enum; no per-message timestamps |
| **Claude Code** | `~/.claude/projects/**/*.jsonl` | JSONL | v2 **[R]** | Format documented by the `paxel-local` reader; not present on the reference machine. Claude **Desktop** is installed here, but its IndexedDB store is a different application and is **not** a source |
| **Codex CLI** | `~/.codex/sessions/**/*.jsonl` | JSONL | v2 **[V]** path | 5 sessions on the reference machine; exclude non-interactive `source:"exec"` runs (automation, not human building) |
| Gemini CLI | `~/.gemini/tmp/**/chats/*.jsonl` | JSONL | Later | 1 chat on the reference machine |
| opencode | `~/.local/share/opencode` | SQLite | Later | Not present |
| Cursor | `state.vscdb` + `~/.cursor/projects/**/agent-transcripts` | SQLite + JSONL | Later | Not present |

Source rules:

- Every source normalises into the same `Session`/`Turn` model; no metric may depend on a source-specific field without declaring a capability requirement. A missing capability suppresses the metric; it never triggers a guessed fallback.
- Source-specific capabilities are recorded per session (`per_turn_timestamps`, `plan_mode`, `tool_results`, `token_usage`, `subagents`).
- Cross-source comparisons are not presented as equivalent; the report labels the source mix.
- A source that fails to parse is skipped with a typed reason, never guessed.

### 8.2 Provider matrix

| Provider | Type | Base URL | Auth | Model discovery | Structured output |
|---|---|---|---|---|---|
| **Ollama** | Local | `http://localhost:11434/v1` | Placeholder key accepted/ignored | `GET /v1/models` | `response_format` supported; JSON-schema adherence is model-dependent, so treat as `json_object` unless verified |
| **LM Studio** | Local | `http://localhost:1234/v1` | Placeholder key accepted/ignored | `GET /v1/models` | `response_format: { type:"json_schema", json_schema:{ name, strict, schema } }` |
| **OpenAI** | Remote | `https://api.openai.com/v1` | `Authorization: Bearer` | `GET /v1/models` | `response_format: { type:"json_schema", json_schema:{ name, strict:true, schema } }`; a documented JSON-Schema subset |
| **Anthropic** | Remote | `https://api.anthropic.com` | `x-api-key` (Bearer also documented) + `anthropic-version` | `GET /v1/models` | `output_config: { format: { type:"json_schema", schema } }` on the Messages API |
| OpenRouter (optional) | Remote | `https://openrouter.ai/api/v1` | `Authorization: Bearer` | `GET /v1/models` | Model-dependent; capability-negotiate |

### 8.3 OpenAI-compatible contract (Ollama, LM Studio, OpenAI, OpenRouter)

- **Endpoint:** `POST {base_url}/chat/completions`; non-streaming for this tool.
- **Body:** `model`, `messages` (system + user), `temperature`, `max_tokens`, and `response_format` when supported.
- **Structured output:** `response_format: { type: "json_schema", json_schema: { name, strict: true, schema } }`. OpenAI documents a supported JSON-Schema subset: root must be an object, all fields required, `additionalProperties: false`, up to 5,000 properties and 10 nesting levels, 120,000 schema characters, 1,000 enum values. The root must not be `anyOf` **[V]**.
- **Fallback chain:** `json_schema` → `json_object` → prompt-only JSON + validation. A provider that rejects the schema is downgraded for the run, not failed.
- **Response parsing:** `choices[0].message.content`; handle `refusal`, `finish_reason: "length"`, and missing content explicitly. Never parse a partial object as success **[V]**.
- **Usage:** `usage.prompt_tokens` / `completion_tokens` when present; otherwise record unknown.

### 8.4 Anthropic Messages contract

- **Endpoint:** `POST https://api.anthropic.com/v1/messages`.
- **Headers:** `x-api-key: <key>` (Bearer is also shown in current docs), `anthropic-version: 2026-10-21`, `content-type: application/json` **[V]**.
- **Body:** `model`, `max_tokens` (required), `system`, `messages: [{ role: "user", content: … }]`, and `output_config: { format: { type: "json_schema", schema } }` **[V]**.
- **Response:** `content[]` blocks; concatenate `text` blocks; check `stop_reason` (`end_turn`, `max_tokens`, `refusal`, `tool_use`, …) and `usage.input_tokens` / `output_tokens` **[V]**.
- **Models:** `GET /v1/models` with the same version header; returns `data[].id` and lifecycle metadata **[V]**.

### 8.5 Ollama and LM Studio specifics

- Both accept an arbitrary API key on the local server; Ollama's documentation uses `apiKey: "ollama"` and states the key is required but ignored **[V]**.
- Ollama supports `/v1/chat/completions`, `/v1/responses` (non-stateful), and `/v1/models`; `response_format` is listed, but the docs describe JSON mode rather than guaranteed schema adherence **[V]**. Treat Ollama as `json_object` by default.
- LM Studio explicitly supports OpenAI-style structured output via `response_format.json_schema`, using llama.cpp grammars for GGUF and Outlines for MLX; it warns that models below ~7B may not support structured output **[V]**.
- Neither local provider receives transcript text in v2; they receive the aggregate facts block only.

### 8.6 What “Zed” and “ChatGPT” mean here

- **Zed is a source, not a provider.** Zed does not expose a local model API for other applications. If the operator wants the same model Zed uses, they configure the same underlying provider (Ollama, LM Studio, OpenAI, Anthropic) in the builder. **[I]**
- **Codex CLI is a source.** Its sessions are normalised like any other source. **ChatGPT (the consumer subscription) is not an API.** An OpenAI API key is required for the `openai` provider; a ChatGPT Plus/Pro plan cannot be used as an API credential. **[V]** (OpenAI separates ChatGPT plans from API billing.)
- **“Codex/ChatGPT” therefore maps to two different things:** the Codex CLI session store (source) and the OpenAI API (provider).

### 8.7 Cross-provider safety rules

1. **Aggregate facts only.** The provider receives the computed metrics, observations, and caveats, never prompts, agent text, tool output, or file contents.
2. **Remote is opt-in.** `--narrative remote` requires `--allow-remote`; local providers are the default when narrative is enabled.
3. **Keys never persist.** Read from the environment or the OS keychain; never write to `config.json`, reports, logs, or error messages.
4. **Capabilities are negotiated.** A provider that cannot do `json_schema` is downgraded, not trusted.
5. **Always validate.** Even a schema-constrained response is parsed into a typed struct with `deny_unknown_fields`; validation failure is soft (no narrative) and recorded.
6. **Bound consumption.** Input cap, output cap, one retry, timeout, and a per-run token budget; 429 honours `Retry-After`.
7. **No tools, no agency.** The narrative call has no tool/function definitions and cannot act.
8. **Source content stays local.** Remote providers receive no transcript text in v2; excerpt support is an M5 decision with its own threat model.

### 8.8 Provider references

- OpenAI, “Structured model outputs.” <https://platform.openai.com/docs/guides/structured-outputs>
- Anthropic, “Create a Message.” <https://docs.anthropic.com/en/api/messages>
- Anthropic, “List Models.” <https://docs.anthropic.com/en/api/models-list>
- Ollama, “OpenAI compatibility.” <https://docs.ollama.com/api/openai-compatibility>
- LM Studio, “OpenAI Compatibility Endpoints.” <https://lmstudio.ai/docs/api/openai-api>
- LM Studio, “Structured Output.” <https://lmstudio.ai/docs/developer/openai-compat/structured-output>
- OpenRouter, “API Reference.” <https://openrouter.ai/docs/api-reference/overview>

---

## 9. References

1. Forsgren, N., Storey, M.-A., Maddila, C., Zimmermann, T., Houck, B., Butler, J. “The SPACE of Developer Productivity.” *ACM Queue* 19(1), 2021. <https://queue.acm.org/detail.cfm?id=3454124>
2. DORA. “DORA's software delivery performance metrics.” <https://dora.dev/guides/dora-metrics-four-keys/> (updated 2026-01-05)
3. Noda, A., Tacho, L. “Measuring AI code assistants and agents.” DX, 2026. <https://getdx.com/research/measuring-ai-code-assistants-and-agents/>
4. GDPR Article 5 — Principles relating to processing of personal data. <https://gdpr-info.eu/art-5-gdpr/>
5. Kleppmann, M., et al. “Local-first software: you own your data, in spite of the cloud.” Ink & Switch, 2019. <https://www.inkandswitch.com/local-first/>
6. Tauri. “Security.” <https://v2.tauri.app/security/>
7. OWASP. “Top 10 Risk & Mitigations for LLMs and Gen AI Apps — 2025.” <https://genai.owasp.org/llm-top-10/>
8. Gitleaks. <https://github.com/gitleaks/gitleaks>
9. Zheng, L., et al. “Judging LLM-as-a-Judge with MT-Bench and Chatbot Arena.” NeurIPS 2023 Datasets & Benchmarks. <https://arxiv.org/abs/2306.05685>
10. OpenTelemetry. “GenAI semantic conventions.” <https://github.com/open-telemetry/semantic-conventions-genai>
11. JSON Schema. “JSON Schema 2020-12.” <https://json-schema.org/specification>
12. W3C. “Web Content Accessibility Guidelines (WCAG) 2.2.” <https://www.w3.org/TR/WCAG22/>
13. YC Paxel. <https://paxel.ycombinator.com/> and <https://paxel.ycombinator.com/data-handling>
14. `Photobombastic/paxel-local`. <https://github.com/Photobombastic/paxel-local>
15. `staru09/open-paxel`. <https://github.com/staru09/open-paxel>
16. Zed data locations discussion. <https://github.com/zed-industries/zed/discussions/20123>
17. Zed agent-history storage discussion (LMDB variant report). <https://github.com/zed-industries/zed/discussions/32335>
18. OpenAI, “Structured model outputs.” <https://platform.openai.com/docs/guides/structured-outputs>
19. Anthropic, “Create a Message.” <https://docs.anthropic.com/en/api/messages>
20. Anthropic, “List Models.” <https://docs.anthropic.com/en/api/models-list>
21. Ollama, “OpenAI compatibility.” <https://docs.ollama.com/api/openai-compatibility>
22. LM Studio, “OpenAI Compatibility Endpoints.” <https://lmstudio.ai/docs/api/openai-api>
23. LM Studio, “Structured Output.” <https://lmstudio.ai/docs/developer/openai-compat/structured-output>

---

## 10. Bottom line

The data is available, rich, and local. The standards are clear: measure many things, score nothing, suppress small samples, never upload by default, never compare people, and label every interpretation. Revision 2 adds three sources and four providers without changing that shape: sources are normalised, never equated; providers receive aggregates, never transcripts; remote providers are opt-in and never the default.

Two questions remain, and neither is technical. First, whether a one-shot report is worth 18–25 days of engineering when the same numbers can be produced by a throwaway probe; the proposal answers this with a gated example binary that earns promotion on evidence. Second, which provider the operator will prefer in practice; that is a preference, not a design constraint, and the tool therefore ships with no default provider.

The Zed schema is the only real technical risk, and it is handled by a fingerprint-and-decline adapter rather than a guess.
