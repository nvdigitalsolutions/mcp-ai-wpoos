# Implementation plan — Proposal 193 Canvas Studio

> **Status:** Phases 0–3 implemented (2026-12-09) · W0 live-key verification and Phase 4 collaboration remaining
> **Companion:** [`193-canvas-studio-proposal.md`](../proposals/193-canvas-studio-proposal.md)
> **Research:** [`193-canvas-studio-research.md`](../proposals/193-canvas-studio-research.md)
> **Host surface:** `addons/media-studio` (new `canvas-studio` mode)
> **Licensing prerequisite:** resolved — `addons/canvas-toolkit` now uses Excalidraw 0.18.1 (MIT); tldraw is gone from the shipped tree (see §16).

---

## 0. Objective and non-goals

**Objective:** ship a layer-based, mask-first, provenance-native AI image canvas that uses Nano Banana 3 for precision edits, layer decomposition, editable layered SVG, segmentation, and upscaling, and that an NV oOS assistant can operate through typed tools with human approval.

**Non-goals for v1:**

- Real-time multi-user collaboration (Phase 4; evaluate Yjs vs server locks).
- A full vector illustration editor (Penpot/Graphite territory).
- Desktop-app parity (Krita/Photoshop).
- Replacing the media worker, ComfyUI, or a local GPU pipeline.
- Frappe or Penpot on the critical path. Both are evaluated options, not v1 dependencies.

---

### 0.1 What landed (2026-12-09)

- Model surface: `gemini-nano-banana-3` in both allowlists, the admin selector, and `media-model-catalog.json` v1.2.0, with a drift test.
- Transport: `WP_MCP_AI_Gemini_Client::interaction_create()` with `Api-Revision`, ordered `steps[]` parsing, usage/grounding capture, typed errors, and an opt-in flag.
- Edit tool: `image_size`, `background`, `thinking_level`, `mask_attachment_id`, `reference_attachment_ids`, `previous_interaction_id`; hard-mask validation and the 2K cap.
- Five tools: `decompose_image_layers`, `vectorize_image_layers`, `upscale_image_nano_banana`, `segment_image_objects`, `generate_depth_map`.
- Canvas Studio (media-studio v0.8.0): CPT/document schema, canvas REST, Konva stage with zoom/pan and undo/redo, inspector, rectangle/brush/lasso masks, edit graph (masters/compare/branch), Brand Lock + WCAG audit, reference slots, 23 recipes, async queue with polling, cost meter, proof view, and composite export with IPTC + a C2PA signing attempt.
- Server recipe mirror and five agent tools (`canvas_get_state`, `canvas_apply_recipe`, `canvas_create_mask`, `canvas_decompose`, `canvas_export`).
- Validation: `typecheck`, 55 Vitest tests, `lint:a11y`, `npm run build` (≈835 KB gzip, under the 900 KB limit), `php -l`, and PHPCS. The Canvas feature suites pass under PHPUnit 11.5.56 (**60 tests / 555 assertions, 6 GD-dependent skips**) after restoring dev dependencies from `composer.lock` and applying `patches/phpunit11-allow-wordpress-test-naming.patch`.

Still open: live-key W0 verification, SVG `<text>` round-tripping into editable local text layers, sidecar SAM/BiRefNet segmentation, and real-time collaboration.

---

## 1. Workstreams

| ID | Workstream | Outcome | Depends on |
|---|---|---|---|
| W0 | Transport spike | Verified `wp_remote_post` compatibility, response parsing, error mapping, and `generateContent` fallback | — |
| W1 | Model + tools | Nano Banana 3 selectable; mask/size/background/thinking supported | W0 |
| W2 | Document + REST | `nvoos-canvas-doc/v1`, canvas routes, autosave | W1 |
| W3 | Canvas UI | Layer panel, transform, zoom/pan, history | W2 |
| W4 | Mask pipeline | Brush/rect/lasso, validation, auto-mask | W2 |
| W5 | Recipes | 8 foundational + 14 requested recipes | W1, W3, W4 |
| W6 | Provenance + Brand Lock | Layer Ledger, Proof view, tokens/contrast | W2 |
| W7 | Layer intelligence | Decompose, SVG/live text, upscale, segment, depth | W1, W2 |
| W8 | Agent surface | Canvas MCP tools + approval flow | W3, W5 |

---

## 2. W0 — Transport spike (timebox: 1–2 days)

The REST shape is now documented (research dossier §2). W0 is **not** a discovery exercise; it verifies WordPress-specific behaviour with a live key.

**Questions to answer:**

1. Does `wp_remote_post()` reach `https://generativelanguage.googleapis.com/v1beta/interactions` with `x-goog-api-key`, `Content-Type: application/json`, and `Api-Revision: 2026-05-20`?
2. Does the key's endpoint match AI Studio (`generativelanguage.googleapis.com`) or an enterprise/Vertex path? Document the base URL per environment.
3. Does iterating `steps[] → model_output → content[]` decode correctly through `wp_remote_retrieve_body()` for: single image, 4-layer decomposition, SVG + preview, and 8K upscale?
4. What are the exact upstream error bodies for: mask dimension mismatch, transparent base, JPEG mask, text in upscale, `aspect_ratio` in upscale, 8K from 1K, and expired `previous_interaction_id`?
5. Does `generateContent` accept `generationConfig.imageConfig.imageSize`, `imageConfig.task`, and `background`? If yes, the fallback covers more operations; if no, the fallback is edit/generate only.
6. What is the practical PHP memory ceiling for a 4K and an 8K base64 body on the target host?

**Fixtures to capture (secrets redacted):**

| Fixture | Shape |
|---|---|
| `generate-1k.json` | Text → image |
| `edit-mask-2k.json` | Base + mask + text |
| `decompose-4-layers.json` | 4 image blocks, layer 0 opaque, 1–3 RGBA |
| `segment-2-objects.json` | 2 transparent cut-outs |
| `svg-layering.json` | `image/svg+xml` + PNG preview |
| `upscale-8k.json` | 8K image block + usage |
| `error-invalid-mask.json` | `400 INVALID_ARGUMENT` |
| `error-upscale-text.json` | `400 INVALID_ARGUMENT` |

**Deliverable:** `docs/project/plans/193-canvas-studio-api-spike.md` with raw request/response samples (secrets redacted) and a decision: `interactions`, `generateContent`, or `dual`.

**Exit:** the team knows which transport to implement and has a fixture for each operation type.

---

## 3. W1 — Model and tool foundation

### 3.1 Core changes

| File | Change |
|---|---|
| `includes/tools/class-wp-mcp-ai-tool-edit-gemini-image.php` | Add `image_size`, `background`, `thinking_level`, `mask_attachment_id`, `reference_attachment_ids`, `previous_interaction_id` to `get_parameters_schema()`; add `gemini-nano-banana-3` to `get_tool_rules()['model_requirements']['models']`; validate/normalise the new args; add `model`/`image_size`/cost to the result envelope. |
| `includes/tools/class-wp-mcp-ai-tool-generate-gemini-image.php` | Add `gemini-nano-banana-3` to the **same** `model_requirements['models']` allowlist (L846). Keep `gemini-nano-banana-2.1` as `DEFAULT_MODEL` until the site opts in. |
| `includes/class-wp-mcp-ai-gemini-client.php` | Add `interaction_create()`; build per-operation payloads; normalise `steps[]`; add timeouts; map errors. Keep the 2.1 defaults at L331/L571 unless the site opts in. |
| `includes/data/media-model-catalog.json` | Add a `gemini-nano-banana-3` image entry. The catalog's required keys are video-centric, so provide `modes`, `aspect_ratios` (14), `resolutions` (`1K`–`8K`), `max_reference_images` (14), `audio: "none"`, `tier`, and a non-empty `styles`; add Gemini-specific `image_sizes`, `thinking_levels`, `tasks`, `backgrounds`. Update `version` and `updated_at`. |
| `includes/admin/sections/class-wp-mcp-ai-section-providers.php` | Add `gemini-nano-banana-3` to the `gemini_image_model` select (L777) and update the description. The default in `class-wp-mcp-ai-admin-settings-base.php` (L610) stays 2.1 unless the site opts in. |
| `includes/tools/class-wp-mcp-ai-tool-graphic-editor-plus.php` | Its `model` argument is free-text, so it already accepts 3; update the description/default only if we want it to advertise Nano Banana 3. |
| `tests/test-media-model-catalog.php` | Add a drift test for the Gemini image allowlists; today the drift test only reflects `VIDEO_MODELS`. |
| `docs/reference/tools/tool-reference.md` | Update the `generate_gemini_image` and `edit_gemini_image` entries and any model table that lists the allowlist. |
| `includes/tools-init.php` / registry | Register new tool classes only when their classes exist. |

**Out of scope:** `includes/data/model-catalog.json` is the **text/chat** provider catalog and does not need a Nano Banana 3 entry; no video-model constants or video catalog entries change in this proposal.

The catalog loader forwards unrecognised capability fields untouched, but if the published `media-model-catalog-1.json` schema is strict, extend it in the same PR as the new entry.

### 3.2 Schema additions (edit tool)

| Arg | Type | Enum/limits |
|---|---|---|
| `image_size` | string | `1K` `2K` `4K` `8K` |
| `background` | string | `auto` `transparent` `opaque` |
| `thinking_level` | string | `minimal` `medium` `high` |
| `mask_attachment_id` | integer | Must be a PNG attachment the user can read |
| `previous_interaction_id` | string | Optional; only when the transport is `interactions` |

**Do not** add `task` to the edit tool. Upscale and SVG layering get their own tools because their input rules and output shapes differ.

### 3.3 New tools (contracts fixed now, shipped in W7)

| Tool | Args | Return |
|---|---|---|
| `decompose_image_layers` | `attachment_id`, `layers[]`, `thinking_level`, `image_size` | `layers[]` (attachment id/url/name), `background_id`, `interaction_id`, `usage`, `cost` |
| `vectorize_image_layers` | `attachment_id`, `instructions`, `aspect_ratio`, `image_size` | `svg_attachment_id`, `preview_attachment_id`, `sanitized`, `warnings` |
| `upscale_image_nano_banana` | `attachment_id`, `target` (`2K|4K|8K`), `delivery` (`inline|media_worker|gcs`) | `attachment_id`, `width`, `height`, `effective_dpi`, `bytes`, `billed_tier` |
| `segment_image_objects` | `attachment_id`, `objects[]`, `placement` (`canvas|centered`), `image_size` | `objects[]`, `usage`, `cost` |
| `generate_depth_map` | `attachment_id`, `kind` (`depth|normals|instances`), `image_size` | `map_attachment_id`, `kind`, `usage`, `cost` |

**Rules:** canonical envelope (success array or `WP_Error`), two-gate sanitisation, capability flags (`write`, `external-api`, `consumes-tokens`, `long-running`), model requirements, rate limits. Add each to the readiness manifest, coverage manifest, `docs/reference/tools/tool-reference.md`, and `includes/toolkit-metadata-mapping.php` **in the same PR**.

### 3.4 Tests

- `tests/test-edit-gemini-image-nano-banana-3.php`: schema args, model allowlist, payload mapping, mask validation, error passthrough.
- `tests/test-decompose-image-layers.php`: multi-block mapping, alignment rejection, high-thinking retry, layer-count mismatch.
- `tests/test-vectorize-image-layers.php`: SVG sanitisation, external href stripping, MIME handling, single-turn enforcement.
- `tests/test-canvas-nano-banana-tools.php`: image-only validation, `aspect_ratio` stripping, 8K source rule, billing tier, and the slug/class separation from the Pro Sharp `upscale_image_ai`.
- `tests/test-segment-image-objects.php`: multi-object order, transparent PNG, alpha threshold.
- `tests/test-generate-depth-map.php`: kind validation, PNG output, prompt template.

**Exit:** tool-level tests green; no UI required.

---

## 4. W2 — Document and REST

### 4.1 Document storage

- Register a private `nvoos_canvas` custom post (not public, not in REST by default) with `_nvoos_canvas_doc` meta.
- Store the JSON document (schema `nvoos-canvas-doc/v1`) compressed if >100 KB.
- Enable revisions; autosave via `wp_update_post`; cap revisions per document.
- Store masks/layers as attachments; the document holds ids/hashes only.
- Add `If-Match`/`updated_at` conflict detection.

**Why a CPT:** capabilities, revisions, autosave, multisite, and a familiar admin model. Revisit a custom table only if document size or query patterns demand it.

### 4.2 REST routes (extend `nvoos-media-studio/v1`)

Create `addons/media-studio/includes/rest/class-nvoos-media-studio-canvas-rest.php` and require it from the plugin bootstrap.

| Route | Method | Permission | Notes |
|---|---|---|---|
| `/canvas/documents` | POST/GET | `upload_files` / `edit_posts` | Create/list |
| `/canvas/documents/<id>` | GET/PATCH/DELETE | `edit_posts` / `upload_files` | Load/save/delete; `If-Match` |
| `/canvas/documents/<id>/assets` | POST | `upload_files` | Register attachment as layer/mask/reference |
| `/canvas/documents/<id>/ops` | POST | `upload_files` | Validate, estimate, enqueue; returns `op_id` |
| `/canvas/documents/<id>/ops/<op>` | GET | `edit_posts` | Poll status/result |
| `/canvas/documents/<id>/export` | POST | `upload_files` | Composite + provenance + Media Library |
| `/canvas/documents/<id>/provenance` | GET | `edit_posts` | Proof view |
| `/canvas/masks` | POST | `upload_files` | Validate/store a mask |
| `/canvas/svg/<attachment>` | GET | `edit_posts` | Sanitised SVG, `nosniff`, sandbox CSP |
| `/canvas/brand` | GET | `edit_posts` | Design System palette/fonts (graceful degradation) |
| `/canvas/recipes` | GET | `edit_posts` | Server-side recipe mirror |

**Validation:**

- `attachment_id` must be an image the user can read.
- Mask: PNG, exact EXIF-oriented dimensions, 512 px–2K patch budget, ≤8:1, opaque base, ≥1 white pixel.
- Document JSON: schema validation; layer count/size caps; no external URLs in layer `src`.
- Every write checks `current_user_can( 'upload_files' )` and a nonce.

### 4.3 Tests

- `addons/media-studio/tests/test-canvas-rest.php`: permissions, create/save/load, conflict detection, invalid mask rejection, SVG route headers.
- `addons/media-studio/tests/test-canvas-document.php`: schema validation, layer limits, attachment ownership.

**Exit:** a document can be created, saved, reloaded, and exported via REST with no UI.

---

## 5. W3 — Canvas UI

### 5.1 New mode

- `addons/media-studio/src/App.tsx`: add `'canvas-studio'` to `MediaMode` and `ALLOWED_MODES`; lazy-load the component like `FashionStudio`.
- `addons/media-studio/includes/shortcode/class-nvoos-media-studio-shortcode.php`: accept `mode="canvas-studio"` and pass `document_id`/`src`.
- `addons/media-studio/includes/block/class-nvoos-media-studio-block.php`: add the mode to the block attribute enum.
- `addons/media-studio/src/styles/canvas-studio.css`: layout and tokens.

### 5.2 Components

```text
src/canvas/
├── CanvasStudio.tsx          ← shell, mode toolbar, status bar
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

### 5.3 Interaction rules

- Selection is a layer id; multi-select is a set (move/align only in v1).
- Drag/scale/rotate update the document on pointer-up; coalesce into one history entry.
- Mask mode disables transform handles; brush size `[`/`]`; `X` toggles erase; `I` inverts.
- `Z` fit, `1` 100%, `Space` pan, `Cmd/Ctrl+Z` undo, `Shift+Cmd/Ctrl+Z` redo.
- `C` compare with master; `B` branch.
- Every operation shows an estimate; approving a draft unlocks 2K.
- Autosave 2 s after the last change; explicit Save with a status indicator.

### 5.4 Accessibility

- Layer panel is a real `<ul>` with buttons; `aria-selected`, `aria-expanded` for groups.
- Canvas has an accessible name and a text summary of the selected layer.
- `aria-live="polite"` for operation status.
- Focus ring on all controls; target size ≥24 px; reduced-motion support.
- Contrast checker for text layers (W6).

### 5.5 Tests

- `src/canvas/__tests__/document.test.ts`: reducer, reorder, transform, undo/redo.
- `src/canvas/__tests__/recipes.test.ts`: keep clause, one-change rule, cost hints.
- `src/canvas/__tests__/mask.test.ts`: EXIF-aware dimensions, invert, polarity.
- `src/__tests__/canvas-studio.test.tsx`: mode renders, layer add/remove, a11y roles.
- `npm run typecheck`, `npm run test`, `npm run lint:a11y`.

**Exit:** import → layer → move/scale → undo/redo → export a composite.

---

## 6. W4 — Mask pipeline

1. `MaskEditor` draws on a dedicated canvas at base resolution **after EXIF transposition**.
2. Export a black/white PNG; `invert` swaps colours.
3. `POST /canvas/masks` validates MIME, dimensions, opacity, size, aspect, and white-pixel count; stores it.
4. `ops` accepts `mask_attachment_id`; the server re-validates before the model call.
5. Auto-mask:
   - `draft-silhouette`: 1K minimal-thinking prompt → threshold.
   - `local-segmentation` (optional): SAM 2/rembg/BiRefNet sidecar; tap-to-isolate.
   - `from-cutout`: use the `remove_background` output.
   - `from-segmentation`: use `segment_image_objects` output.
6. Soft-mask: export the annotated composite as a reference image; prompt with the annotation.

**Validation matrix:**

| Check | Reject code |
|---|---|
| Not PNG | `nvoos_canvas_invalid_mask` |
| Dimensions ≠ base (EXIF-oriented) | `nvoos_canvas_invalid_mask` |
| Base <512 px or beyond 2K patch budget | `nvoos_canvas_base_too_large` |
| Base aspect >8:1 | `nvoos_canvas_base_too_large` |
| Base has transparency | `nvoos_canvas_invalid_mask` |
| Zero white pixels | `nvoos_canvas_invalid_mask` |

**Tests:** dimension mismatch, transparent base, lossy PNG, invert round-trip, max-size rejection, EXIF-rotated JPEG.

**Exit:** a mask edit reaches Nano Banana 3 with a valid mask and passes every check.

---

## 7. W5 — Recipes

Create `src/canvas/recipes.ts` with a typed schema and a server-side mirror in `includes/canvas/class-nvoos-media-studio-canvas-recipes.php` so the assistant and the UI share definitions.

### 7.1 Foundational recipes

| Recipe | Prompt skeleton | Defaults |
|---|---|---|
| `precise-edit` | `{{change}} Keep {{keep}}. Change nothing else.` | `1K`, `medium` |
| `cutout` | `Extract {{subject}} onto a transparent background, crisp edges, {{shadow}}.` | transparent, `1K` |
| `decompose` | `Decompose into {{n}} full-canvas registered layers: {{layers}}. Keep exact positions and size. Restore hidden parts.` | `high`, `2K` |
| `segment` | `Extract {{n}} separate full-canvas transparent cut-outs, one per object in order: {{objects}}.` | transparent, `2K`, `high` |
| `recolor` | `Recolor {{target}} to {{hex}}. Keep everything else identical.` | `1K` |
| `remove-object` | `Remove {{object}} and reconstruct the background. Keep everything else identical.` | `1K`, mask required |
| `outpaint` | `Extend the scene to {{aspect}}. Keep the existing content identical.` | `2K` |
| `depth-map` | `Produce a {{kind}} map …` | `2K`, `high` |

### 7.2 The 14 requested capabilities

Implement each as a recipe with the prompt rules from Proposal §12:

`svg-layering`, `relight`, `scene-effects`, `wrap-label`, `shadow`, `consistency`, `text-render`, `localize`, `upscale`, `arch-preview`, `game-kit`, `map-to-3d`, `sticker`, `sketch-to-render`.

**Prompt rules enforced by the builder:**

- Always append a keep clause.
- Quote strings for text/packaging.
- Name standard/web fonts; label proprietary fonts as visual matches.
- Use high thinking for layers, dense text, curved packaging, segmentation.
- Upscale is a separate, final operation.
- One change per operation (split multi-change prompts into two recipes).
- Never combine `task:"upscale"` with text input or `aspect_ratio`.

**Tests:** snapshot each prompt; assert the keep clause; assert one-change; assert masks are present when required; assert upscale strips text/ratio.

**Exit:** recipes are selectable, parameterised, cost-estimated, and produce valid operation nodes.

---

## 8. W6 — Provenance and Brand Lock

### 8.1 Layer Ledger

- Extend `NV_oOS_Media_Studio_Provenance` with `build_canvas_manifest( $document, $ledger )` and `record_canvas_export()`.
- Ingredients: every layer attachment, mask hash, reference hash, source attachment.
- Actions: `c2pa.created` for generated layers, `c2pa.edited` for edits.
- Write IPTC 2025.1 XMP **before** signing; sign the exact export bytes via `c2pa_sign_url`.
- Store the manifest + proof view on the document; expose `GET /canvas/documents/<id>/provenance`.
- Visible disclosure for face/deepfake outputs; keep the consent gate.
- If signing fails, export with IPTC and `provenance_status = partial`.

**Important:** any re-encode after signing invalidates the credential. The export pipeline must sign the exact bytes it saves.

### 8.2 Brand Lock

- Read tokens from `nvoos_nds_settings` and the brand kit from `nvoos_nds_brand` through `NV_oOS_Canvas_Brand_Adapter`, which degrades gracefully.
- Colour picker defaults to brand tokens; off-brand values require a reason recorded on the operation.
- Text layers run `NV_oOS_Design_System_Contrast_Auditor`; block export on failure unless overridden.
- Font picker defaults to brand fonts; label proprietary fonts.
- Lock the logo layer; AI edits require an explicit unlock.

**Tests:** contrast pass/fail, off-brand reason recorded, graceful degradation without the Design System plugin.

**Exit:** every export has a manifest attempt; every text layer is contrast-checked.

---

## 9. W7 — Layer intelligence

### 9.1 Decompose

- `decompose_image_layers` sends a named-layer prompt, `thinking_level:"high"`, `mime_type:"image/png"`, and **omits** `background`.
- Map each image block in `steps[]` order to layer 0..N; reject dimension mismatches.
- Place layers at `(0,0)` with the canvas dimensions; preserve order.
- On a wrong count/order, retry once at high thinking, then return `nvoos_canvas_layer_count_mismatch`.
- Use a ≥300 s timeout and an async job.

### 9.2 SVG layering + live text

- `vectorize_image_layers` requests `task:"svg_layering"` **single-turn**, with no tools and a ≥300 s timeout.
- Sanitise with `sanitize_svg_content()`; reject on failure (`nvoos_canvas_svg_unsafe`).
- Store the SVG + preview; parse `<text>`/`<tspan>` into editable text layers.
- Local edits update text content/attributes; layout-changing edits trigger a re-render.
- Serve SVGs with `nosniff` + sandbox CSP; never allow external references.

### 9.3 Upscale

- `upscale_image_nano_banana` validates: image-only, no `aspect_ratio`, sides 16–16,384 px, area ≤8192², and the 8K-needs-2K rule.
- If source < 2K and target is 8K, route 1K→2K→8K automatically and report both billings.
- Route 8K through the media worker or streaming path; enforce PHP memory/time.
- Return width/height/effective DPI/bytes/billed tier; warn when DPI <150 for print.

### 9.4 Segmentation and depth

- `segment_image_objects` sends `background:"transparent"` and one object per requested cut-out.
- For crowded scenes, send the clean original + annotated copy; extract from the clean image.
- Treat `alpha <16` as empty when computing bounds.
- `generate_depth_map` requests PNG output with `thinking_level:"high"` and the documented gradient/channel prompt.

**Tests:** multi-block mapping, alignment rejection, SVG sanitisation, 8K routing, DPI calculation, alpha bounds, depth kind.

**Exit:** decompose → edit a text layer → upscale → export works end-to-end.

---

## 10. W8 — Agent surface

Add mode-scoped tools (Pro or a dedicated `canvas` toolkit):

| Tool | Purpose |
|---|---|
| `canvas_get_state` | Read the document, layers, graph, and provenance summary |
| `canvas_apply_recipe` | Propose/execute a recipe on a layer or selection |
| `canvas_create_mask` | Create a mask from a rectangle/lasso/silhouette |
| `canvas_decompose` | Decompose the current composite into layers |
| `canvas_export` | Composite + provenance + Media Library |

**Rules:**

- The assistant proposes branches; humans approve masters.
- No tool may unlock a locked layer or bypass the cost gate.
- Every tool records the acting user and operation id.
- Read tools are safe; write tools require `upload_files` and a nonce.

**Tests:** proposal does not mutate the master; approval promotes; locked layer rejected; cost gate enforced.

**Landed (v0.8.0):** `canvas_get_state`, `canvas_apply_recipe` (proposal-first; `execute=true` applies), `canvas_create_mask`, `canvas_decompose`, and `canvas_export` are registered from the Media Studio addon through `wp_mcp_ai_register_tools`. Write tools require `upload_files`; locked layers are rejected; no tool bypasses the underlying model or cost gates.

**Exit:** an assistant can inspect a canvas, propose a masked edit, and export after approval.

---

## 11. PR sequence

| PR | Scope | Files | Gates / acceptance |
|---|---|---|---|
| 1 | W0 spike doc + fixtures | `docs/project/plans/193-canvas-studio-api-spike.md` | Review; fixture per operation |
| 2 | Nano Banana 3 model + `edit_gemini_image` args | core tool, client, catalog, tests | PHPUnit, PHPCS; 1K/2K edit passes |
| 3 | Mask validation + storage | core tool, REST, tests | PHPUnit; invalid masks rejected pre-call |
| 4 | `decompose_image_layers` | core tool, registry, docs, tests | PHPUnit, readiness/coverage; 3–6 layers map in order |
| 5 | `vectorize_image_layers` | core tool, SVG sanitiser, docs, tests | PHPUnit, security review; SVG sanitised + served safely |
| 6 | `upscale_image_nano_banana` | core tool, media-worker route, docs, tests | PHPUnit; 8K rule + billing tier; no collision with Pro `upscale_image_ai` |
| 7 | Canvas document + REST | media-studio PHP, tests | PHPUnit; create/save/reload/export via REST |
| 8 | Canvas shell + layer panel + stage | media-studio TS, CSS, tests | typecheck, vitest, a11y |
| 9 | Mask editor | media-studio TS, tests | typecheck, vitest; EXIF round-trip |
| 10 | Recipes + cost meter | media-studio TS/PHP, tests | vitest, PHPUnit; keep clause + one-change |
| 11 | Provenance + Proof view | media-studio PHP/TS, tests | PHPUnit, vitest; sign exact bytes |
| 12 | Brand Lock | media-studio + design-system adapter, tests | PHPUnit, vitest; contrast + override |
| 13 | Decompose + SVG + upscale UI | media-studio TS, tests | typecheck, vitest; end-to-end |
| 14 | `segment_image_objects` + `generate_depth_map` + agent tools | core/Pro tools, tests, docs | PHPUnit, readiness; alpha bounds |
| 15 | Docs + version bumps | README, CHANGELOG, tool reference, manifests | Full gates |

**Keep PRs under ~600 changed lines where possible.** The canvas UI and the model/tool work are disjoint; run them in parallel once W0 lands. PR numbers are an ordering suggestion, not a strict phase mapping: PRs 4–6 land the model-side contracts early so the Phase 2 UI can consume them, and PR 14 may split into 14a/14b if the diff exceeds ~600 lines.

---

## 12. Test matrix

| Layer | Tool | What it proves |
|---|---|---|
| PHP unit | PHPUnit | Schema, validation, mask rules, SVG sanitisation, provenance, permissions |
| React unit | Vitest + Testing Library | Document reducer, recipes, mask export, mode dispatch, a11y roles |
| Types | `tsc --noEmit` | Contract drift between TS and the REST envelope |
| Lint | PHPCS + ESLint (incl. jsx-a11y) | House style and accessibility |
| Build | `npm run build` | Bundle integrity and version bump |
| Manual | Live API key | Interactions/`generateContent`, 8K, SVG, mask edge cases |
| Security | Manual + CI gates | SVG XSS, SSRF, nonce/capability, prompt hash retention |
| Visual | Pixel diff | Unmasked pixels unchanged; layer alignment |

**Commands:**

```bash
cd addons/media-studio
npm ci
npm run typecheck
npm run test
npm run lint:a11y
npm run build

cd ../..
vendor/bin/phpunit --no-coverage addons/media-studio/tests/test-canvas-rest.php
vendor/bin/phpunit --no-coverage addons/media-studio/tests/test-canvas-document.php
vendor/bin/phpunit --no-coverage addons/media-studio/tests/test-canvas-recipes.php
vendor/bin/phpunit --no-coverage addons/media-studio/tests/test-canvas-jobs.php
vendor/bin/phpunit --no-coverage addons/media-studio/tests/test-canvas-brand.php
vendor/bin/phpunit --no-coverage addons/media-studio/tests/test-canvas-provenance.php
vendor/bin/phpunit --no-coverage addons/media-studio/tests/test-canvas-tools.php
composer run lint
```

PHPUnit 11 in this repo requires the `patches/phpunit11-allow-wordpress-test-naming.patch` applied to `TestSuiteLoader`; without it, hyphenated WordPress test filenames are silently skipped. `composer install` applies it when the allowed `cweagans/composer-patches` plugin is enabled. If `vendor/bin/phpunit --version` fails with `PHPUnit\TextUI\Application` not found, the local vendor tree is incomplete: run `composer install --no-scripts` (without `--no-plugins`) and then `composer reinstall phpunit/phpunit --no-scripts` to apply the patch. `php bin/phpunit-local-suite.php` is the Windows bind-mount workaround when `find` is available.

---

## 13. Feature flags and rollout

| Flag | Default | Purpose |
|---|---|---|
| `nvoos_media_studio_canvas_enabled` | `true` | Hide the mode, CPT, REST routes, and agent tools without removing the addon |
| `nvoos_canvas_async_enabled` | `true` | Enqueue long operations instead of running them inline |
| `wp_mcp_ai_gemini_interactions_enabled` | `false` until W0 verifies | Use the Interactions API |

The recipe catalogue is always available once the mode is enabled (the
`nvoos_media_studio_canvas_recipes` gate is not implemented); 4K/8K sizes are
exposed directly because the tools validate them server-side.

**Rollout:** internal site → one design partner → general availability. Monitor cost per document, error rate, and mask rejection rate.

---

## 14. Version bump checklist

When the media-studio bundle changes, bump **all four** in the same commit (per the addon README):

1. `Version:` header in `addons/media-studio/nvoos-media-studio.php`
2. `define( 'NVOOS_MEDIA_STUDIO_VERSION', '…' );`
3. `"version"` in `addons/media-studio/package.json`
4. The root `"version"` in `addons/media-studio/package-lock.json` (top level **and** `packages[""]`)

Also update:

- `addons/media-studio/README.md` (modes, REST routes, changelog).
- `addons/media-studio/THIRD_PARTY_NOTICES.md` and the root `CREDITS.md` if a dependency is added.
- The readiness manifest, coverage manifest, `docs/reference/tools/tool-reference.md`, and `includes/toolkit-metadata-mapping.php` for any new tool.
- Proposal 193 status and the implementation plan.

---

## 15. Definition of done (v1)

- [ ] Nano Banana 3 is selectable and a 1K/2K edit works through the tool (W0 live-key verification outstanding).
- [x] Mask edits validate EXIF-aware dimensions/MIME/polarity/opacity and reject invalid input before the API call.
- [x] A user can import, layer, move/scale, mask, edit, recolour, compare, approve, and export.
- [ ] Decompose and SVG layering work end-to-end; text layers are editable (decompose/SVG tools and UI landed; SVG `<text>` extraction into local text layers is outstanding).
- [x] Upscale 4K works; 8K is routed safely, requires a 2K input, and reports DPI/billed tier.
- [x] Every export has IPTC + a C2PA manifest attempt + a Proof view.
- [x] Brand Lock enforces tokens and contrast, with a recorded override path.
- [x] The assistant can inspect/propose/export through canvas tools without bypassing approval.
- [x] `npm run typecheck`, `npm run test`, `npm run lint:a11y`, `npm run build`, PHPUnit, and PHPCS pass.
- [x] Docs, manifests, and version numbers are updated.

---

## 16. Follow-up (resolved): tldraw production-license exposure

`addons/canvas-toolkit` now uses **Excalidraw 0.18.1 (MIT)** instead of `tldraw@5`; see `canvas-toolkit@0.3.0`. The whiteboard persists scenes to `localStorage` via `serializeAsJSON()`, supports theme pass-through and reset, and ships Excalidraw's font directories (excluding the 13 MB Xiaolai CJK font). `typecheck`, Vitest, `lint:a11y`, the production build and `npm audit --omit=dev` all pass.

A repo-wide search on `alpha-working` finds no `tldraw` in any `package.json`, lockfile, or source file; only historical `CHANGELOG.md` lines and the two intentional "Excalidraw replaced tldraw" notes remain. `tldraw` still exists in two **registered worktrees on older branches** (`.wt-171`, `.wt-addons-cleanup`); those are separate checkouts and must not be merged back without a commercial licence.

If a future surface wants tldraw, buy a commercial license and update `THIRD_PARTY_NOTICES.md` + `CREDITS.md` first. Do not ship a production build that includes tldraw without a license.

---

## 17. Open follow-ups from W0

The spike must close these before W1 ships:

1. Enterprise/Vertex base URL vs AI Studio base URL.
2. Whether `generateContent` supports `imageConfig.imageSize`, `imageConfig.task`, and `background`.
3. The exact upstream error body for an expired `previous_interaction_id`.
4. The practical PHP memory ceiling for 4K/8K base64 bodies on the target host.
5. Whether the Batch API accepts the same image payloads and how results are polled.
