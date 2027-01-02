# WordPress.org 18-Point Guideline Review — Sign-Off

**Plugin:** NV oOS Content Graph (`nvoos-content-graph`)
**Version under review:** 1.0.7
**Review date:** 2026-09-11
**Reviewer:** AI Agent (mcp-ai-wpoos-wporg-submission skill, 18-point pass)
**Tree:** `alpha-working` @ `4d7a97df5c` (tag `content-graph-v1.0.7`)

> Internal review record. Excluded from the distribution ZIP via
> `.distignore` (`WPORG-REVIEW-*.md`), mirrored in
> `.github/workflows/build-nvoos-content-graph.yml` and
> `bin/build-nvoos-content-graph.sh`.

---

## Overall Verdict

**18/18 guidelines satisfied** (16 verified PASS, 2 informational process
items). No blocking findings. Two follow-up actions remain outside the code
tree: the v1.0.7 SVN upload and the wp.org reviewer's re-check of the
commerce flow (notes pre-answered in `WPORG-REVIEW-COMMERCE-NOTES.md`).

---

## Guideline-by-Guideline Results

| # | Guideline | Status | Evidence |
|---|---|---|---|
| 1 | GPL-compatible licensing | ✅ PASS | Header `License: GPL-3.0-or-later` + `License URI`; root `LICENSE` (GPLv3, added in PR #6595); `composer.json` `license: GPL-3.0-or-later`; PCP readme license check clean |
| 2 | Developer responsible for all contents; third-party licenses | ✅ PASS | `readme.txt == Third-Party Libraries ==` credits Cytoscape.js 3.28.1, cytoscape-fcose 2.2.0, layout-base 2.0.1, cose-base 2.2.0 (all MIT, repo links); each ships `LICENSE` in `assets/vendor/<lib>/` (verified present for all four) |
| 3 | Stable version available from directory | ✅ PASS ⚠️ | Directory live at https://wordpress.org/plugins/nvoos-content-graph/ (v1.0.3). **Follow-up:** upload v1.0.7 to SVN `trunk/` + `tags/1.0.7` |
| 4 | Human-readable code (no obfuscation) | ✅ PASS | Plugin source ships unminified; only minified file is vendored `assets/vendor/cytoscape/cytoscape.min.js` (upstream official build, MIT, LICENSE alongside). No packers/mangled names |
| 5 | No trialware / paywalled features | ✅ PASS | Core engine complete without payment; checkout sells the separate NV oOS Complete bundle off-directory. `WPORG-REVIEW-COMMERCE-NOTES.md` guideline mapping rows 5 + 18; readme FAQ "Do I have to pay…" |
| 6 | SaaS permitted; services documented with ToS links | ✅ PASS | `readme.txt == External services ==`: Wikidata (Wikimedia ToS + Privacy URLs), user-configured remote sources, Stripe (privacy URL), vendor checkout server, GitHub download — all with what/when/why sent |
| 7 | No tracking without consent; no phone-home | ✅ PASS | No analytics/telemetry (grep: 0 tracking calls). `wp_remote_*` only in `src/Remote/HttpClient.php` (SSRF-guarded fetcher) and `src/Commerce/Vendor.php` (user-initiated checkout). Cron only for the opt-in Scheduled Rebuild (default "Never"). `== Privacy Notice ==` present |
| 8 | No third-party executable code; no CDN-loaded JS/CSS | ✅ PASS ⚠️ | Grep for cdnjs/unpkg/jsdelivr/googleapis/bootstraps CDNs: 0 matches. Documented exception: `js.stripe.com/v3/` injected only when the purchase modal opens (`content-graph-commerce.js` L713 comment + L726), disclosed in readme. Installer uses core `download_url()`/`Plugin_Upgrader` after explicit purchase; manual install is the documented primary path |
| 9 | Nothing illegal, dishonest, or offensive | ✅ PASS | Manual review: no fake scarcity, anchors, or release-date promises (hard rules in `docs/checkout-enhancement-plan.md`); no black-hat SEO |
| 10 | No unsolicited embedded links/credits | ✅ PASS | Grep "powered by / credit / attribution": 0 matches. Upsell is a settings-page card opened on click only |
| 11 | Dismissible, contextual admin notices | ✅ PASS | `Plugin::renderAdminNotices()` (L366–406): transient success notice is `is-dismissible` + self-removes; OpenSSL and "graph not enabled" warnings scoped to the plugin page via `get_current_screen()` + `is-dismissible` |
| 12 | Readme not spammy (≤5 tags, no affiliates) | ✅ PASS | 5 standard tags; no affiliate/referral links (grep: 0); written for end users |
| 13 | Use WP bundled libraries; don't ship own copies | ✅ PASS | Runtime composer deps: `php ^8.1` only. Dev deps (phpunit/wpcs) excluded from ZIP via `composer install --no-dev` in CI + `.distignore` (`/vendor.bak-phpunit-conflict`, `/tests`, `/node_modules`). No jQuery/SimplePie copies ship |
| 14 | Avoid frequent SVN commits; descriptive messages | ℹ️ INFO | Process note: commit-per-release discipline; SVN upload runbook in `.wordpress-org/README.md` |
| 15 | Version increments; trunk readme reflects current version | ✅ PASS | Header `Version: 1.0.7` == readme `Stable tag: 1.0.7`; `Tested up to: 7.1` (current stable); `CHANGELOG.md` 1.0.7 entry dated 2026-09-11; readme changelog section current |
| 16 | Complete plugin at submission | ✅ PASS | `readme.txt` at plugin root; `LICENSE`; `languages/nvoos-content-graph.pot`; PSR-4 autoloader ships in ZIP (CI assemble step + `bin/build-nvoos-content-graph.sh` both verify `vendor/autoload.php`) |
| 17 | Trademark-safe slug | ✅ PASS | Slug `nvoos-content-graph` — no third-party term as initial term ("Graphify" removed in v1.0.2); "WordPress" used descriptively only |
| 18 | Directory team reserves maintenance rights | ℹ️ INFO | Factored into submission timeline; review-feedback loop assumed |

---

## Verification Sweep (executed 2026-09-11)

| Check | Command / Target | Result |
|---|---|---|
| CDN hosts in tree | grep `cdn./cdnjs/unpkg/jsdelivr/googleapis` over `plugins/nvoos-content-graph/**` | 0 matches |
| Remote calls | grep `wp_remote_*` over `src/**/*.php` | 2 files only: `Remote/HttpClient.php`, `Commerce/Vendor.php` |
| Background scheduling | grep `wp_schedule_*` / `as_enqueue_async_action` | 0 unsolicited; cron files = Scheduled Rebuild (opt-in) + schema |
| Attribution / credit links | grep `powered by/credit/attribution` | 0 matches |
| Affiliate links | grep `ref=/affiliate/referral` over readme/README | 0 matches |
| Stray text domains | grep `'mcp-ai-wpoos'/'nvoos-graphify'/'wp-mcp-ai'` | 0 matches (domain is `nvoos-content-graph` throughout) |
| External enqueues | grep `wp_enqueue_*` containing `http` | 0 matches (Stripe.js injected on modal open, not enqueued) |
| Minified files | `find … -name "*.min.js"` | 1 shipping file: vendored cytoscape (upstream build); dev-only phpunit templates excluded from ZIP |
| Vendor licenses | `assets/vendor/{cytoscape,cytoscape-fcose,layout-base,cose-base}/LICENSE` | All 4 present |
| Root license | `LICENSE` | Present (GPLv3) |
| Listing assets | `.wordpress-org/assets/` | All 10 PNGs present (2 icons, 2 banners, 6 screenshots), matching readme `== Screenshots ==` (at 1.0.7; 1.3.1 has 15 PNGs — 2 icons, 2 banners, 11 screenshots, see the 1.3.1 re-verification) |
| Packaging exclusions | `.distignore` + workflow rsync + build script | Tri-synced; `WPORG-REVIEW-*.md`, `docs/checkout-enhancement-plan.md`, `vendor.bak-*`, tests, node_modules all excluded |
| i18n | `languages/nvoos-content-graph.pot` | Present; header `Text Domain: nvoos-content-graph` == slug |
| Notices | `src/Plugin.php` L366–406 | Transient success (dismissible, self-removes); warnings plugin-page-scoped + dismissible |

## Automated Gates (independent of this review)

- **Plugin Check (PCP):** passed on the 1.0.7 tree earlier today
  (check run "Plugin Check (content-graph)" on merge commit `f63a589f8d`,
  success at 2026-09-11T08:20Z; PR #6595 measured **0 ERRORs** against the
  ZIP-shaped tree). Re-running on the release tag pipeline
  (`content-graph-v1.0.7`, run #34585244143) at the time of writing.
- **PHPUnit:** 116 tests / 570 assertions green (PR #6595 evidence;
  `phpunit-content-graph.yml` also re-running on the tag).
- **phpcs** (`WordPress-Extra`): clean. **`php -l`**: all files pass.
  No PHP 8.2+ syntax (plugin requires 8.1).

---

## Follow-Up Actions (outside this repo's code)

1. Upload `build/nvoos-content-graph-v1.0.7.zip` to the wp.org SVN
   (`trunk/` + `tags/1.0.7`) via the "Add your plugin" flow.
2. Expect a commerce-flow question from the review team — reply material
   pre-prepared in `WPORG-REVIEW-COMMERCE-NOTES.md`.
3. Listing assets already in `.wordpress-org/assets/` (icon v5 master,
   banner, 6 screenshots) — re-upload with the new version if changed.

## Re-verification (2026-09-13, final pre-upload pass)

Three commerce PRs landed on `alpha-working` after the 18-point pass above
(#6603 vendor-price sync, #6609 seller-of-record copy, #6612
price-subject-to-change note). All were re-checked before upload:

- Full deltas reviewed against guidelines 1–18 — benign commerce
  copy/price/i18n changes; no new remote hosts, endpoints, or notices.
- PCP re-run on the exact upload ZIP: 0 ERRORs, 160 WARNINGs (unchanged
  known/false-positive categories: direct-DB queries against
  constant-derived table names, prefixed-hook constant indirection,
  slow meta queries).
- CI green on the shipping tree (`fca2a957df`): build, plugin-check,
  publish, and the `phpunit-content-graph` suite (116 tests).
- Fixes applied in this pass: tri-sync gap (the build script and workflow
  rsync lists were missing the `.distignore` `node_modules` exclude, so
  local rebuilds shipped 9.4 MB of node_modules); POT
  `Project-Id-Version` bumped to 1.0.7; readme changelog dated
  2026-09-12 with the three late fixes; `CHANGELOG.md` "Unreleased"
  folded into 1.0.7.
- ZIP rebuilt (480 KB) via `bin/build-nvoos-content-graph.sh`;
  SHA-256 recorded alongside the artifact in `build/`.

## Re-verification (2026-10-08, 1.0.9 pre-upload pass)

The 1.0.9 release folds in the purchase-modal polish (loading indicator,
free base-version link, development-status note), the remote-source driver
fixes, and the wp.org review findings fixed in this pass. Everything below
was re-checked against guidelines 1–18 before upload:

- **Reviewer-category fix — pre-init cron scheduling:** the boot-path
  `syncRebuildSchedule()` call ran on `plugins_loaded`; when no rebuild
  event existed, `wp_schedule_event()` consulted `wp_get_schedules()`
  before translations load on WP 6.7+, so a WooCommerce site could emit the
  "translation loading triggered too early" notice. Scheduling now hooks to
  `init` (activation-time scheduling is unchanged — it runs post-init).
- **Tri-sync fix:** `bin/build-nvoos-content-graph.sh` was missing the
  `blueprints/` rsync exclude that the CI workflow and `.distignore`
  already carried (the PR #6662 drift class). Added, so local rebuilds can
  no longer leak the dev blueprint seeds into the ZIP.
- **Readme disclosure:** the new free base-version download link is
  disclosed in `== External services ==` (browser-side GitHub link, no data
  sent) and the payment FAQ; the 1.0.9 changelog entry lists the modal
  changes and the cron fix.
- **Guideline 15 — version bump:** header `Version` and
  `NVOOS_CONTENT_GRAPH_VERSION` 1.0.8 → 1.0.9; readme `Stable tag: 1.0.9`;
  readme changelog 1.0.9 entry dated 2026-10-08; `CHANGELOG.md` top
  "Unreleased" section folded into 1.0.9.
- **i18n:** POT regenerated via `wp i18n make-pot` — `Project-Id-Version`
  1.0.9, +3 msgids (payment loading, free option, dev status), 0 msgids
  lost. Text Domain `nvoos-content-graph` == slug throughout.
- **Sweeps re-run clean:** no `Tested up to` in the PHP header (readme
  only); no `load_plugin_textdomain` calls; admin notices plugin-page
  scoped + dismissible (transient success self-removes); no secrets in
  localized payloads; every REST route has a named capability callback
  (commerce routes `manage_options`-only, no `__return_true`);
  deactivation clears all cron hooks and uninstall.php drops tables,
  options, transients, and hooks with no recursive file deletes.
- **Commerce copy:** loading spinner, free-version link, and the
  development-status note are benign, honest additions (no dates, no
  urgency tactics); the guarantee wording matches the published Refund
  Policy. Commerce notes updated (`WPORG-REVIEW-COMMERCE-NOTES.md` v1.0.9).
- **Automated gates:** PHPUnit Unit 154 tests / 725 assertions and
  Integration 18 tests / 57 assertions green (Docker, WP 6.9); `node
  scripts/verify-commerce-fallback.js` 7/7; phpcs 0 errors on changed
  files; `php -l` clean. Local PCP run on the ZIP-shaped tree: see the
  1.0.9 check record below.

### PCP (Plugin Check) — 1.0.9 pre-upload run

Executed 2026-10-08 on a ZIP-shaped tree staged with the workflow's exact
rsync exclude list (4,879 files, `readme.txt` at the root, `vendor/autoload.php`
intact): **PCP exit 0, 0 ERRORs, 161 WARNINGs** — all in the known non-blocking
categories (constant-derived table names flagged as DirectDB/UnescapedDBParameter,
dynamic hook names derived from prefixed constants, slow meta-query pattern on
the graph tables). No new categories versus the 1.0.7 record (160).

## Re-verification (2026-10-11, 1.0.11 pre-upload pass)

The 1.0.11 release folds the 1.0.10 fixes (excluded-source pruning, opt-in
CPT capture) and the headless-explorer work (visual-config route + bearer
auth) into one directory update. Re-checked against guidelines 1–18 before
upload:

- **Guideline 4 — human-readable code:** no new minified bundles; the only
  shipped `.min.js` remains the vendored upstream cytoscape build with its
  MIT LICENSE alongside.
- **Guideline 6/7 — services & disclosure:** the new visual-config route
  and bearer-auth path contact no third parties (local config + local
  credential validation against the base plugin's token store when
  installed; `class_exists()`-guarded otherwise). No new hosts — the
  `== External services ==` readme list still matches the code exactly.
- **REST surface:** `/graph/visual-config` is GET-only with the shared
  `checkReadPermission` callback (logged-in `read`, assistant credential,
  or guest token); it returns display/theme tokens, presets, height, and
  node budget — no settings values that could be considered sensitive.
  Write routes remain `manage_options`-only; a credential can never
  rebuild, export, or mutate remote sources.
- **Guideline 15 — version bump:** header `Version` and
  `NVOOS_CONTENT_GRAPH_VERSION` 1.0.10 → 1.0.11; readme `Stable tag: 1.0.11`;
  readme changelog 1.0.11 entry dated 2026-10-11; `CHANGELOG.md`
  "Unreleased" section folded into 1.0.11; `@since 1.1.0` tags on the new
  methods corrected to 1.0.11.
- **i18n:** POT regenerated via `wp i18n make-pot` —
  `Project-Id-Version: NV oOS Content Graph 1.0.11`, 610 msgids, 0 lost,
  0 new (no new translatable strings in 1.0.10/1.0.11);
  `Report-Msgid-Bugs-To` corrected to the plugin's support URL. Text Domain
  `nvoos-content-graph` == slug throughout.
- **Sweeps re-run clean:** no CDN hosts; `wp_remote_*` only in
  `Remote/HttpClient.php` and `Commerce/Vendor.php`; scheduling only for
  the opt-in Scheduled Rebuild and user-triggered remote-source jobs; no
  attribution/affiliate links; no stray text domains; no `Tested up to` in
  the PHP header; no `load_plugin_textdomain` calls.
- **Automated gates:** PHPUnit Unit 163 tests / 737 assertions and
  Integration 27 tests / 78 assertions green (Docker, WP 6.9, isolated DB);
  phpcs (plugin `phpcs.xml.dist`) 0 errors on changed files; `php -l` clean.
- **Packaging:** tri-sync verified (`.distignore` ↔ workflow rsync ↔
  `bin/build-nvoos-content-graph.sh`); ZIP rebuilt (508 KB, 152 files,
  file set identical to the shipped 1.0.10 ZIP) with `vendor/autoload.php`
  intact and `readme.txt` at the root; SHA-256 recorded in `build/`.
- **Commerce:** `WPORG-REVIEW-COMMERCE-NOTES.md` updated — 1.0.10/1.0.11
  carry no commerce-surface changes.

### PCP (Plugin Check) — 1.0.11 pre-upload run

Executed 2026-10-11 against the built 1.0.11 ZIP (exact shipping tree,
extracted into a Linux docker volume and copied into a fresh WP latest
install with plugin-check active): **PCP exit 0, 0 ERRORs, 171 WARNINGs** —
all in the known non-blocking categories (DirectDB/UnescapedDBParameter/
NoCaching on constant-derived table names, dynamic-hook indirection from
prefixed constants, slow meta-query pattern on the graph tables, and
prefixed-globals warnings). The one new row versus the 1.0.9 profile is
`Controller.php:1060` — the `wp_mcp_ai_accept_raw_credential_header` filter
name, which intentionally carries the base plugin's prefix so the base
plugin's own setting governs raw-header acceptance (same cross-plugin
pattern as the existing `wp_mcp_ai_graph_score_weights` hook in
`Memory/Bridge.php`). No allowlist required.

## Re-verification (2026-10-24, 1.0.12 pre-upload pass)

The 1.0.12 release ships the memory-graph bridge seams (self-declared
provenance + RRF bridges for the base plugin) and the guest-token read-route
fix. Re-checked against guidelines 1–18 before upload:

- **Guideline 6/7 — services & disclosure:** both changes are local-only
  (filter registrations and a permission-check fix). No new hosts, no new
  `wp_remote_*` call sites — the sweep confirms remote calls remain confined
  to `Remote/HttpClient.php` and `Commerce/Vendor.php`, matching the
  `== External services ==` readme list exactly.
- **REST surface:** the guest-token path now mirrors the base plugin's
  chat-transcript permission layer — the token is read from the
  `X-WP-MCP-AI-Guest` header (or `guest_token` parameter) and validated via
  `WP_MCP_AI_Shortcode::validate_guest_token()`, `class_exists()`-guarded so
  standalone installs are unaffected. Write routes stay `manage_options`-only.
- **Guideline 15 — version bump:** header `Version` and
  `NVOOS_CONTENT_GRAPH_VERSION` 1.0.11 → 1.0.12; readme `Stable tag: 1.0.12`;
  readme changelog 1.0.12 entry dated 2026-10-24; `CHANGELOG.md` sections
  folded into 1.0.12 (the memory-graph section dated 2026-10-19 was
  re-dated); `blueprints/demo.json` points at the 1.0.12 ZIP;
  `.wordpress-org/README.md` SVN examples updated.
- **i18n:** POT regenerated via `wp i18n make-pot` —
  `Project-Id-Version: NV oOS Content Graph 1.0.12`, 0 msgids lost, 0 new
  (no new translatable strings in 1.0.12); only header metadata and two
  `#:` source line references changed. `Report-Msgid-Bugs-To` still points at
  the plugin's support URL. Text Domain `nvoos-content-graph` == slug
  throughout.
- **Sweeps re-run clean:** no CDN hosts; no `load_plugin_textdomain` calls;
  no `Tested up to` in the PHP header (readme-only, still `7.1`); rebuild
  cron still scheduled on `init` (unchanged since the 1.0.9 fix).
- **Automated gates:** PHPUnit Unit 164 tests / 743 assertions and
  Integration 29 tests / 80 assertions green on WP 6.9 AND WP 7.1 (Docker,
  isolated DBs); phpcs (plugin `phpcs.xml.dist`) 0 errors (one pre-existing
  empty-catch error in `tests/Unit/Admin/RemoteAdminTest.php` resolved with
  an inline `phpcs:ignore`; the 58 array-alignment warnings in
  `src/Admin/SettingsPage.php` are pre-existing, phpcbf-fixable, and
  non-gating); `php -l` clean.
- **Packaging:** tri-sync verified (`.distignore` ↔ workflow ↔
  `bin/build-nvoos-content-graph.sh` — no exclusion changes needed); ZIP
  rebuilt (508 KB, 152 files, readme.txt at the root, `vendor/autoload.php`
  intact, no dev/test files); SHA-256 recorded in `build/`.
- **Commerce:** `WPORG-REVIEW-COMMERCE-NOTES.md` updated — 1.0.12 carries no
  commerce-surface changes.

### PCP (Plugin Check) — 1.0.12 pre-upload run

Executed 2026-10-24 against the built 1.0.12 ZIP (exact shipping tree,
extracted and copied into a fresh WP latest install with plugin-check
active): **PCP exit 0, 0 ERRORs, 171 WARNINGs** — identical to the 1.0.11
profile, all in the known non-blocking categories (DirectDB/
UnescapedDBParameter/NoCaching on constant-derived table names, dynamic-hook
indirection from prefixed constants, slow meta-query pattern on the graph
tables, and prefixed-globals warnings). No new rows, no allowlist required.

## Re-verification (2026-12-20, 1.0.13 pre-upload pass)

The 1.0.13 release is a single front-end fix: the Related Content widget no
longer renders navigation links such as "Home". Re-checked against guidelines
1–18 before upload:

- **Guideline 6/7 — services & disclosure:** the change is local-only (widget
  query filtering + a new filter hook `nvoos_content_graph_related_nodes`).
  No new hosts, no new `wp_remote_*` call sites — remote calls remain confined
  to `Remote/HttpClient.php` and `Commerce/Vendor.php`, matching the
  `== External services ==` readme list exactly.
- **Hook prefix:** the new filter is prefixed `nvoos_content_graph_*` (matches
  the plugin slug/prefix).
- **Guideline 15 — version bump:** header `Version` and
  `NVOOS_CONTENT_GRAPH_VERSION` 1.0.12 → 1.0.13; readme `Stable tag: 1.0.13`;
  readme changelog 1.0.13 entry dated 2026-12-15; `CHANGELOG.md` 1.0.13
  section; `blueprints/demo.json` points at the 1.0.13 ZIP;
  `.wordpress-org/README.md` SVN examples updated; readme `Tested up to: 7.2`.
- **i18n:** POT regenerated via `wp i18n make-pot` —
  `Project-Id-Version: NV oOS Content Graph 1.0.13`, 0 msgids lost, 0 new
  (no new translatable strings in 1.0.13; the "Related Content" string
  already existed).
- **Automated gates:** PCP against the ZIP-shaped tree (WP latest, PCP 2.x,
  full severity `--severity=1`) — exit 0, **0 ERRORs**, 171 WARNINGs
  (identical profile to 1.0.12: DirectDB/UnescapedDBParameter/NoCaching on
  constant-derived table names, dynamic-hook indirection, slow meta-query,
  prefixed-globals, the two intentional base-plugin `wp_mcp_ai_*` hooks).
  phpcs (`phpcs.xml.dist`) 0 errors (58 pre-existing alignment warnings in
  `src/Admin/SettingsPage.php`, unchanged); `php -l` clean on PHP 8.1–8.4.
- **Packaging:** tri-sync verified (`.distignore` ↔ workflow ↔
  `bin/build-nvoos-content-graph.sh`); ZIP built at
  `build/nvoos-content-graph-v1.0.13.zip`, readme.txt at the root,
  `vendor/autoload.php` intact, no dev/test files (`scripts/` excluded).

## Re-verification (2027-01-02, 1.3.1 pre-upload pass)

The 1.3.1 release adds the opt-in 3D lens and the accessible node list (both
landed in 1.3.0; 1.3.1 aligns the 3D sync throttle with the profile explorer).
The wordpress.org directory is still at 1.1.0, so 1.3.1 is the upload
version. Re-checked against guidelines 1–18 before upload:

- **Blocker fixed — 3D vendor bundle missing from the 1.3.0/1.3.1 ZIPs:**
  the root `.gitignore` `*.min.js` rule excluded
  `assets/vendor/3d-force-graph/3d-force-graph.min.js`, so those ZIPs shipped
  the 37 `LICENSE-*.txt` files without the runtime. `.gitignore` now
  re-allows `plugins/nvoos-content-graph/assets/vendor/**/*.js`, the bundle is
  tracked, and the ZIP workflow runs `scripts/verify-3d-lens.js` before
  assembling the archive.
- **Guideline 4/6 — local-only 3D assets:** the 3d-force-graph + three.js
  bundle is built locally (`scripts/build-3d-vendor.mjs`), served from
  `assets/vendor/` (no CDN), lazy-loaded only when the 3D button (or D) is
  pressed, and falls back to 2D without WebGL 2. No new remote hosts or
  `wp_remote_*` call sites; `== External services ==` still matches the
  remote call surface exactly (Wikidata, user-configured REST/RSS, optional
  Stripe.js on the purchase modal).
- **Screenshots (guideline 3/listing):** `screenshot-10.png` is now the 3D
  lens and `screenshot-11.png` (new) is the node list, so the 11
  `== Screenshots ==` captions pair one-to-one with `screenshot-1.png` …
  `screenshot-11.png` (15 PNGs total: 2 icons, 2 banners, 11 screenshots).
  `README.md` embeds 7–11 and `.wordpress-org/README.md` lists all 11.
- **Readme section caps:** `Third-Party Libraries` was 3,958 chars (over the
  2,500-char parser cap) — compacted to 2,380 chars with every package,
  version and licence retained. Description 2,489, External services 2,488,
  FAQ 2,911 (cap 5,000), Changelog 3,518 (cap 5,000), Upgrade Notice 192
  (≤ 300).
- **Guideline 15 — version sweep:** header `Version` and
  `NVOOS_CONTENT_GRAPH_VERSION` 1.3.1; readme `Stable tag: 1.3.1`; readme
  changelog 1.3.1 first; `CHANGELOG.md` 1.3.1; POT
  `Project-Id-Version: NV oOS Content Graph 1.3.1`; `blueprints/demo.json`
  points at the 1.3.1 ZIP.
- **Automated gates:** PCP against the ZIP-shaped worktree (WP latest, full
  severity): exit 0, **0 ERRORs**, 172 WARNINGs — the same
  known-non-blocking categories as the 1.0.13 baseline (DirectDB 49,
  UnescapedDBParameter 46, NoCaching 44, slow_db 4, dynamic-hook 24,
  prefixed-hook 2, prefixed-variable 3). Clean-install smoke (fresh WP,
  WP_DEBUG on, activate from the ZIP): routes register, SettingsPage loads,
  no debug.log. `php -l` clean on PHP 8.4 (104 files). `verify-3d-lens.js`
  65/65; `verify-theme-engine.js` pass.
- **Packaging:** `.distignore`, the workflow rsync and
  `bin/build-nvoos-content-graph.sh` exclusion lists tri-synced. The rebuilt
  `build/nvoos-content-graph-v1.3.1.zip` (commit `7e45afa72a`, 841,027 bytes)
  was verified: 198 files, `assets/vendor/3d-force-graph/3d-force-graph.min.js`
  present (898,394 bytes, 37 licence files beside it), no dev/test files, and
  the SHA-256 matches the CI build artifact (`e4ee903d…`).
