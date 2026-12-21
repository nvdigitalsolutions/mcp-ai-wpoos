# ADR 0009 — Unsloth as a Stage-2 polish provider

**Status:** Accepted
**Date:** 2026-12-21

## Context

The app's Stage-2 polish layer (`cleanup/providers/`) supports local
OpenAI-compatible servers (LM Studio, Ollama) plus NV oOS and OpenAI-compatible
endpoints. Users who run **Unsloth** (Unsloth Desktop / Studio / `unsloth run`,
OpenAI-compatible API on `http://localhost:8888/v1`) want to polish with
Unsloth-served GGUFs such as `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`.

Unsloth differs from LM Studio/Ollama in a few load-bearing ways:

- **Auth is required** on every request, including `GET /v1/models`
  (`Authorization: Bearer sk-unsloth-…`).
- **Server-side tools** (`enable_tools: true`) run Python/terminal/web-search on
  the host — a local server can execute code if a client enables it.
- **Thinking is on by default** (`enable_thinking: true`), which would blow the
  ~1.5 s polish budget.

## Decision

1. Add a fifth local polish provider, slug **`unsloth`**, as a thin wrapper over
   the shared `local_openai::LocalOpenAiProvider` (the LM Studio/Ollama pattern).
   No new transport, no new cargo feature.
2. `LocalKind` carries two flags: `requires_auth` (true for Unsloth — a missing
   key is a construction-time `AppError::Auth`) and `unsloth_safety` (true for
   Unsloth — every request body gets `enable_tools: false` and
   `enable_thinking: false`).
3. The API key lives in the OS keychain (`KEY_UNSLOTH_TOKEN = "unsloth/api-key"`),
   never in `config.json`. Default endpoint `http://localhost:8888/v1`.
4. Model ids are free text (they contain `/` and `:`); no slug sanitisation.
5. Scope for this ADR is the **polish** path. Unsloth as a VLM/vision or agent
   brain provider is deferred (Proposal 217 Phase 4).

## Consequences

- LM Studio/Ollama behaviour is unchanged (`requires_auth: false`,
  `unsloth_safety: false`).
- The polish path can never enable Unsloth's host code execution; `enabled_tools`
  / `session_id` are never sent.
- A user who configures Unsloth once (endpoint + key) can use it from Settings →
  Unsloth, the Stage-2 provider selector, and a `provider_chain` slot.
