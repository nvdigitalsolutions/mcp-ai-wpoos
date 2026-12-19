# Research dossier — Proposal 196 Media Studio as a WordPress.org plugin

> **Status:** Research complete (2026-12-10)
> **Companion:** [`196-standalone-media-studio-wporg-proposal.md`](196-standalone-media-studio-wporg-proposal.md)
> **Implementation plan:** [`196-standalone-media-studio-wporg-implementation-plan.md`](196-standalone-media-studio-wporg-implementation-plan.md)
> **Scope:** what the directory allows, what the WordPress 7.x AI Client can do, what the provenance standards require, and who already occupies the space.

All external sources were read on **2026-12-10**. Where a contract could not be confirmed from a primary source it is marked **UNVERIFIED** and carried into §7.

---

## 0. Method

Three questions drove the research:

1. **Can a plugin whose premium sibling lives off-directory be listed?** (Guidelines 5, 6, 11.)
2. **Can the AI half of Canvas Studio be rebuilt on a WordPress-owned API** so the free artifact does not bundle a provider SDK or an API-key screen?
3. **Is there room in the directory** for a layer-based editor, and what must the product *not* be called?

Primary sources only: `developer.wordpress.org`, `make.wordpress.org`, `spec.c2pa.org`, `iptc.org`, and the live directory listings. Marketing blogs were used only to locate primary documents, never as evidence.

---

## 1. The Plugin Directory guidelines (current text)

Source: [Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), **last updated 2026-03-11** (18 numbered guidelines).

### 1.1 Guideline 5 — Trialware

> Plugins may not contain functionality that is restricted or locked, only to be made available by payment or upgrade. Functionality may not be disabled after a trial period or quota is met. In addition, plugins that provide sandbox only access to APIs and services are also trial, or test, plugins and not permitted.
>
> Paid functionality in services _is_ permitted (see guideline 6: serviceware), provided all the code inside a plugin is fully available. **We recommend the use of add-on plugins, hosted outside of WordPress.org, in order to exclude the premium code.** Situations where a plugin is intended as a developer tool only will be reviewed on a case by case basis.
>
> Attempting to upsell the user on ad-hoc products and features _is_ acceptable, provided it falls within bounds of guideline 11 (hijacking the admin experience).

**Consequences for this proposal.**

- The directory **explicitly recommends** the premium code live in a separate plugin hosted off-directory. The NV oOS Complete model is the sanctioned shape.
- What is prohibited is *restricting or locking functionality that the free plugin contains*. A free plugin that simply **does not contain** the premium feature is fine, as long as it is complete for its own stated purpose (see G16).
- An upsell is permitted if it is contextual and does not hijack the admin. A readme "related plugins" section is safer than an in-dashboard banner.

### 1.2 Guideline 6 — Software as a Service

> Plugins that act as an interface to some external third party service … are allowed, even for paid services. The service itself must provide functionality of substance and be clearly documented in the readme file submitted with the plugin, preferably with a link to the service's Terms of Use.
>
> Services and functionality _not_ allowed include:
> - A service that exists for the sole purpose of validating licenses or keys while all functional aspects of the plugin are included locally is not permitted.
> - **Creation of a service by moving arbitrary code out of the plugin so that the service may falsely appear to provide supplemented functionality is prohibited.**
> - Storefronts that are not services. …

**Consequences.** This is the guideline that decides whether a capability split is honest. The test is mechanical:

| Split | Verdict |
|---|---|
| Free plugin contains a complete local workflow; the paid product adds capabilities that were **never in the free artifact** | Permitted |
| Free plugin contains feature X behind `if ( licence_valid )` | G5 violation |
| Feature X is deleted from the free plugin and re-exposed as "the service" | G6 violation |

Media Studio's split must therefore be described in terms of **different outputs**, not disabled code. The proposed line (single-image edit free / multi-output layer intelligence paid) is defensible only if the core AI Client genuinely cannot produce the paid outputs; §4 records the check.

### 1.3 Guideline 4 — Human-readable code and source access

> We require developers to provide public, maintained access to their source code and any build tools in one of the following ways:
> - Include the source code in the deployed plugin
> - **A link in the readme to the development location**

**Consequence.** `assets/dist/media-studio.js` is minified and `src/` is excluded from the ZIP by [`.github/workflows/build-spa-addons.yml`](../../../.github/workflows/build-spa-addons.yml) (`--exclude='src/'`). A `== Source code ==` readme section with the public mirror URL and the build command is mandatory unless the ZIP starts shipping `src/`. The house precedent (docs-hub) adds an esbuild `banner` so the bundle is self-describing; `addons/media-studio/esbuild.config.cjs` currently sets **no banner** (verified 2026-12-10).

### 1.4 Guidelines 8, 12, 16, 17 (relevant excerpts)

- **G8** — no third-party CDN for JS/CSS (fonts excepted); no remote plugin installation. Konva/React are bundled locally by esbuild ⇒ compliant. The optional C2PA signer endpoint is an admin-configured service, not a code distribution channel.
- **G12** — "use of over 5 tags total" is spam; competitor terms may not be used as tags.
- **G16** — "A complete plugin must be available at the time of submission." This is the clause an addon-only artifact fails.
- **G17** — a slug may not begin with another product's term. `nvoos-media-studio` is original; the display name still needs care (§6).

### 1.5 Guideline 11 — admin surface (for the upsell and the notices)

> Upgrade prompts, notices, alerts, and the like must be limited in scope and used sparingly … Site wide notices or embedded dashboard widgets _must_ be dismissible or self-dismiss when resolved. Error messages and alerts must include information on how to resolve the situation, and remove themselves when completed.

**Consequence.** Two behaviours in the current code need scoping before submission:

1. `NV_oOS_Media_Studio_Plugin::maybe_render_missing_bundle_notice()` hooks `admin_notices` unconditionally.
2. `maybe_provision_embed_page()` runs on `admin_init` and creates a **published** page. Auto-creating front-end content is not a listed violation, but it is the kind of "mutating default-on" behaviour a reviewer asks about. Gate it behind the Pro SPA surface and create the page as a draft.

---

## 2. Plugin dependencies (`Requires Plugins`)

Source: [Introducing Plugin Dependencies in WordPress 6.5](https://make.wordpress.org/core/2024/03/05/introducing-plugin-dependencies-in-wordpress-6-5/), [`WP_Plugin_Dependencies`](https://developer.wordpress.org/reference/classes/wp_plugin_dependencies/).

- Since 6.5, a `Requires Plugins:` header lists slugs; core refuses activation until they are present.
- WordPress.org resolves dependencies **from the directory**. A slug that is not published cannot be satisfied.
- Dependencies not hosted on WordPress.org are supported by core only when the plugin is installed by other means (the API exposes a `NotImplementsInterface`/install path for that case), which is not a usable story for a directory listing.

**Decision input.** `nvoos-design-system` *is* published, so a `Requires Plugins: nvoos-design-system` header would resolve. It is still **not recommended**: Brand Lock already has working fallbacks (`get_option( 'nvoos_nds_brand' )` and a local WCAG contrast implementation in `class-nvoos-media-studio-canvas-brand.php`). A hard dependency would block installs for no functional gain. Keep it optional and document the integration.

---

## 3. WordPress 7.0 AI Client

Sources: [Introducing the AI Client in WordPress 7.0](https://make.wordpress.org/core/2026/03/24/introducing-the-ai-client-in-wordpress-7-0/) (2026-03-24); [How to build an image generation plugin with the WordPress AI Client](https://developer.wordpress.org/news/2026/05/how-to-build-an-image-generation-plugin-with-the-wordpress-ai-client/) (2026-05-14, Felix Arntz); [`WordPress/wp-ai-client`](https://github.com/WordPress/wp-ai-client).

### 3.1 Contract (verified from the developer-blog article)

Entry point and image generation:

```php
use WordPress\AiClient\Files\Enums\FileTypeEnum;

$builder = wp_ai_client_prompt()
    ->with_text( $prompt )
    ->as_output_file_type( FileTypeEnum::inline() );

$result = $builder->generate_image_result(); // GenerativeAiResult | WP_Error
```

Image editing (source image supplied as a file DTO):

```php
use WordPress\AiClient\Files\DTO\File;

$builder = wp_ai_client_prompt()
    ->with_text( $prompt )
    ->with_file( $image_file )
    ->as_output_file_type( FileTypeEnum::inline() );
```

Capability gate (no network call, no cost):

```php
$supported = wp_ai_client_prompt()
    ->with_text( 'test' )
    ->is_supported_for_image_generation();
```

Key properties documented by the source:

| Property | Consequence for Media Studio |
|---|---|
| Provider/model-agnostic; site configures **Settings → Connectors** | No plugin settings page for API keys, no key storage, no provider SDK |
| `using_model_preference()` is a preference, never a requirement | Never hardcode `gemini-nano-banana-3` in the free path |
| `GenerativeAiResult` is serializable | Can be returned directly through `rest_ensure_response()` |
| `is_supported_for_image_generation()` is deterministic and free | Safe to call on `admin_enqueue_scripts` to decide whether to render AI UI |
| `with_file()` routes to a model that supports image editing | Single-image edit is achievable without any provider-specific code |
| Requires WordPress 7.0 | The plugin's floor must be decided deliberately (§3.3) |

### 3.2 What this replaces in the current code

`NV_oOS_Media_Studio_AI_Service::execute_transform()` currently resolves every transform through `WP_MCP_AI_Tool_Registry::execute_tool( 'edit_gemini_image', … )`, i.e. the base plugin's Gemini client. The verified core contract covers the same shape for **single-output** generate/edit. It does **not** document multi-image responses, layer construction, segmentation maps, or depth maps.

### 3.3 Version floor

`addons/media-studio` currently declares `Requires at least: 6.0`, but `wp_generate_uuid4()` (used in `canvas-export.php`, `canvas-operations.php`, `canvas-rest.php`, `canvas-tool-*`) is a **WP 6.7+** function. That is both a Plugin Check `CodeAnalysis` finding and a genuine fatal on 6.0–6.6 (repo triage note, [`mcp-ai-wpoos-wporg-submission`](../../../.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md)).

Options:

| Option | Floor | AI availability | Risk |
|---|---|---|---|
| A | 6.7 | `function_exists()` guard; AI on 7.0+ | PCP may still flag the guarded call; needs a measured PCP run |
| B | 7.0 | Always available | Cleanest PCP; loses 6.7–6.9 installs |

**Recommendation: A**, with B as the documented fallback if Plugin Check flags the guarded call. The canvas is useful without AI, so the lower floor has real value.

---

## 4. Provenance standards

### 4.1 C2PA

Sources: [C2PA specification 2.4](https://spec.c2pa.org/specifications/specifications/2.4/specs/C2PA_Specification.html), [2.5](https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html).

- 2.4 is the baseline already implemented by Proposal 193 (`nvoos-canvas-c2pa/v1` manifest, SHA-256 of the exported bytes, signing through `c2pa_sign_url`).
- 2.5 is published; the manifest is intended to be extensible, so a 2.4-shaped manifest remains readable. Pin the conformance target in the readme rather than implying "C2PA certified".
- The durable record is the manifest, **not** SynthID (provider-applied and not guaranteed to survive compositing).

### 4.2 IPTC

Source: [IPTC Photo Metadata Standard 2025.1](http://www.iptc.org/std/photometadata/specification/IPTC-PhotoMetadata-2025.1.html); [IPTC announcement](https://iptc.org/news/iptc-photo-metadata-standard-2025-1-adds-ai-properties/).

2025.1 adds AI-specific properties — **AI Prompt Information**, **AI System Used**, **AI Prompt Writer Name** — alongside the `Digital Source Type` vocabulary. Media Studio already writes IPTC 2025.1 fields; the standalone listing should state the standard version and that prompt fields honour the existing `nvoos_canvas_prompt_retention` policy (`hash` by default).

### 4.3 Accessibility

WCAG 2.2 contrast (1.4.3 non-text/1.4.11) is already implemented twice: through `NV_oOS_Design_System_Contrast_Auditor` when Design System is present, and through a local formula otherwise. That local implementation is what makes Brand Lock viable in the standalone artifact.

---

## 5. Competitive scan (2026-12-10)

### 5.1 The tag is thin

Directory tag pages sampled via search index:

| Plugin | Category | Active installs |
|---|---|---|
| [Canvas](https://wordpress.org/plugins/canvas/) (codesupplyco) | **Block-based page builder**, not an image editor | 8,000+ |
| [Image Editor by Pixo](https://wordpress.org/plugins/image-editor-by-pixo/) | Browser image editor | 700+ |
| [Canvas Image Resize](https://wordpress.org/plugins/canvas-image-resize/) | Pre-upload resize | 1,000+ |
| Product Image Editor with Canva for WooCommerce | Canva embed | 20+ |
| "…Create and edit featured images … in a browser-based WordPress canvas editor" | ~ | 10+ |

No free layer-based editor with masks, brand tokens, and provenance is visible in the tag. The category is small, not saturated.

### 5.2 Naming hazards

1. A published plugin is named **Canvas** (8,000+ installs). Using "Canvas Studio" as the listing name invites confusion even though the slug is original.
2. **Canva** is a registered trademark of Canva Pty Ltd. Nothing in this plugin is Canva-derived, but a name that reads as "Canvas + Studio" next to a "Canva" integration in the same tag is avoidable risk (G17 is about slugs, G9/G17 together are about misleading users).

**Decision carried into the proposal:** the directory listing is **"NV oOS Media Studio"** — the name and slug the artifact already uses — and "Canvas Studio" stays an internal mode name only. No `canvas`, `canva`, `photoshop`, or competitor terms in the tags.

### 5.3 Demand signal

The adjacent "Canvas" page builder's 8,000+ installs indicate that "canvas" is a searched word in WordPress, while a 10-install "canvas editor" indicates the *specific* product is not yet served. The opportunity is real but unproven; the proposal does not assume discoverability.

---

## 6. Repo precedents (what already works here)

| Precedent | Evidence | What it proves |
|---|---|---|
| Four live listings | Content Graph 1.0.12, Design System, Docs Hub 0.5.3, Forge Bridge — all standalone, all `Tested up to: 7.1` | The packaging + review loop is proven |
| Readme shape | `plugins/nvoos-content-graph/readme.txt` — `Contributors: vsamtani`, 5 tags, GPL-3.0-or-later, "Addon Ecosystem (all optional)" section | The house pattern already satisfies G12 and the optional-upsell boundary |
| AI without a provider SDK | `addons/nvoos-design-system/includes/emails/class-nvoos-nds-email-generator.php` — `nvoos_nds_email_generation_provider` filter, then `wp_ai_client_prompt()`, else an actionable `WP_Error` | Same seam solves `PluginCheck.CodeAnalysis.AIProvider.DirectIntegration` |
| Graceful brand integration | `class-nvoos-media-studio-canvas-brand.php` — Design System classes when present, option/local formula otherwise | No `Requires Plugins` needed |
| Local compositing | `class-nvoos-media-studio-canvas-export.php` — `imagecreatetruecolor()`, `imagecreatefromstring()`, `scale_image()` | Export does not depend on the base plugin |
| PCP staging/discipline | docs-hub 0.5.2/0.5.3 passes; `.agents/skills/mcp-ai-wpoos-wporg-submission` | The gate commands and pitfalls are already documented |

---

## 7. Open questions (must be answered during implementation)

| ID | Question | Why it matters | How to settle |
|---|---|---|---|
| R7-1 | Does `with_file()` support **two** files (source + mask) for mask-based inpainting? | Decides whether lasso/brush masking drives AI edits in the free tier or only the canvas composite | Spike against a site with an image-editing-capable Connector |
| R7-2 | Does `generate_image_result()` ever return **multiple** images? | Decides whether decompose/segment are legitimately paid-only (G6) | Inspect `GenerativeAiResult` on a multi-candidate model |
| R7-3 | Does PCP flag `wp_ai_client_prompt()` under `Requires at least: 6.7` even with `function_exists()`? | Decides floor A vs B | Full-severity PCP run on the extracted ZIP |
| R7-4 | Does Action Scheduler exist on a standalone site? | Async ops must fall back to single-event cron | Clean install with no WooCommerce; run an export |
| R7-5 | Does the GD composite hold 8K on a 256 MB PHP host? | Export is the headline local feature | Memory probe with a 7680×4320 document |
| R7-6 | Do React/Konva bundled into the IIFE attract a G13 finding? | docs-hub precedent suggests no | PCP report review; if flagged, externalise React to `wp-element` |

---

## 8. Citations

| # | Source | URL | Read |
|---|---|---|---|
| 1 | Detailed Plugin Guidelines (updated 2026-03-11) | https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/ | 2026-12-10 |
| 2 | Plugin Dependencies in WordPress 6.5 | https://make.wordpress.org/core/2024/03/05/introducing-plugin-dependencies-in-wordpress-6-5/ | 2026-12-10 |
| 3 | `WP_Plugin_Dependencies` reference | https://developer.wordpress.org/reference/classes/wp_plugin_dependencies/ | 2026-12-10 |
| 4 | Introducing the AI Client in WordPress 7.0 | https://make.wordpress.org/core/2026/03/24/introducing-the-ai-client-in-wordpress-7-0/ | 2026-12-10 |
| 5 | Building an image generation plugin with the AI Client | https://developer.wordpress.org/news/2026/05/how-to-build-an-image-generation-plugin-with-the-wordpress-ai-client/ | 2026-12-10 |
| 6 | `WordPress/wp-ai-client` | https://github.com/WordPress/wp-ai-client | 2026-12-10 |
| 7 | C2PA Technical Specification 2.4 | https://spec.c2pa.org/specifications/specifications/2.4/specs/C2PA_Specification.html | 2026-12-10 |
| 8 | C2PA Technical Specification 2.5 | https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html | 2026-12-10 |
| 9 | IPTC Photo Metadata Standard 2025.1 | http://www.iptc.org/std/photometadata/specification/IPTC-PhotoMetadata-2025.1.html | 2026-12-10 |
| 10 | IPTC 2025.1 AI properties announcement | https://iptc.org/news/iptc-photo-metadata-standard-2025-1-adds-ai-properties/ | 2026-12-10 |
| 11 | Canvas plugin listing (name collision) | https://wordpress.org/plugins/canvas/ | 2026-12-10 |
| 12 | Image Editor by Pixo | https://wordpress.org/plugins/image-editor-by-pixo/ | 2026-12-10 |
| 13 | Canvas Image Resize | https://wordpress.org/plugins/canvas-image-resize/ | 2026-12-10 |
| 14 | WordPress.org plugin info API (base plugin 404) | https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=nvdigital-open-operator-system-oos | 2026-12-10 |

---

## 9. Addendum — React externalisation (verified 2026-12-10)

Added after the initial research pass, when the measured Plugin Check report raised `inlined_react_dom`.

### 9.1 What WordPress actually ships

Verified in the running WordPress 7.2 container:

| Handle | Version | Depends on | Global |
|---|---|---|---|
| `react` | `18.3.1.1` (UMD build) | — | `window.React` |
| `react-dom` | 18.3.1 | `react` | `window.ReactDOM` |
| `react-jsx-runtime` | 18.3.1 | `react` | `window.ReactJSXRuntime` |
| `wp-element` | — | `react`, `react-dom`, `wp-escape-html` | `window.wp.element` |

`script-loader.php` line 93 registers `react-jsx-runtime => array( 'react' )`, and the `element.js` package manifest lists `react`, `react-dom`, `wp-escape-html` — **not** the JSX runtime. That is why the enqueue declares `react-jsx-runtime` explicitly.

### 9.2 Package compatibility

| Package | Peer range | Decision |
|---|---|---|
| `react-konva@19.2.3` | `react ^19.2.0` | Incompatible with core's React 18 |
| `react-konva@18.2.16` | `react >=18.0.0`, `konva ^8 \| ^9` | **Chosen** |
| `konva@10.3.0` | — | Outside react-konva 18's peer range |
| `konva@9.3.22` | — | **Chosen** |
| `react-player@3.4.0` | `react ^17 \| ^18 \| ^19` | Compatible |
| `react-image-crop@11.0.10` | `react >=16.13.1` | Compatible |

### 9.3 The mapping

esbuild resolves four specifiers to virtual modules that re-export the WordPress globals:

```text
react                 → window.React
react/jsx-runtime     → window.ReactJSXRuntime
react/jsx-dev-runtime → window.ReactJSXRuntime
react-dom             → window.ReactDOM
react-dom/client      → window.wp.element   (createRoot)
```

### 9.4 Runtime evidence

`bin/check-media-studio-konva.js` loads a logged-in page rendering `[nvoos_media_studio_app mode="canvas-studio"]` and asserts the globals, the island API, the Konva canvas, and a clean console. Result:

```json
{
  "pass": true,
  "report": {
    "reactVersion": "18.3.1",
    "jsxRuntime": "object",
    "createRoot": "function",
    "island": "object",
    "canvasCount": 1,
    "konvaGlobal": "object"
  },
  "consoleErrors": [],
  "pageErrors": []
}
```

The QA container's pretty permalinks are not routed, so the check temporarily used plain permalinks and a scoped `redirect_canonical` filter; both were reverted after the run. Neither is a plugin behaviour.
