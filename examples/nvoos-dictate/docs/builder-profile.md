# Builder profile (Proposals 179–180)

A **one-shot, read-only** analyser over local AI coding-agent sessions. It reads
Zed, Codex CLI, and Claude Code stores, computes a deterministic metric
catalogue, and writes a share-safe report.

It is **not** a service: one command reads the stores, writes the artifacts, and
exits. Nothing stays resident, nothing watches files, and nothing is uploaded.

> **What this is not.** Not a performance review, not a score, not a grade, not
> a comparison to anyone else, and not a prediction of code quality. It is a
> mirror. Observations describe; they do not evaluate.

---

## Quick start

```bash
cd examples/nvoos-dictate/src-tauri

# 1. Inventory the stores (writes nothing, no network)
cargo run --features builder --example builder_profile -- --probe

# 2. Produce the report (no narrative, no network)
cargo run --features builder --example builder_profile

# 3. Optional narrative through a local model
cargo run --features builder --example builder_profile -- \
  --narrative --provider ollama --model llama3.2
```

`builder` is **not** in `scripts/feature-union.txt` and is never built by the
release workflow. The shipping app is unchanged.

---

## In-app panel (Proposal 180)

Cognition ships a **Builder** tab when the `builder` feature is compiled in. It has been part of the release union since 2026-12-03 (measured binary delta 1.28 MiB). The tab is a pure consumer of `nvoos.builder.stats/1`: it reads the `stats.json` the engine writes and renders it, and computes no metric of its own.

| State | What it shows |
|---|---|
| Idle | the sources found on this machine, their paths, and the run options |
| Running | a phase label, a determinate bar while reading sources, and **Cancel** |
| Done | summary cards, per-source and union metric tables, observations, suppressed metrics, the narrative (if any), and Open report / Reveal folder / Copy path / Purge |
| Cancelled | “Cancelled — nothing was written.” |
| Error | the typed error message, verbatim |

**What the panel cannot do.** It has no `include_quotes` field, no setting, and no IPC path. A desktop app is where an accidental quote-producing click would happen, so the GUI is structurally incapable of writing transcript text; quotes remain a CLI-only flag.

**Cancellation.** The run is off the UI thread. Cancel sets a flag the adapters poll between records, and a cancelled run returns before `write_artifacts`, so the output directory is empty or absent — never partial.

**Remote narrative.** Selecting OpenAI or Anthropic requires a consent checkbox that names the host. Ollama and LM Studio are loopback and need no consent.

**Where reports live.** `dirs::data_dir()/nvoos-dictate/builder/<UTC stamp>/`, the same default the CLI uses. The last successful run is remembered so the panel can reopen it without re-running.

**Accessibility.** Tables carry captions and scoped headers; the progress bar carries `aria-valuetext`; phase changes are announced in a polite live region; focus moves to the results heading on completion; nothing is encoded by colour alone.

### Panel vs CLI

The CLI remains the scriptable surface and the only one that can emit quotes. The panel is the discoverable one. `profile.html` is the shareable artifact; the panel links to it rather than re-rendering it.

## Artifacts

Written to `--out` (default: `%APPDATA%\nvoos-dictate\builder\<timestamp>` on
Windows, or the platform equivalent under the app data directory).

| File | Audience | Contents |
|---|---|---|
| `report.md` | You | Facts, observations, data quality, method notes |
| `profile.html` | You | The same content, self-contained and accessible |
| `stats.json` | Tooling | Every metric with its N, plus skips and providers |
| `run.json` | Support | Tool version, ranges, per-source status, duration inputs |
| `stats.schema.json` | Tooling | The published `nvoos.builder.stats/1` schema |
| `narrative.md` | You | Only when `--narrative` was passed |

`profile.html` has **no JavaScript**, makes **no external requests**, and uses
AA-contrast colours with text labels in addition to colour.

---

## CLI reference

```
--probe                       Inventory the stores and exit
--out <dir>                   Output directory
--source <kind>[=<path>]      zed | codex | claude_code (repeatable)
--db <path>                   Alias for --source zed=<path>
--since YYYY-MM-DD            Only sessions created on/after
--project <substring>         Filter by workspace path
--include-subagents           Include child sessions (default: excluded)
--include-quotes              Up to 20 redacted user excerpts (LOCAL ONLY)
--max-record-bytes <n>        Per-record decompressed cap (default 64 MiB)
--max-total-bytes <n>         Total decompressed cap (default 16 GiB)
--purge                       Delete known artifacts from --out and exit

--narrative                   Generate a labelled prose summary
--provider <name>             ollama | lmstudio | openai | anthropic
--model <name>                Model id (required with --narrative)
--allow-remote                Required for OpenAI, Anthropic, or a non-loopback URL
```

### Exit codes

| Code | Meaning |
|---:|---|
| 0 | Success |
| 1 | Other error (I/O, invalid option) |
| 2 | No data (no readable source) |
| 3 | Unsupported source schema |
| 4 | Partial: unparseable or oversized records were skipped |
| 5 | Provider unavailable or rejected the request |
| 6 | Remote provider requested without `--allow-remote` |

Deliberate exclusions (child sessions, non-interactive Codex runs) do **not**
produce exit 4.

---

## Sources

| Source | Location | Status |
|---|---|---|
| **Zed** | `%LOCALAPPDATA%\Zed\threads\threads.db` (Windows); `~/Library/Application Support/Zed/threads/threads.db`; `$XDG_DATA_HOME/zed/threads/threads.db` | Verified against thread format `0.3.0` |
| **Codex CLI** | `~/.codex/sessions/**/*.jsonl` | Verified against `cli_version 0.163.0-alpha.10.2` |
| **Claude Code** | `~/.claude/projects/**/*.jsonl` | Tolerant reader; **unverified** on this machine |

**Claude Desktop is not Claude Code.** The desktop chat app stores conversations
in Chromium IndexedDB, which is not a supported source. Installing Claude Code
and using it creates `~/.claude/projects`, which the adapter picks up
automatically.

### Capabilities are not equivalent

Each session records what its source actually exposes. Metrics that need a
capability are suppressed, never defaulted:

| Capability | Zed | Codex CLI | Claude Code |
|---|---|---|---|
| Per-turn timestamps | no | yes | yes |
| Plan/approval mode | no (`profile` is `write`/`ask`) | yes | not confirmed |
| Tool results | yes | yes | yes |
| Token usage | yes (cumulative per thread) | yes (cumulative per thread) | yes (summed per response) |
| Subagents | yes | only if present | sidechains |

Zed's `profile` is **never** labelled "plan mode".

A **union** scope is printed only when at least two sources pass the minimum N.
It is labelled with the source mix; sources are not presented as equivalent.

---

## Metrics

Every metric declares a **minimum N** and a **caveat**. Below the minimum the
report prints `insufficient data (N = …, minimum …, reason)`. There is no
composite score, grade, rank, or archetype; that is a compile-time guarantee in
the metric engine, not a convention.

Groups: volume, sources, tools, steering, planning proxies, engineering proxies,
models, temporal.

A few definitions worth knowing:

- **Conversational turns** exclude tool-only records, so a Codex tool call does
  not inflate agent-turn ratios.
- **`explore_before_edit_share`** is a proxy: the first tool call is read-like.
  It is not a plan-mode claim.
- **`tool_error_rate`** counts tool *results*, not sessions.
- **`distinct_files_edited`** and **`edits_per_file`** use path fingerprints,
  never paths.
- **Temporal metrics** use session start time. Zed has no message timestamps.

---

## Providers (narrative only)

The narrative stage is the only place a model is called, and it receives the
**computed facts block only** — never prompts, agent text, tool output, or file
paths.

| Provider | Type | Default base URL | Key |
|---|---|---|---|
| Ollama | Local | `http://localhost:11434/v1` | Placeholder, ignored |
| LM Studio | Local | `http://localhost:1234/v1` | Placeholder, ignored |
| OpenAI | Remote, opt-in | `https://api.openai.com/v1` | `OPENAI_API_KEY` |
| Anthropic | Remote, opt-in | `https://api.anthropic.com/v1` | `ANTHROPIC_API_KEY` |

Base URLs can be overridden with `OLLAMA_BASE_URL`, `LMSTUDIO_BASE_URL`,
`OPENAI_BASE_URL`, and `ANTHROPIC_BASE_URL`. A non-loopback URL requires
`--allow-remote` even for a local provider.

### Capability negotiation

For each run, most-constrained first:

| Provider | Ladder |
|---|---|
| Ollama | `json_object` → `prompt_only` |
| LM Studio | `json_schema` → `json_object` → `prompt_only` |
| OpenAI | `json_schema` → `json_object` → `prompt_only` |
| Anthropic | `json_schema` → `prompt_only` |

A downgrade happens only on HTTP 400/422 (schema unsupported). Any other error
is surfaced. The level used is recorded in `stats.json` and printed in the
report.

### Validation

The response must parse into `{ summary, observations[], caveats[] }` with no
extra keys. A **number validator** then rejects any number that does not appear
in the facts block. A failed narrative is omitted from `report.md`; the
deterministic report is unaffected.

---

## Privacy model

| Data | Read | In artifacts | Local model | Remote model | Uploaded |
|---|---|---|---|---|---|
| Prompts / agent text | Yes | Lengths only | No | No | **Never** |
| Tool names / inputs | Yes | Counts | No | No | **Never** |
| Tool outputs | Yes | Counts | No | No | **Never** |
| File paths | Yes | Fingerprints only | No | No | **Never** |
| Computed facts | — | Yes | Yes | Opt-in | **Never** |

- Sources are opened **read-only**. The database file is never written.
- `--include-quotes` adds up to 20 redacted, 200-character **user** excerpts to
  `report.md` and `profile.html`, with a `LOCAL ONLY` watermark. `stats.json`
  never contains text.
- There is no account, no telemetry, and no update check.
- `--purge` deletes only the six known artifact names; it never deletes other
  files.

### SQLite sidecars

Opening a WAL-mode database read-only may create a transient `-shm` shared-memory
index. The database itself is not modified, and the test suite asserts an
unchanged mtime on a copied fixture.

---

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `no Zed store found` | Zed has not run on this machine | Open Zed once, or pass `--source zed=<path>` |
| Exit 3 | The store's schema changed | Run `--probe` and compare the fingerprint; update the adapter |
| `too_large` skips | A thread exceeds the decompressed cap | Raise `--max-record-bytes` (memory cost) |
| `unsupported_variant` skips | A new message type appeared | Check `--probe` shape output; add it to the parser |
| Narrative omitted | Provider unavailable, refusal, truncation, or an invented number | Check `narrative.md` and `run.json` |
| Exit 6 | A remote provider was selected without consent | Add `--allow-remote` |

---

## Maintenance

- The Zed adapter pins the **shape**, not a version number: it fingerprints the
  column list, payload keys, and recorded thread versions, and fails soft on
  drift.
- Adding a source means implementing `SourceAdapter` and registering it; no
  metric changes.
- Changing a metric formula is a breaking change to
  `nvoos.builder.metrics/1`.
- The published schema at `docs/schemas/nvoos.builder.stats.v1.schema.json` must
  match `contract::STATS_SCHEMA`; a test enforces it.

## Accessibility checklist (manual, per release)

1. Headings form a single outline (`h1` → `h2` → `h3`).
2. Every table has a `<caption>` and `<th scope>`.
3. Text remains readable at 200% zoom.
4. No information is conveyed by colour alone.
5. Keyboard-only reading works (no focus traps, no JavaScript).
6. The page renders with the network disabled.
