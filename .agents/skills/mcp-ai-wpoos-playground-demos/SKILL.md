---
type: Skill
name: mcp-ai-wpoos-playground-demos
description: "Operational guide for the NV oOS WordPress Playground demo blueprints: the Content Graph Project Asteria demo, the Complete × Ollama demo, and the Docs Hub Live Preview demo. Covers blueprint authoring (runPHP seed snippets, generator scripts), the CI Plugin Check gate (built-ZIP scan, rsync/distignore sync), Playground worker crash modes, local Ollama integration (OLLAMA_ORIGINS, browser policy matrix), and the CLI validation harness. Use when extending or debugging demos, adding a Playground demo, or triaging a crashing instance."
license: Proprietary. See LICENSE.txt
metadata:
  plugin: mcp-ai-wpoos
  plugin-version: "1.1.99"
  plugin-version-tested: "1.1.99"
  last-updated: "2026-10-07"
---

# NV oOS Playground Demos — Blueprint Authoring & Local-Ollama Playbook

Playbook distilled from building and debugging the two Playground demo
blueprints in PR #6662 (Content Graph) and PR #6663 (Complete × Ollama),
the docs-hub demo (PRs #6944/#6946 — incl. the wp.org Live Preview
self-install ordering trap and the full-page SPA embed), and the forge-bridge
preview (PR #8581 + the ordering fix), including two full Playground-instance
crashes and their fixes.

## When to use this skill

- Extending or debugging `plugins/nvoos-content-graph/blueprints/` or the
  repo-root `blueprints/` (Ollama demo).
- Adding a new Playground demo for any NV oOS plugin/addon.
- A user reports a crashing/hanging Playground instance (see §5 first).
- Re-generating blueprint JSONs after editing seed content.

## 1. Inventory — the existing demos

| Demo | PR | Source | Generated | Landing |
|---|---|---|---|---|
| Content Graph "Project Asteria" (26 posts + 5 pages, graph pre-built) | #6662 | `plugins/nvoos-content-graph/blueprints/seed-content.php` | `…/blueprints/demo.json` (standalone) + `…/.wordpress-org/blueprints/blueprint.json` (wp.org Preview; mirrors SVN `assets/blueprints/blueprint.json`) | `/wp-admin/admin.php?page=nvoos-content-graph` |
| Complete bundle × local Ollama ("Oma" assistant + legacy `[mcp_ai_chat]` on the main page; Pro SPA v2 on a secondary page) | #6663 | `blueprints/ollama-demo.php` (repo root) | `blueprints/ollama-demo.json` | `/ollama-test-lab/` |
| Docs Hub wiki + full-page SPA (10-page plugin wiki seeded into the uploads content folder; `/docs/` embeds ONLY `[nvoos_docs]`) | #6944 + #6946 | `addons/docs-hub/blueprints/seed-content.php` | `…/blueprints/demo.json` (standalone) + `…/.wordpress-org/blueprints/blueprint.json` (wp.org Preview) | `/docs/` |
| Forge Bridge settings + live API console (configured state, 3 seeded Redirection rules, an intercepted outbound dispatch/revalidate, `[nvoos_forge_console]` front-end page) | — | `plugins/nvoos-forge-bridge/blueprints/seed-demo.php` + `demo-console.php` (mu-plugin) | `…/blueprints/demo.json` (standalone) + `…/.wordpress-org/blueprints/blueprint.json` (wp.org Preview) | `/wp-admin/options-general.php?page=nvoos-forge-bridge` |

Generators (commit the generated JSON; re-run after editing the seed):

```bash
php bin/generate-content-graph-blueprint.php   # emits both content-graph files
php bin/generate-ollama-blueprint.php          # emits blueprints/ollama-demo.json
php bin/generate-docs-hub-blueprint.php        # emits both docs-hub files
php bin/generate-forge-bridge-blueprint.php    # emits both forge-bridge files
```

The Ollama demo's `installPlugin` step points at the **newest**
`alpha-working/build/nvdigital-open-operator-system-oos-complete-*.zip` — the
generator globs `build/` and picks the highest version (override with
`--bundle-url=`), so no pin bump is needed when a release ships. The Content
Graph demo's `demo.json` does the same against
`build/nvoos-content-graph-v*.zip` (override with `--plugin-url=`). The
`build-assets` workflow regenerates both JSONs right after rebuilding the ZIPs,
and its push paths include `addons/**/*.{js,ts,tsx,css}` so asset-side changes
trigger the rebuild too.

Design plan + full validation checklist:
`plugins/nvoos-content-graph/docs/playground-blueprint-plan.md`.

## 2. Blueprint authoring patterns

- **Seed-snippet embedding.** Keep demo content in a plain PHP file
  (functions only, no namespace, no closing `?>`). The generator strips the
  opening `<?php` tag and embeds the file into a `runPHP` step:
  `<?php require_once '/wordpress/wp-load.php'; <snippet> nvoos_*_seed();`.
  This avoids hand-maintaining JSON-escaped PHP.
- **Idempotency.** Guard every seed with an option
  (`get_option( 'nvoos_*_seeded' )` → return), and check
  `get_page_by_path( $slug, OBJECT, $type )` before each insert.
- **Deterministic builds.** Fire the plugin's public build hook directly
  (`do_action( 'nvoos_content_graph/initial_build' )`) instead of relying on
  the activation one-shot cron (non-deterministic in the Playground runtime).
  Disable per-post auto-rebuild during bulk seeding (e.g.
  `auto_rebuild => 0` in the grouped settings option), then re-enable after.
- **Pretty permalinks + rewrite flush** happen inside the seed step when
  internal links must resolve: the graph builder turns `<a href="/slug/">`
  links into `LINKS_TO` edges via `url_to_postid()`, which needs the
  `/%postname%/` rewrite rules flushed.
- **Preview blueprint must self-install.** wp.org reads
  `assets/blueprints/blueprint.json`, normalises it
  (`normalize_blueprint_json()` in `plugin-directory/cli/class-import.php`),
  and only appends an `installPlugin` fallback when the blueprint omits a
  self-install step. That fallback is appended **after every other step**, so
  a preview with seed steps runs them before the plugin exists. Verified on
  the forge-bridge preview (2026-12-02): the settings page rendered
  unconfigured while the mu-plugin notice rendered — the seed had run first.
  Put the self-install first (the directory detects it, forces
  `activate: true`, and appends nothing):

  ```json
  {"step":"installPlugin","pluginData":{"resource":"wordpress.org/plugins","slug":"your-slug"},"options":{"activate":true}}
  ```

  The standalone `demo.json` may install a build ZIP instead.
- **Assets-only SVN commits register ~15 minutes later.** The SVN watcher
  queues an assets commit as a trunk-only import, and
  `Plugin_Import::queue_run_time()` applies a 15-minute grace window (a
  tag/release import runs in ~5 s). Verify with
  `https://wordpress.org/plugins/wp-json/plugins/v1/plugin/<slug>/blueprint.json`
  (200 = registered, 404 `no_blueprint` = not yet processed) and check the
  **served** step order, not just the file you committed.
- **Self-activation in the seed is defense in depth.** The directory forces
  `activate: true` on the self-install step, so the preview normally boots
  with the plugin active. Keep the guard anyway — it costs nothing and covers
  a loader change or a standalone run where the install step is skipped:

  ```php
  if ( ! class_exists( 'Your_Plugin_Class' ) ) {
      if ( ! function_exists( 'is_plugin_active' ) ) {
          require_once ABSPATH . 'wp-admin/includes/plugin.php';
      }
      if ( ! is_plugin_active( 'your-slug/your-slug.php' ) ) {
          $activated = activate_plugin( 'your-slug/your-slug.php' );
          if ( is_wp_error( $activated ) && ! class_exists( 'Your_Plugin_Class' ) ) {
              $plugin_file = WP_PLUGIN_DIR . '/your-slug/your-slug.php';
              if ( file_exists( $plugin_file ) ) {
                  include_once $plugin_file;
              }
          }
      }
  }
  ```

  Symptom without either the self-install step or the guard: the seed dies
  at the first plugin-class reference with exit 255 and the WordPress
  "critical error" page (the HTML lands in the step's stdout) — or, worse,
  it silently skips the plugin-dependent work and the landing page renders
  unconfigured (the forge-bridge failure mode, no crash).
  The CLI harness runs the blueprint as written, so it cannot reproduce the
  directory's normalisation — always check the served blueprint shape.
- **Inert outbound demos.** A demo that pre-enables a webhook, a revalidate
  hop, or any other outbound call must never let it leave the preview.
  Intercept only the exact demo URLs with `pre_http_request`, return a
  synthetic response, and record the call in an option so the console page
  can display it:

  ```php
  add_filter( 'pre_http_request', function ( $preempt, $args, $url ) {
      if ( false !== $preempt || 'https://api.github.com/repos/acme/site/dispatches' !== $url ) {
          return $preempt;
      }
      // Record $args['body'] + the signature header before returning.
      return array(
          'headers'  => array(),
          'body'     => '{"ok":true,"demo":"intercepted"}',
          'response' => array( 'code' => 204, 'message' => 'OK' ),
          'cookies'  => array(),
          'filename' => null,
      );
  }, 10, 3 );
  ```

  Match the URL exactly (share the constant between the seed and the demo
  mu-plugin); never intercept broadly. Enable the outbound feature only when
  the interceptor is loaded (`function_exists()` in the seed), so a missing
  mu-plugin leaves it OFF instead of sending a fake credential to a real
  host. Forge-bridge's `blueprints/seed-demo.php` + `demo-console.php` are
  the reference implementation (captured dispatch + revalidate panels
  included).
- **Demo page chrome — full-page SPA embeds.** When the landing page should
  be "just the app":
  - Post content cannot carry a raw `<style>` block — `wpautop`/texturize
    wraps it in a `<p>` and entity-escapes it. Use WordPress core
    Additional CSS instead: `wp_update_custom_css_post( $css )`.
    Idempotency note: `wp_get_custom_css()` returns entity-escaped CSS,
    so match the marker on a plain-ASCII substring.
  - A literal `[shortcode]` inside `<code>` tags in post content still
    EXECUTES (docs-hub rendered TWO app instances because of this) — keep
    the demo page content to the bare shortcode, nothing else.
  - Insert the page first, then build the CSS against its ID and scope it
    to `body.page-id-{ID}`. Full-bleed without scrollbar overflow: negate
    the block theme's global-padding vars (the theme's own alignfull
    mechanism) — `margin-left/right: calc(var(--wp--style--root--
    padding-left, 0px) * -1) !important` + `max-width: none !important`
    (the `!important`s beat the constrained-layout `margin: auto
    !important` rules). Add `min-height: calc(100vh - 32px)` (and `100vh`
    under `body:not(.admin-bar)`), hide `.wp-site-blocks > header/footer`
    and `h1.wp-block-post-title`, and zero the `.entry-content.has-
    global-padding` and `.wp-site-blocks` padding.
  - Apply the theme's no-title template when it ships:
    `update_post_meta( $page_id, '_wp_page_template',
    'page-no-title.html' )` (Twenty Twenty-Five+; detect via
    `glob( get_stylesheet_directory() . '/templates/*.html' )`).
- **`installPlugin` zips** must have exactly one plugin folder at the zip
  root; `activate` goes inside `options`; `landingPage` is a relative path;
  `preferredVersions` holds only `php`/`wp`; use `phpExtensionBundles:
  ["kitchen-sink"]` and `features.networking: true`; declare `$schema`.
- **PCP-proof every PHP file that lives inside a plugin folder** — dev
  snippets get scanned, so each starts with the `ABSPATH` guard (the
  generator strips only `<?php` + whitespace; the guard survives embedding
  and passes inside WordPress).

## 3. Hosting & CORS

- **raw.githubusercontent.com serves with `Access-Control-Allow-Origin: *`**
  — committed `build/*.zip` files work as `installPlugin` URLs.
- **GitHub release-asset URLs do NOT work in the browser**: the
  `release-assets.githubusercontent.com` CDN sends no CORS header, so the
  browser fetch is blocked. Verify any candidate URL with:
  `curl -s -D - -o /dev/null -H "Origin: https://playground.wordpress.net" <url> | grep -i access-control`
- Blueprint size matters: the 38 MB Complete bundle boots fine but slowly
  (see §5); the 9 MB base zip is the "lite" option.

## 4. CI / Plugin Check gate

- **PCP checks the BUILT ZIP, not the source checkout.** The content-graph
  workflow (`build-nvoos-content-graph.yml`) assembles the ZIP with its own
  rsync exclusion list annotated "keep in sync with .distignore" — adding a
  dev folder to `.distignore` alone is NOT enough; add `--exclude='…/'` to
  the workflow's rsync too. The same tri-sync rule applies to
  `bin/build-plugin-zip.sh` for the main plugin (two rsync blocks: base +
  combined) and the root `.distignore` for SVN deploys.
- Symptom when out of sync: PCP reports `missing_direct_file_access_protection`
  for a dev PHP file that leaked into the ZIP. Triage: download the report
  artifact (`gh run download <id> -n pcp-report-content-graph`) and grep for
  `FILE:` headers — the file list names exactly what leaked.
- Defense in depth: `ABSPATH` guards on all dev snippets (§2).

## 5. Playground worker crash modes

All four were observed for real; all four can kill the ENTIRE instance.

**Symptom signature (any crash):**
`Request timed out` (messaging.ts) → `PHP.run() failed with exit code 255`
→ `PHP Fatal error: Cannot declare class Playground_SQLite_Integration_Loader,
because the name is already in use in /internal/shared/preload/0-sqlite.php`
→ `Aborted()` / `unreachable RuntimeError`. Everything after (500s, more
timeouts) is fallout, not cause.

**A `Uncaught SyntaxError: Invalid or unexpected token` near the END of the
page is usually a crash SYMPTOM, not a UTF-8 bug.** When the worker dies
mid-request, the streamed response truncates inside the last inline script
→ the browser reports an invalid token at that spot. The line number varies
between runs (seen at `:668:127` and `VM…:9`) because the truncation point
moves. Before hunting for bad bytes, check whether the console also shows
the crash signature above; audit the rendered scripts with `node --check`
(§7) — if they are all clean, the SyntaxError is truncation, and the crash
is the bug to fix.

**BUT: a mid-content inline script can be silently killed by `the_content`
filters instead.** `wptexturize` / entity normalization rewrites raw `&&`
inside a shortcode's inline `<script>` into `&#038;&#038;` — a JS syntax
error that freezes the banner at its initial text forever (diagnosed from
the user's DOM paste; smart quotes/en dashes in the same output are the
texturize fingerprint). Rule: **shortcodes render markup only; every script
must be enqueued** (`wp_enqueue_scripts` + `wp_add_inline_script` → footer),
outside the content pipeline.

| # | Cause | Prevention |
|---|---|---|
| 1 | **Synchronous PHP-side fetch to localhost during page render** (e.g. `wp_remote_get('http://localhost:11434')` inside a shortcode). When browser Private Network Access hangs the request, PHP blocks, the worker times out, a retry reuses the instance, and the SQLite preload re-declares → fatal. | Never fetch localhost from PHP render paths. Move connectivity checks client-side: render a container + enqueue the checker JS (footer) with an `AbortController` timeout. |
| 2 | **Inline `<script>` with raw multi-byte UTF-8** (emoji, em dashes) in hand-built shortcode/mu-plugin output. If the streamed inline script is decoded with a non-UTF-8 fallback, the bytes become invalid tokens → `Uncaught SyntaxError: Invalid or unexpected token`. NOTE: `wp_localize_script` is SAFE by default — PHP `json_encode` escapes non-ASCII as `\uXXXX`, so assistant titles like "Oma — Asteria Guide" land in `NVOOS_PRO_SPA` already escaped (verified by rendering the page server-side). The risk is limited to inline scripts you build by hand. | Keep hand-built inline JS **pure ASCII**: `\uXXXX` escapes for every non-ASCII char. Verify: extract the RENDERED script and assert `node --check` passes and `grep -cP '[^\x00-\x7F]'` returns 0 (`bin/check-nonascii.php`). |
| 3 | **Blocking SSE cron-status connections on mount — BOTH chat surfaces do this.** (a) The Pro SPA's `useJobBus()` opens `cron-status?stream=true` (blocking emitter — the worker slot is held for the connection's lifetime) plus a 15s REST poll fallback; with its parallel REST burst (approvals, slash-commands, …) on a cold 38 MB Complete bundle the worker's request budget exhausts. `show_sidebar="0"` does NOT stop it; `cron_monitor="0"` (Pro v1.1.82+, PR #6665) does. (b) The LEGACY chat UI also calls `wpMcpAiCronStatus.startMonitoring(instanceId, …)` unconditionally on init (`assets/js/chat.js`) — it holds a worker slot too, minus the parallel REST burst. No kill switch exists for it yet (plugin-side follow-up candidate). | For Playground demos: legacy `[mcp_ai_chat]` on the default page, `[nvoos_pro_spa … cron_monitor="0"]` on a secondary page. If the legacy SSE hold still matters in practice, add a `cron_monitor`-style attribute to the legacy chat shortcode on `alpha-working`. |
| 4 | **PHP-side provider call during a CHAT request.** The `chat-client` endpoint calls the provider (`wp_remote_post('http://localhost:11434/…')`) — that outbound fetch goes through Playground's fetch transport IN THE BROWSER. Chrome's PNA hangs the direct fetch; the CORS-proxy fallback fails (`Non-blocking request failed: TypeError: Failed to fetch at fetchWithCorsProxy` — the proxy cannot reach the user's localhost); PHP blocks; the chat request times out. | Browser policy, not code: **Firefox** (no PNA enforcement) works end-to-end when `OLLAMA_ORIGINS` is right; the bulletproof route is `npx @wp-playground/cli server` (Node transport = same machine, no browser policy at all). Chrome needs `chrome://flags/#block-insecure-private-network-requests` disabled AND Ollama CORS-allowing the origin. |

Note the CLI cannot reproduce crashes #1/#3/#4 — it has no browser policies
and serializes requests. Browser caveats must be eyeballed manually.

**Diagnostic technique: ask for the rendered DOM.** When a browser-only
behavior is reported (frozen banner, dead script), have the user copy the
rendered HTML from DevTools (Elements → the page fragment). Server-side
renders cannot show it, but the DOM paste reveals entity-escaping damage
(`&&` → `&#038;&#038;`), texturize fingerprints (smart quotes, en dashes,
ellipses), and truncated scripts — each maps to a different root cause.

## 6. Local Ollama integration

- **The trick:** Playground runs WordPress in the browser, so the plugin's
  `http://localhost:11434` endpoint IS the user's machine. The plugin's SSRF
  guard (`wp_mcp_ai_validate_ai_provider_url()`) explicitly allowlists
  `localhost`, `127.0.0.1`, `host.docker.internal` for AI providers.
- **Pre-wire via the grouped `wp_mcp_ai_settings` option:**
  `enable_ollama` (must be true — fresh installs default providers to
  disabled), `ollama_endpoint_url` = `http://localhost:11434`,
  `ollama_model` (e.g. `llama3.1:8b`), `ollama_use_openai_compatible_endpoint`
  = false, `default_provider` = `ollama`, `default_model`,
  `provider_priority_list` (ollama first), `default_assistant`.
- **Demo assistant (CPT `mcp_ai_assistant`) meta keys:** `_wp_mcp_ai_provider`,
  `_wp_mcp_ai_model`, `_wp_mcp_ai_temperature`, `_wp_mcp_ai_system_prompt`,
  `_wp_mcp_ai_tools` (array). The plugin seeds **6 "Ralph" orchestration
  assistants on activation** (`includes/class-wp-mcp-ai-default-assistants.php`
  — Orchestrator, Research Operative, Parser, Drafter, SEO Auditor,
  Publisher). Their system prompts contain ~2,600 non-ASCII chars
  (box-drawing, bullets, checkmarks) but never render into inline scripts —
  they travel via REST as JSON, which is safe. `get_page_by_path()` against
  the CPT slug is the idempotent lookup.
- **Pro SPA v2 shortcode** (Pro, v1.1.68+, ships in the Complete bundle):
  `[nvoos_pro_spa assistant_id="ID" mode="embedded" theme="dark" height="720px"
  guest="0" allow_sensitive_tools="0" show_sidebar="0"]`. From Pro v1.1.82
  (PR #6665) add `cron_monitor="0"` to skip the job-stream SSE on
  constrained hosts (§5 row 3). Fallback for base-only:
  `[mcp_ai_chat assistant="ID"]`. Use `shortcode_exists( 'nvoos_pro_spa' )`
  to pick at seed time.
- **OLLAMA_ORIGINS is mandatory.** Ollama 403s unknown browser origins by
  default. Windows: `setx OLLAMA_ORIGINS "https://playground.wordpress.net,
  http://localhost,http://127.0.0.1"` + quit the desktop app from the tray and
  relaunch. **Gotcha:** the Ollama Desktop app silently relaunches its own
  server process WITHOUT the env var (kill both `ollama app.exe` and
  `ollama.exe`, then relaunch the app with the env var set, or run
  `OLLAMA_ORIGINS="…" ollama serve` from a console). macOS/Linux:
  `OLLAMA_ORIGINS="…" ollama serve`.
- **Browser policy matrix:** the BANNER check runs in the page itself -
  Firefox works out of the box once Ollama allows the origin; Chrome/Edge
  may prompt for local-network access or block (Ollama's preflight lacks
  `Access-Control-Allow-Private-Network`); workaround:
  `chrome://flags/#block-insecure-private-network-requests`. The CHAT's model
  call is PHP-side: browsers sandbox Playground's worker away from localhost
  (confirmed in both Chrome and Firefox - page fetch works, worker fetch
  does not), so a green banner does NOT imply a working chat in the browser
  preview. The full chat experience requires
  `npx -y @wp-playground/cli@3.1.54 server` (local origin; Node transport
  reaches local Ollama directly - validated end-to-end with a real chat
  reply).
- Verify end-to-end server-side regardless of browser:
  `wp_remote_get( 'http://localhost:11434/api/tags' )` and a non-streaming
  `wp_remote_post( '…/api/chat', { model, messages, stream:false,
  options:{num_predict:12} } )` through Playground's networking bridge.

## 7. Validation harness (CLI)

`npx -y @wp-playground/cli@3.1.54 run-blueprint` boots real WP in Node and
executes the blueprint. The committed probe harness (branch
`feat/ollama-playground-demo`, also in `bin/`):

```bash
php bin/make-probe-blueprint.php       # ollama-demo.json + appended probe runPHP step
MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@3.1.54 run-blueprint \
  --blueprint=blueprints/ollama-demo.probe.json \
  --mount-dir-before-install "F:/path/to/repo/verify-out" "/verify-out"
php bin/dump-report.php page_found content_len scripts   # read verify-out/report.json
node --check verify-out/js/block-1.js                    # lint each inline script
```

`bin/probe-render-snippet.php` (embedded by the builder) renders the demo
page server-side via `do_shortcode`, writes the HTML + a report
(assistant inventory, page content, script blocks with non-ASCII/control
char scans) to the mount, and extracts each inline script for host-side
`node --check`. `bin/check-nonascii.php` audits any file; `bin/dump-report.php`
prints report keys. `bin/capture-real-page.sh` boots `@wp-playground/cli
server` against the blueprint and curls the real page — see the server-mode
quirks below.

Assert in the report: plugin active, settings/assistant/page intact,
shortcodes registered + rendered, seed idempotency guards present.

Known CLI quirks:

- `runPHP` stdout is not printed — state checks must go through the
  report-file pattern.
- `pathRegexp is not a function` on older CLI versions → pin `@3.1.54`.
- `wp_json_encode()` does not exist in plain PHP CLI (use `json_encode` in
  host-side throwaway scripts).
- `--mount-before-install F:/…:/verify-out` rejects Windows drive paths
  (the colon splits the pair) — use the two-argument `--mount-dir-before-install
  "F:\path" "/verify-out"` form instead.
- **`server` mode answers `502 WordPress is not ready yet` while the site
  boots** — the boot runs lazily INSIDE the first HTTP request, so the first
  poll must allow several minutes (`curl --max-time 360`), and later polls
  should stay bounded (`--max-time 15`) so a hung worker cannot stall the
  loop. Server-mode boot is slower and flakier than `run-blueprint`; prefer
  `run-blueprint` + the probe for regular validation.
- The mounted guest dir is created lazily — `mkdir()` subdirectories (e.g.
  `/verify-out/js`) inside the probe before writing into them.
- **Rendering an admin page from a front-end probe needs the admin
  includes.** Calling a settings callback directly (e.g.
  `Settings::render_page()`) fatals on `submit_button()` /
  `get_submit_button()` because `wp-admin/includes/template.php` is not
  loaded outside wp-admin. `require_once ABSPATH . 'wp-admin/includes/template.php';`
  first — without it the step exits 255 and the "critical error" page lands
  in stdout, which looks like a blueprint bug.

### Browser verification (for preview-loader and frontend bugs)

The CLI cannot reproduce the directory's normalisation of the served
blueprint (it appends a fallback install step and forces activation),
browser-only rendering, or page-chrome issues. When the failure report
comes from playground.wordpress.net, verify there:

1. Host the blueprint where the browser can fetch it. The inline
   `#<json>` hash form fails with "Blueprint could not be downloaded" —
   use `?blueprint-url=` with a real URL instead. A GitHub gist works:
   `gh gist create blueprint.json` — gist.githubusercontent.com serves
   `Access-Control-Allow-Origin: *` (verify with
   `curl -s -D - -o /dev/null -H "Origin: https://playground.wordpress.net" <url>`).
   Add a query param (`&v=N`) to the playground URL to force a fresh site
   (OPFS-backed sites persist per URL). Delete the gist afterwards.
2. Once booted, the page exposes in-page WebMCP tools — probe the live
   instance via `webmcp_playground_execute_php` (options, classes,
   rebuilds), `webmcp_playground_request` (REST endpoints), `webmcp_
   playground_list_files` (did the seed's file writes land?), and
   `webmcp_playground_get_current_url` (where did the SPA route land?).
   This is ground truth for "boots but looks wrong" reports.
3. Docs-hub specifics learned this way: the SPA's default home slug is
   `readme` (settings `default_home`), so a demo whose docs lack a
   README.md boots to `/docs/#/readme` with "No documents indexed yet"
   and a 404 — the files ARE indexed; the home page is missing. And
   `get_manifest()` returns an associative array (9 keys) — read
   `total_pages`, don't `count()` it.
- **Server mode runs the blueprint lazily IN THE BACKGROUND after the first
  request** — the site answers `502` immediately, then serves while
  `installPlugin` + the seed are still running (observed: the seeded page
  only appears in REST 2–20 min after the first 502, and one run crashed
  with an `installPlugin` move "Operation not permitted" — transient,
  retry). Wait for the seeded page to appear via REST before asserting.
- **The CLI auto-login step answers the first request with a one-time 302
  self-redirect** (`playground_auto_login_already_happened` cookie). A
  browser follows it fine; `curl -L` without a cookie jar loops forever
  (`-c jar -b jar` breaks it).
- Fresh installs default to **plain permalinks** — a blueprint that seeds
  page slugs and lands on `/slug/` must set `permalink_structure` +
  `flush_rewrite_rules()` in the seed or the landing URL 404s even though
  the page exists at `/?page_id=N` (fixed in the Ollama demo 2026-09-19).

## 8. Checklist when adding a demo blueprint

1. Seed snippet: idempotent, `ABSPATH` guard, no namespace, token links map
   to real slugs. The preview blueprint self-installs the plugin before the
   seed (§2), and the seed keeps a self-activation guard as defense in
   depth.
2. Generator in `bin/`; generated JSONs committed; bundle URL pinned.
3. Exclusions: plugin `.distignore` + CI workflow rsync (where applicable) +
   `bin/build-plugin-zip.sh` (both blocks) + root `.distignore` — the
   dev-only `blueprints/` folders must never ship or be scanned.
4. Validate via §7; eyeball browser caveats manually.
5. Branch + PR against `alpha-working` (repo convention); update the
   skill-count bookkeeping per `AGENTS.md` §6.

## References

- Plan + research sources: `plugins/nvoos-content-graph/docs/playground-blueprint-plan.md`
- Demo READMEs: `plugins/nvoos-content-graph/blueprints/README.md`,
  `blueprints/README.md` (repo root)
- wp.org previews: https://developer.wordpress.org/plugins/wordpress-org/previews-and-blueprints/
- Blueprint format/steps: https://developer.wordpress.org/playground/blueprints/
- PCP gate + packaging tri-sync: see the `mcp-ai-wpoos-wporg-submission` skill
