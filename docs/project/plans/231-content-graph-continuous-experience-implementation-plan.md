# Proposal 231 — Content Graph "continuous lens" experience — Implementation Plan

- **Status:** 🟢 Track A implemented (waves 1–5, 2026-12-24); 🟢 Track B implemented (waves 6–8, 2026-12-24) — Velocity deploy is an operator step (gate artefacts shipped)
- **wp.org checklist:** [`plugins/nvoos-content-graph/.wordpress-org/WPORG-RELEASE-COMPLIANCE-CHECKLIST.md`](../../../plugins/nvoos-content-graph/.wordpress-org/WPORG-RELEASE-COMPLIANCE-CHECKLIST.md)
- **Proposal:** [`../proposals/231-content-graph-continuous-experience-proposal.md`](../proposals/231-content-graph-continuous-experience-proposal.md)
- **Scope:** `plugins/nvoos-content-graph` (canonical) + vendored SPA copy (`addons/pro/assets/spa-v2/src/features/knowledge-graph/`), docs/changelog, tests. **Track B:** the two Proposal 065 npm packages (`packages/nvoos-graph-theme`, `packages/nvoos-content-graph-client`), `examples/nvoos-astro-forge/templates/graph-showcase/`, and a Velocity static deploy.
- **Target version:** `nvoos-content-graph` **1.1.0** (Track A, additive; backwards compatible); Track B is a separate forge static app (no plugin version bump).
- **wp.org posture:** the plugin is a WordPress.org listing (18/18 sign-off at 1.0.7, PCP 0 ERRORs) — every wave must keep **Guideline 7 (no phone-home), Guideline 8 (no CDN), PCP 0 ERRORs**, and ship readme/screenshot/changelog updates in the same release (§4.1).

---

## 0. Execution loop (per wave)

> **Track A shipped (2026-12-24) — validated.** `Tokens` (`visual_lens_enabled`, `visual_depth_focus`, `visual_cluster_mode`/`_collapse_below`/`_expand_above`, `visual_tour_enabled`/`_interval_ms`, `default_views()`, `sanitize_view()`), `AppearanceSection` fields, toolbar markup (`#nvoos-content-graph-lens-btn`, `-lens-pill`, `-view-select`, `-basis-chips`, `-tour-btn`), admin JS (lens, depth-field focus, view presets, basis chips, cluster LoD, tour), theme stylesheet (`cg-dim`/`cg-near`/`cg-focus`/`cg-cluster-member`/`cg-tour`), frontend attrs (`lens`, `depth_focus`), CSS, tests, version 1.1.0 + changelog + readme. **Validated in Docker:** PHPUnit **167 Unit + 34 Integration pass**; phpcs **0 errors / 0 warnings** on the changed PHP files.
>
> **Track B shipped artefacts (2026-12-24).** Wave 6: the two 065 npm packages — `packages/nvoos-graph-theme` (theme engine as an ES module + `.d.ts` + smoke test) and `packages/nvoos-content-graph-client` (typed REST client + `.d.ts` + smoke test); both pass `node tests/smoke.test.mjs`. Wave 7: `examples/nvoos-astro-forge/templates/graph-showcase/` (Astro template: `index.astro` stage + `src/scripts/showcase.js` using the two packages + Cytoscape; README) and `sites/graph-showcase.json` demo profile. Wave 8: the deploy contract is documented in the template README (`nvoos-forge-deploy` static tier); the Cloudways app creation + credential env + CORS are an **operator step** (no app provisioned here).

Every wave follows the repo's three-gate loop:

1. **Plan** — pin the task IDs below; confirm the exact files/IDs in the current tree.
2. **Red test** — add/adjust PHPUnit (PHP) and the existing JS/Vitest surface where present; a test that fails before the change.
3. **Build** — implement the smallest change; keep the byte-identical vendored sync discipline.
4. **Verify** — `composer run lint`, `composer run lint:compat`, `composer run test` (plugin suite), `phpunit-content-graph` + `build-nvoos-content-graph` workflows, and the spa-v2 build.
5. **Sync** — re-vendor `upstream/` (documented wrapper delta only; `git diff --no-index` must be empty except the delta).
6. **Changelog** — add a `CHANGELOG.md` entry for user-visible changes.

**Do-not-touch invariants:** data model (tables, extraction), library choice (Cytoscape 3.28 + fcose), no new build toolchain, no per-node user CSS injection, hook names/payloads stable for the transition.

**Two tracks:** Track A (waves 1–5) is plugin-side and ships in `nvoos-content-graph` 1.1.0. Track B (waves 6–8) is an optional, later **Velocity static showcase** built on the two Proposal 065 npm packages — gated on Track A stability + the 065 packages existing; it never blocks Track A.

---

## 1. Shared contracts (define once, wave 1)

### 1.1 New `Tokens::visual_defaults()` keys

```php
'lens_enabled'            => true,
'depth_focus'             => true,
'cluster_mode'            => 'off',     // off | label | compound
'cluster_collapse_below'  => 0.5,
'cluster_expand_above'    => 0.8,
'tour_enabled'            => false,
'tour_interval_ms'        => 2500,
'basis'                   => 'type',    // type | community | degree | recency
```

All are allowlisted in `Tokens::visual_config()` and `AppearanceSection::sanitize()`; invalid values fall back to defaults (mirror the existing `test_visual_config_invalid_values_fall_back` pattern in `tests/Unit/Visual/TokensTest.php`).

### 1.2 New filters (mirror 034's filter family)

- `nvoos_content_graph/views` — register or override named views (addons may add one).
- (Reuse existing) `nvoos_content_graph/visual_config` — mutate ship config.

### 1.3 REST (additive only)

- `GET /graph/visual-config` → add `views` (array of view bundles). Existing keys unchanged; old clients ignore the new key.
- Phase 2: `POST /graph/views`, `GET /graph/views`, `DELETE /graph/views/{id}` — authenticated (`read` + REST nonce), user-meta storage `nvoos_content_graph_views`, sanitized/capped (12).

### 1.4 View bundle schema

```json
{ "id": "explore", "label": "Explore", "layout": "fcose", "color_by": "type",
  "edge_style": "plain", "show_legend": true, "show_edges": true,
  "min_label_zoom": 0.35, "theme": "dark" }
```

Sanitizer: `id` `sanitize_key`, `label` `sanitize_text_field`, `layout`/`color_by`/`edge_style`/`theme` allowlisted, booleans coerced, floats clamped.

### 1.5 New DOM IDs (must also exist in the SPA JSX toolbar — content-graph-spa skill rule)

| ID | Purpose | Wave |
|---|---|---|
| `#nvoos-content-graph-lens-btn` | Toggle Lens mode | 1 |
| `#nvoos-content-graph-lens-pill` | Floating pill in Lens mode | 1 |
| `#nvoos-content-graph-tour-btn` | Start/stop tour | 4 |
| `#nvoos-content-graph-basis-chips` | Basis chip row | 5 |
| `#nvoos-content-graph-view-select` | View selector (may replace/augment layout select) | 2 |

### 1.6 Cytoscape classes (owned by `content-graph-theme.js`)

| Class | Meaning | Key style |
|---|---|---|
| `cg-dim` | Not in ego-neighborhood | low opacity, no label |
| `cg-near` | Ego-neighborhood | normal |
| `cg-cluster` | Compiled community compound | fill = community color, label = count |
| `cg-basis-*` | (optional) per-basis emphasis | normal |

Perf rule: apply via `elements().addClass/removeClass`; **never** per-node `.style()` in a loop.

---

## 2. Waves (task IDs, files, exit criteria)

### Wave 1 — Lens mode + Depth-field focus  (≈2 dev-days)

| ID | Task | File(s) |
|---|---|---|
| P1-01 | Add `lens_enabled`, `depth_focus` defaults + `visual_config()` keys + sanitize | `src/Visual/Tokens.php`, `src/Admin/Sections/AppearanceSection.php` |
| P1-02 | Add `#nvoos-content-graph-lens-btn` + `#nvoos-content-graph-lens-pill` markup + `aria-expanded` | `src/Admin/SettingsPage.php` |
| P1-03 | Lens toggle JS: wrapper/body class `nvoos-cg-lens`, `F` key, `Esc` exit, focus-return, debounced `cy.resize()+fit()` | `assets/js/content-graph-admin.js` |
| P1-04 | Lens CSS: chrome recedes, pill pinned, canvas fills viewport (admin ladder + SPA) | `assets/css/content-graph-admin.css`, spa-v2 `knowledge-graph.css` |
| P1-05 | Depth-field focus: compute ego-neighborhood (reuse sidebar adjacency), toggle `cg-near`/`cg-dim`, clamp contrast | content-graph-admin.js + `content-graph-theme.js` |
| P1-06 | Frontend atts `lens`, `depth_focus` | `src/Frontend/Shortcode.php` (atts + render) |
| P1-07 | Tests: defaults round-trip; lens class toggles (unit-level where possible); contrast gate for dimmed vs selected | `tests/Unit/Visual/*`, `tests/Integration/*` |
| P1-08 | Re-vendor SPA upstream copy + add IDs to JSX toolbar; diff check | spa-v2 `upstream/`, `KnowledgeGraphPage.tsx` |

**Exit:** Lens toggles in admin + SPA; no dimming ≤30 nodes; selected node label ≥4.5:1 / node ≥3:1 in both themes; reduced-motion unaffected; suites green.

---

### Wave 2 — View presets  (≈2 dev-days)

| ID | Task | File(s) |
|---|---|---|
| P2-01 | `Tokens::default_views()` (explore/communities/density) + `visual_config()` returns `views`; `nvoos_content_graph/views` filter | `src/Visual/Tokens.php` |
| P2-02 | `#nvoos-content-graph-view-select` markup (folds `layout-select` semantics or sits beside it; decision Q5) | `src/Admin/SettingsPage.php` |
| P2-03 | `applyView(view)` helper in JS: sets layout/color_by/edge_style/legend/theme to the bundle; `V` cycles views | `assets/js/content-graph-admin.js` |
| P2-04 | Site-wide view defaults in Appearance settings (read-only list + "save current as view" writes to user meta via `POST /graph/views`) | `AppearanceSection.php`, `src/Rest/Controller.php` |
| P2-05 | Personal views REST (GET/POST/DELETE), `read` + nonce, sanitize/cap 12 | `src/Rest/Controller.php` |
| P2-06 | Tests: views shape, filter, sanitize/cap, REST auth (cookie + bearer), user-meta round-trip | `tests/Unit/Visual/*`, `tests/Integration/Rest/*` |
| P2-07 | Re-vendor + JSX view selector | spa-v2 upstream + page |

**Exit:** switching a view changes layout+encoding+theme in one action; personal views persist and are sanitized; `GET /graph/visual-config` includes `views`; no break to old clients.

---

### Wave 3 — Basis chips  (≈1 dev-day)

| ID | Task | File(s) |
|---|---|---|
| P3-01 | `basis` setting + chip row `#nvoos-content-graph-basis-chips`; `S` cycles | `SettingsPage.php`, `content-graph-admin.js` |
| P3-02 | Map basis → color_by + layout re-run where supported (degree/community → concentric; recency → date buckets if field present) | `content-graph-admin.js` |
| P3-03 | Confirm REST node payload date/modified field; if absent, basis = `degree`-only until added (open question Q1) | `src/Rest/Controller.php`, `src/Graph/*` |
| P3-04 | Frontend attr `basis` | `src/Frontend/Shortcode.php` |
| P3-05 | Tests: basis→config mapping; colors monotonic for degree ramp | `tests/Unit/Visual/*`, JS surface |

**Exit:** each basis changes both color and (where possible) layout; degrades gracefully when recency data is missing.

---

### Wave 4 — Cluster level-of-detail  (≈2 dev-days)

| ID | Task | File(s) |
|---|---|---|
| P4-01 | `cluster_mode`, `collapse_below`, `expand_above` settings + Appearance fields | `Tokens.php`, `AppearanceSection.php` |
| P4-02 | LoD **label** mode first: dim members + hull labels by `community_id` at zoom band; class toggles only | `content-graph-admin.js`, `content-graph-theme.js` |
| P4-03 | LoD **compound** mode (opt-in): add/dissolve compound parents on zoom (guarded, debounced) | `content-graph-admin.js` |
| P4-04 | Fallback flag validation under fcose; default `off` → flip to `label` after Wave 4 green | `Tokens::visual_defaults()` |
| P4-05 | Tests: zoom-band transitions (label), compound add/remove, no-dim for community-less nodes; perf assertion on synthetic 1,000-node fixture | `tests/Integration/*` |
| P4-06 | Re-vendor + SPA parity | spa-v2 |

**Exit:** LoD reduces visible elements in the low-zoom band; no layout regressions; compound mode opt-in and validated or defaulted to label.

---

### Wave 5 — Auto-pilot tour + polish  (≈2 dev-days)

| ID | Task | File(s) |
|---|---|---|
| P5-01 | `tour_enabled`, `tour_interval_ms` settings + Appearance fields | `Tokens.php`, `AppearanceSection.php` |
| P5-02 | Tour state machine: focus/select/pan/zoom over top-degree nodes or communities; sidebar follows; progress aria-live; cancel on input; hard-gate `prefers-reduced-motion` | `content-graph-admin.js` |
| P5-03 | `#nvoos-content-graph-tour-btn` + `T`; front-end attr `tour` | `SettingsPage.php`, `Shortcode.php` |
| P5-04 | Wire tour into the Playground demo blueprint + screenshot capture (optional loop) | `plugins/nvoos-content-graph/blueprints/`, `bin/capture-nvoos-content-graph-screenshots.js` |
| P5-05 | Tests: tour off under reduced-motion; cancel on input; progress state; no layout leak (listeners removed) | `tests/Integration/*` |
| P5-06 | Re-vendor + SPA parity; final changelog + docs (`plugins/nvoos-content-graph/README.md` public-surface table if a filter is added) | spa-v2, `README.md`, `CHANGELOG.md` |
| P5-07 | **wp.org listing pass:** add `screenshot-7`–`9` (Lens / views / tour) to `.wordpress-org/assets/` via `bin/capture-nvoos-content-graph-screenshots.js`; update `readme.txt` Description/FAQ; auto-tour in the Playground Preview blueprint (`bin/generate-content-graph-blueprint.php`); confirm PCP 0 ERRORs on the release tree | `.wordpress-org/`, `readme.txt`, `bin/`, CI |
| P5-08 | **wp.org fact-check sweep:** `wp_remote_` grep unchanged (no new outbound), CDN grep 0, `External services` unchanged, `.distignore` unchanged | plugin tree |

**Exit:** tour opt-in, reduced-motion-safe, cancellable; all six capabilities shipped behind defaults; version 1.1.0; **wp.org: PCP 0 ERRORs, readme + screenshots + Preview blueprint updated, no new outbound/CDN.**

---

### Track B — Continuous-UI-style showcase on Velocity (waves 6–8; **optional / later**, gated)

Track B depends on the two Proposal 065 npm packages (`nvoos-graph-theme`, `nvoos-content-graph-client`). It is **not** a prerequisite for Track A and is gated on Track A being stable (wave 5 exit) + the 065 packages existing.

### Wave 6 — Extract the two 065 npm packages (prerequisite)  (≈2 dev-days)

| ID | Task | File(s) |
|---|---|---|
| P6-01 | `nvoos-graph-theme`: port `content-graph-theme.js` (+ `content-graph-icons.js`) to an ES module with generated `.d.ts`, injectable config, zero WP globals (065 Option A) | `packages/nvoos-graph-theme/` |
| P6-02 | `nvoos-content-graph-client`: typed REST client for `nvoos-content-graph/v1` (`/graph`, `/nodes`, `/edges`, `/graph/visual-config`, plus `views`) with injectable `endpoints`/`headers`/`fetch`/`credentials` (065 Option B) | `packages/nvoos-content-graph-client/` |
| P6-03 | Package tests + dist tracking + README/credits (follow `adapt-for-npm.cjs` + the repo package rubric) | `packages/*/tests`, `dist/` |
| P6-04 | Consume the packages from the plugin where it already helps (admin stays jQuery IIFE; the packages are the *shared* engine) | optional, additive |

**Exit:** both packages published/consumable; zero WP globals; the plugin theme engine's behaviour is identical through the package (`buildStylesheet`/`applyThemeToChrome`).

### Wave 7 — `templates/graph-showcase` forge template  (≈2–3 dev-days)

| ID | Task | File(s) |
|---|---|---|
| P7-01 | New template `templates/graph-showcase/`: single Astro route, full-bleed stage canvas, director rail (views, basis chips, theme, optics/zoom, tour), keyboard parity `V/S/1–3/F/T` | `examples/nvoos-astro-forge/templates/graph-showcase/` |
| P7-02 | Data: read the Content Graph REST via `nvoos-content-graph-client`; render via `nvoos-graph-theme` + Cytoscape (no forked theme logic) | template `src/` |
| P7-03 | Config block: `graph.endpoint`, `graph.credentialEnv` (env **name** only), `graph.views`, `graph.tour`; zero-state card when REST is unreachable | template `lib/` + `site.json` contract |
| P7-04 | SEO surfaces (`llms.txt`, robots, sitemap, JSON-LD) for the single landing route; `noindex`-friendly for a staging build | template + forge surfaces |
| P7-05 | Add the template to the forge adapter presets (`presets.ts`/`scaffold.ts` explicit-template path); a `sites/<showcase>.json` for the demo tenant | `lib/presets.ts`, `lib/scaffold.ts`, `sites/` |
| P7-06 | Tests: scaffold creates the showcase; the template builds; a11y (keyboard + reduced-motion) checks | `examples/nvoos-astro-forge/tests/` |

**Exit:** `node scripts/forge.mjs <site>.json --template templates/graph-showcase` scaffolds a buildable showcase; no WP globals in the client bundle; the demo tenant renders the Playground fixture graph.

### Wave 8 — Deploy the showcase (Velocity static tier)  (≈1–3 dev-days)

| ID | Task | File(s) |
|---|---|---|
| P8-01 | `deploy-config` for static tier: `deploy.json` `{ runtime: 'static', outputDirectory: '.' }`; mirror branch `site/<showcase>` | `lib/deploy-config.ts`, mirror repo |
| P8-02 | Velocity app settings (Framework `Astro-csr`, Output `.`, Build `npm run build` no-op, Root `./`); set `NVOOS_CG_CREDENTIAL` in the app env (read-only, site-scoped) | Cloudways app + `deploy.json` |
| P8-03 | CORS: app origin in `cors_allowed_origins` + `/nvoos-content-graph/v1` in the CORS guard prefix list (content-graph-spa rule) | site config |
| P8-04 | Staging posture: `NVOOS_FORGE_NOINDEX=1`; publish only explicit demo data; read-only credential cannot hit write routes (negative test) | deploy env + test |
| P8-05 | Verify served artifact after mirror push (pull-after-mirror-push), not the local build | runbook |

**Exit:** showcase served from Velocity; client-only data fetch (no build-time graph snapshot); negative test proves the credential can't reach `/build`/`/export`; a11y passes.

---

## 3. Test & CI gates (per wave)

| Gate | Command / workflow | Expected |
|---|---|---|
| PHP lint | `composer run lint` | no new violations |
| PHP compat (8.1–8.4) | `composer run lint:compat` | clean (PHP 8.1+ plugin) |
| Plugin unit/integration | Docker recipe (test-suite skill): ~163 Unit + ~27 Integration | all pass, +new tests |
| Content-graph CI | `.github/workflows/phpunit-content-graph.yml`, `build-nvoos-content-graph.yml` | green (keep the WP-CLI phar fallback step) |
| Contrast gate | existing PHPUnit contrast suite in `tests/Unit/Visual/` | no regressions; new dimmed/selected assertions pass |
| SPA build + typecheck | `examples/nvoos-pro-spa-vite` / mirror build (`vite.config.ts` aliases, `src/shims/`) | green; every new dep has a tsconfig path or shim |
| Vendored diff | `git diff --no-index plugins/nvoos-content-graph/assets/js/<file> <spa-v2>/upstream/<file>` | empty except documented wrapper delta |
| **wp.org PCP gate** | `Plugin Check (content-graph)` job in `build-nvoos-content-graph.yml` (Docker recipe, test-suite/wporg-submission skills) | **0 ERRORs** on the release tree; no obfuscation tricks |
| **wp.org Guideline 7 sweep** | grep `wp_remote_` over `src/**/*.php` | no new remote call (expected: `Remote/HttpClient.php` + `Commerce/Vendor.php` only) |
| **wp.org Guideline 8 sweep** | grep `cdn|cdnjs|unpkg|jsdelivr|googleapis` over the plugin tree | 0 matches (vendored libs only) |

**Validation checklist (copy into each PR):**
- [ ] `Tokens::visual_config()` returns new keys with valid defaults + invalid-value fallback tests
- [ ] New DOM IDs exist in `SettingsPage.php` **and** the SPA JSX toolbar
- [ ] No per-node `.style()` loops introduced (class toggles only)
- [ ] Reduced-motion honored (no tour/animation)
- [ ] Contrast gate passes; dimming clamp verified
- [ ] Vendored `upstream/` re-synced; diff clean
- [ ] **wp.org:** no new `wp_remote_*`; no new CDN; PCP gate 0 ERRORs
- [ ] `CHANGELOG.md` entry added
- [ ] `readme.txt` updated if user-visible (Description/FAQ); **External services** unchanged unless a service is added
- [ ] Folder `README.md` updated if the public surface changed (`composer run docs:check-folder-readmes`)

---

## 4. Rollout

1. Land Track A Waves 1–3 behind settings that are **additive and default-safe** (Lens/Focus/Basis default-on but visually benign; views default list).
2. Land Wave 4 `cluster_mode` default `off`; validate compound under fcose on the Playground demo; flip default to `label`.
3. Land Wave 5 tour default `off`.
4. Bump `nvoos-content-graph` **1.0.13 → 1.1.0**; changelog entry covers: lens mode, depth-field focus, view presets (+ personal views REST), basis chips, cluster LoD, tour.
5. Re-vendor SPA upstream in the same release window; note in the spa-v2 changelog if user-visible.
6. **Track B (gated, later):** after the 065 packages land (Wave 6), ship `templates/graph-showcase` (Wave 7) and deploy the demo showcase on Velocity (Wave 8). Track B is optional and never blocks Track A.

### 4.1 wp.org release obligations (Track A — the plugin is a WordPress.org listing)

The plugin ships from WordPress.org (`nvoos-content-graph`, 18/18 sign-off at 1.0.7, PCP 0 ERRORs). Every Track A release must keep the listing posture:

1. **No new outbound call** (Guideline 7) — the new capabilities are client-side; verify the `wp_remote_` sweep shows only `Remote/HttpClient.php` + `Commerce/Vendor.php`.
2. **No new CDN / bundled lib** (Guidelines 8/13) — vendored Cytoscape/fcose only; new code is plugin `.js`/`.css`.
3. **PCP gate 0 ERRORs** on the release tree (`Plugin Check (content-graph)` job); no obfuscation/split-string to silence a sniff.
4. **`readme.txt`** — update Description/FAQ for the user-visible features (no **External services** change; these are settings, not services); `Stable tag` == header `Version`; changelog current.
5. **Listing assets** — add `screenshot-7`–`9` for Lens mode / views / tour to `.wordpress-org/assets/` (regenerated via `bin/capture-nvoos-content-graph-screenshots.js`); the **Preview** blueprint (`bin/generate-content-graph-blueprint.php`) can auto-start the tour on "Project Asteria". SVN `assets/` updated at upload (not in the ZIP).
6. **Version/CHANGELOG** — `1.0.13 → 1.1.0`, CHANGELOG entry, `.distignore` review-file exclusions unchanged.
7. **Track B is outside the wp.org ZIP** — the showcase is a separate Velocity static site; it ships nothing into the plugin and is not part of the listing (but still obeys published-data-only + read-only credential).

**Rollback:** every Track A capability is a setting toggled off; no schema migration; no data deletion. Track B is a separate forge static app — rollback is reappointing the mirror branch / archiving the Velocity app, with no impact on the plugin admin.

---

## 5. Risks → task-level mitigations

| Risk | Where handled |
|---|---|
| Lens resize jank | P1-03 debounced resize+fit; reuse fullscreen path; verify admin + SPA |
| Compound + fcose misbehaviour | P4-02 label-first; P4-04 flag; compound opt-in |
| Contrast regression from dimming | P1-05 clamp + P1-07 contrast assertions |
| Reduced-motion violation | P5-02 hard gate + P5-05 test |
| Recency basis missing field | P3-03 open question, degree-only fallback |
| Vendored drift | Sync gate in §3 (`git diff --no-index`) |
| User-meta XSS/bloat | P2-05 sanitize/allowlist/cap; `.text()` rendering only |
| **Track B:** credential leaks | P8-02 secret only via Cloudways env; P8-04 negative test; read-only site-scoped credential |
| **Track B:** showcase serves draft/private nodes | P8-04 published demo data only; read routes require credential/guest token |
| **Track B:** theme drift from the plugin | P6-01/P7-02 the showcase imports `nvoos-graph-theme`; no fork |
| **Track B:** CORS blocks the Velocity origin | P8-03 app origin in `cors_allowed_origins` + the CORS guard prefix |
| **Track B:** 065 packages not yet shipped | Wave 6 is the explicit prerequisite; Track B is gated on it |
| **wp.org:** a new outbound call trips Guideline 7 | P1–P5 add no `wp_remote_*`; the gate sweep asserts only `Remote/HttpClient.php` + `Commerce/Vendor.php` |
| **wp.org:** a new CDN/asset trips Guideline 8 | P1–P5 add no CDN; vendored libs only; new code is plugin `.js`/`.css` |
| **wp.org:** PCP regresses on the release tree | Every wave runs the PCP gate; no obfuscation tricks |
| **wp.org:** readme/screenshot drift | §4.1 steps 4–5: readme + screenshots 7–9 + Preview blueprint in the same release |

---

## 6. Open questions (resolve in Wave 1 kickoff)

- **Q1:** Does the REST node payload include a date/modified field (for `recency`)? Confirm in `src/Graph/` + `Controller::getGraph()`; if missing, either add it (additive) or ship basis without recency.
- **Q2:** Lens mode persistence — session-only (recommended) or user meta?
- **Q3:** Personal-views cap — 12 (proposed); confirm.
- **Q4:** Tour on the frontend shortcode — admin-only (recommended) or opt-in att?
- **Q5:** Fold `layout_preset` into `view` (one control) or keep both?
- **Q6 (Track B):** which tenant hosts the showcase — a dedicated demo tenant first (recommended) or per-customer opt-in?
- **Q7 (Track B):** should the showcase default to the Playground fixture when no live CMS is configured (recommended: yes)?
- **Q8 (Track B):** do the 065 packages ship first (recommended: yes) or is a local theme bundle an interim?

---

## 7. Effort summary

| Wave | Scope | Estimate |
|---|---|---|
| 1 | Lens mode + depth-field focus | ~2 dev-days |
| 2 | View presets + personal-views REST | ~2 dev-days |
| 3 | Basis chips | ~1 dev-day |
| 4 | Cluster LoD (label → compound) | ~2 dev-days |
| 5 | Auto-pilot tour + polish | ~2 dev-days |
| — | Tests/CI/sync overhead (folded into each wave) | ~1 dev-day |
| **Track A total** | | **~7–11 dev-days** |
| 6 (B) | Extract the two 065 npm packages (prerequisite) | ~2 dev-days |
| 7 (B) | `templates/graph-showcase` forge template | ~2–3 dev-days |
| 8 (B) | Deploy the showcase (Velocity static tier) | ~1–3 dev-days |
| **Track B total (optional, later)** | | **~5–8 dev-days** |

---

## 8. References

- Proposal 231: [`../proposals/231-content-graph-continuous-experience-proposal.md`](../proposals/231-content-graph-continuous-experience-proposal.md)
- Proposal 034 (visual experience system): [`../proposals/034-nvoos-content-graph-visual-experience-enhancement.md`](../proposals/034-nvoos-content-graph-visual-experience-enhancement.md)
- Proposal 065 (theme engine + REST client npm packages): [`../proposals/065-content-graph-npm-packages-proposal.md`](../proposals/065-content-graph-npm-packages-proposal.md)
- Skills: `.agents/skills/mcp-ai-wpoos-content-graph-spa/SKILL.md`, `.agents/skills/nvoos-forge-deploy/SKILL.md`, `.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md`
- Existing surfaces: `plugins/nvoos-content-graph/src/Visual/Tokens.php`, `src/Admin/Sections/AppearanceSection.php`, `src/Admin/SettingsPage.php`, `assets/js/content-graph-admin.js`, `src/Rest/Controller.php` (`getVisualConfig`), `src/Frontend/Shortcode.php`
- Track B: `examples/nvoos-astro-forge/lib/scaffold.ts` (explicit `template` path + additive variants), `lib/presets.ts`, `lib/deploy-config.ts` (static tier), `templates/blog/` (reference template), `sites/*.json` (profile contract); `.agents/skills/nvoos-forge-deploy/SKILL.md` §"Tier 1 — static"
