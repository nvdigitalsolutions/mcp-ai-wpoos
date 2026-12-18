# Proposal 213 — Implementation Plan: Unsloth Local Provider (Base Plugin + Embedded Addon Backend)

**Status:** 📋 Ready for execution — Phase 0 can start once decisions D-1…D-15 are confirmed; recommended defaults are assumed below and recorded in Appendix F. Each phase is independently shippable behind the off-by-default `enable_unsloth` flag.
**Date:** 2026-12-18
**Parent proposal:** [213 — Unsloth as a Local AI Provider](./213-unsloth-local-provider-proposal.md)
**Scope:** Base plugin (`includes/`, `includes/admin/`, `includes/infrastructure/providers/`, `includes/interfaces/`, `includes/rest/`, `includes/services/`, `includes/cli/`, `includes/bootstrap/`, `assets/js/`), Embedded addon (`addons/embedded/`), Pro Providers UI (`addons/pro/includes/admin/sections/`), shared core (`lib/core/`), Laravel adapter (`lib/laravel-adapter/`), Craft adapter (`lib/craft-adapter/`), docs, and tests across all five surfaces.
**Estimated effort:** Phases 0–5 (MVP, including the Embedded backend) **10–15 dev-days** — base provider 6–9, embedded addon 2–3, docs + smoke 1.5–2.5. Phase 6 backlog is estimated separately.
**Non-negotiables:**
- **Auth is required.** `unsloth` is **never** added to the credential resolver's no-key list (`includes/bridge/class-wp-mcp-ai-credential-resolver.php`: `ollama`, `lm_studio`, `embedded`) or to the Laravel/Craft `getApiKey()` no-key bypass (`ollama`, `lm_studio`). Every request — `GET /v1/models`, connection tests, model fetches, chat, streaming — carries `Authorization: Bearer <key>` when a key is configured.
- **No host code execution.** The payload builder always sends `"enable_tools": false` by default and **never** sends `enabled_tools` or `session_id`. Only the documented advanced filter `wp_mcp_ai_unsloth_enable_server_tools` (default `false`) may override; docs push `unsloth run … --disable-tools` for any non-loopback instance.
- **Secrets never leak.** `unsloth_api_key` is a sensitive field (encrypted at rest, masked in UI, never returned by AJAX — return a `has_key` boolean), never logged, never placed in a URL.
- **HTTP only, no bundled binaries.** No Unsloth Studio/CLI/Python assets are vendored (AGPLv3 for `studio/*` and `unsloth_cli/*`; Apache 2.0 for `unsloth/*`). The Embedded integration is a network backend, not an embedded runtime.
- **Backward compatibility.** New settings keys are additive with safe defaults; no DB schema change; existing provider-list filters (`wp_mcp_ai_allowed_providers`), existing `embedded` semantics, and existing REST/shortcode behaviours remain intact when `enable_unsloth` is off or the Embedded backend is not selected.
- **No `sanitize_key` on model ids.** Unsloth ids contain `/` and `:` (e.g. `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`) and `'default'`. Model values use `sanitize_text_field()` / exact string comparison; only provider slugs are `sanitize_key()`-ed.

---

## Table of contents

1. [How to execute this plan — the loop](#1-how-to-execute-this-plan--the-loop)
2. [Shared engineering contracts](#2-shared-engineering-contracts)
3. [Phase 0 — Contract lock, fixtures & test skeletons](#3-phase-0--contract-lock-fixtures--test-skeletons)
4. [Phase 1 — Base client, adapter, container, router & provider-list sweep](#4-phase-1--base-client-adapter-container-router--provider-list-sweep)
5. [Phase 2 — Admin settings, AJAX, diagnostics & onboarding probe](#5-phase-2--admin-settings-ajax-diagnostics--onboarding-probe)
6. [Phase 3 — Core/Laravel/Craft parity, thinking mode & safety hardening](#6-phase-3--corelaravelcraft-parity-thinking-mode--safety-hardening)
7. [Phase 4 — Embedded addon backend integration](#7-phase-4--embedded-addon-backend-integration)
8. [Phase 5 — Docs, validation & manual smoke matrix](#8-phase-5--docs-validation--manual-smoke-matrix)
9. [Phase 6 — Optional backlog (deferred)](#9-phase-6--optional-backlog-deferred)
10. [Cross-cutting workstreams](#10-cross-cutting-workstreams)
11. [Test strategy, CI and gates](#11-test-strategy-ci-and-gates)
12. [Rollout, migration, versioning & rollback](#12-rollout-migration-versioning--rollback)
13. [Risk register & mitigations](#13-risk-register--mitigations)
14. [Timeline & task board](#14-timeline--task-board)
- [Appendix A — Task index and effort table](#appendix-a--task-index-and-effort-table)
- [Appendix B — File impact map](#appendix-b--file-impact-map)
- [Appendix C — Settings, filters, actions & transients registry](#appendix-c--settings-filters-actions--transients-registry)
- [Appendix D — HTTP / AJAX / method / error contract map](#appendix-d--http--ajax--method--error-contract-map)
- [Appendix E — Data model & migration](#appendix-e--data-model--migration)
- [Appendix F — Decisions assumed from the parent proposal](#appendix-f--decisions-assumed-from-the-parent-proposal)

---

## 1. How to execute this plan — the loop

Every task and every phase runs the same seven-step loop. A task is "done" only when the loop closes.

```
┌───────────────────────────────────────────────────────────────────────┐
│ 1 PLAN   → restate task ID, acceptance criteria, files, tests, gate   │
│ 2 RED    → write/adjust failing tests first (PHPUnit / Jest)          │
│ 3 BUILD  → implement minimal code; rebuild min/map if JS source changed│
│ 4 VERIFY → run targeted tests, then the phase suite; fix until green  │
│ 5 GATE   → phpcs + compat + docs/quality scripts + targeted suites    │
│ 6 REVIEW → self-review checklist (§1.3) + fresh-eyes review           │
│ 7 SHIP   → staged commit → PR → CI → merge → next task (loop repeats) │
└───────────────────────────────────────────────────────────────────────┘
```

### 1.1 Loop rules

- **Branching & PRs.** Branch off `alpha-working` as `feat/unsloth-p{phase}-{slug}`; open PRs against `alpha-working`. Stage **explicit paths only** — never `git add -A`. The working tree currently contains unrelated `addons/docs-hub/**` changes and a modified `docs/project/proposals/README.md`; **do not stage, revert, or reformat those files**. Add the Proposal 213 index line to `README.md` only when that file is next touched by its owner (U5-02).
- **One task (or a tightly coupled task pair) per PR.** Every PR body starts with the task ID, acceptance criteria, files touched, tests run, and the loop self-review checklist (§1.3).
- **Tests before or with code.** Every task names its test files. Payload invariants (`enable_tools: false`, no `enabled_tools`/`session_id`, `Authorization: Bearer`) must be asserted in unit tests — not left to manual smoke.
- **Mocks only, no live network in tests.** All HTTP tests intercept with the `pre_http_request` filter (or the core `HttpClientInterface` fake) and return frozen fixtures from `tests/fixtures/unsloth/`. Never call a live Unsloth instance from PHPUnit/Jest.
- **Never weaken security to make a test pass.** If a test would require bypassing `wp_mcp_ai_validate_ai_provider_url()`, adding `unsloth` to a no-key list, or echoing a key, the test is wrong.
- **Embedded addon tests are not in `phpunit.xml.dist`.** `phpunit.xml.dist` includes `tests/`, `addons/pro/tests`, and several addon suites, but **not** `addons/embedded/tests/php`. Run embedded tests by explicit path (§1.4); do not add the folder to the monolith suite as part of this work.
- **Minified assets.** `assets/js/admin-settings.js` is the esbuild entry for `assets/js/admin-settings.min.js` (+ `.map`). `assets/js/src/admin/settings.ts` is a parallel TypeScript source that is linted/typechecked but is **not** an esbuild entry. Update both sources; rebuild `admin-settings.min.js`/`.map` with `npm run build:js`; run `npm run lint:js`, `npm run lint:ts`, `npm run typecheck`, and `npx jest tests/js/...`.
- **Definition of Done (DoD) per task:** acceptance criteria met · tests green · phpcs/compat clean on touched files · docs/help text updated where behaviour is user-visible · self-review checklist signed in PR body.
- **Phase retro (15 min):** record drift from this plan, surprises, and any decision that should be folded back into the proposal or Appendix F; update docs in the same or a follow-up PR.

### 1.2 Per-phase gate (must be green before phase sign-off)

1. **Static gates on changed PHP:** `composer run lint` (or `vendor/bin/phpcs <paths>`) and `composer run lint:compat` (PHP 8.1–8.4). New files must satisfy the custom sniffs (`WPMCPAI.Tools.CanonicalReturnEnvelope`, `WPMCPAI.Tools.SanitizeAtEntry` apply to tool classes; provider clients must follow WPCS and two-gate sanitisation).
2. **Targeted tests:** the WordPress suites named in the phase, `lib/core` suite when core changed, Laravel/Craft suites when adapters changed, embedded suites by explicit path when the addon changed, Jest when JS/TS changed.
3. **Quality scripts** relevant to touched areas: `composer run quality:endpoint-wiring` (new AJAX hooks/actions), `composer run docs:check-folder-readmes` (new folders: none expected — `includes/`, `includes/infrastructure/providers/`, `addons/embedded/includes/embedded/` already have READMEs; update them where surfaces change), `composer run docs:check-file`, `composer run quality:wporg-compliance`.
4. **No secret in logs/output:** grep the diff and test fixtures for `sk-unsloth-` values passed through responses; tests assert non-disclosure.
5. **Readme/CHANGELOG:** base plugin docs/changelog entry only if that is the repo's release convention for the branch; **no version bump for a docs-only phase** — versioning is handled at release time per repo policy.
6. **Backward compatibility check:** when `enable_unsloth` is `false` and no `nvoos_embedded_settings['inference_backend']` is `unsloth`, every existing provider-list, model list, router priority array, diagnostics card, and embedded test behaves exactly as before.

### 1.3 Self-review checklist (copy into each PR)

- [ ] Input sanitised at entry (URL via `esc_url_raw()` + `wp_mcp_ai_validate_ai_provider_url()`, model via `sanitize_text_field()` — **not** `sanitize_key`, key via sensitive-setting handling, thinking mode via enum allowlist, enable via boolean).
- [ ] Output escaped at exit (`esc_html`, `esc_attr`, `esc_url`, `wp_json_encode`); AJAX returns `has_key` boolean, never the key; error messages contain no bearer token or raw response body secrets.
- [ ] AJAX actions check `check_ajax_referer( 'wp-mcp-ai-settings', 'nonce' )` and `current_user_can( 'manage_options' )`, and are registered in `safe_ajax_handler()`'s `$action_map`.
- [ ] Every outbound request sends `Authorization: Bearer <key>` **when a key is configured** and never sends `enabled_tools`/`session_id`; `enable_tools` is `false` unless the explicit filter overrides it.
- [ ] `unsloth_api_key` added to `WP_MCP_AI_Admin_Settings_Base::get_sensitive_fields()`; not added to `no_key_providers` or Laravel/Craft `getApiKey()` bypass; `UNSLOTH_API_KEY` env/constant resolves through the existing resolver and `includes/bootstrap/activation.php` env map.
- [ ] Timeouts: connection test/fetch ≥ 30 s + execution-time buffer (`ensure_execution_time( $timeout + 10 )`); chat ≥ 120 s; SSE path does not buffer twice.
- [ ] Model ids preserved exactly (slashes, colons, dots, underscores, dashes); `'default'` accepted.
- [ ] i18n: every user-facing string translated with the correct domain (`mcp-ai-wpoos` base/Pro, `nvoos-embedded` addon), translator comments on placeholders, no concatenated translatable strings.
- [ ] No new DB tables/options beyond the documented additive settings/transients; no new dependencies; no bundled binaries/assets.
- [ ] Embedded: `is_available()` is side-effect-free and performs **no network**; `get_health_status()` is the heavy check (static config + cached connectivity); `create_chat_completion()` returns the canonical envelope (`array` or `WP_Error`, never `array('success'=>false)`).
- [ ] Tests: happy + error paths (401, 404, connection error, timeout, 5xx, malformed JSON), SSRF allow/deny, secret non-disclosure, payload invariants, URL normalisation matrix, SSE stream fixture, Embedded classifier for Unsloth vs WebLLM vs llama.cpp ids.
- [ ] Docs: settings help text, provider docs, embedded docs and comparison updated where the phase changed behaviour.

### 1.4 Local commands (cheat-sheet)

```bash
# ── PHP static gates ─────────────────────────────────────────────────────
composer run lint                       # phpcs (whole repo; slow)
vendor/bin/phpcs includes/class-wp-mcp-ai-unsloth-client.php \
  includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php \
  addons/embedded/includes/embedded/class-nvoos-embedded-unsloth-backend.php
composer run lint:compat                # PHP 8.1–8.4 compatibility

# ── WordPress PHPUnit (from repo root, Docker/WP test env per docs) ─────
vendor/bin/phpunit tests/test-unsloth-client.php
vendor/bin/phpunit tests/test-unsloth-provider-client.php
vendor/bin/phpunit tests/test-unsloth-router.php
vendor/bin/phpunit tests/test-unsloth-model-config.php
vendor/bin/phpunit tests/test-unsloth-settings.php
vendor/bin/phpunit tests/test-unsloth-admin-ajax.php
vendor/bin/phpunit tests/test-credential-resolver-unsloth.php
vendor/bin/phpunit tests/test-unsloth-diagnostics.php
# basepro matrix only if a tests/basepro case is added:
composer run test:basepro

# ── lib/core ─────────────────────────────────────────────────────────────
cd lib/core
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Infrastructure/Provider/UnslothClientTest.php
# or via composer script inside lib/core:
composer test

# ── Laravel / Craft adapters ─────────────────────────────────────────────
cd lib/laravel-adapter && composer test      # phpunit --configuration phpunit.xml
cd lib/craft-adapter     && ../../vendor/bin/phpunit --configuration phpunit.xml
# targeted:
cd lib/laravel-adapter && ../../vendor/bin/phpunit --configuration phpunit.xml tests/SettingsStoreTest.php tests/ProviderRegistrarTest.php

# ── Embedded addon tests (NOT in monolith phpunit.xml.dist — pass paths) ─
vendor/bin/phpunit addons/embedded/tests/php/test-embedded-unsloth-backend.php
vendor/bin/phpunit addons/embedded/tests/php/test-embedded-unsloth-routing.php
vendor/bin/phpunit addons/embedded/tests/php/test-embedded-abilities-unsloth.php
vendor/bin/phpunit addons/embedded/tests/php/test-embedded-provider-subtab-integration.php
vendor/bin/phpunit addons/embedded/tests/php/test-embedded-model-service.php
vendor/bin/phpunit addons/embedded/tests/php/test-embedded-provider-dropdown.php
vendor/bin/phpunit addons/embedded/tests/php/test-embedded-provider-pro-loading.php

# ── JS / TS ──────────────────────────────────────────────────────────────
npm run lint:js          # eslint assets/js/**/*.js
npm run lint:ts          # eslint assets/js/src/**/*.{ts,tsx}
npm run typecheck        # tsc --noEmit
npx jest tests/js/admin-settings-unsloth.test.js
npm run build:js         # esbuild: assets/js/admin-settings.js → .min.js + .map (and other entries)

# ── Repo quality / docs checks ──────────────────────────────────────────
composer run quality:endpoint-wiring
composer run docs:check-folder-readmes
composer run docs:check-file
composer run quality:wporg-compliance
```

> **Environment note:** if the PHPUnit harness requires Docker (`composer run test` runs `vendor/bin/phpunit` with `phpunit.xml.dist`), use the same wrapper CI uses for WordPress tests (`phpunit.yml`) and point it at the individual test files above. Do not add `addons/embedded/tests/php` to `phpunit.xml.dist` as a drive-by change.

---

## 2. Shared engineering contracts

### 2.1 Backward-compatibility contract

| Surface | Contract to preserve |
|---|---|
| Settings option `wp_mcp_ai_settings` | Existing keys untouched. Five new keys added with defaults (Appendix C). `enable_unsloth` defaults `false`; `unsloth_endpoint_url`/`unsloth_model`/`unsloth_api_key` default `''`; `unsloth_thinking_mode` defaults `auto`. Saving settings without Unsloth fields must not wipe `unsloth_api_key` (sensitive-setting merge logic). |
| Provider lists | All hard-coded provider arrays are extended by appending `'unsloth'` next to `'lm_studio'`; `apply_filters( 'wp_mcp_ai_allowed_providers', … )` and its fallback arrays stay authoritative. Existing saved assistants using other providers are unaffected. |
| Router | New optional constructor parameter appended **last** (`WP_MCP_AI_Unsloth_Client $unsloth_client = null`) so positional callers and tests constructing the router keep working. Default priority-list fallbacks gain `'unsloth'` after `'lm_studio'`; a saved `provider_priority_list` setting is not rewritten. |
| `WP_MCP_AI_Model_Config::get_available_providers()` | `unsloth` appears **only** when `enable_unsloth` is truthy **and** `unsloth_endpoint_url` is non-empty (mirrors `lm_studio`). No other provider's availability logic changes. |
| Credential resolver | `unsloth` is key-required. `$no_key_providers` remains `ollama`, `lm_studio`, `embedded`. `UNSLOTH_API_KEY` env/constant resolves through the existing `{PROVIDER}_API_KEY` convention. |
| Embedded addon (`nvoos_embedded_settings`) | `inference_backend` default remains `auto`; when `enable_unsloth` is off/unconfigured, auto resolves `server_side` → `client_side` exactly as today. Existing WebLLM/server-side model lists, abilities, Site Health entries, dropdown and Pro-loading tests remain green. |
| Embedded backend interface | `NV_oOS_Embedded_LLM_Backend` is **not** modified. The new backend implements it as-is. |
| `get_embedded_provider_effective_settings()` | Return array keeps `enabled` and `model`; `backend` is added as a new key. Existing callers reading `enabled`/`model` remain valid. When the active backend is not `unsloth`, `model` resolves exactly as before (`embedded_model` / `DEFAULT_EMBEDDED_MODEL`). |
| REST embedded guard & shortcode | With no Unsloth backend configured, `is_embedded_server_model` filter and REST guard behave exactly as today (`is_server_model_slug()` only). With Unsloth active, Unsloth model ids classify server-side; WebLLM ids still classify client-side. |
| Pro Providers Embedded subtab | Field ids `enable_embedded`, `embedded_model`, `embedded_model_management`, `embedded_server_model`, `server_model_management` keep their names/semantics; two new fields are additive. The subtab integration test's expected field list is updated in the same PR (intentional contract change, documented in Appendix F). |
| Core (`lib/core`) | Existing provider clients untouched. `ProviderRouter::normalizeSlug()` adds aliases only; cost/logprob lists add `'unsloth'` only. Laravel/Craft `$urlMap` adds `'unsloth' => 'unsloth_endpoint_url'`; no-key bypass list unchanged. |

### 2.2 Feature flags & defaults

| Phase | Setting / flag | Default | Notes |
|---|---|---|---|
| 1 | `enable_unsloth` | `false` | Gates model-config availability, provider lists (UI still shows settings even when disabled). |
| 1 | `unsloth_endpoint_url` | `''` | Placeholder `http://127.0.0.1:8888`. Accepts root or `/v1`; normalised in client. Required for availability. |
| 1 | `unsloth_api_key` | `''` | Sensitive; `sk-unsloth-…`; env/constant `UNSLOTH_API_KEY`. |
| 1 | `unsloth_model` | `''` | Exact model id; blank resolves to `'default'`. |
| 1 | `wp_mcp_ai_unsloth_enable_server_tools` (filter) | `false` | Advanced/unsafe override only; never exposed in UI. |
| 1 | `wp_mcp_ai_unsloth_models_cache_ttl` (filter) | `300` (5 min) | Transient `wp_mcp_ai_unsloth_models`. |
| 1 | `wp_mcp_ai_unsloth_connectivity_cache_ttl` (filter) | `300` (5 min) | Transient `wp_mcp_ai_unsloth_connectivity`. |
| 1 | `wp_mcp_ai_unsloth_realtime_stream_enabled` (filter) | `function_exists('curl_init')` | Mirrors LM Studio realtime cURL flag. |
| 2 | `wp_mcp_ai_default_unsloth_endpoint_url` (filter) | `''` | Placeholder/default filter parity with `wp_mcp_ai_default_lm_studio_endpoint_url`; not a silent default port — value is used only if operator/config sets it. |
| 3 | `unsloth_thinking_mode` | `auto` | `auto` omits `enable_thinking`; `on`→`true`; `off`→`false`. |
| 4 | `embedded_inference_backend` (Pro Providers field) | `auto` | Written through to `nvoos_embedded_settings['inference_backend']` (`auto`, `unsloth`, `server_side`, `client_side`). |
| 4 | `nvoos_embedded_settings['inference_backend']` | `auto` | Canonical source for the registry; auto-orders `unsloth` (only when `enable_unsloth` + available) → `server_side` → `client_side` per D-14. |
| 4 | `NV_oOS_Embedded_Unsloth_Backend::MODEL_CACHE_TRANSIENT` | reuses `wp_mcp_ai_unsloth_models` | No second cache; the backend reads the base client's transient. |

### 2.3 Shared contracts to implement once and reuse

| Contract | Owner | Specification |
|---|---|---|
| **URL normalisation** | `WP_MCP_AI_Unsloth_Client::get_api_root()` / `get_openai_base()` | Input trimmed; scheme must be `http`/`https`; strip trailing `/`; strip a single trailing `/v1` for root; `get_api_root()` = `scheme://host[:port][/path]` without `/v1`; `get_openai_base()` = `get_api_root() . '/v1'`; never emit `/v1/v1`. Empty/invalid input → `''` (callers return an actionable error, not a request to `http:///v1`). Matrix: `http://127.0.0.1:8888` · `http://127.0.0.1:8888/` · `http://127.0.0.1:8888/v1` · `http://127.0.0.1:8888/v1/` · `https://abc.trycloudflare.com/v1/` → root `https://abc.trycloudflare.com`, base `…/v1`. Core `UnslothClient::getBaseUrl()` normalises the configured `unsloth_endpoint_url` the same way and falls back to `http://localhost:8888/v1`. |
| **Auth headers** | `WP_MCP_AI_Unsloth_Client::build_auth_headers()`; core `UnslothClient::buildAuthHeaders()` | Returns `Authorization: Bearer <key>` only when key is non-empty (plus `Content-Type: application/json`/`Accept: application/json` as appropriate). Key resolution: instance override (`set_api_key()`) → `unsloth_api_key` setting → `WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' )` (env/constant). Core: `requiresApiKey()` inherits `true`; missing key returns the base `missing_api_key` error. |
| **Model resolution** | `resolve_model( array $options )` | `$options['model']` (non-empty) → `unsloth_model` setting → `'default'`. Exact ids preserved; no slug mangling. |
| **Tool-message normalisation** | `normalise_messages_for_payload()` / `filter_tool_messages_for_payload()` | Preserve OpenAI pairing: `assistant.tool_calls` stays paired with following `tool` messages (`tool_call_id`); drop orphaned `tool` messages with no matching call id; keep `content` part arrays for vision; never rewrite `name`/`arguments`. Reuse the LM Studio-derived algorithm shape without subclassing (D-6). |
| **Safety payload invariant** | `build_payload()` | OpenAI-compatible request always contains `enable_tools => false` (boolean) unless `apply_filters( 'wp_mcp_ai_unsloth_enable_server_tools', false )` is truthy; when false, keys `enabled_tools` and `session_id` are **never** present. `stream` boolean set from options. `enable_thinking` included only when thinking mode resolves to `on`/`off` (or request option `enable_thinking` is a bool). No forced sampling (`temperature`/`top_p`/`top_k` only passed through when the caller/options supply them). |
| **SSE parsing** | `handle_sse_streaming_response()` + `do_realtime_curl_stream()` | Parse `data: {...}` lines, ignore comments/keepalives, accumulate `choices[].delta.content`, `delta.reasoning_content`/`reasoning`, `delta.tool_calls[]` (by index, concatenating `function.arguments` fragments), `finish_reason`, `usage`; terminate on `data: [DONE]`; invoke `$options['stream_callback']` per chunk when callable; real-time cURL path only when callback + `curl_init` + filter enabled, otherwise `wp_remote_post` + buffered SSE parser. Never claim SSE if the server returned `application/json`. |
| **Response normalisation** | `normalize_response()` | Returns the router/adapters' expected shape: `content`, `reasoning` (if present), `tool_calls` (normalised `id`/`type`/`function.name`/`function.arguments`), `usage`, `finish_reason`, `model`, `raw_response` optional. Tolerant of missing optional fields. |
| **Error mapping** | `handle_api_error( $code, $decoded, $response )` + `test_connection()`/`list_models()` status handling | Status map in Appendix D: 401/403 → `wp_mcp_ai_unsloth_unauthorized`; 404 → `wp_mcp_ai_unsloth_not_found`; 408/504 → `wp_mcp_ai_unsloth_timeout`; 5xx or body containing `Lost connection to the model server` → `wp_mcp_ai_unsloth_server_error`; 400 (tools/model/context) → `wp_mcp_ai_unsloth_bad_request` preserving sanitised server `error.message`; malformed JSON → `wp_mcp_ai_invalid_response`; transport errors via `WP_MCP_AI_HTTP::prepare_transport_error()`. Messages never include the API key or full raw body. |
| **Timeout policy** | `resolve_timeout( array $options, $mode )` | Effective settings `request_timeout` (absint, fallback `WP_MCP_AI_Resource_Manager::instance()->get_request_timeout( true )`); tests/models ≥ `max( 30, timeout )` + `ensure_execution_time( $timeout + 10 )`; chat ≥ `max( 120, timeout )`. |
| **Server-side embedded classifier** | `NV_oOS_Embedded::is_server_side_embedded_model( $model )` | `true` when: (a) `WP_MCP_AI_Embedded_Client::is_server_model_slug( $model )` (existing llama.cpp GGUF catalogue), **or** (b) the Unsloth backend is registered and available and Unsloth is the selected/active backend and `$model` equals configured `unsloth_model`, equals `'default'`, or is in the cached Unsloth model strip (`wp_mcp_ai_unsloth_models` ids). `is_embedded_server_model()` filter callback delegates to it. REST guard uses the same filter with the existing llama.cpp check as fallback. |
| **Embedded backend delegation** | `NV_oOS_Embedded_Unsloth_Backend` | `is_available()`: class exists + `unsloth_endpoint_url` non-empty + resolved API key non-empty (fast, no HTTP). `get_available_models()`: cached transient + configured `unsloth_model` + `'default'`, each def has `label`, `slug`, `size_mb` (0), `context_window` (0), `recommended` (false), `loaded` (bool), `type` `'llm'`. `create_chat_completion()`: delegates to `WP_MCP_AI_Unsloth_Client::create_chat_completion()`; returns `WP_Error( 'embedded_unsloth_unavailable', … )` when client missing. `get_health_status()`: `status` good/recommended/critical, `label`, `description`, `actions`, `test` with unique `test => 'nvoos_embedded_unsloth'`. |

### 2.4 Sanitisation & escaping (two-gate)

- **Entry gate:** URL `esc_url_raw( wp_unslash( … ) )` then `wp_mcp_ai_validate_ai_provider_url()`; model `sanitize_text_field( wp_unslash( … ) )` (preserves `/ : . _ -`); key `sanitize_text_field( wp_unslash( … ) )` then sensitive-setting storage (`sanitize_sensitive_setting_value` / `sanitize_sensitive_setting`); `unsloth_thinking_mode` in `array( 'auto', 'on', 'off' )`; `enable_unsloth` boolean cast; AJAX nonce `wp-mcp-ai-settings` + `manage_options`.
- **Exit gate:** all admin markup escaped with `esc_html`/`esc_attr`/`esc_url`; AJAX payloads via `wp_send_json_success/error` with sanitised strings; error messages escaped by the existing renderer; `has_key` boolean only.
- **Never** log or echo the bearer token, request headers, or full provider response bodies containing credentials.

### 2.5 Data model

No database schema changes. No new tables, no new CPTs, no new options beyond additive `wp_mcp_ai_settings` keys and two transients (`wp_mcp_ai_unsloth_models`, `wp_mcp_ai_unsloth_connectivity`) plus `nvoos_embedded_settings['inference_backend']` values (existing key). See Appendix E.

---

## 3. Phase 0 — Contract lock, fixtures & test skeletons

**Effort:** 0.75–1 dev-day · **Branch:** `feat/unsloth-p0-contracts`

### U0-01 — Freeze HTTP fixtures & create test skeletons (0.5d)

**Files (new):**
- `tests/fixtures/unsloth/models.json` — `{"object":"list","data":[{"id":"unsloth/gemma-3-27b-it-GGUF","object":"model","owned_by":"local","loaded":true},{"id":"gemma-4-26B-A4B-it-GGUF","object":"model","loaded":false},{"id":"Qwen4-35B-A3B-GGUF"}]}` (one entry omits `owned_by`/`loaded` to prove tolerant parsing).
- `tests/fixtures/unsloth/models-minimal.json` — `{"data":[]}` and a malformed variant `tests/fixtures/unsloth/models-malformed.txt` (`not json`).
- `tests/fixtures/unsloth/chat.json` — non-stream OpenAI chat response (`choices[0].message.content`, `finish_reason`, `usage`).
- `tests/fixtures/unsloth/chat-tools.json` — assistant message with `tool_calls[]` and a matching follow-up request fixture.
- `tests/fixtures/unsloth/chat-vision.json` — response to a content-parts request.
- `tests/fixtures/unsloth/stream.sse` — `data: {"choices":[{"delta":{"content":"Hel"}}]}`, content + reasoning delta, tool-call delta fragments (`index`, `id`, `function.name`, partial `arguments`), `data: [DONE]`.
- `tests/fixtures/unsloth/error-401.json`, `error-403.json`, `error-404.json`, `error-400.json`, `error-500.json`, `error-lost-connection.json` (body containing `Lost connection to the model server`).
- `tests/fixtures/unsloth/chat-request-minimal.json`, `chat-request-tools.json`, `chat-request-vision.json` — **expected request payload snapshots** asserting `enable_tools: false`, no `enabled_tools`/`session_id`, `enable_thinking` presence only when set.
- Test skeletons (empty test classes with `markTestIncomplete` or first failing assertion):
  - `tests/test-unsloth-client.php`
  - `tests/test-unsloth-provider-client.php`
  - `tests/test-unsloth-router.php`
  - `tests/test-unsloth-model-config.php`
  - `tests/test-unsloth-settings.php`
  - `tests/test-unsloth-admin-ajax.php`
  - `tests/test-credential-resolver-unsloth.php`
  - `tests/test-unsloth-diagnostics.php`
  - `lib/core/tests/Unit/Infrastructure/Provider/UnslothClientTest.php`
  - `addons/embedded/tests/php/test-embedded-unsloth-backend.php`
  - `addons/embedded/tests/php/test-embedded-unsloth-routing.php`
  - `addons/embedded/tests/php/test-embedded-abilities-unsloth.php`
  - `tests/js/admin-settings-unsloth.test.js` (Jest, `tests/js/**` testMatch)

**Behaviour:** fixtures are inert JSON/text; helper loader `tests/helpers/unsloth-fixtures.php` (or inline `file_get_contents( __DIR__ . '/fixtures/unsloth/…' )`) — follow existing `tests/fixtures/http` conventions; verify whether an existing fixture loader exists before adding one.

**Tests:** each skeleton loads and is discovered by `vendor/bin/phpunit <file>` (skips/incomplete permitted until Phase 1). Fixtures parse (`json_decode` returns array; SSE fixture has `[DONE]`).

**Acceptance:** all fixture files exist and match the shapes in proposal §6.6; skeleton files run without fatal errors under the WordPress test bootstrap and the core bootstrap.

**Gate:** `vendor/bin/phpcs` on new PHP test files; no production code yet.

---

### U0-02 — Decision lock & naming registry (0.25d)

**Files:**
- `docs/project/proposals/213-unsloth-local-provider-proposal.md` — append a short "Implementation lock" note only if the owner changes any default (do not rewrite the proposal otherwise).
- `docs/project/proposals/213-unsloth-local-provider-implementation-plan.md` (this file) — update Appendix F status column (`assumed` → `signed off`) once confirmed.

**Behaviour:** confirm with the owner (or accept recommended defaults): slug/label (D-1), placeholder port (D-2), key-required (D-3), `enable_tools: false` (D-4), model resolution (D-5), dedicated client (D-6), MVP scope (D-7), thinking mode (D-8), SSRF reuse (D-9), tunnel streaming (D-10), onboarding deferral (D-11), Laravel/Craft (D-12), embedded inclusion (D-13), auto ordering (D-14), embedded model availability + classifier (D-15). Record answers in Appendix F.

**Tests:** none (docs).

**Acceptance:** Appendix F has no unresolved "TBD" for D-1…D-15; open questions 1–7 (proposal §14) have an assumed default recorded.

---

### U0-03 — Embedded contract audit & harness confirmation (0.25d)

**Files (read-only audit; record findings in PR description):**
- `addons/embedded/includes/embedded/interface-nvoos-embedded-llm-backend.php` — confirm all 8 method signatures.
- `addons/embedded/includes/embedded/class-nvoos-embedded-backend-registry.php` — confirm `get_active_llm_backend()` flow (`auto` → `server_side` → `client_side`) and `register_llm_backend` keying by `get_slug()`.
- `addons/embedded/includes/class-nvoos-embedded.php` — confirm `register_default_backends()` runs on `nvoos_embedded_backends_init`, `register_site_health_tests()` consumes `get_health_status()['test']`, `is_embedded_server_model()` filter callback.
- `addons/embedded/includes/abilities/class-nvoos-embedded-abilities.php` — confirm `get-model-list` merge (`array_merge( $def, array( 'slug', 'backend', 'type' ) )`) tolerates our model def keys and `type` default `'llm'`.
- `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php` — confirm `get_subtab_groups()` expects 5 fields today and how fields are saved/sanitised; decide the exact persistence bridge location for U4-05.
- Confirm `vendor/bin/phpunit addons/embedded/tests/php/test-embedded-provider-subtab-integration.php` runs (or the Docker wrapper invocation that runs it) and note it in the PR.

**Behaviour:** no code change; this task prevents surprises in Phase 4. If the audit finds a different save hook than expected, record the correct hook in the U4-05 notes rather than editing this plan's intent.

**Acceptance:** PR description answers: exact interface signatures, filter/action names, subtab fields, save path for `embedded_inference_backend`, and the command that executes embedded tests.

**Phase 0 gate:** fixtures + skeletons present; decisions recorded; embedded audit notes captured; `composer run lint` clean on new test files.

---

## 4. Phase 1 — Base client, adapter, container, router & provider-list sweep

**Effort:** 2.75–3.25 dev-days · **Branch:** `feat/unsloth-p1-provider`

### U1-01 — `WP_MCP_AI_Unsloth_Client`: settings, URL normalisation, auth, model resolution, timeouts (0.5d)

**Files (new):** `includes/class-wp-mcp-ai-unsloth-client.php` (guarded `if ( ! class_exists( 'WP_MCP_AI_Unsloth_Client' ) )`, WPCS file header, PHPDoc, `@since`).
**Files (read for patterns):** `includes/class-wp-mcp-ai-lm-studio-client.php` (constructor, settings reading, `set_api_key`, credential resolver fallback, timeout resolution), `includes/class-wp-mcp-ai-http-helper.php` (SSL loopback bypass rules for local endpoints; **no** `network_interface` setting for Unsloth).

**Implemented surface:**
- `__construct()` (no required args; optional injected settings array/HTTP hooks not required — match LM Studio's shape).
- `get_endpoint_url()` — reads `unsloth_endpoint_url` from `WP_MCP_AI_Admin_Settings::get_settings()`.
- `get_api_root()` / `get_openai_base()` — URL normalisation contract (§2.3); invalid/empty returns `''`.
- `get_api_key()` — instance override → setting → `WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' )` (only if class exists).
- `set_api_key( $key )` — TOCTOU-safe instance override (mirrors LM Studio `set_api_key`); never persists.
- `get_model()` / `resolve_model( array $options )` — resolution order (D-5); exact ids preserved.
- `build_auth_headers()` — returns array with `Authorization` only when key non-empty; includes `Content-Type: application/json` for POSTs and `Accept: application/json` for GETs.
- `resolve_timeout( array $options, $mode = 'chat' )` — timeout policy contract (§2.3).

**Tests (`tests/test-unsloth-client.php`):**
- `test_url_normalisation_matrix` — the four proposal §6.6 inputs plus trailing slash and `/v1/`; assert never `/v1/v1`; assert empty string input returns `''`.
- `test_model_resolution_order` — option overrides setting; setting overrides `default`; slash/colon ids preserved (`unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`).
- `test_auth_headers_present_when_key_set_and_absent_when_empty`.
- `test_api_key_resolves_from_credential_resolver_env` — define `UNSLOTH_API_KEY` constant or set env; assert `get_api_key()` returns it when setting blank.
- `test_set_api_key_overrides_instance_without_persisting` — option unchanged after `set_api_key()`.
- `test_timeout_minimums` — `request_timeout=5` → test ≥30, chat ≥120; `request_timeout=300` → chat 300.

**Acceptance:** all tests green; phpcs clean; no network calls.

---

### U1-02 — Connection test, model list, cache transients (0.5d)

**Files:** `includes/class-wp-mcp-ai-unsloth-client.php`.

**Behaviour:**
- `test_connection()`:
  - If endpoint normalises empty → `WP_Error( 'wp_mcp_ai_unsloth_not_configured', __( 'Configure the Unsloth endpoint URL…' ), array( 'status' => 400 ) )`.
  - If key is empty → do **not** issue an unauthenticated request; short-circuit with `WP_Error( 'wp_mcp_ai_unsloth_unauthorized', <actionable 401 guidance>, array( 'status' => 401 ) )` (per proposal §6.5 key-handling detail: choose short-circuit and test both).
  - Otherwise `GET {get_openai_base()}/models` with `build_auth_headers()`, `timeout = max( 30, request_timeout )`, `redirection = 0` or standard WP default (do not follow cross-host redirects blindly; record decision in test).
  - On 2xx: parse `data[].id` (and optional `loaded` boolean), normalise list, store in transient `wp_mcp_ai_unsloth_models` (TTL `apply_filters( 'wp_mcp_ai_unsloth_models_cache_ttl', 5 * MINUTE_IN_SECONDS )`, with value `array( 'models' => [...], 'fetched_at' => time() )`), store connectivity summary in `wp_mcp_ai_unsloth_connectivity` (`array( 'ok' => true, 'checked_at' => time(), 'model_count' => N, 'loaded' => [...] )`), return success envelope `array( 'success' => true, 'models' => [...ids], 'model_count' => N, 'loaded_models' => [...], 'api_base' => ... )`. Include no key.
  - On 401/403: `handle_api_error()` mapping (unauthorized); store connectivity `ok=false` with code; return error.
  - On 404: `wp_mcp_ai_unsloth_not_found` with port/path guidance; on 408/504: `wp_mcp_ai_unsloth_timeout`; on transport `WP_Error`: `WP_MCP_AI_HTTP::prepare_transport_error()` (preserve connection-refused guidance); on 5xx: `wp_mcp_ai_unsloth_server_error`; malformed JSON: `wp_mcp_ai_invalid_response`.
- `list_models( $force = false )`:
  - Returns cached list (`array` of `array( 'id' => string, 'loaded' => ?bool, 'owned_by' => ?string )` — or a documented shape used by callers; pick one shape and document it in the method PHPDoc; AJAX handler and adapter both consume it).
  - Fresh fetch when `$force` or cache empty; same auth/error mapping as `test_connection()`; does **not** spend completion tokens.
  - Tolerates missing `data`/`id`/`loaded`/`owned_by`; never `sanitize_key()`s ids.
- Helper `get_cached_model_ids()` — flat id list for the embedded backend (returns `array<int,string>`; empty when no cache).

**Tests (`tests/test-unsloth-client.php`):**
- Mock via `add_filter( 'pre_http_request', … )` inspecting URL `…/v1/models` and `Authorization` header; assert header equals `Bearer sk-unsloth-test`.
- 401 fixture → `wp_mcp_ai_unsloth_unauthorized`, message mentions Unsloth Settings → API and `sk-unsloth-`; error data contains **no** key (assert `$key` not in `wp_json_encode( $error->get_error_data() )`).
- 404 → `wp_mcp_ai_unsloth_not_found`; transport `WP_Error` → `prepare_transport_error` code; 500 → `wp_mcp_ai_unsloth_server_error`; malformed → `wp_mcp_ai_invalid_response`.
- Empty key → no HTTP request fired (assert `pre_http_request` spy count 0) and actionable error.
- Cache: second `list_models()` call makes no HTTP request; `list_models( true )` refetches; transient TTL filter respected; cache shape from minimal fixture (`data: []`) returns empty array without notices.
- Connectivity transient written on success and on failure.
- Timeout ≥ 30 asserted from captured `$args['timeout']`.

**Acceptance:** all above green; response/error payload never contains the key; `list_models()` shape documented and stable.

---

### U1-03 — `create_chat_completion()` payload builder & safety invariants (0.5d)

**Files:** `includes/class-wp-mcp-ai-unsloth-client.php`.

**Behaviour:**
- `create_chat_completion( array $messages, array $options = array() )`:
  - Resolve endpoint/base: empty endpoint or empty base → `wp_mcp_ai_unsloth_not_configured`; missing key → `wp_mcp_ai_unsloth_unauthorized` actionable error **before** any HTTP call (Unsloth requires auth; do not send an unauthenticated chat that would 401 after burning a timeout).
  - `build_payload( $messages, $options, $model )`:
    - `model`, `messages`, `stream` (bool from options).
    - Optional passthrough **only when provided**: `temperature`, `top_p`, `max_tokens`, `tools`, `tool_choice` (do not invent sampling values).
    - **Always** `enable_tools => false` unless `apply_filters( 'wp_mcp_ai_unsloth_enable_server_tools', false )` is truthy; never add `enabled_tools` or `session_id` (even when the filter is truthy — the filter only toggles `enable_tools`; document this in a code comment). Add an inline comment explaining the host-code-execution rationale and `--disable-tools` recommendation.
    - Thinking: if `$options['enable_thinking']` is a boolean, send it; else resolve `unsloth_thinking_mode`: `auto` → omit key, `on` → `true`, `off` → `false`.
  - `normalise_messages_for_payload( $messages )`:
    - Preserve `role`, `content` (string or array of content parts; pass vision `image_url`/`text` parts through unchanged), `name`, `tool_calls`, `tool_call_id`.
    - `filter_tool_messages_for_payload()`: collect ids from `assistant.tool_calls[].id`; drop `role: tool` messages whose `tool_call_id` is not among them; keep order otherwise; do not inject empty assistant messages.
  - `sanitise_tools()` (passthrough with minimal normalisation): ensure each tool is `{"type":"function","function":{"name","description","parameters"}}`; drop malformed entries rather than sending invalid schemas; no transform of valid schemas.
  - Non-stream request: `POST {get_openai_base()}/chat/completions` with auth headers, JSON body, timeout from `resolve_timeout( $options, 'chat' )`; parse JSON; `normalize_response()`; non-2xx → `handle_api_error()`.
  - Tool capability is runtime-negotiated: no LM Studio `check_tool_capability()`; a 400 whose message indicates tools/model unsupported maps to `wp_mcp_ai_unsloth_bad_request` with model id + "pick a tool-capable model" guidance.

**Tests (`tests/test-unsloth-client.php`):**
- `test_minimal_payload_matches_fixture` — compare captured JSON body (decoded) to `chat-request-minimal.json`: asserts `model`, `messages`, `stream` false, `enable_tools === false`, and `array_key_exists( 'enabled_tools', $payload ) === false`, `array_key_exists( 'session_id', $payload ) === false`, no `enable_thinking` when auto.
- `test_tools_payload_keeps_pairs_and_drops_orphans` — fixture with paired assistant/tool + one orphan tool message; assert orphan removed, paired kept, `tools` and `tool_choice` present.
- `test_vision_content_parts_preserved` — array content with `text` and `image_url` parts passes through intact (compare fixture).
- `test_thinking_mode_auto_on_off` — setting/option matrix; `enable_thinking` absent/true/false.
- `test_sampling_not_forced` — no `temperature`/`top_p`/`top_k` keys when options omit them; present when provided.
- `test_enable_server_tools_filter_only_toggles_flag` — with filter true, `enable_tools` true but still no `enabled_tools`/`session_id`.
- `test_missing_key_short_circuits_without_http` — spy count 0, code `wp_mcp_ai_unsloth_unauthorized`.
- `test_model_resolution_in_payload` — option model wins; setting second; `default` last.
- `test_bad_request_tool_unsupported_maps_error` — 400 fixture with tools message → `wp_mcp_ai_unsloth_bad_request` containing model id, no key.

**Acceptance:** payload snapshots match; all safety assertions pass; phpcs clean.

---

### U1-04 — Streaming, response normalisation & error mapping (0.5d)

**Files:** `includes/class-wp-mcp-ai-unsloth-client.php`.

**Behaviour:**
- `normalize_response( array $response, $model )` — extract `content` (string; handle array content parts if a server returns them), `reasoning` (from `reasoning_content` or `reasoning` when present), `tool_calls` (normalise id/type/function), `usage`, `finish_reason`, `model`; return canonical chat result compatible with the language-model router and `WP_MCP_AI_Tool_Response_Adapter`.
- `handle_api_error( $code, $decoded, $response )` — full Appendix D matrix. Extract server message from `$decoded['error']['message']` or `$decoded['message']` or `$decoded['detail']` when string; truncate to a safe length (e.g. 300 chars) and never include headers/key. Detect `Lost connection to the model server` substring in the body → server error even if status is 500/502.
- `handle_sse_streaming_response( $body, $model, $http_code, $stream_callback = null )`:
  - If `$body` starts with/decodes as JSON and is not SSE (no `data:` lines), treat as a normal non-stream response and normalise it (do not silently call it a stream).
  - Parse line-by-line (support `\r\n` and `\n`), strip `data:` prefix and optional leading space, skip empty lines and `:` comments.
  - `[DONE]` terminates accumulation.
  - Accumulate `choices[0].delta.content` → appended content; `delta.reasoning_content` / `delta.reasoning` → reasoning; `delta.tool_calls[]` → merge by `index` (id/type/name captured from first fragment, `function.arguments` concatenated).
  - Call `$stream_callback` with a normalised chunk array per event (e.g. `array( 'content' => ..., 'reasoning' => ..., 'tool_calls_delta' => ... )`) matching the shape the router/REST SSE consumer expects — align with the LM Studio client's chunk shape and the REST `stream_callback` consumer (`send_sse_event( 'message', $chunk )`).
  - Final return is the canonical normalised response (accumulated content, tool calls, finish_reason, usage if present).
- `do_realtime_curl_stream( $url, array $payload, $model, $timeout, $stream_callback )`:
  - Gated by `apply_filters( 'wp_mcp_ai_unsloth_realtime_stream_enabled', function_exists( 'curl_init' ) )` + callable callback.
  - Sends `Content-Type: application/json`, `Accept: text/event-stream`, `Authorization: Bearer …` (from `build_auth_headers()`).
  - Mirrors the LM Studio loopback SSL-bypass decision (`WP_MCP_AI_HTTP_Helper::is_loopback_address` + settings SSL bypass) so local self-signed endpoints behave consistently.
  - Streams SSE chunks to the callback as they arrive; captures HTTP status; on cURL error map to `wp_mcp_ai_unsloth_timeout` (timeout/errno 28) or `wp_mcp_ai_http_error` transport; honours `phpcs:disable` blocks for cURL functions like LM Studio.
  - On non-2xx status, read the body once and return `handle_api_error()`.
- `create_chat_completion()` wires: when `stream` is true or a `stream_callback` is provided → real-time cURL path when available, else `wp_remote_post` with `stream => true` + `handle_sse_streaming_response()`. Never send the request twice.

**Tests (`tests/test-unsloth-client.php`):**
- `test_stream_parses_sse_fixture` — feed `stream.sse` through `handle_sse_streaming_response()` (via reflection or a `pre_http_request` mock that returns the SSE body with `Content-Type: text/event-stream`); assert final content concatenation (`Hel` + …), reasoning captured, tool-call fragments merged with arguments concatenated, callback called once per event, stop at `[DONE]`.
- `test_stream_json_fallback` — body is plain JSON (no `data:` lines) → normalised as non-stream, no false stream chunks.
- `test_realtime_curl_gated_by_filter` — filter false → uses `wp_remote_post` path (spy); callback not required to assert cURL path in unit env (if cURL unavailable in test container, assert filter default and that no cURL path is taken when disabled).
- `test_response_normalisation_usage_reasoning` — content/reasoning/tool_calls/usage/finish_reason extracted.
- `test_error_mapping_matrix` — 401, 403, 404, 408, 504, 500, "Lost connection to the model server" with 502, malformed JSON, transport `WP_Error` → expected codes (Appendix D) and guidance substrings; assert key absent in message/data.
- `test_400_tool_error_sanitises_message` — server message preserved, HTML stripped/escaped by caller, length-bounded.

**Acceptance:** SSE fixtures pass; errors map deterministically; no duplicate requests; streaming false over tunnel is a documentation/config concern, not auto-detected.

---

### U1-05 — Provider adapter & container wiring (0.25d)

**Files:**
- New: `includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php` — `WP_MCP_AI_Unsloth_Provider_Client implements Interface_WP_MCP_AI_Provider_Client` by copying the LM Studio adapter pattern (`includes/interfaces/interface-wp-mcp-ai-provider-client.php` interface loaded via `require_once WP_MCP_AI_PATH . 'includes/interfaces/interface-wp-mcp-ai-provider-client.php';`):
  - `__construct( $client = null )` — `WP_MCP_AI_Unsloth_Client` fallback `new WP_MCP_AI_Unsloth_Client()`.
  - `chat( $messages, $options = array() )` → `create_chat_completion()`.
  - `stream( $messages, $options = array(), $callback = null )` → sets `$options['stream'] = true`, `$options['stream_callback'] = $callback` when callable; delegates.
  - `list_models()` → delegates.
  - `get_provider_slug()` → `'unsloth'`.
- Modified: `includes/class-wp-mcp-ai-container.php`:
  - Register `'client.unsloth'` singleton near `'client.lm_studio'` (~L282) with `new WP_MCP_AI_Unsloth_Client()`.
  - Register `'provider.unsloth'` singleton near `'provider.lm_studio'` (~L950) with `new WP_MCP_AI_Unsloth_Provider_Client()`.
  - Include `$container->get( 'client.unsloth' )` wherever `client.lm_studio` is injected (~L373) only if that call site is a provider client list/factory — inspect and append if it feeds a registry list; otherwise leave untouched. Record the decision in the PR.
- Ensure the new client class file is loaded: check how `WP_MCP_AI_LM_Studio_Client` is loaded (autoloader/fallback map or `includes/bootstrap/` requires). Add `WP_MCP_AI_Unsloth_Client` and `WP_MCP_AI_Unsloth_Provider_Client` to the same loader map(s).

**Tests (new `tests/test-unsloth-provider-client.php`):**
- `test_chat_delegates_to_client` — stub client via constructor injection records args.
- `test_stream_sets_stream_and_callback`.
- `test_list_models_delegates`.
- `test_provider_slug_is_unsloth`.
- Container test (in same file or `tests/test-unsloth-router.php`): `wp_mcp_ai_container()->get( 'client.unsloth' )` is `WP_MCP_AI_Unsloth_Client`; `provider.unsloth` is `WP_MCP_AI_Unsloth_Provider_Client`.

**Acceptance:** adapter tests green; container resolves both services without warnings.

---

### U1-06 — Router, model config, CLI wiring (0.25–0.5d)

**Files:**
- `includes/class-wp-mcp-ai-language-model-router.php`:
  - Property `protected $unsloth_client;` near `$lm_studio_client` (~L56).
  - Constructor: append `WP_MCP_AI_Unsloth_Client $unsloth_client = null` **last** (~L178); assign `$this->unsloth_client = $unsloth_client ? $unsloth_client : new WP_MCP_AI_Unsloth_Client();`.
  - `route_to_provider()`: add `case 'unsloth': return $this->unsloth_client->create_chat_completion( $messages, $options );` after the `lm_studio` case (~L379).
  - Default priority lists (~L250 and ~L486): insert `'unsloth'` after `'lm_studio'` (group with local providers: `… 'ollama', 'lm_studio', 'unsloth', 'cloudflare', 'embedded'`).
  - Draft model map (~L552): `'unsloth' => 'default'`; verification map (~L605): `'unsloth' => 'default'`.
  - Also check `get_draft_model_for_provider()` / `get_verification_model_for_provider()` default fallbacks (`default` key) and the `provider` hint resolution — no other change needed beyond the map entries.
- `includes/class-wp-mcp-ai-model-config.php` `get_available_providers()` (~L463–470 area): after `lm_studio`, add:
  ```php
  $enable_unsloth = isset( $settings['enable_unsloth'] ) ? $settings['enable_unsloth'] : false;
  if ( $enable_unsloth && ! empty( $settings['unsloth_endpoint_url'] ) ) {
      $providers['unsloth'] = __( 'Unsloth (Local)', 'mcp-ai-wpoos' );
  }
  ```
  No key requirement for listing (D-3).
- `includes/cli/class-wp-mcp-ai-cli-provider-command.php`: label map (~L50) `'unsloth' => 'Unsloth (Local AI)'`; client class map (~L322) `'unsloth' => 'WP_MCP_AI_Unsloth_Client'`.
- `includes/class-wp-mcp-ai-rest.php`: add `'unsloth'` to both `wp_mcp_ai_native_streaming_providers` default arrays (~L5318 and ~L5915).

**Tests:**
- `tests/test-unsloth-router.php`: routing to injected stub Unsloth client; explicit provider `unsloth`; priority fallback reaches `unsloth` when earlier providers fail (stub clients returning errors); draft/verification maps include `unsloth` → `default`.
- `tests/test-unsloth-model-config.php`: provider absent when disabled; absent when enabled but endpoint empty; present with `Unsloth (Local)` label when both set; key blank still listed.
- CLI map test (in `tests/test-unsloth-provider-client.php` or new): map contains `'unsloth' => 'WP_MCP_AI_Unsloth_Client'` and `class_exists()` resolves.

**Acceptance:** router/model-config/CLI tests green; existing router tests still pass (constructor signature is backward compatible).

---

### U1-07 — Provider-list & integration sweep (0.25–0.5d)

**Purpose:** every hard-coded provider array in the base plugin that enumerates `lm_studio` must handle `unsloth` so the provider is selectable, valid, priced at zero, displayed, and logged consistently. Append `'unsloth'` adjacent to `'lm_studio'` unless noted.

**Required (functional):**

| File | Change |
|---|---|
| `includes/rest/class-wp-mcp-ai-rest-validator.php` (~L766, L768) | `allowed_providers` filter default + fallback array. |
| `includes/assistants/class-wp-mcp-ai-assistant-cpt.php` (~L1782, L1784, L4326, L4328, L4350) | Allowed lists + provider label map `'unsloth' => __( 'Unsloth', 'mcp-ai-wpoos' )`. |
| `includes/class-wp-mcp-ai-model-integrity-verifier.php` (~L143) | `$self_hosted = array( 'ollama', 'lm_studio', 'unsloth' )`. |
| `includes/class-wp-mcp-ai-cost-calculator.php` (~L435, L686) | Zero-cost model entry `'unsloth' => array( 'default' => array( 0.0, 0.0 ) )` (match structure of `lm_studio` at L435) + add `'unsloth'` to the free/local provider list at L686. |
| `includes/class-wp-mcp-ai-professional-selector-shortcode.php` (~L433, L443) | Allowed list + label `'unsloth' => __( 'Unsloth (Local)', 'mcp-ai-wpoos' )`. |
| `includes/teams/class-wp-mcp-ai-team-cpt.php` (~L892) | Label map `'unsloth' => 'Unsloth'`. |
| `includes/tools/class-wp-mcp-ai-tool-create-assistant.php` (~L192, L545) | Enum + valid provider array. |
| `includes/tools/class-wp-mcp-ai-tool-add-model-config.php` (~L86, L238) | Enum + valid provider array. |
| `includes/tools/class-wp-mcp-ai-tool-research-model.php` (~L83, L178) | Enum + valid provider array. |
| `includes/bridge/class-wp-mcp-ai-wp70-bridge.php` (~L128) | Add `unsloth` entry mirroring `lm_studio` shape (endpoint/model/key metadata); inspect the map's purpose in the file header and mirror field names. |
| `includes/bootstrap/activation.php` (~L325) | Env map `'unsloth_api_key' => array( 'UNSLOTH_API_KEY' )`. |
| `includes/admin/class-wp-mcp-ai-admin-settings-base.php` (~L391, L471 and priority lists) | Sensitive fields adds `unsloth_api_key`; defaults adds the five keys (U2-01 also touches this — coordinate so only one PR owns the file edits, or U2-01 owns all of them and U1-07 lists it as covered). |
| `includes/admin/class-wp-mcp-ai-admin-settings.php` (~L1196, L5143, L5163 and allowed lists) | Availability list, default provider list, label map (U2-03 owns full file changes; U1-07 adds only the minimum if needed for early tests). |
| `includes/admin/class-wp-mcp-ai-settings-dashboard.php` (~L55–56 hooks, L693, L738, L1640) | Register the two new AJAX hooks (`wp_ajax_wp_mcp_ai_test_unsloth_connection`, `wp_ajax_wp_mcp_ai_fetch_unsloth_models`) on `safe_ajax_handler`; add `unsloth_endpoint_url` to provider keys / URL keys lists where LM Studio appears. |
| `includes/admin/class-wp-mcp-ai-simple-settings-saver.php` (~L119) | `'unsloth_endpoint_url' => 'url'`, `'unsloth_api_key' => 'password'`. |
| `includes/admin/class-wp-mcp-ai-simple-settings-page.php` (~L523) | Provider grouping branch for `unsloth` keys. |
| `includes/admin/class-wp-mcp-ai-admin-test-model.php`, `class-wp-mcp-ai-admin-test-team.php` (~L193) | Provider dropdown option/label (`Unsloth (Local AI)`). |
| `includes/admin/class-wp-mcp-ai-provider-diagnostics.php` (~L437+, L1870, L2363) | Covered in U2-05 (do not duplicate). |
| `includes/admin/class-wp-mcp-ai-onboarding-pricing.php` (~L118) | Free/local pricing entry mirroring `lm_studio`. |
| `includes/admin/class-wp-mcp-ai-onboarding-verifier.php` (~L596) | Optional: include `unsloth_endpoint_url` in the local embeddings-capable check only if Unsloth embeddings are wired (Phase 6). Leave untouched for MVP; note in PR. |
| `includes/admin/sections/class-wp-mcp-ai-section-general.php` (~L92, L783) | Provider label map + valid providers list. |
| `includes/admin/sections/class-wp-mcp-ai-section-overview.php` (~L279–309) | Optional status badge row for Unsloth (mirrors LM Studio); add if the card layout trivially accepts another row; otherwise Phase 6 note. |
| `includes/admin/sections/class-wp-mcp-ai-section-token-manager.php` (~L1315) | `<option value="unsloth">Unsloth (Local)</option>`. |
| `includes/class-wp-mcp-ai-tool-token-limits.php` (~L615), `includes/services/class-wp-mcp-ai-token-usage-service.php` (~L415) | Label maps. |
| `includes/class-wp-mcp-ai-model-rate-limits-cct.php` (~L550) | Provider entry (mirror lm_studio with zero limits). |
| `includes/cli/class-wp-mcp-ai-cli-chat-command.php` (~L215) | Native streaming provider default array adds `'unsloth'`. |
| `includes/elementor/class-wp-mcp-ai-elementor-professional-selector-widget.php` (~L328, L338) | Allowed providers + label map. |
| `includes/rest/class-wp-mcp-ai-rest-mcp-controller.php` (~L250) | Provider enum. |
| `includes/class-wp-mcp-ai-tool-response-adapter.php` (~L180) | Add `'unsloth' => array( __CLASS__, 'from_lm_studio' )` (same OpenAI-compatible shape; verify against `chat.json` fixture in tests). |
| `includes/tools/class-wp-mcp-ai-tool-get-environment-status.php` (~L220, L328, L340) | Provider → model key map, endpoint key map, label map (`'unsloth_model'`, `'unsloth_endpoint_url'`, `'Unsloth'`). |
| `includes/class-wp-mcp-ai-logger.php` (~L320–323, L1578–1581) | Event-type allowlists add `unsloth_request`, `unsloth_response`, `unsloth_completion_request`, `unsloth_completion_response` (matching the new client's log event names; if the new client uses fewer events, add exactly the ones it emits). |

**Optional parity (audit; add only if trivial and safe; else Phase 6 note):**
- `includes/tools/class-wp-mcp-ai-tool-deep-research.php` (~L1631, L1794) — local provider detection block.
- `includes/admin/class-wp-mcp-ai-onboarding-wizard.php` / `-v2.php` (~wizard provider choices) — deferred per D-11.
- `includes/admin/sections/class-wp-mcp-ai-section-custom-filters.php` / `class-wp-mcp-ai-custom-filters-applicator.php` — optional filter setting for default Unsloth endpoint (U2-06).
- `includes/admin/class-wp-mcp-ai-onboarding-pricing.php` — label only; include if trivial.
- `includes/admin/class-wp-mcp-ai-admin-settings-base.php` provider priority list defaults (`provider_priority_list` default array if present) — append `'unsloth'`.
- `includes/admin/class-wp-mcp-ai-chart-js-helper.php` (~label maps) — label only; include if trivial.
- `includes/admin/sections/class-wp-mcp-ai-section-authentication.php` / `section-orchestration.php` / `section-security.php` / `class-wp-mcp-ai-orchestration-renderer.php` — verify whether `lm_studio` hits are provider allowlists or labels; add `unsloth` where allowlists, labels only otherwise.
- `includes/bundled-skills/**`, `includes/knowledge-base/**` — documentation content; do **not** edit for this feature.

**Tests:**
- Add/extend a provider-list regression test (e.g. append cases in `tests/test-unsloth-model-config.php` or a new `tests/test-unsloth-provider-lists.php`): assert `unsloth` is present in `WP_MCP_AI_REST_Validator` allowed providers (via filter default or reflection), assistant CPT allowed list, cost calculator returns 0 cost for `unsloth`/`default`, tool enums accept `unsloth`, CLI map, elementor/professional selector allowlist, logger accepts `unsloth_request`.
- Existing suites that snapshot provider lists (assistant CPT, rest validator, cost calculator, model service) must be updated only where they enumerate providers; run them.

**Acceptance:** sweep table rows completed or explicitly deferred with a note in the PR; all touched tests pass; provider usable end-to-end through `WP_MCP_AI_Language_Model_Router` with a mocked Unsloth endpoint (`pre_http_request`).

**Phase 1 gate:** `composer run lint` + `lint:compat` on all touched files; WordPress PHPUnit suites `test-unsloth-*.php`, `test-credential-resolver-unsloth.php`, plus existing `test-lm-studio-client.php`, `test-ollama-client.php`, `test-provider-client-adapters.php`, `tests/rest/` allowed-provider tests (as applicable). Exit: mocked end-to-end chat (non-stream + stream + tools + vision) works against a mocked Unsloth endpoint; auth header and safety payload asserted; provider lists accept `unsloth`.

---

## 5. Phase 2 — Admin settings, AJAX, diagnostics & onboarding probe

**Effort:** 2.5–3.25 dev-days · **Branch:** `feat/unsloth-p2-admin`

### U2-01 — Settings model: defaults, sensitive fields, sanitisation, priority lists (0.5d)

**Files:**
- `includes/admin/class-wp-mcp-ai-admin-settings-base.php`:
  - `get_default_settings()` — add `'enable_unsloth' => false`, `'unsloth_endpoint_url' => ''`, `'unsloth_model' => ''`, `'unsloth_api_key' => ''`, `'unsloth_thinking_mode' => 'auto'` near the LM Studio defaults (~L471).
  - `get_sensitive_fields()` — add `'unsloth_api_key'` near `lm_studio_api_key` (~L391).
  - Any fallback provider priority lists in this file — add `'unsloth'` (check `provider_priority_list` default / helper methods).
  - Reuse `sanitize_sensitive_setting_value()` unchanged (masked placeholder preservation semantics).
- `includes/admin/class-wp-mcp-ai-admin-settings.php`:
  - `sanitize_settings()` (~L2585 block) — add:
    - `unsloth_endpoint_url`: `trim` + `esc_url_raw` (keep existing pattern; empty allowed).
    - `unsloth_model`: `trim( sanitize_text_field( … ) )` — **not** `sanitize_key`.
    - `unsloth_api_key`: `$this->sanitize_sensitive_setting( $clean, $settings, $current, 'unsloth_api_key' );`
    - `unsloth_thinking_mode`: allowlist `auto|on|off`, fallback `auto`.
    - `enable_unsloth`: `! empty( $settings['enable_unsloth'] )`.
  - `sanitize_provider_priority_list()` / allowed-provider arrays (~L2616, L5143): add `'unsloth'`.
  - `get_available_providers()` (~L1196): add `'unsloth' => __( 'Unsloth (Local)', 'mcp-ai-wpoos' )` when `enable_unsloth` && endpoint non-empty.

**Tests (`tests/test-unsloth-settings.php`):**
- Defaults present in `WP_MCP_AI_Admin_Settings_Base::get_default_settings()`.
- `get_sensitive_fields()` contains `unsloth_api_key`.
- Sanitise: endpoint `http://192.168.1.42:8888` stays intact; model `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL` preserved exactly; thinking mode invalid → `auto`; `on`/`off` preserved; `enable_unsloth` truthy/false.
- Saving settings with masked/unchanged key preserves stored secret; blank submission does not erase unless explicit clear semantics exist (mirror LM Studio test if present).
- Priority-list sanitiser accepts `unsloth` and does not reorder other providers unexpectedly.

**Acceptance:** tests green; `get_available_providers()` behaviour verified in `tests/test-unsloth-model-config.php` (U1-06).

---

### U2-02 — Modern Providers section: Unsloth subtab, fields, validation (0.5d)

**Files:** `includes/admin/sections/class-wp-mcp-ai-section-providers.php`
- Section description (~L64): mention Unsloth among local providers.
- `get_fields()` — insert an Unsloth block after the LM Studio block (~L1112):
  - `enable_unsloth` — `checkbox`, label "Enable Unsloth Provider", checkbox label "Enable Unsloth (Local AI) as an available provider", description explaining: requires a running Unsloth Studio / `unsloth run` server; API key from Unsloth → Settings → API (`sk-unsloth-…`); recommend `--disable-tools` when Unsloth is reachable beyond localhost; disabled by default. `default => false`.
  - `unsloth_endpoint_url` — `url`, label "Unsloth Endpoint URL", description: `http://127.0.0.1:8888` or your `unsloth run` printed URL; root or `/v1` accepted; Docker/WSL use `host.docker.internal`; LAN IPs require the `wp_mcp_ai_allowed_ai_provider_hosts` filter; plain HTTP on LAN is unencrypted. Placeholder `http://127.0.0.1:8888`. `default => apply_filters( 'wp_mcp_ai_default_unsloth_endpoint_url', '' )` (if filter returns empty, field shows empty — no silent port assumption; the placeholder guides).
  - `unsloth_model` — `text`, label "Unsloth Model", description: exact id from Fetch Models / `GET /v1/models`; blank uses `default`; ids may include `/` and `:` and must be pasted exactly. Placeholder `default`.
  - `unsloth_api_key` — `password`, label "Unsloth API Key (Required)", description: required bearer key `sk-unsloth-…`; stored encrypted; never shown in AJAX responses; can also be supplied via `UNSLOTH_API_KEY` env/constant. Placeholder `sk-unsloth-…`.
  - `unsloth_thinking_mode` — `select`, label "Thinking Mode (Optional)", options `auto` ("Auto — leave model/server default"), `on` ("On — send enable_thinking: true"), `off` ("Off — send enable_thinking: false"), default `auto`, description explaining `auto` omits the field.
  - Include inline help / action buttons? The modern section renders fields generically; the Test Connection / Fetch Models buttons live in the legacy settings section and diagnostics (U2-03/U2-05) unless this section supports custom `callback` fields — check how other providers render buttons here; if `type => 'custom'` callbacks are supported, optionally add a `unsloth_actions` custom field rendering `#wp-mcp-ai-test-unsloth-connection` + `#wp-mcp-ai-fetch-unsloth-models` buttons and result div (mirroring what LM Studio uses here, if any). If not supported, rely on diagnostics + legacy section and note in PR.
- `get_subtab_groups()` (~L1725): add after `lm_studio`:
  ```php
  'unsloth' => array(
      'id'     => 'unsloth',
      'label'  => __( 'Unsloth (Local)', 'mcp-ai-wpoos' ),
      'icon'   => 'dashicons-desktop',
      'fields' => array( 'enable_unsloth', 'unsloth_endpoint_url', 'unsloth_model', 'unsloth_api_key', 'unsloth_thinking_mode' ),
  ),
  ```
  (append a custom actions field id if implemented above).
- Provider label map (~L2022): `'unsloth' => __( 'Unsloth (Local AI)', 'mcp-ai-wpoos' )`.
- `$provider_list` (~L316) and `$valid_providers` in `sanitize_provider_priority_list()` (~L2115): add `'unsloth'`.
- `validate()` (~L2156): add `unsloth_endpoint_url` to `$url_fields`; optionally run `wp_mcp_ai_validate_ai_provider_url()` there too? The section uses `WP_MCP_AI_Settings_Validator::validate_url()` (syntactic). Keep SSRF validation at runtime/AJAX; add a non-blocking warning for non-loopback plain HTTP if the section supports notices (see U2-03/help text) — otherwise document in field description.
- `sanitize` path for the section: ensure the section's save flow delegates to `WP_MCP_AI_Admin_Settings::sanitize_settings()` (it does via settings registry) — verify no separate field allowlist in this section drops `unsloth_*` (grep for `lm_studio_endpoint_url` in the section's sanitize methods and mirror).

**Tests:** extend `tests/test-unsloth-settings.php` (or `tests/test-unsloth-providers-section.php`):
- `WP_MCP_AI_Section_Providers` `get_fields()` contains the five keys with correct types (`password` for key, `select` with 3 thinking options, checkbox/url/text).
- `get_subtab_groups()` contains `unsloth` with expected field list.
- `validate()` accepts valid URL and rejects malformed URL (returns `WP_Error`).
- Labels map contains `Unsloth (Local AI)`.
- Existing Providers section tests still pass.

**Acceptance:** settings UI renders the Unsloth subtab; saving via the modern dashboard persists all five keys; key masked on reload.

---

### U2-03 — Legacy settings UI: connector definitions, section metadata, renderers (0.25–0.5d)

**Files:** `includes/admin/class-wp-mcp-ai-admin-settings.php`
- AJAX hook registration (~L142): `add_action( 'wp_ajax_wp_mcp_ai_test_unsloth_connection', array( $this->ajax_handlers, 'safe_ajax_handler' ) );` and fetch variant.
- `get_connector_definitions()` (~L287): add `'unsloth'` entry:
  - `label` `Unsloth (Local AI)`, `required_options` `array( 'unsloth_endpoint_url', 'unsloth_model', 'unsloth_api_key' )`, `fields` (Endpoint URL, Model, API Key), `description` (local Unsloth Studio server; OpenAI-compatible; requires API key; privacy-focused), `usage` (`unsloth run` prints URL + `sk-unsloth-…` key; paste key; use `--disable-tools` if reachable beyond localhost).
- `get_section_metadata()` (~L3180): add `'wp_mcp_ai_unsloth_section'` entry mirroring `wp_mcp_ai_lm_studio_section` (title, description mentioning `unsloth run`, API key, `--disable-tools`).
- Section registration (~L1770–1805): register `wp_mcp_ai_unsloth_section` fields via `add_settings_field` for `unsloth_endpoint_url`, `unsloth_model`, `unsloth_api_key`, `unsloth_thinking_mode` (and enable checkbox if the legacy page renders enable checkboxes per provider — check how `enable_lm_studio` is rendered; mirror it).
- Renderers (~L4169+): `render_unsloth_section_description()`, `render_unsloth_endpoint_url_field()` (placeholder `http://127.0.0.1:8888`), `render_unsloth_model_field()` (placeholder `default`, with `#wp-mcp-ai-fetch-unsloth-models` button + `#wp-mcp-ai-fetch-unsloth-models-result` container matching LM Studio model fetch UI), `render_unsloth_api_key_field()` (`type="password"`, `autocomplete="off"`, masked value via `get_masked_sensitive_setting_value()`, `$this->render_credential_source_note( 'unsloth' )`), `render_unsloth_thinking_mode_field()` (select).
- Any simple-settings page/saver entries (see U1-07 rows for `class-wp-mcp-ai-simple-settings-*`).
- `onboarding-pricing.php` label row if trivial.

**Tests:** extend `tests/test-unsloth-settings.php`:
- `get_connector_definitions()` has `unsloth` with required options.
- Rendering helpers output escaped endpoint/model, password input with masked value (never plaintext stored key — set a secret and assert it is not present verbatim in output), and credential source note.
- Settings `sanitize_settings()` accepts the keys through the legacy path.

**Acceptance:** legacy settings page and connector UI show Unsloth; no plaintext key in HTML.

---

### U2-04 — AJAX handlers with bearer auth & safe response envelopes (0.5d)

**Files:** `includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php`
- `safe_ajax_handler()` `$action_map` (~L65): add:
  - `'wp_ajax_wp_mcp_ai_test_unsloth_connection' => 'handle_test_unsloth_connection'`
  - `'wp_ajax_wp_mcp_ai_fetch_unsloth_models' => 'handle_fetch_unsloth_models'`
- `handle_get_models_for_provider()` (~L4687): add `'unsloth'` to the allowed providers array.
- `handle_test_unsloth_connection()`:
  - `check_ajax_referer( 'wp-mcp-ai-settings', 'nonce' );` + `current_user_can( 'manage_options' )`; failure returns `wp_send_json_error( array( 'message' => ... ) )`.
  - Inputs: `endpoint_url` (`esc_url_raw( wp_unslash( … ) )`), optional `api_key` (`sanitize_text_field( wp_unslash( … ) )`), optional `model` (`sanitize_text_field( wp_unslash( … ) )`).
  - Resolve endpoint: posted value, else `unsloth_endpoint_url` setting; empty → error message "Please provide an Unsloth endpoint URL (e.g. http://127.0.0.1:8888)."
  - Resolve key: posted key (only if non-empty) else `unsloth_api_key` setting else credential resolver; if still empty → return error message with the actionable Unsloth Settings → API guidance (`sk-unsloth-…`) and a `needs_key => true` flag; do **not** echo key.
  - Normalise to `$api_base` using the client's normaliser (instantiate `WP_MCP_AI_Unsloth_Client`, call `set_api_key()` for posted key, set endpoint for the test without persisting — add a small client helper `with_endpoint( $url )` or construct with an overridden settings filter; simplest: add optional `set_endpoint_url( $url )` instance override mirroring `set_api_key()`; document it for tests and AJAX).
  - `wp_mcp_ai_validate_ai_provider_url( $api_base . '/models' )` → on `WP_Error`, return its message (covers metadata block and LAN requires filter).
  - Timeout: `max( 30, request_timeout )`, `$resource_mgr->ensure_execution_time( $timeout + 10 )`.
  - `GET {api_base}/models` with `Authorization: Bearer <key>` when key non-empty (if key empty we already returned above); `Accept: application/json`.
  - Map responses: 2xx → parse `data[].id` + `loaded`; refresh client transient (`wp_mcp_ai_unsloth_models`) + connectivity transient; success payload `array( 'message' => __( 'Successfully connected to Unsloth!', 'mcp-ai-wpoos' ), 'models' => [...ids], 'model_count' => N, 'loaded_models' => [...], 'has_key' => true )` — **no key**.
  - 401/403 → error `"Unsloth rejected the API key. Create or copy a key in Unsloth → Settings → API (sk-unsloth-…), paste it, and retry. Revoked keys return 401."` with `code => 'unauthorized'`.
  - 404 → port/path guidance (`http://127.0.0.1:8888`, `/v1/models`).
  - Transport error → "Could not reach Unsloth…" including `$response->get_error_message()` (no key); timeout guidance.
  - 5xx / lost connection → model server crashed guidance.
  - Never include request headers or key in any branch; log only non-secret diagnostics via `WP_MCP_AI_Logger` if other handlers do.
- `handle_fetch_unsloth_models()`:
  - Same guard/nonce/capability/endpoint/key/SSRF/timeout/header logic (factor a private helper `unsloth_request_models( $endpoint_url, $api_key, $timeout )` returning parsed ids/loaded or error message).
  - Success payload: `array( 'models' => [...ids], 'loaded_models' => [...], 'has_key' => true )`; also update transient cache.
  - Same error mapping as test handler.

**Tests (new `tests/test-unsloth-admin-ajax.php`):**
- Nonce failure → `wp_send_json_error` (use `WP_Ajax_UnitTestCase` or existing pattern in `tests/test-ollama-ajax-handlers.php`; inspect that file's approach and follow it).
- Insufficient capability → error.
- Missing endpoint → error message.
- Missing key → actionable error, `needs_key` flag, **no HTTP request** (pre_http_request spy count 0) and no key in response.
- Success with mocked `/v1/models`: response contains models, `has_key` true, and `$key` not present in `wp_json_encode( $response )`; request args contain `Authorization: Bearer <key>` and timeout ≥ 30.
- 401, 404, transport error, 500 → exact user-facing guidance substrings; no key leaked.
- SSRF: `http://169.254.169.254/latest` → blocked by `wp_mcp_ai_validate_ai_provider_url()`; `http://192.168.1.42:8888` → blocked without filter, allowed when `wp_mcp_ai_allowed_ai_provider_hosts` filter adds host (assert via validator, not live request); `http://127.0.0.1:8888` → allowed.
- Endpoint normalisation: posting `http://127.0.0.1:8888/v1` results in request URL `http://127.0.0.1:8888/v1/models` (not `/v1/v1/models`).
- `handle_get_models_for_provider()` accepts `unsloth`.

**Acceptance:** all AJAX tests green; secret non-disclosure asserted on every path; handlers registered via both `class-wp-mcp-ai-admin-settings.php` hooks and `class-wp-mcp-ai-settings-dashboard.php` hooks (the latter is the modern dashboard's loader).

---

### U2-05 — Provider diagnostics: Unsloth row + test branch (0.25d)

**Files:** `includes/admin/class-wp-mcp-ai-provider-diagnostics.php`
- Provider card: add an Unsloth card next to LM Studio (~L437–470): shows endpoint if set (`<code>` escaped), model if set, key status ("API key configured" / "API key missing" — never the key), a `#wp-mcp-ai-test-unsloth-connection` button with `data-provider="unsloth"` disabled when endpoint empty, result container `#unsloth-test-result`, and guidance when endpoint/key missing with link to `admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=unsloth`.
- Test dispatch switch (~L1870): `case 'unsloth': self::test_unsloth( $settings );` and ensure the AJAX test handler (`handle_test_provider` or equivalent) accepts `unsloth` in its provider allowlist.
- `test_unsloth( $settings )` (~after `test_lm_studio` ~L2363):
  - If endpoint empty → error "configure endpoint".
  - If key empty → error with API-key guidance.
  - Instantiate `WP_MCP_AI_Unsloth_Client`, call `test_connection()`; success JSON with model count / loaded models; `WP_Error` → error message from the error; ensure the client's transient refresh happens; never output key.
- Embedded card (U4-06 handles embedded; note here only if provider-diagnostics embedded card lists backends — coordinate).

**Tests (new `tests/test-unsloth-diagnostics.php`):**
- Static `test_unsloth()` with empty endpoint → error payload, no HTTP.
- With endpoint+key and mocked 401 → unauthorized guidance, key absent from output buffer/JSON.
- With mocked 200 models → success with count.
- Provider card render contains endpoint/model, "API key configured"/"missing", disabled button when endpoint empty, and never prints a stored key value.

**Acceptance:** diagnostics tests green; card renders without PHP notices.

---

### U2-06 — Onboarding probe, model-config renderer, create-team, custom filter (0.25–0.5d)

**Files:**
- `includes/admin/class-wp-mcp-ai-onboarding-provider-probe.php`:
  - Provider config array (~L165, after `lm_studio`):
    ```php
    'unsloth' => array(
        'label'      => __( 'Unsloth (Local AI)', 'mcp-ai-wpoos' ),
        'kind'       => 'openai_compatible',
        'key_option' => 'unsloth_api_key',
        'base'       => ! empty( $settings['unsloth_endpoint_url'] ) ? $settings['unsloth_endpoint_url'] : '',
        'model'      => isset( $settings['unsloth_model'] ) ? $settings['unsloth_model'] : '',
    ),
    ```
    (match the exact shape of adjacent entries; normalise base to end with `/v1` inside the probe or rely on the existing `openai_compatible` path — verify `probe_openai_compatible()` appends `/models` to `base`; if `base` lacks `/v1` it must be normalised first. **Audit in U0-03**: the existing probe sends `Authorization: Bearer` when `key` non-empty — verified at L231–236 — but **does not normalise a root URL**. Add normalisation for `unsloth` (strip trailing `/`, append `/v1` if absent) before calling `probe_openai_compatible`, or add a provider-aware base normaliser in the config builder. Test both root and `/v1` inputs.)
  - Ensure `$config['key']` resolution (`$key_option` → settings) applies (existing code at ~L208 does this).
  - When `unsloth_model` is blank, the probe's existing "first model from `/v1/models`" fallback (or `'default'`) is used — verify and add `'default'` fallback if no models are listed.
- `includes/admin/class-wp-mcp-ai-model-config-renderer.php`:
  - Local provider availability check (~L679): treat `unsloth` like `ollama`/`lm_studio` for local badge/URL requirement.
  - Availability map (~L825): `'unsloth' => array( 'label' => …, 'check' => ! empty( $settings['unsloth_endpoint_url'] ) && ! empty( $settings['unsloth_model'] ) )` mirroring `lm_studio`.
  - Badge CSS (~L144): add `.unsloth` to the local-provider grey badge selector.
- `includes/admin/class-wp-mcp-ai-admin-create-team-button.php` (~L188): `<option value="unsloth"><?php esc_html_e( 'Unsloth', 'mcp-ai-wpoos' ); ?></option>`.
- `includes/admin/class-wp-mcp-ai-custom-filters-applicator.php` (~L53, L186): add `wp_mcp_ai_default_unsloth_endpoint_url` filter hook + `apply_default_unsloth_endpoint_url()` + matching setting field only if the section custom-filters adds it (U2-02/Phase 5 doc note if deferred; keeping the filter hook without a UI field is acceptable and documented in Appendix C).
- `includes/admin/class-wp-mcp-ai-admin-settings.php` onboarding choices (~L5120) / `class-wp-mcp-ai-admin-test-model.php` provider dropdown — add option if the list is a plain provider chooser (covered in U1-07 for test-model; add onboarding choice only if trivial; wizard first-class step deferred per D-11).

**Tests:**
- Extend `tests/test-unsloth-diagnostics.php` or new `tests/test-unsloth-onboarding-probe.php`:
  - Probe config exists for `unsloth` with `kind => 'openai_compatible'`, `key_option => 'unsloth_api_key'`.
  - Mocked `/v1/models` receives `Authorization: Bearer <key>` (assert request header) for both `http://127.0.0.1:8888` and `http://127.0.0.1:8888/v1` configured bases (no `/v1/v1`).
  - 401 → `auth_failed` result.
  - Missing key → `auth_failed` (do not send unauthenticated probe or handle 401).
- `tests/test-unsloth-model-config.php`: renderer availability check true/false matrix.
- Custom filter test: filter callback returns custom URL when setting set.

**Acceptance:** probe works root or `/v1`; renderer shows Unsloth as local provider; create-team option present; filter registered.

---

### U2-07 — Admin JS/TS handlers + rebuild + Jest test (0.25–0.5d)

**Files:**
- `assets/js/admin-settings.js`:
  - Add `initUnslothHandlers()` next to `initLMStudioHandlers()` (~L195): click handlers on `#wp-mcp-ai-test-unsloth-connection` and `#wp-mcp-ai-fetch-unsloth-models`; POST to `ajaxurl` with `action: 'wp_mcp_ai_test_unsloth_connection'` / `'wp_mcp_ai_fetch_unsloth_models'`, `nonce` from the localized settings object (mirror the LM Studio handler's nonce source), `endpoint_url` from `input[name="wp_mcp_ai_settings[unsloth_endpoint_url]"]` (or data attribute), `api_key` from `input[name="wp_mcp_ai_settings[unsloth_api_key]"]` (send only when non-empty; never write the key into the DOM/result text), `model` from `input[name="wp_mcp_ai_settings[unsloth_model]"]`.
  - Render results into `#wp-mcp-ai-unsloth-test-result` / `#wp-mcp-ai-unsloth-fetch-models-result`: success message, model count, loaded models; on fetch success, populate a `<select>` or list of model ids next to the model input, and offer "Use this model" buttons that set the model text input (escape model ids with `.text()` not HTML concatenation); on error show the returned message; show "API key: configured" via `has_key` boolean — never reflect the posted key.
  - Call `initUnslothHandlers()` alongside `initLMStudioHandlers()` (~L994).
- `assets/js/src/admin/settings.ts`:
  - Add `initUnslothHandlers()` alongside `initLMStudioHandlers()` (~L160) using the same `initConnectionTest`/`initModelFetcher` helpers where applicable (for model fetch/populate, extend `initModelFetcher` options or add a dedicated helper mirroring the LM Studio one), call it at init (~L319). Ensure `tsc --noEmit` passes.
- Rebuild: `npm run build:js` → updates `assets/js/admin-settings.min.js` + `.map` (and any other changed entries; commit only the admin-settings artifacts plus any other entries esbuild reports). Inspect `git status` after build and revert unrelated generated churn if any.
- Check whether `wp_localize_script` for the dashboard already exposes `admin-settings` strings; add any new localized string via the existing localization array in `includes/admin/` (grep `admin-settings` script handle) if the JS needs translatable strings.

**Tests (new `tests/js/admin-settings-unsloth.test.js`):**
- jsdom test: clicking `#wp-mcp-ai-test-unsloth-connection` calls `jQuery.ajax` (or `wp.ajax`/fetch mock) with `action: 'wp_mcp_ai_test_unsloth_connection'`, `endpoint_url`, optional `api_key`; assert `api_key` omitted when input empty; result text rendered via text nodes and does not contain the key when the input had a value (assert key not in DOM text after success).
- Fetch models: success response populates list of model ids; clicking a model option sets the model input value; error response shows message.
- Follow the existing Jest test setup in `tests/js/` (inspect `tests/js` for a jQuery/ajax admin-settings test pattern; if none, use the repo's standard jQuery mock pattern used for other admin JS tests).

**Acceptance:** Jest test green; `npm run lint:js`, `npm run lint:ts`, `npm run typecheck` clean; min/map rebuilt; no secret rendered.

**Phase 2 gate:** `composer run lint` + `lint:compat` on touched PHP; `tests/test-unsloth-settings.php`, `test-unsloth-admin-ajax.php`, `test-unsloth-diagnostics.php`, `test-unsloth-onboarding-probe.php` (or combined), `test-unsloth-model-config.php` green; Jest test green; `quality:endpoint-wiring` clean; manual check: dashboard Providers → Unsloth saves settings, Test Connection / Fetch Models report actionable success/401/connection errors with a mocked or live Unsloth.

---

## 6. Phase 3 — Core/Laravel/Craft parity, thinking mode & safety hardening

**Effort:** 1.75–2.25 dev-days · **Branch:** `feat/unsloth-p3-core-adapters`

### U3-01 — Core `UnslothClient` + tests (0.5–0.75d)

**Files (new):** `lib/core/src/Infrastructure/Provider/UnslothClient.php`
- `namespace Nvoos\Core\Infrastructure\Provider;` `declare(strict_types=1);` `@package Nvoos\Core` `@since 1.0.0` `@license MIT` SPDX header (match `LmStudioClient.php`).
- `class UnslothClient extends OpenAiCompatibleClient`
  - Constructor mirrors `LmStudioClient`: calls `parent::__construct( $settings, $http, $errors )`; sets `$this->providerSlug = 'unsloth';`.
  - `getDefaultBaseUrl(): string` → `'http://localhost:8888/v1'`.
  - **Do not override `requiresApiKey()`** — inherits `true`.
  - `protected function getBaseUrl(): string` override: read `$this->settings->getApiBaseUrl( 'unsloth' )`; if non-string or empty → default; normalise (trim, strip trailing `/`, append `/v1` if the path does not already end with `/v1`; handle root `http://host:port` and `http://host:port/v1` and `http://host:port/v1/`; avoid `/v1/v1`). Return normalised base.
  - `protected function buildAuthHeaders( string $apiKey ): array` — mirror base: `Content-Type: application/json` + `Authorization: Bearer <key>` when non-empty (verify base implementation already does this; override only if needed).
  - Safety override: add a protected `applyProviderPayloadOptions( array $payload, array $options ): array` hook to `OpenAiCompatibleClient` (default returns `$payload` unchanged) and override it in `UnslothClient` to set `enable_tools => false` and the optional `enable_thinking` value; this is preferred and minimal because it reuses the parent transport/parse logic without duplicating `chat()`/`stream()`. If the hook proves unsuitable, fall back to overriding `chat()`/`stream()` with the same invariants. **If adding the hook to the base**, document it with a PHPDoc `@since` note and cover it with the existing OpenAI client tests.
  - `enable_tools` is always `false` in core too: set `enable_tools => false` unless `(bool) ( $options['enable_server_tools'] ?? false )` is explicitly true (the core has no WordPress filter; the option is the advanced/unsafe override); **never** emit `enabled_tools` or `session_id`.
  - `enable_thinking`: if `isset( $options['enable_thinking'] ) && is_bool( ... )` → send; else if `isset( $options['thinking_mode'] )` and value `on`/`off` → send bool; `auto`/absent → omit.
  - Model resolution: parent `resolveModel()` uses option `model` → default model? Verify parent `resolveModel()` reads setting `default_model` or model option; Unsloth needs `$options['model']` → configured `unsloth_model` (how does `SettingsStoreInterface` expose settings? check `getModel`/`getSetting('unsloth_model')` used by `resolveModel`) → `'default'`. If the base's `resolveModel()` falls back to a cloud default, override `resolveModel( array $options )` to implement the D-5 order using the settings store accessor available in `AbstractProviderClient` (inspect `resolveModel` and `SettingsStoreInterface`; add a small settings-store accessor if missing, with tests).
  - `parseError()` override (or filter in `buildPayload`/transport) to map statuses to the core error codes consistent with WordPress: prefer existing core error codes where a convention exists (inspect `AbstractProviderClient::parseError` and `RemainingProviderClientsTest` for expected codes); map 401/403 → unauthorized-style error, 404 → not found, 5xx/`Lost connection to the model server` → server error, 408/504 → timeout, 400 → bad request. Record the final code strings in the PR and Appendix D addendum (core uses `missing_api_key`, etc.; keep provider-specific suffix `unsloth` in error type where the core error factory supports it).
  - `connectivity()` and `listModels()` inherit from base (they use `buildAuthHeaders()`/`getBaseUrl()`; `listModels()` calls `GET {base}/models` with auth — verify and test).
  - `create_embedding()` — **not** in MVP (Phase 6).

**Tests (new `lib/core/tests/Unit/Infrastructure/Provider/UnslothClientTest.php`):**
- `test_provider_slug_is_unsloth` (via reflection or public `connectivity`/requests).
- `test_missing_api_key_returns_error_for_chat_stream_connectivity_listModels` — use an in-memory `SettingsStoreInterface` fake and recording `HttpClientInterface` fake; assert `missing_api_key`-style error and **zero** HTTP calls.
- `test_base_url_normalisation` — settings store returning root URL, `/v1` URL, trailing slash → requests hit `…/v1/chat/completions`, never `/v1/v1`; empty → `http://localhost:8888/v1/chat/completions`.
- `test_chat_payload_contains_enable_tools_false_and_no_server_tool_keys` — capture JSON body; assert `enable_tools === false`, no `enabled_tools`/`session_id`; assert `Authorization: Bearer <key>` header present; `enable_thinking` omitted by default.
- `test_stream_uses_sse` — fake HTTP client returns SSE; callback receives chunks; final content assembled; `enable_tools: false` in payload.
- `test_list_models_sends_auth_header` and parses `data[].id`.
- `test_401_maps_to_error` (parseError/connectivity).
- Update `RemainingProviderClientsTest` only if it asserts a hard-coded provider class list; otherwise leave.

**Acceptance:** `lib/core` targeted test green (`composer test` in `lib/core` or the targeted command); PHPStan if configured in core (`composer` script?) clean; no changes to `OpenAiCompatibleClient` behaviour when the new hook defaults to no-op (all existing core tests pass).

---

### U3-02 — Core router alias, cost calculator, logprob extractor, README (0.25d)

**Files:**
- `lib/core/src/Application/Provider/ProviderRouter.php` `normalizeSlug()` (~L887–895): add aliases `'unsloth_studio' => 'unsloth'`, `'unsloth-studio' => 'unsloth'` (and optionally `'unsloth_api'`/`'unsloth-api'`); keep `'lmstudio' => 'lm_studio'` unchanged.
- `lib/core/src/Infrastructure/Cost/CostCalculator.php` (~L89): add `'unsloth' => array( 'default' => array( 0.00, 0.00 ) )` mirroring `lm_studio`.
- `lib/core/src/Application/Provider/Confidence/OpenAiLogprobExtractor.php` (~L43): add `'unsloth'` to the supported-slug list.
- `lib/core/src/Infrastructure/Provider/README.md` (and folder README if it lists provider clients): add Unsloth row (local, OpenAI-compatible, **requires API key**, default `http://localhost:8888/v1`, `enable_tools: false` default).
- Check `lib/core/src/Infrastructure/README.md` and root docs for provider lists.

**Tests:**
- Extend `ProviderRouterTest` (find exact test class) with alias normalisation assertions.
- CostCalculator test: `unsloth`/`default` cost is zero.
- Logprob extractor test: `'unsloth'` is supported.
- Run full `lib/core` unit suite (or the relevant subset) to catch list snapshot tests.

**Acceptance:** core suite green; alias/cost/logprob tests added.

---

### U3-03 — Laravel registrar + SettingsStore URL map (0.5d)

**Files:**
- `lib/laravel-adapter/src/Provider/ProviderRegistrar.php`:
  - `use Nvoos\Core\Infrastructure\Provider\UnslothClient;`
  - Register `new UnslothClient( $settings, $http, $errors )` alongside `LmStudioClient` (~L69).
- `lib/laravel-adapter/src/Adapter/SettingsStore.php`:
  - `$urlMap` (~L312–318): add `'unsloth' => 'unsloth_endpoint_url'`.
  - Legacy alias map (~L335 `lm_studio => lm_studio_base_url`): add `'unsloth' => 'unsloth_base_url'` only if a legacy key convention is documented; otherwise skip (record decision).
  - `getApiKey()` (~L262): **do not** add `'unsloth'` to the `array( 'ollama', 'lm_studio' )` no-key bypass. Verify it resolves `unsloth_api_key` setting/connector/env/config `services.unsloth.key` like other key-based providers (inspect the method's remaining branches and add a connector/config map entry if a per-provider connector key map exists).
- Check `config/` files or service provider defaults for a provider list that must include `unsloth` (grep `lm_studio` in `lib/laravel-adapter/`).
- Add README/config docs note (in `lib/laravel-adapter/README.md` or docs) if provider list documented.

**Tests (in `lib/laravel-adapter/tests/`):**
- `SettingsStoreTest`: `getApiBaseUrl('unsloth')` returns `unsloth_endpoint_url`; missing key → error / `''` per contract; `getApiKey('unsloth')` returns configured key and `''` when absent (not bypassed).
- `ProviderRegistrarTest` / `ServiceProviderTest`: registry includes `unsloth` with `UnslothClient` when configured; existing provider count assertions updated if they snapshot exact lists.
- Any URL-map contract test (`SettingsStoreContractTest` if present) updated.

**Acceptance:** Laravel targeted tests green (`cd lib/laravel-adapter && composer test`); no no-key bypass.

---

### U3-04 — Craft SettingsStore URL map (0.25d)

**Files:**
- `lib/craft-adapter/src/Adapter/SettingsStore.php`:
  - `$urlMap` (~L196): `'unsloth' => 'unsloth_endpoint_url'`.
  - Legacy alias (~L213): same decision as Laravel.
  - `getApiKey()` (~L159): **do not** add `'unsloth'` to the `array( 'ollama', 'lm_studio' )` bypass.
- Check Craft config/docs for provider list.

**Tests (in `lib/craft-adapter/tests/`):**
- URL map test for `unsloth`.
- Key resolution test: missing key → error/empty; present key → returned; not bypassed.
- Run `cd lib/craft-adapter && ../../vendor/bin/phpunit --configuration phpunit.xml`.

**Acceptance:** Craft suite green.

---

### U3-05 — Thinking mode wiring, safety hardening & regression locks (0.25–0.5d)

**Files:**
- Verify `unsloth_thinking_mode` flows settings → section field (U2-02) → client payload (U1-03) → core option (`thinking_mode`). Add any missing pieces.
- Add a security regression test file section (in `tests/test-unsloth-client.php` or a dedicated `tests/test-unsloth-security.php`):
  - Assert `includes/bridge/class-wp-mcp-ai-credential-resolver.php` does **not** treat `unsloth` as no-key: `has_credentials('unsloth')` false when no key, true when setting/env key present.
  - Assert `wp_mcp_ai_validate_ai_provider_url()` allows `http://127.0.0.1:8888/v1/models`, `http://localhost:8888/v1/models`, `http://host.docker.internal:8888/v1/models`; blocks `http://169.254.169.254/latest/meta-data`; blocks `http://192.168.1.42:8888/v1/models` without filter and allows with `wp_mcp_ai_allowed_ai_provider_hosts` filter (note: validator is a base helper; assert current behaviour and document any discrepancy — do not change validator policy in this PR).
  - Assert `includes/admin/class-wp-mcp-ai-admin-settings-base.php` sensitive fields includes `unsloth_api_key`.
  - Assert AJAX response/error payloads never contain a test key (covered in U2-04; cross-reference).
  - Assert `wp_mcp_ai_unsloth_enable_server_tools` filter false default: send request with tools and assert payload has `enable_tools === false`, no `enabled_tools`, no `session_id`; assert docs mention `--disable-tools` (grep test optional).
  - Assert `unsloth_thinking_mode` mapping matrix (`auto` omits, `on` true, `off` false) and per-request `enable_thinking` override precedence.
- Update any README/doc snippets that mention thinking mode (full docs in Phase 5).

**Tests:** the new `tests/test-unsloth-security.php` (and/or additions to existing files).

**Acceptance:** security tests green; no production security weakening; PR documents the exact filter names and defaults.

**Phase 3 gate:** `composer run lint` + `lint:compat` on touched PHP (note `composer run lint:laravel` exists for Laravel standard — run it on `lib/laravel-adapter/`); `lib/core` suite subset green; Laravel/Craft targeted tests green; WordPress security tests green.

---

## 7. Phase 4 — Embedded addon backend integration

**Effort:** 2.75–3 dev-days · **Branch:** `feat/unsloth-p4-embedded`

> Read `addons/embedded/includes/embedded/README.md` before editing this folder (folder README convention). Keep the interface untouched. The backend must not depend on Pro at class level; Pro-only UI work is isolated in `addons/pro/includes/admin/sections/`.

### U4-01 — `NV_oOS_Embedded_Unsloth_Backend` implementation (0.5–0.75d)

**Files (new):** `addons/embedded/includes/embedded/class-nvoos-embedded-unsloth-backend.php`
- File header `@package NV_oOS_Embedded`, `@since 0.2.0`, `if ( ! defined( 'ABSPATH' ) ) { exit; }`.
- `class NV_oOS_Embedded_Unsloth_Backend implements NV_oOS_Embedded_LLM_Backend`
  - `get_slug()` → `'unsloth'`.
  - `get_label()` → `__( 'Unsloth Local API (Unsloth Studio / llama.cpp)', 'nvoos-embedded' )`.
  - `get_description()` → the proposal §7.2 copy (running Unsloth Studio / `unsloth run` OpenAI-compatible server configured under Providers → Unsloth (Local AI); requires server + API key; tools and vision; no WordPress-host downloads).
  - `is_available()` — **fast, no HTTP, no side effects**: `class_exists( 'WP_MCP_AI_Unsloth_Client' )` && endpoint (`unsloth_endpoint_url`) non-empty && API key resolves non-empty (`WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' )` via client `get_api_key()` when available). Do not call `test_connection()` or `list_models()`.
  - `get_requirements()` → array keyed by requirement id (`client`, `endpoint`, `api_key`, `model` optional) each `array( 'label', 'status' => bool, 'note' )`; `model` status can be true when configured or always true with note "defaults to `default`"; note on live reachability checked via Test Connection/diagnostics; note `--disable-tools` when exposed. Use `__()` with `nvoos-embedded`.
  - `create_chat_completion( array $messages, array $options )`:
    - If class missing → `new WP_Error( 'embedded_unsloth_unavailable', __( 'Unsloth client is not available.', 'nvoos-embedded' ) )`.
    - Instantiate/obtain `WP_MCP_AI_Unsloth_Client`; delegate `create_chat_completion( $messages, $options )`; forward model/tools/stream/stream_callback/vision/thinking options; return canonical result (`array` or `WP_Error`) unchanged.
    - If `$options['model']` is empty, let the client resolve `unsloth_model` → `default` (or pass through; document behaviour in tests).
  - `get_available_models()`:
    - Start with configured `unsloth_model` (label `[Unsloth] <id>` or id) and `'default'` (label `Unsloth default model`).
    - Merge ids from `get_transient( 'wp_mcp_ai_unsloth_models' )` (handle both the cached shape `array('models'=>[['id'=>...]],'fetched_at'=>...)` and a plain array of ids defensively); for each id add a definition:
      ```php
      $models[ $id ] = array(
          'label'          => sprintf( __( '[Unsloth] %s', 'nvoos-embedded' ), $id ),
          'slug'           => $id,
          'size_mb'        => 0,
          'context_window' => 0,
          'recommended'    => ( $id === $configured_model ),
          'loaded'         => (bool) $loaded_flag,
          'type'           => 'llm',
      );
      ```
    - **No blocking network** in the default path. Optional filter `apply_filters( 'nvoos_embedded_unsloth_live_model_refresh', false )` (default false) may allow a short-timeout refresh if an operator opts in — if added, document it and test that default false makes zero HTTP calls.
  - `get_health_status()`:
    - Evaluate requirements; compose `status` (`good` when all required ok and last connectivity ok or unknown; `recommended` when reachable but not configured? Use: missing endpoint/key → `critical` or `recommended` consistent with other backends — inspect `NV_oOS_Embedded_Server_Backend::get_health_status()` shape and mirror statuses); `label` `__( 'Unsloth Local API Backend', 'nvoos-embedded' )`; `description`; `actions` (link to Providers → Unsloth: `admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=unsloth' )`; guidance text for `--disable-tools`); `test` array with `label`, `status`, `badge` (`label`, `color`), `description` (HTML escaped), `test => 'nvoos_embedded_unsloth'`.
    - Read `get_transient( 'wp_mcp_ai_unsloth_connectivity' )`; if `ok === false`, show warning + last checked time + error code hint (no secrets); if absent, say "Run Test Connection to verify reachability." Never perform HTTP inside `get_health_status()`.

**Tests (`addons/embedded/tests/php/test-embedded-unsloth-backend.php`):**
- Slug/label/description non-empty, slug `unsloth`.
- `is_available()` matrix: class missing (skip if can't simulate; guard with `class_exists` check assertion), endpoint missing → false, key missing → false, endpoint+key → true; assert zero HTTP requests made (`pre_http_request` spy).
- `get_requirements()` shape: each entry has `label` (string), `status` (bool), `note` (string); statuses reflect config; no key value in notes.
- `get_available_models()`: with cache transient + configured model + default → contains all, configured marked `recommended`, each entry has `type => 'llm'`; uncached → contains configured + `default` only and zero HTTP calls; defensive with malformed cache.
- `create_chat_completion()` delegates: stub `WP_MCP_AI_Unsloth_Client` (or use `pre_http_request` mock) returns canonical array; when unavailable returns `WP_Error` with code `embedded_unsloth_unavailable` (simulate by unsetting class? if impossible, test the guard via reflection or a subclass in test).
- `get_health_status()`: has `status`, `label`, `description`, `test` with `test => 'nvoos_embedded_unsloth'`; `critical`/non-good when endpoint/key missing; reflects connectivity transient false; no HTTP call asserted.
- No `shell_exec` usage; assert class source does not call it (optional static grep test).

**Acceptance:** tests green under `vendor/bin/phpunit addons/embedded/tests/php/test-embedded-unsloth-backend.php`; phpcs clean with `nvoos-embedded` text domain.

---

### U4-02 — Registration & registry auto-ordering (0.25–0.5d)

**Files:**
- `addons/embedded/includes/class-nvoos-embedded.php`:
  - `register_default_backends()` (~L228–252): after `server_side`, add guarded registration:
    ```php
    if ( class_exists( 'WP_MCP_AI_Unsloth_Client' ) ) {
        require_once NVOOS_EMBEDDED_PATH . 'includes/embedded/class-nvoos-embedded-unsloth-backend.php';
        $registry->register_llm_backend( new NV_oOS_Embedded_Unsloth_Backend() );
    }
    ```
  - Update class/action docblocks mentioning the backends list.
  - Verify `NVOOS_EMBEDDED_PATH` is defined and how other classes are required (mirror the OCR `require_once` path convention).
- `addons/embedded/includes/embedded/class-nvoos-embedded-backend-registry.php`:
  - `get_active_llm_backend()` (~L161–190):
    - Read `nvoos_embedded_settings['inference_backend']`; **defensive fallback** (open question 3): if unset/`'auto'` and `wp_mcp_ai_settings['embedded_inference_backend']` is a non-empty valid value, use it (so a save bridge ordering issue can never strand the selection) — document that `nvoos_embedded_settings` remains canonical.
    - Explicit selection branch stays as-is (`has_llm_backend( $preferred )` + `is_available()`).
    - Auto mode (D-14): first check `unsloth`: if `has_llm_backend( 'unsloth' )`, backend `is_available()`, **and** `wp_mcp_ai_settings['enable_unsloth']` truthy → return it. Then existing `server_side` → `client_side`. When `enable_unsloth` is off/unconfigured the path is identical to today.
    - Update the method docblock to enumerate `auto`, `unsloth`, `server_side`, `client_side`, and auto order.
  - Update the class docblock / interface docblock references to backends (optional comment only).

**Tests (`addons/embedded/tests/php/test-embedded-unsloth-routing.php`):**
- Registration: on `do_action( 'nvoos_embedded_backends_init' )` (or calling `NV_oOS_Embedded::register_default_backends()`), registry `has_llm_backend( 'unsloth' )` true when base client class exists; `get_all_llm_backends()` includes `client_side`, `server_side`, `unsloth`.
- Explicit `inference_backend = 'unsloth'` + configured endpoint/key → `get_active_llm_backend()->get_slug() === 'unsloth'`; when unavailable → falls through to auto resolution (existing behaviour) — assert.
- Auto ordering: `enable_unsloth` true + Unsloth available + server_side available → `unsloth`; `enable_unsloth` false → `server_side` (if available) else `client_side`; Unsloth unavailable → `server_side`/`client_side`.
- Fallback read: `wp_mcp_ai_settings['embedded_inference_backend'] = 'unsloth'` with empty `nvoos_embedded_settings` → selects Unsloth (if available).
- Existing registry tests (if any) still green.

**Acceptance:** routing tests green; no change when Unsloth disabled.

---

### U4-03 — Shared server-side classifier & REST/shortcode wiring (0.5d)

**Files:**
- `addons/embedded/includes/class-nvoos-embedded.php`:
  - Add `public static function is_server_side_embedded_model( $model )`:
    - Normalise `$model` as a trimmed string; empty → `false`.
    - `if ( class_exists( 'WP_MCP_AI_Embedded_Client' ) && WP_MCP_AI_Embedded_Client::is_server_model_slug( $model ) ) return true;`
    - Unsloth: check registry `has_llm_backend( 'unsloth' )` and backend `is_available()` and that the active backend is `unsloth` (via `get_active_llm_backend()` slug) **or** `enable_unsloth` is on and an Unsloth model id matches:
      - `$configured = wp_mcp_ai_settings['unsloth_model'] ?? ''`; if `$model === $configured` (non-empty) → true;
      - if `'default' === $model` → true;
      - cached ids from `get_transient( 'wp_mcp_ai_unsloth_models' )` (defensive shape) → `in_array( $model, $ids, true )` → true.
    - Do **not** `sanitize_key()` the model; exact comparison.
    - Return `false` otherwise.
  - Update `is_embedded_server_model( $is_server, $model )` (~L365) to return `self::is_server_side_embedded_model( $model )` when the embedded client class exists, else `$is_server`.
- `includes/class-wp-mcp-ai-rest.php` (~L4054–4090):
  - Replace the direct `WP_MCP_AI_Embedded_Client::is_server_model_slug( $model_slug )` guard (~L4067) with the shared filter:
    ```php
    $is_server_model = (bool) apply_filters(
        'wp_mcp_ai_is_embedded_server_model',
        class_exists( 'WP_MCP_AI_Embedded_Client' ) && WP_MCP_AI_Embedded_Client::is_server_model_slug( $model_slug ),
        $model_slug
    );
    ```
    so base-only sites keep the llama.cpp fallback and the embedded addon (when active) classifies Unsloth ids server-side. Ensure no duplicate filter invocation causes issues (idempotent boolean).
  - REST fallback when assistant model is empty (~L4062): when the resolved provider is `embedded` and the effective settings resolve to the `unsloth` backend, use `unsloth_model` (or `'default'`) rather than `embedded_server_model`; otherwise keep current `embedded_server_model` behaviour. Use `WP_MCP_AI_Admin_Settings::get_embedded_provider_effective_settings( $settings )` (extended in U4-04) — implement U4-04's effective-settings extension first or in the same PR.
  - `includes/class-wp-mcp-ai-shortcode.php` (~L1035/1260): no code change needed (already filters `wp_mcp_ai_is_embedded_server_model`); verify via test that Unsloth ids skip WebLLM enqueue (`needs_embedded_provider` false when filter true, `is_embedded_server_model` true path at L1260).
- `includes/admin/class-wp-mcp-ai-provider-diagnostics.php` embedded test branch (~L3288): use effective settings' `backend` so the embedded card/test reports Unsloth backend status (coordinate with U4-04/U4-06).

**Tests (`addons/embedded/tests/php/test-embedded-unsloth-routing.php` plus REST/shortcode tests):**
- `is_embedded_server_model` filter returns true for: configured `unsloth_model` (e.g. `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`), `'default'`, a cached Unsloth model id when Unsloth backend active; false for WebLLM id (`Llama-3.2-1B-Instruct-q4f16_1-MLC`) when client_side active.
- Existing llama.cpp GGUF server slugs still true.
- REST embedded guard: with Unsloth backend active and Unsloth model id, the request is **not** rejected with `wp_mcp_ai_embedded_client_side_only` (test the guard path with a mocked downstream response or assert the guard helper result); with a WebLLM id and client_side active, guard still rejects/behaves as before (preserve existing REST tests).
- REST empty-model fallback: provider `embedded` + Unsloth backend → resolves `unsloth_model`/`default`; provider `embedded` + server_side → resolves `embedded_server_model` as before.
- Shortcode: Unsloth model id + `embedded` provider → `wp_mcp_ai_is_embedded_server_model` filter true → WebLLM scripts not enqueued (`wp_script_is( '…webllm…', 'enqueued' )` false / existing enqueue test helper); WebLLM id → enqueued (existing test remains green).

**Acceptance:** classifier tests green; existing embedded REST/shortcode tests unchanged; no `sanitize_key` on ids.

---

### U4-04 — Effective settings, model service, model config (0.5d)

**Files:**
- `includes/admin/class-wp-mcp-ai-admin-settings.php::get_embedded_provider_effective_settings( $settings = null )` (~L1216):
  - Resolve `$backend_slug = 'auto'`; if `class_exists( 'NV_oOS_Embedded_Backend_Registry' )` and `method_exists( 'NV_oOS_Embedded_Backend_Registry', 'get_instance' )`, get the active backend → slug when available; fallback: read `nvoos_embedded_settings['inference_backend']`; fallback `wp_mcp_ai_settings['embedded_inference_backend']`; default `'auto'`.
  - If the resolved active backend slug is `'unsloth'` (or explicit setting `embedded_inference_backend === 'unsloth'` / `nvoos_embedded_settings['inference_backend'] === 'unsloth'`), set `$model = ! empty( $settings['unsloth_model'] ) ? $settings['unsloth_model'] : 'default';` — otherwise keep existing `embedded_model` logic (including `DEFAULT_EMBEDDED_MODEL`).
  - Return `array( 'enabled' => $enabled, 'model' => $model, 'backend' => $backend_slug )`. `enabled` logic unchanged (Pro active → true; else setting).
  - Ensure `$settings = get_option( self::OPTION_NAME, array() )` merge includes defaults for `unsloth_model` safely (use `isset`).
- `includes/services/class-wp-mcp-ai-model-service.php::get_embedded_models( $settings )` (~L890):
  - After existing WebLLM + `[Server]` loops, when the Unsloth backend is registered/available and (selected or auto-preferred — call the same active-backend logic as effective settings), append:
    ```php
    $unsloth_models = $registry->get_llm_backend( 'unsloth' )->get_available_models();
    foreach ( $unsloth_models as $model_id => $def ) {
        $label = isset( $def['label'] ) ? $def['label'] : $model_id;
        $models[ $model_id ] = sprintf( __( '[Unsloth] %s', 'mcp-ai-wpoos' ), $label );
    }
    ```
    If the backend's label already starts with `[Unsloth]`, avoid double prefix (`strpos` guard). Always ensure the configured `unsloth_model` key exists (even if cache empty) and `'default'` when no explicit configured model? Add both configured and `default` (backend `get_available_models()` already includes them — rely on it, but defensive ensure).
  - Keep all existing keys/labels unchanged so existing tests (`test-embedded-model-service.php` asserting 16 models when default settings) still pass **when Unsloth is not configured/available**; when Unsloth is configured, the count test must be updated or scoped (run and adapt only where Unsloth enabled).
  - `get_models_for_provider()` switch (~L95): add `case 'unsloth': $models = $this->get_unsloth_models( $settings, … );` if `unsloth` is used as a provider name via model-service (check whether `openai`-like providers are handled here; `lm_studio` has a case at L95 → add `unsloth` case calling a new `get_unsloth_models()` helper returning `array( $configured_model => $configured_model )` plus cached ids with `[Unsloth]` labels; if `unsloth` provider model service is only used for model pickers, this makes the provider's model dropdown populated).
  - `get_provider_default_models_by_lane()` (~L1205): add `'unsloth' => array( 'stable' => 'default' )` mirroring `lm_studio`.
- `includes/class-wp-mcp-ai-model-config.php::get_available_providers()`: verify the `embedded` block (~L525) works with the new effective settings `model` when Unsloth active (it checks `enabled` + `model` non-empty); no change needed if effective settings returns Unsloth model; add a test.
- `includes/admin/class-wp-mcp-ai-provider-diagnostics.php`: embedded card reads `$embedded_settings['backend']` (default `'auto'`) and shows backend label/status; if Unsloth active show endpoint/model/key-present + Test Connection path (U4-06 details).

**Tests:**
- Extend `addons/embedded/tests/php/test-embedded-model-service.php` (or new `test-embedded-unsloth-routing.php`):
  - `get_embedded_provider_effective_settings()` returns `backend` key; with Unsloth selected returns `model` from `unsloth_model` (or `default` when blank); with server_side/client_side returns existing `embedded_model` (existing tests pass).
  - `get_embedded_models()` includes `[Unsloth] …` entries when Unsloth active; includes configured model + `default`; excludes when Unsloth not configured (count unchanged for default settings).
  - `validate_model_for_provider( 'unsloth/Qwen…', 'embedded' )` returns true / not a `WP_Error` when Unsloth model is in the list.
  - `get_available_providers()` lists `embedded` when Unsloth is active with `unsloth_model`/`default` (Pro active).
  - `get_models_for_provider( 'unsloth' )` returns configured + cached models if `get_unsloth_models()` added.
- Run existing `test-embedded-model-service.php` and update only tests that assume exact model counts under Unsloth-enabled settings.

**Acceptance:** tests green; existing default-settings model count unchanged.

---

### U4-05 — Pro Providers Embedded subtab: backend select, status card, persistence (0.5d)

**Files:** `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php`
- `get_fields()` (~L112–152) — add before/around embedded fields:
  - `embedded_inference_backend` — `select`, label "Inference Backend", description "Choose which local backend the Embedded LLM provider uses. Auto prefers Unsloth when enabled and configured, then server-side llama.cpp, then client-side WebLLM. Unsloth is configured under Providers → Unsloth (Local AI).", options: `auto` ("Auto (recommended)"), `unsloth` ("Unsloth Local API (requires Unsloth server + API key)"), `server_side` ("Server-side llama.cpp (VPS/dedicated)"), `client_side` ("Client-side WebLLM (browser)"). default `auto`.
  - `embedded_unsloth_status` — `type => 'custom'`, `label` "Unsloth Backend Status", `callback => array( $this, 'render_embedded_unsloth_status' )`. Renderer:
    - Reads `unsloth_endpoint_url`, `unsloth_model`, `WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' )` non-empty (never prints key), `enable_unsloth`, cached connectivity transient (if present: last checked + ok/error summary).
    - Shows configured/not configured rows with escaped values, a status badge, link to `admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=unsloth`, and guidance: "Unsloth endpoint, API key and model are configured in Providers → Unsloth (Local AI); models are managed in the Unsloth app. Live reachability is verified there with Test Connection."
    - If base client class missing → notice "Enable the base plugin Unsloth provider (class not found)".
- Update descriptions of `enable_embedded` and `embedded_model` to mention: "When the Unsloth backend is selected, the model comes from Providers → Unsloth (Local AI) and `unsloth_model` (or `default`); the dropdown below applies to WebLLM/server-side backends."
- `get_subtab_groups()` (~L156–160): update `fields` to:
  ```php
  array( 'enable_embedded', 'embedded_inference_backend', 'embedded_unsloth_status', 'embedded_model', 'embedded_model_management', 'embedded_server_model', 'server_model_management' )
  ```
  (7 fields; exact order is the contract asserted by `test-embedded-provider-subtab-integration.php`.)
- **Persistence (open question 3 — pick clean path):** implement a save bridge so `embedded_inference_backend` is mirrored into `nvoos_embedded_settings['inference_backend']`:
  - Where does the Pro section save? Inspect `WP_MCP_AI_Section_Pro_Providers` (extends `WP_MCP_AI_Section_Base`; likely `sanitize()`/`WP_MCP_AI_Settings_Registry` save). Hook the section's sanitize/save callback (or `update_option_wp_mcp_ai_settings` / `wp_mcp_ai_settings_saved` if present) to:
    - validate value against `array( 'auto', 'unsloth', 'server_side', 'client_side' )` (fallback `auto`);
    - read `nvoos_embedded_settings` (defaults merged via `NV_oOS_Embedded::get_default_settings()`), set `inference_backend`, `update_option( 'nvoos_embedded_settings', $settings )` (keep autoload as existing);
    - never touch other embedded settings.
  - Add the read-side defensive fallback in the registry (U4-02) so both sources agree even if a save path is bypassed. Document in `addons/embedded/includes/embedded/README.md` (U5-02) that `nvoos_embedded_settings['inference_backend']` is canonical and the Pro field mirrors it.
- `sanitize`/`get_subtab_groups` in base `WP_MCP_AI_Section_Providers`: the Pro section's fields are delegated via `add_subtab_group`/section registration — verify how the base Providers section renders delegated `embedded` subtab fields from Pro (it tests `get_subtab_groups()` in base `WP_MCP_AI_Section_Providers` returns embedded fields) and ensure new fields are included in whatever delegation list exists (grep `embedded` in base section around subtab delegation; the base section's `get_subtab_groups()` is overridden/extended by Pro filter — inspect `class-wp-mcp-ai-section-pro-providers.php` for how fields merge into `WP_MCP_AI_Section_Providers::get_subtab_groups()`; if the base test reads base section's `get_subtab_groups()` and expects the 7 fields, the Pro section must be registered and merge into it — verify in U0-03 audit and wire accordingly).

**Tests:**
- Update `addons/embedded/tests/php/test-embedded-provider-subtab-integration.php` expected fields list (5 → 7 fields in the exact order above) and any Pro fields test listing field ids (`get_fields()` assertions later in the file).
- Add to `test-embedded-unsloth-routing.php` (or new `test-embedded-unsloth-settings.php`):
  - Saving `embedded_inference_backend = 'unsloth'` via the section save path updates `nvoos_embedded_settings['inference_backend'] === 'unsloth'`; invalid value falls back to `auto`; other `nvoos_embedded_settings` keys preserved.
  - `render_embedded_unsloth_status()` output: configured vs missing states; never contains the API key value; contains the provider-subtab link.
  - `WP_MCP_AI_Section_Pro_Providers::get_fields()` contains `embedded_inference_backend` (select with 4 options, default `auto`) and `embedded_unsloth_status` (custom callback).

**Acceptance:** subtab integration test updated and green; save bridge verified; status card renders cleanly; no secret output.

---

### U4-06 — Embedded diagnostics card & abilities verification (0.25d)

**Files:**
- `includes/admin/class-wp-mcp-ai-provider-diagnostics.php` embedded card (~L1259–1315) and `test_embedded()` (~L3279):
  - Resolve `$embedded_settings['backend']` (default `'auto'`); display an "Active backend" row with slug + label (from registry if available; fallback slug).
  - When backend is `unsloth`: show endpoint, model (from effective settings), API key status (`configured` / `missing` — never value), connectivity transient summary (last checked, ok/error code), and a note/link to Providers → Unsloth. Keep existing WebLLM/server-side block unchanged for non-Unsloth backends.
  - `test_embedded()` branch: when backend is `unsloth`, either delegate to `test_unsloth()` behaviour (call client `test_connection()` via the same handler path with endpoint/key resolved) or report that Unsloth is tested via its own card; implement the delegation so the embedded Test button works with no duplicate HTTP code (reuse a shared static helper `run_unsloth_connection_test( $settings )` if useful).
- `addons/embedded/includes/abilities/class-nvoos-embedded-abilities.php` — confirm `nvoos-embedded/get-llm-backends` and `get-model-list` handle the backend without code change (audit from U0-03). If `get-model-list` uses `sanitize_key` on `$input['backend']`, `'unsloth'` works (`sanitize_key('unsloth') === 'unsloth'`); model ids are not sanitised there. If the backend selector input validation in `get-llm-backends` restrict slugs, add `unsloth` if a hard-coded allowlist exists.

**Tests:**
- Extend `test-embedded-provider-diagnostics-visibility.php` or new `test-embedded-unsloth-routing.php`:
  - Embedded diagnostics card shows active backend `unsloth` + endpoint/model + key status (configured/missing) with no key value; shows `auto`/`server_side` unchanged when not Unsloth.
  - `test_embedded()` with Unsloth active and mocked `/v1/models` 200 → success payload; 401 → guidance.
- `addons/embedded/tests/php/test-embedded-abilities-unsloth.php`:
  - `nvoos-embedded/get-llm-backends` result includes `unsloth` (slug, label, available, active true when selected).
  - `nvoos-embedded/get-model-list` includes Unsloth models keyed with `backend => 'unsloth'`, `slug` exact id (slashes/colons preserved), `type => 'llm'`; filtering `backend => 'unsloth'` returns only Unsloth models; filtering `type => 'llm'` includes them.

**Acceptance:** abilities tests green; diagnostics card reflects backend; existing diagnostics tests green.

---

### U4-07 — Embedded regression run & docs cross-check (0.25d)

**Files:** none (verification task; fixes go into the owning task's PR).
- Run all existing embedded tests by explicit path: `test-embedded-provider-subtab-integration.php`, `test-embedded-provider-dropdown.php`, `test-embedded-provider-pro-loading.php`, `test-embedded-model-service.php`, `test-embedded-model-slug-sanitization.php`, `test-embedded-provider-diagnostics-visibility.php`, plus the three new Unsloth test files.
- Run `composer run lint` on `addons/embedded/` and `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php` (Pro standard if applicable), `composer run lint:compat`.
- Verify no Pro-only classes are referenced unguarded in `addons/embedded/` (no `WP_MCP_AI_Section_Pro_Providers` references there); verify base plugin does not require embedded addon classes without `class_exists`/`defined` guards.

**Tests:** the full embedded list above.

**Acceptance:** all embedded tests green; PR body lists commands + results; any skipped tests explained (e.g. Pro not active).

**Phase 4 gate:** all embedded tests above + WordPress `tests/test-unsloth-model-config.php` + `tests/test-unsloth-settings.php`; phpcs/compat clean; manual/automated check that selecting `inference_backend=unsloth` routes `embedded` provider chat through `WP_MCP_AI_Unsloth_Client` (mocked), abilities/Site Health list Unsloth, and REST/shortcode treat Unsloth ids as server-side.

---

## 8. Phase 5 — Docs, validation & manual smoke matrix

**Effort:** 1.5–2.25 dev-days · **Branch:** `feat/unsloth-p5-docs-validation`

### U5-01 — Provider documentation set (0.5d)

**Files (new):**
- `docs/features/ai-providers/unsloth/README.md` — overview; why Unsloth (Dynamic GGUFs, Studio/Desktop/`unsloth run`, OpenAI-compatible API, tools/vision); supported vs deferred endpoints table (from proposal §3.1); quickstart summary; privacy/security notes (local-first conditional; API key custody; `--disable-tools`); licence note (HTTP-only integration, no bundled binaries, Apache 2.0 vs AGPLv3 split).
- `docs/features/ai-providers/unsloth/unsloth-integration.md` — setup for Unsloth Desktop, Unsloth Studio, and `unsloth run`; creating/copying `sk-unsloth-…` in Unsloth → Settings → API; settings walkthrough (`enable_unsloth`, `unsloth_endpoint_url` root or `/v1`, `unsloth_api_key`, `unsloth_model` + Fetch Models, `unsloth_thinking_mode`); Test Connection; Docker/WSL `host.docker.internal`; LAN `-H 0.0.0.0` + `wp_mcp_ai_allowed_ai_provider_hosts` snippet; plain-HTTP warning; `--secure` tunnel and `stream: false`; `unsloth run --disable-tools` recommendation; `UNSLOTH_API_KEY` env/constant; Embedded backend selection (single credential source: configure under Providers → Unsloth, then select Unsloth backend under Providers → Embedded LLM).
- `docs/features/ai-providers/unsloth/unsloth-troubleshooting.md` — 401 (revoked/wrong/missing key; create in Settings → API), 404 (port/path; 8888; `/v1/models`), connection refused/DNS/cURL, model still loading / first-load latency, `Lost connection to the model server` (reload model), context length / `finish_reason: length`, 400 tool unsupported (pick tool-capable model), SSE over Cloudflare quick tunnel (`stream: false`), LAN IP blocked by SSRF validator (filter snippet), mixed-content/plain HTTP warning, Docker/WSL localhost mismatch, licence/AGPL note.
- Update `docs/features/ai-providers/README.md` — add Unsloth row/section alongside Ollama/LM Studio/local providers.
- Update any provider reference/quick reference docs where local-provider lists appear (grep `lm_studio` in `docs/features/ai-providers/` and `docs/` provider tables; update only provider-list references, not unrelated provider docs).
- Verify all new docs use the repo's docs/front-matter conventions (`composer run docs:check-file`).

**Acceptance:** docs added; links valid; `docs:check-file` clean.

---

### U5-02 — Embedded docs, folder READMEs & proposal index (0.25–0.5d)

**Files:**
- `addons/embedded/README.md` — backend table add `unsloth` row (external local server; requires running Unsloth + API key; no `shell_exec`; no WordPress-hosted model files; delegates to `WP_MCP_AI_Unsloth_Client`; configured under Providers → Unsloth (Local AI)).
- `addons/embedded/includes/embedded/README.md` — public surface: add `NV_oOS_Embedded_Unsloth_Backend`; note `get_active_llm_backend()` auto ordering and canonical `nvoos_embedded_settings['inference_backend']`; note `NV_oOS_Embedded::is_server_side_embedded_model()` helper; conventions unchanged.
- `addons/embedded/docs/features/ai-providers/embedded/EMBEDDED_LLM_COMPARISON.md` — add Unsloth option: three local options (WebLLM client-side, server-side llama.cpp, Unsloth Local API), comparison table, when to choose each, credential source note.
- `docs/project/proposals/README.md` — **only if the file is clean when this task runs**: add the Proposal 213 index line (proposal + implementation plan links). If the docs-hub changes are still uncommitted, note the deferred index entry in the PR and skip editing the file.
- Cross-reference from embedded docs to the provider docs and vice versa.

**Acceptance:** embedded docs updated; index entry added or explicitly deferred with note.

---

### U5-03 — Static gates & targeted suites (0.25–0.5d)

**Commands:**
- `composer run lint` / `composer run lint:compat` on all changed PHP (base, embedded, Pro, core, adapters).
- `composer run lint:laravel` for `lib/laravel-adapter/` (if the Laravel standard config applies).
- WordPress targeted suites: all `tests/test-unsloth-*.php`, `tests/test-credential-resolver-unsloth.php`, `tests/test-lm-studio-client.php`, `tests/test-ollama-client.php`, `tests/test-provider-client-adapters.php`, plus REST/shortcode tests touched.
- `lib/core`: targeted `UnslothClientTest` + `ProviderRouter`/`CostCalculator`/logprob tests + full core unit suite if fast.
- `lib/laravel-adapter` and `lib/craft-adapter` tests.
- Embedded tests (explicit paths).
- JS: `npm run lint:js`, `npm run lint:ts`, `npm run typecheck`, `npx jest tests/js/admin-settings-unsloth.test.js`; confirm `admin-settings.min.js`/`.map` rebuilt (git diff check).
- Repo quality scripts: `composer run quality:endpoint-wiring`, `composer run docs:check-folder-readmes`, `composer run docs:check-file`, `composer run quality:wporg-compliance`.

**Acceptance:** every gate green; record commands + summaries in PR. Any skipped/unavailable environment (e.g. Docker WP tests not runnable locally) explicitly called out with what remains for CI.

---

### U5-04 — Manual smoke matrix execution (0.5–0.75d)

Run the matrix from proposal §10.2 (also listed in §11.3 below) against a real Unsloth Desktop/Studio or `unsloth run` on a developer machine (or document which rows could not be run and why). Capture: screenshots of settings (with key masked), Test Connection outputs, model list, chat, stream, tool call, 401 error, stopped-server error, embedded backend selection + `nvoos-embedded/get-llm-backends` output, Site Health entry.

**Acceptance:** checklist completed in PR description; any failing row creates a follow-up task with the error details.

**Phase 5 gate:** all U5-03 commands green; smoke matrix completed or explicitly deferred with reasons; docs reviewed.

---

## 9. Phase 6 — Optional backlog (deferred)

Estimate separately; do not start without owner prioritisation. Each item follows the same loop and adds its own fixtures/tests.

| ID | Item | Notes |
|---|---|---|
| U6-01 | `/v1/chat/count_tokens` + `/v1/props` context detection | Feed budget manager / context-window validation; treat `/v1/props` as optional diagnostics only. |
| U6-02 | `/v1/embeddings` embedding provider | Same auth/base; wire to embedding provider; update onboarding verifier embeddings check then. |
| U6-03 | `/v1/responses` support | Only if the router adopts the Responses API; stateless only (`previous_response_id`/`conversation` unsupported). |
| U6-04 | `/v1/messages` Anthropic bridge | Reuse existing Anthropic client shapes if the router supports `max_tokens`-required dialect. |
| U6-05 | Decision API `/v1/systemone` | Requires enabling in Unsloth Settings → API and a decision model; 404 when disabled. |
| U6-06 | Media endpoints (images/audio/video) | Separate provider capabilities; out of scope for chat provider. |
| U6-07 | Shared local OpenAI-compatible trait extraction | Extract tool-message filtering, SSE parsing, schema sanitisation shared with LM Studio/Ollama; protected by both providers' tests (D-6 follow-up). |
| U6-08 | Onboarding wizard v1/v2 first-class Unsloth step | Wizard provider chooser + probe integration (D-11 deferred). |
| U6-09 | Deep research local provider detection | `includes/tools/class-wp-mcp-ai-tool-deep-research.php` local provider block. |
| U6-10 | Model metadata / tool capability pre-flight | If Unsloth `/v1/models` or `/v1/props` exposes tool-capability metadata, surface hints in model picker; keep runtime 400 handling. |
| U6-11 | Overview status card row | Optional dashboard overview badge for Unsloth if layout trivially extends. |

---

## 10. Cross-cutting workstreams

### 10.1 Security & privacy

- **Secret handling:** `unsloth_api_key` sensitive field; masked render; AJAX `has_key` boolean; no key in logs/errors/URLs; `UNSLOTH_API_KEY` env/constant resolution; Unsloth hashes keys and supports revocation/expiry — docs describe creating/revoking.
- **Host code execution:** `enable_tools: false` invariant + no `enabled_tools`/`session_id`; filter override documented as advanced/unsafe; settings help + docs + Site Health actions recommend `unsloth run … --disable-tools` on any network-reachable instance; note `unsloth run` defaults tools **on** even on `0.0.0.0`.
- **SSRF:** every outbound URL validated with `wp_mcp_ai_validate_ai_provider_url()` (AJAX handlers, diagnostics test, client requests should call the validator before `wp_remote_*`/cURL — check LM Studio client does this and mirror). Loopback (`localhost`, `127.0.0.1`, `host.docker.internal`) allowed; cloud metadata blocked; LAN IPs require `wp_mcp_ai_allowed_ai_provider_hosts`; plain-HTTP non-loopback warning in help/docs.
- **AJAX:** nonce `wp-mcp-ai-settings`, `manage_options`, registered in `safe_ajax_handler()` `$action_map`, handlers in both legacy and dashboard hook registrations; no unauthenticated REST routes added.
- **Privacy copy:** local loopback inference keeps prompts on-host; LAN/tunnel modes expose traffic to the network; docs distinguish loopback vs LAN (plain HTTP) vs `--secure` (HTTPS tunnel, `stream: false`) vs `-H 0.0.0.0 --cloudflare` (most exposed). No telemetry claims; Unsloth Desktop FAQ states no telemetry.
- **Licensing:** HTTP-only integration; no Unsloth binaries/assets bundled; document Apache 2.0 vs AGPLv3 split; any future bundling requires explicit AGPL review.

### 10.2 i18n

- Base/Pro strings text domain `mcp-ai-wpoos`; embedded addon strings `nvoos-embedded`. All new strings wrapped in translation functions, with translator comments on placeholders; no concatenated translatable strings; `admin-settings.js` new strings localised through the existing dashboard localization array (add keys there) or rendered from server-side data attributes.

### 10.3 Performance

- Model list cached in transient `wp_mcp_ai_unsloth_models` (5 min default, filterable); `is_available()` no network; `get_health_status()` no network; `get_available_models()` no network by default; connection tests use `ensure_execution_time( $timeout + 10 )`; no unbounded loops; SSE real-time path only when callback + cURL + filter; `redirection` handled deliberately; no duplicate HTTP requests when streaming (cURL path bypasses `wp_remote_post` like LM Studio).

### 10.4 Compatibility

- PHP 8.1–8.4 (`composer run lint:compat`), WordPress 6.0+ (base plugin), PHPUnit 11.5 config; embedded addon loaded only when Pro/base conditions are met; `class_exists`/`method_exists` guards around optional classes; no new Composer/npm dependencies; no schema change; base-only sites keep working (`unsloth` provider works without Pro; embedded integration requires the embedded addon/Pro as today).

### 10.5 Observability & diagnostics

- Logger event types `unsloth_request`, `unsloth_response`, `unsloth_completion_request`, `unsloth_completion_response` added to allowlists if the client emits them (log metadata only — never prompt bodies or keys beyond existing patterns).
- Connectivity transient `wp_mcp_ai_unsloth_connectivity` (`ok`, `checked_at`, `model_count`, `loaded`, `error_code`) written by `test_connection()` and AJAX test/fetch; consumed by embedded `get_health_status()` and diagnostics card.
- Model cache transient `wp_mcp_ai_unsloth_models` (`models`, `fetched_at`) refreshed by `list_models()`, `test_connection()`, AJAX fetch, diagnostics test; consumed by embedded backend `get_available_models()` and classifier.

---

## 11. Test strategy, CI and gates

### 11.1 Automated test inventory

**WordPress (new files under `tests/`):**
- `test-unsloth-client.php` — URL matrix, model resolution, auth headers, resolver fallback, `set_api_key`, timeouts, `test_connection` (200/401/403/404/408/504/500/lost-connection/malformed/transport/empty-key-no-http), `list_models` + cache + forced refresh + minimal/malformed fixtures, `create_chat_completion` payload snapshots (minimal/tools/vision/thinking/no-sampling), tool-message pairing/orphan filtering, `enable_tools:false` invariant + filter semantics, error mapping matrix, SSE fixture parsing (content/reasoning/tool calls/`[DONE]`), JSON-not-SSE fallback, realtime cURL filter gate, response normalisation.
- `test-unsloth-provider-client.php` — adapter delegation, stream options, slug, container resolution, CLI map.
- `test-unsloth-router.php` — routing, priority fallback, draft/verification `default` entries.
- `test-unsloth-model-config.php` — availability matrix (disabled/endpoint empty/endpoint set/key missing), label, renderer availability check.
- `test-unsloth-settings.php` — defaults, sensitive fields, sanitisation matrix, thinking enum, save preserves key, connector definitions, section field types/subtab/validation, masked render (no plaintext key).
- `test-unsloth-admin-ajax.php` — nonce/cap, missing endpoint, missing key (no HTTP, actionable error), success (header bearer + timeout ≥30 + models parsed + `has_key` + no key in JSON), 401/404/transport/500 guidance, SSRF allow/deny/filter, `/v1` normalisation, `get_models_for_provider` accepts unsloth.
- `test-credential-resolver-unsloth.php` — env/constant resolution, `has_credentials('unsloth')` false/true, not no-key.
- `test-unsloth-diagnostics.php` — dispatch, card render, error guidance, no secret.
- `test-unsloth-onboarding-probe.php` (or combined) — probe config, bearer header, base normalisation, 401 → `auth_failed`.
- `test-unsloth-security.php` (or sections in client/settings tests) — payload invariants, resolver not no-key, sensitive field list, SSRF validator policy assertions, docs grep optional.
- `test-unsloth-provider-lists.php` (or assertions inside model-config/router tests) — sweep regression assertions.

**Embedded (new files under `addons/embedded/tests/php/`):**
- `test-embedded-unsloth-backend.php` — slug/label/description, `is_available` matrix (no HTTP), requirements shape, models from cache + configured + `default` (no HTTP), delegation + unavailable error, health status shape + test key + connectivity reflection (no HTTP).
- `test-embedded-unsloth-routing.php` — registration on `nvoos_embedded_backends_init`, explicit selection, auto ordering (D-14), defensive `wp_mcp_ai_settings` fallback, `is_embedded_server_model` filter for Unsloth/llama.cpp/WebLLM ids, REST guard/fallback behaviour, shortcode WebLLM enqueue suppression, effective settings (`backend`, model), model service `[Unsloth]` entries + `validate_model_for_provider`, provider availability, Pro subtab save bridge + status card render, embedded diagnostics card.
- `test-embedded-abilities-unsloth.php` — `get-llm-backends` + `get-model-list` include Unsloth, active flag, exact model id preservation, filtering by backend/type.

**Embedded updates:**
- `test-embedded-provider-subtab-integration.php` — expected fields 5 → 7 (+ Pro `get_fields()` assertions if present).
- `test-embedded-model-service.php` — only if default-settings count changes (it should not when Unsloth is not configured); add Unsloth-enabled case in the routing test rather than modifying default count test.
- Check `test-embedded-provider-dropdown.php`, `test-embedded-provider-pro-loading.php`, `test-embedded-provider-diagnostics-visibility.php` remain green; add Unsloth-active cases where apposite.

**Core (new/updates under `lib/core/tests/`):**
- `tests/Unit/Infrastructure/Provider/UnslothClientTest.php` — slug, missing key for chat/stream/connectivity/listModels, base URL normalisation, payload `enable_tools:false`/no server-tool keys, auth header, SSE stream, listModels auth/parse, error mapping.
- Updates: `ProviderRouterTest` (aliases), `CostCalculatorTest` (zero cost), logprob extractor test, any `RemainingProviderClientsTest`/`ServiceProviderTest` list snapshots.

**Laravel/Craft:**
- `lib/laravel-adapter/tests/SettingsStoreTest.php` — URL map, key resolution (not bypassed), missing key behaviour.
- `lib/laravel-adapter/tests/ProviderRegistrarTest.php` (or ServiceProvider test) — `unsloth` registered with `UnslothClient`.
- `lib/craft-adapter/tests/` — URL map + key resolution tests.

**JS:**
- `tests/js/admin-settings-unsloth.test.js` — button POST payloads (action, endpoint, optional key), result rendering, model list population/selection, no key echoed.

**Fixtures:** `tests/fixtures/unsloth/*.json` + `stream.sse` (U0-01).

### 11.2 Constructing HTTP mocks (PHPUnit, WordPress)

```php
$captured = array();
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$captured, $fixture ) {
    $captured[] = array( 'url' => $url, 'args' => $args );
    if ( false !== strpos( $url, '169.254.169.254' ) ) {
        return new WP_Error( 'http_request_failed', 'Blocked by test' );
    }
    return array(
        'headers'  => array( 'content-type' => 'application/json' ),
        'body'     => $fixture,
        'response' => array( 'code' => 200, 'message' => 'OK' ),
        'cookies'  => array(),
        'filename' => null,
    );
}, 10, 3 );
// ... run client ...
remove_filter( 'pre_http_request', $callback ); // or use a helper/try-finally
```

- Always remove filters in `tearDown()`; reset `WP_MCP_AI_Credential_Resolver` cache via reflection or re-init if it caches (`self::$key_cache`) — inspect the resolver's cache reset helper in existing tests (e.g. Ollama tests) and follow it.
- For SSE via `pre_http_request`, return `content-type: text/event-stream` and the `stream.sse` body, then exercise `create_chat_completion()` with `stream => true` (the client falls back to `wp_remote_post` body parsing when cURL realtime is disabled/unavailable in the test environment).
- Core tests use the core `HttpClientInterface` fake (see `RemainingProviderClientsTest.php` / `OllamaClientTest.php` for the in-memory fake pattern).

### 11.3 Manual smoke matrix (from proposal §10.2)

| Scenario | Steps | Expected |
|---|---|---|
| Unsloth Desktop on same machine | Install Unsloth Desktop; load a small GGUF; create API key in Settings → API; NV oOS: endpoint `http://127.0.0.1:8888`, paste key, Fetch Models, select id, Test Connection, enable. | Test succeeds; model list populated; chat works; `loaded` flag shown if returned. |
| `unsloth run` CLI | `unsloth run --model unsloth/<repo>:<quant>`; copy printed URL + key into NV oOS. | Chat/stream/tool call succeed with printed port/key. |
| 401 handling | Revoke key or paste wrong key; Test Connection and send chat. | Actionable "create/copy key in Unsloth Settings → API" message; no key echoed/logged. |
| Server stopped | Stop Unsloth; Test Connection and chat. | "Could not reach Unsloth" guidance; no PHP fatal. |
| Model loading / crash | Request while model loads or after closing model tab. | Timeout/server-error guidance; retry works after reload. |
| Streaming | Enable streaming; observe SSE; then over `--secure` Cloudflare tunnel with `stream:false`. | SSE chunks stream locally; over tunnel non-streaming path succeeds (documented). |
| Tools | Assistant with an NV oOS tool vs tool-capable model. | Tool call round trip works; request body has `enable_tools:false`; Unsloth never executes host tools. |
| Vision | Attach image with vision-capable GGUF. | Content parts forwarded; model responds. |
| Embedded backend | Pro active; Providers → Embedded LLM: set backend Unsloth; select Unsloth model; test chat + `nvoos-embedded/get-llm-backends` + `get-model-list` + Site Health. | Active backend `unsloth`; health shows configured; abilities list Unsloth backend/models; REST/shortcode accept Unsloth model ids (no WebLLM enqueue/server-side rejection). |
| Docker/WSL | WordPress in Docker/WSL; Unsloth on Windows host; use `host.docker.internal`/LAN IP. | Documented guidance works; nothing depends on container `localhost`. |
| LAN | Unsloth `-H 0.0.0.0`; endpoint `http://192.168.x.x:8888`; add host to `wp_mcp_ai_allowed_ai_provider_hosts`; Test Connection. | Works when whitelisted; blocked with clear message when filter not set; plain-HTTP warning shown. |

### 11.4 CI notes

- WordPress `phpunit.yml` runs `tests/` + addon suites listed in `phpunit.xml.dist`; new `tests/test-unsloth-*.php` files are picked up automatically. Embedded tests are not picked up — note in PR that embedded tests were run by explicit path and whether CI has an embedded job; if not, follow existing practice (do not add a workflow in this feature without owner approval).
- Core tests run via `lib/core` config/scripts; Laravel/Craft via their own `phpunit.xml`. Ensure CI matrices that invoke these pick up the new tests automatically (new test file in the standard directory).
- JS Jest runs `tests/js/**` via `npm test` (note `pretest` guard exits 0 when Jest is absent; report actual Jest result in PR).

---

## 12. Rollout, migration, versioning & rollback

- **No migration required.** No DB tables/columns/options schema. New settings keys have defaults via `get_default_settings()`; missing keys read as defaults everywhere (`isset` checks). Transients are created lazily and expire (5 min default).
- **Default-off rollout:** `enable_unsloth` defaults `false`. Provider lists only show `unsloth` when enabled + endpoint configured. Embedded auto mode behaves exactly as today unless `enable_unsloth` is on **and** endpoint/key configured **and** Unsloth backend available (D-14); explicit `inference_backend=unsloth` also requires the backend available. No existing site changes behaviour on upgrade.
- **Versioning:** no version bump in this plan's PRs unless the branch's release workflow requires one; follow repo policy (alpha-working). Docs-only changes do not bump.
- **Rollback:**
  - Disable `enable_unsloth` (or remove the endpoint/key) → provider disappears from availability lists; embedded auto falls back to prior order; explicit `inference_backend=unsloth` falls through to auto behaviour because `is_available()` is false.
  - Reverting code PRs is safe: options remain but are unknown to older code (ignored); transients expire; `nvoos_embedded_settings['inference_backend']='unsloth'` on older code: registry's explicit-selection branch checks `has_llm_backend('unsloth')`, which is false on the old code → falls through to auto (`server_side` → `client_side`), so no fatal.
  - No data loss risk: no destructive operations introduced; secrets stored in existing settings option handling (encryption/sensitive field mechanism unchanged).
- **Upgrade notes for docs:** none required beyond feature docs; users opting in follow `unsloth-integration.md`.

---

## 13. Risk register & mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Unsloth Studio/API is Beta and changes; older builds lack the external API | Medium | Medium | Document minimum "recent Unsloth Studio/Desktop" requirement; loose parsing/tolerant fixtures; optional endpoints only as diagnostics; contractual error mapping; Phase 6 feature-detect for extras. |
| Required API key breaks copy-paste Ollama/LM Studio workflows | High | Medium | Actionable 401 guidance everywhere (Test Connection, AJAX, chat error, diagnostics, settings help); placeholder mentions `sk-unsloth-…`; short-circuit on missing key with guidance; docs quickstart; `UNSLOTH_API_KEY`. |
| Unsloth server-side tools execute host code (`unsloth run` defaults on) | Medium | High | `enable_tools: false` invariant in WP + core; never send `enabled_tools`/`session_id`; tests assert; docs/settings/Site Health recommend `--disable-tools` whenever reachable beyond loopback; filter override marked unsafe/advanced. |
| Secrets leaked via AJAX/logs/HTML | Low | High | Sensitive field; password render masked; `has_key` only; non-disclosure assertions in every AJAX/diagnostics test; no logging of headers/body; review checklist. |
| SSRF validator blocks LAN IP / plain HTTP warning ignored | Medium | Medium | Clear error message + exact filter snippet in docs/troubleshooting; field help explains `localhost`/`host.docker.internal`; LAN `-H 0.0.0.0` requires explicit allowlist. |
| SSE fails over Cloudflare quick tunnel (`--secure`) | Medium | Medium | Docs say use `stream: false` over quick tunnel; no auto-retry/duplicate; manual smoke row covers. |
| Embedded misclassifies Unsloth ids as client-side WebLLM → `wp_mcp_ai_embedded_client_side_only` / WebLLM script enqueue | High if unaddressed | High | Shared `is_server_side_embedded_model()` helper used by shortcode filter + REST guard; exact id comparison; tests for Unsloth ids, llama.cpp ids, WebLLM ids. |
| Two configuration paths confuse users / duplicate secrets | Medium | Medium | Single credential source (`unsloth_*`); embedded UI status/link only; docs explain when to use `unsloth` provider vs `embedded` + Unsloth backend. |
| Model list cache stale in embedded model picker | Low | Low | 5-min TTL; Fetch Models/Test Connection refresh transient; configured model + `default` always included; optional live refresh filter (off by default). |
| Pro subtab save bridge writes wrong option / clobbers embedded settings | Medium | Medium | Merge with `NV_oOS_Embedded::get_default_settings()` + existing option; validate enum; registry fallback read; tests assert other keys preserved; subtab integration test updated. |
| Duplicate client maintenance drift vs LM Studio | Medium | Low | Focused client (D-6); fixtures freeze behaviour; Phase 6 shared-trait extraction protected by both suites. |
| Model ids with `/` or `:` mangled by sanitisation | Medium | Medium | Free-text model field, `sanitize_text_field`, exact comparisons, tests for `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`. |
| Minified asset drift (`admin-settings.min.js` not rebuilt) | Medium | Medium | U2-07 requires `npm run build:js` + diff check; gate lists artifact. |
| Embedded tests not run by default CI | Medium | Medium | U4-07 explicit path run documented in PR; U0-03 confirms harness; no silent reliance on monolith suite. |
| AGPLv3 contamination | Low | High | HTTP-only; no binaries/assets; docs note; any future bundling requires review. |
| WordPress/Pro code style failures on large edits | Medium | Low | Run targeted `vendor/bin/phpcs` per task; keep edits minimal; reuse LM Studio patterns. |

---

## 14. Timeline & task board

**Assumptions:** one developer/agent working sequentially; effort ranges reflect unknowns in Unsloth Beta fixtures and Pro section save-path discovery. Phases can overlap only where files are disjoint (Phase 3 core work is independent of Phase 2 admin UI; Phase 4 depends on Phase 1 client + Phase 2 effective-settings touchpoints).

| Phase | Tasks | Effort (dev-days) | Exit |
|---|---|---|---|
| 0 | U0-01…U0-03 | 0.75–1.0 | Fixtures + skeletons; decisions recorded; embedded audit notes |
| 1 | U1-01…U1-07 | 2.75–3.25 | Mocked end-to-end chat/stream/tools/vision; provider lists accept `unsloth` |
| 2 | U2-01…U2-07 | 2.5–3.25 | Admin save + Test Connection + Fetch Models + diagnostics + JS green |
| 3 | U3-01…U3-05 | 1.75–2.25 | Core/Laravel/Craft parity; thinking mode; security regression locks |
| 4 | U4-01…U4-07 | 2.75–3.0 | Embedded backend registered, selectable, classified server-side, tests green |
| 5 | U5-01…U5-04 | 1.5–2.25 | Docs complete; all gates green; manual smoke matrix completed |
| **Total (MVP)** | | **12.0–15.0** | Matches proposal estimate **10–15 dev-days** (spread across Phases 0–5) |
| 6 | U6-01…U6-11 | estimate separately | Deferred backlog |

**Suggested PR sequence:** PR1 (Phase 0) → PR2 (U1-01…U1-04 client) → PR3 (U1-05…U1-07 wiring/sweep) → PR4 (U2-01…U2-03 settings/UI) → PR5 (U2-04 AJAX) → PR6 (U2-05…U2-07 diagnostics/probe/JS) → PR7 (U3 core) → PR8 (U3 adapters) → PR9 (U4-01…U4-03 embedded backend/registry/classifier) → PR10 (U4-04…U4-07 effective settings/subtab/diagnostics/tests) → PR11 (Phase 5 docs/validation). Combine adjacent PRs when changes land in the same files to keep each PR reviewable and bisectable.

---

## Appendix A — Task index and effort table

| Task | Title | Effort (dev-days) | Key files (new = ★) |
|---|---|---|---|
| U0-01 | Contract fixtures & test skeletons | 0.5 | ★`tests/fixtures/unsloth/*`, ★skeleton test files |
| U0-02 | Decision lock & naming registry | 0.25 | this plan (Appendix F) |
| U0-03 | Embedded contract audit & harness confirmation | 0.25 | read-only + PR notes |
| U1-01 | Client: settings, URL, auth, model, timeouts | 0.5 | ★`includes/class-wp-mcp-ai-unsloth-client.php`, `tests/test-unsloth-client.php` |
| U1-02 | Connection test, model list, cache transient | 0.5 | `includes/class-wp-mcp-ai-unsloth-client.php` |
| U1-03 | Chat payload builder & safety invariants | 0.5 | `includes/class-wp-mcp-ai-unsloth-client.php` |
| U1-04 | Streaming, normalisation, error mapping | 0.5 | `includes/class-wp-mcp-ai-unsloth-client.php` |
| U1-05 | Provider adapter & container | 0.25 | ★`includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php`, `includes/class-wp-mcp-ai-container.php`, ★`tests/test-unsloth-provider-client.php` |
| U1-06 | Router, model config, CLI, native streaming lists | 0.25–0.5 | `includes/class-wp-mcp-ai-language-model-router.php`, `includes/class-wp-mcp-ai-model-config.php`, `includes/cli/class-wp-mcp-ai-cli-provider-command.php`, `includes/class-wp-mcp-ai-rest.php`, `tests/test-unsloth-router.php`, `tests/test-unsloth-model-config.php` |
| U1-07 | Provider-list & integration sweep | 0.25–0.5 | Appendix B base files; `tests/test-unsloth-provider-lists.php` (or inline) |
| U2-01 | Settings defaults/sensitive/sanitise/priority lists | 0.5 | `includes/admin/class-wp-mcp-ai-admin-settings-base.php`, `includes/admin/class-wp-mcp-ai-admin-settings.php`, `tests/test-unsloth-settings.php` |
| U2-02 | Modern Providers section: Unsloth subtab & fields | 0.5 | `includes/admin/sections/class-wp-mcp-ai-section-providers.php` |
| U2-03 | Legacy settings UI, connectors, renderers | 0.25–0.5 | `includes/admin/class-wp-mcp-ai-admin-settings.php`, `class-wp-mcp-ai-simple-settings-*`, `class-wp-mcp-ai-settings-dashboard.php` |
| U2-04 | AJAX handlers (auth, nonce, SSRF, no key echo) | 0.5 | `includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php`, `tests/test-unsloth-admin-ajax.php` |
| U2-05 | Diagnostics row + `test_unsloth()` | 0.25 | `includes/admin/class-wp-mcp-ai-provider-diagnostics.php`, `tests/test-unsloth-diagnostics.php` |
| U2-06 | Onboarding probe, renderer, team option, filter | 0.25–0.5 | `class-wp-mcp-ai-onboarding-provider-probe.php`, `class-wp-mcp-ai-model-config-renderer.php`, `class-wp-mcp-ai-admin-create-team-button.php`, `class-wp-mcp-ai-custom-filters-applicator.php` |
| U2-07 | Admin JS/TS handlers + rebuild + Jest | 0.25–0.5 | `assets/js/admin-settings.js`, `assets/js/src/admin/settings.ts`, `assets/js/admin-settings.min.js` + `.map`, ★`tests/js/admin-settings-unsloth.test.js` |
| U3-01 | Core `UnslothClient` + tests | 0.5–0.75 | ★`lib/core/src/Infrastructure/Provider/UnslothClient.php`, ★`lib/core/tests/Unit/Infrastructure/Provider/UnslothClientTest.php` (+ optional payload hook in `OpenAiCompatibleClient.php`) |
| U3-02 | Core router alias, cost, logprob, README | 0.25 | `ProviderRouter.php`, `CostCalculator.php`, `OpenAiLogprobExtractor.php`, READMEs |
| U3-03 | Laravel registrar + SettingsStore | 0.5 | `lib/laravel-adapter/src/Provider/ProviderRegistrar.php`, `lib/laravel-adapter/src/Adapter/SettingsStore.php`, tests |
| U3-04 | Craft SettingsStore | 0.25 | `lib/craft-adapter/src/Adapter/SettingsStore.php`, tests |
| U3-05 | Thinking mode wiring + security regression locks | 0.25–0.5 | client/settings tests, ★`tests/test-unsloth-security.php` |
| U4-01 | Embedded Unsloth backend class | 0.5–0.75 | ★`addons/embedded/includes/embedded/class-nvoos-embedded-unsloth-backend.php`, ★`test-embedded-unsloth-backend.php` |
| U4-02 | Registration + registry auto-ordering | 0.25–0.5 | `addons/embedded/includes/class-nvoos-embedded.php`, `class-nvoos-embedded-backend-registry.php` |
| U4-03 | Shared server-side classifier + REST/shortcode | 0.5 | `addons/embedded/includes/class-nvoos-embedded.php`, `includes/class-wp-mcp-ai-rest.php`, tests |
| U4-04 | Effective settings, model service, model config | 0.5 | `includes/admin/class-wp-mcp-ai-admin-settings.php`, `includes/services/class-wp-mcp-ai-model-service.php`, `includes/class-wp-mcp-ai-model-config.php` |
| U4-05 | Pro Embedded subtab: backend select + status + save bridge | 0.5 | `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php`, `addons/embedded/tests/php/test-embedded-provider-subtab-integration.php` |
| U4-06 | Embedded diagnostics card + abilities verification | 0.25 | `includes/admin/class-wp-mcp-ai-provider-diagnostics.php`, `addons/embedded/tests/php/test-embedded-abilities-unsloth.php` |
| U4-07 | Embedded regression run | 0.25 | verification only |
| U5-01 | Provider docs set | 0.5 | ★`docs/features/ai-providers/unsloth/{README,unsloth-integration,unsloth-troubleshooting}.md`, `docs/features/ai-providers/README.md` |
| U5-02 | Embedded docs + folder READMEs + proposal index | 0.25–0.5 | `addons/embedded/README.md`, `addons/embedded/includes/embedded/README.md`, `EMBEDDED_LLM_COMPARISON.md`, `docs/project/proposals/README.md` (if clean) |
| U5-03 | Static gates & targeted suites | 0.25–0.5 | commands in §1.4 |
| U5-04 | Manual smoke matrix | 0.5–0.75 | PR checklist |
| U6-01…U6-11 | Optional backlog | separate estimate | see §9 |

---

## Appendix B — File impact map

### B.1 New files

**Base plugin:**
- `includes/class-wp-mcp-ai-unsloth-client.php`
- `includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php`

**Core / adapters:**
- `lib/core/src/Infrastructure/Provider/UnslothClient.php`

**Embedded addon:**
- `addons/embedded/includes/embedded/class-nvoos-embedded-unsloth-backend.php`

**Docs:**
- `docs/features/ai-providers/unsloth/README.md`
- `docs/features/ai-providers/unsloth/unsloth-integration.md`
- `docs/features/ai-providers/unsloth/unsloth-troubleshooting.md`

**Tests & fixtures:**
- `tests/fixtures/unsloth/models.json`, `models-minimal.json`, `models-malformed.txt`, `chat.json`, `chat-tools.json`, `chat-vision.json`, `stream.sse`, `error-401.json`, `error-403.json`, `error-404.json`, `error-400.json`, `error-500.json`, `error-lost-connection.json`, `chat-request-minimal.json`, `chat-request-tools.json`, `chat-request-vision.json`
- `tests/test-unsloth-client.php`
- `tests/test-unsloth-provider-client.php`
- `tests/test-unsloth-router.php`
- `tests/test-unsloth-model-config.php`
- `tests/test-unsloth-settings.php`
- `tests/test-unsloth-admin-ajax.php`
- `tests/test-credential-resolver-unsloth.php`
- `tests/test-unsloth-diagnostics.php`
- `tests/test-unsloth-security.php`
- `tests/test-unsloth-onboarding-probe.php` (or fold into diagnostics)
- `tests/test-unsloth-provider-lists.php` (or fold into model-config)
- `lib/core/tests/Unit/Infrastructure/Provider/UnslothClientTest.php`
- `addons/embedded/tests/php/test-embedded-unsloth-backend.php`
- `addons/embedded/tests/php/test-embedded-unsloth-routing.php`
- `addons/embedded/tests/php/test-embedded-abilities-unsloth.php`
- `tests/js/admin-settings-unsloth.test.js`

### B.2 Modified files — base plugin (by phase)

| File | Phase/task | Nature of change |
|---|---|---|
| `includes/class-wp-mcp-ai-container.php` | U1-05 | `client.unsloth`, `provider.unsloth` singletons; provider client wiring if applicable |
| `includes/class-wp-mcp-ai-language-model-router.php` | U1-06 | property, ctor param (appended), `case 'unsloth'`, priority fallbacks, draft/verification `default` maps |
| `includes/class-wp-mcp-ai-model-config.php` | U1-06 | `get_available_providers()` Unsloth availability |
| `includes/cli/class-wp-mcp-ai-cli-provider-command.php` | U1-06 | label + client class map |
| `includes/class-wp-mcp-ai-rest.php` | U1-06, U4-03 | native streaming provider lists (~L5318, ~L5915); embedded guard uses filter + Unsloth fallback (~L4054–4090) |
| `includes/rest/class-wp-mcp-ai-rest-validator.php` | U1-07 | allowed providers (~L766, L768) |
| `includes/assistants/class-wp-mcp-ai-assistant-cpt.php` | U1-07 | allowed lists + label map (~L1782, 4326, 4350) |
| `includes/class-wp-mcp-ai-model-integrity-verifier.php` | U1-07 | `$self_hosted` (~L143) |
| `includes/class-wp-mcp-ai-cost-calculator.php` | U1-07 | zero-cost entry + free list (~L435, L686) |
| `includes/class-wp-mcp-ai-professional-selector-shortcode.php` | U1-07 | allowed list + label (~L433, 443) |
| `includes/teams/class-wp-mcp-ai-team-cpt.php` | U1-07 | label (~L892) |
| `includes/tools/class-wp-mcp-ai-tool-create-assistant.php` | U1-07 | enum + validation (~L192, 545) |
| `includes/tools/class-wp-mcp-ai-tool-add-model-config.php` | U1-07 | enum + validation (~L86, 238) |
| `includes/tools/class-wp-mcp-ai-tool-research-model.php` | U1-07 | enum + validation (~L83, 178) |
| `includes/bridge/class-wp-mcp-ai-wp70-bridge.php` | U1-07 | provider metadata (~L128) |
| `includes/bootstrap/activation.php` | U1-07 | env key map `'unsloth_api_key' => ['UNSLOTH_API_KEY']` (~L325) |
| `includes/admin/class-wp-mcp-ai-settings-dashboard.php` | U2-03 | AJAX hook registrations; provider keys/URL keys (~L55, 693, 738, 1640) |
| `includes/admin/class-wp-mcp-ai-simple-settings-saver.php` | U2-03 | field type map (~L119) |
| `includes/admin/class-wp-mcp-ai-simple-settings-page.php` | U2-03 | provider grouping (~L523) |
| `includes/admin/class-wp-mcp-ai-admin-test-model.php` | U2-03 | provider dropdown |
| `includes/admin/class-wp-mcp-ai-admin-test-team.php` | U2-03 | label (~L193) |
| `includes/admin/class-wp-mcp-ai-onboarding-pricing.php` | U2-03 | free/local pricing row (~L118) |
| `includes/admin/sections/class-wp-mcp-ai-section-general.php` | U1-07/U2-03 | label + valid providers (~L92, L783) |
| `includes/admin/sections/class-wp-mcp-ai-section-token-manager.php` | U1-07 | provider option (~L1315) |
| `includes/admin/sections/class-wp-mcp-ai-section-overview.php` | optional U6-11 | status row (~L279–309) |
| `includes/class-wp-mcp-ai-tool-token-limits.php` | U1-07 | label (~L615) |
| `includes/services/class-wp-mcp-ai-token-usage-service.php` | U1-07 | label (~L415) |
| `includes/class-wp-mcp-ai-model-rate-limits-cct.php` | U1-07 | provider entry (~L550) |
| `includes/cli/class-wp-mcp-ai-cli-chat-command.php` | U1-07 | native streaming provider list (~L215) |
| `includes/elementor/class-wp-mcp-ai-elementor-professional-selector-widget.php` | U1-07 | allowed list + label (~L328, 338) |
| `includes/rest/class-wp-mcp-ai-rest-mcp-controller.php` | U1-07 | provider enum (~L250) |
| `includes/class-wp-mcp-ai-tool-response-adapter.php` | U1-07 | provider adapter map (~L180) |
| `includes/tools/class-wp-mcp-ai-tool-get-environment-status.php` | U1-07 | model/endpoint/label maps (~L220, 328, 340) |
| `includes/class-wp-mcp-ai-logger.php` | U1-07 | event allowlists (~L320–323, L1578–1581) |
| `includes/admin/class-wp-mcp-ai-admin-settings-base.php` | U2-01 (and priority list parts U1-07) | defaults, sensitive fields, priority lists (~L391, L471) |
| `includes/admin/class-wp-mcp-ai-admin-settings.php` | U2-01, U2-03, U4-04 | sanitize settings (~L2585), allowed lists (~L2616, 5143), availability (~L1196), connector defs (~L287), sections (~L1770, 3180), renderers (~L4169), AJAX hooks (~L142), labels (~L5163), `get_embedded_provider_effective_settings()` (~L1216) |
| `includes/admin/sections/class-wp-mcp-ai-section-providers.php` | U2-02 | fields (~L1066+), subtab group (~L1725), labels (~L2022), provider list (~L316), valid providers (~L2115), URL validation (~L2156), description (~L64) |
| `includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php` | U2-04 | `$action_map` (~L65), `handle_test_unsloth_connection()`, `handle_fetch_unsloth_models()`, `handle_get_models_for_provider()` allowlist (~L4687) |
| `includes/admin/class-wp-mcp-ai-provider-diagnostics.php` | U2-05, U4-06 | Unsloth card + `test_unsloth()`; embedded card active backend/Unsloth status + `test_embedded()` (~L437+, L1260, L1870, L2363, L3279) |
| `includes/admin/class-wp-mcp-ai-model-config-renderer.php` | U2-06 | local provider check (~L679), availability map (~L825), badge CSS (~L144) |
| `includes/admin/class-wp-mcp-ai-onboarding-provider-probe.php` | U2-06 | `unsloth` config entry (~L165); base normalisation in `probe_openai_compatible` if needed (bearer header verified present at L231–236) |
| `includes/admin/class-wp-mcp-ai-admin-create-team-button.php` | U2-06 | option (~L188) |
| `includes/admin/class-wp-mcp-ai-custom-filters-applicator.php` | U2-06 | default endpoint filter (`~L53, L186`) |
| `assets/js/admin-settings.js` | U2-07 | `initUnslothHandlers()` (~L195, init ~L994) |
| `assets/js/src/admin/settings.ts` | U2-07 | `initUnslothHandlers()` (~L160, init ~L319) |
| `assets/js/admin-settings.min.js`, `assets/js/admin-settings.min.js.map` | U2-07 | rebuilt via `npm run build:js` |
| `includes/services/class-wp-mcp-ai-model-service.php` | U1-07/U4-04 | switch (~L95), `get_unsloth_models()` (new, near `get_lm_studio_models()` ~L639), `get_embedded_models()` (~L890–950), `get_provider_default_models_by_lane()` (~L1205), capability block (~L1205) |

### B.3 Modified files — Embedded addon & Pro

| File | Phase/task | Nature of change |
|---|---|---|
| `addons/embedded/includes/class-nvoos-embedded.php` | U4-02, U4-03 | `register_default_backends()` guarded Unsloth registration (~L228–252); new `is_server_side_embedded_model()`; `is_embedded_server_model()` delegates (~L365) |
| `addons/embedded/includes/embedded/class-nvoos-embedded-backend-registry.php` | U4-02 | `get_active_llm_backend()` auto ordering + defensive settings fallback + docblock (~L161–190) |
| `addons/embedded/includes/embedded/README.md` | U5-02 | public surface + conventions |
| `addons/embedded/README.md` | U5-02 | backend table row |
| `addons/embedded/docs/features/ai-providers/embedded/EMBEDDED_LLM_COMPARISON.md` | U5-02 | three-option comparison |
| `addons/embedded/tests/php/test-embedded-provider-subtab-integration.php` | U4-05 | expected fields 5 → 7 |
| `addons/pro/includes/admin/sections/class-wp-mcp-ai-section-pro-providers.php` | U4-05 | `embedded_inference_backend`, `embedded_unsloth_status` fields + renderer + descriptions + subtab fields (7) + save bridge |
| `includes/class-wp-mcp-ai-shortcode.php` | — (verify only) | no code change required; used by classifier tests |

### B.4 Modified files — core & adapters

| File | Phase/task | Nature of change |
|---|---|---|
| `lib/core/src/Infrastructure/Provider/OpenAiCompatibleClient.php` | U3-01 (optional) | only if adding a protected payload hook (default no-op); otherwise untouched |
| `lib/core/src/Application/Provider/ProviderRouter.php` | U3-02 | `normalizeSlug()` aliases (~L887–895) |
| `lib/core/src/Infrastructure/Cost/CostCalculator.php` | U3-02 | `'unsloth'` zero-cost entry (~L89) |
| `lib/core/src/Application/Provider/Confidence/OpenAiLogprobExtractor.php` | U3-02 | `'unsloth'` supported slug (~L43) |
| `lib/core/src/Infrastructure/Provider/README.md` (and `lib/core/src/Infrastructure/README.md` if listed) | U3-02 | provider table row |
| `lib/laravel-adapter/src/Provider/ProviderRegistrar.php` | U3-03 | register `UnslothClient` (~L30, L69) |
| `lib/laravel-adapter/src/Adapter/SettingsStore.php` | U3-03 | `$urlMap['unsloth']` (~L312–318); leave `getApiKey()` bypass untouched (~L262) |
| `lib/craft-adapter/src/Adapter/SettingsStore.php` | U3-04 | `$urlMap['unsloth']` (~L196); leave `getApiKey()` bypass untouched (~L159) |
| `lib/core/tests/...` existing tests | U3-01/U3-02 | only tests that snapshot provider lists / slug normalisation |
| `lib/laravel-adapter/tests/...`, `lib/craft-adapter/tests/...` | U3-03/U3-04 | URL map / registrar / key resolution tests |

### B.5 Docs & indexes

| File | Phase/task |
|---|---|
| `docs/features/ai-providers/README.md` | U5-01 |
| `docs/features/ai-providers/unsloth/README.md`, `unsloth-integration.md`, `unsloth-troubleshooting.md` | U5-01 (new) |
| `addons/embedded/README.md`, `addons/embedded/includes/embedded/README.md`, `addons/embedded/docs/features/ai-providers/embedded/EMBEDDED_LLM_COMPARISON.md` | U5-02 |
| `docs/project/proposals/README.md` | U5-02 — only when the file is clean (currently dirty with unrelated docs-hub work; add index line then or defer with note) |

---

## Appendix C — Settings, filters, actions & transients registry

### C.1 Settings keys (`wp_mcp_ai_settings`, additive)

| Key | Type | Default | Sanitisation | Sensitive |
|---|---|---|---|---|
| `enable_unsloth` | bool/checkbox | `false` | `! empty()` | no |
| `unsloth_endpoint_url` | url string | `''` | `esc_url_raw( trim() )`; runtime `wp_mcp_ai_validate_ai_provider_url()` | no |
| `unsloth_model` | text | `''` | `sanitize_text_field( trim() )` — preserves `/ : . _ -` | no |
| `unsloth_api_key` | password | `''` | sensitive-setting merge (`sanitize_sensitive_setting` / `sanitize_sensitive_setting_value`) | **yes** |
| `unsloth_thinking_mode` | select enum | `auto` | allowlist `auto|on|off` → fallback `auto` | no |
| `embedded_inference_backend` | select enum (Pro Providers field) | `auto` | allowlist `auto|unsloth|server_side|client_side`; mirrored into `nvoos_embedded_settings['inference_backend']` | no |

### C.2 Embedded addon setting (existing option)

| Option | Key | Values | Default | Notes |
|---|---|---|---|---|
| `nvoos_embedded_settings` | `inference_backend` | `auto`, `unsloth`, `server_side`, `client_side` | `auto` | Canonical source for `NV_oOS_Embedded_Backend_Registry::get_active_llm_backend()`. Written by the Pro `embedded_inference_backend` save bridge; defensive read fallback from `wp_mcp_ai_settings['embedded_inference_backend']`. |

### C.3 Transients

| Transient | Shape | TTL | Written by | Read by |
|---|---|---|---|---|
| `wp_mcp_ai_unsloth_models` | `array( 'models' => array<int, array{id:string, loaded:?bool, owned_by:?string}>, 'fetched_at' => int )` (tolerant reader accepts plain id array too) | `apply_filters( 'wp_mcp_ai_unsloth_models_cache_ttl', 5 * MINUTE_IN_SECONDS )` | `WP_MCP_AI_Unsloth_Client::list_models()/test_connection()`, AJAX fetch/test, diagnostics test | `list_models()` cache, AJAX, embedded backend `get_available_models()`, `NV_oOS_Embedded::is_server_side_embedded_model()` |
| `wp_mcp_ai_unsloth_connectivity` | `array( 'ok' => bool, 'checked_at' => int, 'model_count' => int, 'loaded' => array<int,string>, 'error_code' => string )` | `apply_filters( 'wp_mcp_ai_unsloth_connectivity_cache_ttl', 5 * MINUTE_IN_SECONDS )` | `test_connection()`, AJAX test/fetch, diagnostics test | embedded `get_health_status()`, embedded diagnostics card |

### C.4 Filters (new)

| Filter | Default | Args | Purpose |
|---|---|---|---|
| `wp_mcp_ai_unsloth_enable_server_tools` | `false` | `bool $enable, array $options` (if passing args) | Advanced/unsafe only: toggles `enable_tools` in the payload. Never causes `enabled_tools`/`session_id` to be sent. |
| `wp_mcp_ai_unsloth_models_cache_ttl` | `5 * MINUTE_IN_SECONDS` | `int` | Model list transient TTL. |
| `wp_mcp_ai_unsloth_connectivity_cache_ttl` | `5 * MINUTE_IN_SECONDS` | `int` | Connectivity transient TTL. |
| `wp_mcp_ai_unsloth_realtime_stream_enabled` | `function_exists( 'curl_init' )` | `bool` | Enables real-time cURL SSE path when a `stream_callback` is provided. |
| `wp_mcp_ai_default_unsloth_endpoint_url` | `''` | `string` | Placeholder/default filter parity with LM Studio; used by the settings field definition and custom-filters applicator. |
| `nvoos_embedded_unsloth_live_model_refresh` | `false` | `bool` | Optional (if implemented) — allows a short-timeout live `/v1/models` refresh in `get_available_models()`; default off (no blocking network). |

### C.5 Filters reused (existing — no change)

| Filter | Change |
|---|---|
| `wp_mcp_ai_allowed_providers` | Default arrays extended with `'unsloth'`; semantics unchanged. |
| `wp_mcp_ai_allowed_ai_provider_hosts` | No code change; docs/troubleshooting describe adding LAN hosts (e.g. `192.168.1.42`). |
| `wp_mcp_ai_is_embedded_server_model` | Callback now delegates to `NV_oOS_Embedded::is_server_side_embedded_model()`; REST also applies the filter. |
| `wp_mcp_ai_native_streaming_providers` | Default array includes `'unsloth'` (~L5318, ~L5915 in `class-wp-mcp-ai-rest.php` and ~L215 in `class-wp-mcp-ai-cli-chat-command.php`). |

### C.6 Actions / hooks

| Hook | Type | Change |
|---|---|---|
| `wp_ajax_wp_mcp_ai_test_unsloth_connection` | action (new registration) | Registered in `class-wp-mcp-ai-admin-settings.php` and `class-wp-mcp-ai-settings-dashboard.php`; mapped in `safe_ajax_handler()`; handled by `handle_test_unsloth_connection()`. |
| `wp_ajax_wp_mcp_ai_fetch_unsloth_models` | action (new registration) | Same; handled by `handle_fetch_unsloth_models()`. |
| `nvoos_embedded_backends_init` | action (existing) | Unsloth backend registered in `register_default_backends()`. |
| `nvoos_embedded_backends_registered` | action (existing) | No change; third parties can override. |

### C.7 Abilities (existing; no schema change)

| Ability | Change |
|---|---|
| `nvoos-embedded/get-llm-backends` | Lists `unsloth` automatically (verify no slug allowlist). |
| `nvoos-embedded/get-model-list` | Lists Unsloth models keyed by backend `unsloth`; `slug` exact id; `type` `'llm'`. |
| `nvoos-embedded/analyze-image` | Unchanged — browser-only WebLLM vision; Unsloth vision flows through normal chat. |

---

## Appendix D — HTTP / AJAX / method / error contract map

### D.1 `WP_MCP_AI_Unsloth_Client` public/protected method map

| Method | Input | Output | HTTP / side effects |
|---|---|---|---|
| `get_endpoint_url()` | — | string | reads `unsloth_endpoint_url` |
| `set_endpoint_url( $url )` (new helper, instance override for AJAX/tests) | string | void | no persist |
| `get_api_root()` | — | string | normalise; `''` if invalid |
| `get_openai_base()` | — | string | `root . '/v1'`; `''` if invalid |
| `get_model()` | — | string | `unsloth_model` or `''` |
| `resolve_model( $options )` | array | string | option → setting → `'default'` |
| `get_api_key()` | — | string | override → setting → resolver (env/constant) |
| `set_api_key( $key )` | string | void | instance only |
| `build_auth_headers()` | — | array | `Authorization: Bearer …` when key non-empty; `Content-Type`/`Accept` |
| `resolve_timeout( $options, $mode )` | array, string | int | chat ≥120, tests ≥30 |
| `test_connection()` | — | array\|WP_Error | `GET {base}/models` with auth; writes transients |
| `list_models( $force = false )` | bool | array\|WP_Error | cached or `GET {base}/models`; writes models transient |
| `get_cached_model_ids()` | — | array<int,string> | reads models transient only |
| `create_chat_completion( $messages, $options )` | array, array | array\|WP_Error | `POST {base}/chat/completions` (`stream` → SSE/JSON) |
| `build_payload( $messages, $options, $model )` (protected) | — | array | `enable_tools:false`, no `enabled_tools`/`session_id`, optional `enable_thinking` |
| `normalise_messages_for_payload()` / `filter_tool_messages_for_payload()` (protected) | array | array | tool pairing/orphan filter; vision pass-through |
| `handle_sse_streaming_response()` / `do_realtime_curl_stream()` (protected) | — | array\|WP_Error | SSE parse; callback chunks |
| `normalize_response()` (protected) | array, string | array | content, reasoning, tool_calls, usage, finish_reason, model |
| `handle_api_error()` (protected) | int, array, array | WP_Error | status mapping |

### D.2 AJAX action contract

| Action | Hook | Method | Guard | Inputs | Success payload | Error payload |
|---|---|---|---|---|---|---|
| `wp_mcp_ai_test_unsloth_connection` | `wp_ajax_wp_mcp_ai_test_unsloth_connection` | `handle_test_unsloth_connection()` | nonce `wp-mcp-ai-settings`, `manage_options`, SSRF validator, timeout ≥30 + buffer | `endpoint_url` (optional if saved), `api_key` (optional), `model` (optional) | `{ message, models: [ids], model_count, loaded_models: [ids], has_key: true }` | `{ message, code?: 'unauthorized'\|'not_found'\|'transport'\|'timeout'\|'server_error'\|'needs_key', needs_key?: true }` — never the key |
| `wp_mcp_ai_fetch_unsloth_models` | `wp_ajax_wp_mcp_ai_fetch_unsloth_models` | `handle_fetch_unsloth_models()` | same | `endpoint_url`, `api_key` (optional) | `{ models: [ids], loaded_models: [ids], has_key: true }` | same error shape |

### D.3 Error mapping matrix (WordPress client + AJAX + core parity)

| HTTP / failure | WP error code | Guidance (user-facing) | Core mapping (record final code in PR) |
|---|---|---|---|
| 401 / 403 | `wp_mcp_ai_unsloth_unauthorized` | "Unsloth rejected the API key. Create or copy a key in Unsloth → Settings → API (`sk-unsloth-…`), paste it here, and retry. Revoked keys return 401." | unauthorized error (mirror core convention) |
| 404 | `wp_mcp_ai_unsloth_not_found` | "Endpoint returned 404. Check the host/port and path (Unsloth Studio commonly listens on `http://127.0.0.1:8888`); confirm the URL works at `/v1/models`." | not-found / provider error |
| Connection refused / DNS / cURL error | via `WP_MCP_AI_HTTP::prepare_transport_error()` | "Could not reach Unsloth. Is Unsloth running and the model loaded? In Docker/WSL use `host.docker.internal` or the LAN IP." | transport error |
| 408 / 504 / timeout | `wp_mcp_ai_unsloth_timeout` | "Unsloth did not answer in time. The model may still be loading; check Unsloth's console and increase the request timeout." | timeout error |
| 5xx or body contains `Lost connection to the model server` | `wp_mcp_ai_unsloth_server_error` | "Unsloth's model server stopped or crashed. Reload the model in Unsloth and retry." | server error |
| 400 (tools unsupported / model / context) | `wp_mcp_ai_unsloth_bad_request` | server detail (sanitised, truncated) + "check the model supports tool calling / reduce context" | bad request |
| Malformed JSON | `wp_mcp_ai_invalid_response` | "Unsloth returned malformed JSON" (HTTP status included; no body secrets) | invalid response |
| Missing endpoint (client pre-flight) | `wp_mcp_ai_unsloth_not_configured` | "Configure the Unsloth endpoint URL in Settings → NV oOS → Providers → Unsloth (Local AI)." | configuration error |
| Missing key (client/AJAX pre-flight) | `wp_mcp_ai_unsloth_unauthorized` | same 401 guidance | `missing_api_key` (core base) |

### D.4 Payload invariants (asserted in tests)

- Minimal: `model` (resolved), `messages`, `stream` (bool), `enable_tools: false`; no `enabled_tools`, no `session_id`, no `enable_thinking` when `auto`.
- Tools: `tools` normalised array, `tool_choice` when given, paired assistant/tool messages only, orphan `tool` messages dropped; `enable_tools: false` still present.
- Vision: content part arrays (`type: text`, `type: image_url`) preserved byte-for-byte (JSON structure).
- Thinking: `unsloth_thinking_mode=on` → `enable_thinking: true`; `off` → `false`; `auto` → key absent; per-request `options['enable_thinking']` boolean wins when supplied.
- No forced sampling: `temperature`, `top_p`, `top_k`, `min_p`, `repetition_penalty` appear only when provided by options.
- Request URL: `{normalised_root}/v1/models` for discovery/test; `{normalised_root}/v1/chat/completions` for chat; never `…/v1/v1/…`.
- Headers: `Authorization: Bearer <key>` on every request when key present; `Content-Type: application/json` on POST; `Accept: application/json` on GET models; `Accept: text/event-stream` on real-time SSE.

### D.5 Embedded backend contract map

| Method | Behaviour | Network? |
|---|---|---|
| `get_slug()` | `'unsloth'` | no |
| `get_label()` | `Unsloth Local API (Unsloth Studio / llama.cpp)` | no |
| `get_description()` | proposal §7.2 copy | no |
| `is_available()` | `class_exists('WP_MCP_AI_Unsloth_Client')` + endpoint non-empty + key resolves non-empty | **no** |
| `get_requirements()` | `client`, `endpoint`, `api_key` (bool), `model` (optional note) each `label`/`status`/`note` | no |
| `create_chat_completion( $messages, $options )` | delegate to `WP_MCP_AI_Unsloth_Client::create_chat_completion()`; `WP_Error('embedded_unsloth_unavailable')` if class missing; canonical envelope | delegated (chat request only) |
| `get_available_models()` | configured `unsloth_model` + `'default'` + cached `wp_mcp_ai_unsloth_models` ids; defs with `label`, `slug`, `size_mb`, `context_window`, `recommended`, `loaded`, `type => 'llm'` | **no** (default) |
| `get_health_status()` | static requirements + last cached `wp_mcp_ai_unsloth_connectivity`; `test.test => 'nvoos_embedded_unsloth'`; actions link to Providers → Unsloth; `--disable-tools` guidance | **no** |

---

## Appendix E — Data model & migration

- **Database schema:** none. No `dbDelta`, no new tables/columns, no new CPT/taxonomy.
- **Options:** additive keys in `wp_mcp_ai_settings` (C.1); existing `nvoos_embedded_settings['inference_backend']` gains two allowed values (`unsloth`). No migration script required; defaults resolve on read (`get_default_settings()`, `isset` checks in client/effective settings).
- **Autoload:** existing settings option autoload behaviour unchanged; new keys are part of the same option. `nvoos_embedded_settings` autoload behaviour unchanged.
- **Transients:** two expiring transients (C.3), safe to leave or delete; no uninstall entries required for correctness. If the repo's uninstall conventions require deleting plugin-owned transients on uninstall, add `wp_mcp_ai_unsloth_models` and `wp_mcp_ai_unsloth_connectivity` to the existing uninstall cleanup list only if such a list already enumerates provider transients (do not expand scope otherwise).
- **Data lifecycle:** model cache refreshes on Test Connection/Fetch Models/list_models; connectivity summary refreshes on every test; both expire in 5 minutes. No user content stored.
- **Multisite:** settings/transients are per-site as with other providers; no network-wide changes; embedded settings option is per-site.

---

## Appendix F — Decisions assumed from the parent proposal

Recommended defaults from proposal §12 and §14 are **assumed** unless the owner changes them in U0-02. Update the Status column on sign-off.

| ID | Decision | Assumed default | Status |
|---|---|---|---|
| D-1 | Canonical slug and label | `unsloth`; `Unsloth (Local AI)` (provider label `Unsloth (Local)` in model-config/selectors where LM Studio uses `LM Studio (Local)`). | assumed |
| D-2 | Default endpoint placeholder/port | Operator-supplied; placeholder `http://127.0.0.1:8888`; accept root or `/v1`, normalise; no silent default port. | assumed |
| D-3 | API key requirement | Required; not in no-key providers; sensitive setting; `UNSLOTH_API_KEY` env/constant; save allowed before key set; actionable 401; never echoed. | assumed |
| D-4 | Server-side tools | `enable_tools: false` by default; never `enabled_tools`/`session_id`; filter `wp_mcp_ai_unsloth_enable_server_tools` default false (toggles flag only); docs push `--disable-tools`. | assumed |
| D-5 | Model resolution | `options.model` → `unsloth_model` → `'default'`; Fetch Models populates ids. | assumed |
| D-6 | Client implementation | Dedicated `WP_MCP_AI_Unsloth_Client`; no subclass of LM Studio client; shared-trait extraction deferred (Phase 6 U6-07). | assumed |
| D-7 | MVP scope | Chat (stream/non-stream), tools, vision pass-through, models/test; defer Responses/Anthropic/embeddings/token-count/decision/media. | assumed |
| D-8 | Thinking/sampling controls | No sampling hard-coding; `unsloth_thinking_mode` (`auto`/`on`/`off`, default `auto`); pass existing options through. | assumed |
| D-9 | Network/SSRF policy | Reuse `wp_mcp_ai_validate_ai_provider_url()`; `wp_mcp_ai_allowed_ai_provider_hosts` for LAN; plain-HTTP non-loopback warning; allow `localhost`/`127.0.0.1`/`host.docker.internal`. | assumed |
| D-10 | Streaming over tunnels | Document `stream: false` for Cloudflare quick tunnel; no auto-detection; no silent retry/duplication. | assumed |
| D-11 | Onboarding wizard | Out of MVP; settings + diagnostics + probe + create-team option included; wizard v1/v2 step deferred (U6-08). | assumed |
| D-12 | Laravel/Craft parity | Phase 3 core client + registrar + settings URL map + key-required; no no-key bypass. | assumed |
| D-13 | Embedded addon inclusion | Third backend `NV_oOS_Embedded_Unsloth_Backend` (`unsloth`) delegating to `WP_MCP_AI_Unsloth_Client`; single `unsloth_*` settings source; no duplicate endpoint/key fields in embedded settings. | assumed |
| D-14 | Embedded auto ordering | Auto prefers `unsloth` only when `enable_unsloth` on and endpoint/key configured/available → `server_side` → `client_side`; unchanged when Unsloth off; explicit `inference_backend=unsloth` always supported. | assumed |
| D-15 | Embedded model availability | `is_available()` class+endpoint+key (no network); `get_available_models()` cached list + configured + `default` (no blocking network); `get_health_status()` static config + last cached connectivity; Unsloth ids classified server-side via shared helper used by shortcode + REST. | assumed |

### Open questions (proposal §14) — assumed defaults pending sign-off

| # | Question | Assumed default for this plan | Status |
|---|---|---|---|
| 1 | Onboarding wizard inclusion | Defer to Phase 6 (U6-08); no wizard step in MVP. | assumed |
| 2 | Embedded auto ordering | Confirm D-14 (`unsloth` first when enabled + configured); explicit selection always works. | assumed |
| 3 | Embedded settings persistence | Pro field `embedded_inference_backend` save bridge mirrors into `nvoos_embedded_settings['inference_backend']`; registry also reads `wp_mcp_ai_settings['embedded_inference_backend']` as a defensive fallback; `nvoos_embedded_settings` remains canonical. | assumed |
| 4 | Thinking mode UI | Include `unsloth_thinking_mode` select in Phase 2 settings (U2-02/U2-03) and wire in U1-03/U3-05. | assumed |
| 5 | Shared local OpenAI-compatible trait | Defer extraction; keep dedicated clients for MVP; Phase 6 U6-07. | assumed |
| 6 | Direct `llama-server` usage via `unsloth` provider | Docs frame the provider as Unsloth Studio/`unsloth run` (requires bearer key); bare `llama-server` remains LM Studio-provider territory (or requires a placeholder key); document the workaround in troubleshooting only if owner confirms. | assumed |
| 7 | Proposal index entry | Add to `docs/project/proposals/README.md` in U5-02 only if the file is clean; otherwise defer with a PR note. | assumed |
