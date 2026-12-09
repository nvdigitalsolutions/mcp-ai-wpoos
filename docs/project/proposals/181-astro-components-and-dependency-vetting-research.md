# Proposal 181 — Astro components, dependency vetting, and report tooling

Status: **research + shipped components** · Date: 2026-12-04 · Owner: forge /
storefront tracks

## 1. Scope and method

Two questions: (1) which open-source Astro components and platform features
should enhance `examples/nvoos-astro-forge` and
`examples/nvoos-astro-velocity`; (2) how do we keep every external source safe
and maintained. Candidates were checked against npm registry metadata, OSV at
the **exact resolved version**, npm provenance attestations, install scripts,
licence, maintainer count, weekly downloads, and GitHub repository health
(archived, last push, last commit, releases). Verdicts use the new gate:
`PASS` / `REVIEW` / `FAIL` (`bin/vet-npm-package.mjs --self-test` pins the
policy offline).

Baseline at the evaluation date: `astro@7.4.14` (MIT, 12.4M dl/wk, no OSV
advisory), forge template deps clean, velocity dependency tree had 9 high
advisories — all traceable to the dev-only `@lhci/cli@0.15.1` subtree. 30+
candidates were evaluated across the component and chart/diagram/report sets.

## 2. Vetting gate (shipped)

`node bin/vet-npm-package.mjs <pkg…>` (or `--package-json <path>`, `--json`,
`--strict`, `--no-github`, `--self-test`).

| Verdict | Meaning | Trigger examples |
|---|---|---|
| PASS | adopt | recent release, ≤1y repo activity, known licence, provenance |
| REVIEW | owner-approved reason required | single maintainer + <50k dl/wk, >1y npm cadence, unknown licence, >1y repo push |
| FAIL | never adopt | OSV advisory, deprecated, archived, install script, copyleft in an MIT app, unlicensed, abandoned >2y |

Policy lives in `AGENTS.md` (Security and Privacy → External dependency and
source vetting), `bin/README.md`, and both Astro skills. Prefer a built-in or
first-party `@astrojs/*` capability over a third-party package when equivalent.

## 3. Component / platform evaluation

| Candidate | Evidence | Verdict | Decision |
|---|---|---|---|
| Astro built-in `prefetch` | Astro 7 docs; no dependency | PASS (platform) | **Deferred** — it injects a module script into EVERY page, and the e2e pins maintenance/coming-soon pages to zero `<script>`/`<link>` (a holding page must survive a broken build). Revisit only with a per-page opt-out. |
| Astro built-in Fonts API (`fonts` + `<Font>`) | Astro 7 docs; self-hosts, preloads, generates CLS fallback metrics | PASS (platform) | **Staged** — removes the third-party Google Fonts `<link>`; needs a scaffold emitter + family-availability preflight (see §6) |
| Astro `<Image layout>` / `responsiveStyles` | Astro ≥5.10 docs | PASS (platform) | **Staged** for `SmartImage`; current `widths`/`sizes` stays until the band geometry gate is re-baselined |
| `astro-icon@1.2.0` | MIT, 300k dl/wk, 3 `@iconify` deps, provenance; last publish 108d | REVIEW (cadence) | **Not adopted for the forge** — band icons already survive via the source's own `iconCss`; velocity has no icon system |
| `astro-embed@0.14.0` | MIT, active (2026-12-02), 30.7k dl/wk, 9 first-party sub-packages | PASS | **Deferred** — a privacy/lazy facade is a win, but the sanitizer's allowlisted `<iframe>` path is fidelity-tested; adopt with classifier work |
| `accessible-astro-components@5.9.0` | MIT, zero deps, active, 5.7k dl/wk | REVIEW (adoption) | **Already adopted by adaptation** in velocity (Proposal 107 §10); do not ship as a dependency |
| `astro-pagefind@2.0.1` | MIT, 75k dl/wk, active | PASS | **Rejected** — the pagefind CLI + custom search page already covers it |
| `astro-compress@2.4.4` | 14 deps incl. `lightningcss` + `astro`; licence field `SEE LICENSE` | REVIEW | **Rejected** — HTML minification is marginal after gzip and the lightningcss path threatens the pinned esbuild CSS minifier |
| `astro-critters@2.2.1` | last publish 2025-01-09 (694d) | REVIEW (effectively stale) | **Rejected** |
| `astro-font@1.2.0` | MIT, 0 deps, no provenance; superseded by Astro Fonts API | REVIEW | **Rejected** — use the built-in API instead |
| `astro-navbar@2.4.0` | last publish 2025-06-22 (529d) | FAIL (stale) | **Rejected** |
| `astro-seo@1.2.0` / `astro-seo-schema@7.0.2` | PASS / PASS | PASS | **Rejected** — the forge already owns Rank Math/Yoast head parity + typed `@graph` JSON-LD |
| `@astrojs/sitemap`, `@astrojs/rss` | PASS (first-party) | PASS | **Rejected** — custom endpoints are richer (noindex, `lastmod`, redirect map) |
| `@astrojs/partytown` | PASS (first-party) | PASS | **Rejected** — tracking is consent-gated and CSP-hashed; a worker relay adds surface |
| `embla-carousel@8.6.0` | MIT, 28.6M dl/wk; last npm publish 2025-04; v9 RC on GitHub | REVIEW (cadence) | **Rejected for now** — both apps use zero-JS carousels/galleries |
| `@zag-js/dialog|combobox@1.49.0` | MIT, 38 releases/yr, 1.8M dl/wk, no provenance | REVIEW (provenance) | **Keep** (already in velocity) |

## 4. Charts, diagrams and reports

The Pro toolkits and content surfaces need report-grade output. Evaluated
through the same gate; the build-vs-buy split is **static SVG at render time**
vs **interactive canvas/JS** vs **document export**.

| Candidate | Evidence | Verdict | Fit / decision |
|---|---|---|---|
| `@observablehq/plot@0.6.19` | ISC, 1.3M dl/wk, 3 deps, provenance | PASS | Build-time SVG (needs a DOM) — future option for rich chart families |
| `vega-lite@6.5.0` + `vega@6.4.0` | BSD-3, 2.5M dl/wk, no provenance | REVIEW | Pure-Node SVG via `vega.parse(...).toSVG()`; viable with owner sign-off |
| `d3@7.9.2` | ISC, 34.5M dl/wk, 30 deps, provenance | PASS | Only if a bespoke renderer is required; overkill for report basics |
| `chart.js@4.6.2` | MIT, 17.4M dl/wk, 1 dep, provenance | PASS | Interactive canvas (velocity island); PNG server-side needs canvas |
| `echarts@6.1.0` | Apache-2.0, 10.8M dl/wk, 2 deps, no provenance | REVIEW | **Best build-time SVG candidate** if the report needs more than §5's types |
| `mermaid@12.4.1` | MIT, 27.7M dl/wk, 22 deps, provenance | PASS | Authoring/chat diagrams; client-side island only if interaction is required |
| `mermaid-isomorphic@3.1.0` / `@mermaid-js/mermaid-cli@12.2.0` | MIT, PASS | PASS | Build-time diagram → SVG; both need a browser binary |
| `@hpcc-js/wasm@2.38.0` | Apache-2.0, 94k dl/wk, no provenance | REVIEW | Graphviz WASM — diagrams without a browser; owner sign-off |
| `@react-pdf/renderer@4.9.2` | MIT, 9.6M dl/wk, 13 deps, provenance | PASS | Pure-JS multi-page PDF reports (no browser) |
| `pdfkit@0.21.0` | MIT, 19.1M dl/wk, no provenance | REVIEW | Lower-level PDF alternative |
| `@napi-rs/canvas@1.2.1` | MIT, 57.6M dl/wk, 0 deps, provenance | PASS | Chart.js → PNG in Node |
| `docx@9.16.2` | MIT, 11.8M dl/wk, 3 deps, provenance | PASS | Word report export |
| `pdf-lib@1.17.1` | last publish 1,853d | FAIL | Never add |
| `pagedjs@0.4.3` | last publish 1,246d | FAIL | Never add — use print CSS + the browser/Playwright PDF path |
| `exceljs@4.4.0` | last publish 1,141d | FAIL | Never add — Pro toolkits own spreadsheet export server-side (PhpSpreadsheet) |

**Decision.** Ship a dependency-free static chart surface now (§5), because the
majority of report needs are ranking/trend/composition and the forge template
must stay zero-JS and lean. Reach for `echarts` (REVIEW, owner sign-off) or
`vega-lite` only when a report needs families the local renderer does not
cover. For document export, prefer `@react-pdf/renderer` (PDF) and `docx`
(Word) provenances over the abandoned `pdf-lib`/`pagedjs`/`exceljs`; exact
HTML→PDF fidelity can use the operator-side Playwright `page.pdf()`.

## 4b. Calendar, booking and gallery (ECA / Pro-toolkit sites)

Proposal 163 already fixes the architecture: an **accessible agenda first**, a
month grid second, both server-rendered, with arrow-key grid navigation as a
later island. The library evaluation therefore asks "what supplements the
custom surface", not "which calendar widget replaces it".

The ECA/booking toolkits (`addons/pro/includes/tools/eca-management`,
`calendar-booking`) already own the data and actions — `list_ecas`,
`get_eca_timetable`, `check_availability`, `get_available_slots`,
`generate_booking_link`, `export_calendar_ics` — so the front end consumes a
contract, not a JS widget.

| Candidate | Evidence | Verdict | Decision |
|---|---|---|---|
| `@schedule-x/calendar` / `theme-default` | MIT, 23 releases/yr, 321k dl/wk, 0 deps, no provenance | REVIEW (provenance) | Best interactive option if a drag/week view is ever required; owner sign-off |
| `@fullcalendar/core` / `react` | MIT core, 3.8M dl/wk, 20 releases/yr, no provenance; premium plugins paid | REVIEW (provenance) | Fallback; avoid the paid plugin surface |
| `@event-calendar/core` | MIT, 58 releases/yr, 100k dl/wk, no provenance | REVIEW | Svelte-oriented; not a React fit |
| `react-big-calendar` | MIT, 1.5M dl/wk, 16 deps, no provenance | REVIEW | Older API; not needed |
| `react-day-picker` | MIT, 50M dl/wk, 2 deps, provenance | PASS | Date-picker choice for a booking form |
| `@zag-js/date-picker` | MIT, 1.8M dl/wk, in the existing Zag family, no provenance | REVIEW | Alternative picker; already a dependency family |
| `flatpickr` | last publish 1,695d | FAIL | Never add |
| `date-fns` | MIT, 116M dl/wk, 5 releases/yr, no provenance | REVIEW | Native `Intl`/UTC is enough for the grid; no dependency |
| `@calcom/embed-react` | 583d since publish, custom licence | REVIEW | Deferred; a client-specific Cal.com embed is not a shared dependency |
| `yet-another-react-lightbox` | MIT, 1M dl/wk, 0 deps, provenance | PASS | Gallery upgrade (zoom/thumbnails) if the existing lightboxes fall short |
| `photoswipe` | last publish 923d | FAIL | Never add (policy), despite its install base |
| `glightbox` | last publish 682d | REVIEW | Effectively stale |
| `lightgallery` | GPL-3.0 or commercial | REVIEW | Licence incompatible with the MIT apps |
| `nanogallery2` | GPL-3.0, 2,158d, 1 maintainer | FAIL | Never add |

**Decisions.**

- **Forge:** reuse the same agenda/month-grid renderer in the `eca` preset
  (Proposal 163 Phase 4) — no calendar package in the distributable template.
  Booking is the toolkit's booking link or the form bridge; galleries are the
  existing native `<dialog>` `BuilderLightbox`.
- **Velocity:** the `calendar` block ships now (§5); an interactive
  week/month + booking form can add `react-day-picker` (PASS) or Schedule-X
  (REVIEW, sign-off) later. Galleries stay on the existing `GalleryLightbox`
  island; adopt `yet-another-react-lightbox` only when zoom/thumbnail features
  are required.
- **Booking data:** a public availability endpoint belongs in the bridge/
  `nvoos-eca/v1` contract (163), not in a client-side calendar library.

## 5. Shipped in this pass

### Vetting guardrails
- `bin/vet-npm-package.mjs` — CLI + pure classifier + `--self-test` (10
  fixtures, offline).
- Rule in `AGENTS.md`, `bin/README.md`, and both Astro skills.

### Forge template
- **`aria-current="page"`** on current-page nav links (same-origin only; anchors
  excluded).
- **Iframes** get `loading="lazy"` + `referrerpolicy="strict-origin-when-cross-origin"`
  when the source omitted them (`SANITIZE_VERSION` 5 → 6; explicit source
  values win). Unit tests updated.

### Velocity storefront
- **Security:** `@lhci/cli` `^0.15.1` → `^0.16.1` and a `ws@^7`
  (`>=7.5.14 <8`) override. `npm audit` is now **0** (was 9 high, all
  dev-only).
- **`chart` content block** — static SVG from the nvoos-chart v2 subset
  (`bar`, `column`, `line`, `area`, `pie`, `donut`, `sparkline`), zero
  dependencies, zero client JS, accessible data table, visible fallback for a
  malformed payload. Files: `src/lib/charts/spec.ts`, `src/lib/charts/svg.ts`,
  `src/components/Chart.astro`, `src/components/blocks/ChartBlock.astro`;
  schema in `portable-text.ts`, vocabulary in `section-kinds.ts`, parity gate
  declares `chart` velocity-only, gallery fixture added,
  `tests/unit/charts.test.ts` (12 tests).
- **`calendar` content block** — the ECA/booking agenda + month grid
  (Proposal 163 Phase 4 subset): UTC-deterministic normalization, multi-day
  expansion, Monday/Sunday week start, status states, ICS link, real table
  semantics, zero dependencies and no client bootstrap. Files:
  `src/lib/calendar/spec.ts`, `src/components/Calendar.astro`,
  `src/components/blocks/CalendarBlock.astro`; schema, vocabulary, parity
  (`calendar` velocity-only), gallery fixture, `tests/unit/calendar.test.ts`
  (11 tests).
- **`gallery` content block** (2026-12-04) — a server-rendered image grid with
  a **zero-JS `:target` viewer**: thumbnails are fragment links, each full-size
  view is a labelled `role="group"` overlay, the browser Back button closes
  it. Bounded to 24 items, `SITE_ASSET` (root-relative/https) only, stable
  `_key`/hash anchors, intrinsic dimensions when supplied. Non-modal by
  design (no focus trap or Escape handler without script). Files:
  `src/lib/gallery/spec.ts`, `src/components/blocks/GalleryBlock.astro`;
  schema, shared vocabulary (`gallery` moved to the parity SHARED set),
  demo fixtures under `public/media/gallery/`, `tests/unit/gallery.test.ts`
  (7 tests).
- **`diagram` content block** (2026-12-04) — Mermaid source is always
  server-rendered inside a `<details>` disclosure; a lazy `client:load` island
  dynamically imports Mermaid and draws the SVG. `securityLevel: 'strict'`,
  `htmlLabels: false`, re-render on `data-theme` changes. Diagram-type
  detection skips `%%` comments, `%%{init}%%` and YAML frontmatter and falls
  back to text for an unrecognised source. Files: `src/lib/diagram/spec.ts`,
  `src/components/blocks/DiagramBlock.astro`, `src/islands/MermaidDiagram.tsx`;
  schema, velocity-only parity kind, `tests/unit/diagram.test.ts` (9 tests).
  Dependency: `mermaid@12.4.1` — vetting **PASS** (MIT, 91k★, 27.7M
  downloads/week, no install scripts).
- **Report PDF export** (2026-12-04) — `/pages/<id>/<slug>/index.pdf`, the
  sibling of the existing `index.md` endpoint. The page's validated Portable
  Text is converted to a flat report model (charts and calendars become
  tables) and rendered with `@react-pdf/renderer` — pure JS, no Chromium.
  Published documents only; `Download PDF` link + `<link rel="alternate"
  type="application/pdf">` on the page. Files: `src/lib/report/model.ts`,
  `src/lib/report/pdf.tsx`, `src/pages/pages/[id]/[...slug]/index.pdf.ts`;
  `tests/unit/report-model.test.ts` (9) + `tests/unit/report-pdf.test.ts` (2,
  asserts a real `%PDF-` buffer). Dependency: `@react-pdf/renderer@4.9.2` —
  vetting **PASS** (MIT, React 19 peer, no install scripts). Multilingual PDFs:
  set `NVOOS_PDF_FONT_PATH` to a covering TTF; default Helvetica is Latin-1.
  react-pdf emits an untagged PDF — the HTML page remains the accessible
  artifact.
- **Toolchain alignment** (2026-12-04) — `@playwright/test` ^1.64.1 → ^1.65.2
  so `playwright` and the top-level `playwright-core` dedupe; the split had
  produced 9 `astro check` type errors in the e2e specs.
- App version 0.4.2 → 0.4.3 → **0.5.0** (gallery + diagram + PDF export).

Validation for the 2026-12-04 component pass: `astro check` **0 errors**
(263 files), 55 unit files / **521 tests**, 22 e2e (component-library +
content) including an axe gate on the block gallery, a runtime assertion that
the Mermaid island draws an SVG, and a real `%PDF-` response from
`index.pdf`; `npm audit` **0**; `bin/check-astro-app-parity.mjs` clean. The
forged template needs no change: its design renderer already emits `gallery`
bands (the parity kind is now SHARED), and it has no CMS page route for the PDF
export or a Mermaid vocabulary.

## 6. Follow-ups (staged, not shipped)

1. **Astro Fonts API** — the biggest remaining perf/privacy win. Emit `fonts`
   from `design.generated.ts` and replace the Google `<link>`; gate each family
   against Google's metadata and fall back to the link when unavailable, so a
   custom family can never fail a build. Preload the body face only.
2. **Responsive image layout** — move `SmartImage` to `layout="constrained"` +
   `priority` where the band geometry allows; re-baseline the geometry pixel
   gates in the same PR.
3. **`astro-embed` facades** — replace raw YouTube/Vimeo iframes with the
   click-to-load facade; requires a classifier branch and a sanitizer contract
   test.
4. **Long-page rendering** — evaluate `content-visibility: auto` +
   `contain-intrinsic-size` (measured band heights are available) behind a
   flag; it interacts with view-timeline animations, so gate it.
5. **Chart families** — add `heatmap`, `gauge`/`bullet`, `waterfall` when a
   report needs them; keep the v2 input contract. Wire Pro-toolkit report
   output to the `chart` block.
6. **Word export** — the PDF path shipped 2026-12-04
   (`/pages/<id>/<slug>/index.pdf`); Word (.docx) via `docx` is still open, and
   a tagged-PDF (PDF/UA) renderer would be needed for accessibility parity with
   the HTML page.
7. **ECA Phase 4** — arrow-key month-grid navigation + week/timetable view as
   an island over the shipped `Calendar.astro`; wire
   `get_available_slots`/`generate_booking_link` through the bridge contract
   (never a client-side calendar package).
8. **PHP/Composer equivalent** — the same gate applies to Pro-toolkit Composer
   packages; vet PhpSpreadsheet / PDF libraries before adoption.
9. **Ecommerce storefront (next workstream, 2026-12-04).** Velocity already
   ships the commerce surface — PDP/PLP, cart, Stripe Elements checkout with
   hosted fields, `productGrid`/`promotion` blocks, and the `OptimizedImage`
   `srcset`/`sizes` pipeline. Compatibility commitments from the component
   pass, so ecommerce work does not fight it:
   - **Gallery:** extend `galleryItemSchema` with optional `srcset`/`sizes`
     (backward-compatible) instead of adding a second product-gallery block;
     the PDP keeps its existing `GalleryLightbox` island.
   - **PDF:** the report model is page-scoped. Invoices/order documents need a
     new model builder over the order payload (not a renderer rewrite), and
     `NVOOS_PDF_FONT_PATH` must be set for non-Latin invoices.
   - **Parity gate:** new commerce kinds are a cross-product decision — SHARED
     if the forge can emit them, else `VELOCITY_ONLY`.
   - **CSP:** any new commerce island uses `client:load` only.
   - **Payments:** keep hosted fields (PCI SAQ A-EP); no card data on the
     storefront origin.

## 7. References

- Astro docs: Images (responsive `layout`, `responsiveStyles`), Fonts API,
  Prefetch, Islands — `docs.astro.build`.
- OSV advisories at resolved versions (all latest candidates clean except the
  velocity dev subtree fixed here).
- Proposal 126 (prior cross-pollination), Proposal 136 (block kinds/agent
  surfaces), Proposal 142 (animation inventory), Proposal 172 (brand contract).
- `design-chart-recipes` skill (nvoos-chart v2 contract).
