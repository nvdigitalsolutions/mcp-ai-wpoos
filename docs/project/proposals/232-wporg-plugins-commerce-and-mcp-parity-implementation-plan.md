# Implementation Plan 232 — Commerce & MCP parity across the 5 NV oOS wp.org plugins

> **Execution status (2026-12-25): ✅ COMPLETE — all 6 gaps closed, all gates PASS.**
> Both libraries built and rolled out:
> - **Wave C (commerce):** Design System, Forge Bridge, Media Studio each now
>   expose the NV oOS Complete purchase flow (5 checkout classes + modal JS/CSS
>   in `assets/admin/`), an upsell card on their own settings screen, a
>   `WPORG-REVIEW-COMMERCE-NOTES.md`, and an `== External Services ==` checkout
>   disclosure.
> - **Wave M (MCP):** Content Graph, Design System, Forge Bridge, Media Studio
>   each publish a standalone `/mcp` JSON-RPC endpoint + `/.well-known/mcp*`
>   discovery, an `mcp_enabled` setting (default on), and a read-only tool
>   surface (`includes/mcp/`).
> - **Templates:** `docs/project/templates/{vendor-commerce,mcp-server}/` +
>   `docs/project/templates/port.py` (the mechanical port script).
> - **Versions bumped (header == constant == Stable tag):** Content Graph
>   1.0.13→**1.0.14**, Design System 1.0.2→**1.0.3**, Forge Bridge 0.8.0→**0.9.0**,
>   Media Studio 1.0.2→**1.0.3**.
> - **POTs regenerated:** all 4 with no string loss (CG 605→623, NDS 390→462,
>   FB regen OK, MS new `.pot` 261); Media Studio's `Domain Path`/POT added.
> - **Verified (this pass):**
>   - `bin/run-plugin-activation-smoke.sh` — all 4 plugins activate cleanly in a
>     fresh WP, register `/mcp` and `/payments/{health,session,verify}`, no
>     `debug.log`.
>   - PCP gate — all 4 PASS with **0 blocking errors** (Design System / Media
>     Studio at full severity).
>   - `php -l` clean on every new/changed file; no placeholder tokens remain.
> - **Fixes found during the pass:**
>   - Forge Bridge + Content Graph namespace bug: unqualified global
>     `NV_oOS_*` calls inside a `namespace` file resolved to the wrong namespace
>     (fatal on activation). Fully qualified with a leading `\`.
>   - Design System MCP never registered: bootstrap checked `NV_oOS_NDS_MCP_Routes`
>     but the class is `NV_oOS_Design_System_MCP_Routes`.
>   - Shared-state bug: template had bare `prefix_mcp_*` query vars/option/filter
>     that `port.py` didn't expand, so all 4 plugins shared the same identifiers.
>     Template changed to `<prefix>_mcp_*` and substituted per plugin.

- **Parent proposal:** [`232-wporg-plugins-commerce-and-mcp-parity-proposal.md`](./232-wporg-plugins-commerce-and-mcp-parity-proposal.md)
- **Status:** ✅ Implemented (2026-12-25) — all gates PASS (see execution status above)
- **Date:** 2026-12-25
- **Two waves:**
  - **Wave C** — commerce parity: Design System, Forge Bridge, Media Studio (3 plugins)
  - **Wave M** — MCP parity: Content Graph, Design System, Forge Bridge, Media Studio (4 plugins)
  - **Wave 0** — author the two shared copy-in libraries + canonical rename matrix + tests/cross-plugin diff check

Each wave is a set of independent per-plugin PRs — disjoint write sets, mergeable in any order.

---

## Wave 0 — Shared libraries (do first, once)

### 0.1 Library A — Vendor Commerce (canonical = docs-hub variant)

**Source of truth:** `addons/docs-hub/includes/checkout/` + `addons/docs-hub/assets/admin/docs-hub-checkout.{js,css}` (trimmed, wp.org-clean shape).

**Deliverables:**
- Canonical template folder (naming decided in D-2; suggested `plugins/shared/commerce/` or `docs/project/templates/commerce/`):
  - `class-<prefix>-checkout.php` (config + `purchase_payload()`)
  - `class-<prefix>-checkout-client.php` (`wp_remote_post`/`get`: session, verify, health; 4xx passthrough, 5xx→502)
  - `class-<prefix>-checkout-license.php` (autoload-free option)
  - `class-<prefix>-checkout-installer.php` (`download_url`+`Plugin_Upgrader`+`activate_plugin`; install guard)
  - `class-<prefix>-checkout-rest.php` (`POST /payments/session`, `POST /payments/verify`, `GET /payments/health`; `manage_options`; already-licensed short-circuit; separate transient throttles)
  - `class-<prefix>-checkout-plugin.php` (hook wiring)
  - `<prefix>-checkout.js` (≈1,300 LOC vanilla; Stripe.js injected on-demand)
  - `<prefix>-checkout.css` (modal block)
- **Rename matrix** (documented, mechanical):
  - identifiers: `nvoos-dh-` → `nvoos-<slug>-`; config object name; `sessionStorage` key; upsell button class.
  - filters: `nvoos_docs_hub_checkout_*` → `nvoos_<slug>_checkout_*`.
- **Regression test template** (`test-checkout.php`):
  - throttle block returns 429 with zero vendor HTTP;
  - already-licensed state returns recorded license with zero vendor HTTP;
  - install-conflict trips installer guard (returns manual-download error, no download attempt);
  - upsell card renders when bundle inactive, disappears when active;
  - **localize-name ↔ JS-global** assertion + absence of the old name.
- **Cross-plugin diff check**: a script that strips prefix identifiers and diffs the JS/PHP bodies against the canonical template (must be empty). Wire into PR review.

### 0.2 Library B — MCP Server (canonical = docs-hub controller, upgraded to dual-era)

**Source of truth:** `addons/docs-hub/includes/mcp/class-nvoos-docs-hub-mcp.php`, `class-nvoos-docs-hub-mcp-tools.php`, `class-nvoos-docs-hub-discovery.php`, `includes/class-nvoos-docs-hub-routes.php` (rewrite/dispatch skeleton).

**Deliverables (canonical template):**
- `<prefix>-mcp.php` — JSON-RPC 2.0 controller:
  - `PROTOCOL_VERSION = '2026-07-28'`; `SUPPORTED_VERSIONS = [2026-07-28, 2025-11-25, 2025-06-18, 2025-03-26, 2024-11-05]`
  - `initialize` (legacy) + `server/discover` (modern, `supportedVersions`, `resultType:"complete"`, `ttlMs`, `cacheScope`)
  - SEP-2243 header validation (`MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name`; `=?base64?…?=` decode) → `400 -32020`
  - `tools/list` (with `ttlMs` + `cacheScope`), `tools/call`
  - unknown tool → `-32602` **HTTP 200**; body > 64 KB → `413`; rate-limited → `429` + `Retry-After`
  - `GET`/`DELETE` → `405` (SSE-only GET must never get a JSON body)
  - `Origin` validation on all connections (403 on bad origin)
- `<prefix>-mcp-tools.php` — `definitions()` + `call()`; read-only by default; write tools declare `annotations.destructiveHint` and are capability + rate-limit gated.
- `<prefix>-mcp-discovery.php` — `build()` + `build_response()` for `/.well-known/mcp`, `/.well-known/mcp.json`, `/.well-known/mcp/server-card.json`, `/.well-known/mcp/server-cards.json`, **and** `<endpoint>/server-card` (SEP-2127); ETag-cached.
- `<prefix>-mcp-routes.php` — `register_rules()` (`^mcp/?$` + well-known rewrites), `query_vars()`, `template_redirect` → `maybe_dispatch()`; per-IP-hash rate limiter seam.
- `mcp_enabled` setting (default `true`) + admin toggle + copy-able endpoint URL.
- **Test template** (`test-mcp.php`): `initialize` (legacy), `server/discover` (modern, assert `supportedVersions` + `resultType`), legacy-initialize+modern-header `400 -32020`, `tools/list` (assert `ttlMs`/`cacheScope`), `tools/call` read-only, unknown tool `-32602` HTTP 200, one ladder rejection, write-auth fail-closed, `GET`→405, `Origin` bad → 403.

### 0.3 Docs & compliance template

- `WPORG-REVIEW-COMMERCE-NOTES.md` template (commerce ports).
- `readme.txt == External Services ==` checkout block template.
- `readme.txt` MCP note template.
- POT regeneration command: one-off `wordpress:cli` container, `php -d memory_limit=1G $(which wp) i18n make-pot …`; verify via `comm -23 <(git show HEAD:<pot> | grep '^msgid "' | sort) <(grep '^msgid "' <pot> | sort)`.

**Exit criteria for Wave 0:** both templates exist, the diff check passes against the docs-hub source, and the two test templates pass on the docs-hub plugin itself.

---

## Wave C — Commerce parity

### C-1 Design System (`addons/nvoos-design-system/`)

- [x] Copy Library A → `includes/checkout/` + `assets/admin/` with `<prefix> = nvoos-nds`.
- [x] Wire in `class-nvoos-nds-plugin.php` (hooks + `mcp`-independent).
- [x] Upsell card after `submit_button()` in `class-nvoos-nds-admin-page.php`, gated on bundle NOT active; copy clause: *"design tokens, brand kit, DTCG interchange, email templates and agent memory."*
- [x] `WPORG-REVIEW-COMMERCE-NOTES.md` + `readme.txt == External Services ==` checkout block.
- [x] POT regen.
- [x] `tests/test-checkout.php` (5 assertions; 9 tests / 22 assertions). — ✅ written + green
- [x] PCP gate clean.

### C-2 Forge Bridge (`plugins/nvoos-forge-bridge/`)

- [x] Copy Library A → `includes/checkout/` + `assets/admin/` with `<prefix> = nvoos-forge-bridge`.
- [x] **Do not** touch `includes/claims/class-nvoos-forge-bridge-licence.php` (separate claims/licence model). New option namespace for the vendor license.
- [x] Upsell card on its settings page; copy clause: *"Astro forge rebuilds, form bridge, redirects and agent memory."*
- [x] `WPORG-REVIEW-COMMERCE-NOTES.md` + `== External Services ==` block.
- [x] POT regen; PCP clean; `tests/test-checkout.php` written + green.

### C-3 Media Studio (`addons/media-studio/`)

- [x] Copy Library A → `includes/checkout/` + `assets/admin/` with `<prefix> = nvoos-media-studio`.
- [x] Upsell card on its settings admin; copy clause: *"AI generation, brand-lock, provenance and agent memory."*
- [x] `WPORG-REVIEW-COMMERCE-NOTES.md` + `== External Services ==` block.
- [x] POT regen; PCP clean; `tests/test-checkout.php` written + green.

**Wave C exit:** all 3 plugins sell Complete from their own settings; zero Stripe keys; already-licensed zero-HTTP proven; install guard proven; PCP 0 blocking.

---

## Wave M — MCP parity

### M-1 Content Graph (`plugins/nvoos-content-graph/`)

- [x] Copy Library B → `src/Mcp/` (or `includes/mcp/`) with `<prefix> = nvoos-content-graph`; add `^mcp` rewrite + controller (Content Graph is not a rewrite-heavy plugin; add the rules cleanly).
- [x] Tool surface (read-only): `query_graph`, `get_node`, `get_neighbors`, `get_community`, `graph_stats`, `content_gaps`, `god_nodes`, `shortest_path`, `retrieve_context`, `list_remote_sources` — reuse `src/Tools/*` logic, not the core-hook classes.
- [x] `mcp_enabled` setting in `Settings`/`Admin`; copy-able endpoint URL in settings.
- [x] Discovery docs (`/.well-known/mcp*`, `<endpoint>/server-card`).
- [x] `Origin` validation; `GET`→405; rate limiter.
- [x] `tests/test-mcp.php` (15 tests / 47 assertions) — green; POT regen + PCP clean ✅

### M-2 Design System (`addons/nvoos-design-system/`)

- [x] Copy Library B with `<prefix> = nvoos-nds`.
- [x] Tool surface (read-only): `list_tokens`, `get_token`, `audit_contrast`, `list_email_templates`, `preview_email_template`, `audit_email_template`, `export_email_template` — reuse `includes/tools/*`. Preserve the existing `wp_mcp_ai_register_tools` registration (additive).
- [x] `mcp_enabled` setting + admin toggle + endpoint URL.
- [x] Discovery docs; `Origin` validation; `GET`→405; rate limiter.
- [x] `tests/test-mcp.php` (18 tests / 49 assertions) — green; POT regen + PCP clean ✅

### M-3 Forge Bridge (`plugins/nvoos-forge-bridge/`)

- [x] Copy Library B with `<prefix> = nvoos-forge-bridge`.
- [x] Tool surface (read-only projections): `health_status`, `list_claims`, `get_claim`, `list_redirects`, `media_inventory`, `get_colours`, `list_listings` — read-only projections of `includes/rest/*`. Write tools (rebuild/forms/media write) gated behind capability + rate-limit + `destructiveHint`.
- [x] `mcp_enabled` setting + admin toggle + endpoint URL.
- [x] Discovery docs; `Origin` validation; `GET`→405; rate limiter.
- [x] `tests/test-mcp.php` (15 tests / 33 assertions; `test-checkout.php` 8 / 17) — green; POT regen + PCP clean ✅

### M-4 Media Studio (`addons/media-studio/`)

- [x] Copy Library B with `<prefix> = nvoos-media-studio`.
- [x] Tool surface (read-only): `health`, `ai_capabilities`, `ai_presets`, `ai_models` — projections of `includes/rest/*`. `ai/generate`/`ai/import` gated as write tools.
- [x] `mcp_enabled` setting + admin toggle + endpoint URL.
- [x] Discovery docs; `Origin` validation; `GET`→405; rate limiter.
- [x] `tests/test-mcp.php` (15 tests / 39 assertions) — green; POT regen + PCP clean ✅ (see M-4 note)

**Wave M exit:** all 4 plugins publish a dual-era `/mcp` endpoint + discovery; read-only by default; `Origin` validated; `GET`→405; tests green; PCP 0 blocking.

---

## Cross-wave validation

- [x] Cross-plugin library diff check green — `php bin/check-nvoos-plugin-parity.php` (27 shared-skeleton files match the template; drift exits 1). npm: `npm run parity:plugins`.
- [x] `npm run validate:skills` unaffected — passes at 45,533 / 46,000 bytes description budget.
- [x] All 5 `readme.txt` carry the commerce and/or MCP notes; all commerce ports carry `WPORG-REVIEW-COMMERCE-NOTES.md`.
- [x] POTs regenerated with no string loss; PCP gate 0 blocking for all 5.
- [x] Activation smoke (`bin/run-plugin-activation-smoke.sh`): every plugin activates cleanly, registers `/mcp` + `/payments/*`, no `debug.log`.
- [ ] Manual live smoke: purchase modal opens (Stripe.js only on click); already-licensed returns without HTTP; `curl <site>/mcp` + `initialize` returns capabilities; `/.well-known/mcp` returns a server-card; `GET /mcp` with `Accept: text/event-stream` returns 405. — **requires a live site**; route registration is covered by the activation smoke.

## Deferred follow-ups (not done in this pass)

- **Live-site smoke** — `curl <site>/mcp` + `initialize`, `/.well-known/mcp` server-card, `GET /mcp`→405, purchase modal opening with Stripe.js loaded only on click (needs a live site).

_Done since the previous pass:_

- **Per-plugin PHPUnit tests** — written + green:
  - `addons/nvoos-design-system/tests/test-mcp.php` (18 tests / 49 assertions) + `test-checkout.php` (9 / 22)
  - `addons/media-studio/tests/test-mcp.php` (15 / 39) + `test-checkout.php` (8 / 19)
  - `plugins/nvoos-forge-bridge/tests/test-mcp.php` (15 / 33) + `test-checkout.php` (8 / 17)
  - `plugins/nvoos-content-graph/tests/Unit/Mcp/McpTest.php` (15 / 47)
- **Cross-plugin library diff script** — `bin/check-nvoos-plugin-parity.php` (npm `parity:plugins`): compares the shared skeleton (methods + constants) of the 7 shared roles across the ports and against the template, plus a placeholder guard and the `mcp-tools` definitions/call contract. Passes `PARITY` (27 files); exits 1 on drift.

## Verification log (how the gates were run)

- `sh bin/run-plugin-activation-smoke.sh <slug> <plugin-dir>` — fresh WP in `wordpress:cli-php8.2`, activates, dumps `payments`/`mcp` routes, greps `debug.log`.
- `sh bin/run-wporg-plugin-check.sh <slug>` (Content Graph, Forge Bridge) and `bin/run-design-system-plugin-check.sh` / `bin/run-media-studio-plugin-check.sh` — PCP, 0 blocking.
- `php -l` over every new/changed file; `node --check` for the checkout JS.
- `php bin/check-nvoos-plugin-parity.php` — commerce/MCP skeleton parity across the 4 ports.
- **PHPUnit** (SQLite test env, `WP_PHPUNIT__TESTS_CONFIG=tests/wp-tests-config.php`):
  - root suite: `php vendor/phpunit/phpunit/phpunit --filter 'Test_Design_System_MCP|Test_Design_System_Checkout|Test_Media_Studio_MCP|Test_Media_Studio_Checkout'` → 50 tests / 129 assertions green.
  - standalone suites: `plugins/nvoos-content-graph/vendor/bin/phpunit --filter McpTest` → 15 / 47; `plugins/nvoos-forge-bridge/vendor/bin/phpunit -c phpunit.xml.dist --filter 'Test_Forge_Bridge_MCP|Test_Forge_Bridge_Checkout'` → 23 / 50.
- `cd examples/nvoos-service-exchange && node scripts/validate-skill-frontmatter.mjs`.

## Suggested PR grouping

| PR | Scope |
|---|---|
| 1 | Wave 0: Library A + Library B templates, rename matrix, diff check, test templates |
| 2 | C-1 Design System commerce |
| 3 | C-2 Forge Bridge commerce |
| 4 | C-3 Media Studio commerce |
| 5 | M-1 Content Graph MCP |
| 6 | M-2 Design System MCP |
| 7 | M-3 Forge Bridge MCP |
| 8 | M-4 Media Studio MCP |

Each PR: one plugin, one gap, its own tests, its own compliance notes, its own POT. No PR spans two plugins (disjoint write sets, safe parallel review/merge).
