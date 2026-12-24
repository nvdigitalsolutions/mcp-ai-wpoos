# WordPress.org Release Compliance Checklist — `nvoos-content-graph`

**Plugin:** NV oOS Content Graph (`nvoos-content-graph`)
**Listing:** https://wordpress.org/plugins/nvoos-content-graph/
**Scope:** every release (Track A: 1.0.14 "continuous lens" and onward)
**Source of rules:** the 18 official WordPress.org guidelines, the Plugin Check (PCP) CI gate, and the `mcp-ai-wpoos-wporg-submission` skill playbook.

> This file lives under `.wordpress-org/` (SVN assets) and is **not** shipped in the
> plugin ZIP. It is the per-release gate to execute before every SVN upload.

---

## 0. How to use this checklist

Run top-to-bottom before every release. If any row fails, fix it before the SVN
upload — do not upload a failing tree. Capture the evidence (command + result) in
the release PR so the reviewer-reply pass has it ready.

| Phase | When | Owner |
|---|---|---|
| A. Automated gates | every PR touching the plugin | CI |
| B. Guideline sweep | every release PR | author |
| C. Listing assets / readme | every user-visible release | author |
| D. Upload | at SVN tag cut | release operator |

---

## A. Automated gates (must all be green on the release tree)

| # | Gate | Command / workflow | Pass condition |
|---|---|---|---|
| A1 | **Plugin Check (PCP)** | `Plugin Check (content-graph)` job in `.github/workflows/build-nvoos-content-graph.yml` (Docker recipe in the wporg-submission skill) | **0 ERRORs**; warnings triaged/explained |
| A2 | PHP lint | `composer run lint` (WPCS, plugin `phpcs.xml.dist`) | no new violations |
| A3 | PHP compat | `composer run lint:compat` (8.1–8.4) | clean (plugin floor PHP 8.1) |
| A4 | PHPUnit — unit + integration | Docker recipe (test-suite skill; isolated DB `wordpress_test_nvooscg`) | ~163 Unit + ~27 Integration all pass (+ new feature tests) |
| A5 | Content-graph CI | `.github/workflows/phpunit-content-graph.yml` | green (keep the WP-CLI phar fallback step) |
| A6 | Contrast gate | `tests/Unit/Visual/*` (WCAG 2.2 contrast math) | no regressions |
| A7 | SPA build + typecheck | `examples/nvoos-pro-spa-vite` and the mirror build | green; any new dep has a tsconfig path or `src/shims` entry |
| A8 | Vendored explorer diff | `git diff --no-index plugins/nvoos-content-graph/assets/js/<file> <spa-v2>/upstream/<file>` | empty except the documented wrapper delta |

---

## B. Guideline sweep (grep + manual, on the plugin tree)

| # | Guideline | Check | Expected |
|---|---|---|---|
| B1 | **1 Licensing** | `License: GPL-3.0-or-later` header, root `LICENSE`, `composer.json` license, PCP readme license check | present / clean |
| B2 | **2 Third-party credits** | every bundled lib has a `LICENSE` in `assets/vendor/<lib>/` + a `readme.txt == Third-Party Libraries ==` entry | matched pair, no orphan |
| B3 | **4 Human-readable** | only the upstream vendored `.min.js` files are minified; plugin own JS is unminified source | no packers / mangled names |
| B4 | **5 No trialware** | core engine works without payment; the checkout sells the separate NV oOS Complete bundle | unchanged |
| B5 | **6 SaaS documented** | every `wp_remote_*` host appears in `readme.txt == External services ==` with ToS + privacy URLs | exact match |
| B6 | **7 No tracking / phone-home** | `wp_remote_(get|post|request)` grep over `src/**/*.php`; grep for analytics/telemetry | only `Remote/HttpClient.php` + `Commerce/Vendor.php`; 0 tracking calls |
| B7 | **8 No CDN / remote code** | grep `cdn|cdnjs|unpkg|jsdelivr|googleapis` over the plugin tree; `wp_enqueue_*` containing `http` | 0 matches; Stripe only on modal open (documented) |
| B8 | **9 Nothing illegal/dishonest** | manual review of copy, no fake scarcity / black-hat SEO | clear |
| B9 | **10 No unsolicited links/credits** | grep `powered by|credit|attribution` | 0 matches |
| B10 | **11 Dismissible, contextual notices** | `src/Plugin.php` admin notices are `is-dismissible`, page-scoped, self-removing | unchanged / compliant |
| B11 | **12 Readme not spammy** | ≤5 tags, no affiliate/referral links | compliant |
| B12 | **13 Bundled libs** | runtime composer deps `php ^8.1` only; no jQuery/SimplePie copy | unchanged |
| B13 | **15 Version / stable tag** | plugin header `Version` == `readme.txt Stable tag` == `CHANGELOG.md` latest; `Tested up to` **only** in `readme.txt` (never the PHP header) | matched; header has no `Tested up to` |
| B14 | **16 Complete plugin** | `readme.txt` at root, `LICENSE`, `languages/nvoos-content-graph.pot`, `vendor/autoload.php` in the ZIP | present |
| B15 | **17 Trademark-safe slug** | slug `nvoos-content-graph` has no third-party term as the initial term | unchanged |
| B16 | **Text domain** | `Text Domain: nvoos-content-graph` == slug; grep stray `'mcp-ai-wpoos'/'nvoos-graphify'/'wp-mcp-ai'` | 0 stray |
| B17 | **i18n discipline** | no dynamic gettext (`__( $var )`), no variable text domain; translator-safe placeholders | clean |
| B18 | **Typed return over `WP_Error` APIs** | every `wp_remote_*` call site has an untyped signature + `@return array|WP_Error` + a failure-path test | clean (sweep item 8) |
| B19 | **No secrets localized** | grep `wp_localize_script` for token/secret blobs | no secret in the page DOM |
| B20 | **Unnecessary core admin includes** | grep `wp-admin/includes/` | none beyond a needed function |

---

## C. Listing assets + readme (user-visible releases)

| # | Item | Evidence |
|---|---|---|
| C1 | `readme.txt` **Description/FAQ** updated for the new features | diff in release PR |
| C2 | `readme.txt` **External services** unchanged (no new service) | diff empty, or new host documented with ToS + privacy URLs |
| C3 | `readme.txt` **Screenshots** section matches `.wordpress-org/assets/screenshot-*.png` | count + captions match |
| C4 | New listing screenshots for user-visible features (`screenshot-7..9` = Lens mode, view presets/basis chips, auto-pilot tour) | ✅ captured 2026-12-24 on a clean throwaway WP (plugin-only, no base plugin) — `bin/capture-nvoos-content-graph-lens-screenshots.js` |
| C5 | **Playground Preview** blueprint (`blueprints/blueprint.json`) still boots the demo (auto-tour optional) | regenerate via `bin/generate-content-graph-blueprint.php` |
| C6 | **Upgrade Notice** entry ≤300 chars (if present) | length check |
| C7 | `readme.txt` section length ≤2500 chars (except FAQ/Changelog ≤5000) | regex length check |
| C8 | `CHANGELOG.md` latest entry matches the release | present |
| C9 | `.distignore` excludes `WPORG-REVIEW-*.md`, `docs/`, tests, node_modules, `.wordpress-org/` | tri-synced with CI rsync + `bin/build-nvoos-content-graph.sh` |

---

## D. Upload (SVN)

| # | Step | Where |
|---|---|---|
| D1 | ZIP assembled from the build workflow (`bin/build-nvoos-content-graph.sh`) with `composer install --no-dev` | CI artifact |
| D2 | `trunk/` replaced with the unzipped release tree; `svn add --force trunk` | SVN |
| D3 | `.wordpress-org/assets` synced to SVN `assets/` + commit | SVN |
| D4 | `svn cp trunk tags/<version>` + commit | SVN |
| D5 | Post-upload smoke: listing shows the new version + screenshots | wordpress.org |

---

## E. Track B (showcase) — out of scope for the wp.org ZIP

The continuous-style **graph showcase** is a separate Velocity static site
(`examples/nvoos-astro-forge/templates/graph-showcase/`) consuming the Content
Graph REST through the two Proposal 065 npm packages. It **ships nothing into
the plugin and is not part of the wp.org listing**. It still obeys:

- **Published data only** — no draft/private nodes in a public showcase.
- **Read-only, site-scoped credential** — never `manage_options`, never a write route.
- **No secret in the client bundle** — credential via the Cloudways app env only.

---

## Release sign-off (fill in per release)

```
Plugin version:        nvoos-content-graph 1.0.14
Release PR / tag:      <link>
PCP:                   0 ERRORs / 169 WARNINGs   (run: 2026-12-24, Docker PCP on ZIP-shaped tree, severity=5)
                       WARNING set: DirectDatabaseQuery 93, UnescapedDBParameter 46, DynamicHooknameFound 23,
                       NonPrefixedVariableFound 3, SlowDBQuery 4 — the documented phpcs-exempt PSR-4/DirectDB set
PHPUnit:               201 passed (167 Unit + 34 Integration), 868 assertions
phpcs:                 clean (117 files)        php -l: all pass
wp_remote_ sweep:      2 files (HttpClient, Vendor) — unchanged
CDN sweep:             0 matches
External services:     unchanged (Stripe, wikidata.org, github.com, nvdigitalsolutions.com documented)
Readme sections:       all <= 2500 chars (Description 2493, External services 2491, FAQ 2487); Changelog 1.0.14 only, history -> changelog.txt
Playground preview:    blueprint self-install (installPlugin slug nvoos-content-graph); demo.json URL → v1.0.14 (ZIP built 2026-12-24)
Screenshots:           9 captured (1-6 existing + 7 Lens, 8 view presets/basis chips, 9 auto-pilot tour)
SVN uploaded:          trunk + assets + tag <version>
Sign-off:              pending upload
```

### Evidence log (2026-12-24, 1.0.14)

| Gate | Command / run | Result |
|---|---|---|
| Plugin Check | Docker PCP on a ZIP-shaped tree (`.distignore` excludes), `wp plugin check nvoos-content-graph --severity=5` | 0 ERRORs / 169 WARNINGs (documented set) |
| PHPUnit | Docker `oos-wp` suite, isolated `wordpress_test` DB | 201 tests, 868 assertions, OK |
| phpcs | `composer run lint` in plugin dir | 117 files, 0 errors |
| Version | header `Version: 1.0.14` == `Stable tag: 1.0.14` == `CHANGELOG.md ## 1.0.14`; no `Tested up to` in PHP header | match |
| Readme caps | regex length count per section | Description 2493, External services 2491, FAQ 2487, Changelog 932 (all <= 2500) |
| Hosts | grep `https?://` over `src/**/*.php` | all match `== External services ==` (Wikidata, Stripe, GitHub release, nvdigitalsolutions.com checkout/ToS) |
| i18n | dynamic-gettext grep; `load_plugin_textdomain` grep | 0 hits each |
| Blueprint | `.wordpress-org/blueprints/blueprint.json` | self-install `installPlugin` (slug) inserted before seed steps |
| Playground demo | `blueprints/demo.json` | installs `…-v1.0.14.zip`; `build/nvoos-content-graph-v1.0.14.zip` built + sha256 recorded |
