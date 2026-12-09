# Proposal 193 — Canvas Studio research dossier

> **Status:** Research complete (primary sources fetched 2026-12-09)
> **Companion:** [`193-canvas-studio-proposal.md`](193-canvas-studio-proposal.md)
> **Purpose:** hold the verified API contracts, capability tables, standards, competitive scan, and dependency evaluation that the proposal cites. Values here are transcribed from Google's Gemini API documentation and the named specifications; re-verify before quoting in release notes.

---

## 1. Scope and method

Three research tracks:

1. **Model and API** — what `gemini-nano-banana-3` can do, through which REST contract, with which hard limits and prices.
2. **Industry practice** — editor UX, layer/mask workflows, provenance, and the competitive position of Canva, Adobe, Figma, Penpot, and WordPress image plugins.
3. **Build options** — whether to embed or build on Excalidraw, Konva/Fabric/Pixi, Penpot, Frappe, ComfyUI/InvokeAI, and segmentation sidecars (SAM 2, rembg, BiRefNet).

Primary sources were fetched directly; secondary commentary is labelled as such. Star counts and last-push dates for GitHub projects were checked on 2026-12-09 and are advisory, not release gates.

---

## 2. Interactions API — verified REST contract

### 2.1 Request

```http
POST https://generativelanguage.googleapis.com/v1beta/interactions
x-goog-api-key: $GEMINI_API_KEY
Content-Type: application/json
Api-Revision: 2026-05-20
```

```json
{
  "model": "gemini-nano-banana-3",
  "input": [
    { "type": "text", "text": "…" },
    { "type": "image", "mime_type": "image/png", "data": "<base64>" }
  ],
  "response_format": {
    "type": "image",
    "mime_type": "image/png",
    "aspect_ratio": "1:1",
    "image_size": "2K",
    "background": "auto"
  },
  "generation_config": {
    "thinking_level": "medium",
    "image_config": { "task": "upscale" }
  },
  "previous_interaction_id": "int_…",
  "tools": [{ "type": "google_search" }],
  "response_modalities": ["text", "image"]
}
```

| Field | Type | Notes |
|---|---|---|
| `model` | string | `gemini-nano-banana-3` for this proposal |
| `input` | string or array | Array items: `{type:"text", text}` or `{type:"image"|"video", data|uri, mime_type, annotations?}` |
| `response_format` | object or array | One image format object, or an array such as `[{type:"text"},{type:"image"}]` |
| `response_format.background` | `auto` \| `transparent` \| `opaque` | `transparent` requires PNG |
| `response_format.image_size` | `1K` \| `2K` \| `4K` \| `8K` | Uppercase `K` only; lowercase is rejected |
| `response_format.aspect_ratio` | ratio string | 14 presets (see §3.7) |
| `generation_config.thinking_level` | `minimal` \| `medium` \| `high` | Default `medium`; cannot be disabled |
| `generation_config.image_config.task` | `upscale` \| `svg_layering` | Lowercase in the Interactions API |
| `previous_interaction_id` | string | Server-side conversation state |
| `tools` | array | `google_search` with optional `search_types` |
| `response_modalities` | array | e.g. `["text","image"]` |
| `store` | boolean | Default `true`; `store:false` disables chaining (per Interactions API reference) |

**Per-interaction scoping:** `tools`, `system_instruction`, and `generation_config` are not sticky. Re-send them on every turn.

**Mask tagging:** attach `annotations: [{ "type": "image_metadata", "reference_type": "base_image" }]` to the base image and `reference_type: "mask"` to the binary mask.

### 2.2 Response

Iterate `interaction.steps[]`:

- `step.type == "model_output"` → `step.content[]`
- `content.type == "image"` → `content.data` (base64), `content.mime_type`
- Layered SVG returns a block with `mime_type: "image/svg+xml"` plus a flattened PNG preview block.
- `step.type == "thought"` → `step.summary[]` (text and interim images; visible, not billed as output).
- Grounding adds `google_search_call` / `google_search_result` steps and `url_citation` annotations.

Convenience properties such as `output_image` return the **last** image only. Multi-layer and multi-object operations must iterate `steps` and preserve order.

### 2.3 State, retention, and limits

| Item | Value |
|---|---|
| Interaction retention | **55 days** (paid tier) / **1 day** (free tier) |
| `store:false` | Disables `previous_interaction_id` chaining |
| Batch API | Separate endpoint; the Interactions API has no batch parameter. Batch pricing is available for image generation through the Batch API. |
| Explicit context caching | Not available; implicit caching arrives through `previous_interaction_id` |
| Not supported | Function calling, structured outputs, code execution, Live API, URL context, Maps grounding, audio |
| Model token window | 131,072 input / 65,536 output |

### 2.4 Transport notes for WordPress

- The repo already uses `wp_remote_post()` for `generateContent`; the Interactions endpoint is a plain JSON POST and is compatible.
- `Api-Revision: 2026-05-20` must be sent; omitting it may select an older revision.
- 8K, alpha transparency, layer decomposition, segmentation, upscale, SVG layering, and hard masks require the **`v1beta`** API version.
- Long operations need explicit timeouts: edits 120 s, decomposition/SVG/upscale 300 s.
- Response bodies can be tens of MB at 8K. Do not hold multiple decoded 8K bitmaps in PHP memory; stream base64 to a temp file and let the media worker or Sharp handle the rest.

---

## 3. Nano Banana 3 capability matrix

All rows are model-specific to `gemini-nano-banana-3` unless stated. The model is GA; `generateContent` remains supported, but the Interactions API is the shape documented for the new capabilities.

### 3.1 Capability overview

| Capability | API mechanic | Hard constraints | Product implication |
|---|---|---|---|
| Generate / edit | `input` text + optional images; `response_format` image | Up to 14 reference images (10 objects, 4 characters) | One operation shape for generate and edit |
| Hard mask edit | Base + mask with `image_metadata` annotations | Lossless PNG, exact EXIF-oriented dimensions; white `>127` = edit, black `≤127` = keep; ≥1 white pixel; base 512×512 to 2K patch budget; ≤8:1 aspect | Mask-first UI; validate before dispatch; upscale **after** the edit |
| Soft mask / annotation | Annotated image + text, or conversational "change only X" | Weaker than a binary mask | Doodle/arrow/box is the fallback, not the default |
| Layer decomposition | Named-layer prompt; no extra parameter | 3–6 full-canvas PNG layers; omit `background` or set `auto`; PNG; high thinking; 300 s | Layer 0 is the inpainted background; layers 1..N are transparent RGBA at original coordinates |
| Object segmentation | `background: "transparent"` + target description | One image per object; crowded scenes may need visual markup | Sticker/cut-out and "isolate this" recipe |
| Dense visual perception | Prompt for pixel-aligned RGB maps | Instance segmentation, metric depth, surface normals; PNG to avoid JPEG artifacts | Map-to-3D, parallax, and depth-aware recipes |
| Transparent output | `background: "transparent"` | `mime_type` must be PNG; JPEG → `400 INVALID_ARGUMENT` | True RGBA; check `min/max alpha`, treat `alpha < 16` as empty |
| Layered SVG | `generation_config.image_config.task: "svg_layering"` | **Single-turn only**; no tools; 300 s; returns SVG + flattened preview | Live `<text>`/`<g>` editing; no chained SVG turns |
| Upscale | `image_config.task: "upscale"` + `image_size` | Image-only input (text → 400); omit `aspect_ratio` (→400); 1–14 images; 16–16,384 px per side; ≤8192×8192; 8K needs a 2K-tier input; no tools/thinking; 300 s | Upscale approved masters only; 2K→4K→8K if starting below 2K |
| Multi-turn | `previous_interaction_id` | 55-day paid retention; per-turn re-send of tools/config | Store the id on the node; fall back to stateless |
| Grounding | `tools:[{type:"google_search", search_types:["web_search","image_search"]}]` | Must render `search_suggestions`; image search excludes real people | Fact-check still required; surface citations |
| Thinking control | `generation_config.thinking_level` | `minimal`/`medium`/`high`; default `medium`; cannot disable | "Draft / Standard / Precise" UI |
| Output size | `response_format.image_size` | 1K/2K/4K/8K; 8K needs `v1beta` | Resolution ladder |

### 3.2 Hard-mask rules (verbatim constraints)

1. Mask must be `image/png`; JPEG returns `400 INVALID_ARGUMENT`.
2. Mask must match the **EXIF-oriented** pixel width and height of the base image. Apply EXIF transposition before generating the mask from a camera JPEG.
3. White pixels (`> 127`) are editable; black pixels (`≤ 127`) are preserved. At least one white pixel is required.
4. Base image must be between `512×512` and the 2K patch budget, with at most an `8:1` aspect ratio.
5. One base image and one mask per turn.
6. Mask edits are capped at 2K. Upscale after the edit, never before.

### 3.3 Layer decomposition rules

- Returns **3–6** full-canvas raster PNG layers in one request.
- Layer 0 = inpainted background with foreground removed.
- Layers 1..N = foreground subjects at original canvas position and scale, transparent RGBA.
- Omit `response_format.background` or set `"auto"`. `"transparent"` would force transparency on Layer 0 too.
- Set `response_format.mime_type: "image/png"` so Layer 0 is PNG, not JPEG.
- Use `thinking_level: "high"` for dense layouts and tight registration.
- Complex splits can take minutes; timeout ≥300 s.
- **Caveat:** Layer 0 is regenerated across the whole frame, so untouched pixels can shift. If byte-exact untouched areas matter, keep the original and blend Layer 0 only inside a dilated mask of the foreground layers.

### 3.4 Object segmentation rules

- Set `background: "transparent"`; request one cutout per object, in order.
- Specify canvas-aligned placement (recompositing) or centered standalone (catalogue/icon).
- For crowded scenes, send the clean original as Image 1 and an annotated copy (bold red box/circle/arrow) as Image 2, then ask to extract from Image 1 without the markup.
- Avoid "checkerboard", "white background", "black background", and "solid background" in prompts; they cause fringes or painted squares.
- Threshold empty pixels at `alpha < 16` when computing bounding boxes or slicing sprite sheets.
- Inspect minimum/maximum alpha, not just the PNG colour mode.

### 3.5 Dense visual perception

| Output | Prompt shape | Decoding |
|---|---|---|
| Instance segmentation | "Segment each X in a distinct solid colour; other pixels solid black; no gradients or borders" | Flat colour → binary mask per instance |
| Monocular metric depth | Continuous rainbow gradient with explicit metre stops (black 0 m → white infinity) | Colour → metres |
| Camera-space surface normals | Explicit channel mapping (`R=(1-nx)/2·255`, etc.) and direction colours | RGB → unit normal |

Use PNG output and `thinking_level: "high"` for crowded scenes. This is the API basis for map-to-3D, parallax previews, and depth-aware relighting.

### 3.6 Direct upsampling rules

- 1–14 images, **image-only** input. Any text → `400 INVALID_ARGUMENT`.
- Omit `aspect_ratio` in both `response_format` and `image_config`; setting it → `400 INVALID_ARGUMENT`.
- Each side 16–16,384 px; total ≤ `8192×8192` (~67.1 MP); aspect 1:8–8:1.
- `8K` requires a **2K-tier** input (>2,048 patches of 32×32 px or a long side ≥4,096 px). A 1K input returns `400`; upscale to 2K first, then to 8K.
- `2K` and `4K` accept inputs down to 16 px. `4K` applies 4× scaling up to 2,048 patches, otherwise 2×.
- Billing uses the **actual decoded output tier**, capped at the requested tier.
- No tools, no thinking effect; timeout ≥300 s for 4K/8K.

### 3.7 Aspect ratios and token cost

14 presets: `1:1`, `1:4`, `1:8`, `2:3`, `3:2`, `3:4`, `4:1`, `4:3`, `4:5`, `5:4`, `8:1`, `9:16`, `16:9`, `21:9`.

Representative sizes and output tokens (from Google's table):

| Ratio | 1K | tokens | 2K | tokens | 4K | tokens | 8K | tokens |
|---|---|---|---|---|---|---|---|---|
| 1:1 | 1024×1024 | 1,120 | 2048×2048 | 1,680 | 4096×4096 | 3,780 | 8192×8192 | 11,340 |
| 16:9 | 1344×756 | 1,120 | 2720×1530 | 1,680 | 5440×3060 | 3,780 | 10880×6120 | 11,340 |
| 9:16 | 756×1344 | 1,120 | 1530×2720 | 1,680 | 3060×5440 | 3,780 | 6120×10880 | 11,340 |
| 21:9 | 1493×640 | 1,120 | 3061×1312 | 1,680 | 6122×2624 | 3,780 | 12244×5248 | 11,340 |

At 8K, `16:9` outputs `10880×6120` (~66.6 MP) — area-equivalent to a square 8K image.

### 3.8 Pricing

Published Gemini API rates for the image model family:

| Component | USD per 1M tokens |
|---|---|
| Input | $1.50 |
| Text output | $7.50 |
| Image output | $30.00 |

Derived per-image cost at 1:1:

| Output | Output tokens | Cost |
|---|---|---|
| 1K | 1,120 | **$0.0336** |
| 2K | 1,680 | **$0.0504** |
| 4K | 3,780 | **$0.113** |
| 8K | 11,340 | **$0.3402** |

Batch jobs are billed at half rate. Upscale bills at the actual decoded tier, so a `4K` request on a 512 px input that decodes to 2K bills as 2K.

Recommended internal estimates (include a 1.25 safety factor for reference images and retries):

| Operation | 1K | 2K | 4K | 8K |
|---|---|---|---|---|
| Standard | $0.042 | $0.063 | $0.141 | $0.425 |
| Batch | $0.021 | $0.032 | $0.071 | $0.213 |

### 3.9 Model limitations

| Limitation | Consequence | Product response |
|---|---|---|
| Small text can blur at 1K | Unreadable labels | Warn and suggest 2K; text-quality check |
| Character consistency is imperfect | Face drifts across variants | Reference tray; branch from master; human approval |
| Masked/doodle edits may partially follow instructions | Unwanted changes | Prefer binary masks; one change per turn; keep clause |
| Pose retention is imperfect | Character pose drifts | Pose reference image; explicit keep clause |
| Left/right confusion | Mirrored placements | Spatial instruction + preview; allow a flip control |
| World knowledge is limited | Wrong facts/dates | Grounding + human verification; citations |
| Output count is not guaranteed | Missing layers/objects | Validate count; retry once; surface a typed error |
| Reference ceiling | 10 objects / 4 characters | Validate reference count before dispatch |
| Transparent + JPEG | `400` | Force PNG when `background: "transparent"` |
| `max_output_tokens` unsupported | Truncation or failure | Omit it; control with `thinking_level` and `image_size` |
| Temperature/top_p deprecated for images | No sampling knob | Use thinking level |
| Complex layers/4K/8K can take minutes | Gateway timeouts | 300 s timeout; async job + polling |

### 3.10 The 14 advertised capabilities → shipped recipe

The launch announcement lists fourteen things the model can do. Each maps to exactly one typed recipe in `class-nvoos-media-studio-canvas-recipes.php`; none is exposed as a free-form prompt. Recipe IDs are the wire contract shared by the UI and `canvas_apply_recipe`.

| # | Advertised capability | Recipe ID | Backend | Model mechanic | Known risk |
|---|---|---|---|---|---|
| 1 | Live text editing | `svg-layering` | `vectorize` | `image_config.task: "svg_layering"` | Single-turn only; SVG `<text>` is not yet extracted into editable local text layers |
| 2 | Adaptive lighting | `relight` | `precise-edit` | Text + reference, `high` thinking | Inherits soft-mask imprecision; one change per turn |
| 3 | Reflection and refraction | `scene-effects` | `precise-edit` | Text + reference | Physically implausible results; proof before export |
| 4 | Wrapping graphics | `wrap-label` | `precise-edit` | Text + reference; quote strings, name fonts | Banding on curved high-contrast type; 2K suggested |
| 5 | Adaptive shadows | `shadow` | `precise-edit` | Text + reference | Over-darkening; compare against master |
| 6 | Subject consistency | `consistency` | `precise-edit` | Up to 14 references (10 objects / 4 characters) | Character drift still possible; branch from a master |
| 7 | Text rendering | `text-render` | `precise-edit` | 2K default | Small text blurs at 1K |
| 8 | Translation and localization | `localize` | `precise-edit` | 2K default; quote source and target strings | Layout overflow in longer locales |
| 9 | Improved visual quality | `quality-upscale` | `upscale` | `image_config.task: "upscale"` + `image_size` | Image-only input; omit `aspect_ratio`; 8K needs a 2K-tier input |
| 10 | Architectural previews | `arch-preview` | `precise-edit` | 2K default | Perspective drift; keep clause required |
| 11 | Design a game | `game-kit` | `decompose` | Named-layer prompt, high thinking | 3–6 layers only; output count not guaranteed |
| 12 | Painted maps to 3D scenes | `map-to-3d` | `decompose` (+ `depth` for normals) | Layer decomposition + dense perception | Needs a follow-up render; maps are not meshes |
| 13 | Custom stickers | `sticker` | `cutout` | `background: "transparent"`, PNG | `mime_type` must be PNG; alpha `< 16` treated as empty |
| 14 | Sketch to render | `sketch-to-render` | `precise-edit` | 2K default | Line fidelity is approximate; keep clause required |

Backend distribution: 9 of 14 ride the shared `precise-edit` path (conversational, single turn, `1K`/`2K`), 2 need the long-running `decompose` job, 1 needs `upscale`, 1 needs `vectorize`, and 1 needs `cutout`. Registry-wide, `precise-edit` serves 10 of the 23 recipes and 9 of the 23 are classified `long_running` — which is why the queue, not the request, owns those results.

---

## 4. Prompting standards (Google guidance → enforced product rules)

These are enforced by recipe templates and server-side validation, not left to user discipline.

1. **End every edit with a keep clause.** "Keep the architecture, lighting, rug, and camera angle unchanged. Change nothing else."
2. **One change per turn.** Split multi-change prompts into sequential operations.
3. **Branch 1–2 hops from an approved master; upscale last.** Long chains soften detail.
4. **Name every layer/object.** Unnamed objects stay baked into the background.
5. **Restore hidden areas explicitly.** "With the hidden middle letters fully restored."
6. **Transparency hygiene.** Omit floors/plinths; say "no cast shadow" or request a "soft contact shadow"; never say "checkerboard".
7. **Quote every string; name standard/web fonts.** Proprietary fonts fall back to a visual match.
8. **Masks include the full silhouette, shadow, reflection, and a margin.** Keep the base at 2K or under.
9. **Label references by role and say what not to copy.** Prevents background/lighting bleed.
10. **Generate text before the image when the text matters.** Google reports better text fidelity that way.
11. **Use semantic negatives.** "An empty street with no signs of traffic", not "no cars".
12. **Verify grounded facts.** Grounding improves recency, not correctness.

---

## 5. Provenance and compliance standards

- **C2PA 2.4** is the current specification. A manifest can record `c2pa.created` / `c2pa.edited` actions, ingredients, software agents, and `digitalSourceType`.
- **CAI SDK** (`c2pa-rs`, `c2pa-js`, `c2pa-node`) is the reference implementation. A PHP app normally delegates signing to a Node service holding the private key; the repo's `c2pa_sign_url` seam matches that pattern.
- **Sign the final bytes.** Any re-encode, resize, optimiser, or CDN transform after signing invalidates the credential. Write the signed bytes as-is.
- **SynthID** is applied by the provider to every generated image. It is not a substitute for C2PA, and compositing may not preserve it. Acknowledge it; do not claim it survives.
- **IPTC 2025.1 AI fields** (`DigitalSourceType`, `AISystemUsed`, `AISystemVersionUsed`, `AIPromptWriterName`) are already written by media-studio.
- **EU AI Act Article 50** transparency obligations apply from **2 August 2026**: machine-readable marking plus human disclosure for deepfakes. The EU Code of Practice on Transparency of AI-generated Content covers marking and labelling.
- **Two layers of disclosure**: signed manifest and visible label are not interchangeable. Face/deepfake outputs need both.
- **Prompt retention**: hash by default; store the full prompt only with explicit opt-in; honour the site's PII policy.

### 5.1 Per-layer ledger model

| Field | Purpose |
|---|---|
| `operation_id` | Links a layer to the graph node that produced it |
| `source_attachment_id` | Immutable source bytes |
| `mask_hash` | Proves which region was editable |
| `reference_hashes[]` | Identity/product/style references used |
| `prompt_hash` | Reproducibility without storing the prompt |
| `model`, `thinking_level`, `image_size` | Reproducibility |
| `parent_operation_id` | Branch lineage |
| `actor_user_id` | Accountability |
| `approved_at`, `approved_by` | Master protection |

On export, the composite manifest lists every layer as an ingredient and records `c2pa.created` / `c2pa.edited` actions. The human-readable Proof view renders the same chain.

---

## 6. Competitive and standards scan

| Product | Strength | Gap Canvas Studio can exploit |
|---|---|---|
| **Canva Magic Layers** | Flat image → editable layers; huge distribution | Cloud-only; no per-layer provenance; limited precision editing; not WordPress-native |
| **Adobe Firefly** | Model choice; brand-safe training; creative ecosystem | Expensive; cloud lock-in; not agent-operable through MCP; not WordPress |
| **Figma Weave** | Design-system context; collaboration | Design-file-centric; not an image-editing canvas; no C2PA layer ledger |
| **Penpot** | Open source; SVG-native; official MCP server | Heavy self-hosted ops; no Nano Banana precision pipeline; MPL file-level copyleft; not WordPress |
| **WordPress image plugins** | Cheap; simple; Media Library integration | One-shot generation/background removal; no layers, masks, provenance, or agent handoff |
| **ComfyUI / InvokeAI** | Mature workflow engines; inpainting, upscaling, segmentation | GPU ops; GPL-3.0 (ComfyUI) or heavy install; duplicates model capabilities |

The unoccupied position: **WordPress-native + layer-native + provenance-native + agent-operable + cost-native**.

Editor UX expectations that are now table stakes (all reflected in the proposal's FRs):

- Layer panel with groups, rename, reorder, visibility, lock, opacity, blend mode.
- Non-destructive editing: source pixels + mask + parameters retained.
- Mask-first precision: brush, rectangle, lasso, add/subtract, feather, invert, overlay.
- History with named snapshots and branch/fork, not a single linear undo stack.
- A/B compare against the master.
- Progressive resolution: draft cheap, approve, master last.
- Keyboard-first operation and a DOM-accessible layer list.
- Worker-based decode, viewport proxies, tiling/WebGL above ~4K.
- Autosave and crash recovery.

---

## 7. Open-source project evaluation

### 7.1 Renderer / editor engine

| Project | License | Fit | Decision |
|---|---|---|---|
| **Konva** | MIT | Already used in media-studio; 2D scene graph, layers, transforms | Keep for the canvas stage |
| **Fabric.js** | MIT | Strong object model and serialisation | Fallback if Konva is outgrown |
| **PixiJS** | MIT | WebGL, tiling, very large canvases | Optional for >4K tiled rendering |
| **Excalidraw** | MIT | Freehand whiteboard, scene JSON, fonts | **Adopted** in `canvas-toolkit` |
| **tldraw** | **Commercial** | Excellent SDK, but production use requires a paid licence | **Removed**; do not re-add without a licence |
| **Penpot** | MPL-2.0 | Mature SVG-native design editor, official MCP server | Enterprise integration option, not the MVP |
| **Graphite** | Apache-2.0 | Node-based vector engine | Inspiration, not an embeddable React component |

### 7.2 Layer/segmentation sidecars

| Project | License | Use | Decision |
|---|---|---|---|
| **SAM 2** | Apache-2.0 | Interactive tap-to-mask segmentation | Optional mask service |
| **rembg** | MIT | Background removal / cut-out baseline | Optional fallback |
| **BiRefNet** | MIT | High-quality dichotomous segmentation | Optional high-quality mask |
| **LayerDivider** | MIT | Layer-splitting algorithm reference | Reference only; stale |
| **ComfyUI** | GPL-3.0 | Workflow engine, inpainting/upscaling | Optional advanced pipeline, separate process |
| **InvokeAI** | Apache-2.0 | Polished canvas/inpainting engine | Alternative advanced pipeline |

### 7.3 Provenance / SVG / media

| Project | License | Use |
|---|---|---|
| **c2pa-rs** | Apache-2.0 / MIT | Signing via a Node service |
| **provemark/content-credentials** | MIT | PHP C2PA reading/verification (PHP 8.3+, needs a signer) |
| **SVGO** | MIT | SVG optimisation **after** sanitisation |
| **Sharp** | Apache-2.0 | Server-side compositing/encoding in the media worker |
| **Yjs** | MIT | Future real-time collaboration |

### 7.4 Frappe (evaluated as a separate edition)

Frappe Framework (MIT) provides DocTypes, permissions, a file manager, background jobs, realtime, multi-tenancy, and an admin UI. Frappe Builder (MIT) is a useful visual-builder reference.

Why it is not the WordPress plugin host:

- It is a separate Python/MariaDB/Redis stack; the WordPress product must run inside WordPress.
- Its UI heritage is Bootstrap/jQuery, not a Konva/React image editor.
- Draw/Suite/Drive are AGPL-3.0; embedding them has licence consequences.
- Auth, billing, and Media Library integration would need a bridge to WordPress.

Why it is a credible **separate multi-tenant SaaS edition**:

- DocTypes map cleanly to `Canvas Document`, `Operation`, `Layer`, `Provenance Record`.
- Permissions, file storage, jobs, and realtime are batteries-included.
- The stack-neutral `nvoos-canvas-doc/v1` schema and MCP tool contracts can be reused.

**Decision:** build the WordPress product first (surface A). Keep the document schema and tool contracts portable so a Frappe edition (surface E) can reuse them. Do not put Frappe on the v1 critical path.

### 7.5 Excalidraw vs tldraw — repo confirmation

- `addons/canvas-toolkit` now depends on `@excalidraw/excalidraw@0.18.1` (MIT) and no longer depends on `tldraw`.
- A repo-wide search on the `alpha-working` tree finds **no** `tldraw` in any `package.json`, `package-lock.json`, or source file; only historical `CHANGELOG.md` entries and the two intentional "Excalidraw replaced tldraw" notes in the blueprint docs.
- `tldraw` still appears in two **registered git worktrees on older branches** (`.wt-171`, `.wt-addons-cleanup`). Those are separate checkouts, not the shipped tree; they must not be merged back without the licence decision.
- Excalidraw is used by **one** addon only (`canvas-toolkit`); no other addon imports it.
- `addons/canvas` is unrelated: it ships pre-compiled `canvas.node` binaries for Tesseract PDF OCR. It is not a creative canvas and must not be repurposed.

---

## 8. Repo audit evidence

| Area | Path | Evidence |
|---|---|---|
| Edit tool | `includes/tools/class-wp-mcp-ai-tool-edit-gemini-image.php` | `DEFAULT_MODEL = 'gemini-nano-banana-2.1'` (L52); allowlist `['gemini-nano-banana-2.1','gemini-3.1-flash-image','gemini-exp-1206']` (L1356); `request_user_region` becomes a prompt directive, no native mask |
| Generate tool | `includes/tools/class-wp-mcp-ai-tool-generate-gemini-image.php` | `DEFAULT_MODEL = 'gemini-nano-banana-2.1'` (L36); the **same** allowlist (L846); reads the `gemini_image_model` setting |
| Admin selector | `includes/admin/sections/class-wp-mcp-ai-section-providers.php` | `gemini_image_model` select offers only `gemini-nano-banana-2.1` (L777); default in `class-wp-mcp-ai-admin-settings-base.php` (L610) |
| Gemini client | `includes/class-wp-mcp-ai-gemini-client.php` | `generate_image()` and `edit_image()` use `generateContent` + `inline_data`; 2.1 defaults at L331/L571 |
| Capability registry | `includes/data/media-model-catalog.json` | v1.1.0, 12 models (**10 video + 2 image**), not video-only; no Gemini image entry; required keys are video-centric (`modes`, `aspect_ratios`, `resolutions`, `max_reference_images`, `audio`, `tier`, `styles`) |
| Catalog drift test | `tests/test-media-model-catalog.php` | Reflects `VIDEO_MODELS` only (L90–128); image entries are not drift-checked |
| Media Studio | `addons/media-studio` | v0.6.1; modes `image-editor`, `media-player`, `audio-waveform`, `fashion-studio`; REST namespace `nvoos-media-studio/v1` |
| Media Studio AI | `addons/media-studio/includes/ai/class-nvoos-media-studio-ai-service.php` | `TRANSFORMS` (L47), `execute_transform()` (L766), `review_required()` (L310), `check_consent()` (L384), `attach_provenance()` (L936) |
| Design System | `addons/nvoos-design-system` | DTCG tokens, brand kit, WCAG 2.2 contrast auditor |
| SVG safety | `includes/traits/trait-wp-mcp-ai-validated-upload.php`, `image-base::save_svg_as_attachment()` | Sanitiser exists; no composer SVG library |
| Canvas Toolkit | `addons/canvas-toolkit` | v0.3.0; flow/whiteboard(Excalidraw)/bpmn/mermaid |
| Tool reference | `docs/reference/tools/tool-reference.md` | Exists; must be updated with any new tool |

---

## 9. Sources

- Gemini API, *Nano Banana image generation*: <https://ai.google.dev/gemini-api/docs/image-generation>
- Gemini API, *Gemini Nano Banana 3* model page: <https://ai.google.dev/gemini-api/docs/models/gemini-nano-banana-3>
- Google, *Nano Banana 3 brings precise creative control to your images* (2026-12-08): <https://blog.google/innovation-and-ai/models-and-research/gemini-models/nano-banana-3/>
- Google Cloud, *Introducing Nano Banana 3*: <https://cloud.google.com/blog/products/ai-machine-learning/announcing-nano-banana-3>
- Google Cloud, *Developer's guide to Nano Banana 3*: <https://cloud.google.com/blog/topics/developers-practitioners/devs-guide-to-nano-banana-3>
- Google Cloud, *The ultimate Nano Banana prompting guide*: <https://cloud.google.com/blog/products/ai-machine-learning/ultimate-prompting-guide-for-nano-banana>
- Gemini API pricing: <https://ai.google.dev/gemini-api/docs/pricing>
- Gemini API rate limits: <https://ai.google.dev/gemini-api/docs/rate-limits>
- C2PA, *Technical Specification 2.4*: <https://spec.c2pa.org/specifications/specifications/2.4/specs/C2PA_Specification.html>
- Content Authenticity Initiative, *Getting started*: <https://opensource.contentauthenticity.org/docs/getting-started/>
- EU AI Act, *Article 50*: <https://artificialintelligenceact.eu/article/50/>
- European Commission, *Guidelines on transparency obligations*: <https://digital-strategy.ec.europa.eu/en/policies/guidelines-ai-transparency-obligations>
- European Commission, *Code of Practice on Transparency of AI-generated Content*: <https://digital-strategy.ec.europa.eu/en/policies/code-practice-ai-generated-content>
- Canva, *Magic Layers*: <https://www.canva.com/magic-layers/>
- Penpot, *MCP server*: <https://penpot.app/ai/mcp-server>
- Frappe, *Framework*: <https://frappe.io/framework>
- Frappe, *Builder*: <https://frappe.io/builder>
- WordPress, *big_image_size_threshold*: <https://developer.wordpress.org/reference/hooks/big_image_size_threshold/>
