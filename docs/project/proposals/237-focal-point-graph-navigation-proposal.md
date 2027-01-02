# Proposal 237 — Focal-point graph navigation: recentre, grab and keyboard parity

- **Status:** 🚧 In progress (2027-01-02) — Phase 0 shipped for the profile explorer's 3D view (PR #9227 arm/drag + PR #9229 drop re-aim); the profile-explorer 3D parts of Phase 2 shipped in PR #9232 (drawer "Recentre on «label»", move pad, `C` key, table → drawer keyboard route); plugin 2D Phase 1 core shipped in PR #9234 / plugin 1.3.0 (`focusNode()` uses `center: { eles }`, `C` key + sidebar Centre on «label», `aria-live` announce); plugin 2D `dbltap`/frontend-embed recentre, plugin 2D move-a-node parity (Phase 2) and the rest of Phase 3 open
- **Date:** 2027-01-02
- **Author:** NV oOS product/architecture (Zed research session)
- **Phase:** 5 — Proposal (Phases 0 + profile 3D done, plugin 2D and convergence open)
- **Target surfaces:** `examples/nvoos-profile-graph` (Cytoscape.js 2D explorer + opt-in lazy `3d-force-graph` 3D view) · `plugins/nvoos-content-graph` (Cytoscape.js 2D admin explorer + frontend embed, wp.org release)
- **Non-goal:** the plugin stays **Cytoscape 2D** — no 3D / WebGL / new dependency in `nvoos-content-graph` (Proposal 231 §2.3 non-goals: "no library swap, no WebGL/Sigma/OGMA, no 3D layouts")
- **Related:** [236 Profile living knowledge graph](./236-profile-living-knowledge-graph-proposal.md) · [231 Content Graph continuous experience](./231-content-graph-continuous-experience-proposal.md) · [034 Content Graph visual experience](./034-nvoos-content-graph-visual-experience-enhancement.md) · [065 Content Graph npm packages](./065-content-graph-npm-packages-proposal.md)
- **Research basis:** W3C WAI Understanding SC 2.5.7 / 2.5.8 / 2.3.3 (fetched 2027-01-02), Cytoscape.js and 3d-force-graph API contracts (fetched 2027-01-02), graph-UX references already cited in 231 §2.2 (§3 below)

---

## 0. Executive summary

**Goal:** every NV oOS graph surface treats the **selected node as a first-class focal point** — it can be centred, moved deliberately (drag, plus a single-pointer and keyboard alternative), and its neighbourhood worked around — with one shared interaction model across the profile explorer (2D and 3D) and the Content Graph plugin (2D only).

The model has four steps and one reset:

1. **Select** a node (first click/tap or keyboard focus). Opens details; **never moves the view**.
2. **Focus / grab** the selected node (second click on it, `Enter`/`Space`, or `C`). It becomes the focal point: in 3D it is picked up (pinned, grab cursor, toast) and on drop the orbit target **turns to where it was dropped** while the camera keeps its position and distance; in 2D the viewport **centres** on it (`cy.animate({ center: { eles } })`).
3. **Move** it. Dragging stays; a **single-pointer non-drag alternative** (nudge buttons in the details panel) and a keyboard path satisfy WCAG 2.2 SC 2.5.7 / 2.1.1.
4. **Reset**: **Fit** / `0` returns the focal point to the whole cloud and releases any pin.

Why now: the 3D grab-mode fix (236, PR #9227) made dragging reliable and immediately exposed the next expectation — *"I dropped the ball; now work around where I put it."* The 2D surfaces are half a step behind: a click never recentres, the plugin's `focusNode()` does not actually centre (it passes model coordinates as the viewport pan), and node dragging is on by default in both 2D explorers with no non-drag alternative. This proposal writes the goal once so the three surfaces converge instead of drifting.

---

## 1. Where we are today

| Surface | Select | Recentre on selected | Move a node | Keyboard | Reset |
|---|---|---|---|---|---|
| **Profile explorer 3D** (`examples/nvoos-profile-graph`, `graph3d.ts`) | click ball → drawer; table row `Enter`/`Space` selects and focuses the drawer's first action | 2nd click arms grab in place (no camera move); drop re-aims orbit target to the ball's new position (320 ms, reduced-motion instant); drawer **Recentre on “label”** and the `C` key turn the orbit target to the selected ball (camera position unchanged); orbit/zoom then pivot on it | drag the armed ball (OrbitControls disabled during the drag); the drawer's `← ↑ ↓ →` move pad nudges it one step in the camera's view plane (8 % of the scene radius, `Shift`-click 3×, pinned like a drop) | none inside the WebGL canvas — table view (`Enter`/`Space` → drawer action, `Esc` returns focus to the row), the drawer buttons and `C` are the accessible path (236 §16) | **Fit** / `0` → target back to cloud centre, pins and nudges released (Map returns the ball to its builder position) |
| **Profile explorer 2D** (`graph.ts`, `main.ts`) | click node → drawer | via search / tour / random, the drawer's **Recentre on “label”** button, or the `C` key (`explorer.focus(id)` using `cy.animate({ center: { eles }, zoom: max(zoom, 1.15) })`, 450 ms; reduced-motion instant); a plain click does not recentre | Cytoscape default node drag (no `grabbable: false`), ephemeral; no nudge buttons yet (Phase 2) | `/`, `Esc`, `F`, `T`, `C`, `+`, `-`, `0` — no key to move a node yet (Phase 2) | **Fit** / `0` |
| **Plugin admin 2D** (`plugins/nvoos-content-graph/assets/js/content-graph-admin.js`) | click node → details | `focusNode()` from search, Enter/Space, tour and arrow-key navigation — but it calls `animateCamera(zoom, node.position())`, which sets the viewport **pan translation** to the node's model coordinates, so the node is **not centred** (bug) | Cytoscape default node drag (no `autoungrabify`), ephemeral | arrows = nearest-node selection, `Enter`/`Space` = focus, `Esc`, `+`, `-`, `0`, `f` (lens), `v` (view) | **Fit** / `0` / Fit button |
| **Plugin frontend embed 2D** (`content-graph-frontend.js`) | tap node → depth-focus + open URL | none | Cytoscape default node drag | zoom cluster buttons only | Fit button |

Gaps this goal closes:

- **G1** A 2D click selects but never recentres; the focal action is hidden behind search/tour.
- **G2** `focusNode()` in the plugin does not centre: `cy.animate` supports `center: { eles }` (it computes the centring pan via `cy.getCenterPan(centre.eles, zoom)`), whereas `pan: node.position()` sets the viewport translation to the node's model coordinates.
- **G3** Moving a node is drag-only in all 2D surfaces. Dragging is a WCAG 2.2 SC 2.5.7 (AA) failure when no single-pointer alternative exists; the keyboard equivalence alone does not satisfy 2.5.7. (236 §3.2 claims a 2D "move with arrows" keyboard equivalent — not implemented.)
- **G4** Focus affordances differ per surface: the same user gesture (click a node twice) does nothing in 2D and grabs the ball in 3D.
- **G5** After a 3D drop, the view did not adopt the ball as the orbit pivot until Phase 0 (#9229); the 2D equivalent was never specified.

---

## 2. Goal statement and measurable outcomes

**Goal statement.** *Every NV oOS graph surface treats the selected node as a first-class focal point: it can be centred, moved deliberately (drag + single-pointer alternative + keyboard), and its neighbourhood worked around, with one interaction model and one reset — while the Content Graph plugin remains Cytoscape 2D.*

| # | Outcome | Measure |
|---|---|---|
| O1 | Selecting the same node twice (or `Enter`) makes it the focal point | 2D: node centre within 2 px of viewport centre after the animation; 3D: `controls.target` equals the ball position (≤ 0.001 units) |
| O2 | Dropping a 3D ball re-aims the view without zooming | `controls.target` = ball's new position; camera position unchanged (drift 0); orbit afterwards keeps the target on the ball (verified in PR #9229) |
| O3 | The focal point resets cleanly | **Fit** / `0`: fitted view restored, pin + arm state cleared, zoom badge back to 100 % |
| O4 | Every drag-to-move has a non-drag single-pointer alternative | Visible nudge buttons ≥ 24×24 CSS px with accessible names; keyboard path too |
| O5 | No interaction-triggered motion when the user asks for less | All camera tweens collapse to 0 ms under `prefers-reduced-motion` (profile) / `theme.motionAllowed(visual)` (plugin) |
| O6 | The plugin stays 2D | No 3D/WebGL code, no new runtime dependency, no bundle growth beyond the existing Cytoscape bundle |

---

## 3. Standards and prior art

| # | Standard / finding | Source (accessed 2027-01-02) | Application here |
|---|---|---|---|
| 1 | **WCAG 2.2 SC 2.5.7 Dragging Movements (AA)** — "All functionality that uses a dragging movement for operation can be achieved by a single pointer without dragging, unless dragging is essential…" A keyboard equivalent does **not** by itself meet 2.5.7; it needs a clickable/tappable control. Example given: select an element, then activate an arrow button to move it (G219; failure F108) | W3C WAI, *Understanding SC 2.5.7 Dragging Movements* (page updated 2026-08-10) — <https://www.w3.org/WAI/WCAG22/Understanding/dragging-movements.html> | **Nudge buttons** (4×, clickable, ≥ 24×24 px) for every surface that lets a node be dragged; drag stays as the fast path |
| 2 | **WCAG 2.2 SC 2.1.1 Keyboard / 2.1.3 Keyboard (No Exception)** — all functionality operable through a keyboard | WCAG 2.2 | Focus/centre (`C`, `Enter`), nudge (`Shift`+arrows in the plugin; arrows in profile 2D), zoom `+`/`-`, fit `0`, release `Esc` |
| 3 | **WCAG 2.2 SC 2.3.3 Animation from Interactions (AAA)** — motion animation triggered by interaction can be disabled; techniques C39 / SCR40 (`prefers-reduced-motion`) | W3C WAI, *Understanding SC 2.3.3* (page updated 2025-09-16) — <https://www.w3.org/WAI/WCAG22/Understanding/animation-from-interactions.html> | 3D re-aim 320 ms → 0; 2D centre 280–450 ms → 0; no auto-tour under reduced motion (already true) |
| 4 | **WCAG 2.2 SC 2.5.8 Target Size (Minimum) (AA)** — 24×24 CSS px or sufficient spacing; the *Essential* exception names "an interactive data visualization where targets are necessarily dense" | W3C WAI, *Understanding SC 2.5.8* (page updated 2026-11-16) — <https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html> | Canvas nodes rely on the Essential exception (dense data viz); **controls** (nudge, zoom, fit, recentre) are built to 24×24 |
| 5 | **WCAG 2.2 SC 1.4.1 / 1.4.11 / 1.4.13** — never colour-only; ≥ 3:1 non-text contrast; hover/focus content dismissible | 231 §2.2 row 8; 034 §3.2 | Armed/selected states add cursor, ring and toast (not just colour); tooltips/toasts remain dismissible |
| 6 | **Visual information-seeking mantra** — "overview first, zoom and filter, then details-on-demand" | Shneiderman, *The Eyes Have It: A Task by Data Type Taxonomy for Information Visualizations* (1996) | Fit = overview; focus/centre = zoom; drawer/details = details-on-demand; the hierarchy never inverts |
| 7 | **Focus + context** — keep context in view while the focal region changes | Furnas, *Generalized Fisheye Views* (CHI 1986); ego-network focus in graph tools (231 §2.2 rows 3, 6) | 3D re-aim keeps the camera's position and distance (no zoom on drop); 2D centre keeps the current zoom unless below the floor |
| 8 | **3d-force-graph camera contract** — `cameraPosition([{x,y,z}], [lookAt], [ms])`: the lookAt point defines where the camera aims and is what orbit/zoom pivot on; the library ships a "Click to focus on node" example | vasturiano/3d-force-graph README — <https://github.com/vasturiano/3d-force-graph> | `aimAt()` passes the **current** camera position + the ball position, so only the target changes; the tween is 0 ms under reduced motion |
| 9 | **Cytoscape.js centre contract** — `cy.animate({ center: { eles }, zoom }, { duration })` computes the centring pan (`getCenterPan(center.eles, zoom)`), `cy.center(eles)` applies it instantly, `cy.fit(eles, pad)` is the overview | Cytoscape.js docs <https://js.cytoscape.org/#core/animations> · source `src/define/animation.mjs` (read 2027-01-02) | Replace the plugin's `pan: node.position()` with `center: { eles: node }`; profile 2D's `focus()` already uses `center` — reuse it for click-to-focus |
| 10 | **OrbitControls pivot convention** — orbit/zoom revolve around `controls.target` | three.js OrbitControls — <https://threejs.org/docs/#examples/en/controls/OrbitControls> | "Focal point" in 3D is defined as the orbit target; changing it recentres orbiting and zooming |
| 11 | **Keyboard-first graph navigation** is a UX quality signal; every control ships with a documented key legend | Cambridge Intelligence graph UX guide (cited in 231 §2.2 row 9) | Each new action gets a key and a line in the README key legend and the plugin's keyboard help |

---

## 4. Interaction specification

**Definition — focal point.** In 3D: the orbit camera's `controls.target` (what orbiting and zooming revolve around). In 2D: the viewport centre the user is working from (Cytoscape `center: { eles }`).

| Step | Trigger | 3D (profile explorer) | 2D (profile explorer) | 2D (plugin admin) | 2D (plugin frontend embed) |
|---|---|---|---|---|---|
| **Select** | click / tap node; plugin: arrow keys move the selection | ball selected, drawer opens (existing) | node selected, drawer opens (existing) | node selected, details panel opens (existing) | depth-focus + open URL (existing) |
| **Focus / grab** | 2nd click on the selected node; plugin: `Enter`/`Space` (existing); **new:** `C` key — "centre on selection" on every 2D surface | arms grab **in place** (pin + `cg-grab-ready` + toast; camera does not move) | `explorer.focus(id)` → `cy.animate({ center: { eles }, zoom: max(zoom, 1.15) }, 450 ms)` | `focusNode()` fixed to `cy.animate({ center: { eles: node }, zoom: max(zoom, 1.4) }, 280 ms)` (reduced-motion: `cy.center` + `cy.zoom` instant) | `dbltap` on a node with no URL centres it (single tap behaviour unchanged) |
| **Move (drag)** | press + move on the armed node | drag in the view plane; edges follow; OrbitControls disabled during the drag | Cytoscape drag (existing), ephemeral | Cytoscape drag (existing), ephemeral | Cytoscape drag (existing), ephemeral |
| **Move (single pointer, SC 2.5.7)** | four nudge buttons in the details panel (`← ↑ ↓ →`, 24×24 px, `aria-label="Move left 16 px"` …), repeated clicks move in 16 model-px steps, `Shift`-click 48 | **drawer actions**: **Recentre on “label”** (turns the orbit target to the selected ball, camera fixed) and the four-button move pad (`← ↑ ↓ →`, 32×32 px, `aria-label="Move «label» up"` …) that nudges the ball one step in the camera's view plane (`max(8, sceneRadius × 0.08)`; `Shift`-click 3×; pinned like a drop, released by **Fit** / `0`) | nudge buttons in the drawer | nudge buttons in the details panel | n/a (embed has no details panel; no drag affordance to equalise — see §6) |
| **Move (keyboard)** | — | table row `Enter`/`Space` selects and moves focus to the drawer's first action (**Recentre on “label”**, then the move pad buttons); `Esc` closes and returns focus to the row; `C` centres the selection (2D and 3D) | arrows nudge the selected node in 16 model-px steps (`Shift` 48) — arrows are unused in the profile 2D explorer | `Shift`+arrows nudge the selected node (plain arrows keep moving the selection) | — |
| **Drop / settle** | release | orbit target turns to the ball's new position in 320 ms (instant under reduced motion); camera position and distance unchanged; ball stays pinned | node stays where dropped (session-only) | node stays where dropped (session-only) | node stays where dropped (session-only) |
| **Release** | click the armed ball without moving; `Esc`; select another node | disarms + unpins | selection change / `Esc` clears | selection change / `Esc` clears | — |
| **Reset** | **Fit** button / `0` | orbit target → scene centre, fit the cloud; pin + arm released | `cy.fit(visible, 48)` (existing) | `cy.fit(undefined, 30)` (existing) | `cy.fit()` (existing) |

Cross-cutting rules:

- **R1 — Selection never moves the view.** Camera/view motion only ever follows an explicit focus/grab/drop action (SC 2.3.3; no surprise motion). The 3D arm click is deliberately in place; the drop is the only re-aim.
- **R2 — Recentring changes the pivot, not the zoom.** 3D: camera position and distance unchanged; 2D: current zoom kept unless below the floor (`1.15` profile 2D, `1.4` plugin) — the floor is the "zoom in a little so the node is readable" convenience, never a zoom-out.
- **R3 — Announce the focal change.** `aria-live` "Centred on «label»" (profile 2D, plugin); toast on 3D arm/drop (existing). Cursor: `grab` when armed, `grabbing` during the drag (existing 3D).
- **R4 — Reduced motion.** Every tween passes through `prefersReducedMotion()` / `theme.motionAllowed(visual)` and collapses to duration 0. Existing `animateCamera()` and `explorer.focus()` already branch on this — the new call sites must reuse them.
- **R5 — No persistence.** Dragged positions and the focal point are view state for the session. Nothing is saved to the server or to `localStorage`/view-save, and the graph data model is untouched. Fit resets everything.
- **R6 — Accessibility path preserved.** The WebGL canvas is not keyboard- or screen-reader-reachable; the table view, search, details panel/drawer remain the accessible route (236 §16), now with the same focal actions.

---

## 5. Scope by phase

### Phase 0 — Profile explorer 3D (✅ done)

- PR #9227 (merged): grab mode via second click on the selected ball — `enableNodeDrag(false)` (library DragControls were the stuck-grab bug), own raycast + pointer capture, pin via `fx/fy/fz`, cursor + toast, click-without-move releases, selection change / `Esc` / `Fit` release, reduced motion honoured.
- PR #9229 (open at the time of writing): **focal recentre** — arm stays in place (ball stays under the pointer); drop calls `aimAt()` → `cameraPosition(currentCamPos, ballPos, 320 ms)` so the dropped ball becomes the orbit/zoom pivot without moving the camera; `recenter()`/`fit()` release the pin; docs updated (README, 236 §12/§16).
- Verified: Playwright on the local build (map layout): arm drifts 0 px, drag moves the ball, drop target-to-ball 0, camera drift 0, orbit keeps the target on the ball, Fit resets, no console errors; `npm test` 82 pass; build lazy 3D chunk 244.13 kB gzip.

### Phase 1 — Plugin 2D: fix centring + recentre action (Cytoscape only)

Files: `plugins/nvoos-content-graph/assets/js/content-graph-admin.js`, `content-graph-frontend.js`, `readme.txt`/`CHANGELOG.md`/`changelog.txt`, version bump.

1. **Fix `focusNode()`** — `cy.animate({ center: { eles: node }, zoom: Math.max(cy.zoom(), 1.4) }, { duration: 280, easing: 'ease-out-cubic' })`; under `theme.motionAllowed(visual) === false` use `cy.center(node)` + `cy.zoom({ level, renderedPosition: centre })`. Drop the `pan: node.position()` path entirely. (G2)
2. **New `C` key** on `#nvoos-content-graph-explorer` — `focusNode(cy.nodes(':selected'))` (no-op without a selection). Update the keyboard doc block.
3. **`dbltap` on a node** in the admin explorer — same as `focusNode(node)` (keeps the details panel behaviour).
4. **Frontend embed** — `dbltap` on a node with no `url` recentres it (`cy.animate({ center: { eles: node }, zoom: max(zoom, 1.15) })`); nodes with a URL keep single-tap open-URL (no double-tap action, so a double tap does not double-open a window).
5. **Announce** — `aria-live` region "Centred on «label»" in the admin explorer (existing screen-reader patterns in the plugin).
6. **Verify** — node scratch test against the vendored `assets/vendor/cytoscape/cytoscape.min.js` proving `getCenterPan` places the node at the viewport centre after `center: { eles }`; `node --check`; `scripts/verify-theme-engine.js`; PHP lint; manual browser check on a local WP explorer page.
7. **Version** — if #9228 (label LOD, 1.1.0 → 1.2.0) is still open, stack this on the `feat/content-graph-label-lod` branch so both ship in 1.2.0; if #9228 has merged, cut from `alpha-working` and bump 1.2.0 → 1.3.0.

### Phase 2 — Move-a-node parity (WCAG 2.2 SC 2.5.7 + keyboard)

1. **Plugin admin details panel** — "Move" group with four buttons (`← ↑ ↓ →`, 24×24 px min, visible focus ring, `aria-label`), moving the selected node by 16 model-px per click (`Shift`-click 48). Position is applied with `node.position({ x, y })` inside `cy.batch`; the node stays selected; the viewport does not move. These are the single-pointer non-drag alternative to the existing Cytoscape node drag. (G3)
2. **Plugin keyboard** — `Shift`+arrow nudges the selected node (16 px; `Shift`+`Alt`? no — keep one modifier); plain arrows keep the existing nearest-node navigation. Document in the keyboard help.
3. **Profile 2D** — the same nudge buttons in the drawer for the selected node; plain arrow keys nudge the selected node (arrows are currently unused there), `Shift`+arrow for 48 px steps. Update 236 §3.2 to describe what actually ships (replacing the inaccurate "move with arrows" claim).
4. **Profile 3D (✅ done, PR #9232)** — "Recentre on «label»" button in the drawer (single pointer; turns the orbit target to the selected ball via `aimAt()` with 320 ms / 0 ms reduced motion, camera position and distance unchanged) plus the four-button move pad (`← ↑ ↓ →`, 32×32 px, visible focus ring) that nudges the ball in the camera's view plane (`max(8, sceneRadius × 0.08)`; `Shift`-click 3×) and pins it like a dropped ball — the single-pointer non-drag alternative to dragging. No keyboard nudge inside the WebGL canvas; the table view (`Enter`/`Space` selects a row and moves focus to the drawer's first action, `Esc` returns focus to the row), the drawer buttons and the `C` key (centre on selection, 2D and 3D) are the keyboard route. The drawer recentre button also ships in profile 2D.
5. **Verify** — unit-level check of the nudge step and clamping (node stays finite, no NaN); browser checks on both 2D explorers (button click moves the node by 16 px, `Shift`+arrow by 48 px, selection retained, viewport unchanged).

### Phase 3 — Convergence, docs and legend

1. README key legend (profile explorer) and plugin keyboard help list the new keys; `examples/nvoos-profile-graph/README.md` grab/centre paragraphs *(done for the profile explorer in PR #9232: `C` key, drawer recentre, 3D move pad, table → drawer route)*; plugin `readme.txt` changelog remains.
2. Proposal 236 §3.2/§16 wording aligned to the shipped behaviour; this proposal's status updated as phases land.
3. Optional: share the nudge/centre logic in `@nvdigitalsolutions/nvoos-graph-theme` (`packages/nvoos-graph-theme`) so the plugin and the profile explorer stop duplicating `animateCamera` — only if the package sync (PR #9228 note) is being done anyway; otherwise keep the two small helpers local.

---

## 6. Non-goals

- **No 3D in `nvoos-content-graph` (amended 2027-01-02 — [Proposal 238](./238-content-graph-3d-lens-proposal.md)).** Originally the plugin stayed Cytoscape 2D with 3D only in the profile explorer (Proposal 231 §2.3). Proposal 238 now scopes an **opt-in, lazy 3D lens** to the plugin's **admin** explorer (bundled 3d-force-graph + three.js, served locally); Cytoscape 2D remains the default and the frontend embed stays 2D.
- **No layout algorithm change**, no graph data-model or REST change, no new server-side state.
- **No persistence** of dragged positions or of the focal point across reloads.
- **No new bundled dependency** in the plugin; no build toolchain change (the plugin ships hand-written ES5-style JS).
- **No frontend-embed nudge controls** — the embed has no details panel and hides its controls by design; tap/double-tap and the zoom cluster are its full interaction surface. If the embed later gains a selected-node toolbar, it inherits the same rules.
- **No pan-free-drag redesign** (e.g. mode toggles): drag stays direct on the armed node in 3D and on the node in 2D.

---

## 7. Acceptance criteria

Phase 1 (plugin 2D):

- [ ] After `focusNode(node)` (search, `Enter`/`Space`, `C`, `dbltap`, arrow navigation) the node's rendered centre is within 2 px of the viewport centre at both normal and reduced motion; the zoom is `max(current, 1.4)`.
- [ ] `C` with no selection does nothing; `Esc` still clears selection/classes.
- [ ] Frontend embed: `dbltap` on a URL-less node centres it; `dbltap` on a node with a URL does not open two windows.
- [ ] No console errors; `node --check`, `verify-theme-engine.js`, PHP lint pass; version/docs updated.

Phase 2 (move parity):

- [ ] Four visible nudge buttons (≥ 24×24 CSS px, accessible names) appear for the selected node in the plugin details panel and the profile drawer; each click moves the node 16 model px (`Shift` 48), selection stays, viewport does not move. *(Profile 3D move pad shipped 32×32 px in PR #9232; plugin details panel and 2D remain.)*
- [ ] Plugin: `Shift`+arrow nudges the selected node; plain arrows keep nearest-node navigation. Profile 2D: arrows nudge the selected node.
- [x] Profile 3D drawer: "Recentre on «label»" sets the orbit target to the selected ball (≤ 0.001 units), camera position unchanged, instant under reduced motion. *(Verified in PR #9232; the `C` key does the same and the button also ships in profile 2D.)*
- [x] Profile 3D move pad: each click moves the ball one step in the camera's view plane (step = `max(8, sceneRadius × 0.08)`, `Shift`-click 3×), pinned like a drop and released by **Fit** (Map layout returns it to its builder position); it survives a snapshot update on both layouts. *(Verified in PR #9232.)*
- [ ] No drag-only action remains: every node move has a pointer (non-drag) and keyboard route (SC 2.5.7 + 2.1.1).

Phase 3 (convergence):

- [ ] Key legends (README, plugin help) list `C`, nudge keys, `0`/Fit reset; 236 §3.2 matches shipped behaviour; this proposal's status table updated.

---

## 8. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Double-tap conflicts with single-tap (frontend opens URL on tap) | `dbltap` recentre only on URL-less nodes; `C` key + admin `dbltap` cover the rest |
| Arrow keys already move the plugin's selection | Nudge is `Shift`+arrows there; profile 2D (no selection-by-arrow) uses plain arrows |
| Camera motion and vestibular sensitivity | Every tween goes through the existing reduced-motion guard; durations capped at 320–450 ms; motion only ever follows an explicit action |
| Canvas nodes are small targets and not focusable | SC 2.5.8 Essential exception for the dense canvas; all *controls* are 24×24+; table/search/drawer remain the accessible path |
| `pan: node.position()` behaviour depended on by something else | Only `focusNode()` calls `animateCamera`; after the fix `animateCamera` keeps its signature for zoom-only callers |
| Merge order with #9228 (plugin 1.2.0) | Stack Phase 1 on `feat/content-graph-label-lod` if still open; otherwise cut from `alpha-working` and bump to 1.3.0 |
| Plugin wp.org review surface | Only existing assets are edited; no new files beyond tests/scripts; changelog and readme updated; `.wordpress-org` checklist unchanged unless a release ZIP is cut |

---

## 9. Effort and rollout

| Phase | Work | Estimate |
|---|---|---|
| 0 | Profile 3D grab + drop re-aim | done (0.5 d) |
| 1 | Plugin 2D centring fix, `C` key, `dbltap`, embed recentre, aria-live, tests | 0.5–1 d |
| 2 | Nudge controls + keyboard parity on plugin admin and profile 2D; 3D drawer recentre + move pad, `C` key, table → drawer route | 3D + `C` done (PR #9232); plugin 2D ~1 d |
| 3 | Legends, docs, 236 alignment, optional theme-package share | 0.5 d |

Rollout: profile explorer via the existing Pages deploy (no version change beyond the explorer build); plugin via the next wp.org release (1.2.0 if #9228 is still unmerged, else 1.3.0).

---

## 10. Sources

- W3C WAI, *Understanding WCAG 2.2 SC 2.5.7 Dragging Movements* — <https://www.w3.org/WAI/WCAG22/Understanding/dragging-movements.html> (page updated 2026-08-10; accessed 2027-01-02)
- W3C WAI, *Understanding WCAG 2.2 SC 2.5.8 Target Size (Minimum)* — <https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html> (page updated 2026-11-16; accessed 2027-01-02)
- W3C WAI, *Understanding WCAG 2.2 SC 2.3.3 Animation from Interactions* — <https://www.w3.org/WAI/WCAG22/Understanding/animation-from-interactions.html> (page updated 2025-09-16; accessed 2027-01-02)
- Ben Shneiderman, *The Eyes Have It: A Task by Data Type Taxonomy for Information Visualizations* (Proc. IEEE Symposium on Visual Languages, 1996)
- George W. Furnas, *Generalized Fisheye Views* (CHI 1986)
- vasturiano, *3d-force-graph* README — `cameraPosition([{x,y,z}], [lookAt], [ms])`, `zoomToFit`, "Click to focus on node" example — <https://github.com/vasturiano/3d-force-graph> (accessed 2027-01-02)
- Cytoscape.js — `cy.animate({ center: { eles }, zoom })`, `cy.center(eles)`, `cy.fit(eles, padding)` — <https://js.cytoscape.org/#core/animations> · source `src/define/animation.mjs` (`getCenterPan(center.eles, zoom)`) (accessed 2027-01-02)
- three.js — *OrbitControls* (`target` is the point the camera looks at and orbits around) — <https://threejs.org/docs/#examples/en/controls/OrbitControls>
- Cambridge Intelligence graph UX guide — keyboard-first navigation (via [231 §2.2](./231-content-graph-continuous-experience-proposal.md))
- [236 Profile living knowledge graph](./236-profile-living-knowledge-graph-proposal.md) §3.2, §12, §16 (interaction baseline and 3D grab-mode context)
