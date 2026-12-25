=== NV oOS Media Studio ===

Contributors: vsamtani
Tags: image editor, layers, brand, media library, accessibility
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.3
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Layer-based image editor with brand-lock tokens, WCAG contrast checks, and provenance-stamped export to the Media Library.

== Description ==

Media Studio turns your Media Library into a layered canvas. Build a composition from existing images and text, mask the parts that matter, keep colours and type on-brand, and export a flattened image that carries a provenance record.

The workspace runs entirely on your server. Layers, masks, Brand Lock, the edit graph, export, and provenance work as soon as the plugin is active. AI recipes extend the editor when a provider is configured, and sites that also run NV oOS unlock a wider recipe set and an assistant tool surface.

= What you get =

* **Layers.** Add raster images and text, reorder, duplicate, transform, set opacity, and undo/redo with a branchable history.
* **Masks.** Rectangle, brush, and lasso selection with invert and erase, saved as normal Media Library attachments.
* **Brand Lock.** Colour and font tokens with live WCAG 2.2 contrast checks. Works with the NV oOS Design System plugin when active, and falls back to a stored brand kit when it is not.
* **Edit graph.** Masters, compare, and branch, so an experiment never destroys an approved version.
* **Composite export.** GD renders the visible layers into a new Media Library image, runs the contrast audit, writes IPTC 2025.1 fields, records a SHA-256 of the exact bytes, and builds a `nvoos-canvas-c2pa/v1` manifest. A signing endpoint is optional.
* **Proof view.** A plain-language summary of what produced the image: layers, operations, model, colours, and signature status.

= AI recipes (optional) =

Recipes appear when an image-capable provider is available.

* **A provider under Settings → Connectors:** precise edit, cut-out, and recolour run through the WordPress AI Client. The plugin stores no API keys and contacts no provider until you run a recipe.
* **NV oOS also active:** recipes expand to layer decomposition, object segmentation, depth and normal maps, layered SVG, and upscaling, plus an assistant tool surface.

The canvas is fully functional as soon as the plugin is active; recipes are an optional extension. If no provider is configured, the recipes panel explains how to add one and the rest of the canvas keeps working.

= Requirements =

* WordPress 6.7 or later, PHP 8.1 or later.
* The GD extension for composite export. Editing and saving work without it; export returns a clear message when GD is missing.
* Optional: an AI provider for recipes, and NV oOS or NV oOS Design System for the extended recipe set and shared brand tokens.

== Privacy ==

Media Studio stores nothing about your visitors and sends nothing to the plugin author. There is no telemetry, no analytics, no usage reporting, and no tracking. The plugin does not load remote scripts, styles, fonts, or SDKs; every script and style it enqueues ships inside the plugin.

Outbound requests happen only when you configure and trigger one of the actions described under External services. Editing, masking, Brand Lock, export, and provenance work entirely on your server.

== Screenshots ==

1. Layer canvas with image and text layers, the transform inspector, and the edit graph.
2. Draw a rectangle, brush or lasso mask; masks are stored as Media Library attachments.
3. Brand Lock checks every text layer against WCAG 2.2 AA and reports the contrast ratio.
4. The proof view records operations, contrast results, and the SHA-256 of the exported image.
5. The edit graph keeps approved masters, compares revisions, and branches a new document.
6. The "Get NV oOS Complete" upsell card on the settings screen — the vendor checkout is optional; the plugin is complete without it.

== Installation ==

1. Upload the plugin directory to `/wp-content/plugins/`, or install the ZIP through **Plugins → Add New → Upload Plugin**.
2. Activate the plugin.
3. Add the `[nvoos_media_studio_app]` shortcode to a page, or use the Media Studio block.
4. Optional: configure an AI provider under **Settings → Connectors** to enable recipes.

== Frequently Asked Questions ==

= Does this plugin need an API key? =

No. If you want AI recipes, configure a provider once under **Settings → Connectors** — that is WordPress core's shared provider screen. The plugin never stores a key of its own.

= Can I use it without any AI provider? =

Yes. Layers, masks, Brand Lock, the edit graph, export, and provenance all work locally.

= Do I need NV oOS to use Media Studio? =

Media Studio is a complete editor on its own: layers, masks, Brand Lock, the edit graph, export, and provenance work as soon as it is active. If your site also runs NV oOS, Media Studio connects to it for the extended recipe set and assistant tools.

= Where are the canvas documents stored? =

In a private `nvoos_canvas` post type as schema `nvoos-canvas-doc/v1`. They are not publicly queryable and are not exposed as a REST collection to anonymous users.

= What happens if GD is not installed? =

Export returns an error naming the GD extension. You can still edit and save documents, and you can still download the original layers from the Media Library.

= Does it work with the NV oOS Design System plugin? =

Yes. When Design System is active, Brand Lock reads its token registry and brand kit, and uses its contrast auditor. When it is not, Media Studio uses a stored brand kit and the same WCAG formula locally.

= Does the plugin load remote scripts or track usage? =

No. Every script, style, and SDK ships inside the plugin. The media player renders only the media URL you supply and uses a locally bundled player; it loads no third-party player SDK and has no analytics or telemetry. The plugin never contacts a server on its own.

= Is the exported image marked as AI-generated? =

When a recipe produced or edited a layer, the export records IPTC 2025.1 AI fields and the composite manifest. The Proof view shows exactly what was recorded.

== Changelog ==

= 1.0.3 =
* New: optional NV oOS Complete purchase card on a new Media Studio settings page (vendor checkout API; no Stripe keys ship in the plugin).
* New: standalone MCP endpoint (`/mcp`) with read-only health, AI-capabilities, presets and models tools, plus `/.well-known/mcp` discovery documents.

= 1.0.2 =
* Security: canvas export now authorizes reference attachments before hashing them into the composite manifest.
* Security: the output pipeline saves derived images under a unique filename and never overwrites an existing file.

= 1.0.1 =
* Security: every attachment route now enforces per-object read access, including canvas operations and export.
* Privacy: AI alt text is opt-in and off by default; all external services are documented with terms and privacy links.
* Change: the media player uses native playback with a locally bundled hls.js; remote player SDKs are no longer loaded.
* Fix: PHP 8.4 compatibility, translation-readiness, and unnecessary core includes.

= 1.0.0 =
* First public release.
* Layer canvas with zoom, pan, undo/redo, and a layer inspector.
* Rectangle, brush, and lasso masks with server-side validation.
* Brand Lock tokens with WCAG 2.2 contrast checks.
* Edit graph with masters, compare, and branch.
* Composite export with IPTC 2025.1, SHA-256, and a C2PA-shaped manifest.
* Optional single-image AI recipes through the WordPress AI Client.
* Connects to NV oOS, when active, for the extended recipe set and assistant tools.
* Privacy: no remote scripts or SDKs; AI alt text is opt-in and documented under External services.

== Upgrade Notice ==

= 1.0.3 =
Adds an optional NV oOS Complete purchase card and a read-only MCP endpoint (/mcp). No configuration changes required.

= 1.0.2 =
Security hardening for derived image exports and canvas reference attachments.

= 1.0.1 =
Security and privacy hardening.

= 1.0.0 =
First public release.

== External services ==

Media Studio works offline for editing, masking, Brand Lock, export, and provenance. It contacts an external service only after you configure and trigger one of the actions below. There is no telemetry, no analytics, and no remote code loading.

**1. Your AI provider (optional).** Recipes run through the WordPress AI Client, which uses the provider you configure under **Settings → Connectors**. When you run a recipe, the instruction and the selected image are sent to that provider to generate the result. The provider's host, terms of service, and privacy policy are those of the provider you chose — for example OpenAI (https://openai.com/policies/terms-of-use/ and https://openai.com/policies/privacy-policy/) or Google (https://ai.google.dev/gemini-api/terms and https://policies.google.com/privacy). The plugin does not select, proxy, or bill for the provider, stores no API key, and makes no request until you run a recipe. When NV oOS is also active, the same rule applies to the provider configured there.

**2. AI alt text (opt-in, off by default).** If you explicitly request AI alt text for a generated image (the `alt_text` option, off by default), that generated image is sent to the provider described in item 1 to produce the description. Without that option the source image's alt text is copied instead and nothing is sent.

**3. Your C2PA signing endpoint (optional).** If you set a signing URL in the plugin settings, the exported image file, its public URL, its MIME type, and the manifest are posted there to obtain a Content Credentials signature. The endpoint is supplied by you; the plugin does not ship or recommend one. If it is empty, export still succeeds and the manifest records that signing was not attempted. Only HTTPS endpoints are used.

**4. Optional media-worker sidecar (self-hosted, off by default).** If — and only if — the site defines the `WP_MEDIA_WORKER_URL` constant, the **video** recipe posts the prompt, the clip duration, and an optional seed to that self-hosted sidecar. The sidecar is a separate Node.js component that is not bundled with this plugin; it forwards the prompt to a third-party video model host, currently Replicate (https://replicate.com/terms and https://replicate.com/privacy), to render the clip. The clip URL returned by the sidecar is shown in the editor and is not copied into your Media Library. When the constant is not defined, the video recipe is unavailable and no request is made.

**5. Media you play back.** The media player renders the media URL you supply (for example an MP4, WebM, or HLS URL from your own site or CDN). Your visitor's browser fetches that URL directly from the host you named; the plugin does not contact that host itself. Third-party platform embeds (YouTube, Vimeo, and similar) are handled by WordPress' own embed blocks, not by this plugin.

No other hosts are contacted.

**6. NV oOS Complete purchase (optional, user-initiated).** An optional "Get NV oOS Complete" card is shown on the plugin's own settings page while the Complete bundle is not active. This flow runs only after an explicit click: the vendor checkout API (`https://nvdigitalsolutions.com/wp-json/nvoos-checkout/v1`) receives the product id, site URL and addon version, and — after payment — the Stripe payment-intent id, buyer email/country and Terms-of-Service consent timestamp; `https://js.stripe.com/v3/` loads in the browser on demand when the purchase modal opens; after a successful purchase the NV oOS Complete ZIP is downloaded from the signed vendor URL (falling back to `github.com` releases). The free plugin is complete without any purchase. Terms: https://nvdigitalsolutions.com/terms-of-service — Refund policy: https://nvdigitalsolutions.com/refund-policy.

== Source code ==

This plugin's source, tests and build configuration are public:

https://github.com/nvdigitalsolutions/nvoos-media-studio

It is maintained in the NV oOS monorepo and mirrored to that repository. The bundled JavaScript and CSS in `assets/dist/` are built from `src/` with:

`npm ci && npm run build`

Development files (`src/`, `tests/`, build configuration) are excluded from this distribution but are available at the URL above. The distributed bundles carry a license and source header.
