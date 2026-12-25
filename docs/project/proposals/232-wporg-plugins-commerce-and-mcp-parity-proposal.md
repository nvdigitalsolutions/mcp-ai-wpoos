# Proposal 232 — Close the two wp.org gaps across the 5 standalone NV oOS plugins: Complete-purchase parity and MCP-server parity

- **Status:** ✅ Implemented (2026-12-25) — all 6 gaps closed, PCP + activation gates PASS
- **Date:** 2026-12-25
- **Author:** NV oOS product/architecture (Zed research session)
- **Target plugins (5):**

  | Plugin | Slug | Location | State (before → after) |
  |---|---|---|---|
  | NV oOS Content Graph | `nvoos-content-graph` | `plugins/nvoos-content-graph` | ✅ **reference** for commerce → MCP server **added** (1.0.14) |
  | NV oOS Docs Hub | `nvoos-docs-hub` | `addons/docs-hub` | ✅ **reference** for MCP (0.7.0). ✅ has commerce (checkout port, 0.5.3) |
  | NV oOS Design System | `nvoos-design-system` | `addons/nvoos-design-system` | ❌ → ✅ commerce **added**, ✅ MCP **added** (1.0.3) |
  | NV oOS Forge Bridge | `nvoos-forge-bridge` | `plugins/nvoos-forge-bridge` | ❌ → ✅ commerce **added**, ✅ MCP **added** (0.9.0) |
  | NV oOS Media Studio | `nvoos-media-studio` | `addons/media-studio` | ❌ → ✅ commerce **added**, ✅ MCP **added** (1.0.3) |

- **Related:**
  - `.agents/skills/mcp-ai-wpoos-checkout-integration/SKILL.md` — the proven 5-class commerce stack + port recipe ("port from the docs-hub variant — it is the trimmed, wp.org-clean shape").
  - `.agents/skills/mcp-ai-sdk-v2-server-ops/SKILL.md` — dual-era MCP over Streamable HTTP (2026-07-28 modern / 2025-era legacy), SEP-2243 headers, server-card.
  - `.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md` — Guideline 11 (admin-unbundling), Guideline 6 (external services), PCP gate.
  - `plugins/nvoos-content-graph/docs/commerce-vendor-api.md` — contract v1 (`nvoos-checkout/v1`).
  - `addons/docs-hub/includes/mcp/class-nvoos-docs-hub-mcp.php` — reference MCP JSON-RPC controller.
  - `docs/project/proposals/231-content-graph-continuous-experience-proposal.md` — house format.

- **Implementation plan:** [`232-wporg-plugins-commerce-and-mcp-parity-implementation-plan.md`](./232-wporg-plugins-commerce-and-mcp-parity-implementation-plan.md)
- **Research basis:** §2 — current MCP spec (2026-07-28 Streamable HTTP), WordPress.org Guidelines 6/11, the two live reference implementations, and industry freemium/compliance practice.

---

## 0. Executive summary

The NV oOS standalone plugin family has **two cross-cutting capability gaps** that split the 5 wp.org plugins into "haves" and "have-nots":

1. **Complete-purchase (commerce) gap.** Only **Content Graph** (origin) and **Docs Hub** (port) embed the in-plugin **"Get NV oOS Complete"** purchase flow that calls the vendor checkout API (`nvoos-checkout/v1`: `/session`, `/verify`, `/health`) with **no Stripe keys in the plugin**. **Design System, Forge Bridge and Media Studio have no purchase path** — they cannot sell the Complete bundle from their own settings screen.

2. **MCP-server gap.** Only **Docs Hub** publishes a **standalone, self-hosted MCP endpoint** (`/mcp`, JSON-RPC 2.0 over HTTP + `/.well-known/mcp` discovery documents) that lets any MCP client (Claude, ChatGPT connectors, Cursor, Zed, an aggregator) discover and call its capabilities directly — independent of the NV oOS core plugin. **Content Graph, Design System, Forge Bridge and Media Studio have no MCP surface of their own.**

> **What "connect as an MCP" means here (scope clarification):** it is the Docs Hub pattern — each plugin *is itself* a small MCP server: a stateless JSON-RPC 2.0 endpoint plus `tools/list` / `tools/call`, a well-known server-card discovery document, an admin toggle, and a read-only/write split with rate limiting. It is **not** the NV oOS *core* plugin's MCP bridge (that is a separate, already-shipped surface). See §2.3 and §4.

**Recommendation:** ship a **shared, copy-in "Vendor Commerce" trait/library** and a **shared, copy-in "MCP Server" library** (mirroring how the checkout stack was designed to be ported mechanically — "keep the JS body identical to the origin except prefixes, so future fixes re-sync"). Then apply the libraries to the 3 commerce-less plugins and the 4 MCP-less plugins, in two waves, with **wp.org guideline compliance built into every PR**.

**Effort (rough):** commerce parity ×3 plugins ≈ **3–4 dev-days** (docs-hub port already proved the recipe); MCP parity ×4 plugins ≈ **10–14 dev-days** (each needs a tool surface definition + discovery doc + settings toggle + tests). Total ≈ **13–18 dev-days** across the wave plan.

**Decision requested:** (D-1) confirm the **"standalone MCP server per plugin"** interpretation of "connect as an MCP" (vs. only registering NV oOS-core tools); (D-2) confirm the **shared-library copy-in** approach over a composer monorepo package; (D-3) confirm the **wp.org-guideline posture** (§2.2, §5.3) — free plugin complete without purchase, post-payment install only, vendor host disclosed in `readme.txt == External Services ==`.

---

## 1. Current state (verified against the codebase)

### 1.1 Commerce (Complete purchase) matrix

| Plugin | Checkout stack present? | Where | Notes |
|---|---|---|---|
| Content Graph | ✅ **Origin** | `src/Commerce/{Payments,Vendor,License,Installer}.php`, `src/Rest/CommerceController.php`, `assets/js/content-graph-commerce.js` (1,306 LOC) | 5-class stack; namespaced + slash filters `nvoos_content_graph/payments/*`; legacy AI-addon branch kept. |
| Docs Hub | ✅ **Port** | `includes/checkout/{class-nvoos-docs-hub-checkout*-client,installer,license,rest}.php`, `assets/admin/docs-hub-checkout.{js,css}` | Faithful port; procedural `NV_oOS_Docs_Hub_Checkout*` classes + snake_case filters `nvoos_docs_hub_checkout_*`; legacy-addon paths dropped. |
| Design System | ❌ | — | Has a WooCommerce *integration* (`class-nvoos-nds-integration-woocommerce.php`) — unrelated to selling the Complete bundle. |
| Forge Bridge | ❌ | `includes/claims/class-nvoos-forge-bridge-licence.php` | A *claims/licence* model for forge targets — **not** the vendor checkout stack. No `/payments/*` REST, no modal. |
| Media Studio | ❌ | — | REST only (`includes/rest`, `includes/canvas/*-rest.php`). |

### 1.2 MCP matrix

| Plugin | MCP endpoint? | Where | Tool surface today |
|---|---|---|---|
| Docs Hub | ✅ **Reference** | `includes/mcp/class-nvoos-docs-hub-mcp.php` (controller), `class-nvoos-docs-hub-mcp-tools.php` (tools), `class-nvoos-docs-hub-discovery.php` (server-card), `includes/class-nvoos-docs-hub-routes.php` (rewrites + `maybe_dispatch`) | `search`, `read_page`, `list_pages`, `submit_feedback` (read-only + 1 rate-limited write). |
| Content Graph | ❌ | `src/Rest/Controller.php` (REST only), `src/Tools/*` (NV oOS-core tools via `ToolRegistry`) | 15 tools exist as PHP classes for the core registry; none exposed as an MCP endpoint of this plugin. |
| Design System | ❌ | `includes/tools/class-nvoos-nds-tool-*.php` (8 email-template tools, core hook only) | 8 tools, registered on `wp_mcp_ai_register_tools` only. |
| Forge Bridge | ❌ | `includes/rest/class-nvoos-forge-bridge-*.php` (many REST routes) | REST routes (content/claims/forms/media/redirects/rebuild); no MCP controller. |
| Media Studio | ❌ | `includes/rest/class-nvoos-media-studio-rest.php` (`/health`, `/ai/capabilities`, `/ai/presets`, `/ai/models`, `/ai/generate`, `/ai/import`) | REST only; no MCP controller. |

### 1.3 The route/dispatch pattern Docs Hub uses (to be ported)

Docs Hub's MCP is mounted by **rewrite rules** (not a REST route) so the endpoint is a clean, human URL:

- `add_rewrite_rule( '^mcp/?$', 'index.php?nvoos_docs_route=mcp', 'top' )` + `^\.well-known/mcp(/|\.json|/server-card\.json|/server-cards\.json)?` in `class-nvoos-docs-hub-routes.php`.
- `query_vars` filter registers `nvoos_docs_route`, `nvoos_docs_wellknown`, `nvoos_docs_slug`.
- `template_redirect` priority 0 → `maybe_dispatch()` → reads `php://input` for the `mcp` route, calls `NV_oOS_Docs_Hub_MCP::handle_request( $raw )`, `send()`s the array.
- `NV_oOS_Docs_Hub_Discovery::build_response()` serves the server-card documents and is ETag-cached.
- Toggle: `$settings['mcp_enabled']` (default `true`), sanitized in `class-nvoos-docs-hub-settings.php`, described as *"Publish the read-only Docs MCP endpoint (/mcp) and its discovery documents (/.well-known/mcp)."*

The controller itself (`class-nvoos-docs-hub-mcp.php`, ~260 LOC) is already a **self-contained, reusable** JSON-RPC 2.0 HTTP handler: `initialize` / `notifications/initialized` / `ping` / `tools/list` / `tools/call`, 64 KB body cap, per-IP-hash + per-site rate limiting (`NV_oOS_Docs_Hub_Rate_Limiter::hit('mcp')`), `PROTOCOL_VERSION = '2025-06-18'` with `SUPPORTED_VERSIONS = 2025-06-18/2025-03-26/2024-11-05`.

---

## 2. Research synthesis

### 2.1 The reference implementations (what to copy, what to upgrade)

**Commerce reference — Content Graph (`plugins/nvoos-content-graph/`)**. The 5-class client stack + modal JS/CSS is a **proven, live-on-wp.org** pattern:

```mermaid
sequenceDiagram
    participant WP as Customer WP (free plugin)
    participant V as Vendor checkout API (nvdigitalsolutions.com, holds sk_…)
    participant S as Stripe
    participant G as Complete bundle ZIP (signed, expiring)
    WP->>V: POST /session {product, site_url, addon_version}
    V-->>WP: {client_secret, publishable_key, amount, currency, test_mode, terms_url, refund_policy_url}
    Note over WP,S: Stripe Payment Element iframe — card data never touches WP; buyer ticks ToS consent
    WP->>V: POST /verify {payment_intent, terms_agreed_at, buyer_email, buyer_country}
    V-->>WP: {license_key, download_url (signed, short-lived), addon_version}
    WP->>G: download signed ZIP (manual primary / Plugin_Upgrader convenience)
```

Key properties to preserve in every port:
- **No Stripe keys ship in the plugin.** Publishable key arrives per-session; secret key lives only on the vendor server.
- **Price is display-only client-side;** the vendor amount is authoritative.
- **Already-licensed short-circuit first** — licensed + bundle active → return recorded license with **zero vendor calls** (a second charge must be impossible).
- **Install guard** — refuse when another NV oOS copy exists (duplicate constants/classes fatal), with a `…_skip_base_plugin_detection` filter seam for tests.
- **Only https download URLs** accepted; `_GET`/`_POST` args sanitized; `manage_options` only; per-user transient throttles in **separate** session/verify buckets.
- **Error contract:** vendor 4xx → `424` (showable in-modal, never redirect); transport/5xx → `502` (redirect to filterable product page); `429` stays in-modal.
- **Legacy `/api/licenses/check|activate` read side** validates keys later; `mcp-ai-wpoos-pro` aliases the sold product `nvoos-oos-complete`.

**MCP reference — Docs Hub (`addons/docs-hub/includes/mcp/`)**. The controller + tools + discovery trio is the shape to replicate. Note Docs Hub currently speaks the **2025-06-18** revision (stateless JSON-RPC over HTTP, `application/json` responses, no SSE).

### 2.2 WordPress.org guideline posture (research: Guidelines 6 & 11)

- **Guideline 6 (external services / your service):** a free plugin may call an external service the host's author controls, **provided** the service is a genuine functional component (here: payment + signed download + licence check), is **user-initiated** (opens only on explicit click), does nothing in the background, and the free plugin is **complete without it**. All code that runs inside the plugin must be GPL — the vendor server code (`addons/checkout-api`) is *not* distributed in the wp.org ZIP, so it is off-directory.
- **Guideline 11 (admin unbundling / ads):** an **upsell card on the plugin's own settings page** is acceptable; ad-hoc upsells are fine if they stay in-bound (no dashboard hijack, no nags on unrelated screens, no bundling of third-party products).
- **Guideline 1 (GPL):** all plugin code, images, third-party libs remain GPLv2+/GPLv3; this is unchanged by adding a checkout client.
- **Stripe.js CDN (`js.stripe.com`)** is the one apparent Guideline-8 tension. Content Graph's live presence on the directory establishes the accepted answer: payment elements are an accepted service exception; the plugin **injects Stripe.js on demand only when the modal opens** (never enqueued with the settings page), so merely visiting settings contacts no third party.
- **`readme.txt == External Services ==`** must gain a **checkout block** listing every host and data sent: the vendor checkout server (product, site URL, intent id, buyer email/country, consent timestamp), `js.stripe.com` (browser-side, on-demand), and the ZIP-download host (`github.com` fallback / vendor signed URL). Wording: *user-initiated only, opens only on click, nothing in the background, free plugin complete without it.*
- **`WPORG-REVIEW-COMMERCE-NOTES.md`** at the plugin root (excluded from the ZIP by existing distignore) pre-answers: why a free plugin installs another plugin (post-payment only, manual download is primary), where the paid plugin is distributed (off-directory, signed expiring URLs), and that the free plugin is not a demo.
- **PCP gate stays clean (0 blocking errors)** — the checkout adds no findings.

### 2.3 MCP standard (research: 2026-07-28 Streamable HTTP + SEP-1649/2127)

The MCP spec has moved; the **2026-07-28 revision** matters for how we build the contact endpoint:

| Concern | 2025-era (Docs Hub today) | 2026-07-28 (current) | Implication for the ports |
|---|---|---|---|
| Negotiation | `initialize` + `params.protocolVersion` | **`server/discover`** (no `initialize`); `initialize` remains a legacy handshake | Advertise **both**: keep `initialize` for 2025 clients, add `server/discover` + `supportedVersions` listing modern revisions. |
| Transport | stateless POST, `application/json` | **single POST endpoint**, response is `application/json` **or** `text/event-stream`; GET stream removed | Keep returning `application/json` (tools are fast/stateless); **never** return a JSON body to an SSE-only `GET` — return **`405`**. |
| Per-request identity | sessionless | **`params._meta` envelope** + **SEP-2243 headers** (`MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name`); headers must equal body | Validate all three; `Mcp-Name` may be Base64 (`=?base64?…?=`) — decode before comparing. |
| List/discover cache hints | not present | `ttlMs` + `cacheScope` (`public`/`private`) required on list/discover results | Add both to `tools/list`, `server/discover`, `server-card` discovery. |
| Discovery | `/.well-known/mcp` docs | **MCP Server Cards** (SEP-2127): `<streamable-http-url>/server-card` recommended; SEP-1649 `.well-known` | Docs Hub already serves `/.well-known/mcp{,/.json,/server-card.json,/server-cards.json}` — **extend** with `server-card` at the endpoint path + `ttlMs`/`cacheScope`. |
| Security | rate-limited per IP hash | **MUST** validate `Origin` on all connections (403 on bad origin), **MUST** auth all connections where writes exist | Add `Origin` validation; keep read-only tools unauthenticated, gate write tools behind a capability/rate-limit. |
| `tools/call` error shape | in-band `isError:true` result; unknown tool → `-32602` | same (unknown tool is `-32602` **HTTP 200**, not a transport error) | Preserve exact semantics in the shared library. |

**What "connect as an MCP" means (re-stated for D-1):** the **Docs Hub pattern** — the plugin publishes its *own* MCP endpoint + discovery so external MCP clients can connect directly, with no NV oOS core plugin required. This is distinct from the NV oOS core's MCP bridge (which already lists the core's ~1,769 tools) and from registering tools on `wp_mcp_ai_register_tools` (which only works when the core is active). The proposal targets **the Docs Hub pattern for all 5**.

---

## 3. The gap, precisely

### 3.1 Commerce gap (3 plugins)

**Design System, Forge Bridge, Media Studio** have:
- no `…Checkout` / `…Commerce` class stack,
- no `POST /payments/session|verify` + `GET /payments/health` REST namespace of their own,
- no purchase-modal JS/CSS or upsell card on the settings page,
- no `WPORG-REVIEW-COMMERCE-NOTES.md`,
- no `== External Services ==` checkout block.

They each *do* have a natural settings/admin screen where the upsell card belongs (Design System: `class-nvoos-nds-admin-page.php`; Media Studio: settings admin; Forge Bridge: its settings page).

### 3.2 MCP gap (4 plugins)

**Content Graph, Design System, Forge Bridge, Media Studio** have:
- no `/mcp` rewrite + `maybe_dispatch` controller,
- no `…_MCP` JSON-RPC handler / `…_MCP_Tools` registry,
- no `/.well-known/mcp` server-card discovery,
- no `mcp_enabled` setting,
- no shared "MCP server" library.

They each *do* have a **ready-made capability surface** to expose as MCP tools:

| Plugin | Candidate MCP tools (read-only first, writes gated) |
|---|---|
| Content Graph | `query_graph`, `get_node`, `get_neighbors`, `get_community`, `graph_stats`, `content_gaps`, `god_nodes`, `shortest_path`, `retrieve_context`, `list_remote_sources` (reuse `src/Tools/*`) |
| Design System | `list_tokens`/`get_token`, `audit_contrast`, `list_email_templates`, `preview_email_template`, `audit_email_template`, `export_email_template` (reuse `includes/tools/*`) |
| Forge Bridge | `health_status`, `list_claims`, `get_claim`, `list_redirects`, `media_inventory`, `get_colours`, `list_listings` (read-only projections of the REST routes; keep rebuild/forms/media write tools behind capability) |
| Media Studio | `list_ai_capabilities`, `list_presets`, `list_models`, `health` (read-only projections of `includes/rest/*`) |

---

## 4. Proposed architecture — two shared, copy-in libraries

Following the checkout skill's own guidance — *"port from the docs-hub variant (it is the trimmed, wp.org-clean shape)"* and *"keep the JS body identical to the origin except prefixes, so future fixes re-sync mechanically"* — we do **not** invent a monorepo composer package. We ship **two small, namespaced-but-identical, copy-in libraries** and mechanically apply them per plugin.

### 4.1 Library A — "Vendor Commerce" (complete-purchase client)

Port the **docs-hub variant** (already trimmed of the legacy AI-addon branch) into a canonical folder, e.g. `plugins/shared/commerce/` (or a template folder under `docs/project/`), with this shape per plugin:

```
includes/checkout/
  class-<prefix>-checkout.php            # config (vendor URL, price, versions, legal URLs, EU-27)
  class-<prefix>-checkout-client.php     # wp_remote_post/get: session, verify, health
  class-<prefix>-checkout-license.php    # autoload-free option; no card/secret
  class-<prefix>-checkout-installer.php  # download_url + Plugin_Upgrader + activate; install guard
  class-<prefix>-checkout-rest.php       # /payments/session|verify|health; manage_options; throttles
  class-<prefix>-checkout-plugin.php     # wires hooks + settings toggle
assets/admin/
  <prefix>-checkout.js  (≈1,300 LOC, vanilla; Stripe.js injected on-demand)
  <prefix>-checkout.css
```

**Per-plugin rename checklist (mechanical, proven):**
1. `nvoos-dh- → nvoos-<slug>-`, config object name, `sessionStorage` key (`nvoosDhPendingIntent → nvoos<X>PendingIntent`), upsell button class (`nvoos-docs-hub-buy-complete → nvoos-<slug>-buy-complete`).
2. Keep the JS body **identical** except prefixes; plugin-specific i18n ships from the PHP localize block; strings for features the target never sold are localized as `''` (JS skips empty steps).
3. CSS: extract the "Addon purchase modal" block and rename; accept that some `nvoos-<x>-*` classes are intentionally unstyled (parity, not a gap).
4. **Localize name must match the JS global exactly** — the docs-hub gotcha (`NVOOS_DH_CHECKOUT` vs `window.nvoosDocsHubCheckout` mismatch silently 404'd checkout). Ship the regression test that asserts localize payload ↔ JS global ↔ absence of old name.
5. Upsell card after the settings form's `submit_button()`, gated on bundle NOT active — adapt the last copy clause to the plugin's domain.

**Per-plugin knobs (all filterable, prefix `nvoos_<slug>_checkout_*`):** vendor API URL, price cents (display-only), addon/base version pins, zip/fallback URL, terms/refund/roadmap/changelog URLs, support email, EU-27 list, `purchase_payload()`.

**Vendor-side:** `addons/checkout-api` already accepts product `nvoos-oos-complete` (and legacy `nvoos-content-graph-ai`). **No vendor change needed** — every client sends `product: nvoos-oos-complete` + `site_url` + `addon_version`.

### 4.2 Library B — "MCP Server" (Docs Hub pattern, upgraded to dual-era)

Port `class-nvoos-docs-hub-mcp.php` + `class-nvoos-docs-hub-mcp-tools.php` + the discovery builder into a canonical folder, upgraded per §2.3. Per plugin:

```
includes/mcp/
  class-<prefix>-mcp.php            # JSON-RPC 2.0 controller: initialize/server/discover/ping/tools/list/tools/call
  class-<prefix>-mcp-tools.php      # definitions() + call() for this plugin's capability surface
  class-<prefix>-mcp-discovery.php  # /.well-known/mcp + server-card(.json) + server-cards(.json)
includes/
  class-<prefix>-mcp-routes.php     # add_rewrite_rule(^mcp), query_vars, template_redirect→dispatch; GET-SSE→405
```

**Controller contract (shared, verbatim from docs-hub + upgrades):**
- `PROTOCOL_VERSION` modern (`2026-07-28`), `SUPPORTED_VERSIONS = [2026-07-28, 2025-11-25, 2025-06-18, 2025-03-26, 2024-11-05]`.
- `initialize` (legacy) + `server/discover` (modern, returns `supportedVersions`, `resultType:"complete"`).
- Validate `MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name` (decode `=?base64?…?=`); mismatches → `400 -32020`.
- `tools/list` + `server/discover` carry `ttlMs` + `cacheScope` (`public` for read-only catalogues; `private` if it varies by auth).
- `Origin` validation on all connections (403 on bad origin); read-only tools unauthenticated, write tools capability/rate-limit gated.
- `GET /mcp` with `Accept: text/event-stream` → **`405`** (never a JSON body).
- Unknown tool → `-32602` **HTTP 200**; request body > 64 KB → `413`; rate-limited → `429` + `Retry-After`.
- `mcp_enabled` setting (default `true`), sanitized; description *"Publish the read-only MCP endpoint (/mcp) and its discovery documents (/.well-known/mcp)."*

**Tool-surface rule:** expose **read-only** tools by default; any write tool must declare `annotations.destructiveHint` and be gated (capability + rate limit), exactly as Docs Hub's `submit_feedback` is. The tool `inputSchema` mirrors the plugin's existing REST/tool args so no new attack surface is invented.

**Discovery documents** per plugin (extending Docs Hub's): `/.well-known/mcp`, `/.well-known/mcp.json`, `/.well-known/mcp/server-card.json`, `/.well-known/mcp/server-cards.json`, and the new `<endpoint>/server-card` (SEP-2127 recommended). Each server-card lists `url`, `transport: "http"`, `authentication`, `capabilities`, `tools` (definitions), `version`.

### 4.3 Cross-cutting: register the plugin's tools with NV oOS core too

Ports must **not** break the existing `wp_mcp_ai_register_tools` registration (Design System already does this). The standalone MCP endpoint is **additive** — it works with or without the NV oOS core plugin, exactly as Docs Hub does.

---

## 5. Per-plugin work plan

### 5.1 Commerce parity (3 plugins) — Wave C

| Plugin | Settings surface for upsell card | Notes |
|---|---|---|
| Design System | `includes/admin/class-nvoos-nds-admin-page.php` (after `submit_button()`) | Domain copy: *"…design tokens, brand kit, DTCG interchange, email templates and agent memory."* |
| Forge Bridge | its settings page | Do **not** confuse with the existing `licence` claims class — this is the vendor checkout client, separate option namespace. |
| Media Studio | its settings admin + REST `/health` already exists | Domain copy: *"…AI generation, brand-lock, provenance, and agent memory."* |

Each: copy Library A → rename → add upsell card → add settings toggle (e.g. `…_complete_enabled` or render-on-settings) → add `WPORG-REVIEW-COMMERCE-NOTES.md` → add `== External Services ==` block → PCP gate → tests (throttle, already-licensed zero-HTTP, install-conflict, upsell render).

### 5.2 MCP parity (4 plugins) — Wave M

| Plugin | Namespace / route | Tool surface |
|---|---|---|
| Content Graph | `nvoos-content-graph/v1` REST already; add `/mcp` rewrite + controller | 10 read-only graph tools, reusing `src/Tools/*` logic |
| Design System | `/mcp` rewrite + controller | tokens/contrast + email-template tools, reusing `includes/tools/*` |
| Forge Bridge | `/mcp` rewrite + controller | read-only projections of `includes/rest/*`; write tools gated |
| Media Studio | `/mcp` rewrite + controller | `health`, `ai/capabilities`, `ai/presets`, `ai/models` |

Each: copy Library B → rename → define tool surface → add `mcp_enabled` setting + admin toggle + copy-able endpoint URL → add discovery docs → add `Origin` validation → tests (initialize + server/discover + tools/list + tools/call + one ladder rejection + write-auth fail-closed).

### 5.3 Documentation & compliance (every PR)

- `readme.txt == External Services ==` checkout block (commerce ports) — host + data sent + user-initiated wording.
- `WPORG-REVIEW-COMMERCE-NOTES.md` (commerce ports) — pre-answered wp.org review questions.
- `readme.txt == Description / FAQ ==` MCP note (MCP ports) — *"Connect any MCP client to `https://<site>/mcp`; read-only by default."*
- Regenerate the plugin's POT in the same PR (one-off `wordpress:cli` container, `php -d memory_limit=1G $(which wp) i18n make-pot …`; verify no strings lost via `comm -23`).
- PCP gate clean (0 blocking errors) on every plugin.

---

## 6. Risks, open questions, alternatives

| # | Risk / question | Mitigation |
|---|---|---|
| R1 | **Scope of "connect as an MCP"** — does the user mean the Docs Hub standalone MCP server, or only "register tools on the NV oOS core MCP bridge"? | **D-1** confirms standalone per-plugin server (this proposal). The core-hook registration is already done for Design System and preserved for others. |
| R2 | **Shared library drift** — copy-in libraries can diverge. | Keep JS/PHP bodies byte-identical except prefixes (the checkout skill's proven rule) + add a cross-plugin diff check in CI/review. |
| R3 | **MCP spec drift** — 2026-07-28 dual-era is newer than Docs Hub's 2025-06-18 controller. | Library B ships dual-era (initialize + server/discover) and the `405`-on-SSE-GET fix; Docs Hub can be upgraded to the same library in a follow-up (out of scope here, but the library is the destination). |
| R4 | **wp.org rejection of the checkout surface** (Guideline 8/CDN, Guideline 11 upsell). | Content Graph is already live on the directory with this exact surface — cite it; disclose Stripe.js in `== External Services ==`; keep the free plugin complete without purchase; user-initiated only. |
| R5 | **A second charge** (buyer buys twice). | Already-licensed short-circuit first: licensed + bundle active → return recorded license with **zero vendor calls**. |
| R6 | **Install conflict** (second NV oOS copy → fatal). | Install guard: `defined('WP_MCP_AI_VERSION')` fast-path + `KNOWN_BASE_PLUGINS` disk scan + `…_skip_base_plugin_detection` filter for tests. |
| R7 | **Write-tool abuse on the MCP endpoint.** | Read-only by default; writes gated behind capability + per-IP rate limit; `Origin` validation; strict `inputSchema`; Capability-checked handlers. |
| R8 | **Version pins** (`DEFAULT_ADDON_VERSION` / `DEFAULT_BASE_VERSION`) drifting from releases. | Fallbacks only — vendor `/verify` payload is authoritative; keep pins in lockstep with release tags. |

**Alternatives considered:** (a) a composer monorepo package shared by all plugins — rejected for wp.org ZIP simplicity (each plugin must be self-contained) and because the checkout skill explicitly prescribes copy-in porting; (b) embedding only the NV oOS-core MCP bridge — rejected because it couples every worker plugin to the core plugin being installed (D-1); (c) an external SaaS MCP gateway — rejected as unnecessary: each plugin is a tiny stateless JSON-RPC server.

---

## 7. Success criteria

- [ ] **All 5 plugins** expose a "Get NV oOS Complete" purchase path from their own settings screen, with no Stripe keys in the plugin, an already-licensed short-circuit, an install guard, a wp.org commerce compliance pack, and passing tests.
- [ ] **All 5 plugins** publish a `/mcp` JSON-RPC endpoint + `/.well-known/mcp` discovery documents with an admin toggle, a read-only-by-default tool surface, `Origin` validation, and dual-era (2026-07-28 + 2025-era) negotiation.
- [ ] PCP gate clean (0 blocking errors) on all 5 plugins.
- [ ] `== External Services ==` + `WPORG-REVIEW-COMMERCE-NOTES.md` present on all commerce ports; MCP described in `readme.txt`.
- [ ] POT regenerated, no strings lost, in the same PR as each port.
- [ ] Cross-plugin library diff check is green (bodies identical except prefixes).

---

## 8. Decision requested

1. **D-1** — Confirm "connect as an MCP" = the **Docs Hub standalone per-plugin MCP server** pattern (not only core-bridge tool registration).
2. **D-2** — Confirm **copy-in shared library** approach (Library A commerce, Library B MCP) over a composer package.
3. **D-3** — Confirm the **wp.org-guideline posture** (§2.2, §5.3): free plugin complete without purchase, post-payment install only, vendor host + Stripe.js disclosed in `== External Services ==`.
