# Features — AI Providers — Unsloth

Local AI via **Unsloth** — Unsloth Desktop, Unsloth Studio, or the `unsloth run` CLI — exposed to NV oOS through Unsloth's OpenAI-compatible HTTP API.

**Provider slug:** `unsloth`  
**Settings location:** Settings → NV oOS → Providers → **Unsloth (Local AI)**  
**Base client:** `WP_MCP_AI_Unsloth_Client` (`includes/class-wp-mcp-ai-unsloth-client.php`)

## What belongs here

- Unsloth overview and endpoint support matrix (this page)
- [Unsloth integration guide](./unsloth-integration.md) — setup, settings, Docker/WSL, LAN, tunnels, embedded backend
- [Unsloth troubleshooting](./unsloth-troubleshooting.md) — 401/404, connection failures, model loading, streaming, SSRF

## What doesn't belong here

- Model catalog and specifications → `../../../reference/models/`
- Provider settings admin UI → `../../../admin-guides/settings/`
- Provider client implementation → `../../../developer/`

## Why Unsloth

- **OpenAI-compatible API** — `POST /v1/chat/completions`, `GET /v1/models`, SSE streaming, client-side tool calling, and OpenAI-style vision content parts, all over the same bearer-authenticated port.
- **Local-first inference** — run a GGUF model on your own machine or server via Unsloth Desktop, Unsloth Studio, or `unsloth run`; costs `$0` in token billing (the cost calculator records `unsloth` as a zero-cost provider).
- **Dynamic GGUFs and quantisation** — model ids look like `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`; the client preserves model ids exactly (no slug mangling).
- **First-class in NV oOS** — settings subtab, Fetch Models, Test Connection, provider diagnostics card, onboarding probe, router priority list, and an **Embedded LLM** backend option so the Embedded addon can delegate to the Unsloth server (see [Embedded backend](#embedded-llm-backend)).
- **No new infrastructure** — the integration is **HTTP only**: no bundled binaries, no Python on the WordPress host, no database schema change.

## Supported endpoint surfaces

Unsloth speaks multiple dialects on the same port. NV oOS uses the OpenAI-compatible surfaces:

| Surface | Endpoint | Status in NV oOS |
|---|---|---|
| OpenAI Chat Completions | `POST /v1/chat/completions` | **Supported** — primary path (streaming + tool calling + vision) |
| Models | `GET /v1/models` | **Supported** — Test Connection, Fetch Models, model picker |
| Server properties | `GET /v1/props` | Not used (optional diagnostics; deferred to backlog) |
| OpenAI Responses | `POST /v1/responses` | Deferred — stateless only |
| Anthropic Messages | `POST /v1/messages` | Deferred |
| Completions | `POST /v1/completions` | Not supported |
| Embeddings | `POST /v1/embeddings` | Deferred — no embedding provider yet |
| Token counting | `POST /v1/chat/count_tokens` | Deferred — budget integration |
| Images / audio / video | `/v1/images/*`, `/v1/audio/*`, `/v1/videos/*` | Not supported |
| Decision API | `POST /v1/systemone` | Not supported |

## Quickstart

1. Start Unsloth Desktop/Studio or `unsloth run` and copy the endpoint URL (commonly `http://127.0.0.1:8888`) and the API key printed on start up.
2. In Unsloth **Settings → API**, create or copy a key starting with `sk-unsloth-…`.
3. In NV oOS open **Settings → NV oOS → Providers → Unsloth (Local AI)**:
   - Enable **Unsloth Provider**
   - **Endpoint URL**: `http://127.0.0.1:8888` (root form also accepts a `/v1` suffix — it is normalised, never `/v1/v1`)
   - **API Key**: paste the `sk-unsloth-…` key
   - Click **Fetch Models**, then select a model (blank resolves to `default`)
   - Optionally choose **Thinking Mode** (`auto` / `on` / `off`)
4. Click **Test Unsloth Connection** — expect a green success with the model count.
5. Select `unsloth` as the assistant provider (or add it to your provider priority list) and chat.

Full details, network modes, and the Embedded LLM backend option are in the [integration guide](./unsloth-integration.md).

## Safety defaults (read before exposing Unsloth)

- **API key is mandatory.** Unsloth requires `Authorization: Bearer sk-unsloth-…` on **every** request, including `GET /v1/models`. NV oOS never treats `unsloth` as a no-key provider; missing keys fail fast without sending an unauthenticated request. Keys resolve from settings, or from the `UNSLOTH_API_KEY` environment variable / PHP constant.
- **No host code execution.** Unsloth can expose Python/terminal/web-search tools on the host when a request sends `"enable_tools": true` (`unsloth run` enables them by default). NV oOS **always sends `"enable_tools": false`** and never sends `enabled_tools` or `session_id`. NV oOS executes its own tools client-side as usual. Only the documented advanced filter `wp_mcp_ai_unsloth_enable_server_tools` (default `false`) can override this — do not use it unless you fully understand the risk.
- **Run `unsloth run --disable-tools`** whenever Unsloth is reachable beyond localhost (LAN or tunnel), so host-side tools are forced off on every endpoint regardless of the request.
- **Secrets never leak.** `unsloth_api_key` is a sensitive field: encrypted at rest, masked in the UI, never returned by AJAX (responses carry a `has_key` boolean only), and never placed in a URL or logs.
- **Privacy is conditional on topology.** Loopback (`127.0.0.1` / `localhost`) keeps prompts on the host. LAN (`-H 0.0.0.0`) is plain HTTP and visible on the network. `--secure` exposes an HTTPS Cloudflare quick-tunnel URL (SSE does not survive the tunnel — use `stream: false`).
- **SSRF policy.** The endpoint is validated before any request. `localhost`, `127.0.0.1`, and `host.docker.internal` are allowed by default; cloud metadata endpoints and private/reserved ranges (e.g. `192.168.x.x`) are blocked unless the host is whitelisted with the `wp_mcp_ai_allowed_ai_provider_hosts` filter.
- **No bundled binaries / licence hygiene.** NV oOS integrates **over HTTP only** and bundles none of Unsloth's code. In the Unsloth repository, files under `unsloth/*`, `tests/*`, and `scripts/*` are **Apache 2.0**, while optional `studio/*` and `unsloth_cli/*` files are **AGPLv3**. Because nothing is redistributed there is no derivative-work or AGPL propagation — do **not** vendor Unsloth Studio or the CLI inside an NV oOS addon without an explicit AGPL review.

## Embedded LLM backend

When the **Embedded** addon is active, its **Embedded LLM** feature can use Unsloth as its server-side inference backend instead of llama.cpp:

- Configure the endpoint, API key, and model **once** under **Providers → Unsloth (Local AI)** (single credential source).
- Then open **Providers → Embedded LLM** and set **Inference Backend** to **Unsloth** (or leave **Auto** — auto prefers Unsloth when it is enabled, configured, and available).
- Unsloth model ids classify as server-side models for the REST guard and shortcode; WebLLM ids still classify client-side.
- The `nvoos-embedded/get-llm-backends` and `nvoos-embedded/get-model-list` abilities include the Unsloth backend and its models.

See [Unsloth integration guide → Embedded backend](./unsloth-integration.md#embedded-llm-backend) and `addons/embedded/docs/features/ai-providers/embedded/EMBEDDED_LLM_COMPARISON.md`.

## Documentation map

| Document | Contents |
|---|---|
| [unsloth-integration.md](./unsloth-integration.md) | Setup for Desktop/Studio/`unsloth run`, settings reference, Fetch Models, Docker/WSL, LAN whitelist, `--secure` tunnels, env key, filters, embedded backend |
| [unsloth-troubleshooting.md](./unsloth-troubleshooting.md) | Error-by-error fixes for connection, auth, models, streaming, tool calls, SSRF, and embedded backend issues |
