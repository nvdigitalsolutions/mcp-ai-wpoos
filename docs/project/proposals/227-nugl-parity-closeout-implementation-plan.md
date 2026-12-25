# Proposal 227 — NUGL design / component / page parity close-out (implementation plan)

> **Status:** planned (2026-12-22). Companion to
> [226](./226-nugl-design-conversion-implementation-plan.md) (the design
> conversion) and [223](./223-forge-live-wire-third-party-feed-proposal.md)
> (§8b routes). Scope: the **remaining parity gaps** between the `nugl.com`
> React-SPA design and the forged `staging.nugl.com` build at
> `nodejs-1695560-6832307.cloudwaysnodeapps.com`.
>
> Verified against the **live design** on 2026-12-22 (`curl https://nugl.com/...`)
> and the built forge site (`forge verify` → 13/16 applicable, 0 defects).

---

## 1. What is already at parity (do not redo)

Shipped in 226: the designed home (3 bands, `home.layout: nugl-wire`), flat
post routes `/<slug>/`, 5 section landings, 27 nested category archives
(`/category/<parent-chain>/` + `/page/N/`), `/news`, `/shop`,
`/tools/edible-dosage-calculator`, `/contributors`, search/404/coming-soon,
the 14-component story vocabulary, the design nav (`design.chrome.nav`), the
sanitizer a11y normalisations (`page structure` 0 defects).

---

## 2. The measured parity gaps

Measured on `https://nugl.com` (design) vs the built forge site, per page type
and component:

| # | Gap | Design does | Forge does (now) | Why it matters |
|---|---|---|---|---|
| 1 | **`/latest` route** | `/latest` in sitemap (`<loc>https://nugl.com/latest</loc>`), `<h1>All original stories.</h1>` | `/posts/` (h1 "Posts") | wrong route name + wrong H1; the design's archive index URL is `latest` |
| 2 | **`page-toolbar` is a count line** | `<p class="page-toolbar">537 stories · page 1 of 45</p>` (`/latest`), `149 stories · page 1 of 13` (`/section/business`), `109 stories · page 1 of 10` (`/category/business`) | `PageToolbar.astro` exists as a **chip `<nav>`** and is **never rendered** | the component's contract is wrong; the count line is a design element on 3 page types |
| 3 | **`/latest` is paginated** | pagination `aria-label="Pagination"`, `rel="next" href="/latest?page=2"`, `page 1 of 45` | posts index dumps all 536 cards on one page, no pagination | 536 cards is a huge page; design paginates 12/page (537/12 = 45) |
| 4 | **`/section/*` is paginated** | `149 stories · page 1 of 13`, pagination | section landing renders all posts, no page | same; section `grow` = 45 posts is fine but `business` = 149 |
| 5 | **count line on `/category/*`** | `109 stories · page 1 of 10` | category pages paginate but no count line | the design shows the count on every paginated archive |
| 6 | **`/posts/` is not the design URL** | — | `/posts/` indexed in sitemap | must 301 to `/latest/` (one hop) so the design URL is canonical |
| 7 | **`/contributors/` lists nobody** | contributor names? | `rest_user_enum_blocked` (401) → `_embedded.author` empty → `post.data.author` undefined → notice | author data is blocked at the source; needs a decision, not a code bug |
| 8 | **author/contributor detail route** | `/contributors/<slug>/`? | not built | only build if authors are browsable |
| 9 | **Legal pages use `PageDetail`** | legal page polish (`legal-page`, `legal-updated`) | `[slug].astro` → `PageDetail` | `LegalPage.astro` exists, unused |
| 10 | **Search page is legacy markup** | design chrome | old `search.astro` form/list | only page type not on the vocabulary |
| 11 | **`design language` 80%** (passes ≥60) | — | scale overlap 63%, spacing 71%, concept no | advisory; not a blocker |

**Not gaps (decisions recorded):**
- `/shop/` is a design landing (no Woo in `staging.nugl.com`).
- `bands` / `band flow` gates **skip** (`design.bandParity: false`).

---

## 3. Industry standards used (researched 2026-12-22)

1. **Pagination** — each page carries its **own self-referencing canonical**
   (Google: never canonicalise page 2+ to page 1); `rel="prev"`/`rel="next"` is
   a hint (Google ignores it for indexing, harmless to emit); the design's
   `?page=N` is a client-side SPA pager — a **static site should serve crawlable
   path-based pages** (`/page/N/`), which is what our category route already
   does.
2. **Route naming / redirects** — preserve the design's public URL at the URL
   level (`/latest`), and **301 the old one** (`/posts/`) in one hop
   (`redirects.json`). Forge rule: one canonical route per URL, no chains.
3. **Author pages** — schema.org `Person` for the author entity; an author
   archive is optional (build only when authors are browsable); a blocked
   `users` endpoint is a source constraint, not a page bug (render a notice).
4. **Accessibility** — the count line is a `<p>` (not a `<nav>`), the pager is
   `<nav aria-label="Pagination">` with `rel="prev"/"next"`, and every archive
   keeps the single-`h1` + `h2→h3` outline the 226 a11y work established.
5. **Static-tier paging** — no client JS index (CSP + ClientRouter-free rule);
   server-rendered links only.

---

## 4. Work items (in order)

### Phase A — `/latest` is the archive index (highest value)

| # | Step | Files | Gate |
|---|---|---|---|
| A1 | **`lib/latest-paths.ts`** — shared pure helpers: `LATEST_PAGE_SIZE = 12`, `latestPagePath(page)` (`/latest/` for 1, `/latest/page/N/` for N), `latestPages(total)`, plus a **`paginate(items, size)`** re-export (or move the generic `paginate` to a tiny `lib/pagination.ts` used by category + latest + sitemap — avoid a circular import). | `templates/blog/src/lib/latest-paths.ts` (new), `templates/blog/src/lib/pagination.ts` (new) | tsc |
| A2 | **`src/pages/latest/index.astro` + `src/pages/latest/page/[page].astro`** — the paginated archive: `PageHeader` (eyebrow "Archive", title **All original stories.**), `PageToolbar` status line, `StoryGrid`, `Pagination`; self-canonical per page; JSON-LD `WebPage` + breadcrumb. | new routes | `astro check`, build |
| A3 | **`/posts/` → `/latest/` redirect** — delete `src/pages/posts/index.astro` when the profile opts in? No: `/posts/` still exists for other sites. Add a profile opt-in `routes.latest: '/latest'` (or a `latest` profile flag) that (a) emits `/latest` routes, (b) adds the one-hop `/posts/` → `/latest/` redirect to `redirects.json`, (c) swaps the sitemap's `/posts/` entry for `/latest/`. Default off → every existing site unchanged. | `lib/types.ts` (`routes.latest`), `lib/scaffold.ts` (emit the route pair only when on; prune when off), `redirects.json.ts`, `sitemap.xml.ts` | scaffold test + verify |
| A4 | **`sites/nugl.json`** — `routes: { posts: 'flat', latest: true }`. | `sites/nugl.json` | verify |

**Route decision (recorded):** `/latest/` is the canonical index; `/posts/`
301s to it; the sitemap lists `/latest/` (not `/posts/`); `page 2+` are
`/latest/page/N/` (crawlable, self-canonical, `rel=prev/next`).

**Scaffold contract:** `/latest` is a **profile opt-in** (`routes.latest = true`),
because not every source has an archive index route and re-pointing `/posts/`
is a site-level decision. Absent → the existing `/posts/` behaviour, byte-identical.

### Phase B — `PageToolbar` becomes the design's count line

| # | Step | Files | Gate |
|---|---|---|---|
| B1 | **Rewrite `PageToolbar.astro`** to the design contract: `{ count: number, page: number, totalPages: number, noun?: 'stories' \| 'stories'..., label?: string }` → `<p class="page-toolbar">537 stories · page 1 of 45</p>` (a `<p>`, not a `<nav>`; the count uses the `stories` noun, locale-free formatting `toLocaleString('en-US')`). Keep the `page-toolbar` class (CSS already exists for a chip row — replace with the count-line style). | `templates/blog/src/components/PageToolbar.astro`, `global.css` | `astro check` |
| B2 | **Wire it** into `/latest` (A2), `/section/*`, `/category/*` — inside `PageHeader`'s `toolbar` slot, after the header, matching the design's position (`page-toolbar` right before the grid). | `pages/latest/*`, `pages/section/[section].astro`, `pages/category/[...slug].astro` | verify |
| B3 | **Remove the dead chip-nav contract** (the old `items/current` props + `.page-toolbar__chip` CSS if no longer used). | `PageToolbar.astro`, `global.css` | class coverage |
| B4 | **Pagination on `/section/*`** (the design paginates `149 stories · page 1 of 13`) — `/section/<slug>/page/N/`, 12/page, self-canonical; the section route becomes a `[...parts]` or a page route pair. | `pages/section/[section].astro` (+ `page/[page].astro` or a catch-all), `lib/latest-paths.ts` (share the pager) | `astro check`, build |

**`/section/*` route shape:** the current `[section].astro` is one page per
section. Paging needs `/section/<slug>/page/N/` — the simplest Astro shape is
to change the route to `[...parts].astro` under `pages/section/` and parse
`<slug>` / `<slug>/page/<n>` (the same pattern as `category/[...slug].astro`).
Keep the landing at `/section/<slug>/` (no `/page/1`).

### Phase C — the remaining page types (small, independent)

| # | Step | Files | Gate |
|---|---|---|---|
| C1 | **Legal pages → `LegalPage`** — a selector in `[slug].astro`: a page whose slug is in a `legalSlugs` list (default `terms`, `terms-of-service`, `privacy-policy`, `cookie-policy`) renders `LegalPage` (eyebrow, title, updated date from `modified`, body). A profile-level `legalSlugs` override. Default: keep `PageDetail` (byte-identical) — opt in via the profile (`legal: true`?) or auto-detect the four docs. **Decision: auto-detect the four common slugs** (they are unambiguous legal docs) and render `LegalPage`; other pages unchanged. | `pages/[slug].astro`, `components/LegalPage.astro` | `astro check` |
| C2 | **Search page → design vocabulary** — `PageHeader` + `StoryGrid`-styled results (the Pagefind JS stays). | `pages/search.astro` | build |
| C3 | **Contributors data decision** — the source blocks `users` (401). Options: (a) keep the notice (current), (b) derive from a contributors page body, (c) a profile `contributors` list. **Recommendation:** keep the notice + document the source constraint; do not fabricate names. | doc only | — |
| C4 | **Author detail route** — only if contributors exist; **skip** until C3 has data. | — | — |

### Phase D — verification + bookkeeping

| # | Step | Gate |
|---|---|---|
| D1 | Re-scaffold + build NUGL; `/latest/` 200 (paged), `/posts/` → `/latest/` one-hop, `/latest/page/2/` renders 12 cards, `/section/<slug>/page/2/` renders, count lines on `/latest`, `/section/*`, `/category/*`. | build exit 0 |
| D2 | `forge verify sites/nugl.json --target … --feeds --minimal` → page structure 0 defects, route keys no duplicate, scorecard unchanged or better. | 13/16 applicable |
| D3 | e2e: a leg asserting `/latest` + paging + the count line + the `/posts/` redirect (the flat-routes leg is the natural home). | e2e green |
| D4 | Docs: 226 §1.3 table cells → ✅; 227 status; README 227 entry; forge skill notes (`routes.latest`, `PageToolbar` count contract, section paging). | docs |

**Then**: 226 Phase 3 (profile finalise) → Phase 4 (lock → deploy → smoke →
rollback).

---

## 5. Definition of done

> **Status (2026-12-22): shipped.** A — `/latest/` is the canonical archive index
> (45 pages, 12/page) + `/posts/` one-hop 301 (`routes.latest: true`, profile
> opt-in; sitemap lists `/latest/` + its paged URLs). B — `PageToolbar` is now
> the design's count line (`N stories · page X of Y`; a `<p>`, not a `<nav>`)
> wired on `/latest`, `/section/*` and `/category/*`;
> `/section/<slug>/page/N/` paging added. C — legal docs (`terms-of-use`,
> `privacy-policy`, …) render via `LegalPage`; search page uses `PageHeader`.
> Verified on NUGL: `astro check` 0 errors, build exit 0, 730 pages,
> `verify --feeds --minimal` → **13/16 applicable, 3 skipped, `page structure`
> 0 defects**. Tests: `tests/pagination.test.ts` (4), `scaffold.test.ts` (2
> latest), e2e flat leg (latest h1 + count + sitemap + redirect + no
> `/posts/index.html`).
>
> **Known source limitation (not a bug):** the design's `/section/business`
> says 149 stories; our section landing (mapped to the WP `business` category)
> says 27 (tree 109 for `/category/business/`). The design's *sections* are a
> broader editorial grouping the WP source does not model; the profile's
> `sections` map `slug → category`, so the count follows the category. Same for
> `/terms-of-use`: staging's page body is `<p></p>` (the source document is
> empty), so `legal-body` is empty on that source.
>

- [ ] `/latest/` renders the design's archive index (`<h1>All original stories.</h1>`,
      count line, 12-card grid, pagination `/latest/page/N/`, self-canonical).
- [ ] `/posts/` is a one-hop 301 → `/latest/` (profile opt-in).
- [ ] `page-toolbar` is the design's count line on `/latest`, `/section/*`,
      `/category/*` (a `<p>`, not a `<nav>`).
- [ ] `/section/<slug>/page/N/` pages render (12/page).
- [ ] legal pages render through `LegalPage`.
- [ ] search page uses the shared vocabulary.
- [ ] every `/latest/page/N/` self-canonical; `rel=prev/next` emitted in head.
- [ ] `verify --feeds --minimal` ≥ 13/16 applicable, `page structure` 0 defects.
- [ ] `astro check` 0 errors, build exit 0, e2e green.

## 6. Risks

- **Route churn for `/posts/`** — only under the profile opt-in; default
  behaviour unchanged for every other site. One-hop redirect, no chain.
- **Section route shape** (`[section].astro` → `[...parts].astro`) — the
  `getStaticPaths` hoisting gotcha (226 §1.3): helpers live in an imported
  module.
- **Astro pre-render** — the SSR scaffold injects `prerender = true` into every
  emitted route; new `latest/page/[page].astro` gets it automatically.
- **Count-line formatting** — `toLocaleString('en-US')` in SSG; stable across
  builds.
