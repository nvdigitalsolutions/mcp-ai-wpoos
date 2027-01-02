# NV oOS profile living graph (Proposal 236)

The generator, README artwork and explorer behind
[`nvdigitalsolutions.github.io/nvdigitalsolutions`](https://nvdigitalsolutions.github.io/nvdigitalsolutions/) —
an interactive, self-updating map of what is being built in NV oOS.

One read-only generator reads repo facts from `nvdigitalsolutions/mcp-ai-wpoos`
(plus fail-soft live metrics) into a single `graph.json`; three consumers read
it: two static animated SVGs for the profile README (the ecosystem
constellation and the request-flow panel), the Vite + Cytoscape.js explorer
deployed to GitHub Pages, and an OKF / JSON / CSV / GraphML export. They
cannot disagree because they share one snapshot.

- **Proposal:** [`docs/project/proposals/236-profile-living-knowledge-graph-proposal.md`](../../docs/project/proposals/236-profile-living-knowledge-graph-proposal.md)
- **Research:** [`docs/project/proposals/236-profile-living-knowledge-graph-research.md`](../../docs/project/proposals/236-profile-living-knowledge-graph-research.md)
- **Licence:** MIT (see [`LICENSE`](./LICENSE)) — a separate package, not part of the GPL plugin. `sync-profile.mjs` also writes the same MIT `LICENSE` to the profile-repository root; bundled third-party dependencies keep their own licences.

## Layout

```text
examples/nvoos-profile-graph/
├── tool/
│   ├── build-graph.mjs        repo facts + live metrics → site/public/data/*
│   ├── render-svg.mjs         graph.json + meta.json → assets/graph/<date>/{ecosystem.svg,flow.svg,og.svg,og.png}
│   ├── serve.mjs              static preview server under /nvdigitalsolutions/
│   ├── sync-profile.mjs       copies sources, workflow + LICENSE into a profile-repo clone; rewrites the README blocks
│   ├── lib/
│   │   ├── schema.mjs         graph contract (ids, validation, communities, finalisation)
│   │   ├── collect.mjs        read-only tree collectors, git history (first/last/heat) and full-history birth dates
│   │   ├── products.mjs       the one curated map: studio → products → repos/packages/toolkits/addons/examples
│   │   ├── live.mjs           GitHub / npm / WordPress.org fetchers (fail-soft to null)
│   │   ├── layout.mjs         deterministic d3-force layout (build-time x/y)
│   │   ├── visual.mjs         visual.json in the Content Graph `Tokens::visual_config` shape
│   │   ├── svg.mjs            README constellation + 1200×630 share card
│   │   ├── flow.mjs           README request-flow panel (you → endpoint → providers / tools → data)
│   │   ├── okf.mjs            OKF v0.1 bundle (markdown concepts + frontmatter)
│   │   └── history.mjs        one row per UTC day, capped at 180
│   └── tests/                 node --test suites + fixtures/mini-repo
├── site/                      the explorer (Vite + TypeScript + Cytoscape.js + nvoos-graph-theme)
│   ├── index.html             JSON-LD, OG meta, static chrome
│   └── src/                   main.ts · graph.ts · panels.ts · controls.ts · theme.ts · data.ts · icons.ts
├── profile/                   files installed into the profile repository
│   ├── .github/workflows/graph.yml
│   └── profile-graph.gitignore
└── assets/graph/<date>/       rendered constellation + flow + share card (gitignored here)
```

In the profile repository the same code lives under `profile-graph/` next to
the README it edits; the workflow in `profile/` is the only thing that runs
there. NV oOS itself only adds one `repository_dispatch` step to its release
workflow.

## Commands

Run from this directory (Node ≥ 20; the workflow uses Node 24):

```bash
npm install                                  # tool deps: d3-force, fflate, sharp, nvoos-graph-theme
npm run graph                                # build site/public/data/* from ../.. (live metrics on)
node tool/build-graph.mjs --repo ../.. --out site/public/data --no-live   # offline rebuild
npm run svg                                  # render assets/graph/<date>/{ecosystem.svg,flow.svg,og.svg,og.png}
npm test                                     # 82 node:test cases against fixtures/mini-repo + temp git repos

cd site && npm install && npm run dev        # http://localhost:5173/nvdigitalsolutions/ (CSP not applied in dev)
cd site && npm run build                     # tsc --noEmit && vite build → site/dist (JS ≈ 200 kB gzip; the 3D chunk is lazy, ≈ 244 kB gzip)
node tool/serve.mjs --root site/dist --port 4173   # preview the built site at /nvdigitalsolutions/

node tool/sync-profile.mjs --profile /path/to/nvdigitalsolutions-clone   # install sources + workflow, rewrite README
node tool/sync-profile.mjs --profile /path/to/clone --no-readme          # sources only (after the first publish)
```

`sync-profile.mjs` copies `tool/`, `site/` (without `node_modules`, `dist` or
`public/`), both lockfiles, `LICENSE`, `.gitignore` and the workflow into
`<profile>/profile-graph/` and `<>/.github/workflows/graph.yml`, writes the MIT
`LICENSE` to the profile-repo root as well, then rewrites
the two README blocks: the graph constellation between `<!-- nvoos-graph:start -->`
and `<!-- nvoos-graph:end -->` (inserting it before `## A strange portfolio` on
a fresh README), and the request-flow panel between
`<!-- nvoos-flow:start -->` and `<!-- nvoos-flow:end -->` — which on the first
run takes the place of the original Mermaid `flowchart` sketch (or lands before
`**The stack, honestly:**` when there is none). Running it twice in a row is a
no-op — both `applyBlock` and `applyFlowBlock` are idempotent. Once the workflow
has published once, the blocks carry that run's numbers and commit sha, so sync
later source changes with `--no-readme`; `--readme-only` rewrites just the blocks.

## Data contract (`site/public/data/`)

| File | Schema | What it is |
|---|---|---|
| `graph.json` | `nvoos-profile-graph/v1` | `{ nodes, edges }` — every node has `id` (`type:slug`), `type`, `label`, optional `summary/path/url/status/created_at/updated_at/heat`, computed `degree`, `community`, `wing`, `room`, `x`, `y`, `z` |
| `meta.json` | `nvoos-profile-graph-meta/v1` | counts, source sha/ref, history window, live block (stars, releases, contributors, commit activity, npm weekly, WP.org installs, recent activity) |
| `history.json` | `nvoos-profile-graph-history/v1` | one row per UTC day — the explorer's sparklines and time series |
| `tools.json` | `nvoos-profile-graph-tools/v1` | lazy tool catalogue per toolkit (~1,630 parsed tool slugs) |
| `visual.json` | `Tokens::visual_config` shape | palette, icons, shapes, edge families, themes — consumed by `@nvdigitalsolutions/nvoos-graph-theme` |
| `nvoos-okf.zip` | OKF v0.1 | one markdown concept per structural node with relative cross-links |

Node types: `studio`, `product`, `repo`, `toolkit`, `addon`, `example`,
`skill`, `agent`, `package`, `proposal`, `doc-area`, `provider`, `listing`,
`tool` (tool nodes are catalogued in `tools.json`, not the graph). Edge types:
`contains`, `owns`, `belongs_to`, `related_to`, `published_as`, `depends_on`,
`uses`, `implements`, `documents`. Proposals are `contains`ed by
`doc-area:project` (they live in `docs/project/proposals/`); addons and
examples `belongs_to` the monorepo and, where the mapping is certain, are
`contains`ed by their product. Every node also carries a MemPalace-style
`wing` (owning scope: a product slug, or `studio` for the studio, its products
and repos no product claims) and `room` (kind inside the wing — `proposals`,
`skills`, `docs`, …).

**Providers** mirror `WP_MCP_AI_Model_Config::get_all_provider_slugs()`: every
provider-client class under `includes/infrastructure/providers/` plus every
provider configured in `includes/data/model-catalog.json` — 19 today, the same
count as the docs (Azure, Embedded, WebLLM and TypeSafe Jev have catalog entries
but no client class, so their node points at the catalog and carries
`metrics.models`; Unsloth is client-only and runtime-discovered). Slugs are
normalised to the catalog form (`lm-studio` → `lm_studio` → id `provider:lm-studio`)
so a class and its catalog rows never produce two nodes.

**Listings** are WordPress.org plugins: a `plugins/<slug>/readme.txt`, or an
`addons/<folder>/readme.txt` beside a `.wordpress-org/` assets mirror (the
listing check in marker — `addons/embedded` and `addons/page-agent` ship a
readme but no listing). The addon listing's slug is the main plugin file's
`Text Domain` (so `addons/docs-hub` → `listing:nvoos-docs-hub`), falling back to
the folder name; 5 today.

**Determinism:** node ids are sorted, edges sorted by `(source, target, type)`,
coordinates rounded to 0.5, communities from deterministic label propagation
and layout from d3-force (index-seeded, no randomness). Depth (`z`) is a
separate deterministic pass — one floor per wing, `studio` first, the rest in
sorted order, centred on 0 and scaled to the 2D extent (`tool/lib/layout.mjs`
→ `wingFloors`) — so the 3D view's memory-palace stacking is reproducible and
independent of node order. The same checkout yields byte-identical JSON — a
daily rebuild only commits when a fact changed.

**Honesty rules:** counts are measured, never hard-coded; proposal statuses
and dates are parsed from `**Status:**` / `Date:` / `Created:` / `Introduced`
declarations (bold, blockquote and table forms) and mapped to `shipped |
partial | in-progress | proposed | unknown`; `created_at` prefers the
document's own date, then the full-history birth date (the first commit that
added the path — `git log --diff-filter=A --no-renames`, commits and trees
only), then a month hint, and finally the 90-day window (whose earliest commit
is treated as a boundary, never a birth — and a shallow clone's boundary
additions are dropped as unknown, never guessed); the only node types without
a birth date are the curated `studio` and `product` buckets; live metrics fail
soft to `null` rather than inventing 0.

## Design notes

- **README is static on purpose.** GitHub strips `<script>`/`<style>`/`<iframe>`
  and disables Mermaid click handlers, so the README gets a CSS-animated
  `<img src="assets/graph/<date>/ecosystem.svg">` (pulse halos on recently
  touched nodes, quiet under `prefers-reduced-motion`), wrapped in the link to
  the explorer so clicking the constellation also opens the live graph, plus
  the text link. The date in the path is what beats Camo's stale-image cache.
- **The README link opens in the same tab — GitHub strips `target`.** GitHub's
  README sanitizer removes `target` from raw-HTML anchors (and `<base>`), so
  the generated `**[Explore the live graph →](…)**` link cannot force a new
  tab; its link title hints "Tip: middle-click or Ctrl/⌘-click to open in a
  new tab". To avoid losing the profile page, the explorer's top-bar
  **← Profile** link sends visitors back the way they came (`history.back()`
  when the referrer is `github.com` and history has a previous entry) and
  otherwise navigates to the profile repository.
- **The request-flow panel is generated, not Mermaid.** `assets/graph/<date>/flow.svg`
  replaces the original `flowchart LR` sketch in `## What we build`: one
  animated path from *you → WordPress or Laravel → chat/ACP/MCP endpoint →
  provider router → N model providers*, with the endpoint's tool registry
  branching to your data and external APIs. The provider count, tool count and
  toolkit count are read from `meta.json`; each provider node becomes a
  twinkling dot under the providers step. Flow dashes and pulse halos are
  CSS-only (`nf-flow`, `nf-pulse`, `nf-twinkle`) and stay quiet under
  `prefers-reduced-motion`. The panel is an image wrapped in a link to the
  NV oOS repository (`https://github.com/nvdigitalsolutions/mcp-ai-wpoos`),
  with the same middle-click tip title as the constellation.
  `sync-profile.mjs` keeps it current inside
  `<!-- nvoos-flow:start -->` … `<!-- nvoos-flow:end -->`, replacing the
  Mermaid fence on the first run.
- **The workflow prunes older `assets/graph/<date>/` directories** after
  rendering: only the referenced generation stays in the profile repo;
  `history.json` is the running record across rebuilds.
- **Build-time layout uses d3-force, not cytoscape-fcose.** Headless fcose
  collapses to a line with `randomize:false` and is nondeterministic with
  `randomize:true`; the browser offers fcose as one of its layout modes.
- **The explorer lets visitors reshape the graph.** Relationships can be
  turned off by family (Structure / Similarity / Reference) or one relation at
  a time — hidden edges are not drawn and the "Six degrees" path finder will
  not route through them. The **default canvas** is **Everything** coloured by
  **type**, with the Similarity (`related_to`) and Reference (`documents`,
  `published_as`, `uses`, `implements`) families hidden and the **Clusters**
  force layout — a clean structural backbone; the curated **Overview** and the
  builder **Map** positions are one click away. Layout modes are **Map** (the curated builder
  positions), **Clusters** (fcose force layout, default), **Rings**
  (concentric, one ring per node type) and **Grid** (sorted rows by type).
  **Spread** pushes community clusters apart in Map (rigid per-cluster shift)
  or scales edge length/repulsion/min-spacing in the computed layouts; **Node
  size** rescales every node against its base radius; **Labels** switches
  between Auto (zoom-aware thinning), All, Key and Off. The **Wing & room**
  selects scope the graph by MemPalace-style wing, then by room inside it
  (colour-by Wing shows the same scopes). Every control is deep-linked in the
  hash (`rel=…`, `lay=clusters|rings|grid`, `sp=…`, `ns=…`, `lbl=all|key|off`,
  `by=wing`, `w=…`, `r=…`); values equal to the defaults are omitted, and an
  empty `rel=` means nothing is hidden. Layout animations honour
  `prefers-reduced-motion`.
- **A 3D view is one click away (opt-in, lazy).** The **3D** button in the
  Layout section swaps the Cytoscape canvas for a Three.js scene built with
  `3d-force-graph` (WebGL). The module is a separate Vite chunk fetched only
  when the button is pressed (≈ 244 kB gzip; the default 2D view stays at
  ≈ 200 kB gzip) and renders a plain snapshot of what the 2D explorer already
  shows — the same visibility, relationship hiding, colour basis, node scale,
  search dimming, path/tour highlights and selection, read back from the
  Cytoscape elements so the two views cannot disagree. **Map** uses the
  builder's `x/y/z` (one depth floor per wing — the memory palace as a stack
  of floors) with spread pushing community clusters apart in x/y; **Clusters**
  runs the 3D force layout seeded from those positions (the builder's link
  springs plus gravity, so isolated-in-view nodes settle in a halo instead of
  drifting away), and **Spread** scales its link distance and charge too — so
  the slider resizes the cloud in both 3D layouts and the camera re-fits once
  the force engine settles. Labels are screen-space sprites (constant size at
  any zoom) revealed by **zoom depth**: anchors (studio, products, hubs) at fit
  distance, then degree ≥ 10, then degree ≥ 3, then all — the 3D twin of Auto
  label thinning in 2D and of the Content Graph's zoom-band cluster LoD
  (Proposal 231). On top of the bands a throttled screen-space pass keeps the
  canvas legible: a pill is drawn only while its node is inside the viewport,
  pills never overlap (greedy placement by priority — path/selection/anchors,
  then degree) and non-anchor labels are capped per viewport area. Sphere
  radii track zoom depth (`zoomRatio^-0.5`, clamped to 0.3–1.35×) so a 10×
  close-up stays readable instead of filling the screen with balls, and a
  hemisphere light, a cool rim light and radius-scaled scene fog give the
  spheres shading and far-side depth. Dragging the background orbits the
  camera; a ball is moved deliberately: click it once to select it (drawer
  opens) and a second time to arm grab mode — the cursor becomes a grab hand,
  a toast explains it, and the ball is pinned (the camera does not move, so
  the ball stays under the pointer). Dragging the armed ball then moves it in
  the view plane (its edges follow, the camera stays still). Dropping it
  re-aims the view: the orbit target turns to the ball's new position in
  320 ms (instant under reduced motion) so orbiting and zooming now pivot on
  the dropped ball, while the camera keeps its position and distance — a drop
  never zooms. The ball stays pinned where it was dropped; a click without
  moving on it (or selecting something else / `Esc`) releases it, and **Fit**
  / `0` returns the orbit target to the whole cloud. A plain drag on an
  unarmed ball orbits the camera as before. A selected ball also gets focal
  actions in the drawer: **Recentre on “label”** turns the orbit target to it
  (320 ms, instant under reduced motion; the camera keeps its position and
  distance), and the four-button move pad (`← ↑ ↓ →`) nudges it one step in
  the camera's view plane (8 % of the scene radius; `Shift`-click moves three
  times as far) — the single-pointer alternative to dragging (WCAG 2.2 SC
  2.5.7). A nudged ball stays pinned like a dropped one; **Fit** / `0`
  releases it (Map layout returns it to its builder position, a force layout
  keeps it where it is). The table view is the keyboard route: `Enter`/`Space`
  on a row selects the node and moves focus to the drawer's first action, and
  `Esc` closes the drawer back onto the row.
  `prefers-reduced-motion` settles the force layout
  synchronously instead of animating it; a browser without WebGL gets a toast
  and stays in 2D; the table view, search and detail drawer remain the
  accessible path (a WebGL canvas is not keyboard- or screen-reader-reachable).
  Deep-linked as `dim=3d`; the debug hook is `window.nvoosGraph3D` (`graph` is
  the ForceGraph3D instance).
- **Zoom, fit and recenter are always on the stage.** The camera cluster
  (`−` · % · `+` · **Fit**, bottom-right above the minimap; bottom-right in
  3D) drives whichever view is active — the 2D equal of the Content Graph
  explorer's zoom cluster. In 2D `+`/`−` zoom the Cytoscape viewport about the
  stage centre (clamped to the explorer's `minZoom`/`maxZoom`) and **Fit**
  re-frames the visible nodes, animated unless `prefers-reduced-motion`; in 3D
  they dolly the orbit camera about its target (clamped to 12 %–10× the scene
  radius, and the wheel obeys the same limits) and **Fit** drops the orbit
  target back to the scene centre and re-frames the cloud. The badge shows the
  2D viewport zoom, or in 3D the orbit distance relative to the fitted view
  (100 % = just fitted). Keys: `+`/`-` zoom, `0` fit/recenter, `C` centre on
  the selected node (3D turns the orbit target to it without moving the
  camera; 2D centres the viewport and zooms to at least 1.15× — the same as
  the drawer's **Recentre on “label”** button).
- **3D stops at the profile explorer.** The Content Graph plugin's explorer is
  the separate Cytoscape/jQuery stack and Proposal 231 lists 3D/WebGL as a
  non-goal — its depth story is depth-field focus plus zoom-band cluster LoD.
  Because that plugin ships on WordPress.org this work leaves its bundle
  untouched: three.js/3d-force-graph would add a large JS dependency and a
  fresh Plugin Check surface for no explorer gain — the 2D zoom cluster and
  Fit controls it already carries are where the profile explorer's camera
  controls came from.
  The media worker is a Node sidecar (image/video/document/OCR/Puppeteer
  routes) and does not render graphs; its `blender-worker` sidecar is the
  offline architectural 3D renderer of Proposal 233, not a browser graph
  engine. If 3D graph cards are ever wanted, the media worker's Puppeteer
  screenshot route could capture `#dim=3d` — not wired today.
- **Toolkits are wired to their container and their origin.** Every Pro
  toolkit under `addons/pro/includes/tools/<slug>` `belongs_to addon:pro` (the
  base `includes/tools` toolkit belongs to the monorepo), and a toolkit
  `implements proposal:NNN` only on explicit evidence: a proposal document
  that names the toolkit folder, or a file inside the toolkit folder that
  cites `Proposal NNN`. No fuzzy name matching — a toolkit with neither
  stays unlinked rather than get an invented edge.
- **Skills belong to the system they serve.** `products.mjs` carries a curated
  `skills` list per product (like its repos/addons), and `applyProductEdges`
  adds `product contains skill` for each — so every skill sits in that
  product's wing and depth floor and is wired to the product in the default
  canvas (it keeps its `belongs_to repo:mcp-ai-wpoos` edge). The map is applied
  after the product birth pass, so a skill's date never moves a product's
  `created_at`. Skills whose system is external (Hermes host, Frappe bench,
  ArtCraft MCP) stay on the repo only, and the **Skills & agents** view includes
  product nodes so the product ↔ skill links show there too.
- **Proposals and skills link to what they name.** Evidence-only cross-links
  (`tool/lib/cross-links.mjs`): a proposal naming another node's repo path
  (bounded match, never a substring) makes that example/addon/package/listing/
  agent `implements` it and that skill `documents` it; a skill's `SKILL.md`
  naming another path or a Pro toolkit folder gives `skill documents <node>`
  (or `related_to` for another skill); any skill, agent, example, addon or
  package whose own top-level files cite `Proposal NNN` gets the same
  `documents` / `implements` edge. The Pro add-on container (`addons/pro`) and
  listings that share their addon's folder path are never path-mention targets.
- **Wing and room (MemPalace naming).** Every node gets a `wing` (owning scope)
  and a `room` (kind inside the scope) from the curated containment edges
  (`tool/lib/wings.mjs`) — the same vocabulary as the NV oOS agent-memory
  `wing`/`room` scope and Graphify's `wing:*`/`room:*` nodes. The explorer
  colours by Wing, filters with the **Wing & room** selects (room list scoped to
  the chosen wing) and shows both in the detail drawer.
- **Time machine dates for hubs.** A product takes the earliest `created_at`
  among the nodes it contains, and a repo without a GitHub API date (offline
  builds) takes its root-commit date from the full-history birth pass, so
  both disappear when the scrubber sits before their birth. The base toolkit
  belongs to NV oOS core (`product:nv-oos`), not to the Pro Toolkit.
- **The time machine drives both views.** Playback calls `refresh()` on every
  animation frame (and a slider drag fires `input` continuously), so the 3D
  scene sync is **throttled** (leading + trailing, 120 ms) rather than
  debounced — a trailing debounce is reset forever by a per-frame caller and
  the 3D scene would stay frozen until playback stopped. Scrubbing and Play
  now update the 3D snapshot a few times a second, always with the same node
  set the 2D explorer shows.
- **No visitor-side API calls.** Everything on the page comes from the
  same-origin JSON snapshot; the production build injects
  `Content-Security-Policy: default-src 'self'; connect-src 'self'; …` (vite
  plugin, build only — dev HMR needs its websocket). The only storage is
  `localStorage['nvoos-graph:last-visit']` for the "since you last visited"
  diff — no cookies, no analytics.
- **Read-only over NV oOS.** Collectors parse static text only (tool slugs via
  regex, frontmatter, package.json, readme.txt, README titles); nothing
  executes PHP or a config file. Addons and examples are first-class nodes
  whose label and summary come from the directory's README / manifest — the
  only files the sparse CI checkout materialises for them (the full repo is
  ~45 GB), while a local working tree answers the same reads.
- **Similarity edges stay soft.** `related_to` is built only from explicit
  `**Related:**` / `See also` declarations (capped at five per proposal) —
  never from body cross-links, which used to turn 224 proposals into one dense
  ring — and the layout gives it a long, weak spring so it cannot pull a
  circle around the hub clusters.
- **Theme dogfood.** The explorer imports `@nvdigitalsolutions/nvoos-graph-theme`
  from npm — the first external consumer of the Content Graph theme package.

## The profile workflow

`profile/.github/workflows/graph.yml` (synced to
`nvdigitalsolutions/nvdigitalsolutions/.github/workflows/graph.yml`):

```text
on: schedule 06:00 UTC · workflow_dispatch (offline option) · repository_dispatch [nvoos-release]

job rebuild (permissions: contents: write)
  checkout profile repo → setup-node → blobless clone of the full history + non-cone sparse facts checkout
  → npm ci (tool + site) → npm test → build-graph.mjs → assert counts and birth dates → render-svg.mjs
  → prune old date dirs → vite build (BASE_PATH=/<repo>/) → sync-profile --readme-only
  → commit README.md + assets/graph/<date>/ + history.json → upload-pages-artifact

job deploy (needs: rebuild, environment: github-pages, permissions: pages: write + id-token: write)
  → deploy-pages
```

Only the default branch commits and deploys (`PUBLISH` gate, and the deploy job
re-checks the branch); a manual run on another branch still builds and tests.
Permissions are least-privilege and job-scoped: `contents: write` for the
rebuild, `pages: write` + `id-token: write` for the deploy.

The sparse checkout set is exactly what a collector reads — the facts paths
(`.agents/skills/`, `.github/agents/`, `addons/pro/includes/tools/`, `docs/`,
`includes/tools/`, `includes/infrastructure/providers/`,
`includes/data/model-catalog.json`, `packages/`, `plugins/`) plus each addon's
and example's `README.md` / `package.json` / `composer.json` / readme / own PHP
header and each addon's `.wordpress-org/` listing marker — and nothing else.
Non-cone mode is what allows the per-directory metadata patterns; the whole
checkout is one batched blob fetch. Two failure modes this pipeline hit in its
first live run are now guarded:

- a `blob:none` partial clone makes `git log --name-only` lazily fetch blobs
  for rename detection, which hung the build — the collector passes
  `--no-renames` and a test asserts no pack file appears;
- a missing sparse path (e.g. `addons/pro/includes/tools`) collapses the counts
  instead of erroring, and a shallow clone loses the birth dates the time
  machine reads — the build warns, and the workflow asserts toolkits, Pro
  tools, addons, examples and ≥ 80 % dated nodes before anything is committed
  or deployed.

**One-time setup in the profile repository:**

1. **Settings → Pages → Source: GitHub Actions.** Enabling Pages is a human
   step: `GITHUB_TOKEN` cannot create the Pages site (the API needs a PAT or
   GitHub App token), and the workflow does not try to.
2. **Settings → Actions → General → Workflow permissions:** read and write.
3. Run `node tool/sync-profile.mjs --profile <profile clone>` from this
   directory and push the result (sources + workflow + README block).

**Optional release fast-path in `mcp-ai-wpoos`:** add a fine-grained PAT scoped
to `nvdigitalsolutions/nvdigitalsolutions` (Contents: read and write) as the
`PROFILE_GRAPH_TOKEN` secret. The release workflow then fires
`repository_dispatch` `nvoos-release` after publishing; without the secret the
step is a no-op notice and the daily rebuild still picks the release up.

## Tests

`npm test` runs `node --test "tool/tests/*.test.mjs"` — 78 cases, no network:

| Suite | Covers |
|---|---|
| `schema.test.mjs` | ids/slugify, validation errors, deterministic finalisation, communities |
| `collect.test.mjs` | frontmatter, tool parser, status/date normalisers, every collector (providers from classes + catalog, listings from plugins + `.wordpress-org` addons, addons, examples, proposals), git history and birth dates in throwaway repos (full + shallow) |
| `history.test.mjs` | same-day replace, ordering, cap, malformed rows |
| `okf.test.mjs` | concept set, relative links, frontmatter cannot be escaped by a label |
| `svg.test.mjs` | deterministic, script-free, counts from meta, halos, no `NaN` |
| `flow.test.mjs` | deterministic, script-free, every request-path step, measured counts, one dot per provider node, no `NaN` |
| `sync-profile.test.mjs` | both README blocks fenced/idempotent, insert before the heading/stack line, Mermaid fence replaced in place |
| `layout.test.mjs` | finite, deterministic, spread-out positions, similarity links stay long |
| `products.test.mjs` | curated edges only join existing nodes (products → repos/addons/examples, proposals → docs area) |
| `toolkit-links.test.mjs` | toolkit folder path + `Proposal NNN` citations, container edges, evidence-only |
| `cross-links.test.mjs` | bounded path matcher, path variants, proposal ↔ artifact direction and edge types, shared/container paths skipped |
| `wings.test.mjs` | wing (scope) + room (kind) resolution from curated containment, cycles, dangling edges, determinism |

Fixtures live in `tool/tests/fixtures/mini-repo/` — a miniature NV oOS tree
(skill, agent, two packages with a dependency, three tools across two
toolkits including a nested one, three providers — two client classes plus a
catalog-only slug — docs with proposals and companion files, an addon with its
`.wordpress-org` listing marker, an example, a plugin readme and a model
catalog).
