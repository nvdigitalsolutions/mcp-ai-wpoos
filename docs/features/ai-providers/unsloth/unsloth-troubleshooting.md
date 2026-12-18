# Unsloth Troubleshooting

Error-by-error fixes for the `unsloth` provider (base plugin) and the Unsloth **Embedded LLM** backend. For setup steps see the [Unsloth integration guide](./unsloth-integration.md).

**Where to look first**

- **Settings → NV oOS → Providers → Unsloth (Local AI)** — endpoint, model, key state, Test Connection / Fetch Models results.
- **Tools → AI Provider Connectivity Diagnostics** — the **6b. Unsloth (Local AI)** card (endpoint, model, key configured/missing, Test button) and the Embedded LLM card when Unsloth is the active backend (endpoint, key state, last connection test).
- **Site Health** (Embedded addon) — describes errors + last connectivity result for the Unsloth backend.
- **NV oOS logs** — `wp_mcp_ai_recent_errors` / `wp_mcp_ai_recent_activity`; events are tagged `unsloth_request`, `unsloth_response`, `unsloth_completion_request`, `unsloth_completion_response`, `unsloth_test_connection`. API keys are never logged.

Quick sanity check from the server (shell), to confirm the endpoint outside WordPress:

```bash
curl -sS -H "Authorization: Bearer sk-unsloth-…" http://127.0.0.1:8888/v1/models
```

If this returns `{"data":[...]}` the network path is good and the issue is in configuration; if it fails, fix Unsloth first.

---

## 401 / 403 — Unauthorized (`wp_mcp_ai_unsloth_unauthorized`)

**Message:** *"Unsloth rejected the API key. Create or copy a key in Unsloth → Settings → API (sk-unsloth-…), paste it here, and retry. Revoked keys return 401."*

Causes and fixes:

- **No key configured.** Unsloth requires a key on every request, including `GET /v1/models`. Open Unsloth **Settings → API**, create a key (`sk-unsloth-…`), paste it into **Providers → Unsloth → Unsloth API Key**, and save. Missing-key requests fail fast with `needs_key` and are not sent (no wasted 401 round trip).
- **Wrong or revoked key.** Keys are shown once and stored hashed; if you lost it, create a new key and replace the stored value. Revoked keys return `401`.
- **Key only in env/constant.** If you use `UNSLOTH_API_KEY` (env var or PHP constant), make sure the web server/Apache/PHP-FPM process sees it — CLI-only exports are not visible to PHP. `WP_MCP_AI_Credential_Resolver::get_key_source( 'unsloth' )` reports `nvoos_settings`, `env_var`, `constant`, or `none`.
- **Expired key.** Keys can carry an optional expiry in Unsloth → Settings → API; create a fresh one.

The key is never echoed by AJAX or written to logs — the UI only shows a `has_key` / "API key configured" indicator.

---

## 404 — Not Found (`wp_mcp_ai_unsloth_not_found`)

**Message:** *"Endpoint returned 404. Check the host/port and path (Unsloth Studio commonly listens on http://127.0.0.1:8888); confirm the URL works at /v1/models."*

- **Wrong port or host.** `unsloth run` prints the exact endpoint URL — use it. Studio/Desktop commonly listen on `8888`; other setups use `8000`, `8001`, or `8080`. Do not guess a port.
- **Wrong path.** Enter only the root (`http://127.0.0.1:8888`) or the `/v1` form (`http://127.0.0.1:8888/v1`). The client normalises both; do not enter `/v1/models` or `/openapi.json` as the endpoint.
- **Old Unsloth version.** The external API requires a recent Desktop/Studio version; upgrade Unsloth if `/v1/models` is not exposed.

---

## Connection refused / DNS / cURL errors

Typical mappings: `wp_mcp_ai_connection_refused` (*"Could not connect to Unsloth. The service may not be running or is refusing connections."*), `wp_mcp_ai_wordpress_timeout` (504), or `wp_mcp_ai_http_error`.

- **Unsloth not running or still starting.** Start Unsloth Desktop/Studio or `unsloth run` and wait for the server to report ready. Test Connection has a 30 s minimum timeout; chat has a 120 s minimum.
- **Different machine/container.** `localhost` inside Docker/WSL points at the container, not the host. Use `http://host.docker.internal:8888` (on Linux Docker add `--add-host=host.docker.internal:host-gateway`), or the host's LAN IP.
- **Bound to loopback only.** `unsloth studio` listens on localhost by default; to reach it from another host run with `-H 0.0.0.0` (plain HTTP — see LAN below).
- **Firewall/VPN.** Ensure nothing blocks the port between WordPress and Unsloth.
- **TLS errors** (self-signed / invalid cert on an HTTPS endpoint) surface as transport errors; use a trusted certificate or plain loopback HTTP.

---

## Model still loading / first-load latency / timeouts (`wp_mcp_ai_unsloth_timeout`)

**Message:** *"Unsloth did not answer in time. The model may still be loading; check Unsloth's console and increase the request timeout."*

- The first request after loading a model (especially large GGUFs) can take a long time while Unsloth loads weights. Wait for Unsloth's console to show the model is loaded, or send a warm-up request.
- Increase the request timeout in **Settings → NV oOS** (chat requests enforce a 120 s minimum; the `request_timeout` setting and per-request `timeout` option are respected above that).
- 408 / 504 responses map to this error. Confirm the model isn't a context/size mismatch causing thrashing in Unsloth's console.

---

## `Lost connection to the model server` / 5xx (`wp_mcp_ai_unsloth_server_error`)

**Message:** *"Unsloth's model server stopped or crashed. Reload the model in Unsloth and retry."*

- This comes from Unsloth when llama.cpp crashed or the model tab was closed. **Reload the model in Unsloth** (or restart `unsloth run`) and retry; the error body `"Lost connection to the model server"` is mapped to the server-error guidance even when returned with a 2xx/4xx status.
- Check Unsloth's console for OOM or CUDA/GPU errors; try a smaller quantisation or shorter context.
- For the Embedded backend, re-test from **Providers → Unsloth → Test Unsloth Connection** so the connectivity transient and model cache refresh.

---

## Context length / truncated answers (`finish_reason: length`)

- Unsloth reports context exhaustion with `finish_reason: "length"`. Reduce the conversation size/memory files or the model's configured context length in Unsloth, or choose a model with a larger window.
- 400 responses are mapped to `wp_mcp_ai_unsloth_bad_request` and include Unsloth's `error.message` (sanitised).

---

## 400 — tool calling unsupported (`wp_mcp_ai_unsloth_bad_request`)

**Message:** server detail + *"Check that the selected model supports tool calling and that the context fits the model window."*

- Not every GGUF/chat template supports OpenAI-style tools. Pick a tool-capable model in **Providers → Unsloth → Unsloth Model** (Fetch Models lists what Unsloth serves), or disable NV oOS tools for that assistant.
- Note: NV oOS executes its own tools **client-side**; it always sends `enable_tools: false` so Unsloth's host-side Python/terminal tools are never invoked. If Unsloth's `--jinja` flag appends a tool system message to prompts, that is a Unsloth/llama.cpp behaviour — adjust the model args if it affects your fine-tune.

---

## Streaming fails or hangs over a Cloudflare quick tunnel (`--secure`)

- `unsloth studio --secure` exposes an HTTPS Cloudflare quick-tunnel URL from loopback, but **SSE does not survive the quick tunnel**. Pass `stream: false` for chat requests when using `--secure` (the client accepts non-streaming responses transparently).
- Locally, SSE should work out of the box. If streaming misbehaves in a particular PHP environment, disable realtime cURL streaming with:

```php
add_filter( 'wp_mcp_ai_unsloth_realtime_stream_enabled', '__return_false' );
```

which forces the `wp_remote_post` + SSE buffer parser path. `wp_mcp_ai_unsloth_stream_request_args` can adjust streaming timeouts/headers.

---

## LAN IP blocked by the SSRF validator (`wp_mcp_ai_blocked_host`)

**Message:** *"Connections to 192.168.x.x are not allowed. Use the wp_mcp_ai_allowed_ai_provider_hosts filter to whitelist this host."*

- `localhost`, `127.0.0.1`, and `host.docker.internal` are allowed by default; cloud metadata addresses are always blocked.
- To use a LAN endpoint (e.g. `http://192.168.1.42:8888`), whitelist the host in an mu-plugin:

```php
add_filter(
	'wp_mcp_ai_allowed_ai_provider_hosts',
	static function ( $hosts ) {
		$hosts[] = '192.168.1.42';
		return $hosts;
	}
);
```

- Then re-run Test Connection. Remember LAN traffic is **plain HTTP and unencrypted**; prefer loopback or `--secure` where possible.

---

## Plain-HTTP / mixed-content warnings

- The settings field warns when the endpoint is HTTP and not loopback. Browsers block mixed content only for browser-initiated calls; NV oOS talks to Unsloth **server-side**, so HTTP works, but the traffic (including prompts and the bearer key) is unencrypted on the network. Restrict LAN access and use `--secure` or a TLS reverse proxy when crossing untrusted networks.

---

## Embedded LLM backend issues

- **Backend not listed / greyed out.** The Unsloth backend is registered only when `WP_MCP_AI_Unsloth_Client` and `NV_oOS_Embedded_Unsloth_Backend` are present (base plugin + Embedded addon active). Check that **Providers → Unsloth** has **Enable Unsloth Provider** checked and a valid endpoint; `is_available()` is network-free, so it reflects static configuration only.
- **Selecting Unsloth.** Under **Providers → Embedded LLM** set **Inference Backend** to `unsloth` (or leave `auto` — auto prefers Unsloth when enabled/configured/available, else `server_side` → `client_side`). The canonical value is `nvoos_embedded_settings['inference_backend']`; saving the Pro form mirrors `embedded_inference_backend` into it and preserves the other embedded keys.
- **No models shown.** The Embedded backend reads the base client's model cache (`wp_mcp_ai_unsloth_models`) and the configured `unsloth_model` (falling back to `default`) **without making HTTP calls**. Run **Fetch Models** or **Test Unsloth Connection** under Providers → Unsloth first to populate the cache. For a live refresh during model listing, enable the `nvoos_embedded_unsloth_live_model_refresh` filter (default `false`).
- **REST/shortcode treats the model as client-side.** Unsloth model ids (configured model, `default`, or ids in the cached list) are classified server-side by `NV_oOS_Embedded::is_server_side_embedded_model()` when Unsloth is the active/selected backend; if the backend isn't active (endpoint missing/disabled), Unsloth ids are not classified as server-side models. Fix the configuration and re-test.
- **Diagnostics card shows key missing / last test failed.** Open **Providers → Unsloth** (`subtab=unsloth`) from the link in the diagnostics card, set the key, save, then **Test Unsloth Connection** — the connectivity result shown on the embedded card is refreshed by that test.
- **Site Health `nvoos_embedded_unsloth` test.** Reports static requirements (client class, endpoint, key) and the last cached connectivity result; it never performs a blocking HTTP call.

---

## API key accidentally exposed

- Rotate/revoke the key in Unsloth **Settings → API**, create a new one, and update **Providers → Unsloth → Unsloth API Key**.
- NV oOS never includes the stored key in AJAX JSON (only `has_key: true`), diagnostics markup, or logs; the key is a sensitive setting (encrypted at rest, masked in the UI, preserved on save when the mask placeholder is submitted).

---

## Licensing note (for troubleshooting "is Unsloth bundled?")

NV oOS integrates with Unsloth **over HTTP only** — no Unsloth Studio/CLI/Python code, binaries, or assets are bundled in the base plugin or the Embedded addon. In the Unsloth repository, `unsloth/*`, `tests/*`, and `scripts/*` are **Apache 2.0**, while optional `studio/*` and `unsloth_cli/*` files are **AGPLv3**. A network integration does not redistribute those files; do not vendor Unsloth Studio or the CLI into an NV oOS addon (for example under `addons/embedded/bin/`) without an explicit AGPL review.
