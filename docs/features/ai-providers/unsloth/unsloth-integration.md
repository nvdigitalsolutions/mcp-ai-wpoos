# Unsloth Integration Guide

## Overview

Unsloth Desktop, Unsloth Studio, and the `unsloth run` CLI expose an OpenAI-compatible HTTP API on a local port. NV oOS registers this as the **`unsloth`** provider (`WP_MCP_AI_Unsloth_Client`) so assistants, REST requests, the Embedded LLM backend, the core/Laravel/Craft runtimes, and the WP-CLI provider commands can use a locally hosted Unsloth model.

Key properties of the integration:

- **Bearer auth on every request** — `GET /v1/models`, connection tests, model fetches, chat, and streaming all send `Authorization: Bearer sk-unsloth-…`. Unsloth is **not** a no-key provider; without a key the client fails fast with an actionable error and sends no HTTP.
- **Exact model ids** — ids such as `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL` and `gemma-4-26B-A4B-it-GGUF` keep their `/` and `:`; a blank model resolves to `default`.
- **URL normalisation** — the endpoint may be entered as `http://127.0.0.1:8888` or `http://127.0.0.1:8888/v1`; the client normalises so requests always target `…/v1/models` and `…/v1/chat/completions` (never `/v1/v1`).
- **Safety default** — chat requests always send `"enable_tools": false` and never `enabled_tools` / `session_id` (see [Safety defaults](#4-safety-defaults-and---disable-tools)).
- **Feature gate** — `enable_unsloth` defaults to **off**. Nothing changes for existing sites until you enable it and configure an endpoint.

---

## 1. Run Unsloth and create an API key

Use whichever Unsloth surface you prefer; all three speak the same API:

| Surface | Typical start | Notes |
|---|---|---|
| Unsloth Desktop | App | Beta; use a recent version — older versions may not expose the external API |
| Unsloth Studio | `unsloth studio` | Listens on localhost by default; commonly port `8888` |
| `unsloth run` CLI | `unsloth run --model unsloth/<repo>:<quant>` | Prints the endpoint URL and API key to the console; tools are **on by default** — see `--disable-tools` below |

1. Start Unsloth and note the **endpoint URL** printed on startup (examples in Unsloth's docs and Studio use `http://localhost:8888` / `http://127.0.0.1:8888`; `unsloth run` prints the exact URL — do not assume a port).
2. In Unsloth open **Settings → API**, create a key (name + optional expiry) and copy it. Keys start with `sk-unsloth-…`, are stored hashed, shown **once**, and can be revoked later.
3. Copy the key now — it will not be displayed again.

> **Key custody:** treat `sk-unsloth-…` like any other secret. Never paste it into screenshots, tickets, or logs. Revoked keys return `401`.

---

## 2. Configure NV oOS

Open **Settings → NV oOS → Providers → Unsloth (Local AI)** (dashboard subtab `providers` → `unsloth`, or the legacy settings page).

| Field | Setting key | Default | What to enter |
|---|---|---|---|
| Enable Unsloth Provider | `enable_unsloth` | `false` | Check to make `unsloth` available to assistants, REST, model pickers, and the Embedded backend |
| Unsloth Endpoint URL | `unsloth_endpoint_url` | `''` | `http://127.0.0.1:8888` — root or `/v1` form accepted; trailing slashes stripped |
| Unsloth Model | `unsloth_model` | `''` | Exact model id; use **Fetch Models** to populate. Blank → `default` |
| Unsloth API Key | `unsloth_api_key` | `''` | `sk-unsloth-…` (stored encrypted, masked in the UI, never echoed by AJAX) |
| Unsloth Thinking Mode | `unsloth_thinking_mode` | `auto` | `auto` omits `enable_thinking`; `on` sends `true`; `off` sends `false` |

### Fetch Models and Test Connection

- **Fetch Models** (`wp_mcp_ai_fetch_unsloth_models` / `wp_mcp_ai_test_unsloth_connection`) calls `GET /v1/models` with the bearer token (preferring the key you just typed, then the saved key, then `WP_MCP_AI_Credential_Resolver`). On success you get the model list, model count, and any models Unsloth reports as `loaded`. Responses carry a `has_key` boolean — never the key itself.
- **Test Unsloth Connection** uses a minimum timeout of 30 s (chat requests use at least 120 s). The connection test also warms the model and connectivity caches (5-minute TTL by default).
- **Provider diagnostics:** **Tools → AI Provider Connectivity Diagnostics** has an Unsloth card showing endpoint, selected model, key configured/missing, plus a Test button. The Embedded diagnostics card shows Unsloth endpoint/key/connectivity details while Unsloth is the active Embedded backend.

### Provider priority / model ordering

`unsloth` is included (after `lm_studio`) in provider priority lists, REST validation, the assistant provider selector, the professional selector, and `WP_MCP_AI_Model_Config::get_all_provider_slugs()` (runtime-discovered provider with no static catalogue entries). Configure the priority list in settings if you want Unsloth tried before/after cloud providers.

---

## 3. Endpoint addressing: same machine, Docker/WSL, LAN

### Same machine (recommended)

Use `http://127.0.0.1:8888` (or `http://localhost:8888`). Loopback is allowed by the SSRF validator (`wp_mcp_ai_validate_ai_provider_url()`) with no extra configuration.

### WordPress in Docker or WSL2, Unsloth on the Windows/macOS host

`localhost` inside a container refers to the container itself. Point NV oOS at the host instead:

```text
http://host.docker.internal:8888
```

`host.docker.internal` is allowed by the SSRF validator by default. On Linux Docker you may need to add the host-gateway alias to the container (`--add-host=host.docker.internal:host-gateway`). If that is not possible, use the host's LAN IP and whitelist it as described below.

### LAN access (another machine)

1. Start Unsloth bound to all interfaces, e.g. `unsloth studio -H 0.0.0.0` (or `unsloth run -H 0.0.0.0`). Unsloth warns that LAN traffic is **plain HTTP and unencrypted**.
2. Because the endpoint is a private LAN IP (e.g. `192.168.1.42`), the SSRF validator blocks it until it is explicitly whitelisted. Add the host via the `wp_mcp_ai_allowed_ai_provider_hosts` filter in an mu-plugin:

```php
add_filter(
	'wp_mcp_ai_allowed_ai_provider_hosts',
	static function ( $hosts ) {
		$hosts[] = '192.168.1.42';
		return $hosts;
	}
);
```

3. Enter `http://192.168.1.42:8888` as the endpoint URL. The settings field shows a plain-HTTP warning; treat LAN endpoints as trusted-network only and keep Unsloth behind a firewall.
4. Cloud metadata addresses (`169.254.169.254`, `metadata.google.internal`, `100.100.100.200`) are always blocked.

### Public tunnel (`--secure`)

`unsloth studio --secure` binds loopback and exposes an HTTPS Cloudflare quick-tunnel URL. **Server-sent events do not survive the quick tunnel** — Unsloth's docs instruct clients to set `"stream": false`. NV oOS does not auto-detect the tunnel: when using `--secure`, disable streaming in the chat request (`stream: false`) and use the non-streaming path. The tunnel URL (e.g. `https://abc.trycloudflare.com/v1`) is public HTTPS and passes the validator; keep the API key secret and run with `--disable-tools`.

---

## 4. Safety defaults and `--disable-tools`

Unsloth's server-side tools (`enable_tools: true` with `enabled_tools` such as `python`, `terminal`, `web_search`) execute code **as the local user on the Unsloth host**. Anyone with the API key and network access could run code if tools are enabled.

- **NV oOS never opts in.** The payload builder always sends `"enable_tools": false` and never sends `enabled_tools` or `session_id`, regardless of request options. NV oOS's own tools still work normally — they execute on the WordPress side.
- **`unsloth run` enables tools by default**, including when bound to `0.0.0.0`. Start Unsloth with **`--disable-tools`** whenever it is reachable beyond loopback: this forces tools off on every endpoint and requests cannot override it.
  - `--disable-tools` → tools forced off everywhere.
  - `--enable-tools` → tools forced on; avoid on shared networks.
  - `unsloth studio`/Desktop → per-request `enable_tools` controls access; omitted means off.
- **Advanced/unsafe override:** the `wp_mcp_ai_unsloth_enable_server_tools` filter (default `false`) can flip `enable_tools` to `true` for an operator who deliberately wants Unsloth host tools. It is not exposed in the UI and is documented here only as an escape hatch.

---

## 5. Env vars and constants (no UI key)

The credential resolver's standard `{PROVIDER}_API_KEY` convention applies:

- Environment variable: `UNSLOTH_API_KEY`
- PHP constant: `define( 'UNSLOTH_API_KEY', 'sk-unsloth-…' );`

Resolution order for the Unsloth client: instance override (`set_api_key()`) → `unsloth_api_key` setting → `WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' )` (settings, WP 7.0 connector, env var, constant). On first activation `wp_mcp_ai_auto_detect_env_keys()` also copies `UNSLOTH_API_KEY` into the settings key when nothing is configured.

`unsloth` is deliberately **not** in the resolver's no-key list (`ollama`, `lm_studio`, `embedded`). Even with an env key, the client sends `Authorization: Bearer …` on all requests.

---

## 6. Thinking mode

| Source | Values | Effect on payload |
|---|---|---|
| `unsloth_thinking_mode` setting | `auto` (default) | `enable_thinking` key omitted (Unsloth default applies) |
| | `on` | `"enable_thinking": true` |
| | `off` | `"enable_thinking": false` |
| Per-request option `enable_thinking` | boolean | Overrides the setting |
| Per-request option `thinking_mode` | `on` / `off` / `auto` | Overrides the setting when `enable_thinking` is not supplied |

Only `on`/`off` add the `enable_thinking` key. No sampling values are forced — temperature/top_p/top_k/min_p are passed through only when supplied by the caller, leaving Unsloth's recommended model defaults intact.

---

## 7. Streaming

- Chat requests honour `stream: true`, parsing SSE `data: {…}` chunks (content deltas, reasoning deltas, tool calls, `[DONE]`), and also fall back to plain JSON responses transparently.
- The client uses a realtime cURL stream when cURL is available; the `wp_mcp_ai_unsloth_realtime_stream_enabled` filter (default `function_exists( 'curl_init' )`) can disable it and force the `wp_remote_post` + SSE-buffer parser path.
- `wp_mcp_ai_unsloth_stream_request_args` filters the streaming request arguments (timeouts/headers) before dispatch.
- Over a Cloudflare quick tunnel (`--secure`), pass `stream: false` (SSE cannot traverse the tunnel).

---

## 8. Filters reference

| Filter | Default | Purpose |
|---|---|---|
| `wp_mcp_ai_default_unsloth_endpoint_url` | `''` | Default value for the endpoint field (mirrors `wp_mcp_ai_default_lm_studio_endpoint_url`); not a silent port default |
| `wp_mcp_ai_unsloth_enable_server_tools` | `false` | **Advanced/unsafe** override for `enable_tools` — leave `false` |
| `wp_mcp_ai_unsloth_models_cache_ttl` | `300` (5 min) | TTL for `wp_mcp_ai_unsloth_models` transient |
| `wp_mcp_ai_unsloth_connectivity_cache_ttl` | `300` (5 min) | TTL for `wp_mcp_ai_unsloth_connectivity` transient |
| `wp_mcp_ai_unsloth_realtime_stream_enabled` | `function_exists( 'curl_init' )` | Toggle realtime cURL streaming |
| `wp_mcp_ai_unsloth_stream_request_args` | stream args | Modify streaming request arguments |
| `wp_mcp_ai_allowed_ai_provider_hosts` | `localhost`, `127.0.0.1`, `host.docker.internal` | Whitelist LAN/other hosts for endpoint validation |
| `nvoos_embedded_unsloth_live_model_refresh` | `false` | Embedded Unsloth backend: when `true`, refresh models live during health/model listing instead of cache-only reads |

---

## 9. Embedded LLM backend

The **Embedded** addon (`addons/embedded`) can use Unsloth as a server-side inference backend. This is a **network backend** — it delegates to `WP_MCP_AI_Unsloth_Client`, needs **no `shell_exec`**, installs **no binaries**, and stores **no model files** on the WordPress host.

1. Configure **Providers → Unsloth (Local AI)** once: enable, endpoint URL, API key, model. This is the single credential source — the Embedded backend reuses these settings and the base client's model cache.
2. Open **Providers → Embedded LLM** (Pro `WP_MCP_AI_Section_Pro_Providers` embedded subtab, or the embedded settings screen) and choose **Inference Backend**:
   - `unsloth` — force the Unsloth Local API backend;
   - `auto` — the registry prefers Unsloth when `enable_unsloth` is on, the endpoint/key are configured, and the backend is available; otherwise it resolves `server_side` (llama.cpp) → `client_side` (WebLLM) exactly as before;
   - `server_side` / `client_side` — unchanged.
   The canonical option is `nvoos_embedded_settings['inference_backend']` (`auto`, `unsloth`, `server_side`, `client_side`). The Pro Providers field `embedded_inference_backend` mirrors it — the settings section sanitises the raw submitted value and writes it through to `nvoos_embedded_settings` while preserving all other embedded keys.
3. Select an **Unsloth model** in the embedded model list (`[Unsloth] <model id>` entries come from the base client's cached model list plus the configured model; blank resolves to `default`).
4. Verify:
   - **Site Health** / the Embedded diagnostics card show the active backend as Unsloth with endpoint, key state, and last connectivity result (`OK — <time>` or `Failed (<error code>)`).
   - WordPress Abilities `nvoos-embedded/get-llm-backends` lists the Unsloth backend, and `nvoos-embedded/get-model-list` returns the Unsloth models.
   - Chat/REST requests with an Unsloth model id are classified **server-side** by `NV_oOS_Embedded::is_server_side_embedded_model()` / `is_embedded_server_model()` — the browser never tries to enqueue WebLLM for an Unsloth id, and Unsloth ids are not rejected by the server-side REST guard.
5. The Embedded backend reads models **cache-only** (from `wp_mcp_ai_unsloth_models`, refreshed by Test Connection / Fetch Models) so `is_available()` and model listings stay fast and network-free. Enable `nvoos_embedded_unsloth_live_model_refresh` only if you want a live `GET /v1/models` during model listing.

Embedded settings diagnostics: **Providers → Embedded LLM** shows the backend selector and Unsloth status; the **AI Provider Connectivity Diagnostics** embedded card shows endpoint/model type per backend plus Unsloth endpoint, key state, and last connection test, with a link back to `providers` → `subtab=unsloth`.

---

## 10. Why choose Unsloth vs the other local options

| | Client-side WebLLM | Server-side llama.cpp | Unsloth Local API |
|---|---|---|---|
| Runs on | User's browser (WebGPU) | WordPress server CPU | Your machine or server (Unsloth Desktop/Studio/`unsloth run`) |
| WordPress `shell_exec` | No | Yes | **No** |
| Model files on WP host | No (browser cache) | Yes | No — served by Unsloth |
| API key | None | None | **Required** (`sk-unsloth-…`) |
| Best for | Shared hosting, zero setup | Self-contained server inference | Larger/better local models, GPU inference, existing Unsloth workflow |

See `addons/embedded/docs/features/ai-providers/embedded/EMBEDDED_LLM_COMPARISON.md` for the full comparison, and [Unsloth troubleshooting](./unsloth-troubleshooting.md) for error-by-error fixes.
