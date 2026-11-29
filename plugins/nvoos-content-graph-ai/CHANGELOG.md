# NV oOS Content Graph — AI · Changelog

## Unreleased

### Changed

- **PHP 8.2 floor** — the addon now requires PHP 8.2 (`Requires PHP` header) because the bundled `nvoos/core` engine's domain DTOs are `readonly` classes (8.2). On older runtimes the plugin file returns before registering any autoloader or hook and shows an admin notice; Composer resolves against `platform.php 8.2.0`.

### Added

- **Assistant builder block set (Wave D-UI-4 close-out)** — four new server-rendered blocks (`nvoos-content-graph-ai/assistant-selector`, `tools-grid`, `knowledge-base`, `assistant-builder`) ported from the base plugin's assistant builder set, with editor registrations, a lean vanilla frontend script, and block styles. The tools grid resolves tools per install mode (base registry in monolith installs, the nvoos/core registry standalone); the builder composite embeds the CG chat widget and submits its build payload to the per-mode create action. The Build Assistant page's Prompt tab now embeds the tools grid + knowledge base components. 18 characterization tests green in both ecosystem matrices.
- **Settings shell (Wave D-UI-5)** — the ported settings shell lands in `src/Admin/Settings/`: `SettingsValidator` (the base validator's method/error-code contract), `AiSection` (validate-then-sanitize section base — rejected input records a settings error and preserves previous values), and a `SettingsRegistry` facade over the parent plugin's registry (consumed, never modified) exposing the public `nvoos_content_graph_ai/register_settings_sections` hook for the platform addon. All four settings sections re-base onto `AiSection`; provider/model and chat-behaviour fields now validate on save. 14 characterization tests green in both ecosystem matrices.

## 1.0.4 — 2026-08-31

### Security

- **Encrypted credential storage** — all 13 provider API keys now live in a separate non-autoload option (`nvoos_content_graph_ai_credentials`), encrypted at rest with AES-256-GCM via the parent plugin's `Remote\Crypto`. They are never written into the general `nvoos_content_graph_settings` option, never rendered back into admin forms (a masked placeholder is shown instead), and never included in settings exports. Mirrors the base+pro plugin's `wp_mcp_ai_credentials` architecture.
- **Settings-save hardening** — a `pre_update_option_nvoos_content_graph_settings` filter routes any secret field arriving in a save (including the legacy General → Build `openai_api_key` field) into the encrypted store and strips it from the settings option, so saves from unrelated tabs can never wipe or re-expose keys.
- **Legacy plaintext migration** — plaintext keys saved by versions ≤ 1.0.3 are migrated to the encrypted store automatically on activation/first admin load and on first read; the plaintext copies are removed from the settings option.

### Added

- **WP-CLI** — `wp nvoos-cg-ai migrate-keys` (on-demand migration) and `wp nvoos-cg-ai key-status` (per-provider stored/source table).
- **Credential Status table** — the AI Providers tab now shows, per provider, whether an encrypted key is stored and which source supplies the active key (store, NV oOS plugin, environment variable, PHP constant).
- **OpenSSL warning** — an admin notice appears on the settings page when the OpenSSL extension is missing and keys fall back to a weaker encoding.
- **Uninstall cleanup** — `uninstall.php` removes only the addon's credential options.

### Fixed

- **LM Studio key resolution** — the `lm_studio` router slug now resolves the `ai_api_key_lmstudio` settings suffix (previously the stored LM Studio key was never read).

### Tests

- New `Test_CredentialStore` suite covering roundtrips, tamper detection, legacy migration, the save-route filter, render masking, resolver priority, and the ApiKeys sanitize semantics.

## 1.0.3 — 2026-08-30

### Fixes

- **Tool permission enforcement** — `CoreBridge` now wires the WordPress `AuthProvider` into the `ChatOrchestrator`. Previously the orchestrator never injected an auth provider, so the core tool registry failed closed and denied every tool that declares a required capability (all graph tools and AI tools), surfacing as "You do not have permission to execute '…'" in the chat tester even for administrators. A regression test covers the fix.
- **Chat tester: "no response comes back"** — the final SSE frame now renders the authoritative assistant text when token deltas never arrive (provider buffering, mid-stream failure, or connection drop), clearing the stuck "Thinking…" bubble and keeping it out of conversation history.
- **Chat tester: dead model selector** — the provider dropdown now reads the live provider registry instead of a hardcoded map, and the model selector queries the new transient-cached `/ai/models` endpoint.
- **Chat tester: Chat Settings tab** — temperature, max tokens, and default provider/model settings now actually drive tester requests.
- **Chat tester: cost badge** — renders from the `cost` payload of the final frame.
- **Embeddings reindex** — fixed the 500 error and the stuck progress UI; reindex now continues in batches and reports progress correctly.
- **Graph context without embeddings** — when no embeddings index exists, the chat context falls back to keyword search over node labels so the tester still grounds answers in the graph.

### Added

- **REST contract**: `GET /ai/chat/config` (providers, defaults, tool presets), `GET /ai/tools` (agentic-loop tool list), and `GET /ai/models` (transient-cached model catalogue) under `/wp-json/nvoos-content-graph/v1/`.
- **Graph tool bridge** — `Adapter\GraphToolAdapter` exposes all parent-plugin graph tools through the `nvoos/core` tool registry, so the agentic loop can call them directly.
- **Tool presets** — `none`, `graph`, and AI tool presets for the tester with server-side slug sanitization.
- **SSE parser** — extracted to `assets/js/content-graph-ai-sse.js`, aligned with the SPA-v2 wire contract (`delta`, `tool_start`, `tool_result`, `done`, `error` frames) with a raw SSE debug log.
- **Tests** — REST contract suite for the chat tester and a JS test suite for the SSE parser.

### Docs

- README documents the subtree sync to the standalone repository.

## 1.0.2 — 2026-08-18

### Rename

- Renamed from "NV oOS Graphify — AI" to "NV oOS Content Graph — AI" (slug `nvoos-content-graph-ai`), matching the parent plugin rename across the text domain, namespace, options, hooks, and REST namespace.

## 1.0.0 — 2026-06-05

### Initial Standalone Release

- AI chat assistant addon for the NV oOS Content Graph: chat orchestration via `nvoos/core` with 13 provider backends (OpenAI, Gemini, Anthropic, DeepSeek, Ollama, OpenRouter, Hugging Face, Cloudflare, LM Studio, NVIDIA NIM, DigitalOcean, Kimi, Baseten)
- SSE streaming, agentic tool-calling loop (max 5 iterations), and 13 AI tools (summarize, translate, sentiment, entities, Q&A, excerpts, alt text, image analysis, categorize, recommendations, freshness, semantic search, embeddings)
- Embeddings + RAG retrieval and agent conversation memory
- Admin chat tester and AI settings tab integrated with the parent plugin's settings registry
