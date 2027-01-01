# Proposal 236 — Research: a living knowledge graph for the GitHub profile

> Companion to [`236-profile-living-knowledge-graph-proposal.md`](./236-profile-living-knowledge-graph-proposal.md).
> Verified **2027-01-01**. Sources are linked inline. Numbers are measurements unless labelled
> an estimate; the commands are in §7 so anyone can re-run them.

---

## 0. Why this research exists

The GitHub profile repo `nvdigitalsolutions/nvdigitalsolutions` is a single `README.md`
(4,285 B) plus `assets/banner.jpg` (953,754 B). It carries the studio's story and an
already-Mermaid (`flowchart LR`) sketch of NV oOS — but nothing that shows **the size
and shape of what is actually being built**: 103 skills, 223 numbered proposals, 31 npm
packages, ~2,000 tool files, 2,532 docs.

The ask: an **interactive knowledge graph** on the profile page, ideally with live
data and tracking. This research records (1) what GitHub actually permits a profile to
do, (2) how the well-known "live profile" projects solve it, (3) the knowledge-graph
standards worth aligning with, (4) graph-UX and accessibility best practice, and
(5) a measured health survey of the candidate rendering packages.

---

## 1. The profile page as a platform (what GitHub permits)

### 1.1 What the profile repo is today

| Fact | Value | How measured |
|---|---|---|
| Repo | `nvdigitalsolutions/nvdigitalsolutions`, public, default branch `main` | `gh api repos/…` |
| Contents | `README.md` (4,285 B), `assets/banner.jpg` (953,754 B) | `gh api …/contents` |
| Account | **User** (not an org) · 43 public repos · 90 followers · created 2021-06-07 | `gh api users/nvdigitalsolutions` |
| GitHub Pages | **not enabled** — `GET /repos/…/pages` → `404 Not Found` | `gh api` |
| README already renders | `<img>` (banner), Mermaid `flowchart LR`, links, `---` | the README |

### 1.2 What renders in a README, and what does not

GitHub sanitises README HTML: **`<script>`, `<style>` and `<iframe>` are stripped**;
images render as `<img>` (including relative paths, rewritten through Camo); `<details>`,
`<summary>`, `<picture>`, `<sub>`/`<sup>`, tables and links survive. Mermaid code fences
are rendered server-side to SVG.

Two consequences bound every design in this proposal:

1. **No JavaScript runs in a profile README.** "Interactive" has to mean *on a hosted page
   the README links to*, not *in the README*.
2. **CSS/SMIL animation inside an `<img src="…svg">` does run** (browsers allow declarative
   animation in image-mode SVG; they disable script). That is the only "it moves" we get
   in the README itself.

### 1.3 Mermaid: renders, but non-interactive

GitHub renders Mermaid, but **`click` directives and tooltips are disabled for security** —
GitHub community discussions [#46096](https://github.com/orgs/community/discussions/46096)
and [#106690](https://github.com/orgs/community/discussions/106690) both report Mermaid
links/click no longer working in Markdown. Mermaid in the README is a *fallback*
(native, text-selectable, diffable) — not the interactive surface.

### 1.4 Images go through Camo (the stale-image trap)

GitHub proxies images through [Camo](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/about-anonymized-urls).
GitHub's own troubleshooting doc says: if a changed image is not updating on GitHub,
**set `Cache-Control: no-cache` on the origin**, or purge the Camo cache; a URL that has
not changed can keep serving the old image.

Because a committed file's path is stable, a daily-regenerated `assets/graph.svg` at the
same path can serve stale for a while. **Mitigation:** version the path —
`assets/graph/<YYYY-MM-DD>/ecosystem.svg` — and have the Action rewrite the (fenced) link
block in the README. New path → new Camo URL → no staleness, and the old snapshots stay
in git as a poor-man's history.

### 1.5 GitHub Pages from the profile repo

- Pages is enabled per repo. A **project site** from `nvdigitalsolutions/nvdigitalsolutions`
  serves at `https://nvdigitalsolutions.github.io/nvdigitalsolutions/`; a user site at
  `https://nvdigitalsolutions.github.io/` requires a repo named `nvdigitalsolutions.github.io`
  ([What is GitHub Pages?](https://docs.github.com/en/pages/getting-started-with-github-pages/what-is-github-pages)).
- Limits ([GitHub Pages limits](https://docs.github.com/en/pages/getting-started-with-github-pages/github-pages-limits)):
  published site ≤ **1 GB**; **100 GB/month soft** bandwidth; deployments **timeout at 10 min**;
  **10 builds/hour soft** — *not applicable when the site is built and published by a custom
  GitHub Actions workflow*.
- The same page states Pages is **not** for running an online business / e-commerce / SaaS.
  A portfolio graph of public repos is informational, not commercial — if the explorer ever
  becomes a sales surface, move it (custom domain on Cloudflare Pages / a Cloudways app).
- Deploy action: [`actions/deploy-pages@v4`](https://github.com/actions/deploy-pages)
  ([docs](https://docs.github.com/en/pages/getting-started-with-github-pages/using-custom-workflows-with-github-pages)).
- Custom domain is a CNAME + Pages setting; TLS is provisioned by GitHub.

### 1.6 API rate limits and the Actions token

| Caller | Limit | Source |
|---|---|---|
| Unauthenticated REST | **60 req/hour per IP** | [Rate limits](https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api) |
| Personal access token | 5,000 req/hour | same |
| `GITHUB_TOKEN` inside Actions | **1,000 req/hour per repo** | same |
| GraphQL (authenticated) | separate budget (~5,000 points/hour) | same |

Design rule: **do not call the GitHub API from the visitor's browser on page load** — 60/hr
per IP would break for a shared IP, and a popular page is a DoS on your own quota. Build a
snapshot in Actions; optionally offer an explicit "refresh counts" button that spends *one*
API call.

### 1.7 The repo is too big to clone in a hosted runner — except cheaply

`.github/workflows/docs-contract.yml` already carries the warning:

> "the pack is ~39 GB … so a full-history checkout never finishes on a hosted runner. Depth 1
> … is enough"

Measured 2027-01-01: the repo is **45,672,945 KB (~45.7 GB)**, the git tree at HEAD has
**35,301 entries** (`truncated: false`, one API call), and the default branch has
**27,398 commits** (`Link: …page=27398`). The earlier 2,136 number in that workflow comment
is stale — the Copilot/automation loop made the commit count ~10× larger since.

What is affordable from an Action:

| Approach | Cost | Verdict |
|---|---|---|
| `git clone --depth 1` full checkout | multi-GB checkout of assets; slow | ❌ |
| `git clone --filter=blob:none --no-checkout` + sparse-checkout of the 8–10 dirs the graph needs | trees + commit graph, blobs only for selected dirs | ✅ **recommended** |
| `git clone --filter=blob:none --shallow-since=90.days` | last 90 days of history for recency/"this week" | ✅ for recency |
| GitHub tree API `git/trees/HEAD?recursive=1` | 1 call, 35,301 entries | ✅ for inventory + `sha` per file |
| GitHub commits API per node (`?path=…&per_page=1`) | 1 call per node — 2,000 calls = exceeds the 1,000/hr token | ❌ |

---

## 2. Industry practice: how "live" profile content is actually done

Prior art, measured 2027-01-01 (`gh api graphql`, stars / last push):

| Project | ★ | Last push | Pattern |
|---|---|---|---|
| [anuraghazra/github-readme-stats](https://github.com/anuraghazra/github-readme-stats) | 79,837 | 2026-12-31 | SVG cards served by a public instance **or** generated by a GitHub Action (its README pitches the Action route to avoid per-request API calls) |
| [badges/shields](https://github.com/badges/shields) | 27,560 | 2027-01-01 | dynamic JSON badges (`img.shields.io/badge/dynamic/json?url=…`) — still the cheapest "live number" in a README |
| [lowlighter/metrics](https://github.com/lowlighter/metrics) | 17,587 | 2026-05-29 | a 30+ plugin infographic engine rendered to SVG/PDF/JSON by an Action; large, moving slower now |
| [star-history/star-history](https://github.com/star-history/star-history) | 9,934 | 2026-12-20 | star-count-over-time chart |
| [Platane/snk](https://github.com/Platane/snk) | 6,250 | 2026-12-16 | the canonical **Action generates an animated SVG and commits it** to the profile repo |
| [Ashutosh00710/github-readme-activity-graph](https://github.com/Ashutosh00710/github-readme-activity-graph) | 2,373 | 2026-11-15 | hosted activity line-graph SVG |
| [cicirello/user-statistician](https://github.com/cicirello/user-statistician) | 138 | 2026-12-26 | Action-generated stats SVG, no external service |

**What is standard:**

- **Generate in Actions, commit the artefact, embed by path.** It survives third-party
  outages, respects rate limits, and the repo owns its data.
- **Third-party services are for cards, not for bespoke tooling.** `shields` dynamic badges
  are fine for two or three numbers; nobody has a maintained public service that renders
  *your* custom knowledge graph.
- **Animation is done in the SVG** (the snk snake is the archetype) — never script.
- **Put the real thing on a hosted page and link to it.** No profile-README pattern can
  host arbitrary JS.

**Verdict for NV:** own the pipeline (Action → `graph.json` → SVG + Pages site). Use
`shields` only if a number must live outside the generated artefacts.

---

## 3. Knowledge-graph standards

| Layer | Standard | What we take from it |
|---|---|---|
| Data model | W3C **RDF / JSON-LD 1.1**, **OWL 2**, **SKOS**, **SHACL**, **PROV-O** | a JSON-LD `@context` on the exported graph; typed nodes/edges; provenance (`generated_at`, source `sha`, source URL) |
| Page vocabulary | **schema.org** (`SoftwareSourceCode`, `SoftwareApplication`, `Organization`, `Person`, `Dataset`) | `<script type="application/ld+json">` on the explorer page; machine-readable profile |
| Agent knowledge | **OKF v0.1** — Google Cloud's Open Knowledge Format, already implemented in NV oOS (`docs/features/okf-integration.md`) | an **OKF bundle export**: one markdown concept per major node (YAML frontmatter + cross-links) — "take your knowledge graph and leave" |
| Exchange | GraphML, GEXF, NetworkX JSON (`{nodes, links}`), CSV, Cypher | reuse the six exports NV oOS Content Graph already ships; the profile graph's own `graph.json` is NetworkX-shaped |
| Provenance | PROV-O vocabulary | the `meta.json` shape (`generated_at`, `source_sha`, `generator`) is a minimal PROV record |

The proposal's `graph.json` is deliberately **plain node-link JSON** (what NetworkX,
Cytoscape, Sigma and Gephi all accept) plus a JSON-LD context — not a novel format.

---

## 4. Graph-UX best practice (and accessibility)

### 4.1 The mantra

Shneiderman's *visual information-seeking mantra* — **"Overview first, zoom and filter,
then details-on-demand"** — is the spine of every graph-UX guide reviewed:

- [Cambridge Intelligence — Graph visualization UX](https://cambridge-intelligence.com/blog/designing-intuitive-data-experiences-with-graph-visualizations/):
  overcrowding is the core failure; use **progressive disclosure** — detail-on-demand via
  zoom, filtering, clustering.
- [yFiles — Guide to creating knowledge graph visualizations](https://www.yfiles.com/resources/how-to/guide-to-visualizing-knowledge-graphs):
  collapse/expand groups, zoom + pan, search that expands neighbours.
- [Tom Sawyer — Large-scale graph visualization](https://blog.tomsawyer.com/large-scale-graph-visualization):
  **progressive rendering** / lazy loading; never plot the whole corpus at once.
- [Expero — UX considerations with graph data](https://www.experoinc.com/insights/blog/minding-the-sharp-edges-ux-considerations-with-graph-data-part-1-the-design-challenges-and-opportunities-of-graph-data):
  "overview first, zoom and filter, details-on-demand".

### 4.2 The "hairball" is the failure mode to design against

2,000 tool nodes drawn as a force graph is a hairball. The mitigations that the guides and
the repo's own [Proposal 231](./231-content-graph-continuous-experience-proposal.md) share:

- **Default to a curated overview** (~150–300 nodes: studios, products, toolkits, skills,
  agent roles, packages, top proposals) — not every leaf.
- **Cluster + level-of-detail** — expand a toolkit to its tools on demand.
- **Degree-based sizing**, **community colour**, **recency glow**, **filters**.
- **Precomputed layout** — lay out at build time and ship `x`/`y`; do not burn the visitor's
  CPU (also makes the first paint instant and deterministic).
- **Ego focus / depth field** — on click, brighten the neighbourhood, fade the rest (the
  pattern 231 calls *depth-field focus*).
- **Search that expands neighbours**, not just filters.

### 4.3 Legibility

- Legend always visible; "colour by" must have a named basis (type / community / degree / recency).
- Labels only at readable zoom; collide-aware (Cytoscape has label collision; avoid >N labels).
- Colourblind-safe categorical palette: **Okabe-Ito** — already the fallback in
  `nvoos-graph-theme` (Proposal 065 Option A), so reusing the package keeps contrast math
  (`ensure_contrast`, luminance) consistent with the WordPress plugin.
- Never encode *only* by colour (WCAG 2.2 **SC 1.4.1 Use of Color**).

### 4.4 Accessibility (WCAG 2.2)

| SC | Requirement here |
|---|---|
| 1.4.1 Use of Color | shape/size/label also encode the category |
| 1.4.3 / 1.4.11 | text contrast 4.5:1; non-text (nodes, edges, controls) 3:1 |
| 2.3.3 Animation from Interactions | disable parallax/physics motion on request; honour `prefers-reduced-motion` |
| 2.2.2 Pause, Stop, Hide | tour and pulsing stop; "pause motion" control |
| 2.5.7 Dragging Movements (2.2) | every drag has a keyboard/button equivalent (focus a node, move with arrows or "focus" button) |
| 2.4.3 Focus Order / 4.1.2 Name, Role, Value | focusable nodes, announced selection via `aria-live` |
| 1.3.1 Info and Relationships | a **table/list view** of the same data — the graph is an enhancement, not the only path |

### 4.5 Motion

Pulse for "recently touched", a subtle edge shimmer, an autopilot tour — all of them are
*decorative* and must be switched off under `prefers-reduced-motion`; the tour is off by
default (same rule 231 already adopted for the Content Graph tour).

---

## 5. Package survey (measured 2027-01-01)

Method: `registry.npmjs.org` for last publish + licence; `api.npmjs.org/downloads/point/last-week`
for the week 2026-12-25→2026-12-31; GitHub GraphQL for stars and last push. "Maintained" here
means **a release within 12 months and a push within 6 months** — weekly downloads are a
proxy for ecosystem reliance, not quality.

| Package | Latest | Published | Weekly | Licence | ★ / last push | Verdict |
|---|---|---|---|---|---|---|
| **cytoscape** | 3.35.1 | 2026-12-09 | **25.8 M** | MIT | 11,351★ / 2026-12-09 | ✅ **v1 renderer** — the NV oOS stack ([nvoos-content-graph](./034-nvoos-content-graph-visual-experience-enhancement.md) uses it) |
| cytoscape-fcose | 2.2.0 | 2023-01-17 | 24.0 M | MIT | — | ✅ layout; last publish old but single-purpose & ubiquitous — pin exact |
| cytoscape-elk | 2.4.0 | 2026-11-10 | 33.6 K | MIT | — | ◻︎ hierarchical layouts if needed |
| **sigma** | 4.1.4 | 2026-12-22 | 722 K | MIT | 12,293★ / 2026-12-23 | ✅ **escape hatch** — WebGL for large graphs |
| graphology | 0.26.0 | 2025-01-26 | 1.78 M | MIT | 1,786★ / 2026-12-07 | ✅ data structure for sigma; no renderer alone |
| graphology-layout-forceatlas2 | 0.10.1 | 2022-10-17 | 668 K | MIT | — | ◻︎ layout (old publish; stable) |
| d3-force | 3.0.1 | 2026-11-03 | **36.2 M** | ISC | 2,025★ / 2026-12-16 | ◻︎ layout only — you write the renderer |
| d3 | 7.9.2 | 2026-11-03 | 30.7 M | ISC | — | ◻︎ umbrella, not needed |
| force-graph | 1.52.1 | 2026-11-27 | 1.27 M | MIT | — | ◻︎ quick canvas 2D |
| 3d-force-graph | 1.82.0 | 2026-12-28 | 626 K | MIT | 6,739★ / 2026-12-28 | ◻︎ fun, heavier; not for v1 |
| react-force-graph | 1.49.1 | 2026-12-20 | 25.6 K | MIT | — | ◻︎ React-only |
| **@antv/g6** | 5.1.1 | 2026-05-08 | 334 K | MIT | 12,450★ / 2026-12-30 | ◻︎ very capable, bigger API surface |
| reagraph | 4.32.0 | 2026-06-25 | 65.8 K | Apache-2.0 | — | ◻︎ React-only (reaviz) |
| @neo4j-nvl/base | 2.2.0 | 2026-12-23 | 16.7 K | file-based (verify) | — | ◻︎ licence needs reading first |
| vis-network | 10.3.22 | 2026-12-31 | 675 K | Apache-2.0 OR MIT | 3,659★ / 2027-01-01 | ◻︎ alive again, but a second stack |
| ngraph.forcelayout | 4.0.0 | 2026-11-22 | 631 K | MIT | 1,512★ / 2026-06-23 (ngraph) | ◻︎ very fast layout, if needed offline |
| elkjs | 0.12.2 | 2026-11-25 | 23.6 M | EPL-2.0 OR GPL-3.0-or-later | — | ◻︎ layout; licence is dual-copyleft — only if you accept EPL |
| **mermaid** | 13.0.0 | 2026-12-16 | 27.4 M | MIT | — | ✅ README-native static fallback (already used in this README) |
| @xyflow/react | 13.1.0 | 2026-12-10 | 21.8 M | MIT | — | ◻︎ node *editor*, not a force graph; already in NV oOS SPAs |

**Reading of the table**

- The two **serious, actively maintained, MIT, widely deployed** force-graph choices are
  **Cytoscape.js** (DOM/SVG+canvas, mature, huge install base, the NV oOS thread) and
  **Sigma.js + graphology** (WebGL, built for large graphs).
- Everything else is a layout engine (d3-force, ngraph, elkjs, fcose) or a React-bound
  renderer (react-force-graph, reagraph) or a second ecosystem (G6, vis-network).
- **Recommendation:** **Cytoscape.js 3.35.x** for v1. Reasons, not just downloads:
  (1) `nvoos-content-graph` 1.1.0 already ships Cytoscape + fcose and its visual system — the
  profile graph reuses `@nvdigitalsolutions/nvoos-graph-theme` (published, latest 1.1.0) so
  the theme, WCAG contrast math and Okabe-Ito fallback are the *same code* as the product;
  (2) the default view is ~150–300 nodes with LoD — well inside Cytoscape's comfort zone;
  (3) one dependency rather than a renderer-plus-graph-library pair.
  **Gate to switch:** if a view ever renders > ~2,000 nodes at once, move that view to
  Sigma 4 + graphology (both maintained, both MIT).
- `cytoscape-fcose`'s 2023 last publish is noted honestly: it is a stable, single-purpose
  layout plugin with 24 M weekly downloads. Pin it, and keep `cytoscape-elk` as the
  maintained alternative.

---

## 6. Prior art and reuse inside this repo

| Source | What it gives the profile graph | Fit |
|---|---|---|
| [`plugins/nvoos-content-graph`](../../../plugins/nvoos-content-graph) 1.1.0 | Cytoscape explorer, 19 REST routes, 6 export formats (JSON/GraphML/CSV/Cypher/Obsidian/HTML), visual themes, lens/depth-field/tour (034, 231) | **visual system and export shapes reused**; the plugin's data is *WordPress content*, not repo facts — not the data source |
| [`packages/nvoos-graph-theme`](../../../packages/nvoos-graph-theme) (`@nvdigitalsolutions/nvoos-graph-theme`, 1.1.0 on npm) | theme engine, contrast math, Okabe-Ito, Cytoscape stylesheet builder, layout presets, 24 SVG icons | **direct dependency** — proposal 065 Option A, shipped |
| [`packages/nvoos-content-graph-client`](../../../packages/nvoos-content-graph-client) | typed REST client for `nvoos-content-graph/v1` | reuse only if the explorer ever reads a live Content Graph; not needed for static `graph.json` |
| [`examples/nvoos-astro-forge/templates/graph-showcase`](../../../examples/nvoos-astro-forge/templates/graph-showcase) (231 Track B) | a full-bleed Astro "continuous stage" that **fetches a Content Graph REST endpoint at runtime** with `window.NVOOS_GRAPH_SHOWCASE` config | **not directly usable** — it expects the REST namespace + token; a *static `graph.json` adapter* would be the bridge if we want to share the stage |
| [`docs/project/proposals`](./README.md) corpus | 607 `.md` files, `Related:` link lines between proposals | **graph edges** — parse the links, build the proposal sub-graph (dashed cousin of the gsd-graph pilot in 234) |
| [Proposal 234](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md) (gsd-graph pilot, `docs/project/` scope) | subject–predicate–object store (`.gsd-graph/graph.v1.json`, gitignored, 47★, last push 2026-08-16) | adjacent, **not a dependency**; the profile graph is public and committed, gsd-graph is local and gitignored |
| [`docs/features/okf-integration.md`](../../features/okf-integration.md) | OKF v0.1 bundle semantics (concepts = markdown + frontmatter, links = graph) | **export format** — "take the graph and leave" |
| `.agents/skills/` (103) — `wp-plugin-bootstrap`, `design-chart-recipes`, … | node inventory + `description` frontmatter | data source |

---

## 7. Measurements (re-runnable)

Repo-local commands (run at the worktree root, 2027-01-01):

```sh
find .agents/skills -mindepth 1 -maxdepth 1 -type d | wc -l                 # 103
ls .github/agents/*.agent.md | wc -l                                        # 14
ls docs/project/proposals | grep -cE '^[0-9]{3}-'                          # 431 numbered files
ls docs/project/proposals | grep -oE '^[0-9]{3}' | sort -u | wc -l          # 223 unique numbers (to 235)
ls docs/project/proposals/*.md | wc -l                                      # 607 markdown files
find packages -mindepth 1 -maxdepth 1 -type d | wc -l                       # 31  (30 package.json)
find addons/pro/includes/tools -mindepth 1 -maxdepth 1 -type d | wc -l      # 58
ls includes/tools/*.php | wc -l                                             # 369
find addons/pro/includes/tools -name '*.php' | wc -l                        # 1,631
find docs -name '*.md' | wc -l                                              # 2,532
find docs -mindepth 1 -maxdepth 1 -type d | wc -l                           # 19
find addons -mindepth 1 -maxdepth 1 -type d | wc -l                         # 39
find examples -mindepth 1 -maxdepth 1 -type d | wc -l                       # 20
ls includes/infrastructure/providers/*.php | wc -l                          # 15
```

GitHub API (2027-01-01):

```text
gh api repos/nvdigitalsolutions/mcp-ai-wpoos
  stars 10 · forks 2 · open_issues 94 · topics 20 · size 45672945 KB · pushed 2027-01-01T07:40:25Z
gh api "repos/nvdigitalsolutions/mcp-ai-wpoos/git/trees/HEAD?recursive=1"
  {"truncated": false, "entries": 35301}
gh api -i "repos/nvdigitalsolutions/mcp-ai-wpoos/commits?per_page=1"
  Link rel=last → page=27398   (≈27.4k commits on the default branch)
gh api repos/nvdigitalsolutions/mcp-ai-wpoos/releases
  latest nvdigital-oos-v1.2.43 · 2026-12-30T23:10:26Z
gh api repos/nvdigitalsolutions/mcp-ai-wpoos/contributors
  Copilot 14,051 · nvdigitalsolutions 10,461 · github-actions[bot] 2,789 · dependabot[bot] 5
gh api repos/nvdigitalsolutions/nvdigitalsolutions/pages      → 404 (not enabled)
gh api users/nvdigitalsolutions                                 → type User · 43 repos · 90 followers
```

Live third-party (no auth):

```text
api.wordpress.org/plugins/info/1.2 → nvoos-content-graph 1.1.0
  active_installs 10 · downloaded 1,410 · last_updated 2026-12-25 · added 2026-08-26
api.npmjs.org/downloads/point/last-week/cytoscape → 25,795,047  (week 2026-12-25 → 2026-12-31)
```

---

## 8. What the graph must exclude

- **Client names and client work.** The profile README's "strange portfolio" names
  industries, not entities — nothing from clients goes into a data file, ever.
- **Private repos, emails, tokens, anything from `.env*`.**
- **Per-visitor tracking by default.** No cookies, no third-party scripts. If analytics is
  wanted later: Cloudflare Web Analytics (cookieless) in front of a custom domain, or
  nothing. GitHub Pages itself logs IPs for security regardless ([Pages docs](https://docs.github.com/en/pages/getting-started-with-github-pages/what-is-github-pages)).
- **Proposal statuses that are wrong.** A stale "shipped" badge is worse than no badge —
  parse status from the proposal header (`**Status:**`) and fail the build if a status
  line is missing (or mark `unknown`).

---

## 9. Open questions (mirrored from the proposal §11)

1. Custom domain (`graph.nvdigitalsolutions.com` via Cloudflare DNS → Pages CNAME) or the
   `github.io/nvdigitalsolutions/` URL?
2. Does the explorer ship the "fun tier" (time machine, path-finder, tour) in v1, or is v1
   the MVP only?
3. Are proposals a first-class node type in the default view (223 numbered nodes — a strong
   "what's being built" signal) or a separate "lens"?
4. Do we want the tour as an animated GIF in the README (a "reel") in addition to the SVG?
5. Is the graph also embedded on `nvdigitalsolutions.com` (same bundle, second surface)?
