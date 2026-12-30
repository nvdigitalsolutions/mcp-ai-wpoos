# NV oOS Media Studio

A standalone WordPress plugin: layer-based image editing, mask-first
workflows, Brand Lock with WCAG 2.2 contrast checks, an edit graph, and
provenance-stamped export. It ships as a self-contained plugin and also plugs
into NV oOS as a **Tier D** specialist surface for the `image-production` and
`media` toolkits, scaffolded from the
[Toolkit SPA Blueprint](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/addons/toolkit-spa-blueprint.md).

![NV oOS Media Studio](.wordpress-org/assets/banner-1544x500.png)

## Screenshots

**Canvas Studio** — layer canvas with image and text layers, the transform inspector, and the edit graph.

![Canvas Studio layer canvas](.wordpress-org/assets/screenshot-1.png)

**Mask-first editing** — draw a rectangle, brush or lasso mask; masks are stored as Media Library attachments.

![Mask-first editing](.wordpress-org/assets/screenshot-2.png)

**Brand Lock** — every text layer checked against WCAG 2.2 AA with its contrast ratio.

![Brand Lock contrast checks](.wordpress-org/assets/screenshot-3.png)

## Modes

| Mode | Shortcode attr | Status | Features |
|------|---------------|--------|----------|
| `image-editor` (default) | `mode="image-editor"` | ✅ shipped (v0.3.0) | react-konva canvas, zoom/pan, drawing tools (brush, eraser, shapes, text, undo/redo), undo/redo via history stack, filters (brightness, contrast, saturation, blur, hue, grayscale, sepia, invert), crop overlay, text annotations, keyboard shortcuts, responsive canvas, PNG/JPEG export, save to WP Media Library |
| `media-player` | `mode="media-player"` | ✅ shipped | native `<video>`/`<audio>` playback of MP4, WebM, MP3, WAV and HLS URLs, with a locally bundled hls.js. No remote player SDK, no analytics. |
| `audio-waveform` | `mode="audio-waveform"` | ✅ shipped | wavesurfer.js 7 waveform + zoom + playback speed |
| `drawing` | `mode="drawing"` | ✅ shipped (v0.3.0) | Integrated into image-editor mode — Konva canvas drawing tools with brush, eraser, shapes, text, undo/redo |
| `fashion-studio` | `mode="fashion-studio"` | ✅ shipped (v0.6.0) | AI fashion production suite: on-model, model-swap, face-swap, background, recolor, packshot, detail-repair, try-on, and fashion-video transforms with cost-review gates, consent/acknowledgment flows, disclosure watermark on face outputs, Pro identities + batch/review queue, 8 `fashion_*` assistant tools + Workflow Builder preset, the marketplace output pipeline (Amazon/WooCommerce/social/web profiles), and IPTC 2025.1 XMP provenance + best-effort C2PA signing with compliance chips (see `docs/project/plans/media-studio-fashion-photography-enhancement-plan.md`) |
| `canvas-studio` | `mode="canvas-studio" document_id="123"` | ✅ shipped (v0.8.0) | Layer-based, mask-first Nano Banana 3 canvas: document CRUD, Konva stage with zoom/pan and undo/redo, layer inspector, rectangle/brush/lasso masks, 9 foundational + 14 capability recipes (decompose, layered SVG, upscale, segment, depth, live text, relight, localisation, game kit, map-to-3D, stickers, sketch-to-render), edit graph with masters/compare/branch, Brand Lock tokens + WCAG contrast, reference-image slots, async ops with polling, proof view, composite export with IPTC + C2PA signing attempt, and five canvas agent tools (Proposal 193) |

Unknown values fall back to `image-editor`.

Canvas Studio can be hidden without removing the addon:

```php
add_filter( 'nvoos_media_studio_canvas_enabled', '__return_false' );
```

This removes the `canvas-studio` mode, the `nvoos_canvas` CPT, its REST
routes, and the five canvas agent tools.

## Quick start

```bash
cd addons/media-studio
npm ci
npm run build       # produces assets/dist/media-studio.{js,css}
```

Add the shortcode:

```
[nvoos_media_studio_app mode="image-editor" src="https://example.com/photo.jpg"]
[nvoos_media_studio_app mode="media-player" src="https://example.com/clip.mp4"]
[nvoos_media_studio_app mode="audio-waveform" src="https://example.com/podcast.mp3" toolkit="media"]
[nvoos_media_studio_app mode="fashion-studio"]
[nvoos_media_studio_app mode="canvas-studio" document_id="123"]
```

Or use the matching Gutenberg block (`nvoos/media-studio`).

## Bundle size note

Tier D specialist addons have no hard gzip budget — they are separate addons
that are never loaded unless the matching shortcode/block is on the page.
The CI bundle-size workflow still enforces a 900 KB gzip ceiling; the current
build (canvas-studio included) is ~835 KB gzip.

| Mode bundle | Approx. gzip contribution |
|------------|--------------------------|
| hls.js | ~190 KB |
| konva + react-konva | ~50 KB |
| react-image-crop + app code | ~60 KB |
| wavesurfer.js | ~12 KB |

Total: **~312 KB gzip**. The player no longer bundles a universal provider set,
so no third-party player SDK (or its telemetry) is included.

## REST namespace

`/wp-json/nvoos-media-studio/v1/health` — health check gated by `manage_options`.

The AI bridge (v0.2.0+, used by `fashion-studio` and the editor's Save/Load
buttons):

| Route | Method | Permission | Purpose |
|-------|--------|-----------|---------|
| `/ai/capabilities` | GET | `edit_posts` | providers, transforms, disclosure settings, cost tripwires |
| `/ai/presets` | GET | `edit_posts` | fashion presets (base defaults; Pro seeds more) |
| `/ai/models` | GET | `edit_posts` | identity library (Pro-filled) |
| `/ai/generate` | POST | `upload_files` | run one transform on one attachment |
| `/ai/import` | POST | `upload_files` | register an attachment as editor source |
| `/ai/export` | POST | `upload_files` | persist a canvas/dataURL into the Media Library |
| `/ai/pipeline` | POST | `upload_files` | run an attachment through a marketplace output profile (amazon / woocommerce / social / web) — resize, square-crop, format conversion with JPEG fallback, alt text, white-background validation |
| `/ai/jobs` (Pro) | POST / GET | `upload_files` / `edit_posts` | create / list batch jobs |
| `/ai/jobs/<id>` (Pro) | GET | `edit_posts` | job detail + variants |
| `/ai/jobs/<id>/review` (Pro) | POST | `upload_files` | approve / reject / re-roll a variant |

Canvas Studio (v0.8.0) adds:

| Route | Method | Permission | Purpose |
|-------|--------|-----------|---------|
| `/canvas/documents` | POST / GET | `upload_files` / `edit_posts` | create / list canvas documents |
| `/canvas/documents/<id>` | GET / PATCH / DELETE | `edit_posts` / `upload_files` | load / save / delete (`If-Match` via `updated_at`) |
| `/canvas/documents/<id>/ops` | POST | `upload_files` | validate, estimate, queue or run a recipe; returns the operation node and `queued` |
| `/canvas/documents/<id>/ops/<op>` | GET | `edit_posts` | poll an operation (`poll_after_ms`) |
| `/canvas/documents/<id>/provenance` | GET | `edit_posts` | composite manifest, masters, and Brand Lock audit for the proof view |
| `/canvas/masks` | POST | `upload_files` | store a PNG data-URL mask, optionally validated against a base attachment |
| `/canvas/documents/<id>/export` | POST | `upload_files` | composite, run the contrast gate, write IPTC, sign the exact bytes, store the PNG |
| `/canvas/svg/<attachment>` | GET | `edit_posts` | sanitised SVG with `nosniff` and sandbox CSP |
| `/canvas/brand` | GET | `edit_posts` | Design System palette/fonts (degrades gracefully) |
| `/canvas/recipes` | GET | `edit_posts` | server-side recipe mirror shared with the assistant |

Long operations (decompose, SVG layering, segmentation, 4K/8K work) use
Action Scheduler group `nvoos-canvas` with a single-event cron fallback. Five
agent tools are registered when the base plugin is active: `canvas_get_state`,
`canvas_apply_recipe` (proposal-first), `canvas_create_mask`, `canvas_decompose`,
and `canvas_export`.

The Pro addon registers the `/ai/jobs*` routes (plus the identity library via
`/ai/models` and fashion presets via `/ai/presets`) — see
`addons/pro/includes/fashion/`. Batch dispatch uses Action Scheduler
(group `nvoos_media_studio_batch`) with an inline fallback when AS is
unavailable; per-job cost gates follow the same review tripwires as single runs.

Cookie nonce auth (`X-WP-Nonce`); the SPA never holds provider credentials —
execution routes through the core tool registry (`edit_gemini_image` et al.)
or the `nvoos_media_studio_execute_tool` filter (sidecar seam). AI outputs carry
`_nvoos_ai_*` provenance meta; face outputs get a forced GD disclosure
watermark and a one-time acknowledgment gate (EU AI Act Art. 50 posture).

**Phase 4 provenance:** every AI output and pipeline-derived asset embeds the
IPTC Photo Metadata Standard 2025.1 AI fields
(`DigitalSourceType`, `AISystemUsed`, `AISystemVersionUsed`,
`AIPromptWriterName`) as XMP into JPEG (APP1), PNG (iTXt), and WebP (RIFF
`XMP ` chunk). `AIPromptInformation` is deliberately omitted — prompts are
stored only as hashes. Best-effort C2PA signing is available by setting
`c2pa_sign_url` (https) in `nvoos_media_studio_settings`; without a signing
service the assets carry the IPTC fields + the D-1 visible-disclosure path.
Note that XMP injection invalidates any existing C2PA signature, so signing
runs after the XMP write.

## Version bump rule

When the SPA bundle changes, bump **all four** in the same commit:

1. `Version:` header in `nvoos-media-studio.php`
2. `define( 'NVOOS_MEDIA_STUDIO_VERSION', '…' );`
3. `"version"` in `package.json`
4. The root `"version"` in `package-lock.json` (top level **and** the
   `packages[""]` block) — `npm ci` refuses to install on a mismatch

Bumping the bundle version forces `?ver=` query strings to invalidate browser
caches. PHP-only fixes bump the same places too: the constant is what
`/health`, `/ai/capabilities`, and `wp mcp-ai media-studio status` report, so
a bump is the only way a deployed site can verify it has the fix.

## Changelog

### 0.6.1 — 2026-10-02

- **Fix `/ai/generate` returning HTTP 500 in fashion mode (#6853).** Transforms
executed `edit_gemini_image` without a `model` argument, tripping the core
tool registry's `model_requirements.required` gate — a validation `WP_Error`
with no HTTP status, which the REST layer rendered as 500. Transforms now
resolve the Gemini image model (`gemini_image_model` setting, falling back to
`gemini-3.1-flash-image`, restricted to the tool's allowlist) and pass it with
every execution. The companion core change returns HTTP 400 for tool-rule
validation failures and lets the API-key gate fall back to
`WP_MCP_AI_Credential_Resolver` (env vars, PHP constants, WP 7.0 Connectors) —
sites must update the core plugin alongside the addon.

### 0.6.0 — 2026-10-01

- **AI fashion production suite** — the `fashion-studio` mode with eight
Gemini-driven transforms (on-model, model-swap, face-swap, background,
recolor, packshot, detail-repair, try-on), a sidecar-backed fashion `video`
transform, consent/acknowledgment gates, D-3 cost tripwires, forced
disclosure watermarks on face outputs, the marketplace output pipeline, and
IPTC 2025.1 XMP + best-effort C2PA provenance (PRs #6839, #6844).

## Credits

This addon bundles:

- [React 18.3.1 + ReactDOM 18.3.1](https://github.com/facebook/react) (MIT)
- [Konva 9.3.22 + react-konva 18.2.16](https://github.com/konvajs/konva) (MIT)
- [react-image-crop](https://github.com/DominicTobias/react-image-crop) (ISC)
- [hls.js](https://github.com/video-dev/hls.js) (Apache-2.0)
- [wavesurfer.js](https://github.com/wavesurfer-js/wavesurfer.js) (BSD-3-Clause)

When adding upstream packages, update:

- [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt)
- The root [`CREDITS.md`](../../CREDITS.md)
- This Credits section

