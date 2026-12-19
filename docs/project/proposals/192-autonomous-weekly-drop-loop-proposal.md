# Proposal 192 — Autonomous Weekly Drop Loop (Dapper Jamaican)

- **Date:** 2026-12-08
- **Status:** 📝 Proposed — research and live verification complete; the Printful connection is created and verified, and **DeepSeek is enabled and verified** (442 ms, 2 models: `deepseek-flash`, `deepseek-v4-pro`). No loop has been run and no toolkit has been enabled.
- **Targets:** `cms.dapperjamaican.com` (Cloudways server `1099434`, app `rkrceaapez`, plugin `nvdigital-open-operator-system-oos-complete` 1.2.31). Everything here is **site configuration and content policy** — no plugin code changes are proposed.
- **Companions:** [Proposal 185 — POD storefronts and the Printful integration](./185-print-on-demand-storefront-and-printful-integration-plan.md) · [Proposal 129 — Outreach, CRM and pre-send hardening](./129-outreach-crm-sellbird-hardening-proposal.md) · skills `design-campaign-orchestration`, `design-social-publishing`, `design-email-marketing`, `design-image-generation`, `design-product-research`, `design-pro-schedule-manager`, `design-pro-workflow-builder`.
- **Supersedes:** the standalone runbook drafted earlier in this session (`docs/project/plans/2026-12-dapper-jamaican-autonomous-drop-loop.md`), which this proposal replaces.

---

## 0. Executive summary

Turn one WordPress site into a **self-running weekly apparel label**: every week it researches what is happening that is relevant to Jamaica, curates a Top 10, produces a print-ready graphic for each, and lists each design in **five colours chosen to suit that graphic with a ten-purchase quota and no reprints** — then announces the drop on social and by email and answers support mail.

The plugin already ships every primitive this needs — research, image generation, product creation, Printful mockups, social publishing, email, schedules, approvals, cost caps. What is missing is not capability but **configuration and a policy layer**: on 2026-12-08 the site had **42 of 42 Pro toolkits disabled, every AI provider disabled, and 0 pending orders**.

This proposal is deliberately narrow about *how* the work is done, because one verified fact forces the architecture:

> **Printful's public API cannot create products on a WooCommerce-linked store.**
> `POST /store/products` → `400 "only applies to Manual Order / API platform"`.
> The ecommerce resource is `GET`-only (`405` on POST).
> **Orders, the mockup generator and file upload are writable.**

So the loop is **inverted**: create the product in WooCommerce, and let Printful print only when an order is paid. That single decision is what makes "ten purchases, no reprints" both enforceable and legally clean.

**Recommendation:** ship in three presets — **Creative-Only** (week 1) → **Draft-First** (weeks 2–5) → **Auto-Publish Safe Subset** — gated by a deny-list, a cost cap, and a human approval queue that already exists in the plugin.

---

## 1. Verified findings (2026-12-08)

Everything in this section was measured on the live site, not read from docs.

### 1.1 Site state

| Surface | Measured |
|---|---|
| `siteurl` / `home` | `https://cms.dapperjamaican.com` (both) |
| Plugin | complete build, **active**, `Version: 1.2.31` |
| Pro toolkits | **42 of 42 disabled** (`wp mcp-ai toolkit list`) |
| AI providers | **DeepSeek enabled and verified** (`deepseek_api_key` + `enable_deepseek`; `provider test` → 442 ms, 2 models). **No image provider yet** — designs still need OpenAI or Gemini. |
| Assistants | **7** — Orchestrator `4133`, Research Operative `4134`, Unstructured Parser `4135`, Content Drafter `4136`, SEO & Compliance Auditor `4137`, Publisher `4138`, Assistant Builder `4139` |
| WooCommerce | **21 products**, 6 categories, **0 orders**, HPOS off (`woocommerce_custom_orders_table_enabled = no`) |
| Payments | Stripe gateway active |
| Mail | `wp-mail-smtp` active; **no Newsletter plugin** |
| Social | `facebook-for-woocommerce` active (catalog sync only — no publishing credentials configured) |
| Printful (Woo plugin) | `printful-shipping-for-woocommerce` **2.2.12**, active |

The existing catalogue is themed T-shirt collections: *Art Deco* (4), *Enter the Anime* (2), *Feel the Riddim* (3), *Island Tech* (2), *Jamaican Classic* (5), *Likkle Pickney* (5). Example: product `3950` "Short-Sleeve Reggae Party T-Shirt", variable, **70 variations** (14 colours × 5 sizes), 15 images, $22.50, `manage_stock = false`.

### 1.2 The Printful API constraint (the finding that sets the architecture)

Connection now exists: `conn_iiiydliubarl` → store **`13477166` "Dapper Jamaican"** (`type=woocommerce`), auth `bearer`, enabled.

| Endpoint | Result | Meaning |
|---|---|---|
| `GET /sync/products` | **21 products**, names match the 21 Woo products | read OK |
| `GET /products` (catalog) | **598 blanks** | read OK |
| `POST /store/products` | **400** "only applies to Manual Order / API platform" | **create blocked** |
| `POST /sync/products` | **405** ("resource only accepts GET") | create blocked |
| `POST /orders` | **400** "missing order element" | **writable** ✅ |
| `POST /mockup-generator/create-task/{id}` | **400** "No variant IDs provided" | **writable** ✅ |
| `POST /files` | **400** "file element is not array" | **writable** ✅ |

The 400s are *validation* errors, not authorisation errors — they prove the endpoint accepts this token and store context.

Corroborated by Printful's own help centre ("How do I create and use a manual order / API store?") and multiple community reports of the same 400.

**Consequence:** a POD catalogue cannot be pushed into Printful on this store type. The fulfilment path must be order-time.

### 1.3 Relationship to Proposal 185

Proposal 185 already owns the **storefront/fulfilment** work for this site (client hardening, webhook receiver, catalog integrity, structured data, size guides). Its §2.3 recorded that the credential was an owner action, and its **Phase 0 remained blocked on a token reissue**.

**Phase 0 is now unblocked**: a working token was issued, a `printful` connection was created in NV oOS, and the store was confirmed. This proposal therefore **does not re-open** 185's phases. It covers the layer 185 does not: the *editorial and commercial cycle* that decides what the catalogue contains each week.

Two corrections to 185 worth folding back:
- It cites Cloudways app `3853318`; the live site is app **`rkrceaapez`** on server `1099434` (confirmed via `siteurl`). The app id in 185 is stale or refers to a prior environment.
- The Woo plugin's `printful_store_id = 19198132` is **not** the API store id. The API reports **`13477166`**. Using the former as `X-PF-Store-Id` returns 401 against store-scoped resources. The connection is pinned to `13477166`.

### 1.4 Defects found in the plugin while connecting

These are recorded here and should be filed; none blocks this loop, but each is a silent-failure trap for the next operator.

1. `wp mcp-ai connection create --type=<type>` is **discarded**. `WP_MCP_AI_Pro_Remote_Site_Manager::save_connection()` reads `$connection_data['connection_type']` and defaults to `wordpress`, so a `--type=printful` connection is created as a WordPress site.
2. `save_connection()` sets `'enabled' => ! empty( $connection_data['enabled'] )`, and the CLI never passes `enabled` — so CLI-created connections are **disabled**, and the `printful` tool (which filters on `enabled`) never sees them.
3. `WP_MCP_AI_Printful_Client::get_stores()` returns the **envelope** (`items` / `paging`); `test_printful_connection()` does `count( $response )`, so it reports "2 stores authorized" for a single store.
4. `create_sync_product()` hard-codes `store/products` and has no `platform` switch, so it cannot reach the ecommerce `sync/products` resource at all.
5. **`wp mcp-ai chat --assistant=<id>` ignores the assistant's provider and model.** It injects the system prompt into the messages but never puts `provider` or `model` into the router options, so the router walks its provider priority list and reports whichever provider actually answered. An assistant pinned to Gemini can silently answer from DeepSeek. **Fixed in 1.2.32** (see `CHANGELOG.md`): precedence is now flag > assistant config > router default, resolved in `WP_MCP_AI_CLI_Chat_Options::resolve()`.
6. **`okf_write_concept` corrupted ampersands in stored markdown.** The tool ran `wp_kses_post()` on the body, and `OkfWriter::append_log()` ran it on log entries. Kses entity-encodes `& < > " '` in text nodes — correct for HTML output, wrong for markdown written to disk verbatim. A bare `&` was stored as `&amp;`, and rewriting the same concept turned that into `&amp;amp;`. **Fixed (1.2.30):** a shared `WP_MCP_AI_OKF_Writer::decode_kses_entities()` reverses exactly the five entities in one non-recursive `strtr` pass, so kses still strips tags. Verified live: three sequential writes keep a bare `&`, while `<script>` and `onclick` are still removed.
7. **The Content Graph mirror carried defect 6.** `plugins/nvoos-content-graph-ai/src/Engine/Okf/OkfWriter.php::append_log()` ran `\wp_kses_post( $entry )`, which entity-encodes `& < > " '` in text nodes — correct for HTML output, wrong for markdown written to disk (CommonMark parses an entity reference back to the character, so a stored `&amp;` renders as `&` and a rewrite turns it into `&amp;amp;`). **Fixed:** the log line is passed through a local `decode_kses_entities()` after `wp_kses_post` — a single non-recursive `strtr` pass over the five entities, so tags are still stripped. Verified by reflection: `&amp;amp;` decodes to `&amp;`, not `&`. The CG `write_concept()` body path remains un-kses'd and is correct.
8. **`front` is deprecated.** Since 2025-05-17 Printful requires `front_large` (15 × 18 in) for new DTG products. The early print briefs said "front chest, 11 × 14 in", which is neither the legacy 12 × 16 nor the current 15 × 18.
9. **The print policy conflated style with technique.** It required a "three-colour screen print"; Printful prints apparel by DTG or DTF. Three flat inks is a brand style, not a manufacturing technique.
10. **`validate_image_for_product` is not a print gate.** Its product enum is `watch|bracelet|ring|earring|necklace|glasses|hat|bag|general` and it asks the model whether the relevant body part is visible. It cannot inspect DPI, alpha or print area. **Fixed**: replaced by `print_master_preflight`.
11. **`required_settings` is an AND list, but tools used it as an OR.** `product_actualization` declared `gemini_api_key` and `openai_api_key` under `required_settings` with the comment "at least one of these API keys must be present". `validate_dependencies()` iterates every key and fails on the first empty one, so the tool refused to run on a Gemini-only site. **Fixed** by adding an `any_settings` dependency group with OR semantics (plus a `is_setting_configured()` helper shared with the AND path) and moving the two keys onto it.
12. **`product_actualization` failed when the uploads temp directory was unwritable.** `wp-content/uploads/wp-mcp-ai-temp` is created by whichever process runs first. Under WP-CLI as a different user than PHP-FPM it exists but is `750`, so `copy()` and `file_put_contents()` failed with permission warnings at four call sites. **Fixed** by falling back to `get_temp_dir()` when `wp_is_writable()` is false.
13. **`provider=auto` required a model at the registry gate.** `get_model_requirements()` returned `required` for `product_actualization`, and `validate_model_requirements()` errors with "This tool requires a model to be specified" before the tool's own `detect_preferred_provider()` can choose Gemini. **Fixed:** the tool now returns the documented capability list — `WP_MCP_AI_Tool_Model_Requirements_Interface` defines the return as "Array of required model capability flags" — and only an explicit `required` key triggers the hard gate. Regression test `test-product-actualization-requirements.php` asserts the list shape and the `image-generation` capability.
14. **`vectorize_image` shipped without its native binary.** The tool requires `@neplex/vectorizer`, and `bin/vectorize-image.js` loads `assets/js/vendor/neplex-vectorizer/vectorizer/index.js` in production. The packaged plugin contained that directory but **no `vectorizer.linux-x64-gnu.node`**, so every call exited with code 5 (`MISSING_DEPENDENCY`). Root cause: the Rust binary is published in a per-platform **optional** package (`@neplex/vectorizer-linux-x64-gnu`, whose `main` is `vectorizer.linux-x64-gnu.node`) and copied by `install:vectorizer` + `install:vectorizer:fix`; the postinstall chain ends in `|| true`, so an omitted optional dependency fails silently. **Fixed:** `bin/verify-vectorizer.js` derives the expected filename from `process.platform`/`process.arch`, checks the `.node` exists, then `require()`s the vendored module and asserts `vectorize()` is exported. `bin/build-plugin-zip.sh` runs it as **Step 1b** and aborts packaging. Verified in the failing direction on the dev host (no `node_modules` → exit 1 with remediation); the CI build exercises the passing direction.
15. **`print_master_preflight` over-counted colour bands (my own tool).** The analysis downscaled with `imagecopyresampled`, which interpolates and invents blend colours along every edge; a genuinely 3-ink master reported 13 bands. **Fixed** by downscaling with `imagecopyresized` (nearest-neighbour) so a flat spot-colour check only ever picks existing pixels.
16. **`generate_gemini_image` silently degraded `output_format="svg"`.** The schema advertises a `svg` option, but the SVG branch calls `convert_to_svg()` and, on any failure, fell back to the raster with only a log line — a caller saw a JPEG and no warning. **Fixed:** the fallback is now reported. The result carries `requested_format`, `vectorized: false` when conversion failed, and a `warnings[]` entry with the error code and message, and the human-readable `text` appends the failure. The raster is still kept (the image was generated), but it can no longer be mistaken for a delivered SVG.
17. **The colour-band check is meaningless on a JPEG (my own tool).** `print_master_preflight` counted bands on any image, but JPEG edge noise reads as extra inks: a live panel master built from a 3-ink palette (mug, 2550 × 900, q95, 4:4:4) sampled as **6 bands** and failed a 5-colour ceiling. The ceiling is a design rule, not a property of a lossy deliverable. **Fixed:** band counting now returns `skip` for `image/jpeg` with the sampled count still in `measurements`; PNG masters are counted exactly as before.
18. **The verified ladder had no AOP / cut-sew product.** Pattern and full-bleed graphics could only route to the mug. **Fixed:** verified live `GET /v2/catalog-products/1414` — All-Over Print Cotton Crew Neck T-Shirt, type `DIRECT-TO-FABRIC`, placements `front_dtfabric`, `back_dtfabric`, `sleeve_left_dtfabric`, `sleeve_right_dtfabric`. Added family `tee_aop` and technique `direct-to-fabric`; panel routing is now data-driven (`panel: true`) in `print_product_match`, and `bin/dj-print-master.php` treats the technique as a panel (opaque palette, cover fit, JPEG). The `no_aop_product` registry gap is marked resolved. Printful publishes no print-area dimensions for this product, so the placement records `null` and the dimension check skips until a template is measured.
19. **Generated image resolution is below the DTG floor.** `generate_gemini_image` returned **896 × 1200** for a 3:4 request. In a 12 × 14.4 in art box that is **74.7 effective DPI** at **4.0×** enlargement — half Printful's 150 DPI minimum — and a trace cannot recover the missing detail. **Mitigated:** `bin/dj-print-master.php` now measures effective DPI from the source width and refuses to build below 150 DPI unless `allow_soft=1`; it prints the budget and records `effective_dpi`, `source_px` and `allow_soft` on the master. `print_master_preflight` reports the recorded value as a `source_resolution` check. `art_width_in` and native SVG authoring are the documented routes to a compliant master. **Open:** raise the generation resolution at source (model-dependent) or route type-led designs to native SVG.

**Correct creation pattern** (used here):

```bash
wp eval '
$t = trim( file_get_contents( "/home/master/.pf_token" ) );
$r = WP_MCP_AI_Pro_Remote_Site_Manager::save_connection( array(
  "name" => "Dapper Jamaican Printful", "url" => "https://api.printful.com",
  "connection_type" => "printful", "auth_type" => "bearer",
  "api_key" => $t, "store_id" => "13477166", "enabled" => true,
) );
echo is_wp_error( $r ) ? "ERR: " . $r->get_error_message() : "created:" . $r;
' --path=$P --allow-root
```

`auth_type` must be **`bearer`**; `api_key` is rejected (the accepted set is `application_password|basic_auth|jwt|woocommerce|custom_header|bearer|oauth|none`).

---

## 2. Architecture

### 2.1 Chosen: Woo-native product, order-time fulfilment

```text
 Research ──► Top 10 concepts ──► AI design (print-ready)
                                        │
                     ┌──────────────────┼──────────────────┐
                     ▼                  ▼                  ▼
              Printful /files    mockup-generator     Media Library
                                        │                  │
                                        └────► Woo product (stock 10)
                                                     │
                                              paid order
                                                     ▼
                                    POST /orders (variant + design file)
                                                     ▼
                                            Printful prints & ships
```

Because Printful only prints against a paid order, a reprint cannot happen by accident: once stock is exhausted the product is `outofstock` with `backorders=no`, and there is no upstream product to re-sync.

### 2.2 Rejected alternatives

| Option | Why not |
|---|---|
| Convert the store to Manual-Order/API type | Would break the existing 21 plugin-synced SKUs; a store type is not a toggle |
| Second Printful store (Manual/API) for drops | Two dashboards, split inventory, and orders would still be API-created — no benefit |
| Create the Woo product only, no Printful | Unfulfillable |
| Call `create_sync_product` from the tool | Returns the same 400 on this store type (§1.2) |

### 2.3 Product shape (one quota, five curated colours)

**Ten purchases per design. Five colours chosen to suit that style, any size.**

| Level | Count |
|---|---|
| Designs per weekly drop | **10** |
| Colours per design | **5**, selected per design — whichever suit that graphic |
| Sizes per design | any the blank offers (S–2XL) |
| Purchases per design | **10 total**, across all five colours and sizes |
| Purchases per drop | **100** (10 × 10) |

| Attribute | Value |
|---|---|
| Blank | one fixed blank for the programme (e.g. Unisex Staple Tee / B+C 3001) |
| Variations | 5 colours × 5 sizes = **25** |
| Stock | `manage_stock = no` on variations; a **product-level quota** is the only cap |
| Meta | `_dapper_drop_quota = 10`, `_dapper_drop_sold = 0`, `_dapper_drop_week = 2026-W50` |
| Category | the week's collection, e.g. `Drop 2026-W50` |
| Tag | `limited-drop` |

**Colour selection is a design decision, not a default.** The five are chosen per concept — a pastel set for a soft botanical piece, high-contrast black/white/red for a typographic one — and recorded on the manifest so the mockups and the product agree.

**Why `manage_stock = no`.** Twenty-five variations carrying ten purchases total cannot be expressed per SKU: any per-variation allocation either blocks combinations that should be buyable or lets an 11th unit through on another colour. The quota is a single counter on the **product**, and Woo's per-variation stock is deliberately switched off.

**The trade-off, stated plainly.** Decoupling variants from the cap means WooCommerce can no longer enforce it for us, so the counter must be **atomic**. §6.3 does that with a conditional `UPDATE … WHERE sold + n <= quota`, which is race-free at the database level, and a release path for failed or cancelled orders.

**Merchandising consequence.** Sell-through is measured per *design*, not per SKU. Ten sales across twenty-five combinations makes per-variation inventory reporting noise — report at product level only.

---

## 3. The weekly loop

Stages 1–7 run Monday; 8–10 are event-driven or nightly.

| # | Stage | When | Tools | Gate |
|---|---|---|---|---|
| 0 | Preflight | Mon 05:30 | `wp mcp-ai health`, `provider test`, Printful store read | abort the week on any failure |
| 1 | Research | Mon 06:00 | `deep_research`, `web_search`, `generate_research_report` | — |
| 2 | Curate Top 10 | Mon 07:00 | director assistant, `paper_store_write`, `memory` | **deny-list = 0 hits** |
| 3 | Design | Mon 08:00 | `generate_image_ai`, `text_to_image_prompt_optimizer`, `upscale_image_ai`, `validate_image_for_product` | print resolution + suitability + **rights cleared** (§5.5) |
| 4 | Mockups | Mon 09:00 | Printful `create_mockup_task` → `get_mockup_task` → `download_mockups` | downloaded before the 72 h URL expiry |
| 5 | Product | Mon 10:00 | `create_product_advanced`, category/tag creation | 10 designs; 5 colours each; quota 10; `backorders=no` |
| 6 | Marketing | Mon 11:00 | `generate_social_captions`, `generate_email_template`, `optimize_image_sharp` | AI-disclosure flag set |
| 7 | Publish | Mon 12:00 | `publish_to_social` / `schedule_social_post`, email send | approval cleared (Preset A/B) |
| 8 | Sellout guard | nightly | `low_stock_alert_automation` + quota guard (§6) | never restock |
| 9 | Fulfil | on paid order | Printful `create_order` → `confirm_order` | only `_dapper_drop` products |
| 10 | Report | Sun 18:00 | `get_order_analytics`, `sales_performance_dashboard`, `get_cross_platform_analytics` | — |

### 3.1 The stage contract (what each stage must emit)

Every stage writes into one manifest for the week, stored in Paper Store (`drops`) and mirrored to agent memory so the next week can avoid repetition:

```json
{
  "week": "2026-W50",
  "themes": ["reggae heritage", "Blue Mountain", "street food", "grassroots athletics"],
  "concepts": [
    { "title": "…", "idea": "…", "why_now": "…", "palette": ["#…","#…"],
      "typography": "…", "print_area": "front_chest_11x11",
      "ip_flags": [], "design_attachment": 0, "mockups": [], "product_id": 0 }
  ],
  "sources": ["https://…"],
  "spend_usd": 0
}
```

A week without a manifest is a failed week, even if products were created — the manifest is what makes the loop auditable and prevents the same concept recurring.

### 3.2 Editorial rule (the thing that stops it being clichéd)

At least **4 of 10** concepts each week must come from: contemporary Jamaican design/craft, diaspora achievement, grassroots sport, food and agriculture, language and storytelling, environmental/coastal stewardship. No more than **2 slogan** pieces; at least **3** must work with no words at all.

This is not taste — it is risk management. Wordless, abstract and botanical pieces carry the least IP exposure, so a portfolio weighted that way degrades gracefully if a concept has to be pulled at the last minute.

### 3.3 Which tool does what (the print pipeline)

The graphic reaches the shirt through **one** path, and it is not `product_actualization`:

| Step | Tool | Output |
|---|---|---|
| Print file | the design itself (PNG/JPEG at print resolution) → Printful `POST /files` | the asset Printful prints |
| Order file | `printful` → `create_order` with `items[].files[]` pointing at that file | what is printed for a paid order |
| Listing images | `printful` → `create_mockup_task` → `download_mockups` | on-garment previews customers see |
| Marketing images | `product_actualization` (Pro) | **lifestyle/scene shots for ads and social — never used for printing** |

`product_actualization` is explicitly a marketing tool ("lifestyle marketing shots, social ads, and product visualization"). It composites a product image into a generated scene; it does not apply artwork to a garment and Printful never sees it. Use it *after* the mockups exist, to make the social and email imagery for stage 6.

**Output-fidelity caveat (verified 2026-12-09).** `generate_gemini_image` treats `mime_type` and `aspect_ratio` as *preferences*. With `mime_type=image/png` and `aspect_ratio=3:4` it returned a **JPEG at 896 × 1200 with no alpha**. The print brief asks for a 4500 × 5400 transparent PNG, so the pipeline needs an explicit **key + upscale** step between generation and `POST /files`:

1. key the flat white field to alpha (the brief specifies a pure-white background precisely so this is deterministic);
2. upscale to 4500 × 5400 (≈ 5×) with a resampler that preserves hard edges — a vector trace (`vectorize_image`) then re-render is the safer route for a three-spot-ink separation than a photographic upscaler;
3. re-assert the three ink values after upscaling, since resampling drifts flat fills by a few levels.

Never assume the returned asset is transparent, the requested size, or the requested format. Record the actual bytes/dimensions with each proof so drift is visible.

### 3.4 Product matching and the print preflight (tooling)

Two defects in the original pipeline made product selection guesswork, and a third made the print gate fiction:

- **8. `front` is deprecated.** Since **2025-05-17** Printful requires **`front_large`** (15 × 18 in) for new DTG products. The early briefs said "front chest, 11 × 14 in", which is neither the legacy 12 × 16 nor the current 15 × 18.
- **9. The print policy conflated style with technique.** It required a "three-colour screen print", but Printful prints apparel by **DTG or DTF**, not screen print. Three flat inks is a brand *style*; it is not a manufacturing *technique*.
- **10. `validate_image_for_product` is not a print gate.** It is a virtual try-on validator: its product enum is `watch|bracelet|ring|earring|necklace|glasses|hat|bag|general` and it asks the model whether the relevant body part is visible. It cannot inspect DPI, alpha or print area. The original policy named it as the print-master gate.

**Fix — a registry plus two deterministic tools**, shipped in the Pro ecommerce toolkit:

| Artefact | What it does |
|---|---|
| `addons/pro/includes/tools/ecommerce/data/pod-product-registry.json` | 8 product families (tee adult/youth, hoodie, tote, mug, poster, sticker, cap), each with its **real** placement set, technique, conflicts and provenance-tagged print areas. Built from a live `GET /v2/catalog-products/{id}` query, not from blog dimensions. |
| `print_product_match` | Ranks (family, placement, technique) for a described graphic and **rejects** combinations that violate a technique minimum (ink ceiling, min line, min text, alpha, pattern routing). |
| `print_master_preflight` | Checks a finished file: format, pixel dimensions at target DPI, aspect tolerance, alpha channel, safe-margin bounding box and colour-band count. Pure file inspection, no model. |

Two findings the live run produced:

- **Placement sets are not symmetric.** Product 71 (adult 3001) exposes `front_large`; product 307 (youth 3001Y) does not; product 1412 (hoodie 4161) exposes `back_large` but **no** `front_large`. A hardcoded placement assumption breaks on the second product.
- **The ladder now has a verified AOP family.** `tee_aop` is catalog product **1414**, confirmed live as `DIRECT-TO-FABRIC` with `*_dtfabric` placements, so a repeating pattern routes to a real garment rather than only the mug. Pattern eligibility is data-driven: a technique qualifies when its rules set `panel: true`.

Live verification (2026-12-09): a flat 3-ink 5:6 graphic routes to `tee_adult/front_large/dtg`; photographic routes to `poster/digital` with embroidery excluded; a pattern routes only to `sublimation`; 4 mm text excludes embroidery. Preflight on the Grosvenor proof correctly fails on alpha, dimensions (896 × 1200 vs 4500 × 5400) and aspect (10.4% off), with colour bands at the ceiling of 5.

### 3.5 Building a true print master from a concept render

A generated render is not a print master. `bin/dj-print-master.php` closes the gap in four deterministic steps:

1. **Palette-snap.** Map every pixel to one of the design's inks, or to white. This removes JPEG compression noise and antialiasing *before* tracing, which is what lets a hard colour cap actually hold.
2. **Vectorise.** Trace the flattened raster with `vectorize_image` (`color_precision=8`, `filter_speckle=4`, `hierarchical=cutout`).
3. **Rasterise.** Render the SVG at the inset artwork size with `bin/render-svg.js` (`@resvg/resvg-js`). ImageMagick's SVG coder is routinely disabled by security policy (`MVG` `IsCoderAuthorized`), so it cannot be relied on.
4. **Re-quantise.** `convert -dither None -remap <palette>` snaps the render back onto the exact inks, `-extent` centres it on the full print area, and `-transparent white` produces real alpha.

**The background must stay opaque until step 4.** VTracer traces a transparent region as a *filled* path, so flattening the background to alpha before tracing yields an opaque background layer and a zero safe margin. Keeping white through the trace and keying it at the raster stage is the only reliable order.

**The artwork is rendered into the safe box, not the full area.** A 15 × 18 print area includes a 1.5 in margin, so the artwork is rendered at 3600 × 4319 and centred on the 4500 × 5400 canvas. Rendering full-bleed fails `safe_margin` by design.

Spindle City result: concept render (896 × 1200 JPEG, no alpha, 13 bands) → master `101830` (4500 × 5400 PNG, RGBA, **3 colour bands**, 567 px clear margin, 393 KB). All six preflight checks pass. The trade-off is that tracing an 896 px source roughens the finest speaker-grille detail; a source generated at higher resolution, or hand-authored SVG, would keep it. Measured under the resolution budget below, that source is **74.7 effective DPI** at **4.0×** — half Printful's 150 DPI floor — so `101830` is a soft master that predates the gate.

**Pre-snap vs direct trace (measured 2026-12-09).** Tracing the un-snapped render produced 5,469 paths and 4,828 distinct fill colours against 2,612 paths for the pre-snapped trace — 2.1× the geometry, almost all of it JPEG noise. The direct-trace master passes preflight but its edges are visibly dirtier and stray specks appear along the ring, so fine detail does **not** survive better; it survives as noise. Palette-snap before tracing is the correct order, and `output_format="svg"` is not a shortcut because it is ignored (defect 16).

**The panel branch inverts four of those steps.** `sublimation` and `cut-sew` print the whole substrate, so for those techniques the script (`technique=` or the registry default) snaps to the supplied palette only — **no implicit white** — fits the artwork `cover` instead of `contain`, keys nothing to alpha, and writes a **JPEG** at q95 with 4:4:4 chroma. The palette is ordered background first and the first ink is also the extent fill, so the caller must supply the intended panel colour. A live mug run (2550 × 900, 3 inks, SVG resume `101828`) produced `101834`: 2550 × 900 JPEG, 674 KB, `cover` render 2550 × 3059 cropped to the panel, format and dimensions pass, alpha / safe-margin / not-blank skip by technique, and band counting skipped as lossy (defect 17). This proves the branch mechanics. With `tee_aop` verified (defect 18), the branch has a real garment target; what remains is to author a pattern at the panel aspect and measure the print area from Printful's template, because the API does not publish it.

#### Resolution budget (added 2026-12-09)

Printful's file guideline is **at least 150 DPI at print size** for apparel, 300 for paper and fine detail, and it explicitly warns against enlarging a small image. A trace cannot change that: VTracer converts a raster to curves; it does not recover detail the raster never had. The measurable ceiling is:

```text
effective DPI = source width in px / printed width in inches
upscale       = target art width in px / source width in px
```

Spindle City is the worked example: **896 px** in a **12 in** art box is **74.7 effective DPI** at **4.0×**. The master is 4500 × 5400 — 300 DPI by pixel count — but its information ceiling is half Printful's minimum. That is why the grille reads soft, and no tracing setting fixes it.

`bin/dj-print-master.php` measures this before rasterising and **refuses to build below 150 DPI** unless `allow_soft=1` is passed. It prints the source size, art width, effective DPI, upscale and status, and records `effective_dpi`, `source_px` and `allow_soft` on the attachment. `print_master_preflight` reads the record as a `source_resolution` check: pass at or above the floor, fail below it, skip when the master predates the record or was deliberately soft.

| Art width from an 896 px source | Effective DPI | Use |
|---|---|---|
| 12 in | 75 | too soft for DTG |
| 8 in | 112 | below floor |
| 5.97 in | 150 | floor |
| 3 in | 299 | ideal, small mark |

`art_width_in=<inches>` shrinks the artwork inside the full placement canvas, raising effective DPI without changing the product or the master dimensions. For type-led and geometric marks, the honest route is to author the SVG at print size and resume from it (`dj-print-master.php … <svg_id>`); the gate then measures the SVG's declared width and passes with no enlargement.

Routing rule: **type-led or geometric** → native SVG; **illustrative raster** → generate at the model's native maximum, or reduce `art_width_in`; **photographic** → poster or canvas, where soft edges are acceptable. These routes are encoded in `selection_heuristics` and `global_rules` in `pod-product-registry.json`.

---

## 4. Assistant fleet and separation of duties

The existing 7 assistants are a generic Research→Parse→Draft→Audit→Publish pipeline. Keep them; add three roles and enforce one rule.

| Assistant | Role | Write scopes |
|---|---|---|
| **Drop Director** (new) | owns the week, runs stages 1–7, writes the manifest | none that publish |
| Research Operative `4134` | stage 1–2 candidates | none |
| **Brand & IP Guardian** (new) | deny-list, tone, cultural check | none |
| Content Drafter `4136` | product/social/email copy | none |
| Publisher `4138` | the only publisher | `publish_to_social`, `schedule_social_post`, `create_product_advanced` |
| **Support Clerk** (new) | order questions, DM/email triage | replies only |
| SEO & Compliance Auditor `4137` | pre-publish audit | none |

**Rule:** only `Publisher` holds write scopes. The director orchestrates but cannot publish. This mirrors the approval queue's assumption and means a prompt-injection in the research phase cannot reach a publish call. The same separation applies to **spending**: no assistant holds a payment or checkout credential (§5.5).

---

## 5. Industry standards applied

### 5.1 AI-content disclosure (2026)

Meta requires disclosure of AI-generated/manipulated content across Facebook, Instagram and Threads; TikTok requires a label on AI visuals depicting realistic people or scenes. The publisher must set the platform's AI flag where the API exposes it and state it in copy where it does not. **This is a publish gate, not a nicety.**

### 5.2 Copyright in AI-generated artwork

The US Copyright Office position is that purely machine-generated images lack the human authorship copyright requires. Practical consequence: you can sell them, but you cannot reliably stop copying. Mitigations applied here:

- keep **human authorship in the loop** — typography, composition, palette selection, curation;
- store prompt + edit provenance per design in the manifest;
- do not market the designs as "original artwork" in a way that implies registered rights.

### 5.3 Limited-edition mechanics

A hard cap is only credible if the system enforces it. "Ten purchases, no reprints" therefore needs (a) an atomic product-level counter, (b) `backorders=no`, (c) a release path for failed or abandoned orders, and (d) no upstream Printful product to re-sync. All four are implemented in §6.

### 5.4 Email consent

Marketing to consented addresses only; physical address + one-click unsubscribe on every send; transactional mail (orders, support) kept separate from marketing consent. SPF/DKIM/DMARC already available via `wp-mail-smtp`.

---

### 5.5 Asset sourcing and licence fitness

Stage 3 can draw a design from several sources, and only some of them are lawful for merchandise.

| Source | Merchandise (POD) | Notes |
|---|---|---|
| Original AI generation + human authorship | ✅ | the default; keep prompt + edit provenance |
| Public domain / CC0 (Smithsonian Open Access, Rawpixel PD, NYPL, Wikimedia PD) | ✅ | verify each item; aggregator "CC0" labels are sometimes wrong |
| Merchandise-licensed stock (Adobe Stock Extended, Shutterstock Enhanced) | ✅ | per-item licence, usually a print-run cap; keep the receipt |
| **Envato Elements** | ❌ **prohibited** | see below |
| Envato Market (GraphicRiver) Regular licence | ⚠️ | check the item licence; merchandise often needs Extended, and "on-demand" clauses still apply |

**Envato Elements is explicitly barred from this use.** Envato's "Prohibited Usage of Envato Items" article (updated 2026-10-27) states, verbatim:

> "Items downloaded from Envato Elements cannot be offered as part of a print-on-demand service, a custom product configurator, or any similar build-your-own or made-to-order workflow."
>
> **FAQ:** "Can I use Envato Elements items for print-on-demand products? — **No.**"
>
> "Using an item as the main design on a t-shirt, mug, or poster without substantial alteration is not permitted."

The weekly drop is a print-on-demand service by definition, so **no Envato Elements item may appear on a drop product**. There is no "significantly altered" workaround: the POD-service prohibition is a separate rule from the merchandising-value test.

**Where Envato Elements *is* fine:** social templates, ad creatives, email graphics, presentation decks, site imagery, icons and fonts — anything that is not printed merchandise and not offered through an on-demand workflow. That still covers much of stage 6.

**Procurement is a human step, by design.** The assistant may *search, shortlist, price and licence-check* an asset, but it may not buy one. Three reasons:

1. **The API cannot do it.** The audited token exposes `purchase:list` / `download` / `verify`, `sale:*` and `user:*`. There is no purchase or checkout scope, and Envato's API does not expose one. Licensing happens in a browser session, by a logged-in human.
2. **It should not, even if it could.** An agent holding a payment credential is an unbounded spend and account-security risk, and licence acceptance is a legal act that should attach to a named person.
3. **The drop does not need it.** The default sources — AI generation and public domain — cost nothing to procure. Stock is an exception, not the pipeline.

The correct pattern is **assistant proposes, human disposes**: the assistant writes a shortlist (item, price, licence class, intended use) into the week's manifest, a human completes the purchase and drops the file in, and the assistant records the receipt against the design.

**There is no Envato download API.** The app-registration screen (app name / permissions / confirmation URL) registers a *developer application* against the Envato API; it does not grant Elements downloads. Assets are downloaded manually by the named subscriber and uploaded here. This plugin ships no Envato integration (verified: zero references in `includes/` or `addons/pro/`).

**Account audit (2026-12-08, personal token).** `GET /whoami` returns a personal token (no `clientId`) with `purchase:list`, `purchase:download`, `purchase:verify`, `user:*` and `sale:*` scopes. `GET /v3/market/buyer/list-purchases` returns **70 Market purchases**: themes, admin templates, WooCommerce plugins and store applications. **One** is an Extended licence (a furniture-store app); **none** is a graphic or illustration asset suitable for apparel. The catalogue-search and Elements endpoints are not available (404 / not offered). Conclusion: the token is useful for auditing and re-downloading your own Market purchases, not for sourcing drop artwork.

---

## 6. Safety, cost and operational invariants

### 6.1 Deny-list (enforced at stage 2, zero tolerance)

| Blocked | Examples |
|---|---|
| Public figures & likeness | Bob Marley, Usain Bolt, any athlete/artist photoreal likeness |
| Estates and their marks | Marley estate, Tuff Gong |
| Teams, competitions, federations | Jamaica Olympic, JAAA, FIFA / Cricket West Indies marks |
| National insignia | Coat of arms, JDF/military/police insignia |
| Lyrics, titles | any song lyric, album or film title |
| Existing brands | apparel labels, rum/beverage brands |
| **Envato Elements assets** | any item used on a printed product (§5.5) — licence-prohibited |
| Stylistic mimicry | "in the style of <living artist>" prompts |

Allowed: original typography, abstract/pattern, landscape and botanical motifs, colour fields, general cultural references (sound-system *culture*, not a specific system's logo), food, dialect words used generically.

### 6.2 Runtime guardrails

| Guardrail | Mechanism |
|---|---|
| Spend cap | `hourly_budget` in `wp_mcp_ai_settings` (recommend **USD 5/hour**, ≈USD 3–5 per weekly run) |
| Concurrency | `wp_mcp_ai_concurrency_limits` |
| Circuit breaker | `wp_mcp_ai_circuit_breaker_threshold` / `_timeout` |
| Destructive ops | `wp_mcp_ai_destructive_confirmation_flags` |
| Human approval | `wp mcp-ai approval list / approve / reject` |
| Audit | security audit log + `wp mcp-ai audit` |
| Kill switch | disable the schedule (`enabled=false`) — one option write |

### 6.3 The quota guard (atomic)

Because twenty-five variations share one ten-purchase quota, WooCommerce cannot enforce the cap for us. The counter is therefore claimed **atomically at checkout** and released when an order fails or is cancelled.

```php
<?php // wp-content/mu-plugins/dapper-drop-guard.php
/**
 * Dapper drops: five colours, any size, TEN purchases total per design.
 * Per-variation stock cannot express that, so the cap lives in one product
 * counter and is claimed atomically before the order is created.
 */
const DAPPER_DROP_QUOTA = '_dapper_drop_quota';
const DAPPER_DROP_SOLD  = '_dapper_drop_sold';
const DAPPER_DROP_SHUT  = '_dapper_drop_sold_out';

function dapper_drop_parent_id( $product_id ) {
	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return 0;
	}
	return $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
}

function dapper_drop_remaining( $product_id ) {
	$pid = dapper_drop_parent_id( $product_id );
	if ( ! $pid ) {
		return null;
	}
	$quota = (int) get_post_meta( $pid, DAPPER_DROP_QUOTA, true );
	return $quota > 0 ? max( 0, $quota - (int) get_post_meta( $pid, DAPPER_DROP_SOLD, true ) ) : null;
}

/** Close a drop permanently: every variation out of stock, no backorders. */
function dapper_drop_close( $pid ) {
	update_post_meta( $pid, DAPPER_DROP_SHUT, time() );
	$parent = wc_get_product( $pid );
	if ( ! $parent ) {
		return;
	}
	foreach ( $parent->get_children() as $vid ) {
		$variation = wc_get_product( $vid );
		if ( $variation ) {
			$variation->set_stock_status( 'outofstock' );
			$variation->set_backorders( 'no' );
			$variation->save();
		}
	}
	$parent->set_stock_status( 'outofstock' );
	$parent->set_backorders( 'no' );
	$parent->save();
}

/**
 * Atomically take $qty. The WHERE clause makes the check and the write one
 * statement, so two simultaneous checkouts cannot both take the last unit.
 */
function dapper_drop_claim( $pid, $qty ) {
	global $wpdb;
	$qty   = (int) $qty;
	$quota = (int) get_post_meta( $pid, DAPPER_DROP_QUOTA, true );
	if ( $qty <= 0 || $quota <= 0 ) {
		return true;
	}

	add_post_meta( $pid, DAPPER_DROP_SOLD, 0, true );

	$claimed = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->postmeta}
			    SET meta_value = CAST( meta_value AS UNSIGNED ) + %d
			  WHERE post_id = %d AND meta_key = %s
			    AND CAST( meta_value AS UNSIGNED ) + %d <= %d",
			$qty,
			$pid,
			DAPPER_DROP_SOLD,
			$qty,
			$quota
		)
	);

	if ( 1 !== (int) $claimed ) {
		dapper_drop_close( $pid );
		return false;
	}
	if ( (int) get_post_meta( $pid, DAPPER_DROP_SOLD, true ) >= $quota ) {
		dapper_drop_close( $pid );
	}
	return true;
}

/** Give units back when an order fails or is cancelled. */
function dapper_drop_release_order( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_meta( '_dapper_drop_released' ) ) {
		return;
	}
	global $wpdb;
	foreach ( $order->get_items() as $item ) {
		$pid = dapper_drop_parent_id( $item->get_product_id() );
		if ( ! $pid || ! (int) get_post_meta( $pid, DAPPER_DROP_QUOTA, true ) ) {
			continue;
		}
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta}
				    SET meta_value = GREATEST( 0, CAST( meta_value AS SIGNED ) - %d )
				  WHERE post_id = %d AND meta_key = %s",
				(int) $item->get_quantity(),
				$pid,
				DAPPER_DROP_SOLD
			)
		);
	}
	$order->update_meta_data( '_dapper_drop_released', time() );
	$order->save();
}
add_action( 'woocommerce_order_status_failed', 'dapper_drop_release_order' );
add_action( 'woocommerce_order_status_cancelled', 'dapper_drop_release_order' );

/** UX: block an obvious over-add, counting what is already in the cart. */
add_filter( 'woocommerce_add_to_cart_validation', function ( $valid, $product_id, $qty ) {
	$remaining = dapper_drop_remaining( $product_id );
	if ( null === $remaining ) {
		return $valid;
	}
	$pid     = dapper_drop_parent_id( $product_id );
	$in_cart = 0;
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( dapper_drop_parent_id( $item['product_id'] ) === $pid ) {
			$in_cart += (int) $item['quantity'];
		}
	}
	if ( $in_cart + (int) $qty > $remaining ) {
		wc_add_notice( __( 'This is a limited drop — not enough units remain.', 'dapper' ), 'error' );
		return false;
	}
	return $valid;
}, 10, 3 );

/** Authoritative claim: runs before the order exists, so a failure blocks checkout. */
add_action( 'woocommerce_checkout_process', function () {
	$claims = array();
	foreach ( WC()->cart->get_cart() as $item ) {
		$pid = dapper_drop_parent_id( $item['product_id'] );
		if ( ! $pid || ! (int) get_post_meta( $pid, DAPPER_DROP_QUOTA, true ) ) {
			continue;
		}
		$claims[ $pid ] = ( $claims[ $pid ] ?? 0 ) + (int) $item['quantity'];
	}
	foreach ( $claims as $pid => $qty ) {
		if ( ! dapper_drop_claim( $pid, $qty ) ) {
			wc_add_notice( __( 'Sorry — this drop just sold out.', 'dapper' ), 'error' );
			return;
		}
	}
} );

/** A shut drop can never be restocked or re-opened. */
add_filter( 'woocommerce_product_get_stock_status', function ( $status, $product ) {
	$pid = dapper_drop_parent_id( $product->get_id() );
	return ( $pid && get_post_meta( $pid, DAPPER_DROP_SHUT, true ) ) ? 'outofstock' : $status;
}, 10, 2 );

add_filter( 'woocommerce_product_get_backorders', function ( $value, $product ) {
	$pid = dapper_drop_parent_id( $product->get_id() );
	return ( $pid && get_post_meta( $pid, DAPPER_DROP_QUOTA, true ) ) ? 'no' : $value;
}, 10, 2 );
```

**Abandoned checkouts.** A claim taken during `woocommerce_checkout_process` is released only when an order fails or is cancelled. If checkout is abandoned *after* the claim but *before* the order is created, those units stay held. The nightly reconciler therefore releases any claim older than 30 minutes that has no corresponding order, and alerts if `_dapper_drop_sold` is ever above `_dapper_drop_quota`.

### 6.4 Invariants

1. No publish without a cleared approval (Presets A/B) or a clean deny-list *and* template match (Preset B auto path).
2. Claimed units never exceed `_dapper_drop_quota` (atomic); `backorders` is always `no` on drop products, and a sold-out drop cannot be reopened.
3. A Printful order is created **only** for a paid Woo order carrying `_dapper_drop` meta — never for the 21 legacy plugin-synced products (the Woo plugin owns those; double-submission is the failure mode 185 §3.5 warns about).
4. Every run writes a manifest; no manifest, no report, and the week is marked failed.
5. Secrets never enter argv or shell history; stage to a `600` file and `shred`.
6. No Envato Elements asset appears on any drop product; the stage-2 rights check records source and licence per design.
7. No automated purchasing. Assets enter the pipeline only from AI generation, public domain, or a human-completed purchase recorded in the manifest.

---

## 7. Delivery plan

| Phase | Work | Exit criterion |
|---|---|---|
| **0 — Unblock** | Provider key(s); enable the 8 toolkits; set guardrails; verify Printful (done) | `provider test` green; `toolkit list` shows exactly the intended set; Printful store read returns `13477166` |
| **1 — Prove the pipeline** | Upload one design, generate mockups for the chosen blank, create one Printful order manually | mockup downloaded; order created and confirmed |
| **2 — Creative-Only week** | Preset C end-to-end | 10 concepts + 10 designs + review notes; zero products created |
| **3 — Draft-First week** | Preset A | 10 draft products; publish 1; sell 1; fulfil 1 |
| **4 — Auto-Publish** | Preset B | two consecutive unattended weeks, no deny-list misses, spend within cap |

### 7.1 The three presets

| Preset | Behaviour | When |
|---|---|---|
| **A — Draft-First** | everything prepared, one approval publishes | weeks 2–5 |
| **B — Auto-Publish Safe Subset** | auto-publishes only deny-list-clean, template-matched designs; queues the rest | after ~6 clean reviews |
| **C — Creative-Only** | research + designs + social/email, **no commerce** | week 1 |

**Recommendation:** C → A → B. Preset B should not be enabled until the deny-list has been exercised against **40+ real concepts**.

---

## 8. Configuration runbook (WP-CLI)

```bash
P=/home/1099434.cloudwaysapps.com/rkrceaapez/public_html
```

### 8.1 Provider (blocking)

```bash
# stage the key 600, merge without touching other settings, then shred
wp eval '$s=get_option("wp_mcp_ai_settings",array()); $s["openai_api_key"]=trim(file_get_contents("/home/master/.oai")); update_option("wp_mcp_ai_settings",$s); echo "ok";' --path=$P --allow-root
shred -u /home/master/.oai
wp mcp-ai provider test openai --path=$P --allow-root
```

Repeat with `gemini_api_key` for the image stage (Gemini is the better image model here).

### 8.2 Toolkits

```bash
for k in enable_ecommerce_toolkit enable_social_media_toolkit \
         enable_image_production_toolkit enable_vision_analysis_toolkit \
         enable_crm_toolkit enable_analytics_toolkit \
         enable_media_toolkit enable_document_generation_toolkit
do wp mcp-ai toolkit enable "$k" --yes --path=$P --allow-root; done

wp mcp-ai toolkit list --path=$P --allow-root | grep -v disabled
wp eval '$r=WP_MCP_AI_Tool_Registry::get_instance(); echo count($r->get_tools())."\n";' --path=$P --allow-root
```

Leave every other toolkit disabled. Enabling more changes the tool surface the director can reach.

### 8.3 Guardrails

```bash
wp eval '
$s=get_option("wp_mcp_ai_settings",array());
$s["hourly_budget"]=5; $s["enable_cost_tracking"]=1;
$s["destructive_ops_require_confirmation"]=1;
update_option("wp_mcp_ai_settings",$s); echo "guardrails set\n";' --path=$P --allow-root
```

### 8.4 Printful (done — verify only)

```bash
wp mcp-ai connection list --path=$P --allow-root
wp eval '$c=new WP_MCP_AI_Printful_Client("conn_iiiydliubarl"); $s=$c->get_stores(); echo $s["items"][0]["name"]." (".$s["items"][0]["id"].")\n";' --path=$P --allow-root
```

### 8.5 Assistants

```bash
wp mcp-ai assistant create --title="Drop Director" --status=publish \
  --provider=openai --model=gpt-4o \
  --tools="deep_research,web_search,generate_image_ai,create_product_advanced,generate_social_captions,semantic_content_search" \
  --system-prompt="$(cat /home/master/drop-director.txt)" --porcelain --path=$P --allow-root
```

Then strip write tools from every assistant except `Publisher`:

```bash
wp mcp-ai assistant tools <id> --remove=create_product_advanced,publish_to_social --path=$P --allow-root
```

### 8.6 Schedules

There is **no `schedule create` CLI**. Use the manager's validated API:

```bash
wp eval '
$r = WP_MCP_AI_Pro_Schedule_Manager::create_schedule( array(
  "schedule_type" => "assistant_run",
  "schedule"      => "wp_mcp_ai_weekly",
  "name"          => "Weekly drop - director",
  "assistant_config" => array(
      "assistant_id" => DIRECT,   // Drop Director post ID
      "message"      => "Run this week drop. Produce the 10-concept manifest and stop before publishing.",
      "max_agentic_iterations" => 12,
  ),
  "enabled" => true, "notify_on_failure" => true,
  "notify_email" => "ops@dapperjamaican.com",
), 1 );
echo is_wp_error($r) ? "ERR: ".$r->get_error_message() : "schedule:".$r; echo "\n";' --path=$P --allow-root
```

Valid `schedule_type` values: `task`, `workflow`, `assistant_run`, `channel_broadcast`, `workflow_builder`. Recurring schedules start one full interval from creation.

---

## 9. Risks

| Risk | Likelihood | Mitigation |
|---|---|---|
| Deny-list miss ships an IP-infringing design | medium | Preset A/B human review; zero-tolerance scan; 3 wordless pieces per drop |
| Provider cost overruns on image generation | medium | `hourly_budget`; 10 images/run; Gemini for images |
| Printful order created twice (API + Woo plugin) | low | `_dapper_drop` meta gate (§6.4 #3) |
| Mockup URLs expire (72 h) | medium | stage 4 downloads immediately into the Media Library |
| AI-content disclosure missed | medium | publish gate; platform flag checked in stage 6 |
| Loop recurses / repeats a concept | low | manifest + memory; preflight rejects duplicate titles |
| Woo product created without Printful linkage | low by design | fulfilment is order-time; no linkage required |
| Oversell of a limited drop | low | atomic `UPDATE … WHERE sold + n <= quota` (§6.3); cart validation for UX; release on failed/cancelled orders |
| Licence breach: stock asset used on merchandise against its terms | medium | §5.5 matrix; rights check in stage 2; Envato Elements barred outright |

---

## 10. Out of scope

- Any change to Proposals 185's storefront/fulfilment phases.
- Plugin code changes beyond §1.4 item 5 (defects 1–4 are filed, not fixed here; item 5 is fixed in 1.2.32).
- Paid advertising, influencer outreach, and discounting.
- Multi-currency / multi-region pricing.
- Migrating the existing 21 products to the drop model — they stay as the permanent catalogue.

---

## 11. Open decisions for the owner

1. **Product shape** — *resolved: 10 designs per drop; **5 colours chosen per design, any size, 10 purchases total per design**.* Per-variation stock is deliberately disabled and the cap is an atomic product counter (§6.3).
2. **Price** — match the existing $22.50, or premium-price the limited drop?
3. **Email platform** — Mailjet/Brevo (plugin-native) or install the Newsletter plugin for subscriber management?
4. **Social credentials** — Instagram/TikTok app credentials available now, or publish to Facebook only for the first month?
5. **Legal review** — do you want the deny-list reviewed by counsel before Preset B?
6. **Stock imagery** — proceed AI-only plus public domain (recommended, zero licence cost), or buy merchandise licences (Adobe Stock Extended / Shutterstock Enhanced) for specific pieces?
7. **Home for this document** — keep as Proposal 192 in the plugin repo, or also mirror it as a machine-local ops skill?

---

## 12. References

- Printful Help Centre — *How do I create and use a manual order / API store?*
- Printful API — Store Products vs Ecommerce Sync resources (the 400/405 boundary in §1.2)
- US Copyright Office — human-authorship requirement for copyright
- Meta / TikTok — AI-generated content disclosure requirements (2026)
- Envato — *Prohibited Usage of Envato Items* (updated 2026-10-27) — the POD prohibition and merchandising test quoted in §5.5
- [Proposal 185](./185-print-on-demand-storefront-and-printful-integration-plan.md) — POD storefront and Printful integration (Phase 0 unblocked by this work)
- [Proposal 129](./129-outreach-crm-sellbird-hardening-proposal.md) — pre-send gate and unsubscribe contract for the email stage
- Skills: `design-campaign-orchestration`, `design-social-publishing`, `design-email-marketing`, `design-image-generation`, `design-product-research`, `design-pro-schedule-manager`, `design-pro-workflow-builder`
