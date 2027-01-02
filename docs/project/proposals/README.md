# NV oOS Proposals Directory

**Last Updated:** January 2, 2027
**Total Proposals:** 100+ files (see [RELATED_PROPOSALS_INDEX.md](./RELATED_PROPOSALS_INDEX.md) for cross-reference map)
**Completed:** 30+ | **In Progress:** 4 | **Pending:** ~30 (many stale)

📊 **[View Complete Status Tracking →](PROPOSALS_COMPLETION_STATUS.md)**  ·  📋 **[Retirement Log →](proposals-retirement-log.md)**

This directory contains proposals, research, and implementation status for major features and enhancements to the NV oOS plugin.

---

## 🎯 Quick Status Overview

### 🆕 Proposed (2027-01-02)
- **Content Graph 3D lens — opt-in WebGL view for the plugin explorer (238)** — **Status:** ✅ Shipped (2027-01-02) — plugin 1.3.0 (PR #9234, Phases 1–3) and 1.3.1 (PR #9242 sync parity; #9245 tracked bundle + screenshots + 65-check `verify-3d-lens.js` gate; #9247 Plugin Check 0 findings) — an **opt-in, lazy-loaded 3D lens** for the `nvoos-content-graph` **admin** explorer (wp.org 1.2.0 → 1.3.0), narrowly superseding 231/237's 2D-only non-goals for the admin surface only: bundled local 3d-force-graph 1.82 + three.js (≈245 kB gzip lazy chunk with `three/webgpu` + `ngraph` stubs; MIT/ISC, GPL-compatible; no CDN), rendered from the existing Cytoscape snapshot with the visual tokens (Force-3D + depth-layer layouts, sprite-label LOD, shading + fog, zoom-adaptive radii, `C` / "Centre on «label»" recentre per 237), WebGL2 pre-flight + 2D fallback, reduced-motion, pause/dispose, plus a new accessible **node list/table** view (keyboard/SR equivalent for 2D and 3D). Research: WordPress.org guidelines §1/§4/§8/§13, three r163 WebGL2 floor, WCAG 2.2 SC 1.1.1/1.4.11/2.1.1/2.3.3/2.5.7/2.5.8, Joos et al. 2025 3D-viewpoint study. 2D stays the default; the frontend embed stays 2D. ~3.5–5.25 dev-days over 3 phases. See [`238-content-graph-3d-lens-proposal.md`](./238-content-graph-3d-lens-proposal.md). Related: [231](./231-content-graph-continuous-experience-proposal.md) · [237](./237-focal-point-graph-navigation-proposal.md) · [236](./236-profile-living-knowledge-graph-proposal.md) · [034](./034-nvoos-content-graph-visual-experience-enhancement.md).
- **Focal-point graph navigation — recentre, grab and keyboard parity (237)** — **Status:** 🚧 In progress (2027-01-02) — one interaction model for every NV oOS graph surface: **select** never moves the view; **focus/grab** the selected node (second click, `Enter`/`Space`, `C`) makes it the focal point (3D: orbit target turns to the dropped ball in 320 ms with the camera unchanged; 2D: `cy.animate({ center: { eles } })`); **move** it (drag + four nudge buttons and a keyboard path — WCAG 2.2 SC 2.5.7); **Fit** / `0` resets. Surfaces: profile explorer 2D + 3D (`examples/nvoos-profile-graph`) and the `nvoos-content-graph` plugin admin + frontend embed **in Cytoscape 2D only** (3D stayed a Proposal 231 non-goal; [238](./238-content-graph-3d-lens-proposal.md) now proposes an opt-in admin-only 3D lens). Gaps it fixes: the plugin's `focusNode()` passes `pan: node.position()` instead of `center: { eles }`, so it never centres; a 2D click never recentres; 2D node dragging has no non-drag alternative. Phase 0 (3D drop re-aim) ships in PR #9229 on top of #9227. Standards: W3C WAI Understanding SC 2.5.7 / 2.5.8 / 2.3.3, Shneiderman's mantra, focus+context, Cytoscape.js `center`, 3d-force-graph `cameraPosition`. ~2–2.5 dev-days remaining. See [`237-focal-point-graph-navigation-proposal.md`](./237-focal-point-graph-navigation-proposal.md). Related: [236](./236-profile-living-knowledge-graph-proposal.md) · [231](./231-content-graph-continuous-experience-proposal.md) · [034](./034-nvoos-content-graph-visual-experience-enhancement.md).

### 🆕 Proposed (2027-01-01)
- **Profile Living Knowledge Graph — an interactive, self-updating map of NV oOS on the GitHub profile (236)** — **Status:** ✅ Shipped (2027-01-01) — implemented in [`examples/nvoos-profile-graph/`](../../../examples/nvoos-profile-graph/) (MIT) and live at **<https://nvdigitalsolutions.github.io/nvdigitalsolutions/>**: one read-only generator → `graph.json` → (A) the date-versioned README constellation SVG + OG card, (B) a Vite 6 + TypeScript + **Cytoscape.js** 3.35 explorer with `@nvdigitalsolutions/nvoos-graph-theme` 1.1.0 (8 views including addons & examples, colour-by basis, search, detail drawer with exact-sha links, six-degrees path finder, full-history time machine, tour, lens, minimap, table view, "since you last visited", JSON/CSV/GraphML/OKF exports, production CSP, deep links), (C) the profile-repo workflow (daily 06:00 UTC + manual + `nvoos-release` dispatch; blobless full-history clone + non-cone sparse facts checkout, `npm ci`, `npm test`, build → render → prune → explorer build → README fenced block → commit → deploy Pages), plus the `PROFILE_GRAPH_TOKEN` dispatch step in the NV oOS release workflow and 55 `node:test` cases. Verified live 2027-01-01 (`mcp-ai-wpoos@a23c9ad`): 583 nodes / 845 edges (1,632 tools, 103 skills, 223 proposals, 58 toolkits, 37 addons, 20 examples, 30 packages, 19 providers, 5 WP.org listings, 2,527 docs), 566/583 nodes dated by full-history birth dates, 0 console errors. Design: the GitHub profile README cannot host the *interactive* graph (README strips `<script>`/`<style>`/`<iframe>`; Mermaid renders with click/tooltips disabled; images go through Camo and cache), so a three-layer design puts the interactivity one click away on **GitHub Pages from the profile repo** and keeps a **static animated SVG constellation** + live counts in the README. One generator → one `graph.json` → (A) date-versioned README SVG (Camo-safe), (B) a Vite + **Cytoscape.js** explorer (search, type/basis chips, focus, detail drawer with exact-sha deep links, time machine, six-degrees path-finder, reduced-motion tour, "since you last visited", table fallback, OKF/JSON/CSV/GraphML exports), (C) a daily GitHub Action (blobless clone + sparse checkout + ~10 REST calls + 30 npm + 5 WP.org calls — no API call from the visitor's browser; 60 req/hr unauthenticated limit). Measured inventory: 103 skills, 223 numbered proposals (607 files), 30 packages, 58 Pro toolkits, 19 providers, 2,527 docs, 37 addons, 20 examples, 37 repo nodes. Packages surveyed 2027-01-01: **Cytoscape.js** 3.35.1 (25.8 M weekly, MIT, 11.4k★) with the repo's own `@nvdigitalsolutions/nvoos-graph-theme` 1.1.0; **Sigma.js** 4.1.4 + graphology as the >2k-node escape hatch. ~8.5–11 dev-days (core Phases 0–4 ≈ 5.5–7 d). See [`236-profile-living-knowledge-graph-proposal.md`](./236-profile-living-knowledge-graph-proposal.md) + [`236-profile-living-knowledge-graph-research.md`](./236-profile-living-knowledge-graph-research.md). Related: [231](./231-content-graph-continuous-experience-proposal.md) · [034](./034-nvoos-content-graph-visual-experience-enhancement.md) · [065](./065-content-graph-npm-packages-proposal.md) · [234](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md).

### 🆕 Proposed (2026-12-28)
- **Agent Inbox — disposable email inbox toolkit (235)** — **Status:** 📋 Proposed (2026-12-28) — NV oOS agents can send email but cannot receive it; every sign-up / invitation / email-verification flow stops at the confirmation email. Adds a Pro toolkit (`addons/pro/includes/tools/agent-inbox/`) with six tools — `agent_inbox_create`, `agent_inbox_check`, `agent_inbox_wait`, `agent_inbox_verify`, `agent_inbox_list`, `agent_inbox_delete` — over a provider interface (mail.tm primary, 1secmail fallback, no API keys; WordPress HTTP API only), a per-user inbox registry with TTL cleanup, and an off-by-default settings toggle. `agent_inbox_verify` visits the confirmation link through the URL Guard (https-only, private/loopback blocked, redirect re-validation) — the link is hostile input. ~4–5 dev-days. Promoted from Proposal 234 D-8a. See [`235-agent-inbox-disposable-email-toolkit-proposal.md`](./235-agent-inbox-disposable-email-toolkit-proposal.md). Related: [234](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md) · [222](./222-hermes-mcp-first-orchestration-and-skills-proposal.md) · [016](./016-security-architecture-hardening-code-review-2026-08.md).

### 🆕 Proposed (2026-12-27)
- **Open-GSD ecosystem & industry-standards adoption (234)** — **Status:** ⚙️ Partially adopted (2026-12-28) — standards hygiene shipped (`AGENTS.md` 81 lines / 7.7 KB under Codex's 32 KiB cap, `CLAUDE.md` 30.8 KB, nested `AGENTS.md` ×4, root validator, description payload 43,982 B / 2,018 B headroom); gsd-core **not adopted** in this repo (onboarding moved to the `agent-workspace-setup` skill for new repos); agent-inbox → Proposal 235; gsd-graph pilot scoped to `docs/project/`. Research of the **15-repo `open-gsd` org** (gsd-core v1.26.0 · 12.6k★, gsd-path v1.7.1, gsd-pi v1.23.0 · 1.4k★, gsd-browser, gsd-graph, gsd-atlas alpha, gsd-spec-build-loop, gsd-test-runner, gsd-cloud-daemon, gsd-pi-config, gsd-pi-presets, gsd-cursor, marketplace-gsd-dev, agent-inbox, docs) plus industry standards (AGENTS.md / Agentic AI Foundation, agentskills.io `SKILL.md` spec, MCP security best practices 2025-11-25, OWASP Top 10 for Agentic Applications 2026 ASI01–ASI10, GitHub Spec Kit SDD). Finding: the repo **names gsd-core as upstream but installs nothing** — no `.planning/`, no `@opengsd/*`, no guard hooks; runs the March-2026 GSD × BMAD hand-rolled setup. Also measured: `AGENTS.md` 347 lines/34 KB vs <150 best practice, `CLAUDE.md` 1,124 lines/268 KB, 102 skills (AGENTS.md says 100), description payload 45,922/46,000 B (78 B headroom), validator lives in `examples/nvoos-service-exchange`. Verdicts: **Adopt/pilot** gsd-core (`.planning/`, onboard, guard hooks, one phase through spec→verify); adopt AGENTS.md slimming + nested files, root skill validator, MCP/OWASP crosswalk, project constitution; **pilot** gsd-browser (forge review), gsd-graph (proposals graph), gsd-spec-build-loop (issue→PR verdict), agent-inbox (dev-only); **defer** gsd-path/gsd-pi/gsd-atlas/gsd-test-runner; **skip** cloud-daemon/cursor/marketplace/docs. 6–8 dev-days over ~3 weeks, no plugin runtime changes. See [`234-open-gsd-ecosystem-and-standards-adoption-proposal.md`](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md) + [`234-…-implementation-plan.md`](./234-open-gsd-ecosystem-and-standards-adoption-implementation-plan.md). Related: [GSD-BMAD-METHODOLOGY-PROPOSAL](./GSD-BMAD-METHODOLOGY-PROPOSAL.md) · [056](./056-ecc-inspired-harness-enhancements.md) · [222](./222-hermes-mcp-first-orchestration-and-skills-proposal.md) · [228](./228-forge-vision-uxui-motion-pipeline-proposal.md).

### 🆕 Proposed (2026-12-24)
- **Content Graph "continuous lens" experience — ambient stage, view presets, cluster LoD, tour, basis chips (231)** — **Status:** 📋 Proposed (2026-12-24) — the explorer's visual experience system (034) shipped themes/icons/legend/minimap but not the ambient, presentational axis that the continuous-UI reference (`code.chuanqisun.com/continuous-ui/`) demonstrates. Adds six additive, opt-in capabilities inside the plugin: (1) **Lens/Present mode** — hide admin chrome, full-bleed canvas with a floating pill; (2) **depth-field focus** — ego-neighborhood foreground, rest a faint starfield (spatial foreground/midground/background rule); (3) **view presets** — `{layout, color_by, edge_style, legend, theme}` bundles switched in one action, personal views in user meta; (4) **cluster level-of-detail** — collapse communities (`community_id`, currently unused) by zoom band; (5) **auto-pilot tour** — reduced-motion-gated focus walk over top-degree nodes; (6) **sort/encoding basis chips** — type/community/degree/recency re-basing layout+color. Ground in 2025–2026 graph-UX, spatial-UI and WCAG 2.2 (SC 2.5.7 dragging-movements parity, 1.4.1/1.4.11/2.3.3). **Two tracks:** (A) plugin-side enhancements ship in `nvoos-content-graph` 1.1.0 (waves 1–5, SPA follows via vendored sync); (B) an optional later continuous-UI-style stage is a **Velocity static forge site** (`examples/nvoos-astro-forge/templates/graph-showcase/`) consuming the same read REST through the two Proposal 065 npm packages — a showcase, not a replacement for the plugin admin (waves 6–8, gated). ~7–11 dev-days Track A + ~5–8 dev-days Track B. See [`231-content-graph-continuous-experience-proposal.md`](./231-content-graph-continuous-experience-proposal.md) + [`../plans/231-content-graph-continuous-experience-implementation-plan.md`](../plans/231-content-graph-continuous-experience-implementation-plan.md). Related: [034](./034-nvoos-content-graph-visual-experience-enhancement.md) · [065](./065-content-graph-npm-packages-proposal.md).
- **Forge visual-review pipeline — UX/UI + motion fidelity (228)** — **Status:** ✅ Shipped core (2026-12-23) — the NUGL deploy (226) passed every deterministic gate while looking nothing like `nugl.com`: cover missing its image/band (headline overflows), wire has text-only cards (no media), the design's shop/store/newsletter bands are absent, and motion is not reviewed at all. 118's vision layer is one dropped-artifact compare at one viewport with one free-form fidelity number — it cannot see per-band "is this section here / does it have an image / does it move". Proposal adds a **four-stage `forge review`**: deterministic capture (Playwright element crops, per-band, 2 viewports, rest/mid-scroll/hover frames) → **structural checks** (band coverage from `design.outline` or a new `review.bands[]`, media presence, heading hierarchy, accent-as-field — **no model**) → **rubric-guided VLM scoring** (8 criteria × 3 discrete levels, per band × viewport; named defects) → **report** (`review.json` + `review.md`, baseline regression, `--strict --min-score`). **Motion is first-class**: pairs source/built frames against the `lib/animations.ts` inventory (`present`, `delta`, WCAG `prefers-reduced-motion`). NUGL is the acceptance fixture: the review must fail loudly on the current build. See [`228-forge-vision-uxui-motion-pipeline-proposal.md`](./228-forge-vision-uxui-motion-pipeline-proposal.md) + [`228-forge-vision-uxui-motion-pipeline-implementation-plan.md`](./228-forge-vision-uxui-motion-pipeline-implementation-plan.md). **Shipped (2026-12-23):** `lib/review.ts` (report contract + score/defect/regression helpers), `lib/review-bands.ts` (expected bands from `review.bands[]` or `design.outline`; structural findings; client-rendered feed-island exemption), `lib/review-motion.ts` (frame-delta + fact pairing, WCAG reduced-motion), `lib/review-capture.ts` + `screenshot.ts` clip/motion-frame, `lib/review-run.ts` orchestration, `lib/vision.ts` rubric prompt + `visionRubric` (8 criteria × levels 0-3), `forge review` CLI (`--viewports/--motion/--baseline/--strict/--min-score/--no-capture`), `sites/nugl.json` review block + manifest emission; 20 new tests (3045 pass), `tsc` clean. On the live NUGL HTML the structural check names the design's missing `shop`/`store`/`newsletter` bands, and the island bands (cover/wire) are deferred to the rendered capture. Related: [118](./118-forge-vision-verification-proposal.md) · [114](./114-forge-design-rebuild-proposal.md) · [121](./121-forge-scroll-behavior-proposal.md) · [226](./226-nugl-design-conversion-implementation-plan.md).
- **NUGL parity close-out — `/latest`, count line, section paging, legal/search (227)** — **Status:** ✅ Shipped (2026-12-22) — the remaining parity gaps between the `nugl.com` SPA and the forged `staging.nugl.com` build: the design's archive index **`/latest`** (`<h1>All original stories.</h1>`, paged `/latest/page/N/`, 12/page, self-canonical; `/posts/` one-hop 301; profile opt-in `routes.latest: true`, sitemap lists `/latest/`), the design's **`page-toolbar` count line** (`537 stories · page 1 of 45` — `PageToolbar` rewritten from chip-nav to a `<p>` status line, wired on `/latest`, `/section/*`, `/category/*`), **`/section/<slug>/page/N/`** paging, **`LegalPage`** via a legal-slug selector in `PageDetail` (`terms-of-use`, `privacy-policy`, …), and the search page on `PageHeader`. Verified on NUGL: `astro check` 0 errors, build exit 0 (730 pages), `verify --feeds --minimal` → 13/16 applicable, 3 skipped, `page structure` 0 defects. **Known source limits:** the design's section counts (149) exceed our category-mapped counts (27/109) — a content-modelling difference; staging's `terms-of-use` body is `<p></p>`; contributors stay empty (author enum blocked). See [`227-nugl-parity-closeout-implementation-plan.md`](./227-nugl-parity-closeout-implementation-plan.md). Related: [226](./226-nugl-design-conversion-implementation-plan.md) · [223](./223-forge-live-wire-third-party-feed-proposal.md).
- **NUGL design conversion — the last Phase 7 miles (226)** — **Status:** ✅ Deployed (2026-12-23) — companion to 223 §8b. The `nugl.com` design over `staging.nugl.com` content is built, flat-routed, sectioned, fed and **deployed to the same Cloudways app** (run `51183629664`). `deploy.publicOrigin` = `https://nodejs-1695560-6832307.cloudwaysnodeapps.com` (the staging app host, matching the old build; the `https://nugl.com` cutover is a one-line profile flip + re-dispatch). Post-deploy smoke: `/` designed home (`#wire` + archive), flat posts, `/latest/`, `/section/grow/`, `/api/feed/wire` 200, `x-nvoos-gate` absent (`gate.generated.json` mode `off`), 45 `/latest/` sitemap entries, `/redirects.json` = the single `/posts/` → `/latest/` 301. Rollback anchor = `site/nugl` `256464e2…` (old gated build); the mirror moved to `7af10708…`. **Deploy fix (226.1):** Astro's build-time remote-image transform has no timeout/retry and one `fetch failed` aborted the 2,074-image build → `configureFetchRetry()` (`lib/fetch-proxy.ts`, GET/HEAD, 4 bounded jittered retries, wired in `content.config.ts`), +4 tests (3025 pass). **Open:** `/posts/` 404s on the managed runtime (redirects.json is static-host only); `content.source` still live WP. See [`226-nugl-design-conversion-implementation-plan.md`](./226-nugl-design-conversion-implementation-plan.md). Related: [223](./223-forge-live-wire-third-party-feed-proposal.md) · [114](./114-forge-design-rebuild-proposal.md) · [165](./165-forge-maintenance-mode-parity-eca-runbook.md).
- **Forge Source Adapters — usable beyond WordPress (224)** — **Status:** 📋 Proposed (2026-12-22) — asks whether the forge can leave WordPress. Today `WpCollection.source` is a three-value string (`wp | payload | local`) with the branches hard-coded inside `lib/wp-loader.ts`; the proposal promotes it to a `ForgeSourceAdapter` registry (`lib/source-adapters.ts`) that moves the `wp` and `payload` loaders behind the interface, adds a declarative `createGenericRestAdapter` (envelope + field map + bearer auth), and makes the WordPress-only surfaces (gate, forms, manage) return an explicit `not-applicable` rather than crash. Recommendation: do it later as a small **behaviour-preserving** seam — NUGL is not a driver for it. See [`224-forge-source-adapters-proposal.md`](./224-forge-source-adapters-proposal.md). Related: [096](./096-astro-forge-wp-generator-mcp-proposal.md) · [223](./223-forge-live-wire-third-party-feed-proposal.md).
- **Forge Live Wire — a runtime third-party feed on a managed site (223)** — **Status:** 📋 Proposed (2026-12-22) — the forge's content-layer model is build-time only; a site whose news wire is a live third-party feed (NUGL: `nugl.ai/api/news`, 112 items, 300 s TTL, proxied by `nugl.com/api/v1/wire`) has no read path. Adds an optional `feeds[]` profile block and a generated `/api/<name>` runtime route on the **managed** tier (allowlist-only fetch, TTL cache, hard timeout + size cap, field projection, fail-soft stale fallback, RFC 5861 `stale-while-revalidate`/`stale-if-error`), an SSR render seam (`/news`) + a client island, a build-time snapshot as the zero-state (never a collection), a `verify --feeds` gate and a read-only `feed_get` MCP tool. Static profiles with `feeds` fail closed at scaffold. The wire stays outside the sitemap/`llms.txt`/search and the CSP `connect-src 'self'`. See [`223-...-proposal.md`](./223-forge-live-wire-third-party-feed-proposal.md) + [`223-...-implementation-plan.md`](./223-forge-live-wire-third-party-feed-implementation-plan.md) + [`223-...-research.md`](./223-forge-live-wire-third-party-feed-research.md). Related: [135](./135-forge-managed-tier-domain-topology-proposal.md) · [096](./096-astro-forge-wp-generator-mcp-proposal.md) · [139](./139-forge-media-localization-proposal.md) · [172](./172-forge-brand-composition-system-proposal.md). **Phase 7 (§8b):** the deployed staging forge at `nodejs-1695560-6832307.cloudwaysnodeapps.com` (`runtime: managed`, gated `coming-soon`, `/api/feed/wire` 404) is **converted** into the new `nugl.com` design build — gate off → 098 design pass → `sites/nugl.json` (posts + pages + `feeds: [ wire ]`) → scaffold/build → redirects → verify → deploy. **Build unblocked (2026-12-22):** a gated upload answered `200 text/html` and aborted `inferSize`; `templates/blog/src/lib/image-host-probe.ts` (build-time content-type probe, `NVOOS_FORGE_IMAGE_PROBE=off` escape hatch) + the localizer's `isImageContentType` guard degrade a non-image response to the plain fallback, the fixture gained `WP_FIXTURE_GATE_UPLOADS=holding`, and `forge e2e — gated uploads build` asserts the build exits 0. The NUGL build now completes against the gated source (537 posts / 36 pages, 1980 images optimized); redirects / verify / deploy remain.

  **Sections + image robustness (2026-12-22):** `/section/<topic>` landings shipped (§8b.10) — `SiteProfile.sections` (`{ slug, category, title?, description? }`), `extractCategorySlugs` reading `_embedded['wp:term']` (with the `_fields`+`_links` gotcha fixed in `WpClient.fetchAll`), `templates/blog/src/pages/section/[section].astro` + its markdown route, sitemap/llms entries, fixture + e2e assertions, and `sites/nugl.json` declaring the five sections. NUGL window build: five landings emitted with their post lists (business 27, culture 74, wellness 79, grow 45, recipes 19). `SmartImage` no longer uses `inferSize` — the probe now reads the image head under a timeout and returns dimensions (`parseImageDimensions`), so `<Image width height>` replaces the unbounded remote-dimension fetch that killed a 536-post build.

### 🆕 Proposed (2026-12-21)
- **Hermes Host — MCP-First Orchestration, Skills & BMAD/MAD Context (222)** — **Status:** 📋 Proposed (2026-12-21) — makes the Hermes Cloudways host MCP-first: **remove Composio** from the host (disabled `composio` MCP server, `~/.hermes/scripts/composio-bridge/`, archived `composio-cli` skill, `.usage.json` refs — repo Composio Connect addon untouched), add a `hermes-mcp-orchestration` skill (server routing table for `cloudways` + `nv-oos-*` operator MCPs + `mcp/wordpress-*`; discovery→call; allowlist fail-closed; read-first, confirm-before-write; progressive-disclosure `reference/servers.md`), and a `hermes-bmad-context` skill + sync of `.bmad/` agents/teams + `.context/` files to the host via `bin/sync-skills-to-hermes.js`. Grounded in MCP client + agent-skills best practices. 2–3 dev-days, no WordPress-core changes. Decisions D-1..D-4. See [`222-...-proposal.md`](./222-hermes-mcp-first-orchestration-and-skills-proposal.md) + [`222-...-implementation-plan.md`](./222-hermes-mcp-first-orchestration-and-skills-implementation-plan.md). Related: [218](./218-hermes-cloudways-deployment-and-app-platform-proposal.md) · [024](./024-hermes-agent-fleet-operator-implementation-plan.md) · [219](./219-hermes-webui-enhancement-proposal.md).
- **Python Worker Sidecar for Heavy Lifting (221)** — **Status:** 🟢 Implemented (Phases 0–4, 2026-12-21) — a containerised Python sidecar (`addons/media-worker-py`) behind the existing Node media-worker forwarder, strictly additive and capability-driven. All five Tier-1 gaps are live: **2D geometry** (shapely), **CRS/EPSG** (pyproj), **barcode decode** (zxing-cpp), **audio analysis** (librosa + soundfile), **audio metadata** (mutagen). Phase 0 finding: symbolic integral/solve is **no longer a gap** — `routes/math.js` 3.7.0 implements both (`/solve` mathjs, `/integral` nerdamer, derivative-verified). No torch in the default image; the **opt-in transcription extra** (`faster-whisper`, CPU int8 — `POST /api/py/transcribe`) shipped in Phase 4. Topology: plugin → Node worker (`MEDIA_WORKER_PY_URL`, same `503`/`502` envelope as the `CRAWL4AI_FULL_URL` proxy) → Python worker on a private port; the plugin never talks to Python directly. Ownership matrix + CI route-family drift gate prevent a second source of truth. Licensed **Proprietary** per the Proposal 174 tier table. **Verified:** Python 35/35, Node 414/414, E2E all four families 200. Image measured 964 MB (librosa stack). Decisions D-1…D-12, open questions OQ-1…OQ-6. See [`221-python-worker-heavy-lifting-proposal.md`](./221-python-worker-heavy-lifting-proposal.md). Related: [174](./174-polyglot-boundary-and-cross-language-sdk-proposal.md) · [079](./079-fnb-ingest-media-worker-offload-proposal.md) · [218](./218-hermes-cloudways-deployment-and-app-platform-proposal.md) · [031](./031-media-worker-crawl4ai-integration-plan.md).
- **Hermes WebUI Enhancement — Extension Bundle & Bells-and-Whistles (219)** — **Status:** 🚧 In progress (2026-12-21) — turns the now-wired Hermes WebUI extension surfaces into a curated, maintainable set. Research: host WebUI **0.52.106** already ships most "bells and whistles" in core; the vetted gallery (`hermes-webui/hermes-webui-extensions` registry, 28 entries, generated 2026-11-23) adds the rest via hash-verified one-click installs (`sha256` + `artifact_size`), with `typography` (≥0.52.184) and `project-folders` (≥0.52.515) **blocked** on this version. Adopts industry supply-chain standards (hash-pinned installs, least-privilege `extension.json` permissions, capability-based feature detection, fail-closed `token-v1` sidecars, upgrade-together pinning). **New NV oOS bundle:** `extensions/nv-oos-webui-ops/` — manifest-bundle rail panel + overlay (agent/WebUI health, MCP server/tool counts, active profile/model, draft-a-tool-prompt) + the `nv-oos` skin via `window.registerHermesSkin`; read-only same-origin fetches, `settings_schema`, no sidecar. Phases: 0 snapshot → 1 build bundle → 2 deploy → 3 gallery no-sidecar wave → 4 sidecar wave (optional) → 5 WebUI upgrade (optional). See [`219-hermes-webui-enhancement-proposal.md`](./219-hermes-webui-enhancement-proposal.md) + [`219-hermes-webui-enhancement-implementation-plan.md`](./219-hermes-webui-enhancement-implementation-plan.md) + [`219-hermes-webui-enhancement-research.md`](./219-hermes-webui-enhancement-research.md). Related: [218](./218-hermes-cloudways-deployment-and-app-platform-proposal.md) · [024](./024-hermes-agent-fleet-operator-implementation-plan.md).
- **Robotics Mathematics Pro Toolkit — Deterministic Math & Control Verification Engine (220)** — **Status:** 📋 Proposed (2026-12-21) — a Pro toolkit that turns the maths behind robotics into deterministic, testable, callable operations across five families: **Geometry & Rotations** (rotation/transform), **Kinematics** (forward/inverse kinematics, Jacobian, workspace), **Sensing** (triangulation, LiDAR→points, sensor fusion, Kalman filter), **Planning & Trajectories** (Dijkstra/A*/RRT path planning, reactive obstacle avoidance, trapezoidal/cubic/min-jerk quintic trajectories), and **Control & Learning Evaluation** (discrete PID with feedforward/anti-windup, step-response metrics, RL policy/reward evaluation) — plus a deterministic SVG render. 18 `robo_math_*` tools, one toggle `enable_robotics_math_toolkit`, REP 103 conventions (SI units, right-handed frames, quaternion `xyzw`), per-result `diagnostics` block (units/convention/tolerance/converged/residual), and explicit degenerate-input `WP_Error`s — deterministic numbers, LLM narration only. Advisory and off-robot (no actuation/bus writes). Complements Proposal 210 (which teaches/records the controls curriculum) without duplicating the existing general-purpose Math toolkit. 13–20 dev-days across Phases 0–4 (oracle-fixture gated). See [`220-robotics-mathematics-pro-toolkit-proposal.md`](./220-robotics-mathematics-pro-toolkit-proposal.md) + [`220-robotics-mathematics-pro-toolkit-research.md`](./220-robotics-mathematics-pro-toolkit-research.md) + [`220-robotics-mathematics-pro-toolkit-implementation-plan.md`](./220-robotics-mathematics-pro-toolkit-implementation-plan.md). Related: [210](./210-robotics-training-pro-toolkit-proposal.md) · [176](./176-classical-ml-engine-gap-analysis-proposal.md).
- **Hermes on Cloudways — Deployment, Hardening & App-Platform (218)** — **Status:** ✅ Implemented (Phases 1–3, 2026-12-21; PR #9087) — the hosting/app-build side of the Hermes integration that Proposal 024 left open. Live host facts: bare-metal Debian 13, `/opt/hermes` + `/opt/hermes-webui`, gateway :10610 / WebUI :9610 behind Cloudways Caddy (no Cloudflare Access), platform supervisor (`entrypoint.sh`), no logrotate/cron (on-demand rotation), no tailnet (pre-staged).**Delivered:** log rotation, version lock, secrets perms, backup/rollback proven; runbook + verification matrix; WebUI extension scaffold (`deploy/hermes/app-scaffold/`); MCP operator loop fixed (`tools/list`/`tools/call` + allowlist); cron venv-path fix. **Only open DoD item:** tailnet/firewall hardening (owner `tailscale up` key / Cloudways firewall). See [`218-…-proposal.md`](./218-hermes-cloudways-deployment-and-app-platform-proposal.md) + [`218-…-implementation-plan.md`](./218-hermes-cloudways-deployment-and-app-platform-implementation-plan.md) + `docs/operations/fleet/hermes-cloudways-deployment.md`. Related: [024](./024-hermes-agent-fleet-operator-implementation-plan.md) · [206](./206-mcp-gateway-tailscale-aperture-integration-proposal.md) · [207](./207-tailscale-remote-agent-access-proposal.md).
- **Unsloth as a Stage-2 Provider in NV oOS Cognition (217)** — **Status:** 📋 Proposed (2026-12-21) — adds a fifth local Stage-2 provider (`unsloth`) to the dictation companion app (`examples/nvoos-dictate`), reusing the shared `local_openai` OpenAI-compatible transport as a thin wrapper (LM Studio/Ollama pattern). Targets Unsloth Desktop/Studio/`unsloth run` (`http://localhost:8888/v1`, both root and `/v1` accepted), so a user can polish with `unsloth/Qwen4-35B-A3B-GGUF` (MoE, ~3B active; `:UD-Q4_K_XL` quant). Key differences from LM Studio/Ollama: **auth required** (`Authorization: Bearer sk-unsloth-…` on every request incl. `/v1/models`; OS-keychain `KEY_UNSLOTH_TOKEN`), **`enable_tools: false` on every request** (Unsloth's server-side Python/terminal/web-search runs on the host), **`enable_thinking: false`** by default for the ~1.5 s polish budget, free-text model ids with `/` and `:` preserved (`unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`). Security posture mirrors Proposal 213 (auth, egress invariant, error mapping) adapted to the app; no bundled Unsloth code (HTTP only; Apache-2.0/AGPLv3 split). ~3–5 dev-days across Phases 0–3 (Phase 4 optional: VLM provider, thinking toggle). Decisions D-1…D-7. See [`217-dictate-unsloth-provider-proposal.md`](./217-dictate-unsloth-provider-proposal.md) + [`217-dictate-unsloth-provider-implementation-plan.md`](./217-dictate-unsloth-provider-implementation-plan.md). Related: [213](./213-unsloth-local-provider-proposal.md) · [215](./215-mcp-gateway-resilience-vault-proposal.md).

### 🆕 Proposed (2026-12-20)
- **Learning-Repo Patterns → ECA / Shopify / Astro Forge + Bridge (216)** — **Status:** 📋 Proposed (2026-12-20) — evaluates three personal learning repos (`SelvanaNassar/Shoply`, a React/Vite/Tailwind e-commerce SPA; `SelvanaNassar/misk-menu`, a React QR restaurant menu; `SelvanaNassar/Learnify-react`, a React Router course platform) as **pattern donors, not delivery options**. Recommendation: keep the three-option stack (Astro CMS / WP|Laravel / Astro Frontend); these repos are not a fourth option (no contract, auth, CMS, SSR/cache, tests). Harvest the transferable patterns instead: misk-menu's structured dish record + accessible detail modal + explicit "no data" fallback + semantic token set map onto the ECA record (`nvoos-eca/v1`, 163) and the Forge band/token-bridge work (136/137, 097); Shoply's derived cart math + loading/empty/error/retry hooks + pagination/sort/facets map onto the commerce storefront + checkout handoff (106/108/110); Learnify contributes a deferred **layout-route guard** pattern for a future ECA portal — with the caveat that its `localStorage` simulated auth is a UI gate only, never an access boundary. Reference-only (no licence file → no code copy). Decisions: R1 do-not-adopt, R2 reference-only (+ simulated-auth anti-pattern). See [`216-learning-repo-patterns-eca-shopify-astro-forge-bridge-proposal.md`](./216-learning-repo-patterns-eca-shopify-astro-forge-bridge-proposal.md) + [`216-learning-repo-patterns-research.md`](./216-learning-repo-patterns-research.md) + [`216-learning-repo-patterns-implementation-plan.md`](./216-learning-repo-patterns-implementation-plan.md).

### 🆕 Proposed (2026-12-19)
- **Docs Hub Design System Integration & Branding Enhancement (214)** — **Status:** 📋 Proposed (2026-12-19) — integrates the standalone Docs Hub (`addons/docs-hub`, 0.16.0) with the NV oOS Design System addon (`addons/nvoos-design-system`, 1.0.1) and a site's brand assets: (1) full `--dh-*` → `--nds-*` token bridge (was ~11 mappings, target complete semantic coverage) with cascade layers (`@layer`) and `@property`; (2) brand resolution chain (`NV_oOS_Docs_Hub_Brand` + `nvoos_docs_hub_brand` filter) reading the Design System **Brand Kit** (`nvoos_nds_brand`: logo light/dark, name, tagline, favicon, OG image) and falling back to docs-hub settings (`org_logo_url`, `site_title`, `og_image_default`); (3) branded header logo + wordmark (top-left, light/dark swap, alt semantics, accent override), branded footer, favicon/OG wiring on route pages; (4) WCAG 2.2 AA contrast audit for brand/accent pairs, 24×24 target size, focus visibility; (5) settings preview, docs, tests. 8–13 dev-days across Phases 0–4; 7 decisions requested (D1–D7). See [`214-docs-hub-design-system-branding-enhancement-proposal.md`](./214-docs-hub-design-system-branding-enhancement-proposal.md). Predecessors: [047](./047-nvoos-design-system-addon-proposal.md) · [058](./058-nvoos-design-system-dtcg-token-import-proposal.md) · [169](./169-nvoos-design-system-wporg-brand-ops-proposal.md) · [212](./212-docs-hub-knowledge-base-parity-gap-analysis.md).

### 🆕 Proposed (2026-12-18)
- **NV oOS Docs Hub — Knowledge-Base Parity Gap Analysis & Roadmap (212)** — **Status:** 📋 Proposed (2026-12-18) — comprehensive gap analysis against Mintlify's Knowledge base use case and 2026 industry standards (llms.txt v2.1, Docs MCP server + discovery, Markdown alternates, schema.org TechArticle JSON-LD, GEO, WCAG 2.2 AA, verification/ownership, feedback + analytics, privacy-first), plus a **UI/UX app-shell pass** (shortcode/block locked to the viewport — fixed header, pane-only scroll — with the NDS design-system token bridge) and a **WordPress.org 18-guideline compliance gate on every phase** (Plugin Check Docker run, readme disclosures, guideline matrix). Grounded in `addons/docs-hub` v0.5.3; 49-row capability parity matrix, detailed findings G1–G24, target architecture (frontmatter schema v2, route mode + server-rendered HTML, agent surface, search 2.0, analytics/feedback tables, AI assistant, editor, §6.10 UI shell), 8-phase roadmap (MVP parity Phases 0–4: 31–45 dev-days; AI + authoring Phases 5–6: +19–30; stretch Phase 7: +12–18; total 62–93), 12 decisions requested (D1–D12), quick wins, risks, KPIs, validation plan and sources. **Research companion:** standards + sources with implementation implications ([`212-docs-hub-knowledge-base-parity-research.md`](./212-docs-hub-knowledge-base-parity-research.md)). **Implementation plan:** 7-step execution loop (plan → red test → build → verify → WordPress.org gate → review → ship), shared contracts, Phases 0–6 task IDs (P0-01…P6-11) + Phase 7 stretch menu (P7-A…H), per-phase WordPress.org 18-guideline gate, test/CI/release gates, rollout 0.6.0→0.12.0, risks, timeline ([`212-docs-hub-knowledge-base-parity-implementation-plan.md`](./212-docs-hub-knowledge-base-parity-implementation-plan.md)). Proposal: [`212-docs-hub-knowledge-base-parity-gap-analysis.md`](./212-docs-hub-knowledge-base-parity-gap-analysis.md)
- **Unsloth Local AI Provider (213)** — **Status:** ✅ Implemented (2026-12-18, PR #9037, shipped v1.2.38) — adds Unsloth as the 19th chat provider (`unsloth`, label `Unsloth (Local)`): a local, runtime-discovered OpenAI-compatible server (Unsloth Desktop / Studio / `unsloth run`, default `http://localhost:8888/v1`; root and `/v1` forms accepted). Required API key (`sk-unsloth-…`, stored encrypted, never echoed — AJAX exposes `has_key` only), `enable_tools: false` always (no server-side tool execution; only `wp_mcp_ai_unsloth_enable_server_tools` can override), SSE streaming, thinking mode (`auto`/`on`/`off`), vision, `GET /v1/models`. Settings `enable_unsloth`, `unsloth_endpoint_url`, `unsloth_model`, `unsloth_api_key`, `unsloth_thinking_mode`; embedded addon third backend (Unsloth → server-side llama.cpp → WebLLM); Pro inference-backend selector + status card; `lib/core` `UnslothClient` + `OpenAiCompatibleClient::applyProviderPayloadOptions()`; Laravel/Craft/WordPress `SettingsStore` maps + `providers__unsloth` catalogue section; docs `docs/features/ai-providers/unsloth/`. See [`213-unsloth-local-provider-proposal.md`](./213-unsloth-local-provider-proposal.md) and [`213-unsloth-local-provider-implementation-plan.md`](./213-unsloth-local-provider-implementation-plan.md).

### 🆕 Proposed (2026-12-16)
- **Flowhub Order Ahead Integration & Kaya Off-Site Delivery Compliance (211)** — **Status:** 📋 Proposed (2026-12-16) — proposal: adds an Order Ahead capability to the Pro Flowhub toolkit (OAuth2/Auth0 client credentials, proxy-aware transport, `POST /order-ahead/v0/create` + order status/postback/patch, Orders v1 customer read/write, idempotent outbox, hash-chained order event ledger, verify-then-pull postback REST receiver, new tools/WP-CLI/settings/tests) and a delivery-compliance module to the `kaya-theme` (persisted orders, guarded `received → verified → prepared → ready → dispatched → delivered → closed` state machine, PSRA driver roster + tokenised proof-of-delivery page, exit labels, receipt email, daily CLA PDF report to the Authority, 7-year retention with integrity checks, privacy-policy update). Confirms Flowhub MCP cannot submit orders; order creation requires the REST Order Ahead API with OAuth2/Auth0 credentials, a confirmed product identifier (UUID vs numeric), and a US-egress path (existing Webshare proxy; origin region to verify from each host). 33–40 dev-days across Phases 0–5 (see [`211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md`](./211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md), [`211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md`](./211-flowhub-order-ahead-and-kaya-delivery-compliance-research.md), [`211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md`](./211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md); companion docs: [CLA submission pack](./211-kaya-cla-offsite-delivery-submission-pack.md), [operations runbook](./211-kaya-orders-operations-runbook.md), [MCP discovery prep](./211-flowhub-mcp-discovery-prep.md))
- **Robotics Training Pro Toolkit — Team Academy + Robot Companion (210)** — **Status:** ✅ Implemented (2026-12-16) — proposal + research + implementation plan: a Pro toolkit for FRC/robotics team training and off-robot pit assistance. **Feature A (Team Academy)** models program, track, lesson, trainee (consent-gated, minimal PII), session, checkoff and code-review records, with 19 `robotics_*` tools for curriculum import (an 11-lesson controls seed aligned to the D-Bug 3316 syllabus), rubric/evidence checkoffs, deterministic progress/next-task logic, multi-timezone scheduling (Asia/Jerusalem ↔ Asia/Colombo), progress reports, quiz delegation to Quiz Management and certificates. **Feature B (Robot Companion)** is a first-class feature (`enable_robot_companion`) for the running robot, strictly off-robot and read-only: a local-model pit assistant (Ollama/LM Studio), OKF knowledge bundle, deterministic diagnostics over exported AdvantageScope/Driver Station/SysId data (`mcp_ai_rt_run` + 5 tools: import/list/summarize/compare/pit report), Cognition capture for offline dictation/OCR, and an MCP channel for coding agents. Never on the roboRIO, no NetworkTables writes, not used in-match. 17–27 dev-days (Team Academy 11–17, Robot Companion 6–10; 24 tools total) (see [`210-robotics-training-pro-toolkit-proposal.md`](./210-robotics-training-pro-toolkit-proposal.md), [`210-robotics-training-pro-toolkit-research.md`](./210-robotics-training-pro-toolkit-research.md), [`210-robotics-training-pro-toolkit-implementation-plan.md`](./210-robotics-training-pro-toolkit-implementation-plan.md))

### 🆕 Proposed (2026-12-14)
- **Durable ACP Session Persistence & Transcript Projection (209)** — **Status:** ✅ Implemented (2026-12-15; stacked on PR #9015) — proposal + research + implementation plan: fixes `-32002 Resource not found` when returning to a previous ACP conversation by making sessions durable on both hosts and projecting them into each host's existing conversation surfaces. WordPress uses the `{prefix}mcp_ai_acp_sessions` table (schema v2: `projection_state`/`projected_at`) as the source of truth and projects allowlisted rows into the JetEngine `ai_chat_transcripts` CCT (skips token-only principals and sites without CCT storage); Laravel adds `nvoos_acp_sessions` (`DatabaseAcpSessionStore`, with the cache store kept as a fallback when the table is absent or `oos.acp.store=cache`) and projects into `nvoos_transcripts`. Shared `lib/core` gains `AcpSessionProjectorInterface`, `AcpProjectionStateInterface`, the `ProjectingAcpSessionStore` decorator and `AcpSessionProjectorReconciler`. Projection is best-effort, idempotent, allowlist-only (no config/permission/token/MCP/system-prompt data) and reconciled via WordPress hourly cron + `wp mcp-ai acp reconcile [--force] [--dry-run]` and Laravel `nvoos:reconcile-acp-projections` (15 min) + `nvoos:prune-acp-sessions`; `session/delete` removes both row and projection. WordPress privacy export/erase covers ACP sessions. Validated with 83 core, 60 WordPress ACP, 888 Laravel adapter and 43 Laravel app tests (see [`209-acp-durable-session-persistence-proposal.md`](./209-acp-durable-session-persistence-proposal.md), [`209-acp-durable-session-persistence-research.md`](./209-acp-durable-session-persistence-research.md), [`209-acp-durable-session-persistence-implementation-plan.md`](./209-acp-durable-session-persistence-implementation-plan.md))
- **ACP Registry Agent & Dual-Host ACP Support (208)** — **Status:** ✅ Implemented (2026-12-14; Phases 1–4 shipped, Phase 5 local gates green — npm publish, ACP TCK, registry PR and manual editor smoke pending) — proposal + research + implementation plan: makes an NV oOS assistant reachable from any ACP client and the official `agentclientprotocol/registry` listing. The registry entry is a local stdio adapter (`@nvdigitalsolutions/nvoos-acp`, registry id `nv-oos`, `npx`, 16×16 monochrome icon, `agent`-type auth method so the validator's `initialize` check passes) — not the site. The adapter speaks ACP v1 on stdio and calls a private, versioned **bridge contract** on either host (`mcp-ai/v1/acp`, `mcp-ai/v1/acp/prompt`, `mcp-ai/v1/acp/permission` and Laravel `api/v1/acp/...`) with SSE-streamed `session/update` notifications and a `session/request_permission` round-trip. Protocol + session + chat bridge + approval broker move into `lib/core` (`Nvoos\Core\Application\Acp\*`), with a v1 wire seam for a future v2 preview. WordPress host repair is in scope and security-blocking: the current transport's `permission_callback` returns `true`, `authMethods` is a string list, `loadSession` has no replay, `acp_require_approval` is dead, and `prompt` is a single queued update. Laravel gains the same bridge under its authenticated tenant/scope middleware and stops the `enable_acp_server` setting being inert. Gates: `acp-tck` v1 (zero MANDATORY/CAPABILITY failures), `verify_agents.py --auth-check --agent nv-oos`, PHPUnit + `php artisan test`, adapter e2e against the Docker hosts. 19–30 dev-days across Phases 0–5 (WordPress-only path 16–25) (see [`208-acp-registry-agent-and-dual-host-proposal.md`](./208-acp-registry-agent-and-dual-host-proposal.md), [`208-acp-registry-agent-and-dual-host-research.md`](./208-acp-registry-agent-and-dual-host-research.md), [`208-acp-registry-agent-and-dual-host-implementation-plan.md`](./208-acp-registry-agent-and-dual-host-implementation-plan.md))
- **Tailscale Remote Agent Access (207)** — proposal + research: the recommended setup for running T3 Code as a remote agent host over Tailscale Serve. Adds a dedicated, tagged Linux host; deny-by-default grants (`group:nvoos-ops` → `tag:agent-host:443` only); a T3 managed policy that caps runtime mode and disables relay, cookie import, preview tunneling, and telemetry; per-device pairing and revocation; and a positive/negative verification matrix. Rejects Funnel, router port-forwards, `0.0.0.0` binds, shared pairing codes, and relay traffic unless explicitly approved. The workstation remains the zero-cost pilot; Tailscale Services and private-MCP co-hosting are deferred to gated phases. Adds a scoped tool plane: a dedicated assistant credential or a shipped External Operator credential (`addons/fleet-operator`, with audience binding, allowlist, read-only mode, rate limit, expiry, and audit attribution) consumed by Claude Code/Codex (not T3), with `tools/list` already filtered server-side by the plugin — the plugin stays the tool provider, never the agent host. Baseline 2.5–5 dev-days (see [`207-tailscale-remote-agent-access-proposal.md`](./207-tailscale-remote-agent-access-proposal.md), [`207-tailscale-remote-agent-access-research.md`](./207-tailscale-remote-agent-access-research.md))
- **MCP Gateway × Tailscale/Aperture (206)** — proposal + research + implementation plan: a two-plane architecture that keeps the public gateway unchanged and adds a private, identity-aware plane. The build-vs-adopt split is explicit: adopt Tailscale identity/transport, adopt Aperture only when per-user grants, credential custody, or LLM governance justify it, and build only the trusted-identity middleware, private-replica recipe, and policy templates. Rejects Funnel, token passthrough, and replacing the public OAuth/directory surface. Recommended now: Phases 0–1 (3–5 dev-days); Phase 3 is gated on a named private-site requirement (see [`206-mcp-gateway-tailscale-aperture-integration-proposal.md`](./206-mcp-gateway-tailscale-aperture-integration-proposal.md), [`206-mcp-gateway-tailscale-aperture-integration-research.md`](./206-mcp-gateway-tailscale-aperture-integration-research.md), [`206-mcp-gateway-tailscale-aperture-integration-implementation-plan.md`](./206-mcp-gateway-tailscale-aperture-integration-implementation-plan.md))
- **Runtime Trust & Evaluation Hardening (198)** — **Status:** ✅ Delivered — Epics 1–7 (Epic 8 parked at its gate). Proposal + research + implementation plan: an eight-workstream programme to make runtime decisions calibrated and auditable. WS1 replaces the global `0.85` cascade constant with per-model token-logprob confidence (JMIR: AUROC 0.71–0.87 vs 0.52–0.68 for self-report); WS2 adds dataset contracts and frozen eval evidence to the ML promotion path (Stream Contracts); WS3 adds evaluated PSI/KSWIN/Page-Hinkley drift detectors; WS4 adds degradation, model-baseline, and runtime reporting; WS5 adds taint-aware reads, read/write asymmetry, and quarantine for shared tools/peers (MCP confused-deputy + OWASP LLM01/LLM06); WS6 adds per-query hybrid-router weights and oracle regret (Query-Adaptive Hybrid Search); WS7 is an experimental semantic-ruler salience instrument; WS8 is conditional incident bundling/lifecycle grounding. Committed core WS1–WS6: 11–17 engineer-weeks. Flags default off; schema v3 additive; no new alert or deployment system (see [`198-runtime-trust-and-evaluation-hardening-proposal.md`](./198-runtime-trust-and-evaluation-hardening-proposal.md), [`198-runtime-trust-and-evaluation-hardening-research.md`](./198-runtime-trust-and-evaluation-hardening-research.md), [`198-runtime-trust-and-evaluation-hardening-implementation-plan.md`](./198-runtime-trust-and-evaluation-hardening-implementation-plan.md))
- **Media Studio as a WordPress.org plugin (196)** — proposal + research + implementation plan: publish `addons/media-studio` as a complete standalone listing (`nvoos-media-studio` 1.0.0) by replacing the hard NV oOS dependency with three filters and moving the free AI tier onto the WordPress 7.0 AI Client (`wp_ai_client_prompt()` → `with_file()` → `generate_image_result()`), leaving multi-output layer intelligence, the agent tool surface, batch, and the media-worker sidecar to NV oOS Complete. Records the Guideline 5/6 bright line (free artifact complete on its own; no licence machinery), the `Requires at least: 6.7` correction for `wp_generate_uuid4()`, the silent mask-validation skip and SVG 500 fixes, and the "Canvas"/Canva naming decision. Build estimate 6.5–10 days; the listing decision is gated on the Phase 4 Plugin Check report, not on the proposal (see [`196-standalone-media-studio-wporg-proposal.md`](./196-standalone-media-studio-wporg-proposal.md), [`196-standalone-media-studio-wporg-research.md`](./196-standalone-media-studio-wporg-research.md), [`196-standalone-media-studio-wporg-implementation-plan.md`](./196-standalone-media-studio-wporg-implementation-plan.md))

### ✅ Recently Completed (June–November 2026)
- **Cognition Hand-Gesture Input (153)** — proposal + research + implementation plan + **M1–M5 shipped 2026-11-21**: a new `gestures` feature in the Cognition desktop app (`examples/nvoos-dictate`) recognises 8 static poses + 5 motions on the existing camera and maps them to a closed 10-variant `ActionId` action set with **no** representation for delete/send/purchase. Geometry-first classifier in pure Rust (no weights); only the three `ort`-touching modules are feature-gated, so the classification/stabilisation/routing safety contract stays CI-covered on the default build. Safety: explicit arming (open palm held 600 ms), one allowlist check, and `ToggleDictation`/`StopDictation` guarded by a 1500 ms pose hold (a flash emits `gesture://pending-confirm` and runs nothing). Shared camera decode feeds a second `frame_vision` ring; `src/hotkey/` untouched. M5 **"point + ask"** ships the deictic path — the gesture supplies the referent, a typed question supplies the intent, and the crop goes to the local VLM (off by default; the answer is display-only and never pasted). Open: **M0** (model pin — `models.rs` ships no URL/hash by design) and **M6** (arbitration rulebook tested, router wiring deferred) (see [`153-cognition-hand-gesture-input-proposal.md`](./153-cognition-hand-gesture-input-proposal.md), [`153-cognition-hand-gesture-input-research.md`](./153-cognition-hand-gesture-input-research.md), [`153-cognition-hand-gesture-input-implementation-plan.md`](./153-cognition-hand-gesture-input-implementation-plan.md))
- **Laravel Admin Parity (149)** — proposal + implementation plan + surface-ownership contract + eight companion decision docs, **§1–§81 shipped across v1.2.21–v1.2.22** (#7853–#7923): the Laravel runtime reaches the WordPress admin surface — two-layer single-writer settings (`operator` vs `tenant` ownership, `forSurface()`/`writableFor()`, the whole settings catalogue ported), toolkit manifests **12 → 21**, a re-tiered security tab (29 of 74 fields to operator scope, eleven sections), plain-text descriptions, and the operator panel (health probes, audit trail, personal access tokens, estate credentials, read-only catalogues, ISO 27001 asset register, compliance exports, bounded import, scheduler liveness, estate scoping). Data layer: `/ops/models` (251-model catalogue driving same-provider fallback retries and pre-flight token limits), token-usage recording/retention/rollup, and at-least-once OTLP routing export with a scraper-readable backoff gauge. Deferred items recorded as OI-12 (see [`149-laravel-admin-parity-proposal.md`](./149-laravel-admin-parity-proposal.md), [`149-laravel-admin-parity-implementation-plan.md`](./149-laravel-admin-parity-implementation-plan.md))
- **NV oOS WiFi (150)** — proposal + research + implementation plan, **Phase 0 (the portability spike) shipped v1.2.22** (#7862/#7877): a new addon (`addons/nvoos-wifi/`, 0.1.0) whose pure-PHP domain layer, four ports, use-case service and deterministic mock controller adapter run unmodified on WordPress **and** the Laravel runtime; one MCP tool (`wifi_health_check`) and one REST route per runtime; opaque device identity (MAC-shaped values rejected) and `bin/check-domain-purity.php` enforcing ADR 001's layering in `ci:all` (see [`150-nvoos-wifi-proposal.md`](./150-nvoos-wifi-proposal.md), [`150-nvoos-wifi-implementation-plan.md`](./150-nvoos-wifi-implementation-plan.md))
- **Estate Runtime Mission & Positioning (151)** — executive summary added 2026-11-17 (#7874): the mission, positioning and commercial framing for the multi-estate operator runtime, written alongside the estate-scoping wave (see [`151-estate-runtime-mission-and-executive-summary.md`](./151-estate-runtime-mission-and-executive-summary.md))
- **Outreach & CRM Admissibility (129)** — proposal + research + implementation plan + **shipped v1.2.18** (#7513): a deterministic admissibility layer between message generation and the prospect — ten Pro tools (`verify_lead_email`, `check_sending_domain`, `get_sending_readiness`, `manage_sending_warmup`, `collect_prospect_signals`, `explain_prospect_fit`, `query_signal_cohort`, `export_outreach_csv`, `preview_pre_send_gate`, `review_held_send`), the pre-send gate on every outbound path (email/SMS/WhatsApp/OA dispatch), RFC 8058 `List-Unsubscribe` + a signed `mcp-ai/v1/crm/unsubscribe` route, opt-in send windows, a self-healing 13-signal store, an agent-output guard and a `held` mail state with review tools.
- **Astro Forge Design Rebuild & Form Bridge (114)** — proposal + research + **P1–P7 shipped app-side in v1.2.18** (#7463–#7528): widget/block vocabulary learning instead of enumeration, source chrome/type/scale ranking by band, full-bleed bands + hero layering + accent recovery, scroll-behaviour detection, vision-verified rebuild comparison, an a11y gate + token-drift check + generated-token gating, DTCG interchange + the image pipeline, responsive section/band facts, and the standalone `nvoos-forge-bridge` form bridge + redirects surface (plugin **0.1.0 → 0.3.0**).
- **Forge Practicality, MCP & Plugin Assessment (119)** — assessment added 2026-11-06 (#7480/#7481): the vision comparison is exposed over MCP and the practicality/plugin-path findings are recorded (app-side, no plugin tool changes).
- **Native→Woo Catalog Migration (112)** — proposal added 2026-11-04 + **shipped in the same window** (#7438/#7442): owner Option B — the Woo-owned catalog. The one-time idempotent `NativeCatalogMigrator` (SKU-keyed `NV-<id>` anchors, terms materialized before save, deferred term-counting batching, Action Scheduler cursor sweep) + `wp nvoos-astro-bridge migrate-native` (dry-run by default, `--run` confirm) + `migration-status` + the Settings-page migration panel; `promotionId` carried as `_nvoos_bridge_promotion_id` Woo meta. The native product source retires one release later (Phase 4); auto-sync explicitly declined (owner chose one-time over a sync layer) (see [`112-native-woo-product-sync-proposal.md`](./112-native-woo-product-sync-proposal.md))
- **DeepSeek-OCR Document Model Tier (111)** — proposal + implementation plan + **shipped v1.2.17** (#7434/#7439/#7441): the optional local DeepSeek-OCR-class escalation tier for the Cognition document pipeline — weak box-engine pages escalate to a DeepSeek-OCR model (LM Studio or Ollama) returning structured Markdown; Ollama routes through its native `/api/chat` (the OpenAI-compat mount non-deterministically drops image features for the `deepseekocr` architecture — live-verified), the official `<|grounding|>` prompt contract with no system message, budgeted `max_pages` + `all_scans` + `min_confidence` gates, `PageProvenance::Model` stats, and a Documents settings tab with Test connection. Follow-ups: the end-to-end escalation run, the DeepSeek-OCR-2 default decision (see [`111-deepseek-ocr-provider-proposal.md`](./111-deepseek-ocr-provider-proposal.md), [`111-deepseek-ocr-provider-implementation-plan.md`](./111-deepseek-ocr-provider-implementation-plan.md))
- **Embedded Checkout via the Store API (110)** — proposal + **shipped v1.2.17** (#7428/#7430/#7433/#7435/#7437): replaces the link-out handoff — the bridge's five checkout routes (`GET /checkout` merged draft-order doc, `POST /checkout/customer` Woo-side validation + totals/rates, shipping-rate, coupon, place-order with `expected_total` 409 drift handling) + the storefront `/checkout/` island with Stripe Payment Elements behind a per-document CSP scope; INV-1 refined (no raw card inputs — PCI SAQ A/A-EP); the prod-trace fixes land typed 502s, in-process Store API dispatch, and the Stripe `csp-nonce` meta. Storefront **0.4.2**, bridge **1.1.2** (see [`110-embedded-checkout-store-api-proposal.md`](./110-embedded-checkout-store-api-proposal.md))
- **Document Input Pipeline OCR (109)** — proposal + implementation plan + research + **M1–M4 shipped v1.2.17** (#7425/#7427/#7429/#7432/#7434): PDF + multi-page TIFF + raster images flow through the hybrid text-layer-first router (OCRmyPDF's skip-text strategy, 300-DPI rasterization) into on-device OCR with optional local-VLM polish and txt/md/hOCR/ALTO + searchable-PDF export; word-level boxes retained through hOCR `ocrx_word`/ALTO `<String>` output; PDFium ships in the Windows bundles (fetch-script + sha256 are the source of truth). Deferred: searchable-PDF word-positioned text placement, macOS PDFium provisioning (see [`109-document-input-pipeline-ocr-proposal.md`](./109-document-input-pipeline-ocr-proposal.md), [`109-document-input-pipeline-ocr-implementation-plan.md`](./109-document-input-pipeline-ocr-implementation-plan.md), [`109-document-input-pipeline-ocr-research.md`](./109-document-input-pipeline-ocr-research.md))
- **Storefront Content Surface (107)** — gap analysis + implementation plan + **shipped v1.2.17** (#7405/#7408/#7423): the 14-gap analysis lands with DECISION-1 (the 8-tool `content_*` slice on `/mcp` — draft-first writes, approval states the submitting actor cannot flip, manager-gated) + DECISION-2 (the structured-block render pipeline with an allowlisted sanitizer); the tool slice + render pipeline ship via the bridge; the Astro CMS `/manage` gains the **Pages/Posts workbench** (status-workflow filter, config-driven edit forms) and the bridge renames to **NV oOS Astro Bridge**. Out of scope: posts category editing, revisions/restore UI, preview links (see [`107-storefront-content-surface-gap-analysis.md`](./107-storefront-content-surface-gap-analysis.md), [`107-storefront-content-surface-implementation-plan.md`](./107-storefront-content-surface-implementation-plan.md))
- **Shopify→WP Headless Migration (106)** — proposal + research + implementation plan + **shipped v1.2.17** (#7400): WooProductSource variants (additive `variants[]`, listings flat), the `content/pages` + `content/posts` CMS routes over the PostTypeController seam (SEO-meta passthrough, draft exclusion, gated CRUD), the `/pages/{id}/{slug}` + `/blog/` SSR routes with **hybrid local content** (envelope wins on slug collision), the pure `buildCheckoutUrl` Woo-comma handoff, and the forge parity cluster. Full headless cart/orders stays deferred to the T1 Laravel backend (Proposal 090) (see [`106-shopify-to-wp-headless-migration-proposal.md`](./106-shopify-to-wp-headless-migration-proposal.md), [`106-shopify-to-wp-headless-migration-research.md`](./106-shopify-to-wp-headless-migration-research.md), [`106-shopify-to-wp-headless-migration-implementation-plan.md`](./106-shopify-to-wp-headless-migration-implementation-plan.md))
- **Bridge Theme Policy (105)** — proposal + research + implementation plan + **shipped v1.2.17** (#7400): `GET/PATCH /globals/theme` (owner-set `auto|light|dark|brand:<slug>` + contrast + defaultTheme, manage-gated, `s-maxage=60`, rebuild-webhook fire) and the full policy ladder in the velocity app (forced modes disable toggles, `auto` walks stored → system → defaultTheme, unknown slugs fail open, `theme_apply` preview-only under a forced policy) (see [`105-bridge-theme-policy-proposal.md`](./105-bridge-theme-policy-proposal.md), [`105-bridge-theme-policy-research.md`](./105-bridge-theme-policy-research.md), [`105-bridge-theme-policy-implementation-plan.md`](./105-bridge-theme-policy-implementation-plan.md))
- **Astro Storefront Runtime Hardening (104)** — proposal + research + repo analysis + implementation plan + **shipped v1.2.17** (#7395/#7396): theme persistence across SPA navigations (`astro:after-swap` re-apply — the white-flash fix), server-rendered PDPs with 301 canonicals + draft guard, schema-dts JSON-LD, satori OG cards, the bearer-gated tag-based `/internal/revalidate/` endpoint, per-response hashed CSP, the axe e2e gate, and the forge Phase 4 parity cluster (`--render static|ssr`, OG presets, preset wizard) (see [`104-astro-storefront-runtime-hardening-proposal.md`](./104-astro-storefront-runtime-hardening-proposal.md), [`104-astro-storefront-runtime-hardening-research.md`](./104-astro-storefront-runtime-hardening-research.md), [`104-astro-storefront-runtime-hardening-implementation-plan.md`](./104-astro-storefront-runtime-hardening-implementation-plan.md), [`104-astro-ecosystem-repo-analysis.md`](./104-astro-ecosystem-repo-analysis.md))
- **NV oOS Cognition Rebrand (103)** — proposal + implementation plan + **shipped v1.2.16** (#7387): user-facing rebrand only — technical identifiers (`nvoos-dictate` crate/binary, updater tags, data dirs) stay for updater/keychain continuity; the public `nvoos-cognition` mirror ships (see [`103-nvoos-cognition-rebrand-proposal.md`](./103-nvoos-cognition-rebrand-proposal.md), [`103-nvoos-cognition-rebrand-implementation-plan.md`](./103-nvoos-cognition-rebrand-implementation-plan.md))
- **Image & Document OCR Enhancement (102)** — proposal + implementation plan added 2026-11-02 (#7382, docs): the deferred image/document input pipeline from Proposal 100 — the hybrid text-layer-first router, engine licensing research (PDFium BSD-3 vs MuPDF/Poppler AGPL/GPL), and the local-VLM polish track (see [`102-image-document-ocr-enhancement-proposal.md`](./102-image-document-ocr-enhancement-proposal.md), [`102-image-document-ocr-enhancement-implementation-plan.md`](./102-image-document-ocr-enhancement-implementation-plan.md))
- **Screenshot OCR Text Extraction (100)** — proposal + implementation plan + **shipped v1.2.16** (#7380): Win+Shift+T on-device screen OCR (Windows.Media.Ocr / Apple Vision / RapidOCR PP-OCRv5 ONNX) with optional auto-paste + history (see [`100-screenshot-ocr-text-extraction-proposal.md`](./100-screenshot-ocr-text-extraction-proposal.md), [`100-screenshot-ocr-text-extraction-implementation-plan.md`](./100-screenshot-ocr-text-extraction-implementation-plan.md))
- **NV oOS Gateway ChatGPT Plugin (101)** — implementation plan + **shipped v1.2.16** (#7381): the public-directory ChatGPT/Codex plugin entry locked to `https://mcp.nvoos.pro/mcp` (`demo_*` skills, canonical-URL validate gate, publisher Pages); the registry entry republishes at 0.3.0 in v1.2.17 (#7418) (see [`101-nvoos-gateway-chatgpt-plugin-implementation-plan.md`](./101-nvoos-gateway-chatgpt-plugin-implementation-plan.md))
- **ChatGPT OAuth MCP Connector (099)** — proposal added 2026-11-01 + **Phases 0–4 shipped v1.2.16** (#7361/#7362/#7371–#7375): Auth0 (`nvoos.us.auth0.com`, dual-mode with static keys), `GATEWAY_OAUTH_DEFAULT_SITES`, underscore tool names, the PKCE e2e harness; only the Phase 5 registry re-publish remained (executed in-window by #7418) (see [`099-chatgpt-oauth-mcp-connector-proposal.md`](./099-chatgpt-oauth-mcp-connector-proposal.md))
- **Design Language Import (098)** — proposal + research + implementation plan + **shipped v1.2.15** (#7331/#7334): the open-world `design_analyze/compare/plan/theme` tools (inspired-by, never a clone — no source CSS/copy/assets copied), SSRF-safe fetcher (`NVOOS_MCP_FETCH_ALLOW_PRIVATE=1` dev-only), bridge draft/publish products, WCAG contrast audit, and the runtime theme emission (see [`098-design-language-import-proposal.md`](./098-design-language-import-proposal.md), [`098-design-language-import-research.md`](./098-design-language-import-research.md), [`098-design-language-import-implementation-plan.md`](./098-design-language-import-implementation-plan.md))
- **MCP Gateway Policy & Governance (094)** — proposal + implementation plan + **shipped v1.2.14** (#7269, addon 0.2.0): W3C `traceparent` propagation, per-tool token-bucket quotas scoped `(key × site × tool)`, tool/scope deny-lists, fail-closed env config (see [`094-mcp-gateway-policy-governance-proposal.md`](./094-mcp-gateway-policy-governance-proposal.md), [`094-mcp-gateway-policy-governance-implementation-plan.md`](./094-mcp-gateway-policy-governance-implementation-plan.md))
- **F&B Multi-Connection Source Routing (093)** — proposal + **shipped v1.2.14** (#7263/#7266/#7268): multi-tenant Drive folder routing for the F&B toolkit with the Table Sources review panel, per-connection credentials, and the `connection_id` override seam (see [`093-fnb-multi-connection-source-routing-proposal.md`](./093-fnb-multi-connection-source-routing-proposal.md))
- **Astro Storefront Layer (092)** — proposal added 2026-10-27 (#7260, docs only): Astro as an NV-authored, MIT-licensed headless storefront (`nvoos-astro-velocity`) for the Funiq Payload-shaped contract — contract-invariant design across the WP → Laravel backend migration (085 appendix T1/T2/T3), the retire-at-parity posture (Option A — the licensed PWA as a transitional rollback, then retired), a prerendered-catalog + server-islands rendering strategy with React islands reusing PWA components, a 4-phase plan (spike → parity → SEO → PWA retirement), and **five open owner decisions Q1–Q5** (see [`092-astro-storefront-layer-proposal.md`](./092-astro-storefront-layer-proposal.md))
- **Dify Parity Gap-Fill (091)** — proposal + implementation plan added 2026-10-27, **shipped v1.2.13** (#7246/#7247): the five Dify-scorecard trails close — Workflow DSL export/import (`WP_MCP_AI_Workflow_DSL_Codec` v1 envelope, validation findings, credential redaction by default, `dry_run`, `source: native|dify`, one-way Dify import adapter with honest `foreign` stubs; REST + WP-CLI + base admin UI + Pro SPA panel), prompt versioning lite (`WP_MCP_AI_Prompt_Versions` snapshots/restore/promote), ordered model fallback chains (`lib/core` ProviderRouter cooldowns + `Retry-After`; assistant meta wins over global), `gen_ai.*` spans + opt-in off-by-default OTLP exporter, the annotation store + `export_annotation_dataset` (+1 Pro) + the AI Observability dashboard; the CG-AI Track C RAG upgrades (hybrid RRF, local reranker, hit-test runner, `searchHybrid`). Skipped per plan: sandboxed agent OS / cloud marketplace (see [`091-dify-parity-gap-fill-proposal.md`](./091-dify-parity-gap-fill-proposal.md), [`091-dify-parity-gap-fill-implementation-plan.md`](./091-dify-parity-gap-fill-implementation-plan.md))
- **Laravel Adapter Spike (090)** — implementation plan added 2026-10-25 (#7230) and **implemented/dev-verified 2026-11-12**: the v1.4.0 Laravel adapter spike for the `nvoos/core` engine — P1–P7 pass criteria (Octane boot, one real tool end-to-end, SSE stream, queue job, persistence round-trip, MCP streamable-HTTP smoke, adapter tests), a 6-week timeline with a concurrent-stream soak, and flip conditions F1–F4 that would reopen the G9 language decision. Also records G9 decision #15 (Laravel chosen; the FastAPI plan stays the documented fallback) and resolves the 085 appendix risk row (see [`090-laravel-adapter-spike-implementation-plan.md`](./090-laravel-adapter-spike-implementation-plan.md))
- **E-Commerce Toolkits Console Surface Port (089)** — proposal + implementation plan + **Phases 2b/3c/4e + Phase B shipped v1.2.12** (#7231): four WooCommerce-gated commerce feature flags + `content_records`, four schema-driven settings sections on new registry tabs (kill-switch filters for the wp-admin toolkit pages), a read-only `mcp-ai-pro/v1/commerce/sync-runs` bridge over the shared Sync Log Manager, a `remote_site` proxy against wordpress-type Remote Sites (structured 404/403/400/502, zero credential echo), product/post/page records entities with a meta-in-REST registrar, and the SPA `CommerceToolkitPage` + SitePicker + `SettingsForm` extraction. Deferred (tracked W16e/W16f/W16g): 4f dashboard widgets, remote records browsing, 5b retirement, 6b deep-links (see [`089-ecommerce-toolkits-console-surface-port-proposal.md`](./089-ecommerce-toolkits-console-surface-port-proposal.md), [`../plans/089-ecommerce-toolkits-console-surface-implementation-plan.md`](../plans/089-ecommerce-toolkits-console-surface-implementation-plan.md))
- **Assistant Tool Picker (088)** — proposal + **shipped v1.2.12** (#7221/#7232): a registry-backed ARIA multiselect replaces the comma-separated tool text input (combobox + grouped listbox, capability colour coding, creatable raw-slug entry, unknown-slug preservation); `handle_tools_list()` emits per-tool `flags` and the new `scope=all` route arg lets the picker fetch the full registry (default-assistant resolution unchanged for unscoped requests) (see [`088-assistant-tool-picker-proposal.md`](./088-assistant-tool-picker-proposal.md))
- **Native Addon Islands for the Pro SPA (087)** — proposal + implementation plan + **shipped v1.2.12** (#7213): `#/docs`, `#/media`, and `#/documents` mount Docs Hub / Media Studio / Document Editor as native imperative islands against their local REST APIs (vendored docs-hub IIFE + `mountDocsHub` + MemoryRouter, lazy `*Asset`/`*Css` config endpoints, `postMessage` auth bridge removed); the docs page gains a Docs Hub / OKF Knowledge source toggle over the new `mcp-ai-pro/v1/okf/docs` adapter; the three `wp_mcp_ai_pro_spa_*_url` filters now take REST bases (see [`087-docs-hub-native-island-proposal.md`](./087-docs-hub-native-island-proposal.md), [`087-docs-hub-native-island-implementation-plan.md`](./087-docs-hub-native-island-implementation-plan.md))
- **Chat Frontend Transport Abstraction / BYOK Backend (086)** — proposal + implementation plan added 2026-10-24 (docs only): a `ChatTransport` + `ChatFeatureAdapters` seam for `addons/chat-spa` so the chat UI runs against any backend — the default `NvOosRestTransport` (zero-behavior refactor of `sse-adapter.ts`), a new `DataStreamTransport` for foreign AI SDK / provider-SDK backends (with a reference `@ai-sdk/openai`/`@ai-sdk/anthropic` backend in `examples/chat-ui-provider-sdk/`), null/in-memory feature adapters for standalone no-WordPress runs, and the `packages/nvoos-chat-ui` extraction; BYOK security rules (keys never in the browser) and open decisions in §8 (see [`086-chat-frontend-transport-abstraction-proposal.md`](./086-chat-frontend-transport-abstraction-proposal.md), [`086-chat-frontend-transport-abstraction-implementation-plan.md`](./086-chat-frontend-transport-abstraction-implementation-plan.md))
- **Funiq Bridge Velocity Storefront (085)** — proposal + implementation plan + Laravel standalone appendix added 2026-10-21 (#7169, docs only): a Cloudways Velocity app for a purchased Funiq PWA with a proxied WordPress backend (BFF same-origin cookie model); the Envato licensing boundary made structural (NV-authored files public in `examples/funiq-bridge-velocity/`, the purchased bundle confined to private repos and injected at CI time). Open decisions (§7): license tier, private repo names, domain layout, v1 SEO posture (see [`085-funiq-bridge-velocity-storefront-proposal.md`](./085-funiq-bridge-velocity-storefront-proposal.md), [`085-funiq-laravel-standalone-integration-appendix.md`](./085-funiq-laravel-standalone-integration-appendix.md))
- **Admin-Surface Console Migration (084)** — proposal + implementation tracker + **Phases 0–4d shipped v1.2.9** (#7164/#7166) + **Phases 5b–5d shipped v1.2.10** (#7180): `WP_MCP_AI_Feature_Flags` + `GET /mcp-ai/v1/features` (fail-open nav gating), Approvals/Slash Commands/Triggers/Portability/Security/Teams ports with per-page wp-admin kill-switches, the settings schema/values engine, ops/diagnostics/token-manager pages + `GET /mcp-ai-pro/v1/ops/overview`, Schedule Manager + Workflow Builder, records/dashboards/calendar/F&B/channels/media-ops pages, a **REST contract parity audit fixing nine client/server mismatches**, and 5b–5d: the orphaned cost/analytics REST controllers registered (real Analytics page), the Unified Blueprints install catalogue, the Command-Center-into-Dashboard absorption, and the console polish (semantic DataTable + grouped sidebar). Phase 5 (retirement soak + kill-switch flips) is the remaining track (see [`084-admin-surface-console-migration-gap-analysis.md`](./084-admin-surface-console-migration-gap-analysis.md), [`nvoos-complete-console-admin-migration-implementation.md`](../plans/nvoos-complete-console-admin-migration-implementation.md))
- **NV oOS Complete Console (083)** — proposal + implementation plan + runbook + **shipped v1.2.9** (#7150/#7154): a dedicated Cloudways Velocity app (`examples/nvoos-complete-velocity/`) serving the full spa-v2 admin surface via build-time composition (Vite alias, no spa-v2 fork) + cookie BFF proxy; a SA-format shell with a dashboard home and a **persistent chat dock**; mirror sync via `sync-nvoos-complete-velocity.yml`. Deferred: cross-app shared-domain-cookie SSO, full visual QA (Phase 4 remainder), `packages/nvoos-spa-host/` extraction (see [`083-nvoos-complete-console-app-proposal.md`](./083-nvoos-complete-console-app-proposal.md), [`nvoos-complete-console-app-implementation.md`](../plans/nvoos-complete-console-app-implementation.md))
- **Schedule Anything Single-Site (Sole Tenant) Mode (082)** — proposal + implementation plan + **shipped v1.2.8** (#7134): the platform plugin (0.1.0 → 0.1.1) no longer refuses single-site installs — idempotent sole-tenant self-provisioning (tier filter `sa_single_site_tier`), a `manage_options` capability seam, offboard-sole-tenant 409, and an `SA_SAAS_API_KEY`-gated heartbeat; 17-case suite + a self-guarding addon tests bootstrap (see [`082-schedule-anything-single-site-mode-proposal.md`](./082-schedule-anything-single-site-mode-proposal.md))
- **Schedule Anything Presets + Toolkits API (081)** — proposal + implementation plan + **shipped v1.2.8** (#7124): four `mcp-ai-pro/v1` routes (toolkits list/toggle with server-side tier entitlements, presets catalogue, idempotent install), schedule-record redaction, and the SPA builder contract alignment (see [`081-schedule-anything-api-completion-proposal.md`](./081-schedule-anything-api-completion-proposal.md))
- **Chat Composer Vertical Expansion & Window (080)** — proposal + implementation plan + **shipped v1.2.8** (#7113/#7116/#7118–#7120): auto-grow 1→3 lines, iOS keyboard reflow, a drag-resize divider, a focus composer, and an in-place collapsing toolbar (see [`080-chat-composer-vertical-expansion.md`](./080-chat-composer-vertical-expansion.md))
- **F&B Ingest × Media Worker Offload (079)** — proposal + implementation plan + **shipped v1.2.8** (#7114, Appendix B items 1–3): the worker's `POST /api/ingest/parse` matrix-contract endpoint + hardened `/api/image/batch`, the F&B sidecar-first cascade seam, document-generation/image-production batch offload, and the opt-in vision OCR rung. Deferred (Appendix B items 4–5): CG-Pro mirror port, the remaining toolkit-audit sweep, and the WP 7.1 validation matrix (see [`079-fnb-ingest-media-worker-offload-proposal.md`](./079-fnb-ingest-media-worker-offload-proposal.md), [`079-fnb-ingest-media-worker-offload-implementation-plan.md`](./079-fnb-ingest-media-worker-offload-implementation-plan.md))
- **GTmetrix × WPCode Performance Optimization Pro Toolkit (068)** — proposal + implementation plan + **shipped v1.2.5** (#7026): a 24-tool Pro toolkit (`enable_gtmetrix_toolkit`) running GTmetrix API v2.0 tests from WordPress with deterministic CWV/grade/weight scoring, a credit-aware Action Scheduler poller + CPT snapshot store, and a WPCode bridge (`list_wpcode_snippets` + drafts-only `gtmetrix_install_wpcode_fix`). Deferred (plan §8): WP 7.1 second pass, live-key smoke test, proposals-README status (see [`068-gtmetrix-wpcode-performance-toolkit-proposal.md`](./068-gtmetrix-wpcode-performance-toolkit-proposal.md), [`068-gtmetrix-wpcode-performance-toolkit-implementation-plan.md`](./068-gtmetrix-wpcode-performance-toolkit-implementation-plan.md))
- **Local Object Detection, Tracking & VLM Label-Polish (075 + 076)** — proposal + implementation plan + **shipped v1.2.5** (#7039/#7040): an opt-in ONNX-YOLO detection mode (`yolov11n`/`yolov8n`) with SORT/ByteTrack tracking + a click-to-select pin overlaid on the dictation app's live camera preview, plus an opt-in Qwen2.5-VL **label-polish** layer that re-labels the closed-vocabulary detector's low-confidence boxes (crop → base64 PNG to LM Studio/Ollama). Deferred: MediaPipe-hand model, ByteTrack low-confidence recovery, biometric identity (see [`075-local-image-tracking-identity-proposal.md`](./075-local-image-tracking-identity-proposal.md), [`076-vision-label-polish-proposal.md`](./076-vision-label-polish-proposal.md))
- **Local LM Studio/Ollama Polish, Video Input & Proprietary Licensing (071 + 072)** — **shipped v1.2.5** (#7037): `lm_studio`/`ollama` Stage-2 cleanup providers on a shared `local_openai` transport, `DecodedMedia` + `chunker` medium demux without FFmpeg, `transcribe_media`/`summarize_media` IPC, and proprietary NV Digital licensing markup across the dictate app + both SPA demos (see [`071-video-input-extended-cognition-proposal.md`](./071-video-input-extended-cognition-proposal.md), [`072-examples-proprietary-licensing-research.md`](./072-examples-proprietary-licensing-research.md))
- **Dictation macOS Port (068)** — **shipped v1.2.5** (#7030, P5): cfg-gated macOS PTT/permissions/paste/ScreenCaptureKit-meetings port + a `macos-latest` CI job. **v1.2.8 (#7122/#7123/#7137): boot-verified on the macOS runner** — a 30 s boot-residency gate + headless engine probe on every push, an interactive tmate session workflow, and one universal arm64+x86_64 artifact replacing the per-arch DMGs; Apple signing secrets deferred; the hardware-only TCC-gated paths (mic grant, ScreenCaptureKit picker, event-tap PTT) remain (see [`068-macos-dictation-port-proposal.md`](./068-macos-dictation-port-proposal.md))
- **Assistant Wrapper Companion App (070)** — proposal added 2026-10-12 (#7028, docs only): the thin-wrapper ladder (shared `nvoos-client` crate → assistant registry → tray app → MCP stdio server → Telegram gateway) backed by the Complete plugin (see [`070-nvoos-assistant-wrapper-companion-app-proposal.md`](./070-nvoos-assistant-wrapper-companion-app-proposal.md))
- **Media Worker Local-Model Providers (074)** — proposal added 2026-10-13 (#7038, docs only): local text (`llm-client.js` shared seam via Ollama/LM Studio) + local image (`local_sd` A1111/Forge + `comfyui`) providers for the Design Stack media worker (see [`074-media-worker-local-model-providers-proposal.md`](./074-media-worker-local-model-providers-proposal.md))
- **Cluster Fine-Tuning — Model Foundry (067)** — proposal + implementation plan added 2026-10-11, **Phase 1 shipped v1.2.4** (#7008): the Corpus Foundry — a consent-gated, deduplicated, PII-scrubbed pipeline distilling cluster-owned data into versioned, trainer-agnostic fine-tuning corpora (`export_trajectory_corpus` / `export_preference_pairs` / `export_plugin_docs_corpus`, +3 Pro tools) behind the fail-closed `WP_MCP_AI_Corpus_Governance` engine (fixed pipeline order, deterministic holdout split, R12 provenance, guarded sharded write — holdout rows never enter `train.jsonl`); deactivatable `model_foundry` Pro module. **Phases 0/2–6 deferred** (train-worker sidecar, registry/serving, eval gate, automation, stretch); consent UI ships in Phase 3 (`wp_mcp_ai_model_foundry_assistant_consented` until then) (see [`067-cluster-fine-tuning-model-foundry.md`](./067-cluster-fine-tuning-model-foundry.md), [`067-cluster-fine-tuning-model-foundry-implementation-plan.md`](./067-cluster-fine-tuning-model-foundry-implementation-plan.md))
- **MCP Client-Quirk Hardening (066)** — implementation plan added 2026-10-11, **shipped v1.2.4** (#7007): server-side `tools/list` schema normalization + hazardous-schema skip-with-reason (`WP_MCP_AI_Tool_Schema_Auditor` — root `type: object` injection, bracketed property names, byte/slug budgets), `outputSchema` ⇄ `structuredContent` consistency for `nvoos_get_profile`, the `wp_mcp_ai_mcp_tools_list_changed` registry signal backing `listChanged`, Pro discovery-cache `ttlMs` caps + SSE notification dispatch, Site Health surfacing, and the CG-AI standalone mirror port. Out of scope (documented): server-pushed SSE broadcast, a hard tool-count cap, the nvoos-core registry seam (see [`066-mcp-client-quirk-hardening-implementation-plan.md`](./066-mcp-client-quirk-hardening-implementation-plan.md))
- **Content Graph npm Packages (065)** — proposal added 2026-10-10 with #6998 (packaging the shared knowledge-graph pieces for reuse); the companion surface shipped in-window: the Pro SPA `#/knowledge-graph` page (vendored explorer, wrapper-only delta) + the CG plugin's read-only `GET /graph/visual-config` route with assistant-credential read auth (see [`065-content-graph-npm-packages-proposal.md`](./065-content-graph-npm-packages-proposal.md))
- **SPA UI Stack Enhancement (060)** — proposal + implementation plan + verification notes shipped 2026-10-07, v1.1.99 (#6952): toolkit-shell **0.2.0 → 0.3.0** (Radix primitives + CVA Button, TanStack TableView with ConfirmDialog deletes, @dnd-kit Kanban with persisted moves, react-hook-form + zod FormView built at runtime from the manifest, sonner toasts, 14 `--nds-*` design tokens, ESLint dual-React guard) and schedule-anything-spa → **0.2.0** (Tailwind v4, 16 shadcn-style primitives, @xyflow/react v12, route-level code splitting, i18n, axe + jsx-a11y gate); shipped suites 31/31 + 23/23 on a shared vitest + jsdom + Testing Library stack. zod flagged as the P1 size-pass candidate (see [`060-spa-ui-stack-enhancement.md`](./060-spa-ui-stack-enhancement.md), [`060-spa-ui-stack-enhancement-implementation-plan.md`](./060-spa-ui-stack-enhancement-implementation-plan.md))
- **Figma-to-Elementor Design-to-Build Pipeline (059)** — proposal + implementation plan shipped 2026-10-06, v1.1.98 (#6934): the 7-stage agentic pipeline (Scope → Read → Plan → Tokenize → Build → Verify → Handoff) rides the shipped MCP Apps / OAuth / A2A / per-toolkit MCP server machinery — Figma MCP on the read side, Elementor MCP on the write side, single-assistant and split topologies (manifest handoff via A2A artifacts, per-toolkit MCP endpoints, or paste), the normative stage rules (`get_design_context` first, tokenize-before-build, drafts only, never publish, Figma read-only), and the build-manifest contract + JSON Schema; the new bundled skill `design-figma-to-elementor` + the user guide ship with it. Phase 0–2 shipped as docs + skill (no PHP); **Phase 3 (end-to-end demo + Verify seed test) deferred — needs a Figma account + an Elementor 4.3+ site** (see [`059-figma-mcp-elementor-mcp-design-to-build-proposal.md`](./059-figma-mcp-elementor-mcp-design-to-build-proposal.md), [`059-figma-mcp-elementor-mcp-implementation-plan.md`](./059-figma-mcp-elementor-mcp-implementation-plan.md))
- **ChatGPT Plugin Addon & OAuth 2.1 Resource-Server Contract (053)** — Implemented + merged (PR #6871, 2026-10-03): `addons/chatgpt-plugin/` (0.1.0) packages the site's native MCP bridge for OpenAI agent surfaces (portable `plugin.json` + `mcp.json` with a `.codex-plugin` overlay, three runtime skills, `bin/` stamp/package/validate scripts, subtree-split sync to the `nvoos-chatgpt-plugin` mirror) — Tier 1–2 works today with assistant credentials. The base plugin ships the Tier-3 resource-server half: `WP_MCP_AI_OAuth_Resource_Server` (RFC 9728), `/.well-known/oauth-protected-resource` + `/.well-known/openai-apps-challenge`, 401 `WWW-Authenticate` on the MCP route, per-tool `securitySchemes` in `tools/list`, the `nvoos_get_profile` tool (+1 base), and RFC-9728-resource-identifier token acceptance. Deferred (tracked in the implementation plan): the `CHATGPT_PLUGIN_REPO_TOKEN` Actions secret and Phase 3 (Auth0 CIMD tenant setup, submission assets, review — manual) (see [`053-chatgpt-plugin-addon-*.md`](./053-chatgpt-plugin-addon-proposal.md))
- **Decision-Scope Guard (052)** — Implemented + merged (PR #6866, 2026-10-03): the base `WP_MCP_AI_Decision_Scope_Guard` bounds every decision-model dispatch (declared domains `advisory`/`content`/`operations`/`verification`, authority ceilings `inform` → `suggest` → `act`, banned domains failing closed, `act` authority via the `wp_mcp_ai_decision_act_domains` filter) and the `WPMCPAI.Decisions.ScopeDeclared` PHPCS sniff makes undeclared dispatches a CI build failure — all six existing Jev dispatch sites declared and gated with zero behavior change (11 guard tests + 84 adjacent Jev tests green on WP 6.9). Deferred (Phase 2+): identity-field scrub, cascade authority budget, fallback-bias tests, integration registry + Site Health panel (see [`052-decision-scope-guard.md`](./052-decision-scope-guard.md))
- **WP-CLI Parity & Hardening (050)** — Implemented + merged (PR #6852, 2026-10-02): the legacy 1,800-line dispatcher extracts into 9 `includes/cli/` files on `WP_MCP_AI_CLI_Base_Command` with `manage_options` gating on every mutating subcommand; `wp mcp-ai tool call <slug>` mirrors REST `POST /tools` with per-tool capability checks; assistant create/update/get + `assistant tools` use canonical `_wp_mcp_ai_*` keys; new Base commands `security` + `model`; nine new Pro command trees (`crm`, `incident`, `maintenance`, `schedule`, `workflow`, `vault` metadata-only, `remote-site`, `communication`, `media-studio`); `--fields`/`--field`/`--format=count` + a real `confirm()`; canonical `mcp-ai calendar/place` + `mcp-ai ezuite/flowhub/shopify-sync/profession` namespaces with legacy aliases; `docs/operations/wp-cli.md`; WP-CLI 2.9+ declared. Deferred (tracked in the implementation plan): full CRUD verbs for the new Pro entities, the docblock-example sweep (C3) (see [`050-wp-cli-hardening-proposal.md`](./050-wp-cli-hardening-proposal.md))
- **OpenStock Parity for the Financial Planner Toolkit (051)** — Implemented + merged (PR #6857, 2026-10-02, phases B1–B3): the new `WP_MCP_AI_Finnhub_Provider` (quotes, OHLCV, search, batch quotes, profiles, news; BYO-key with comma-separated rotation on 401/403/429; SWR cache; `cached`/`realtime` data modes) plugs the yfinance filter seam at priority 5; **+3 Pro tools** (`watchlist_sync`, `market_overview_widget`, the previously orphaned `import_financial_planning_blueprint` registered); `price_alerts` `data_mode` parity (hourly cron + re-arm window); `openstock-market-analyst` assistant blueprint; masked key inputs. Deferred (out of scope, per plan): **B4** — media-worker `market` route module (multi-tenant deployments); **Phase A** — OpenStock sidecar embed (opt-in fallback) (see [`051-openstock-financial-toolkit-integration.md`](./051-openstock-financial-toolkit-integration.md))
- **RF-DETR Cognition Enhancement (049)** — Implemented + merged (PR #6824, 2026-09-30): Pro `WP_MCP_AI_Roboflow_Inference_Service` (one HTTP client across three trust tiers — key-less self-host loopback/private, dedicated, Serverless Cloud API with fail-closed credentials + SSRF-guarded URLs) plus two new Pro tools (`rfdetr_detect` boxes/masks/keypoints, `rfdetr_catalog_search` fine-tuned catalog models), the `roboflow` provider inside `analyze_image_objects` (no new slug), and `identify_image` rung 3c (class-guarded — Base installs skip cleanly). XL/2XL (PML 1.0) behind an admin consent toggle. Ecosystem port to `nvoos-content-graph-pro` merged as PR #6825 (2026-09-30, Wave F3 sub-cluster 1 — tracker row appended) (see [`049-rf-detr-cognition-enhancement.md`](./049-rf-detr-cognition-enhancement.md))
- **Google Classroom Integration for the ECA Pro Toolkit (046)** — Implemented + merged (PR #6809, 2026-09-29): `google_classroom` Remote Sites connection type on the shared `includes/google/` OAuth foundation, 12 new ECA tools (courses, rosters, announcements, coursework, submissions, guardians, push watch), roster/course bi-directional sync keyed on Google `userId`, Pub/Sub push watcher with weekly registration renewal, and schedule/workflow automation presets — all behind `enable_eca_classroom_integration` (default off). Live OAuth smoke test against a real Google Cloud project remains as follow-up (see [`046-google-classroom-eca-integration.md`](./046-google-classroom-eca-integration.md))
- **NV oOS Design System — Addon Rename & Email Template Module (047)** — ✅ Implemented + merged (PR #6810, 2026-09-29, v0.1.0 → v0.3.0): renamed `addons/crocoblock-ds/` → `addons/nvoos-design-system/` with zero-breakage shims (legacy `--cds-*` aliases, option migration, class aliases), plus the token-driven email module (5 built-in accessible templates, global `wp_mail` wrapper with sentinel/full-document/text-plain guards, admin picker, WCAG/EMC audit gates, AI generation with draft-first + gated activation) and 8 AI tools (`nds_generate_email_template`, list/preview/audit/set-active/test-send/export/import). Fixed two latent bugs from the original addon (double-prefixed CSS vars that never matched component selectors; broken integration autoloader). Deferred: multisite template sync, dedicated provider connector, test-send recipient policy (see [`047-nvoos-design-system-addon-proposal.md`](./047-nvoos-design-system-addon-proposal.md), [`048-nvoos-design-system-deferred-email-enhancements.md`](./048-nvoos-design-system-deferred-email-enhancements.md))
- **Decision-Model Orchestration Phase A (045)** — Implemented + merged (PR #6792, 2026-09-28): Phases 0–2 wire the TypeSafe Jev decision model into the router/orchestration layers — base `WP_MCP_AI_Verification_Cascade` (SDE-cascade battery, max aggregation, single-rung escalation, injectable decision client) + the `wp_mcp_ai_execution_depth_confidence` seam; Pro opt-in `enable_jev_tier_routing` tier routing (`routing_signal_for()`, neutral 0.65 fallback) + `enable_jev_citation_escalation` citation cascade wired into `research_eca`/`generate_research_report`; fail-open, off by default, only the first user message reaches Jev. Remaining G2/G3/G4/G6–G8 + the extraction-cascade stretch stay deferred (see [`045-jev-decision-orchestration-phase-a.md`](./045-jev-decision-orchestration-phase-a.md) + the [gap review](../../project/audits/2026-09/decision-model-orchestration-gap-review.md))
- **Non-LLM Image Identification Ladder (043)** — Implemented + merged (PRs #6780/#6785, 2026-09-26): five new base tools (`identify_image`, `get_image_metadata`, `find_similar_media`, `detect_image_content`, `describe_image_layout`) + two Pro tools (`ocr_image_classic`, `search_similar_images`) on the shared `WP_MCP_AI_Cloud_Vision_Client`; key-gated fails-closed rungs; see [`043-non-llm-image-identification.md`](./043-non-llm-image-identification.md)
- **Outbound Appointment Booking Toolkit (044)** — Implemented + merged (PR #6786, 2026-09-26): Pro toolkit gated by `enable_outbound_booking_toolkit` (ICP lists, sequence engine, angle bank, booking links + public endpoint, 3 new Pro tools); deferred items (CLI listings, personalization filter, availability engine) tracked in [`044-outbound-appointment-booking.md`](./044-outbound-appointment-booking.md)
- **Higgsfield Provider Integration (042)** — Implemented + merged (PR #6772, 2026-09-25): four new base tools (`generate_higgsfield_video`, `generate_higgsfield_image`, `check_higgsfield_request`, `cancel_higgsfield_request`) on the shared `WP_MCP_AI_Higgsfield_Client`, provider settings + connector, `lib/core` dual-layer wrappers, and the Higgsfield test cluster. Post-merge live smoke test against a funded account recommended (see [`042-higgsfield-video-provider-integration.md`](./042-higgsfield-video-provider-integration.md))
- **Media Worker Phase 3 — Scale Without Breaking Changes** — W1–W7 implemented (multisite per-blog tokens, usage reporter, env merges, opt-in Redis rate-limit store, provider-keys file hot-reload, Velocity deploy workflow); worker bumped to v3.0.0; strict-path default flip deferred (open Q5) (see [`028-media-worker-phase3-proposal.md`](./028-media-worker-phase3-proposal.md))
- **Media Worker Phase 2 — Per-Site Provider Keys & Scale Guide** — `SITE_PROVIDER_KEYS`, per-site usage counters, grouped temp TTLs, cluster warnings + k6 kit; spec marked implemented (PR #5868) (see [`027-media-worker-multi-tenancy-phase2-spec.md`](./027-media-worker-multi-tenancy-phase2-spec.md))
- **Media Worker Multi-Tenancy Sidecar (Phase 1)** — Shared worker mode v2.4.0: `SITE_TOKENS` per-site isolation, per-site rate limits, token rotation (PR #5866) (see [`026-media-worker-multi-tenancy-sidecar-proposal.md`](./026-media-worker-multi-tenancy-sidecar-proposal.md))
- **Hermes WebUI MCP Server + SSH Bridge + Skill Sync** — `bin/hermes-mcp-server.js`, `bin/mcp-bridge-ssh.js`, Hermes skill sync scripts (PR #5862 + follow-ups)
- **Hermes Fleet Operator** — External-operator governance addon (`addons/fleet-operator/`): scoped `op_` credentials, MCP tools/list scoping, WP-CLI, skills pack (see [`024-hermes-agent-fleet-operator-implementation-plan.md`](./024-hermes-agent-fleet-operator-implementation-plan.md))
- **Database Connection Pooling Stance** — Proposal 023 implemented across two waves (RabbitMQ gating, atomic concurrency slots, PDO persistence, Site Health) (see [`023-database-connection-pooling-stance.md`](./023-database-connection-pooling-stance.md))
- **Media Worker Cloud Deployment & Security** — v2.2.0 hardening (timing-safe token, SSRF guard, sandboxed Puppeteer, rate limiting, Helmet) + Velocity cloud deploy guide (see [`025-media-worker-cloud-deployment-security-implementation-plan.md`](./025-media-worker-cloud-deployment-security-implementation-plan.md))
- **NV oOS Graphify v1.0.0** — Standalone knowledge graph plugin (14 tools, Cytoscape.js, 18 remote drivers)
- **NV oOS Graphify AI v1.0.0-dev** — 13-provider AI addon with RAG and embeddings
- **NV oOS Graphify AI Platform v1.0.0-dev** — Agents, A2A, ACP, Federation, Harness, Skills
- **Graphify Core Buildout (9 Phases)** — PSR-4 standalone plugin (see [`nvoos-graphify-core-buildout-plan.md`](./nvoos-graphify-core-buildout-plan.md))
- **FlowHub Inventory Sync Pro Toolkit** — 6-tool cannabis dispensary management (v1.1.35, Jun 29)
- **Shopify Sync Pro Toolkit** — 5-tool bi-directional e-commerce sync (v1.1.35, Jun 29)
- **Necessity Gate Layer J** — Irreversibility-weighted safety profiles (v1.1.35, Jun 29)
- **Local Voice Embedded STT** — Three browser-side STT backends, offline-first (v1.1.35, Jun 29)
- **GPT-Realtime-2 Voice Models** — GA Realtime API, WebRTC, Translate + Whisper (v1.1.34, Jun 27)
- **Multi-Channel Result Delivery UI** — 11 channels in schedule modal (v1.1.34, Jun 27)
- **Content Format Templates** — AI-powered template engine + featured image service (v1.1.32, Jun 19)
- **Result Delivery Pipeline** — 8-channel delivery with success + failure paths (v1.1.32, Jun 19)
- **WP 7.0 Connectors Credential Integration** — Across all 17 AI clients (v1.1.33, Jun 24)
- **DietPi Pro Toolkit** — 19+ server management tools (v1.1.29, Jun 12)
- **Layer I Guardrails** — Jailbreak prevention (v1.1.29, Jun 12)

### 🚧 Currently In Progress
- **Business Profile & Outreach Admissibility (191)** — proposal + implementation plan added 2026-12-07 (docs only; no code started): studies [`AlizayAyesha/leads-marketing-tool`](https://github.com/AlizayAyesha/leads-marketing-tool) (AGPL-3.0-only, v0.1.0 — **studied, not imported**) and specifies a native four-slice programme for the CRM toolkit: **P0** a Business Profile store (identity, market, discovery hints, exclusions, sender identity, booking URL) with `get_business_profile` / `update_business_profile`; **P1** a deterministic import gate producing `store|review|skip_*` plus `fit_status|score|reason|confidence` per row, with lineage and dedupe pointers; **P2** gate upgrades — three-state suppression (`clear|suppressed|unknown`), `require_demand_signal`, 14-day decision/evidence freshness, an enforced kill switch and daily cap, and a **versioned settings migration** so existing sites keep `legacy` behaviour until they opt in; **P3** skip-reason persistence, export columns, `mode`/`provider:model`/`prompt_version` run metadata, and `design-crm` skill updates. Builds on Proposal 129 (gate/consent/deliverability); no AGPL code or assets. (see [`191-business-profile-and-outreach-admissibility-proposal.md`](./191-business-profile-and-outreach-admissibility-proposal.md), [`191-business-profile-and-outreach-admissibility-implementation-plan.md`](./191-business-profile-and-outreach-admissibility-implementation-plan.md))
- **Frappe product suite (189)** — **P4 complete 2026-12-06; P0–P5 delivered in full.** One read-only Frappe client (MCP + REST) with five base read tools, draft creates (Note, ToDo, Leave Application, comment reply, Helpdesk ticket, CRM lead), report/aggregate reads with sensitive-field redaction, ERP ageing/stock/project/reorder reads and the two transaction drafts. **P3 complete:** Wiki (search, read, stale pages), Gameplan (digest, create, post), Raven (digest, send) and seven Suite reads — Drive, Sheets, Writer, Slides, Meet, Mail and Calendar. **P4 complete:** the Builder page audit and Education admissions summary (both bench-exercised), the [Cloud/Press runbook](../../operations/deployment/frappe-cloud-press-runbook.md), Books declined (archived upstream), and a dedicated **Frappe develop** bench that exercised the five non-JMAP Suite tools against seeded rows; that run found and fixed two defects (Mail has no count endpoint; Calendar's REST list raises a `page_length` TypeError) and the readiness manifest now distinguishes bench- from dialect-exercised tools. **P4 follow-ons:** the two Insights reads (`frappe_insights_query_list`, `frappe_insights_query_result`) and the two Learning reads (`frappe_lms_batch_summary`, `frappe_lms_course_progress_summary`) shipped and were bench-exercised on an Insights- and LMS-enabled Frappe 16.62 bench; SQL and cached blobs never leave the site, result rows are redacted and member addresses are dropped. The Learning run also found and fixed a Frappe 16 defect in the shared aggregate path (`get_value` rejects string SQL functions; the client now retries with a function dictionary). **P5** is the Flow provider (Proposal 190, below). Remaining: Education fee follow-ups pending an accounting fixture. (see [`189-frappe-product-suite-integration.md`](./189-frappe-product-suite-integration.md), [`189-frappe-product-suite-integration-plan.md`](./189-frappe-product-suite-integration-plan.md))
- **Frappe Flow provider (190)** — proposal + implementation plan added 2026-12-05; **F0–F5 shipped** (`#8739`–`#8747`, plus F4/F5): an OpenAI-compatible facade (`GET /v1/models`, `POST /v1/chat/completions`, `POST /v1/embeddings`) on WordPress and Laravel, plus the `nvoos_flow` LiteLLM package for self-hosted Flow builds. **Raw mode** keeps Flow's tool loop (`tools` forwarded, `tool_calls` returned); **assistant mode** (`nvoos/assistant/<id>`) runs the NV oOS agentic loop, ignores caller tools (`X-NV-oOS-Tools-Ignored: true`), binds the credential to the assistant (403 mismatch, 404 unknown/other-estate), and strips NV oOS tool calls from the answer; **embeddings** (`nvoos/embeddings/<provider>/<model>`) forward text batches of up to 96 and return the OpenAI list envelope. Hardening adds a per-user facade rate limit (WP), the `throttle:openai` limiter and SSE connection cap (Laravel), credential redaction in every error envelope, and one audit row per dispatched request (identifiers and counts only). Verified: Flow is LiteLLM-based, its provider tiles are the closed `LlmProviders` enum (the last tile, Custom provider, is the escape hatch), and `get_llm_provider()` accepts registered custom providers. Operator runbook: [`docs/features/integrations/frappe-flow-provider.md`](../../features/integrations/frappe-flow-provider.md). (see [`190-frappe-flow-provider-proposal.md`](./190-frappe-flow-provider-proposal.md), [`190-frappe-flow-provider-implementation-plan.md`](./190-frappe-flow-provider-implementation-plan.md))
- **Pilot Readiness Gap Closure (177)** — proposal, PD-1…PD-10 decision checklist and a 30-slice implementation plan added 2026-12-03, **Phase 0 cores merged 2026-12-03** (`#8626`, `#8628`, `#8629`, `#8631`, `#8635`, `#8636`, `#8637`, `#8640`): a strict policy profile loader + deterministic evaluator + deny-only `ClaimPolicyGuard`, a content-addressed eval dataset compiler with a sealed holdout, self-verifying dataset versions and run pins, an HMAC audit chain with canonical JSON and verifiable export bundles, three versioned `dbDelta` eval tables, the Week-0 evidence pack, a 30-row tracker, a pre-registration scorecard and ten MADR ADR stubs. Open: the WordPress policy/audit adapters (A4-3), retention (PD-6), repository CRUD (E2-3/E2-6), PII scrubbing (E2-5), the provider matrix/runners (E2-7/E2-8), REST enforcement (P1-5), the gateway (P1-6), the database-toolkit adapter (P1-7) and the negative matrix (P1-8). The eight G1–G8 build gaps are recorded, not closed. (see [`177-pilot-readiness-gap-closure-proposal.md`](./177-pilot-readiness-gap-closure-proposal.md), [`177-pilot-readiness-decision-checklist.md`](./177-pilot-readiness-decision-checklist.md), [`177-pilot-readiness-implementation-plan.md`](./177-pilot-readiness-implementation-plan.md), and [`decisions/`](./decisions/))
- **Kitesurf Render Backend — a CDP renderer tier behind the browser surfaces (178)** — proposal + research + implementation plan added 2026-12-03, **Phase 0 measured 2026-12-03 with G0 GO on the Docker trusted-target tier** (Phases 0–3 and 5 PDF implemented; Phase 4 Cloudflare deployment pending): adopts Cloudflare's experimental browser engine as a **render backend**, never a Chromium replacement. Three trust tiers (Chromium = fidelity + untrusted on-prem; Kitesurf Docker = trusted own-site/CI; Kitesurf Cloudflare = public targets behind Access and per-page Dynamic Workers), one canonical render contract in the media worker (`/api/browser/screenshot|pdf` plus a `/api/browser` compat dispatcher for the two PHP payloads), a default-off `RENDER_BACKEND` switch, a settle adapter built on `Kitesurf.hasPendingCriticalResources`/`getPageState` plus a 500 ms quiet window instead of `networkidle`, an engine-level egress allowlist (`Kitesurf.setOutboundFilters`), and a raw-CDP PDF bridge because the engine returns base64 `data` rather than a stream handle. Docker `2026.11.15` passes C1–C15 (required C1–C3, C6–C7, C9, C11–C13 green; warm p50 ≈ 300 ms; 637.5 MiB RSS after 100+ renders; 8/8 concurrent). Verified repo gap: the bundled Astro artifact ships no Playwright, so `design_analyze` rendered capture "simply never runs", while `web_browser` and `capture_webpage_screenshot` post to an action endpoint the in-repo worker does not serve. Forge geometry/tracker/axe/pixel gates explicitly stay on Chromium. Effort 21–29 dev-days; Phases 0–3 (12–16) deliver the value. (see [`178-kitesurf-render-backend-proposal.md`](./178-kitesurf-render-backend-proposal.md), [`178-kitesurf-render-backend-research.md`](./178-kitesurf-render-backend-research.md), [`178-kitesurf-render-backend-implementation-plan.md`](./178-kitesurf-render-backend-implementation-plan.md), evidence in [`kitesurf-probe-results.md`](../../operations/deployment/kitesurf-probe-results.md))
- **Polyglot Boundary Strategy — Consumers, Contracts, and Why the Core Stays PHP (174)** — proposal added 2026-11-30 (🟢 **PHASES 0–4 MERGED** — `#8539`, `#8542`, `#8543`, `#8544`; Phase 5 consolidation in review): answers "should we build a Python/TypeScript adapter for the core, or convert the core?" with **neither** — and records that a non-PHP language can only ever be a *client*, *gateway*, or *sidecar*, because hexagonal adapters are in-process PHP implementations. Verified current state: **215k LOC / 686 tools / 123 contracts** in a zero-dependency MIT `lib/core`, three working in-process PHP adapters, two JS MCP gateways (both first-party surfaces already on `2026-07-28`; the third is a third-party `mcp-wordpress` wrapper capped at `2025-11-25` by its `@modelcontextprotocol/sdk` 1.32.0 pin), a private 84-line TS client in the Astro Bridge with handshake conformance tests, and **25 npm packages** already published as `@nvdigitalsolutions/*` at `0.1.0-alpha` — with **both** first-party MCP servers already live in the official MCP Registry (bridge `2026-10-08`, gateway `isLatest` at 0.3.1 `2026-11-04`), which also proves the publish recipe Tier 3 would reuse. Gap analysis G-1…G-12: no first-party MCP **client** package (only a stdio↔HTTP relay), no MCP protocol types, no schema→type generation, no shared conformance vectors, three licences on the boundary (MIT / GPL-3.0-or-later / proprietary), a **live registry record one release behind npm** (registry says `0.1.0-alpha.4`, npm serves `alpha.5`; the drift was already shipped, so it is a channel defect rather than a future risk), and no TS surface that **authors** tools. Proposes four independently-shippable tiers — `nvoos-mcp-client` (generalised from the proven file, gated on an MIT licence decision), `nvoos-tool-types` (generated, assistant-scoped, drift-gated), a TS tool pack (the missing *author*), and a Python client that consumes the same JSON conformance vectors — with the shared kernel being **data, not code**, per the polyglot-Shared-Kernel rule. Research §3 covers the `2026-07-28` client obligations (SEP-2243 headers, `_meta`, MRTR), the v1→v2 SDK hard fork, normative `outputSchema`→`structuredContent`, registry ownership proof, contract-first codegen, and npm/PEP 621 distribution practice. **25–40 dev-days**, versus 1.5–3× a 215k-line rebuild. The **implementation plan** adds the licensing doctrine derived from the 2026-11-29 relicensing work (#8483 Laravel adapter → proprietary, #8486 `lib/forms-core` → MIT): MIT for shared kernels consumed across the licence boundary, GPL-3.0-or-later for wp.org-channel artefacts and their derivatives, proprietary for sold products — enforced by `bin/check-license-boundary.sh` + `.github/docs-scopes.json`, with SPDX headers generated rather than hand-written. It records nine recommendations (L-1…L-9), including that **no relicensing is needed for this proposal at all** (`packages/` is MIT by manifest, 24/25 packages already are, and `nvoos-astro-bridge/src/LICENSE` is already MIT), that `nvoos-mcp-bridge` must **stay** GPL because its `bin/` is byte-synced from GPL `bin/mcp-bridge.js`, and that `packages/` is currently **absent from the licence boundary gate entirely** — so the outlier is invisible and a package's `license` field is never cross-checked. Also adds the eight-artefact relicence checklist extracted from #8483. See [`174-polyglot-boundary-and-cross-language-sdk-proposal.md`](./174-polyglot-boundary-and-cross-language-sdk-proposal.md), [`174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md`](./174-polyglot-boundary-and-cross-language-sdk-implementation-plan.md))
- **Bridge Product Architecture — Forge Bridge × Astro Bridge (171)** — proposal + research + implementation plan added 2026-11-29 (docs only, **accepted 2026-11-29** — all ten owner decisions approved; implementation not started): answers whether the Astro Bridge should be the paid tier of the Forge Bridge (**no** — wp.org G5 trialware, G6 fake-service, GPL-derivative scope, buyer mismatch, and it contradicts the Forge Bridge's shipped "standalone" positioning) and whether the two form bridges should converge. The audit found **six divergences in the same ~320-line gate ladder**, two material: the Astro Bridge's rate limit is keyed by an unverified `X-Nvoos-Client-IP`/`X-Forwarded-For` header (spoofable bucket; the Forge Bridge already gates those headers behind `nvoos_forge_bridge_trusted_proxies`), and the Forge Bridge has no idempotency or body-size cap (the Astro Bridge has both). Recommends **B**: separate products (free GPL Forge on wp.org; proprietary Astro storefront runtime off-site), parity is **bidirectional**, storage stays **host-owned** (dispatch to a native form plugin vs own a `nvoos_submission` CPT), and the ladder extracts to an MIT **`lib/forms-core/`** consumed by both through adapters, with verdict-equality as the CI oracle. Security is never a paid feature (D-7) (see [`171-bridge-product-architecture-proposal.md`](./171-bridge-product-architecture-proposal.md), [`171-bridge-product-architecture-research.md`](./171-bridge-product-architecture-research.md), [`171-bridge-product-architecture-implementation-plan.md`](./171-bridge-product-architecture-implementation-plan.md))
- **NV oOS Design System — Brand Ops & WordPress.org 1.0 (169)** — proposal + research companion added 2026-11-28; **implemented and validated 2026-11-28** (addon at 1.0.1). Delivers the DTCG 2025.10 codec v2 (spec-shaped colour/dimension/composite values, aliases, `$root`/`$extends`/`$deprecated`/`$extensions`, transactional import), a runtime `theme.json`/Global Styles bridge via `wp_theme_json_data_theme`, a brand kit with JSON + printable HTML export, a shared WCAG 2.2 contrast engine (4.5:1 text / 3:1 large, border, focus; focus-ring and 44 px target tokens), a safe-by-default email wrapper (off on fresh installs; `text_only`/`fragments`/`all` modes + metadata-only send log), and the complete wp.org 1.0.1 package (readme, icons/banners, `.distignore`, PCP 0 errors, External Services, multisite uninstall, 390-msgid POT). Validation: 163 PHPUnit tests green, PHPCS 0 errors, PHP 8.1–8.4 clean, PCP 0 errors and 0 warnings, six screenshots captured — ready to submit. Appendix E records the optional-integration contract: no hard dependency on NV oOS or any other plugin; AI generation goes through the WordPress AI Client (`wp_ai_client_prompt()`) with `nvoos_nds_email_generation_provider` as the swap-in seam, and host-only surfaces (MCP tools, Paper Store) no-op without their integration. Research §5 adds the addon-opportunity scan (ship Design System first, Content Graph AI second, exclude proprietary/server-side addons) (see [`169-nvoos-design-system-wporg-brand-ops-proposal.md`](./169-nvoos-design-system-wporg-brand-ops-proposal.md), [`169-nvoos-design-system-wporg-brand-ops-research.md`](./169-nvoos-design-system-wporg-brand-ops-research.md))
- **Cross-Language Documentation Contract (166)** — proposal + research + implementation plan + **implementation added 2026-11-26** (working tree, awaiting review): extends Unix Theory **P8–P12** to TS/JS/Astro/Rust — **2,237 verified one-line SPDX insertions** across 2,247 in-scope files (0 missing, 0 wrong; generated bundles excluded), a committed scope map (`.github/docs-scopes.json`, 13 scopes, both pending products resolved as proprietary), a purpose-header ratchet (`.github/docs-budget.json`: **2,078** missing purpose statements baselined), the three Rust folder READMEs, and the `Docs Contract` workflow (self-test, scope audit, new-files-only, licence boundary, folder READMEs). Rust `missing_docs` measured **739**, above the 300 threshold, so item docs stay best-effort and crate/module docs (**153/153**) are the enforced bar. Remaining: the purpose-header burn-down (P9/P10 authoring). (see [`166-cross-language-documentation-contract-proposal.md`](./166-cross-language-documentation-contract-proposal.md), [`166-cross-language-documentation-contract-research.md`](./166-cross-language-documentation-contract-research.md), [`166-cross-language-documentation-contract-implementation-plan.md`](./166-cross-language-documentation-contract-implementation-plan.md))
- **Astro Forge — two-tier deploy model + domain topology (135)** — proposal + implementation plan added 2026-11-09, **Phases 1–6 shipped**: `deploy.runtime` (`static` | `managed`) flows profile → `deploy-config --runtime` → `mirror-push.mjs`, which writes a per-branch `deploy.json` manifest and **fails closed** when a `managed` tree has no `server.js`. The managed scaffold emits server-to-server proxy **endpoint routes** (`/api/*`, `/api/forms/submit`, `/media/*`), a token-gated `/api/revalidate`, `server.js`, `scripts/sync-deploy-tree.mjs`, and `cache: memoryCache()` + `routeRules` — deliberately **not** `src/fetch.ts`, because a custom fetch handler makes Astro skip sessions/actions/middleware/cache. Bridge: `Schema::public_origin()` / `OPTION_PUBLIC_ORIGIN` feeds `shop_defaults()` + the shop-URL allowlist. Establishes the topology rule — **WordPress is never the public origin** (`cms.<client>`; public is `ASTRO_SITE` on the mirror branch, baked from `deploy.publicOrigin ?? url`). **Phase 4 shipped**: bridge `Cache-Tag`/`Surrogate-Key` headers + a media-origin option (`cms` absolute vs `frontend` `/media/`), forge preview branches (`preview: true` → `site/<name>-preview`), and an opt-in post-push smoke check (`NVOOS_FORGE_SMOKE`). **Phase 6 shipped**: `verify --tracking` now fails on a consent default with no update path and on missing `ad_user_data`/`ad_personalization`. **Phase 2b shipped**: the SSR product route tags its response (`Astro.cache.set` behind the generated `MANAGED` flag), and `nvoos-forge-bridge` posts `{ tags }` to `/api/revalidate` on content changes — independently of the GitHub dispatch. Remaining: live collections (2c). **Phase 5 shipped**: the `nvoos_forge_local` CPT + `/nvoos-commerce/v1/local` (draft-first, governed statuses, dual-shape document), a `local` view in the `/manage` SPA with a Preview action, forge `source: 'local'` (slug-authoritative, optional `restBase`, `optional` degrades), and a token-gated preview seam — `POST /local/<id>/preview-token` → `/api/preview` (host-only cookie) → `/preview/<slug>/` (SSR, `noindex`, `no-store`, managed only; the HMAC key never leaves WordPress). `/manage` is deliberately **not** bundled into the forge template (the bridge is proprietary; D7). Also fixed in passing: the generated drift manifest was hashed before the managed rewrite (every managed site failed `npm run check`), and an omitted `frontPage` vanished from `nvoos.json` (see [`135-forge-managed-tier-domain-topology-proposal.md`](./135-forge-managed-tier-domain-topology-proposal.md), [`135-forge-managed-tier-domain-topology-implementation-plan.md`](./135-forge-managed-tier-domain-topology-implementation-plan.md))
- **Astro Forge — section vocabulary, portable design systems & agent surfaces (136)** — proposal + implementation plan added 2026-11-09, **core shipped** (678 unit + 31 e2e, `astro check` clean): adds the six section kinds real landing pages need and the forge cannot render without loss — `pricing`, `stats`, `steps`, `team`, `marquee`, `comparison` (each with a required structural-evidence rule so a band that merely mentions a price stays `feature-grid`) — plus a `data-section` kind attribute beside the existing `data-section-id` identity, gated by a new `sectionKind` fact in `lib/fact-audit.ts`. Ships `forge export-system` (tokens.css + DTCG + `<slug>.css` scoped under one root class + a `specimen.html` built from the REAL components + a provenance-bearing README), deterministic agent surfaces (`llms.txt` v2 with `.md` page variants and `rel="alternate"`/`rel="describedby"`, `MOTION.md` from `profile.design.behavior`, `presets.json`), and the structured-data rework: **drop `FAQPage`** (Google removed the rich result 2026-05-07, docs 2026-06-15) and **never emit `HowTo`** (removed 2023), add band-level `OfferCatalog`/`Person` nodes, and gate every JSON-LD number against the band's visible text (`verify --seo --structured`) per Google's stated matching rule. Explicitly refuses the reference repo's one-file/no-build model, CDN GSAP/Three.js, runtime JS motion and its aesthetic catalogue — all contradict 130/121/096/098 invariants. Source assessment: [`RayVelez27/instalanding.ai`](https://github.com/RayVelez27/instalanding.ai) (MIT) (see [`136-forge-section-vocabulary-and-agent-surfaces-proposal.md`](./136-forge-section-vocabulary-and-agent-surfaces-proposal.md), [`136-forge-section-vocabulary-and-agent-surfaces-implementation-plan.md`](./136-forge-section-vocabulary-and-agent-surfaces-implementation-plan.md))
- **Astro Forge — MCP-Driven WP→Astro Generation (096)** — proposal + research + implementation plan added 2026-10-30 (docs only, PENDING): the generator half of the Astro product line — `nvoos-astro-forge` (MCP server, ~30 `forge_*` tools) scaffolds Astro 7 frontends for any WordPress site from reusable templates (blog + WooCommerce storefront reusing 092 components), with a **loader-first architecture** (Astro Content Layer WP loader: `_fields`/`_embed` pruning, sanitized HTML rendering — no Markdown conversion, no SQLite sync engine; webhook → rebuild is the freshness loop, the funiq-bridge pattern generalized) plus the wp.org-ready companion plugin `plugins/nvoos-astro-bridge` (normalized `astro_seo` REST field, HMAC publish webhooks, single-use preview tokens). Fixes all six verified wp-astro-mcp weaknesses (plaintext creds → vault, no SSRF guard → allowlist, git-argv token leak → octokit, page-builder layout loss, Markdown OOM, Astro 6). Supersedes 092 Phase 4. Six owner decisions Q1–Q6 (see [`096-astro-forge-wp-generator-mcp-proposal.md`](./096-astro-forge-wp-generator-mcp-proposal.md), [`096-astro-forge-wp-generator-mcp-research.md`](./096-astro-forge-wp-generator-mcp-research.md), [`096-astro-forge-wp-generator-mcp-implementation-plan.md`](./096-astro-forge-wp-generator-mcp-implementation-plan.md))
- **Astro Design System + MCP Server (095)** — proposal + research + implementation plan added 2026-10-30 (docs only, PENDING): the assistant-controllable design layer for the 092 storefront — a DTCG-sourced three-layer token system (core → semantic → component) with light/dark + brand-theme files, legacy `--nv-*` aliases (zero-visual-change rollout), a CI-gated token generator, and **`nvoos-astro-mcp`**: an MCP **server** (SDK v2, protocol 2026-07-28 — the version the MCP Apps client already speaks) mounted on the storefront BFF at `/mcp` (Streamable HTTP) plus a local stdio profile, exposing ~22 design/CMS/ops tools (transactional `tokens_set`/`tokens_import_dtcg` with rollback snapshots, theme CRUD, WCAG `contrast_check`, `cms_*` wrappers over the `nvoos-commerce/v1` contract, `rebuild_trigger`) so NV oOS assistants control the Astro CMS via the existing MCP Apps subsystem. Five owner decisions Q1–Q5 (see [`095-astro-design-system-mcp-proposal.md`](./095-astro-design-system-mcp-proposal.md), [`095-astro-design-system-mcp-research.md`](./095-astro-design-system-mcp-research.md), [`095-astro-design-system-mcp-implementation-plan.md`](./095-astro-design-system-mcp-implementation-plan.md))
- **WooCommerce Checkout & Cart Enhancement (108)** — research + gap analysis + implementation plan added 2026-11-03, **all four phases shipped v1.2.17** (#7414/#7415): hardens the 106 hosted-checkout handoff to industry standard — same-site/allowlist validation for `checkoutUrl`/`cartUrl`/`returnUrl` (open-redirect closure, typed 400s), safe link attributes, ids-only payloads pinned as a security property — and records the two owner decisions: a `shop` MCP tool slice (DECISION-1) and the three-lane render pipeline with the hosted Woo checkout as the PCI boundary (DECISION-2, INV-1: no payment UI in the app). Phase 2: the Store API cart-sync proxy (variants + coupons, guest `Cart-Token` sessions). Phase 3: `returnUrl` globals + `/checkout/thanks/` + the opt-in single-use HMAC Woo SSO. Phase 4: `shop_get`/`shop_update` on `/mcp` (manager-gated, SERVER_VERSION 0.4.0 — 35 tools) (see [`108-woo-checkout-cart-enhancement-gap-analysis.md`](./108-woo-checkout-cart-enhancement-gap-analysis.md), [`108-woo-checkout-cart-enhancement-research.md`](./108-woo-checkout-cart-enhancement-research.md), [`108-woo-checkout-cart-enhancement-implementation-plan.md`](./108-woo-checkout-cart-enhancement-implementation-plan.md))
- **MCP Gateway Policy & Governance Layer (094)** — shipped 2026-10-30 (#7269, gateway 0.2.0): the five WSO2-comparison governance gaps close with a zero-dependency policy layer — W3C `traceparent` start-or-inherit propagation (upstream + log stamps), per-tool token-bucket quotas scoped `(key × site × tool)` (RFC 9558 headers, 429/`-32099`), tool/scope deny-lists, all env/Git-configured and fail-closed.
- **F&B Multi-Connection Drive Source Routing (093)** — shipped 2026-10-30 (#7263/#7266/#7268): per-table `connection_id` + `folder_id` source mapping (resolve precedence: tool override > table_map > global settings > Drive auto-fallback), per-connection token caches + source-scoped transients, `connection_id` overrides on `fnb_read_table`/`fnb_search_table`, and the Table Sources review panel (Scan & propose, tiered bulk-apply/discard) — cross-connection joins (Menu × Recipes × Supplier prices) now work.
- **Standalone SPA WordPress Login (064)** — implementation plan added 2026-10-10, **shipped v1.2.3** (#6993): the fourth auth mode for `examples/nvoos-pro-spa-vite` — an Application Password (Basic auth over REST) with `wp/v2/users/me?context=edit` validation and the real user + capabilities mounted (full admin surface, real server-side enforcement); the Basic header attaches only to the configured site origin; plugin-side fixes (`chat_transcripts_permissions_check()` nonce skip + Application Password branches in `permissions_check()`/`permissions_check_assistant_list()`); the OOS streaming-CORS fix (`emit_stream_cors_headers()`) (see [`064-standalone-spa-wordpress-login-implementation-plan.md`](./064-standalone-spa-wordpress-login-implementation-plan.md))
- **PhreshOS Pro Toolkit & Cloudways Velocity Addon (063)** — proposal + research added 2026-10-09 (#6969, docs only, 10–15 working-day effort estimate): a ~21-tool `phreshos` Pro toolkit operating a PhreshOS System from WordPress (programs, processes, logs, stores, permissions, lifecycle) over three transports (SSH CLI / HTTP bridge sidecar / local CLI) with full 7-surface registration, schedule + workflow presets, and PhreshOS docs ingestion into a Paper Store knowledge collection; plus a standalone `nvoos-cloudways-velocity` plugin wrapping the Cloudways API v2 for Cloudways Velocity (app lifecycle, deploys, env vars, domains, backups, services) with a one-shot `cwv_phreshos_deploy` GitOps starter flow. **Five decision points required** (both tracks, default-deny security model, Phase-5 Velocity pilot, mirror/wp.org path, docs-ingestion scope); open risks: Velocity runtimes list Node 22 LTS vs PhreshOS 24.15+, and `PHRESHOS_HOME` persistence across redeploys is unverified (see [`063-phreshos-pro-toolkit-cloudways-velocity-addon-proposal.md`](./063-phreshos-pro-toolkit-cloudways-velocity-addon-proposal.md), [`063-phreshos-cloudways-velocity-research.md`](./063-phreshos-cloudways-velocity-research.md))
- **Food & Beverage Management Pro Toolkit (062)** — proposal + implementation plan + Appendix A added 2026-10-08, toolkit shipped v1.2.1 (#6962): 21 `fnb_*` Pro tools behind `enable_fnb_toolkit` (default off) — deterministic metrics M-01…M-21 + Kasavana & Smith menu-engineering quadrants over a 17-table registry with Drive/CSV readers, report builder R-01…R-13, drafts-only writer; **20/20 Check-totals oracle PASS** against the demo workbook; 5 schedule + 2 workflow presets; **Phase 4 delivered v1.2.2** (#6982 — the four assistant packs A1–A4 + the `wp mcp-ai pro fnb seed-assistants` seeder); **Phases 5b/6/8/9/10 deferred** (schedule install, MCP exposure, demo dry-run — needs Drive folder IDs + service-account scoping + the DeepSeek demo-model confirmation —, native CPT/CCT storage + the `fnb_pr_*` QMS lifecycle, channel/social/booking wiring) (see [`062-food-beverage-management-pro-toolkit-proposal.md`](./062-food-beverage-management-pro-toolkit-proposal.md), [`062-food-beverage-management-pro-toolkit-implementation-plan.md`](./062-food-beverage-management-pro-toolkit-implementation-plan.md), [`062-fnb-purchase-request-approval-appendix.md`](./062-fnb-purchase-request-approval-appendix.md))
- **Transactional DTCG Token Import (058)** — proposal added 2026-10-06: the user-facing follow-up that upgrades 059's Tokenize stage — "import my Figma design" converts a Figma file into DTCG design tokens (the Design System addon's token-driven machinery as the consumer) with a transactional import contract (see [`058-nvoos-design-system-dtcg-token-import-proposal.md`](./058-nvoos-design-system-dtcg-token-import-proposal.md))
- **SPA Toolkit Figma Design-File System (057)** — proposal added 2026-10-06, **parked by decision — kept as reference**: the 23-surface Figma design-file registry for the SPA toolkit family with tiered waves (see [`057-spa-toolkit-figma-design-file-proposal.md`](./057-spa-toolkit-figma-design-file-proposal.md))
- **ECC-Inspired Agent-Harness Enhancements (056)** — proposal + implementation plan added 2026-10-05, shipped v1.1.97 (#6912): six inert-by-default harness features grounded in FrugalGPT cascades, 2026 LLM-as-judge standards, OWASP LLM Top 10 2026, and tiered-memory literature — P1 cascade model routing on both engines (framework-core `CascadeRouter` + legacy `WP_MCP_AI_Cascade_Executor` gate with Pro Jev classifier wiring), P2 `run_assistant_eval` (+1 base), P3 hook profiles, P4 `scan_assistant_security` (+1 base), P5 the session distiller's canonical `wp_mcp_ai_memory_stored` event, P6 `suggest_workflows_from_history` (+1 Pro); ECC MIT attribution in `CREDITS.md` (see [`056-ecc-inspired-harness-enhancements.md`](./056-ecc-inspired-harness-enhancements.md), [`056-ecc-inspired-harness-enhancements-implementation-plan.md`](./056-ecc-inspired-harness-enhancements-implementation-plan.md))
- **NV oOS MCP Gateway — Public Fleet MCP on Cloudways Velocity (055)** — proposal + plan added 2026-10-05: `addons/mcp-gateway/` (media-worker anatomy) as a streamable-HTTP MCP aggregating proxy at `mcp.nvoos.pro` — public API-key auth, per-key site bindings, `<site-slug>.<tool>` namespacing, fail-closed config, subtree mirror to `nvdigitalsolutions/nvoos-mcp-gateway`, Velocity deploy guide, and directory submissions (mcpservers.org, mcp.directory, pulsemcp, official MCP Registry) (see [`055-nvoos-mcp-gateway-proposal.md`](./055-nvoos-mcp-gateway-proposal.md), [`055-nvoos-mcp-gateway-implementation-plan.md`](./055-nvoos-mcp-gateway-implementation-plan.md))
- **NV oOS MCP Bridge as npx Package (054)** — plan added 2026-10-05: package `bin/mcp-bridge.js` + `bin/mcp-bridge-ssh.js` as `@nvdigitalsolutions/nvoos-mcp-bridge` on the public npm registry (`npx -y` zero-config), byte-identity sync from `bin/`, CI drift gate, Docker + MCP Inspector validation, and the Fleet Operator Zed `context_servers` config generator (see [`054-nvoos-mcp-bridge-npx-implementation-plan.md`](./054-nvoos-mcp-bridge-npx-implementation-plan.md))
- **MCP Registry & Directory Publishing (061)** — proposal + implementation plan added 2026-10-08: publish the shipped `@nvdigitalsolutions/nvoos-mcp-bridge` npx package to the **official MCP Registry** (`io.github.nvdigitalsolutions/nvoos-mcp-bridge`, stdio/npm, `mcpName` ownership marker) and the community directories (mcpservers.org, awesome-mcp-servers, plus the registry-crawling directories that pick the entry up automatically). **Phase 2 executed 2026-10-08**: `0.1.0-alpha.4` published to npm via the existing workflow (`--ref alpha-working`; run 37735273749), `mcpName` marker live, `latest` dist-tag moved, and the published tarball smoke-tested against the local dev site. **Bridge registry entry published 2026-10-08** — `mcp-publisher` device-flow login + publish; `io.github.nvdigitalsolutions/nvoos-mcp-bridge@0.1.0-alpha.4` is `active`/`isLatest` on `registry.modelcontextprotocol.io`. Remaining: the gateway `remotes` publish (D6 + `ideabits` 401 fix), CI OIDC (Phase 4), directory submissions (Phase 5); the fleet-gateway `remotes` draft (`addons/mcp-gateway/server.json`) landed, publish gated on decision D6 (see [`061-mcp-registry-publishing-proposal.md`](./061-mcp-registry-publishing-proposal.md), [`061-mcp-registry-publishing-implementation-plan.md`](./061-mcp-registry-publishing-implementation-plan.md))
- **SSE Stream Hardening — Long-Run Offload (Phase 4b)** — proposal added 2026-10-04 (#6879): Phase 4a shipped (inter-step SSE keepalive comment frames at four chat-stream boundaries via `send_sse_keepalive()` — idle-read timeouts no longer reset long agentic streams); Phase 4b designs the deadline-triggered offload for single tool calls longer than the proxy timeout (~75 s threshold, continuation snapshot + Action Scheduler worker + `chat:resumed` frame buffer delivery) (see [`sse-stream-hardening-long-run-offload-proposal.md`](./sse-stream-hardening-long-run-offload-proposal.md))
- **MCP Apps as a Remote Sites Connection Type (041)** — Phases 0–2 implemented (2026-09-24): `mcp_server` Remote Sites connection type with encrypted central credentials, JSON-RPC Test/Discover, and per-assistant `connection_ref` reference mode (decrypt-on-use, import-ref validation); restricted-host enforcement and activity logging partial. Remaining: server-card discovery, full admin OAuth flow, adopt-into-Remote-Sites flow (see [`041-mcp-apps-remote-sites-connection-type.md`](./041-mcp-apps-remote-sites-connection-type.md))
- **TypeSafe Jev Enhancements (040)** — fidelity fixes (noul criteria, structured fields, retry, OpenRouter model normalization, `min_confidence`), new tools/services (`typesafe_guardrail`, `typesafe_rerank`, decision evals, skill selection, citation checking), and cost/reach work (decision cache, token estimation, gateway access) — **Phases 0–2 implemented (PR #6747)**: fidelity fixes, the base `typesafe_guardrail` + the `mcp-ai-wpoos-jev-decisions` bundled skill, and the Pro guardrail/citation/rerank/eval/skill-select set; Phase 3 cost/docs work plus the extraction tools and the CG port cluster remain deferred (see [`040-typesafe-jev-enhancements.md`](./040-typesafe-jev-enhancements.md))
- **Content Graph Visual Experience System** — Theme engine, icons, legend, minimap, edge styling, Appearance tab implemented on branch `content-graph-visual-experience-104` (plugin v1.0.4; PR pending) (see [`034-nvoos-content-graph-visual-experience-enhancement.md`](./034-nvoos-content-graph-visual-experience-enhancement.md))
- **Cross-Platform Extraction Phase 3** — ~22% tool migration (43/195 base); Pro tools pending
- **Laravel-Scale Deployment Architecture** — Central Octane orchestrator proposal under review (see [`laravel-scale-deployment-architecture.md`](./laravel-scale-deployment-architecture.md))
- **Graphify Release Readiness** — Plugin Check compliance audit in progress (see [`nvoos-graphify-release-readiness.md`](./nvoos-graphify-release-readiness.md))
- **WordPress Integration Enhancement** — 42-82% complete
- **Ralph Wiggum CCT Orchestration** — Awaiting implementation resources

### ⏳ Deferred / Parked
- **Firefly III Integration** — Defer to post-v2.0.0
- **Bitwarden/Vaultwarden Integration** — Defer to post-v2.0.0
- **WP Native Password Manager** — Defer
- **WebLLM Phases 4-8** — Park as Future Research
- See [`proposals-retirement-log.md`](./proposals-retirement-log.md) for full retirement decisions.

For detailed status of all proposals, see [PROPOSALS_COMPLETION_STATUS.md](PROPOSALS_COMPLETION_STATUS.md).

---

## 🌟 NEW: Pro Plugin Enhancement - Slash Commands & Workflow Automation

**Status:** 📋 PROPOSAL - Industry Research-Based Enhancement  
**Date:** February 2, 2026  
**Investment:** 16 weeks (4 months), 2-3 developers + 1 designer  
**Documentation:** ~88KB across 3 comprehensive documents  
**Inspired By:** [OpenClaw](https://github.com/openclaw/openclaw) & [awesome-slash](https://github.com/avifenesh/awesome-slash)

**Quick Start: [PRO_PLUGIN_ENHANCEMENT_SLASH_COMMANDS.md](./PRO_PLUGIN_ENHANCEMENT_SLASH_COMMANDS.md)** (30 min read)

### What Is This?

A transformative enhancement to the NV oOS Pro Plugin that introduces **Slash Commands** and **Advanced Workflow Automation** capabilities inspired by cutting-edge AI automation frameworks like OpenClaw (local-first AI assistant) and awesome-slash (AI-powered workflow automation). This transforms the Pro Plugin from a toolkit-based system into an intelligent, autonomous workflow orchestration platform.

### Key Documents

1. **[PRO_PLUGIN_ENHANCEMENT_SLASH_COMMANDS.md](./PRO_PLUGIN_ENHANCEMENT_SLASH_COMMANDS.md)** (37KB)
   - Complete proposal and technical specifications
   - 7 slash commands detailed (/next-task, /ship, /clean-content, /optimize-perf, /sync-docs, /audit-site, /workflow)
   - Workflow orchestration engine architecture
   - Persistent memory system design
   - 16-week implementation roadmap

2. **[PRO_PLUGIN_ENHANCEMENT_VISUAL_GUIDE.md](./PRO_PLUGIN_ENHANCEMENT_VISUAL_GUIDE.md)** (32KB)
   - System architecture diagrams
   - Command flow visualizations
   - Workflow execution processes
   - Memory management architecture
   - Performance comparisons (before/after)
   - UI mockups and dashboards

3. **[PRO_PLUGIN_ENHANCEMENT_CHECKLIST.md](./PRO_PLUGIN_ENHANCEMENT_CHECKLIST.md)** (20KB)
   - Detailed implementation checklist (6 phases)
   - Week-by-week breakdown
   - Success criteria
   - Risk management
   - Post-launch roadmap

### What's Proposed

**7 Slash Commands:**
- `/next-task` - Autonomous task manager (task-to-production automation)
- `/ship` - Content publishing workflow (review, optimize, publish, monitor)
- `/clean-content` - Content quality assurance (3-phase detection: HIGH/MEDIUM/LOW certainty)
- `/optimize-perf` - Site performance analysis (10-phase investigation)
- `/sync-docs` - Documentation maintenance (drift detection, auto-updates)
- `/audit-site` - Comprehensive site audit (security, SEO, performance, content, accessibility)
- `/workflow` - Custom workflow builder and management

**Workflow Orchestration Engine:**
- YAML-based workflow definitions
- Multi-agent coordinator (parallel & sequential execution)
- State machine (FSM) with 8 states
- Task queue with priority support
- Dependency resolution and critical path analysis
- Human-in-the-Loop (HitL) checkpoints

**Persistent Memory System:**
- Short-term memory (recent messages, current context, active tasks)
- Long-term memory (user preferences, learned patterns, successful workflows)
- Semantic memory (embeddings, entity memory, vector search)
- Context-aware retrieval and relevance ranking

**Content Quality Tools (WordPress-Specific):**
- 3-phase detection pipeline (Regex → Analysis → AI Review)
- Certainty-graded findings (HIGH/MEDIUM/LOW)
- Auto-fix capabilities for high-certainty issues
- Comprehensive reporting

### Why This Matters

**Industry Context:**
- **OpenClaw**: Local-first AI assistant with multi-channel integration, persistent context, programmable workflows, and proactive autonomous agents
- **awesome-slash**: AI-powered workflow automation with slash commands, multi-phase detection, CI/CD integration, and code artifact cleanup
- **2026 Best Practices**: Multi-agent orchestration, modular architecture, HitL for critical decisions, contextual reasoning

**Expected Improvements:**
- ⚡ Time savings: 95% reduction for common workflows (e.g., publish 10 posts: 7.5h → 20 min)
- 💰 Cost reduction: 85% for manual content operations
- ✨ Quality improvement: 40% better consistency and accuracy
- 🚀 User adoption: Industry-first slash commands for WordPress
- 🎯 Competitive advantage: Most advanced AI automation platform for WordPress

### Timeline & Investment

**Full Implementation (16 weeks):**
- Phase 1: Foundation (2 weeks) - Command parser, chat integration, WP-CLI
- Phase 2: Core Commands (3 weeks) - /next-task, /ship, /clean-content
- Phase 3: Workflow Engine (4 weeks) - YAML parser, state machine, multi-agent coordinator
- Phase 4: Advanced Features (3 weeks) - Memory system, /optimize-perf, /audit-site
- Phase 5: UI & Integration (2 weeks) - Workflow builder, monitoring dashboard
- Phase 6: Testing & Documentation (2 weeks) - Comprehensive testing, docs, videos

**Team:** 2-3 developers + 1 designer  
**Total Effort:** 640 hours (16 weeks × 40 hours)  
**Expected ROI:** Market leadership, increased Pro subscriptions (30-50% growth), reduced support burden

### Next Steps

1. Review proposal document (30 min)
2. Review visual guide and checklist (20 min)
3. Schedule stakeholder decision meeting
4. Approve budget and timeline
5. Allocate resources and begin Phase 1

---

## 🌟 Toolkit Enhancement & Multi-Agent System Review

**Status:** 📋 PROPOSAL - Comprehensive Enhancement Proposal  
**Date:** January 30, 2026  
**Investment:** 12 weeks (or 1-week MVP), 1 developer + 0.5 writer  
**Documentation:** ~150KB across 5 comprehensive documents

**Quick Start: [TOOLKIT_ENHANCEMENT_EXECUTIVE_SUMMARY.md](./TOOLKIT_ENHANCEMENT_EXECUTIVE_SUMMARY.md)** (10 min read)

### What Is This?

A comprehensive research-based proposal to reorganize 301+ tools into 12 functional toolkits, define 8 multi-agent team patterns, and create 24 new professional playbooks. Addresses current pain points where users are overwhelmed by tool choices and 70% of tools go undiscovered.

### Key Documents

1. **[TOOLKIT_ENHANCEMENT_EXECUTIVE_SUMMARY.md](./TOOLKIT_ENHANCEMENT_EXECUTIVE_SUMMARY.md)** (13KB)
   - High-level overview for decision makers
   - ROI projections ($30K-$50K annual value)
   - 3 implementation options (12-week full, 1-week MVP, phased)
   - Industry best practices alignment

2. **[TOOLKIT_ENHANCEMENT_PROPOSAL.md](./TOOLKIT_ENHANCEMENT_PROPOSAL.md)** (54KB)
   - Complete technical specifications
   - 12 functional toolkits detailed
   - 8 multi-agent patterns with examples
   - 24 new professional playbooks
   - Implementation roadmap (12 weeks)

3. **[TOOLKIT_QUICK_REFERENCE.md](./TOOLKIT_QUICK_REFERENCE.md)** (16KB)
   - Implementation checklists
   - Quick lookup tables
   - MVP fast-track (1 week)
   - Success metrics dashboard

4. **[TOOLKIT_ENHANCEMENT_VISUAL_GUIDE.md](./TOOLKIT_ENHANCEMENT_VISUAL_GUIDE.md)** (30KB)
   - Before/after architecture diagrams
   - Multi-agent pattern flowcharts
   - Impact metrics visualizations
   - Gantt charts and timelines

5. **[PLAYBOOK_TEMPLATE.md](./PLAYBOOK_TEMPLATE.md)** (18KB)
   - Template for creating new playbooks
   - Includes all required sections
   - Examples and best practices

### What's Proposed

**12 Functional Toolkits:**
1. Content & Publishing (45 tools) - Orchestrator pattern
2. Media Processing (30 tools) - Sequential pattern
3. Data & Analytics (28 tools) - Peer-to-Peer pattern
4. E-Commerce & Business (32 tools) - Orchestrator pattern
5. Developer & Technical (24 tools) - Skill Router pattern
6. Security & Compliance (12 tools) - Layered Defense pattern
7. Research & Discovery (18 tools) - Orchestrator pattern
8. Geospatial & Location (8 tools) - Event-Driven pattern
9. Workflow & Automation (16 tools) - Hierarchical pattern
10. Communication & Outreach (14 tools) - Orchestrator pattern
11. Integration & External Services (22 tools) - Service Mesh pattern
12. AI & Model Management (18 tools) - Experimentation pattern

**8 Multi-Agent Patterns:**
- Orchestrator (Supervisor) ⭐ Most common - for content, e-commerce, communication
- Sequential Pipeline - for media processing, data transformation
- Peer-to-Peer Collaboration - for brainstorming, analysis
- Skill Router - for support systems, triage
- Layered Defense - for security, compliance
- Event-Driven Response - for real-time monitoring
- Hierarchical Orchestrator - for complex workflows
- Experimentation Pipeline - for AI/ML testing

**24 New Professional Playbooks:**
- High Priority (8): Data Scientist, E-Commerce Manager, Security Analyst, Integration Specialist, Content Strategist, ML Engineer, Disaster Coordinator, Media Manager
- Medium Priority (8): Email Marketer, Automation Engineer, Technical Writer, Video Producer, BI Analyst, Product Manager, Social Media Manager, Librarian
- Lower Priority (8): Cloud Architect, QA Engineer, UX Researcher, Event Coordinator, SEO Specialist, MLOps, Compliance Officer, Customer Success

### Why This Matters

**Current Problems:**
- ❌ 301+ tools in flat structure = user overwhelm
- ❌ 70% of tools never discovered
- ❌ Only 12% profession coverage (25 of 204 professions)
- ❌ 30% tool discovery rate
- ❌ High support burden

**Expected Improvements:**
- ✅ Tool discovery: 30% → 80% (+167%)
- ✅ Profession coverage: 12% → 40% (+233%)
- ✅ Tool utilization: 30% → 70% (+133%)
- ✅ Support tickets: -60% reduction
- ✅ Time to find tool: -50% reduction

### Research Foundation

Based on 2025-2026 industry best practices from:
- **OpenAI** - Agent design patterns and tool organization
- **Microsoft Azure** - Multi-agent orchestration frameworks
- **Salesforce Agentforce** - Professional persona development
- **Google Cloud** - Agentic AI system architecture
- **LangChain**, **AutoGen**, **CrewAI** - Multi-agent frameworks

### Timeline & Investment

**Option 1: Full Implementation (12 weeks)**
- Duration: 12 weeks (3 phases)
- Team: 1 developer + 0.5 technical writer
- Investment: Internal resources (~$0)
- Expected ROI: $30K-$50K/year

**Option 2: MVP (1 week)**
- Duration: 1 week
- Result: 80% of value with 8% of effort
- Quick win approach

**Option 3: Phased**
- Phase 1 only (4 weeks): Foundation
- Evaluate before committing to Phases 2-3

### Next Steps

1. Review executive summary (10 min)
2. Review full proposal if needed (40 min)
3. Schedule stakeholder decision meeting
4. Choose implementation path (full/MVP/phased)
5. Allocate resources and begin implementation

---

## 🌟 NEW: Firefly III Personal Finance Integration

**Status:** 📋 PROPOSAL - Awaiting Stakeholder Review  
**Date:** January 29, 2026  
**Investment:** 2-3 months, 2 developers  
**Documentation:** ~56KB across 2 comprehensive documents

**Quick Start: [FIREFLY-III-EXECUTIVE-SUMMARY.md](./FIREFLY-III-EXECUTIVE-SUMMARY.md)** (10 min read)

### What Is This?

A comprehensive proposal to integrate **Firefly III** (open-source personal finance manager) with NV oOS, enabling AI-powered financial management through natural language conversations. Users can track expenses, monitor budgets, analyze spending patterns, and get financial insights via AI assistants.

### Key Documents

1. **[FIREFLY-III-EXECUTIVE-SUMMARY.md](./FIREFLY-III-EXECUTIVE-SUMMARY.md)** (12KB)
   - High-level overview for decision makers
   - Business case and ROI projections ($40k-$75k investment, 15-20% Pro growth)
   - 3 decision options (Approve/Pilot/Defer)
   - Quick comparison with alternatives

2. **[FIREFLY-III-INTEGRATION-PROPOSAL.md](./FIREFLY-III-INTEGRATION-PROPOSAL.md)** (44KB)
   - Complete technical specifications
   - 10 AI-powered finance tools
   - OAuth 2.0 integration architecture
   - Security considerations and compliance
   - 10+ detailed use cases
   - 5 implementation phases (2-3 months)
   - Testing strategy and success metrics

### What's Proposed

**10 New Personal Finance AI Tools:**
- `firefly_get_transactions` - Retrieve and filter transactions
- `firefly_create_transaction` - Add expenses/income
- `firefly_get_budgets` - Budget tracking and analysis
- `firefly_get_accounts` - Account balances and overview
- `firefly_get_categories` - Spending by category
- `firefly_get_bills` - Bill tracking and reminders
- `firefly_get_reports` - Financial summaries
- `firefly_search_transactions` - Transaction search
- `firefly_analyze_spending` - AI spending insights
- `firefly_budget_insights` - Budget recommendations

**3 Pre-Built Assistants:**
- Personal Finance Assistant
- Budget Accountability Coach
- Quick Expense Logger

### Why Firefly III?

- ✅ **Open Source & Free:** No licensing costs, MIT license
- ✅ **Privacy-First:** Self-hosted, user controls data
- ✅ **Excellent API:** Comprehensive REST API v2
- ✅ **Personal Finance Focus:** Purpose-built for individuals
- ✅ **WordPress Alignment:** Same philosophy (open-source, self-hosted)

### Timeline & Investment

- **Duration:** 2-3 months (9-13 weeks)
- **Team:** 2 developers + QA + writer
- **Investment:** $40k-$75k development
- **Expected ROI:** 15-20% increase in Pro subscriptions
- **Break-Even:** 6-9 months

### Next Steps

1. Review executive summary (10 min)
2. Review full proposal if needed (30 min)
3. Schedule stakeholder decision meeting
4. Approve, pilot, or defer
5. If approved: Allocate resources and begin Phase 1

---

## 🌟 WordPress Core Integration Enhancement

**Status:** ✅ PROPOSAL COMPLETE - READY FOR STAKEHOLDER REVIEW  
**Date:** January 29, 2026  
**Investment:** 16-20 weeks, 2-3 developers  
**Documentation:** ~390KB across 5 comprehensive documents

**Quick Start: [WORDPRESS_INTEGRATION_EXECUTIVE_SUMMARY.md](./WORDPRESS_INTEGRATION_EXECUTIVE_SUMMARY.md)** (15 min read)

### What Is This?

A comprehensive proposal to transform NV oOS from an excellent AI plugin into a **WordPress-native AI platform** with 18 new WordPress-integrated AI tools, based on 100% WordPress.org compliance achievements and extensive industry research.

### Key Documents

1. **[WORDPRESS_INTEGRATION_EXECUTIVE_SUMMARY.md](./WORDPRESS_INTEGRATION_EXECUTIVE_SUMMARY.md)** (43KB)
   - High-level overview for executives
   - Investment analysis and ROI projections
   - Phase-by-phase breakdown
   - Success metrics and risk analysis

2. **[WORDPRESS_CORE_INTEGRATION_VISUAL_ROADMAP.md](./WORDPRESS_CORE_INTEGRATION_VISUAL_ROADMAP.md)** (97KB)
   - Visual timeline (16-20 weeks)
   - Priority matrix (High/Medium/Low)
   - Success metrics dashboard
   - Risk management strategies

3. **[WORDPRESS_CORE_INTEGRATION_IMPLEMENTATION_CHECKLIST.md](./WORDPRESS_CORE_INTEGRATION_IMPLEMENTATION_CHECKLIST.md)** (70KB)
   - 150+ implementation tasks
   - 8 phases with time estimates
   - Priority classifications
   - Success criteria per phase

4. **[WORDPRESS_CORE_INTEGRATION_ENHANCEMENT_PROPOSAL.md](./WORDPRESS_CORE_INTEGRATION_ENHANCEMENT_PROPOSAL.md)** (95KB)
   - Complete technical specifications
   - 18 new WordPress-native AI tools
   - Gutenberg blocks and WP-CLI commands
   - Developer APIs and hooks

5. **[WORDPRESS_BEST_PRACTICES_INTEGRATION.md](./WORDPRESS_BEST_PRACTICES_INTEGRATION.md)** (82KB)
   - Industry standards (2024-2026)
   - OWASP Top 10 security compliance
   - Performance optimization patterns
   - Testing standards (85%+ coverage)

### What's Proposed

**18 New WordPress-Native AI Tools:**
- 4 Content Management tools (auto-categorize, internal links, freshness checker, excerpts)
- 3 SEO & Performance tools (schema markup, Core Web Vitals, meta descriptions)
- 4 User & Security tools (behavior analysis, comment moderation, security audit, compatibility)
- 2 Media tools (bulk alt text, library organizer)
- 3 Gutenberg Blocks + 1 Sidebar Panel
- 5 WP-CLI Command Groups

**Research-Backed:**
- 20+ authoritative sources consulted
- WordPress.org 2024 requirements (2FA, Plugin Check)
- OWASP Top 10 security standards
- Performance optimization patterns
- Modern React/Gutenberg patterns

### Timeline & Investment

- **Duration:** 16-20 weeks (4-5 months)
- **Team:** 2-3 developers + 1 QA + 1 writer
- **Effort:** 153.5 days (parallelizable)
- **Expected ROI:** 10,000+ installs year 1, 4.8+ rating

### Next Steps

1. Review executive summary
2. Schedule stakeholder meeting
3. Approve budget and timeline
4. Assemble development team
5. Begin Phase 1 implementation

---

## 📋 How to Use This Directory

### Proposal Status Legend

- ✅ **IMPLEMENTED** - Feature is complete and in production
- ⏳ **ACTIVE** - Proposal approved, implementation in progress
- 🔮 **PENDING** - Awaiting stakeholder decision or resources
- 📚 **REFERENCE** - Background research or comparison document
- 🗄️ **ARCHIVED** - Historical record, implementation complete

---

## 🎯 Consolidated Status Documents (Read These First)

These are the primary status documents that consolidate multiple related files:

### 1. DeepSeek V4 Orchestration
**Status:** ⏳ ACTIVE (85-90% Complete)  
**Primary Document:** [DEEPSEEK-V4-STATUS-AND-ROADMAP.md](DEEPSEEK-V4-STATUS-AND-ROADMAP.md)

Multi-agent orchestration system with Planner, Executor, and Critic roles.

**Key Info:**
- Phase 1: 85-90% complete, 13-17 hours remaining
- Profession CPT fully orchestrated
- Agent coordination tools implemented
- Data seeding needed (Phase 1B)

**Supporting Docs:**
- [DEEPSEEK-V4-ORCHESTRATION-ENHANCEMENTS.md](DEEPSEEK-V4-ORCHESTRATION-ENHANCEMENTS.md) - Original proposal
- [DEEPSEEK-V4-IMPLEMENTATION-BEST-PRACTICES.md](DEEPSEEK-V4-IMPLEMENTATION-BEST-PRACTICES.md) - Best practices
- [DEEPSEEK-V4-QUICK-REFERENCE.md](DEEPSEEK-V4-QUICK-REFERENCE.md) - Quick reference
- [DEEPSEEK-V4-COMPARISON.md](DEEPSEEK-V4-COMPARISON.md) - Feature comparison
- [DEEPSEEK-V4-INTEGRATION-DIAGRAM.md](DEEPSEEK-V4-INTEGRATION-DIAGRAM.md) - Architecture diagrams
- [DEEPSEEK-V4-PHASE-1B-RESEARCH.md](DEEPSEEK-V4-PHASE-1B-RESEARCH.md) - Data seeding plan
- [DEEPSEEK-V4-LOAD-BALANCER-LITTLES-LAW.md](DEEPSEEK-V4-LOAD-BALANCER-LITTLES-LAW.md) - Phase 2 load balancing
- [DEEPSEEK-V4-SEEDER-STATUS.md](DEEPSEEK-V4-SEEDER-STATUS.md) - Seeding requirements
- [DEEPSEEK-V4-ACTUAL-STATUS.md](DEEPSEEK-V4-ACTUAL-STATUS.md) - ⚠️ DEPRECATED (use STATUS-AND-ROADMAP)
- [DEEPSEEK-V4-IMPLEMENTATION-STATUS.md](DEEPSEEK-V4-IMPLEMENTATION-STATUS.md) - ⚠️ DEPRECATED (use STATUS-AND-ROADMAP)
- [DEEPSEEK-V4-EXECUTIVE-SUMMARY.md](DEEPSEEK-V4-EXECUTIVE-SUMMARY.md) - ⚠️ DEPRECATED (use STATUS-AND-ROADMAP)

---

### 2. WebLLM Enhancement
**Status:** ✅ PHASES 1-3 IMPLEMENTED, Phases 4-8 Pending Approval  
**Primary Document:** [WEBLLM-ROADMAP-AND-STATUS.md](WEBLLM-ROADMAP-AND-STATUS.md)

Browser-based AI inference with tool calling support.

**Key Info:**
- Phases 1-3: Complete (Tool calling, Transformers.js, LangChain)
- Phases 4-8: Pending (Web Workers, Service Workers, etc.)
- Estimated 80-120 hours for remaining phases
- Recommendation: Approve Phases 4-5 for better UX

**Supporting Docs:**
- [WEB-LLM-NPM-ENHANCEMENT-PROPOSAL.md](WEB-LLM-NPM-ENHANCEMENT-PROPOSAL.md) - Detailed technical proposal
- [WEB-LLM-ENHANCEMENT-EXECUTIVE-SUMMARY.md](WEB-LLM-ENHANCEMENT-EXECUTIVE-SUMMARY.md) - Executive summary
- [WEB-LLM-ENHANCEMENT-ROADMAP-VISUAL.md](WEB-LLM-ENHANCEMENT-ROADMAP-VISUAL.md) - Visual roadmap
- [WEB-LLM-IMPLEMENTATION-PHASE-1.md](WEB-LLM-IMPLEMENTATION-PHASE-1.md) - Phase 1-3 implementation
- [WEB-LLM-README.md](WEB-LLM-README.md) - User documentation
- [WEBLLM-IMPLEMENTATION-STATUS.md](WEBLLM-IMPLEMENTATION-STATUS.md) - ⚠️ DEPRECATED (use ROADMAP-AND-STATUS)
- [FUTURE_SERVICE_WORKER_SUPPORT.md](FUTURE_SERVICE_WORKER_SUPPORT.md) - Phase 5 Service Worker details

---

### 3. Playwright Web Browser Pro Tool
**Status:** ✅ IMPLEMENTED & COMPLETE  
**Primary Document:** [PLAYWRIGHT-WEB-BROWSER-PRO-TOOL-STATUS.md](PLAYWRIGHT-WEB-BROWSER-PRO-TOOL-STATUS.md)

Browser automation and interaction for Pro addon.

**Key Info:**
- Pro tool: `web_browser`
- External Playwright service + HTTP fallback
- Screenshots, PDFs, form filling, JS execution
- Production ready

**Supporting Docs:**
- [PLAYWRIGHT_INTEGRATION_EVALUATION.md](PLAYWRIGHT_INTEGRATION_EVALUATION.md) - Technical evaluation
- [PLAYWRIGHT_SERVICE_IMPLEMENTATION.md](PLAYWRIGHT_SERVICE_IMPLEMENTATION.md) - Implementation details
- [PLAYWRIGHT_SERVICE_REFERENCE.md](PLAYWRIGHT_SERVICE_REFERENCE.md) - API reference
- [WEB_BROWSER_PRO_TOOL_SUMMARY.md](WEB_BROWSER_PRO_TOOL_SUMMARY.md) - ⚠️ DEPRECATED (use STATUS)
- [WEB_BROWSER_IMPLEMENTATION_COMPLETE.md](WEB_BROWSER_IMPLEMENTATION_COMPLETE.md) - ⚠️ DEPRECATED (use STATUS)

---

### 4. Firefly III Personal Finance Integration
**Status:** 📋 PROPOSAL - Awaiting Stakeholder Review  
**Primary Document:** [FIREFLY-III-INTEGRATION-PROPOSAL.md](FIREFLY-III-INTEGRATION-PROPOSAL.md)

AI-powered personal finance management via Firefly III integration.

**Key Info:**
- 10 finance tools for expense tracking, budgets, reports
- OAuth 2.0 + Personal Access Token authentication
- Estimated 2-3 months, $40k-$75k investment
- 15-20% projected Pro subscription increase
- Pro addon feature
- Decision required to proceed

**Supporting Docs:**
- [FIREFLY-III-EXECUTIVE-SUMMARY.md](FIREFLY-III-EXECUTIVE-SUMMARY.md) - Executive decision document

---

### 5. Bitwarden/Vaultwarden Integration
**Status:** 🔮 PENDING - Awaiting Stakeholder Decision  
**Primary Document:** [BITWARDEN-VAULTWARDEN-INTEGRATION-PROPOSAL.md](BITWARDEN-VAULTWARDEN-INTEGRATION-PROPOSAL.md)

Password management via Vaultwarden integration.

**Key Info:**
- Recommendation: Vaultwarden integration (NOT native build)
- Estimated 2-3 months implementation
- Pro addon feature
- Decision required to proceed

**Supporting Docs:**
- [BITWARDEN-INTEGRATION-PRO-FEATURE.md](BITWARDEN-INTEGRATION-PRO-FEATURE.md) - Detailed integration proposal
- [BITWARDEN-SERVER-WORDPRESS-IMPLEMENTATION.md](BITWARDEN-SERVER-WORDPRESS-IMPLEMENTATION.md) - Native implementation analysis
- [BITWARDEN-EXECUTIVE-SUMMARY.md](BITWARDEN-EXECUTIVE-SUMMARY.md) - ⚠️ DEPRECATED (use INTEGRATION-PROPOSAL)
- [WP-NATIVE-PASSWORD-MANAGER-PLAN.md](WP-NATIVE-PASSWORD-MANAGER-PLAN.md) - Alternative (NOT recommended)

---

### 5. Ralph Wiggum Task Orchestration
**Status:** ⏳ ACTIVE - Ready for Implementation, Awaiting Resources  
**Primary Document:** [RALPH-WIGGUM-CCT-ORCHESTRATION.md](RALPH-WIGGUM-CCT-ORCHESTRATION.md)

Autonomous AI development loops with intelligent exit detection.

**Key Info:**
- Pattern for autonomous task iteration
- 13 new Pro tools proposed
- CCT integration recommended
- Estimated 80-120 hours (2-3 months)
- High priority, strong synergy with DeepSeek V4

**Supporting Docs:**
- [RALPH-WIGGUM-QUICK-REFERENCE.md](RALPH-WIGGUM-QUICK-REFERENCE.md) - Pattern overview
- [RALPH-WIGGUM-TASK-ORCHESTRATION-IMPLEMENTATION.md](RALPH-WIGGUM-TASK-ORCHESTRATION-IMPLEMENTATION.md) - Implementation plan
- [RALPH-REQUIREMENTS-CLARIFICATION.md](RALPH-REQUIREMENTS-CLARIFICATION.md) - Requirements analysis
- [RALPH-RESEARCH-AND-DATA-COMPILATION.md](RALPH-RESEARCH-AND-DATA-COMPILATION.md) - Research
- [CCT-INTEGRATION-RALPH-ENHANCEMENT.md](CCT-INTEGRATION-RALPH-ENHANCEMENT.md) - ⚠️ DEPRECATED (use CCT-ORCHESTRATION)
- [CLI-INTEGRATION-STRATEGY.md](CLI-INTEGRATION-STRATEGY.md) - Optional CLI integration

---

## 📚 Individual Proposals & Research

### Project Management & Toolkits
- [PROJECT-MANAGEMENT-UPGRADE-VS-NEW-TOOLKIT.md](PROJECT-MANAGEMENT-UPGRADE-VS-NEW-TOOLKIT.md) - 📚 Decision analysis

### Performance & Optimization
- [PLUGIN_SIZE_REDUCTION_RESEARCH.md](PLUGIN_SIZE_REDUCTION_RESEARCH.md) - 📚 Size optimization research
- [CHAT_PRELOAD_CONNECTIONS_ENHANCEMENT.md](CHAT_PRELOAD_CONNECTIONS_ENHANCEMENT.md) - 🔮 Performance enhancement

### Technical Implementation
- [193-canvas-studio-proposal.md](193-canvas-studio-proposal.md) - 🎨 Canvas Studio: layer-based, mask-first, provenance-native AI image editor on Nano Banana 3 (`gemini-nano-banana-3`), hosted as a `canvas-studio` mode in media-studio
- [193-canvas-studio-research.md](193-canvas-studio-research.md) - 🎨 Research: verified Interactions API contract, Nano Banana 3 capability/limits/pricing, C2PA/EU AI Act, competitive scan, and Excalidraw/Frappe/Penpot/ComfyUI/SAM evaluation
- [193-canvas-studio-implementation-plan.md](../plans/193-canvas-studio-implementation-plan.md) - 🎨 Implementation plan: W0–W8, 15-PR sequence, mask/upscale validation matrix, feature flags, and definition of done
- [179-cognition-local-builder-profile-proposal.md](179-cognition-local-builder-profile-proposal.md) - 🪞 Local builder profile for agent sessions: three sources (Zed, Claude Code, Codex CLI), four providers (Ollama, LM Studio, OpenAI, Anthropic), one-shot aggregate report with no scores
- [179-cognition-local-builder-profile-research.md](179-cognition-local-builder-profile-research.md) - 🪞 Research: SPACE/DORA/DX measurement limits, GDPR and local-first privacy, OWASP LLM safety, provider contracts, and the Zed store evidence
- [179-cognition-local-builder-profile-implementation-plan.md](179-cognition-local-builder-profile-implementation-plan.md) - 🪞 Implementation plan: M0–M5, adapter trait, per-source suppression, provider negotiation ladder, 18–25 dev-days
- [180-cognition-builder-profile-panel-proposal.md](180-cognition-builder-profile-panel-proposal.md) - 📊 In-app Builder Profile panel: a pure consumer of `nvoos.builder.stats/1`, seven IPC commands, no new Tauri capability, no transcript text reachable from the UI — ✅ implemented 2026-12-03; `builder` joined the release union at a measured 1.28 MiB delta
- [180-cognition-builder-profile-panel-implementation-plan.md](180-cognition-builder-profile-panel-implementation-plan.md) - 📊 Implementation plan for Proposal 180: M0–M5, additive `RunControl` surface, off-thread run with progress and cancel, accessibility gate, conditional release-union entry, 10–14 dev-days — ✅ M0–M5 complete with live measurements
- [170-php-floor-decision.md](170-php-floor-decision.md) - 🐘 PHP floor: hold at 8.1 and test it (4 of 9 servers still run 8.1); estate migration staged before any bump
- [168-multi-agent-team-scale-and-a2a-conformance-proposal.md](168-multi-agent-team-scale-and-a2a-conformance-proposal.md) - 🤝 Durable Run Board (atomic claims + leases + task tree), role-enforced authority, policy gate, and A2A 1.0 conformance pass (Proposal 168)
- [168-multi-agent-team-scale-and-a2a-conformance-research.md](168-multi-agent-team-scale-and-a2a-conformance-research.md) - 🤝 Research + recommendations for Proposal 168: A2A 1.0, OTel A2A conventions, RFC 8693 delegation, MAST, claim/lease portability, and the eight resolved decisions
- [168-run-board-schema.md](168-run-board-schema.md) - 🤝 Run Board schema spec: three-table DDL, per-query index rationale, the affected-rows soundness rule, EXPLAIN assertions and the two-connection race harness
- [168-multi-agent-team-scale-and-a2a-conformance-p0-implementation-plan.md](168-multi-agent-team-scale-and-a2a-conformance-p0-implementation-plan.md) - 🤝 P0 implementation plan: schema, envelope, board service, 8 tools, run-scope gate, sweeper, proofs (~15 dev-days)
- [064-standalone-spa-wordpress-login-implementation-plan.md](064-standalone-spa-wordpress-login-implementation-plan.md) - 🌱 Standalone SPA WordPress login (Application Password) implementation plan (Proposal 064)
- [063-phreshos-pro-toolkit-cloudways-velocity-addon-proposal.md](063-phreshos-pro-toolkit-cloudways-velocity-addon-proposal.md) - 🌱 PhreshOS Pro toolkit + Cloudways Velocity addon proposal (Proposal 063)
- [063-phreshos-cloudways-velocity-research.md](063-phreshos-cloudways-velocity-research.md) - 🌱 PhreshOS/Cloudways Velocity research notes (Proposal 063)
- [062-food-beverage-management-pro-toolkit-proposal.md](062-food-beverage-management-pro-toolkit-proposal.md) - 🍽 F&B ops Pro toolkit proposal (Proposal 062)
- [062-food-beverage-management-pro-toolkit-implementation-plan.md](062-food-beverage-management-pro-toolkit-implementation-plan.md) - 🍽 Implementation plan (10 phases, Check-totals oracle)
- [062-fnb-purchase-request-approval-appendix.md](062-fnb-purchase-request-approval-appendix.md) - 🍽 Appendix A: QMS purchase-request lifecycle
- [NPM-PACKAGES-NATIVE-IMPLEMENTATION.md](NPM-PACKAGES-NATIVE-IMPLEMENTATION.md) - 📚 NPM integration research
- [061-mcp-registry-publishing-proposal.md](061-mcp-registry-publishing-proposal.md) - 🔮 Official MCP Registry + directory publishing proposal
- [061-mcp-registry-publishing-implementation-plan.md](061-mcp-registry-publishing-implementation-plan.md) - 🔮 Implementation plan (phases 0–6)

---

## 🗂️ Proposal Categories

### By Status

**✅ IMPLEMENTED (3):**
1. Playwright Web Browser Pro Tool
2. WebLLM Phases 1-3
3. DeepSeek V4 Phase 1 (85-90% complete)

**⏳ ACTIVE (2):**
1. DeepSeek V4 (final 10-15% remaining)
2. Ralph Wiggum (ready for implementation)

**🔮 PENDING (3):**
1. Firefly III Personal Finance Integration
2. Bitwarden/Vaultwarden Integration
3. WebLLM Phases 4-8

**📚 REFERENCE (7):**
1. Plugin Size Reduction Research
2. NPM Packages Implementation
3. Chat Preload Enhancement
4. CLI Integration Strategy
5. Project Management Upgrade
6. WP Native Password Manager (NOT recommended)
7. Future Service Worker Support

### By Priority

**🔴 HIGH PRIORITY:**
- DeepSeek V4 completion (13-17 hours)
- Ralph Wiggum implementation (80-120 hours)

**🟡 MEDIUM PRIORITY:**
- Firefly III Personal Finance Integration decision
- WebLLM Phases 4-5 (Web Workers, Service Workers)
- Bitwarden/Vaultwarden decision

**🟢 LOW PRIORITY:**
- WebLLM Phases 6-8 (advanced features)
- Plugin size optimization
- Chat preload enhancements

### By Feature Area

**🤖 AI Orchestration:**
- DeepSeek V4 Orchestration
- Ralph Wiggum Task Orchestration
- Multi-Agent Coordination

**🌐 Browser Integration:**
- WebLLM Enhancement
- Playwright Web Browser Tool
- Service Workers

**💰 Financial Management:**
- Firefly III Personal Finance Integration
- QuickBooks Integration (existing)

**🔐 Security & Access:**
- Bitwarden/Vaultwarden Integration
- Password Management

**⚡ Performance:**
- Plugin Size Reduction
- Chat Preload Connections
- Service Worker Support

---

## 📊 Implementation Timeline

### Late Q1 2026 (Current - January 28)
- ✅ WebLLM Phases 1-3 (Complete)
- ✅ Playwright Web Browser Tool (Complete)
- ⏳ DeepSeek V4 Phase 1 (85-90% → 100%)

### Q2 2026 (April-June, Planned)
- DeepSeek V4 Phase 1B (Data Seeding)
- Ralph Wiggum Implementation
- Decision on WebLLM Phases 4-8

### Q3 2026 (Proposed)
- Bitwarden/Vaultwarden Integration (if approved)
- WebLLM Phases 4-5 (if approved)
- Performance optimizations

### Q4 2026 (Future)
- Advanced features based on Q2-Q3 feedback
- DeepSeek V4 Phase 2 (if needed)
- Additional toolkits

---

## 🎯 Decision Framework

### When Reviewing Proposals

**HIGH PRIORITY (Approve):**
- Completion of in-progress work (DeepSeek V4)
- Features with strong user demand
- Strategic differentiators
- High ROI (impact vs effort)

**MEDIUM PRIORITY (Evaluate):**
- Nice-to-have enhancements
- Competitive parity features
- Platform improvements
- Research and discovery

**LOW PRIORITY (Defer):**
- Speculative features
- Low demand
- High complexity, uncertain value
- Can be achieved via integrations

### Approval Criteria

✅ **Approve When:**
- Clear user value proposition
- Reasonable implementation effort
- Aligns with product roadmap
- Resources available
- Technical feasibility validated

❌ **Defer When:**
- Unclear user demand
- Excessive complexity
- Better alternatives exist
- Resource constraints
- Technical blockers

---

## 📝 How to Add New Proposals

### Proposal Template

```markdown
# [Feature Name] - Proposal

**Date:** YYYY-MM-DD
**Status:** 🔮 PENDING / ⏳ ACTIVE / ✅ IMPLEMENTED
**Estimated Effort:** X-Y hours/months
**Priority:** HIGH / MEDIUM / LOW

## Executive Summary
[1-2 paragraph overview]

## Problem Statement
[What problem does this solve?]

## Proposed Solution
[Detailed solution description]

## Benefits
[User and technical benefits]

## Implementation Plan
[Phases, tasks, timeline]

## Effort Estimation
[Time, resources, dependencies]

## Success Metrics
[How we measure success]

## Decision Required
[What needs approval]
```

### File Naming Convention

- Status documents: `FEATURE-NAME-STATUS-AND-ROADMAP.md`
- Proposals: `FEATURE-NAME-PROPOSAL.md`
- Research: `FEATURE-NAME-RESEARCH.md`
- Implementation: `FEATURE-NAME-IMPLEMENTATION.md`
- Reference: `FEATURE-NAME-REFERENCE.md`

---

## 🔗 Related Documentation

- **[docs/DOCUMENTATION_INDEX.md](../../DOCUMENTATION_INDEX.md)** - Complete documentation index
- **[docs/ROADMAP.md](../../ROADMAP.md)** - Product roadmap
- **[README.md](../../README.md)** - Plugin overview
- **[docs/features/](../../features/)** - Implemented features documentation
- **[docs/history/](../../history/)** - Historical implementation records

---

## ✅ Maintenance

This directory is actively maintained. Files are:
- **Consolidated** when multiple files cover same topic
- **Archived** when implementation is complete
- **Updated** as status changes
- **Deprecated** when superseded by newer documents

**Last Major Reorganization:** January 28, 2026

---

**Questions?** See individual proposal documents or contact the development team.
