# Implementation plan — Proposal 196 Media Studio as a WordPress.org plugin

> **Status:** Not started (2026-12-10)
> **Companion:** [`196-standalone-media-studio-wporg-proposal.md`](196-standalone-media-studio-wporg-proposal.md)
> **Research:** [`196-standalone-media-studio-wporg-research.md`](196-standalone-media-studio-wporg-research.md)
> **Host surface:** `addons/media-studio` (0.8.0 → 1.0.0) — one artifact, published and distributed as `nvoos-media-studio`
> **Blocking dependency:** none. Phase 1 is independent of the base plugin's directory status.

---

## 0. Objective, non-goals, definition of done

**Objective:** turn `addons/media-studio` into a plugin that installs, activates, and performs a complete image-editing workflow on a stock WordPress site with **no NV oOS plugin and no AI provider**, while remaining the same artifact that gains agent and multi-output capabilities when NV oOS is present.

**Non-goals for 1.0.0:**

- Reimplementing the five Gemini image tools.
- A provider-specific API-key screen or SDK.
- Multi-output layer intelligence (decompose/segment/depth/vectorize) in the free tier.
- Real-time collaboration, PSD compatibility, vector illustration.
- Changing the document schema, CPT, or REST namespace.
- Renaming the internal "Canvas Studio" mode.

**Definition of done:**

1. `wp plugin install nvoos-media-studio-1.0.0.zip --activate` on WordPress 6.7 and 7.1.5 with `WP_DEBUG` on produces no fatal, no notice, and no `debug.log` entry attributable to the plugin.
2. A two-layer document can be created, masked, brand-checked, exported to the Media Library, and provenanced **without** an AI provider.
3. With NV oOS active, agent tools register and multi-output operations appear with zero configuration.
4. Plugin Check at full severity: zero blocking findings on the extracted ZIP.
5. `.github/scripts/check-wporg-compliance.php`: zero findings.
6. `readme.txt` passes the house checklist (§8.2).

---

## 1. Workstreams

| ID | Workstream | Outcome | Depends on |
|---|---|---|---|
| W0 | Inventory & decisions | Complete reference map of base-plugin coupling; floor and naming frozen | — |
| W1 | Provider seam | Core AI Client default backend; filterable backend map; no dead UI | W0 |
| W2 | Capability & cost seam | `capabilities`/`cost_estimate` filters replace `WP_MCP_AI_*` calls | W1 |
| W3 | Local hardening | Mask validation fallback, SVG degradation, admin-notice scoping, embed-page gating | W0 |
| W4 | Packaging | `readme.txt`, `.distignore`, `LICENSE`, banner, version 1.0.0 | W1–W3 |
| W5 | Validation matrix | PCP report, clean-install smoke, PHPUnit/Vitest gates on 3 WP versions | W4 |
| W6 | Listing assets | Icon, banner, 5 screenshots, captions, optional Playground blueprint | W5 |
| W7 | Submission & review | Uploaded ZIP, reviewer replies, approval | W6 |
| W8 | Post-approval | SVN tags, public mirror workflow, cross-links, docs catch-up | W7 |

Critical path: **W0 → W1 → W3 → W4 → W5 → W7**.

---

## 2. Phase 0 — Inventory and frozen decisions (0.5 day)

### 2.1 Coupling inventory

Produce `docs/project/plans/196-media-studio-coupling-inventory.md` from:

```bash
grep -rn "WP_MCP_AI_" addons/media-studio/includes --include="*.php"
grep -rn "nvoos_media_studio_\|nvoos_canvas_" addons/media-studio/includes --include="*.php"
grep -rn "wp_mcp_ai_" addons/media-studio/includes --include="*.php"
```

Classify every hit into exactly one bucket:

| Bucket | Action |
|---|---|
| `optional-integration` | Wrap in `class_exists()` + filter; keep |
| `replace-with-core` | Replace with core AI Client |
| `replace-with-local` | Implement locally or drop |
| `agent-surface` | Keep inert; loaded only when `WP_MCP_AI_Tool_Interface` exists |

Expected hits (from the 2026-12-10 read): `Tool_Registry`, `Tool_Interface`, `Model_Config`, `Cost_Tracker`, `Logger`, `Admin_Settings`, `Image_Mask_Validator`, `SVG_Sanitizer`, `wp_mcp_ai_register_tools`, `WP_MCP_AI_PRO_PATH`, `WP_MCP_AI_Fashion_Batch`.

### 2.2 Frozen decisions

| Decision | Value | Fallback |
|---|---|---|
| Plugin name / slug | `NV oOS Media Studio` / `nvoos-media-studio` | — |
| Version | `1.0.0` | — |
| `Requires at least` | `6.7` (fixes `wp_generate_uuid4()`) | `7.0` if PCP flags the guarded AI call |
| `Requires PHP` | `8.1` | — |
| `Tested up to` | `7.1` (readme only) | — |
| `Requires Plugins` | **none** | — |
| Async backend | Action Scheduler when present, single-event cron otherwise | — |
| Free AI surface | Single-image generate + edit only | — |

**Exit:** inventory reviewed; no hit unclassified; decisions recorded in the proposal §3.3.

---

## 3. Phase 1 — Provider seam (2–3 days)

### 3.1 New file: `includes/ai/class-nvoos-media-studio-core-ai-provider.php`

Responsibilities:

1. Guard: `function_exists( 'wp_ai_client_prompt' )`.
2. Support check: `is_supported_for_image_generation()`.
3. Generate: `with_text()` → `as_output_file_type( FileTypeEnum::inline() )` → `generate_image_result()`.
4. Edit: `with_file( new File( $path, $mime ) )` plus the prompt.
5. Persist: `wp_upload_bits()` → `wp_insert_attachment()` → `wp_generate_attachment_metadata()`, modelled on the core developer-blog example.
6. Return the same envelope shape the canvas already expects (`attachment_id`, `url`, `mime_type`, `width`, `height`, `provider`, `model`, `usage`).

Skeleton:

```php
final class NV_oOS_Media_Studio_Core_AI_Provider {

    public static function is_available(): bool {
        if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
            return false;
        }
        if ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) {
            return false;
        }
        return (bool) wp_ai_client_prompt()
            ->with_text( 'test' )
            ->is_supported_for_image_generation();
    }

    public static function edit( string $prompt, string $path, string $mime, string $orientation = '' ) {
        // with_text()->with_file()->as_output_file_type()->generate_image_result()
        // then persist and return the canonical envelope.
    }
}
```

Rules:

- **No** `using_model_preference()` in 1.0.0. Preferences hardcode a vendor; the free tier must work with whatever the site configured.
- Every error path returns `WP_Error` with a `status` and an actionable message naming **Settings → Connectors**.
- Never log prompt text; log the operation slug and the provider/model only.

### 3.2 Modify: `includes/canvas/class-nvoos-media-studio-canvas-operations.php`

- Delete the `const BACKENDS` map.
- Add `get_backends()` with `apply_filters( 'nvoos_media_studio_operation_backends', array() )`.
- Register the core provider for the operations it can perform: `precise-edit`, `cutout`, `recolor`, `remove-object`, `background`.
- `estimate()` returns `null` (unknown) unless `nvoos_media_studio_cost_estimate` supplies a value.
- `execute()` returns `nvoos_media_studio_operation_unavailable` with `status: 501` for unbacked operations — and the REST layer **filters those slugs out** of `/canvas/recipes` so the UI never offers them.

### 3.3 Modify: `includes/ai/class-nvoos-media-studio-ai-service.php`

| Current | Replacement |
|---|---|
| `WP_MCP_AI_Model_Config::get_available_providers()` | `apply_filters( 'nvoos_media_studio_capabilities', array() )`; standalone builds report `core_ai` |
| `WP_MCP_AI_Tool_Registry` lookups | `get_backends()` |
| `WP_MCP_AI_Cost_Tracker::estimate()` | `apply_filters( 'nvoos_media_studio_cost_estimate', null, $tool, $args )` |
| `WP_MCP_AI_Logger::log_event()` | `apply_filters( 'nvoos_media_studio_log', null, $event, $message, $context )`; no-op by default |
| `WP_MCP_AI_Admin_Settings::get_settings()` | Local option `nvoos_media_studio_settings`, with the Gemini key section removed |
| Fashion transforms (`on-model`, `face-swap`, `try-on`, `model-swap`) | Removed from `TRANSFORMS` |

### 3.4 Modify: `includes/ai/class-nvoos-media-studio-output-pipeline.php`

`generate_alt_text()`: when the tool registry is absent, generate alt text through `wp_ai_client_prompt()->with_file()->generate_text()` behind the existing `nvoos_media_studio_alt_text` filter; skip silently when unavailable.

### 3.5 Modify: `includes/class-nvoos-media-studio-plugin.php`

`register_tools()` already early-returns without `WP_MCP_AI_Tool_Interface`. Keep that guard and add a comment explaining the adapter rationale. Do **not** register an `admin_notices` upsell.

### 3.6 Front-end changes (`src/`)

- Fetch capabilities from `/nvoos-media-studio/v1/ai/capabilities` (existing route) and render the AI panel only when `transforms` is non-empty.
- Remove dead buttons for unavailable operations; show a one-line explanation only on the settings/tools screen, never as a dashboard notice.
- Keep the a11y lint green (`npm run lint:a11y`).

**Exit criteria:**

- On a site with no AI provider: `/canvas/recipes` returns only local recipes; no AI control renders.
- On a site with an image-capable Connector: a single-image edit round-trips to a new attachment.
- `grep -rn "WP_MCP_AI_" includes/ai includes/canvas/class-nvoos-media-studio-canvas-operations.php` returns only guarded integration code.

### 3.7 Spike harness (run before Phase 1 is considered complete)

`bin/spike-media-studio-ai-client.php` answers R7-1 and R7-2 against the site's configured provider. It makes up to three paid image requests, writes nothing to the Media Library, and redacts payloads in its report.

```bash
NVOOS_SPIKE_CONFIRM=1 wp eval-file bin/spike-media-studio-ai-client.php <attachment-id>
```

Record the output in `docs/project/plans/196-spike-ai-client-results.md`. Decision rules:

| Observation | Consequence |
|---|---|
| `edit_source_plus_mask` returns an image | Brush/lasso masks can drive AI edits in the free tier |
| `edit_source_plus_mask` throws or returns a WP_Error | Mask stays a compositing tool; AI edits are prompt-described |
| Any `count_*` method reports >1 | Multi-output is reachable from core; re-base the paid tier on batch/agents/governance |
| `edit_one_file` fails | The free AI tier is not viable on this provider; ship 1.0.0 without it |

---

## 4. Phase 2 — Local hardening (1–2 days)

### 4.1 Mask validation

Current behaviour is the bug: when `WP_MCP_AI_Image_Mask_Validator` is absent, `upload_mask()` keeps the attachment with `'validated' => false`.

Required:

1. Add `nvoos_media_studio_mask_validator` filter (`WP_Error` rejects, array/`true` accepts, `null` falls through).
2. Default validator (`NV_oOS_Media_Studio_Mask_Validator`) checks:
   - readable PNG (`getimagesize` type, not just the magic bytes);
   - dimensions exactly equal the base image when a base is supplied;
   - patch aspect ratio ≤ 8:1;
   - at least one non-transparent pixel. A **fully opaque** mask is allowed — "edit the whole image" is a valid operation, so requiring transparency would have rejected it.
   - the existing 10 MB transport ceiling is unchanged. The 2 MB figure in the proposal is an AI *patch* budget enforced by the operation layer, not a transport rule; applying it here would reject legitimate large brush masks.
3. On failure: delete the attachment and return `nvoos_canvas_invalid_mask` (`400`).

### 4.2 SVG layer rendering

`get_svg()` returns a 500 when no sanitiser is loaded. Replace with:

- If `NV_oOS_Media_Studio_SVG_Sanitizer` (new, local) or `WP_MCP_AI_SVG_Sanitizer` exists → sanitise and serve with `Content-Type: image/svg+xml`, `X-Content-Type-Options: nosniff`.
- Otherwise → `415 nvoos_canvas_svg_unsupported`, and the capabilities payload advertises `svg: false` so the layer type is hidden.

The local sanitiser may be a thin wrapper over an existing GPL-compatible library or an allowlist DOM pass: remove `script`, `foreignObject`, event handlers, external `href`/`xlink:href`, and `url()` references.

### 4.3 Admin surface

| File | Change |
|---|---|
| `includes/class-nvoos-media-studio-plugin.php` | Scope `maybe_render_missing_bundle_notice()` to the plugin's own screen (`get_current_screen()`), not every admin page |
| `includes/class-nvoos-media-studio-plugin.php` | `maybe_provision_embed_page()`: create the page as **draft**, run only when the Pro SPA surface is present, and expose `nvoos_media_studio_provision_embed_page` (default `false`) |

### 4.4 GD and memory

- Export already returns `nvoos_canvas_gd_missing`; add the same guard to any new path.
- Add a pre-flight size check: refuse documents whose `width × height` exceeds the filterable `nvoos_media_studio_max_pixels` (default 33 MP) with an actionable message, before allocating the canvas.

### 4.5 Async

Verify the cron fallback on a site with no Action Scheduler: enqueue → single event → op completes → polling returns `done`. Add a regression test.

**Exit criteria:** mask rejection test green; SVG path returns 415 not 500; admin notices appear only on the plugin screen; export of a 2-layer doc succeeds with AS absent.

---

## 5. Phase 3 — Packaging and readme (1 day)

### 5.1 Version and headers

| Location | Value |
|---|---|
| `nvoos-media-studio.php` header `Version` | `1.0.0` |
| `NVOOS_MEDIA_STUDIO_VERSION` | `1.0.0` |
| `package.json` `version` | `1.0.0` |
| `readme.txt` `Stable tag` | `1.0.0` |
| Changelog | `= 1.0.0 =` entry |

Header changes:

```php
/**
 * Plugin Name: NV oOS Media Studio
 * Description: Layer-based image editor with brand-lock tokens, WCAG contrast checks, and provenance-stamped export to the Media Library.
 * Version:     1.0.0
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * License: GPLv3 or later
 * Text Domain: nvoos-media-studio
 */
```

Note: no `Tested up to` in the header (PCP `plugin_header_tested_up_to_not_allowed`).

### 5.2 `readme.txt` skeleton

Follow `plugins/nvoos-content-graph/readme.txt` exactly.

```text
=== NV oOS Media Studio ===

Contributors: vsamtani
Tags: image editor, layers, brand, media library, accessibility
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Layer-based image editor with brand-lock tokens, WCAG contrast checks, and provenance-stamped export.

== Description ==
== Installation ==
== Frequently Asked Questions ==
== Screenshots ==
== Changelog ==
== Upgrade Notice ==
== External services ==
== Source code ==
== Privacy ==
== Works with NV oOS ==   (optional integration, one short section)
```

Content requirements:

- Description leads with the local workflow; AI appears only after the export/provenance section.
- `== External services ==` names exactly two outbound paths: the AI provider configured in **Settings → Connectors** (only when the user runs an AI action) and the optional admin-supplied C2PA signing URL.
- `== Source code ==` gives the public source URL (the monorepo path above; a dedicated mirror may replace it after Phase 7), `npm ci && npm run build`, and where `src/` lives.
- `== Privacy ==` states: no telemetry; prompt retention defaults to `hash`; nothing is sent anywhere until a user runs an AI action.
- `== Screenshots ==` has exactly as many captions as `screenshot-N.png` files, contiguous from 1.
- ≤ 300 characters per `== Upgrade Notice ==` entry.

### 5.3 Build and packaging

1. Add `esbuild.config.cjs` banners:

```js
banner: {
  js:  '/*! NV oOS Media Studio | GPL-3.0-or-later | source: https://github.com/nvdigitalsolutions/mcp-ai-wpoos/tree/alpha-working/addons/media-studio | build: npm run build */',
  css: '/*! NV oOS Media Studio | GPL-3.0-or-later | source: https://github.com/nvdigitalsolutions/mcp-ai-wpoos/tree/alpha-working/addons/media-studio */',
},
```

The banner points at the public monorepo path, which exists at packaging time. If Phase 7 creates a dedicated mirror, update the banner in the **next** release; do not block 1.0.0 on the mirror.

2. Add `addons/media-studio/.distignore` and mirror it in:
   - `.github/workflows/build-spa-addons.yml` excludes;
   - `.gitattributes` (`export-ignore`);
   - the public mirror workflow.

Exclude: `node_modules/`, `src/`, `tests/`, `package*.json`, `esbuild.config.cjs`, `eslint.config.js`, `tsconfig.json`, `vitest.config.ts`, `.gitignore`, `.distignore`, `README.md`, `*.map`.

3. Include `LICENSE` (GPL-3.0 text) at the ZIP root.
4. Confirm `THIRD_PARTY_NOTICES.txt` ships (it is a licence obligation, not a dev file).
5. Verify the ZIP:
   - `readme.txt` present at root;
   - no dotfiles, no `NUL`, no backslash entry names;
   - `unzip -l | grep -E '\.gitkeep|\.DS_Store|NUL'` empty.

**Exit:** `nvoos-media-studio-1.0.0.zip` built with the exact CI exclude list; version consistent in five places.

---

## 6. Phase 4 — Validation matrix (1–2 days)

### 6.1 Plugin Check

Copy `bin/run-docs-hub-plugin-check.sh` → `bin/run-media-studio-plugin-check.sh`, changing the staging slug and exclude list. Run at **full severity** (not `--severity=5`) against the extracted ZIP.

Gate:

- **Zero** findings of `type: ERROR`.
- Every WARNING triaged in the plan with a verdict (falsifiable, intentional, or fix).
- Record the raw report at `docs/project/audits/2026-12/196-media-studio-pcp.json`.

Expected known items to adjudicate:

| Code | Expected verdict |
|---|---|
| `AIProvider.DirectIntegration` | Absent (core client) |
| `CodeAnalysis` on `wp_ai_client_prompt` | Fix by floor bump if present |
| `PrefixAllGlobals` on shared `nvoos_` prefix | Intentional across the family; document |
| `NonPrefixedTraitFound` | Absent unless a stub was added |
| bundled React / G13 | Adjudicate per R7-6 |

### 6.2 Clean-install smoke

For each of WP **6.7.4**, **7.0.x**, **7.1.5** × PHP **8.1**, **8.4**:

1. Fresh WP, `WP_DEBUG=true`, `WP_DEBUG_LOG=true`.
2. Install the ZIP, activate.
3. Assert routes exist:

```bash
wp eval 'foreach ( rest_get_server()->get_routes() as $k => $v ) { if ( 0 === strpos( $k, "/nvoos-media-studio/v1/" ) ) { echo $k . "\n"; } }'
```

4. Create a document, add two layers, apply a mask, export.
5. Assert the attachment exists, has `_nvoos_canvas_*` meta, and IPTC fields.
6. Assert `wp-content/debug.log` contains no line mentioning `nvoos` / `media-studio`.
7. Repeat with **no AI provider** (must fully pass) and with a provider (AI panel appears).

### 6.3 Automated suites

```bash
# PHP
docker exec oos-wp sh -c 'cd /var/www/html/wp-content/plugins/mcp-ai-wpoos && vendor/bin/phpunit \
  --no-coverage \
  addons/media-studio/tests/test-canvas-document.php \
  addons/media-studio/tests/test-canvas-rest.php \
  addons/media-studio/tests/test-canvas-jobs.php \
  addons/media-studio/tests/test-canvas-recipes.php \
  addons/media-studio/tests/test-canvas-tools.php \
  addons/media-studio/tests/test-canvas-brand.php \
  addons/media-studio/tests/test-canvas-provenance.php \
  addons/media-studio/tests/test-ai-service.php \
  addons/media-studio/tests/test-rest.php \
  addons/media-studio/tests/test-shortcode.php'

# JS
cd addons/media-studio && npm ci && npm run typecheck && npm test && npm run lint:a11y && npm run build
```

New tests to add:

| File | Covers |
|---|---|
| `tests/test-provider-core-ai.php` | Support check short-circuit; envelope shape; `WP_Error` propagation; no prompt logging |
| `tests/test-provider-seam.php` | `get_backends()` default empty; filter merge; NV oOS map precedence |
| `tests/test-mask-fallback.php` | Non-PNG rejected; wrong dimensions rejected; transparent+opaque accepted; oversize rejected |
| `tests/test-degradation.php` | No registry → `501`; recipes filtered; SVG advertises `false` |
| `tests/test-admin-scoping.php` | Notice only on plugin screen; embed page draft + opt-in |
| `tests/test-async-cron-fallback.php` | AS absent → single event → completion |

Target: +25–35 tests, no GD skips beyond the existing six.

### 6.4 Compliance gate

```bash
php .github/scripts/check-wporg-compliance.php
```

Must return zero findings. If any "upgrade"/"pro" string is flagged in rendered UI, remove it rather than annotating.

**Exit:** PCP report archived; matrix table filled; all six new suites green; compliance gate clean.

### 6.5 Phase 4 result (2026-12-10)

`bin/run-media-studio-plugin-check.sh` at **full severity** against a 31-file ZIP-shaped tree, on the container's latest WordPress:

| Result | Value |
|---|---|
| `wp plugin check` exit | 0 |
| ERROR findings | **1** — `inlined_react_dom` |
| WARNING findings | 2 |

Fixed in this pass: two `hidden_files` errors (`assets/dist/.gitkeep`, `languages/.gitkeep` now excluded), `outdated_tested_upto_header` (`Tested up to: 7.2`), and `unexpected_markdown_file` (`THIRD_PARTY_NOTICES.md` → `.txt`).

Warnings, triaged:

| Warning | Location | Verdict |
|---|---|---|
| `Squiz.PHP.DiscouragedFunctions.Discouraged` (`set_time_limit`) | `canvas-operations.php` | Intentional: guarded by `function_exists`; queued operations do not depend on it |
| `NonPrefixedHooknameFound` (`wp_mcp_ai_accept_raw_credential_header`) | `canvas-rest.php` | Intentional: the hook belongs to the NV oOS base plugin; renaming would break the integration |
| `NonPrefixedVariableFound` ×2 | `uninstall.php` | Fixed in this pass (`$nvoos_media_studio_canvas_*`) |

**Resolved — `inlined_react_dom` (2026-12-10).** Plugin Check 2.2.0 flags a bundled ReactDOM. WordPress 7.2 ships React **18.3.1** (`react`, `react-dom`, `react-jsx-runtime` handles, verified in `wp-includes/script-loader.php`), so the fix was to align with core rather than justify a second copy:

- `react`/`react-dom` pinned to `18.3.1`; `react-konva` to `18.2.16`; `konva` to `9.3.22`.
- esbuild `wp-react-externals` maps `react → window.React`, `react/jsx-runtime → window.ReactJSXRuntime`, `react-dom/client → window.wp.element`.
- The script declares `wp-i18n`, `wp-element`, `react-jsx-runtime` as dependencies (`wp-element` depends on `react` and `react-dom` only, so the JSX runtime is explicit).

Evidence:

| Gate | Result |
|---|---|
| Plugin Check (full severity) | **0 errors**, 2 intentional warnings |
| Bundle | 817,956 B gzip; no React/ReactDOM strings in the artifact |
| JS suites | typecheck + 55 Vitest + a11y lint green on React 18 |
| Runtime (`bin/check-media-studio-konva.js`) | React **18.3.1**, `wp.element.createRoot` function, island present, **1 Konva `<canvas>`**, **0 console/page errors** |

The runtime check loads a logged-in page rendering `[nvoos_media_studio_app mode="canvas-studio"]`. The QA container's pretty permalinks are unrouted, so the check used plain permalinks temporarily; that is an environment quirk, not plugin behaviour.

Submission gate now meets 0 errors. Everything else in the 18-guideline matrix verifies.

---

## 7. Phase 5 — Listing assets (0.5–1 day)

| Asset | Spec | Content |
|---|---|---|
| `icon-128x128.png`, `icon-256x256.png` | square, no text | Layer/mask glyph |
| `banner-772x250.png`, `banner-1544x500.png` | safe zone respected | "Brand-locked export" headline |
| `screenshot-1.png` | canvas with 3 layers + inspector | "Build a composition from Media Library images" |
| `screenshot-2.png` | mask being drawn | "Mask only the part you want to change" |
| `screenshot-3.png` | Brand Lock + contrast panel | "Colours and type checked against WCAG 2.2" |
| `screenshot-4.png` | export dialog + provenance summary | "Export with IPTC and a C2PA manifest" |
| `screenshot-5.png` | edit graph / branch | "Keep every version, branch instead of undo" |

Rules:

- Capture from a clean one-off WordPress (per the submission skill's "clean one-off capture environment"), not the shared QA site.
- Captions in `readme.txt` must be 1:1 with file ordinals.
- Do **not** show the AI panel in the primary screenshots.
- Optional: `assets/blueprints/blueprint.json` for Live Preview; the blueprint must install the plugin itself as its first step.

Update `.wordpress-org/README.md` with the asset table in the same commit.

### 7.1 Result (2026-12-11)

Captured from an isolated WordPress 6.9 / PHP 8.3 stack running **only** the
standalone plugin plus the NV oOS Design System companion (for the Brand Lock
palette). The demo document is 1,800 × 1,200 with 7 layers, 2 references, 4
graph nodes, a real composite export (`partial` provenance, SHA-256 recorded),
and 2 masters. No base plugin and no AI provider were active.

| Asset | Result |
|---|---|
| `icon-128x128.png`, `icon-256x256.png` | 5.2 KB / 11.9 KB, layered-card glyph |
| `banner-772x250.png`, `banner-1544x500.png` | 62.7 KB / 218.1 KB |
| `screenshot-1.png` | 1680 × 1260, layer canvas + inspector + edit graph |
| `screenshot-2.png` | 1680 × 1260, rectangle mask in progress |
| `screenshot-3.png` | 1680 × 1260, Brand Lock palette, fonts and contrast |
| `screenshot-4.png` | 1680 × 1260, proof view and export manifest |
| `screenshot-5.png` | 1680 × 1260, edit graph masters and operations |

All five screenshots are 4:3 (1680 × 1260; WordPress.org displays 772 × 579).
Captions in `readme.txt` are 1:1 with the ordinals. `.wordpress-org/` is
excluded by `.distignore`, the plugin-check staging list, and
`build-spa-addons.yml`.

The capture pass fixed six UI defects that the clean install exposed:

1. Layer rows were squeezed into a 220 px column, hiding every layer name;
   they now use a two-line row (name above tools).
2. The Brand Lock panel had no card styling, so its `h2`/`h3` rendered at
   theme sizes; it now matches the other panels.
3. Brand swatches showed token IDs because the adapter read a non-existent
   `name` property. They now show token labels, and email-only tokens are
   excluded from the canvas palette.
4. The side column stacked Inspector + Brand + Recipes + graph into a
   2,000 px scroll. It is now a three-way Inspector / Brand / Recipes
   switcher, and the edit graph sits under the canvas where it has width.
5. The mask overlay was white-on-light and nearly invisible; it is now
   terracotta (`#C86D49`) with a translucent fill.
6. With no provider configured the recipe form rendered empty controls
   underneath the "recipes are hidden" hint; the form is now omitted, and
   cancelling a mask clears the stale "Mask ready" notice.

---

## 8. Phase 6 — Submission and review loop

### 8.1 Submit

1. Build the ZIP from the tagged commit.
2. Upload at `wordpress.org/plugins/developers/`, request slug `nvoos-media-studio`.
3. Keep the ZIP SHA-256 and size recorded in the submission pack.

### 8.2 Reviewer-reply checklist

Every reply must quote only verified paths and test counts (the T2 incident in the submission skill). Re-read before sending.

For each finding category, reuse the playbook:

| Finding | Fix |
|---|---|
| Missing `Tested up to` in readme | Add to `readme.txt` only |
| Notices on every admin page | Scope to plugin screen |
| Auto-created content | Draft + opt-in |
| Minified bundle without source | `== Source code ==` + banner |
| "Calling files remotely" | Re-frame as a service in `== External services ==`; confirm the signer URL is admin-supplied |
| Trialware suspicion | Point at the "works without NV oOS" test in this plan |

### 8.3 Version discipline

Per the submission skill: nothing has been published yet, so **keep 1.0.0 across review iterations**. Bump only if a public GitHub release/tag already exists or SVN has tagged the version.

---

## 9. Phase 7 — Post-approval

1. SVN: commit `trunk/`, tag `tags/1.0.0/`, commit assets.
2. Create `.github/workflows/sync-nvoos-media-studio.yml` (subtree split, modelled on `sync-nvoos-design-system.yml`, guarded token step).
3. Add a short "Related plugins" line to the four existing readmes; do not add dashboard notices to them.
4. Update `addons/media-studio/README.md` with the listing URL and support link.
5. Add the listing to `docs/` (single entry, no separate marketing page).
6. Docs catch-up entry in the next release notes.

---

## 10. File-by-file change list

| File | Change | Phase |
|---|---|---|
| `includes/ai/class-nvoos-media-studio-core-ai-provider.php` | **New** — core AI Client provider | 1 |
| `includes/canvas/class-nvoos-media-studio-canvas-operations.php` | `BACKENDS` const → `get_backends()` filter; `estimate()` nullable | 1 |
| `includes/ai/class-nvoos-media-studio-ai-service.php` | Remove `WP_MCP_AI_*`; filters; drop fashion transforms | 1 |
| `includes/ai/class-nvoos-media-studio-output-pipeline.php` | Alt text via core client or filter | 1 |
| `includes/canvas/class-nvoos-media-studio-canvas-rest.php` | Mask validator filter + fallback; SVG 415; capabilities filtering | 1–2 |
| `includes/canvas/class-nvoos-media-studio-mask-validator.php` | **New** — local structural mask validator | 2 |
| `includes/canvas/class-nvoos-media-studio-canvas-brand.php` | No change expected (already degrades) — verify | 2 |
| `includes/canvas/class-nvoos-media-studio-canvas-export.php` | Pre-flight pixel ceiling; keep GD guard | 2 |
| `includes/class-nvoos-media-studio-plugin.php` | Notice scoping; embed-page draft + opt-in | 2 |
| `includes/svg/class-nvoos-media-studio-svg-sanitizer.php` | **New** — local sanitiser or wrapper | 2 |
| `src/**` | Hide unavailable recipes; remove dead AI controls | 1 |
| `esbuild.config.cjs` | License/source banner; `wp-react-externals` mapping | 3 |
| `nvoos-media-studio.php` | Header + description + `Requires at least: 6.7` | 3 |
| `package.json` | Version 1.0.0; React/ReactDOM 18.3.1; react-konva 18.2.16; konva 9.3.22 | 3 |
| `includes/shortcode/class-nvoos-media-studio-shortcode.php` | Script deps `wp-element` + `react-jsx-runtime` | 3 |
| `readme.txt` | **New** — listing readme | 3 |
| `.distignore` | **New** — packaging excludes | 3 |
| `LICENSE` | **New** — GPL-3.0 text | 3 |
| `tests/test-provider-core-ai.php` | **New** | 1 |
| `tests/test-provider-seam.php` | **New** | 1 |
| `tests/test-mask-fallback.php` | **New** | 2 |
| `tests/test-degradation.php` | **New** | 2 |
| `tests/test-admin-scoping.php` | **New** | 2 |
| `tests/test-async-cron-fallback.php` | **New** | 2 |
| `src/__tests__/fashion-studio.test.tsx` | Scope the review assertion to the dialog (React 18 commits the status and dialog together) | 4 |
| `bin/run-media-studio-plugin-check.sh` | **New** — PCP runner | 4 |
| `bin/check-media-studio-konva.js` | **New** — in-browser React/Konva verification | 4 |
| `.wordpress-org/assets/*` | **New** — icon/banner/screenshots | 5 |
| `.github/workflows/sync-nvoos-media-studio.yml` | **New** — mirror | 7 |

No change to: `nvoos_canvas` CPT, `nvoos-canvas-doc/v1`, `/nvoos-media-studio/v1/canvas/*` routes, `uninstall.php` (review only), `THIRD_PARTY_NOTICES.txt` (verify contents).

---

## 11. Test matrix

| Dimension | Values |
|---|---|
| WordPress | 6.7.4, 7.0 latest, 7.1.5 |
| PHP | 8.1, 8.4 |
| AI provider | none, image-capable Connector |
| Design System | absent, active |
| NV oOS | absent, active |
| GD | present, absent |
| Action Scheduler | present, absent |
| Role | `administrator`, `editor`, `author` (must be denied writes) |

Minimum executed combinations: the 6 WP×PHP cells **without** a provider and **without** NV oOS (the G16 proof), plus one cell with both integrations on.

---

## 12. Acceptance criteria per phase

| Phase | Gate |
|---|---|
| 0 | Every `WP_MCP_AI_*` hit classified; floor/naming frozen |
| 1 | No-provider site hides AI; provider site round-trips an edit; no unguarded base reference |
| 2 | Mask rejection, SVG 415, notice scoping, AS fallback all tested |
| 3 | ZIP contains `readme.txt` + `LICENSE`; version consistent in five places; no dotfiles |
| 4 | PCP zero ERRORs; six new suites green; compliance script clean; debug.log clean |
| 5 | 5 screenshots, captions 1:1, assets committed and excluded from ZIP |
| 6 | Submission accepted or findings fixed with a version kept at 1.0.0 |
| 7 | SVN tag, mirror workflow green, cross-links added |

---

## 13. Risk register and mitigations

| ID | Risk | Trigger | Response |
|---|---|---|---|
| P-R1 | Core AI Client cannot edit with a mask (R7-1 false) | Spike result | Free tier ships generate + prompt-described edits; mask remains a compositing tool; document the limit |
| P-R2 | Multi-output is achievable via core (R7-2 true) | Spike result | Move decompose into the free tier or re-base the paid tier on batch/agents/governance only |
| P-R3 | PCP flags guarded AI call | Phase 4 report | Bump `Requires at least` to 7.0; re-run |
| P-R4 | G13 React finding | Phase 4 report | Externalise React to `wp-element`; measure bundle impact |
| P-R5 | Export memory blow-up | Phase 2 probe | Lower default `nvoos_media_studio_max_pixels`; document the filter |
| P-R6 | Reviewer reads the split as trialware | Review | Reply with the no-provider test evidence and the §1 ladder; offer to remove the "Works with NV oOS" section |
| P-R7 | Artifact drift between addon and listing | Any release | One artifact; `.distignore` tri-sync check in Phase 3 |

---

## 14. Rollback

- **Feature-level:** `nvoos_media_studio_canvas_enabled` (filter, default true) disables the canvas, routes, and CPT registration without deactivating the plugin.
- **Release-level:** merge the change behind a `1.0.0` tag only after Phase 4; the previous addon state is the last commit on `alpha-working` before Phase 1.
- **Directory-level:** SVN tags are immutable; a bad release ships `1.0.1`, never a re-tag.
- **Data:** `uninstall.php` already removes the CPT and options; verify it is opt-in and does not run on deactivation.

---

## 15. Estimate

| Phase | Effort |
|---|---|
| 0 | 0.5 d |
| 1 | 2–3 d |
| 2 | 1–2 d |
| 3 | 1 d |
| 4 | 1–2 d |
| 5 | 0.5–1 d |
| 6 | elapsed (review) |
| 7 | 0.5 d |
| **Total build** | **6.5–10 days** |

Assumes the existing 55 Vitest / 60 PHPUnit canvas suites stay green and no schema change is required.

---

## 16. What not to do

- Do **not** add `Requires Plugins` for Design System or NV oOS.
- Do **not** add a licence check, expiry, quota, or self-hosted updater to the free artifact.
- Do **not** render an "Upgrade to Pro" button, banner, or dashboard notice.
- Do **not** ship dead AI controls when no provider is configured.
- Do **not** add `Tested up to` to the plugin header.
- Do **not** add `load_plugin_textdomain()`.
- Do **not** rename the CPT, schema, or REST namespace during this change.
- Do **not** re-tag a released version.
