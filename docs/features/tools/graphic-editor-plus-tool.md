# Graphic Editor Plus Tool Documentation

## Overview

The Graphic Editor Plus tool is a comprehensive pro-level image editing tool that combines local operations with AI-powered features for professional graphic manipulation via natural language chat commands.

## Operations

### LOCAL OPERATIONS (Fast, No API Cost)

#### 1. Add Logo (`add_logo`)
Overlay a logo onto an image with content-aware placement, safe-zone insets, and duplicate-logo detection.

**Parameters:**
- `logo_attachment_id` or `logo_url`: Logo image source (required)
- `logo_position`: `auto`, `top-left`, `top-right`, `bottom-left`, `bottom-right`, or `center` - Default: `auto`
  - `auto` picks the calmest corner: AI vision (`analyze_image`) when a vision provider is configured, otherwise a local luminance/edge-density analysis of the four corner regions. Ties prefer `bottom-right`, then `top-left`, `bottom-left`, `top-right`.
- `logo_scale`: Scale relative to image width (0.05-0.5) - Default: 0.10. 0.05-0.10 matches the common 5-10% watermark sizing guidance.
- `logo_margin`: Extra margin in pixels from the edge - Default: 20. The effective margin is `max(logo_margin, safe inset)`.
- `logo_safe_inset`: Minimum clear distance in pixels from every edge. When omitted a safe zone is enforced automatically: **10% of the shorter side** on standard formats, and on vertical 9:16 formats (`height / width >= 1.5`) **12% of the height** top and bottom plus a wider right margin for the platform action stack. Set to `0` to disable the safe zone and use `logo_margin` alone (legacy pixel-accurate placement).
- `logo_brand_name`: Optional brand name the logo represents (e.g. `Pepe Jeans`). Used by the duplicate-logo check; defaults to the logo attachment title, alt text, and filename.
- `logo_vision_analysis`: Use AI vision when available to pick placement and detect existing logos - Default: `true`. Falls back silently to local corner analysis when vision is unavailable or fails.
- `logo_duplicate_check`: Skip the overlay when AI vision detects a matching logo/wordmark already embedded in the source image - Default: `true`. When skipped, the result returns the original attachment with `skipped: true`, `skip_reason: duplicate_logo`, and `duplicate_logo` details. Pass `false` to overlay anyway (the existing logo's corner is still treated as blocked during `auto` placement).

**Result highlights:** `logo_position` (resolved corner), `logo_safe_inset` (per-side insets), `coordinates`, `logo_width`, `logo_height`, and a `placement` object (`mode`, `source`: `vision` | `heuristic` | `explicit`, `vision_used`, `reason`, `corner_scores`, `existing_logos`, `blocked_corners`).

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

**Logo placement standards applied:**
These defaults follow widely published social-media design guidance (reviewed December 2026):
- Keep logos/text inside a safe zone of about **10% of the shorter side**; vertical full-screen formats (Stories/Reels/Shorts) need larger top/bottom margins (~250 px on a 1920 px-tall frame) and space on the right for the action stack ([KRA Digital](https://www.kradigital.com/blog/social-media-image-sizes/)).
- Corner logos/watermarks should be about **5-10% of the post width** (roughly 55-110 px on a 1080 px post) and stay in a consistent corner ([Barn Images](https://barnimages.com/blog/tips/adding-a-logo-to-social-media-graphics/), [UI Creative](https://uicreative.net/blog/adding-a-logo-to-social-media-pics-best-practices-editing-tips.html)).
- Prefer the **quietest corner** away from faces, product and existing text; top-left or bottom-right are the conventional attribution corners; clear space is an enforcement rule, not a decorative afterthought ([FindClout](https://findclout.com/blog/logo-placement-guidelines), [EvergreenFeed](https://www.evergreenfeed.com/blog/should-you-put-your-logo-on-social-media-posts-a-practical-guide/)).
- **Do not add a logo when the creative already carries the brand mark** (product packaging, embossed brand logos, title cards, or a baked-in wordmark); adding a second mark reads as duplication ([EvergreenFeed](https://www.evergreenfeed.com/blog/should-you-put-your-logo-on-social-media-posts-a-practical-guide/)).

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
Filter the tie-break order used by automatic logo placement when corner busyness scores are equal.

**Parameters:**
- `$preference` (array): Ordered corner names (default `array( 'bottom-right', 'top-left', 'bottom-left', 'top-right' )`)
- `$corner_scores` (array): Busyness score per corner (0 = calm, 10 = busy)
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
