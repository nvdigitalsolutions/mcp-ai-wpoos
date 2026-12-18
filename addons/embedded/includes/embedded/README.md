# Embedded Backend Registry

## Purpose

Provides a pluggable registry for LLM and STT inference backends. One backend does one form of inference — client-side browser, server-side CPU, or an external local server — and the registry picks the active one at runtime.

## Tier

| | |
|---|---|
| **Distribution** | Pro addon (`addons/embedded/`) |
| **PHP target** | 7.4+ |
| **Loaded by** | `addons/embedded/nvoos-embedded.php` → `NV_oOS_Embedded::on_plugins_loaded()` |
| **Optional dependencies** | None (client-side always available; server-side needs `shell_exec` + `llama.cpp` binary; Unsloth backend reuses `WP_MCP_AI_Unsloth_Client` from the base plugin) |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `NV_oOS_Embedded_LLM_Backend` (interface) | `interface-nvoos-embedded-llm-backend.php` | `NV_oOS_Embedded_Backend_Registry`, all backend implementations |
| `NV_oOS_Embedded_Backend_Registry` | `class-nvoos-embedded-backend-registry.php` | `NV_oOS_Embedded`, `NV_oOS_Embedded_Abilities` |
| `NV_oOS_Embedded_Client_Backend` | `class-nvoos-embedded-client-backend.php` | Registry → auto-registered on `nvoos_embedded_backends_init` |
| `NV_oOS_Embedded_Server_Backend` | `class-nvoos-embedded-server-backend.php` | Registry → auto-registered on `nvoos_embedded_backends_init` |
| `WP_MCP_AI_Embedded_Client` | `class-wp-mcp-ai-embedded-client.php` | Wrapped by `NV_oOS_Embedded_Server_Backend` (internal) |
| `WP_MCP_AI_Embedded_Transcribe` | `class-wp-mcp-ai-embedded-transcribe.php` | `NV_oOS_Embedded::handle_transcribe_request()` |
| `WP_MCP_AI_WebLLM_Enqueue` | `class-nvoos-embedded-webllm-enqueue.php` | Base plugin shortcode/Elementor widget |
| `NV_oOS_Embedded_Self_Hosted_OCR_Backend` | `class-nvoos-embedded-self-hosted-ocr-backend.php` | Registry → auto-registered when `WP_MCP_AI_Self_Hosted_OCR_Client` is available |
| `NV_oOS_Embedded_Unsloth_Backend` | `class-nvoos-embedded-unsloth-backend.php` | Registry → auto-registered on `nvoos_embedded_backends_init` when `WP_MCP_AI_Unsloth_Client` is loaded; delegates all inference to the base Unsloth client (endpoint/key/model configured under Providers → Unsloth (Local AI)) |

## Active backend selection

- `NV_oOS_Embedded_Backend_Registry::get_active_llm_backend()` resolves the canonical `nvoos_embedded_settings['inference_backend']` value (`auto`, `unsloth`, `server_side`, `client_side`).
- `auto` ordering: **Unsloth** (only when `enable_unsloth` is on, the endpoint/key are configured, and the backend is available) → `server_side` (llama.cpp) → `client_side` (WebLLM). Explicit `unsloth` selection also requires the backend to be available; an unavailable explicit backend falls back defensively so existing sites never break.
- `NV_oOS_Embedded::is_server_side_embedded_model( $model )` (exposed through the `is_embedded_server_model` filter) classifies Unsloth model ids as server-side — configured `unsloth_model`, `default`, or ids in the cached Unsloth model list — when Unsloth is the selected/active backend. REST guards and the shortcode use the filter so Unsloth ids are not rejected and never trigger a WebLLM enqueue.
- The Unsloth backend is **cache-only** for `is_available()` / `get_available_models()` (reads `wp_mcp_ai_unsloth_models`); live refresh requires the `nvoos_embedded_unsloth_live_model_refresh` filter (default `false`).
- See `docs/features/ai-providers/unsloth/unsloth-integration.md` for setup and `docs/features/ai-providers/unsloth/unsloth-troubleshooting.md` for diagnostics.

## Inputs / Outputs / Neighbors

- **Reads from:** `nvoos_embedded_settings` option (`inference_backend`, `client_model`, `server_model`, etc.)
- **Writes to:** `wp_mcp_ai_embedded_chat_completion` filter (result envelope)
- **Upstream callers:** `NV_oOS_Embedded::handle_embedded_chat_completion()`, `NV_oOS_Embedded_Abilities`
- **Downstream collaborators:** `WP_MCP_AI_Embedded_Client` (server-side inference), browser JS (`embedded-llm-client.js` for client-side)
- **Events fired:** `nvoos_embedded_backends_init`, `nvoos_embedded_backends_registered`, `nvoos_embedded_stream_chunk`
- **Events listened to:** `nvoos_embedded_backends_init` (register defaults)

## Conventions

- Every backend implements `NV_oOS_Embedded_LLM_Backend`. The contract is the single source of truth — no backend may bypass it.
- `get_slug()` returns a machine-readable identifier used as the registry key. No two backends may share a slug.
- `is_available()` must be side-effect-free and fast (no network calls). Heavy checks go in `get_health_status()`.
- `create_chat_completion()` returns the canonical envelope: `array` on success, `WP_Error` on failure. Never `array( 'success' => false, ... )`.
- Third-party backends register on `nvoos_embedded_backends_registered` (after built-ins). Override by `unregister_llm_backend()` + `register_llm_backend()`.

## Tests

```bash
vendor/bin/phpunit tests/php/test-embedded-backend-registry.php
vendor/bin/phpunit tests/php/test-embedded-client-backend.php
vendor/bin/phpunit tests/php/test-embedded-server-backend.php
vendor/bin/phpunit tests/php/test-embedded-client-shared-libs.php
vendor/bin/phpunit tests/php/test-embedded-model-service.php
vendor/bin/phpunit tests/php/test-embedded-model-slug-sanitization.php
vendor/bin/phpunit tests/php/test-embedded-unsloth-backend.php
vendor/bin/phpunit tests/php/test-embedded-unsloth-routing.php
vendor/bin/phpunit tests/php/test-embedded-abilities-unsloth.php
```

## Also Load

- `.context/conventions.md` — naming + style
- `.context/security-checklist.md` — security rules
- `CLAUDE.md` — PHP compat (7.4+), tool patterns, canonical envelope
