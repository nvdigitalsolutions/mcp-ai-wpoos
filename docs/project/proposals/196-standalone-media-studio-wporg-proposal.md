# Proposal 196 — Media Studio as a first-class WordPress.org plugin

> **Status:** Proposed (2026-12-10) · awaiting approval
> **Date:** 2026-12-10
> **Author:** NV oOS product/architecture
> **Target surface:** `addons/media-studio` (0.8.0 → 1.0.0), published as `nvoos-media-studio`
> **Related:** Proposal 193 (Canvas Studio), 141 (media capability registry), 164 (media-worker parity), 087 (native addon islands), `addons/nvoos-design-system`, `plugins/nvoos-content-graph`
> **Live-listing family:** NV oOS Content Graph, NV oOS Design System, NV oOS Docs Hub, NV oOS Forge Bridge (all standalone, all `Tested up to: 7.1`)
> **Research companion:** [`196-standalone-media-studio-wporg-research.md`](196-standalone-media-studio-wporg-research.md)
> **Implementation plan:** [`196-standalone-media-studio-wporg-implementation-plan.md`](196-standalone-media-studio-wporg-implementation-plan.md)

---

## 0. Executive summary

Four NV oOS plugins are already live in the directory. All four are **standalone**: they install, activate, and do their job with no base plugin. Media Studio is the only remaining addon whose local half is already independent — the composite export is plain GD (`imagecreatetruecolor`, `imagecreatefromstring`, `scale_image`), not base-plugin code.

Meanwhile the two objections that blocked this listing last quarter have both dissolved:

1. **The AI half no longer needs a provider SDK.** WordPress 7.0 ships the AI Client: `wp_ai_client_prompt()->with_text()->with_file()->generate_image_result()`. Providers are configured by the site owner in **Settings → Connectors**; the plugin holds no keys, ships no SDK, and contacts no host of its own. The `AIProvider.DirectIntegration` finding disappears by construction — the same move Design System 1.0.0 already made.
2. **The commercial model is explicitly sanctioned.** Guideline 5 (updated 2026-03-11) says: *"We recommend the use of add-on plugins, hosted outside of WordPress.org, in order to exclude the premium code"* and *"Attempting to upsell the user on ad-hoc products and features **is** acceptable, provided it falls within bounds of guideline 11."*

**Recommendation:** publish `addons/media-studio` as **NV oOS Media Studio**, a complete standalone layer-based image editor, with a three-seam architecture that lets NV oOS Complete add capabilities the free artifact never contained.

This is not a fork and not a second artifact. It is the same plugin, with its hard dependency turned into an optional integration and its AI path moved onto the WordPress-owned API.

**Decision requested:** approve Phases 0–3 (provider seam, hardening, packaging) so a Plugin-Check-ready ZIP can be measured before the listing is committed.

---

## 1. The commercial model, and the bright line

The model is: free base plugin distributed off-directory, paid Complete product, free companion plugins. Nothing about that is hostile to the directory. What the directory polices is not the business model but **the shape of the free artifact**.

Guideline 6 names the failure mode exactly:

> *"Creation of a service by moving arbitrary code out of the plugin so that the service may falsely appear to provide supplemented functionality is prohibited."*

So the split must be describable as **different outputs**, never as **disabled code**. The proposed line:

| Capability | Free (directory) | NV oOS Complete (off-directory) | Why the split is honest |
|---|---|---|---|
| Canvas document, layers, inspector, transforms, zoom/pan, undo | ✅ | ✅ | Local |
| Rectangle / brush / lasso masks | ✅ | ✅ | Local (Konva) |
| Brand Lock tokens + WCAG 2.2 contrast | ✅ | ✅ | Local, Design System optional |
| Edit graph: masters, compare, branch | ✅ | ✅ | Local |
| Reference-image slots | ✅ | ✅ | Local |
| **Single-image** AI generate/edit through the core AI Client | ✅ | ✅ | Core API returns one output |
| Composite export: GD render → Media Library | ✅ | ✅ | Local |
| IPTC 2025.1 XMP + `nvoos-canvas-c2pa/v1` manifest + SHA-256 | ✅ | ✅ | Local |
| Optional C2PA signing (admin-configured endpoint) | ✅ | ✅ | Local service call |
| **Multi-output** layer intelligence: decompose into N layers, segment objects, depth/normal/instance maps, vectorize to layered SVG | ❌ | ✅ | Requires multiple outputs / provider-specific prompting the core client does not expose (R7-1/R7-2) |
| Agent surface: `canvas_get_state`, `canvas_apply_recipe`, `canvas_create_mask`, `canvas_decompose`, `canvas_export` | ❌ | ✅ | Requires the NV oOS tool registry |
| Batch jobs, identities, cost governance, 13-provider routing | ❌ | ✅ | Complete-only surface |
| Media-worker sidecar (video, Sharp/FFmpeg) | ❌ | ✅ | Separate service |

### 1.1 The four rules that keep it lawful

1. **No licence check in the free artifact.** No key validation, no expiry, no quota, no self-hosted update channel. The repo's `.github/scripts/check-wporg-compliance.php` (rule class A) must return zero findings.
2. **No locked feature.** If a capability ships in the free ZIP, it works. There is no `if ( is_pro() )` around canvas behaviour.
3. **No dead UI.** When no AI provider is configured, the AI panel is **not rendered**. A visible button that always errors is the fastest route to a trialware finding.
4. **No hollowing out.** The paid tier adds multi-output and agent surfaces. It must never be the only way to do something the free plugin visibly offers.

### 1.2 The upsell

Permitted, but contextual (G11). Placement:

- One **"Works with NV oOS"** section in `readme.txt`, phrased as an optional integration, mirroring the proven Content Graph "Addon Ecosystem (all optional)" block.
- **No** dashboard banner, no `admin_notices` upsell, no "upgrade to unlock" string anywhere in the rendered free UI.

---

## 2. Verified findings that change the design

Full evidence and citations in the [research dossier](196-standalone-media-studio-wporg-research.md). Only the decision-changing items are repeated here.

### 2.1 The core AI Client covers the free AI tier

```php
use WordPress\AiClient\Files\Enums\FileTypeEnum;

$builder = wp_ai_client_prompt()
    ->with_text( $prompt )
    ->as_output_file_type( FileTypeEnum::inline() );

$result = $builder->generate_image_result();
```

- `with_file( $file )` supplies a source image; the client routes to a model that supports editing.
- `is_supported_for_image_generation()` is deterministic, free, and safe to call before rendering UI.
- `GenerativeAiResult` is serializable and can be returned through `rest_ensure_response()`.
- There is **no** provider SDK, no key option, and no hardcoded host — which is precisely what Plugin Check's `AIProvider.DirectIntegration` looks for.

### 2.2 The export path is already independent

`class-nvoos-media-studio-canvas-export.php` renders with GD and fails cleanly with `nvoos_canvas_gd_missing` when the extension is absent. No `WP_MCP_AI_*` class is involved in compositing, IPTC writing, hashing, or the manifest.

### 2.3 Brand Lock already degrades

`class-nvoos-media-studio-canvas-brand.php` uses Design System when present and falls back to `get_option( 'nvoos_nds_brand' )` plus a local WCAG formula. Therefore `Requires Plugins` is **not** needed — and should not be added.

### 2.4 Naming is a live hazard

A published plugin named **Canvas** has 8,000+ installs; **Canva** is a trademark. The listing must be **NV oOS Media Studio**, matching the existing plugin name and slug. "Canvas Studio" stays an internal mode name.

### 2.5 The version floor is wrong today

`Requires at least: 6.0` contradicts `wp_generate_uuid4()` (WP 6.7+) used in five canvas files. This is both a Plugin Check finding and a real fatal on 6.0–6.6.

---

## 3. Product definition

### 3.1 What the free plugin is

> *A layer-based image editor for WordPress. Build a composition from Media Library images, mask the parts that matter, keep colours and type on-brand with WCAG-checked tokens, and export a flattened image that carries a provenance record.*

That sentence is complete without the words "AI" or "NV oOS". That is the G16 test.

### 3.2 What it becomes with NV oOS

> *…and let an assistant decompose, segment, vectorize, and batch it, with cost governance.*

### 3.3 Scope decisions for 1.0.0

- **Ship** the canvas, masks, Brand Lock, edit graph, references, composite export, provenance, and core-AI single-image operations.
- **Defer** multi-output layer intelligence, agent tools, batch, and the media-worker sidecar to the Complete integration.
- **Drop** the fashion transforms (`on-model`, `face-swap`, `try-on`, `model-swap`) from the free surface. They are the highest-risk content category under G9 and deliver no value without a provider. This also removes the consent/disclosure surface from the reviewed artifact.
- **Do not rename** the internal `nvoos_canvas` CPT, `nvoos-canvas-doc/v1` schema, or `/nvoos-media-studio/v1/canvas/*` routes. They are stable, prefixed, and already covered by tests.

### 3.4 Explicit non-goals

- A vector illustration editor (Penpot/Figma territory).
- Real-time multi-user collaboration (Proposal 193 Phase 4).
- A PSD-compatible document format.
- Desktop-app parity (Krita/Photoshop).
- Rebuilding the media worker, ComfyUI, or a local GPU pipeline.

---

## 4. Architecture — one artifact, two providers

### 4.1 Principle

The free plugin must never *reference* a base-plugin class unconditionally. Every integration point becomes a filter with a working default. NV oOS fills the filters when present; nothing is loaded otherwise.

### 4.2 The three seams

| Seam | Filter | Default (standalone) | Filled by NV oOS |
|---|---|---|---|
| Operation backend | `nvoos_media_studio_operation_backends` | Core AI Client bridge | `WP_MCP_AI_Tool_*` map |
| Capabilities / pricing | `nvoos_media_studio_capabilities`, `nvoos_media_studio_cost_estimate` | `is_supported_for_image_generation()`; no USD estimate | Model config, cost tracker, batch |
| Mask validation | `nvoos_media_studio_mask_validator` | Local PNG/dimension/opacity checks | `WP_MCP_AI_Image_Mask_Validator` |

Agent tools stay in `includes/tools/` and remain **inert** unless `WP_MCP_AI_Tool_Interface` exists. They are an integration adapter, not locked functionality: nothing in the free UX depends on them, and shipping integration code for another plugin is ordinary practice.

### 4.3 Replacing the hardcoded backend map

Today:

```php
const BACKENDS = array(
    'precise-edit'  => 'WP_MCP_AI_Tool_Edit_Gemini_Image',
    'cutout'        => 'WP_MCP_AI_Tool_Edit_Gemini_Image',
    // …
    'depth'         => 'WP_MCP_AI_Tool_Generate_Depth_Map',
);
```

Proposed:

```php
public static function get_backends() {
    $backends = apply_filters( 'nvoos_media_studio_operation_backends', array() );

    if ( class_exists( 'WP_MCP_AI_Tool_Registry' ) ) {
        $backends = array_merge( self::nv_oos_backends(), $backends );
    }

    return $backends;
}
```

The core-AI bridge is registered as the default handler for the operations it can actually perform; anything else returns a typed `WP_Error` **and is hidden from the UI**.

### 4.4 Degradation matrix (the acceptance contract)

| Condition | Required behaviour |
|---|---|
| No AI provider configured (WP 7.0+) | AI affordances absent; canvas fully usable |
| WordPress 6.7–6.9 | AI affordances absent; canvas fully usable |
| GD missing | Export returns a clear 500 naming the GD extension; document editing still works |
| Design System absent | Brand Lock uses the stored option + local contrast; palette may be empty |
| No C2PA signer | Export succeeds; IPTC written; manifest records `signed: false` |
| No Action Scheduler | Async ops fall back to single-event cron |
| NV oOS present | Agent tools register; multi-output operations appear |

The first row is the one a reviewer will test. It must be exercised in CI, not assumed.

### 4.5 Provenance and privacy

- IPTC 2025.1 (`AI Prompt Information`, `AI System Used`, `AI Prompt Writer Name`, `Digital Source Type`) written before signing; prompt fields honour `nvoos_canvas_prompt_retention` (`hash` by default).
- C2PA target 2.4-shaped manifest, forward-readable under 2.5; never described as "certified".
- No telemetry. The only outbound calls are (a) the AI provider the site owner configured in Connectors, (b) an optional admin-supplied C2PA signer URL. Both are disclosed in `== External services ==`.

---

## 5. WordPress.org compliance matrix

Status against the 18 guidelines, as they apply to the **built ZIP**.

| # | Guideline | Status | Evidence / action |
|---|---|---|---|
| 1 | GPL-compatible | ✅ | `License: GPLv3 or later`; `THIRD_PARTY_NOTICES.txt` reproduces MIT/ISC/BSD-3 texts; add `LICENSE` to the ZIP |
| 2 | Developer responsible | ✅ | Manifest + notices; no unlicensed assets |
| 3 | Stable version available | ✅ | SVN trunk + `tags/1.0.0` |
| 4 | Human-readable / source access | ⚠️ | Add `== Source code ==` (repo URL + `npm ci && npm run build`); add esbuild `banner` (currently absent) |
| 5 | No trialware | ⚠️ | Ladder in §1; remove dead AI UI; run `check-wporg-compliance.php` |
| 6 | SaaS permitted | ⚠️ | Free tier complete locally; document Connectors + signer; never name the paid product as the *service* |
| 7 | No tracking without consent | ✅ | No telemetry; outbound calls only on user action; `== External services ==` + privacy section |
| 8 | No executable code via third parties | ✅ | Konva/React bundled; no CDN; no remote updates |
| 9 | Nothing illegal/dishonest | ✅ | Fashion/deepfake transforms dropped from 1.0.0; AI outputs carry a disclosure |
| 10 | No unsolicited links/credits | ✅ | No front-end badge |
| 11 | No admin hijacking | ⚠️ | Scope `maybe_render_missing_bundle_notice()` to the plugin screen; make embed-page provisioning draft + opt-in |
| 12 | Readme must not spam | ✅ | ≤5 tags; no `canvas`/`canva`/competitor terms; house readme shape |
| 13 | Use WP default libraries | ✅ | React/ReactDOM externalised to WordPress's copies; Konva (MIT) bundled; verified in-browser |
| 14 | Avoid frequent commits | ✅ | Release-only SVN discipline |
| 15 | Version increments | ⚠️ | 0.8.0 → 1.0.0; header = constant = `Stable tag` = changelog = `package.json` |
| 16 | Complete plugin at submission | ⚠️ | **The gate.** "Works without NV oOS" must be a tested acceptance criterion |
| 17 | Trademarks | ⚠️ | Name/slug fine; do not surface "Canvas Studio" in the listing |
| 18 | Directory rights | ℹ️ | Informational |

Legend: ✅ satisfied today · ⚠️ needs work in this proposal · ℹ️ no action.

### 5.1 Additional PCP-era items not in the 18

| Item | Action |
|---|---|
| `wp_generate_uuid4()` vs floor | `Requires at least: 6.7` (fallback 7.0) |
| `no_plugin_readme` | Add `readme.txt` at ZIP root |
| `plugin_header_tested_up_to_not_allowed` | `Tested up to` in readme only |
| `hidden_files` | `.gitignore` and editor backups excluded by `.distignore` |
| `TextDomainMismatch` | `nvoos-media-studio` already matches the slug |
| `load_plugin_textdomain` | Do not add one |
| Direct AI integration | Removed by the core AI Client path |

---

## 6. Naming and positioning

| Element | Decision |
|---|---|
| Plugin name | `NV oOS Media Studio` (header and readme title identical) |
| Slug | `nvoos-media-studio` (already the text domain; free) |
| Tagline | "Layer-based image editor with brand lock and provenance export" |
| Tags (≤5) | `image editor`, `layers`, `brand`, `media library`, `accessibility` |
| Forbidden | `canvas`, `canva`, `photoshop`, `midjourney`, any competitor term |
| Hero screenshot | The export dialog with the provenance summary, not the AI panel |

Positioning: **"brand-locked, accessibility-checked, provenance-stamped export"**. AI is the second paragraph, not the first. That matches the part of the product that works with no provider at all, and it is the only claim in this category nobody else is making.

---

## 7. Risks

| ID | Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|---|
| R1 | Reviewer reads the AI gap as trialware (G5) | Medium | High | Free tier complete and tested without a provider; capability ladder documented in the readme; no dead UI |
| R2 | Reviewer reads multi-output as code moved into a service (G6) | Low | High | R7-1/R7-2 verification recorded; ladder phrased as different outputs; paid product never named as the service |
| R3 | PCP flags the guarded `wp_ai_client_prompt()` call | Medium | Medium | Measure; fall back to `Requires at least: 7.0` |
| R4 | Bundled React draws a G13/`inlined_react_dom` finding | **Resolved** (2026-12-10) | — | React externalised to WordPress's React 18.3.1 (`wp.element`), Konva verified in-browser; Plugin Check 0 errors (plan §6.5) |
| R5 | Two artifacts drift (repo addon vs directory plugin) | Medium | Medium | One artifact; the addon *is* the listing; `.distignore` tri-sync |
| R6 | 900 KB gzip bundle grows past the guardrail | Medium | Low | Existing bundle-size CI job |
| R7 | Adoption is low (siblings sit under 10 installs) | High | Medium | Treat as a portfolio/front-door play; do not fund on install projections alone |
| R8 | AI provider availability is sparse on real sites | High | Medium | AI is additive; the canvas must be the demo |

---

## 8. Alternatives considered

| Option | Description | Verdict |
|---|---|---|
| A | Submit the addon as-is with `Requires Plugins: nvdigital-open-operator-system-oos` | **Rejected** — base slug is not published (API 404); activation would fail for every user |
| B | Keep the hard dependency and document "install NV oOS first" | **Rejected** — G16; a shell on activation |
| C | Fork five Gemini tools into the free artifact with a BYO key screen | **Rejected** — reintroduces `AIProvider.DirectIntegration`, key storage, and provider lock-in |
| D | **Core AI Client + filtered seam (this proposal)** | **Recommended** |
| E | Don't list; distribute the addon only with the base | **Viable fallback** — but forfeits the only end-user-facing category in the portfolio |

---

## 9. Decision requested and exit criteria

**Approve Phases 0–3** of the [implementation plan](196-standalone-media-studio-wporg-implementation-plan.md): provider seam, local hardening, packaging. Phase 4 (the measured PCP run) produces the go/no-go evidence; the listing decision is made on that report, not on this document.

Exit criteria for the listing decision:

1. A clean WordPress 6.7 **and** 7.1.5 install activates the ZIP with `WP_DEBUG` on, logs nothing, and can create a two-layer document and export it **with no AI provider configured and no NV oOS installed**.
2. With NV oOS active, the agent tools register and the multi-output operations appear, with no code change and no licence check.
3. Plugin Check at full severity returns zero blocking errors on the extracted ZIP.
4. `.github/scripts/check-wporg-compliance.php` returns zero findings (no licence machinery, no rendered upsell).
5. `readme.txt` carries `== Source code ==`, `== External services ==`, `== Privacy ==`, contiguous screenshots, and `Stable tag: 1.0.0`.

If (1) cannot be met without a base plugin, the correct outcome is **not to submit** — the product is an addon and the family stays off-directory.
