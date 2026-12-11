=== NV oOS Media Studio ===

Contributors: vsamtani
Tags: image editor, layers, brand, media library, accessibility
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Layer-based image editor with brand-lock tokens, WCAG contrast checks, and provenance-stamped export to the Media Library.

== Description ==

Media Studio turns your Media Library into a layered canvas. Build a composition from existing images and text, mask the parts that matter, keep colours and type on-brand, and export a flattened image that carries a provenance record.

The workspace runs entirely on your server. Layers, masks, Brand Lock, the edit graph, export, and provenance are available as soon as the plugin is active. AI recipes extend the editor when a provider is configured, and sites that also run NV oOS unlock a wider recipe set and an assistant tool surface.

= What you get =

* **Layers.** Add raster images and text, reorder, duplicate, transform, set opacity, and undo/redo with a branchable history.
* **Masks.** Rectangle, brush, and lasso selection with invert and erase, saved as normal Media Library attachments.
* **Brand Lock.** Colour and font tokens with live WCAG 2.2 contrast checks. Works with the NV oOS Design System plugin when it is active, and falls back to a stored brand kit when it is not.
* **Edit graph.** Masters, compare, and branch, so an experiment never destroys an approved version.
* **Composite export.** GD renders the visible layers into a new Media Library image, runs the contrast audit, writes IPTC 2025.1 fields, records a SHA-256 of the exact bytes, and builds a `nvoos-canvas-c2pa/v1` manifest. If you supply a signing endpoint, the final bytes are sent there for a Content Credentials signature.
* **Proof view.** A plain-language summary of what produced the image: layers, operations, model, colours, and signature status.

= AI recipes (optional) =

Recipes appear when an image-capable provider is available.

* **With a provider configured under Settings → Connectors:** precise edit, cut-out, and recolour run through the WordPress AI Client. The plugin stores no API keys and talks to no provider until you run a recipe.
* **With NV oOS also active:** recipes expand to layer decomposition, object segmentation, depth and normal maps, layered SVG, and upscaling, plus an assistant tool surface.

The canvas is fully functional as soon as the plugin is active; recipes are an optional extension. If no provider is configured, the recipes panel explains how to add one and the rest of the canvas keeps working.

= Requirements =

* WordPress 6.7 or later.
* PHP 8.1 or later.
* The GD extension for composite export. Editing and saving documents works without it; export returns a clear message when GD is missing.
* Optional companions: an AI provider for recipes, and NV oOS or the NV oOS Design System plugin for the extended recipe set and shared brand tokens.

= Privacy =

The plugin does not collect telemetry and does not contact any server on its own. Two outbound paths exist and both are described under External services below. Provenance metadata records a hash of the instruction rather than the instruction itself.

== Screenshots ==

1. Layer canvas with image and text layers, the transform inspector, and the edit graph.
2. Draw a rectangle, brush or lasso mask; masks are stored as Media Library attachments.
3. Brand Lock checks every text layer against WCAG 2.2 AA and reports the contrast ratio.
4. The proof view records operations, contrast results, and the SHA-256 of the exported image.
5. The edit graph keeps approved masters, compares revisions, and branches a new document.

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

= Is the exported image marked as AI-generated? =

When a recipe produced or edited a layer, the export records IPTC 2025.1 AI fields and the composite manifest. The Proof view shows exactly what was recorded.

== Changelog ==

= 1.0.0 =
* First public release.
* Layer canvas with zoom, pan, undo/redo, and a layer inspector.
* Rectangle, brush, and lasso masks with server-side validation.
* Brand Lock tokens with WCAG 2.2 contrast checks.
* Edit graph with masters, compare, and branch.
* Composite export with IPTC 2025.1, SHA-256, and a C2PA-shaped manifest.
* Optional single-image AI recipes through the WordPress AI Client.
* Connects to NV oOS, when active, for the extended recipe set and assistant tools.

== Upgrade Notice ==

= 1.0.0 =
First public release.

== External services ==

This plugin contacts a server only when you ask it to.

**1. Your AI provider.** When you run a recipe, the prompt and the source image are sent to the provider configured under Settings → Connectors. The host, terms of service, and privacy policy are those of the provider you chose. This plugin does not select, proxy, or bill for that provider. If no provider is configured, no request is made.

**2. Your C2PA signing endpoint (optional).** If you set a signing URL in the plugin settings, the exported image bytes and their manifest are posted there to obtain a Content Credentials signature. The endpoint is supplied by you; the plugin does not ship or recommend one. If it is empty, export still succeeds and the manifest records that signing was not attempted.

No other hosts are contacted. There is no telemetry, no usage reporting, and no remote code loading.

== Source code ==

This plugin's source, tests and build configuration are public:

https://github.com/nvdigitalsolutions/nvoos-media-studio

It is maintained in the NV oOS monorepo and mirrored to that repository. The bundled JavaScript and CSS in `assets/dist/` are built from `src/` with:

`npm ci && npm run build`

Development files (`src/`, `tests/`, build configuration) are excluded from this distribution but are available at the URL above. The distributed bundles carry a license and source header.
