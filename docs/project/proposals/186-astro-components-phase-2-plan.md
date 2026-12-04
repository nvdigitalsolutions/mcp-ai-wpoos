# Proposal 186 — Astro components phase 2 implementation plan

Status: **phases 1-3 shipped** · Date: 2026-12-04 · Owner: forge / storefront
tracks
Builds on: 181 (component research), 163 (ECA front-end), 182 (site MCP), 139/140
(media policy)

## 0. Scope

This plan closes the eight staged follow-ups in Proposal 181 §6. Two follow-ups
are deliberately re-scoped after checking the shipped code, so the plan states
the substitution up front:

| 181 §6 item | This plan |
|---|---|
| 1. Astro Fonts API | **W1** — implement for velocity's named-font themes, with a build-time allowlist so an unknown family can never fail a build |
| 2. Responsive image layout | **W2** — opt-in `layout`/`priority` on the forge template's `SmartImage`; default output unchanged |
| 3. `astro-embed` facades | **W7** — **not adopted**; instead a zero-JS privacy rewrite (`youtube-nocookie`, Vimeo `dnt=1`) in the sanitizer. Rationale in §2.7 |
| 4. `content-visibility` | **W3** — opt-in profile flag, per-band intrinsic size, default off |
| 5. Chart families + Pro wiring | Families shipped in #8681; **W6** adds the PHP chart-block builder |
| 6. Word export + tagged PDF | **W4** — DOCX export ships; tagged PDF is documented as blocked (§2.4) |
| 7. ECA Phase 4 | **W8** — opt-in interactive calendar island in velocity; the forge stays server-rendered |
| 8. PHP/Composer vetting | **W5** — `bin/vet-composer-package.mjs` with an offline self-test |

## 1. Research basis

Authority order: the **installed** runtime types first, then the vendor docs,
then the standard.

- **Astro 7.4.12** (`examples/nvoos-astro-velocity/node_modules/astro`):
  - `fonts` is a stable top-level config key (`@version 6.0.0`) with
    `fontProviders` from `astro/config` and the `Font` component at
    `astro/components/Font.astro`.
  - `<Image layout="constrained|fixed|full-width|none">` is supported and
    defaults to `image.layout`.
  - `fontProviders` offers `adobe`, `bunny`, `fontshare`, `fontsource`,
    `google`, `googleicons`, `local`, `npm`.
- **Standards / platform guidance:**
  - W3C CSS Containment 2 — `content-visibility: auto` requires an intrinsic
    size placeholder to avoid scrollbar jumps; `contain-intrinsic-size: auto <h>`
    lets the browser remember the last rendered size.
  - YouTube privacy-enhanced mode (`www.youtube-nocookie.com`) and Vimeo
    `dnt=1` are the vendor-documented privacy controls; both are server-side URL
    rewrites with no client script.
  - OOXML / WordprocessingML (ECMA-376) is what `docx` emits; `Content-Type`
    `application/vnd.openxmlformats-officedocument.wordprocessingml.document`
    plus RFC 6266 `Content-Disposition` is the correct delivery contract.
  - PDF/UA (ISO 14289) requires a structure tree. `@react-pdf/renderer` emits an
    untagged PDF, so the HTML page remains the accessible artifact (§2.4).
  - WCAG 2.2 SC 1.3.1 / 2.1.1: the interactive calendar keeps native table
    semantics and adds roving `tabindex` + arrow keys, never a div grid.
- **Dependency vetting:** the only new package is `docx@^9.16.2`, already
  **PASS** in 181 §4 (MIT, 11.8M dl/wk, provenance, no install scripts). Nothing
  else is added; `astro-embed`, `yet-another-react-lightbox`, Schedule-X and
  FullCalendar stay out.

## 2. Workstreams

### 2.1 W1 — Astro Fonts API (velocity)

**Problem.** `BaseLayout.astro` emits a Google Fonts `<link>` for any named
family in `semantic.font`. That is a third-party request, a render-blocking
stylesheet, and a privacy leak.

**Design.**

1. `src/lib/font-providers.ts` (new, pure):
   - `PROVIDER_FAMILIES`: a curated allowlist of families verified to exist on
     the Google provider (the common brand faces). Deterministic, committed, no
     network at build.
   - `providerFonts(families)`: returns the subset present in the allowlist.
   - `linkFamilies(families)`: the complement.
   - `fontCssVariable(family)`: `--nv-font-<slug>`.
2. `astro.config.mjs`: import `providerFonts(webfontFamilies([semantic.font]))`
   and emit `fonts: [{ provider: fontProviders.google(), name, cssVariable,
   fallbacks: ['sans-serif'], weights: [300..700] }]`.
3. `BaseLayout.astro`: render `<Font cssVariable={...} preload />` for each
   provider-backed family and build the `<link>` only from `linkFamilies`.
   Preconnect is emitted only when a link remains.
4. **Fallback invariant:** a family not in the allowlist is never sent to the
   provider, so the build cannot fail on an unknown face. It keeps the link,
   exactly as today. If the allowlist is empty, nothing changes.

**Tests.** `tests/unit/font-providers.test.ts`: provider/link split, slug
stability, system stacks excluded, unknown family falls back to the link.

### 2.2 W2 — SmartImage responsive layout (forge template)

**Design.** Add optional `layout?: 'constrained' | 'fixed' | 'full-width'` and
`priority?: boolean` props. `priority` maps to `fetchpriority="high"` +
`loading="eager"`. When `layout` is absent, emit exactly today's
`widths`/`sizes` markup so the band geometry pixel gates do not move. When
`layout` is present, pass `layout` and let Astro derive `widths`/`sizes`
(`widths` is omitted; `sizes` is still passed when the caller supplies one).

**Tests.** Scaffold/render tests assert: default output unchanged; explicit
`layout` adds the attribute; `priority` sets both attributes.

### 2.3 W3 — Content visibility (forge template)

**Design.** New profile flag `perf.contentVisibility` (default `false`).
- `lib/types.ts` + `lib/scaffold.ts` validate it.
- The blog template's base stylesheet gains a gated rule:

```css
@supports (content-visibility: auto) {
  [data-cv='on'] .ds-section { content-visibility: auto; contain-intrinsic-size: auto var(--band-height, 600px); }
}
```

- The section wrapper emits `data-cv="on"` only when the profile enables it.
  `--band-height` is emitted per band when the design facts provide a measured
  height; otherwise the 600px fallback applies.
- Default build emits no attribute and no class, so existing pixel gates hold.

**Tests.** Scaffold test asserts the attribute is absent by default and present
when enabled; CSS string test.

### 2.4 W4 — DOCX report export (velocity)

**Design.**
- `src/lib/report/docx.ts`: `renderReportDocx(model): Promise<Uint8Array>` using
  `docx` (`Document`, `Paragraph`, `Table`, `HeadingLevel`). Reuses the flat
  `ReportModel` the PDF path already builds, so both exports share one model.
- `src/pages/pages/[id]/[...slug]/index.docx.ts`: sibling of `index.pdf.ts`;
  published documents only, same slug/lookup path, `Content-Type` + RFC 6266
  `Content-Disposition: attachment; filename="<slug>.docx"`.
- `Download Word` link and `<link rel="alternate" type="application/vnd...">`
  on the page, next to the PDF link.
- **Tagged PDF — decided, not shipped.** `@react-pdf/renderer` emits an untagged
  PDF; PDF/UA needs a structure tree the renderer does not expose. Two viable
  paths were evaluated and both were rejected for this app:
  1. a tagged-capable renderer (commercial, or a headless-layout service) — a new
     runtime dependency that also has to run on the managed tier; and
  2. DOCX → PDF via LibreOffice (`writer_pdf_Export` with `UseTaggedPDF`) — we
     already generate the DOCX, but LibreOffice is not installable on the
     Cloudways Velocity image and a network conversion service would send order
     and customer data to a third party.

  So the HTML page remains the accessible artifact, and the DOCX carries
  headings and tables as real structure. Revisit only if the managed image gains
  a tagged renderer or the site accepts an on-network conversion hop.

**Tests.** `tests/unit/report-docx.test.ts`: a real ZIP container
(`PK\x03\x04`), the document XML contains the title and a table row, and an
empty model still produces a valid file. Route test asserts headers.

### 2.5 W5 — Composer vetting gate

**Design.** `bin/vet-composer-package.mjs`, mirroring the npm gate:
- Inputs: package names (`vendor/pkg`) or `--composer-json <path>`, `--json`,
  `--strict`, `--self-test`, `--no-github`.
- Evidence: Packagist `p2` metadata (versions, licence, abandoned flag),
  `packagist.org/packages/<pkg>.json` (downloads, maintainers, time), the
  Packagist security-advisories API, and GitHub repo health.
- Classifier: same `PASS`/`REVIEW`/`FAIL` thresholds as `vet-npm-package.mjs`,
  with Composer-specific rules (abandoned package = FAIL, dev-only advisory =
  REVIEW with a reason).
- `--self-test` runs 10 offline fixtures, so CI never needs network.
- Policy paragraph added to `AGENTS.md` and `bin/README.md`.

**Tests.** The self-test is the test; a root script runs it.

### 2.6 W6 — Pro chart-block builder

**Design.** `addons/pro/includes/analytics/class-wp-mcp-ai-chart-block-builder.php`:
- `from_report_chart(array $chart): ?array` maps Chart.js-style
  `{type, data:{labels,datasets}}` to the velocity `ChartSpec` subset
  (`bar|column|line|area|pie|donut|...`), clamping to the JS caps (40 labels,
  12 series).
- `blocks(array $report_data): array` returns `_type: 'chart'` portable-text
  blocks.
- `WP_MCP_AI_Tool_Create_Custom_Report` adds a `blocks` key to its result
  (additive; existing keys untouched).
- Canonical envelope + two-gate sanitisation rules apply.

**Tests.** `addons/pro/tests/analytics/test-chart-block-builder.php`: type map,
label/series caps, invalid payload → null, empty report → `[]`.

### 2.7 W7 — Privacy embeds (forge sanitizer)

**Decision.** Do **not** adopt `astro-embed`. The forge template is zero-JS by
contract, the sanitizer's iframe path is fidelity-tested, and `astro-embed`
ships a hydrated island per embed. The privacy goal is met server-side instead:

- `transformTags.iframe` rewrites `www.youtube.com/embed/…` and
  `youtube.com/embed/…` to `www.youtube-nocookie.com/embed/…`.
- Vimeo player URLs gain `dnt=1` (preserving existing query params).
- `SANITIZE_VERSION` 6 → 7 (generated projects detect the stale copy).

**Tests.** `tests/sanitize.test.ts`: nocookie rewrite, Vimeo `dnt`, other hosts
untouched, explicit `loading` still wins.

### 2.8 W8 — Interactive calendar island (velocity)

**Design.** The calendar block gains an opt-in `interactive` prop (default
`false`). When true, render the existing server markup and mount
`src/islands/CalendarNav.tsx` with `client:idle`. The island:
- adds roving `tabindex` (`0` on the active cell, `-1` elsewhere),
- handles Arrow/Home/End/PageUp/PageDown to move focus between day cells,
- keeps native table semantics and announces the focused date.
The default (no prop) stays zero-JS, so existing pages are unchanged.

**Tests.** `tests/unit/calendar-nav.test.ts`: pure move function (bounds,
week wrap, Home/End), and a render test that the island is absent by default.

## 3. Loop protocol

Per workstream:

1. Implement.
2. Run the narrowest gate (targeted vitest / phpunit).
3. Run the app-wide gate (`npm test`, `astro check`, forge `npm test`,
   `npm run typecheck`).
4. Commit with a scoped message.
5. After the last workstream: push, open the PR, wait for CI, then **wait 5
   minutes with no new failures** before squash-merging. A failure restarts the
   loop at the failing workstream; fix, re-run, re-wait.

## 4. Gate matrix

| Gate | Command | Scope |
|---|---|---|
| Velocity unit | `npm test` | all workstreams |
| Velocity types | `npm run check` | W1, W4, W8 |
| Velocity e2e | `npm run test:e2e` | W4, W8 (component + content) |
| Forge unit | `npm test` | W2, W3, W7 |
| Forge types | `npm run typecheck` | W2, W3, W7 |
| PHP unit | `vendor/bin/phpunit addons/pro/tests/analytics` | W6 |
| PHP style | `vendor/bin/phpcs` on changed files | W6 |
| Root parity | `node bin/check-astro-app-parity.mjs` | all |
| Licence | `bash bin/check-license-boundary.sh` | all |
| Composer vet | `node bin/vet-composer-package.mjs --self-test` | W5 |

## 5. Risks and controls

| Risk | Control |
|---|---|
| Fonts provider build failure on an unknown family | allowlist gate; unknown families keep the `<link>` |
| Image `layout` moves pixel gates | opt-in only; default output byte-identical |
| `content-visibility` scrollbar jumps | opt-in; `contain-intrinsic-size: auto <h>`; default off |
| DOCX dependency weight | server-only route; `docx` is not bundled into client JS |
| Chart block contract drift | PHP tests pin the v2 field names; JS caps mirrored |
| Sanitizer rewrite breaks an embed | host-scoped rewrite + existing iframe fidelity tests |
| Calendar island regressions | opt-in prop; default render path untouched |

## 6. Deliverables

- Velocity: `font-providers.ts`, `BaseLayout.astro`, `astro.config.mjs`,
  `report/docx.ts`, `index.docx.ts`, `CalendarNav.tsx`, block prop, tests.
- Forge: `SmartImage.astro`, `sanitize.ts`, `types.ts`, `scaffold.ts`, blog CSS,
  tests, `SANITIZE_VERSION` 7.
- Root: `bin/vet-composer-package.mjs`, policy docs.
- Pro: chart-block builder + wiring + PHPUnit.
- Proposal 186 (this file) and the 181 §6 status update.

## 7. Phase 3 (post-merge follow-up)

**W9 - Forge Fonts API.** The generated `design.generated.ts` exports
`fontProviderFamilies` (the allowlisted subset the scaffold computed from the
harvested `webFonts`). The template config maps those to
`fontProviders.google()`; `Base.astro` renders `<Font>` for them and keeps the
Google `<link>` for every other family. `perf.fonts: 'provider'` opts a project
in (the default `link` keeps every build hermetic, since the provider fetches
font files at build time). The allowlist file is byte-identical in velocity and
the forge template, pinned by the parity gate.

**W10 - SmartImage opt-ins.** Gallery, Team, Steps, TextBlock and Accordion now
pass `layout="constrained"`; the hero already carried the LCP hint through
`eager`. The default path is unchanged, and the full forge suite (including the
band geometry and e2e gates) passes unchanged.

**W11 - content-visibility safety.** The scaffold warns when
`perf.contentVisibility` is enabled on a profile that declares scroll motion.
Enabling it remains a per-site operator decision.

**Phase 4 - the availability contract and invoice model.**

- **ECA availability route** - shipped as
  `GET /nvoos-forge/v1/availability?mode=eca|reservation` in the Pro
  calendar-booking toolkit. `mode=eca` returns aggregate capacity (max,
  enrolled, remaining, full/waitlist) for an activity id or slug;
  `mode=reservation` returns open slot times for a date/party/venue. Both are
  public reads that never expose guest, enrollment or cover data.
- **Invoice model** - `buildInvoiceReportModel()` turns an order payload into
  the same flat report model the PDF/DOCX renderers consume.

**Shipped (Phase 4 follow-up, this change).**

- **Booking block** — `booking` is a velocity-only Portable Text type
  (`src/lib/booking/spec.ts`, `BookingPanel.astro`, `blocks/BookingBlock.astro`,
  `pages/bookings/submit.ts`). The block is server-rendered and consumes
  `GET /nvoos-forge/v1/availability?mode=reservation` per request: the GET
  chooser reloads the page with `?date=…&party_size=…` and the block renders
  that day's slots as a radio group. Zero client JS (hash-CSP), a required
  consent checkbox (the reservation action rejects without it), and a visible
  three-state degradation: slots → empty → request-a-time.
  `NVOOS_AVAILABILITY_URL` + `NVOOS_BOOKING_FORM_ID` configure it;
  POST `/bookings/submit` posts to the forms bridge and has **no** direct-mail
  fallback (an emailed booking that never reached the reservation table is a
  false promise).
- **Invoice routes** — `GET /orders/{id}/invoice.pdf|docx` in velocity, gated by
  the Woo order key. The bridge read is
  `GET /checkout/order/{id}?key=wc_order_…` on `CheckoutController`
  (`nvoos-commerce/v1`), compared with `hash_equals`; every failure answers the
  same 404. `NVOOS_ORDER_INVOICE_URL` configures it; unset hides the surface.
  The thanks page links the invoice only when it already holds a valid key.
  `InvoiceInput` gained `fees` so `subtotal - discount + fees + shipping + tax`
  reconciles with the Woo order total.
- **ECA per-site opt-ins** — `sites/eca.json` now sets
  `perf: { contentVisibility: true, fonts: 'provider' }`; `epilogue` and
  `cardo` joined the byte-identical `PROVIDER_FAMILIES` allowlist (verified on
  the Google Fonts provider: Epilogue 300-700, Cardo 400 and 700 only — safe
  because an accent family carries just its measured weight). The manifest
  records the resolved `perf.fonts` mode for re-scaffold round-trips.

**Booking-side work is already in the toolkit, not open.** The storefront block
consumes it; it does not own it.

- **Seat holds** — `WP_MCP_AI_Reservation_DB::hold()` reserves covers inside a
  slot-locked transaction (`INSERT … ON DUPLICATE KEY UPDATE` takes the row
  lock, so two guests cannot both pass the last table). `covers()` counts
  `confirmed` rows plus `held` rows whose TTL has not expired;
  `confirm()`/`release()` move a hold to its terminal state, an idempotency key
  makes a retry reuse the same hold, and `cleanup()` expires stale rows.
  `WP_MCP_AI_Reservation_Service::create()` acquires a hold (or validates one
  passed by a two-step form), writes the reservation CPT, then confirms it —
  releasing it if either step fails.
- **ECA waitlist** — `enroll_student_eca` auto-switches to `enrollment_type:
  waitlist` when `check_capacity()` reports the ECA full; only `confirmed`
  enrolments increment `_eca_current_enrollment` or flip `_eca_status` to
  `full`. `manage_eca_waitlist` lists by enrolment date and supports `promote`,
  `promote_next`, `reorder` and `remove`, with promotion incrementing the count
  and withdrawal decrementing it (and clearing `full` back to `active`). The
  public availability route's `mode=eca` reads the same `_eca_max_students` /
  `_eca_current_enrollment` pair, so the site's "places left" and the admin
  capacity check cannot disagree.

**Still open.** Only two things, and neither is storefront work: the Crocoblock
suite integration (Proposal 184 — audit stage only) and a tagged-PDF renderer
(decision above).

## 8. Phase 3 gate results

- Forge: `npm test` 180 files / 2,763 tests; `npm run typecheck` clean.
- Velocity: `npm test` 62 files / 606 tests (no velocity source change).
- Root: parity clean (including the font-allowlist byte check); licence and
  documentation contracts intact. The purpose headers on the files merged in
  #8683/#8685 are completed here so the documentation budget passes.

## 9. Phase 4 gate results

- Velocity: `npm test` 63 files / 614 tests (the 8 invoice-model tests are new).
- Pro: `php -l` clean; the route logic is exercised with a stubbed harness
  locally, with the PHPUnit test in `addons/pro/tests/test-reservation-rest.php`
  for CI.
- Root: parity, folder-README and licence contracts unchanged by this diff.
