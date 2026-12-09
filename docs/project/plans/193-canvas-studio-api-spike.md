# W0 spike — Gemini Interactions transport (Proposal 193)

> **Status:** harness + fixtures defined · **live-key verification pending**
> **Companion:** [`193-canvas-studio-implementation-plan.md`](193-canvas-studio-implementation-plan.md) §2
> **Research:** [`../proposals/193-canvas-studio-research.md`](../proposals/193-canvas-studio-research.md) §2

## Why this exists

The Interactions REST shape (`POST /v1beta/interactions`, `Api-Revision:
2026-05-20`, ordered `steps[] → model_output → content[]`) is implemented and
unit-tested against mocked responses. The remaining risk is WordPress-specific:

1. `wp_remote_post()` compatibility with the endpoint and headers.
2. The key's base URL (AI Studio vs Vertex/enterprise).
3. Decoding multi-block responses through `wp_remote_retrieve_body()`.
4. Exact upstream error bodies for mask, upscale, and interaction-id failures.
5. Whether `generateContent` accepts `imageConfig.imageSize`, `imageConfig.task`,
   and `background` (the fallback envelope).
6. The practical PHP memory ceiling for 4K/8K base64 bodies.

## How to run the spike

The implementation is already in `WP_MCP_AI_Gemini_Client::interaction_create()`.
The spike is a **verification** exercise, not new code.

### 1. Configure the transport

In `wp-config.php` (or a must-use plugin):

```php
define( 'GEMINI_API_KEY', '…' );
add_filter( 'wp_mcp_ai_gemini_interactions_enabled', '__return_true' );
```

### 2. Generate fixtures

Use WP-CLI with a real attachment and a real key:

```bash
# Text → image (1K)
wp eval '
  $client = new WP_MCP_AI_Gemini_Client();
  $result = $client->interaction_create( array(
    "model" => "gemini-nano-banana-3",
    "input" => "A ceramic mug on a linen table, soft window light",
    "response_format" => array( "type" => "image", "mime_type" => "image/png", "aspect_ratio" => "1:1", "image_size" => "1K" ),
  ) );
  var_export( is_wp_error( $result ) ? $result->get_error_code() . ": " . $result->get_error_message() : $result );
'
```

Repeat with:

| Fixture | Shape | Notes |
|---|---|---|
| `generate-1k.json` | Text → image | Confirm one `steps[]` image block |
| `edit-mask-2k.json` | Base + mask + text | Use `edit_gemini_image` with `mask_attachment_id` and `image_size: "2K"` |
| `decompose-4-layers.json` | 4 image blocks | `decompose_image_layers` with three layer names |
| `segment-2-objects.json` | 2 transparent PNGs | `segment_image_objects` with two objects |
| `svg-layering.json` | `image/svg+xml` + PNG preview | `vectorize_image_layers` |
| `upscale-8k.json` | 8K image + usage | `upscale_image_nano_banana` from a 2K source |
| `error-invalid-mask.json` | `400 INVALID_ARGUMENT` | Mask dimensions mismatch |
| `error-upscale-text.json` | `400 INVALID_ARGUMENT` | Text input to upscale |
| `error-expired-interaction.json` | `404/400` | Expired `previous_interaction_id` |

### 3. Capture the envelope

For each call record:

- HTTP status and `Content-Type`.
- The raw body (redact base64 image payloads; keep `usage`, `id`, block order,
  and error `status` / `message` / `details`).
- Wall time and peak PHP memory (`memory_get_peak_usage( true )`).
- Whether `steps[]` order matched the requested layer/object order.

### 4. Decide the transport

| Outcome | Decision |
|---|---|
| All operations work through `interactions` | Keep the opt-in flag; plan to default it on for Nano Banana 3 |
| `generateContent` also accepts `imageConfig`/`background` | Keep the fallback for edit/generate and use `interactions` for layers/SVG/8K |
| 8K fails through `wp_remote_post()` on the host | Route 8K through the media worker and keep 4K as the in-request ceiling |

## Decisions already locked by the mock tests

- Response parsing is ordered: `steps[]` → `model_output` → `content[]`; the
  convenience “last image” property is never used for multi-output operations.
- The request sends `x-goog-api-key`, `Content-Type: application/json`, and
  `Api-Revision: 2026-05-20`.
- Mask, background, size, and thinking-level validation happens **before** the
  request, so the upstream error bodies are a safety net, not the primary gate.
- The signer receives the composite manifest and the SHA-256 of the exact
  exported bytes; IPTC is written before signing.
