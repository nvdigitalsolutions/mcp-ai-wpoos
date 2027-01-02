# Proposal 231 — Content Graph: a "continuous" lens experience (ambient stage, view presets, cluster LoD, tour, sort-basis chips)

- **Status:** 📋 Proposed (2026-12-24)
- **Date:** 2026-12-24
- **Author:** NV oOS product/architecture (Zed research session)
- **Target surfaces:** `plugins/nvoos-content-graph` (canonical explorer JS/CSS + `Visual\Tokens` + `Admin\Sections\AppearanceSection` + `Rest\Controller::getVisualConfig`) and, via the vendored sync, `addons/pro/assets/spa-v2/src/features/knowledge-graph/`; **plus** a new Velocity/forge **graph-showcase** template for the optional continuous stage (§4.7–4.9, §6)
- **Track A:** plugin-side enhancements (waves 1–5, ~7–11 dev-days)
- **Track B:** continuous-UI-style Velocity static showcase built on the 065 npm packages (waves 6–8, ~5–8 dev-days; optional / later, gated)
- **Related:** [034](./034-nvoos-content-graph-visual-experience-enhancement.md) (visual experience system this builds on), [065](./065-content-graph-npm-packages-proposal.md) (theme engine + typed REST client extraction), [237 Focal-point graph navigation](./237-focal-point-graph-navigation-proposal.md) (recentre / grab / keyboard parity on the 2D explorer, stays Cytoscape-only), `.agents/skills/mcp-ai-wpoos-content-graph-spa/SKILL.md`, `.agents/skills/nvoos-forge-deploy/SKILL.md`
- **Implementation plan:** [`../plans/231-content-graph-continuous-experience-implementation-plan.md`](../plans/231-content-graph-continuous-experience-implementation-plan.md)
- **Research basis:** the continuous-UI reference (Chuanqi Sun, `code.chuanqisun.com/continuous-ui/`) plus 2025–2026 graph-UX, spatial-UI and WCAG 2.2 sources (§2).

---

## 0. Executive summary

The Content Graph explorer shipped its **visual experience system** in 1.0.4 (Proposal 034): themes, icons, legend, minimap, zoom cluster, layout presets, edge styling, label LOD, keyboard nav, reduced motion. What it did **not** ship is the *ambient, presentational* interaction axis that the continuous-UI experiment demonstrates: a full-bleed stage where chrome recedes, the graph *is* the interface, and named **views** switch the whole lens (layout + encoding + theme + filter) in one gesture.

This proposal adds six additive, opt-in capabilities to the existing explorer:

1. **Lens (Present) mode** — hide the admin chrome; the graph fills the viewport with a floating pill (mode toggle, fit, exit). `F` toggles; `Esc` exits.
2. **Depth-field focus** — on select/hover, the ego-neighborhood becomes foreground, the rest of the graph fades to a faint starfield; distant edges drop out. A literal implementation of the spatial "foreground / midground / background" rule.
3. **View presets** — a *view* is a bundle `{layout, color_by, edge_style, show_legend, show_edges, label_lod, theme}` with a name. One click/keystroke switches the whole lens; saved per user (user meta) as personal views; three ship as defaults.
4. **Cluster level-of-detail** — below a zoom threshold, collapse communities into compound blobs (count labels) and expand them as the user zooms in. Uses the `community_id` field that 034 §2.1 noted was fetched but never visualized.
5. **Auto-pilot tour** — a reduced-motion-gated focus walk over top-degree nodes/communities with the detail sidebar following; off by default; for demos, Playground blueprints and marketing screenshots.
6. **Sort/encoding basis chips** — a compact chip row that changes *what the graph is organized/colored by* (type / community / degree / recency), re-running the layout against that basis.

**Non-goals:** no camera-backed hand-tracking gestures, no sound packs, no reel/HUD framing, no 3D layout, no WebGL/library swap. Those are novelty in the reference and fail the WordPress-admin context and WCAG parity (§4.3). *(Amended 2027-01-02: [Proposal 238](./238-content-graph-3d-lens-proposal.md) scopes an opt-in, lazy 3D lens to the plugin admin explorer; the default explorer, the 2D engine and the frontend embed are unchanged.)*

**Recommendation:** implement Track A (all six) **inside the plugin** behind opt-in settings and a new `visual_*` settings group + `Tokens::visual_config()` keys. Implement Track B (the continuous-style stage) as a **Velocity static forge site** consuming the same read REST through the two Proposal 065 npm packages — separate from, not a replacement for, the plugin admin (§6).

**Effort:** ~7–11 dev-days for Track A across five waves (Lens+Focus, View presets, Basis chips, Cluster LoD, Tour); ~5–8 dev-days for Track B across three waves (065 packages → showcase template → Velocity static deploy). Full breakdown in the implementation plan.

**Decision requested:** approve the proposal and the wave plan; confirm D-1 (Track A plugin-side, Track B forge static showcase — not a replacement admin), D-2 (opt-in defaults), D-3 (no gesture/sound novelty).

---

## 1. Current state (verified against the codebase)

| Aspect | Current state | File |
|---|---|---|
| Rendering engine | Cytoscape.js `^3.28` + `cytoscape-fcose`, vendored locally | `plugins/nvoos-content-graph/package.json`, `assets/vendor/` |
| Token engine | Single source of truth: themes, palettes, icons, shapes, edge families, WCAG math, `visual_config()` + `presets()` | `src/Visual/Tokens.php` |
| Admin explorer JS | IIFE (`jQuery`), ~1.4K LOC: themes, legend, minimap, zoom cluster, layout presets, edge style, hover focus, edge flow, label LOD, export | `assets/js/content-graph-admin.js` |
| Admin markup | Toolbar (`#nvoos-content-graph-search`, `-type-filter`, `-layout-select`, `-edge-style`, zoom cluster, export, fullscreen), legend/minimap containers, `#nvoos-content-graph-sidebar` | `src/Admin/SettingsPage.php` (~L317–376) |
| Settings section | `AppearanceSection` (`visual_preset`, `visual_theme`, `visual_color_by`, `visual_show_icons`, `visual_edge_style`, `visual_label_font_size`, `visual_min_label_zoom`, `visual_anim_enabled`, `visual_hover_focus`, `visual_edge_flow`, per-type color/icon grids) | `src/Admin/Sections/AppearanceSection.php` |
| Config delivery | `wp_localize_script('nvoosContentGraphAdmin', … 'visual' => Tokens::visual_config($settings), 'presets' => Tokens::presets())` | `src/Admin/SettingsPage.php` ~L504 |
| REST | `nvoos-content-graph/v1` read routes + `GET /graph/visual-config` returns `{visual, presets, height, max_nodes}` | `src/Rest/Controller.php::getVisualConfig()` |
| Frontend embed | `[nvoos_graph]` shortcode + Gutenberg block with `visual` overrides | `src/Frontend/Shortcode.php` |
| SPA page | `#/knowledge-graph` page + vendored `upstream/` copy of the explorer JS | `addons/pro/assets/spa-v2/src/features/knowledge-graph/` |
| Data signals available | `community_id`, `relation`, `degree`, node `type`, edges — communities are shown in the sidebar but **never visualized**; 034 §2.1 listed this as a gap | `content-graph-admin.js`, `src/Graph/` |
| Layout presets | `#nvoos-content-graph-layout-select` (fcose / concentric / grid / cose-bilkent …) — layout only, not a *view* | `SettingsPage.php` ~L328 |
| Perf budgets | `EDGE_BUDGET=2000`, `DENSITY_AT=500`, `EDGE_FLOW_MAX=300` already encoded | `content-graph-admin.js` L34–37 |
| Reduced motion | 034 §7.6 says animation collapses to 0 when the OS asks; verify it is honored before adding tour motion | `content-graph-admin.js`, `content-graph-admin.css` |

**What is missing (the gap this proposal closes):**

- No way to hide the admin chrome — the graph is always framed by a toolbar and sidebar.
- No "focus+depth" visual; hover focus exists but there is no ego-neighborhood starfield.
- Layout presets change *layout only*; encoding, theme and filter do not travel with them.
- `community_id` is unused for layout/LoD.
- No guided/auto tour; no basis chips; no way to say "show me this graph organized by recency".

---

## 2. Research synthesis — the continuous-UI reference and the standards applied

### 2.1 The reference (what it is, what to take, what to reject)

`code.chuanqisun.com/continuous-ui/` ("HELIOS · Semantic Codex", MIT, one-folder experiment) is a single-file, camera-driven **stage**, not a graph UI. Its structure:

- Full-bleed `<section class="reel-frame">` stage with HUD chrome (top brand bar, bottom focus line, corner registration marks), a background `<canvas>`, and layered DOM node/edge/SVG layers.
- An off-canvas **Director rail** (`H`/`R`/`F`): layout presets ("Stellar / Orbit / Matrix / Spectra"), **sort-basis chips** (`σ ALL / Φ₁ MASS …`), theme sets, sound packs, "optics" sliders (zoom, lens aperture, response speed), **auto-pilot tour**, clean-crop toggle.
- **Keyboard-first parity** for everything (`V` views, `S` sort, `1–3` theme, `H/F` clean crop / fullscreen, `Space` pan/tour).
- Optically a **lens**: the HUD can be hidden so only the visualization remains.

| Reference pattern | Adopt? | Why |
|---|---|---|
| Full-bleed stage with chrome that recedes (clean crop) | ✅ **Lens mode** | Highest-leverage, cheap (CSS + one class), fits the explorer exactly |
| Named **views** that switch the whole lens | ✅ **View presets** | Turns layout presets into first-class perspectives (Bloom pattern) |
| **Sort/encoding basis** chips | ✅ **Basis chips** | One tap re-bases the layout + color encoding |
| **Auto-pilot** tour | ✅ **Tour** (motion-gated) | Demo/screenshot/Playground value |
| Depth layering (foreground / midground / background) | ✅ **Depth-field focus** | Spatial rule → graph semantics |
| Camera-backed hand tracking (`getUserMedia` + MediaPipe) | ❌ | Not a WordPress-admin interaction; privacy + permission surface; WCAG parity problem |
| Sound packs | ❌ | Novelty; no accessibility value; not requested |
| Reel-frame HUD (registration marks, lens aperture, response-speed sliders) | ❌ | “Demo reel” chrome, not an admin tool; we take only the **chrome-recedes** idea |

### 2.2 Industry standards applied

| # | Standard / finding | Source | Application in this plan |
|---|---|---|---|
| 1 | **Ambient / Immersive view**: replace the panel with an expansive spatial canvas; language recedes to the margins | Google Design, *Designing the Next Interface with Gemini* (2025) | Lens mode: the canvas fills the viewport; controls collapse to a floating pill |
| 2 | **Depth layers, one job each** (foreground = interactive, midground = supporting data, background = ambient) | Ripplix *Spatial UI* (2026); UX Planet *Spatial UX* (2025) | Depth-field focus: ego-neighborhood foreground, community midground, rest a faint starfield |
| 3 | **Progressive disclosure + level-of-detail** — clusters collapse, detail appears on zoom | Tom Sawyer *Large-Scale Graph Visualization*; Brath *perceptual scalability* (2026); NSF *progressive sub-graph explorations* | Cluster LoD by zoom band; extend the existing label LOD |
| 4 | **Named perspectives + legend + minimap** are flagship chrome (Bloom) | Neo4j Bloom user guide; 034 §3.1 | View presets as perspective bundles; keep legend/minimap available in Lens mode |
| 5 | **Color by class; edges by predicate family; legend; edge labels on demand** | yFiles *KG visualization guide*; 034 §7.1–7.3 | Basis chips reuse; depth-field dims rather than recolors |
| 6 | **Details-on-demand, never pan-forever** (anti-patterns: implied certainty, no filter/search) | AI UX Playground *Knowledge Graph* pattern | Lens mode must keep search/filter reachable; dimmed nodes stay interactive |
| 7 | **WCAG 2.2 SC 2.5.7 Dragging Movements (AA)** — every drag has a single-pointer alternative | W3C WAI Understanding 2.5.7 | Pan/zoom stay keyboard + button operable (already true); no pinch-only gestures; tour is keyboard-closable |
| 8 | **WCAG 2.2 SC 1.4.1 / 1.4.11 / 2.3.3** — never color-only; non-text contrast ≥3:1; motion honors reduced-motion | 034 §3.2; WCAG | Depth dimming must keep ≥3:1 for *selected* and *focused* nodes; tour off under reduced-motion |
| 9 | **Keyboard-first navigation** is a quality signal for graph UIs | Cambridge Intelligence UX guide | Each new control ships with a key + documented legend (mirror the reference's keys block) |
| 10 | **Researched defaults, user overrides**; tokens, not inline values | 034 §4; `design-color-systems` skill | Every new visual knob is a token; defaults validated by the contrast gate |

### 2.3 What this proposal deliberately does **not** change

- No library swap (stay Cytoscape 3.28 + fcose; no WebGL/Sigma/OGMA).
- No new JS build toolchain (the plugin ships hand-written ES5-style JS).
- No data-model change (nodes/edges tables, extraction logic untouched).
- No per-node user CSS injection (security surface) — all visual knobs go through sanitized allowlisted settings/tokens.
- No WG/ 3D layouts, edge bundling algorithms, or server-side layout computation.

> **Amended 2027-01-02 — [Proposal 238](./238-content-graph-3d-lens-proposal.md):** the WebGL and JS build-toolchain clauses above remain true for the default 2D explorer and its engine. 238 adds an **opt-in, lazy 3D lens** to the plugin admin explorer (vendored 3d-force-graph + three.js served locally, no CDN, no swap of Cytoscape 2D, which stays the default; the frontend embed stays 2D).

---

## 3. Design principles

1. **Opt-in, backwards compatible.** Default settings reproduce today's explorer exactly; a user who never opens Appearance sees no change.
2. **One engine, two surfaces.** New visual decisions live in `Tokens` (PHP) and the theme engine (`content-graph-theme.js`); admin and frontend consume the same keys, and the vendored SPA copy follows via the documented sync.
3. **Motion is earned.** No new animation runs without `prefers-reduced-motion: no-preference`; tour is off by default and cancels on any user input.
4. **Keyboard + single-pointer parity for every new control.** No gesture-only or hover-only feature.
5. **Redundant encoding preserved.** Depth dimming contrasts; selected/focused nodes stay ≥3:1; icons/legend remain.
6. **Perf budgets preserved.** Cluster LoD and depth-field must be O(visible) class toggles, not per-node re-styles; no new O(n²) work.
7. **Persist only what the user owns.** Personal views live in user meta; site-wide presets live in the settings option; no schema migrations.

---

## 4. Feature specification

### 4.1 Lens (Present) mode

- **Trigger:** a toolbar button (`#nvoos-content-graph-lens-btn`, new) + `F` key (when the explorer has focus) + a floating exit pill. `Esc` exits.
- **Behaviour:** toggles a class on the explorer wrapper (`nvoos-cg-lens`) + `document.body`; the toolbar/sidebar/legend/minimap collapse to a **floating pill** (toggle, fit, legend, exit) pinned to a corner. The graph container expands to the viewport (`position: fixed; inset: 0; z-index` in the admin layer's ladder).
- **Defaults:** off. Remembered per session only (no option write).
- **Accessibility:** `aria-expanded` on the toggle; focus returns to the toggle on exit; the floating pill is keyboard-operable; no layout shift of the canvas (Cytoscape re-`fit()` after the resize, debounced).
- **Reuse:** the existing `#nvoos-content-graph-fullscreen-btn` and zoom cluster already prove the resize path; Lens mode is the *chrome*-hiding sibling of Fullscreen.

### 4.2 Depth-field focus (ego-neighborhood starfield)

- **Trigger:** node select (click) and/or hover (reuse `visual_hover_focus`, already on by default).
- **Behaviour:** compute the selected node's ego-neighborhood (1-hop, plus optional 2-hop via the existing adjacency already used by the sidebar); add a `cg-dim` class to all non-neighborhood nodes and their incident edges; add `cg-near` to the neighborhood; fade the dimmed layer to a low opacity *with lightness sufficient to keep selected/labeled nodes ≥3:1*.
- **Implementation:** Cytoscape class-based style rules (`node.cg-dim { opacity: …; }`), toggled with `elements().removeClass/addClass` — no per-node style writes.
- **Guard:** never dim below the point where the *selected* node halo/label stays ≥3:1; no dimming when the graph is ≤~30 nodes (everything is foreground).
- **Frontend parity:** shortcode/block attribute `depth_focus="1"` (default on for admin, on for frontend).

### 4.3 View presets (perspectives)

A **view** is a named bundle:

```json
{
  "id": "explore",
  "label": "Explore",
  "layout": "fcose",
  "color_by": "type",
  "edge_style": "plain",
  "show_legend": true,
  "show_edges": true,
  "min_label_zoom": 0.35,
  "theme": "dark"
}
```

- **Shipped defaults:** `explore` (fcose, type, plain, legend on), `communities` (community, community color, legend on), `density` (fcose, type, haystack edge, labels at higher zoom). Mirrors the reference's named views without the HUD framing.
- **Storage:** site-wide defaults from `Tokens::presets()` (extended); **personal views** in user meta (`nvoos_content_graph_views`, sanitized, capped e.g. 12). No option-schema migration.
- **UI:** the existing `#nvoos-content-graph-layout-select` gains a sibling **view selector** (or the layout select becomes the view select with layout still changeable); a "Save current view" action stores the current bundle; keyboard `V` cycles views.
- **Contract:** `GET /graph/visual-config` returns `presets` (already) plus `views` (new); the SPA page passes them through unchanged. The vendored sync applies as per the content-graph-spa skill.

### 4.4 Cluster level-of-detail

- **Trigger:** zoom band (default `collapse_below = 0.5`, `expand_above = 0.8`, both settings) when `community_id` is present on nodes.
- **Behaviour:** below the collapse threshold, hide member nodes and render **compound cluster nodes** (one per `community_id`) with a count label; above the expand threshold, dissolve compounds and show member nodes again. Uses Cytoscape compound nodes (`parent`), which 034 §3.3 explicitly listed as a "future cluster-by-community view".
- **Data:** `community_id` already fetched; no data-model change. For community-less nodes, fall back to leaving them visible (no compound).
- **Perf:** compound collapse *reduces* visible elements in the low-zoom band (a win for the existing `EDGE_BUDGET`).
- **Accessibility:** cluster nodes carry an `aria-label`-ed legend entry; expanding is keyboard-operable (zoom buttons, not pinch).
- **Fallback:** if compounds misbehave under fcose on a given Cytoscape version, ship the LoD as **label-only collapse** (dim members, keep hull labels) — gated by a `visual_cluster_mode` feature flag (`compound` | `label` | `off`, default `off` in 1.0.x, `label` after validation).

### 4.5 Auto-pilot tour

- **Trigger:** `#nvoos-content-graph-tour-btn` + `T`; off by default; **disabled/skipped** when `prefers-reduced-motion: reduce`.
- **Behaviour:** a timed walk over top-degree nodes (or communities when `color_by=community`): focus/select each, pan/zoom to it, update the sidebar; interval ~2.5 s; **cancels on any pointer/keyboard input**; a progress line ("3 / 12 · Topic: AI safety").
- **Not a slide deck:** it is the existing explorer driving focus, so export/screenshot remain coherent.
- **Use:** Playground demo blueprint (`plugins/nvoos-content-graph/blueprints/`), wp.org screenshots (`bin/capture-nvoos-content-graph-screenshots.js`), and a marketing "watch the graph" loop.
- **Accessibility:** role=status progress (aria-live polite); Esc/`T` stops; no motion under reduced-motion.

### 4.6 Sort/encoding basis chips

- **Trigger:** a chip row (new `#nvoos-content-graph-basis-chips`) + `S` cycles.
- **Behaviour:** basis ∈ `type | community | degree | recency`. Choosing a basis (a) sets `color_by` accordingly and (b) re-runs the layout so the graph *organizes* by that basis where the layout supports it (e.g. degree → `concentric`/sorted; community → `concentric`/grouped; recency → grid by date bucket if available). If a basis has no layout mapping, color-only with a clear label.
- **Data:** `type`, `community_id`, `degree` are present; **recency** needs the node's `modified`/`date` (confirm the REST node payload carries a date; else the chip is `degree`-only until the field is added — tracked as an open question in the plan).
- **Maps to the reference:** the `σ / Φ₁…Φ₅` basis chips become `All / Type / Community / Degree / Recency`.

### 4.7 Track B — the Graph Showcase template (continuous stage)

A new forge template `examples/nvoos-astro-forge/templates/graph-showcase/` — a single-route, full-bleed **stage** that renders a Content Graph as an ambient lens, built on the two Proposal 065 npm packages.

- **Inputs:** `site.json` `url` points at the WordPress site; the showcase reads the Content Graph REST namespace (`/wp-json/nvoos-content-graph/v1`) via `nvoos-content-graph-client`; a config block declares `graph.endpoint`, `graph.credentialEnv` (the **env name**, never the secret), `graph.views` (falls back to the server's `views`), `graph.tour` (off by default).
- **Reuse, not fork:** rendering decisions come from `nvoos-graph-theme` (the same `buildStylesheet` / `applyThemeToChrome` the plugin uses); data comes from `nvoos-content-graph-client`. No forked theme logic, no vendored jQuery IIFE (065 rejected that).
- **Stage UX (from the reference, de-novelised):** full-bleed canvas, receding chrome, a **director rail** (view presets, basis chips, theme, optics/zoom, tour), `V/S/1–3/F/T` keyboard parity, a reduced-motion gate on the tour, a visible focus ring on every control.
- **Fallback zero-state:** if the REST is unreachable or the credential is missing, render a static "graph unavailable" card + a documented setup note — never a white screen.
- **SEO/surfaces:** the forge's existing `llms.txt`, `robots`, sitemap and JSON-LD surfaces apply to the single landing route (it is still a site); the route is `noindex`-friendly for a staging/preview build.

### 4.8 Track B — auth & privacy model

- **Credential:** a **site-scoped, read-only** NV oOS assistant credential (`Authorization: Bearer cred_…`) — the read routes already accept it (`checkReadPermission()`); **never** `manage_options`, never `/build`, `/export`, `/sources*`. Stored only as an env var name in the profile; the secret lives in the deploy env (Cloudways), never in the repo.
- **Guest fallback:** for a public demo, the base-plugin guest token path is allowed (the read routes accept `X-WP-MCP-AI-Guest`); the showcase ships the guest token only for an explicitly public graph.
- **Data hygiene:** a public showcase publishes only *explicitly published* demo data (e.g. the Playground "Project Asteria" fixture or a curated subset). No draft/private nodes; no PII; no CMS secrets in the client bundle.
- **CORS:** cross-origin from the Velocity app origin needs the app origin in `cors_allowed_origins` **and** `/nvoos-content-graph/v1` in `wp_mcp_ai_cors_guard_route_prefixes` (same rule as the SPA page — content-graph-spa skill).

### 4.9 Track B — deploy on Cloudways Velocity (static tier)

Follows the `nvoos-forge-deploy` **static** contract:

| Piece | Value |
|---|---|
| Mirror branch | `site/<showcase-name>` (force-pushed) |
| Artifact root | **repo root** — flat `dist/` (`index.html`, `_astro/`, media, `_redirects`, `_headers`, no-op `package.json`) |
| `deploy.json` | `{ runtime: 'static', entry: …, outputDirectory: '.', generator, proposal: 231, generatedAt }` |
| Velocity app | Framework `Astro-csr` · Output Directory `.` · Build `npm run build` (the no-op) · Root `./` |
| Env | `NVOOS_CG_CREDENTIAL` (set in the Cloudways app env, not the repo); `NVOOS_FORGE_NOINDEX=1` on staging |
| Pull-after-mirror-push | yes — Velocity builds from the push, verify the served artifact, not the local build |

- The showcase is **optional and later**: it is a gated wave (wave 8), not a prerequisite for Track A. A site that only wants the admin explorer never touches it.
- Because it consumes the 065 packages, the template's dependency list is those two packages + Astro — no WordPress globals, no jQuery IIFE.

---

## 5. Architecture

### 5.1 Token/config additions (`src/Visual/Tokens.php`)

New `visual_defaults()` keys (all allowlisted; sanitized in `AppearanceSection::sanitize()`):

| Key | Values | Default |
|---|---|---|
| `lens_enabled` | bool | `true` |
| `depth_focus` | bool | `true` (reuses `hover_focus` for hover; select-focus independent) |
| `cluster_mode` | `off\|label\|compound` | `off` (Phase 4 flips to `label` after validation) |
| `cluster_collapse_below` / `cluster_expand_above` | float 0–1 | `0.5` / `0.8` |
| `tour_enabled` | bool | `false` |
| `tour_interval_ms` | int 1500–6000 | `2500` |
| `basis` | `type\|community\|degree\|recency` | `type` |
| `views` | array (site defaults) | three shipped |

`Tokens::presets()` → extended with the three view bundles; new `Tokens::default_views()` returns the bundle list; a new filter `nvoos_content_graph/views` lets addons register views (mirrors the `type_palette`/`visual_config` filters).

### 5.2 Config delivery

No new REST route is required for Phase 1–3: `GET /graph/visual-config` already returns `{visual, presets, height, max_nodes}`; it **adds `views`** (additive). The SPA page reads `views` from the same response. Personal views: add a small authenticated route `POST/GET/DELETE /graph/views` (cookie + nonce; `read` capability; user-meta storage) in Phase 2 only.

### 5.3 JS surface (`assets/js/content-graph-admin.js` + `content-graph-theme.js`)

- Lens/focus/cluster/basis are **class toggles + Cytoscape style rules**; the theme engine owns the class→style definitions so frontend parity is automatic.
- Tour is a small state machine (`tourStart/tourStep/tourStop`) inside the admin IIFE, reusing the existing `focusNode()`/`cy.animate` path.
- Views: a `applyView(view)` helper that sets the existing controls (layout select, color_by, edge style, legend, theme) to the bundle — no duplicated code paths.
- All new IDs must also exist in the SPA page's JSX toolbar (the content-graph-spa skill's "adding a NEW id requires the same id in the page's JSX" rule).

### 5.4 Settings UI (`AppearanceSection`)

Add a collapsed **"Lens & exploration"** subsection: `visual_lens_enabled`, `visual_depth_focus`, `visual_cluster_mode`, `visual_cluster_collapse_below`, `visual_cluster_expand_above`, `visual_tour_enabled`, `visual_tour_interval_ms`, `visual_basis`, plus a read-only list of views. Follow the section's existing `get_fields()`/`sanitize()` pattern; add the contrast-audit note where depth dimming touches contrast.

### 5.5 Frontend (`[nvoos_graph]` shortcode + block)

Additive attributes: `lens` (`0|1`), `depth_focus` (`0|1`), `cluster_mode`, `tour` (`0|1`), `basis`. Defaults mirror `Tokens::visual_defaults()`; per-instance atts override, exactly like 034's `theme`/`show_legend`.

---

## 6. Two tracks: plugin-side enhancements + a Velocity *showcase* (the deployment question)

The question "does this have to be a separate Velocity app?" was asked; the answer is **two tracks, both adopted**:

- **Track A — plugin-side enhancements** (waves 1–5, §4) ship **inside the plugin** — the DOM/Cytoscape/CSS work is delivered through the already-live `nvoos-content-graph/v1` REST + `visual-config` route and consumed by both the WP admin page and the vendored SPA copy. No hosting needed.
- **Track B — a continuous-UI-style showcase** (waves 6–8, §4.7–4.9) is a **separate Velocity *static* forge site** that consumes the same REST data through the two Proposal 065 npm packages (`nvoos-graph-theme` for rendering decisions, `nvoos-content-graph-client` for typed data). It is **not a replacement for the plugin admin** — it is a presentational, full-bleed, kiosk/demo surface (the part of the reference the admin explorer deliberately does not become).

Track B is only permitted to stay in the repo's package rubric because it is built on the two 065 packages (zero WordPress globals, zero runtime deps, ES modules + `.d.ts`); it does **not** vendor the jQuery IIFE (`065` already rejected `content-graph-admin.js` as a package for exactly this reason).

| Want | Track | Home | Model |
|---|---|---|---|
| Lens/focus/cluster/tour/basis in the admin + SPA | A | **Plugin** (`nvoos-content-graph`) | §4.1–4.6, waves 1–5; SPA follows via vendored sync |
| Out-of-WP embed / dashboard | A-prereq | **npm packages** (065) | `nvoos-graph-theme` + `nvoos-content-graph-client` |
| Full-bleed continuous-style showcase / kiosk | B | **Forge static site** (Velocity) | `nvoos-forge-deploy`; consumes 065 packages over the read REST routes; no camera/sound |

### 6.1 Track B specifics (the showcase)

**What it is.** A one-page, full-bleed **stage** that renders a site's Content Graph as an ambient, presentational lens — the "clean crop" idea from the reference, rebuilt as a normal Astro static site, driven by data instead of a camera:

- **Full-bleed canvas** with chrome-as-HUD that can recede; a **director rail** (view presets, basis chips, theme, tour, optics/zoom).
- **Data:** read-only Content Graph REST (`/graph`, `/graph/visual-config`, `/nodes`, `/edges`) via `nvoos-content-graph-client`; rendering via `nvoos-graph-theme` + Cytoscape (the same engine decisions as the plugin, no forked logic).
- **Auth:** the read routes already accept **assistant credentials** (`Authorization: Bearer cred_…`) — the showcase ships a **site-scoped, read-only** credential (never `manage_options`, never a write route). Guest-token fallback is also supported for a public demo.
- **Deploy:** the `nvoos-forge-deploy` **static tier** — mirror branch `site/<name>`, flat `dist/` at repo root, `deploy.json` `{ runtime: 'static', outputDirectory: '.' }`, generic Cloudways Velocity app (Framework `Astro-csr`, output `.`, build `npm run build`).
- **Privacy/security:** public showcase = *explicitly published* demo data only (the Playground "Project Asteria" fixture or a curated subset); no draft/private nodes; the credential is read-only and site-scoped; no CMS secrets in the client.
- **Accessibility:** the release stage is *presentational*, but it stays WCAG 2.2 AA — keyboard parity for every HUD control (`V/S/1–3/F/T`), no auto-play under reduced-motion, visible focus, no hover-only or gesture-only feature.
- **What stays rejected from the reference:** camera-backed hand tracking, sound packs, reel registration marks, lens-aperture sliders. The showcase takes the *stage + views + tour* idea, not the novelty.

### 6.2 Why Track B is not built as a *plugin admin* page and not as an *Astro content site*

- Not a plugin admin page: it is a deliberately full-bleed, chrome-free, presentational surface and a public/embed demo — the admin explorer must stay a tool.
- Not a standard forge **content** site: the `templates/blog` generator is a WordPress **content** pipeline (`collections`, `wp-loader`, routes, SEO). The showcase is a **data app** that reads the graph REST, so it needs a **dedicated template** (`templates/graph-showcase`, §4.7) — the forge already supports an explicit `template` path and additive variants (§4.9), so this is a template contribution, not a second generator.
- The showcase can still use the forge's SEO/robots/sitemap/`llms.txt` surfaces for its single landing route (it *is* a site after all), but its data is the graph, not posts.

### 6.3 WordPress.org compliance (the plugin is a wp.org listing)

The plugin ships from WordPress.org (`nvoos-content-graph`, GPL-3.0-or-later, 18/18 guideline sign-off at 1.0.7 + PCP 0 ERRORs), so **every wave must stay within the 18 guidelines and the Plugin Check (PCP) gate**. This is a first-class constraint, not an afterthought:

| Guideline / gate | What it means for this proposal |
|---|---|
| **7 (no tracking / no phone-home)** | No new `wp_remote_*` calls; no analytics/telemetry. The new capabilities are pure client-side DOM/Cytoscape + settings — **no new outbound network from the plugin**. `recency` basis, poll/tour, views all read local data. |
| **6 (SaaS documented)** | No new external services are introduced by Track A. If a future option contacts a service it must be **opt-in, default OFF**, disclosed in `readme.txt == External services ==`. |
| **8 (no CDN-loaded JS/CSS)** | No new CDN. Cytoscape/fcose stay the vendored local copies (`assets/vendor/`); the new code is plain plugin JS/CSS. No `jsdelivr`/`cdnjs`/`unpkg`/`googleapis`. |
| **4 (human-readable, ship source)** | The explorer stays hand-written unminified ES5-style JS; no new minified bundle beyond the existing vendored upstream libs + their `LICENSE`. |
| **13 (use WP bundled libs)** | No new vendor library. No jQuery copy; no SimplePie. |
| **1/2 (licensing / third-party credits)** | No new bundled dependency → no new credit. (Track B’s 065 packages are MIT, but Track B is *not* shipped in the wp.org plugin ZIP — §6.1.) |
| **10 (no unsolicited links/credits)** | No "powered by"/attribution in the new UI; no unsolicited link on the tour/view controls. |
| **11 (contextual, dismissible notices)** | Any new admin notice (e.g. a first-run hint for Lens mode) is `is-dismissible`, scoped to the plugin page, and self-removing. |
| **16 (complete plugin; readme at root)** | `readme.txt` exists; no structural change. |
| **15 (version/stable tag/trunk)** | Bump `Version:` + `Stable tag:` + `CHANGELOG.md` on release; `readme.txt` changelog current. |
| **PCP gate** | The `Plugin Check (content-graph)` CI job (`build-nvoos-content-graph.yml`) must stay **0 ERRORs** on every wave. No obfuscation/split-string tricks to silence a sniff; allowlist only with a written rationale. |

**Documentation obligations (Track A):** update `readme.txt` in the same release — the new capabilities are settings, not services, so no **External services** change is required, but the **Description / FAQ / Screenshots** must mention Lens mode, views, basis chips, cluster LoD and the tour if they are user-visible.

**Screenshot / Playground path:** the wp.org listing already ships `screenshot-1..6` and the **Preview** blueprint ("Project Asteria"). The tour and Lens mode are ideal for **new listing screenshots** (add `screenshot-7`–`9`) and the Playground preview (auto-tour on the demo graph); regenerate via `bin/capture-nvoos-content-graph-screenshots.js` and `bin/generate-content-graph-blueprint.php` — **no external asset**. The `.wordpress-org/` build (SVN `assets/`) is updated at upload, not in the plugin ZIP.

**Track B is deliberately outside the wp.org ZIP.** The showcase is a separate Velocity static site consuming the Content Graph REST — it is **not** shipped in the plugin and is not part of the wp.org listing. It must nevertheless respect the same data-disclosure rules (published data only; read-only credential) because it is operated by the same vendor.

---

## 7. Risks & mitigations

| Risk | Likelihood | Mitigation |
|---|---|---|
| Lens mode resize jank in the WP admin / SPA | M | Debounced `cy.resize()+fit()`; reuse the proven fullscreen path; test in both surfaces |
| Cytoscape compound nodes misbehave with fcose (layout) | M | Ship `cluster_mode=label` fallback first; `compound` is opt-in until validated; flag default `off` |
| Depth dimming fails 3:1 contrast | M | Contrast gate in PHPUnit + a runtime clamp; no dimming ≤30 nodes; selected node never dimmed |
| Tour violates reduced-motion | L | Hard-gate on `prefers-reduced-motion`; off by default; cancel on input |
| Recency basis has no date field in the node payload | M | Open question; basis chip supports `degree` until the field is confirmed/added |
| Vendored SPA copy drifts | M | Follow the content-graph-spa sync discipline (byte-identical body + documented wrapper delta; diff check) |
| Personal-views user-meta bloat / XSS | L | Sanitize + allowlist + cap (12); render via `.text()` only; no raw HTML |
| Perf regression on large graphs | L | Class toggles only; compound collapse reduces visible nodes; budget assertions in tests |
| **Track B:** showcase credential leaks | M | Read-only, site-scoped credential; secret only via Cloudways env; never in the client bundle; guest token only for an explicitly public graph |
| **Track B:** showcase serves draft/private nodes | M | Publish only explicitly published demo data; the read routes already require a valid credential/guest token; default `NVOOS_FORGE_NOINDEX=1` on staging |
| **Track B:** showcase drifts from the plugin theme engine | M | It imports `nvoos-graph-theme` (single source of truth); the plugin's theme engine is the upstream package |
| **Track B:** CORS blocks the Velocity origin | M | Add the app origin to `cors_allowed_origins` + `/nvoos-content-graph/v1` to the CORS guard prefix list at scaffold time |
| **Track B:** a static deploy is stale in the browser | L | The showcase reads the REST at runtime (client island), not a build-time snapshot; document the refresh model |
| **wp.org:** a new outbound call trips Guideline 7 / PCP | L | Keep the plugin wiring client-side only; no new `wp_remote_*`; any future remote option is opt-in default OFF + `== External services ==` disclosed |
| **wp.org:** a new CDN/asset trips Guideline 8 | L | No new CDN; vendored libs only; new code is `.js`/`.css` in the plugin |
| **wp.org:** PCP regresses on the release tree | M | Run the PCP gate every wave; no obfuscation tricks; allowlist only with rationale |
| **wp.org:** readme/screenshot drift on upload | M | Update `readme.txt` + `CHANGELOG.md` + `.wordpress-org` screenshots (7–9) in the same release; SVN `assets/` updated at upload |

---

## 8. Success metrics

- **Adoption:** % of sites with a non-default `visual_basis` or a saved view; tour usage (opt-in) — via existing settings telemetry if present, else qualitative.
- **Stability:** zero contrast-gate regressions; zero PHPUnit regressions across the plugin's ~163 Unit + ~27 Integration suites; `phpunit-content-graph` + `build-nvoos-content-graph` CI green.
- **Performance:** 300 nodes < 500 ms, 1,000 nodes < 2 s unchanged (034 §4.7 budget); Lens-mode resize < 100 ms.
- **A11y:** every new control keyboard-reachable; reduced-motion honored; automated a11y check passes on the explorer page.
- **Track B:** the showcase loads with the 065 packages only (no WP globals); `verify`/`build` gates green; a read-only credential cannot reach a write route (negative test); the stage passes the same keyboard/reduced-motion a11y checks.
- **wp.org:** the `nvoos-content-graph` listing stays at 18/18 guidelines with **PCP 0 ERRORs**; **no new outbound call** (Guideline 7), **no new CDN** (Guideline 8); `readme.txt` + listing screenshots (7–9) + the Preview blueprint are updated in the same release.

---

## 9. Open questions

1. Does the REST node payload carry a **date/modified** field for the `recency` basis? (Verify before Phase 5.)
2. Should **Lens mode** be per-user remembered (user meta) or session-only? (Recommendation: session-only in v1.)
3. How many **personal views** is the cap — 12 chosen; confirm with product.
4. Is the **tour** appropriate on the frontend shortcode, or admin-only? (Recommendation: admin + opt-in frontend attribute.)
5. Do we fold `layout_preset` into `view` so there is one control, or keep both? (Recommendation: one view selector; layout becomes a field of the view.)
6. **Track B:** which site/tenant hosts the showcase — a dedicated `nvoos-content-graph` demo tenant, or per-customer opt-in? (Recommendation: a dedicated demo tenant first; per-customer opt-in later behind the same template.)
7. **Track B:** should the showcase support the *Playground* fixture as its zero-data default (so it demos without a live CMS)? (Recommendation: yes — seed the graph via the existing Playground blueprint.)
8. **Track B:** do we publish the 065 packages first (they are a prerequisite), or bundle the theme engine locally in the template as an interim? (Recommendation: 065 packages first; no forked copy.)

---

## 10. Sources

- Chuanqi Sun, *Continuous UI* — https://code.chuanqisun.com/continuous-ui/
- Google Research, *Generative UI: a rich, custom, visual interactive user experience for any prompt* (2025) — https://research.google/blog/generative-ui-a-rich-custom-visual-interactive-user-experience-for-any-prompt/
- Google Design, *Designing the Next Interface with Gemini* — https://design.google/library/the-next-interface-gemini
- Tom Sawyer Software, *Large-Scale Graph Visualization* — https://blog.tomsawyer.com/large-scale-graph-visualization
- R. Brath, *Visualization of massive graphs: perceptual scalability* (2026) — https://richardbrath.wordpress.com/2026/07/02/visualization-of-massive-graphs-perceptual-scalability/
- NSF, *Rapid, Progressive Sub-Graph Explorations for Interactive…* — https://par.nsf.gov/servlets/purl/10176989
- yFiles, *Guide to Creating Knowledge Graph Visualizations* — https://www.yfiles.com/resources/how-to/guide-to-visualizing-knowledge-graphs
- Cambridge Intelligence, *Graph visualization UX* / *5 link visualization styles*
- Neo4j Bloom user guide (Perspectives, Legend, Map)
- AI UX Playground, *Knowledge Graph* pattern (anti-patterns) — https://aiuxplayground.com/pattern/knowledge-graph/
- W3C WAI, *Understanding WCAG 2.2 SC 2.5.7 Dragging Movements* — https://www.w3.org/WAI/WCAG22/Understanding/dragging-movements.html
- WCAG 2.2 SC 1.4.1, 1.4.11, 2.3.3
- Ripplix, *Spatial UI Guide 2026* — https://www.ripplix.com/blog/spatial-ui
- Repo: `docs/project/proposals/034-…`, `065-…`; `.agents/skills/mcp-ai-wpoos-content-graph-spa/SKILL.md`; `.agents/skills/nvoos-forge-deploy/SKILL.md`
- Forge: `examples/nvoos-astro-forge/lib/scaffold.ts` (explicit `template` path + additive variants), `lib/deploy-config.ts` (static tier pipeline), `sites/*.json` (profile contract), `templates/blog/` (the reference template)
- Velocity static-tier contract: `.agents/skills/nvoos-forge-deploy/SKILL.md` §"Tier 1 — static"
