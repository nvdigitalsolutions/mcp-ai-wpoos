# W0 spike — Gemini Interactions transport (Proposal 193)

> **Status:** harness + fixtures defined · **live verification partial** — the generate path, both error envelopes, and `generateContent` `imageConfig` were confirmed against a live key on 2026-12-10 (see below)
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

## Live verification results (2026-12-10)

Run through `wp_remote_post()` from the `oos-wp` container against `models/gemini-nano-banana-3`
(one paid 1K image; every other probe returned a `400` and cost nothing).

| Probe | Result |
|---|---|
| `GET /v1beta/models` | Key is valid. `models/gemini-nano-banana-3` exists, advertising `generateContent`, `countTokens`, `batchGenerateContent`. **No model advertises an `interactions` method.** |
| `POST /v1beta/interactions` (empty body) | Route exists (`400`, not `404`). Envelope: `{error:{message, code:"invalid_request"}}`. |
| Same call without `Api-Revision` | Byte-identical response — the header is **not yet enforced**. |
| `interactions` 1K text→image | `200`. `object: "interaction"`, `service_tier: "standard"`, `usage.total_output_tokens: 1120`, `output_tokens_by_modality: [{modality:"image", tokens:1120}]`, `total_thought_tokens: 792`. |
| `steps[]` order | `[0] {type:"thought", signature:"<4.7 MB string>"}`, `[1] {type:"model_output", content:[{type:"image", mime_type, data}]}`. `model_output` is last; the thought step carries no `summary`. |
| `generateContent` `imageConfig` | Accepted and validated. `imageSize: "BOGUS-SIZE"` → `400 INVALID_ARGUMENT`: *“Supported values are: 1K, 2K, 4K, 8K, or '<width>x<height>' with positive integer dimensions.”* |
| `task:"upscale"` + `aspectRatio` | `400 INVALID_ARGUMENT`: *“aspect_ratio is not supported for upsampling; the output keeps the input image's aspect ratio.”* — confirms the research constraint. |

### Confirmed

- `normalise_interaction_response()`'s parser matches the live shape: it filters `model_output`,
  then reads `content[].type === 'image'` with `data` / `mime_type`, and skips the `thought` step
  because it has no `summary`.
- The response decodes cleanly through `wp_remote_retrieve_body()` + `json_decode()`.
- `generationConfig.imageConfig` works on `generateContent` too, so the fallback envelope is viable
  for generate/edit and the resolution ladder is not Interactions-only.
- **New capability:** `imageSize` also accepts arbitrary `'<width>x<height>'` dimensions, which the
  catalog and research do not currently record.

### Discrepancies against the implementation

1. **Error `code` is dropped on interactions failures.** `interaction_create()` reads
   `$decoded['error']['status']`, but the interactions endpoint returns `error.code` as a *string*
   (`"invalid_request"`) with no `status`. `error.message` is fine; the `WP_Error` data `code`
   arrives empty. `generateContent` uses the other envelope
   (`{error:{code:400, message, status:"INVALID_ARGUMENT"}}`), so both shapes now exist in the wild.
2. **`raw` retains the thought signature.** `normalise_interaction_response()` returns
   `'raw' => $response`, which keeps a ~4.7 MB signature string (observed at 1K) plus the base64
   image. Acceptable at 1K; at 4K/8K this is the PHP memory ceiling from item 6.
3. **`Api-Revision` is sent but unenforced**, so it cannot be relied on to pin the contract yet.

### Still unverified

Mask edit at 2K, layer decomposition, object segmentation, `svg_layering`, 8K upscale, and an
expired `previous_interaction_id`. Run the fixture table below before changing any defaults.

### Decision

Keep `wp_mcp_ai_gemini_interactions_enabled` **opt-in**. The generate path is proven, but the
multi-output operations that justify the transport (layers, segmentation, SVG, 8K) have not been
exercised, so the default must not flip yet.

---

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
