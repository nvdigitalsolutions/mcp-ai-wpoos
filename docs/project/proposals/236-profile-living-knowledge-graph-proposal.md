# Profile Living Knowledge Graph — an interactive, self-updating map of NV oOS on the GitHub profile (Proposal 236)

**Date:** 2027-01-01
**Status:** 🚧 In progress (2027-01-01) — generator, README snapshot, explorer and the profile workflow are implemented in [`examples/nvoos-profile-graph/`](../../../examples/nvoos-profile-graph/) and live at [`nvdigitalsolutions.github.io/nvdigitalsolutions`](https://nvdigitalsolutions.github.io/nvdigitalsolutions/); the keyboard/a11y pass is the one open acceptance box (§16)
**Phase:** 6 — Implementation
**Related:** [231 Content Graph continuous experience](./231-content-graph-continuous-experience-proposal.md) · [237 Focal-point graph navigation](./237-focal-point-graph-navigation-proposal.md) · [034 Content Graph visual experience](./034-nvoos-content-graph-visual-experience-enhancement.md) · [065 Content Graph npm packages](./065-content-graph-npm-packages-proposal.md) · [234 Open-GSD ecosystem & standards adoption](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md) · [223 Forge Live Wire](./223-forge-live-wire-third-party-feed-proposal.md) · [235 Agent Inbox](./235-agent-inbox-disposable-email-toolkit-proposal.md)
**Research companion:** [`236-profile-living-knowledge-graph-research.md`](./236-profile-living-knowledge-graph-research.md)
**Implementation:** [`examples/nvoos-profile-graph/`](../../../examples/nvoos-profile-graph/) — generator, SVG renderer, explorer, workflow template and 44 tests (MIT)
**Surfaces:** `nvdigitalsolutions/nvdigitalsolutions` (profile README + GitHub Pages — the host) · read-only over `nvdigitalsolutions/mcp-ai-wpoos` and the account's 43 public repos.

---

## Executive Summary

**Yes — with one hard constraint.**

GitHub sanitises the profile README: `<script>`, `<style>` and `<iframe>` are stripped, and
Mermaid renders with click/tooltip interactions disabled. So the *interactive* graph cannot
live inside the README text. It can live one click away on **GitHub Pages hosted from the
same profile repo** — `https://nvdigitalsolutions.github.io/nvdigitalsolutions/` (Pages is
not enabled yet: `GET /repos/nvdigitalsolutions/nvdigitalsolutions/pages` → **404**,
2027-01-01).

The proposal is a **three-layer living graph** fed by one generator and one `graph.json`:

| Layer | Where | The visitor gets | Interactivity |
|---|---|---|---|
| **A — Living snapshot** | profile README (`assets/graph/<date>/ecosystem.svg`) | an animated constellation of what is being built + live counts + "rebuilt <date>" + a link to the explorer | CSS/SMIL animation only; links out |
| **B — Explorer** | GitHub Pages (`/`) | the full graph — search, filters, focus, click, path-finder, time machine, "this week" pulse | full JS |
| **C — Pipeline** | GitHub Actions (daily 06:00 UTC + on release) | rebuilds `graph.json`, the README SVG, the OG card; appends history | none (automation) |

One generator, one `graph.json`, three outputs — the README snapshot and the explorer can
never disagree.

**Fun, but purposeful:** a force-directed map you can drag, search, filter, focus, and
replay over time; a "six degrees" path-finder between any two things; a tour for people who
just want to be shown around; and a "since you last visited" diff.

**What it is not:** a new product, a WordPress feature, a third-party service, an AI chat,
or a place where client data lives. It is a portfolio surface for the studio and a public
dogfood of NV oOS Content Graph's visual language (`@nvdigitalsolutions/nvoos-graph-theme`,
published).

**Packages — short answer:** yes. Measured 2027-01-01, the actively maintained MIT options
are **Cytoscape.js** (3.35.1, 2026-12-09, 25.8 M weekly downloads, 11.4k★ — already the NV oOS
stack) and **Sigma.js** (4.1.4, 2026-12-22, 0.72 M weekly, 12.3k★ — the large-graph escape
hatch). Full survey: research §5.

---

## 1. The opportunity

The profile README tells the story well (banner, voice, the Mermaid sketch of NV oOS) — but it
cannot show **the size and shape of what is being built** right now. Measured 2027-01-01
(research §7):

| Type | Count |
|---|---|
| coding-time skills (`.agents/skills/`) | **103** |
| custom agents (`.github/agents/*.agent.md`) | **14** |
| numbered proposals (`docs/project/proposals/`) | **223** (to 235; 607 `.md` files) |
| npm packages (`@nvdigitalsolutions/*`) | **31** dirs (30 `package.json`) |
| Pro toolkits (`addons/pro/includes/tools/*`) | **58** |
| tool files — base / Pro | **369** / **1,631** PHP files |
| providers (client classes + model catalog) | **19** |
| docs | **2,532** markdown files in **19** top-level folders |
| addons / examples | **39** / **20** |
| git tree at HEAD | 35,301 entries |
| commits on default branch | ≈27.4k |
| account | User · 43 public repos · 90 followers |

A profile visitor (a potential client, a developer evaluating NV oOS, an agent crawling the
GitHub profile) gets a wall of prose. The graph gives them an **overview, then detail on
demand** — the Shneiderman mantra — and a reason to click.

---

## 2. Constraints (verified, not assumed)

| Constraint | Consequence for this design | Source |
|---|---|---|
| README strips `<script>`/`<style>`/`<iframe>`; JS never runs | the interactive layer must be a hosted page | research §1.2 |
| Mermaid renders, but `click`/tooltips are disabled | Mermaid is the static fallback, not the interaction | research §1.3 |
| Images pass through Camo and can serve stale at a stable path | version the SVG path (`assets/graph/<date>/…`) and rewrite the README link block in the Action | research §1.4 |
| GitHub Pages: project site `https://<owner>.github.io/<repo>/`; 1 GB site; 100 GB/mo soft; deploy timeout 10 min; 10 builds/hr soft *does not apply* to custom Actions workflows; not for commercial transactions/SaaS | project site on the profile repo; build with Actions; keep it informational (a graph, not a shop) | research §1.5 |
| REST: 60 req/hr unauthenticated per IP; 1,000 req/hr `GITHUB_TOKEN`; 5,000 req/hr PAT | **never call the API from the visitor's browser on load**; build a snapshot in Actions | research §1.6 |
| Repo ~45.7 GB, 27.4k commits — a full checkout never finishes on a hosted runner (the repo's own `docs-contract.yml` says so) | `--filter=blob:none --no-checkout` + sparse paths, **or** one tree-API call (35,301 entries, not truncated) | research §1.7 |
| Actions `schedule` is best-effort and delayed under load | daily at 06:00 UTC is fine; the site shows "last rebuilt" | — |
| GitHub API has no per-file last-commit bulk endpoint | get recency from a blobless shallow clone (`git log --name-only`), not per-node API calls | research §1.7 |

---

## 3. The three layers

### 3.1 Layer A — the README "living snapshot" (static, animated, no JS)

Committed artefacts under `assets/graph/<YYYY-MM-DD>/`:

- `ecosystem.svg` — a **pre-laid-out constellation** of the curated overview (~120–200
  nodes: products → toolkits → skills/agents/packages → top proposals), with the same
  palette as the explorer. Animation: subtle pulse on the recently touched nodes, a slow
  edge shimmer; **inside the SVG's own `<style>`/SMIL**, because that is the only animation
  that survives `<img>`. A compact counts strip ("103 skills · 223 proposals · 31 packages ·
  1,852 tool files") is part of the SVG, repeated as the `<img alt>` text for screen readers.
- `og.png` — the 1200×630 share card (generated at build; no external service).
- the README block is **fenced by markers** so the Action owns exactly these lines:

  ```md
  <!-- nvoos-graph:start -->
  ![NV oOS knowledge graph — 103 skills, 223 proposals, 31 packages](assets/graph/2027-01-01/ecosystem.svg)

  **[Explore the live graph →](https://nvdigitalsolutions.github.io/nvdigitalsolutions/)**
  *Rebuilt 2027-01-01 06:00 UTC from `mcp-ai-wpoos@41f1a80` · next rebuild 2027-01-02 06:00 UTC*
  <!-- nvoos-graph:end -->
  ```

  The existing Mermaid `flowchart LR` in the README stays — it is native, text-selectable,
  and a good "how it works" diagram; the constellation is the "how much is here" diagram.
- No sizes beyond ~150–250 KB total; deterministic (sorted, rounded coordinates) so the daily
  commit diffs are meaningful.
- A tiny `<details>` under the image can hold a plain markdown counts table (accessibility
  and copy/paste).

### 3.2 Layer B — the Explorer (GitHub Pages, static, no server)

A small Vite + TypeScript app, built and deployed by Actions, sitting at the Pages root so
the link is simply `https://nvdigitalsolutions.github.io/nvdigitalsolutions/` (custom domain
optional). It reads `data/graph.json`, `data/meta.json`, `data/history.json` from the same
origin — no tokens, no CORS, no runtime API calls.

**Views:** `Overview` (curated) · `Roadmap` · `Skills & agents` · `Repos` · `Packages` ·
`Docs` · `Addons & examples` · **`Everything`** (default — all types, Similarity and
Reference relationships hidden, `Clusters` force layout).
**Controls:** search (`/`), type chips, "colour by" basis chips (type · wing · community ·
degree · recency · **status**), **Wing & room** selects (MemPalace-style scope filters — the
room list is scoped to the chosen wing), relationship chips (edge families + per-relation
toggle — hidden edges are excluded from the path finder), layout chips (Map · Clusters ·
Rings · Grid), spread and node-size sliders, label density (Auto · All · Key · Off), legend,
minimap, zoom/pan, and a stage camera cluster (`−` · % · `+` · **Fit**) that drives
the 2D viewport or the 3D orbit camera (the 2D equal of the Content Graph explorer's
zoom cluster; keys `+`/`-` zoom, `0` fit/recenter). **Default state:** `Everything` view coloured by **type**, the
Similarity (`related_to`) and Reference (`documents`, `published_as`, `uses`, `implements`)
families hidden and the `Clusters` force layout — a structural backbone on first paint; the
curated `Overview`, `Map` positions and reference links are one click away. Defaults are
omitted from the hash (`rel=` empty means nothing hidden).
**Interactions:** hover = ego highlight; click = detail drawer (label, type badge, summary,
"open in repo" at the exact `sha`, related nodes as jump links, "focus neighbourhood",
**Recentre on “label”**); drag = move — in 3D the drawer's `← ↑ ↓ →` move pad is the
single-pointer non-drag alternative (WCAG 2.2 SC 2.5.7), while the 2D arrow-key nudge is
still open in [Proposal 237](./237-focal-point-graph-navigation-proposal.md) Phase 2;
`C` centres the selected node; **copy view link** (deep links encode `focus`, filters, basis, hidden relations `rel`,
wing `w`, room `r`, layout `lay`, spread `sp`, node size `ns` and label mode `lbl` in the
hash).

### 3.3 Layer C — the pipeline

`.github/workflows/graph.yml` in the profile repo:

```text
on:  schedule: '0 6 * * *'   |   workflow_dispatch   |   repository_dispatch: nvoos-release
steps: checkout profile repo → setup-node → npm ci →  tool/build-graph.mjs
       →  write site/public/data/{graph,meta,history}.json
       →  render assets/graph/<date>/ecosystem.svg + og.png
       →  rewrite the fenced README block (markers only)
       →  commit if changed (bot identity)  →  upload-pages-artifact  →  deploy-pages@v4
```

- One script produces the data; the SVG renderer and the explorer are two consumers of the
  same `graph.json` (so they cannot drift).
- History: append a daily line to `history.json` (stars, forks, commits/4 weeks, proposals,
  skills, npm downloads, WP installs) — capped at ~180 days — giving sparklines.
- Releases also come from the daily snapshot; the `repository_dispatch` is an optional
  fast path from the NV oOS release workflow (`nvdigital-oos-v*` → rebuild within minutes).
- The Action is **fail-soft**: if a source errors, the previous artefacts are kept and the
  site shows the old timestamp.

---

## 4. Graph model

### 4.1 Node types (measured 2027-01-01)

| Type | Source | Count | Default view? |
|---|---|---|---|
| `studio` | curated (one root node) | 1 | ✅ |
| `product` | curated list of surfaces (NV oOS core/Pro/Complete, Content Graph + addons, Astro Forge, Astro Velocity, MCP Gateway, Laravel runtime, Cognition, Media Studio, Schedule Anything, Design System, Docs Hub, Forge Bridge, ChatGPT/Claude gateways, Pro SPA …) | ~15–20 | ✅ |
| `repo` | the account's 43 public repos (`users/nvdigitalsolutions/repos`) | 43 | ✅ |
| `toolkit` | `addons/pro/includes/tools/*/` | 58 | ✅ |
| `tool` | `includes/tools/*.php` (369) + `addons/pro/includes/tools/**/*.php` (1,631) — slug from the class `get_slug()` | ~2,000 files | ◻︎ lazy (expand a toolkit) |
| `skill` | `.agents/skills/*/SKILL.md` frontmatter (`name`, `description`) | 103 | ✅ (cluster) |
| `agent` | `.github/agents/*.agent.md` frontmatter | 14 | ✅ |
| `package` | `packages/*/package.json` (`@nvdigitalsolutions/*`) | 30–31 | ✅ |
| `proposal` | `docs/project/proposals/NNN-*.md` — title, `**Status:**`, `**Date:**`, `Related:` links | 223 numbers | ◻︎ its own view |
| `doc-area` | `docs/*/` top-level folders | 19 | ✅ |
| `provider` | `includes/infrastructure/providers/*.php` ∪ `includes/data/model-catalog.json` (`models[].provider`) | 19 | ✅ |
| `listing` | WP.org listings: `plugins/*/readme.txt` + `addons/*/readme.txt` beside a `.wordpress-org/` assets mirror | 5 | ✅ |

### 4.2 Edge types

| Edge | From → to | How it is derived |
|---|---|---|
| `contains` | product → toolkit / package / repo / doc-area | curated map + manifest conventions |
| `belongs_to` | tool → toolkit; skill/agent → scope | path (directory) |
| `documents` | skill → proposal / example / addon / package / toolkit / listing / agent | the skill's own `SKILL.md` names the node's repo path (bounded match) or a Pro toolkit folder, cites `Proposal NNN`, or a proposal document names the skill's path |
| `implements` | toolkit / example / addon / package / agent → proposal | explicit evidence only: the proposal names the artifact's repo path, or the artifact's own top-level files cite `Proposal NNN` (bounded, no fuzzy names; the `addons/pro` container is never a path target) |
| `related_to` | proposal ↔ proposal | `Related:` / relative `NNN-…md` links (this is what makes the proposal graph) |
| `depends_on` | package → package | `package.json` dependencies between workspace packages |
| `published_as` | package → npm; plugin → WP.org listing | name match + live API |
| `uses` | product → provider | provider client files referenced by name |
| `tested_by` | anything → (CI), optional | workflow `paths:` globs (!) — cheap and real |

### 4.3 Node shape (stable IDs, deterministic order)

```jsonc
{
  "id": "skill:wp-plugin-bootstrap",        // type:slug — stable, never a DB id
  "type": "skill",
  "label": "wp-plugin-bootstrap",
  "summary": "Scaffolds and reviews a WordPress plugin's main PHP file…",
  "path": ".agents/skills/wp-plugin-bootstrap/SKILL.md",
  "url": "https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/<sha>/…",
  "status": "active",                        // proposals: proposed | shipped | adopted | …
  "created_at": "2026-10-11",                // when known (proposal Date, repo created_at)
  "updated_at": "2026-12-30T23:10:26Z",      // last commit touching the path (blobless git log)
  "heat": 4,                                 // commits touching the path in the last 14 days
  "degree": 7,
  "wing": "nv-oos", "room": "skills",       // MemPalace scope + kind (see §4.4)
  "x": 412.5, "y": -88.0                     // precomputed layout, rounded to 0.5
}
```

`meta.json` carries `schema`, `generated_at`, `generator`, `source_sha`, `counts`, and the
**live block**: stars, forks, open issues, latest release tag/date, contributors, npm weekly
downloads per package, WP.org installs/downloads, `next_rebuild`. `history.json` is the
daily series. Everything sorted; no per-run randomness.

### 4.4 Wing and room (MemPalace grouping)

Each node carries `wing` (the owning scope) and `room` (the kind inside it), using the same
vocabulary as the NV oOS agent-memory `wing`/`room` scope and Graphify's `wing:*` / `room:*`
nodes. Both derive from curated containment only — nothing is invented:

- **wing** = the product that `contains` / publishes / `uses` the node (or, through
  `belongs_to`, its repo or addon; through `contains`, a proposal's doc area); `studio` for
  the studio, its products and repos no product claims;
- **room** = the node's type as a plural kind (`proposals`, `skills`, `agents`, `docs`,
  `packages`, `providers`, `toolkits`, `addons`, `examples`, `listings`, `repos`, `products`,
  `studio`).

The explorer exposes this as a "colour by" base (Wing) and a **Wing & room** pair of selects:
picking a wing scopes the room list to it (deep-linked as `w=` / `r=`) and the "six degrees"
path finder only routes through the visible slice.

---

## 5. Live data and tracking

### 5.1 Sources (build-time — no visitor-side API calls by default)

| Signal | Source | Cost | Auth |
|---|---|---|---|
| inventory (files, slugs, frontmatter) | sparse blobless clone + tree API | 1 clone, 1 API call | none (public) |
| recency + "heat" + "this week" | `git log --name-only` on a shallow-since clone (90 days) | clone only | none |
| stars · forks · issues · watchers · topics | REST `repos/…` | 1 call | Actions token |
| releases | REST `releases` + `repository_dispatch` on publish | 1 call | Actions token |
| contributors | REST `contributors` | 1 call | Actions token |
| commit cadence (sparkline) | REST `stats/commit_activity` (52 weeks) | 1 call | Actions token |
| npm downloads | `api.npmjs.org/downloads/point/last-week/<pkg>` × 31 | 31 calls | none |
| WP.org installs/downloads | `api.wordpress.org/plugins/info/1.2/?…slug=nvoos-content-graph` | 1 call | none |
| CI status | `actions/workflows/…/runs?per_page=1` | 1 call | Actions token |

Total per daily run: well under the 1,000/hour Actions-token budget (≈10 GitHub calls + 31
npm + 1 WP.org).

### 5.2 What "live" means on the page

- **`heat` glow + "this week" panel** — nodes touched in the last 14 days pulse; a side card
  lists the latest commits/releases/PRs with deep links (built from the last ~100 commits).
- **Time machine** — a scrubber from the first commit (2025-10-22) to today: nodes appear on
  their `created_at`, proposals on their date, releases as markers, heat follows commits.
  Pure client-side replay of the same `graph.json` + `history.json`.
- **"Since you last visited"** — `localStorage` stores the last `generated_at` the visitor
  saw; on return: "3 new proposals, 12 new tools, 1 release since 2026-12-20".
- **Freshness line** — "Rebuilt 2027-01-01 06:00 UTC · source `41f1a80` · next 06:00 UTC" and
  a link to the update workflow's run status (the workflow badge is itself live).
- **On-demand refresh (optional, P2)** — a "Refresh counts" button that makes *one* GitHub
  API call only when clicked (60/hr/IP budget is fine for a button, not for page load).
- **No visitor tracking by default** — no cookies, no third-party scripts, CSP `connect-src
  'self'`. If analytics is wanted later: cookieless Cloudflare Web Analytics on a custom
  domain — a deliberate decision, not a default (research §8).

---

## 6. Interaction design — "fun with a purpose"

| # | Idea | What it is | Priority |
|---|---|---|---|
| 1 | **Physics + drag + hover ego-focus** | the graph breathes; hover dims the rest | P0 |
| 2 | **Search + type chips + colour-by basis** | type / wing / community / degree / recency / status, plus Wing & room scope filters | P0 |
| 3 | **Detail drawer + "open in repo"** | exact-sha link, related jump links, focus button | P0 |
| 4 | **Deep links + copy view link** | `#n=toolkit:crm&by=recency&types=toolkit,tool` | P0 |
| 5 | **Table / list view + a11y parity** | the same data as a sortable table; the graph is an enhancement | P0 |
| 6 | **This-week pulse + live panel** | nodes touched recently glow; commits/releases feed | P1 |
| 7 | **Time machine scrubber** | replay births, proposals, releases, heat | P1 |
| 8 | **"Six degrees" path-finder** | pick two nodes → shortest path highlighted ("how does skill X relate to tool Y?") | P1 |
| 9 | **Tour / autopilot** | cycles the top-degree nodes; off by default, gated by `prefers-reduced-motion` (the 231 pattern) | P1 |
| 10 | **Lens / depth-field focus** | full-bleed stage, chrome recedes (231's concept, re-used) | P1 |
| 11 | **Share card + OG image** | generated 1200×630; link previews on X/Slack/LinkedIn | P1 |
| 12 | **"I'm feeling lucky" random node** | discovery; deep-links to the node | P2 |
| 13 | **"Since you last visited" diff** | localStorage; "3 new proposals since 20 Dec" | P2 |
| 14 | **Exports** | JSON · CSV · GraphML · **OKF bundle** (markdown concepts + frontmatter) — "take your knowledge graph and leave" | P2 |
| 15 | **Constellation theme** | nodes as stars, subtle dusk palette from the Neo-Mobay banner (contrast-checked via `nvoos-graph-theme`) | P2 |
| 16 | **Easter egg (optional)** | e.g. the 103rd skill glows; not linked from anywhere | P2 |

Everything in P1/P2 is additive — the MVP (P0 + the README snapshot) stands on its own.

---

## 7. Packages (full survey: research §5)

| Layer | Choice | Evidence (2027-01-01) |
|---|---|---|
| Renderer | **Cytoscape.js 3.35.x** | MIT · 11,351★ · pushed 2026-12-09 · **25.8 M** weekly · already the NV oOS Content Graph stack |
| Layout | **cytoscape-fcose 2.2.0** (precomputed at build) | MIT · 24.0 M weekly · last publish 2023-01-17 (stable, single-purpose — pin exact); `cytoscape-elk 2.4.0` (2026-11-10) is the maintained alternative |
| Theme | **`@nvdigitalsolutions/nvoos-graph-theme` 1.1.0** (this repo, on npm) | the same contrast math, Okabe-Ito fallback, stylesheet builder and layout presets as the plugin — no new visual vocabulary |
| Large-graph gate | Sigma.js 4.1.4 + graphology 0.26.0 | MIT · 12,293★ · 2026-12-22 · 0.72 M weekly — switch only if a view exceeds ~2,000 rendered nodes |
| README fallback | Mermaid 13.0.0 | MIT · 27.4 M weekly — already in the profile README |
| Not chosen | react-force-graph, reagraph, G6, vis-network, NVL | maintained but a second stack / React-bound / licence to read. `3d-force-graph` (MIT, Three.js) is the one exception: it ships as an **opt-in, lazy-loaded 3D view** of the profile explorer (see §16) so the default 2D path and its payload budget are untouched |

Dogfooding note: the explorer consumes Proposal 065's shipped theme package — the public
profile graph becomes the first external consumer, which is exactly the pressure that keeps
packages and plugin in sync.

---

## 8. Architecture

```text
               ┌─────────────────────────── GitHub Actions (profile repo) ─────────────────────────┐
  mcp-ai-wpoos │  daily 06:00 UTC · workflow_dispatch · repository_dispatch (release)             │
  (public) ────▶  blobless sparse clone + 1 tree call + ~10 REST calls + 31 npm + 1 WP.org call    │
               │            └── tool/build-graph.mjs  →  graph.json · meta.json · history.json     │
               │                    │                        │                                      │
               │       tool/render-svg.mjs            site/ (Vite + Cytoscape)                      │
               │        │        │                        │                                      │
               └────────┼────────┼────────────────────────┼──────────────────────────────────────┘
                        ▼        ▼                        ▼
        README fenced block   assets/graph/<date>/     GitHub Pages
        (ecosystem.svg)       ecosystem.svg, og.png    https://nvdigitalsolutions.github.io/nvdigitalsolutions/
```

Profile-repo layout (new folders):

```text
nvdigitalsolutions/
├── README.md                     ← fenced <!-- nvoos-graph:start/end --> block
├── assets/
│   ├── banner.jpg
│   └── graph/2027-01-01/ecosystem.svg, og.png     ← date-versioned (Camo-safe)
├── site/                         ← Vite + TS explorer (base '/nvdigitalsolutions/')
│   ├── index.html
│   ├── src/ (main.ts, views/, graph.ts, drawer.ts, search.ts, timeline.ts, a11y.ts)
│   └── public/data/graph.json, meta.json, history.json
├── tool/
│   ├── build-graph.mjs           ← inventory + live sources → graph.json/meta.json/history.json
│   ├── render-svg.mjs            ← graph.json → constellation SVG + OG card
│   └── tests/                    ← node --test: fixture-based golden tests
└── .github/workflows/graph.yml   ← cron + dispatch + Pages deploy
```

The **generator lives with the site** (profile repo — small, public, where the Action runs);
NV oOS only adds a `repository_dispatch` step to its release workflow. If it grows, it can
move to `examples/nvoos-profile-graph/` in this repo without changing the data contract.

---

## 9. Standards, accessibility, security

- **Standards:** node-link JSON (`{nodes, edges}`) + a JSON-LD `@context`; schema.org JSON-LD
  on the page (`SoftwareSourceCode`, `Organization`, `Dataset`); exports JSON/CSV/GraphML and
  an **OKF v0.1 bundle** (NV oOS already implements OKF — `docs/features/okf-integration.md`).
- **Accessibility (WCAG 2.2):** SC 1.4.1 / 1.4.3 / 1.4.11, 2.2.2, 2.3.3, 2.5.7, 2.4.3, 4.1.2;
  `prefers-reduced-motion`; keyboard-parity for every drag; a table/list view of the same
  data; `aria-live` announcement on selection. The theme engine's WCAG contrast math is the
  same code the plugin uses.
- **Security:** public data only; no secrets; Actions pinned, minimal `permissions:`
  (`contents: write`, `pages: write`, `id-token: write` per job); CSP `default-src 'self'`
  (inline styles allowed for Cytoscape), no third-party scripts, no `innerHTML` from data
  (text via `textContent`), `npm ci` from a lockfile, Dependabot on the profile repo.
- **Privacy:** only public repo facts; no client entities, no emails, no private repos; no
  cookies or analytics by default.
- **Honesty:** proposal statuses parsed from the proposal headers; unknown → `unknown`; the
  page always shows `generated_at` and `source_sha`.

---

## 10. Rollout phases and effort

| Phase | What ships | Effort |
|---|---|---|
| **0 — spike** | enable Pages; hand-write a 50-node `graph.json`; load Cytoscape + the theme package; measure paint + layout; confirm relative animated SVG renders in the README | 0.5 d |
| **1 — inventory builder** | `tool/build-graph.mjs`: blobless sparse clone + tree API; node types + edge extraction; proposal `Related:` edges; schema v1 + JSON-LD context; fixture tests | 1–1.5 d |
| **2 — explorer MVP** | Vite app; Cytoscape + precomputed layout; search, chips, colour-by, drawer, deep links, table view, a11y | 2–3 d |
| **3 — README snapshot** | `render-svg.mjs` (constellation, pulse, counts, alt text); fenced README block rewrite; date-versioned path; OG card | 1 d |
| **4 — live tracking** | REST/nmp/WP.org sources; `meta.json` live block; `history.json`; release `repository_dispatch`; workflow | 1 d |
| **5 — fun tier** | time machine, path-finder, tour, pulse, "since last visit", share card | 2–3 d |
| **6 — polish** | exports + OKF bundle, constellation theme, contrast audit, keyboard/a11y pass, perf budget | 1 d |

**Total ≈ 8.5–11 dev-days** over ~3 weeks. Phases 0–4 are the shippable core (~5.5–7 d).

**Acceptance (definition of done):**

- [x] `https://nvdigitalsolutions.github.io/nvdigitalsolutions/` serves the explorer; Page loads < 250 KB JS (gzipped) with the default view; first paint uses the precomputed layout (no layout jank).
- [x] The README block is rewritten by the Action only between its markers; the SVG path is date-versioned; `alt` text carries the counts.
- [x] `graph.json` validates against the schema; node/edge counts match the research §7 baseline (± deliberate changes); a duplicate node id, unknown type, invalid status or dangling edge fails the build (§16 notes the `unknown` status rule).
- [ ] A visitor with no pointer (keyboard only) can search, select, read the drawer, and reach every node; `prefers-reduced-motion` stops all motion including the tour.
- [ ] Freshness: `meta.json.generated_at` ≤ 26 h old on the deployed site; the "last rebuilt" line and workflow badge agree.
- [x] No runtime third-party requests (`connect-src 'self'`), no cookies; zero GitHub API calls on page load.
- [x] Daily commit is idempotent (no commit when nothing changed — stable sort + rounded layout).

Status of each open box: §16.

---

## 11. Decision log (proposed)

| ID | Decision | Rationale |
|---|---|---|
| D-1 | One generator, one `graph.json`, three consumers (README SVG, explorer, exports) | they cannot disagree; one source of truth |
| D-2 | README stays static; interactivity lives on GitHub Pages | GitHub strips scripts; Mermaid click disabled |
| D-3 | Host on the **profile repo's project site** (`/<repo>/`), not a new `*.github.io` repo or a third party | one place for profile + graph; no extra account surface; Pages limits are ample |
| D-4 | Cytoscape.js for v1; Sigma.js as the gate at > ~2,000 rendered nodes | the NV oOS stack and theme package; measured health |
| D-5 | Snapshot data committed to the repo; **no API call on page load**; optional single "refresh" button | 60 req/hr/IP would break per-visitor fetching |
| D-6 | Date-versioned SVG path + fenced README block | beats Camo's stale-image cache (research §1.4) |
| D-7 | `--filter=blob:none` sparse clone + tree API | 45.7 GB repo / 27.4k commits — a normal checkout cannot finish on a runner |
| D-8 | Exclusion list: no client entities, no private data, no email addresses; no visitor tracking by default | public by construction |
| D-9 | Proposal nodes + `Related:` edges included as a first-class "Roadmap" view | the clearest "what's being built" signal in the repo |
| D-10 | Site code MIT, in the profile repo | consistency with `packages/*`; little code, easy to read |
| D-11 | NV oOS adds only a `repository_dispatch` on release; generator lives in the profile repo | keeps the plugin repo untouched; small blast radius |
| D-12 | The README's existing Mermaid flowchart stays | native, selectable, accessible; the constellation complements it |

---

## 12. Alternatives considered

| Alternative | Why not (for v1) |
|---|---|
| **Mermaid only** (generated graph of the ecosystem) | zero cost, native — but static, no interaction, becomes a hairball past ~40 nodes. Kept as the existing README diagram. |
| **Third-party profile services** (metrics, github-readme-stats, activity-graph) | excellent for stat cards; none renders a custom knowledge graph; adds a third-party dependency and its rate limits. `shields` dynamic badge is the only one worth considering for a stray number. |
| **Content Graph plugin on a WordPress site** (own the graph in `nvoos-content-graph`) | the plugin graphs WordPress content, not GitHub repo facts — a real dogfood but a different data source; the profile page needs the GitHub surface. |
| **Astro Forge `graph-showcase` template** (231 Track B) | it is built to fetch the `nvoos-content-graph/v1` REST namespace with a token at runtime; the profile graph is a static `graph.json`. A static adapter could unite them later (follow-up, not v1). |
| **Obsidian Publish / Quartz** | a note vault with a built-in graph, but a second content system to maintain and no control over the repo-fact data model. |
| **gsd-graph** (234 pilot, 47★, last push 2026-08-16) | local, gitignored, subject–predicate–object store scoped to `docs/project/` — right for the proposals pilot, not a published artefact pipeline. |
| **Gource video / animated GIF reel** | fun, but not interactive and heavy; a GIF of the tour is a possible README add-on (P2). |
| **3D force-graph** | reviewed again after v1 shipped: 3D node-link is harder to read (occlusion, depth ambiguity, labels) so it is **not the default** — but it is valuable as an opt-in lens. Shipped as a lazy `3d-force-graph` chunk (≈ 244 KB gzip, fetched on click) with a 2D fallback, reduced-motion gate, zoom-depth label bands plus a screen-space LOD pass (viewport culling, collision-free greedy placement, per-viewport budget), zoom-adaptive sphere radii, hemisphere + rim lighting and radius-scaled fog, a 2D/3D zoom-fit-recenter camera cluster, and grab-mode node dragging (a second click on the selected ball arms it in place — the camera does not move — so a plain drag still orbits; dropping the ball re-aims the orbit target at its new position in 320 ms, instant under reduced motion, while the camera keeps its position and distance, so the dropped ball becomes the orbit/zoom pivot and the drop never zooms; **Fit** / `0` returns the target to the whole cloud and releases the pin); the Content Graph plugin stays Cytoscape-only (Proposal 231 non-goals) and its wp.org bundle is untouched |

---

## 13. Open questions

1. **URL:** `https://nvdigitalsolutions.github.io/nvdigitalsolutions/` or a custom subdomain
   `graph.nvdigitalsolutions.com` (Cloudflare DNS → Pages CNAME)? A custom domain is nicer to
   share and enables cookieless Cloudflare Web Analytics later.
2. **Fun tier in v1?** Ship MVP (P0) then P1, or one go?
3. **Proposals in the default view** (223 numbered nodes — strong "what's being built" signal)
   or only in a "Roadmap" view?
4. **GIF reel** for the README in addition to the SVG constellation?
5. **Reuse on nvdigitalsolutions.com** — embed the same explorer bundle on the studio site?
6. **Tool nodes:** do we ever expand to individual tools (2,000 nodes) on screen, or is the
   toolkit level the deepest default, with tools reachable only by search?
7. **Dispatch token:** fine-grained PAT for the NV oOS release → profile repo
   `repository_dispatch`, or accept the daily lag only?

---

## 14. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Hairball / unreadable default view | Med | High | curated overview, LoD, precomputed layout, the ≥2k gate to Sigma |
| Camo serves a stale README SVG | Med | Med | date-versioned path + fenced README rewrite by the Action |
| Camo refuses the SVG (content-type) | Low | Med | test in Phase 0; fallback: host on the Pages origin over https (Camo fetches it) |
| Actions checkout too slow (45.7 GB repo) | Med | High | blobless + sparse + tree API; hard 15-min job timeout; fail-soft keeps old data |
| GitHub API rate limits / outage | Low | Med | ~10 calls/run on the Actions token; fail-soft; snapshot keeps last good |
| Node counts drift from reality | Med | Med | counts generated, never hard-coded; a `--check` test compares with the repo; fail on mismatch |
| Repo growth breaks the tree API (100k truncation) | Low | Low | `truncated: true` fails the build loudly; fall back to sparse `find` |
| Stale "shipped" proposal badges | Med | Med | parse `**Status:**`; missing → `unknown`; fail the build on unparseable |
| Accessibility fails a WCAG audit | Med | Med | theme package contrast math; table view; keyboard parity; reduced-motion; manual audit in Phase 6 |
| Supply-chain risk in Actions / npm | Low | Med | pinned Actions, `npm ci` lockfile, Dependabot, least-privilege permissions |
| Client-name leakage | Low | High | explicit exclusion list; tests assert a denylist of names never appears in `graph.json` |
| GitHub Pages commercial-use rule | Low | Med | keep it informational; if it becomes a sales surface, move to Cloudflare Pages/Cloudways |
| Abandoned side project | Med | Med | the pipeline is 3 scripts + 1 workflow; if left alone, the site stays up with its last snapshot and shows the stale timestamp |

---

## 15. Success metrics

| Metric | Target |
|---|---|
| Explorer is reachable from the profile in one click | README link + Pages up |
| Freshness | `generated_at` ≤ 26 h old; rebuilt daily without manual steps |
| Build reliability | ≥ 95% of scheduled runs green in the first 30 days |
| Payload | default view JS ≤ 250 KB gzip; `graph.json` ≤ 700 KB; README SVG ≤ 250 KB. The opt-in 3D chunk is lazy and outside the default budget |
| Comprehension (spot check) | a first-time reader can answer "what is being built?" and "how big is it?" from the default view without scrolling the README |
| Accessibility | 0 axe criticals on the explorer; keyboard-only path to every node; `prefers-reduced-motion` verified |
| Engagement (optional, cookieless) | if analytics are turned on: median session > 60 s, ≥ 1 node click per session — informational only |
| Dogfood evidence | `@nvdigitalsolutions/nvoos-graph-theme` consumed from npm by the explorer (first external consumer) |

---

## 16. Implementation status (2027-01-01)

**Shipped in this repository — [`examples/nvoos-profile-graph/`](../../../examples/nvoos-profile-graph/)** (MIT, its own package; usage guide in its [README](../../../examples/nvoos-profile-graph/README.md)) — and published to [`nvdigitalsolutions.github.io/nvdigitalsolutions`](https://nvdigitalsolutions.github.io/nvdigitalsolutions/):

| Layer | Where | State |
|---|---|---|
| C — generator | `tool/build-graph.mjs` + `tool/lib/*` | ✅ 583 nodes / 845 edges from the 2027-01-01 live build (`mcp-ai-wpoos@a23c9ad`): 1,632 tools (335 base + 1,297 Pro), 103 skills, 14 agents, 223 proposals, 58 toolkits, 37 addons, 20 examples, 30 packages, 19 providers, 37 repo nodes, 19 doc areas (2,527 files), 5 WP.org listings; 566/583 nodes dated by full-history birth dates; live block (stars, releases, contributors, commit activity, npm weekly, WP.org); OKF bundle of 342 concepts |
| A — README snapshot | `tool/render-svg.mjs` → `assets/graph/<date>/ecosystem.svg` (61 KB) + `flow.svg` + `og.svg`/`og.png` (1200×630) | ✅ CSS-only pulse halos for `heat > 0`, `prefers-reduced-motion` honoured, `<title>`/`<desc>` carry the measured counts, greedy label-collision avoidance, date-versioned path for Camo; `flow.svg` is the generated request-flow panel (see deviations) |
| README block | `tool/sync-profile.mjs` | ✅ fenced `<!-- nvoos-graph:start -->` … `<!-- nvoos-graph:end -->`, inserted before `## A strange portfolio` on a fresh README, idempotent; the live block reads `1,632 tools · 103 skills · 223 proposals · 30 packages · 58 toolkits · 37 addons · 20 examples · 2,527 docs` |
| B — explorer | `site/` (Vite 6 + TypeScript + Cytoscape.js 3.35 + `@nvdigitalsolutions/nvoos-graph-theme` 1.1.0 + cytoscape-fcose; opt-in lazy `3d-force-graph` 1.82 + Three.js 0.188 for the 3D view) | ✅ 8 views (overview, roadmap, skills & agents, repos, packages, docs, addons & examples, everything), colour-by basis (type/wing/community/degree/recency/status), Wing & room scope filters, search, detail drawer with exact-sha links, "six degrees" path finder, time machine over the full-history birth dates, tour, lens, minimap, table view, exports JSON/CSV/GraphML/OKF, deep links, camera cluster (`−` · % · `+` · Fit in 2D and 3D, keys `+`/`-`/`0`), keyboard (`/`, `Esc`, `F`, `T`, `C`, `+`, `-`, `0`), "since you last visited" (localStorage), production CSP; **3D toggle** (`dim=3d`, lazy chunk): Map = builder `x/y/z` with one depth floor per wing, Clusters = 3D force layout, zoom-depth label bands with viewport culling + collision-free placement + budget, zoom-adaptive sphere radii, hemisphere/rim lights + fog depth cues, grab-mode node dragging (second click on the selected ball arms it in place; drop re-aims the orbit target at the ball's new position, camera unchanged; Fit/`0` resets), drawer focal actions (**Recentre on “label”**, 3D `← ↑ ↓ →` move pad with `Shift` 3×, `C` centre on selection, table → drawer keyboard route), reduced-motion + no-WebGL fallbacks; default JS 200 kB gzip + 244 kB gzip lazy 3D chunk |
| C — pipeline | `profile/.github/workflows/graph.yml` + the `nvoos-release` dispatch in `.github/workflows/build-nvdigital-oos-wporg.yml` | ✅ written and actionlint-clean (1.7.12); two jobs — `rebuild` (contents: write) and `deploy` (pages: write + id-token: write, `github-pages` environment); daily 06:00 UTC, manual run (`offline` input) and `nvoos-release`; blobless clone of the full history plus a non-cone sparse checkout of the facts paths, each addon/example README+manifest, each addon's `.wordpress-org/` listing marker and `includes/data/model-catalog.json` (one batched fetch), `npm ci`, `npm test`, build → render → prune → build explorer → README → commit → upload → deploy; the assert step guards toolkits, Pro tools, addons, examples and ≥ 80 % dated nodes |
| Tests | `tool/tests/*.test.mjs` (82 cases) + `tool/tests/fixtures/mini-repo/` | ✅ `npm test` green; no network |

**Deliberate deviations from the plan:**

- **Build-time layout is d3-force, not cytoscape-fcose.** Headless fcose collapses nodes onto a line with `randomize:false` and is nondeterministic with `randomize:true`; d3-force seeds by index, so positions are byte-stable. The browser still uses fcose for the explicit "re-layout" button.
- **The generator lives here, not in the profile repo** (the plan's §8 fallback). `sync-profile.mjs` copies it into `<profile>/profile-graph/`, so the profile repo only ever receives files.
- **Addons and examples are first-class nodes.** Every `addons/<slug>` and `examples/<slug>` directory becomes an `addon` / `example` node (label from the README H1, summary from `package.json` / `composer.json` or the README lead, version from the manifest). The sparse checkout materialises only those metadata files per directory (non-cone patterns) — the rest of the ~45 GB repo is never checked out.
- **Providers mirror `get_all_provider_slugs()`.** The `provider` nodes are the union of the provider-client classes under `includes/infrastructure/providers/` and `models[].provider` in `includes/data/model-catalog.json` — 19, the same count the docs state (catalog 18 + runtime-discovered Unsloth). Azure, Embedded, WebLLM and TypeSafe Jev have catalog rows but no client class, so their node points at the catalog and carries `metrics.models`; class slugs are normalised to the catalog form (`lm-studio` → `lm_studio`) so the two sources never yield two nodes. Pro's filter-registered `nv_hosted` (NV oOS Cloud, `addons/pro/includes/providers/`) is deliberately not one of the 19.
- **Listings come from the repo, not a hard-coded list.** A `plugins/<slug>/readme.txt`, or an `addons/<folder>/readme.txt` beside a `.wordpress-org/` assets mirror, is a WordPress.org listing — 5 today (`nvoos-content-graph`, `nvoos-forge-bridge`, `nvoos-design-system`, `nvoos-media-studio`, `nvoos-docs-hub`). The addon listing slug is the main plugin file's `Text Domain` (`addons/docs-hub` → `nvoos-docs-hub`), so folder-name-only inference stays out; `addons/embedded` and `addons/page-agent` carry a readme but no `.wordpress-org/` and are not listed.
- **Proposal relations are explicit and capped.** `related_to` comes only from `**Related:**` / `See also` declarations (at most five per proposal), never from body cross-links — 224 proposals used to form one dense ring of 204 edges. Proposals are `contains`ed by `doc-area:project` (they live in `docs/project/proposals/`), so none float unattached.
- **Similarity edges are long and weak.** The layout gives `related_to` distance 170 at strength 0.05 and scales charge down for leaves, so documents pack beside their own hub instead of forming a ring around the graph.
- **The time machine covers every document.** `created_at` prefers the document's own `Date:` / `Created:` / `Introduced` declaration (bold, blockquote or table form), then the first commit that added the path in full history (`--diff-filter=A --no-renames`, trees only — no blobs fetched), then a month hint; a shallow clone's boundary additions are dropped as unknown rather than guessed. Only the curated studio/product buckets stay undated.
- **An unparseable proposal status becomes `unknown`**, never a guessed `shipped`; validation still fails the build on duplicate ids, unknown types, invalid status keys and dangling edges.
- **The workflow keeps only the current `assets/graph/<date>/`** and prunes older generations; `history.json` is the persistent time series (force-added past `.gitignore`).
- **The request-flow panel replaced the Mermaid sketch (2027-01-02).** `flow.svg` is rendered from the same snapshot as the constellation — the provider count, tools and toolkits come from `meta.json`, one dot per provider node twinkles under the providers step, and CSS-only flow dashes animate every connector (quiet under `prefers-reduced-motion`). `sync-profile.mjs` rewrites it between `<!-- nvoos-flow:start -->` and `<!-- nvoos-flow:end -->`, taking the Mermaid fence's place on the first run. This supersedes D-12 (*Mermaid stays*): the diagram now carries measured numbers — 19 providers, 1,632 tools — instead of a hard-coded 18 providers.
- **`og:url` and the CSP origin stay hard-coded to the project-site URL** until open question 1 (custom domain) is decided.

**Owner follow-ups:**

1. Manual accessibility pass (keyboard-only walkthrough, axe scan) — the one open acceptance box.
2. Optional: add the `PROFILE_GRAPH_TOKEN` fine-grained PAT secret to `mcp-ai-wpoos` for the release fast-path.
3. Proposal 236 itself and `examples/nvoos-profile-graph/` are not committed on `mcp-ai-wpoos` `main` yet; the daily rebuild reads `main`, so the live graph reports 223 proposals / 20 examples until they land (it picks them up automatically, including the 236 node).

---

## References

- Research companion: [`236-profile-living-knowledge-graph-research.md`](./236-profile-living-knowledge-graph-research.md)
- GitHub docs: [What is GitHub Pages?](https://docs.github.com/en/pages/getting-started-with-github-pages/what-is-github-pages) · [GitHub Pages limits](https://docs.github.com/en/pages/getting-started-with-github-pages/github-pages-limits) · [Using custom workflows with GitHub Pages](https://docs.github.com/en/pages/getting-started-with-github-pages/using-custom-workflows-with-github-pages) · [Rate limits for the REST API](https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api) · [About anonymized URLs (Camo)](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/about-anonymized-urls)
- `actions/deploy-pages`: <https://github.com/actions/deploy-pages>
- Mermaid-on-GitHub interactivity: [community discussion #46096](https://github.com/orgs/community/discussions/46096) · [#106690](https://github.com/orgs/community/discussions/106690)
- Graph UX: [Cambridge Intelligence — graph visualization UX](https://cambridge-intelligence.com/blog/designing-intuitive-data-experiences-with-graph-visualizations/) · [yFiles — visualizing knowledge graphs](https://www.yfiles.com/resources/how-to/guide-to-visualizing-knowledge-graphs) · [Tom Sawyer — large-scale graph visualization](https://blog.tomsawyer.com/large-scale-graph-visualization)
- Standards: [JSON-LD 1.1](https://www.w3.org/TR/json-ld11/) · [RDF 1.1 Concepts](https://www.w3.org/TR/rdf11-concepts/) · [SHACL](https://www.w3.org/TR/shacl/) · [WCAG 2.2](https://www.w3.org/TR/WCAG22/) · [schema.org](https://schema.org/)
- Prior art: [github-readme-stats](https://github.com/anuraghazra/github-readme-stats) · [shields](https://github.com/badges/shields) · [lowlighter/metrics](https://github.com/lowlighter/metrics) · [Platane/snk](https://github.com/Platane/snk) · [star-history](https://github.com/star-history/star-history)
- This repo: [`nvoos-content-graph`](../../../plugins/nvoos-content-graph) · [`nvoos-graph-theme`](../../../packages/nvoos-graph-theme) · [`graph-showcase` template](../../../examples/nvoos-astro-forge/templates/graph-showcase) · [OKF integration](../../features/okf-integration.md)
- Proposals: [034](./034-nvoos-content-graph-visual-experience-enhancement.md) · [065](./065-content-graph-npm-packages-proposal.md) · [231](./231-content-graph-continuous-experience-proposal.md) · [234](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md)
