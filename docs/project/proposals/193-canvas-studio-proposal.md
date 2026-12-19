# Proposal 193 — Canvas Studio: a provenance-native, agent-operable precision image canvas

> **Status:** Research complete · Phases 0–3 implemented (2026-12-09); W0 live-key verification and Phase 4 collaboration pending
> **Date:** 2026-12-09
> **Author:** NV oOS product/architecture
> **Target surface:** `addons/media-studio` (new `canvas-studio` mode), with an extraction path to a standalone addon
> **Related:** Proposal 141 (media capability registry), 164 (media-worker parity), 187 (Frappe Bridge), 190 (Frappe Flow provider), 096 (Astro Forge), `addons/media-studio`, `addons/canvas-toolkit`, `addons/nvoos-design-system`
> **Research companion:** [`193-canvas-studio-research.md`](193-canvas-studio-research.md) — verified API contracts, capability tables, pricing, standards, competitive scan, dependency evaluation
> **Implementation plan:** [`../plans/193-canvas-studio-implementation-plan.md`](../plans/193-canvas-studio-implementation-plan.md)

---

## 0. Executive summary

Nano Banana 3 (GA; model id `gemini-nano-banana-3`) turns image generation into an **editing workflow**. In one model it provides: hard binary-mask editing; native alpha transparency; 3–6-layer decomposition; object segmentation; promptable depth/normal/instance maps; direct 2K/4K/8K upsampling; editable layered SVG; 14 reference images; multi-turn state; and Google Search grounding — at 1K for $0.0336/image.

The industry has already moved in the same direction: Canva shipped Magic Layers, Adobe Firefly and Figma Weave integrate the model, and Penpot exposes an official MCP server. Flat-to-layers is becoming table stakes.

WordPress has nothing comparable. The ecosystem is still dominated by one-shot generation and background-removal plugins. This repo already owns most of the hard infrastructure — an AI bridge, cost gates, IPTC/C2PA provenance, SVG sanitisation, Media Library import/export, and an assistant/tool registry — but it has **no layer document, no mask-first precision loop, and no Nano Banana 3 support**.

**Recommendation:** ship **Canvas Studio** as a new mode inside `addons/media-studio` — not in `addons/canvas` (the node-canvas OCR binary plugin) and not in `addons/canvas-toolkit` (the diagram surface, which now uses Excalidraw).

Canvas Studio is built on five signature systems:

1. **Precision Loop** — draft at 1K, approve at 2K, master at 4K/8K, with a live cost meter.
2. **Edit Graph** — every operation is a branchable node (prompt, mask, references, model, thinking level, cost, provenance), never a destructive history entry.
3. **Layer Ledger** — per-layer and composited provenance (C2PA 2.4 + IPTC 2025.1 + SynthID disclosure), with a human-readable "Proof view".
4. **Brand Lock** — Design System tokens and brand-kit fonts drive hex/font control, with WCAG 2.2 contrast checks and a locked logo layer.
5. **Recipes** — 14 typed, one-click capabilities (live text, adaptive lighting, reflections, wrapping, shadows, consistency, localisation, upscaling, architecture, game kits, map-to-3D, stickers, sketch-to-render, precise edit).

The result is not "another AI image generator". It is **an AI image editor that can prove every pixel** — and that an NV oOS assistant can operate through MCP without bypassing human approval.

**Decision requested:** approve Phase 0 (transport/tool foundation) and Phase 1 (MVP canvas), with Phases 2–3 gated on the Phase 1 exit criteria in §13.

---

### 0.1 Implementation status (2026-12-09)

Landed in this pass:

- `WP_MCP_AI_Gemini_Client::interaction_create()` with `Api-Revision: 2026-05-20`, ordered `steps[]` parsing, usage/grounding capture, typed errors, and a `wp_mcp_ai_gemini_interactions_enabled` flag.
- `gemini-nano-banana-3` in both Gemini image tool allowlists, the admin `gemini_image_model` selector, and `media-model-catalog.json` v1.2.0, with a catalog drift test.
- `edit_gemini_image` gains `image_size`, `background`, `thinking_level`, `mask_attachment_id`, `reference_attachment_ids`, and `previous_interaction_id`; hard-mask edits are validated by `WP_MCP_AI_Image_Mask_Validator` and capped at 2K. Reference images flow from the canvas document into the Interactions input (up to 14).
- Five tools: `decompose_image_layers`, `vectorize_image_layers`, `upscale_image_nano_banana`, `segment_image_objects`, `generate_depth_map`.
- A `canvas-studio` mode in `addons/media-studio` (v0.8.0): document CRUD (`nvoos_canvas` CPT), Konva stage with zoom/pan and undo/redo, layer inspector, rectangle/brush/lasso masks, reference slots, the edit graph (masters, compare, branch), Brand Lock tokens with live WCAG contrast, 9 foundational + 14 capability recipes, cost meter, proof view, and composite export.
- Async execution for long operations through Action Scheduler group `nvoos-canvas` (single-event cron fallback) with SPA polling.
- Provenance: a `nvoos-canvas-c2pa/v1` composite manifest, IPTC 2025.1 XMP written before signing, a SHA-256 of the exact exported bytes, and a C2PA signing attempt through `c2pa_sign_url` (status `signed` / `partial` / `recorded`).
- Five agent tools: `canvas_get_state`, `canvas_apply_recipe` (proposal-first), `canvas_create_mask`, `canvas_decompose`, `canvas_export`.
- Media Studio `typecheck`, 55 Vitest tests, `lint:a11y`, and the production build pass; the bundle is ~835 KB gzip (limit 900 KB). PHP syntax and PHPCS pass. The Canvas feature suites pass under PHPUnit 11.5.56: **60 tests / 555 assertions, 6 GD-dependent skips**, after restoring the dev dependencies from `composer.lock` and applying `patches/phpunit11-allow-wordpress-test-naming.patch` via `composer reinstall phpunit/phpunit`.

Still open (tracked in the implementation plan): live-key W0 verification, full SVG `<text>` round-tripping into editable local text layers, sidecar SAM/BiRefNet segmentation, and real-time multi-user collaboration.

---

## 1. Verified findings (2026-12-09)

Full tables and verbatim constraints are in the [research dossier](193-canvas-studio-research.md). This section records only what changes the design.

### 1.1 The model

| Item | Value |
|---|---|
| Model id | `gemini-nano-banana-3` |
| Inputs / outputs | text, image, video → image + text |
| Token window | 131,072 input / 65,536 output |
| Thinking | `minimal` / `medium` (default) / `high`; cannot be disabled |
| Resolution | 1K / 2K / 4K / 8K (`v1beta` required for 8K) |
| References | up to 14 images (10 objects, 4 characters) |
| Grounding | `google_search` with `web_search` and `image_search` |
| Batch | separate Batch API at half rate; not a parameter of the Interactions API |
| Watermark | SynthID on every generated image |

### 1.2 The API contract

```http
POST https://generativelanguage.googleapis.com/v1beta/interactions
x-goog-api-key: $GEMINI_API_KEY
Content-Type: application/json
Api-Revision: 2026-05-20
```

Body fields: `model`, `input`, `response_format`, `generation_config`, `previous_interaction_id`, `tools`, `response_modalities`, `store`.

`input` is a string or an array of `{type:"text"|"image"|"video", text?/data?/uri?, mime_type?, annotations?}`.

`response_format` is an object or an array. Image fields: `type`, `mime_type`, `aspect_ratio`, `image_size`, `background`.

`generation_config` carries `thinking_level` and `image_config.task` (`upscale` | `svg_layering`, lowercase in this API).

Responses are traversed as `steps[]` → `model_output` → `content[]`; image blocks carry base64 `data` and `mime_type`. Convenience properties return only the **last** image, so multi-output operations must iterate `steps` and preserve order.

**State:** `previous_interaction_id` with 55-day paid retention (1 day free). `store:false` disables chaining. `tools`, `system_instruction`, and `generation_config` are per-interaction and must be re-sent every turn.

### 1.3 Hard limits that shape the product

| Limit | Consequence |
|---|---|
| Hard-mask base is capped at the **2K patch budget**, 512×512 minimum, ≤8:1 aspect | Mask edits happen at ≤2K; upscale **after** the edit |
| Mask must be lossless PNG at exact **EXIF-oriented** dimensions; white `>127` edits, black `≤127` keeps | Client must transpose EXIF before drawing; server must re-validate |
| `background:"transparent"` requires PNG (JPEG → `400`) | Force PNG when transparency is requested |
| Decomposition returns **3–6** full-canvas PNG layers; omit `background` or use `auto` | UI must cap layer count and reject `transparent` for decomposition |
| Decomposition regenerates Layer 0 across the whole frame | Byte-exact untouched areas require blending only inside a dilated mask |
| SVG layering is **single-turn only**, no tools, 300 s | Never design a chained SVG flow; export SVG once, edit text locally |
| Upscale is **image-only** (text → `400`) and rejects `aspect_ratio` (→`400`) | Validate before dispatch; strip both fields |
| 8K upscale needs a **2K-tier** input | If source < 2K, upscale to 2K first, then 8K |
| Upscale sides 16–16,384 px; total ≤8192×8192 | Reject oversized/undersized inputs early |
| `max_output_tokens` unsupported; `temperature`/`top_p` deprecated for images | Control quality with `thinking_level` and `image_size` only |
| Complex layers / 4K / 8K can take minutes | 300 s client timeout; async job + polling |

### 1.4 Pricing

$1.50 / 1M input, $7.50 / 1M text output, $30 / 1M image output → **$0.0336 (1K), $0.0504 (2K), $0.113 (4K), $0.3402 (8K)** per image; batch half price. Upscale bills at the actual decoded output tier.

That price ladder makes a **resolution ladder** the correct default UX: cheap drafts, paid approvals, expensive masters only at the end.

### 1.5 Standards and regulation

- **C2PA 2.4** is the current manifest specification; sign the **final exported bytes**.
- **SynthID** is provider-applied; compositing may not preserve it. The C2PA manifest is the durable record.
- **IPTC 2025.1** AI fields are already written by media-studio.
- **EU AI Act Article 50** transparency obligations apply from **2 August 2026**: machine-readable marking plus human disclosure for deepfakes.

### 1.6 Competitive position

Canva Magic Layers, Adobe Firefly, Figma Weave, and Penpot each cover part of the workflow. None combines WordPress-native Media Library integration, layer/mask precision, per-layer provenance, brand-token enforcement, cost-native resolution ladders, and MCP agent operation. That combination — not any single feature — is the moat.

---

## 2. Problem and opportunity

### 2.1 Today in the repo

| Capability | Existing asset | Gap |
|---|---|---|
| AI image edit | `includes/tools/class-wp-mcp-ai-tool-edit-gemini-image.php` | Default model `gemini-nano-banana-2.1`; allowlist (L1356) excludes Nano Banana 3; no `image_size`, `background`, `thinking_level`, `task`, native mask, or `previous_interaction_id` |
| AI image generate | `includes/tools/class-wp-mcp-ai-tool-generate-gemini-image.php` | Default model `gemini-nano-banana-2.1`; the **same** allowlist (L846) excludes Nano Banana 3 |
| Admin model selector | `includes/admin/sections/class-wp-mcp-ai-section-providers.php` | The `gemini_image_model` select (L777) only offers 2.1; 3 cannot be chosen as the site default |
| AI bridge | `addons/media-studio/includes/ai/class-nvoos-media-studio-ai-service.php` | Transform list is fashion-oriented; no layer/canvas operations |
| Canvas UI | `addons/media-studio` (`image-editor` mode) | Flat Konva canvas with crop/rotate/filter; no layer tree, mask tools, history, or graph |
| Provenance | media-studio provenance + XMP writer | Per-output asset, not per-layer or per-composite |
| SVG safety | `sanitize_svg_content()` and `save_svg_as_attachment()` | Sanitiser exists; no layered-SVG parsing or live text editing |
| Brand | `addons/nvoos-design-system` | Separate plugin; no canvas integration |
| Cost | `review_required()` | Per-transform, not per-resolution/operation |
| Capability registry | `includes/data/media-model-catalog.json` | v1.1.0, 12 models (10 video, 2 image); no Gemini image entry; the drift test covers `VIDEO_MODELS` only |

**Scope note — image vs video models.** Proposal 193 is image-only and changes **no** video model declarations. The image-model allowlist is duplicated in the generate and edit tools, so both must be updated together; the admin selector and the media capability registry are the other two user-visible surfaces. `includes/data/model-catalog.json` is the **text/chat** provider catalog and does not need a Nano Banana 3 entry because the model is not a chat model.

### 2.2 Why now

1. **The model changed the job.** A single API can isolate, edit, decompose, vectorise, and upscale without leaving the image.
2. **The market moved to layers.** Flat-to-layers is becoming expected, not differentiating.
3. **Regulation raised the bar.** Article 50 makes machine-readable provenance and human disclosure a product requirement, not a nice-to-have.
4. **The repo already has the scaffolding.** The work is a product surface and a transport upgrade, not a greenfield AI stack.

### 2.3 The unoccupied position

**WordPress-native + layer-native + provenance-native + agent-operable + cost-native.**

---

## 3. Product definition

### 3.1 One-sentence positioning

**The AI image editor that can prove every pixel** — a WordPress-native, layer-based precision canvas where every edit is reversible, attributable, brand-checked, and cost-controlled.

### 3.2 Personas and jobs

| Persona | Job | Success looks like |
|---|---|---|
| Brand/marketing editor | Produce on-brand campaign imagery without a design suite | Import → decompose → edit headline → localise → export with a manifest |
| WooCommerce operator | Turn a flat product photo into cut-outs, scenes, and variants | Mask-first packshot edits at 1K/2K, batch series, Media Library output |
| Agency designer | Iterate with an assistant, keep control of approvals | Assistant proposes branches; designer approves masters; proof view explains every layer |
| Developer/integrator | Automate image operations through MCP | Typed tools with canonical envelopes, cost estimates, and no approval bypass |

### 3.3 The five signature systems

#### 1) Precision Loop

```text
1K draft (minimal/medium) → approve → 2K final → approve → 4K/8K master (upscale last)
```

- Every operation shows an estimate before it runs.
- The UI labels state (`Draft`, `Approved`, `Master`) and blocks upscaling a rejected branch.
- Long chains trigger a "Branch from master" suggestion.
- Mask edits are always ≤2K; upscaling is a separate, final operation.

#### 2) Edit Graph

Every operation is a node with prompt hash, mask hash, references, model, thinking level, size, cost, status, actor, and provenance.

```text
op_01 generate ──► op_02 mask-edit ──► op_03 recolor (#C86D49)
                        │
                        ├──► op_04 branch (relight) ──► op_05 upscale 4K
                        └──► op_06 branch (localize es) ──► op_07 upscale 4K
```

- Masters are protected; branches are cheap.
- Compare any two nodes side by side.
- Re-running with a new model creates a sibling, never an overwrite.
- Export a branch as a reusable recipe.

#### 3) Layer Ledger

- Each layer stores source attachment, mask hash, operation id, model, prompt hash, parent, and approver.
- The document stores the graph, so any composite is reconstructible.
- On export, the server builds a composite manifest with ingredients for every layer, writes IPTC 2025.1, then signs the final bytes (C2PA).
- **Proof view** renders the chain in plain language.
- SynthID is acknowledged, not claimed.

#### 4) Brand Lock

- Pull DTCG tokens and brand-kit fonts from `addons/nvoos-design-system`.
- Restrict the colour picker to brand tokens by default; off-brand values require a recorded reason.
- Validate text-layer contrast with the Design System's WCAG 2.2 auditor.
- Lock the logo layer; AI edits require an explicit unlock, recorded in the ledger.
- Inject exact hex codes and font names into prompts instead of vague words.

#### 5) Recipes

Recipes are typed JSON shared by the UI and the assistant:

```json
{
  "id": "precise-edit",
  "label": "Precise edit",
  "inputs": ["base", "mask?", "references?"],
  "params": {
    "change": "string",
    "keep": "string",
    "thinking": "minimal|medium|high",
    "image_size": "1K|2K|4K|8K"
  },
  "prompt_template": "{{change}} Keep {{keep}}. Change nothing else.",
  "outputs": ["image"],
  "cost_hint_usd": 0.0336
}
```

### 3.4 Explicitly not in v1

- Real-time multi-user collaboration (Phase 4; evaluate Yjs vs server locks).
- A full vector illustration editor (Penpot/Graphite territory).
- Desktop-app parity (Krita/Photoshop).
- Replacing the media worker, ComfyUI, or a local GPU pipeline.
- Frappe or Penpot on the critical path; both are evaluated options, not v1 dependencies.

---

## 4. Functional requirements

Priorities: **M**ust / **S**hould / **C**ould. Each FR is testable on its own.

### FR-1 — Nano Banana 3 transport and model support (M)

**Description:** The Gemini client and `edit_gemini_image` can call `gemini-nano-banana-3` through the Interactions API for generate/edit, and through `generateContent` as a fallback.

**Acceptance criteria:**

- [ ] `interaction_create()` builds the request in §8.2 with `Api-Revision: 2026-05-20`, `x-goog-api-key`, and `v1beta`.
- [ ] A 1K text+image edit returns a decoded attachment and `usage` metadata.
- [ ] `edit_gemini_image` accepts `model`, `image_size`, `background`, `thinking_level`, `mask_attachment_id`, and `previous_interaction_id` without breaking existing callers.
- [ ] `gemini-nano-banana-3` is in **both** Gemini image tool allowlists (`generate_gemini_image` and `edit_gemini_image`) and the image catalog; `gemini-nano-banana-2.1` remains the default until the site opts in.
- [ ] A transport failure maps to a typed `WP_Error`; no `success => false` envelopes.
- [ ] The feature flag `wp_mcp_ai_gemini_interactions_enabled` disables the new path cleanly.

### FR-2 — Mask-first precision loop (M)

**Description:** Users can draw, invert, feather, and apply a binary mask; the server validates it against the base before dispatch.

**Acceptance criteria:**

- [ ] Brush, rectangle, and lasso produce a black/white PNG at the base's **EXIF-oriented** dimensions.
- [ ] Invert swaps black/white; add/subtract modes work; a 50% overlay preview is visible.
- [ ] Server rejects: non-PNG masks, dimension mismatch, base not opaque, base <512 px, base beyond the 2K patch budget, aspect >8:1, and masks with zero white pixels.
- [ ] Rejections happen **before** the API call and return a specific error code.
- [ ] A successful mask edit preserves unmasked pixels at the diff level (pixel-diff test fixture).
- [ ] Upscaling is disabled until the edited node is approved.

### FR-3 — Layer document and panel (M)

**Description:** A canvas document holds ordered layers with transforms, opacity, blend, visibility, lock, and provenance links.

**Acceptance criteria:**

- [ ] Create/rename/reorder/group/delete layers; toggle visibility and lock.
- [ ] Move/scale/rotate with handles and a numeric inspector; shift constrains.
- [ ] Undo/redo coalesces drags into one history entry; named snapshots exist.
- [ ] The layer list is a DOM list with `aria-selected`, reorder buttons, and visible/lock toggles.
- [ ] Autosave debounces at 2 s and shows saving/saved/error states.
- [ ] Reload restores the exact document and selection.

### FR-4 — Layer decomposition (M)

**Description:** A flat image can be decomposed into an inpainted background plus 3–6 aligned transparent layers.

**Acceptance criteria:**

- [ ] The recipe names every layer and requests exact original coordinates.
- [ ] The request uses `thinking_level:"high"`, `mime_type:"image/png"`, and omits `background` (or `auto`).
- [ ] The server maps image blocks in `steps[]` order to layer 0..N and rejects dimension mismatches.
- [ ] Layer 0 is the background; layers 1..N are transparent RGBA.
- [ ] A wrong layer count triggers one retry at high thinking, then a typed error.
- [ ] The timeout is ≥300 s; the operation runs as an async job with polling.
- [ ] Byte-exact preservation mode blends Layer 0 only inside a dilated foreground mask.

### FR-5 — Layered SVG and live text (M)

**Description:** Users can generate a self-contained layered SVG and edit its `<text>` nodes locally without another model call.

**Acceptance criteria:**

- [ ] `task:"svg_layering"` is sent **single-turn** with no tools and a ≥300 s timeout.
- [ ] The SVG is sanitised with the existing `sanitize_svg_content()` path; scripts, event handlers, `foreignObject`, and external `href`s are removed.
- [ ] The SVG is served with `Content-Type: image/svg+xml`, `X-Content-Type-Options: nosniff`, and a sandboxing CSP.
- [ ] `<text>`/`<tspan>` nodes appear in the layer panel as text layers.
- [ ] Editing text content/attributes updates the preview; layout-changing edits prompt for a re-render.
- [ ] Fonts are limited to site-licensed/brand fonts; proprietary names are labelled "visual match only".

### FR-6 — Upscaling and resolution ladder (M)

**Description:** Approved masters can be upscaled to 2K/4K/8K with correct pre-flight validation and billing tier.

**Acceptance criteria:**

- [ ] The request sends image-only input, omits `aspect_ratio`, and sets `image_config.task:"upscale"`.
- [ ] Text in the input is rejected client-side and server-side before dispatch.
- [ ] 8K requires a ≥2K-tier input; a 1K input is routed through 2K first.
- [ ] Sides outside 16–16,384 px or area >8192×8192 are rejected.
- [ ] The result reports width, height, effective DPI, bytes, and the billed tier.
- [ ] 8K runs through the media worker or a streaming path; PHP never holds two decoded 8K bitmaps.

### FR-7 — Edit Graph (S)

**Description:** Operations form an append-only graph with branches, masters, and side-by-side compare.

**Acceptance criteria:**

- [ ] Every operation node records prompt hash, mask hash, references, model, thinking, size, cost, status, actor, and parent.
- [ ] Branching creates a sibling; the master is never mutated.
- [ ] Compare renders two nodes at the same zoom/pan.
- [ ] Re-running a node creates a new sibling with a new cost entry.
- [ ] The graph is exportable/importable as JSON.

### FR-8 — Provenance and Proof view (M)

**Description:** Every export carries a composite manifest and a human-readable chain.

**Acceptance criteria:**

- [ ] Each layer records its source, mask hash, operation id, model, and prompt hash.
- [ ] Export writes IPTC 2025.1 XMP **before** signing.
- [ ] The final bytes are signed via the existing `c2pa_sign_url` seam; no re-encode occurs after signing.
- [ ] The Proof view lists model, operations, colours, upscales, approver, and date in plain language.
- [ ] A missing signing service degrades to "IPTC written; C2PA unavailable" without blocking export.
- [ ] Face/deepfake outputs carry a visible disclosure.

### FR-9 — Brand Lock (S)

**Description:** Brand tokens, fonts, and contrast rules are enforced in the editor.

**Acceptance criteria:**

- [ ] The colour picker defaults to Design System tokens; off-brand values require a reason stored on the operation.
- [ ] Text layers run the WCAG 2.2 contrast auditor; failing pairs block export unless overridden with a recorded reason.
- [ ] The logo layer is locked; AI edits require an explicit unlock recorded in the ledger.
- [ ] The adapter degrades gracefully when the Design System plugin is inactive.
- [ ] Hex and font names are injected into prompts exactly.

### FR-10 — Recipes and the 14 capabilities (M/S)

**Description:** The 14 requested capabilities are typed recipes, not free-form prompts.

**Acceptance criteria:**

- [ ] Each recipe has an ID, label, inputs, params, prompt template, outputs, and cost hint.
- [ ] Every template appends a keep clause and enforces one change per operation.
- [ ] Text/packaging recipes quote strings and name fonts.
- [ ] Layer/text recipes force high thinking and 2K.
- [ ] Upscale is never combined with another change in one operation.
- [ ] The capability map in §12 passes each acceptance test.

### FR-11 — Agent surface (S)

**Description:** An NV oOS assistant can inspect a canvas, propose edits, and export after approval.

**Acceptance criteria:**

- [ ] `canvas_get_state` returns layers, graph, provenance summary, and cost.
- [ ] `canvas_apply_recipe` creates a **proposal** node; it cannot mutate a master.
- [ ] `canvas_create_mask` accepts a rectangle/lasso/silhouette and returns a validated mask id.
- [ ] `canvas_export` requires the same approval and cost gates as the UI.
- [ ] No tool can unlock a locked layer or bypass a cap.
- [ ] Every tool records the acting user and operation id.

### FR-12 — Cost governance (M)

**Description:** Every operation is estimated, capped, and attributed.

**Acceptance criteria:**

- [ ] The estimate is shown before a run and stored on the node.
- [ ] A hard cap blocks the run with a typed error and an override path for admins.
- [ ] New documents default to 1K; 2K/4K/8K require approval.
- [ ] Batch/off-peak is used for series where available.
- [ ] Spend is reported per document, user, and site.

### FR-13 — Export and Media Library integration (M)

**Description:** Composites, layers, and SVG exports land in the Media Library with correct metadata.

**Acceptance criteria:**

- [ ] PNG/JPEG/WebP export with alpha preserved when requested.
- [ ] Layer-only export produces a zip of PNGs plus the document JSON.
- [ ] SVG export is sanitised and accompanied by a PNG preview.
- [ ] The attachment records IPTC fields, provenance link, and the document id.
- [ ] `big_image_size_threshold` is bypassed only for approved masters, with a memory check.

### FR-14 — Accessibility (M)

**Description:** The canvas chrome meets WCAG 2.2 AA and the layer list is fully operable without a pointer.

**Acceptance criteria:**

- [ ] Axe reports zero critical violations on the shell, layer panel, inspector, and recipe panel.
- [ ] All controls have focus rings, accessible names, and ≥24 px targets.
- [ ] Keyboard shortcuts work for select, move, mask size, undo/redo, fit, compare, and branch.
- [ ] Operation status is announced via `aria-live`.
- [ ] Mask overlays do not rely on colour alone.
- [ ] Reduced-motion preference disables non-essential animation.

### FR-15 — Autosave, revisions, and recovery (M)

**Description:** Work survives crashes and accidental overwrites.

**Acceptance criteria:**

- [ ] Autosave every 2 s of idle time; explicit Save also available.
- [ ] Revisions are capped per document and restorable.
- [ ] `If-Match`/`updated_at` conflict detection prevents silent overwrites.
- [ ] Reload after a crash restores the last autosave with a notice.

### FR-16 — Audit and observability (M)

**Description:** Every operation is attributable and debuggable.

**Acceptance criteria:**

- [ ] Each operation logs user, action, model, size, cost, latency, status, and error code.
- [ ] The log is queryable by document and user.
- [ ] Errors include the upstream code and a retry hint.
- [ ] No full prompt is logged unless the site opts in.

---

## 5. Non-functional requirements

### 5.1 Performance

| Metric | Target |
|---|---|
| Pan/zoom p95 | <16 ms at 2K, <50 ms at 4K proxy |
| Initial canvas load | <2.5 s on a 2K document over a warm cache |
| Layer panel interaction | <100 ms for 30 layers |
| Mask paint latency | <50 ms per stroke segment at 2K |
| Autosave | <300 ms for a 500 KB document |
| API timeout | 120 s edit; 300 s decompose/SVG/upscale |

Techniques: `createImageBitmap` + OffscreenCanvas in a worker, viewport proxies, tiling/WebGL above ~4K, no full-resolution 8K bitmap in the DOM, and no base64 decode on the main thread.

### 5.2 Security

- Capability checks on every route; nonce + same-origin; no public write route.
- Validate masks and uploads server-side; never trust client dimensions.
- Sanitise SVG; serve with `nosniff` and a sandboxing CSP.
- Reuse the URL guard for reference images; block private ranges.
- Hash prompts by default; full prompt storage is opt-in.
- Enforce people/deepfake policy and consent at the site level.
- Audit every operation.

### 5.3 Accessibility

WCAG 2.2 AA on the chrome; DOM layer list; keyboard-first; `aria-live` status; reduced motion; no colour-only signalling.

### 5.4 Compatibility

- PHP 8.1–8.4; WordPress 6.0+; multisite supported.
- `gemini-nano-banana-2.1` remains the default model until the site opts in.
- Existing `edit_gemini_image` callers are unaffected; new arguments are optional.
- Media Studio continues to work without the Design System plugin (adapter degrades).
- No new Composer dependency for SVG; reuse the existing sanitiser.

### 5.5 Data retention

- Documents and layers persist until deleted.
- Interaction ids are stored on nodes; Gemini-side retention is 55 days paid / 1 day free.
- Prompt hashes persist; full prompts only with opt-in.
- Orphaned masks/temp layers are cleaned on document delete; provenance assets are retained.

---

## 6. Architecture

### 6.1 Surface and stack decision

| Option | Pros | Cons | Verdict |
|---|---|---|---|
| **A. `canvas-studio` mode in `addons/media-studio`** | Reuses AI bridge, provenance, cost gates, upload/export, tests; MIT dependencies; ships incrementally | Media Studio grows; Konva is 2D, not vector-native | **Recommended for the WordPress product** |
| B. Standalone `addons/canvas-studio` | Clean boundary; own release cadence | Duplicates bridge/provenance; another addon | Extraction path if it becomes its own product |
| C. Embed Penpot (MPL-2.0) + MCP | Mature SVG editor, collaboration | Heavy Clojure/Postgres/Redis stack; not an image editor; MPL file-level copyleft | Enterprise integration, not MVP |
| D. Excalidraw/Fabric/Konva as the engine | MIT, mature | Not a layer image editor; AI/provenance still to build | Excalidraw is already adopted for `canvas-toolkit`; Konva stays in Media Studio |
| E. Frappe app (Python + Frappe UI/Vue + Yjs) | DocTypes, permissions, files, jobs, realtime, multi-tenant; MIT framework | Separate stack; Bootstrap/jQuery heritage; no image editor; AGPL for Draw/Suite/Drive | **Strong separate SaaS edition**, not the WordPress plugin |
| F. ComfyUI/InvokeAI sidecar | Mature inpainting/upscaling/segmentation | GPU ops; GPL-3.0 or heavy install; duplicates the model | Optional advanced/offline pipeline |
| G. SAM 2 / rembg / BiRefNet mask service | Precise local masks without a model call | Python/ONNX runtime; model downloads | Optional mask-service complement |

**Decision:** build A. Keep the document schema and MCP tool contracts stack-neutral so B/E can reuse them. Use G only if mask quality or cost demands it. Do not put Penpot, ComfyUI, or Frappe on the critical path.

### 6.2 Component diagram

```mermaid
flowchart TB
    subgraph WP["WordPress"]
        UI["Canvas Studio SPA<br/>Konva stage · layer panel · mask editor"]
        REST["Canvas REST<br/>nvoos-media-studio/v1"]
        DOC["Canvas Document service<br/>schema · validation · revisions"]
        OPS["Operation dispatcher<br/>recipes · validation · cost"]
        GEM["Gemini client<br/>interaction_create · generateContent fallback"]
        MASKS["Mask service<br/>EXIF · polarity · size"]
        PROV["Provenance<br/>IPTC · composite manifest · Proof view"]
        BRAND["Brand adapter<br/>Design System tokens · contrast"]
        JOBS["Action Scheduler<br/>decompose · SVG · 8K"]
        ML["Media Library<br/>attachments · metadata"]
    end

    subgraph EXT["External"]
        API["Gemini Interactions API<br/>gemini-nano-banana-3"]
        SIGN["C2PA signer<br/>c2pa-rs / Node"]
        WORKER["Media worker<br/>Sharp · FFmpeg"]
    end

    UI --> REST --> DOC
    REST --> OPS
    OPS --> MASKS
    OPS --> GEM --> API
    OPS --> JOBS --> GEM
    OPS --> PROV --> SIGN
    OPS --> BRAND
    OPS --> ML
    OPS --> WORKER
    PROV --> ML
```

### 6.3 PHP class hierarchy

| Class | Responsibility |
|---|---|
| `NV_oOS_Media_Studio_Canvas_REST` | Route registration, permissions, envelopes |
| `NV_oOS_Media_Studio_Canvas_Document` | Schema validation, normalisation, revisions, `If-Match` |
| `NV_oOS_Media_Studio_Canvas_Operations` | Dispatch, recipe binding, cost estimate, job enqueue |
| `NV_oOS_Media_Studio_Canvas_Mask` | EXIF-aware dimension check, polarity, opacity, size limits |
| `NV_oOS_Media_Studio_Canvas_Recipes` | Server-side recipe mirror and prompt rendering |
| `NV_oOS_Media_Studio_Canvas_Provenance` | Layer ledger, composite manifest, proof view |
| `NV_oOS_Canvas_Brand_Adapter` | Tokens/fonts/contrast; degrades without Design System |
| `WP_MCP_AI_Gemini_Client::interaction_create()` | Transport, timeouts, response normalisation |
| `WP_MCP_AI_Tool_Edit_Gemini_Image` | Extended edit tool |
| `WP_MCP_AI_Tool_Decompose_Image_Layers` | Multi-layer output |
| `WP_MCP_AI_Tool_Vectorize_Image_Layers` | SVG + preview |
| `WP_MCP_AI_Tool_Upscale_Image_Nano_Banana` | Upscale + billing tier |
| `WP_MCP_AI_Tool_Segment_Image_Objects` | Cut-outs (Phase 3) |
| `WP_MCP_AI_Tool_Generate_Depth_Map` | Depth/normals (Phase 3) |
| `WP_MCP_AI_Tool_Canvas_*` | Agent surface (Phase 4) |

### 6.4 Frontend module map

```text
addons/media-studio/src/canvas/
├── CanvasStudio.tsx          ← shell, toolbar, status bar
├── CanvasStage.tsx           ← Konva stage, layers, zoom/pan
├── LayerPanel.tsx            ← DOM list, reorder, visibility/lock, rename
├── MaskEditor.tsx            ← brush/rect/lasso, overlay, invert
├── Inspector.tsx             ← transform, opacity/blend, text, mask
├── RecipePanel.tsx           ← recipe picker + parameter form
├── EditGraphPanel.tsx        ← nodes, branches, compare, masters
├── ProofView.tsx             ← provenance chain
├── CostMeter.tsx             ← estimate/spend, caps
├── document.ts               ← schema, reducer, selectors
├── recipes.ts                ← typed recipe definitions
├── history.ts                ← command stack, coalescing, snapshots
└── mask.ts                   ← EXIF-aware export, polarity, invert
```

### 6.5 File map

| Area | Files |
|---|---|
| PHP REST | `addons/media-studio/includes/rest/class-nvoos-media-studio-canvas-rest.php` |
| PHP document | `addons/media-studio/includes/canvas/class-nvoos-media-studio-canvas-document.php` |
| PHP operations | `addons/media-studio/includes/canvas/class-nvoos-media-studio-canvas-operations.php` |
| PHP mask | `addons/media-studio/includes/canvas/class-nvoos-media-studio-canvas-mask.php` |
| PHP recipes | `addons/media-studio/includes/canvas/class-nvoos-media-studio-canvas-recipes.php` |
| PHP provenance | `addons/media-studio/includes/canvas/class-nvoos-media-studio-canvas-provenance.php` |
| PHP brand | `addons/media-studio/includes/canvas/class-nvoos-canvas-brand-adapter.php` |
| Gemini client | `includes/class-wp-mcp-ai-gemini-client.php` |
| Edit tool | `includes/tools/class-wp-mcp-ai-tool-edit-gemini-image.php` |
| New tools | `includes/tools/class-wp-mcp-ai-tool-{decompose-image-layers,vectorize-image-layers,upscale-image-nano-banana,segment-image-objects,generate-depth-map}.php` |
| Catalog | `includes/data/media-model-catalog.json` (or a sibling image catalog) |
| UI | `addons/media-studio/src/canvas/*`, `src/styles/canvas-studio.css` |
| Tests | `addons/media-studio/tests/test-canvas-*.php`, `src/canvas/__tests__/*`, `tests/test-*-nano-banana-3.php` |
| Docs | `docs/reference/tools/tool-reference.md`, addon README, this proposal + plan |

### 6.6 Request lifecycle

1. UI validates locally, then `POST /canvas/documents/<id>/ops`.
2. REST checks capability + nonce, loads the document, and validates the operation against the schema.
3. Operation dispatcher estimates cost and checks the cap.
4. Mask service validates dimensions/polarity/opacity (if present).
5. Dispatcher builds the Interactions request (or enqueues an async job for decompose/SVG/8K).
6. Gemini client posts, normalises `steps[]`, and returns attachments.
7. Provenance records the node, hashes, cost, and actor.
8. REST returns the updated node and attachments; the UI polls for async jobs.

### 6.7 Failure and retry semantics

| Failure | Behaviour |
|---|---|
| `429` / quota | Exponential backoff with jitter; surface retry-after |
| `400 INVALID_ARGUMENT` | Do not retry; return the specific validation error |
| `5xx` | Retry once, then mark the node failed |
| Layer count mismatch | Retry once at high thinking; then typed error |
| SVG sanitisation failure | Reject the output; do not store |
| Expired interaction id | Fall back to stateless send; record the fallback |
| Cost cap exceeded | Block; require admin override |
| Signing service down | Export succeeds with IPTC only; provenance status = partial |

### 6.8 Backward compatibility

- `edit_gemini_image` keeps all existing parameters and defaults.
- `gemini-nano-banana-2.1` stays the default until a site opts in.
- New model support is additive to the allowlist.
- Media Studio without the Design System plugin works (adapter returns empty tokens).
- No change to existing REST routes or shortcode attributes.

---

## 7. Data model

### 7.1 Document schema (`nvoos-canvas-doc/v1`)

```json
{
  "schema": "nvoos-canvas-doc/v1",
  "id": "cnv_01",
  "title": "Autumn campaign key art",
  "canvas": { "width": 2048, "height": 2048, "background": "transparent" },
  "brand": { "kit_id": 12, "palette": ["#C86D49", "#1626C7"], "fonts": ["Google Sans Display"] },
  "layers": [
    {
      "id": "lyr_bg",
      "type": "raster",
      "name": "Background",
      "source": { "attachment_id": 101, "mime": "image/png", "width": 2048, "height": 2048 },
      "transform": { "x": 0, "y": 0, "scale": 1, "rotation": 0 },
      "opacity": 1,
      "blend": "normal",
      "visible": true,
      "locked": true,
      "provenance": { "operation_id": "op_01" }
    },
    {
      "id": "lyr_headline",
      "type": "text",
      "name": "Headline",
      "text": { "content": "In your own world.", "font": "Google Sans Display", "size": 72, "color": "#FAF5EE", "align": "left" },
      "transform": { "x": 120, "y": 840, "scale": 1, "rotation": 0 },
      "opacity": 1,
      "blend": "normal",
      "visible": true,
      "locked": false
    }
  ],
  "graph": {
    "nodes": [
      {
        "id": "op_01",
        "type": "generate",
        "inputs": [],
        "outputs": ["lyr_bg"],
        "params": {
          "prompt_hash": "sha256:…",
          "model": "gemini-nano-banana-3",
          "image_size": "2K",
          "thinking_level": "medium"
        },
        "status": "approved",
        "cost_usd": 0.0504,
        "actor_user_id": 7,
        "parent": null,
        "created_at": "2026-12-09T10:00:00Z"
      }
    ],
    "edges": [],
    "masters": ["op_01"]
  },
  "provenance": {
    "composite_manifest": null,
    "synthid": "provider-applied",
    "last_signed_export": null
  }
}
```

Rules:

- Layers never mutate source pixels; every edit is an operation.
- A mask is an asset with its own attachment id and hash.
- `masters` are protected; `status` is `draft|approved|rejected|failed`.
- The graph is append-only; undo/redo is a cursor over the graph.
- Prompt text is a hash by default; full text is opt-in.

### 7.2 Storage

- Private `nvoos_canvas` custom post; document JSON in `_nvoos_canvas_doc` meta.
- Compress meta above 100 KB; cap document size and layer count.
- Revisions enabled; cap per document.
- Masks/layers/references are attachments; the document stores ids and hashes.
- A custom table is a later option if query patterns demand it.

### 7.3 Options and retention

| Option | Default | Purpose |
|---|---|---|
| `nvoos_canvas_enabled` | `false` | Feature flag |
| `nvoos_canvas_default_size` | `1K` | Draft default |
| `nvoos_canvas_cost_cap_usd` | site-defined | Per-document cap |
| `nvoos_canvas_prompt_retention` | `hash` | `hash` or `full` |
| `nvoos_canvas_people_policy` | site-defined | `allow_all` / `adult` / `none` |
| `nvoos_canvas_signing_url` | empty | C2PA signer endpoint |

### 7.4 Validation rules

- Layer count ≤ 60; groups ≤ 10 deep.
- Text length caps per layer; font allowlist.
- Transforms finite; scale > 0.
- No external URLs in layer `src`; attachment ids only.
- Masks: PNG, exact dimensions, opaque base, 512 px–2K patch budget, ≤8:1.
- Upscale: image-only, no `aspect_ratio`, sides 16–16,384 px, area ≤8192², 8K needs 2K input.

---

## 8. API contracts

### 8.1 External Gemini contract

The full request/response shapes are in the [research dossier §2](193-canvas-studio-research.md). The client must:

- send `Api-Revision: 2026-05-20` and `v1beta`;
- iterate `steps[]` for multi-output operations;
- preserve block order for layers/cut-outs;
- normalise `mime_type` (including `image/svg+xml`);
- map upstream errors to the taxonomy in §8.5;
- enforce per-operation timeouts.

### 8.2 Request builders per operation

| Operation | Input | `response_format` | `generation_config` | Other |
|---|---|---|---|---|
| Generate / edit | text + optional images | `{type:"image", mime_type, aspect_ratio, image_size, background}` | `thinking_level` | optional `previous_interaction_id` |
| Mask edit | base (`base_image` annotation) + mask (`mask` annotation) + text | PNG + size | `thinking_level` | base ≤2K, exact dims |
| Decompose | image + named-layer text | `{type:"image", mime_type:"image/png", aspect_ratio, image_size:"2K"}`; **omit background** | `thinking_level:"high"` | timeout ≥300 s |
| Segment | image + target text (+ annotated copy) | PNG + `background:"transparent"` + size | `thinking_level` (high for crowded) | one image per object |
| Dense map | image + map prompt | PNG + size | `thinking_level:"high"` | instance/depth/normals |
| Upscale | 1–14 images, **no text** | `{type:"image", image_size, mime_type}`; **no aspect_ratio** | `{image_config:{task:"upscale"}}` | 8K needs 2K input |
| SVG layering | text (+ image optional) | image format + size | `{image_config:{task:"svg_layering"}, thinking_level}` | **single-turn**, no tools, ≥300 s |

### 8.3 Internal REST routes

Namespace `nvoos-media-studio/v1` (extend the existing controller).

| Route | Method | Permission | Purpose |
|---|---|---|---|
| `/canvas/documents` | POST/GET | `upload_files` / `edit_posts` | Create/list |
| `/canvas/documents/<id>` | GET/PATCH/DELETE | `edit_posts` / `upload_files` | Load/save/delete; `If-Match` on `updated_at` |
| `/canvas/documents/<id>/assets` | POST | `upload_files` | Register attachment as layer/mask/reference |
| `/canvas/documents/<id>/ops` | POST | `upload_files` | Validate, estimate, enqueue; returns `op_id` |
| `/canvas/documents/<id>/ops/<op>` | GET | `edit_posts` | Poll status/result |
| `/canvas/documents/<id>/export` | POST | `upload_files` | Composite + provenance + Media Library |
| `/canvas/documents/<id>/provenance` | GET | `edit_posts` | Proof view + manifest |
| `/canvas/masks` | POST | `upload_files` | Validate/store a mask |
| `/canvas/svg/<attachment>` | GET | `edit_posts` | Sanitised SVG, `nosniff`, sandbox CSP |

### 8.4 Tool definitions

| Tool | Gating | Capability | Parameters | Return |
|---|---|---|---|---|
| `edit_gemini_image` (extended) | Base | `upload_files` | existing + `model`, `image_size`, `background`, `thinking_level`, `mask_attachment_id`, `previous_interaction_id` | `attachment_id`, `url`, `mime_type`, `width`, `height`, `usage`, `cost`, `interaction_id` |
| `decompose_image_layers` | Base | `upload_files` | `attachment_id`, `layers[]`, `thinking_level`, `image_size` | `layers[]`, `background_id`, `interaction_id`, `usage`, `cost` |
| `vectorize_image_layers` | Base | `upload_files` | `attachment_id`, `instructions`, `aspect_ratio`, `image_size` | `svg_attachment_id`, `preview_attachment_id`, `sanitized`, `warnings` |
| `upscale_image_nano_banana` | Base | `upload_files` | `attachment_id`, `target` (`2K|4K|8K`), `delivery` (`inline|media_worker|gcs`) | `attachment_id`, `width`, `height`, `effective_dpi`, `bytes`, `billed_tier` |
| `segment_image_objects` | Pro | `upload_files` | `attachment_id`, `objects[]`, `placement` (`canvas|centered`), `image_size` | `objects[]` (attachment/name/bounds), `usage`, `cost` |
| `generate_depth_map` | Pro | `upload_files` | `attachment_id`, `kind` (`depth|normals|instances`), `image_size` | `map_attachment_id`, `kind`, `usage`, `cost` |
| `canvas_get_state` | Pro/mode | `edit_posts` | `document_id` | layers, graph, provenance summary, spend |
| `canvas_apply_recipe` | Pro/mode | `upload_files` | `document_id`, `recipe`, `layer_id?`, `params` | `op_id`, `status:"proposed"`, `estimate` |
| `canvas_create_mask` | Pro/mode | `upload_files` | `document_id`, `shape`, `points[]` | `mask_attachment_id`, `valid` |
| `canvas_export` | Pro/mode | `upload_files` | `document_id`, `format`, `layers?` | `attachment_id`, `provenance_status` |

**Envelope rules:** return the canonical success array or `WP_Error`; never `array('success' => false)`. Sanitise `$arguments[...]` at entry; escape every value at exit. Declare capabilities (`write`, `external-api`, `consumes-tokens`, `long-running`) and model requirements.

The existing `generate_gemini_image` tool receives the same model-allowlist addition but **none** of the new operation arguments; it remains the text-to-image path. The admin `gemini_image_model` select is the third image-model surface and must offer `gemini-nano-banana-3`. No video-model declaration changes in this proposal.

**Model identity rule:** never infer an image model with an `"image"` substring; use the explicit allowlist.

### 8.5 Error taxonomy

| Code | HTTP | Meaning |
|---|---|---|
| `nvoos_canvas_invalid_schema` | 400 | Document fails schema validation |
| `nvoos_canvas_invalid_mask` | 400 | Mask MIME/dimensions/polarity/opacity invalid |
| `nvoos_canvas_base_too_large` | 400 | Base beyond the 2K patch budget or aspect limit |
| `nvoos_canvas_upscale_input_invalid` | 400 | Text input, `aspect_ratio`, size, or 8K source rule violated |
| `nvoos_canvas_layer_count_mismatch` | 502 | Model returned the wrong number/order of layers |
| `nvoos_canvas_svg_unsafe` | 422 | Sanitiser rejected the SVG |
| `nvoos_canvas_cost_cap_exceeded` | 402 | Hard cap reached |
| `nvoos_canvas_consent_required` | 403 | Face/deepfake consent missing |
| `nvoos_canvas_locked_layer` | 409 | Operation targets a locked/master layer |
| `nvoos_canvas_approval_required` | 409 | Master/upscale requires approval |
| `nvoos_canvas_transport_error` | 502 | Upstream failure after retry |
| `nvoos_canvas_quota_exceeded` | 429 | Provider quota/rate limit |

---

## 9. Hooks and filters

| Hook | Type | Purpose |
|---|---|---|
| `nvoos_canvas_before_operation` | action | Fires before dispatch; receives document, node, user |
| `nvoos_canvas_after_operation` | action | Fires after success/failure; receives node, result |
| `nvoos_canvas_recipe_definitions` | filter | Add/override recipes |
| `nvoos_canvas_cost_estimate` | filter | Adjust the estimate (references, retries) |
| `nvoos_canvas_cost_cap` | filter | Site/user cap override |
| `nvoos_canvas_mask_validation` | filter | Add custom mask rules |
| `nvoos_canvas_svg_sanitizer` | filter | Replace/augment the SVG sanitiser |
| `nvoos_canvas_provenance_manifest` | filter | Add manifest assertions/ingredients |
| `nvoos_canvas_provenance_signer` | filter | Override the signing endpoint |
| `nvoos_canvas_brand_tokens` | filter | Supply tokens when Design System is absent |
| `nvoos_canvas_export_formats` | filter | Register additional export formats |
| `nvoos_canvas_prompt_retention` | filter | Per-site retention override |
| `nvoos_canvas_people_policy` | filter | Per-site people policy |
| `nvoos_canvas_async_threshold_seconds` | filter | When to enqueue instead of inline |
| `nvoos_canvas_agent_can_apply` | filter | Gate assistant proposals per role |

---

## 10. Security model

### 10.1 Threat model

| Threat | Vector | Control |
|---|---|---|
| Unauthorised edits | REST/tool call | Capability + nonce + same-origin; no public writes |
| Mask mismatch / exfiltration | Crafted PNG | Server-side MIME, dimension, polarity, opacity checks |
| SVG XSS | Model-returned SVG | Sanitise, strip external refs, `nosniff`, sandbox CSP |
| SSRF | Reference URL | URL guard; http(s) only; block private ranges |
| Prompt/PII leakage | Logs/retention | Hash by default; opt-in full prompts; redact logs |
| Deepfake misuse | Face transforms | Site policy + per-job consent + visible disclosure |
| Cost abuse | Repeated 8K | Cap, estimates, approval, rate limit |
| Memory exhaustion | 8K payload | Worker/streaming; decode limits; reject oversized |
| Provenance stripping | Post-sign re-encode | Sign final bytes; no transforms after signing |
| Agent overreach | MCP tools | Proposal-only writes; no unlock/cap bypass |

### 10.2 Controls

- Every route: `current_user_can()` + nonce; write routes require `upload_files`.
- Document access checks attachment ownership and document ownership.
- Uploads go through the existing validated-upload trait.
- Tool calls inherit the assistant's user and capabilities.
- Audit every operation with actor, action, model, cost, and result.

### 10.3 SVG handling

1. Sanitise with `sanitize_svg_content()`.
2. Remove `script`, event handlers, `foreignObject`, external `href`/`xlink:href`, and `url()` references.
3. Store the sanitised bytes; keep the original only if policy allows.
4. Serve with `Content-Type: image/svg+xml`, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:`, and `Content-Disposition: inline`.
5. Never render untrusted SVG in the admin DOM without the same sanitisation.

### 10.4 SSRF and references

- Reference images must be attachments or allowed http(s) URLs.
- Resolve and reject loopback/private/link-local ranges.
- Cap redirects and response size.
- Do not accept arbitrary `file://` or data URIs from clients.

### 10.5 People and deepfake policy

- Enforce `person_generation` and `prominent_people` at the site level; per-job consent overrides only downward.
- Face transforms require an identity record and consent, reusing `check_consent()`.
- Add a visible disclosure to face/deepfake exports.
- Log the policy decision on the operation.

### 10.6 Prompt retention

- Default: store `sha256(prompt)` and a short redacted summary.
- Opt-in: store the full prompt on the node.
- Never log full prompts by default.
- Honour the site's PII policy and retention schedule.

### 10.7 8K resource limits

- Reject 8K when `memory_limit` is below the computed need.
- Prefer the media worker or a streaming path; never hold two decoded 8K bitmaps in PHP.
- Enforce a maximum output bytes and a timeout.
- Bypass `big_image_size_threshold` only for approved masters.

---

## 11. Provenance and compliance

### 11.1 Layer ledger

Each layer records: `operation_id`, `source_attachment_id`, `mask_hash`, `reference_hashes[]`, `prompt_hash`, `model`, `thinking_level`, `image_size`, `parent_operation_id`, `actor_user_id`, `approved_at`, `approved_by`.

### 11.2 Export pipeline

```mermaid
sequenceDiagram
    participant UI as Canvas UI
    participant API as Canvas REST
    participant Comp as Compositor
    participant IPTC as IPTC writer
    participant Sign as C2PA signer
    participant ML as Media Library

    UI->>API: POST /export
    API->>Comp: composite layers in z-order
    Comp->>IPTC: write IPTC 2025.1 AI fields
    IPTC->>Sign: sign exact bytes
    Sign-->>API: signed bytes + manifest
    API->>ML: store attachment + metadata
    API-->>UI: attachment_id + proof view
```

Rules:

- Sign the **exact** bytes that are stored; no re-encode, optimiser, or CDN transform afterwards.
- If signing is unavailable, store unsigned bytes with IPTC and mark provenance `partial`.
- Record every layer as an ingredient.
- Write `c2pa.created` / `c2pa.edited` actions with `digitalSourceType = trainedAlgorithmicMedia`.
- Software agent = NV oOS Canvas Studio + model id.

### 11.3 Disclosure

- Visible label for face/deepfake outputs.
- Proof view always available, even when C2PA is partial.
- SynthID described as provider-applied; never claim it survives compositing.

### 11.4 Audit

- Operation log: actor, action, model, size, cost, latency, status, error code.
- Export log: document, layers, manifest id, signing status.
- Admin view: spend by user/site/document; failures by code.

---

## 12. Capability map: the 14 requested capabilities

| # | Capability | Recipe | API mechanics | Acceptance test |
|---|---|---|---|---|
| 1 | Live text editing | `svg-layering` | `task:"svg_layering"`; quote strings; name fonts; high thinking | Edit headline text/hex/font, export, text remains selectable |
| 2 | Adaptive lighting | `relight` | Mask/annotation + keep clause; match scene light | Relit region blends; untouched pixels unchanged at diff level |
| 3 | Reflection and refraction | `scene-effects` | Scene-aware prompt; layered SVG preserves effects | Reflection follows background; survives SVG export |
| 4 | Wrapping graphics | `wrap-label` | Two references (blank product + flat label); hex codes; surface physics | Label bends; text creases; no floating sticker |
| 5 | Adaptive shadows | `shadow` | Transparent background; "no cast shadow" or "soft contact shadow" | Clean alpha; shadow matches scene; no baked floor |
| 6 | Subject consistency | `consistency` | Multiple references; branch from master; high thinking | Same character/product across 5 variants; vision check passes |
| 7 | Text rendering | `text-render` | 2K native; high thinking; quote every string | All strings correct; legible at 100% |
| 8 | Translation and localisation | `localize` | Quote strings; high thinking; keep layout | Layout preserved; all strings translated; RTL preview works |
| 9 | Improved visual quality | `upscale` | `task:"upscale"`; 2K input for 8K; worker delivery | 8K sharp; no hallucinated detail; DPI reported |
| 10 | Architectural previews | `arch-preview` | Sketch/CAD + photo reference; mask the join | Wireframe blends; perspective consistent; callouts preserved |
| 11 | Design a game | `game-kit` | Style bible + multi-image + decomposition | Key art splits into sky/mid/foreground; sprite export; palette locked |
| 12 | Painted maps to 3D scenes | `map-to-3d` | Depth-ordered decomposition; depth map; restore hidden areas | Layers align; parallax has no holes; hidden areas reconstructed |
| 13 | Custom stickers | `sticker` | `background:"transparent"`; die-cut contour; margin | True alpha; clean edge; no clipped strokes |
| 14 | Sketch to render | `sketch-to-render` | Annotated sketch + prompt; keep clause | Render follows sketch; layout preserved; no added objects |

Foundational recipes: `precise-edit`, `cutout`, `decompose`, `segment`, `recolor`, `remove-object`, `outpaint`, `depth-map`.

---

## 13. Delivery plan

### Phase 0 — Foundations (2–3 PRs)

- Verify the Interactions transport with a live key (W0 in the plan).
- Add `gemini-nano-banana-3` to the allowlist and the image catalog.
- Extend `edit_gemini_image` with `image_size`, `background`, `thinking_level`, `mask_attachment_id`.
- Add mask validation/storage.
- Define `nvoos-canvas-doc/v1` and the CPT.

**Exit:** a mask edit and a 2K generation work through the tool with tests; no UI.

### Phase 1 — MVP canvas (4–5 PRs)

- `canvas-studio` mode with layer list, transform, zoom/pan, undo/redo.
- Mask brush/rectangle/lasso + preview.
- Recipes: `precise-edit`, `cutout`, `recolor`, `remove-object`.
- 1K → approve → 2K; cost meter.
- Export composite with IPTC/C2PA.

**Exit:** import → mask → edit → recolour → compare → approve → export with provenance.

### Phase 2 — Layer intelligence (6 PRs)

- `decompose_image_layers`, `vectorize_image_layers`, `upscale_image_nano_banana`.
- SVG text parsing + live text inspector.
- `localize`, `text-render`, `consistency`.
- Edit Graph UI (nodes, branches, compare, masters).
- Brand Lock.

**Exit:** decompose a flat ad, edit the headline locally, translate, branch, upscale, export with a composite manifest.

### Phase 3 — Advanced recipes (1–2 PRs, plus optional sidecars)

- `arch-preview`, `game-kit`, `map-to-3d`, `wrap-label`, `relight`, `scene-effects`, `sticker`, `sketch-to-render`.
- `segment_image_objects`, `generate_depth_map`.
- Batch/off-peak series.
- Optional SAM 2/rembg mask service; optional media-worker 8K.

**Exit:** all 14 capabilities pass their acceptance tests; batch cost reported.

### Phase 4 — Agentic canvas (1–2 PRs, folded into the final PRs)

- Canvas MCP tools and proposal/approval flow.
- Template gallery + recipe export/import.
- Analytics: time-to-approved, acceptance rate, cost per approved asset.

**Exit:** an assistant can inspect a canvas, propose a masked edit, and export after approval without bypassing gates.

---

## 14. KPIs

| Metric | Target |
|---|---|
| Time to first approved asset | <5 min for a simple cut-out/edit |
| Edit acceptance rate | >70% without re-roll |
| Re-rolls per approved asset | <1.5 |
| Cost per approved asset | <$0.20 blended |
| Provenance coverage | 100% of exports have IPTC + a manifest attempt |
| Accessibility | WCAG 2.2 AA; zero critical axe violations |
| Performance | p95 pan/zoom <16 ms at 2K; <50 ms at 4K proxy |
| Mask validity | 100% rejected before the API call when invalid |
| Brand compliance | 100% of text layers pass contrast or have a recorded override |

---

## 15. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Interactions REST shape changes | Medium | High | Versioned client, `Api-Revision`, fixtures, `generateContent` fallback |
| Model limitations (text at 1K, drift, partial following) | High | Medium | 2K for text, high thinking, keep clauses, human approval, warnings |
| SVG XSS | Medium | High | Existing sanitiser, `nosniff`, sandbox CSP, no external refs |
| 8K memory/time on PHP | High | High | Worker/streaming, memory checks, master-only policy |
| C2PA/SynthID stripped | High | Medium | Sign final bytes, record ingredients, visible disclosure |
| Cost runaway | Medium | High | Resolution ladder, estimates, caps, batch |
| Font licensing | Medium | Medium | Brand font allowlist; visual-match labels |
| People/deepfake compliance | Medium | High | Site policy, consent, disclosure, audit |
| Media Studio becomes too large | Medium | Medium | Lazy-load the mode; keep schema/tools separable; extract to addon B |
| Decomposition layer 0 shifts untouched pixels | High | Medium | Byte-exact mode blends only inside a dilated mask |
| Upscale 8K from 1K fails | High | Low | Pre-flight validation; auto-route 1K→2K→8K |

---

## 16. Open questions

1. **Storage:** CPT + meta vs a custom table for large graphs; what is the practical JSON size limit on Cloudways?
2. **C2PA signing:** where does the signer live, and which certificate/trust list will production use?
3. **Collaboration:** Yjs vs server-side locks for Phase 4; is multi-user editing needed in v1?
4. **Penpot:** is there real demand for an enterprise design-surface integration?
5. **Frappe:** should a separate multi-tenant SaaS edition reuse the schema/tools, or is it a distraction?
6. **Mask service:** is SAM 2/rembg worth the Python/ONNX runtime, or is the model-draft silhouette sufficient?
7. **8K delivery:** media worker vs GCS URI vs streaming; which is supportable on typical hosts?
8. **Batch:** which operations qualify for the Batch API, and how is the result reconciled with the graph?

---

## 17. Out of scope

- Real-time multi-user collaboration in v1.
- A full vector illustration editor.
- Desktop-app parity.
- Replacing the media worker or ComfyUI.
- Frappe/Penpot on the critical path.
- Native mobile apps.

---

## 18. References

- Gemini API, *Nano Banana image generation*: <https://ai.google.dev/gemini-api/docs/image-generation>
- Gemini API, *Gemini Nano Banana 3*: <https://ai.google.dev/gemini-api/docs/models/gemini-nano-banana-3>
- Google, *Nano Banana 3 launch* (2026-12-08): <https://blog.google/innovation-and-ai/models-and-research/gemini-models/nano-banana-3/>
- Google Cloud, *Introducing Nano Banana 3*: <https://cloud.google.com/blog/products/ai-machine-learning/announcing-nano-banana-3>
- Google Cloud, *Developer's guide*: <https://cloud.google.com/blog/topics/developers-practitioners/devs-guide-to-nano-banana-3>
- Google Cloud, *Prompting guide*: <https://cloud.google.com/blog/products/ai-machine-learning/ultimate-prompting-guide-for-nano-banana>
- C2PA 2.4: <https://spec.c2pa.org/specifications/specifications/2.4/specs/C2PA_Specification.html>
- EU AI Act Article 50: <https://artificialintelligenceact.eu/article/50/>
- EU transparency guidelines: <https://digital-strategy.ec.europa.eu/en/policies/guidelines-ai-transparency-obligations>
- EU Code of Practice on AI-generated content: <https://digital-strategy.ec.europa.eu/en/policies/code-practice-ai-generated-content>
- Canva Magic Layers: <https://www.canva.com/magic-layers/>
- Penpot MCP: <https://penpot.app/ai/mcp-server>
- Frappe Framework: <https://frappe.io/framework>
- WordPress `big_image_size_threshold`: <https://developer.wordpress.org/reference/hooks/big_image_size_threshold/>
