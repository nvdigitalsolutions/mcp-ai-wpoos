# Proposal 238 — Content Graph 3D lens: an opt-in WebGL view for the plugin explorer

- **Status:** ✅ Shipped (2027-01-02) — plugin 1.3.0 (PR #9234, Phases 1–3) and 1.3.1 (PR #9242 sync parity; #9245 tracked bundle + screenshots; #9247 Plugin Check 0 findings)
- **Date:** 2027-01-02
- **Author:** NV oOS product/architecture (Zed research session)
- **Phase:** 5 — Proposal (Phases 0–3 planned)
- **Target surface:** `plugins/nvoos-content-graph` **admin explorer** — the WordPress.org plugin `nvoos-content-graph` (1.2.0 → 1.3.0): `assets/js/content-graph-admin.js`, `content-graph-theme.js`, new `assets/js/content-graph-3d.js`, new `assets/vendor/3d-force-graph/` (three.js bundled), `src/Admin/SettingsPage.php`, `src/Visual/Tokens.php`, `src/Schema.php`, `src/Admin/Sections/AppearanceSection.php`, `scripts/`, `readme.txt`, `CHANGELOG.md` / `changelog.txt`, `languages/*.pot`. The frontend embed (`[nvoos_graph]`) stays **2D** in v1.
- **Supersedes (scoped):** the "no 3D / no WebGL / no JS build toolchain" clauses of [231](./231-content-graph-continuous-experience-proposal.md) §0 and §2.3 and [237](./237-focal-point-graph-navigation-proposal.md) §6 — for the plugin's **admin explorer only**. Cytoscape 2D remains the default explorer, the precise editor and the frontend embed; the 2D engine is not swapped.
- **Non-goal (restated):** no 3D in the **frontend embed** by default; no VR/AR; no WebGPU; no new remote service or CDN.
- **Related:** [231 Content Graph continuous lens](./231-content-graph-continuous-experience-proposal.md) · [237 Focal-point graph navigation](./237-focal-point-graph-navigation-proposal.md) · [236 Profile living knowledge graph](./236-profile-living-knowledge-graph-proposal.md) (the profile explorer's shipped 3D lens is the reference implementation) · [034 Content Graph visual experience](./034-nvoos-content-graph-visual-experience-enhancement.md) · [065 Content Graph npm packages](./065-content-graph-npm-packages-proposal.md) · `plugins/nvoos-content-graph/WPORG-REVIEW-18POINT-SIGNOFF.md`
- **Research basis (fetched 2027-01-02):** WordPress.org Detailed Plugin Guidelines; three.js Migration Guide (r163 removed WebGL 1); 3d-force-graph 1.82.0 README + package metadata; W3C WAI Understanding SC 2.1.1 / 2.3.3 / 2.5.7 / 2.5.8 and WCAG 2.2; Joos et al. 2025 (arXiv:2506.09212); Ware & Mitchell 2008 (ACM TAP); measured bundle sizes (§2.4).

---

## 0. Executive summary

**Goal.** Add an **opt-in, lazily loaded 3D lens** to the NV oOS Content Graph plugin's **admin** explorer. 3D is a supplementary way to see depth layers, communities and global structure; Cytoscape 2D stays the default, the precise editor and the accessible baseline. Nothing about the graph data model, REST contract, database or the 2D engine changes.

Why now: the profile explorer already ships a 3D lens (`examples/nvoos-profile-graph`, Proposals 236/237) on the same graph family (Cytoscape 2D + `@nvdigitalsolutions/nvoos-graph-theme`), and the two surfaces now drift — the wp.org plugin stayed 2D because [231 §2.3](./231-content-graph-continuous-experience-proposal.md) and [237 §6](./237-focal-point-graph-navigation-proposal.md) ruled WebGL out. This proposal re-opens that decision **carefully and narrowly**: it answers the feasibility question under the 18 WordPress.org guidelines (§2.1), sets WCAG 2.2 parity requirements (§2.2), grounds the visual defaults in 3D-graph perception research (§2.3), enforces performance budgets (§2.4), and recommends the already-proven engine — **3d-force-graph + three.js** (MIT, same as the profile explorer), served locally and loaded only when the visitor presses 3D (no CDN — guideline 8).

Two facts drive the design:

1. **WebGL 2 is the floor.** three.js r163 removed WebGL 1 support (`WebGLRenderer no longer supports WebGL 1`), and 3d-force-graph 1.82 requires `three >=0.179 <1`. The 3D toggle therefore probes `canvas.getContext('webgl2')` **before** requesting the bundle and falls back to 2D with a notice.
2. **The canvas is not the accessible path.** A WebGL canvas is not keyboard- or screen-reader-reachable; the proposal therefore ships a new keyboard/screen-reader **Node list / table view** (for both 2D and 3D) as the non-visual equivalent of the graph, alongside the existing search, keyboard navigation and details sidebar.

**Recommendation.** Approve Phases 1–3 (~3.5–5.25 dev-days):

| Phase | Scope | Effort |
|---|---|---|
| 0 | This proposal + scoped amendments to 231/237 + proposals index | 0.25 d (this PR) |
| 1 | Accessible **node list/table** + 3D foundation: toggle button, WebGL2 probe, lazy loader, vendored trimmed bundle + license files + build script, `visual_3d_enabled` setting, readme/changelog/version 1.3.0, tests/PCP | 1–1.5 d |
| 2 | **3D lens rendering & interaction**: snapshot from `cy`, Force-3D + Depth-layer layouts, theme colours/background, shading + fog + zoom-adaptive radii, sprite labels with LOD, hover tooltip, click → details sidebar, `C` / "Centre on «label»" re-aims the orbit target (Proposal 237 model), zoom cluster/Fit drive the 3D camera, camera presets, reduced-motion instant, pause/dispose, no-WebGL/load-failure notices | 1.5–2 d |
| 3 | **Parity, hardening, release**: live sync for search/filter/basis/view/edge-style, instancing + node caps, context-loss recovery, wp.org screenshots + readme + POT, full-severity PCP, bundle host audit | 1–1.5 d |

**Decision requested:** approve the scope (admin explorer only in v1; bundled local 3d-force-graph + three.js as a lazy asset; node list as the accessible equivalent; no node dragging in 3D); confirm version 1.3.0.

---

## 1. Current state (verified against the codebase)

| Aspect | Current state | File |
|---|---|---|
| 2D engine | Cytoscape.js 3.28.1 + cytoscape-fcose 2.2.0 (+ layout-base 2.0.1, cose-base 2.2.0), all vendored MIT with `LICENSE` files beside them and listed in `readme.txt == Third-Party Libraries ==` | `assets/vendor/` |
| JS stack | Hand-written ES5-style JS, **no JS build toolchain**: `content-graph-admin.js` 53.8 KB, `content-graph-theme.js` 24.4 KB (mirror of `packages/nvoos-graph-theme`), `content-graph-icons.js` 4.1 KB, `content-graph-frontend.js` 11.9 KB, plus commerce/remote-admin scripts | `assets/js/` |
| Vendor workflow | `scripts/copy-vendor.js` copies upstream npm `dist` files into `assets/vendor/` (the Cytoscape precedent); `package.json` is dev-only (excluded from the ZIP) | `scripts/`, `package.json` |
| Explorer DOM | `#nvoos-content-graph-explorer` (`tabindex="0"`, `role="application"`, `aria-label`) with toolbar (search, type filter, colour-by, layout select, view select, basis chips, edge style, memory filters, zoom cluster `− % + Fit`, export controls, Lens, Tour, fullscreen), sidebar `#nvoos-content-graph-sidebar`, legend, minimap, lens pill; height `cytoscape_height` (default `600px`) | `src/Admin/SettingsPage.php` |
| Graph caps | `max_display_nodes` default **300** | `src/Schema.php` |
| Keyboard | Delegated on `#nvoos-content-graph-explorer`: arrows = nearest-node selection, `Enter`/`Space` = focus node, `Esc` = clear/lens, `+`/`=`/`-` zoom, `0` fit, `F` lens, `V` cycle view. No `C` key yet (Proposal 237 Phase 1), **no list/table view** | `assets/js/content-graph-admin.js` |
| Visual system | `Tokens::visual_defaults()` (`visual_theme`, `visual_color_by`, `visual_size_min/max` 12–60, `visual_label_font_size`, `visual_anim_enabled`, `visual_lens_enabled`, `visual_depth_focus`, `visual_cluster_mode`, `visual_tour_enabled`, type colours/icons); `visual_config()` localized as `nvoosContentGraphAdmin.visual`; theme engine exposes `layoutPresets()`, `applyLabelLod()`, `nodeSize()`, `motionAllowed()`, colour helpers | `src/Visual/Tokens.php`, `assets/js/content-graph-theme.js` |
| 3D today | **None in the plugin.** Reference: `examples/nvoos-profile-graph/site/src/graph3d.ts` (1,491 lines TS, Vite; `3d-force-graph` 1.82 + `three` 0.188; lazy chunk 904.82 kB min / **244.57 kB gzip** with `three/webgpu` and `ngraph.*` aliased to stubs; 2D payload 201.28 kB gzip untouched) | `examples/nvoos-profile-graph/` |
| Governing non-goals | 231 §0 ("no 3D layout, no WebGL/library swap") and §2.3 ("No library swap … no WebGL/Sigma/OGMA", "No new JS build toolchain", "No … 3D layouts"); 237 §6 ("No 3D in `nvoos-content-graph` … no three.js, no `3d-force-graph` dependency in the plugin") | proposals 231, 237 |

---

## 2. Research and standards

### 2.1 Feasibility under WordPress.org rules (fetched 2027-01-02)

The directory does **not** prohibit WebGL or bundled third-party JS. It constrains **how** it must ship:

| Guideline | Requirement (condensed) | How the 3D lens complies |
|---|---|---|
| **1 — GPL-compatible** | All bundled code must be GPL-compatible | three.js **MIT**, 3d-force-graph **MIT**, three-forcegraph **MIT**, three-render-objects **MIT**, kapsule **MIT**, accessor-fn **MIT**; transitive `d3-force-3d` / `d3-*` **ISC** — all GPL-compatible. `LICENSE` file beside each vendored build; `readme.txt == Third-Party Libraries ==` entries. Precedent: Cytoscape.js 3.28.1 (MIT) already bundled and accepted (`WPORG-REVIEW-18POINT-SIGNOFF.md` guidelines 1, 2, 4). |
| **2 — Developer responsible** | Verify licensing of every included file before SVN upload | License table (§2.5), `LICENSE` files, public repo source links; no new remote service. |
| **4 — Human readable / source** | No obfuscation/packing; public access to source and build tools | Plugin's own 3D controller is hand-written, unminified `content-graph-3d.js`. The only minified file added is the **upstream official 3d-force-graph build** — the same posture as the vendored `cytoscape.min.js` today. The build script (`scripts/build-3d-vendor.mjs`) and the public repo are the source/build-tool route; the readme points to both. |
| **7 — No tracking** | No external contact without consent | 3D renders locally only; the bundle is a same-origin static file versioned by `Schema::assetVersion()`. No calls, no telemetry. |
| **8 — No third-party executable code / CDN** | No CDN JS/CSS; all local | The bundle lives in `assets/vendor/` and is served from the site itself; no jsDelivr/unpkg reference at runtime (the library README's script-tag example is a build-time reference only). |
| **13 — WordPress default libraries** | Don't ship copies of libraries WordPress bundles | three.js / 3d-force-graph are not WordPress core libraries. |
| **15 — Versioning** | Increment version every release | 1.2.0 → 1.3.0 in header, `NVOOS_CONTENT_GRAPH_VERSION`, `Stable tag`, changelog, POT; sections ≤ 2,500 chars. |
| **12/16 — Readme / complete plugin** | Readme for people; complete artifact | Description, FAQ, Third-Party Libraries, Changelog updated; screenshots added in Phase 3. |

**PCP:** run the full-severity Plugin Check gate (the CI `plugin-check` job already covers the plugin). Expected new findings: none; audit the built bundle's hosts (only license/source URLs in comments) with the bundle-host diff from `.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md`.

### 2.2 Accessibility (WCAG 2.2)

| SC | Requirement | Application to the 3D lens |
|---|---|---|
| **1.1.1 Non-text content (A)** | Text alternative for non-text content | The WebGL canvas is supplementary; the new **Node list / table view** is the non-visual equivalent of the graph in both 2D and 3D. Container keeps its `aria-label`; mode changes announced once via `aria-live`. |
| **1.4.1 Use of colour (A)** | Never colour alone | Redundant encoding preserved: node size by degree, labels, legend, selection ring/highlight; 3D keeps all four. |
| **1.4.11 Non-text contrast (AA)** | ≥ 3:1 for essential graphical objects | Reuse the `Tokens` contrast-validated palette on the 3D background (dark/light from `visual_theme`); fog and opacity floors tuned so rendered node/edge contrast stays ≥3:1; contrast report extended to the 3D colour pairs. |
| **2.1.1 Keyboard (A)** | All functionality keyboard operable | Existing explorer key map keeps working in 3D (arrows select nearest in screen direction, `Enter`/`Space` focus, `+`/`-`/`0`, `F`, `V`, `Esc`); `C` and the sidebar "Centre on «label»" button reach the orbit target; camera presets are buttons. |
| **2.3.3 Animation from Interactions (AAA)** | Interaction-triggered motion can be disabled | `prefers-reduced-motion` + `visual_anim_enabled`: camera jumps instead of tweening; the force layout settles synchronously (`warmupTicks`) instead of animating; no auto-orbit, no auto-tour; `Fit`, `C` and view changes instant. |
| **2.4.7 Focus visible (AA)** | Visible focus | Stage focus ring + existing button focus styles; focus stays on the 3D toggle on return; focus returns from lens exit as today. |
| **2.5.7 Dragging movements (AA)** | Single-pointer alternative to dragging | Orbit/zoom/pan all have button + keyboard paths (zoom cluster, Fit, camera presets, `+`/`-`/`0`, `C`). **Node dragging is disabled in the 3D lens** (positions are layout-owned), so no drag-only node move exists to equalise. 2D node nudges remain Proposal 237 Phase 2. |
| **2.5.8 Target size (AA)** | ≥ 24×24 CSS px | New controls are existing toolbar buttons or the new toggle (≥ 24×24); canvas nodes rely on the dense-data-visualisation *Essential* exception. |

Notes: the canvas container stays focusable (`role="application"` as today); do not `aria-hidden` a focused container. Announce state changes once ("3D view enabled", "Centred on «label»"), never per camera frame. The 3D lens is **off by default** and the 2D explorer is unchanged for anyone who never presses the toggle.

### 2.3 Perception and UX: what 3D is good for — and its costs

- **Viewpoint matters more than layout alone.** In a 23-participant study over 36 3D graphs, user-preferred views were best predicted by **edge–node overlap**, edge crossings, stress, the Gabriel ratio and an **isometric-viewpoint** measure; participants tolerated more crossings when the *global structure* read clearly, and preferred oblique ("diagonal") views over axis-aligned ones (Joos et al. 2025, arXiv:2506.09212). For layered graphs a tilted side view was consistently preferred; energy-based layouts produced the most varied preferences. → Default camera is **oblique/isometric-like**, with `Top` / `Side` presets; label thinning prioritises hubs and never stacks labels (front-node/edge overlaps mislead most); depth cues (shading, fog) are always on.
- **Depth cues must be earned by motion.** Ware & Mitchell (2008, ACM TAP) examined stereoscopic display, kinetic depth and 3D tube links; 3D helped when depth cues were present, not as a blanket win over 2D. → Orbit/zoom must be smooth (motion parallax is the cue), nodes are shaded spheres and links visible tubes/lines, and 2D stays the default for precise adjacency and path work.
- **Layered / semantic structure suits depth.** Community/type are meaningful z-axes for this graph (the plugin already exposes `community_id` and type). → Offer a deterministic **Depth layers** layout (z bands by community or type) beside the 3D force layout, and seed the force layout from the current 2D positions so toggling 2D↔3D is continuous.
- **Industry practice.** 3D is a *lens* on top of a 2D explorer (named perspectives, legend, details-on-demand), never the only representation (231 §2.2 rows 3–6; 236 §16).

### 2.4 Performance and budgets

- **WebGL 2 floor (verified).** three.js Migration Guide, 162 → r163: "`WebGLRenderer` no longer supports WebGL 1"; 3d-force-graph 1.82 depends on `three >=0.179 <1`. → Probe `canvas.getContext('webgl2')` **before** any bundle fetch; on failure show a dismissible `role="status"` notice ("3D needs WebGL 2 — staying in 2D") and disable the toggle. Never fetch the chunk on unsupported browsers.
- **Bundle weight (measured 2027-01-02).**
  - Upstream UMD `3d-force-graph.min.js` 1.82.0: **1,683,844 B raw / 452,568 B gzip** — self-contained (three.js + force engine).
  - Profile explorer's Vite-built ESM chunk with `three/webgpu` + `ngraph.*` stubbed: **904.82 kB min / 244.57 kB gzip** — the recommended target (§2.5 Option C).
  - Either is **lazy**: the default 2D page payload does not change until the visitor presses 3D.
- **Rendering budget.** `optimizeNodeRendering(true)` + `optimizeLinkRendering(true)` (InstancedMesh; safe because node drag is disabled), `nodeResolution` 8, `linkResolution` 4–6, `linkOpacity` ≈0.2, no post-processing/bloom, raycast throttle `pointerRaycasterThrottleMs` 50, `enablePointerInteraction` on (hover/click needed). Target ~60 fps orbit at the default 300-node cap on integrated GPUs.
- **Simulation budget.** `warmupTicks` + bounded `cooldownTicks` / `cooldownTime` (≈150–300 ticks / ≤3 s), `onEngineStop` freezes the scene; under reduced motion settle synchronously and render only on interaction. 3D node cap = `min(max_display_nodes, 800)` with a visible truncation notice.
- **Lifecycle.** Pause on `visibilitychange` (hidden) and when Lens closes; on toggle-off call the instance destructor, remove the canvas and drop the WebGL context (`WEBGL_lose_context`) so GPU memory returns; re-toggle rebuilds from the cached chunk. Handle `webglcontextlost` → notice + 2D fallback; `webglcontextrestored` → rebuild.
- **No new runtime PHP work.** The bundle URL is a static `assets/vendor/` path; only the existing localized visual config is reused (plus a small `dim3d` object).

### 2.5 Engine and licensing comparison

| Option | Lazy size | Licences | Effort | Risk | Verdict |
|---|---|---|---|---|---|
| **A — stay 2D** | 0 | — | 0 | misses the requested capability; drifts from the profile explorer | not chosen (user asked) |
| **B — upstream UMD `3d-force-graph.min.js`** | 1.68 MB raw / 453 kB gzip | MIT (+ MIT/ISC deps) | low | larger chunk | acceptable fallback |
| **C — monorepo-trimmed bundle** (Vite/Rollup with `three/webgpu` + `ngraph.*` stubs) committed to `assets/vendor/3d-force-graph/` and built by `scripts/build-3d-vendor.mjs` | 905 kB raw / **245 kB gzip** | MIT (+ MIT/ISC deps) | low–med | adds a dev-only build step; built artifact committed (same as `cytoscape.min.js`) | **recommended** — identical to the profile explorer's proven build |
| **D — custom dependency-free WebGL2 renderer** | ~30–50 kB gzip | plugin GPL | high (weeks) | quality/interaction risk; reinvents spheres, picking, labels, force layout | rejected for v1 |
| **E — pseudo-3D parallax on the 2D canvas** | ~0 | — | low | no real depth structure; gimmick | rejected |

Recommended dependency set (all GPL-compatible): 3d-force-graph 1.82.0 (MIT), three 0.188.x (MIT), three-forcegraph (MIT), three-render-objects (MIT), kapsule (MIT), accessor-fn (MIT), d3-force-3d + d3-* (ISC, transitive). `ngraph` and `three/webgpu` are stubbed out of the build (as in the profile explorer).

---

## 3. Architecture and data flow

### 3.1 One model, two renderers: `cy` remains the source of truth

- While 3D is active, the existing Cytoscape instance (hidden, not destroyed) remains the canonical model for nodes/edges, selection, filters, search classes and styling. The 3D lens renders a **snapshot** derived from `cy.nodes()` / `cy.edges()` — exactly how the profile explorer's `syncScene3D()` derives its scene from its explorer.
- Toggling 2D ↔ 3D does **not** refetch graph data or change REST/DB. The snapshot respects visibility/filters/`cg-hidden`, colour by the active basis (type / community / degree / monochrome), node size via the theme engine's `nodeSize()` ramp, edge colour by relation family/theme, labels from node `data.label`.
- Selection is shared: clicking a 3D node selects the matching `cy` node and opens the existing sidebar (`loadNodeDetails()`); the 2D viewport geometry is preserved because the 2D canvas is only hidden, not resized.
- Toolbar controls (search, type filter, basis chips, view presets, edge style, depth-focus) keep driving `cy`; Phase 3 wires them to re-derive the 3D snapshot (no silent no-ops in 3D: a control that is N/A explains itself).

### 3.2 Files

| File | Change |
|---|---|
| `assets/js/content-graph-3d.js` **(new, hand-written ES5-style, unminified)** | 3D lens controller: WebGL2 probe, bundle load (dynamic `import()` or script injection), scene creation from the snapshot, layouts, labels, camera, selection/centre, pause/dispose, notices. |
| `assets/vendor/3d-force-graph/3d-force-graph.min.js` **(new, built artifact)** + | `LICENSE` files for `3d-force-graph`, `three`, `three-forcegraph`, `three-render-objects`, `kapsule`, `accessor-fn`, `d3-force-3d` (ISC); lazily fetched only on 3D toggle. |
| `scripts/build-3d-vendor.mjs` **(new, dev-only — `/scripts` is excluded from the ZIP)** | Vite/Rollup build with the `three/webgpu` + `ngraph.*` stubs; documents reproduction (Guideline 4). |
| `package.json` | Dev-only deps for the build (excluded from the ZIP). |
| `src/Admin/SettingsPage.php` | 3D toggle button in the toolbar (server-rendered, i18n), localized `dim3d` config (`enabled`, `url`, i18n strings), `aria-live` status element, Node-list panel markup. |
| `src/Visual/Tokens.php`, `src/Schema.php`, `src/Admin/Sections/AppearanceSection.php` | `visual_3d_enabled` default (`visual_defaults()`), `visual_config()` → `enable_3d`, Appearance checkbox + sanitiser, `nvoos_content_graph/enable_3d` filter. |
| `assets/js/content-graph-admin.js` | Toggle wiring, `C` key (shared 2D/3D), `D` key for 3D, node list population, snapshot hooks (`restyleNodes`, `applySearch`, `applyView`, `applyEdgeStyle`, filters → `sync3D()`). |
| `assets/js/content-graph-theme.js` (+ `packages/nvoos-graph-theme` mirror) | Shared colour/size helpers for the snapshot; 2D behaviour unchanged. |
| `assets/css/content-graph-admin.css` | Node-list panel, 3D stage/canvas, notices. |
| `readme.txt`, `CHANGELOG.md`, `changelog.txt`, `languages/*.pot`, header + `NVOOS_CONTENT_GRAPH_VERSION` | 1.2.0 → 1.3.0; Third-Party Libraries; Description/FAQ; changelog + upgrade notice. |
| `tests/Unit/`, `scripts/verify-3d-lens.js` **(new)** | Settings/sanitise tests; plain-Node assertions for snapshot mapping, WebGL guard, depth bands, label budget (same style as `scripts/verify-theme-engine.js`). |

### 3.3 Interaction specification (3D lens)

| Action | Trigger | Behaviour |
|---|---|---|
| **Toggle 3D** | Toolbar **3D** button (`aria-pressed`), `D` key | First press: WebGL2 probe → lazy-load bundle → build scene from snapshot; 2D canvas hidden, 3D canvas shown in the same `#nvoos-content-graph-explorer` stage. Second press (or `Esc` with no selection): dispose scene, restore 2D. Announced via `aria-live`. |
| **Select** | Click a node (or keyboard arrow navigation) | Selects the node, opens the sidebar with the same data as 2D, **never moves the camera**. |
| **Focus / centre** | `C` key; sidebar button **Centre on «label»** | Orbit target turns to the node (320 ms; instant under reduced motion) while the camera keeps its position and distance — the Proposal 237 model (`cameraPosition(currentPos, nodePos, ms)`). |
| **Camera** | Drag background = orbit; wheel = zoom (clamped 12 %–10× scene radius); toolbar `− % + Fit` and `+`/`-`/`0` keys re-bound to the 3D camera while active; camera preset buttons **Iso** (default oblique), **Top**, **Side** | Zoom badge shows orbit distance relative to fitted view (100 % = just fitted). `Fit` returns the target to the cloud centre and re-frames. |
| **Layouts** | Layout select gains **3D Force** (default) and **3D Layers**; view presets map to sensible 3D layouts | `3d-force`: d3-force-3d seeded from current 2D positions; link distance scaled from spread/degree; bounded ticks. `3d-layers`: x/y from the 2D layout, z bands by community or type; deterministic, no simulation. |
| **Labels** | Automatic | Screen-space sprites (constant size), zoom-depth bands, viewport culling, greedy collision-free placement by priority (selection → highlighted → hubs → degree), per-viewport budget (~36/MP), hidden below `visual_min_label_zoom`; selected/hovered always labelled. |
| **Hover** | Pointer over node | Tooltip (label + type) and ego-neighbourhood highlight; with `visual_depth_focus` on, non-neighbours dim — never below the 3:1 contrast floor. |
| **Node move** | — | **Disabled in 3D** (positions are layout-owned): avoids a drag-only surface (SC 2.5.7). 2D node nudges stay Proposal 237 Phase 2. |
| **Lens / fullscreen** | Existing controls | Work in 3D; debounced resize + refit; minimap hidden in 3D. |
| **Motion** | `prefers-reduced-motion` or `visual_anim_enabled = 0` | No camera tween; synchronous layout settle (`warmupTicks`, no animated simulation); no auto-tour in 3D. |

### 3.4 Fallbacks and errors

- **No WebGL2** → `role="status"` notice ("3D needs WebGL 2 — staying in 2D"), toggle disabled (`aria-disabled="true"`), **no bundle request**.
- **Bundle load failure** → notice, stay in 2D, `console.warn` once.
- **`webglcontextlost`** → notice, switch back to the 2D canvas; **`webglcontextrestored`** → rebuild if 3D is still selected.
- **Node cap** → 3D renders at most `min(max_display_nodes, 800)` nodes and shows a truncation notice.

---

## 4. Scope by phase

### Phase 0 — Proposal (this document)

- Amend [231](./231-content-graph-continuous-experience-proposal.md) §0/§2.3 and [237](./237-focal-point-graph-navigation-proposal.md) §6 to point here for the plugin admin explorer (2D default unchanged; frontend embed stays 2D).
- Add this proposal to the proposals index (`docs/project/proposals/README.md`).

### Phase 1 — Accessible node list + 3D foundation (~1–1.5 d)

1. **Node list / table view** (`#nvoos-content-graph-nodelist`, toolbar button **List** with `aria-expanded`): columns Node · Type · Connections · Community; sortable headers; rows focusable, `Enter`/click selects + opens details; count live region. Works in 2D and 3D. This is the non-visual equivalent for the canvas (SC 1.1.1 / 2.1.1) and closes an existing 2D gap too.
2. **Bundle**: build/commit `assets/vendor/3d-force-graph/3d-force-graph.min.js` (Option C; fallback B documented), LICENSE files, readme `== Third-Party Libraries ==` entries, `scripts/build-3d-vendor.mjs`, `package.json` devDeps (all excluded from ZIP except the vendor dir, which must ship).
3. **Settings/toggle**: `visual_3d_enabled` (default **1** — the button is available; **zero bytes load until pressed**), Appearance → "3D lens" checkbox + sanitise, filter `nvoos_content_graph/enable_3d`; server-rendered **3D** toggle button + `aria-live` status; localized `nvoosContentGraphAdmin.dim3d = { enabled, url }` (URL built with `Schema::assetVersion()`).
4. **Loader**: WebGL2 probe; dynamic load with versioned URL; load-failure notice; nothing loaded when disabled or unsupported.
5. **Version/docs/tests**: 1.2.0 → 1.3.0 (header, constant, Stable tag, changelog + upgrade notice, POT); PHPUnit setting/sanitise tests; new `scripts/verify-3d-lens.js`; `node --check` on changed JS; full-severity PCP gate; `verify-theme-engine.js` still passes.

### Phase 2 — 3D lens rendering and interaction (~1.5–2 d)

1. **Scene**: create/teardown `ForceGraph3D` in the explorer stage; snapshot from `cy` visible elements with theme colours/sizes (`visual_*`); background from `visual_theme` + token vars; hemisphere + rim lights, fog depth cue, zoom-adaptive sphere radii (`zoomRatio^-0.5`, clamped 0.3–1.35), edge width/opacity by theme.
2. **Layouts**: `3d-force` (seeded from current 2D positions; link/charge from spread/degree; bounded ticks) and `3d-layers` (x/y from 2D, z bands by community or type).
3. **Labels**: canvas-texture sprite labels (screen-space size, zoom-depth bands, viewport culling, greedy collision-free placement, priority selection/highlight/hubs/degree, per-viewport budget, threshold `visual_min_label_zoom`).
4. **Camera**: OrbitControls; presets **Iso** (default), **Top**, **Side**; `zoomToFit` via **Fit**/`0`; zoom cluster bound to the 3D camera; `C` / "Centre on «label»" turns the orbit target to the node (camera fixed); wheel limits 12 %–10× radius; zoom badge = orbit distance ratio.
5. **Selection & details**: click → `cy` select + sidebar; hover tooltip + ego highlight; selection ring; empty click clears; `Esc` clears or exits 3D.
6. **Motion/perf**: reduced-motion gating (`motionAllowed(visual)`), pause on hidden/lens-closed, `cooldownTicks`/`cooldownTime`, instancing, raycast throttle; teardown + context drop on off; `webglcontextlost` fallback.
7. **Verify**: Playwright on a local WordPress instance (toggle loads the chunk only on click; unsupported-WebGL2 path via a stub; click/`C`/Fit; reduced-motion instant; console clean).

### Phase 3 — Parity, hardening, release (~1–1.5 d)

1. **Live sync**: search highlight/fade, type filter, basis chips, view presets, edge-style select, depth-focus toggle, layout select all update the 3D snapshot without reload.
2. **Hardening**: node cap message, context-loss restore, optional PNG export from the 3D canvas, debounced lens/fullscreen resize refit.
3. **wp.org release**: screenshots (3D lens + node list) from the clean demo stack; readme Description/FAQ/Screenshots/Third-Party Libraries/Changelog; POT; full-severity PCP 0 errors; bundle host audit; version 1.3.0.
4. **Optional (separate decision)**: frontend shortcode `[nvoos_graph dim="3d"]` — default 2D; reuses the same lazy bundle. Not part of this proposal's acceptance.

---

## 5. Non-goals

- **No 3D in the frontend embed by default**; shortcode/block behaviour unchanged in v1.
- No graph data-model, REST or DB change; no server-side layout computation; no new persistent state.
- No VR/AR, no stereoscopic mode, no auto-rotation, no bloom/post-processing, no WebGPU renderer.
- No node dragging/nudging in the 3D lens (positions are layout-owned).
- No replacement of Cytoscape 2D as the default or of the 2D engine.
- No remote CDN, no remote fonts, no analytics/telemetry.

---

## 6. Acceptance criteria

**Phase 1**

- [ ] Visiting the admin page issues **no** 3D bundle request until the 3D toggle is pressed (network check).
- [ ] Node list is keyboard-operable (Tab/arrows focus, `Enter` selects + opens details; count live region correct); works in 2D and 3D; has an accessible name.
- [ ] With `visual_3d_enabled` off, the toggle is absent and no 3D URL is localized.
- [ ] `readme.txt` lists every new bundled library with licence + repo link; LICENSE files exist beside each vendored file; `node --check` on changed JS passes; PHPUnit + `verify-theme-engine.js` + `verify-3d-lens.js` pass; full-severity PCP reports 0 errors; version 1.3.0 across header/constant/Stable tag/POT.
- [ ] Bundle host diff: no runtime remote hosts in `assets/vendor/3d-force-graph/*.js` beyond licence/source comments.

**Phase 2**

- [ ] Toggle fetches the local bundle once and renders the same visible nodes/edges as 2D; toggling off disposes the canvas + WebGL context and restores the 2D viewport unchanged.
- [ ] WebGL2 unavailable (stub) → notice shown, stays 2D, no bundle request, console clean.
- [ ] Click a node selects it and opens the sidebar with the same details as 2D; `C` / "Centre on «label»" sets the orbit target to the node (≤ 0.001 units), camera position unchanged; instant under reduced motion.
- [ ] `+`/`-`/`0`/Fit and the zoom cluster drive the 3D camera; `Fit` returns the target to the cloud centre and the badge to 100 %.
- [ ] Theme: dark/light background and colour-by basis match `Tokens::visual_config`; legend visible; contrast pairs pass the token gate.
- [ ] Labels: selected/hovered always labelled; no overlapping pills; viewport culling; count ≤ budget; hidden below `visual_min_label_zoom`.
- [ ] Reduced motion: no camera tween on select/centre/fit/view change; the layout settles without animated simulation.
- [ ] ~60 fps orbit at the default 300-node cap; `max_display_nodes` cap enforced with a visible truncation notice; no render loop while hidden or with Lens closed.
- [ ] Console clean across 2D → 3D → 2D cycles.

**Phase 3**

- [ ] Search highlight, type filter, basis chips, view presets, edge style and depth-focus update the 3D scene without reload (or disable with an explanatory note — no silent no-ops).
- [ ] `webglcontextlost` shows a notice and restores 2D; `webglcontextrestored` rebuilds.
- [ ] wp.org screenshots + readme + changelog + POT updated; full-severity PCP 0 errors and 0 new warnings; plugin-check CI green.

---

## 7. Risks and mitigations

| Risk | Likelihood / Impact | Mitigation |
|---|---|---|
| Reviewer flags a new minified vendor bundle or source access | Med / Med | Same posture as the accepted Cytoscape build: upstream official build + LICENSE + public repo + build script; readme Third-Party Libraries + Source Code. |
| Bundle size (~245–453 kB gzip) slows admin | Med / Med | Lazy-load only on toggle; default 2D untouched; trimmed build with stubs (Option C); cache-busted static file; no preload. |
| WebGL2 unavailable / context loss | Low / Med | Feature-detect before load; notices; 2D fallback; context-loss handlers. |
| Accessibility regression vs 2D | Med / High | Node list + sidebar as the equivalent; existing key map preserved; reduced motion; contrast gate; 2D remains default. |
| Low-end hardware / large graphs | Med / Med | Cap 300 default (hard cap 800), instancing, raycast throttle, bounded ticks, pause on hidden, no post-processing. |
| Merge drift with Proposal 237 Phase 2 (plugin 2D nudge / `C` key) | Med / Low | 3D lives in its own controller file; `C` key added once in `admin.js` and wired to both renderers. |
| three.js / 3d-force-graph upgrade churn | Low / Med | Pinned versions + vendored LICENSE; reproducible build script; upgrade only together with the profile explorer. |
| Main-thread jank while the simulation runs | Med / Med | d3-force-3d handles ≈300 nodes; `cooldownTicks`/`cooldownTime`; synchronous warmup under reduced motion. |
| Hidden 2D canvas memory during 3D | Low / Med | 3D teardown disposes renderer/geometry/textures; `cy` is destroyed only on page unload as today. |

---

## 8. Effort and rollout

| Phase | Work | Estimate |
|---|---|---|
| 0 | Proposal + 231/237 amendments + index | 0.25 d (this PR) |
| 1 | Node list + lazy 3D foundation, vendor bundle + licences + build script, setting, version/readme/PCP | 1–1.5 d |
| 2 | 3D lens scene, layouts, labels, camera/centre, selection, reduced motion, teardown | 1.5–2 d |
| 3 | Live sync, hardening, context loss, screenshots, readme/POT, PCP | 1–1.5 d |
| | **Total** | **≈3.5–5.25 dev-days** |

**Rollout:** plugin **1.3.0** on WordPress.org (bump from 1.2.0; changelog + upgrade notice ≤300 chars; readme update; screenshots if added). No migration: the new `visual_3d_enabled` key lives inside the existing grouped `nvoos_content_graph_settings` option and is defaulted in `Tokens::visual_defaults()` + `Schema::defaults()`. The lens can be hidden instantly with the setting or the `nvoos_content_graph/enable_3d` filter.

---

## 9. Sources

- WordPress.org, *Detailed Plugin Guidelines* (guidelines 1, 2, 4, 7, 8, 12, 13, 15, 16) — <https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/> (accessed 2027-01-02)
- three.js, *Migration Guide* — 162 → r163: "`WebGLRenderer` no longer supports WebGL 1" — <https://github.com/mrdoob/three.js/wiki/Migration-Guide>; *Release r163* — <https://github.com/mrdoob/three.js/releases/tag/r163>
- 3d-force-graph, *README / API* (`cameraPosition`, `zoomToFit`, `graph2ScreenCoords`, `optimizeNodeRendering`, `optimizeLinkRendering`, `pauseAnimation`/`resumeAnimation`, `cooldownTicks`, `pointerRaycasterThrottleMs`, `onEngineStop`) — <https://github.com/vasturiano/3d-force-graph>; package metadata 1.82.0 (MIT; deps `three`, `three-forcegraph`, `three-render-objects`, `kapsule`, `accessor-fn`) — <https://www.npmjs.com/package/3d-force-graph>
- three.js — MIT — <https://github.com/mrdoob/three.js>
- Joos, Mooney, Fischer, Keim, Schreiber, Purchase, Klein, *Show Me Your Best Side: Characteristics of User-Preferred Perspectives for 3D Graph Drawings* (2025) — <https://arxiv.org/abs/2506.09212>
- Ware & Mitchell, *Visualizing graphs in three dimensions*, ACM Transactions on Applied Perception (2008) — <https://dl.acm.org/doi/abs/10.1145/1279640.1279642>
- W3C WAI, *Understanding SC 2.3.3 Animation from Interactions (AAA)* — <https://www.w3.org/WAI/WCAG22/Understanding/animation-from-interactions.html>
- W3C WAI, *Understanding SC 2.5.7 Dragging Movements (AA)* — <https://www.w3.org/WAI/WCAG22/Understanding/dragging-movements.html>
- W3C WAI, *Understanding SC 2.5.8 Target Size (Minimum) (AA)* — <https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html>
- W3C, *Web Content Accessibility Guidelines (WCAG) 2.2* — <https://www.w3.org/TR/WCAG22/>
- Profile explorer 3D reference implementation — `examples/nvoos-profile-graph/site/src/graph3d.ts`, README, Proposals [236](./236-profile-living-knowledge-graph-proposal.md) §16 and [237](./237-focal-point-graph-navigation-proposal.md)
- WordPress Plugin Check playbook (PCP gate, bundle host audit, version sweep) — `.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md`
- Measured sizes (2027-01-02): profile explorer build output (lazy 3D chunk 904.82 kB / 244.57 kB gzip; 2D 201.28 kB gzip); `3d-force-graph@1.82.0/dist/3d-force-graph.min.js` 1,683,844 B / 452,568 B gzip.
