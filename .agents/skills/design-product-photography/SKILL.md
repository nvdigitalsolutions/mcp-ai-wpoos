---
type: Skill
name: design-product-photography
description: Define product photography standards for e-commerce — shot types, composition, lighting, consistency rules, AI-assisted generation, and platform-specific variants. Covers the full product imagery pipeline from concept to published asset. Use when you need to plan product photoshoots, create photography briefs, set image standards for an e-commerce catalog, generate AI product lifestyle shots, or ensure visual consistency across hundreds of products.
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
---

# Product Photography

Use this skill when planning, creating, or reviewing product images for e-commerce — whether real photography or AI-generated visuals.

## MCP Tool Discovery

| Photography Task | Tool |
|---|---|
| Generate product images (AI — Gemini) | `generate_gemini_image_validated` (agent-prefixed or bare) |
| Generate product images (AI — DALL·E/OpenAI) | `generate_openai_image` |
| Edit/retouch images (AI) | `edit_gemini_image_validated` |
| Background removal | `remove_background` |
| Resize for platforms | `resize_image` |
| Generate scene backgrounds | `product_actualization` (place product in generated scene) |
| Alt text generation | `generate_image_alt_text_validated` |
| Image analysis (quality check) | `analyze_image` |

## WP-CLI Commands

Key `mcp-ai` WP-CLI commands for photography workflows. Run via `terminal`:

| Command | Use for |
|---|---|
| `wp mcp-ai health` | Verify image generation/editing tools |
| `wp mcp-ai provider` | Check configured AI providers (Gemini, etc.) |
| `wp mcp-ai bulk` | Batch process product images |

## When to use this skill

Trigger when ANY of the following is true:

- Planning product photography for new arrivals or catalog updates.
- The task asks to "create product images", "shoot products", or "generate product visuals".
- Setting image standards for an e-commerce store.
- Creating photography briefs for a photographer or AI generation session.
- Ensuring image consistency across 100+ products.
- The task mentions "product shot", "hero image", "product photography", or "lifestyle image".
- Generating platform-specific product visuals (Instagram, website, ads).

## The Product Image Stack

Every product needs these image types:

```
┌──────────────────────────────────────────────┐
│              LIFESTYLE / CONTEXT              │  ← Social media, ads, hero banners
│    "The product in someone's life"            │
├──────────────────────────────────────────────┤
│              ANGLED / DETAIL                   │  ← Secondary gallery images
│    "What it looks like from every side"       │
├──────────────────────────────────────────────┤
│              WHITE BACKGROUND                 │  ← Primary product page image
│    "Clean, consistent, shoppable"            │
└──────────────────────────────────────────────┘
```

### Image Inventory Per Product

| # | Type | Purpose | How to Create |
|---|---|---|---|
| 1 | **White background — Front** | Primary product image | Photography or AI + `remove_background` |
| 2 | **White background — Back** | Show reverse side, label, details | Photography or AI |
| 3 | **White background — Angle** | 3/4 view showing depth and shape | Photography or AI |
| 4 | **Detail / Macro** | Texture, cap, engraving, ingredients | Photography (macro) or AI detail crop |
| 5 | **Packaging / Box** | Unboxing appeal, gift-ready presentation | Photography or AI |
| 6 | **Lifestyle — In Use** | Person holding/using the product | AI generation (`product_actualization`) |
| 7 | **Lifestyle — Scene** | Product in aspirational setting | AI generation or styled photoshoot |
| 8 | **Size Reference** | Product next to common object for scale | Photography or simple composition |

## White Background Standards

The primary product image — the first thing customers see — must be consistent across your entire catalog.

### Technical Specs

```
Format:      WebP or JPEG (PNG if transparency needed)
Resolution:  2000px minimum on longest side (4K-ready, good for zoom)
Color space: sRGB
Background:  Pure white (#FFFFFF) or transparent
Lighting:    Even, no harsh shadows, no blown highlights
Composition: Product centered, filling 80–90% of frame
Angle:       Slight 3/4 turn (not perfectly flat — show depth)
```

### Consistency Rules

```
✓ ALL products on white background
✓ ALL products at similar scale (a 30ml bottle and 100ml bottle
  should look proportionally different, not randomly zoomed)
✓ ALL products with the same lighting temperature
  (don't mix cool/clinical with warm/lifestyle whites)
✓ ALL products with the same shadow treatment
  (natural drop shadow OR no shadow — pick one, apply to all)

✗ Mixed backgrounds (some white, some gray, some beige)
✗ Different lighting across products in the same category
✗ Products at wildly different scales
✗ Visible floor/wall seams or backdrop edges
✗ Reflections of the photographer/studio in glass bottles
```

### By Product Category

**Fragrance Bottles:**
- Glass is tricky — use diffused lighting, avoid hard reflections
- Show the bottle shape clearly (silhouette matters for recognition)
- Include the cap ON and OFF if the cap is a design feature
- Spray mechanism visible in at least one shot

**Jewelry:**
- Macro lens or close crop (small details matter)
- Velvet or neutral surface — no distracting textures
- Show clasp/closure in detail shot
- Include wearing shot (on skin, not just on surface)
- Scale reference critical (ring on finger, bracelet on wrist)

**Skincare:**
- Clean, clinical lighting (suggests purity and hygiene)
- Show texture — pump dispenser, dropper, jar opening
- Ingredients list visible on back label if space allows
- Include "amount dispensed" shot (dollop of cream, drop of serum)

## AI-Generated Product Images

### When to Use AI vs Photography

| Use Case | Best Approach |
|---|---|
| White background product shots | Photography preferred (accuracy). AI if photo unavailable. |
| Lifestyle / scene images | **AI excels here** — use `product_actualization` or `generate_gemini_image_validated` |
| Social media creative variants | AI (fast, infinite variations) |
| Seasonal or themed versions | AI (add holiday props, change background season) |
| Color variants of same product | AI editing (`edit_gemini_image_validated`) |

### Media Studio Fashion Production Suite (NV oOS v1.1.92+)

The Media Studio addon ships a production-grade AI fashion photography stack (addon **0.6.0**, PRs #6839/#6844 — plans: `docs/project/plans/media-studio-fashion-photography-*.md`). Use it when the brief needs on-model apparel work at scale:

- **`fashion-studio` SPA mode** — the `[nvoos_media_studio_app]` shortcode gains a `fashion-studio` mode (media-library source picker, presets, review-confirm + one-time acknowledgment dialogs, result grid with compliance chips).
- **Eight AI transforms** (`NV_oOS_Media_Studio_AI_Service`, Gemini via `edit_gemini_image`): on-model, model-swap, face-swap, background, recolor, packshot, detail-repair, try-on. **Face outputs carry a forced disclosure watermark** and the disclosure-policy floor stays at `metadata`.
- **Consent + cost rails** — D-1 one-time acknowledgment; D-3 cost tripwires ($0.25 per-image / $10 per-job review, $100 hard cap, unknown pricing → review).
- **Pro batch/review queue** — `mcp_ai_fashion_job` CPT with approve/reject/reroll and WooCommerce + media collection export; fashion identity library on `mcp_ai_fashion_model` (consent-gated); **8 Pro tools** (`fashion_onmodel_generate`, `fashion_model_swap`, `fashion_background_generate`, `fashion_recolor`, `fashion_packshot`, `fashion_virtual_tryon`, `fashion_batch_job`, `fashion_identity_manage`).
- **Marketplace output pipeline** — amazon/woocommerce/social/web profiles with format conversion, alt text, and white-background validation.
- **Provenance** — IPTC 2025.1 XMP (JPEG/PNG/WebP) + best-effort C2PA; keep provenance metadata when exporting marketplace assets.

### Product Actualization (AI Scene Generation)

Use `product_actualization` to place a real product image into an AI-generated scene:

```
product_actualization {
  product_attachment_id: [your product photo]
  mode: "image"
  scene_prompt: "Elegant marble bathroom vanity, morning sunlight streaming
                 through frosted glass, fresh flowers, spa-like atmosphere,
                 shallow depth of field, luxury aesthetic"
  aspect_ratio: "3:2"
  integration_mode: "ai"
}
```

This naturally embeds the product with matching lighting, shadows, and reflections — far better than manual compositing.

### Single-Item Fidelity — AI fusion can duplicate the product

AI scene generation rebuilds the scene around the product, and a single item can
come back as **two**. A one-piece silver chain bracelet has come back as two
concentric loops; the same failure turns one bottle into a pair.

Before generating:

- **Name the count in the prompt.** "a single silver figaro-chain bracelet …
  exactly one bracelet — not two, no duplicate chains".
- **Lay chain items open, not coiled.** A closed circle creates a second
  enclosed space and the model fills it: the bracelet came back as an outer ring
  plus an **inner mini-loop** holding the clasp, which still reads as two pieces
  even though the prompt said "one". Describe an open C-curve with the clasp at
  one end and the extension links and tag at the other, and add "no second loop,
  no inner circle of chain".
- **Describe the fastenings.** Clasp, logo tag, extension chain, cap, pump,
  tassel — the parts a model is most likely to invent or drop. On a chain
  bracelet the clasp and the dangling tag are the identifying features, not the
  chain itself.

After generating, compare the result against the official product shot:

| Check | Failure mode seen |
|---|---|
| Item count | one bracelet rendered as two loops |
| Duplication as an inner loop | outer chain ring plus a second small ring for the clasp assembly |
| Fastening / dangling parts | clasp, logo tag or extension chain dropped or doubled |
| Colour and finish | plated silver rendered as steel or chrome |

Never publish an actualization you have not compared to the source photo. The
scene can be beautiful and the product still wrong.

### Small-Object Scale — jewelry and watches

Scene fusion treats every input as the hero of the frame. A 6 mm stud comes back
at bracelet size; a 30 mm hoop at dinner-plate size. This is the failure that
does the most commercial damage: shoppers buy jewelry on size, and an oversized
render makes the real item feel like a disappointment on arrival.

Any item smaller than about 5 cm needs an explicit scale anchor.

| Item | Typical real size | Anchor that reads at a glance |
|---|---|---|
| Stud earring | 4–10 mm | coin beside it; fingertip |
| Hoop / huggie | 10–50 mm | coin; matchstick (45 mm) |
| Drop earring | 20–60 mm total | coin; A5 card edge |
| Pendant | 10–25 mm | coin; fingertip |
| Chain / necklace drop | 40–45 cm | hand holding it; neckline |
| Bracelet | 16–19 cm circumference | wrist; coin for the links |
| Ring band | 2–8 mm wide | coin; a second ring |
| Watch case | 28–42 mm | wrist; coin |
| Cuff | 55–65 mm inner diameter | wrist |

Rules:

- **Pass `scale_reference` with a real millimetre figure.** "A 30 mm hoop lying
  beside a 24 mm coin", not "small".
- **State the fraction as well as the anchor.** "The hoop is about one third the
  width of the coin" survives a model that ignores dimensions.
- **Say what must not change.** "Do not enlarge the earring to fill the frame"
  and "the coin is the largest object in the image" are the two clauses that do
  the work.
- **Do not stack anchors that disagree** — a coin and a hand implying different
  scales cancel each other out. One anchor, one scale.
- **Contrast the anchor with the product.** A gold item on a gold coin
  disappears; use silver-on-dark or gold-on-pale.

**Mixed scenes, not a scale diagram on every image.** A catalogue where every
photo shows a coin reads like a forensic record. Vary the surface — linen,
dried flowers, stone dish, marble, warm wood — and keep the scale honest by one
of three routes: a worn or held context (ear, wrist, fingers), a stated fraction
of frame width, or an anchor present in only part of the set. Consistency is per
set, not per image.

**Gate on the comparative judgement.** Ask a vision tool "is the product smaller
than the coin?" — not "what percentage of the frame is it?". Percentages come
back noisy or omitted; the comparison is stable. Regenerate when the item reads
as a statement piece rather than a piece of jewelry.

**When a coin anchor keeps failing, change the anchor, not the number.** For drop
earrings the model will not render the product smaller than a 24 mm coin — the
item is the hero. A 15 cm saucer, an A5 notebook, or a 5 cm stone tile gives the
model room to be wrong and still land at a real-world size. The strongest
constraint is physical containment: "the pair lies on the 5 cm tile and both
earrings fit within its face" cannot be satisfied by an oversized render.

**Ask for an open description, not a leading yes/no.** "Are the earrings smaller
or larger than the coin?" is answered from the product's salience: one render
called "large compared with the saucer" by the binary form was described as
"much smaller than the white plate" when asked openly. Ask for two sentences on
the relative size of the objects and read the comparison clause; use the binary
only as a second vote.

### Deterministic Scale — composite, don't generate

AI scene fusion cannot be trusted with physical size. Four renders of the same
10 mm stud, measured against a coin: two came back **larger** than the coin, one
was borderline, one was correct. Prompting harder helps — state a percentage of
frame width and make a known-size object "the largest thing in the picture" —
but it is a coin flip, not a control.

When size matters, composite instead:

1. **Cut out by flood fill from the four corners**, never a global white key.
   A key punches holes in clear stones, white enamel and highlights; a corner
   flood fill only removes background reachable from the edge.
2. **Trim to the product**, then scale by the item's **height** in millimetres.
   Height is stable whether the shot shows one earring or a pair lying side by
   side — width is not.
3. **Fix the canvas in millimetres.** A 1200×800 px canvas representing
   150×100 mm gives 8 px per millimetre, so every product in the catalogue is
   metrically consistent with every other.
4. **Cast the shadow from the cut-out's own alpha** (offset a few pixels,
   opacity ~45, blurred) rather than drawing an ellipse — it follows the real
   silhouette.
5. **Keep the subject small** — 10–20% of frame width for jewellery — and leave
   negative space where the theme's title overlay lands.

QA the result with a vision tool rather than by eye alone: ask how many items
are visible, whether the item is smaller or larger than the reference object,
and what fraction of the image width it spans.

### Prompt Structure for Fragrance Photography

```
[Product type] + [Setting] + [Lighting] + [Mood] + [Camera details]

"An 80ml Carolina Herrera Good Girl stiletto-shaped perfume bottle on a
black marble surface, dramatic side lighting creating long shadows, gold
accents catching the light, luxury editorial photography, shallow depth
of field, bokeh background, 85mm lens, high-end fragrance campaign"
```

### Prompt Structure for Jewelry Photography

```
[Jewelry piece] + [Surface] + [Lighting] + [Detail] + [Style]

"Swarovski crystal bracelet draped over a dark velvet jewelry display,
soft diffused light catching every facet, macro photography showing
crystal clarity and cut precision, elegant and minimal composition,
no distracting elements, luxury catalog style"
```

For a scale or lifestyle image, drop **"macro"** and **"filling the frame"** —
those are detail-shot words, and they are exactly what makes a 30 mm hoop render
at plate size. Use the size-aware form instead:

```
[Piece at true size] + [Anchor] + [Surface] + [Lighting] + [Style]

"A single 30 mm gold hoop earring, about one third the width of the 24 mm coin
beside it, resting on warm linen, soft morning window light, shallow depth of
field, catalogue lifestyle photography, the coin is the largest object in the
frame and the earring is not enlarged"
```

Macro framing is legitimate as a *detail* image — the second or third gallery
slot — never as the image a shopper uses to judge size.

### Prompt Structure for Skincare Photography

```
[Product] + [Props] + [Lighting] + [Vibe] + [Style]

"Conatural face wash bottle surrounded by fresh lavender sprigs and
chamomile flowers, natural window light, soft shadows, clean white
marble surface, spa aesthetic, bright and airy, wellness photography,
minimal and fresh composition"
```

## Social Media Image Variants

### Platform-Specific Crops from One Hero Image

```
Source: 2000×2000px product hero (1:1 square)

Instagram Feed:  1080×1080px (1:1) — crop from center
Instagram Story: 1080×1920px (9:16) — product bottom-third, text space top
Facebook Feed:   1200×630px (1.91:1) — product left-third, text space right
Pinterest:       1000×1500px (2:3) — full product, clean background
Website Hero:    1920×800px — product right-third, text space left
```

Use `resize_image` for each variant — never upload the full-resolution original to social media.

### Adding Text Overlay Space

When shooting or generating images intended for social posts with text overlay:

```
Rule of thirds:
  ┌──────────┬──────────┬──────────┐
  │          │          │          │
  │  TEXT    │  TEXT    │          │
  │  ZONE    │  ZONE    │  PRODUCT │
  │          │          │          │
  │          │          │          │
  └──────────┴──────────┴──────────┘

Product should occupy 1/3 of frame (right or bottom)
Empty space on the remaining 2/3 for headline, caption, or CTA
```

### Wide Banner / Title-Bar Crops (cover fit)

Store title bars are far wider than any product photo — a 1440×342 hero is
**4.2:1**, while product imagery is usually 1:1 or 2:3. With
`background-size: cover` only a horizontal band survives:

| Source aspect | Share of height visible in a 4.2:1 bar |
|---|---|
| 1:1 (square) | ~24% |
| 3:2 | ~36% |
| 2:3 (portrait) | ~16% |

Consequences:

- **Portrait campaign shots cannot carry a banner.** A 568×852 campaign
  reduced a full perfume bottle to its ribbon and shoulders — the label never
  appeared. Check the aspect ratio before committing an image.
- **A tight product hero crops worse than a wide scene.** When the product
  fills the frame, the surviving band lands on its midsection.
- **Generate for the crop.** Ask for the product small, offset to one side,
  with generous negative space on the other — theme breadcrumbs and titles
  usually sit on the left:

  ```
  "Wide cinematic still life with generous negative space: a small
   <product> placed at right of centre on <surface>, <lighting/props>
   filling the left half of the frame, ..., editorial luxury photography"
  ```

- **Verify at the real banner width, not on the generated image.** The band is
  what ships; screenshot the live page at ≥1440px before calling it done.
- When the crop must move, adjust `background-position` vertically (e.g.
  `50% 30%` for a product high in frame, `50% 80%` for one sitting low) rather
  than re-cropping the asset.

## Photography Brief Template

When briefing a photographer or planning an AI generation session:

```
PRODUCT PHOTOGRAPHY BRIEF
─────────────────────────
Product: [Name, SKU, size]
Brand: [Brand name]

SHOT LIST:
  □ White background — Front (primary)
  □ White background — Back
  □ White background — 45° angle
  □ Detail — [specific feature to highlight]
  □ Detail — [second feature]
  □ Packaging — Box/tin unopened
  □ Packaging — Box/tin open with product
  □ Lifestyle — [scene description]
  □ Lifestyle — [alternate scene]
  □ Size reference — [comparison object]

TECHNICAL:
  Format: WebP or JPEG
  Resolution: 2000px minimum
  Color space: sRGB
  Background: #FFFFFF (white background shots)

STYLE REFERENCES:
  [2–3 links or descriptions of images with the desired aesthetic]

NOTES:
  [Any special handling — reflective surfaces, fragile items,
   specific angles needed, text that must be readable, etc.]
```

## Image Quality Checklist

Before publishing any product image:

```
□ Background is clean (white = pure white, not off-white or gray)
□ Product is in focus (crisp edges, no softness)
□ Lighting is even (no harsh shadows except intentional creative choices)
□ Colors are accurate (matches the real product — check against reference)
□ No dust, fingerprints, or smudges on the product
□ Labels and text are readable and correctly oriented
□ Image is properly cropped (product fills 80–90% of frame)
□ File is optimized (WebP, properly compressed — see design-image-optimization)
□ Alt text is written via generate_image_alt_text_validated
□ Filename is descriptive (brand-product-view.format), not IMG_4829.jpg
```

## Batch Consistency Across a Catalog

When you have 100+ products, consistency is the hardest thing to achieve and the most valuable:

### Consistency Checklist

```
□ All primary images use the same background color
□ All products at consistent scale within their category
  (a 30ml fragrance should look smaller than an 80ml — consistently)
□ Same angle for all primary shots (all slightly 3/4, all front-facing, etc.)
□ Same lighting temperature across the entire catalog
□ Same shadow treatment (drop shadow style, opacity, direction)
□ Same file format and approximate file size per image
□ Same naming convention across all files
```

### AI Consistency

When generating images with AI for a catalog:

```
Use consistent prompt templates:
  "Product photography of [PRODUCT NAME], [FIXED LIGHTING],
   [FIXED BACKGROUND], [FIXED STYLE], luxury e-commerce catalog,
   [FIXED COLOR PALETTE], [FIXED COMPOSITION]"

Keep these elements IDENTICAL across all prompts:
  ● Background description
  ● Lighting description
  ● Style keywords
  ● Composition instructions

Only vary:
  ● Product name and description
  ● Any category-specific details (glass for fragrance, velvet for jewelry)
```

## Verifying Without Loading Images Into the Session

Attaching full-size images to an agent turn is expensive and can trip provider
payload limits — a 413 `request body length exceeded` after a few screenshots is
the usual symptom. Prefer text:

| Instead of | Do |
|---|---|
| download the render, attach it, re-upload | `wp media import <url>` on the server; the file never crosses the client |
| reading the generated image into the conversation | an `analyze_image`-style tool with a short prompt — it returns text |
| a full-page screenshot | curl the rendered page and grep the `background-image` declaration |

Ask the vision tool concrete questions, in one pass:

- how many of the product are visible;
- what label text is readable (this is what catches sibling products);
- any duplication, distortion or missing parts.

Take a screenshot only when a visual judgement is genuinely required, and then
one small JPEG — not a full-page capture.

## Common Mistakes

```
WRONG:
  ✗ Mixed backgrounds — some white, some gray, some lifestyle
  ✗ Inconsistent scale — one bottle fills the frame, another is tiny
  ✗ Using lifestyle images as primary product images (confusing)
  ✗ Blown highlights on glass bottles (no detail in the brightest areas)
  ✗ 500KB+ images slowing down product pages
  ✗ Same image used for every variant (color, size — looks lazy)
  ✗ No detail shots — just one front-facing image
  ✗ Watermarked or manufacturer-supplied images (looks dropshipped)
  ✗ A sibling format used as the hero — the range's shower cream, lotion or
    hair mist standing in for the body spray or eau de parfum
  ✗ Jewelry rendered at statement-piece scale — a 6 mm stud as large as a
    bracelet, a 30 mm hoop as large as a plate
  ✗ Any item under ~5 cm generated without a scale anchor
  ✗ "Macro photography" or "filling the frame" on a scale/lifestyle render
  ✗ An anchor that hides the product — a gold item on a gold coin

RIGHT:
  ✓ Every primary image: white background, consistent lighting, clean
  ✓ Products shown to scale — a 30ml looks smaller than an 80ml
  ✓ Jewelry and watches generated with a real-world anchor, then checked
    against it ("smaller than the coin")
  ✓ 6–8 images per product: front, back, angle, detail×2, packaging, lifestyle
  ✓ Proper exposure: highlights preserved, shadows open, details visible
  ✓ Optimized files (WebP, < 200KB for primary image)
  ✓ Unique image per variant (different size shown, different color shown)
  ✓ at least one in-use or lifestyle shot per product
  ✓ Original or AI-generated — never use supplier shots alone
  ✓ Read the format word on the label (SHOWER CREAM / BODY SPRAY / EDT) before
    accepting a hero image — same range, different product
```

## Critical Rules

- **White background consistency is non-negotiable** — if your catalog has 100 products, all 100 primary images need the same background, lighting, and scale.
- **6 images minimum per product** — front, back, angle, 2× detail, packaging. Lifestyle is bonus.
- **AI excels at lifestyle** — use `product_actualization` or `generate_gemini_image_validated` for scene imagery.
- **Optimize before uploading** — `resize_image` to platform dimensions, convert to WebP via media worker.
- **Consistent naming** — `[brand]-[product]-[view].webp`. Never `IMG_4829.jpg`.
- **Alt text on every image** — use `generate_image_alt_text_validated` before publishing.
- **No supplier images as primary** — they look generic and destroy brand trust. Use only as reference.

## What This Skill Does NOT Cover

- **Image generation techniques** — use `design-image-generation` for prompt engineering, model selection, and AI provider configuration.
- **Image optimization** — use `design-image-optimization` for format conversion, compression, responsive sizing, and alt text generation.
- **Social media publishing** — use `design-social-publishing` to post product images to Instagram, Facebook, and other platforms.
- **Brand identity creation** — use `design-brand-kit` for logo design, color palettes, and typography that define the visual brand context.
- **Product copywriting** — use `design-product-research` for product descriptions and marketing copy that accompanies product images.
- **Video product showcases** — use `design-video-creation` for product video content (unboxing, demos, short-form Reels).

## Cross-references

- Run **`design-image-generation`** for AI generation techniques — check your tool list for the Gemini image tool.
- Run **`design-image-optimization`** to resize, compress, and convert images — use `resize_image` (MCP).
- Run **`design-brand-kit`** to align product imagery with brand visual identity.
- Run **`design-product-research`** to understand the product before creating its visual story.
- Run **`design-seo-content`** for image SEO — filenames, alt text, and product page optimization.

### Verifying a cut-out — measure, don't ask

A captioning or vision tool will not answer technical QA ("is there white
inside the hoop?"); it slips back into marketing copy. Measure pixels instead.

- **Composite over magenta** (`#FF00FF`), never over a near-white canvas. A
  white box left by a failed cut-out is invisible on cream: three "no halo"
  caption checks passed on an image that had no transparency at all.
- **Count inside the product's bounding box.** Magenta means the background is
  showing through — the hole is cut; white means the cut-out failed. A pair of
  open hoops should read roughly 40–70% magenta; about 0% means nothing was cut.
- **Report the hole pass**, not just the final image: number of enclosed
  regions, total pixels, largest region. Two hoops should report two large
  regions.
- **Ask for the comparative judgement, not a percentage.** Caption models give
  unreliable "x% of frame width" answers; "smaller or larger than the coin" is
  stable enough to gate on.

Implementation traps that produced these numbers are recorded in the
`nv-digital-cloudways-wpcli` skill (Imagick and PHP behaviours on these hosts).
