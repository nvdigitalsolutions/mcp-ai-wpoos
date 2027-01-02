# NV oOS REST API Patterns

> **GSD Context File** — Load this when working on REST API endpoints.
> Last reviewed: January 2, 2027 (v1.2.45 — base controllers stay 37; no new routes; sub-project PCP cleanup only).
> **New in v1.2.45:** base REST controllers stay **37** — `includes/rest/` has no diff and there is no new or changed plugin route in this window. The sub-projects clean up their own REST code: `plugins/nvoos-content-graph` passes table names through `%i` placeholders in `Db`/`Analyzer`/`Builder`/`Exporter`/`RemoteAdmin`/`ResolveExternal` and scopes `phpcs:enable` in `Db.php` (#9247); `plugins/nvoos-forge-bridge` uses `%i` placeholders in the claims/redirects routes and `Brands::links()` and gains a scoped `DynamicHooknameFound` ignore on `REST_Meta::register()` (#9249). The content-graph 3D lens adds the `visual_3d_enabled` setting and the `nvoos_content_graph/enable_3d` filter (not a REST route).
> **New in v1.2.44:** base REST controllers stay **37** (no new `includes/rest/` file). The Pro records REST controller's `register_meta_in_rest()` now registers `sanitize_meta_number()` as the number-typed meta sanitizer instead of the bare `floatval()` internal (WordPress passes four args; PHP 8 raised `ArgumentCountError` on every number-typed write — #9211). The Pro CPT meta schema declares an explicit `items` JSON schema for `_mcp_ai_quiz_questions` and the JetEngine meta helper supplies REST schemas for array/object keys (#9207). No new or changed routes in this window.
> **New in v1.2.43:** base REST controllers stay **37** (no new `includes/rest/` file). The Pro CRM workspace REST controller now returns early from `register_routes()` unless the `Nvoos\Core` workspace classes exist (#9183), and its loader in `addons/pro/includes/tools/crm/init.php` mirrors that guard. The Laravel estate renames `config('oos.machine_tools')` to `deployment_machine_tools` (#9159) — no plugin REST change.
> **New in v1.2.42:** base REST controllers stay **37** (no new `includes/rest/` file). The BOLA fix (#9127) adds an object-level assistant/profession visibility check to `GET /mcp-ai/v1/embedded-client-config` and `GET /mcp-ai/v1/vector-store-preload` in `class-wp-mcp-ai-rest-chat-controller.php` (mirroring `validate_assistant_access()`). The Laravel runtime adds `GET|POST /api/v1/webhooks/whatsapp/{connectionId}` and the messaging send layer (#9149–#9153).
> **New in v1.2.41:** base REST controllers stay **37** (no new `includes/rest/` file). The MCP Gateway Proposal 225 fix updates the gateway's `/mcp` handler (`addons/mcp-gateway/src/routes/mcp.js` — reject a tool name prefixed for an unbound site), not a plugin route. Content Graph 1.0.14 adds shortcode atts (`lens`, `depth_focus`) and `visual_config()` keys in the sub-project, not a REST controller.
> **New in v1.2.40:** base REST controllers stay **37** (no new `includes/rest/` file). The fleet-operator unblock adds two filter seams on the existing REST tool path in `includes/class-wp-mcp-ai-rest.php` — `wp_mcp_ai_default_assistant_for_request` (lets an external-operator credential opt out of the default-assistant fallback so the operator allowlist applies to the full registry) and the `wp_mcp_ai_tool_call_full_registry_when_unscoped` opt-in. The Docs Hub 0.17.2 directory-link fix is addon-side (`nvoos-docs/v1/*`), not a base route; the 0.17.2 `@since 0.17.2` tags are the addon's own version.
> **New in v1.2.39:** base REST controllers stay **37** — the window adds no `includes/rest/` file. Docs Hub 0.17.x and MCP Gateway 0.6.0 add addon-side routes (`nvoos-docs/v1/*`, gateway `/admin/route`) that are not counted in base controllers; the gateway route ladder and breaker are gateway-server behaviour, not a plugin REST change.
> **New in v1.2.38:** base REST controllers stay **37** (no new `includes/rest/` file). The Unsloth provider joins the MCP controller `provider` enum (`includes/rest/class-wp-mcp-ai-rest-mcp-controller.php`) and the validator's `wp_mcp_ai_allowed_providers` fallback list (`includes/rest/class-wp-mcp-ai-rest-validator.php`); connection test and model fetch are **admin-ajax** actions (`wp_mcp_ai_test_unsloth_connection`, `wp_mcp_ai_fetch_unsloth_models`, `wp_mcp_ai_get_models_for_provider`), not REST routes. Docs Hub 0.13.0 adds addon-side REST routes under `nvoos-docs/v1/*` (editor REST included) — not counted in base controllers.
> **New in v1.2.37:** base REST controllers stay **37** (no new `includes/rest/` file). Pro adds `POST /wp-json/mcp-ai-pro/v1/flowhub/order-postback` (`addons/pro/includes/rest/class-wp-mcp-ai-flowhub-order-postback-controller.php`, extends `WP_REST_Controller`): a provider callback with **no cookie/nonce auth**, verified in `permission_callback` by HMAC (`webhook-signature` Standard Webhooks-style `v1,<base64>` over `id.timestamp.body` with a 300 s default tolerance, or `X-Flowhub-Signature` hex/base64) or a shared token (`postback_verification` = `hmac` default, or `token` compared with `hash_equals`), body capped at 65,536 bytes, replay-safe, verifying before pulling order state. ACP durability/projection (#9015/#9016) is storage + cron (`{prefix}mcp_ai_acp_sessions`, hourly `wp_mcp_ai_acp_projection_reconcile`) and WP-CLI (`wp mcp-ai acp reconcile [--limit] [--force] [--dry-run]`) — not a new REST route; the `/wp-json/mcp-ai/v1/acp*` routes are unchanged. MCP Gateway OAuth-reach env (`GATEWAY_OAUTH_USER_SITES`, `GATEWAY_OAUTH_USER_SITE_CLAIM`, `GATEWAY_OAUTH_PUBLIC_SITES`) is gateway-side (Express), not WordPress REST.
> **New in v1.2.36:** base REST controllers stay **37** — the ACP bridge routes live in `includes/acp/transport/class-wp-mcp-ai-acp-transport-http.php`, not a new `includes/rest/` controller. Mounted under `/wp-json/mcp-ai/v1`: `POST /acp` (unary JSON-RPC), `POST /acp/prompt` (SSE `update`/`permission`/`done`/`error`), `POST /acp/permission`, reserved `POST /acp/tool-result` (404) and deprecated `GET /acp/sse` (410). `enable_acp_server` gates mounting (404 when off); PHP 8.2+ and `lib/core` are required; guest tokens are rejected while assistant credentials, Auth0/OAuth bearer, nonce + cookie and Application Passwords are accepted; `acp_require_approval` prompts for policy-`ask` calls and fails closed after 120 s. Laravel parity lives at `/api/v1/acp*` (`throttle:acp`, `scope:estate,assistant`, `EnsureAcpEnabled`); `/.well-known/ai-peer` advertises the bridge version, endpoints and truthful capabilities. The MCP version negotiation now also accepts `2025-11-25` in the plugin's supported lists.
> **New in v1.2.35:** no new route and no controller count change — base REST controllers stay **37**. Two enforcement changes apply to existing routes: guest rate limiting keys on `wp_mcp_ai_get_client_ip()` and honours `rate_limit_by` (`user_id`/`ip`/`both`), trusting forwarding headers only from peers on `wp_mcp_ai_trusted_proxies`; and the chat async stream endpoint keeps its `{session_id}` placeholder because the base URL is escaped before the template is appended. A REST URL that embeds a placeholder must never go through `esc_url_raw()` whole.
> **New in v1.2.34:** the Pro CRM controller gains `/mcp-ai-pro/v1/crm/workspace/{sections,export,snapshot,preview,import}` plus the DND and typed-association surfaces (Laravel: `/api/v1/crm/contacts/{id}/dnd`, `/crm/{type}/{id}/associations`, `/crm/associations`). Every route is gated on `edit_posts` and the CRM toolkit; import refuses without `confirm: true`. Base REST controllers stay **37**.
> **New in v1.2.31:** the Pro CRM REST controller validates its write payloads and sanitises KSES-allowed HTML before persisting (`addons/pro/includes/rest/class-wp-mcp-ai-crm-rest-controller.php`), with a regression test. Base REST controllers stay **37**; the seed guard adds no route.
> **New in v1.2.30 (base REST controllers 36 → 37):** `includes/rest/class-wp-mcp-ai-rest-openai-controller.php` registers `GET /mcp-ai/v1/openai/v1/models` and `POST /mcp-ai/v1/openai/v1/chat/completions`, authenticated through `WP_MCP_AI_REST_Authenticator` with **guest tokens rejected**, every failure — including the permission layer via `rest_pre_dispatch` — mapped to the OpenAI `{error:{…}}` envelope, and `stream=true` served live. The features controller now accepts assistant-credential/bearer auth (`@since 1.2.30`). Booking adds the public `nvoos-booking/v1` routes (`/availability`, `/holds`, `/reservations`, `/reservations/{id}/cancel`), managed sites add `GET /nvoos-forge/v1/availability`, orders gain key-gated `GET /orders/{id}/invoice.pdf|.docx`, and Printful adds `POST /mcp-ai/v1/printful/webhook`.
> **New in v1.2.29:** the `mcp_ai_place` record is now REST-readable — every `_place_*` fact (address and components, coordinates, phone/email/website, socials, rating, price level, hours, amenities, gallery, view/review counts, featured, details, partner URLs and ids, sync state) is registered with `show_in_rest` and a JSON Schema, while the meta stays `edit_posts`-protected, so a headless build authenticates with an Application Password. `orderby=rating|views|reviews|featured` maps to the matching numeric meta key through `rest_mcp_ai_place_query`, and `rest_mcp_ai_place_collection_params` exposes it to clients. The new `mcp_ai_place_location` taxonomy is registered alongside `mcp_ai_place_type`/`mcp_ai_place_tag` with `show_in_rest`. No base controller count change (**36**).
> **Post-window (#8644–#8675):** `WP_MCP_AI_REST_Policy_Gate` runs on `rest_pre_dispatch` (priority 5) for `/mcp-ai/v1/*` writes and `/mcp-ai/v1/mcp` — no authenticated subject → **401** + `WWW-Authenticate: Bearer realm="mcp-ai"`, deny → **403 `wp_mcp_ai_policy_denied`**, approval → **428 `wp_mcp_ai_policy_approval_required`**, missing/invalid profile under fail mode `closed` → **403 `wp_mcp_ai_policy_not_configured`**, build without the policy core → **403 `wp_mcp_ai_policy_core_missing`**. It denies before the handler, never echoes the route/object id, reads the tenant only from the request attribute `wp_mcp_ai_auth_claims`, exempts `/health`, keeps first-party nonce auth, and emits `wp_mcp_ai_policy_decision` for every outcome; off by default (`wp_mcp_ai_enable_claim_policy`). No new routes; base controller count stays **36**.
> **New in v1.2.28:** **a `sanitize_callback` receives three arguments** (`$value`, `$request`, `$param`), so passing an internal one-argument function (`floatval`, `intval`, `absint`) directly raises `ArgumentCountError` on PHP 8 *before* the route runs. Every REST argument and `show_in_rest` meta registration now uses a one-argument closure (Pro NV Cloud + ECA controllers, architectural project meta, federation directory, cost manager, Content Graph mirrors); `tests/test-nv-cloud.php` pins it with `rest_do_request`. NV Cloud admin URLs also come from `WP_MCP_AI_NV_Cloud_Settings_Page::page_url()`, so Stripe return/cancel redirects work under either menu registration. No base controller count change (**36**).
> **New in v1.2.27:** the chat/agentic REST path gains a **time budget**. `wp_mcp_ai_max_agentic_loop_seconds` (0 = unbounded) is read by the loop; when spent, the loop stops **before** another tool round, strips the unexecuted tool calls (no orphaned assistant turn is stored), appends a truncation notice and returns `partial` / `loop_time_exhausted` / `loop_time_budget` / `agentic_iterations`. Scheduled assistant runs derive the budget from their dispatch timeout minus `ASSISTANT_RUN_BUDGET_MARGIN` (150 s) and scope it to `rest_do_request()`, so interactive chat stays unbounded. `raise_time_limit_for_loop()` raises the PHP ceiling to `budget + 60 s` (`wp_mcp_ai_agentic_loop_time_limit_margin`) and **only ever raises**. The Pro schedule schemas expose `max_agentic_iterations` and `context`, and assistant-run schedules with no timeout default to 900 s.
> **New in v1.2.26:** the **Astro Bridge addon** (not the base plugin) gains `POST /nvoos-commerce/v1/forms/submit` (plus the `funiq/v1` alias) — public by design, gated by the `lib/forms-core` ladder: origin allowlist, per-IP rate limit, honeypot + timestamp, optional Turnstile (action `nvoos_astro_form`, hostname pinned), server-side sanitization, idempotency, and a no-JS `302` back to the allowlisted `_redirect`. It stores a private `nvoos_submission` CPT entry (`show_in_rest => false`). **Forwarding headers are honoured only from the configured trusted proxies** — `REMOTE_ADDR` is authoritative, `X-Forwarded-For` is walked right-to-left, and a malformed hop falls back to the peer. A `429` carries `Retry-After` + the IETF `RateLimit` fields, and `Sec-Fetch-Site: cross-site` is rejected. The **Forge Bridge** (standalone) keeps `POST /nvoos-forge/v1/forms/submit` and now shares the same ladder via `forms-core`.
> **New in v1.2.23:** operator writes on `/ops` answer **423** when the **root security key** is required and unproven (`X-Root-Key` header or a 15-minute session grant; every attempt audited; `nvoos:root-key` is the ungated break-glass path) — 423 rather than 403 because the caller is authorised and is being asked for a second credential. **`GET /api/v1/files/{id}`** serves a stored file **inside the current estate** — a foreign id is **absent rather than forbidden** — with `nosniff`, a sandboxing CSP and private caching (Range deliberately out of scope); a private file has no URL. Chat routes answer **429 `budget_exceeded`** (window/spend/limit) or **503 `budget_unverifiable`** when `BudgetGuard` refuses. Machine tokens are default-deny and the tool manifest's annotations veto unattended use. The WordPress REST surface gains no routes in-window.
> **New in v1.2.22:** the console contract closes its last two asymmetries. WordPress serves the **org-team** contract (`mcp-ai/v1/org/teams`, `/{team}`, `/{team}/members`, `/{team}/members/{user}`) — the tenant's *users with roles*, distinct from the agent-team catalogue at `mcp-ai/v1/teams` — so `orgTeams` reports `route` on both runtimes and the live manifest is **41 true / 4 false / `gaps=[]`**. `GET /features` now also emits **`endpoint_urls`**: `WP_MCP_AI_Connected_App_Registry` probes each configured remote product (`wp_mcp_ai_connected_apps` option or filter), refuses private/reserved resolutions, pins the validated address with `CURLOPT_RESOLVE`, caches the answer (failures included), and flips both the `endpoints` key and the matching `features` flag. The Complete Console can then mount a product same-origin through `scripts/serve.mjs`'s `/connected/<key>/*` proxy, which `/features` advertises as `connected_proxy: true`. Connected-app tokens are encrypted at rest and masked on every read. The Laravel runtime adds `GET|POST /api/v1/org/teams` plus the `/ops/models` catalogue and the `/api/v1/diagnostics/overview` `routing_export` block.
> **New in v1.2.21:** the console contract now includes **endpoint availability** — each of the 45 keys reports route-backed vs blank with a reason, nav items whose endpoint is not served are hidden, and a CI guard checks the contract on both runtimes. The Laravel runtime serves `GET|PUT /mcp-apps/{assistant_id}` (top-level response shape; eight-field write whitelist that never writes `token`/`oauth_data`), remote sites (`nvoos_remote_sites`: list, `/types`, create, update, delete, Test), the token manager (`overview`, `revoke`, `delete`, `lift`), `GET /api/v1/skills`, `/api/v1/pro/okf/*`, `POST /api/v1/orchestration/triggers/{id}/fire` and the workflow run history. MCP protocol decisions are shared (`McpHandshakePolicy`, `OAuthDiscoveryCandidates`, `McpRequestEnvelope`) — `server/discover` first with a legacy `initialize` fallback, and no retry on 401/429/timeout/500.
> **New in v1.2.20:** the **toolkit manifest contract** is served at `mcp-ai-pro/v1/toolkit-manifests` on WordPress (index, `/{slug}`, `/settings`, `/dashboard`, `/entities/{entity}`, `/duplicates`, `/import`, `/research`) with the **same envelope as Laravel** — the parity probe found and fixed `settings.slug` and `entities/{entity}.entity`. Every route requires `manage_options`, and `json_extract()` is wrapped in `json_unquote()` because WordPress is always MySQL (the raw value comes back quoted). The console authenticates with `X-CSRF-TOKEN`; the `X-WP-Nonce` shim is gone and a bare `X-WP-Nonce` gets `419`. The Pro OKF REST drawer now delegates link extraction to `WP_MCP_AI_OKF_Reader::concept_links()` instead of a private duplicate.
> **New in v1.2.19:** the plugin's REST surface gains **no** routes, but its public write routes now authorize their target. `POST /mcp-ai/v1/orchestration/triggers/webhook/{id}` fails closed — `503 trigger_not_configured` when no signing secret is set (it previously skipped HMAC entirely) and `401 invalid_signature` on a bad HMAC. The public outbound-booking route rejects non-`publish` links. A new repo-wide gate (`.github/scripts/check-public-write-routes.php`) scans `includes/`, `addons/pro/includes/` and `plugins/` for `__return_true` write routes and fails on unreviewed or stale allowlist entries (10 reviewed routes); the standalone `nvoos-forge-bridge` plugin's own routes (form submit, preview-token verify) moved to 0.3.1 with published-form checks and trusted-proxy rate limiting.
> **New in v1.2.18:** the plugin's own REST surface gains **one** route — `GET|POST /mcp-ai/v1/crm/unsubscribe` (signed, the RFC 8058 `List-Unsubscribe-Post` target, #7513). Everything else in the CRM admissibility layer is tool-surface. Sub-project surfaces in-window: `plugins/nvoos-forge-bridge` adds the form-bridge (`…/forms`) and redirects (`…/redirects`) REST controllers, and `examples/qb-desktop-mcp` is a standalone MCP server (not a WP route).
> **New in v1.2.17:** the plugin's own REST surface gains no routes in-window (the model-catalog refresh touches data + defaults, not routes). Pro REST: `GET /mcp-ai-pro/v1/schedules/fleet-stats` (registered **before** the `(?P<id>...)` routes — registration-order discipline, #7412). Bridge/addon surfaces (sub-project): the five checkout routes + `cart/sync` + `woo-login/{token}` + `globals/theme|shop` + `content/pages|posts` (#7400/#7414/#7428); the gateway 0.3.1 annotation normalization is a `tools/list` payload change, not a route (#7420).
> **New in v1.2.15:** the plugin's own REST surface gains no routes in-window. Sub-project surfaces: the Forge bridge routes (`POST /wp-json/nvoos-forge/v1/rebuild` — signature-verified, constant-time `hash_equals`; the redacted `/health`; single-use 15-minute preview tokens, #7340); the nvoos-astro-mcp contract-write auth split (design writes bearer-or-session, contract writes manager-cookie-only, #7320); the gateway `PUBLIC_SITE_SLUGS` filter on the public `/health` (keyed `/health/full` unchanged, #7347); the bridge product contract's additive `status` draft/publish field + `GET /products?status=` gated by `manage_astro` (#7331).
> **New in v1.2.13:** **Session identity (PR #7257)** — new `GET /mcp-ai/v1/session/me`: the requesting session's identity + capability map without core's `list_users` gate on `users/me?context=edit`; 401 without a valid auth cookie, `no-store` headers; lives on the chat controller (`includes/rest/class-wp-mcp-ai-rest-chat-controller.php`). **Approvals envelope (PR #7239)** — `GET /approvals` previously returned the page length as its total; it now returns the pending-queue depth and accepts an `offset`; the server-side-paged console tables (records, chat channels, approvals, paper store, operations timeline) take `page`/`page_size` and return true `total`/`total_pages`; the remote records proxy forwards `page` and reports totals. **Workflow DSL (PR #7247, Proposal 091 Track A)** — the workflow export/import routes are DSL-aware: `dry_run`, `dsl` string input, `source: native|dify`, `POST /orchestration/workflows/export` by source (workflow | preset), and the validation findings envelope (errors block; warnings don't). **Prompt versions (Track B)** — `GET/POST /mcp-ai/v1/assistants/{id}/prompt-versions[/{v}/restore|promote]` (immutable snapshots, production promotion, 50-version cap). **Annotation store (Track E)** — the new `WP_MCP_AI_REST_Annotation_Controller` (annotations as transcript post meta, decision D5). **Admin gating (PRs #7257/#7259)** — the console endpoint map mirrors the SPA-config capability matrix: admin-gated endpoints resolve to empty strings for non-admin sessions (`can()`/`usePermissions()` in `src/auth/permissions.ts`).
> **New in v1.2.11:** **Console REST bridges on front-end requests (PR #7189)** — four bridges silently degraded outside admin context because their provider classes were only `require_once`d by the admin-gated `admin_sections` module (`/workflow-presets` empty catalogue, workflow-builder node exec 501, ops webhooks `array()`, command-center `success: false`). The `rest_console_bridges` module now eager-requires the workflow-presets registry, workflow-builder page, and webhook status page (dormant constructors), and the command-center controller gains a lazy `load_provider()` seam (the media-cc pattern — its constructor registers live chat/tool tracking hooks, so eager loading would flip activity recording on for all front-end sessions). Missing-provider branches now return 501 `WP_Error`s (never silent-empty envelopes). **Shared-cache opt-in (PR #7197)** — `GET /mcp-ai/v1/features` emits `Cache-Control: public, max-age=60, s-maxage=60`; the new `WP_MCP_AI_REST_Cache_Control` (`includes/rest/class-wp-mcp-ai-rest-cache-control.php`) opts a request out of WP 6.9's authenticated no-cache injection (`rest_send_nocache_headers` defaults to `is_user_logged_in()` and overwrites controller-set headers) **only** when the response explicitly declares `public`/`s-maxage` — default-deny preserved for every other route. **Dashboards disabled map (PR #7193)** — `GET /mcp-ai-pro/v1/dashboards/schema` ships a `disabled` map (label/icon/description + the gating `wp_mcp_ai_settings` flag) via the new `effective_flag_key()` seam shared with `is_dashboard_available()` (vitals BC fallback preserved); the SPA renders a guided empty state. **SSE offload seams (PR #7199)** — **idle-gap** checks at both boundaries (before tool exec, before the in-loop LLM call): `WP_MCP_AI_SSE_Handler::get_max_idle_gap()` reports the longest silence between two writes (proxies reset on every byte), compared against the NV oOS → General Settings → Behavior & Limits "Background Hand-off (seconds)" value (`sse_offload_elapsed_seconds`, default 110 since 1.2.22 — was 75; a margin below Cloudflare's 125 s origin read timeout, so lower it where the proxy resets sooner; `0` = off, filter `wp_mcp_ai_sse_offload_elapsed_seconds`). Revised 1.2.22 — the original compared total turn elapsed and misfired on healthy long turns. `offload_stream_to_job()` then snapshots to the continuation store → queues `TYPE_CHAT_STREAM_CONTINUATION` → emits the `job_offload` SSE event.
> **New in v1.2.10:** **Orphaned cost/analytics controllers registered (PR #7180, Proposal 084 Phase 5b)** — `includes/bootstrap/loader.php` now registers `WP_MCP_AI_REST_Cost_Manager` (`GET /mcp-ai/v1/cost/*`, dashboard summary + cost trend + provider breakdown) and `WP_MCP_AI_REST_Analytics_Manager` (`GET /mcp-ai/v1/analytics/*`, user trends + site-wide anomalies) on `rest_api_init` — both `manage_options`-gated and wrapping the existing service layers; the classes existed but were never booted (the same orphaned-registration class as the 1.2.9 `rest_console_bridges` fix). **Blueprints class gating (PR #7184)** — the `admin_blueprints` module gated the unified blueprints page class behind `context => 'admin'`, so REST routes calling its static catalogue seams fataled on front-end requests; the class now loads unconditionally with only `init()` behind `is_admin()` (reinforces the 1.2.9 lesson: never gate a route-consuming class behind an admin context when the SPA renders on the front end). **Transcript storage envelope (PR #7185)** — `GET /mcp-ai/v1/chat-transcripts` now includes `storage_bytes` (0 in the transcripts-unavailable branch); the standalone app's cross-origin localStorage keys can never exist, so the SPA StatusBar prefers the server figure with a localStorage fallback. **Phase 5c/5d bridges (PR #7180)** — the Unified Blueprints page consumes `GET /mcp-ai-pro/v1/blueprints` (searchable install catalogue); the Agent Command Center overview absorbs into the console Dashboard (`mcp-ai-pro/v1/command-center` fail-soft).
> **New in v1.2.9 (five new `mcp-ai/v1/` routes + the Pro console surface):** **SPA settings (PR #7157)** — `GET/POST /mcp-ai/v1/settings` (SPA-shaped `{ success, data }`, secrets masked as the admin placeholder — never raw; POST whitelists SPA form fields through the admin sanitizers, maps SPA names onto stored keys, clamps `max_tokens`/`temperature`, resets the settings cache; `manage_options`-only on both verbs). **Feature flags (PR #7164, Proposal 084 Phase 0)** — `GET /mcp-ai/v1/features` serves the capability+feature console-nav map (fail-open when absent). **Teams + settings engine (PR #7164)** — `GET /mcp-ai/v1/teams` (list) and `GET /mcp-ai/v1/settings/schema` + `GET/POST /mcp-ai/v1/settings/values` (schema-driven settings with dirty-diff saves + secret masking). **Pro console (PRs #7164/#7166/#7147/#7174/#7176)** — `GET /mcp-ai-pro/v1/ops/overview`, `/sa-tools` (light paginated registry projection), `/records/schema` + `POST /records/{entity}/research`, `/dashboards/schema` + `/dashboards/{id}/data` (toolkit-gated), `/media-cc`, and the schedule picker moved to its own `/schedules/selectable` (the two `GET /schedules` registrations collided — last registrant won); the Proposal 084 bridges boot from a context-free `rest_console_bridges` registry module (never gate a route module behind an `is_admin()` context when the consuming SPA renders on the front end).
> **New in v1.2.8 (no new `mcp-ai/v1/` routes):** the Schedule Anything presets/toolkits surface (PR #7124, Proposal 081) registers **four `mcp-ai-pro/v1` routes** — `GET /toolkits`, `POST /toolkits/{slug}/toggle` (server-side tier entitlements, `403 sa_toolkit_not_entitled`), `GET /presets` + `/presets/{id}`, and idempotent `POST /presets/{id}/install` — as the `rest_schedule_anything` Pro module (`addons/pro/includes/rest/class-wp-mcp-ai-pro-sa-rest-controller.php`); schedule records leave REST through `WP_MCP_AI_Pro_Schedule_Manager::redact_schedule_for_public()`. **OAuth authorize hardening (PR #7133)** — the `oauth/authorize` endpoint now enforces RFC 9700 exact-string redirect-URI matching (no wildcard bypass), registration-time URI validation, a nonce-bound consent page, and unknown-scope rejection; behavior note: browser OAuth connections now show a consent page (one extra click). The SA platform single-site work (#7134) is addon-owned (`/nvoos-saas/v1` + the `wp_mcp_ai_pro_schedule_rest_capability` seam). #7135 is WP-CLI; #7110/#7108–#7112/#7114 are tool/service-level.
> **New in v1.2.7:** **Framed SPA headless credential auth (PR #7085)** — the `document-editor`/`media-studio` REST controllers gain `check_credential_permission()` + `extract_credential_token()`; a validated assistant bearer token maps to its issuing user and passes the capability gate only when that user holds it (a credential can never exceed its owner). **Pro SPA surface resolution (PR #7076)** — `WP_MCP_AI_Pro_SPA_Surfaces_Controller::resolve_surface_url()` now returns an empty string for a shortcode surface with no embed page (omitted instead of a broken home-URL iframe), with idempotent self-provisioning embed pages in three addons. **Google Workspace credential unification (PR #7105)** — `search_gmail`/`search_drive` delegate to the shared `WP_MCP_AI_Pro_Gmail_Client`/`WP_MCP_AI_Pro_Google_Drive_Client` resolvers. **Native Sheets reads (PR #7097)** — `get_drive_file` branches native Google Sheets to the Sheets API v4.
> **New in v1.2.4 (no new `mcp-ai/v1/` routes):** **MCP `tools/list`/`tools/call` hardening (PR #7007, Proposal 066)** — the new `WP_MCP_AI_Tool_Schema_Auditor` normalizes every advertised schema (root `type: object` injected when missing) and skips-with-reason hazardous ones (bracketed property names, >20 KB schemas via `wp_mcp_ai_tools_list_schema_max_bytes`, >64-char slugs via `wp_mcp_ai_tools_list_max_slug_length`, root combinators) so one bad tool can't drop the whole catalog; `tools/call` for `nvoos_get_profile` attaches `structuredContent` whenever the profile `outputSchema` is advertised (Codex turns outputSchema-declared text-only results into errors); the registry fires `wp_mcp_ai_mcp_tools_list_changed` (once per request) backing the advertised `listChanged` capability; Pro MCP discovery caches cap at the server `ttlMs` and invalidate on `notifications/tools/list_changed` (JSON-RPC notifications dispatched from SSE responses). **Sub-project (flag-not-edited):** the Content Graph plugin gains a read-only `GET /graph/visual-config` route + assistant-credential read auth (`Bearer cred_…` + the raw-header form behind `wp_mcp_ai_accept_raw_credential_header`) — write routes stay `manage_options`-only.
> **New in v1.2.3 (no new routes):** **CORS guard (PR #6986)** — no new routes, but the **12th** `includes/security/` class `WP_MCP_AI_CORS_Guard` hooks `rest_pre_serve_request` at priority 20 to override WordPress core's origin reflection — the "Same Origin" setting was previously a silent no-op (see the CORS section below). **SPA REST auth (PR #6990)** — the existing `chat_transcripts_permissions_check()` + the HITL approval controller now validate a pure assistant credential through the new `WP_MCP_AI_REST::validate_request_credential()` (reads scoped to the credential's issuing assistant; `approve`/`deny` stay `manage_options`-only); `handle_session_nonce()` re-binds the request's auth cookie (`wp_validate_auth_cookie`) before `wp_create_nonce()` — core's `rest_cookie_check_errors` had zeroed the session user, so the minted nonce failed `rest_cookie_invalid_nonce` on retry; cookie-less requests still get the guest nonce. **Application Password branches (PR #6993)** — `permissions_check()` + `permissions_check_assistant_list()` gained Authorization-header branches (same capability gates, admin bypass + rate limiting intact); the OOS chat stream now emits CORS headers from the WP adapter (`emit_stream_cors_headers()` before `handleChatStreaming()` — `lib/core` stays framework-agnostic).
> **New in v1.2.2:** one new `mcp-ai/v1/` route pair — `GET/POST /mcp-ai/v1/chat-profile` (PR #6977, Proposal 015): the chat-profile read endpoint + the profile-switch endpoint, deliberately **not a tool** so an agent can't self-elevate mid-run; permission logic is server-side (client-sent profiles honoured only for `wp_mcp_ai_change_chat_profile` → `manage_options`; downgrades allowed for any logged-in user; guests resolve to read-only). No other `mcp-ai/v1/` routes added or re-shaped in-window (#6981's Google OAuth changes are service-level; the docs-hub/content-graph changes are sub-project-owned namespaces).
> **New in v1.2.1 (no new routes):** no `mcp-ai/v1/` routes added or re-shaped in-window. PR #6956's `X-MCP-Bridge-Name` header seam is **request-context-level** — `WP_MCP_AI_REST::handle_tool_request()` sanitizes + 120-char caps the header into `$context['bridge_name']` (purely informational, never used for authorization). PR #6963's `POST /nvoos-docs/v1/payments/{session,verify}` + `GET …/health` are **docs-hub-addon-owned** (the standalone plugin's own REST namespace, admin-only with per-user throttling + the already-licensed short-circuit). PRs #6954 (skill-catalogue service), #6961 (Elementor autoload fix), #6962/#6964 (tool registrations) and #6957/#6958/#6959 (build scripts/content-graph sub-project) carry no `mcp-ai/v1/` surface.
> **New in v1.1.99 (no new routes):** no `mcp-ai/v1/` routes added or re-shaped in-window. PR #6950 is **admin-page display-level** (the Fleet Operators page masks tokens — no REST surface). PR #6945's OAuth resource server (RFC 9728 metadata + `WWW-Authenticate` challenges) is **gateway-addon-owned** — the standalone Express service's `/.well-known/oauth-protected-resource`, not the WP REST namespace (documented in the gateway addon skill + `ADDON_INVENTORY` row #31). PRs #6936/#6940/#6951 are build scripts/workflows; #6952/#6944/#6946–#6949 are SPA/docs-hub addon surfaces; #6938/#6939 are service/client-level.
> **New in v1.1.98 (no new routes):** no `mcp-ai/v1/` routes added or re-shaped in-window. PR #6933 is **admin-AJAX-internal** (the Unified Blueprints page's `install`/`get_details` handlers gain toolkit-enablement rejections — no REST namespace surface). PR #6934/#6929/#6932 are docs/skills, PR #6931 is lockfile-only, and PR #6927 is gateway-addon-owned (the mirror-sync workflow + addon changelog).
> **New in v1.1.97 (no new routes):** no `mcp-ai/v1/` routes added or re-shaped in-window. PR #6913 is **chat-surface behavior on the existing handlers** — the OOS handler now maps the three gate exceptions (`WP_MCP_AI_Destructive_Confirmation_Required` | `Concurrency_Limit_Reached` | `Cost_Budget_Exceeded`) through the shared `WP_MCP_AI_REST::translate_gate_exception()` to the canonical **428 confirmation / 429 limits** envelopes (no more 500 on the OOS path), and `apply_pre_response_render()` runs the Output Guardrail + Citation Verifier at the final payload on legacy non-streaming, legacy streaming's final SSE event (blocked → `error` event), and the OOS handler. PR #6914's protocol-negotiation fix is **gateway-addon-owned** (the standalone Express service's `/mcp` initialize — not the WP REST namespace). PR #6912's tools are tool-registry additions (`run_assistant_eval`, `scan_assistant_security`) — no route shape changes.
> **New in v1.1.95 (no new routes):** no routes added or re-shaped in-window. PR #6879 adds **inter-step SSE keepalives** to the chat stream — `handle_chat_request_with_streaming()` emits comment frames (via `send_sse_keepalive()` → `WP_MCP_AI_SSE_Handler::send_sse_comment()`) at four boundaries (after the SSE headers, before the initial LLM call, after `tool_start` before tool execution, and before each in-loop LLM call) so proxies with idle-read timeouts (Cloudflare ~100 s, nginx `proxy_read_timeout`) no longer reset long agentic streams — no client-side changes; the Phase 4b deadline-triggered offload is proposal-only (`docs/project/proposals/sse-stream-hardening-long-run-offload-proposal.md`). PR #6880 is whitespace-only (the `permissions_check_mcp()` re-indent). Everything else in-window is tool/worker-level: the nine-toolkit hardening wave (tool execution, not REST), #6881's media-worker sidecar routes (worker-owned, not `mcp-ai/v1/`), #6874's `list_mcp_tools` resolver (JSON-RPC payload-level).
> **New in v1.1.94 (two new base well-known routes + MCP-route hardening):** `/.well-known/oauth-protected-resource` and `/.well-known/openai-apps-challenge` (PR #6871 — `includes/mcp/`, the RFC 9728 resource-server metadata + the OpenAI Apps challenge document; registered by `WP_MCP_AI_Well_Known_OAuth_Protected_Resource` / `WP_MCP_AI_Well_Known_OpenAI_Challenge` via `includes/bootstrap/loader.php`; the Pro `/.well-known/mcp` rewrite pattern). The MCP route now returns a 401 `WWW-Authenticate` challenge and `tools/list` carries per-tool `securitySchemes` (`site:read` read-only; writes add `content:write`; no `noauth` entries); `WP_MCP_AI_REST_Authenticator` accepts tokens minted against the RFC 9728 resource identifier alongside the legacy `auth0_audience`. Everything else in-window is client/service/metabox-level: #6867 (MCP Apps OAuth flow-state proxy carry — controller-level, no route changes), #6869 (request-guard error-verbosity filtering on existing responses), #6870 (site-health tool — tool-level), #6872 (OOS chat path + toolkit MCP grants — chat/JSON-RPC-level, no new `mcp-ai/v1/` routes).
> **New in v1.1.93 (one new base route):** `GET mcp-ai/v1/status/sites` (PR #6849) — the fleet-status surface registered by `WP_MCP_AI_Status_REST_Controller` (`includes/rest/class-wp-mcp-ai-status-rest-controller.php`); the companion `remote_monitor` service-status source feeds the same data into the Service Status surface. Everything else in-window is client/service/metabox-level: #6861/#6854 (FlowHub MCP Apps proxy + surfacing — the MCP Apps OAuth client and registry, no route changes), #6852 (WP-CLI — no REST surface), #6853 (registry validation status on the existing tool-execution routes), #6857 (tools + service — no routes), #6863 (catalog/service — no routes).
> **New in v1.1.92 (no new core routes):** no `mcp-ai/v1/` routes added or re-shaped in-window. The Media Studio fashion surface (PRs #6839/#6844) is **addon-owned** — the `NV_oOS_Media_Studio_REST` `/ai/*` routes (capabilities, presets, models, generate, import, export) and the Pro fashion REST surface register under the addon's own namespaces, not the core REST namespace; the D-1 consent/ack + D-3 cost gates live in those handlers. #6846 (inline data URLs) and #6845 (content normalization / credential resolution) are client- and tool-level — no route changes.
> **New in v1.1.91 (no new routes):** no routes added or re-shaped in-window. The toolkit MCP REST controller (Pro) injects the resolved MCP-mode `connection_id` into FlowHub tool arguments when the caller supplies none (#6836) — an argument-injection seam, not a route change. The MCP App OAuth discovery chain (#6835) is client-HTTP (RFC 8414/9728 metadata fetches), not a WP REST surface. #6831/#6832 are `allowed_redirect_hosts` filter registrations on the existing OAuth flows; #6827's `WP_MCP_AI_Db_Output_Guard` wraps the existing tool REST handlers (no route changes).
>
> **New in v1.1.90 (no new routes):** no routes added or re-shaped in-window — the strict MCP assistant-scope toggle (PR #6819) is JSON-RPC-level: with `mcp_require_assistant_scope` enabled, `tools/list` and `tools/call` fail closed with HTTP 403 (`wp_mcp_ai_assistant_scope_required`) when no assistant resolves (the JSON-RPC error envelope is still delivered; all other MCP errors keep the HTTP 200 envelope contract). Behavioral note (PR #6823): `/mcp-apps/oauth/*` `finalize_oauth_flow()` now also persists the `connection_ref` entry onto the assistant when the login started from the assistant editor — no new params or routes.
>
> **New in v1.1.89:** one new **base** route in-window: `POST/GET mcp-ai/v1/google-classroom/webhook` (PR #6809) — the Pub/Sub push receiver (shared-secret verified, ack-fast, deferral to a one-off `wp_mcp_ai_google_classroom_notification` cron event; guarded by `google-classroom-init.php`). Pro-level: `/mcp-apps/oauth/init` gains an optional `connection_ref` parameter (PR #6804) so the Upwork `mcp`-mode Remote Sites connection reuses the MCP Apps OAuth flow (tokens persist to the encrypted central `mcp_oauth` store via `update_mcp_oauth()`). #6802/#6805/#6807/#6806/#6810 are client/service/security/addon-level — no WP REST route changes (the Design System addon's tools and the Classroom foundation register tools, not routes).
>
> **New in v1.1.88:** no new **base** routes in-window (the verification cascade / tier routing are service-level, #6792; the mcp-apps transport fixes are client-level, #6799/#6800; #6801 is tool-file-level). Pro-level: a new admin-gated `POST mcp-ai/v1/mcp-apps/oauth/complete` (PR #6794) completes the manual loopback OAuth flow (10-minute state TTL); the `GET mcp-ai/v1/mcp-apps/oauth/callback` route now declares code/state **optional** so auth-server denials (`?error=access_denied`) reach the friendly error page instead of REST validation (PR #6793). The toolkit-MCP grant gate (PR #6796) is JSON-RPC-level (`-32601` on non-granted servers), not a WP REST route change.
>
> **New in v1.1.87 (no base REST route changes):** the parity suite (#6777) and the image ladder (#6780) are tool-level registrations; #6779 is registry-level; #6776 adds the `wp_mcp_ai_chat_messages` filter on the chat paths (message-level, not route-level); #6784 documents `workflow_steps` on the existing Pro schedule REST docs. Pro-level additions to be aware of: #6786 registers a **public booking REST endpoint** (rate-limited, honeypotted, consent-gated — creating `mcp_appointment` records) and #6784's schedule `workflow_steps` flows through the existing `mcp-ai-pro/v1/schedules` surface. The mcp-wordpress gateway addon (#6778) serves its own `/healthz` + `/mcp` Streamable HTTP surface — a standalone Node addon, not a WordPress REST route.
>
> **New in v1.1.83 post (no REST surface changes):** no routes added, removed, or re-shaped this window — the TypeSafe Jev provider (#6728) passes `jev_routing` through the existing Pro `compare-models` REST response (argument-level, not route-level); the P3 ID-handoff waves (#6729–#6738) are tool-contract annotations; the usage-monitor fix (#6726) is the existing admin settings save path (no new route); the Assistant Builder seed (#6727) is activation-side. The base `typesafe_decide` tool (#6728) joins the tool surface, not a new REST route.
>
> **New in v1.1.83 (no REST surface changes):** no routes added, removed, or re-shaped this window. The Tool Description Engineering program (#6686, #6695, #6687–#6723) changes the **payload** of the REST chat path and the Tool Service `/tools` endpoint (the model-facing descriptions gain the assembled `[Usage: …]` suffix; `list_mcp_tools` gains the `tool_slug` + `include_schemas` arguments) — description/argument-level, not route-level. The Pro bootstrap guard (#6677), Telegram chunking (#6677), Gmail `"settings"` fallback (#6677), Upwork search + workflow-delivery fixes (#6678–#6680/#6682/#6684), and the Playground demo permalink seed (#6683) are tool/service/seed-level. The regulatory envelope migration (#6689) keeps the same tool slugs.
>
> **New in v1.1.82 (no REST surface changes):** no routes added, removed, or re-shaped this window — the token-tracking hardening (#6669) is DB-level, the result-delivery dedupe (#6661) and portability preset/coverage fixes (#6645) are service/preset-level, the Pro SPA `cron_monitor` flag + model-store seeding (#6665/#6672) are shortcode/TS-level, and the Playground demo blueprints/docs/skills (#6662–#6674) add no routes.
>
> **New in v1.1.81 (no REST surface changes):** no routes added, removed, or re-shaped this window — the Shopify UCP mode-aware routing + image cards (#6634/#6638) are tool/client-level, the FlowHub resolver + proxy (#6635/#6637) are client-level, the JobNavigator CRM batch + Gmail reply poller (#6636/#6640/#6641) are tool/service/cron-level, the OpenTerminal financial batch (#6639) is tool/service-level, and the multi-recipient email (#6643) is result-delivery-service-level. The Pro UCP `/ucp/agent-profile` route (1.1.80) is unchanged.
>
> **New in v1.1.80:** four new base REST routes and one new Pro route. Base: `POST /mcp-ai/v1/assistants/export` + `POST /mcp-ai/v1/assistants/import` (PR #6628 — admin-only, nonce/bearer auth, schema-validated args, 2 MB payload cap, dry-run preview; the canonical `nvoos-assistant` bundle engine powers them) and `POST /mcp-ai/v1/security/clear-violations` + `POST /mcp-ai/v1/security/clear-shutdown` (PR #6632 — `manage_options` + cookie-auth nonce, matching the Security Center controller patterns; legacy `admin_post` handlers remain as fallbacks). Pro: `GET /wp-json/mcp-ai/v1/ucp/agent-profile` (PRs #6624/#6630 — public by design, serves the site's UCP platform profile, no secrets; booted from the Pro main file monolith and `Plugin::register()` standalone).
>
> **New in v1.1.79 (no base REST changes):** no base REST surface changed this window — #6616 hardens the existing Pro imaging study-deletion endpoint (link-first symlink removal + realpath containment; same route contract), #6618 is test-only, and #6609/#6612/#6619 are sub-project docs/packaging. Sub-project: Content Graph **1.0.8** — `/payments/session` now returns `already_licensed` instead of a chargeable session when the site is already licensed + active (route semantics tightened, shape unchanged; the modal renders the recorded license); Checkout API **0.1.2** — vendor-side `statement_descriptor_suffix` (PR #6613) and once-per-license buyer emails (same `/session` + webhook + `/verify` contract; emailing is vendor-side).
>
> **New in v1.1.78 (no base REST changes):** no base REST surface changed this window — the slash-command rework (#6604) is handler/registry/prompt-level (the MCP `prompts/list`/`prompts/get` surfaces gain `slash.*` templates, not new routes), the DeepSeek restoration (#6608) is catalog-level, and the legal consolidation (#6599/#6605/#6607) is docs-only. Sub-project: Docs Hub (**0.4.3 → 0.4.4**, #6606) fixes the `/search` context-source leak (users without `manage_options` no longer see `source = "context"` entries) and removes context slugs from the public WordPress sitemap; Content Graph checkout (#6603) reads the vendor price from the existing `/session` endpoint (display-only, no new route).
>
> **New in v1.1.77 (no base REST changes):** no base REST surface changed this window — the base+pro gating fix (#6561) is load-time, the onboarding preset (#6570) is admin-settings-level, the model refresh (#6555) is catalog/cost-calculator-level, and the memory CCT slug fix (#6591) is service-level. Sub-project (checkout launch series, #6568/#6573/#6587/#6589/#6590/#6594): the Checkout API addon (**0.1.0 → 0.1.1**) gains a public `GET /health` probe (no Stripe, no rate-limit token, no writes) and a **424/502 error contract** on `/payments/session` (Stripe 4xx → 424 with Stripe's message — clients show it in-modal and never redirect; transport/Stripe 5xx → 502 — clients keep the release-page fallback); the Content Graph plugin (**1.0.6 → 1.0.7**) gains an admin-only `GET /payments/health` diagnostics route that is deliberately not throttled. The `nvoos-content-graph-pro` addon completes the law-firm, cre-debt, quiz, eca, and chat-channels toolkit ports (Wave G) — no new base REST routes beyond the ported toolkit surfaces.
>
> **New in v1.1.76 (no base REST changes):** no base REST surface changed this window — the chat-delivery `full` template + per-channel `format` work (#6525) is result-delivery-service/tool-schema-level (`POST /mcp-ai-pro/v1/schedules` documents the new `template`/`format` result-delivery fields; no new routes). The duplicate-summary skip (#6548) is service-level; the Comic Creation settings toggle (#6512) is admin-settings-level. Sub-project: the `nvoos-content-graph-pro` addon completes the comic-creation, dj-management, ai-tool-builder, architect-agent, architectural-design, site-creator, document-generation, regulatory-registration, healthcare, and law-firm toolkit ports as part of Wave F2 (no new REST routes beyond the ported toolkit surfaces).
>
> **New in v1.1.75 (one Pro REST change):** `POST /mcp-ai-pro/v1/schedules` now accepts `result_delivery` (channels may reference a Remote Sites connection via `connection_id`, carry inline credentials, or rely on the new tier-4 fallback, #6488) — the create path previously silently dropped delivery configuration. No base REST surface changed. The `wake_up_context` graph-retriever seam (#6486) is a tool-level filter (`wp_mcp_ai_wake_up_context_graph_retriever`), not a route; the `create/update_pro_schedule` `result_delivery` parameter is MCP-tool-schema-level. Sub-project: the `nvoos-content-graph-pro` addon gains the financial-planning, social-media, and mcp-servers toolkit slices plus remote-sites/video/analytics/multilingual/cloudways/dj-management/image-production slices (no new REST routes beyond the ported toolkit surfaces).
>
> **New in v1.1.74 (no base REST changes):** no base REST surface changed this window. The `update_pro_schedule` `assistant_config` addition (#6469) is MCP-tool-schema-level (JSON-RPC `tools/call`), not a REST route; the Result Delivery email-format work (#6465) is service/email-layer; the Calendar query-encoding fix (#6460) is client-side. Sub-project: the `nvoos-content-graph-pro` addon gains the PM + calendar-booking toolkit slices as part of Wave F2 (no new REST routes beyond the ported toolkit surfaces).
>
> **New in v1.1.73 (no base REST changes):** no base REST surface changed this window — the Woo tool upgrades (#6447/#6448) are tool-surface only (the `bulk_update_products` response-shape change is tool-level, not REST), and the queue-table bootstrap fix (#6423) is boot/activation-side. Sub-project: the new `nvoos-content-graph-pro` addon gains the MCP toolkit server core (OAuth server, token manager, audit log, REST controller) and the CRM REST controller ports as part of Wave F2 (#6434/#6435, #6414).
>
> **New in v1.1.72 (no base REST changes):** no base REST surface changed this window — the two new Woo tools (#6388) are Pro tool-surface only and the scheduled-sync fix (#6386) is Action-Scheduler-side. Sub-project: the platform addon gained the JobNotifier REST surface port (#6344).
>
> **New in v1.1.71 (PR #6322, no new routes):** the general REST request limiter (`WP_MCP_AI_REST::check_rate_limit()`) now uses fixed-window accounting — the transient stores `{count, first_seen}`, the TTL is never extended past the window end, and `retry_after` reports the **remaining** time (a contract change: clients should not assume the full window). When the limit trips, the limiter fires `wp_mcp_ai_rest_request_rate_limit_exceeded` (window-end timestamp) and `WP_MCP_AI_Restriction_Registry` flags a `rate_limit` restriction (scope `rest`, auto-release at window end) so blocked users appear in the Restrictions tab + Token Manager; lifting a `rate_limit` restriction deletes the `wp_mcp_ai_rate_limit_user_{id}` transient. Guest (IP-keyed) blocks are not user-attached and expire on their own.
>
> **New in v1.1.70 (no new routes):** markup REST validation `WP_Error`s now carry `status => 400` — client errors must not surface as 500s (#6302); the legacy HTTP+SSE handshake's `legacy_sse_enabled()` is filterable via `wp_mcp_ai_legacy_sse_enabled` (default unchanged — the blocking emitter keeps strict machine auth, #6302); transcript-GET tests derive their expectation from `table_exists()` at test time instead of assuming storage availability (#6302); the GitHub OAuth handler and the plugins-integration save handler gained `wp_mcp_ai_github_oauth_redirect_terminate` / `wp_mcp_ai_plugins_integration_redirect_terminate` filter seams for their terminating `exit`s (#6301, #6303).
>
> **New in v1.1.69 (PR #6265):** no new routes this window — `WP_MCP_AI_REST::check_rate_limit()` now accepts the dispatching request's HTTP method so internal dispatches (`rest_do_request`, WP-CLI) are classified by their real verb instead of the ambient `$_SERVER['REQUEST_METHOD']`; GET/HEAD remain exempt. The nefarious-usage monitor keeps its own `wp_mcp_ai_nefarious_rate_limit_` counter, separate from the chat REST limiter's `wp_mcp_ai_rate_limit_` (a shared counter halves the configured chat budget). Custom emitters of `wp_mcp_ai_before_chat_request` may fire the legacy 2-arg `( $messages, $request_data )` shape — core subscribers default every parameter and tolerate both shapes.
>
> **New in v1.1.68 (PR #6225, #6259):** the chat controller exposes `GET /mcp-ai/v1/session/nonce` — deliberately `__return_true` + nonce-free because the returned nonce is already embedded in every page of the site, it mints the nonce from the request's own auth cookie (`wp_get_session_token`), and it sends `no-cache, no-store, must-revalidate` headers so edge caches never hand one user's nonce to another (F-AUTHZ-01 class: keep the justification comment if you touch it). The chat client retries `403 rest_cookie_invalid_nonce` failures against it instead of surfacing "Cookie check failed". Attachment segments register through the new `wp_mcp_ai_attachment_segment_provider` filter (default `openai`) — providers without a remote file API (e.g. Ollama) resolve attachments to local references instead of uploading (#6259, merged upstream after the main pass).
>
> **New in v1.1.67 (PRs #6141, #6172, #6186, #6187):** the assistant-directory REST handler guards an empty `title` param (#6141); tool-error reporting is null-safe when the request object is absent (#6186); LLM payload sanitization is delegated to `WP_MCP_AI_REST_Validator` (`sanitize_metadata_for_llm()` recursion + transport-field stripping — `headers`/`raw`/`response`/`request`/`retrieved_at`/`fetched_at`/`user_agent`) instead of private REST helpers (#6187); transcript `display` metadata segments are sanitized (`sanitize_display_metadata()` — `bubbleType` via `sanitize_key()`) and persisted (#6172).
>
> **New in v1.1.66 (PRs #6008, #6009, #6014–#6019, #6036, #6037):** chat-endpoint validation tests reconciled with the current contract — role validation lives in `sanitize_messages()`, orphaned tool messages are discarded, and attachments are embedded message segments (never re-add the top-level `attachments` arg or the args-layer role/pairing enums); attachment-segment validation errors now carry an explicit `status => 400` instead of defaulting to 500. Assistant-access caching: the define-time `WP_MCP_AI_DISABLE_CACHE` pattern was replaced by a `wp_mcp_ai_assistant_access_cache_enabled` filter, and `validate_assistant_access()` caches `WP_Error` results like successful lookups. REST analytics endpoints, the token-tier endpoint + tier-change audit logging, the permission-callback allowlist, and bearer-auth context sync (Simple JWT + assistant-access paths) were fixed. Job-notifier REST routes resolve dot-IDs with owner-scoped auth.
>
> **New in v1.1.65 (PRs #5987, #5991, #5993, #5994):** the chat route no longer declares a top-level `attachments` arg — embedded content segments are authoritative and undeclared params are ignored, so legacy clients that still send `attachments` are tolerated instead of hard-400'd; attachment segment preparation errors now propagate to the client (`WP_Error` returned) instead of silently dropping the segment. Role enum validation moved from the REST args validator to the sanitize layer so the `wp_mcp_ai_allowed_message_roles` filter sees custom roles. Orphaned tool messages (missing/mismatched `tool_call_id`) are silently discarded by `WP_MCP_AI_REST::filter_tool_messages_without_matching_calls()` before dispatch. Transcript pagination uses a sign-preserving `sanitize_signed_page_number()` callback (absint() flipped negatives to positives, defeating the clamp-to-default). Legacy `input_text` content segments are normalized to `text` in the validator (documented compatibility behaviour).
>
> **New in v1.1.64 (PR #5957):** the `/mcp` route no longer declares `jsonrpc`/`method` as `required` REST args — doing so made WordPress answer `rest_missing_callback_param` before the callback ran and turned `handle_mcp_request()`'s spec-correct `-32700`/`-32600` JSON-RPC envelopes into dead code. Let protocol validators own malformed-request handling: REST args stay permissive on raw protocol routes, and the JSON-RPC handler validates `jsonrpc` + `method` itself. The MCP Server Diagnostics page, its assets, and both AJAX handlers were orphaned by the entry-file rename — `WP_MCP_AI_MCP_Server_Diagnostic::init()` is wired again.

---

## REST API Namespace

```
/wp-json/mcp-ai/v1/
```

All NV oOS endpoints use this namespace.

---

## Registering an Endpoint

In the REST controller class (extends `WP_REST_Controller`):

```php
public function register_routes() {
    register_rest_route(
        'mcp-ai/v1',
        '/my-resource',
        array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_items' ),
                'permission_callback' => array( $this, 'check_read_permission' ),
                'args'                => $this->get_collection_params(),
            ),
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'create_item' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
                'args'                => $this->get_create_item_params(),
            ),
        )
    );
}
```

---

## Permission Callbacks (Never Skip)

```php
/**
 * Check read permissions.
 *
 * @param WP_REST_Request $request Full request data.
 * @return bool|WP_Error
 */
public function check_read_permission( $request ) {
    return current_user_can( 'read' );
}

/**
 * Check write permissions.
 *
 * @param WP_REST_Request $request Full request data.
 * @return bool|WP_Error
 */
public function check_write_permission( $request ) {
    return current_user_can( 'edit_posts' );
}
```

---

## Authentication Methods

NV oOS supports three authentication methods:

### 1. WordPress Nonce (Same-Origin)
```javascript
// In JS:
headers: { 'X-WP-Nonce': wpApiSettings.nonce }
```

### 2. Assistant Bearer Tokens
```http
Authorization: Bearer cred_xxxxx.SECRET
```
Credentials are stored hashed in post meta. Generated via `WP_MCP_AI_Credential_Manager`.

Since v1.1.55 the raw credential form is also accepted on MCP routes
(`Authorization: cred_xxxxx.SECRET` without the `Bearer ` prefix) for agent
configs that forward the header verbatim (Cloudways Agent, etc.). Gated by
filter `wp_mcp_ai_accept_raw_credential_header` (default `true`).

### 3. Guest Tokens
```http
X-WP-MCP-AI-Guest: <guest-token>
```
Temporary tokens for public chat surfaces; expire after 24 hours.

---

## MCP Endpoint Transport & Error Semantics

`POST /mcp-ai/v1/mcp` is the JSON-RPC 2.0 endpoint (Streamable HTTP). Two
client classes exist and are distinguished on GET by the `Accept` header:

- **Streamable HTTP** — `Accept` contains `application/json` → GET returns
  the discovery JSON, POST returns JSON-RPC over JSON.
- **Legacy HTTP+SSE** (v1.1.55+, `WP_MCP_AI_LEGACY_SSE_ENABLED`) —
  SSE-only `Accept: text/event-stream` or `?stream=true` → GET serves an
  `event: endpoint` handshake with a credential-bound session
  (`WP_MCP_AI_SSE_Session_Store`); POST with `session_id` returns 202 and
  the JSON-RPC response is delivered as `event: message` on the GET stream.

Rules for REST/controller code:

1. **JSON-RPC errors must return HTTP 200** with the `{"jsonrpc","id","error"}`
   envelope (`mcp_error_response()`). Client SDKs drop non-2xx bodies, so a
   500 turns a tool error into a silent hang for the agent. Auth/permission
   failures and pre-dispatch guards keep real HTTP statuses (401/403/429).
   Filter: `wp_mcp_ai_mcp_error_http_status`.
2. **GET/HEAD must not consume the request rate-limit budget**
   (`check_rate_limit()` exempts them) — discovery/SSE probe retry loops
   would otherwise exhaust the hourly quota.
3. **Tool rate limiting** is settings-driven (`tool_rate_limit_max` /
   `tool_rate_limit_window` / `tool_rate_limit_exempt_tokens`) and exempts
   credential-token traffic by default. Constants `TOOL_RATE_LIMIT_MAX` /
   `TOOL_RATE_LIMIT_WINDOW` remain only as fallbacks.
4. **`GET /sse` is a directory stream, not an MCP message channel** — legacy
   SSE clients get their handshake from GET `/mcp` (SSE-only Accept), never
   from `/sse`.
5. **Direct `tools/call` completes synchronously** — direct MCP clients
   (Hermes, Zed bridges, Claude Desktop) consume the JSON-RPC result inline
   and cannot poll background jobs, so `mcp_tools_call()` sets
   `agentic_loop` and non-background tools return their result in the same
   response. The async poll budget (`mcp_wait_for_async_tool()`, ~45s =
   15 polls × 3s, with `kick_inline_if_stale()`) applies to background-only
   tools (Priority 1) and other async paths. Do not raise the poll budget
   past ~30 polls on Cloudflare-proxied sites (524 at ~100s).
6. **`prompts/list` and `prompts/get` are assistant-scoped** — both resolve
   the assistant the same way `tools/list` does (`resolve_assistant_id()` +
   `apply_token_assistant_scope()`): token-bound credentials see only their
   own assistant, unscoped auth falls back to the site's default assistant,
   out-of-scope slugs return a not-found error, and no resolvable assistant
   yields an empty prompt list (never every assistant on the site).

See `docs/developer/implementation-plan-mcp-agent-compat.md` for the full
rationale and the `.agents/skills/mcp-ai-wpoos-plugin` skill for operational
client-configuration details.

---

## Request Parameter Validation

```php
/**
 * Returns schema for create item parameters.
 *
 * @return array
 */
public function get_create_item_params() {
    return array(
        'name'    => array(
            'required'          => true,
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => 'rest_validate_request_arg',
        ),
        'post_id' => array(
            'required'          => false,
            'type'              => 'integer',
            'minimum'           => 1,
            'sanitize_callback' => 'absint',
        ),
    );
}
```

---

## Response Format

```php
// Success response:
return rest_ensure_response(
    array(
        'success' => true,
        'data'    => $prepared_data,
    )
);

// Error response:
return new WP_Error(
    'not_found',
    __( 'Resource not found.', 'mcp-ai-wpoos' ),
    array( 'status' => 404 )
);

// Paginated collection:
$response = rest_ensure_response( $items );
$response->header( 'X-WP-Total', $total );
$response->header( 'X-WP-TotalPages', $total_pages );
return $response;
```

---

## CORS / Access-Control-Allow-Origin (core reflection override)

**WordPress core reflects ANY `Origin` header back** — `rest_send_cors_headers()`
(hooked on `rest_pre_serve_request` at priority 10) sends
`Access-Control-Allow-Origin: <whatever the caller sent>` +
`Access-Control-Allow-Credentials: true` on **every** REST response, including
core routes. It runs after the route handler, so it overwrites any header the
plugin set on the `WP_REST_Response`. Consequence: the Security → Network
"Same Origin" setting was historically a no-op, and a hardened site still
reflected arbitrary origins.

**`WP_MCP_AI_CORS_Guard`** (`includes/security/`, since PR #6986) hooks the same
filter at **priority 20** and enforces the setting:

- `cors_allow_origin = site` (default): exact-origin allowlist — the site's own
  origin + `cors_allowed_origins` setting lines (one origin per line, validated
  as `scheme://host[:port]`) + the `wp_mcp_ai_cors_allowed_origins` filter.
  Allowlisted origins are **echoed back exactly** (with credentials) so
  cross-origin SPAs work; **everything else gets the site's own origin +
  `Access-Control-Allow-Credentials: false`** (browsers refuse to read the
  response). The literal `null` origin (sandboxed iframes, file://) is always
  blocked.
- `cors_allow_origin = star`: core's allow-all reflection is left untouched.
- Enforcement scope: plugin routes (`/mcp-ai/v1` default), extensible via the
  `wp_mcp_ai_cors_guard_route_prefixes` filter. **Note the default does NOT
  cover the Pro SPA namespace** — `/mcp-ai-pro/v1/…` needs its own prefix
  (e.g. add `'/mcp-ai-pro/v1'`) for the standalone Pro SPA on another domain.
- The legacy `wp_mcp_ai_cors_allow_origin` filter remains the **final override**
  (`resolve_allow_origin()` applies it last) for backward compatibility.

**Every CORS emitter must resolve through the guard** — the MCP methods trait
(`add_cors_headers`), the MCP OPTIONS preflight handler (`handle_mcp_options`),
the SSE handler (`WP_MCP_AI_SSE_Handler::send_sse_headers`), the SSE stream
(`WP_MCP_AI_SSE_Stream::stream_job_status`), and the `WP_MCP_AI_REST_MCP_Controller`
fallbacks all call `WP_MCP_AI_CORS_Guard::resolve_allow_origin()`. When adding a
new REST/SSE surface that emits CORS headers, use the resolver — never hardcode
`'*'` or `get_site_url()`.

**Diagnosing a site that "echoes any origin":**

```bash
# Expect ACAO = site URL + credentials false in site mode:
curl -s -D - -o /dev/null -H "Origin: https://bogus.example.com" \
  "https://site.example/wp-json/mcp-ai/v1/assistants" | grep -i access-control
# Allowlisted origin is echoed exactly:
curl -s -D - -o /dev/null -H "Origin: https://chat.nvoos.cloud" \
  "https://site.example/wp-json/mcp-ai/v1/assistants" | grep -i access-control
```

If a bogus origin is still echoed, either the setting is `star`, or the site
runs a pre-#6986 build (apply the mu-plugin allowlist snippet from
`docs/operations/deployment/nvoos-pro-spa-velocity-setup.md` §5).

---

## Server-Sent Events (SSE) Streaming

NV oOS uses SSE for streaming AI responses. Pattern:

```php
// Set headers:
header( 'Content-Type: text/event-stream' );
header( 'Cache-Control: no-cache' );
header( 'X-Accel-Buffering: no' );

// Send event:
echo 'data: ' . wp_json_encode( array( 'content' => $chunk ) ) . "\n\n";
flush();

// Close stream:
echo 'data: [DONE]' . "\n\n";
flush();
```

---

## Existing Key Endpoints

| Method | Route | Description |
|--------|-------|-------------|
| POST | `/mcp-ai/v1/mcp` | MCP JSON-RPC 2.0 endpoint (Streamable HTTP); optional `session_id` param for legacy SSE sessions |
| GET | `/mcp-ai/v1/mcp` | Discovery JSON by default; legacy SSE handshake for SSE-only `Accept` (v1.1.55+) |
| GET | `/mcp-ai/v1/assistants` | List available assistants (SSE support) |
| POST | `/mcp-ai/v1/chat` | Send chat messages with streaming responses |
| POST | `/mcp-ai/v1/tools` | Execute tools directly |
| GET | `/mcp-ai/v1/sse` | Server-Sent Events streaming endpoint |
| GET | `/mcp-ai/v1/cron-status` | Snapshot of the current user's async tool jobs |
| GET | `/mcp-ai/v1/cron-status/stream` | SSE stream of `job:*` events for the Tasks Drawer |
| POST | `/mcp-ai/v1/cron-status/{job_id}/cancel` | Cancel a running async tool job (owner only) |
| POST | `/mcp-ai/v1/cron-status/{job_id}/retry` | Re-queue a failed/cancelled async tool job (owner only) |
| `*` | `/mcp-ai/v1/chat-memory/*` | Chat-client Memory Bridge proxy (6 routes — preferences, wake-up, recall, store, audit, `/{context_id}`) |
| `*` | `/mcp-ai/v1/paper-store` | Paper Store CRUD + search + import/export for remote site access (v1.1.52) |
| `*` | `/mcp-ai-pro/v1/catalogues/*` | Skill catalogue management (Pro) — discover/install skills from remote GitHub repos |
| `*` | `/mcp-ai-pro/v1/analytics/*` | Shared Analytics Service endpoints (Pro, v1.1.53) — cross-platform social/ecommerce analytics |
| GET | `/mcp-ai/v1/restrictions` | List active user-restriction records (v1.1.60) |
| GET/POST | `/mcp-ai/v1/users/{id}/restrictions` | List / add restrictions for a user (v1.1.60, `manage_options` on writes) |
| DELETE | `/mcp-ai/v1/users/{id}/restrictions/{type}` | Lift a restriction by type (v1.1.60, `manage_options`) |
| GET | `/mcp-ai/v1/professions` | Admin-gated profession catalogue (090-p W1) — Laravel-shaped `{slug, name, description, …}` entries |
| GET | `/mcp-ai/v1/professions/{slug}` | One profession record; `404` for an unknown slug |
| `*` | `/mcp-ai/v1/org/teams` | Org-teams (the tenant's users-with-roles teams, 090-p W7) — `GET\|POST /org/teams`, `GET\|PATCH\|DELETE /org/teams/{team}`, `POST /org/teams/{team}/members`, `PATCH\|DELETE /org/teams/{team}/members/{user}`. Distinct from `/mcp-ai/v1/teams`, the agent-team catalogue |
| `*` | `/mcp-ai-pro/v1/okf/*` | Pro read-only OKF surface (v1.1.62): bundle list/health stats, concept browse + search, per-assistant skill grants — implemented by `WP_MCP_AI_Pro_REST_OKF` (`addons/pro/includes/rest/`), registered through the Pro module registry |

The cron-status routes are implemented by `WP_MCP_AI_REST_Tools_Controller` and
delegate to `WP_MCP_AI_Tool_Async_Executor::cancel_job()` / `retry_job()` /
`is_owned_by()`; the snapshot / stream routes fire OTel hooks
`wp_mcp_ai_chat_jobs_snapshot`, `wp_mcp_ai_before_chat_jobs_stream`, and
`wp_mcp_ai_after_chat_jobs_stream`; the cancel / retry routes fire actions
`wp_mcp_ai_chat_jobs_cancel`, `wp_mcp_ai_chat_jobs_retry`,
`wp_mcp_ai_job_cancelled`, and `wp_mcp_ai_job_retried`.

The chat-memory bridge is implemented by
`WP_MCP_AI_REST_Chat_Memory_Controller`; full reference:
[`docs/features/memory/chat-client-integration.md`](../docs/features/memory/chat-client-integration.md).

**v1.1.62 — Pro OKF REST surface:** `WP_MCP_AI_Pro_REST_OKF` exposes a
**read-only** `mcp-ai-pro/v1/okf` namespace for the Pro SPA v2 skills drawer:
bundle list/stats, concept browse + search, and per-assistant skill grants
(`_wp_mcp_ai_okf_concepts`). No write routes — any future write endpoints must
gate on `manage_options` (never `__return_true`). Concept-ID route segments
allow `%` and are `rawurldecode()`d in the handler (IDs containing `/` arrive
as `%2F` from the SPA client).

**v1.1.61 — agent identity bridging:** unscoped recall through the bridge
now merges buckets stored under virtual agent keys
(`WP_MCP_AI_Agent_Identity_Resolver`): each merged record carries a
`stored_under` stamp, the envelope carries `merged_sources`, and the merged
list is capped at the requested `limit` (default 25). Scoped wake-up /
recall failures retry once without the wing/room scope before the error
surfaces, and the `wake_up_context` graph bridge degrades to the transient
path on any failure.

The restriction routes are implemented by `WP_MCP_AI_REST_Restrictions_Controller`
(backed by `WP_MCP_AI_Restriction_Registry`); `WP_MCP_AI_Rate_Limit_Headers` adds
IETF rate-limit headers to rate-limited responses; full reference:
[`docs/features/security/user-restrictions.md`](../docs/features/security/user-restrictions.md).

---

## REST Controller File Location

```
includes/class-wp-mcp-ai-rest.php              # Core REST routing
includes/rest/class-wp-mcp-ai-{name}.php       # Individual controllers
addons/pro/includes/rest/class-wp-mcp-ai-{name}.php  # Pro controllers
```

---

## Testing REST Endpoints

```php
class Test_My_Endpoint extends WP_Test_REST_TestCase {

    public function setUp(): void {
        parent::setUp();
        $this->user_id = $this->factory->user->create( array( 'role' => 'editor' ) );
        wp_set_current_user( $this->user_id );
    }

    public function test_get_items_returns_200() {
        $request  = new WP_REST_Request( 'GET', '/mcp-ai/v1/my-resource' );
        $response = rest_do_request( $request );
        $this->assertEquals( 200, $response->get_status() );
    }

    public function test_unauthenticated_request_returns_401() {
        wp_set_current_user( 0 );
        $request  = new WP_REST_Request( 'POST', '/mcp-ai/v1/my-resource' );
        $response = rest_do_request( $request );
        $this->assertEquals( 401, $response->get_status() );
    }
}
```
