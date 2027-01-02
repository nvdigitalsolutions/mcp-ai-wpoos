---
type: Skill
name: mcp-ai-wpoos-content-graph-spa
description: "Operational guide for the NV oOS Content Graph ↔ Pro SPA surface — the knowledge-graph page, vendored explorer sync, the nvoos-content-graph/v1 REST + bearer-auth contract, the visual-config route and the content-graph CI workflows. Use when updating the graph page, re-syncing the vendored explorer, extending the REST/auth surface, or fixing Content Graph CI failures."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# NV oOS Content Graph ↔ SPA Surface

Operational guide for the knowledge-graph page shipped by PR #6998
(2026-10-10). The companion proposal for npm packaging the shared pieces is
`docs/project/proposals/065-content-graph-npm-packages-proposal.md`.

## When to use this skill

- Updating the `#/knowledge-graph` page (spa-v2 or the standalone Vite app)
- Re-syncing the vendored explorer after `plugins/nvoos-content-graph/assets/js/`
  changes upstream
- Adding/extending the plugin's REST routes or auth for headless clients
- Triaging "PHPUnit Content Graph" / "Build Content Graph Plugin" CI failures
- Answering "does the SPA graph page work on site X" / "what auth modes does it need"

Shared mechanics live in the sibling skills: porting/UI/testing gotchas in
`mcp-ai-wpoos-spa-ui` (vendored-upstream section), the plugin's PHPUnit
Docker recipe in `mcp-ai-wpoos-test-suite` (standalone plugin suites section).

## Surface map

| Piece | Location |
|---|---|
| Canonical explorer JS/CSS | `plugins/nvoos-content-graph/assets/js/{content-graph-admin,content-graph-theme,content-graph-icons}.js` + `assets/css/content-graph-admin.css` |
| 3D lens (1.3.0, admin explorer only) | `plugins/nvoos-content-graph/assets/js/content-graph-3d.js` + `assets/vendor/3d-force-graph/3d-force-graph.min.js` (+ 37 `LICENSE-*.txt`); not vendored into spa-v2 |
| SPA vendored copies | `addons/pro/assets/spa-v2/src/features/knowledge-graph/upstream/` (byte-identical body + documented wrapper delta) |
| React page | `addons/pro/assets/spa-v2/src/features/knowledge-graph/KnowledgeGraphPage.tsx` (+ `knowledge-graph.css`, `__tests__/`) |
| Route + command | `router.tsx` (`/knowledge-graph`), `useBootstrap.ts` (`nav-knowledge-graph`) |
| Endpoints type | `addons/pro/assets/spa-v2/src/api/config.ts` (`ProSpaEndpoints.contentGraph`) |
| Plugin-side endpoint | `addons/pro/includes/class-wp-mcp-ai-pro-spa-config.php` (admin+non-guest only, `class_exists( 'NvoosContentGraph\Plugin' )` gated) |
| Standalone app endpoint | `examples/nvoos-pro-spa-vite/src/runtime-config.ts` (`buildEndpoints()`) |
| Standalone aliases + shims | `examples/nvoos-pro-spa-vite/vite.config.ts` (jquery/cytoscape/fcose aliases), `src/shims/cytoscape-fcose.d.ts`, `tsconfig.json` paths (`jquery` → `@types/jquery`, `cytoscape` → `@types/cytoscape`) |
| Plugin REST + auth | `plugins/nvoos-content-graph/src/Rest/Controller.php` |
| CI | `.github/workflows/phpunit-content-graph.yml`, `.github/workflows/build-nvoos-content-graph.yml` (plugin-check job) |

## REST + auth contract

Namespace `nvoos-content-graph/v1`. Read routes (`/graph`, `/nodes`,
`/nodes/{id}`, `/edges`, `/search`, `/retrieve`, `/resolve`,
`/graph/visual-config`) accept, via `checkReadPermission()`:

1. logged-in user with `read` (cookie / Application Password),
2. an NV oOS assistant credential — `Authorization: Bearer cred_XXXXX.SECRET`
   or the raw header form, gated by the `wp_mcp_ai_accept_raw_credential_header`
   filter, validated through `\WP_MCP_AI_Credentials::validate_token()`
   (must be GLOBAL-namespace-qualified inside the namespaced controller —
   see test-suite pattern 70), or
3. a base-plugin guest token.

A credential-format token that FAILS validation is a definitive 401 (no
fall-through); requests without a credential fall through to the guest
check. Write routes (`/build`, `/export`, `/sources*`) stay
`manage_options`-only — credentials can never rebuild or mutate. Standalone
installs (no base plugin) are unaffected (`class_exists()` guarded).

`GET /graph/visual-config` (1.1.0+) returns `{ visual, presets, height,
max_nodes }` — the shape the SPA page assembles into
`window.nvoosContentGraphAdmin`. The SPA page shows an unavailable/error
state without it; the version hint in the page text says "1.1.0 or later".

**Cookie-mode headless fixes (2026-10-20, PRs #7155/#7156):** the guest
fall-through originally called a base-plugin
`wp_mcp_ai_validate_guest_token()` helper that no longer exists, so
anonymous/cookie-mode console reads of `/graph/visual-config` returned
401; the controller now mirrors the chat controller's guest-token
handling (#7155). The SPA page also fetches visual-config through the
fetch wrapper with the session nonce (#7156) so cookie-mode consoles
work without bearer credentials.

CORS: cross-origin SPA modes need the app origin in `cors_allowed_origins`
AND `/nvoos-content-graph/v1` in `wp_mcp_ai_cors_guard_route_prefixes`
(default scope is `/mcp-ai/v1` only). Cookie mode needs neither.

## Vendored explorer sync discipline

When `plugins/nvoos-content-graph/assets/js/content-graph-admin.js` (or the
theme/icons/CSS) changes upstream:

1. Copy the file(s) into `.../knowledge-graph/upstream/` (overwrite).
2. Re-apply ONLY the documented wrapper delta (listed in the vendored file
   header): IIFE → `export function initNvoosGraphExplorer( $ )`, the
   `destroyed` latch, namespaced `.nvoos-cg` document bindings, and the
   `destroy()` + `return { destroy }` tail. Everything else must stay
   byte-identical — verify with
   `git --no-pager diff --no-index plugins/nvoos-content-graph/assets/js/content-graph-admin.js <spa-v2>/upstream/content-graph-admin.js`.
3. Re-run the spa-v2 test suite (the page tests mock the factory — they
   assert the contract, not the internals) and the standalone build.
   Careful: the monorepo standalone build can stay green while the MIRROR
   build fails — spa-v2 resolves its own `node_modules` in the monorepo,
   but the sync workflow ships `addons/` without it. Every spa-v2 dep needs
   a tsconfig `paths` entry (typed) or a `src/shims/` ambient declaration
   (untyped) in the standalone app; PR #7000 added the sync/deploy
   build-verify gates that catch this in CI.
4. Note the sync in the plugin's CHANGELOG if the change is user-visible.

Adding a NEW id to the explorer markup requires the same id in the page's
JSX toolbar (mirror `SettingsPage.php`), or the delegated document handlers
silently never fire.

## Continuous lens experience (Proposal 231, plugin 1.1.0)

The explorer gained six additive, opt-in capabilities in 1.1.0 — all DOM/
Cytoscape/CSS inside the existing explorer, **not a separate app**:

| Capability | Setting(s) | JS / class hooks |
|---|---|---|
| Lens (present) mode | `visual_lens_enabled` | `#nvoos-content-graph-lens-btn`, `#nvoos-content-graph-lens-pill` (Fit/Exit), body class `nvoos-cg-lens-active`, `F` toggles / `Esc` exits |
| Depth-field focus | `visual_depth_focus` | `cg-dim` / `cg-near` / `cg-focus` classes; no dimming on graphs ≤30 nodes |
| View presets | `views` in `visual_config()`; `nvoos_content_graph/views` filter; `Tokens::default_views()` / `sanitize_view()` | `#nvoos-content-graph-view-select`, `V` cycles; `applyView()` |
| Basis chips | `visual_color_by` (type/community/degree) | `#nvoos-content-graph-basis-chips` |
| Cluster LoD | `visual_cluster_mode` (`off\|label`), `_collapse_below`/`_expand_above` | `cg-cluster-member` on zoom band (uses `community_id`) |
| Auto-pilot tour | `visual_tour_enabled`, `visual_tour_interval_ms` (off by default, reduced-motion gated) | `#nvoos-content-graph-tour-btn`, `cg-tour`; cancels on input |

- Frontend parity: `[nvoos_graph]`/block atts `lens`, `depth_focus`.
- `visual_config()` now also returns `lens_enabled`, `depth_focus`, `cluster_mode`,
  `cluster_collapse_below`, `cluster_expand_above`, `tour_enabled`, `tour_interval_ms`,
  `views` — add all of them to any mirror/consumer's type.
- **wp.org:** every wave keeps Guideline 7 (no new `wp_remote_*`) and Guideline 8
  (no new CDN); no new bundled dependency. Per-release gate:
  `plugins/nvoos-content-graph/.wordpress-org/WPORG-RELEASE-COMPLIANCE-CHECKLIST.md`.

### The two 065 npm packages are now published

`@nvdigitalsolutions/nvoos-graph-theme` and
`@nvdigitalsolutions/nvoos-content-graph-client` are on npm at **1.1.0** (MIT,
zero deps). They power an optional Velocity **graph-showcase** template
(`examples/nvoos-astro-forge/templates/graph-showcase/`, `templates/graph-showcase`
= stage built on the two packages + Cytoscape; `npm run check` = deps preflight +
`astro check`). The `forge` template is selected via `--template templates/graph-showcase`.

**Astro gotcha learned:** a `<script src="../scripts/showcase.js">` relative
src is NOT bundled by Astro — the build emits only `index.html` and the stage
script silently vanishes. Use a static module import inside a `<script>`
block (`import '../scripts/showcase.js';`) so Vite bundles it (and its npm
imports: Cytoscape + the two packages). Expect a Vite “>500 kB chunk”
warning — Cytoscape is the bulk.

## Opt-in 3D lens + accessible node list (Proposal 238, plugin 1.3.x)

1.3.0 (2027-01-02, PR #9234) adds an opt-in WebGL 2 view to the **WordPress
admin explorer only** — Cytoscape 2D stays mounted underneath and remains the
source of truth; the SPA's vendored `upstream/` copy does not include it, and
the `[nvoos_graph]` frontend embed stays 2D. The vendored-sync steps above are
still for the 2D explorer; the 3D module is separate. 1.3.1 (PR #9242) makes
`sync3D()` a **leading + trailing throttle** (120 ms) instead of a trailing
debounce — the same contract as the profile explorer's `scheduleScene3D`.

| Piece | Where |
|---|---|
| 3D controller (lazy) | `assets/js/content-graph-3d.js` — `window.nvoosContentGraph3D = { isSupported, load, mount, _pure }`; probes `canvas.getContext('webgl2')` before loading the bundle |
| 3D vendor bundle | `assets/vendor/3d-force-graph/3d-force-graph.min.js` (IIFE `NvoosGraph3D = { ForceGraph3D, THREE }`, 898 kB raw / 240 kB gzip; 3d-force-graph 1.82 + three 0.188, `three/webgpu` and `ngraph.*` stubbed) + 37 `LICENSE-<package>.txt` |
| Rebuild vendor | `npm run build:3d` → `scripts/build-3d-vendor.mjs` + `scripts/3d-vendor-entry.mjs` (devDeps `3d-force-graph ^1.82.0`, `three ^0.188.0`, `vite ^6.0.0`) |
| Feature gate | `visual_3d_enabled` (default 1; Appearance → "3D lens") → `visual_config()['enable_3d']`; filter `nvoos_content_graph/enable_3d` (`Schema::FILTER_ENABLE_3D`, applied in `Tokens`); false → no toggle and `dim3d.enabled=false` (no vendor URL localized) |
| Markup / JS config | `#nvoos-content-graph-3d-btn` (`aria-pressed`, shortcut `D`), `#nvoos-content-graph-nodelist-btn` (`aria-expanded`, panel `#nvoos-content-graph-nodelist-panel`, table `#nvoos-content-graph-nodelist`); `SettingsPage` localizes `dim3d = { enabled, url, i18n }` with `Schema::assetVersion()` |
| View presets | `layout3d` on each view: 3D Force (d3-force-3d seeded from the 2D layout) / 3D Layers (z bands by community or type); `Tokens::default_views()` / `sanitize_view()` carry `layout3d` |

- **Limits & a11y** — node cap `min(max_display_nodes, 800)` with a visible
  truncation notice; node dragging is disabled in 3D (layout owns positions,
  WCAG 2.5.7); no auto-tour in 3D; reduced motion skips animation; `Esc`
  clears then exits 3D; `C` centres on the selected node, `0` = Fit;
  `webglcontextlost` → 2D fallback, `webglcontextrestored` resumes; pause on
  `visibilitychange` / scrolled-out; toggling off disposes the scene
  (`WEBGL_lose_context`). Selected/highlighted/hovered labels always render;
  ordinary labels use screen-space sprites, zoom-depth bands, collision-free
  placement, budget 36/MP (min 16) and hide below `visual_min_label_zoom`.
- **Pointer isolation** — the 3D stage, HUD and legend stop
  `mousedown`/`mouseup`/`mousemove`/`touchstart`/`pointerdown` from reaching
  the explorer; without it Cytoscape emits stray 2D taps/hover. Keep the guard
  when adding 3D overlay controls.
- **Twin contract with the profile explorer 3D lens.**
  `assets/js/content-graph-3d.js` deliberately mirrors
  `examples/nvoos-profile-graph/site/src/graph3d.ts`: zoom-depth label bands
  (1.7 / 1.05 / 0.55 × radius), label budget 36/MP (min 16), 90 ms label pass,
  screen-space sprite labels, sphere scale 0.3–1.35, fog 2.0–4.8, hemisphere +
  rim lights, the same link distance/strength springs and 0.08 gravity, the
  snapshot-from-2D contract and the 0.12–10× orbit clamp. Change one, check the
  other. Deliberate differences: no 3D dragging or move pad here (layout owns
  positions — WCAG 2.5.7), no auto-tour in 3D, fixed spread (no slider), no
  time machine; the content graph adds Iso/Top/Side camera presets, the 3D
  Layers layout and the node list. The profile graph's `scheduleScene3D` became
  a **leading + trailing throttle** (120 ms) because the time machine calls
  `refresh()` every animation frame during Play, which resets a trailing
  debounce forever and freezes the 3D scene (PR #9241); `sync3D()` uses the
  same throttle and `sync3D(true)` still flushes synchronously. No
  content-graph control calls `sync3D()` per frame today (search is debounced
  150 ms, the tour ticks every 2.5 s, hover does not sync), so this is parity
  and snappier response, not a bug fix.
- **Async guards** — `detailRequestSeq` in `loadNodeDetails()` drops stale
  `/nodes/{id}` responses (they could reopen the sidebar after a newer
  selection); `renderNodeList()` restores row keyboard focus after re-render.
- **Gates** — new JS modules need `// SPDX-License-Identifier: MIT` +
  `@fileoverview` as the first docblock line, or Docs Contract / Licence
  Boundary fail on the PR (`scripts/3d-vendor-entry.mjs`, `build-3d-vendor.mjs`,
  `verify-3d-lens.js` hit this on #9234). `node scripts/verify-3d-lens.js`
  (65 checks), `scripts/verify-theme-engine.js`, the Unit suite (218 tests)
  and PCP severity 5 all pass. **PCP profile is 0 findings since 1.3.1
  (PR #9247)** — table names go through `%i` in `Db`/`Analyzer`/`Builder`/
  `Exporter`/`RemoteAdmin`/`ResolveExternal`, `Db.php`'s class-level
  `DirectQuery`/`NoCaching` disable is no longer reset by bare
  `phpcs:enable`, and `DbTest`'s wpdb mock emulates `prepare()` (see the
  wporg-submission skill's triage table for the warning families).
- **Version bump checklist (1.3.1).** A plugin change bumps `Version:` and
  `NVOOS_CONTENT_GRAPH_VERSION` in `nvoos-content-graph.php`, `package.json`,
  `readme.txt` (Stable tag; the Upgrade Notice section must hold **only** the
  latest `= x.y.z =` block, directly before `== Changelog ==` and ≤300 chars,
  with the new Changelog entry first), `CHANGELOG.md`, `changelog.txt`, and the
  hard-coded version assertions in `scripts/verify-3d-lens.js` (Stable tag,
  Upgrade Notice regex, header + constant). `package-lock.json` in the plugin
  folder is untracked/gitignored — edit it locally for `npm`, never stage it.
- **Release sync timing** — a merge touching `plugins/nvoos-content-graph/**`
  triggers `Sync nvoos-content-graph` (subtree split force-push to
  `nvdigitalsolutions/nvoos-content-graph` `main`, secret
  `NVOOS_CONTENT_GRAPH_REPO_TOKEN`) and `Build NV oOS Content Graph Plugin`
  (plugin-check gate → ZIP + `.sha256` on `alpha-working`), ~25 min each. The
  live repo stays on the previous version until the sync completes — check
  `Version:` in `nvoos-content-graph.php` and `assets/js/content-graph-3d.js`
  on the live repo, not just the merged PR.
- **A workflow-only change does not rebuild the ZIP.** The build workflow
  filters on `plugins/nvoos-content-graph/**`, so a merge that only edits
  `.github/workflows/build-nvoos-content-graph.yml` (e.g. #9250's
  clean-PCP-report parser fix) leaves the tracked
  `build/nvoos-content-graph-v<ver>.zip` stale — still the previous build,
  possibly even before the PCP cleanup. Trigger it by hand:
  `gh workflow run "Build NV oOS Content Graph Plugin" --ref alpha-working`
  (no inputs → the version is read from the plugin header). The publish
  job's `fetch-depth: 0` checkout takes ~20–25 min; verify the committed
  ZIP before uploading (`FROM %i` in `src/Graph/Db.php`, 3D bundle +
  licences present, `sha256` matches the run artifact).

## Standalone-plugin PHPUnit in Docker (no vendor in the container)

`oos-wp` mounts `/F/GITHUB/mcp-ai-wpoos` (main checkout), **not** this worktree,
and the content-graph plugin has **no committed vendor/**. To run its suite:

1. Host: `cd plugins/nvoos-content-graph && composer install` (PHPUnit 9.6 +
   wp-phpunit 7.0.2 into the plugin's own `vendor/`).
2. Tar the plugin (exclude `node_modules`/`vendor`/`.git`) into the container
   at `/tmp/nvoos-cg-test`, then tar the host `vendor/` in beside it.
3. Run: `WP_CORE_DIR=/var/www/html WP_DB_HOST=oos-wp-db WP_DB_NAME=wordpress_test
   WP_DB_USER=wordpress WP_DB_PASSWORD=wordpress
   WP_PHPUNIT__TESTS_CONFIG=/var/www/html/wp-content/plugins/mcp-ai-wpoos/tests/wp-tests-config.php
   WP_TESTS_DIR=/tmp/nvoos-cg-test/vendor/wp-phpunit/wp-phpunit` then
   `vendor/bin/phpunit --testsuite=Unit --no-coverage` from `/tmp/nvoos-cg-test`.
   (`WP_PHPUNIT__TESTS_CONFIG` is required — bare wp-phpunit dies with
   “required constants not defined … WP_TESTS_DOMAIN”.)
4. `phpcbf` inside the container rewrites temp files only — tar the fixed
   files back (`docker exec … tar -cf - <files>` | `tar -xf -` in the worktree)
   or re-run phpcbf on the host. Structural array-alignment warnings from new
   `visual_defaults()` keys are auto-fixable (`phpcbf`).

Evidence 2026-12-24: **167 Unit + 34 Integration pass**; phpcs 0 err / 0 warn on
the changed PHP after phpcbf.

## 1.1.0 release-time lessons (2026-12-24)

**Never nest a `<button>` inside a `<button>`.** The 1.1.0 lens pill was written
as `<button id="nvoos-content-graph-lens-pill">…<button data-lens-action="exit"></button></button>`.
The HTML parser closes the outer button at the first inner one, so the Fit/Exit
buttons get **ejected** out of the pill (they land as siblings under
`.nvoos-cg-explorer-body`). The delegated handler (scoped to
`#…lens-pill [data-lens-action]`) then never matches and the controls are dead
in a real browser — while phpcs, PCP, `php -l` and the PHPUnit suite are all
green. Fix: make the pill a non-button container (`<div role="group" aria-label>`);
the CSS (`display: inline-flex`) already works on a div. This is the same class
as the wporg-submission skill's bug classes — a DOM structure defect no static
gate sees. Verify with a probe: `document.querySelectorAll('#…pill [data-lens-action]').length`
must be > 0 (and equal the number of buttons).

**Version sweep covers more than the header + readme.** A 1.1.0 bump drifted in
three places the static gates do not compare: `NVOOS_CONTENT_GRAPH_VERSION` in
`nvoos-content-graph.php` (still `1.0.13`), the POT `Project-Id-Version`, and
the `.wordpress-org/README.md` runbook examples. Sweep them all on every
increment:

```sh
cd plugins/nvoos-content-graph
grep -n "NVOOS_CONTENT_GRAPH_VERSION\|Version:" nvoos-content-graph.php
ls build/nvoos-content-graph-v*.zip      # then run bin/build-nvoos-content-graph.sh
grep -n "Stable tag\|Project-Id-Version" readme.txt languages/nvoos-content-graph.pot
```

**Regenerate the POT with `wp i18n make-pot` (the plugin has no pot script).**
Stage the plugin (exclude vendor/node_modules/tests/docs) to a temp dir, run
`wordpress:cli-php8.2` → `wp i18n make-pot . languages/nvoos-content-graph.pot --domain=nvoos-content-graph --exclude=…`.
1.1.0 went 605 → 630 msgids (+25 strings: Lens / Tour / basis chips). Confirm
msgid count did not drop, and `Project-Id-Version` matches the header.

**`changelog.txt` is a tri-sync item.** Adding `/changelog.txt` to `.distignore`
is not enough — also add `--exclude 'changelog.txt'` to
`bin/build-nvoos-content-graph.sh` and the rsync list in
`.github/workflows/build-nvoos-content-graph.yml`. The build script's
`rm -f build/nvoos-content-graph-v*.zip` deletes the previous tracked ZIP, which
is intended for a release build (keep the delete; add the new ZIP + `.sha256`
with `git add -f`, since `build/*.zip` is globally gitignored).

**Screenshot capture for the new features — a clean throwaway stack.** The QA
site (`localhost:8000`) does not carry this plugin; spin up a throwaway WP
(scratch DB + named volume + `wordpress:php8.2-apache` on a spare port),
`docker cp` the worktree plugin in, activate (plugin-only — doubles as
Guideline 16 evidence), seed with `blueprints/seed-content.php`
(`wp eval 'require "/var/www/html/seed.php"; nvoos_cg_demo_seed();'` — copy the
seed onto the **shared volume**, not the container's /tmp, or a second
container can't see it), then build the graph via
`do_action('nvoos_content_graph/initial_build')` (50 nodes / 256 edges).

- **The tour is off by default** (`visual_tour_enabled` = 0). A capture script
  must set it (`update_option` `visual_tour_enabled=1`, `visual_cluster_mode=label`)
  or the Tour button no-ops (`tourAllowed()` gated).
- Lens exit is the pill's `[data-lens-action="exit"]`, not the toolbar button
  (hidden while lens is active).
- Capture script: `bin/capture-nvoos-content-graph-lens-screenshots.js`
  (screenshots 7–9 = Lens, view presets/basis chips, auto-pilot tour).
  Read each PNG back before committing; clip math can succeed on a blank region.

## CI notes

- Both content-graph workflows use `shivammathur/setup-php` with
  `tools: wp-cli`, which flakes intermittently ("Could not setup wp-cli")
  without failing the step — each has an "Ensure WP-CLI is available"
  phar-fallback step; keep it when adding steps (see test-suite skill).
- The plugin's own test suites run via the test-suite skill's Docker recipe
  (isolated DB `wordpress_test_nvooscg` pattern); expected sizes ~167 Unit +
  ~34 Integration tests (1.1.0).

## PR state (2026-10-11)

- #6998 `add/content-graph-spa-page` — the page + plugin auth/route + CI
  hardening (this surface's origin PR). **Merged** — the plugin half ships
  in `nvoos-content-graph` 1.0.11 (visual-config route + bearer auth).
- #6999 `add/standalone-spa-login-rescope` — wp-login proxy re-scoping.
  **Merged** (README wording + alias block conflicts resolved in-window).
- #7000 `add/standalone-spa-graph-typecheck` — mirror-only TS2307 fix
  (jquery/cytoscape tsconfig paths) + build-verify gates in the
  sync/deploy workflows. **Merged**.
- #7002 — knowledge-graph auth fix in the standalone SPA (fetch-wrapper
  ajaxPrefilter mirrors auth headers across all four modes). **Merged**.
- Release note: the plugin-side surface (read-only `GET /graph/visual-config`
  + assistant-credential bearer auth on read routes) shipped in
  `nvoos-content-graph` 1.0.11 (wp.org upload prepared 2026-10-11;
  see `plugins/nvoos-content-graph/WPORG-REVIEW-18POINT-SIGNOFF.md`).
- Release note (2026-10-24): `nvoos-content-graph` **1.0.12** upload prep
  merged (PR #7198) — folds the post-1.0.11 changes: the memory-graph bridge
  seams (#7145 — `Bridge::register()` self-declares the base plugin's
  provenance + RRF graph bridges) and the guest-token read-route fix (#7155
  — validation now mirrors the base chat-transcript layer via
  `WP_MCP_AI_Shortcode::validate_guest_token()`). Auth-surface behavior for
  the SPA is unchanged (bearer auth + visual-config route carried forward).
- Sibling surface (Proposal 087, PR #7213, merged 2026-10-24): the same
  island pattern now hosts the Docs Hub (#/docs, vendored inline +
  MemoryRouter), Media Studio / Document Editor (#/media, #/documents,
  lazy script assets), and an OKF docs REST adapter — see the
  `mcp-ai-wpoos-spa-ui` skill's island-embed section. The mirror sync
  workflow (`sync-nvoos-pro-spa-standalone.yml`) now also ships
  `addons/media-studio/assets/dist` + `addons/document-editor/assets/dist`
  (the standalone app imports them via Vite `?url`).
