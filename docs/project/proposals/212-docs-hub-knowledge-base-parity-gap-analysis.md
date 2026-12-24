# Proposal 212 — NV oOS Docs Hub Knowledge-Base Parity Gap Analysis & Roadmap (Mintlify benchmark)

**Status:** 📋 PROPOSAL — research ✅ and implementation plan ✅ complete (2026-12-18); decisions D1–D12 requested in §9; Phase 0 can start once signed off
**Date:** 2026-12-18
**Scope:** `addons/docs-hub/` — the standalone WordPress.org plugin `nvoos-docs-hub` (0.5.3) and its NV oOS integration (shortcode `[nvoos_docs]`, block `nvoos/docs-hub`, Pro SPA island via Proposal 087)
**Benchmark:** [Mintlify — Knowledge base use case](https://www.mintlify.com/use-cases/knowledge-base) + Mintlify's current product documentation (fetched 2026-12-18; full source list in §14)
**Companions:** [Research companion](./212-docs-hub-knowledge-base-parity-research.md) (standards + sources, implementation implications) · [Implementation plan](./212-docs-hub-knowledge-base-parity-implementation-plan.md) (7-step execution loop, task IDs P0-01…P6-11 + P7-A…H, per-phase WordPress.org gate)
**Related documents:** [087 — Docs Hub native island](./087-docs-hub-native-island-proposal.md) · [docs-hub broken-link repair proposal](./docs-hub-broken-link-repair-proposal.md) · [107 — Storefront content-surface gap analysis](./107-storefront-content-surface-gap-analysis.md) (format precedent) · [196 — standalone plugin wp.org readiness](./196-standalone-media-studio-wporg-proposal.md) · [211 — Flowhub/Kaya proposal+research+plan wave](./211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md) (companion-file precedent)
**Estimated effort:** MVP knowledge-base parity (Phases 0–4): **31–45 dev-days** (includes the Phase 0 viewport-locked app-shell/NDS UI pass). AI assistant + authoring (Phases 5–6): **+19–30**. Stretch (Phase 7: rich components, personalization, i18n, versions, API reference, exports): **+12–18**. Total 62–93 dev-days (≈12–19 weeks, one engineer).
**Priority:** **HIGH** — the industry baseline for documentation/knowledge products in 2026 is "docs-as-code + agent-ready (llms.txt / MCP / Markdown) + AI answers + feedback/analytics + verified structured content". Docs Hub today is a strong *browser* (GitBook-style three-pane SPA) but not yet a *knowledge platform*: it lacks the agent surface, answer layer, analytics, feedback loop, metadata model and real per-page URLs that define the Mintlify knowledge-base benchmark.

---

## Table of contents

1. [Executive summary](#1-executive-summary)
2. [Method and benchmark definition](#2-method-and-benchmark-definition)
3. [Industry standards and best practices (2026)](#3-industry-standards-and-best-practices-2026)
4. [Current state — grounded in code](#4-current-state--grounded-in-code)
5. [Gap analysis](#5-gap-analysis)
6. [Target architecture](#6-target-architecture)
7. [Phased roadmap](#7-phased-roadmap)
8. [Quick wins](#8-quick-wins)
9. [Decisions requested](#9-decisions-requested)
10. [Non-goals and constraints](#10-non-goals-and-constraints)
11. [Risks and mitigations](#11-risks-and-mitigations)
12. [Success metrics](#12-success-metrics)
13. [Validation plan](#13-validation-plan)
14. [Sources](#14-sources)
- [Appendix A — Mintlify knowledge-base capability inventory](#appendix-a--mintlify-knowledge-base-capability-inventory)
- [Appendix B — Proposed frontmatter schema v2](#appendix-b--proposed-frontmatter-schema-v2)
- [Appendix C — Proposed contracts and payload sketches](#appendix-c--proposed-contracts-and-payload-sketches)
- [Appendix D — File-level impact map](#appendix-d--file-level-impact-map)

---

## 1. Executive summary

### 1.1 The problem

Mintlify's **Knowledge base** positioning (its own use-case page, fetched 2026-12-18) is:

> "Scattered notes, stale wikis, and institutional know how, replaced with one system that stays accurate. For your team, and for the agents they work with."

It sells six interlocking capabilities — most of which Docs Hub does not yet have:

| Pillar | Mintlify mechanism | Docs Hub 0.5.3 today |
|---|---|---|
| **Structured, verified content** | MDX frontmatter (title, description, icon, keywords, boost, hidden, noindex, searchable, owner, verification status + expiry, custom properties) and `docs.json` navigation groups | Markdown + scalar-only frontmatter; only `title`, `slug`, `order` (and `description` passed through raw) are parsed; tree is flat groups by source/plugin |
| **Fast, relevant search** | Field-weighted ranking with boosts, keywords, filters, result snippets, full-page `/search?q=` | PHP substring match on title (+10) and first 500 chars of body (+5); no full-body indexing; dropdown only; FlexSearch fallback indexes `description`/`tags` fields the server manifest never supplies |
| **AI answers** | Assistant: cited answers from docs, starter questions, page/selection context, support routing, embeddable API, BYO model, custom instructions/skills | None |
| **Agent-ready knowledge** | Docs MCP server (`/mcp` with search / query filesystem / submit feedback), `llms.txt` + `llms-full.txt`, per-page `.md`, `skill.md`, `/.well-known/mcp` + server cards, `rel=alternate` / `Accept: text/markdown`, contextual connect menu | None — hash-only SPA + JSON REST API |
| **Knowledge operations** | Page verification lifecycle (verified / outdated / expired / not verified + expiry), owner, custom properties, review cadence, feedback (thumbs, comments, section, code, agent), analytics (traffic split human vs agent, search queries + zero-result + CTR, assistant conversations, CSV export, 365-day retention) | Broken-link detector + one-click local fix + WP-CLI (`--strict`); no feedback, no analytics, no verification, no lint, no review cadence |
| **Low-barrier contribution** | Web editor (branches, PRs, review, comments, restore versions, media upload), agent-generated PRs, Slack capture, Git sync, preview deployments, rollbacks | Files are edited on disk / in Git repos; no wp-admin editor, no preview, no revisions, no media support, no drafts workflow |

The Docs Hub's foundation is genuinely good and should be **extended, not rebuilt**: a self-hosted WordPress plugin with local-first sources, an opt-in allowlisted GitHub importer, a symlink-hardened scanner, a chunked async rebuild pipeline with staging→live atomic promotion, two-layer caching, a three-pane React SPA (with an accessible skip link, keyboard Cmd/Ctrl-K search, dark/light tokens, and a Pro SPA island mode), plus WP-CLI and WP core sitemap registration.

### 1.2 What "more like Mintlify knowledge base" means for Docs Hub

Mintlify is a hosted SaaS; Docs Hub is a self-hosted GPL WordPress.org plugin with a **no-remote-calls-by-default** posture. Parity therefore means **capability parity under WordPress constraints**:

1. **A true content model** — a documented frontmatter schema with verification/ownership/lifecycle metadata and a strict-but-tolerant parser (v0.5.3's regex parser is scalar-only and cannot read lists, nested objects, or quoted colons).
2. **An agent-ready surface** — `llms.txt` + `llms-full.txt` (llms.txt v2.1 spec), per-page Markdown alternates, a read-only Docs MCP server with discovery documents, and `skill.md`/agent-skills resources. This is the cheapest, highest-leverage parity move: it turns existing Markdown into agent-consumable knowledge.
3. **Real per-page URLs with SEO/GEO head data** — hash routes (`#/slug`) are invisible as distinct URLs to crawlers; the sitemap currently emits fragment URLs. Pretty URLs + server-rendered head (or content) + JSON-LD (`Organization`/`WebSite`/`WebPage`/`BreadcrumbList`/`TechArticle`) + canonical/OG/Twitter + `robots`/`noindex` + `Link: rel="alternate"` are table stakes.
4. **A knowledge-ops loop** — privacy-first page views (human vs agent classification), search query/zero-result/CTR logging, page + section + code feedback, agent feedback (`submit_feedback`), an admin dashboard, CSV export, retention controls, and content health (owner, verification expiry, stale audit, lint).
5. **Search 2.0** — full-body + heading indexing, weighted fields, phrases/prefixes/typos, synonyms, boosts, filters, highlighted snippets, and a shareable `/search?q=` results page, feeding the MCP `search` tool and the AI assistant.
6. **An opt-in AI answer layer** — citations-first "Ask docs" using the NV oOS provider stack when the base plugin is active, or a BYO key (or none), with opt-in disclosure and no default external calls.
7. **Contribution workflow** — an admin Markdown editor with frontmatter form, lint/validation, preview, draft status, simple revisions/restore, media upload + relative-image rewriting; optional GitHub PR mode using the existing remote-repo token; "suggest an edit" affordance.

### 1.3 Top gaps (ranked)

| # | Gap | Severity | Effort | Phase |
|---|---|---|---|---|
| G1 | Frontmatter model is scalar-only and unused beyond `title`/`slug`/`order` (no description/search metadata/status/owner/verification/audience/aliases) | Critical | S–M | 0 |
| G7 | Search indexes only the title + first 500 chars; naive substring scoring; no full results page | Critical | M | 3 |
| G9 | No `llms.txt` / `llms-full.txt`, no Markdown page export, no `rel=alternate`/`Accept` negotiation | Critical | S–M | 1 |
| G10 | No Docs MCP server, discovery documents, server cards, or skills resources (`skill.md`) | Critical | M | 1 |
| G11 | Hash routes are not indexable URLs; sitemap emits `#/slug`; no canonical/meta/JSON-LD/OG/robots controls; no SSR | Critical | M–L | 4 |
| G12–G13 | No page feedback (human or agent), no analytics, no search/answer logs, no admin dashboard | Critical | M–L | 2 |
| G3 | No page verification lifecycle, owner, properties, or review cadence | High | S–M | 0 + 2 |
| G8 | No AI assistant ("Ask AI") with citations / starter questions / page context / support routing | High | L | 5 |
| G4 | No in-dashboard authoring: editor, frontmatter form, preview, revisions, drafts, review | High | L | 6 |
| G6 | No media pipeline: only `.md`/`.txt` indexed; relative images break; no asset serving or alt-text checks | High | M | 6 (+2) |
| G15 | Access is only a global guest switch + `.context` admin-only + PHP filters; no per-page groups/audience or personalization | High | M | 0 + 7 |
| G14 | No docs lint (frontmatter/heading/alt/code-language), no stale-content audit, no redirects for renamed slugs | High | S–M | 0 + 2 |
| G22 | Shortcode/block SPA is **not viewport-locked** — layout grows with content and the host page scrolls, breaking scroll-to/anchor/TOC/island behaviour; no `layout`/height contract | High | S | 0 |
| G23 | No design-system token bridge for the shortcode/block — `--dh-*` tokens only; NDS tokens are mapped only inside the Pro SPA console | High | S | 0 |
| G24 | WordPress.org 18-guideline compliance has no explicit per-phase gate for the new surfaces (AI/MCP/analytics/editor) | Gate (required) | S | all |
| G5 / G16 | Rendering is GFM + four callouts only (no tabs/steps/cards/accordion/mermaid/code groups/snippets); React UI strings are hard-coded English | Medium | M | 7 / 0 |
| G17–G19 | No PDF/offline export, versions, i18n locales, API reference, Slack/agent authoring, automations, third-party analytics integrations | Medium | L | 7 (stretch) |

### 1.4 Recommended path

| Phase | Theme | Effort (dev-days) | Key outcome |
|---|---|---|---|
| **0** | Content-model, metadata & UI shell foundation | 6–8 | Frontmatter v2 parser + verification/owner/audience/status metadata in manifest, page payload, search index; **viewport-locked app-shell layout + NDS token bridge**; docs lint; UI string i18n; wp.org gate |
| **1** | Agent-ready surface | 6–8 | `llms.txt`/`llms-full.txt`, `/docs/<slug>.md` + `rel=alternate`, read-only Docs MCP (`search`, `read_page`, `list_pages`, `submit_feedback`), `/.well-known/mcp` + server cards, `skill.md` |
| **2** | Feedback, analytics & knowledge health | 7–10 | Privacy-first event store, human/agent traffic classification, search query + zero-result + CTR logs, page/section/code feedback + agent feedback, admin dashboard + CSV, verification expiry + stale audit |
| **3** | Search 2.0 | 5–8 | Full-body/heading index, weighted BM25-style scoring, typo/prefix/phrase, synonyms, boosts/keywords, filters, highlighted snippets, `/search?q=` page, FlexSearch parity |
| **4** | Real URLs, SEO/GEO & structured data | 7–11 | Pretty per-page URLs + server-rendered head/content, JSON-LD graph, canonical/OG/Twitter/robots/noindex/sitemap, OG images (optional), `Link` headers |
| **5** | AI assistant with citations | 9–14 | Opt-in "Ask docs", citations, starter questions, page context, support routing, provider modes (NV oOS router / BYO key / off), rate limits + privacy |
| **6** | Authoring & contribution workflow | 10–16 | Admin Markdown editor, frontmatter form, lint/preview, drafts, revisions + restore, media upload + image rewrite, suggest-an-edit, optional GitHub PR |
| **7** | Stretch: rich content, nav, personalization, i18n, versions, API reference, exports | 12–18 | Directive components (tabs/steps/cards/accordion/code groups/mermaid/…), custom navigation, groups/audience gating, locales, version switcher, OpenAPI pages, PDF/static export |

**Minimum viable parity** = Phases 0–4 (31–45 dev-days) delivers the essential "Mintlify knowledge base" capabilities (structured verified content, agent-ready docs, search quality, analytics/feedback, real URLs/SEO). Phases 5–6 add the two highest-visibility differentiators (AI answers, browser authoring).

---

## 2. Method and benchmark definition

### 2.1 Research method

- **Benchmark source of truth:** the [Mintlify Knowledge base use-case page](https://www.mintlify.com/use-cases/knowledge-base) (fetched 2026-12-18), then Mintlify's machine-readable documentation (`/docs/llms.txt` and the 208-page English documentation index), with deep reads of the pages most relevant to a knowledge base (knowledge-base guide, knowledge-base project type, verification & properties, Docs MCP server, assistant, feedback, search config, SEO, GEO, accessibility, maintenance, `llms.txt`, `skill.md`).
- **Standards research:** llms.txt v2.1 proposal (llmstxt.org), Diátaxis framework (diataxis.fr), MCP + WebMCP/agent-skills conventions as documented by Mintlify, schema.org structured-data patterns, WCAG 2.2 AA (W3C quick reference), and WordPress.org Plugin Check / external-services rules already encoded in our own submission playbook.
- **Ground truth on our side:** every "Docs Hub today" claim below was verified by reading `addons/docs-hub/` at v0.5.3 (`includes/`, `src/`, `readme.txt`, `CHANGELOG.md`) — no claim is inferred from the README alone.
- **Research date:** 2026-12-18. Mintlify ships frequently; treat the capability list as a snapshot (bootstrap may evolve).

### 2.2 What parity is — and is not

**Is:**
- Authoring & deploying structured docs from files/Git or the browser.
- Fast, relevant search with analytics.
- Agent consumption: `llms.txt`, Markdown pages, MCP server + discovery, skills.
- Answers with citations (opt-in AI).
- Feedback + analytics + verification/ownership/review loops so content stays accurate.
- SEO/GEO: indexable per-page URLs, metadata, structured data, sitemap.
- Access control and personalization (at least role/capability-based, internal vs public).

**Is not (and should not be):**
- A hosted SaaS dependency or telemetry-to-vendor.
- A clone of Mintlify's MDX/React runtime — WordPress must stay PHP 7.4+/WP 6.0+ safe and WordPress.org-plugin-check clean.
- A full CMS: Docs Hub remains a Markdown knowledge browser with an optional editor, not a page builder.
- Breaking changes to the existing routes, shortcode, block, WP-CLI, Pro SPA island (`MemoryRouter`), or the local-first/opt-in remote posture.

### 2.3 Two product faces to serve

Mintlify explicitly separates **knowledge bases** (internal team + agents; pages + groups only; no published site; verification, ownership, personal pages, MCP) from **documentation sites** (public docs, navigation, versions, i18n, SEO, analytics, assistant). Docs Hub is used as both:

1. **Public product documentation** — NV oOS docs, addon READMEs, published guides (guest access, SEO, llms/MCP, assistant, analytics).
2. **Internal knowledge base** — team runbooks/specs dropped into uploads (login required, `.context` admin-only, verification/ownership, groups/personalization, feedback).

Every gap in this document is evaluated against both faces, because both share the same index and REST surface. Where the faces diverge (e.g., SEO applies to public only; verification applies to both), it is called out.

---

## 3. Industry standards and best practices (2026)

### 3.1 Docs-as-code and a single source of truth

The Mintlify knowledge-base guide and maintenance guide converge on the same operational rules:

- **One repository/source** for content, next to the code it describes; update docs in the same PR as the code change ("definition of done").
- **Markdown is the easy part**: the differentiators are contribution workflow, review/approval, publish pipeline, and keeping content current after merge.
- **Structure is explicit**: page metadata (`title`, `description`) is required per page; navigation is defined in a config file (`docs.json` groups/pages); links are root-relative paths.
- **Low-barrier contributions**: a browser editor for subject-matter experts, local/Git for engineers, agent/PR/Slack capture for everyone else.
- **Review and preview**: branches, PR-style review, preview deployments, rollbacks.

**Implication for Docs Hub:** the existing scanner/indexer is a sound single-source engine, but it needs a *schema* (frontmatter v2), *governance metadata* (owner/verification/review), and *contribution surfaces*. Git-sync/preview/rollback should reuse the existing chunked staging rebuild instead of inventing a deployment system.

### 3.2 Content architecture — Diátaxis

Diátaxis prescribes four documentation forms mapped to user needs: **tutorials** (learning), **how-to guides** (tasks), **reference** (facts), **explanation** (understanding). Mintlify's own content-types guide adopts Diátaxis and provides templates per type.

**Implication:** add an optional `type: tutorial | how-to | reference | explanation` (or `doc_type`) frontmatter field + navigation grouping/filters so large knowledge bases can be organized and searched by need. Use it for landing pages, "Related" suggestions, and content-gap analysis — not as a hard requirement.

### 3.3 Agent-ready documentation (the 2026 baseline)

This is the largest new industry surface since Docs Hub was designed, and the highest-ROI gap to close.

#### 3.3.1 `llms.txt` (v2.1)

The llmstxt.org proposal (v2.1, updated 2026) specifies:

- A Markdown file at `/llms.txt` or any path prefix (e.g. `/docs/llms.txt`) covering URLs under that path; **most specific file wins**.
- Sections in order: optional BOM → **H1 project/site name (required)** → blockquote summary → optional `Base URL:` line → optional detail blocks (paragraphs/lists/H3+) → zero or more H2 sections, each with an optional summary and a markdown link list `[name](url): notes`.
- **Clean Markdown versions of pages** at the same URL with `.md` appended or replacing the extension (`page.md`, `index.md`).
- Link relations to discover them: `rel="alternate" type="text/markdown"` and `rel="describedby"` (HTML `<link>` or `Link:` HTTP header).
- Complements (not replaces) `sitemap.xml` (human search) and `robots.txt` (crawl permissions); Lighthouse's agentic-browsing checks audit for it; Chrome/Mintlify/GitBook/Yoast/AIOSEO all generate one.

#### 3.3.2 MCP docs server + discovery

Mintlify's docs MCP server exposes three read-mostly tools to any MCP client (Claude, ChatGPT, Cursor, Codex, VS Code, Goose):

| Tool | Purpose |
|---|---|
| `search` | Search site content; returns snippets with titles + links; supports `version`, `language` filters. |
| `query docs filesystem` | Read/navigate the site's virtual filesystem with shell-style commands, including batch reads across pages/sections. |
| `submit_feedback` | Report incorrect/outdated/confusing/incomplete pages; recorded as unhelpful feedback in analytics (non-read-only annotations: `readOnlyHint: false`, `destructiveHint: false`, `idempotentHint: false`, `openWorldHint: true`). |

- Discovery: `GET /.well-known/mcp` (and `/.well-known/mcp.json`) returns `{ version, transport, url, servers: [{ name, url, transport, authentication }] }`; server cards at `/.well-known/mcp/server-card.json` (and plural `server-cards.json`) list name/version/url/transport/description/capabilities/authentication/tools with JSON Schema + annotations.
- Auth: `/mcp` for public content; `/authed/mcp` for authenticated content (OAuth; client credentials `grant_type=client_credentials` at `/authed/mcp/oauth/token` for machine clients, scoped to groups).
- MCP resources expose `skill.md` files; group gating for authenticated users; public-only flag for unauth.
- WebMCP (browser-native `navigator.modelContext` tools: `search_docs`, `read_page`, `get_site_overview`, `read_skill`, `navigate_page`) for in-page agents (Mintlify marks this Pro/Enterprise).
- Rate limits: per-user (IP) and per-site hourly windows; HTTP 429 + backoff advice.
- Indexing controls: `.mintignore`-style exclusions; search indexes navigation pages by default, hidden pages only with `seo.indexing: all`; `noindex: true` removes from search/MCP; `searchable: false` removes from in-product search/assistant but not external SEO.

**Our repo precedent:** NV oOS already ships MCP servers (MCP Gateway, Content Graph `/mcp`, Astro Storefront `/mcp`, ACP). We have the wire patterns, dual-era streamable-HTTP lessons, capability gating and infra. Docs Hub should ship a **small read-only Docs MCP** rather than a hosted write MCP in v1.

#### 3.3.3 `skill.md` and agent skills

Mintlify states the difference plainly:

- `llms.txt` = **directory** (where information lives).
- `skill.md` = **capability summary** (what an agent can accomplish with your product, required inputs, constraints), following the [agentskills.io specification](https://agentskills.io/specification).
- Hosted at `/skill.md`; optional `.well-known` skills directories (`/.well-known/skills/index.json`, `/.well-known/agent-skills/index.json` with sha256 digests); A2A agent card at `/.well-known/agent-card.json`; frontmatter fields `name`, `description`, `license`, `compatibility`, `metadata`, `allowed-tools`, `groups`, `public`.

**Implication:** support explicit `skill.md` override files in the uploads/repo source plus a generated fallback; do not auto-generate with an LLM in v1 (Mintlify uses an agentic loop; we can template from manifest/config and let authors override).

#### 3.3.4 Markdown export and content negotiation

- Each public page gets a clean Markdown version at the same URL (`page.md` append/replace).
- `rel="alternate" type="text/markdown"` → Markdown URL; `rel="describedby"` → covering `llms.txt`.
- `Accept: text/markdown` negotiation (Mintlify serves Markdown instead of HTML when requested, and analytics classifies those requests as agent traffic).
- Our raw Markdown is already the canonical storage format, so this is mostly a routing/serving layer.

### 3.4 SEO, GEO and structured data

Mintlify's SEO docs set the modern baseline:

- **Auto meta tags per page**: title ("Page Title - Site Name"), description, canonical, `og:title`/`description`/`type`/`site_name`/`url`/`image` (1200×630), `twitter:card`/title/description/image, `robots`, `noindex`, `keywords`, favicon/theme metadata.
- **Structured data JSON-LD `@graph`** with stable `@id`s: `Organization`, `WebSite`, `WebPage`, `BreadcrumbList`, and the main content entity `TechArticle` (docs) or `APIReference` (spec-generated pages). Pages with `noindex: true` emit no structured data. Frontmatter can append custom entities (FAQPage, HowTo, SoftwareApplication).
- **Sitemap** for indexable pages; **robots.txt** with Content-Signal directives (`ai-train=yes, search=yes, ai-input=yes` default) so AI crawlers can cite the docs; custom overrides.
- **GEO rules** (Generative Engine Optimization): lead with the answer; question-shaped headings; concrete numbers/limits/examples; consistent terminology; sequential non-skipping heading hierarchy; labeled code fences; meaningful alt text for diagrams; explicit nouns instead of pronouns; strong title/description metadata; `llms.txt`; allow AI agents in `robots.txt`.
- **Redirects** for moved/renamed/deleted pages to preserve rankings and links.

**Reality check on Docs Hub today:** pages are `#/slug` hash fragments, so each document is *the same URL* to a crawler; `document.title` is only updated client-side; the WP sitemap provider emits `#/slug` locations; there is no canonical, description meta, OG, JSON-LD, or noindex support. This is the single largest technical gap for public-facing knowledge bases.

### 3.5 Knowledge-base operations — verification, ownership, lifecycle

Mintlify's "Verify pages and add properties" defines the modern KB metadata contract:

- **Verification statuses:** `verified`, `outdated`, `expired`, `not verified`; a verified page has `verification.expiresAt` (ISO-8601; omit = indefinite). Frontmatter example:

  ```yaml
  ---
  title: "Deploy runbook"
  verification:
    status: "verified"
    expiresAt: "2027-02-01T00:00:00Z"
  ---
  ```

- **Owner + custom properties** (`metadata` key) with typed properties (Text, Number, Date, Person, Select, Multi-select, URL, Checkbox), visible to humans and readable by AI tools through MCP/Git.
- **Cadence & maintenance** (maintenance guide): assign ownership per section; trigger-based reviews (same PR as code) + scheduled reviews (critical 30 days / standard 90 days / evergreen yearly); automate stale-content flagging (`>90 days` unmodified), zero-result search monitoring, broken-link checks, style lint (Vale), OpenAPI spec sync; mark deprecated content clearly and redirect after removal; "fix pages users actually hit" ranked by traffic × low feedback.
- **Hidden vs noindex vs searchable** are distinct: hidden = not in navigation/sitemap/search unless indexing=all; `noindex` = out of external SEO + structured data; `searchable: false` = out of in-product search/assistant/context only.

### 3.6 Feedback and analytics

Mintlify's feedback/analytics design (worth copying in spirit):

- **Feedback types:** thumbs up/down per page; **section feedback** ("Was this section helpful?" at each `##`); **code-snippet feedback**; **contextual comments** (optional email); **edit suggestions / raise issue** for public repos; **agent feedback** via MCP `submit_feedback`.
- **Analytics views:** traffic (visitors, page views, referrers, **human vs agent split**), popular pages, assistant conversations/topics/satisfaction, search (query volume, **zero-result searches**, click-through rate, most-clicked result), user engagements/funnels, feedback trends + detailed feedback, dashboard activity (who edits/publishes), CSV export, 365-day retention, external analytics integrations (GA4, Plausible, Fathom, PostHog, Mixpanel, Segment, Clarity, Hotjar, …), optional S3 event streaming.
- **Data-minimization:** aggregate where possible; don't collect PII without consent; provide retention + export + erase hooks (WordPress privacy APIs).

**Docs Hub route:** privacy-first first-party event store in WordPress (custom table), classification rules for humans vs agents, zero-result + CTR logging, an admin dashboard, CSV export, and explicit opt-in/disable. No vendor SaaS dependency.

### 3.7 Accessibility and internationalization

- **WCAG 2.2 Level AA baseline** (W3C quick ref; Mintlify accessibility guide): semantic HTML, one H1 per page, sequential heading hierarchy, descriptive link text, alt text for all images/diagrams (text equivalent for image-only explanations), labeled code fences, table headers, keyboard operability, visible focus, 4.5:1 body / 3:1 large & UI contrast in both themes, no color-only meaning, captions/transcripts for media; automated checks (`mint a11y`: alt text + contrast) and manual keyboard/screen-reader tests.
- **i18n:** locale-based docs routing + language switcher + translated UI; RTL support. Docs Hub PHP is localized (`nvoos-docs-hub` text domain), but the React bundle's UI strings are hardcoded English and there is no content locale model.

### 3.8 WordPress.org constraints and privacy/security standards

From our own `mcp-ai-wpoos-wporg-submission` playbook and Docs Hub's review history:

- **No unexpected external calls.** Remote GitHub import is opt-in and disclosed in `== External Services ==`. Any new remote feature (AI provider, analytics, MCP OAuth if delegating) must be opt-in, disclosed in `readme.txt`, and never enabled by default.
- **Public REST routes are data-filtered** for non-admins (context pages, future group-gated pages) — always at the data layer, never just UI.
- **Caching must respect access.** Public REST responses currently send `Cache-Control: public, max-age=300` and cached manifest/pages/search are shared transients — per-audience visibility requires cache-key segregation or per-principal post-filtering (and avoiding `public` cache headers on filtered responses).
- **Security:** nonces for state-changing requests, `manage_options` (or a mapped capability) for admin actions, strict path containment (`is_link()` before `is_dir()`, realpath inside roots), host allowlists + DNS-rebinding pinning for outbound HTTP, rate limits on new public endpoints (feedback, search/MCP, assistant), uninstall cleanup, privacy exporter/eraser hooks.
- **Plugin Check:** no bundled minified code without disclosed source (already handled via `== Source Code ==` + bundle banners), GPL-compatible libraries, no `flush_rewrite_rules()` on every request, no remote scripts/fonts, no admin dashboard hijacking (notices scoped to the plugin screen).

### 3.9 WordPress.org Plugin Guidelines — the non-negotiable gate

Docs Hub is a standalone WordPress.org plugin (not just an NV oOS addon), so **all 18 official Detailed Plugin Guidelines apply to every phase** exactly as they apply to the 0.5.3 submission. This is a design constraint, not a late review step. The full guideline-by-guideline matrix (how this plan complies + where it is verified) is **§10.1**. Summary:

- **Licensing & source (1–2, 4):** GPL-compatible code/assets throughout; new libraries (e.g. a PHP Markdown renderer, icons, Mermaid) vetted GPL-compatible with license notices; esbuild bundle banners (`/*!` source/build/license) and `== Source Code ==` kept current for any new JS entry (assistant/editor).
- **No trialware (5):** every capability in Phases 0–6 ships in the free plugin; the existing “Get NV oOS Complete” checkout upsell remains the separate-addon pattern. Do not gate MCP, llms.txt, analytics, feedback, editor or assistant behind payment or insert upsell nudges inside the docs UI.
- **Services & remote calls (6–7):** no phone-home; all new agent/llms/MCP/analytics features are local. Remote-capable features (AI provider, optional GitHub PR writer) are opt-in, default **off**, documented with provider ToS/privacy links, and disclosed in `readme.txt == External Services ==` + `== Privacy ==` before release.
- **No remote code/assets (8):** no CDN scripts/styles/fonts (no Google Fonts, no CDN Mermaid); NDS integration uses local CSS variables; all JS/CSS bundled by esbuild; nothing loaded from third-party systems.
- **Admin & readme (11–12, 15–16):** notices scoped to the plugin screens and dismissible; readme ≤ 5 tags, no keyword stuffing; version bumped each release (`Version` header = `Stable tag`); complete plugin at submission (readme at ZIP root).
- **Trademarks & directory rules (17–18):** slug/name stay `nvoos-docs-hub`; benchmark names (Mintlify) appear only in this internal proposal, never in public strings/readme; follow review feedback loops.
- **Security, privacy, lifecycle:** sanitize/escape/nonces/capabilities on every new endpoint (MCP, feedback, events, assistant, editor, rewrite routes); no IP/PII storage; privacy exporter/eraser; uninstall removes new tables/options/transients; no `flush_rewrite_rules()` on every request.
- **Plugin Check gate:** Docker PCP run on the ZIP-shaped tree on every release — **zero blocking errors** (severity 5, excluding only the documented `OffloadedContent` allowlist exception for the GitHub importer); PHPCS/PHP-compat clean.

**Rule:** each phase’s definition of done includes the wp.org gate in §10.1; a phase is not complete until PCP is clean, the guideline rows touched by that phase are re-checked, and `readme.txt` disclosures are updated when the phase adds a remote call, data collection, or new stored data.

### 3.10 Embedded app-shell and design-system standards (2026)

For a docs/knowledge SPA embedded in a host page (shortcode/block) or an island inside a console:

- **App-shell layout:** a bounded viewport-height shell (`100dvh` with `100vh` fallback) with a fixed header row and a single `minmax(0, 1fr)` body row; the three panes (sidebar, main, TOC) are the **only scroll containers** (`overflow-y: auto; min-height: 0; overscroll-behavior: contain`). No sticky/max-height hacks on panes; the **host page must never be the scroll owner** for an app shell. This is how Mintlify / GitBook / Docusaurus docs shells behave — header/search/sidebar stay put and the article scrolls independently.
- **Mobile:** `100dvh`, safe-area insets (`env(safe-area-inset-bottom)`), fixed drawer with its own scroll, background scroll locked only while the drawer is open, search dropdown height capped in `dvh`, avoiding mobile URL-bar resize jumps.
- **Host offsets:** account for the WP admin bar (`--wp-admin--admin-bar--height`) and a configurable theme-header offset via CSS variable/filter; provide `locked` (viewport), `bounded` (fixed height, e.g. `min(80dvh, 900px)`), and `auto` (legacy flow) modes, plus a user-triggered focus/fullscreen overlay for chrome-free reading. Dedicated route mode (Phase 4) is the recommended full-bleed home for public docs.
- **Scroll semantics preserved:** route change scrolls the main pane to top (the existing `DocPage` scroll-to now works because `.dh-main-area` is the scroll owner); heading anchors scroll inside main with `scroll-margin-top`; TOC active-heading tracking uses an `IntersectionObserver` rooted at the main scroll container; `scrollbar-gutter: stable`; print resets `height: auto; overflow: visible`.
- **Design tokens (NDS):** embedded surfaces **map only design tokens at the boundary** (the rule already used by the Pro SPA island bridge — the host remaps the island’s semantic variables and never restyles internals). For the standalone plugin, map the verified NDS tokens (`--nds-color-accent`, `--nds-color-accent-hover`, `--nds-color-border`, `--nds-color-surface`, `--nds-color-text-primary`, `--nds-font-family`, `--nds-space-{xs,sm,md}`, `--nds-transition-{fast,normal}`) into the plugin’s own `--dh-*` tokens **with the current values as fallbacks**, so the Design System addon rebrands the shortcode/block automatically when active and nothing changes when absent. Do not let a light NDS surface leak into the explicit `[data-theme="dark"]` palette; no remote fonts; all assets local (Guideline 8).

---

## 4. Current state — grounded in code

**Plugin version:** `nvoos-docs-hub` **0.5.3** (`readme.txt` Stable tag; `CHANGELOG.md` 2026-10-09). Requires WordPress 6.0+, PHP 7.4+. Standalone wp.org plugin; subtree-synced to `nvdigitalsolutions/nvoos-docs-hub`; optional NV oOS integration (`base`, `addons`, `root`, `.context` sources, Pro SPA island, cron-status drawer).

### 4.1 Subsystem inventory

| Subsystem | What exists today (verified) | Evidence |
|---|---|---|
| **Entry & hooks** | `NV_oOS_Docs_Hub_Plugin` singleton: shortcode + block registration, REST init, daily rebuild cron on `init`, activation/deactivation hooks, cache invalidation on plugin activate/deactivate, base-plugin-update hook `wp_mcp_ai_plugin_updated`, `admin_init` version-mismatch rebuild guard, uploads-dir migration (0.5.1), settings-change auto-rebuild for index-affecting keys | `includes/class-nvoos-docs-hub-plugin.php` |
| **Sources** | Local `uploads` content dir (`wp-content/uploads/nvoos-docs-hub/content/`, created on activation, filterable) as fresh-install default; optional `base`, `addons`, `root`, `context` when NV oOS active; opt-in GitHub **public** repo import (`enable_remote_repos` default OFF; allowlist `api.github.com` + `raw.githubusercontent.com`; DNS-rebind pin; optional PAT; tree API + raw content cache; per-repo path prefix and file/folder picker) | `includes/class-nvoos-docs-hub-scanner.php`, `includes/class-nvoos-docs-hub-remote-repo.php`, `includes/class-nvoos-docs-hub-plugin.php::uploads_docs_dir()` |
| **Scanner rules** | `.md` and `.txt` only; max file size 2 MB (scanner constant); default exclusion globs + pruned dirs; source priority `root(0) > base(1) > addons(2) > uploads(3) > context(4) > remote(5)`; symlink-safe containment (`realpath` inside roots) | `scanner.php` (`ALLOWED_EXTENSIONS`, `is_path_safe()`, `is_allowed_file()`) |
| **Indexer** | Slug from relative path (strip `docs/`, lowercase, non-alnum→`-`) or frontmatter `slug`; title from frontmatter `title` / first H1 / filename; `order` frontmatter; duplicate slug suffixing (`-1`, `-2`); tree groups by `source|plugin_name` only; page entries carry only `slug`/`title`/`order`; prev/next by sorted order; breadcrumbs; TOC extraction (`extract_heading_tree`); code languages; word count; content hashes; broken internal `.md` link detection with slug-map resolution + fuzzy suggestions (Levenshtein ≤3) + rename-by-hash | `includes/class-nvoos-docs-hub-indexer.php` |
| **Frontmatter** | Regex scalar parser: `key: value` lines only; `true`/`false`/numeric coercion; trims surrounding quotes; **no YAML arrays, nested objects, multiline, or quoted colons**. Consumed fields: `slug`, `title`, `order` (plus `frontmatter` blob passed in payload) | `indexer.php::extract_frontmatter()` (L317–347) |
| **Page payload** | `slug`, `title`, `content` (raw Markdown), `toc`, `frontmatter`, `breadcrumbs`, `prev`, `next`, `source`, `plugin_name`, `last_modified` (filemtime), `relative_path`, `word_count`, `languages`, optional `remote_url` — **no `description`, `tags`, `keywords`, `status`, `owner`, `verification`** | `indexer.php::build_page_payload()` (L241–256) |
| **Manifest** | `version`, `base_version`, `built_at`, `cache_version` (hash of time + slug keys), `tree`, `slug_map`, `total_pages`, `broken_links`, `content_hashes`; filtered via `nvoos_docs_hub_manifest`; persisted JSON + transient | `indexer.php::build_manifest()` (L183–194) |
| **Search (server)** | `GET /nvoos-docs/v1/search?q=&limit=`; index built from **title + first 500 chars of stripped Markdown** (`excerpt`) + `slug`/`plugin_name`/`source`; scoring is `strpos()` substring: title match `+10`, excerpt match `+5`; snippet around first match (60 chars before, 200 chars window); limit capped at 50; context entries filtered for non-admins; response cached `public, max-age=300` | `jobs/class-nvoos-docs-hub-rebuild-job.php::build_search_index()` (L333–357), `jobs/class-nvoos-docs-hub-rebuild-pipeline.php` (L656–683), `rest/class-nvoos-docs-hub-rest.php::search()/run_search()` (L442–500, L780–817) |
| **Search (client)** | Debounced (200 ms) dropdown with Cmd/Ctrl-K, arrow-key navigation, role=listbox/option; falls back to in-memory **FlexSearch** `Document` index over `title`, `description`, `tags`, `plugin_name` — but server manifest entries contain none of `description`/`tags`, so those fields are empty in practice; no results page | `src/components/SearchBox.tsx`, `src/search/flexsearch-adapter.ts` |
| **Rebuild pipeline** | Chunked phases **scan → pages → links → search → finalize** over WP-Cron ticks (default chunk 25, 15 s wall-clock budget, 80% memory budget, cooperative tick lock, 45 s TTL); inline kick via NV oOS trait when base active; shutdown tick fallback when standalone + `DISABLE_WP_CRON`; staging cache then **atomic promote** to live (readers keep old index); cancel / resume / reset / status; sync mode retained for tests/CLI; max files cap (5000 default); filters for chunk size/budget/caps | `includes/jobs/class-nvoos-docs-hub-rebuild-pipeline.php`, `.../class-nvoos-docs-hub-rebuild-job.php`, `.../class-nvoos-docs-hub-rebuild-state.php`, `.../class-nvoos-docs-hub-rebuild-job-source.php`, `.../class-nvoos-docs-hub-cache.php` |
| **Cache** | Filesystem JSON (`manifest.json`, per-page `pages/<hash>.json` or slug-mapped, `search-index.json`) under uploads cache dir with `.htaccess`/`index.php` guards, plus WP transients (1-hour TTL); staging directory; staging promotion rewrites live JSON + transients; `uninstall.php`/`Cache` symlink-safe deletes | `includes/class-nvoos-docs-hub-cache.php`, `uninstall.php` |
| **REST API** | `nvoos-docs/v1`: public `GET /manifest`, `GET /pages/{slug}`, `GET /search`; admin (`manage_options`) `POST /rebuild` (async 202 / `?sync=1`), `GET /rebuild/status`, `POST /rebuild/cancel`, `POST /rebuild/resume`, `POST /fix-links` (dry-run + apply, local sources), `GET /health`, `GET /remote/tree`, plus `payments/{session,verify,health}` checkout routes | `includes/rest/class-nvoos-docs-hub-rest.php` |
| **Access control** | Global setting `public_access` (guest allowed by default); `.context` source always admin-only across manifest/page/search/sitemap; filters `nvoos_docs_hub_can_read_section`, `nvoos_docs_hub_can_render`; REST `Cache-Control: public, max-age=300` on manifest/page/search | `rest.php` (`public_permission`, `get_manifest`, `get_page`, `search`), `sitemap-provider.php` |
| **SPA frontend** | React + React Router (`HashRouter` default; `MemoryRouter` for Pro SPA island); `App.tsx` header (mobile menu, brand, search, theme toggle), sidebar (collapsible per source/plugin group, flat list indented by slug depth), routes (`HomeRedirect`, `DocPage`), `Breadcrumbs`, `RightTOC`, `PrevNext`, `PageFooter` (last-updated + Edit on GitHub), `ContentArea` (react-markdown + remark-gfm + remark-directive + remark-frontmatter + rehype-slug/autolink/highlight; custom `code` CodeBlock and `:::` Callout; `.md` link rewriting for local + GitHub remote; anchor scroll; external links new-tab), skip link, mobile overlay, `aria-*` labels, dev-only axe | `src/App.tsx`, `src/routes/DocPage.tsx`, `src/components/*.tsx`, `src/index.tsx` |
| **Layout & scroll** | `.dh-layout` = 3-col grid with `min-height: 80vh` and `grid-template-rows: var(--dh-header-height) 1fr`; header is `position: sticky; top: 0`; sidebar/TOC are `position: sticky; top: header; max-height: calc(100vh - header)` with `overflow-y:auto`; `.dh-main-area` has `overflow-y:auto` but **no bounded height**, so content grows the widget and the **host page scrolls**; mobile drawer `position: fixed; max-height: 100vh`; `DocPage` scroll-to-top calls `.dh-main-area.scrollTo()`; no `layout`/height attribute on shortcode/block | `src/styles/main.css` (L136–158, L214–252, L850–885), `src/routes/DocPage.tsx` (L70–75), `includes/shortcode/class-nvoos-docs-hub-shortcode.php` |
| **Design-system integration** | Plugin defines only local `--dh-*` tokens (light + `[data-theme='dark']` blocks); no `--nds-*` consumption inside the plugin. The Pro SPA island bridge maps NDS tokens → `--dh-*` only when embedded in the console; the shortcode/block on ordinary WP pages never inherits Design System addon tokens | `src/styles/main.css` (L28–122), `.agents/skills/mcp-ai-wpoos-spa-ui/SKILL.md` §"Theming islands — host token bridge" |
| **SEO/discovery** | WP core sitemap provider registers `nvoos-docs` provider; URLs are `{docs_page_url}#/{slug}`; `lastmod` from `last_modified`; context slugs excluded; opt-out filter. No meta description/canonical/OG/JSON-LD/robots/noindex; `document.title` set client-side | `includes/class-nvoos-docs-hub-sitemap-provider.php` (L86), `src/routes/DocPage.tsx` (L53–56) |
| **Settings UI** | Settings page: general (enabled, public_access, default_theme, search_enabled, sidebar_enabled, include_addon_readmes, default_home, github_repo_url, uploads path), sources (sources, context_enabled), remote repos (enable_remote_repos + repo rows + file picker), rebuild status/progress panel + buttons, broken-links report + one-click fix suggestions, checkout upsell (`includes/checkout/*`, admin JS/CSS) | `includes/admin/class-nvoos-docs-hub-settings.php`, `assets/admin/*` |
| **WP-CLI** | `wp nvoos-docs sync [--strict]`, `rebuild` (`--async`, `--sync`, `--resume`, `--cancel`, `--reset`, `--strict`), `clear`, `status` | `includes/class-nvoos-docs-hub-cli.php` |
| **Shortcode / block** | `[nvoos_docs section theme search sidebar home]` (public by default, guest-safe REST header-less fetch, RTL class, multi-instance safe, emoji-processing disabled); block `nvoos/docs-hub`; `nvoos_docs_hub_can_render` gate; admin notice when guest access off | `includes/shortcode/class-nvoos-docs-hub-shortcode.php`, `includes/block/*` |
| **WordPress.org readiness** | 0.5.3 went through multiple wp.org review rounds: `== External Services ==` (GitHub import + checkout), `== Source Code ==` (bundle banner + repo link), `== Third-Party Libraries ==`, scoped admin notices, symlink-safe uninstall/cache, 3 readme tags, CI plugin-check on `addons/docs-hub/**` | `readme.txt`, `WPORG-REVIEW-COMMERCE-NOTES.md`, `CHANGELOG.md` 0.4.x–0.5.3, `.github/workflows/*` |
| **Pro SPA island** | `window.NVoosDocsHub.mountDocsHub(container) → { unmount }`; `router: 'memory'`; host-token theming bridge; vendored byte-identical bundle | `src/index.tsx` (L93–106), Proposal 087 |
| **i18n** | PHP strings use `__()`/`esc_html__()` with `nvoos-docs-hub` text domain; React UI strings are hardcoded English (no `wp.i18n`/localized JSON); no content locales/language switcher | `src/**/*.tsx`, `languages/` |

### 4.2 What is strong and must be preserved

- **Local-first + opt-in remote** posture and the WordPress.org review-ready security patterns (allowlisted hosts, DNS-rebind pinning, symlink-safe scanner, nonce + capability checks, scoped admin notices, uninstall cleanup).
- **Chunked staging rebuild** with atomic promotion — a rare asset. It gives us a safe base for incremental rebuilds, previews, and pre-rendered HTML generation.
- **Markdown-as-source-of-truth** — the raw Markdown is already available in the index and page payload, which is exactly what `llms.txt`, `.md` export, MCP and an AI assistant need.
- **The three-pane SPA and its router abstraction** (`hash` vs `memory` island) — do not break it; extend it.
- **Existing filters/actions** (`nvoos_docs_hub_*`) are a ready extension surface for new features.
- **Broken-link detection + fixes** is ahead of many competitors for local sources; extend, don't replace.

---

## 5. Gap analysis

### 5.1 Capability parity matrix

Legend: **✅ present** · **🟠 partial** · **🔴 missing** · **➖ not applicable / out of scope for this plugin**. Phase = proposed delivery phase (§7).

#### Content model & metadata

| # | Mintlify benchmark capability | Docs Hub 0.5.3 today | Gap | Phase |
|---|---|---|---|---|
| 1 | Structured page metadata (title, description, icon, slug, order, keywords, boost, hidden, noindex, searchable, canonical, related, status) | Scalar regex frontmatter; only `title`/`slug`/`order` consumed; description/tags present in TS types but not populated by PHP; no icons/hidden/noindex/searchable/boost/related/status | 🟠→🔴 | 0 |
| 2 | Custom properties + owner + typed metadata | None | 🔴 | 0 + 2 |
| 3 | Verification lifecycle (`verified`/`outdated`/`expired`/`not verified`, `expiresAt`, who/when) | None | 🔴 | 0 + 2 |
| 4 | Content types (Diátaxis tutorials/how-to/reference/explanation) | None; folders are ad-hoc, slugs mirror paths | 🔴 | 0 (field) / 7 (UX) |
| 5 | Draft / hidden / deprecated states and indexing controls | No status handling; every indexed file is published and searchable | 🔴 | 0 |
| 6 | Snippets/variables/reusable content | None | 🔴 | 7 |

#### Navigation & information architecture

| # | Mintlify benchmark capability | Docs Hub 0.5.3 today | Gap | Phase |
|---|---|---|---|---|
| 7 | Nested groups/tabs/anchors/custom navigation config (titles, icons, ordering, page lists) | Sidebar = flat group per `source|plugin_name`; pages sorted only by numeric `order`; indentation by slug depth; collapsible per group | 🟠 | 0 (sidebarTitle/order/icon) / 7 (custom nav) |
| 8 | Page-level related topics (auto + manual) | None | 🔴 | 7 |
| 9 | Redirects for moved/renamed/deleted pages | None (link-fixer rewrites content links only; no HTTP/slug redirect map) | 🔴 | 0 (metadata) / 4 (resolve via pretty URLs) |
| 10 | Hidden pages (direct-link only) vs `noindex` vs `searchable: false` | Hidden pages impossible; every indexed page is public + searchable + sitemap-listed | 🔴 | 0 |
| 11 | Dedicated search results page (`/search?q=`) and filters (section/tag/source) | Dropdown only; no filters | 🔴 | 3 |

#### Authoring, contribution & workflow

| # | Mintlify benchmark capability | Docs Hub 0.5.3 today | Gap | Phase |
|---|---|---|---|---|
| 12 | Browser editor for Markdown + metadata (no Git required), image upload, navigation edits | None — content is placed on disk / edited in Git repo | 🔴 | 6 |
| 13 | Drafts, preview, review, comments, suggestions, branches/PRs, restore versions | None (staging cache alone; no drafts, revisions, preview link, approval) | 🔴 | 6 |
| 14 | Agent/AI authoring and PR creation; Slack capture; automations / self-updating docs | None (external coding agents can edit repo sources if configured) | 🔴 | 6/7 (stretch) |
| 15 | Editorial roles (owner/admin/publisher/editor/viewer) + audit log | WP roles/caps only; no docs-specific role or audit trail | 🟠 | 6 |
| 16 | Media: images/screenshots/videos/PDFs served & optimized, alt text enforced | `.md`/`.txt` only; no asset indexing/serving; relative images break; no alt enforcement | 🔴 | 6 + 2 (lint) |

#### Search & AI

| # | Mintlify benchmark capability | Docs Hub 0.5.3 today | Gap | Phase |
|---|---|---|---|---|
| 17 | Full-body + heading search, weighted fields (title, headings, keywords, body), boosting, typo/phrase/prefix, synonyms | Index = title + **first 500 chars only**; `strpos` scoring title +10 / excerpt +5; no headings/keywords/body indexing; no typo/phrase/synonyms/boosts | 🔴 | 3 |
| 18 | Result snippets with highlight + breadcrumbs; configurable max results; filters; full-page results | Plain 200-char snippet; max 50 hard cap; dropdown only | 🟠 | 3 |
| 19 | Search analytics (queries, zero-results, CTR, most-clicked result) | None | 🔴 | 2 + 3 |
| 20 | AI assistant: cited answers, starter questions, page/selection context, code examples, support routing, embed API, BYO model, instructions/skills | None | 🔴 | 5 |
| 21 | Semantic/hybrid retrieval / embeddings | None | 🔴 | 5 (optional tier) |

#### Agent-ready surface

| # | Mintlify benchmark capability | Docs Hub 0.5.3 today | Gap | Phase |
|---|---|---|---|---|
| 22 | `llms.txt` + `llms-full.txt` (v2.1 format, per-path coverage) | None (grep confirms zero occurrences) | 🔴 | 1 |
| 23 | Markdown versions per page (`.md`), `rel="alternate" type="text/markdown"`, `rel="describedby"`, `Accept: text/markdown` negotiation | Raw Markdown only in page payload JSON; no `.md` URL, no link relations/negotiation | 🔴 | 1 (+4 headers) |
| 24 | Docs MCP server (search, query/read pages, submit feedback) with annotations | None | 🔴 | 1 |
| 25 | MCP discovery (`/.well-known/mcp`, `/.well-known/mcp.json`, server cards) | None | 🔴 | 1 |
| 26 | `skill.md` / agent-skills discovery (`/.well-known/skills/…`, `agent-skills/…`) / A2A agent card | None | 🔴 | 1 (override + generated) / 7 (discovery endpoints) |
| 27 | Authenticated MCP (`/authed/mcp`, OAuth, client credentials, group scoping) | Public REST only; WP cookie/app-password auth for admin routes | 🔴 | 1 (public) / 7 (auth) |
| 28 | Contextual "connect AI" menu (copy MCP URL/command, Cursor/VS Code deeplinks) | None | 🔴 | 1 (simple copy MCP URL) / 7 |
| 29 | WebMCP browser tools (`navigator.modelContext`) | None | 🔴 | 7 (stretch) |

#### SEO, GEO & delivery

| # | Mintlify benchmark capability | Docs Hub 0.5.3 today | Gap | Phase |
|---|---|---|---|---|
| 30 | Real per-page URLs (pretty paths) and server-rendered HTML for crawlers | Hash routing `#/slug`; content only client-rendered; `document.title` client-side | 🔴 | 4 |
| 31 | Meta tags per page (title/description/canonical/OG/Twitter/robots/noindex/keywords) | None (single WP page metadata shared) | 🔴 | 4 |
| 32 | JSON-LD `@graph` (Organization/WebSite/WebPage/BreadcrumbList/TechArticle/APIReference + custom entities) | None | 🔴 | 4 |
| 33 | Sitemap of canonical page URLs; robots.txt Content-Signal; noindex enforcement | WP sitemap provider emits `#/slug` fragments; no core-sitemap change; no robots/noindex | 🟠→🔴 | 4 |
| 34 | OG image generation (1200×630) | None | 🔴 | 4 (optional) |
| 35 | Static/offline export, PDF export | None | 🔴 | 7 |
| 36 | Interactive API reference from OpenAPI/AsyncAPI/GraphQL + playground | None | 🔴 | 7 (stretch, or separate proposal) |

#### Operations, feedback, analytics, access, i18n, quality

| # | Mintlify benchmark capability | Docs Hub 0.5.3 today | Gap | Phase |
|---|---|---|---|---|
| 37 | Page thumbs feedback, section feedback, code feedback, comments, agent feedback | None | 🔴 | 2 |
| 38 | Analytics: page views, unique visitors, **human vs agent split**, popular pages, search logs/CTR/zero-result, assistant logs, feedback aggregation, CSV export, 365-day retention | None | 🔴 | 2 (+5 assistant) |
| 39 | Content health: owner, verification expiry, stale audit, broken links (internal), external link check, docs lint (frontmatter/headings/alt/code-language), style lint | Broken internal links + suggestions + fixer + `--strict`; no lint/stale/owner/external check | 🟠 | 0 + 2 |
| 40 | Access control: groups/roles/SSO/OAuth/JWT/password/email OTP; group-based page visibility; personalization; reader invites; audit logs | Global public toggle; `.context` admin-only; section/render filters; no per-page groups/audience/personalization; no invite/share links | 🟠 | 0 (metadata) + 7 |
| 41 | Multi-language content (locales, switcher, localized search) and UI localization | PHP localized; React strings hardcoded English; no content locales/switcher | 🟠→🔴 | 0 (UI strings) + 7 (content locales) |
| 42 | Versions / products / tabs | None | 🔴 | 7 |
| 43 | WCAG 2.2 AA conformance + automated a11y lint | Partial: skip link, aria labels, keyboard search, mobile overlay, dev axe; no alt/contrast/heading lint; no screen-reader test evidence | 🟠 | 2 (lint) + 7 |
| 44 | Third-party analytics/support integrations (GA4, Plausible, PostHog, Segment, Intercom, …) and event streaming | None; filters only | 🔴 | 7 (hook-based) |
| 45 | Reliability/scale: CDN, uptime, backups, rollbacks, rate limits | WP-host dependent; plugin has staging promotion, chunked rebuild, cache, scheduling; no incremental rebuild, no ETag/conditional GET, no rate limits on public search/MCP, no preview/rollback UI | 🟠 | 1/3/4 |
| 46 | Markdown/GFM + rich components (tabs, steps, cards, accordions, code groups, example panels, badges, frames, icons, mermaid, prompt, tree, update/changelog, visibility, React components) | GFM tables/task lists + code fences/highlight/copy + `:::note/tip/warning/danger` callouts only | 🟠 | 7 |
| 47 | App-shell viewport lock: shortcode/block SPA owns its scroll (fixed header + independently scrolling sidebar/main/TOC), host page does not scroll | `.dh-layout` `min-height:80vh` + sticky header/panes + unbounded `.dh-main-area` → host page scrolls; no layout/height attribute; mobile drawer `100vh` | 🔴 | 0 |
| 48 | Design-system (NDS) token bridge for the shortcode/block on WP pages | `--dh-*` local tokens only; NDS tokens consumed only in the Pro SPA console bridge | 🔴 | 0 |
| 49 | WordPress.org 18-guideline compliance on every new surface (no remote default, opt-in disclosed services, no CDN, readable source, admin scoping, privacy, PCP clean) | Existing 0.5.3 submission is compliant; no explicit per-phase gate for the new surfaces yet | 🟠 (process) | all phases |

### 5.2 Detailed findings

Each finding lists the gap, why it matters, evidence, and the proposal.

#### Content model

**G1 — Frontmatter parser and metadata contract are not fit for a knowledge base (Critical, Phase 0)**
- *Evidence:* `extract_frontmatter()` splits lines with regex `^([a-zA-Z_][a-zA-Z0-9_]*):\s*(.*)$`, strips quotes, coerces booleans/numbers. It cannot parse YAML lists (`tags: [a, b]`), nested objects (`verification: { status, expiresAt }`), multiline strings, or keys containing `:`. Only `slug`, `title`, `order` are used; `description`, `tags`, `keywords`, `icon`, `status`, `owner`, `verification`, `audience`, `aliases` are ignored. `build_tree()` stores only `slug`/`title`/`order`; `build_page_payload()` omits `description`/`tags` even though the TypeScript `DocPage`/`ManifestEntry` interfaces declare them.
- *Impact:* every downstream capability (search quality, SEO description, agent `llms.txt` annotations, verification status, audience gating, redirects) depends on a real metadata model.
- *Proposal:* a documented **frontmatter schema v2** (Appendix B) parsed by a small, dependency-free (or GPL-compatible) YAML-subset parser that supports scalars, quoted strings, flow/block lists, nested `verification`/`metadata` maps, and `null`; preserve unknown keys in `frontmatter` for extensibility; harden parsing (size limits, depth limits, no object deserialization); expose parsed metadata in manifest/page/search index; validate via a lint pass (required `title`, optional `description`; warnings for malformed YAML). Bump `manifest.schema = 2` additively.

**G2 — Manifest/tree don't carry metadata and navigation is flat (High, Phase 0 / 7)**
- *Evidence:* `build_tree()` groups by `source|plugin_name` and only stores `slug`/`title`/`order`; `Sidebar.tsx` renders group headers + flat lists indented by slug-depth. No nested folders, no custom group titles/icons, no page descriptions/tags, no `sidebarTitle`.
- *Impact:* KBs with 100+ pages become hard to browse; no way to express "Getting started / Guides / Reference" as Mintlify's `docs.json` groups do; no per-page metadata for cards/search/snippets.
- *Proposal:* Phase 0: enrich tree entries with `description`, `tags`, `icon`, `sidebarTitle`, `status`, `hidden`; add folder-derived nested tree (derive from relative path; keep source groups as top-level sections by default); Phase 7: optional custom navigation config (JSON/YAML file or filter) for groups/tabs/anchors/icons/order/external links.

**G3 — No verification lifecycle, ownership, or properties (High, Phase 0 + 2)**
- *Evidence:* nothing in the plugin references `verification`, `owner`, or review dates. `PageFooter` only shows `last_modified` and an Edit link.
- *Impact:* a knowledge base decays; users and AI tools cannot tell current from stale. Mintlify's verification (`verified` / `outdated` / `expired` / `not verified`, `expiresAt`, who/when) is the 2026 standard.
- *Proposal:* frontmatter `verification: { status, expiresAt }`, `owner`, `metadata` custom properties; expose in page payload + manifest + MCP; compute effective status on read (`expired` when `expiresAt` < now; `not_verified` default); show a badge in the SPA and in MCP/page payloads; Phase 2 adds the admin UI to verify/mark outdated + inbox-style notice (admin notice) when pages expire; Phase 0 ships CLI `wp nvoos-docs verify <slug> --days=90`.

**G4 — Content types and lifecycle statuses (Medium, Phase 0)**
- *Evidence:* no `type`/`status` parsing; every discovered file is published.
- *Proposal:* optional `type: tutorial|how-to|reference|explanation` (Diátaxis) and `status: published|draft|deprecated`; `draft` excluded from public surfaces (manifest/search/llms/mcp/sitemap) for non-editors; `deprecated` rendered with a warning banner + optional `superseded_by` link; `noindex`, `hidden`, `searchable: false` booleans honored in all surfaces.

#### Search & AI

**G7 — Search quality is the weakest user-facing subsystem (Critical, Phase 3)**
- *Evidence:* rebuild pipeline stores `excerpt = substr(stripped_markdown, 0, 500)` for each page; `/search` iterates the array and does `strpos()` substring checks on title (`+10`) and excerpt (`+5`); snippet is the first occurrence ±200 chars; limit ≤50. Body content beyond 500 chars is unsearchable server-side. Client FlexSearch indexes `description`/`tags` fields that the manifest never contains (so fallback only matches `title`/`plugin_name`). No filters, no search results page, no zero-result tracking, no click tracking.
- *Impact:* users cannot find content that exists (the knowledge-base failure mode Mintlify explicitly solves with "structured content with fast search").
- *Proposal:* Phase 3 search core — index per-page: title, description, keywords/tags, headings (with anchors), full body chunks (e.g. 300–600 chars per chunk, stripped), source/plugin/group, status/boost. Query pipeline: lowercase/Unicode-aware tokenization, stopwords, prefix + phrase + fuzzy (edit distance 1–2 on terms > 3 chars), field weights + per-page `boost`, optional synonyms filter; snippets centered on best chunk with `<mark>`-like highlight data; results include `title`, `slug`, `breadcrumb`, `snippet`, `score`, `match_type`. Add `GET /search` filters (`source`, `tag`, `type`, `limit`, `offset`) and a shareable `/search?q=` results page in the SPA; `searchable: false` excluded. Log queries + clicked result (with Phase 2 events). Make FlexSearch build equivalent fields from the enriched manifest.

**G8 — No AI assistant (High, Phase 5)**
- *Evidence:* no chat components or endpoints; no embeddings/vector integration in Docs Hub (NV oOS base plugin has provider/chat infrastructure; Content Graph/MCP Gateway patterns exist in repo).
- *Proposal:* Phase 5, opt-in (default off), provider modes: (a) NV oOS base plugin active → use its assistant/provider router; (b) standalone → admin-configured BYO key (OpenAI/Anthropic/Gemini/Ollama) stored encrypted/autoload-off with a clear External Services disclosure; (c) disabled. Retrieval: use the Phase 3 search core (and optionally chunk embeddings with local/ollama support) to select top passages; answer prompt strictly grounded in retrieved docs; return citations (page title + slug + anchor + quote/snippet); if no passage passes a relevance threshold → say so and offer support email/route; "Ask this page" uses current page context; starter questions configurable; UI panel + shortcode/block `[nvoos_docs_assistant]`; streaming via SSE/REST; per-IP/site rate limits; no raw prompts/PII stored by default (optional anonymous transcript with retention); prompt-injection guardrails (docs are data, never instructions; delimit, strip control chars); token/cost caps; answer feedback (thumbs) records to Phase 2 store.

#### Agent-ready surface

**G9 — No `llms.txt` / `llms-full.txt` or Markdown alternates (Critical, Phase 1)**
- *Evidence:* grep across `addons/docs-hub` for `llms.txt`/`llms-full` = zero matches; REST only serves JSON; no rewrite rules.
- *Proposal:* Phase 1 endpoints (rewrite rules + REST fallback, cache-busted by manifest `cache_version`):
  - `/llms.txt` (and configurable base path, e.g. `/docs/llms.txt`): H1 site/docs title, blockquote summary (setting), `Base URL:`, then H2 sections (by source/group) listing `[Page title](url.md): description` with page metadata (verified/stale optional); excludes non-public/context/hidden/noindex/draft and group-restricted for the principal.
  - `/llms-full.txt`: concatenated full Markdown pages (optional, gated by setting/size limit; chunked or streaming if huge).
  - `/docs/<slug>.md` (and `/<docs-base>/<slug>.md`): raw Markdown with optional prepended frontmatter/title; 404 for private/noindex? (noindex means external crawler exclusion; `.md` can still serve for agents — decide in D4; recommended: serve for all public pages, exclude drafts/password/group-restricted).
  - `Link: </docs/slug.md>; rel="alternate"; type="text/markdown", </llms.txt>; rel="describedby"` header on HTML page responses (Phase 4 where HTML URLs exist); `<link>` tags too.
  - `Accept: text/markdown` negotiation on page HTML requests returns the Markdown variant (classified as agent traffic in Phase 2).
  - Sitemap unchanged (human search) + add `llms.txt` reference in robots.txt (filterable).

**G10 — No Docs MCP server, discovery, or skills resources (Critical, Phase 1)**
- *Evidence:* none.
- *Proposal:* read-only **Docs MCP** (v1) at configurable `/mcp` path (rewrite → REST controller; also `/wp-json/nvoos-docs/v1/mcp` for sites without rewrite support), Streamable HTTP JSON-RPC 2.0:
  - `initialize` → serverInfo (`nvoos-docs-hub`), protocolVersion (support current + 2025-03-26 era; align with `mcp-ai-sdk-v2-server-ops` playbook), capabilities `{ tools: {}, resources: {} }`; `notifications/initialized`; `ping`; `tools/list`; `tools/call`.
  - Tools: `search` (`query`, optional `limit`, `source`, `tag`) → results with slug/title/snippet/url; `read_page` (`slug` or `path`, optional `section` anchor / `max_chars`) → Markdown + metadata (verification, owner, updated); `list_pages` (optional prefix/source) → tree/slug/title/description/verified; `submit_feedback` (`slug`/`path`, `message`) → writes Phase 2 feedback store (or a minimal `nvoos_docs_feedback` option/table stub if Phase 2 not yet shipped); optional `get_page_meta`.
  - Annotations: `readOnlyHint: true`, `destructiveHint: false`, `idempotentHint: true`, `openWorldHint: false` for read tools; feedback tool gets non-read-only annotations as Mintlify does.
  - Respect visibility: public principal gets public pages only; authenticated principal (app password/OAuth later) gets group-visible pages; never expose `.context` to non-admins; rate limit per IP + per site (transient/object cache counters; 429 + `Retry-After`).
  - Discovery: `GET /.well-known/mcp` and `/.well-known/mcp.json` with `{ version, transport: "http", url, servers: [{ name, url, transport, authentication }] }`; server cards at `/.well-known/mcp/server-card.json` and `server-cards.json` with tool schemas + annotations. Note: `/.well-known/*` on WordPress needs a rewrite or `parse_request` hook; on hosts where unavailable, document the REST fallback URL.
  - `skill.md`: serve root `/skill.md` (explicit file from uploads/root source if present, else generated from config/frontmatter `skill` block or manifest summary); optional `/.well-known/agent-skills/index.json` + `/{name}/SKILL.md` (agent-skills 0.2.0 spec) in Phase 7; A2A agent card optional Phase 7.
  - Contextual UI: "Connect AI" menu in the SPA header with copy-MCP-URL (+ copy `claude mcp add` command); optional Cursor/VS Code deeplink buttons.
  - `robots.txt` filter guidance: provide a snippet/setting (do not hijack core robots by default) to allow AI agents (`GPTBot`, `OAI-SearchBot`, `ChatGPT-User`, `ClaudeBot`, `Claude-User`, `PerplexityBot`, `Google-Extended`) and emit Content-Signal.

#### SEO, GEO & delivery

**G11 — No real page URLs, server-rendered head/content, or structured data (Critical, Phase 4)**
- *Evidence:* `App.tsx` uses `HashRouter` (routes `#/slug`); `DocPage.tsx` sets `document.title` client-side; sitemap provider builds `trailingslashit(docs_page_url) . '#/' . slug` (`class-nvoos-docs-hub-sitemap-provider.php` L86); no canonical/meta/OG/JSON-LD anywhere; no rewrite rules.
- *Impact:* search engines and AI answer engines see one WP page with a hash fragment; docs cannot earn citations/rankings (the GEO guide's premise); `sitemap` entries are effectively ignored.
- *Proposal:* Phase 4:
  - **Docs route mode**: configurable base (e.g. `/docs/` relative to site root, or `/docs/` under the hosting page), rewrite rule `^docs/(.+?)/?$` → query var `nvoos_docs_slug`; a template hook/`template_redirect` emits a page document:
    - Server-rendered `<head>`: title (`Page — Site`), meta description (page frontmatter or excerpt), canonical (pretty URL), `og:*`/`twitter:*` (optional generated OG image), `robots` (`noindex` for hidden/noindex/draft or when site indexing off), `keywords`, favicon/theme-color passthrough.
    - JSON-LD `@graph`: `Organization` (site name/logo/url, stable `@id`), `WebSite`, `WebPage`, `BreadcrumbList` (from breadcrumbs), `TechArticle` (headline/description/dateModified/author/publisher/mainEntityOfPage) or `APIReference` (Phase 7); custom `structuredData` frontmatter appended; omitted for `noindex`.
    - Body: pre-rendered HTML content (from cache) inside the standard WP shell or a minimal shell that also boots the SPA on the slug; include `Link:` headers (`alternate` markdown, `describedby` llms.txt); `X-Robots-Tag` as needed. SPAs keep working when JS runs (hydrate/enhance), and crawlers/no-JS users get readable HTML.
    - Compatibility: existing shortcode/block + hash routes remain the default; hash URLs canonicalize to pretty URLs; redirects map (`aliases`/`redirect_from`) 301s old slugs; `manifest.slug_map` changes update redirects on rebuild.
  - **Markdown rendering for pre-render**: decision D2 — bundle a GPL-compatible PHP Markdown renderer (e.g. `league/commonmark` via Composer, vendored) or implement a minimal renderer matching the SPA (`remark-gfm`/directives/highlight). Sanitize output with `wp_kses_post` + explicit allowlist (no raw script/style/iframe unless opt-in), escape attributes, restrict link protocols. Pre-render during the rebuild `pages` phase into the staging cache (`html` per page) so requests are cache hits and atomic promotion covers HTML too.
  - **Sitemap**: replace `#/slug` with canonical pretty URLs when route mode is on; exclude `hidden`/`noindex`/draft/group-restricted for public; keep `lastmod`; include `xml:lang` when locales exist. If route mode is off, exclude docs from core sitemap (don't advertise unindexable fragments) and surface a notice.
  - **GEO**: optional content-lint checks (answer-first hints, heading hierarchy, code-fence languages, alt text, question headings) surfaced in Phase 2 lint/settings, not enforced.
  - **Search page/URLs**: `/search?q=` results page in route mode (noindex).

#### Feedback, analytics & knowledge health

**G12 — No feedback loop (Critical, Phase 2)**
- *Evidence:* `PageFooter.tsx` has only last-updated + Edit link; no feedback REST route; grep for `feedback` = zero matches.
- *Proposal:* feedback endpoints (`POST /nvoos-docs/v1/feedback`): payload `{ slug, kind: page|section|code|agent, rating: up|down|null, comment?, reason?, section_anchor?, code_hash?, page_url?, source: human|agent, contact_email? }`; validation, nonce for logged-in / signed-anonymous token for guests, honeypot/rate limit, length caps, optional email stored separately (minimized) or discarded per setting; store in event/feedback table; admin list + per-page aggregation + dismiss/ack; agent feedback writes via MCP `submit_feedback` with `source=agent` and matches slug/path (strip query/fragment/`.md` and base path). Front-end: thumbs at footer; optional section feedback under `##` headings (settings); code block feedback icon; "Suggest an edit" link (Phase 6 editor; or GitHub issue/PR link if configured).
- Expose read API for admins (`GET /feedback?slug=&since=&limit=`) and CSV export.

**G13 — No analytics or search/answer logs (Critical, Phase 2)**
- *Evidence:* zero matches for analytics/view/track; no event routes; no tables/options beyond cache/settings.
- *Proposal:* privacy-first event pipeline:
  - Endpoint `POST /nvoos-docs/v1/events` (page_view, search, search_click, feedback, ai_answer, ai_feedback) with batched support; classify traffic: explicit `source`? no — classify server-side from user-agent + `Accept: text/markdown` + request path (`.md`, `/mcp`, `/llms.txt`) → `human|agent|crawler|unknown` using configurable UA patterns; never trust client; no raw IP stored (optional salted hash for daily unique-visitor estimate, or aggregate by day without identifiers).
  - Storage: custom tables via `dbDelta` on activation/upgrades (e.g. `{prefix}nvoos_docs_events` with `type`, `slug`, `query`, `result_slug`, `rating`, `comment`, `source_class`, `day` (DATE), `created_at`, `meta` JSON), plus daily aggregate table for fast dashboard; prune cron per `retention_days` (default 90, max 365); indexes on `(type, day)`, `(slug, type)`.
  - Search logging: server records query, result count, top result slug; click event from the SPA records clicked slug → CTR by query; zero-result queries are first-class dashboard item.
  - Admin dashboard (settings subpage or separate menu under Settings → NV oOS Docs Hub): date range, page views, unique-visitor estimate, top pages, top searches, zero-result searches, CTR, feedback breakdown (per page, section, code, agent), human vs agent split, stale/expired pages, broken links, lint warnings; CSV export (streaming, capability-checked, nonce).
  - Privacy: settings toggle "Collect anonymous usage analytics" default **off**? or on? (Decision D3 — recommend opt-in explicit toggle default off for wp.org privacy posture, with docs noting enabling); honor Do Not Track / Global Privacy Control; no PII; WordPress privacy exporter/eraser integration for feedback comments/email; uninstall removes tables/options.
  - External integrations: filter/action hooks for GA4/Plausible/PostHog etc. (Phase 7 UI).

**G14 — No content lint, stale audit, or redirects (High, Phase 0 + 2)**
- *Evidence:* broken link detection exists but only checks internal `.md` links; no lint checks; no stale concept; no slug redirect map; `--strict` only fails on broken links.
- *Proposal:* `wp nvoos-docs lint [--format=json] [--strict]` and REST `GET /lint` (admin): required `title`, recommended `description`, malformed frontmatter, duplicate titles, skipped heading levels / multiple H1, unlabeled code fences, missing image alt text, broken anchor links, unknown status/type values, stale `verification` (expired), pages unmodified > `review_interval` (frontmatter or setting), overly long pages (warn), missing owner (warn). `wp nvoos-docs audit` combines lint + broken links + expired verification + stale list. Redirects: `aliases`/`redirect_from` frontmatter + settings map; resolved in route mode (Phase 4) and link-fixer suggestions; record slug history on rebuild (previous slug_map → new) for automatic rename redirects in the same source.

#### Access, personalization, i18n, rendering

**G15 — Access is coarse; no audience/personalization (High, Phase 0 metadata + Phase 7 UX)**
- *Evidence:* `public_access` boolean; `.context` forced admin; `nvoos_docs_hub_can_read_section` / `can_render` filters; REST responses publicly cached; no groups/roles per page; no per-principal manifest.
- *Impact:* internal KBs cannot mix team-only and company-wide pages without code filters; public docs cannot gate drafts/private pages except by keeping them out of the index.
- *Proposal:* frontmatter `audience`/`groups` (list of strings, e.g. `["engineering"]` or `["logged-in"]`/`["role:editor"]`) with filter `nvoos_docs_hub_user_groups` mapping WP roles/caps/custom user meta to group names (default mapping: `logged-in`, role slugs, `manage_options` → `admin`; filterable for anything else). Enforce server-side in **all** surfaces (manifest tree/slug_map, page, search, sitemap, llms.txt/llms-full, `.md`, MCP, assistant retrieval); unauthorized slug → 404 (avoid existence leakage) or 403 for logged-in per policy. Cache segregation: do not serve shared transient manifest to restricted principals — compute a `visibility_signature` per principal group set and key the transient/JSON cache by it (or filter post-read for the small number of gated pages; document the chosen rule in D6); set `Cache-Control: private, no-store` for filtered responses and `Vary` as appropriate. Phase 7: visibility component (human/agent/signed-in/groups) and personalization by group.
- Per-page gating note: default (no `audience`) preserves today's behavior (public when `public_access` on, else authenticated).

**G16 — UI i18n + content locales (Medium, Phase 0 quick win + Phase 7)**
- *Evidence:* React strings hardcoded (`Loading documentation…`, `Search docs…`, `No results found.`, `Docs`, `Last updated:`, `Edit on GitHub`, etc.); PHP uses text domain. No locale field/folder/language switcher; RTL only adds a CSS class.
- *Proposal:* Phase 0 bring SPA strings into `wp.i18n` (or localized JSON via `wp_localize_script` / `wp_set_script_translations`) — independent of bundle i18n library choice; bundle strings from PHP with text domain. Phase 7: `locale` frontmatter or `/{locale}/…` folders, `default_locale` setting, language switcher, per-locale manifest/search, `hreflang` + canonical per locale, translated UI. RTL audit.

**G5 / G6 — Rendering, media and rich components (Medium/High, Phase 6 + 7)**
- *Evidence:* `ContentArea.tsx` supports GFM, directives `:::note/tip/warning/danger`, code highlight/copy, autolink headings; no `img` override/asset resolution; scanner only `.md`/`.txt`; Markdown images in uploads docs point relative to the WP page URL and break; remote images load from GitHub. No tabs/steps/cards/accordion/code groups/mermaid/icon/badge/frame/update/tree/snippets/variables.
- *Proposal:* Phase 6: serve uploads assets through a guarded static route (or direct uploads URL) and rewrite relative image/link URLs in the renderer/API; media library picker in the editor; image validation (MIME allowlist, size, SVG sanitization/block), alt-text requirement in lint; `ContentArea` custom `img` with lazy loading/decoding, captions/frames, broken-image fallback. Phase 7: directive components (`:::tabs`, `:::steps`, `:::cards`, `:::accordion`, `:::code-group`, `:::frame`, `:::badge`, `:::update`, `:::prompt`, `:::tree`, `:::visibility`), Mermaid (bundle locally, no CDN), reusable snippets (`::include{file=}` with containment + cycle guard) and variables (`{{site_name}}`, frontmatter values), page layouts/landing pages (cards/grid), tabs sync, related pages.

#### Distribution, versions, API docs, integrations

**G17–G19 — Exports, versions, API reference, automations (Medium, Phase 7 / stretch)**
- *Evidence:* none exist.
- *Proposal (stretch, prioritize separately):*
  - **Versions/products/tabs**: frontmatter `version` or `v1/`/`v2/` folders + `versions` config; version switcher; latest canonical; older `noindex`; search filter by version; MCP `search` version param.
  - **PDF/offline export**: `wp nvoos-docs export --format=pdf|html|md --slug=…` + REST/button; assemble print CSS HTML → PDF via host tool or browserless service? (strict no-default-remote; prefer HTML print view + optional DOMPDF if bundled) — decide later.
  - **API reference**: parse OpenAPI 3/AsyncAPI/GraphQL from configured local files/remote repos → generated pages (`APIReference` schema, endpoint/params/response components, code samples, optional playground proxied via admin-configured base URL); large scope — likely a separate proposal (Proposal 21x).
  - **Automations/self-updating**: NV oOS integration hooks — docs-drift detection (broken links, stale verification, `TODO`/`TBD`, changed code symbols) → admin report or draft edits; agent-generated PRs via existing GitHub token (remote repo mode); scheduled audit reports; webhooks from repo push to incremental rebuild.
  - **Integrations**: actions/filters + settings for third-party analytics scripts (GA4/Plausible/PostHog/Segment), support chat (Intercom/Front), Slack capture (via NV oOS Slack tools if available); script injection requires admin `unfiltered_html` capability + explicit setting.

**G20 — Rebuild/cache/performance at scale (Medium, Phase 1–4)**
- *Evidence:* full rebuild only (phases over all files); manifest/search index loaded from JSON/transient in whole; public endpoints `Cache-Control: public, max-age=300`; no ETag/If-None-Match; no incremental rebuild; no pagination of search results.
- *Proposal:* incremental rebuild: persist file mtime/size/hash map per source (already `content_hashes` in manifest); on rebuild or file-change detection only re-index changed/added/removed files; keep staging promotion. Add HTTP caching: `ETag`/`Last-Modified` from `cache_version` + `If-None-Match` → 304 for manifest/page/search; gzip/brotli handled by host; cache headers matrix (public vs private). Paginate search results (`offset`), cap MCP/assistant payload sizes, add search index version. Optionally `wp nvoos-docs watch` (WP-CLI) or admin "rebuild on save" for the editor (Phase 6) to make edits feel instant. Keep chunk budgets and locks.

**G21 — New-surface security/privacy/ops debt (High as enablers, embedded per phase)**
- *Evidence:* no rate limiting on public endpoints; no privacy exporter/eraser; no event/feedback tables; no MCP handler; no AI key storage.
- *Proposal:* per-phase acceptance criteria: every new public endpoint gets permission callback/nonce where stateful, input validation, output escaping, rate limiting (IP + site), `Cache-Control` set correctly; secrets stored in autoload-off options or `wp-config` constants with filters, never logged; `readme.txt` external-services disclosure updated for AI/MCP if applicable; uninstall removes new tables/options/transients; activation/upgrade runs `dbDelta` and schedules prune cron; privacy exporter/eraser registered for feedback/comment fields; `Plugin Check` zero blocking errors.

**G22 — Shortcode/block SPA is not viewport-locked; host-page scroll drives the app (High, Phase 0)**
- *Evidence:* `src/styles/main.css`: `.nvoos-docs-hub-root { min-height: 400px }`; `.dh-layout { display: grid; grid-template-columns: …; grid-template-rows: var(--dh-header-height) 1fr; min-height: 80vh; }` (no `height`, no `dvh`); `.dh-header-area { position: sticky; top: 0 }`; `.dh-sidebar-area` / `.dh-toc-area` `position: sticky; top: var(--dh-header-height); max-height: calc(100vh - var(--dh-header-height)); overflow-y: auto`; `.dh-main-area { overflow-y: auto; padding: … }` with **no height / `min-height: 0`**, so the main column expands with the document and the **host page scrolls instead of the pane**; mobile drawer `.dh-sidebar-area.dh-sidebar-open { max-height: 100vh }`; `DocPage.tsx` scroll-to-top calls `document.querySelector('.dh-main-area')?.scrollTo(...)` — a no-op while the pane is unbounded, because the window is the real scroller. No `layout`/`height` attribute exists on `[nvoos_docs]` or the block (`shortcode.php` atts: `section`, `theme`, `search`, `sidebar`, `home`).
- *Impact:* on a normal WP page the widget grows with content; scrolling the article scrolls the entire theme page (header/sidebar drift out of view, sticky panes jump on mobile URL-bar resize, anchor jumps land wrong, browser back/forward scroll restoration conflicts with route changes), and inside the Pro SPA island the host shell and the island can compete for scroll. This is the “breaks the SPA working correctly” class of bug: route changes, in-page anchors, TOC highlighting and scroll restoration all assume the **main pane** — not the window — is the scroll owner. It also defeats the “locked to the page” expectation of a docs shell (GitBook/Mintlify/Docusaurus all lock the shell to the viewport and scroll only the content pane).
- *Proposal:* implement the **app-shell lock** in Phase 0 (2–3 dev-days): shortcode/block attribute `layout="locked|bounded|auto"` (default `locked`) + optional `height` override; CSS custom property `--dh-app-height` (default `100dvh`, `100vh` fallback via `@supports`; subtract `--wp-admin--admin-bar--height` and a configurable `--dh-top-offset`/filter for theme headers); `.nvoos-docs-hub-root { height: var(--dh-app-height); overflow: hidden; }`; `.dh-layout { height: 100%; min-height: 0; grid-template-rows: var(--dh-header-height) minmax(0, 1fr); }`; header becomes a normal grid row (drop `position: sticky; top: 0`); panes get `min-height: 0; overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch; position: static; max-height: none;`; mobile drawer `height: 100dvh` + safe-area padding; search dropdown `max-height: min(60dvh, 360px)`; print `height: auto; overflow: visible`; focus/main scroll uses the same `.dh-main-area` target already in `DocPage`; add `scrollbar-gutter: stable` (progressive); support `prefers-reduced-motion` untouched. Keep an `auto` legacy mode + global default setting for themes where a bounded widget is unwanted, plus a user-triggered “focus mode” overlay for chrome-free reading. See §6.10.

**G23 — No design-system (NDS) token bridge for the shortcode/block surface (High, Phase 0)**
- *Evidence:* `main.css` defines local `--dh-*` tokens (light + `[data-theme='dark']`) and never references `--nds-*`. The only NDS integration is the Pro SPA island bridge (console CSS maps `--nds-color-accent` etc. → `--dh-*` inside `.nvoos-pro-spa-docs-hub__island`). On ordinary WP pages — the shortcode/block, the primary use — the Design System addon’s generated tokens are ignored, so Docs Hub looks off-brand next to NDS-styled pages.
- *Impact:* inconsistent UI/UX when the Design System addon is active; duplicated token maintenance; dark-mode token leakage risk if mapped naively.
- *Proposal:* map verified NDS tokens into the `--dh-*` variables with the current values as fallbacks (e.g. `--dh-accent-primary: var(--nds-color-accent, #2563eb)`, `--dh-font-sans: var(--nds-font-family, -apple-system, …)`, border/surface/text/spacing/transition), scoped to the light/default theme only; keep the explicit `[data-theme='dark']` palette intact (never inherit a light NDS surface into dark; optionally map dark NDS tokens under an explicit opt-in setting when the Design System addon exposes them); keep the existing island bridge working (do not rename the public `--dh-*` variables); add a `theme_source` setting/filter (`auto|nds|plugin`, default `auto` = NDS if present). No remote fonts; all CSS bundled locally (wp.org Guideline 8). See §6.10.

**G24 — WordPress.org guideline compliance is implicit, not a per-phase gate (Process requirement, all phases)**
- *Evidence:* 0.5.3 is compliant (`readme.txt` External Services/Source Code/Third-Party Libraries sections, scoped notices, symlink-safe uninstall, PCP CI for `addons/docs-hub/**`), but this proposal adds remote-capable features (AI provider, optional GitHub PR writer), public write endpoints (feedback/events, MCP `submit_feedback`), new tables, rewrite routes and new bundled frontend entries. Each carries a different guideline exposure: 4 readable source, 5 no trialware, 6/7 external services + consent, 8 no remote assets, 11 admin notices, 12 readme spam, 15 version bump, privacy exporter/eraser, uninstall cleanup.
- *Proposal:* make the 18-guideline matrix (§10.1) + Plugin Check Docker gate a **definition-of-done item on every phase**, with explicit rows updated per phase and `readme.txt` disclosures updated before release (see §3.9, §7.1, §13).

### 5.3 Gap severity summary

| Severity | Findings | Phases |
|---|---|---|
| **Critical (blocks "knowledge base" parity)** | G1, G7, G9, G10, G11, G12, G13 | 0, 1, 2, 3, 4 |
| **High (defines the experience)** | G3, G4, G6, G8, G14, G15, G21, G22, G23 | 0, 2, 5, 6 |
| **Medium (depth/scale)** | G2, G5, G16, G20 | 0, 3, 7 |
| **Stretch (differentiators at scale)** | G17, G18, G19 | 7 |
| **Gate (required every phase)** | G24 (WordPress.org 18-guideline matrix §10.1) | all |

---

## 6. Target architecture

### 6.1 Content model v2 (frontmatter + metadata)

A canonical frontmatter schema (all fields optional except `title` recommended; full reference in Appendix B):

```yaml
---
title: "Deploy runbook"
description: "How to deploy the Docs Hub addon safely."   # used in search index, meta description, llms.txt, cards
slug: deploy-runbook                # optional; defaults to path-derived slug
order: 10                           # sidebar ordering within its group
sidebarTitle: "Deploy"              # optional shorter label
icon: rocket                        # optional (emoji or named icon in v7)
tags: [ops, release]
keywords: [deploy, release, rollback]   # search boost keywords
type: how-to                        # tutorial | how-to | reference | explanation
status: published                   # published | draft | deprecated
hidden: false                       # true = not in nav/sitemap/search unless indexing=all
noindex: false                      # exclude from external SEO + structured data
searchable: true                    # false = exclude from in-product search/assistant/MCP
boost: 1.5                          # search ranking multiplier (0.1–10)
audience: [engineering]             # group visibility (Phase 7); default public-or-logged-in per public_access
owner: "@docs-team"                 # verification owner (free-form, Phase 0) / user id mapping Phase 2
review_interval_days: 90            # stale threshold; default from settings
verification:
  status: verified                  # verified | outdated | not_verified (expired computed at read)
  expiresAt: "2027-02-01T00:00:00Z"
metadata:                           # arbitrary custom properties (scalar values)
  team: platform
  launch_date: "2026-11-01"
aliases: [/docs/deploy]             # redirect_from slugs/paths
related: [architecture, configuration]
canonical: "https://example.com/docs/deploy"   # optional override
structuredData: { "@type": "FAQPage", ... }    # optional appended JSON-LD
---
```

**Implementation notes**

- Parser returns typed values (strings, booleans, ints/floats, lists, maps) with size/depth limits; unknown keys are preserved in `frontmatter` (back-compat).
- `Title`/`slug`/`order` remain the only fields required for the existing UI; all other fields are additive.
- Effective computed fields at index time: `verification_effective` (`expired` when `expiresAt` in past; `not_verified` when absent), `is_public`, `is_searchable`, `is_indexable`, `visibility_signature` (audience groups hashed for cache keys), `word_count`, `reading_time`, `description_source` (`frontmatter|excerpt`).
- `manifest.schema = 2`; `slug_map` entries carry the metadata needed by REST/MCP/llms/markdown surfaces; tree entries carry nav metadata. Backward compatible with existing SPA expecting `slug`/`title`/`order`.

### 6.2 Delivery & URL model

```mermaid
flowchart LR
    A[Markdown sources<br/>uploads / base / addons / remote] --> B[Scanner + Frontmatter v2]
    B --> C[Indexer: manifest, metadata, assets]
    C --> D[Rebuild pipeline: pages / links / search / pre-render HTML]
    D --> E[(Cache: live JSON<br/>+ transients + HTML)]
    E --> F[SPA: shortcode / block / island]
    E --> G[Pretty routes: /docs/slug HTML + head/JSON-LD]
    E --> H[Agent surface: llms.txt, .md, MCP, skill.md]
    E --> I[REST: manifest/pages/search/feedback/events]
    F --> J[Feedback + events]
    F --> K[Ask docs AI]
    J --> L[(Analytics/feedback tables)]
    K --> L
    L --> M[Admin dashboard + CSV]
    H --> N[Per-page feedback via MCP]
    N --> L
```

- **Default/embed mode** (today): shortcode/block/island with `HashRouter` (or `MemoryRouter`) against `/wp-json/nvoos-docs/v1`. No change; keeps WP.org sandboxing and theme compatibility.
- **Docs route mode** (Phase 4, opt-in setting): rewrites `/{base}/{slug}` (base default `docs`; configurable to avoid collisions) to a Docs Hub front controller that serves a full HTML document (head metadata + JSON-LD + pre-rendered content) and boots the SPA on that slug; `/{base}/{slug}.md` and `/{base}/search?q=` (noindex) complete the surface. The hosting page shortcode continues to work; canonical points to the route URL when enabled.
- **Negotiation & link relations:** `Accept: text/markdown` → Markdown; response headers `Link: <…slug.md>; rel="alternate"; type="text/markdown", <…/llms.txt>; rel="describedby"`. HTML `<link rel=alternate|describedby>` too.
- **Slug stability:** slug derived from path; `slug` frontmatter overrides; duplicate suffixing preserved; `aliases`/`redirect_from` + auto rename history → 301 in route mode; link-fixer continues for content links.
- **Route caching:** pre-rendered HTML cached in staging/live (same atomic promotion); `ETag: W/"<cache_version>-<slug>"`, `If-None-Match` → 304; `Cache-Control` per visibility (`public` for public pages; `private, no-store` when audience-gated or non-public access).

### 6.3 Agent surface

| Surface | Contract | Notes |
|---|---|---|
| `GET /llms.txt` (+ configurable base path) | llms.txt v2.1: H1, `> summary`, `Base URL:`, optional detail blocks, H2 sections with `- [Title](url.md): description` | Generated on rebuild into cache or streamed; filters non-public/hidden/noindex/draft/audience; ETag by `cache_version`; respects `searchable: false`? (directory should still reflect visible pages — use visibility, not searchability) |
| `GET /llms-full.txt` | Concatenation of full Markdown of all public pages with `# Title` separators | Optional setting; size guard / streaming; same filtering |
| `GET /{base}/<slug>.md` | Raw Markdown (frontmatter optional via `?frontmatter=1` or included) | 404 for unknown; visibility-filtered; ETag; `Content-Type: text/markdown; charset=utf-8` |
| `GET /mcp` (and `/wp-json/nvoos-docs/v1/mcp`) | Streamable HTTP JSON-RPC 2.0; `initialize`, `notifications/initialized`, `ping`, `tools/list`, `tools/call` (stateless per request) | Tools: `search`, `read_page`, `list_pages`, `submit_feedback`; read-only annotations; per-IP/site rate limits; optional `Accept: text/event-stream` handling per SDK v2 playbook |
| `GET /.well-known/mcp` + `/.well-known/mcp.json` | `{ version, transport, url, servers: [public (+ authenticated when configured)] }` | Rewrite on `parse_request`/`init`; if host blocks `.well-known`, REST fallback + docs |
| `GET /.well-known/mcp/server-card.json` / `server-cards.json` | Server card with capabilities, auth, tools (JSON Schema + annotations) | Matches MCP discovery conventions |
| `GET /skill.md` | Explicit root `skill.md` if present in sources, else generated capability summary (name/description/version/capabilities/skills/workflows/context) | Frontmatter (`name`, `description`, `license`, `compatibility`, `metadata`, `groups`, `public`) supported; Phase 7 adds `/.well-known/agent-skills/index.json` + `/{name}/SKILL.md` + A2A card |
| MCP resources | `skill.md` files exposed as resources (Phase 7) | Group-filtered for authenticated principals |
| Contextual menu | Copy MCP URL; copy `claude mcp add --transport http …`; optional Cursor/VS Code links | SPA header dropdown |

Rate limiting: transient/object-cache counters keyed by salted IP hash and site; configurable limits; 429 with `Retry-After`; never block logged-in admins.

### 6.4 Search core (Phase 3)

- **Index document** per page (stored in `search-index.json` v2, rebuilt chunk-wise):
  `{ slug, title, description, keywords:[], tags:[], type, source, plugin_name, headings:[{text, anchor}], chunks:[{text, anchor}], boost, weight_fields:{title,description,keywords,headings,body}, searchable, visibility_signature }`
  Chunking: split by H2/H3 sections; ~300–600 chars per chunk, store anchor for deep-link snippets. Cap per-page chunk count; strip Markdown via the existing `strip_inline_markdown` logic (improve to keep code identifiers/terms).
- **Query pipeline:** normalize (lowercase, Unicode NFKC, collapse whitespace) → tokenize (letters/digits, keep `-`/`_` compounds for code terms) → stopwords (filterable, multilingual later) → term expansion: exact/prefix, phrase (`"..."`), fuzzy (Levenshtein ≤2 for terms ≥4 chars, capped candidates), synonyms (filter map) → score per field with BM25-ish TF/IDF over the in-memory index (document frequency computed at rebuild and stored) × field weight × page `boost` → sort by group (title match > heading match > phrase > body) then score (Mintlify's two-step grouping is a good model) → build snippet centered on best chunk with highlight ranges → return `{slug,title,description,snippet,snippet_anchor,score,match_type,breadcrumb}`.
- **Fallback/offline:** FlexSearch Document uses the same enriched manifest fields (`title`, `description`, `tags`, `keywords`) and returns the same result shape (no server ranking but same fields).
- **Endpoints:** `GET /search?q=&limit=&offset=&source=&tag=&type=` (limit default 10/20, max 50, pagination `total`); `POST /search` optional for long queries? keep GET. Log `search` events (query, count, top slug, source class) and `search_click` events (query, from, to, position).
- **UI:** dropdown keeps instant suggestions (top 5) + "See all results" → `/{base}/search?q=` (route mode) or SPA route `#/search?q=` (embed mode) with pagination/filters; result item shows title, breadcrumb, highlighted snippet; keyboard accessible (combobox/listbox semantics with `aria-activedescendant`); recent searches local storage optional.
- **Config/filters:** synonyms (`nvoos_docs_hub_search_synonyms`), stopwords, field weights, fuzzy on/off, `search_enabled`, `max_results`, results page on/off.

### 6.5 Feedback, analytics & health data model (Phase 2)

**Tables (dbDelta on activation/upgrade):**

```text
{prefix}nvoos_docs_events
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY
  type VARCHAR(32)        -- page_view | search | search_click | feedback | ai_answer | ai_feedback
  source_class VARCHAR(16) -- human | agent | crawler | unknown
  slug VARCHAR(200)       -- page slug (or '' for search)
  query VARCHAR(200)      -- search query (or '')
  result_slug VARCHAR(200)-- search_click target / feedback target
  rating TINYINT          -- feedback: 1 up, -1 down, 0 none
  comment TEXT            -- feedback comment / agent message (sanitized, length-capped)
  meta JSON               -- kind/section_anchor/code_hash/contact?/user_group_signature/agent_name
  created_at DATETIME UTC
  day DATE UTC            -- for aggregation/pruning

{prefix}nvoos_docs_daily
  day DATE, metric VARCHAR(40), slug VARCHAR(200), value BIGINT, PRIMARY KEY (day, metric, slug)
```

Optional aggregate-only mode: if "no row-level retention" is selected, store only `daily` counters and feedback rows (feedback needs row-level for comments).
- **Pruning:** daily/ weekly cron deletes events older than `retention_days` (default 90; range 1–365; feedback comments separate retention or same).
- **Traffic classification:** server-side function `classify_request_source()`: `Accept: text/markdown` or `.md` route or `/mcp` or `/llms.txt` → `agent`; UA matches known bot/crawler/agent patterns (GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-User, PerplexityBot, Google-Extended, curl/python/node/fetch libraries, headless browsers) → `agent`/`crawler`; normal browser navigations → `human`; unknown → `unknown`. Configurable patterns (filter). Do not use cookies for classification; session id only for CTR attribution in-memory/short-lived hash if needed (recommend avoiding; attribute search→click via query+timestamp+slug window instead).
- **Page view recording:** SPA sends `page_view` once per slug render (and SSR route requests are counted server-side or by beacon); bot requests on SSR/Markdown/MCP counted as agent reads (Mintlify counts "pages read" including agent traffic).
- **Dashboard:** admin page `Settings → NV oOS Docs Hub → Insights` (separate tab/screen to keep settings light) or submenu; cards: page views (human/agent split), top pages, searches (top, zero-result, CTR), feedback summary (per page/section/code/agent), stale/expired pages, broken links, lint summary, recent feedback list with dismiss; date range presets (7/30/90/365d/custom); CSV export via admin-post/nonce or REST; capability `manage_options` (or mapped docs-admin cap).
- **Privacy:** settings `analytics_enabled` (default off recommended — D3), `analytics_retention_days`; skip logging when DNT/GPC header present (if row-level); no IP storage (salted transient rate-limit hash only); document in readme `== Privacy ==`/External Services (none remote — first-party only); WP privacy exporter/eraser covers `comment`/`contact_email` linked to a WP user if provided.

### 6.6 AI assistant (Phase 5)

- **Modes:** `off` (default) | `nvoos` (use active NV oOS base provider/assistant via its REST/service classes — no separate key needed) | `byok` (admin supplies provider + model + key; key stored in option with `autoload=false`, masked in UI; supports OpenAI-compatible/Anthropic/Gemini/Ollama via a thin adapter, reusing NV oOS provider abstractions where loadable in standalone builds is not possible — standalone keeps a small self-contained client or composer dependency? Decision D4: prefer a tiny internal HTTP client for OpenAI-compatible Chat Completions + Anthropic/Gemini, or reuse WP HTTP API with provider adapters; bundle no SDK).
- **Retrieval:** Phase 3 search selects top N chunks (e.g. 6–10) with a relevance threshold; optional embedding index later (Ollama/local embeddings or provider embeddings cached by content hash); prompt = system instructions ("Answer only from the provided documentation excerpts. Cite page titles and links. If the excerpts do not contain the answer, say so and suggest contacting support at {email}.") + excerpts with source metadata + user question + optional page context/selection; conversation kept client-side (last N turns) and not persisted unless `ai_transcripts_enabled` (privacy default off); server is stateless per request (or short-lived token cache).
- **Citations:** response returns structured `{answer, citations:[{slug,title,anchor,url,excerpt}]}`; UI renders inline numbered markers + sources list with links; links deep-link to the anchor (`/{base}/{slug}#anchor` or hash route).
- **Surfaces:** "Ask AI" button in the SPA header + side panel/drawer (with starter questions from settings/sample-questions); `[nvoos_docs_assistant]` shortcode/block for embedding in a WP page; REST `POST /assistant/ask` (rate-limited, nonce/guest token, capability-free when docs public; respects visibility); optional SSE streaming `POST /assistant/stream` or chunked response.
- **Guardrails & limits:** prompt-injection boundary (excerpts delimited, instructions not taken from docs), max question length, max tokens, per-IP/site rate limits and daily caps, provider timeout/error fallback message, admin usage log (counts/tokens only, no content), `readme.txt` External Services disclosure when BYOK/nvoos enabled, filters for system prompt/model/retrieval.
- **Feedback:** 👍/👎 on answers → `ai_feedback` event; unanswered/low-score questions appear in dashboard as content gaps (Mintlify's assistant analytics idea), alongside zero-result searches.

### 6.7 Authoring & contribution (Phase 6)

- **Storage:** uploads content directory (default source) remains the writable store; each page maps slug → file path via manifest. Remote-only pages are read-only unless a GitHub PR mode is enabled (Decision D5).
- **Capability:** `nvoos_docs_edit` capability mapped to `manage_options` by default, assignable to `edit_pages`/custom roles via filter (`nvoos_docs_hub_edit_capability`) + `map_meta_cap`; editing restricted to the uploads source by default (`nvoos_docs_hub_editable_sources`).
- **Editor screen:** Settings → NV oOS Docs Hub → "Edit docs" (or custom page under Docs Hub menu): left = page list/search/tree (from manifest), right = editor: Markdown textarea (progressive enhancement with a bundled lightweight editor — CodeMirror is MIT but large; start with plain textarea + line numbers/preview toggle; evaluate CodeMirror 6 if bundle budget allows), frontmatter form (title, description, slug, order, status, tags/keywords, type, audience, verification, owner, aliases, hidden/noindex/searchable) writing YAML to the file, validation/lint inline, "Save draft" (frontmatter `status: draft`) vs "Publish", preview button (render in SPA via staging rebuild or live render of unsaved content via a preview REST endpoint), revisions list with diff/restore.
- **Revisions:** store snapshots under `uploads/nvoos-docs-hub/revisions/<slug>/<timestamp>.md` (or custom table with content) capped per page (e.g. 20) + author id; restore writes file; atomic write (temp file + rename), realpath containment, `is_link()` checks, never follow symlinks; chmod-safe.
- **Media:** upload button → WP media library (`wp_handle_upload` with allowlist images/pdf), insert Markdown `![alt](…)`; uploaded files stored under `uploads/nvoos-docs-hub/content/assets/…` or as WP attachments with served URL; relative image rewriting in renderer: for uploads-source pages resolve `./img.png` to the uploads asset URL through a guarded route (`/{base}/_assets/...` or direct uploads URL) with containment; alt required (lint warning).
- **Workflow:** draft/pending status + preview; optional "suggest edit" on frontend → admin editor prefilled (requires capability) or a pending draft stored for review by editors; comments/review not in v1 (Phase 7+); GitHub PR mode: for remote repo pages, "Propose change" opens a PR/branch via the configured token (scope `contents:write`/`pull_requests:write` — new opt-in capability; requires explicit settings, never default).
- **Uninstall:** remove revisions/media created by editor? Keep uploaded content (user data) but remove revisions if option says; document.

### 6.8 Permissions & cache matrix

| Surface | Guest (public_access on) | Logged-in (no group) | Group member | Admin |
|---|---|---|---|---|
| Manifest / page / search | public pages only (no `context`) | + logged-in audience | + matching groups | all incl. `context` |
| Sitemap | public indexable | same | same (or omit gated) | all |
| llms.txt / llms-full / `.md` | public visible | + logged-in/group | + group | all (context only if never public? context stays admin-only even for llms — never advertise) |
| MCP `/mcp` | public tools | — (authenticated MCP Phase 7) | — | local admin tools allowed |
| Feedback/events POST | allowed (rate-limited, honeypot) | allowed | allowed | allowed |
| Rebuild/settings/health/lint/insights/editor | denied | denied | denied | capability |

**Cache rule:** every cached artifact (manifest/page/search/llms/markdown/HTML) stores a `visibility_signature` derived from the principal's group set (e.g. `public`, `logged-in`, `group-hash`) in the cache key/file path or transient key; responses for non-public signatures send `Cache-Control: private, no-store`; public responses keep `public, max-age=…` + ETag. Never share a public cached manifest with a restricted principal without filtering; the simplest safe default is per-signature cache keys (bounded: public + logged-in + known groups). Document the invariant in the folder README / code comments.

### 6.9 Storage, lifecycle & operations

- **New options (autoload off where appropriate):** `analytics_enabled`, `analytics_retention_days`, `feedback_enabled`, `feedback_types`, `assistant_mode/provider/model/api_key_encrypted?`, `assistant_starter_questions`, `support_email`, `docs_base` (route mode), `route_mode_enabled`, `llms_txt_enabled`, `mcp_enabled`, `mcp_rate_limits`, `search_config`, `editor_enabled`, `review_interval_days`, `site_description`.
- **Cron:** existing daily rebuild; add daily/weekly `nvoos_docs_hub_prune_events` (retention) and `nvoos_docs_hub_verify_expiry`/stale audit (Phase 2); unschedule all on deactivation; cleanup on uninstall (tables, options, transients, cache dir, revisions optionally).
- **WP-CLI additions:** `lint`, `audit`, `verify <slug> [--days=N|--status=outdated|--remove]`, `stats [--days=N] [--format=json]`, `export [--format=md|json|html]`, `llms` (print/verify llms.txt), `redirects` (list), `rebuild --incremental`.
- **Readme/wordpress.org:** update Features, FAQ, External Services (only if assistant BYOK enabled), Privacy (analytics opt-in, retention), Source Code unaffected; bump plugin version in header/constant/readme/CHANGELOG; keep `Requires PHP` decision (D10). Full guideline matrix and per-phase gate: §10.1.

### 6.10 UI/UX — viewport app-shell lock & design-system bridge (Phase 0)

The shortcode/block must behave like an **app shell locked to the page**: the shell fits the viewport, the header stays put, and only the content/sidebar/TOC panes scroll — never the host page. (This is the fix for G22/G23; it also makes the existing SPA scroll-to/anchor logic correct.)

**Shell contract (default `layout="locked"`):**

```css
.nvoos-docs-hub-root {
  --dh-app-height: 100dvh; /* @supports fallback: 100vh */
  height: var(--dh-app-height);
  min-height: 0;
  overflow: hidden; /* shell owns scroll; host page does not */
}
@supports not (height: 100dvh) {
  .nvoos-docs-hub-root { --dh-app-height: 100vh; }
}

/* Offsets when locked to the viewport: WP admin bar + theme header (filterable) */
.admin-bar .nvoos-docs-hub-root[data-layout="locked"] {
  --dh-app-height: calc(100dvh - var(--wp-admin--admin-bar--height, 0px) - var(--dh-top-offset, 0px));
}

.dh-layout {
  height: 100%;
  min-height: 0;
  grid-template-rows: var(--dh-header-height) minmax(0, 1fr);
}
.dh-header-area { position: static; } /* grid row, not sticky */
.dh-sidebar-area, .dh-main-area, .dh-toc-area {
  min-height: 0;
  overflow-y: auto;
  position: static;
  max-height: none;
  overscroll-behavior: contain;
  -webkit-overflow-scrolling: touch;
}
.dh-main-area { scroll-padding-top: 1rem; }
```

- **Modes:** `layout="locked"` (default — whole shell fits the viewport minus offsets; main/sidebar/TOC scroll independently), `layout="bounded"` (`height: var(--dh-bounded-height, min(80dvh, 900px))` — recommended when the shortcode sits mid-page under a hero), `layout="auto"` (legacy flow; only for themes that need natural height; keep the old sticky sidebar/TOC rules scoped to this mode). Add a global default setting + per-instance shortcode attribute + block attribute in `block.json`; sanitize/whitelist the enum and height values.
- **Offsets:** `--dh-top-offset` with filter `nvoos_docs_hub_layout_top_offset`; account for the WordPress admin bar; if the host theme has a fixed header, the site owner sets the offset via the filter/Additional CSS (documented in the block/shortcode help and settings).
- **Mobile / iOS:** drawer `height: 100dvh`, `padding-bottom: env(safe-area-inset-bottom)`, overlay `position: fixed; inset: 0`; lock background scroll while the drawer is open (toggle a class on the root, not globally on `body`); search dropdown `max-height: min(60dvh, 360px)`; `dvh` avoids the mobile URL-bar resize jump.
- **Focus / fullscreen reading:** optional user-triggered overlay (`position: fixed; inset: 0; z-index: 9999`) for “focus mode” (Escape/close restores; `aria-modal`, focus trap, labelled; never default; excluded from print). Dedicated route mode (Phase 4) is the recommended full-bleed public surface; a full-page template/shortcode attribute `fullscreen="1"` can simply let the shell be `100dvh` with no host chrome.
- **Scroll correctness with the router:** route change → main pane `scrollTo(0)` (existing `DocPage` effect now effective); heading anchors scroll inside main via `scrollIntoView` + `scroll-margin-top`; optional per-slug scroll restoration on back/forward (sessionStorage map); TOC scroll-spy via `IntersectionObserver` rooted at the main pane; focus moves to main on route change for screen readers; skip link targets `#nvoos-dh-main`.
- **Theme tokens (NDS bridge):** at `.nvoos-docs-hub-root` (light/default theme only) map the verified NDS tokens into the plugin's semantic variables with current values as fallbacks:

  ```css
  .nvoos-docs-hub-root {
    --dh-accent-primary: var(--nds-color-accent, #2563eb);
    --dh-accent-primary-hover: var(--nds-color-accent-hover, #1d4ed8);
    --dh-border-default: var(--nds-color-border, #e5e7eb);
    --dh-bg-primary: var(--nds-color-surface, #ffffff);
    --dh-text-primary: var(--nds-color-text-primary, #1a1a2e);
    --dh-font-sans: var(--nds-font-family, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif);
    --dh-spacing-sm: var(--nds-space-sm, 0.5rem);
    --dh-spacing-md: var(--nds-space-md, 1rem);
    --dh-transition-speed: var(--nds-transition-fast, 150ms);
  }
  ```

  Scoped so the explicit `[data-theme="dark"]` palette never inherits a light NDS surface; if the Design System addon exposes dark tokens, map them inside the dark block only under an opt-in setting. Keep every current `--dh-*` value as the fallback so the UI is unchanged when NDS is absent; keep the Pro SPA island bridge untouched. `theme_source` setting/filter: `auto` (default) | `nds` | `plugin`.
- **Design polish while touching the shell (same phase, time-boxed):** tighten chrome against the existing tokens (header spacing, search field width/focus ring, sidebar active state and group labels, TOC typography, content typography scale, code blocks/tables, focus-visible consistency, loading/empty/error states). Do **not** redesign beyond token usage; no remote fonts/icons/CDNs; keep all CSS scoped under `.nvoos-docs-hub-root` for theme coexistence. Iconography stays text/emoji/CSS or bundled SVG with a GPL-compatible license.
- **wp.org compliance for this work:** no remote assets/fonts (Guideline 8); sanitize/whitelist shortcode & block attributes; no untrusted inline scripts; all assets bundled in the plugin; ships free (no trialware); WCAG 2.2 AA (focus visibility, contrast, keyboard, reduced motion); no notice outside the plugin screens. The Playwright/visual checks are part of the Phase 0 acceptance (§7.2, §13).

---

## 7. Phased roadmap

### 7.1 Phase summary

| Phase | Theme | Effort | Depends on | Primary exit criteria |
|---|---|---|---|---|
| **0** | Content model, metadata & UI app-shell foundation | 6–8 dev-days | — | Frontmatter v2 parsed + surfaced in manifest/page/search; **viewport-locked shortcode/block shell (`locked` default, `bounded`/`auto`) + NDS token bridge**; lint CLI; `description`/tags populated end-to-end; SPA strings i18n'd |
| **1** | Agent-ready surface | 6–8 dev-days | Phase 0 | `llms.txt`/`llms-full.txt` conform to v2.1; `.md` routes + headers; Docs MCP `search`/`read_page`/`list_pages`/`submit_feedback` work with a real MCP client; discovery/server card present |
| **2** | Feedback, analytics & knowledge health | 7–10 dev-days | Phase 0 | Events + feedback stored (opt-in, privacy-safe), dashboard + CSV, zero-result/CTR, verification expiry/stale audit, agent feedback recorded |
| **3** | Search 2.0 | 5–8 dev-days | Phase 0 (+2 for logging) | Full-body/heading index, ranking, typo/phrase/synonyms, filters, snippets, `/search?q=` page, MCP search parity |
| **4** | Real URLs, SEO/GEO & structured data | 7–11 dev-days | Phase 0 (+1 headers) | `/docs/<slug>` HTML with head + JSON-LD + pre-rendered content; canonical/OG/robots/noindex; sitemap canonical; ETag/304; redirects |
| **5** | AI assistant with citations | 9–14 dev-days | Phase 3 (+2 analytics) | Opt-in Ask docs with citations, starter questions, page context, BYO/NV oOS provider, rate limits, feedback, disclosure |
| **6** | Authoring & contribution workflow | 10–16 dev-days | Phase 0 (+2/4 for preview/assets) | Admin editor + frontmatter form + lint + preview + drafts + revisions + media + suggest-edit; optional GitHub PR |
| **7** | Stretch: rich content, nav, personalization, i18n, versions, API reference, exports | 12–18 dev-days | Phases 0–4 | Directive components, custom nav, group gating/personalization, locales, versions, OpenAPI reference, PDF/static export, integrations, automations |

**Totals:** Phases 0–4 = 31–45 dev-days (≈ 6–9 weeks single engineer); Phases 5–6 = +19–30; Phase 7 = +12–18. Full programme 62–93 dev-days. Each phase ships independently (backward compatible, feature-flagged/default-off where external).

**wp.org gate applies to every phase:** no phase is complete until the definition-of-done in §10.1 passes (Plugin Check Docker run = 0 blocking errors, PHPCS + PHP compat + docs-hub JS lint/typecheck/build clean, `readme.txt` version/disclosures updated, guideline matrix rows signed off, uninstall/privacy hooks updated, no new remote assets).

### 7.2 Phase 0 — Content model, metadata & UI app-shell foundation (6–8 dev-days)

**Goal:** make metadata first-class and lock the shortcode/block to a viewport app shell (with NDS tokens) so every later phase reads from one schema and the SPA scrolls correctly.

Tasks:
1. Implement `NV_oOS_Docs_Hub_Frontmatter` (or extend Indexer): YAML-subset parser (scalars, quotes, `[]`/block lists, nested `verification`/`metadata` maps, booleans/nulls, size/depth caps); keep `frontmatter` raw-safe; tests for tricky inputs (colons in titles, quoted strings, arrays, nested, malformed, BOM, CRLF).
2. Extend indexer: computed fields (`verification_effective`, `is_public`, `is_searchable`, `is_indexable`, `visibility_signature`, `reading_time`, description fallback from first paragraph); include metadata in `slug_map` + tree entries (`description`, `tags`, `icon`, `sidebarTitle`, `type`, `status`, `verification`); `manifest.schema = 2`.
3. Filtering rules: `status: draft` excluded from public manifest/search/llms/mcp/sitemap for non-editors (visible to editors in settings preview only); `hidden` excluded from tree but page accessible; `noindex` reserved for Phase 4; `searchable: false` excluded from search index; `audience` parsed and enforced in manifest/page/search filtering via `nvoos_docs_hub_user_groups` mapping (public default unchanged).
4. Enrich search index entry (`description`, `tags`, `keywords`, `headings`, `source`, `plugin_name`, `type`, `searchable`, `visibility_signature`) while keeping the old fields; update FlexSearch adapter to use them.
5. Fix page payload to include `description`/`tags`/metadata (matching existing TS interfaces); update SPA `DocPage` to show description (if present) and verification badge (basic); update `Sidebar` to use `sidebarTitle`/`icon`/`hidden`.
6. Add `wp nvoos-docs lint` (frontmatter/heading/alt/code-language/anchor issues; `--format=json`, `--strict`) + `GET /lint` admin endpoint + settings card listing lint warnings; reuse in rebuild `finalize` to store `lint_summary` in manifest (optional).
7. i18n: localize React UI strings via `wp.i18n` (`@wordpress/element`/`@wordpress/i18n` dependency) or inject localized strings from PHP; ensure `wp_set_script_translations`; RTL sanity.
8. REST/settings: add `review_interval_days`, `site_description`, `feedback_enabled` (future), `llms_txt_enabled` (future) placeholders? Add only settings that Phase 0 actually uses to keep phase isolated.
9. **UI/UX app-shell lock + NDS token bridge (2–3 days):** implement §6.10 — shortcode/block `layout` attribute (`locked` default / `bounded` / `auto`) + optional `height` + global default setting; `--dh-app-height` (`100dvh` with fallback, admin-bar/theme offset), fixed grid shell (`height:100%`; `minmax(0,1fr)`; header non-sticky; panes are the only scroll containers with `overscroll-behavior: contain`); mobile drawer `100dvh` + safe-area; search dropdown `dvh` cap; print reset; NDS token mapping with fallbacks scoped to light/default theme; token polish pass for header/search/sidebar/TOC/content using `--dh-*`; update `block.json`, shortcode atts/help and settings; no remote assets.
10. **WordPress.org gate (§10.1):** update `readme.txt` only where this phase changes behavior (Phase 0 adds no remote calls); run PCP Docker check, PHPCS, PHP compat; ensure zero blocking errors.

Acceptance: PHPUnit tests for parser/indexer/manifest/search metadata + filtering; Vitest for Sidebar/DocPage; Playwright layout test (locked shell — window does not scroll while the main pane scrolls; header/sidebar/TOC stay fixed; `locked`/`bounded`/`auto`; mobile drawer; admin-bar offset; island `MemoryRouter` compatibility); NDS fallback test (no NDS → current values unchanged); `wp nvoos-docs lint --strict` exit codes; existing test suite green; Plugin Check clean.

### 7.3 Phase 1 — Agent-ready surface (6–8 dev-days)

**Goal:** any MCP client or agent can discover, search, and read the docs correctly, and any user can fetch Markdown + llms.txt.

Tasks:
1. `GET /llms.txt` + `GET /llms-full.txt` (rewrite + REST fallback `nvoos-docs/v1/llms.txt`); build from manifest cache (or pre-render in rebuild), per-path base (`docs_base`), spec-compliant ordering/sections; exclude non-visible/non-public; `Base URL`, summary setting; cache/ETag; gzip/streaming for full; tests against llmstxt v2.1 format checks; `wp nvoos-docs llms` inspection command.
2. `GET /{base}/<slug>.md` Markdown endpoint (rewrite + REST `pages/{slug}.md` fallback), `Content-Type: text/markdown; charset=utf-8`, visibility filtering, ETag; optional frontmatter include.
3. `Link`/`<link>` relations: add to Markdown responses now; to HTML in Phase 4 (stub helper prepared).
4. Docs MCP server: new `includes/mcp/class-nvoos-docs-hub-mcp.php` (JSON-RPC dispatcher) + REST route `POST /mcp` + rewrite `/{base}/mcp` or `/mcp` setting; implement `initialize`/`ping`/`tools/list`/`tools/call` with protocol version compatibility (streamable HTTP; align with `mcp-ai-sdk-v2-server-ops`); tools `search` (reuse `run_search` for now; upgraded in Phase 3), `read_page` (slug/path/section/max chars, returns markdown + metadata), `list_pages` (tree + metadata), `submit_feedback` (store into minimal feedback table/option stub; Phase 2 tables can be introduced here or in Phase 2 — recommend introducing the table now so feedback isn't lost); tool JSON Schemas + annotations; per-IP/site rate limits (transient counters; 429); respect public/context/audience visibility.
5. Discovery: `/.well-known/mcp`, `/.well-known/mcp.json`, `/.well-known/mcp/server-card.json`, `/.well-known/mcp/server-cards.json` (via rewrite/parse_request, REST fallback documented); content uses site URL + `mcp` endpoint(s).
6. `skill.md`: root `/skill.md` served from explicit source file (uploads/root) or generated template (name/description from settings, capabilities list, key entry points/sections, constraints); include in MCP resources list (Phase 7 full skill resources); basic `/skill.md` only in Phase 1.
7. SPA: "Connect AI" menu in header (copy MCP URL, copy `claude mcp add --transport http <name> <url>`), links to llms.txt/markdown for current page; accessible menu.
8. Readme/FAQ/settings: toggles for llms/mcp/markdown (default on for public pages? recommend on when public access on; no remote calls — pure local generation), rate-limit settings (sane defaults), docs for connecting Claude/ChatGPT/Cursor/Codex.

Acceptance: curl tests for llms.txt structure; MCP client smoke test (initialize → tools/list → tools/call search/read_page/list_pages/submit_feedback); rate-limit test; visibility tests (context/group/draft); ETag/304; PHPUnit + Vitest; Plugin Check.

### 7.4 Phase 2 — Feedback, analytics & knowledge health (7–10 dev-days)

**Goal:** close the knowledge-ops loop — measure use, collect feedback (including from agents), surface what needs attention.

Tasks:
1. Schema: create `{prefix}nvoos_docs_events` + `{prefix}nvoos_docs_daily` (dbDelta on activation/upgrade; version option); uninstall removal; privacy export/erase hooks.
2. Event REST: `POST /events` (batch array, max N), validation/sanitization, public but rate-limited + honeypot/DNT handling; server-side classification (`human|agent|crawler|unknown`); logging for page_view, search, search_click (wired into Phase 3 or now for existing search), feedback, ai_answer/ai_feedback (Phase 5).
3. Feedback REST: `POST /feedback` (page/section/code/agent, rating/comment/reason, contact optional), validation/rate limit; `GET /feedback` admin (filters, pagination); MCP `submit_feedback` writes here with `source_class=agent`; front-end widgets: footer thumbs (up/down + optional comment popover), section feedback toggle under H2 (settings), code block feedback (optional), all accessible + i18n'd; "Thank you" states, local dedupe so users don't re-vote.
4. Analytics aggregation: daily rollup job (or compute on write to `daily`), admin dashboard (`Insights`): date range, page views total + human/agent split, unique visitor estimate (per-day salted hash or approximate), top pages, top searches, zero-result searches, CTR by query, feedback summary (per page / section / code / agent), recent detailed feedback with dismiss; export CSV (admin-post/REST protected).
5. Search logging hooks into current `/search` route (query, result count, top slug), click events from SPA/`search_click`; zero-result list.
6. Content health: verification expiry check + `expired` notification list in dashboard/admin notice (scoped to plugin screen); stale audit (unmodified > `review_interval_days` or >90 default) list; broken links report enhancement (already in settings) links from dashboard; lint summary from Phase 0; `wp nvoos-docs audit` + `wp nvoos-docs stats` CLI.
7. Settings: `analytics_enabled` (recommended default off), `analytics_retention_days` (default 90; cap 365), `feedback_enabled`, `feedback_types`, `support_email`; `Feedback/analytics` docs in readme + Privacy section (first-party, no IP storage, DNT/GPC, opt-in).
8. Prune cron (`nvoos_docs_hub_prune_events`) scheduled daily; unscheduled on deactivate.

Acceptance: PHPUnit for schema/REST/permissions/classification/aggregation/pruning; Vitest for feedback widgets; dashboard capability tests; CSV export test; no PII stored (assert no IP/user-agent columns); retention test; Plugin Check privacy guidelines.

### 7.5 Phase 3 — Search 2.0 (5–8 dev-days)

**Goal:** find anything in the docs with relevant ranking, snippets, filters and a shareable results page.

Tasks:
1. Build search index v2 during rebuild `search` phase: full body × headings chunks (300–600 chars) per page, `title`, `description`, `keywords`, `tags`, `headings`, `source/plugin_name/type`, `boost`, `visibility_signature`; document frequencies; keep index size bounded (cap chunks/page, total budget setting); bump `search-index` schema version + cache invalidation.
2. Implement query pipeline + scoring in a dedicated class (`NV_oOS_Docs_Hub_Search`) shared by REST, MCP, and assistant retrieval: normalization, tokenization, stopwords, phrase, prefix, fuzzy (bounded), synonyms filter, field weights, boost, two-step grouping (title → heading → phrase → body), snippet builder with highlight ranges + anchor; deterministic tie-breaking.
3. Extend REST `GET /search`: `offset`, `source`, `tag`, `type`, `limit` (max 50/100), result shape (include breadcrumb/anchor/score/match_type); ETag/cache for identical queries? (cache public query results by hash + manifest version for short TTL, careful with logging); record search events (Phase 2) and click events.
4. SPA: update `SearchBox` (combobox a11y, top 5 + "See all results"), highlight snippets (safe HTML from server ranges), render breadcrumbs; add `/search?q=` results page route (HashRouter `#/search` and MemoryRouter island-compatible) with filters, pagination, empty-state suggestions (popular searches if analytics enabled, or section links); FlexSearch fallback parity (same fields, highlight not required offline).
5. MCP `search` tool uses the same engine (query/limit/source/tag), returns slug/url/snippet; assistant retrieval hook reused in Phase 5.
6. Config: `nvoos_docs_hub_search_synonyms`, `search_stopwords`, `search_weights`, `search_fuzzy_enabled`, `search_max_results`, `search_page_enabled`; settings UI minimal; docs.

Acceptance: PHPUnit unit tests for tokenizer/scorer (title > heading > body ordering, phrase, typo, stopword, boost, filters, pagination); fixture corpus search tests (expected top results for sample queries); Vitest for results page and a11y attributes; performance smoke test at 5k pages/index budget; MCP search parity test.

### 7.6 Phase 4 — Real URLs, SEO/GEO & structured data (7–11 dev-days)

**Goal:** every public doc page is a real, indexable, shareable URL with correct metadata and structured data, while keeping the SPA.

Tasks:
1. Route mode setting `route_mode_enabled` + `docs_base` (default `docs`); rewrite rules + query vars + `template_redirect`/`template_include` front controller (or `wp` hook); collision check against existing pages (settings warning + filter); activation checks; soft flush only on version change (`flush_rewrite_rules(false)` on activation/upgrade); canonical redirect from hash URLs is client-side (`location.replace`) + server 301 for legacy `?doc=` if any.
2. Pre-render HTML in rebuild `pages` phase: render Markdown → sanitized HTML using chosen PHP renderer (Decision D2), store in page payload/cache (`content_html`); match SPA heading ids/slugs (reuse `slugify_heading` semantics / github-slugger parity); sanitize with `wp_kses_post` + protocol/URL filtering; strip raw `<script>`/`<style>`/`on*` attributes; handle directives (callouts) as HTML components; images resolved (Phase 6 for local assets; for now remote/GitHub absolute links).
3. HTML document: title/description/canonical/robots (`noindex` when frontmatter noindex/hidden/draft or indexing disabled), OG/Twitter tags (image optional/static setting), JSON-LD `@graph` (`Organization`, `WebSite`, `WebPage`, `BreadcrumbList`, `TechArticle`/`APIReference` + custom `structuredData`), `<link rel=alternate type=text/markdown>` + `rel=describedby`, prev/next links, favicon/site icon passthrough; body includes pre-rendered content + mount point for SPA (hydrate/upgrade; or clean no-JS readable page with a button "Open in viewer" — decide D1; recommended: serve content HTML inside the theme's page template with SPA boot hidden until ready or progressive enhancement with the SPA replacing the shell); `Link` response headers.
4. Sitemap provider: emit `/{base}/{slug}` canonical URLs when route mode on; exclude hidden/noindex/draft/non-public-audience; `lastmod`; keep per-page batches; if route mode off, skip docs sitemap entries (avoid `#/slug`) + settings notice. Add docs sitemap reference to core sitemap index (already part of provider) and `robots.txt` filter snippet.
5. Redirects: `aliases`/`redirect_from` map + automatic slug-history redirects (previous slug_map → new on rename within the same source); 301 in route mode; loop/safety guard; internal link fixer suggestions account for aliases; `wp nvoos-docs redirects`.
6. ETag/conditional GET for manifest/page/search/llms/markdown/HTML: compute from `cache_version` + slug/signature; `If-None-Match` → 304; `Cache-Control` per visibility (public vs private/no-store); `Vary: Accept, X-WP-Nonce?` (avoid nonce in cache keys; public endpoints don't need nonce).
7. OG image (optional, 1–2 days): generate a 1200×630 PNG per page at rebuild using GD/Imagick if available (title/description/site color/site name; cached in uploads; fallback to site default image setting; never external). Skip gracefully if no image extension.
8. Search results route (`/{base}/search?q=`) + `noindex`; maybe route `/search` collision warning.
9. Readme: document route mode, metadata, sitemap/robots behavior, Content-Signal snippet (filter), no external calls.

Acceptance: PHPUnit for rewrite/query var/front controller routing, head meta/JSON-LD snapshot tests (validate JSON-LD against schema keys), sitemap URL tests, redirect tests, sanitizer tests (XSS vectors), ETag/304 tests; Playwright/HTTP checks for `/docs/slug` HTML (title/canonical/JSON-LD/content present without JS), hash URL compatibility; Plugin Check (flush rules discipline).

### 7.7 Phase 5 — AI assistant with citations (9–14 dev-days)

**Goal:** "Ask AI" answers questions from the docs with citations, under explicit opt-in and WP.org rules.

Tasks:
1. Provider abstraction (standalone): `NV_oOS_Docs_Hub_Assistant_Client` interface + adapters: `nvoos` (when base plugin active, use its provider router/chat service via existing APIs/filtered hooks), `openai_compat` (base URL + model + key), `anthropic`, `gemini`, `ollama` (local base URL, no key); config validation + "Test connection" button; secrets stored autoload-off/masked; filters.
2. Retrieval: use Phase 3 search engine to gather top chunks (with threshold + dedupe + per-page cap), assemble prompt (system instructions: grounded-only, cite, refuse/support routing; include current page context/selection; delimit excerpts; anti-injection); token budget trimming.
3. REST: `POST /assistant/ask` (`{question, page?, selection?, history?}` → `{answer, citations[], usage?}`), optional `stream: true` SSE/chunked; rate limits (per IP/site daily tokens/requests), max input length, timeout/retry/fallback; no persistence by default; error handling (provider 4xx/5xx) with clear messages; visibility-aware retrieval (same filtering as search).
4. UI: header "Ask AI" toggle/drawer + starter questions (settings/filter), messages list with markdown rendering + citations links (deep links to slug/anchor), "Ask about this page" button in DocPage/footer, copy answer; accessible dialog/drawer (focus trap, aria-live); `[nvoos_docs_assistant]` shortcode/block and SPA integration (works in island MemoryRouter).
5. Feedback + analytics: 👍/👎 on answers → `ai_feedback`; `ai_answer` event with source class/tokens metadata (no question text unless analytics row-level opt-in? recommend: log question text only when analytics enabled and retention applies — document); dashboard "Assistant" section: questions asked, low-satisfaction, unanswered/refusal list (content gaps).
6. Support routing: when assistant says it can't answer, show support email link / configured URL; optional ticket/help-center URL.
7. Security/compliance: prompt injection defences; don't send docs excerpts externally unless provider enabled (disclose in readme `== External Services ==` and settings notice); capability `manage_options` for config; capability check for logs; no keys in JS; per-provider endpoint allowlist; `wp_http` timeouts; guard against SSRF for configurable base URL (require https except localhost/ollama option).
8. Docs: settings help, sample questions, privacy note, cost warning, how to use with NV oOS base vs standalone.

Acceptance: PHPUnit with fake provider (mock HTTP) for prompt assembly/citation parsing/rate limits/refusal; visibility test (assistant never leaks restricted pages); no-key fallback message; Vitest for assistant UI (citations render, focus, aria-live); readme disclosure test (grep); manual smoke against Ollama (no cost) and one provider.

### 7.8 Phase 6 — Authoring & contribution workflow (10–16 dev-days)

**Goal:** subject-matter experts can create/edit docs in wp-admin without Git, safely and with history/preview; engineers keep Git.

Tasks:
1. Capability + settings: `nvoos_docs_edit` (mapped to `manage_options` by default; filterable), `editor_enabled` (default on? gateway capability), `editable_sources` default `['uploads']`; admin page "Docs Editor" under Settings → NV oOS Docs Hub (or submenu).
2. Page list/tree from manifest (search/filter, create new page with slug/path validation inside uploads content dir, rename with alias auto-add); file operations module (`NV_oOS_Docs_Hub_Writer`): safe path resolution (realpath containment + `is_link()` checks), atomic write (tmp + rename), sanitize filename, max size, only `.md`; never touch other sources unless allowed.
3. Editor UI: Markdown textarea (with preview pane rendered via a preview REST endpoint using same renderer pipeline as Phase 4/content area; sanitize), frontmatter form (fields from Appendix B; writes YAML), validation (lint results inline), Save draft (`status: draft`) / Publish, slug/alias handling, insert-media button (WP media library → markdown), keyboard shortcuts basic; unsaved-change guard.
4. Revisions: save snapshot on each write to `uploads/nvoos-docs-hub/revisions/<slug>/<UTC-timestamp>.md` (plus author id + message option), cap per page (e.g. 20), list + view + diff (simple line diff) + restore; cleanup on uninstall optional setting.
5. Preview: `GET /preview?slug=…` (authenticated, capability) renders the current draft/file (including unsaved payload via `POST /preview` with content) through the same Markdown pipeline & SPA shell; draft pages visible only to editors in manifest when authenticated (`status: draft` + capability).
6. Media/assets: upload via WP media library (or direct) into a docs assets folder/attachment; rewrite relative links/images in renderer (Phase 4 HTML + SPA) to the served URL; served via WP attachments or guarded uploads URL; MIME allowlist (images: png/jpg/jpeg/gif/webp/avif/svg? sanitize SVG or disallow; pdf allowed), size cap; alt-text lint reminder.
7. "Suggest an edit" front-end link: for users with edit capability → opens editor for that page; for guests/logged-in without capability → optional (setting) mailto/issue link or a simple pending-suggestion form (store as feedback kind `suggestion` with proposed text, shown in admin editor/review list) — keep v1 simple: capability link + configured edit URL.
8. Trigger rebuild on publish (async; staging swap) so published changes appear without manual rebuild; "Save & preview" keeps draft; optimistic UI status (rebuild queued).
9. Optional GitHub PR mode (time-boxed; maybe Phase 6.5 / Phase 7): for remote repo pages with a token having write scope (explicit opt-in), "Propose change" creates a branch/commit/PR via GitHub API (allowlist remains `api.github.com`); never default; readme External Services update (GitHub writes) — evaluate wp.org guidelines carefully (user-initiated, disclosed).
10. Audit: record who edited which slug/when (WP user + action) in a small log or reuse events table (`edit` type); capability checks on all surfaces; nonce everywhere (admin-post/REST + `wp_localize_script`).

Acceptance: PHPUnit for writer path containment/symlink refusal/atomic write/revisions/capability/nonce; REST preview sanitization (XSS payloads); Vitest for editor form/lint/preview; Playwright e2e create → draft → publish → visible/rebuilt; uninstall cleanup; Plugin Check.

### 7.9 Phase 7 — Stretch (12–18 dev-days, prioritize per demand)

- **Rich content & components:** directive blocks in the Markdown pipeline/SPA + PHP renderer: `tabs`, `steps`, `cards`, `accordion`, `code-group`, `badge`, `frame`, `icon`, `update`, `prompt`, `tree`, `mermaid` (bundle local), `visibility` (human/agent/groups); reusable snippets (`::include{file=}` with containment/cycle guard) + variables (`{{...}}`); related pages (manual `related` + auto from tags); landing page layouts.
- **Custom navigation config:** optional `docs.json`-like config (or filter) for groups/tabs/anchors/icons/order/external links/hidden; nested tree; tabs/anchors.
- **Personalization & groups:** UI to assign `audience`, group-aware manifest/pages/search/llms/mcp/sitemap caching; visibility component; per-group dashboard; public share links for private pages (signed expiring tokens, capability-free, disclosed).
- **i18n content:** locales (`/{locale}/` or frontmatter), language switcher, per-locale search/index, `hreflang`, localized UI complete; RTL audit.
- **Versions/products:** versions config (`v1`/`v2`), version switcher, canonical latest, old-version `noindex`, MCP `search` version param, search filter.
- **API reference:** OpenAPI/AsyncAPI/GraphQL loader from local/remote files → generated reference pages (`APIReference` JSON-LD, endpoint components, code samples); interactive playground later (proxy/gating decision); large separate proposal if pursued.
- **Exports & integrations:** PDF/HTML print export; static/offline bundle export; hook-based analytics/support script settings; event streaming/webhooks; Slack capture via NV oOS tools; agent authoring + automations (agent-style doc drift PRs via GitHub token); A2A agent card + skills discovery endpoints; WebMCP.
- **Authenticated MCP:** `/authed/mcp` with WP application passwords/OAuth (or client credentials scoped to groups); MCP resources for `skill.md`.

---

## 8. Quick wins

_Each win is under a day and should ship before or inside Phase 0._

1. Include `description` and `tags` in page payload + manifest tree entries + search index (fixes the TS/interface drift and makes FlexSearch useful).
2. Fix `extract_frontmatter()` for quoted values/quoted colons and flow arrays (`tags: [a, b]`) — small parser patch with tests.
3. Stop emitting `#/slug` fragment URLs in the sitemap provider when no route mode exists (or add `noindex` meta to the embed page); add a settings notice explaining.
4. Add `noindex`, `hidden`, `searchable`, `status: draft` filtering in manifest/search (basic guards) before full schema work.
5. Localize hardcoded React strings (`Loading documentation…`, `Search docs…`, `No results found.`, `Docs`, `Last updated:`, `Edit on GitHub`, etc.) via `wp.i18n`/injected strings.
6. Add `Link: rel="alternate"; type="text/markdown"` header + simple `/wp-json/nvoos-docs/v1/pages/{slug}.md` route (precursor to Phase 1).
7. Add a `wp nvoos-docs lint` skeleton (frontmatter YAML parse errors, missing title, unlabeled code fences, skipped headings).
8. Add `ETag`/304 support to `GET /manifest`, `/pages/{slug}`, `/search` keyed on `cache_version`.
9. Add copy-llms-txt / copy-MCP placeholder UI hook and `nvoos_docs_hub_llms_txt_enabled` filter scaffold.
10. Update folder README for `addons/docs-hub` with the metadata schema + cache-visibility rule once Phase 0 lands.
11. **Lock the shortcode to the viewport (0.5 day):** switch `.dh-layout` from `min-height: 80vh` + sticky panes to `height: var(--dh-app-height)` (`100dvh`/fallback), `minmax(0, 1fr)` body row and pane-only scroll (`overflow-y: auto; min-height: 0; overscroll-behavior: contain`); drop sticky positioning on header/sidebar/TOC; keep a `layout="auto"` escape hatch. This alone fixes page-scroll drift and makes `DocPage`’s pane scroll-to work.
12. **NDS token fallback mapping (0.25 day):** rewrite the `--dh-*` light/default declarations as `var(--nds-*, <current>)` for the verified NDS tokens; keep the dark block untouched; add a `theme_source` filter. No visual change without NDS, brand match with it.

---

## 9. Decisions requested

| ID | Decision | Options | Recommendation | Needed by |
|---|---|---|---|---|
| **D1** | Public docs URL strategy | (a) keep hash-only embed SPA; (b) add opt-in "docs route mode" pretty URLs + server-rendered HTML; (c) move entirely to routes | **(b)**: route mode default on for new installs? Safer: opt-in setting, default **off** for upgrades, **on** for fresh installs with warning; keep hash/embed fully supported | Phase 4 start |
| **D2** | Server-side Markdown rendering for pre-render/SEO | (a) bundle GPL-compatible PHP parser (e.g. `league/commonmark` or `Parsedown`) and sanitize; (b) render only `<head>` metadata and leave body to SPA; (c) pre-render HTML with a hand-rolled minimal renderer matching remark | **(a)** with `wp_kses_post` + strict allowlist and contract tests vs the SPA renderer (heading ids parity); (b) as fallback if bundle-size/licensing review objects. Check plugin ZIP size + Plugin Check. | Phase 4 start |
| **D3** | Analytics & feedback defaults (wp.org privacy posture) | (a) opt-in explicit toggle default **off**; (b) default on, opt-out | **(a) default off** for row-level analytics + feedback; settings screen explains what is stored; aggregate-only mode optional; DNT/GPC honored; no IP storage. Feedback widget can still be enabled independently (default off too) | Phase 2 start |
| **D4** | AI assistant provider/run mode | (a) NV oOS base plugin provider router when active + BYO key standalone + disabled default; (b) NV oOS only; (c) hosted NV oOS cloud service | **(a)** — default `off`, admin explicitly enables and chooses `nvoos` (if base active) or `byok` (OpenAI-compatible/Anthropic/Gemini/Ollama); update `readme.txt` External Services + settings disclosure; no cloud dependency | Phase 5 start |
| **D5** | Authoring scope | (a) wp-admin Markdown editor for uploads source + optional GitHub PR mode later; (b) Git-only (no editor); (c) full CMS | **(a)** — editor for uploads source only by default, capability-gated, revisions + draft + preview; GitHub PR mode deferred to Phase 6.5/7 opt-in | Phase 6 start |
| **D6** | Audience/group model | (a) map `audience` names to WP roles/capabilities/custom user meta via filter (`nvoos_docs_hub_user_groups`), per-signature cache keys; (b) custom WP taxonomy/roles; (c) keep PHP filters only | **(a)** — low friction, filterable, works with WooCommerce membership/member plugins later; cache key by signature; default `audience` absent = today's behavior | Phase 0 design, enforce Phase 0/7 |
| **D7** | Versions/i18n timeline | (a) defer both to Phase 7; (b) i18n locales earlier; (c) versions earlier | **(a)** defer, but keep `version`/`locale` frontmatter reserved and UI i18n in Phase 0 | Phase 7 planning |
| **D8** | Docs MCP auth & write tools | (a) public read-only `/mcp` + `submit_feedback` only; authenticated MCP in Phase 7; no write/content tools ever in Docs Hub (write via editor); (b) write tools (edit pages) via MCP | **(a)** — matches Mintlify's Docs MCP (read + feedback) vs admin MCP separation; write MCP is a later, separately gated feature (needs OAuth/capability/audit) | Phase 1 start |
| **D9** | `noindex` vs `.md`/llms/MCP visibility | (a) `noindex` excludes only external search (page still available in `.md`/llms/MCP/search unless `searchable:false`); (b) `noindex` excludes everywhere | **(a)** per Mintlify semantics: `noindex` = external SEO; `searchable:false` = internal search/assistant/MCP; `hidden` = nav/sitemap/search unless indexing=all; docs draft/audience always excluded from all public surfaces | Phase 0/1 implementation |
| **D10** | PHP minimum version | (a) keep `Requires PHP: 7.4`; (b) bump to 8.1 for new code/typing | **(a)** for now (wp.org reach); write PHP 7.4-compatible code (`str_starts_with` guarded/existing polyfills style already used in repo), unless a chosen library (commonmark) requires 8.x — then bump to 8.1 with readme update | Phase 0/4 |
| **D11** | Shortcode/block layout default and viewport offset | (a) `locked` default (`100dvh` minus admin-bar/offset) + `bounded`/`auto` overrides; (b) `bounded` default for mid-page embeds; (c) keep `auto` default | **(a)** `locked` default (owner request — the SPA should not scroll the host page), with `bounded` recommended when embedded mid-page below a hero; global setting to restore the old flow if a site needs it; admin-bar offset automatic, theme-header offset via `--dh-top-offset`/filter | Phase 0 (UI) |
| **D12** | NDS token bridge scope | (a) auto-map verified light NDS tokens into `--dh-*` with current fallbacks (light/default only; dark palette untouched) + `theme_source` filter; (b) opt-in only; (c) no bridge (Pro console keeps its own) | **(a)** — works out of the box on WP pages when the Design System addon is active, no-op without it; the existing island bridge in the console continues to work; no remote fonts/assets | Phase 0 (UI) |

---

## 10. Non-goals and constraints

- **No hosted dependency / no vendor telemetry.** Docs Hub stays functional offline with local uploads; all new agent/AI/analytics features are first-party or explicitly opt-in external services disclosed in `readme.txt`.
- **No default remote calls.** `llms.txt`, `.md`, MCP, analytics are local. AI calls happen only when an admin enables a provider. GitHub import remains opt-in and unchanged.
- **No breaking changes** to existing REST routes (`nvoos-docs/v1/manifest|pages|search|rebuild…`), shortcode/block attributes, WP-CLI commands, settings keys, hash routes, Pro SPA island (`mountDocsHub`, `router: 'memory'`), or the local-first default.
- **No rewriting the React SPA in a new framework**, no MDX runtime, no React 19/20 major changes beyond what already ships; bundle remains self-contained IIFE built by esbuild.
- **No server-side page builder**: Markdown + directive components only.
- **No full SSO/OAuth identity provider** for readers (use WordPress auth + groups mapping); authenticated MCP/OAuth deferred to Phase 7 if needed.
- **Scope deferrals:** API reference/OpenAPI generation and Slack/agent authoring are acknowledged benchmark capabilities but explicitly phase-7 stretch or separate proposals (large scope, dependent on product decisions).
- **WordPress.org discipline (all 18 guidelines, every phase):** Plugin Check zero blocking errors; no bundled remote scripts/fonts; no `flush_rewrite_rules()` on every request; text domain `nvoos-docs-hub`; all output escaped; all input sanitized/unsanitized correctly; nonces/capabilities; privacy exporter/eraser; uninstall cleanup; External Services + Privacy + Source Code + Third-Party Libraries sections updated. **See §10.1 for the full guideline-by-guideline matrix and per-phase definition of done.**
- **Privacy:** no IP storage, no cross-site tracking, no cookies for analytics, DNT/GPC honored, short retention, export/erase; feedback email optional/minimized.

### 10.1 WordPress.org Plugin Guidelines — compliance matrix & per-phase gate

Authoritative list: https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/ (18 guidelines, last updated 2026-03-11; mapping from `.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md`). **Every phase must leave this matrix green.**

| # | Guideline (condensed) | How this plan complies | Enforced / verified by |
|---|---|---|---|
| 1 | GPL-compatible licensing; bundled code/data/images compatible | Plugin GPLv3+; new libraries (Markdown renderer, icons, Mermaid) vetted GPL-compatible with license notices; NDS mapping is CSS variables only | `LICENSE`/readme headers; PCP license check; dependency review at D2 |
| 2 | Developer responsible for contents/actions; verify third-party licenses | New deps recorded with license/source; no copied code; provider HTTP client written in-house or GPL lib | PR checklist; `== Third-Party Libraries ==` updated |
| 3 | Stable version always available from the directory | Release discipline unchanged (tag → ZIP → SVN trunk/tags) | Release workflow; `.wordpress-org/README.md` |
| 4 | Code mostly human readable — no obfuscation; ship source/build tooling | esbuild `/*!` banners with source repo + build steps for every JS/CSS entry (incl. new assistant/editor entries); `== Source Code ==` kept current | PCP code-quality checks; banner grep test; readme review |
| 5 | No trialware — no locked/paywalled features | Phases 0–6 ship in the free plugin; checkout upsell remains the separate-addon pattern (no feature gating, no upsell nudges inside the docs UI) | Settings/UI review; PCP; reviewer reply |
| 6 | SaaS only for real functionality and documented (ToS/privacy) | AI assistant opt-in (`off` default), BYO/NV oOS provider, ToS/privacy links in settings + `== External Services ==`; GitHub PR mode opt-in documented; MCP/llms/analytics local | `readme.txt == External Services ==` per phase; settings copy; audit agent |
| 7 | No tracking without explicit informed consent; no phone-home; document collection | Analytics/feedback opt-in (default off), aggregate/no IP, DNT/GPC, retention + eraser; no phone-home; page-view logging documented in `== Privacy ==` | Settings default tests; privacy exporter/eraser tests; PCP; readme Privacy |
| 8 | No executable code via third-party systems; no CDN JS/CSS/fonts; no remote update/install | All JS/CSS bundled; NDS mapping uses local CSS variables only; no Google Fonts/CDN; Mermaid bundled locally (Phase 7); MCP/llms/analytics local | PCP; bundle/CSS grep for remote URLs; auditor rule |
| 9 | Nothing illegal/dishonest/offensive; no fake reviews/black-hat SEO | Docs tooling only; JSON-LD truthful from page metadata; no SEO spam | Manual review; audit checklist |
| 10 | No embedded links/credits without explicit opt-in; “Powered by” default OFF | No attribution/backlink injected into docs pages; “Edit on GitHub” is existing explicit setting; MCP/assistant URLs are site URLs, not vendor | UI review; grep for injected credits |
| 11 | No admin-dashboard hijacking — dismissible, contextual notices only | Verification-expiry/lint/insights notices scoped to plugin screens (`settings_page_nvoos-docs-hub`, Insights screen), dismissible; no site-wide notices | `get_current_screen()` guard tests; PCP; audit |
| 12 | Readmes must not spam — ≤ 5 tags, no keyword stuffing, no affiliate links | Keep 3 tags; Features/FAQ/Screenshots in plain language; no affiliate/backlink content | readme review; PCP readme checks |
| 13 | Use WordPress bundled libraries — don’t ship copies | No bundled jQuery/HTTP libs; use `wp_remote_*`, WP HTTP API, WP media/uploader, WP cron; PHP Markdown lib (D2) only if not in core and disclosed | Dependency audit; PCP `library_core_files` |
| 14 | Avoid frequent SVN commits; descriptive messages; releases only | Process unchanged — commit per release, not per change | Release runbook |
| 15 | Version must increment each release; trunk readme reflects current version | Each phase release bumps header `Version`, constant, `readme.txt Stable tag`, `CHANGELOG.md` | PCP readme checks; release checklist |
| 16 | Complete plugin at submission — no placeholders | Plugin stays complete after every phase; readme at ZIP root; no empty dirs | PCP `no_plugin_readme`; packaging checks |
| 17 | Respect trademarks — no other product’s term as the slug’s initial term | Slug stays `nvoos-docs-hub`; benchmark names (Mintlify) only in this internal proposal, never public strings/readme | PCP `trademarked_term`; readme/UI copy review |
| 18 | Directory team reserves maintenance rights | Factor review feedback loops into the release timeline; reviewer-reply notes updated | `WPORG-REVIEW-COMMERCE-NOTES.md`; submission playbook |

**Per-phase definition of done (wp.org gate):**
1. Plugin Check Docker run on the staged `nvoos-docs-hub` ZIP-shaped tree: **0 blocking errors** (severity 5; only the documented `OffloadedContent` allowlist exception for the GitHub importer); report saved with the PR.
2. `composer run lint` (PHPCS incl. repo sniffs), `composer run lint:compat` (PHP 8.1–8.4), docs-hub `npm run lint`, `npm run typecheck`, `npm run build` all clean.
3. `readme.txt` updated where the phase changed behavior: `Stable tag` = header `Version`, `Tested up to`, Features/FAQ, `== External Services ==` (any new remote call — AI provider, GitHub PR writes), `== Privacy ==` (analytics/feedback/AI), `== Source Code ==` (new bundles), `== Third-Party Libraries ==` (new deps). Changelog entry added.
4. Guideline matrix rows touched by the phase re-checked and signed off in the PR description (which rows, what evidence).
5. No `flush_rewrite_rules()` on every request (soft flush on activation/version change only); uninstall removes new tables/options/transients; privacy exporter/eraser updated for new stored data.
6. Existing + new tests green (PHPUnit, Vitest, Playwright); no new remote assets (grep bundle/CSS for remote URLs).

---

## 11. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Route mode collides with existing WP pages/rewrite rules or loses pretty permalinks on hosts without rewrite | Medium | High | Configurable base + collision detection at settings save; REST fallback for every route (`/wp-json/nvoos-docs/v1/...`); feature flag default off; tests on plain permalinks and subdirectory installs; health check panel |
| Pre-rendered HTML diverges from SPA rendering (heading ids, callouts, links) | Medium | Medium | Shared slugify/heading rules (already mirrored), golden-file snapshot tests comparing PHP vs SPA output on fixtures; sanitize output testing; treat SPA as source of truth for interactive |
| Server-side Markdown lib increases ZIP size / licensing or Plugin Check friction | Medium | Medium | Evaluate `league/commonmark` (MIT) vs lightweight subset; vendor with license notice; disclose source (already `== Source Code ==`); measure ZIP size; fallback `<head>`-only mode (D2b) |
| Analytics/feedback create privacy or wp.org review findings | Medium | High | Default off; aggregate/no IP; DNT/GPC; retention; privacy policy/readme sections; exporter/eraser; capability checks; independent security review before release |
| Audience/group gating leaks through caches (manifest/transients/public cache headers) | Medium | High | Visibility signature in cache keys; post-filter every surface (manifest/page/search/sitemap/llms/markdown/mcp/assistant); `private, no-store` for restricted responses; tests for cross-principal leakage |
| AI assistant sends content to third-party or leaks prompt-injected behaviour | Medium | High | Default off; explicit opt-in + provider disclosure; grounded-only prompt with delimiters; refuse when no excerpts; no PII in logs; rate/token caps; SSRF guard on base URL; no training claims in docs |
| Search 2.0 index size/memory blows up on huge docs (5k files) | Medium | Medium | Chunk caps per page, total size budget setting, incremental rebuild, lazy load/paginate; benchmark fixtures; fallback to current matching if index unavailable |
| MCP endpoint abuse / rate limiting missing | Medium | Medium | Per-IP + per-site transient/object-cache counters; max request size/time; read-only tools; 429 + Retry-After; no write tools; capability checks for feedback spam (honeypot/kill switch) |
| Editor data loss / path traversal / symlink issues | Low–Medium | High | Atomic write temp+rename; realpath containment + `is_link()` first (existing pattern); revisions before write; nonce + capability; tests for symlink/traversal; never follow symlinks |
| Performance regression on every page (meta/JSON-LD/HTML generation) | Medium | Medium | Rebuild pre-render into cache (no per-request markdown); ETag/304; transient caching; avoid DB on public read paths; benchmarks |
| Scope creep (API reference, automations) delays core parity | High | Medium | Phased roadmap with explicit deferrals; Phases 0–4 define MVP; Phase 5–6 gated on demand; Phase 7 separate proposals if large |
| i18n retrofit of React bundle is incomplete (untranslated strings, RTL issues) | Medium | Low | Phase 0 localization pass for all existing strings; extract with `@wordpress/i18n`; RTL CSS audit; missing-translation checks in CI |
| Tests drift (existing docs-hub tests + new surfaces) | Medium | Medium | Extend PHPUnit (`tests/` in `addons/docs-hub` and main plugin suite?), Vitest, Playwright; include new files in CI plugin-check/Tests; PHPCS on new classes |

---

## 12. Success metrics

Primary KPIs (measured by Phase 2 analytics once enabled; baseline today = none):

- **Agent readiness:** `llms.txt` Lighthouse/agentic checks pass; MCP client smoke test (Claude/Cursor/ChatGPT) returns correct pages for a fixed query set; `search`/`read_page` tool success > 99%.
- **Findability:** top-20 query coverage for a fixed query set (target: expected top result in top 3 for ≥ 80%); zero-result rate < 5% of searches; search CTR (clicks/search) tracked.
- **Answer quality (Phase 5):** % answers with ≥1 citation (target 100% of grounded answers); thumbs-up rate; refusal rate (should be "not found" not hallucination); unanswered questions reviewed weekly → content tasks.
- **Content health:** % pages verified/current (target 80% for KB); % pages past review interval (trend down); broken internal links = 0 in CI (`--strict`); lint warnings trend down; stale pages flagged.
- **Feedback loop:** page feedback participation; pages with negative feedback triaged < 7 days; median time to fix flagged pages.
- **SEO/GEO (Phase 4):** indexed pretty URLs count; structured data valid (Rich Results/structured-data test); sitemap valid; AI assistant/search engine citations observed.
- **Contribution:** edits via wp-admin editor vs Git; time from "suggest edit" to publish; number of pages with owners.
- **Reliability:** rebuild duration/errors; cache hit ratio; 304 ratio; 429 rate; plugin Check zero errors; PHPUnit/Vitest/Playwright green.
- **Counter-metrics:** no increase in page TTFB > 10% without SSR cache; bundle size growth budget (document current size before/after; target < +30% JS for AI/editor chunks); no PII stored (privacy audit).

---

## 13. Validation plan

Per phase:
- **Unit/integration (PHPUnit):** frontmatter parser, indexer metadata/filtering, search scoring/tokenizer, REST endpoints (permissions, nonces, validation, rate limits), sitemap/rewrites/redirects, JSON-LD/head output, sanitizer/XSS fixtures, event/feedback/analytics tables + pruning, MCP dispatcher (`initialize`, `tools/list`, `tools/call`, errors, visibility, rate limits), editor writer (path containment, symlink, atomic write, revisions), AI prompt assembly/citations (mocked provider), privacy exporter/eraser, uninstall.
- **Frontend (Vitest/jsdom):** Sidebar/DocPage metadata + verification badge, SearchBox combobox & results page, feedback widgets, assistant drawer (citations, aria-live, focus), editor form/lint/preview, i18n string loading.
- **E2E (Playwright, existing docs-hub test setup):** embed shortcode, island mode, route mode `/docs/<slug>` HTML without JS (title/canonical/JSON-LD/content), `/docs/<slug>.md`, `/llms.txt`, MCP over HTTP with a real client or protocol fixture, feedback submit → dashboard visible, editor create/draft/publish → page live, search → results page → click → logged event.
- **Standards/conformance:** llms.txt v2.1 shape checks (H1 first, `>` summary, `Base URL`, H2 file lists, links); MCP JSON-RPC schema validation + `mcp-ai-sdk-v2-server-ops` dual-era checks; JSON-LD schema validation; HTML/WCAG axe checks (existing dev axe + CI audit for key pages); **Playwright layout suite** for `locked`/`bounded`/`auto` (window scroll vs main-pane scroll, header/sidebar/TOC fixed, admin-bar offset, mobile drawer safe-area, search dropdown, island `MemoryRouter`, print reset) and NDS token fallback (computed styles unchanged without NDS, mapped with NDS); Plugin Check Docker run with zero blocking errors; PHPCS (`composer run lint` + custom sniffs); PHP compat (`composer run lint:compat`); docs-hub `npm run lint`/`typecheck`/`build`; grep bundles/CSS for remote URLs; Vitest snapshots.
- **wp.org phase gate (§10.1):** every phase runs the PCP Docker check, updates `readme.txt` version/disclosures, signs off the 18-guideline matrix rows touched by the phase, and re-checks uninstall/privacy hooks for new data.
- **Manual:** screen reader pass (NVDA/VoiceOver) on search/results/feedback/assistant; keyboard-only pass; mobile viewport; RTL sanity; screen-reader heading structure on route-mode HTML; dark/light contrast spot check (4.5:1 / 3:1).
- **Privacy/security review:** verify no IP/UA stored in analytics; DNT/GPC behavior; cache leakage tests across principals; rate limit tests; editor path/symlink tests; uninstall removal; readme External Services/Privacy review before wp.org submission.

---

## 14. Sources

All fetched 2026-12-18.

**Mintlify**
- Knowledge base use case: https://www.mintlify.com/use-cases/knowledge-base
- Mintlify docs index (`llms.txt`): https://www.mintlify.com/docs/llms.txt
- Documentation index (208 pages): https://www.mintlify.com/docs/_llms/en/documentation.txt
- Create a knowledge base: https://www.mintlify.com/docs/guides/knowledge-base.md
- About knowledge bases: https://www.mintlify.com/docs/base/index.md
- Verify pages and add properties: https://www.mintlify.com/docs/base/verify-pages.md
- Docs MCP server: https://www.mintlify.com/docs/ai/model-context-protocol.md
- Mintlify admin MCP: https://www.mintlify.com/docs/ai/mintlify-mcp.md (referenced in index; summary behavior)
- `skill.md`: https://www.mintlify.com/docs/ai/skillmd.md
- Assistant: https://www.mintlify.com/docs/assistant/index.md
- Feedback collection: https://www.mintlify.com/docs/optimize/feedback.md
- Search configuration: https://www.mintlify.com/docs/optimize/search.md
- SEO: https://www.mintlify.com/docs/optimize/seo.md
- GEO guide: https://www.mintlify.com/docs/guides/geo.md
- Accessibility guide: https://www.mintlify.com/docs/guides/accessibility.md
- Maintenance guide: https://www.mintlify.com/docs/guides/maintenance.md
- Analytics overview: https://www.mintlify.com/docs/analytics/index.md
- AI-native documentation / agent-ready content / Markdown export / llms.txt / hidden pages / navigation / redirects / pages / settings / editor / automation / versions / i18n: listed in the documentation index above.

**Standards & external**
- llms.txt v2.1 specification: https://llmstxt.org/
- Diátaxis documentation framework: https://diataxis.fr/
- Web Content Accessibility Guidelines (WCAG) 2.2 Quick Reference: https://www.w3.org/WAI/WCAG22/quickref/
- Schema.org `TechArticle`: https://schema.org/TechArticle (and `BreadcrumbList`, `WebPage`, `WebSite`, `Organization`)
- Agents skills specification: https://agentskills.io/specification
- Model Context Protocol: https://modelcontextprotocol.io/ (tool annotations and remote MCP guidance referenced via Mintlify)
- Content Signals Policy: https://contentsignals.org

**Our codebase (ground truth)**
- `addons/docs-hub/` v0.5.3 — `readme.txt`, `CHANGELOG.md`, `README.md`, `nvoos-docs-hub.php`, `uninstall.php`
- `addons/docs-hub/includes/` — plugin, scanner, indexer, cache, CLI, remote repo, link fixer, sitemap provider, settings, shortcode, block, REST, jobs/rebuild pipeline/state/job, job source, checkout; `rest/class-nvoos-docs-hub-rest.php`
- `addons/docs-hub/src/` — `App.tsx`, `index.tsx`, `api/manifest-client.ts`, `search/flexsearch-adapter.ts`, `routes/DocPage.tsx`, `components/{Sidebar,SearchBox,ContentArea,PageFooter,PrevNext,RightTOC,Breadcrumbs,Callout,CodeBlock}.tsx`, `styles/main.css`, `theme/tokens.ts`, tests
- Related proposals: `docs/project/proposals/087-docs-hub-native-island-proposal.md`, `docs/project/proposals/docs-hub-broken-link-repair-proposal.md`, `docs/project/proposals/107-storefront-content-surface-gap-analysis.md`, `docs/project/proposals/196-standalone-media-studio-wporg-proposal.md`, `docs/project/proposals/211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md`
- Skills/playbooks: `.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md`, `.agents/skills/mcp-ai-wpoos-spa-ui/SKILL.md`, `.agents/skills/mcp-ai-sdk-v2-server-ops/SKILL.md`, `.agents/skills/mcp-ai-wpoos-checkout-integration/SKILL.md`

---

## Appendix A — Mintlify knowledge-base capability inventory

Consolidated from the fetched sources, for reference during implementation (not all are in scope):

**Content & metadata**
- Page frontmatter: `title`, `description`, `icon`, `sidebarTitle`, `slug`/path, `keywords`, `boost`, `hidden`, `noindex`, `searchable`, `canonical`, `metatags`, `og:*`/`twitter:*`, `structuredData`, `verification { status, expiresAt }`, `metadata` (owner + custom properties).
- MDX & components: callouts, accordions, badges, banner, cards, code groups, color, columns, examples, expandables, fields/response fields, frames, icons, MDX/JSX, mermaid, panel, prompt, steps, tabs, tooltips, tree, update/changelog, visibility, reusable snippets + variables, page modes/custom layouts, React components, third-party libraries.
- Media & files: images, embeds, files served/CDN-optimized, `.mintignore`.
- Hidden pages vs `noindex` vs `searchable: false`; related topics; redirects; snippets.
- Search keywords, ranking boost, result snippets, max results, filters (product/version/section), full-page search results.
- Versions/products/tabs; locales/languages; custom 404.

**Navigation & structure**
- `docs.json`: groups/pages/tabs/anchors/products/versions/languages/navbar/footer/banner/contextual menu; monorepo nested path; multi-repo setups and GitHub Action; hidden groups/pages; page modes.

**Agent-ready**
- Docs MCP server (`/mcp`, `/authed/mcp`) with `search`, `query docs filesystem`, `submit_feedback`; MCP resources (`skill.md`); version/language search filters; WebMCP (`search_docs`, `read_page`, `get_site_overview`, `read_skill`, `navigate_page`).
- Discovery: `/.well-known/mcp`, `/.well-known/mcp.json`, server cards (`/.well-known/mcp/server-card.json`, `server-cards.json`).
- `llms.txt`, `llms-full.txt`; Markdown export `.md`; `rel=alternate`/`describedby`; Content-Signal robots directives.
- `skill.md` (agentskills.io), `/.well-known/skills/index.json`, `/.well-known/agent-skills/index.json` + per-skill `SKILL.md` with sha256 digest, `/.well-known/agent-card.json` (A2A).
- Contextual menu: copy MCP URL/install command, Cursor/VS Code connect.
- Rate limits (per-user IP 5,000/hr; per-site 10,000/hr public, 5,000/hr authenticated search/query; 429).
- Authenticated MCP OAuth + client credentials (`grant_type=client_credentials`, groups).

**AI**
- Assistant: cited answers from docs/specs, starter/sample questions, page/selection context, attachments, code copy, screenshot/diagram questions, follow-ups, support routing (email/help center/Zendesk/Plain), embed API, BYO model, `Assistant.md` instructions, assistant skills, billing/credits.
- Agent: dashboard agent + Slack + MCP write (Mintlify admin MCP) + web editor agent; Autopilot (keeps docs updated on merged code changes; screenshots); automations (scheduled/repo push/webhook triggers, predefined automations); `AGENTS.md` customization; PR creation and review.

**Editor & workflow**
- Web editor: visual/Markdown, drag/drop navigation, media upload, branches/PRs, live preview, comments/suggestions, page restore, private pages, share to web (public link + `.md`/`Accept: text/markdown`), review/approval, keyboard shortcuts; desktop app.
- Git: GitHub/GitLab/Bitbucket/Azure Repos; PR previews; deployment history; rollbacks; static export; self-host; subpath hosting; CSP; custom domains.

**SEO/GEO**
- Auto meta tags, OG images (auto + custom background/static), canonical, robots/noindex, sitemap, robots.txt + Content-Signal, JSON-LD `@graph` (Organization, WebSite, WebPage, BreadcrumbList, TechArticle/APIReference) + custom `structuredData`, SEO paths/metatags; GEO writing rules; AI crawler allow-list.

**Analytics & feedback**
- Traffic (visitors, page views, referrers, human vs agent split, traffic classification), popular pages, assistant conversations/topics/satisfaction, search (queries, zero-result, CTR, most-clicked), engagements/funnels, savings, dashboard activity, 365-day retention, CSV export, S3 event streaming; integrations (GA4, GTM, Plausible, Fathom, PostHog, Mixpanel, Segment, Amplitude, Clarity, Hotjar, LogRocket, Heap, Adobe, Pirsch, Clearbit, Hightouch); support (Intercom, Front), privacy (Osano, OneTrust, Transcend).
- Feedback: thumbs page ratings, contextual comments (+ optional email), section feedback (`##`), code snippet feedback, edit suggestions/raise issue (public repos), dismiss, agent feedback via MCP, CSV/API export, feedback by page.
- Verification & properties: statuses, expiry, owner notifications, custom typed properties, verification metadata in Git (`verification`, `metadata`).

**Access, security, ops**
- Authentication: password, OAuth, JWT, email OTP invitations, Mintlify-managed private pages; groups-based access; reader invites; SSO/SAML/SCIM; session security/IP allowlist; roles (owner/admin/publisher/editor/commenter/viewer); audit logs; security contact.
- API docs: OpenAPI/AsyncAPI/GraphQL/SDK references, interactive playground, overlays, `x-mint` extensions, code samples.
- Exports: offline zip, PDF.
- Reliability: 1.4B+ visits, 2B+ agents, 99.99% uptime (use-case page claims).

## Appendix B — Proposed frontmatter schema v2

| Field | Type | Default | Used by | Notes |
|---|---|---|---|---|
| `title` | string | first H1 / filename | all | required-recommended; lint warning if missing |
| `description` | string | first paragraph excerpt | search index, meta description, llms.txt, cards, MCP | max ~300 chars |
| `slug` | string | path-derived | routing, URLs | sanitized slug; duplicate suffixing preserved |
| `order` | int | 999 | sidebar order | existing |
| `sidebarTitle` | string | `title` | sidebar | optional short label |
| `icon` | string | — | sidebar/cards (Phase 7) | emoji or named icon |
| `tags` | string[] | `[]` | search, filters, related | YAML list |
| `keywords` | string[] | `[]` | search boost keywords | YAML list |
| `type` | enum | `how-to`? (optional) | navigation/filter/lint hints | `tutorial|how-to|reference|explanation` |
| `status` | enum | `published` | visibility | `published|draft|deprecated`; draft hidden from public surfaces; deprecated banner |
| `hidden` | bool | `false` | nav/sitemap/search indexing | direct-link only |
| `noindex` | bool | `false` | external SEO + JSON-LD + sitemap | still available to internal search/MCP unless `searchable:false` |
| `searchable` | bool | `true` | search/assistant/MCP index | excluded when false |
| `boost` | float | `1.0` | search ranking | clamp 0.1–10 |
| `audience` | string[] | `[]` | visibility groups | empty = default (public_access policy) |
| `owner` | string | `''` | verification/ownership | free text in Phase 0; WP user mapping in Phase 2 |
| `review_interval_days` | int | setting (default 90) | stale audit | per-page override |
| `verification.status` | enum | `not_verified` | badge, payload, MCP | `verified|outdated|not_verified` (`expired` computed) |
| `verification.expiresAt` | ISO-8601 string | — | expiry computation | omit = indefinite |
| `metadata` | map<string,scalar> | `{}` | custom properties | bounded key/value lengths |
| `aliases` / `redirect_from` | string[] | `[]` | redirects | old slugs/paths |
| `related` | string[] | `[]` | related pages (Phase 7) | slugs |
| `canonical` | URL string | route URL | SEO | override |
| `structuredData` | map \| list \| `@graph` | — | JSON-LD | appended after generated entities; requires `@type` |
| `toc` | bool | `true` | right TOC | optional hide |
| `last_modified` override? | — | file mtime | not in frontmatter (derived) | keep derived |

Parser rules: UTF-8 BOM tolerated; `---` fences; comments allowed? (keep simple: ignore `#` lines); arrays as `[a, b]`, block `- item`, or comma-separated string fallback; nested maps via indentation (max depth 3; only for `verification`, `metadata`, `structuredData`); reject/ignore non-scalar values in `metadata`; sizes capped (frontmatter block ≤ 32 KB); never `eval`/`unserialize`.

## Appendix C — Proposed contracts and payload sketches

### C.1 `llms.txt` example (v2.1)

```markdown
# NV oOS Docs

> Documentation and internal knowledge for the Open Operator System: guides, reference and runbooks for building and running AI assistants on WordPress.

Base URL: https://example.com/docs/

Important notes:

- Pages marked "verified" are checked against the current release; "outdated" pages may not match.
- Machine-readable Markdown is available by appending `.md` to any page URL.

## Getting started

- [Quickstart](quickstart.md): Install the plugin, create the first assistant, run a tool.
- [Configuration](configuration.md): Settings, providers, and API keys.

## Guides

- [Deploy runbook](deploy-runbook.md): Safe deploy and rollback procedure.

## Reference

- [REST API](../../reference/api/rest-api.md): MCP-REST endpoints and authentication.
```

Excluded from the file: `context` source (never public), drafts, hidden/noindex pages? (hidden pages excluded; noindex pages included only if visible? decide: directory mirrors visibility, not external-index policy; keep hidden/draft/audience-filtered out), `searchable:false` pages remain in directory (they are reachable; searchability is internal-only per D9).

### C.2 Docs MCP tool contracts (v1)

```jsonc
// tools/list → one entry
{
  "name": "search",
  "title": "Search documentation",
  "description": "Search indexed documentation and return titles, snippets and Markdown links.",
  "inputSchema": {
    "type": "object",
    "properties": {
      "query": { "type": "string" },
      "limit": { "type": "integer", "minimum": 1, "maximum": 20, "default": 8 },
      "source": { "type": "string" },
      "tag": { "type": "string" }
    },
    "required": ["query"]
  },
  "annotations": { "readOnlyHint": true, "destructiveHint": false, "idempotentHint": true, "openWorldHint": false }
}
```

Tools: `search` (above), `read_page` (`{ slug | path, section?, max_chars? }` → `{ slug, title, markdown, metadata:{ description, last_modified, verification, owner, tags }, url, md_url }`), `list_pages` (`{ prefix?, source? }` → `{ pages: [{ slug, title, description, source, verification_status, url }] }`), `submit_feedback` (`{ path|slug, message, kind? }` → `{ recorded: true, id }`, annotations non-read-only).

Transport: `POST /mcp` JSON-RPC 2.0; `Accept: application/json, text/event-stream`; stateless per request; `initialize` returns `{ protocolVersion, capabilities: { tools: {}, resources: {} }, serverInfo: { name: "nvoos-docs-hub", version } }`. Rate limit headers/429 on excess.

### C.3 Discovery documents

```json
// GET /.well-known/mcp
{
  "version": "1.0.0",
  "transport": "http",
  "url": "https://example.com/mcp",
  "servers": [
    { "name": "public", "url": "https://example.com/mcp", "transport": "http", "authentication": "none" }
  ]
}
```

`/.well-known/mcp/server-card.json` includes `name`, `version`, `url`, `transport`, `description`, `capabilities: { tools: true, resources: true }`, `authentication: "none"`, `tools: [ …tool schemas + annotations… ]`.

### C.4 Markdown negotiation & link headers

```http
GET /docs/quickstart HTTP/1.1
Accept: text/html

HTTP/1.1 200 OK
Content-Type: text/html; charset=utf-8
Link: </docs/quickstart.md>; rel="alternate"; type="text/markdown", </docs/llms.txt>; rel="describedby"
ETag: W/"<cache_version>-quickstart"

GET /docs/quickstart HTTP/1.1
Accept: text/markdown

HTTP/1.1 200 OK
Content-Type: text/markdown; charset=utf-8
```

### C.5 Feedback/event payloads

```json
// POST /wp-json/nvoos-docs/v1/feedback
{
  "slug": "deploy-runbook",
  "kind": "page",              // page | section | code | agent | suggestion
  "rating": "down",            // up | down | null
  "comment": "Step 3 is out of date.",
  "section_anchor": null,
  "page_url": "https://example.com/docs/deploy-runbook"
}
```

```json
// POST /wp-json/nvoos-docs/v1/events (batch)
{
  "events": [
    { "type": "page_view", "slug": "quickstart" },
    { "type": "search", "query": "deploy rollback" },
    { "type": "search_click", "query": "deploy rollback", "result_slug": "deploy-runbook" }
  ]
}
```

Server response `{ accepted: n }`; client uses `navigator.sendBeacon` when available; server derives `source_class`, `day`, timestamps; rejects > 50 events/request.

### C.6 JSON-LD `@graph` sketch (Phase 4)

```json
{
  "@context": "https://schema.org",
  "@graph": [
    { "@type": "Organization", "@id": "https://example.com/#organization", "name": "Example", "url": "https://example.com" },
    { "@type": "WebSite", "@id": "https://example.com/#website", "url": "https://example.com", "name": "Example", "publisher": {"@id": "https://example.com/#organization"} },
    { "@type": "WebPage", "@id": "https://example.com/docs/quickstart#webpage", "url": "https://example.com/docs/quickstart", "name": "Quickstart", "description": "…", "isPartOf": {"@id": "https://example.com/#website"}, "dateModified": "2026-12-18T00:00:00Z", "breadcrumb": {"@id": "https://example.com/docs/quickstart#breadcrumb"} },
    { "@type": "BreadcrumbList", "@id": "https://example.com/docs/quickstart#breadcrumb", "itemListElement": [ {"@type": "ListItem", "position": 1, "name": "Docs", "item": "https://example.com/docs/"}, {"@type": "ListItem", "position": 2, "name": "Quickstart", "item": "https://example.com/docs/quickstart"} ] },
    { "@type": "TechArticle", "@id": "https://example.com/docs/quickstart#article", "headline": "Quickstart", "description": "…", "dateModified": "2026-12-18T00:00:00Z", "mainEntityOfPage": {"@id": "https://example.com/docs/quickstart#webpage"}, "author": {"@id": "https://example.com/#organization"}, "publisher": {"@id": "https://example.com/#organization"} }
  ]
}
```

### C.7 Search result shape (Phase 3)

```json
{
  "slug": "deploy-runbook",
  "title": "Deploy runbook",
  "description": "Safe deploy and rollback procedure.",
  "snippet": "…roll back with wp nvoos-docs rebuild --sync after reverting…",
  "highlights": [ { "start": 42, "end": 53 } ],
  "anchor": "rollback",
  "score": 14.2,
  "match_type": "heading+body",
  "url": "https://example.com/docs/deploy-runbook#rollback",
  "md_url": "https://example.com/docs/deploy-runbook.md",
  "source": "uploads",
  "plugin_name": "General"
}
```

## Appendix D — File-level impact map

| Area | Files (existing) | New files (proposed) |
|---|---|---|
| Frontmatter/metadata | `includes/class-nvoos-docs-hub-indexer.php`, `includes/jobs/class-nvoos-docs-hub-rebuild-job.php`, `.../rebuild-pipeline.php` | `includes/class-nvoos-docs-hub-frontmatter.php`, `includes/class-nvoos-docs-hub-visibility.php` |
| Lint/health | `includes/class-nvoos-docs-hub-cli.php`, `includes/admin/class-nvoos-docs-hub-settings.php` | `includes/class-nvoos-docs-hub-lint.php`, `includes/class-nvoos-docs-hub-audit.php` |
| Search 2.0 | `includes/rest/class-nvoos-docs-hub-rest.php`, `src/search/flexsearch-adapter.ts`, `src/components/SearchBox.tsx`, `src/api/manifest-client.ts` | `includes/class-nvoos-docs-hub-search.php`, `src/routes/SearchResults.tsx` |
| Agent surface | `nvoos-docs-hub.php`, `includes/class-nvoos-docs-hub-plugin.php`, `includes/rest/class-nvoos-docs-hub-rest.php` | `includes/class-nvoos-docs-hub-llms.php`, `includes/class-nvoos-docs-hub-markdown.php`, `includes/mcp/class-nvoos-docs-hub-mcp.php`, `includes/class-nvoos-docs-hub-discovery.php`, `includes/class-nvoos-docs-hub-skill.php` |
| Routes/SEO | `includes/class-nvoos-docs-hub-sitemap-provider.php`, `includes/shortcode/class-nvoos-docs-hub-shortcode.php` | `includes/class-nvoos-docs-hub-router.php`, `includes/class-nvoos-docs-hub-renderer.php` (PHP Markdown pre-render + sanitize), `includes/class-nvoos-docs-hub-seo.php` (meta/JSON-LD/OG), `includes/class-nvoos-docs-hub-redirects.php` |
| Analytics/feedback | `includes/class-nvoos-docs-hub-plugin.php`, `uninstall.php`, `includes/rest/class-nvoos-docs-hub-rest.php`, `includes/admin/class-nvoos-docs-hub-settings.php` | `includes/class-nvoos-docs-hub-events.php`, `includes/class-nvoos-docs-hub-feedback.php`, `includes/class-nvoos-docs-hub-analytics.php`, `includes/admin/class-nvoos-docs-hub-insights.php`, `src/components/Feedback.tsx` |
| Assistant | provider/chat usage, frontend | `includes/assistant/class-nvoos-docs-hub-assistant.php`, `...-provider-*.php` adapters, `src/components/AssistantPanel.tsx`, shortcode/block for `[nvoos_docs_assistant]` |
| Editor/media | `includes/admin/*` | `includes/class-nvoos-docs-hub-writer.php`, `includes/class-nvoos-docs-hub-revisions.php`, `includes/class-nvoos-docs-hub-media.php`, `includes/admin/class-nvoos-docs-hub-editor.php`, `src/editor/*` or admin JS (esbuild entry), REST preview/edit routes |
| UI/UX app-shell & tokens | `src/styles/main.css`, `src/App.tsx`, `src/routes/DocPage.tsx`, `src/components/{Sidebar,SearchBox,RightTOC}.tsx`, `includes/shortcode/class-nvoos-docs-hub-shortcode.php`, `includes/block/block.json`, `includes/block/class-nvoos-docs-hub-block.php`, `includes/admin/class-nvoos-docs-hub-settings.php` | `src/styles/tokens.css` (or NDS mapping block in `main.css`), `src/__tests__/layout.test.tsx`, Playwright layout spec |
| Tests | `addons/docs-hub/tests/*`, main `tests/` patterns | `tests/test-docs-hub-*.php` additions per module; Vitest additions; Playwright e2e |
| Docs/readme | `readme.txt`, `README.md`, `CHANGELOG.md`, `docs/remote-repos.md` | `docs/agent-ready.md`, `docs/metadata-schema.md`, `docs/analytics-privacy.md`, `docs/assistant.md`, `docs/editor.md`; folder README per convention |

*End of Proposal 212.*
