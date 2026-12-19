# Graphic Editor Plus Tool Documentation

## Overview

The Graphic Editor Plus tool is a comprehensive pro-level image editing tool that combines local operations with AI-powered features for professional graphic manipulation via natural language chat commands.

## Operations

### LOCAL OPERATIONS (Fast, No API Cost)

#### 1. Add Logo (`add_logo`)
Overlay a logo onto an image with content-aware placement, safe-zone insets, a busyness-driven size ladder, solid-background detection with a clean-patch rescue, co-brand separation, and duplicate-logo detection.

**Parameters:**
- `logo_attachment_id` or `logo_url`: Logo image source (required)
- `logo_position`: `auto`, `top-left`, `top-center`, `top-right`, `middle-left`, `center`, `middle-right`, `bottom-left`, `bottom-center`, `bottom-right`, or `custom` - Default: `auto`
  - `auto` runs a **content-aware candidate search** over 25 logo boxes — the 9 canonical anchors (corners, edge midpoints, centre) plus the remaining points of a 5x5 grid across the safe rectangle — instead of only testing preset corners. Every candidate box is scored on three local signals: clutter (brightness contrast + edge energy inside the box), logo-box collision (share of the actual logo box whose luminance departs from the box median — a headline letter, product edge or wordmark cutting through the logo) and WCAG contrast between the logo colour and the box background; interior spots carry a small penalty so the logo prefers the safe perimeter unless an interior spot is clearly cleaner. AI vision (`analyze_image`, when configured) biases the choice: blocked corners are skipped, a vision `recommended_corner` and `corner_scores` nudge their anchors, and a vision `recommended_anchor` (fractional x/y) is scored as an extra candidate. Reserved anchors are skipped and, for a `primary` logo, their horizontal mirror gets a symmetry bonus (`logo_role: secondary` skips it and prefers the lower perimeter). Ties prefer `bottom-right`, then `top-left`, `bottom-left`, `top-right`, then the edge midpoints.
- `logo_anchor`: Object `{"x": 0..1, "y": 0..1}` used with `logo_position: "custom"` — fractions of the available travel inside the safe area (0 = flush with the left/top safe edge, 1 = flush with the right/bottom safe edge). The safe inset is still honoured.
- `logo_role`: `primary` (default) or `secondary` — the logo's place in the brand hierarchy. `primary` is the featured/vendor brand: keeps the requested size and neutral content-aware placement. `secondary` is a supporting stockist, retailer or attribution signature: starts **25% smaller** (0.75× `logo_scale`; partner-logo guidance keeps secondary marks 25–40% smaller than the primary), prefers the **quiet lower perimeter** and **does not take the mirror-lockup bonus**, so the featured brand stays the visual highlight. In `auto` placement the secondary role follows a lower-perimeter anchor policy: the bottom-row anchors (`bottom-right`, `bottom-left`, `bottom-center`) are tried at the **4.5:1 contrast target** and then at the **3:1 non-text floor** *before* any top-row or interior anchor, so the signature stays on the footer even when only floor contrast is available there; if nothing on the bottom passes, the remaining anchors are tried (top-row anchors still carry +0.35 cost and interior anchors +0.2) and the full grid is the final fallback. Add the primary logo first, then pass its anchor in `logo_reserved_corners` for the secondary mark.
- `logo_scale`: Scale relative to image width (0.05-0.5) - Default: 0.10. 0.05-0.10 matches the common 5-10% watermark sizing guidance; larger display marks (0.15-0.20) are stepped down automatically by the busyness-driven size ladder in `auto` placement. For a `secondary` role the ladder starts from 0.75× `logo_scale`. The result's `logo_scale` (and `placement.scale_used`) reports the effective scale actually applied.
- `logo_size_ladder`: In `auto` placement, step the logo down a busyness-driven size ladder — 100% → 83% → 75% of the role-adjusted `logo_scale` (e.g. 216 → 180 → 162 px on a 1080 px canvas for a primary logo) — and keep the largest rung whose best anchor passes the legibility gates: logo-box collision ≤ 10% of the box, clutter score ≤ 4.5/10, and WCAG contrast ≥ 4.5:1 preferred with a 3:1 non-text floor. Explicit positions keep the requested size (after any `logo_role` size factor). Default: `true`. Set `false` to lock the requested size.
- `logo_margin`: Extra margin in pixels from the edge - Default: 20. The effective margin is `max(logo_margin, safe inset)`.
- `logo_safe_inset`: Minimum clear distance in pixels from every edge. When omitted a safe zone is enforced automatically: **10% of the shorter side** on standard formats, and on vertical 9:16 formats (`height / width >= 1.5`) **12% of the height** top and bottom plus a wider right margin for the platform action stack. Set to `0` to disable the safe zone and use `logo_margin` alone (legacy pixel-accurate placement).
- `logo_brand_name`: Optional brand name the logo represents (e.g. `Pepe Jeans`). Used by the duplicate-logo check; defaults to the logo attachment title, alt text, and filename.
- `logo_vision_analysis`: Use AI vision when available to pick placement and detect existing logos - Default: `true`. Falls back silently to the local content-aware candidate analysis when vision is unavailable or fails.
- `logo_duplicate_check`: Skip the overlay when AI vision detects a matching logo/wordmark already embedded in the source image - Default: `true`. When skipped, the result returns the original attachment with `skipped: true`, `skip_reason: duplicate_logo`, and `duplicate_logo` details. Pass `false` to overlay anyway (the existing logo's corner is still treated as blocked during `auto` placement).
- `logo_reserved_corners`: Array of anchors already taken by another logo (e.g. the house logo added in a previous call; any of the 9 canonical anchors). `auto` skips them and, for a `primary` logo, gives the horizontal mirror a symmetry bonus so two logos of equal standing form a balanced lockup — house mark top-left, brand mark top-right at the same height. A `secondary` logo ignores the mirror bonus and settles on the quiet lower perimeter instead. A vision `recommended_corner` on a reserved anchor is ignored.
- `logo_allowed_anchors`: Array of anchors that restricts the `auto` search to an art-direction whitelist while the busyness-driven size ladder and legibility gates still run. Each entry is a **named anchor** (`top-left`, `top-center`, `top-right`, `middle-left`, `center`, `middle-right`, `bottom-left`, `bottom-center`, `bottom-right`) or a **fractional key** `"x,y"` in 0..1 fractions of the safe travel, matching the 5x5 grid (e.g. `"0.75,0.00"` is the top-right grid point; any other fraction is scored as an extra candidate). Reserved and vision-blocked anchors are skipped unless every allowed anchor is unavailable (an explicit pin then wins). Each rung is evaluated only at the allowed anchors: the largest rung whose allowed anchor passes the gates wins; if no allowed anchor passes, the lowest-cost rung at the allowed anchors is used (`scale_reason: "lowest_cost"`). A whitelist replaces the default 25-spot grid search (and for a `secondary` role still tries allowed bottom-row anchors before the rest). Use it to pin the vendor brand lane (e.g. `["top-right"]`) or a clean grid spot (e.g. `["0.75,0.00"]`) while leaving the size ladder dynamic.
- `logo_avoid_boxes`: Array of bounding boxes (source-image pixels) of logos or wordmarks already on the artwork — typically the `coordinates`, `logo_width` and `logo_height` returned by the previous `add_logo` call for the vendor brand logo. Each entry is `{x, y, width, height, anchor_key?}` where `anchor_key` is the anchor the mark was placed at (e.g. `top-center`, `bottom-left`, or a fractional key). `auto` placement rejects candidates that overlap an avoid box, or that share a row with one (vertical overlap ≥ 35% of the smaller box height) unless the two anchors form a **symmetric corner pair** (`top-left`/`top-right` or `bottom-left`/`bottom-right`) with at least one logo-height of horizontal clear space between the boxes. Any other same-row side-by-side pair is rejected, so co-brands are never placed ad hoc beside each other; `placement.separation` reports `enforced` (boxes respected), `relaxed` (no candidate survived the rule, so the full pool was restored) or `none` (no avoid boxes supplied).

**Solid-background detection and clean-patch rescue:** in `auto` placement the tool samples a border-median background colour and measures how much of the image sits within 12/255 per channel of it. A **whole** solid background needs every edge strip ≥ 90% near-background with a flat border (mean deviation ≤ 1.5, which textured paper fails); a **partial** solid background needs ≥ 35% coverage, two solid corners (≥ 90% share) or one solid edge. The report is returned in `placement.background` (`kind`: `whole` | `partial` | `none`, `bg_rgb`, `coverage`, `edges`, `flatness`, `corners`, `solid_corners`, `top_run`, `bottom_run`, `sample_step`). When the background is `whole` or `partial`, no `logo_allowed_anchors` whitelist is set and the chosen box still collides with content (> 2% collision), the **solid-patch rescue** trades it for the lowest-cost box at the selected rung whose collision is ≤ 2% and that passes the 4.5:1 legibility gates — a `secondary` mark stays on the bottom row when a clean bottom-row box exists — sets `placement.solid_zone: true`, and records the reason. This keeps packshots and solid-colour frames clean instead of placing a logo over a product edge.

**Result highlights:** `logo_position` (resolved anchor name — `custom` when the best box is a non-canonical grid point), `logo_anchor` (`{x, y}` fraction when applicable), `logo_role` (resolved role), `logo_scale` (effective scale after the role factor and size ladder), `logo_safe_inset` (per-side insets), `coordinates`, `logo_width`, `logo_height`, and a `placement` object (`mode`, `source`: `vision` | `heuristic` | `explicit`, `vision_used`, `role`, `reason`, `anchor`, `anchor_key`, `allowed_anchors` — the whitelist keys when `logo_allowed_anchors` was supplied, `anchor_policy`: `grid` (default 25-spot search) | `role` (secondary lower-perimeter policy) | `allowed` (`logo_allowed_anchors` whitelist), `separation`: `none` | `enforced` | `relaxed`, `solid_zone`: `true` when the solid-patch rescue moved the mark, `background`: solid-background detection report or `null`, `corner_scores`, `contrast_scores`, `conflict_scores`, `candidate_scores` — the five best candidates with cost, contrast and conflict, `candidates_evaluated`, `reserved_corners`, `existing_logos`, `blocked_corners`, `scale_requested`, `scale_role_factor`, `scale_used`, `scale_reason`: `gates_met` | `contrast_floor` | `lowest_cost` | `null`, and `scale_ladder`: one entry per rung tried with `scale`, `width`, `height`, `anchor`, `cost`, `contrast`, `conflict`, `busyness`, `passed` and `chosen`). `contrast_scores` holds the measured WCAG contrast ratio per corner, `conflict_scores` the logo-box collision share (0–1), and `corner_scores` the composite placement cost (lower is better).

**Example:**
```json
{
  "operation": "add_logo",
  "attachment_id": 123,
  "logo_attachment_id": 456,
  "logo_brand_name": "Pepe Jeans",
  "logo_position": "auto",
  "logo_scale": 0.1
}
```

**Chat Examples:**
- "Add the brand logo to this product shot" (auto placement, safe inset, duplicate check)
- "Add logo to bottom-left corner" (explicit corner, still inset from the edge)
- "Place logo at top-right with 30px margin"
- "Add watermark to center"
- "Pin the logo at an exact spot" (`logo_position: "custom"` with `logo_anchor: {"x":0.5,"y":1}`)

**Logo placement standards applied:**
These defaults follow widely published social-media design guidance (reviewed December 2026):
- Keep logos/text inside a safe zone of about **10% of the shorter side**; vertical full-screen formats (Stories/Reels/Shorts) need larger top/bottom margins (~250 px on a 1920 px-tall frame) and space on the right for the action stack ([KRA Digital](https://www.kradigital.com/blog/social-media-image-sizes/)).
- Corner logos/watermarks should be about **5-10% of the post width** (roughly 55-110 px on a 1080 px post) and stay in a consistent corner ([Barn Images](https://barnimages.com/blog/tips/adding-a-logo-to-social-media-graphics/), [UI Creative](https://uicreative.net/blog/adding-a-logo-to-social-media-pics-best-practices-editing-tips.html)).
- Prefer the **quietest area** (usually a corner or edge midpoint) away from faces, product and existing text; top-left or bottom-right are the conventional attribution corners; clear space is an enforcement rule, not a decorative afterthought ([FindClout](https://findclout.com/blog/logo-placement-guidelines), [EvergreenFeed](https://www.evergreenfeed.com/blog/should-you-put-your-logo-on-social-media-posts-a-practical-guide/)).
- Place **what the eye skips**: logo-placement analysis uses saliency/attention prediction to keep marks out of the busiest, most looked-at regions, and visible-watermarking research embeds marks in low-importance regions where they interfere least — so the tool scores candidate boxes across the safe area for the calmest, highest-contrast spot instead of hard-coding one corner ([Brand visibility in packaging — Springer](https://link.springer.com/article/10.1007/s42452-025-07043-9)).
- **Do not add a logo when the creative already carries the brand mark** (product packaging, embossed brand logos, title cards, or a baked-in wordmark); adding a second mark reads as duplication ([EvergreenFeed](https://www.evergreenfeed.com/blog/should-you-put-your-logo-on-social-media-posts-a-practical-guide/)).
- **Legibility comes first**: logos and graphical objects should meet the WCAG 2.1 non-text contrast minimum of **3:1** against what sits behind them; if the logo colour disappears into a corner (or a headline/product edge crosses the logo box) move to another corner or use a white knockout variant ([LogoToUse](https://www.logotouse.com/post/brand-logo-guidelines-designers-should-know)).
- **Balance and symmetry for equal partners**: two logos of equal standing are balanced at the same height and inset in opposite corners (house mark top-left + brand mark top-right); use `logo_reserved_corners` for the second logo so placement stays dynamic without stacking both marks in one corner ([Kreafolk](https://kreafolk.com/blogs/articles/balance-logo-design), [FindClout](https://findclout.com/blog/logo-placement-guidelines)).
- **Brand hierarchy when standing is not equal**: the featured/vendor brand is the hero of the ad and stays larger and more prominent; a retailer, stockist or attribution mark acts as a signature, **25–40% smaller** in a secondary/footer position — never an equal lockup ([LogoToUse — company logos](https://www.logotouse.com/post/how-to-use-company-logos-in-presentations), [Meta — Partnering with Meta](https://www.meta.com/en-gb/brand/resources/meta/partnering-with-meta/)). `logo_role: "secondary"` applies this in the tool: 0.75× scale, the bottom-row anchors are evaluated at the 4.5:1 target and then the 3:1 floor before any top-row anchor (so the signature stays on the footer even at floor contrast), no mirror bonus, and a vision prompt that asks for a quiet lower corner.
- **Art-direction pins stay dynamic**: when a lane is reserved for art direction, use `logo_allowed_anchors` (named anchors or fractional grid keys such as `"0.75,0.00"`) instead of a hard `logo_position` — the search is restricted to the whitelist while the busyness-driven size ladder and legibility gates still choose the largest legible rung at that anchor.
- **Co-brand clear space, not side-by-side stacking**: partner-logo guidance keeps a defined clear space around every mark (often the height of the primary mark's logotype) and forbids ad-hoc side-by-side partner lockups; equal-standing marks pair in symmetric corners, and a vendor brand plus a retailer signature sit on separate rows ([Red Hat — co-branding](https://www.redhat.com/en/about/brand/standards/co-branding), [GitLab — branded lockups](https://design.gitlab.com/brand/logo), [Brandfolder — co-branding](https://brandfolder.com/resources/co-branding/), [Inkbot — co-branding guidelines](https://inkbotdesign.com/co-branding-guidelines/)). `logo_avoid_boxes` applies this: pass the vendor brand box and the tool rejects same-row candidates unless they are a spaced symmetric corner pair.
- **Solid backdrops get clean patches**: product packshots and solid-colour frames have flat, low-noise areas that a logo can occupy without a collision; solid-background detection (`placement.background`) and the clean-patch rescue (`placement.solid_zone`) move the mark there instead of over a product edge, the same principle as background-extension/retouch workflows that rebuild clean space around a product ([remove.bg — background extension](https://www.remove.bg/b/background-extension-guide)).
- **Size ladder for busy artwork**: when the requested logo size cannot find a clean, legible box, step the mark down instead of forcing an unreadable overlay — the tool scores the requested `logo_scale` and two smaller rungs (×0.83 and ×0.75; e.g. 216 → 180 → 162 px on a 1080 px canvas) and keeps the largest rung whose best anchor passes the gates (collision ≤ 10%, clutter ≤ 4.5/10, WCAG contrast ≥ 4.5:1 preferred with a 3:1 floor). The 4.5:1 target follows WCAG 2.1 AA text contrast (logos usually contain a wordmark), and the 3:1 floor follows SC 1.4.11 non-text contrast for graphical objects ([W3C — Contrast (Minimum) 1.4.3](https://www.w3.org/WAI/WCAG21/Understanding/contrast-minimum.html), [W3C — Non-text Contrast 1.4.11](https://www.w3.org/WAI/WCAG21/Understanding/non-text-contrast.html)). When no rung passes, the lowest-cost rung is used and ties keep the larger size, so clean frames never shrink.

The previous 20 px flush-to-edge placement and 15% default scale did not meet these standards, which caused logos to hug the top/bottom edge and duplicate brand marks already present in supplied artwork.

#### 2. Resize Graphic (`resize_graphic`)
Smart resize with format conversion and quality control.

**Parameters:**
- `target_width`: Width in pixels (optional if height provided)
- `target_height`: Height in pixels (optional if width provided)
- `output_format`: Format (png, jpg, webp) - Default: png
- `maintain_ratio`: Preserve aspect ratio - Default: true
- `quality`: Quality for JPG/WebP (1-100) - Default: 90

**Example:**
```json
{
  "operation": "resize_graphic",
  "attachment_id": 123,
  "target_width": 1920,
  "target_height": 1080,
  "output_format": "webp",
  "quality": 90
}
```

**Chat Examples:**
- "Resize to 1920x1080"
- "Resize to 800px wide and convert to JPG"
- "Make it 500px tall, maintain aspect ratio"

#### 3. Expand Scene (`expand_scene`)
Expand the canvas of an image in any direction with customizable background color.

**Parameters:**
- `expand_direction`: Direction to expand (all, top, bottom, left, right, horizontal, vertical) - Default: all
- `expand_pixels`: Number of pixels to expand - Default: 50
- `background_color`: Background color as hex (e.g., #FF0000) or "transparent" - Default: transparent

**Example:**
```json
{
  "operation": "expand_scene",
  "attachment_id": 123,
  "expand_direction": "all",
  "expand_pixels": 100,
  "background_color": "#FFFFFF"
}
```

**Chat Examples:**
- "Expand canvas by 100 pixels on all sides with white background"
- "Add 50px transparent border to the left"
- "Expand horizontally by 75 pixels"

### AI-POWERED OPERATIONS (Intelligent, Using Gemini)

#### 4. AI Enhance (`ai_enhance`)
AI-powered photo enhancement with automatic quality improvements.

**Parameters:**
- `prompt`: Enhancement instructions (required)
- `model`: Gemini model - Default: gemini-2.0-flash-exp
- `aspect_ratio`: Aspect ratio - Default: 1:1

**Example:**
```json
{
  "operation": "ai_enhance",
  "attachment_id": 123,
  "prompt": "enhance brightness and contrast"
}
```

**Chat Examples:**
- "Enhance brightness and contrast"
- "Improve lighting and details"
- "Make the colors more vibrant"

#### 5. AI Style (`ai_style`)
Transform image style using AI (watercolor, sketch, artistic effects).

**Parameters:**
- `prompt`: Style transformation instructions (required)
- `model`: Gemini model - Default: gemini-2.0-flash-exp
- `aspect_ratio`: Aspect ratio - Default: 1:1

**Example:**
```json
{
  "operation": "ai_style",
  "attachment_id": 123,
  "prompt": "convert to watercolor painting"
}
```

**Chat Examples:**
- "Make it look like a watercolor painting"
- "Convert to pencil sketch"
- "Apply oil painting effect"

#### 6. AI Background (`ai_background`)
Remove or modify background with intelligent subject preservation.

**Parameters:**
- `prompt`: Background modification instructions (required)
- `model`: Gemini model - Default: gemini-2.0-flash-exp
- `aspect_ratio`: Aspect ratio - Default: 1:1

**Example:**
```json
{
  "operation": "ai_background",
  "attachment_id": 123,
  "prompt": "remove background and make transparent"
}
```

**Chat Examples:**
- "Remove background"
- "Change sky to sunset"
- "Make background transparent"

#### 7. AI Retouch (`ai_retouch`)
General AI-powered retouching and editing.

**Parameters:**
- `prompt`: Retouching instructions (required)
- `model`: Gemini model - Default: gemini-2.0-flash-exp
- `aspect_ratio`: Aspect ratio - Default: 1:1

**Example:**
```json
{
  "operation": "ai_retouch",
  "attachment_id": 123,
  "prompt": "remove blemishes and smooth skin"
}
```

**Chat Examples:**
- "Remove blemishes"
- "Fix lighting issues"
- "Clean up the background"

## Technical Details

### Architecture
- **Extends**: `WP_MCP_AI_Tool_Image_Base`
- **Tool Slug**: `graphic_editor_plus`
- **Capability Flags**: `requires-capability`, `write`, `mixed-mode`, `idempotent`, `performance-impact`, `pro-tool`
- **Pro Tool**: Only available in full version (not base version)

### Image Editor Support
Local operations automatically use the best available image editor:
- **ImageMagick**: Used when available (Cloudways, modern hosting) - Superior quality and performance
- **GD**: Fallback for compatibility - Works on all PHP installations

### AI Integration
AI operations use the Gemini client for intelligent image transformations:
- Requires Gemini API key configuration
- Automatic base64 encoding of source images
- Result images stored as WordPress attachments

### Authentication & Permissions
- Requires user authentication (user_id or token)
- Requires `upload_files` capability
- Multisite compatible with proper blog membership checks

## Use Cases

### Logo Placement
- Add watermarks to images
- Brand photos with company logos
- Add copyright marks to content

### Format Conversion
- Convert PNGs to JPG for smaller file sizes
- Convert to WebP for modern browsers
- Resize and convert in one operation

### AI Enhancement
- Automatically improve photo quality
- Apply artistic styles
- Professional retouching without manual editing

### Background Operations
- Remove backgrounds for product photos
- Change scene backgrounds
- Create transparent PNGs

## Testing

The tool includes comprehensive unit tests covering:
- All 7 operations
- Authentication and permissions
- Parameter validation
- Error handling
- Position calculations
- Helper methods

Run tests with:
```bash
composer run test -- --filter=WP_MCP_AI_Graphic_Editor_Plus_Test
```

## Filters

### `wp_mcp_ai_graphic_editor_logo_vision_enabled`
Enable or disable AI-vision analysis for `add_logo` (defaults to the `logo_vision_analysis` argument, which defaults to `true`).

**Parameters:**
- `$enabled` (bool): Whether vision analysis may run
- `$arguments` (array): Tool arguments

### `wp_mcp_ai_graphic_editor_logo_corner_preference`
Filter the tie-break order used by automatic logo placement when candidate scores are equal (applied as a tiny bias to the corner anchors in the candidate grid, and as the preference order of the legacy `choose_best_corner()` selector).

**Parameters:**
- `$preference` (array): Ordered corner names (default `array( 'bottom-right', 'top-left', 'bottom-left', 'top-right' )`)
- `$corner_scores` (array): Placement cost per corner (lower is better)
- `$blocked` (array): Corners excluded because a logo, face, product or text already occupies them

### `wp_mcp_ai_graphic_editor_plus_add_logo_result`
Filter the add logo operation result.

**Parameters:**
- `$result` (array): Result array
- `$arguments` (array): Tool arguments

### `wp_mcp_ai_graphic_editor_plus_resize_result`
Filter the resize graphic operation result.

**Parameters:**
- `$result` (array): Result array
- `$arguments` (array): Tool arguments

### `wp_mcp_ai_graphic_editor_plus_ai_result`
Filter the AI operation result.

**Parameters:**
- `$result` (array): Result array
- `$arguments` (array): Tool arguments

## Integration

### With Chat
The tool integrates seamlessly with the chat interface. Users can use natural language:
- "Add logo to bottom-left" → Automatically calls `add_logo` operation
- "Resize to 1920x1080 PNG" → Automatically calls `resize_graphic` operation
- "Remove background" → Automatically calls `ai_background` operation

### With REST API
Direct tool execution via REST API:
```bash
POST /wp-json/mcp-ai/v1/tools
{
  "tool": "graphic_editor_plus",
  "arguments": {
    "operation": "add_logo",
    "attachment_id": 123,
    "logo_attachment_id": 456
  }
}
```

## Future Enhancements

### Planned Features
- **Advanced Expand Scene**: AI-powered intelligent outpainting for seamless scene expansion
- **Batch Operations**: Process multiple images in one call
- **Preset Templates**: Save commonly used operation configurations
- **Advanced Compositing**: Layer multiple images with blend modes

### Potential AI Operations
- **AI Upscale**: Increase resolution using AI
- **AI Restoration**: Restore old/damaged photos
- **AI Color Grading**: Professional color correction
- **AI Object Removal**: Remove unwanted objects intelligently

## Implementation Status

- ✅ **Phase 1 Complete**: Local operations (add_logo, resize_graphic)
- ✅ **Phase 2 Complete**: AI-powered operations (ai_enhance, ai_style, ai_background, ai_retouch)
- ✅ **Phase 3 Complete**: Canvas expansion (expand_scene) with both transparent and solid color backgrounds
