# Proposal 213 — Unsloth as a Local AI Provider (Unsloth Studio / Unsloth API + Embedded Addon Backend)

**Status:** ✅ Implemented (2026-12-18, PR #9037, shipped v1.2.38)
**Scope:** Base plugin (`includes/`, `includes/admin/`, `includes/infrastructure/providers/`, `includes/bootstrap/`, `assets/js/`), embedded addon (`addons/embedded/`), Pro providers UI (`addons/pro/includes/admin/sections/`), shared core (`lib/core/`), Laravel/Craft adapters (`lib/laravel-adapter/`, `lib/craft-adapter/`), docs, tests.
**Research date:** 2026-12-18 — all external sources fetched that day (see §15).
**Supersedes:** none. Extends the local-provider family (Ollama, LM Studio) and the Embedded addon's pluggable backend registry (WebLLM, server-side llama.cpp).

---

## 1. Executive summary

Unsloth has moved beyond fine-tuning and now ships a local runtime — **Unsloth Desktop (beta), Unsloth Studio, and the `unsloth run` CLI** — powered by `llama-server` and exposing a documented **OpenAI-compatible API** (plus an Anthropic-compatible API and the OpenAI Responses API) with model discovery, streaming, tool calling, vision, embeddings, and an optional Decision API. It is free, open source, runs on macOS/Windows/Linux, supports NVIDIA/AMD/Intel/Apple silicon, and is now the natural way for NV oOS users to run **Unsloth Dynamic GGUFs** and fine-tuned local models without leaving the WordPress admin.

This proposal adds **Unsloth as a first-class local provider** (`unsloth`), and **also integrates it into `addons/embedded`** as a third backend (`unsloth`) behind the existing `NV_oOS_Embedded_LLM_Backend` contract so the `embedded` provider can run on an already-running Unsloth server.

Recommended shape:

1. **Slug `unsloth`**, label `Unsloth (Local AI)` — distinct from `ollama` and `lm_studio` because its auth model, default port, safety defaults, and future feature surface differ (see §5).
2. **Settings** (in the existing base provider settings): `enable_unsloth`, `unsloth_endpoint_url`, `unsloth_api_key` (sensitive), `unsloth_model`, and an optional `unsloth_thinking_mode` (`auto`/`on`/`off`). The endpoint default is operator-supplied (placeholder `http://127.0.0.1:8888`); both `http://host:port` and `http://host:port/v1` are accepted.
3. **Auth is required.** Unlike Ollama/LM Studio/llama-server, Unsloth Studio's API requires `Authorization: Bearer sk-unsloth-…` on **every** request, including `GET /v1/models`. The provider must send the key on connection tests and model fetches, store it as a sensitive setting, never echo it, and map `401` to an actionable error. `UNSLOTH_API_KEY` works automatically through the existing credential resolver. Unsloth must **not** be added to the resolver's no-key provider list.
4. **Safety default: never enable Unsloth server-side tools.** Unsloth can execute Python, terminal commands, and web search on the host when `enable_tools: true` is sent (and `unsloth run` enables tools by default even on `0.0.0.0`). The provider sends `enable_tools: false` by default and never sends `enabled_tools` or `session_id`; docs recommend `--disable-tools` whenever Unsloth is exposed. NV oOS executes its own tools client-side as usual.
5. **MVP capabilities:** non-streaming + SSE streaming `/v1/chat/completions`, OpenAI tool calling, vision content pass-through, model discovery/test with auth. **Deferred:** `/v1/responses`, `/v1/messages`, `/v1/embeddings`, `/v1/chat/count_tokens`, `/v1/props` budget integration, image/audio/video endpoints, `/v1/systemone`.
6. **Embedded addon integration:** a new `NV_oOS_Embedded_Unsloth_Backend` (slug `unsloth`) that delegates to the same `WP_MCP_AI_Unsloth_Client` and reuses the same `unsloth_*` settings (no duplicate credentials). It participates in the backend registry, abilities, Site Health, model lists, backend selection UI, and the embedded server-side model guard used by the shortcode and REST controller.
7. **Full wiring:** settings UI/AJAX/diagnostics/onboarding probe, container DI, router, model config, CLI, cost calculator, logprob extractor, core `UnslothClient`, Laravel/Craft settings maps + registrar, and tests across both plugins.
8. **Estimate:** 10–15 dev-days for the MVP (Phases 0–5, including the Embedded backend), plus an optional Phase 6 backlog.

---

## 2. Why Unsloth, and what changed

Unsloth is an open-source framework for running and training LLMs. The December 2026 documentation set describes:

- **Unsloth Desktop** — free, open-source Tauri app for macOS, Windows, and Linux (beta), covering inference, training, diffusion image/video, MLX, GGUF, audio, MCP, browser use, and LAN/remote serving.
- **Unsloth Studio** — the local app/CLI surface (`unsloth studio`, `unsloth studio run`).
- **`unsloth run`** — loads a GGUF, starts the local server and UI, prints the endpoint URL and API key. Supports llama-server runtime flags (context, sampling, GPU layers, threading, network binding, tools).
- **`unsloth start <agent>`** — launches coding agents (Claude Code, Codex, VS Code, OpenCode, Hermes, OpenClaw, Pi, etc.) against the local server with temporary provider config; it also documents the env names `UNSLOTH_STUDIO_URL` and `UNSLOTH_API_KEY`.

For NV oOS, this makes Unsloth a **local inference provider** alongside Ollama and LM Studio, with a different reason to choose it: it ships and serves **Unsloth Dynamic GGUFs** (3.0/3.1) and fine-tuned models, has documented self-healing tool calling, auto-tuned inference parameters, and supports vision and embeddings from the same local API.

**Licensing hygiene (important):** the Unsloth repository LICENSE states that files under `unsloth/*`, `tests/*`, and `scripts/*` are **Apache 2.0**, while optional `studio/*` and `unsloth_cli/*` files are **AGPLv3**. NV oOS integrates **over HTTP only** and bundles none of Unsloth's code, so there is no derivative-work or AGPL propagation issue. Do **not** bundle Unsloth Studio or the CLI inside an NV oOS addon (for example inside `addons/embedded/bin/`) without an explicit AGPL review. The proposal's embedded integration is a **network backend**, not an embedded binary.

---

## 3. Research: Unsloth API facts that drive the design

### 3.1 Surfaces and endpoints

Unsloth speaks **two dialects on the same port** (plus the Responses API), all with the same bearer auth:

| Surface | Endpoint | Relevant to NV oOS MVP |
|---|---|---|
| OpenAI Chat Completions | `POST /v1/chat/completions` | **Yes** — primary path (streaming + tool calling) |
| OpenAI Responses | `POST /v1/responses` | No — deferred; stateless only (`previous_response_id` / `conversation` unsupported) |
| Anthropic Messages | `POST /v1/messages` | No — deferred (`max_tokens` required) |
| Completions | `POST /v1/completions` | No |
| Models | `GET /v1/models`, `GET /v1/models/{model_id}` | **Yes** — discovery, loaded flag, connection test |
| Server properties | `GET /v1/props` | Optional — llama-server-compatible props; future context detection |
| Embeddings | `POST /v1/embeddings` | Deferred — future embedding provider |
| Token counting | `POST /v1/chat/count_tokens`, `POST /v1/messages/count_tokens` | Deferred — future budget integration |
| Images / audio / video | `/v1/images/generations`, `/v1/audio/*`, `/v1/videos/*` | No |
| Decision API | `POST /v1/systemone` | No — requires enabling in Settings → API and a decision model; 404 when disabled |
| Interactive reference | `http://localhost:PORT/docs`, `/openapi.json` | Optional diagnostics/version introspection |

### 3.2 Authentication

- Every request requires `Authorization: Bearer sk-unsloth-xxxxxxxxxxxx`; **including `GET /v1/models`**.
- Keys are created in Unsloth **Settings → API** (name + optional expiry), start with `sk-unsloth-`, are stored hashed, shown once, and can be revoked; revoked keys return `401 Unauthorized`.
- `unsloth run` prints the endpoint URL and API key to the console; `unsloth start` also accepts `UNSLOTH_API_KEY` / `UNSLOTH_STUDIO_URL`. The plugin's credential resolver's `{PROVIDER}_API_KEY` convention therefore already matches `UNSLOTH_API_KEY` for env vars and PHP constants.
- **Implication:** the existing LM Studio AJAX connection test does a bare `wp_remote_get()` without headers (`includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php`). Unsloth handlers **must** send the bearer header and must never expose the key in JSON responses or logs.

### 3.3 Addressing, ports, and URL normalization

- Unsloth's API docs say the API is exposed on the port Unsloth started on, "typically `http://localhost:8000` or `http://localhost:8888`". Studio examples and LAN/remote docs consistently use **8888**; llama.cpp examples use 8001/8080. `unsloth run` prints the exact endpoint URL.
- **Implication:** do not silently assume a port. Use `http://127.0.0.1:8888` as placeholder/example and require operator configuration. Accept both root form (`http://host:port`) and `/v1` form (`http://host:port/v1`), strip trailing slashes, and never produce `/v1/v1/...`.

### 3.4 Model discovery and naming

- `GET /v1/models` returns `{"data":[{"id":"...", ...}]}`; the docs note a `loaded` field to identify models currently in memory. Use `data[].id` as the value for `"model"` in chat requests.
- Examples also use `"model": "default"` (the docs describe it as the default/active selection) and arbitrary aliases such as `"qwen-local"`; `unsloth run --model unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL` resolves repo+quant.
- `GET /v1/models/{id}` provides model metadata; `GET /v1/props` exposes llama-server server properties.
- Operational failure modes documented: `Lost connection to the model server` when llama.cpp crashed or the model tab was closed; first-load latency; context exhaustion reports a `length` stop reason.

### 3.5 Chat, streaming, and tunnel limitations

- `POST /v1/chat/completions` follows the OpenAI schema. With `"stream": true`, responses are SSE (`text/event-stream`) with `data: {...}` lines ending in `data: [DONE]`; deltas arrive under `choices[].delta` (content, tool calls, reasoning).
- Over a **Cloudflare quick tunnel** (`unsloth studio --secure`), server-sent events do not survive; the docs say to set `"stream": false`. NV oOS must document this and allow non-streaming use; no automatic detection is assumed.
- Request-level `temperature`, `top_p`, `max_tokens`, `stream` override server defaults.

### 3.6 Tool calling: client-side is the contract; server-side tools are dangerous

- **Client-side tools:** send OpenAI `tools` and `tool_choice` to `/v1/chat/completions` exactly as with OpenAI; the model must support tool calling; the client executes each tool call and returns results on the next turn. Anthropic-style tools exist on `/v1/messages`. This matches NV oOS's existing OpenAI-compatible message structure (`assistant.tool_calls`, `role: tool`).
- **Server-side tools (Unsloth-specific shorthand):** opt in by adding `"enable_tools": true`, `"enabled_tools": ["python", "terminal", "web_search"]`, and optional `"session_id"` to either chat endpoint. Unsloth executes these on the host and streams `tool_result` events.
- **Tool policy defaults (from the API docs):**
  - `unsloth run` / `unsloth studio run`: tools **on**, including on `0.0.0.0`; requests can opt out with `"enable_tools": false`.
  - `unsloth studio` / Desktop: per-request `enable_tools` controls access; omitted means off.
  - `--enable-tools` forces tools on; `--disable-tools` forces tools off on every endpoint (requests cannot override).
  - **Warning:** these tools execute code as the local user; anyone with the API key and network access can run code if tools are enabled. Use `--disable-tools` when exposing Unsloth.
- **Implication:** the NV oOS Unsloth client **never** sends `enable_tools: true`, `enabled_tools`, or `session_id`, and by default sends `"enable_tools": false` as defense in depth (filterable only for exceptional advanced use). Docs and settings help must repeat the `--disable-tools` recommendation for LAN/remote exposure.

### 3.7 Vision, thinking, sampling

- **Vision:** OpenAI-style `image_url` content parts (HTTPS URL or base64 data URI) on `/v1/chat/completions`; requires a vision-capable model. Existing NV oOS content-block pass-through can be reused.
- **Thinking:** `enable_thinking` defaults to `true` in Unsloth requests; `false` disables thinking. Models can also accept reasoning effort via chat-template kwargs (`--reasoning on|off|auto`, `--reasoning-effort`, `--chat-template-kwargs '{"reasoning_effort":"high"}'`).
- **Sampling:** if no sampling flags are set, Unsloth automatically selects recommended settings (context length, temperature, etc.); the tool-calling guide sends `top_k`, `min_p`, `repetition_penalty` via extra request body only when overriding. NV oOS should not hard-code sampling for Unsloth; pass through existing request options and leave model defaults intact.

### 3.8 Network exposure modes

| Launch | Reachable from |
|---|---|
| `unsloth studio` | this machine only (localhost) |
| `unsloth studio -H 0.0.0.0` | the local network (plain HTTP) |
| `unsloth studio -H 0.0.0.0 --cloudflare` | local network + a public Cloudflare URL |
| `unsloth studio --secure` | public Cloudflare HTTPS URL only; loopback bind; SSE does not survive the quick tunnel |

LAN traffic is unencrypted; Unsloth's own docs warn about server-side tools on reachable servers and about API key custody. NV oOS's URL validator (`wp_mcp_ai_validate_ai_provider_url()` in `includes/bootstrap/helpers.php`) allows `localhost`, `127.0.0.1`, and `host.docker.internal`, blocks cloud metadata endpoints and private/reserved IP ranges unless the host is whitelisted via the `wp_mcp_ai_allowed_ai_provider_hosts` filter. A LAN address such as `192.168.1.42:8888` therefore requires adding that host to the filter; the settings help and troubleshooting docs must say so.

### 3.9 Security posture and compatibility caveats

- Unsloth's own security page documents OS sandboxes (bubblewrap/Seatbelt/MXC), Hugging Face + malware scanning, failed-login rate limiting, HTTPS remote access via `--secure`, PBKDF2-HMAC-SHA256 passwords, encrypted saved provider keys, hashed API keys, multi-account isolation, sandboxed artifacts, PyTorch `weights_only=True`, approval modes, and supply-chain/CI hardening.
- Unsloth Desktop is **Beta** and the external API depends on a recent version ("Earlier versions don't expose the external API"); `unsloth run`/Studio APIs evolve. Design for graceful failure (feature-detect optional endpoints, tolerate unknown fields) and treat `/v1/props` and `/openapi.json` as optional diagnostics.
- Known llama.cpp interaction: `--jinja` appends a tool JSON system message to tool-capable prompts, which can affect fine-tunes; this is a Unsloth/llama.cpp configuration note for troubleshooting, not something the provider changes.

---

## 4. Industry standards and best practices (research synthesis)

These are the standards the proposal encodes, drawn from the Unsloth docs and the comparable local-server ecosystems (LM Studio, Ollama, llama.cpp/llama-server, vLLM).

| # | Standard / practice | How it applies to NV oOS × Unsloth |
|---|---|---|
| 1 | **OpenAI-compatible `/v1/chat/completions` is the portability contract.** Unsloth, LM Studio, Ollama, and llama-server all expose it; clients reuse OpenAI SDK shapes. | Build the Unsloth client on the existing OpenAI-compatible provider patterns (`WP_MCP_AI_LM_Studio_Client` / core `OpenAiCompatibleClient`), not a bespoke protocol. Keep the wire contract OpenAI-canonical. |
| 2 | **Discover models, don't hard-code them.** Local model inventories change per machine and per launch. | `GET /v1/models` populates a Fetch Models control and caches ids for the embedded addon; configured model + explicit request option + `default` fallback are resolved in order. |
| 3 | **Send auth on every request, including probes.** Unsloth requires bearer keys; other local servers ignore it. Treating the key as optional breaks Unsloth. | Store `unsloth_api_key` as a sensitive field, send `Authorization: Bearer` on `/v1/models`, `/chat/completions`, and AJAX tests; resolve from setting, `UNSLOTH_API_KEY` env/constant, never log; map 401 to "create a key in Unsloth Settings → API". |
| 4 | **Store local endpoints behind an explicit SSRF policy.** Localhost is expected; private ranges need deliberate allowlisting. | Reuse `wp_mcp_ai_validate_ai_provider_url()`; surface the `wp_mcp_ai_allowed_ai_provider_hosts` filter for LAN IPs; warn when a non-loopback endpoint is plain HTTP; never allow cloud metadata endpoints. |
| 5 | **Local inference is cold and slow; use generous timeouts and distinct errors.** Model load can take tens of seconds; "server down" differs from "model not loaded" and "unauthorized". | Minimum 30 s for connectivity tests (matching LM Studio/Ollama handlers), ≥120 s for chat generation, PHP execution-time buffer; error codes/messages distinguish 401, 404/wrong path, connection refused, timeout, 5xx/model crash, malformed JSON. |
| 6 | **SSE streaming plus an explicit non-stream fallback.** Quick tunnels can drop SSE; some clients buffer. | Use the plugin's real-time cURL SSE pattern when available, and document `stream: false` for Cloudflare quick tunnels/tunnels. Never silently claim streaming worked when the response was a single JSON blob. |
| 7 | **Preserve OpenAI tool-call/message pairing and drop orphans.** Local OpenAI servers reject malformed histories. | Reuse the LM Studio-derived normalisation approach: keep `assistant.tool_calls` ↔ `tool` messages paired, strip orphaned tool messages, and sanitise schemas; treat tool capability as runtime-negotiated (no hardcoded allowlist). |
| 8 | **Never let the client enable host code execution on a local server.** Unsloth's server-side Python/terminal tools run as the local user. | Provider sends `enable_tools: false` by default, never sets `enabled_tools`/`session_id`; docs recommend `unsloth run --disable-tools` when bound beyond localhost; UI warnings. |
| 9 | **Respect model/server defaults; pass options only when specified.** Unsloth auto-tunes sampling/context; hard-coded values degrade behaviour across model families. | No forced temperature/top_p/top_k; pass caller options; optional thinking mode (`auto` leaves payload untouched; `on`/`off` sends `enable_thinking`). Avoid unsupported stateful Responses kwargs. |
| 10 | **Read-only discovery probes must be authenticated and non-destructive.** | Connection test uses `GET /v1/models` with bearer; no completion tokens spent; optional `/v1/props` only as future diagnostics. |
| 11 | **Privacy claims must be conditional on the topology.** Localhost inference keeps prompts on-host; LAN/tunnel modes expose them to the network. | Settings copy states local-first privacy; documents distinguish loopback vs LAN (plain HTTP) vs `--secure` (HTTPS tunnel, streaming off) vs `-H 0.0.0.0 --cloudflare`. |
| 12 | **Version-sensitive beta APIs need loose parsing and contracts tests.** | Tolerate missing optional fields (`loaded`, `owned_by`), avoid optional endpoints in MVP, freeze fixtures for `/v1/models`, chat, tool calls, streaming, 401; test malformed/oversized responses. |
| 13 | **Licence hygiene for external runtimes.** Network integration ≠ code redistribution. | HTTP-only integration; no bundling of `studio/` or `unsloth_cli/` (AGPLv3) without review; document the split in the provider docs. |
| 14 | **Plugin architecture conventions from this repository.** Provider adapters, one class per file, DI container, two-gate sanitisation/escaping, canonical envelope, folder READMEs. | New files follow the existing naming and registration surfaces enumerated in §6 and §7; no new dependencies; PHP 8.1/WPCS conventions. |

---

## 5. Comparison with existing local providers

| | Ollama | LM Studio | llama.cpp `llama-server` | **Unsloth Studio / `unsloth run`** (proposed) |
|---|---|---|---|---|
| Default endpoint | `http://localhost:11434` | `http://localhost:1234` | configurable (`8080`, docs often `8001`) | typically `8000` or `8888`; Studio docs use **8888**; `unsloth run` prints exact URL |
| Auth | none/ignored by default | optional bearer (0.3.6+) | none/ignored (`Bearer none`) | **required** `Authorization: Bearer sk-unsloth-…` on every request |
| Model discovery | `/api/tags` + `/v1/models` | `/v1/models`, fallback `/api/v0/models` | `/v1/models` via OpenAI surface | `/v1/models` (with `loaded`), `/v1/models/{id}`, `/v1/props` |
| Chat protocol | native `/api/chat` + OpenAI-compat toggle | OpenAI `/v1` + native `/api/v0` | OpenAI `/v1` | OpenAI `/v1/chat/completions` (+ `/v1/responses`, Anthropic `/v1/messages`) |
| Streaming | SSE/NDJSON | SSE | SSE | SSE; **not over Cloudflare quick tunnel** (`stream: false`) |
| Tool calling | OpenAI tools (native + OpenAI mode) | OpenAI tools; captures tool messages; capability guard | OpenAI tools via `--jinja` | OpenAI tools + Anthropic tools; model must support tools |
| Server-side tools | none | none | none | **Python / terminal / web_search** via `enable_tools`; dangerous; must be disabled |
| Vision | yes (model-dependent) | yes (model-dependent) | yes via mmproj | yes via `image_url` / base64 (model-dependent) |
| Embeddings | `/v1/embeddings`; plugin has embedding provider | `/v1/embeddings`; client has embedding method | `/v1/embeddings` | `/v1/embeddings` (deferred) |
| Plugin integration today | `WP_MCP_AI_Ollama_Client` + provider adapter + core `OllamaClient` | `WP_MCP_AI_LM_Studio_Client` + adapter + core `LmStudioClient` | via LM Studio-style OpenAI config or embedded `server_side` llama.cpp | **new dedicated client/adapter/core client + embedded backend** |
| Why not reuse an existing provider | distinct native API/toggle | LM Studio AJAX test omits auth; optional native API; wrong safety defaults and naming | no auth, ports differ, no Unsloth features | Unsloth requires auth, different default port, server-side-tool safety, API key lifecycle, and embedded-backend semantics — merits its own slug while sharing code patterns |

**Why not simply point the LM Studio provider at Unsloth?** Rejected: the LM Studio connection-test AJAX handler and model-fetch handler send no auth header; LM Studio has an optional native `/api/v0` surface; LM Studio reads its own settings keys and has a capability guard specific to its API; and a distinct provider is needed for diagnostics, onboarding, embedded routing, model lists, and clear user expectations. The existing codebase already treats each provider as its own slug/adapter/client trio.

---

## 6. Proposed architecture — base plugin provider

### 6.1 Provider identity and settings

| Setting | Type | Default | Sensitive | Notes |
|---|---|---|---|---|
| `enable_unsloth` | checkbox | `false` | no | Enables the provider in available-provider lists (mirrors `enable_ollama` / `enable_lm_studio`). |
| `unsloth_endpoint_url` | url | `''` (placeholder `http://127.0.0.1:8888`) | no | Accepts root URL or `/v1` URL; normalise in client; required for availability. |
| `unsloth_api_key` | password/text secret | `''` | **yes** | Bearer token `sk-unsloth-…`; save via `sanitize_sensitive_setting()`; never render in plain text; never return in AJAX. |
| `unsloth_model` | text | `''` | no | Exact id from `/v1/models` (Fetch Models button); blank resolves to `default` per Unsloth API docs. |
| `unsloth_thinking_mode` | select `auto|on|off` | `auto` | no | Optional: `auto` does not send `enable_thinking`; `on`/`off` send `true`/`false`. Phase 3. |

Notes:
- Reuse global `request_timeout`; local tests use `max(30, timeout)` and chat uses `max(120, timeout)` like LM Studio.
- No `network_interface` setting (not needed for this provider).
- `UNSLOTH_API_KEY` env/constant resolution already works via `WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' )`. **Do not** add `unsloth` to `$no_key_providers` (currently `ollama`, `lm_studio`, `embedded`) — Unsloth Studio requires a key.

### 6.2 WordPress client — `WP_MCP_AI_Unsloth_Client`

New file: `includes/class-wp-mcp-ai-unsloth-client.php` (one class, guarded by `class_exists` pattern like the other clients).

**Why a dedicated class, not a subclass of `WP_MCP_AI_LM_Studio_Client`:** the LM Studio client is ~2,379 lines with roughly 59 hard-coded `lm_studio_*` setting/transient/filter references (`wp_mcp_ai_lm_studio_capabilities`, `wp_mcp_ai_lm_studio_response`, native `/api/v0` handling, optimistic streaming, capability guard). Subclassing would couple Unsloth to LM Studio's native-API quirks and settings. Phase 1 builds a focused Unsloth client (target ~600–900 lines); a follow-up refactor may extract shared traits for tool-message filtering, SSE parsing, and schema sanitisation, protected by both providers' tests (decision D-6).

Public/required methods:

| Method | Behaviour |
|---|---|
| `get_endpoint_url()`, `get_model()`, `get_api_key()`, `set_api_key()` | Read `unsloth_*` settings, with `WP_MCP_AI_Credential_Resolver` fallback for the key; `set_api_key()` provides a TOCTOU-safe instance override for multi-step/tests (mirrors LM Studio). |
| `get_api_root()` / `get_openai_base()` | Normalise: trim; validate scheme `http`/`https`; strip trailing `/`; strip a trailing `/v1` from root so `get_api_root()` is `http://host:port` and `get_openai_base()` is `http://host:port/v1`; accept either input form; never emit `/v1/v1`. |
| `build_auth_headers()` | Returns `Authorization: Bearer <key>` only when key non-empty, plus `Accept: application/json` where relevant. Never throws on empty key; requests fail with a clear error/401 mapping. |
| `test_connection()` | `GET {root}/v1/models` with auth; timeout ≥30 s. Returns success envelope with model count/loaded models (and raw ids sanitised); maps 401 → `wp_mcp_ai_unsloth_unauthorized` ("Create an API key in Unsloth Settings → API and paste the `sk-unsloth-…` value"), 404 → check port/path/`/v1`, transport errors via `WP_MCP_AI_HTTP::prepare_transport_error()`, non-2xx generic. |
| `list_models()` | `GET {root}/v1/models` with auth; parses `data[].id` and optional `loaded`; caches normalized list in transient `wp_mcp_ai_unsloth_models` (short TTL, e.g. 5 min); tolerant of missing fields; returns list of ids or richer entries for internal callers. |
| `create_chat_completion( $messages, $options )` | Resolves model (`options['model']` → `unsloth_model` → `'default'`), builds OpenAI payload, normalises messages/tools (paired tool-call messages; strips orphan tool messages; preserves content-part arrays for vision), adds `enable_tools: false` unless filtered, optional `enable_thinking` per `unsloth_thinking_mode`/request option, sets `stream` + callback; calls `{openai_base}/chat/completions`; SSE via real-time cURL when callback + cURL available, otherwise `wp_remote_post` + SSE body parser; non-stream JSON → `normalize_response()`; errors mapped by status. |
| `handle_api_error()` | Unified error mapping (see §6.6). |
| `resolve_timeout()` | Minimum effective timeout per mode. |
| `normalize_response()` | OpenAI response normalization compatible with the router's expectations (content, reasoning, tool_calls, usage, finish_reason). |
| `create_embedding()` | **Phase 6 optional** — `/v1/embeddings` with the same auth/base; wire to embedding provider if desired. |

**Tool safety detail:** payload builder always starts with `'enable_tools' => false` for OpenAI-compatible requests. A filter `wp_mcp_ai_unsloth_enable_server_tools` default `false` allows an operator to override only deliberately; when false, the client never sends `enabled_tools` or `session_id`. Document that `unsloth run` defaults tools **on** and recommend `--disable-tools` for any network-reachable instance. Add a comment in the client explaining why (host code execution).

**Capability handling:** do not copy LM Studio's `check_tool_capability()` (it relies on LM Studio model metadata). Unsloth `/v1/models` may not advertise tool support; attempt tool calls when requested and translate a 400 ("tools unsupported") into a clear `WP_Error` with the model id and suggestion to pick a tool-capable model. Local test matrix includes a tool-capable model (e.g., Qwen/Devstral) and a non-tool model.

### 6.3 Provider adapter and container

- New `includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php` implementing `Interface_WP_MCP_AI_Provider_Client`:
  - `chat()` → `WP_MCP_AI_Unsloth_Client::create_chat_completion()`
  - `stream()` → sets `stream = true` and forwards `stream_callback`
  - `list_models()` → client list
  - `get_provider_slug()` → `'unsloth'`
- `includes/class-wp-mcp-ai-container.php`:
  - add singleton `client.unsloth` → `new WP_MCP_AI_Unsloth_Client()`
  - add singleton `provider.unsloth` → `new WP_MCP_AI_Unsloth_Provider_Client()`
  near the LM Studio entries.

### 6.4 Router and model availability

- `includes/class-wp-mcp-ai-language-model-router.php`:
  - property `$unsloth_client`; constructor optional param `WP_MCP_AI_Unsloth_Client $unsloth_client = null` with fallback `new WP_MCP_AI_Unsloth_Client()`
  - `route_to_provider()` case `'unsloth'` → `$this->unsloth_client->create_chat_completion( $messages, $options )`
  - add `'unsloth'` to the three default `provider_priority_list` fallbacks (after `'lm_studio'`; local providers grouped)
  - add `'unsloth' => 'default'` to draft and verification model maps (tiered selection falls back gracefully; operators can override via assistant/model config).
- `includes/class-wp-mcp-ai-model-config.php` `get_available_providers()`: if `enable_unsloth` and `! empty( $settings['unsloth_endpoint_url'] )`, add `'unsloth' => __( 'Unsloth (Local)', 'mcp-ai-wpoos' )`. (Do not require the key for listing, matching Ollama/LM Studio; the connection test and request path surface 401.)
- `includes/cli/class-wp-mcp-ai-cli-provider-command.php`: add `'unsloth' => 'WP_MCP_AI_Unsloth_Client'` to the client class map.

### 6.5 Admin surfaces (base plugin)

| File | Change |
|---|---|
| `includes/admin/class-wp-mcp-ai-admin-settings-base.php` | Add defaults (`enable_unsloth` false, `unsloth_endpoint_url` `''`, `unsloth_model` `''`, `unsloth_api_key` `''`, `unsloth_thinking_mode` `auto`); add `unsloth_api_key` to `get_sensitive_fields()`; add `'unsloth'` to fallback provider priority lists. |
| `includes/admin/class-wp-mcp-ai-admin-settings.php` | Hook `wp_ajax_wp_mcp_ai_test_unsloth_connection` and `wp_ajax_wp_mcp_ai_fetch_unsloth_models`; add to `get_available_providers()`, `get_connector_definitions()`, `get_section_metadata()`; register `wp_mcp_ai_unsloth_section` ("Unsloth (Local AI)", icon `🦥`, category `ai`) with fields Endpoint URL, API Key, Model, Thinking Mode (Phase 3), and an Enable checkbox/description consistent with other local providers; add `sanitize_settings()` handling (`esc_url_raw`, `sanitize_text_field`, `sanitize_sensitive_setting`, enum allowlist for thinking mode, bool for enable); add renderers matching LM Studio's inline IDs/buttons; include Unsloth in allowed provider lists in `sanitize_settings()` and `sanitize_provider_priority_list()`. |
| `includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php` | Add both AJAX actions to `safe_ajax_handler()` `$action_map`; implement `handle_test_unsloth_connection()` and `handle_fetch_unsloth_models()`: nonce `wp-mcp-ai-settings`, `manage_options`, sanitise endpoint, use posted key or stored key (never echo it), `wp_mcp_ai_validate_ai_provider_url()`, ≥30 s timeout + execution-time buffer, send `Authorization: Bearer` to `{root}/v1/models`, parse `data[].id` (+ `loaded`), map 401/403, 404 and transport errors with actionable messages, return `has_key` boolean not the key. Add `'unsloth'` to the allowed providers array in `handle_get_models_for_provider()`. |
| `includes/admin/class-wp-mcp-ai-provider-diagnostics.php` | Add an Unsloth diagnostic row (endpoint/model status, configured/not configured) and `test_unsloth()` branch (dispatch map case + test button ajax), using the client's `test_connection()`; include 401-specific guidance; never print the key. |
| `includes/admin/class-wp-mcp-ai-model-config-renderer.php` | Add `'unsloth'` local-provider availability check (`endpoint_url` non-empty and model set/effective) matching LM Studio. |
| `includes/admin/class-wp-mcp-ai-onboarding-provider-probe.php` | Add `'unsloth' => ['kind' => 'openai_compatible', 'key_option' => 'unsloth_api_key', 'base' => endpoint or 'http://localhost:8888/v1', 'model' => unsloth_model or '']`. Confirm the `openai_compatible` probe sends the bearer header (required; add if missing). |
| `includes/admin/class-wp-mcp-ai-admin-create-team-button.php` | Add `<option value="unsloth">Unsloth (Local)</option>` alongside Ollama/LM Studio. |
| `includes/admin/class-wp-mcp-ai-custom-filters-applicator.php` | Optional parity: default endpoint filter `wp_mcp_ai_default_unsloth_endpoint_url` / `apply_default_unsloth_endpoint_url`. |
| `assets/js/admin-settings.js` + `assets/js/src/admin/settings.ts` (+ rebuilt min/map) | Add button handlers for `#wp-mcp-ai-test-unsloth-connection` and `#wp-mcp-ai-fetch-unsloth-models`: POST endpoint URL + optional API key to the new AJAX actions; render result/model list; do not display the key. |
| `includes/bootstrap/helpers.php` | No change required — reuse `wp_mcp_ai_validate_ai_provider_url()`; document `wp_mcp_ai_allowed_ai_provider_hosts` for LAN. |

**Key-handling detail:** LM Studio's AJAX test sends no auth header; do not copy that. Unsloth test/fetch handlers must send the stored or submitted bearer token; when the key is blank, still call `/v1/models` without auth so the returned `401` produces the actionable "create an API key" message (or short-circuit with the same message — choose short-circuit and test both).

### 6.6 Request/response contract summary

**Base URL normalisation**

| Input | `get_api_root()` | `get_openai_base()` |
|---|---|---|
| `http://127.0.0.1:8888` | `http://127.0.0.1:8888` | `http://127.0.0.1:8888/v1` |
| `http://127.0.0.1:8888/` | `http://127.0.0.1:8888` | `http://127.0.0.1:8888/v1` |
| `http://127.0.0.1:8888/v1` | `http://127.0.0.1:8888` | `http://127.0.0.1:8888/v1` |
| `https://abc.trycloudflare.com/v1/` | `https://abc.trycloudflare.com` | `https://abc.trycloudflare.com/v1` |

**Model resolution order:** `$options['model']` (when non-empty) → `unsloth_model` setting → `'default'`.

**Minimal chat request**

```json
{
  "model": "gemma-4-26B-A4B-it-GGUF",
  "messages": [{ "role": "user", "content": "Hello" }],
  "stream": false
}
```

**With tools + safety opt-out + thinking override**

```json
{
  "model": "Qwen4-35B-A3B-GGUF",
  "messages": [
    { "role": "user", "content": "What is the weather in Paris?" },
    { "role": "assistant", "content": "", "tool_calls": [{ "id": "call_1", "type": "function", "function": { "name": "get_weather", "arguments": "{\"city\":\"Paris\"}" } }] },
    { "role": "tool", "tool_call_id": "call_1", "name": "get_weather", "content": "{\"temp\":18}" }
  ],
  "tools": [{ "type": "function", "function": { "name": "get_weather", "description": "Get current weather", "parameters": { "type": "object", "properties": { "city": { "type": "string" } }, "required": ["city"] } } }],
  "tool_choice": "auto",
  "enable_tools": false,
  "enable_thinking": false
}
```

**Vision content part (passed through when the caller supplies content parts)**

```json
{
  "role": "user",
  "content": [
    { "type": "text", "text": "Describe this image" },
    { "type": "image_url", "image_url": { "url": "data:image/png;base64,..." } }
  ]
}
```

**Streaming:** SSE `data: {"choices":[{"delta":{"content":"..."}}]}` lines, optional `delta.tool_calls`, terminating `data: [DONE]`. Use `stream_callback` mapping to the plugin's existing SSE accumulation/normalization contract.

**Model list (expected):**

```json
{ "object": "list", "data": [ { "id": "unsloth/gemma-3-27b-it-GGUF", "object": "model", "owned_by": "local", "loaded": true } ] }
```

**Error mapping matrix**

| HTTP / failure | Provider error code | User-facing guidance |
|---|---|---|
| 401 / 403 | `wp_mcp_ai_unsloth_unauthorized` | "Unsloth rejected the API key. Create or copy a key in Unsloth → Settings → API (`sk-unsloth-…`), paste it here, and retry. Revoked keys return 401." |
| 404 | `wp_mcp_ai_unsloth_not_found` | "Endpoint returned 404. Check the host/port and path (Unsloth Studio commonly listens on `http://127.0.0.1:8888`); confirm the URL works at `/v1/models`." |
| Connection refused / DNS / cURL error | `wp_mcp_ai_http_error` (via `prepare_transport_error`) | "Could not reach Unsloth. Is Unsloth running and the model loaded? In Docker/WSL use `host.docker.internal` or the LAN IP." |
| 408/504/timeout | `wp_mcp_ai_unsloth_timeout` | "Unsloth did not answer in time. The model may still be loading; check Unsloth's console and increase the request timeout." |
| 5xx or `Lost connection to the model server` | `wp_mcp_ai_unsloth_server_error` | "Unsloth's model server stopped or crashed. Reload the model in Unsloth and retry." |
| 400 tool/model unsupported / context | `wp_mcp_ai_unsloth_bad_request` (preserve server detail) | Surface server message plus "check model supports tool calling / reduce context"; `finish_reason: length` noted separately. |
| Malformed JSON | `wp_mcp_ai_invalid_response` | "Unsloth returned malformed JSON" (include HTTP status, not body secrets). |

### 6.7 Security, privacy, and operational guardrails

- **Credentials:** password-type input, `sanitize_sensitive_setting()`, `get_sensitive_fields()` includes `unsloth_api_key`; never returned by AJAX (only `has_key`), never logged, never placed in URLs; Bearer header only. Document key creation/revocation and the fact that Unsloth stores only a hash.
- **Host code execution:** `enable_tools: false` default hard-coded in payload builder; no `enabled_tools`/`session_id`; filter override documented as advanced/unsafe; settings warning + docs recommend `unsloth run ... --disable-tools` when not loopback-only.
- **Network:** rely on `wp_mcp_ai_validate_ai_provider_url()`; document loopback allowances (`localhost`, `127.0.0.1`, `host.docker.internal`) and the `wp_mcp_ai_allowed_ai_provider_hosts` filter for LAN IPs (e.g. `192.168.1.42`). Show an admin warning when the endpoint is HTTP and not loopback. Explain `--secure` (loopback + HTTPS tunnel; set `stream: false`) and `-H 0.0.0.0 --cloudflare` (LAN + public; most exposed).
- **Permissions:** all new AJAX endpoints require `manage_options` + `wp-mcp-ai-settings` nonce; provider allowlists use `sanitize_key`; no new unauthenticated REST routes.
- **Data/privacy:** local inference does not send prompts to a cloud provider; document that this holds for loopback/LAN/self-managed tunnel and depends on the Unsloth deployment. Unsloth Desktop's FAQ states no telemetry. Do not log prompts or full response bodies; keep existing logger patterns.
- **Licensing:** HTTP-only integration; do not bundle Unsloth binaries; note Apache 2.0 vs AGPLv3 split in docs.

---

## 7. Embedded addon integration (`addons/embedded`)

### 7.1 Why include the Embedded addon

`addons/embedded` already owns the **local-first** provider umbrella (`embedded`) with a pluggable backend registry (`NV_oOS_Embedded_LLM_Backend`) and two built-ins: `client_side` (WebLLM in the browser) and `server_side` (llama.cpp on the WordPress host). Its README and interface explicitly reserve the contract for "future providers". Unsloth is a natural **third backend**: an already-running local/GPU Unsloth API server, executed server-side from WordPress's perspective, without `shell_exec`, without WordPress-hosted model downloads, and without browser WebGPU requirements.

Adding it as a backend (rather than only a standalone provider) delivers:

- The `embedded` provider's existing settings, abilities (`nvoos-embedded/get-llm-backends`, `get-model-list`), Site Health registration, and model list automatically expose Unsloth.
- A single queue of local backends in one admin surface (`Settings → NV oOS → Providers → Embedded LLM`): Auto, Unsloth, Server-side llama.cpp, or Client-side WebLLM.
- One transport implementation: the backend delegates to `WP_MCP_AI_Unsloth_Client`; no duplicate HTTP/auth/streaming code.
- One credential source of truth: Unsloth endpoint/key/model stay in `unsloth_*` base settings ("Providers → Unsloth (Local AI)"); the embedded UI shows status/link, never duplicates the secret.

### 7.2 New backend class — `NV_oOS_Embedded_Unsloth_Backend`

New file: `addons/embedded/includes/embedded/class-nvoos-embedded-unsloth-backend.php`, implementing `NV_oOS_Embedded_LLM_Backend`:

| Method | Proposed behaviour |
|---|---|
| `get_slug()` | `'unsloth'` |
| `get_label()` | `Unsloth Local API (Unsloth Studio / llama.cpp)` |
| `get_description()` | "Runs GGUF models on an already-running Unsloth Studio / `unsloth run` OpenAI-compatible server configured under Providers → Unsloth (Local AI). Requires the Unsloth server and an API key; supports tools and vision; no model downloads on the WordPress host." |
| `is_available()` | **Fast, side-effect-free (no network, per embedded backend convention):** `class_exists( 'WP_MCP_AI_Unsloth_Client' )` && configured `unsloth_endpoint_url` non-empty && resolved API key non-empty. Missing key/endpoint → false (so `auto` does not select a misconfigured server). |
| `get_requirements()` | List: base plugin Unsloth client available; endpoint URL configured; API key configured (hint `sk-unsloth-…` / `UNSLOTH_API_KEY`); model configured (optional — defaults to `default`); note that live reachability is checked via the Test Connection action/diagnostics (not here). Each entry `label`, `status`, `note`. |
| `create_chat_completion( $messages, $options )` | Delegate to `WP_MCP_AI_Unsloth_Client::create_chat_completion()`; forward model/tools/stream/vision/thinking options; return canonical array or `WP_Error`. If the client class is missing, return `WP_Error('embedded_unsloth_unavailable', ...)`. |
| `get_available_models()` | Return a keyed array (`model_id => ['label' => ..., 'slug' => ...?, 'size_mb' => 0, 'context_window' => 0, 'recommended' => bool, 'loaded' => bool]`) built from: (a) the `wp_mcp_ai_unsloth_models` transient cache populated by the base client's `list_models()` / AJAX fetch, (b) the configured `unsloth_model`, and (c) `'default'`. **No blocking network call by default** (a filter may allow a short-timeout live refresh); document that the list can be stale until Fetch Models/Test runs. |
| `get_health_status()` | Return the Site Health shape (`status` good/recommended/critical, `label`, `description`, `actions`, `test` with `label`, `status`, `badge`, `description`, `test => 'nvoos_embedded_unsloth'`). Evaluate static requirements (class/endpoint/key) and, if available, report last cached connectivity result (`wp_mcp_ai_unsloth_connectivity` transient written by `test_connection()`) rather than a blocking call; actions point to Providers → Unsloth and `unsloth run --disable-tools` guidance when exposed. |

**Convention compliance (from `addons/embedded/includes/embedded/README.md`):** `is_available()` is side-effect-free and fast; `get_health_status()` is the heavy check; `create_chat_completion()` returns the canonical envelope; unique slug; no bypass of the interface.

### 7.3 Registration, auto-selection, and registry contract

- `addons/embedded/includes/class-nvoos-embedded.php` `register_default_backends()`: after `server_side`, register the Unsloth backend when the base client class exists (mirroring the OCR `class_exists` guard):
  ```php
  if ( class_exists( 'WP_MCP_AI_Unsloth_Client' ) ) {
      require_once NVOOS_EMBEDDED_PATH . 'includes/embedded/class-nvoos-embedded-unsloth-backend.php';
      $registry->register_llm_backend( new NV_oOS_Embedded_Unsloth_Backend() );
  }
  ```
  Third-party backends can still override via `nvoos_embedded_backends_registered` (unregister + register pattern).
- `addons/embedded/includes/embedded/class-nvoos-embedded-backend-registry.php` `get_active_llm_backend()`:
  - explicit selection (`inference_backend = 'unsloth'`) already works because it checks `has_llm_backend( $preferred )` and `is_available()`.
  - update docblock to list `unsloth`.
  - **Auto-mode ordering (decision D-14):** `unsloth` (only when `enable_unsloth` is true and backend available) → `server_side` → `client_side`. Rationale: configuring/enabling the Unsloth provider is an explicit operator signal; when it is off/unconfigured, auto behaves exactly as today (no regression). If the team prefers strict backward compatibility, keep auto `server_side` → `client_side` and require explicit `inference_backend=unsloth`; the proposal recommends the former but marks it a decision.

### 7.4 Settings, provider availability, and model resolution with Unsloth active

**Settings surface:** the Embedded addon reads `inference_backend` from `nvoos_embedded_settings` (`auto` default), but the current Pro Providers subtab (`addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php`) exposes only `enable_embedded`, `embedded_model`, `embedded_model_management`, `embedded_server_model`, `server_model_management`. Planned work:

- Add an **Inference Backend** select to the Embedded subtab (`embedded_inference_backend` field or similarly named, exposed values `auto`, `unsloth`, `server_side`, `client_side`) and an **Unsloth backend status** custom card (`embedded_unsloth_status`) that reads `unsloth_*` config (configured yes/no, endpoint host, model, key present — never the key) and links to the Providers → Unsloth (Local AI) tab, with guidance that Unsloth is configured there and models are managed in the Unsloth app.
- Persistence: the Pro section normally saves into `wp_mcp_ai_settings`; the registry reads `nvoos_embedded_settings['inference_backend']`. Implement a single save path (recommended: register a sanitize/save bridge that mirrors `embedded_inference_backend` into `nvoos_embedded_settings['inference_backend']`, or read `wp_mcp_ai_settings['embedded_inference_backend']` as a fallback in the registry). Whichever is chosen, cover it with tests and keep `nvoos_embedded_settings` as the canonical source documented in `addons/embedded` README. Update `get_subtab_groups()` field list and existing `tests/php/test-embedded-provider-subtab-integration.php` expectations (5 → 7 fields).

**Provider availability and effective model:**

- `includes/admin/class-wp-mcp-ai-admin-settings.php::get_embedded_provider_effective_settings()` currently returns `enabled` + `model` (from `embedded_model`). Extend it additively to return `backend` (resolved active backend slug via registry when available, fallback `auto`) and, when backend is `unsloth`, resolve `model` from `unsloth_model` (or `'default'`) instead of requiring `embedded_model`. Existing WebLLM/server-side semantics stay unchanged (`model` stays `embedded_model` otherwise). Existing tests expecting `enabled`/`model` keys remain valid.
- `includes/class-wp-mcp-ai-model-config.php::get_available_providers()` embeds provider when enabled + model non-empty; with effective settings resolving `unsloth_model`/`'default'`, `embedded` remains listed when Unsloth is the active backend.
- `includes/services/class-wp-mcp-ai-model-service.php::get_embedded_models()`:
  - append Unsloth models when the Unsloth backend is registered/available and either selected or auto-preferred: from `NV_oOS_Embedded_Unsloth_Backend::get_available_models()` (cached list + configured model + default), labelled `[Unsloth] <label>` keyed by model id; and ensure the configured `unsloth_model` is always present.
  - Keep WebLLM and downloaded server GGUF models as today.
  - This makes `validate_model_for_provider( $model, 'embedded' )` accept Unsloth model ids.

**Server vs client model classification (critical integration fix):**

- Today `WP_MCP_AI_Embedded_Client::is_server_model_slug()` recognises only the static llama.cpp GGUF catalogue; `is_embedded_server_model` filter (shortcode) and `includes/class-wp-mcp-ai-rest.php` (~line 4067) use it. Unsloth ids (e.g. `gemma-4-26B-A4B-it-GGUF`, `unsloth/Qwen4-35B-A3B-GGUF`, `default`) would be misclassified as client-side WebLLM:
  - the shortcode would enqueue WebLLM browser scripts instead of the server path;
  - REST chat would reject the request with `wp_mcp_ai_embedded_client_side_only`.
- Fix with a single shared server-side classifier, for example `NV_oOS_Embedded::is_server_side_embedded_model( $model )` (or a backend helper) that returns true when:
  - `WP_MCP_AI_Embedded_Client::is_server_model_slug( $model )` (existing llama.cpp GGUF), **or**
  - the Unsloth backend is registered/available and `$model` equals configured `unsloth_model`, equals `'default'`, or is in the cached Unsloth model list (when Unsloth backend is the active/selected backend).
- Use that helper in:
  - `NV_oOS_Embedded::is_embedded_server_model()` filter callback (shortcode path),
  - `includes/class-wp-mcp-ai-rest.php` embedded guard (~line 4067) — replace the direct `WP_MCP_AI_Embedded_Client::is_server_model_slug()` check with the helper/filter,
  - the REST fallback when assistant model is empty (~line 4062): also consider `unsloth_model` when the Unsloth backend is active,
  - `includes/class-wp-mcp-ai-shortcode.php` already uses the filter, so it follows automatically.
- Also update `WP_MCP_AI_Model_Config::get_available_providers()` and `get_embedded_provider_effective_settings()` consumers as above.
- **Tests to add:** a model id configured for Unsloth is not rejected by REST embedded guard and does not trigger WebLLM enqueue; a WebLLM id still does when client_side is active; existing llama.cpp GGUF ids still classify as server.

### 7.5 Abilities and Site Health (mostly automatic)

- `nvoos-embedded/get-llm-backends` iterates `get_all_llm_backends()`; the new backend appears with `slug`, `label`, `available`, `description`, and `active` resolves via the updated registry. No schema change. Add test asserting `unsloth` presence and active selection.
- `nvoos-embedded/get-model-list` iterates every backend's `get_available_models()`; Unsloth models appear keyed by backend `unsloth`. Note the cached-list behaviour and that `type` remains whatever the definition provides (existing loop reads `type`/`model_type`; ensure Unsloth model entries include appropriate defaults or are handled without notices — verify the collect logic around lines 320–360).
- Site Health: `NV_oOS_Embedded::register_site_health_tests()` loops backends and consumes `get_health_status()['test']`; the new backend needs a unique `test` key (`nvoos_embedded_unsloth`) and the full shape (see §7.2). No core change needed beyond the backend implementation.
- `nvoos-embedded/analyze-image` remains browser-only WebLLM vision; Unsloth vision flows through normal chat requests instead (document this distinction).

### 7.6 Embedded diagnostics, Pro UI, and docs

- Provider diagnostics embedded card (around `includes/admin/class-wp-mcp-ai-provider-diagnostics.php` lines 1261–1311 and the embedded test branch near line 3288): display active backend slug/label and, when Unsloth is active, endpoint/model status and a Test Connection path; do not duplicate secrets.
- `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php`: add the backend select and Unsloth status card; update `enable_embedded` / `embedded_model` descriptions to mention that when Unsloth backend is selected, the model comes from Providers → Unsloth (Local AI) and models are managed by the Unsloth app.
- Docs: update `addons/embedded/README.md` backend table with an `unsloth` row (external local server, requires running Unsloth + API key; no shell_exec; no WordPress-hosted model files), update `addons/embedded/includes/embedded/README.md` public surface/conventions, and add an Unsloth section to `addons/embedded/docs/features/ai-providers/embedded/EMBEDDED_LLM_COMPARISON.md`. The main provider docs live under `docs/features/ai-providers/unsloth/`.

### 7.7 Embedded tests

New files in `addons/embedded/tests/php/` (plus updates):

- `test-embedded-unsloth-backend.php` — slug/label/description; `is_available()` matrix (class/endpoint/key); `get_requirements()` shape; `get_available_models()` uses cache + configured model + `default`, no live HTTP when uncached; `create_chat_completion()` delegates to `WP_MCP_AI_Unsloth_Client` and returns `WP_Error` when unavailable; `get_health_status()` shape with `nvoos_embedded_unsloth` test key.
- `test-embedded-unsloth-routing.php` — registry registration on `nvoos_embedded_backends_init`; explicit `inference_backend=unsloth` selection; auto ordering when `enable_unsloth` on vs off; `is_embedded_server_model` filter true for Unsloth ids and false for WebLLM ids; REST embedded guard allows Unsloth model ids; `WP_MCP_AI_Model_Service::get_embedded_models()` includes `[Unsloth]` entries and `validate_model_for_provider` accepts the configured id; `get_embedded_provider_effective_settings()` returns Unsloth effective model.
- `test-embedded-provider-subtab-integration.php` — update expected field list for the new backend/status fields.
- `test-embedded-abilities-unsloth.php` — `nvoos-embedded/get-llm-backends` and `get-model-list` include the Unsloth backend; `active` reflects configured selection. (Check existing test harness paths.)
- Existing provider dropdown tests (`test-embedded-provider-dropdown.php`, `test-embedded-provider-pro-loading.php`) remain green; add a case where Unsloth backend is active and embedded provider remains available.

---

## 8. Shared core, Laravel, and Craft parity

### 8.1 `lib/core`

- New `lib/core/src/Infrastructure/Provider/UnslothClient.php` extending `OpenAiCompatibleClient`:
  - `$this->providerSlug = 'unsloth'`
  - `getDefaultBaseUrl(): string` → `'http://localhost:8888/v1'`
  - Override base URL resolution to normalise configured `unsloth_endpoint_url` (append `/v1` if absent) so both WordPress-style root URLs and core base URLs work.
  - **`requiresApiKey()` stays `true`** (inherit default; unlike `LmStudioClient`/`OllamaClient`, which override to false). Unsloth Studio requires bearer auth.
  - `buildAuthHeaders( $apiKey )` → `Authorization: Bearer <key>` when key non-empty (default base already handles, verify).
  - Override `chat()`/`stream()` only if needed to add `enable_tools: false` by default; keep the rest of the OpenAI-compatible base.
- `lib/core/src/Application/Provider/ProviderRouter.php` `normalizeSlug()`: add aliases `unsloth_studio`, `unsloth-studio` → `unsloth` (optional `unsloth_api`). Keep default passthrough.
- `lib/core/src/Infrastructure/Cost/CostCalculator.php`: add `'unsloth' => array( 'default' => array( 0.00, 0.00 ) )` (local — free).
- `lib/core/src/Application/Provider/Confidence/OpenAiLogprobExtractor.php`: add `'unsloth'` to the supported-slug list.
- `lib/laravel-adapter/src/Provider/ProviderRegistrar.php`: import and register `new UnslothClient( $settings, $http, $errors )`.
- `lib/laravel-adapter/src/Adapter/SettingsStore.php` and `lib/craft-adapter/src/Adapter/SettingsStore.php`: add `'unsloth' => 'unsloth_endpoint_url'` to `$urlMap` (and legacy alias only if needed). **Do not** add `unsloth` to the local no-key bypass list in `getApiKey()`; let it resolve `unsloth_api_key` / connector / env / config `services.unsloth.key` like key-based providers. Add tests for URL map, key resolution (missing key → error), and provider registration.
- `lib/core/tests/Unit/Infrastructure/Provider/UnslothClientTest.php` (or extend `RemainingProviderClientsTest.php`): slug, missing-key error, custom base URL normalisation, chat payload (including `enable_tools: false`), auth header presence, streaming, `listModels`; update `SettingsStoreContractTest`/`ServiceProviderTest` provider lists where they assert the registered set.
- `lib/core/src/Infrastructure/Provider/README.md` (if present) / folder README updates.

### 8.2 WordPress bridge/credential resolver

- No code change required in `includes/bridge/class-wp-mcp-ai-credential-resolver.php`: `unsloth_api_key` in settings, `UNSLOTH_API_KEY` env var, and `UNSLOTH_API_KEY` constant all resolve automatically; `has_credentials('unsloth')` correctly requires a key (not in `$no_key_providers`). Add a regression test to lock that in.

### 8.3 Craft/Laravel no-key nuance

The Laravel/Craft `SettingsStore::getApiKey()` returns `''` for `ollama`/`lm_studio`. Since Unsloth requires a key, do not add it there. If a local llama-server with no auth is used through the Laravel/Craft host, that remains the LM Studio provider's domain; document this clearly.

---

## 9. Implementation plan

### Phase 0 — Contract lock and fixtures (0.5–1 dev-day)

- Freeze JSON fixtures (mocked HTTP) for: `/v1/models` (loaded/unloaded, missing optional fields), non-stream chat, SSE stream with content + tool-call deltas + `[DONE]`, tool-call assistant/tool message round trip, vision content parts, 401 body, 404, 500, malformed JSON.
- Confirm naming (`unsloth` slug, labels), settings key names, error codes, and test layout.
- **Exit:** fixtures and test skeletons added; decisions D-1..D-15 acknowledged by owner.

### Phase 1 — Base client, adapter, container, router (2.5–3.5 dev-days)

- `includes/class-wp-mcp-ai-unsloth-client.php`: `get_*`/`set_api_key`, URL normalisation, `build_auth_headers`, `test_connection`, `list_models` + transient cache, `create_chat_completion` (non-stream + stream + tools + vision + `enable_tools: false` + thinking mode pass-through), `handle_api_error`, `resolve_timeout`, `normalize_response`.
- `includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php` implementing `Interface_WP_MCP_AI_Provider_Client`.
- `includes/class-wp-mcp-ai-container.php`: `client.unsloth`, `provider.unsloth`.
- `includes/class-wp-mcp-ai-language-model-router.php`: property/constructor/route/priority defaults/draft+verification entries.
- `includes/class-wp-mcp-ai-model-config.php`: provider availability.
- `includes/cli/class-wp-mcp-ai-cli-provider-command.php`: client map.
- Tests: `tests/test-unsloth-client.php` (unit with `pre_http_request` mocks), `tests/test-unsloth-provider-client.php`, router route test, model-config availability test, credential resolver regression test.
- **Exit:** mocked tests green; provider routes requests end-to-end against a mocked Unsloth endpoint; auth header and safety opt-out asserted.

### Phase 2 — Admin settings, AJAX, diagnostics, onboarding probe (2–3 dev-days)

- Settings defaults/sensitive fields/sanitisation/priority lists (`class-wp-mcp-ai-admin-settings-base.php`, `class-wp-mcp-ai-admin-settings.php`).
- Settings section/fields/renderers (`Unsloth (Local AI)`, endpoint, API key password field, model + Fetch Models, thinking mode Phase 3 or included here, enable checkbox, inline help about `unsloth run`, `sk-unsloth-…`, `--disable-tools`, LAN/warning text).
- AJAX handlers + `safe_ajax_handler` map + hooks + allowed provider arrays; error mapping; never echo key.
- JS/TS handlers (`assets/js/admin-settings.js`, `assets/js/src/admin/settings.ts`, rebuild min/map if that is the repo convention) for test/fetch buttons.
- Provider diagnostics row + test branch.
- Model config renderer entry; onboarding probe entry + auth header check; create-team dropdown option.
- Tests: admin sanitisation (secret kept/masked, URL sanitised, thinking enum), AJAX handler tests (nonce/caps/401/404/key not echoed), diagnostics test dispatch, probe test with mocked HTTP.
- **Exit:** admin UI can save config, Test Connection reports actionable success/401/connection errors, Fetch Models populates ids; PHPUnit and JS tests pass.

### Phase 3 — Core/Laravel/Craft parity, thinking mode, safety hardening (1.5–2.5 dev-days)

- `lib/core/.../UnslothClient.php`, router alias/cost/logprob entries, Laravel registrar + settings maps, Craft settings map, unit tests.
- Add `unsloth_thinking_mode` setting and request option handling (`auto` leaves payload untouched; `on`/`off` sends `enable_thinking`); filter/option for `enable_tools` override (default always false); document.
- Draft/verification model entries and priority ordering verified.
- **Exit:** core/Laravel/craft tests pass; provider registry lists `unsloth`; key-required semantics tested.

### Phase 4 — Embedded addon backend integration (2–3 dev-days)

- `addons/embedded/includes/embedded/class-nvoos-embedded-unsloth-backend.php` implementing the full interface (fast `is_available`, cached models, delegated chat, Site Health shape).
- `addons/embedded/includes/class-nvoos-embedded.php`: register default backend; ensure filters/health work.
- `addons/embedded/includes/embedded/class-nvoos-embedded-backend-registry.php`: docblock + auto ordering decision (D-14).
- Effective settings/model: `includes/admin/class-wp-mcp-ai-admin-settings.php` (`get_embedded_provider_effective_settings`), `includes/services/class-wp-mcp-ai-model-service.php` (`get_embedded_models`), `includes/class-wp-mcp-ai-model-config.php`.
- Shared server-side model classifier: add helper (e.g. `NV_oOS_Embedded::is_server_side_embedded_model()`) and use in `is_embedded_server_model` filter, `includes/class-wp-mcp-ai-rest.php` embedded guard/fallback, `includes/class-wp-mcp-ai-shortcode.php` (via filter). Ensure WebLLM vs server classifications stay unchanged.
- Pro Providers Embedded subtab: add Inference Backend select + Unsloth status card and persistence; update descriptions; update subtab test expectations.
- Provider diagnostics embedded card shows active backend/Unsloth status.
- Embedded tests (see §7.7); run `vendor/bin/phpunit` on embedded tests selected for this repo.
- **Exit:** selecting `inference_backend=unsloth` routes `embedded` provider chat through Unsloth; abilities and Site Health list it; REST/shortcode treat Unsloth ids as server-side; all existing embedded tests pass.

### Phase 5 — Docs, validation, smoke matrix (1.5–2.5 dev-days)

- `docs/features/ai-providers/unsloth/README.md`, `unsloth-integration.md`, `unsloth-troubleshooting.md`; update `docs/features/ai-providers/README.md`; add proposal index entry in `docs/project/proposals/README.md` (when the file is clean; see status note) and cross-reference from embedded docs.
- Update `addons/embedded/README.md`, `addons/embedded/includes/embedded/README.md`, `EMBEDDED_LLM_COMPARISON.md`.
- Run static gates: `composer run lint` (phpcs), `composer run lint:compat`, targeted PHPUnit suites (WordPress, core, Laravel, embedded), JS lint/tests if TS/JS changed; update compiled `admin-settings.min.js`/`.map` if required by repo convention.
- Manual smoke matrix (see §10).
- **Exit:** docs reviewed; all gates green; manual smoke checklist completed against Unsloth Desktop/Studio on a developer machine.

### Phase 6 — Optional backlog (deferred, estimate separately)

- `/v1/chat/count_tokens` + `/v1/props` context detection wiring into budget manager; `/v1/embeddings` embedding provider; `/v1/responses` support if the router adopts the Responses API; `/v1/messages` Anthropic bridge reuse; Decision API `/v1/systemone`; image/audio/video provider capabilities; generic "local OpenAI-compatible" extraction of shared client traits with LM Studio/Ollama; onboarding wizard v1/v2 first-class Unsloth step.

**Total MVP estimate:** ~10–15 dev-days across Phases 0–5 (base provider ~6–9; embedded addon ~2–3; docs/smoke ~1.5–2.5). No new npm/composer dependencies.

---

## 10. Test and validation plan

### 10.1 Automated tests

WordPress (PHPUnit; Docker test env per repo docs):

- `tests/test-unsloth-client.php` — URL normalisation (root, trailing slash, `/v1`, double slash avoidance), model resolution order, auth header presence/absence, `enable_tools: false` always present unless filter, never `enabled_tools`/`session_id`, tool message pairing/orphan stripping, vision content pass-through, SSE stream parsing (`data:` lines, tool-call deltas, `[DONE]`), non-stream response normalisation, error mapping for 401/403/404/connection refused/timeout/500/malformed JSON, `list_models` cache shaping, `test_connection` timeout ≥30 s, `set_api_key` override.
- `tests/test-unsloth-provider-client.php` — interface delegation, `stream()` sets `stream` + callback, slug `unsloth`.
- `tests/test-unsloth-settings.php` (or additions to existing settings tests) — sanitisation of endpoint/model/key/thinking/enable, sensitive-field list includes `unsloth_api_key`, priority-list sanitisation accepts `'unsloth'`, settings save does not wipe key.
- `tests/test-unsloth-admin-ajax.php` — nonce/capability checks, missing endpoint, 401 handling, fetch models parsing/pagination tolerance, key never present in response/log, SSRF validator invoked (localhost allowed, metadata blocked, LAN requires filter).
- `tests/test-unsloth-router.php` — routing to client, provider priority order, draft/verification fallback.
- `tests/test-unsloth-model-config.php` — provider appears only when enabled + endpoint set; label `Unsloth (Local)`.
- `tests/test-credential-resolver-unsloth.php` — `UNSLOTH_API_KEY` env/constant resolution, `has_credentials('unsloth')` false when missing key, true when present; not treated as no-key.
- `tests/test-unsloth-diagnostics.php` — diagnostics test dispatch, error guidance, no secret output.

Core / adapters:

- `lib/core/tests/Unit/Infrastructure/Provider/UnslothClientTest.php` — slug, requires key, base URL normalisation, auth headers, chat payload includes `enable_tools: false`, stream, listModels.
- `lib/core/tests/.../ProviderRouterTest` / `SettingsStoreContractTest` / `ServiceProviderTest` updates (aliases, registered provider list, URL map).
- `lib/laravel-adapter/tests/...` and `lib/craft-adapter/tests/...` where URL map/no-key tests exist (do not add unsloth to no-key assertions; add key-required test).

Embedded addon:

- `addons/embedded/tests/php/test-embedded-unsloth-backend.php`
- `addons/embedded/tests/php/test-embedded-unsloth-routing.php`
- `addons/embedded/tests/php/test-embedded-abilities-unsloth.php`
- Updates to `test-embedded-provider-subtab-integration.php`, `test-embedded-provider-dropdown.php`, and any registry/health tests referenced by the addon README (check paths before running).

JS (if admin TS/JS touched): existing JS test runner for `assets/js` (Vitest/Jest per repo scripts); add tests for button request payload and rendering (no secret echo).

### 10.2 Manual smoke matrix

| Scenario | Steps | Expected |
|---|---|---|
| Unsloth Desktop on same machine | Install Unsloth Desktop; download a small GGUF; create API key in Settings → API; NV oOS: endpoint `http://127.0.0.1:8888`, paste key, Fetch Models, select id, Test Connection, enable. | Test succeeds; model list populated; chat works; `GET /v1/models` shows loaded flag if returned. |
| `unsloth run` CLI | `unsloth run --model unsloth/<repo>:<quant>`; copy printed URL + key into NV oOS. | Chat/stream/tool call succeed with printed port/key. |
| 401 handling | Revoke key or paste wrong key; Test Connection and send chat. | Actionable "create/copy key in Unsloth Settings → API" message; no key echoed/logged. |
| Server stopped | Stop Unsloth; Test Connection and chat. | "Could not reach Unsloth" guidance; no PHP fatal. |
| Model loading / crash | Request while model loads or after closing model tab. | Timeout/server-error guidance; retry works after reload. |
| Streaming | Enable streaming in chat; observe SSE; then over `--secure` Cloudflare tunnel with `stream:false`. | SSE chunks stream locally; over tunnel the non-streaming path succeeds (documented). |
| Tools | Assistant with an NV oOS tool (e.g. calculator/weather-style) vs tool-capable model. | Tool call round trip works; request body has `enable_tools:false`; Unsloth never executes host tools. |
| Vision | Attach image with vision-capable GGUF. | Content parts forwarded; model responds. |
| Embedded backend | Pro active; Providers → Embedded LLM: set backend Unsloth; select Unsloth model; test chat + `nvoos-embedded/get-llm-backends` + `get-model-list` + Site Health. | Active backend `unsloth`; health shows configured; abilities list Unsloth backend/models; REST/shortcode accept Unsloth model ids (no WebLLM enqueue/server-side rejection). |
| Docker/WSL | WordPress in Docker/WSL; Unsloth on Windows host; use `host.docker.internal`/LAN IP. | Documented guidance works; nothing depends on container `localhost`. |
| LAN | Unsloth `-H 0.0.0.0`; endpoint `http://192.168.x.x:8888`; add host to `wp_mcp_ai_allowed_ai_provider_hosts`; Test Connection. | Works when whitelisted; blocked with clear message when filter not set; plain-HTTP warning shown. |

### 10.3 Static/quality gates

- `composer run lint` (WPCS) and `composer run lint:compat` for new/changed PHP.
- Targeted PHPUnit suites; no full-suite requirement unless touched shared code warrants it.
- JS lint/tests and asset rebuild only if `assets/js/admin-settings.*` is modified.
- Confirm folder READMEs updated for new PHP folders (none new except existing `includes/` root and `addons/embedded/includes/embedded/`, both already have READMEs).

---

## 11. Documentation deliverables

1. **`docs/features/ai-providers/unsloth/README.md`** — overview, why Unsloth, supported/unsupported endpoints, quickstart, privacy/security notes.
2. **`docs/features/ai-providers/unsloth/unsloth-integration.md`** — setup for Unsloth Desktop, Studio, and `unsloth run`; creating/copying `sk-unsloth-…`; endpoint/API key/model settings; Fetch Models; test; Docker/WSL `host.docker.internal`; LAN + `wp_mcp_ai_allowed_ai_provider_hosts`; `stream:false` over tunnel; `--disable-tools` warning; embedded backend selection (single credential source).
3. **`docs/features/ai-providers/unsloth/unsloth-troubleshooting.md`** — 401, 404/port, connection refused, model loading, `Lost connection to the model server`, context length, tool unsupported, SSE tunnel, LAN SSRF filter, mixed-content plain HTTP warning, AGPL/licence note (no bundled binaries).
4. Update `docs/features/ai-providers/README.md` and provider reference/quick reference entries where local providers are listed.
5. `addons/embedded/README.md` backend table + `addons/embedded/includes/embedded/README.md` public surface + `addons/embedded/docs/features/ai-providers/embedded/EMBEDDED_LLM_COMPARISON.md` (three local options: WebLLM, server llama.cpp, Unsloth API).
6. `docs/project/proposals/README.md` index entry (add once the dirty working-tree changes are settled — this proposal file was created without modifying that currently modified index).
7. Inline settings help text: "Starting Unsloth (`unsloth run`) prints your endpoint URL and `sk-unsloth-…` key. Use `--disable-tools` whenever Unsloth is reachable beyond localhost. Never paste your key into logs or screenshots."

---

## 12. Decisions requested

| ID | Decision | Recommendation |
|---|---|---|
| D-1 | Canonical slug and label | `unsloth`; `Unsloth (Local AI)`. |
| D-2 | Default endpoint placeholder/port | Operator-supplied; placeholder `http://127.0.0.1:8888`; accept both root and `/v1`, normalise; never assume a port silently. |
| D-3 | API key requirement | Required for Unsloth Studio: do not add to no-key providers; store as sensitive setting; support `UNSLOTH_API_KEY` env/constant; allow saving before key is set, but Test Connection/request gives actionable 401 guidance; key never echoed. |
| D-4 | Server-side tools | Always send `enable_tools: false` by default; never send `enabled_tools`/`session_id`; advanced filter override documented as unsafe; docs push `--disable-tools` on exposed servers. |
| D-5 | Model resolution | `options.model` → `unsloth_model` → `default`; Fetch Models populates ids. |
| D-6 | Client implementation | Dedicated `WP_MCP_AI_Unsloth_Client` (no subclassing LM Studio client); optional shared-trait refactor deferred and protected by tests. |
| D-7 | MVP scope | Chat (stream/non-stream), tools, vision pass-through, models/test; defer Responses/Anthropic/embeddings/token-count/decision/media endpoints. |
| D-8 | Thinking/sampling controls | No sampling hard-coding; optional `unsloth_thinking_mode` (`auto`/`on`/`off`, default `auto`); pass existing options through. |
| D-9 | Network/SSRF policy | Reuse `wp_mcp_ai_validate_ai_provider_url()`; document `wp_mcp_ai_allowed_ai_provider_hosts` for LAN; warn on plain-HTTP non-loopback; allow `localhost`/`127.0.0.1`/`host.docker.internal`. |
| D-10 | Streaming over tunnels | Document `stream: false` required over Cloudflare quick tunnel; no auto-detection; do not retry/duplicate requests silently. |
| D-11 | Onboarding wizard | Out of MVP: provider settings + diagnostics + probe + create-team option included; wizard v1/v2 step deferred to Phase 6 unless owner wants it in Phase 5. |
| D-12 | Laravel/Craft parity | In Phase 3, include core client + registrar + settings URL map + key-required semantics; no no-key bypass. |
| D-13 | Embedded addon inclusion | Add Unsloth as a third `NV_oOS_Embedded_LLM_Backend` (`unsloth`) delegating to `WP_MCP_AI_Unsloth_Client`; single source of truth `unsloth_*` settings; no duplicate endpoint/key fields in embedded settings. |
| D-14 | Embedded auto ordering | Auto prefers `unsloth` only when `enable_unsloth` is on and endpoint/key configured (then `server_side` → `client_side`); when Unsloth is not enabled, auto behaviour is unchanged. Explicit `inference_backend=unsloth` always supported. |
| D-15 | Embedded model availability | `is_available()` requires client class + endpoint + key (no network); `get_available_models()` uses cached `/v1/models` + configured model + `default` (no blocking network); `get_health_status()` reports static config + last cached connectivity; classify Unsloth model ids as server-side via shared helper used by shortcode + REST. |

---

## 13. Risks and mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Unsloth Studio/API is Beta and evolving; older builds lack the external API | Connection errors/feature drift | Document minimum "recent Unsloth Studio/Desktop" requirement; loose parsing; feature-detect optional endpoints; `/openapi.json`/`/v1/props` only as optional diagnostics; contract fixtures. |
| Required API key vs local-server norm | Users copy Ollama/LM Studio workflow and forget the key → 401 | Actionable 401 copy everywhere (Test Connection, AJAX, chat error, diagnostics); placeholder mentions `sk-unsloth-…`; `UNSLOTH_API_KEY` env support; docs quickstart. |
| Unsloth server-side tools enabled by `unsloth run` default | Host code execution / prompt-injection escalation if combined with agent tools | Provider always sends `enable_tools: false` and never `enabled_tools`/`session_id`; docs/settings warn; recommend `--disable-tools` on any network-exposed instance; tests assert payload. |
| `localhost` resolution inside Docker/WSL differs from host | Test fails though Unsloth is running | Docs use `host.docker.internal` or LAN IP; validation already allows `host.docker.internal`; troubleshooting entry. |
| LAN IP blocked by SSRF validator | `192.168.x.x` test fails | Clear error already tells admins about `wp_mcp_ai_allowed_ai_provider_hosts`; document exact snippet; warning about plain HTTP. |
| SSE over Cloudflare quick tunnel | Streaming appears broken | Document `stream: false` over tunnel; no false claims; suggestion to use LAN/local. |
| Embedded model ids rejected as client-side WebLLM | Embedded chat fails with `embedded_client_side_only` or enqueues WebLLM scripts | Shared server-side classifier used by shortcode filter and REST guard; tests for Unsloth ids + WebLLM ids + llama.cpp ids. |
| Two ways to configure (provider vs embedded) causing confusion/duplicate secrets | Misconfig/leaked keys in two places | Single credential source in `unsloth_*`; embedded UI shows status/link only; explicit doc guidance on when to use the `unsloth` provider vs `embedded` + Unsloth backend. |
| Model list cache staleness for embedded abilities | Missing new models in model picker | Cache TTL short (5 min); Fetch Models / Test Connection refreshes; configured model and `default` always included; filter to allow live refresh. |
| Duplicate client maintenance (LM Studio vs Unsloth) | Drift/bugs in SSE/tool handling | Phase 1 focused client; later trait extraction guarded by tests; keep shared behavior contracts in fixtures. |
| Key leakage in AJAX/logs/screenshots | Credential compromise | Sensitive setting, password input, `has_key` boolean only, never log key/body, key never in URLs; admin help warns; Unsloth hashes keys and supports revocation/expiry. |
| AGPLv3 of `studio/*`/`unsloth_cli/*` | Licence contamination if bundled | HTTP-only integration; no binaries/assets bundled; documented note; review any future bundling. |
| Required Pro addon for embedded backend | Base-only sites miss embedded path | Base `unsloth` provider works in base plugin; embedded integration is additive and gated by `class_exists`/Pro activation as today. |
| Model names with slashes/colons (e.g. `unsloth/...:UD-Q4_K_XL`) in sanitisation/slug checks | Model rejected or mangled | Free-text model setting (not `sanitize_key`); client passes exact id; embedded classifier compares exact ids (normalised only where existing `sanitize_model_slug` is required, and documented). Verify `sanitize_text_field` preserves slash/colon/underscore/dash/dot. |

---

## 14. Open questions

1. **Onboarding wizard inclusion:** add Unsloth to the wizard provider chooser now (Phase 5) or leave it settings-only until provider adoption? (D-11 recommends defer.)
2. **Embedded backend auto ordering:** confirm `unsloth` first when `enable_unsloth` is on (D-14) vs always requiring explicit `inference_backend=unsloth`.
3. **Embedded settings persistence:** mirror `embedded_inference_backend` into `nvoos_embedded_settings['inference_backend']` vs teach the registry to read `wp_mcp_ai_settings` fallback — pick the cleaner save path during Phase 4 planning.
4. **Thinking mode UI:** include `unsloth_thinking_mode` select in Phase 2 settings or defer to Phase 6? (Recommend Phase 3, low cost.)
5. **Shared local OpenAI-compatible trait:** extract now with LM Studio or defer until a third local provider lands?
6. **Direct `llama-server` usage via `unsloth` provider:** docs focus on Unsloth Studio/`unsloth run`; if users point at a bare `llama-server`, key field can be any non-empty placeholder or use LM Studio provider. Confirm whether to explicitly document this workaround or restrict provider copy to Unsloth's API only.
7. **Proposal index entry:** `docs/project/proposals/README.md` currently has uncommitted changes (docs-hub work); add the proposal 213 index line when that file is next touched.

---

## 15. Sources (fetched 2026-12-18)

### Unsloth official documentation

- Unsloth documentation index / AI-agent index: `https://unsloth.ai/docs/llms.txt`
- Unsloth API overview: `https://unsloth.ai/docs/basics/api.md` — endpoints, auth (`sk-unsloth-…`), model loading, `unsloth run`, streaming, tool calling, server-side tool policy, regions/ports, troubleshooting.
- Curl & HTTP reference: `https://unsloth.ai/docs/integrations/connect-curl-and-http-to-unsloth.md` — request/response examples, SSE, Responses/Anthropic dialects, embeddings, Decision API, server-side tool fields, troubleshooting.
- Tool calling guide: `https://unsloth.ai/docs/basics/tool-calling-guide-for-local-llms.md` — OpenAI `tools` loops, `tool_choice`, extra sampling fields, model examples, llama.cpp tool setup.
- MCP with local LLMs: `https://unsloth.ai/docs/basics/mcp.md` — Studio MCP defaults/custom servers, local stdio vs HTTP security, remote/LAN restrictions.
- Unsloth Desktop: `https://unsloth.ai/docs/desktop.md` — app scope, platforms, FAQ (no telemetry, OpenAI-compatible APIs, custom folders).
- How to Run models with Unsloth (Studio chat): `https://unsloth.ai/docs/new/studio/chat.md` — auto parameter tuning, auto-healing tool calling, code execution, model detection.
- Unsloth Start: `https://unsloth.ai/docs/integrations/unsloth-start.md` — `unsloth start`, env vars `UNSLOTH_STUDIO_URL` / `UNSLOTH_API_KEY`, model/context flags.
- LAN access: `https://unsloth.ai/docs/basics/lan.md` — LAN modes, address exposure table, `-H 0.0.0.0`, plain HTTP warning, server-side tools warning.
- llama-server & OpenAI endpoint: `https://unsloth.ai/docs/basics/inference-and-deployment/llama-server-and-openai-endpoint.md` — OpenAI-compatible serving, `--jinja` tool system-message quirk.
- Security in Unsloth: `https://unsloth.ai/docs/new/studio/security.md` — sandboxing, scanners, login limits, `--secure`, hashed/encrypted keys, approval modes.
- Licensing: `https://raw.githubusercontent.com/unslothai/unsloth/main/LICENSE` — Apache 2.0 (`unsloth/*`, `tests/*`, `scripts/*`) and AGPLv3 (`studio/*`, `unsloth_cli/*`).
- Sample model guide (API behavior examples): `https://unsloth.ai/docs/models/` (Qwen4-35B-A3B usage/hardware/MTP/MLX/quant context).

### Comparable local provider standards

- LM Studio OpenAI compatibility: `https://lmstudio.ai/docs/developer/openai-compat` — supported `/v1` endpoints, base URL usage, Codex/Responses compatibility.
- Ollama OpenAI compatibility: `https://docs.ollama.com/api/openai-compatibility` — supported fields/endpoints, local base URL and ignored key convention, Responses API stateless note, tool/vision support.

### Repository ground truth inspected

- Base provider clients/adapters: `includes/class-wp-mcp-ai-lm-studio-client.php`, `includes/class-wp-mcp-ai-ollama-client.php`, `includes/infrastructure/providers/*`, `lib/core/src/Infrastructure/Provider/*`, `lib/core/src/Application/Provider/ProviderRouter.php`, `lib/core/src/Infrastructure/Cost/CostCalculator.php`, `lib/core/src/Application/Provider/Confidence/OpenAiLogprobExtractor.php`.
- Wiring/admin: `includes/class-wp-mcp-ai-container.php`, `includes/class-wp-mcp-ai-language-model-router.php`, `includes/class-wp-mcp-ai-model-config.php`, `includes/admin/class-wp-mcp-ai-admin-settings.php`, `includes/admin/class-wp-mcp-ai-admin-settings-base.php`, `includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php`, `includes/admin/class-wp-mcp-ai-provider-diagnostics.php`, `includes/admin/class-wp-mcp-ai-model-config-renderer.php`, `includes/admin/class-wp-mcp-ai-onboarding-provider-probe.php`, `includes/admin/class-wp-mcp-ai-admin-create-team-button.php`, `includes/cli/class-wp-mcp-ai-cli-provider-command.php`, `assets/js/admin-settings.js`, `assets/js/src/admin/settings.ts`, `includes/bootstrap/helpers.php` (`wp_mcp_ai_validate_ai_provider_url`), `includes/bridge/class-wp-mcp-ai-credential-resolver.php`.
- Embedded addon: `addons/embedded/README.md`, `addons/embedded/includes/class-nvoos-embedded.php`, `addons/embedded/includes/embedded/interface-nvoos-embedded-llm-backend.php`, `addons/embedded/includes/embedded/class-nvoos-embedded-backend-registry.php`, `addons/embedded/includes/embedded/class-nvoos-embedded-server-backend.php`, `addons/embedded/includes/embedded/class-nvoos-embedded-client-backend.php`, `addons/embedded/includes/embedded/class-wp-mcp-ai-embedded-client.php`, `addons/embedded/includes/embedded/README.md`, `addons/embedded/includes/abilities/class-nvoos-embedded-abilities.php`, `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php`, `includes/admin/class-wp-mcp-ai-admin-settings.php` (`get_embedded_provider_effective_settings`), `includes/services/class-wp-mcp-ai-model-service.php` (`get_embedded_models`), `includes/class-wp-mcp-ai-shortcode.php` (embedded server-model filter), `includes/class-wp-mcp-ai-rest.php` (embedded server guard), `addons/embedded/tests/php/*`.
- Proposal conventions: `docs/project/proposals/README.md`, `docs/project/proposals/209-acp-durable-session-persistence-proposal.md`, `docs/project/proposals/212-docs-hub-knowledge-base-parity-research.md`.
