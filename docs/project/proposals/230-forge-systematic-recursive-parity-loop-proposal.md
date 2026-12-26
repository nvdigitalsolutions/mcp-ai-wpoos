# Proposal 230 — A systematic, recursive forge parity loop (math + AI), with the site plan's padding, gaps and overlays

- Status: implemented (Phases 1–4, 2026-12-25) · §9 records the build
- Date: 2026-12-24
- Builds on: 226 (NUGL conversion), 227 (parity closeout), 228 (vision/UxUI/motion review), 229 (visual parity: layout, header, shop)
- Scope: `examples/nvoos-astro-forge` (lib, scripts, tests), the forge skill, and the per-site plan document

## 1. Why

The NUGL parity work (228 → 229, nine increments) closed many gaps, but the
process was **reactive and ad-hoc**: a human compared pages by eye, measured a
handful of values with throwaway Playwright probes, edited CSS, and repeated.
Two problems fell out of that:

1. **The loop is not systematic.** Every increment re-discovered a different
   facet — band heights, type scale, a missing `image-label`, a heading order,
   the footer, the cover carousel. Nothing enumerated *what must match* up
   front, so "is this page done?" had no definition and the same class of
   defect (a missing element, a wrong radius, a missing gap) was never
   **catalogued** and therefore never checked on the next page or the next
   site.
2. **The site plan is incomplete.** It tracks bands, type scale and bands
   heights, but not the **padding, gaps and overlays** that actually define
   the design's rhythm: a band's own padding, the vertical gap between bands,
   the grid gaps inside cards, the overlay layers (the gradient scrims, the
   cover credit, the topic pill, the image label, the hanger tag), and the
   stacking/z-index ladder. Those were the recurring "looks off" defects.

### 1.1 Industry precedent

| Practice | Source | What we take |
|---|---|---|
| Spacing scale as a verifiable grid (4/8-point) | the 8-point-grid / spacing-auditor pattern (design-agent.dev) | Every measured padding/gap is compared to the source *and* to the scale (`% 4`), so a `7px` where the source has `8px` is a finding, not a taste call |
| Design tokens as the agent-readable contract | design-agent.dev "design tokens" | The site plan's measured values are tokens + facts, not prose; the loop reads them |
| Element-scoped visual diffs over full-page pixels | Percy/Chromatic, Cypress | The diff unit is a band / element box (`band-diff.ts`), never a full-page image |
| Structural similarity (SSIM) + perceptual hash | SSIM literature, visual-regression tooling | Math gate: `%` similarity per band crop + a pHash short-circuit for unchanged bands |
| Layout-shift attribution (`sources[]` capped at 5 largest) | WICG Layout Instability API, web.dev | Per-node box diff ranked by impact, capped — already in `band-diff.ts` |
| Deterministic capture recipe (fixed DPR, kill animations, await fonts) | Playwright visual-testing docs | The capture gate (`review-capture.ts`) already does this |
| AI as triage, never the verdict | Proposal 228 §3 (the local model's misreads) | The vision stage names defects; the **math** stage is the gate |

## 2. The site plan grows a "visual contract" section

The plan (per `sites/<name>.json` + the proposal's §4) gains four **catalogued**
fact families, each *measured from the source* and *checked on the build*:

### 2.1 Padding & gaps (the rhythm)

For every band, and for the recurring component families (`section-heading`,
card grid, `newsletter-band`, `shop-rail`, `footer-main`):

- the band's own padding (`padding-block` / `padding-inline`)
- the **inter-band gap** (`margin-top` on the next band; the design's
  `60 / 0 / 0 / 57 / 0 / 51` pattern)
- the internal grid gap (`column-gap` / `row-gap`: the card grids at 30,
  the product grid at 35/23, the hero at 28)
- the card's own padding (the wire card 22/18, the newsletter 44)

Each value is recorded as a **token** in the plan (e.g. `gap.band.wire = 60px`)
and a **fact** (`bandFacts[id].box.pad`, `gap`) so the gate can assert it.

### 2.2 Overlays (the layers)

The design's overlay elements are a first-class catalogued family:

| Overlay | Where | Recorded properties |
|---|---|---|
| Cover scrim (gradient) | `.cover-slide::after` | the two gradients' stops |
| Cover credit | `.cover-credit` | bottom/right, size, colour, shadow |
| Cover eyebrow chip | `.cover-top .eyebrow` | bg `#c2ff36`, ink `#171916`, padding |
| Topic pill | `.wire-mini-topic` | bg `#e2e7d6`, radius 999, 10px/800 |
| Image label | `.image-label` | top/left 12, paper bg, 10px/800 |
| Hanger tag | `.swing-tag` / `.swing-card` | position, rotation, the price |
| Header overlays | `.site--designed-masthead` dialogs | z-index ladder |
| Sticky header | `headerSticky` | `z-index`, `top` |

Plus the **z-index ladder** (`--z-*`: nav 20, menu 60, overlays 200) as a
single ordered list so an overlay never paints under/over the wrong layer.

### 2.3 Radius (the corners)

The design is mostly square: the cover/hero `0`, filter pills `0`, the bands
`0`, cards `0`. The previous increment wrongly rounded the cover (6px) —
exactly the sort of defect a **radius contract** catches. Record:
`radius.cover = 0`, `radius.pill = 0`, `radius.card = 0` (and any exception).

### 2.4 Type & colour (already partly catalogued)

Heading levels + scale, band ink/bg, the eyebrow/`tiny-meta`/`source-link` sizes
— existing `bandFacts` stays the source of truth; this proposal only makes the
**catalogue exhaustive** and generated, not hand-written.

## 3. The systematic loop (`forge review --loop` / `forge parity-loop`)

Turn the reactive process into a fixed, recursive cycle that runs until the
math gate is satisfied or a cap is hit:

```
            ┌─────────────────────────────────────────────┐
            │ 1. CATALOGUE  (once per site, from source)  │
            │    bands, padding, gaps, overlays, radius,  │
            │    type, colour → the plan's facts/tokens   │
            └──────────────────────┬──────────────────────┘
                                   ▼
  ┌──────────────┐     2. MEASURE (math)       ┌──────────────────┐
  │ source page  │ ──▶  boxes, paddings, gaps  │  band-diff.ts    │
  │ (Playwright) │      gaps, overlays, type   │  geometry.ts     │
  └──────────────┘                             └────────┬─────────┘
                                                       ▼
                                          3. DIFF  (math: per-node box,
                                             SSIM %, radius/gap delta)
                                                       ▼
                                 4. TRIAGE (AI, advisory)
                                    vision rubric names the defect;
                                    never the verdict
                                                       ▼
                                 5. PROPOSE + APPLY (a single CSS/markup
                                    edit guided by the ranked finding)
                                                       ▼
                                 6. VERIFY (the deterministic gates:
                                    class coverage, a11y, band diff,
                                    SSIM threshold)
                                                       │
                            ┌──────────────────────────┘
                            ▼            (recursive until score ≥ threshold
                       7. SCORE → loop   or iteration cap; each pass narrows
                                          the band list to the failing ones)
```

### 3.1 The math

- **SSIM per band crop**: `score = SSIM(sourceCrop, builtCrop)` on the band's
  bounding box at 1440 (and 390). Threshold e.g. `≥ 0.85` = pass; a band below
  it is a finding with its delta. SSIM is structural, so a 2px font shift
  doesn't tank the score like a pixel diff would (the false-positive lesson).
- **Per-node box diff** (existing `band-diff.ts`): height/width/padding/gap
  deltas, ranked by area impact, capped at 5 — the Layout Instability
  precedent.
- **Spacing-scale check**: every measured padding/gap must be `source ± 1px`
  AND `% 4 == 0` where the scale applies (4/8-point), turning "looks off"
  into a number.
- **Radius contract check**: the measured `border-radius` on the catalogued
  selectors must equal the plan's value (0 for the cover/pills/cards).

### 3.2 The AI

- The vision stage (`review.ts`, Proposal 228) stays **triage**: it names a
  visible defect (missing image label, clipped caption) that the math may not
  score (a missing element has no box to diff).
- A new optional **"editor"** step: given the ranked findings + the plan's
  catalogued facts, the model proposes the single next CSS/markup fix. It is
  **never applied automatically to a gate**; the finding is re-measured after
  the edit, so the math remains the arbiter.

### 3.3 Recursive narrowing

The loop does not re-measure the whole site every pass. Pass 1 measures all
bands; each subsequent pass measures only the **failing** bands (the SSIM
below threshold / a box delta above tolerance), so a 12-band site converges in
2–3 passes and a single band's fix is verified in seconds.

### 3.4 Determinism & caps

- One browser, one page load per viewport, animations/transitions killed,
  fonts awaited — the existing capture recipe.
- Hard cap (`--max-passes 5`) and a "no delta" stop (two passes with no
  changed score → stop, report the remaining gap as a known limitation).
- Every pass writes its artifacts (`parity-pass-N.json`) so the loop is
  auditable, the way `verify-artifacts` already is.

## 4. What is catalogued now vs. what this adds

Already in the repo (keep as the substrate):

- `band-audit.ts`, `band-coverage.ts`, `band-diff.ts`, `geometry.ts`,
  `band-facts`, `boxes` (the per-node box walker)
- `review-run.ts` / `review.ts` / `review-capture.ts` / `review-motion.ts` /
  `vision.ts` (the review pipeline, 228)
- `class-audit.ts`, `a11y-audit.ts`, the feed audit (the gates)

This proposal adds:

1. **The visual contract section** in the plan: `padding`, `gap`, `overlay`,
   `radius`, `z-index` fact families, each measured (not hand-typed) and
   asserted.
2. **A `parity-facts.ts`** module: collect the catalogued values from the
   source (via the existing Playwright capture) and emit them as
   `bandFacts`-shaped JSON.
3. **A gap/radius/overlay gate** appended to the verify scorecard (advisory
   first, then `--strict-parity` to block).
4. **`forge review --loop`** (or `forge parity-loop`): the Measure→Diff→Triage→
   Apply→Verify→Score cycle, with recursive narrowing, caps and per-pass
   artifacts.
5. **The skill update**: the forge skill's review section describes the loop
   and the contract, so the next session starts from the catalogue rather than
   re-discovering.

## 5. Priority order (what to build first)

1. **Catalogue the fact families** (`padding`, `gap`, `overlay`, `radius`,
   `z-index`) for the NUGL plan from the source — pure data + a measurement
   script. *(highest value: makes "is this page done?" answerable)*
2. **The spacing-scale + radius + overlay gates** in `verify` (advisory),
   reading the catalogue.
3. **The SSIM band diff** (`lib/ssim.ts` — a small, dependency-free SSIM over
   the captured crops) + the loop's score.
4. **`forge review --loop`** orchestration (narrowing + caps + artifacts).
5. **The AI editor step** (advisory) and the skill/plan updates.

## 6. Acceptance

- A new page is "done" when every catalogued fact family matches within
  tolerance (spacing ±1px / scale, radius exact, overlay present, band box
  delta ≤ tolerance) and the SSIM score ≥ threshold for every band.
- A failing band names **which** family failed (`gap`, `radius`, `overlay`,
  `box`) and the numeric delta — not "looks off".
- The loop converges in ≤ 5 passes, re-measuring only failing bands.

## 7. Risks

- **SSIM on a live feed** — the cover/wire bands vary with the feed. The score
  must be computed on a **stable snapshot** (the same feed fixture the e2e
  uses) or be skipped for feed-driven bands, the way band parity is skipped
  for the hand-designed home today.
- **Scale strictness** — the design is not a strict 4pt grid in every card;
  the scale check is advisory until the catalogue proves the exceptions.
- **AI over-reach** — the vision/editor stages stay advisory; the math gate is
  the verdict (Proposal 228's rule).

## 8. What the parity work (229 §8.15–§8.21) taught the loop (2026-12-24)

These are inputs to the catalogue/loop, not a re-plan — the incremental NUGL
passes found the missing-component class is wider than padding/gap/overlay:

- **Band COMPOSITION is a catalogued fact family too.** The design's feed
  bands are composed by its own `Sa()` / `pi()` (kind per six-item window;
  `--cols` from the viewport; a per-section `lead_count`). A flat list where
  the design composes is a missing element the box-diff can't see. The loop's
  catalogue should record each feed band's composition (band count/kinds,
  `--cols`, `leadCount`) and assert it — see
  `.agents/skills/mcp-ai-wpoos-astro-forge/reference/feed-band-composition.md`.
- **A filter must filter the FULL list then slice** (the design's order);
  hiding inside an already-sliced list reads 0 for a topic whose items sit
  past the slice.
- **A per-page main MEASURE shrinks a composed band's columns** — a page whose
  `.wrap` is 1256 gives 398px band columns where the design's 1320 gives 420;
  the spacing-scale gate should measure the band's own column width, not just
  padding.
- **Missing CHROME/overlay elements** (live-refresh, feed-state, per-section
  disclaimers, the recipes dose calculator) are named by a class-set diff
  between the rendered design and the forged page — worth adding as a
  "missing element" finding in `forge review` (the `review-bands` structural
  stage already has the shape).

## 9. Implementation record — Phases 1–4 shipped (2026-12-25)

The proposal's priority list (§5) is now implemented in the forge, built test-first
and the math gate verified against the live NUGL source + build.

### 9.1 `lib/ssim.ts` — the math gate (dependency-free SSIM)

- Decodes the PNG the browser screenshot produces (IHDR + IDAT + `node:zlib`
  inflate; colour types 0/2/4/6, bit depth 8, non-interlaced) → 8-bit grayscale
  (Rec. 601 luma) → mean SSIM over 8×8 windows (`C1=(0.01·255)², C2=(0.03·255)²`,
  Wang et al. 2004).
- `ssimPng(a, b)` compares the **overlapping** region of two crops (a band 2px
  taller compares the shared box; the box delta is the geometry gate's job).
- An unsupported PNG (palette, interlaced, <8×8) returns `undefined` — an
  honest "not comparable", never a fabricated score.
- `SSIM_PASS = 0.85` is the band pass bar.
- Tests: `tests/ssim.test.ts` (7) — a tiny in-test RGB PNG encoder, identical
  crops ⇒ 1.0, different ⇒ below the bar, unequal sizes ⇒ overlap, too-small /
  non-PNG ⇒ undefined, the zero-variance guard.

### 9.2 `lib/parity-contract.ts` — the visual-contract catalogue + gate

- The contract is profile **data** (`SiteProfile.parity: ParityContract` —
  `{ viewports?, targets: [{ name, selector, builtSelector?, family,
  properties[], tolerance? }] }`), the types now live in `lib/types.ts` so the
  vendored-lib closure stays intact (`types.ts` is vendored into every project
  — a cross-import to a non-vendored module broke `forge-libs.test.ts`).
- `builtSelector` lets a target compare **the same design fact across two
  different class names** (source `section.newsletter` vs built
  `.newsletter-band`; `.shop-section` on both). `readTargets(page, targets,
  side)` resolves the right selector per side.
- `measureParity` measures both sides in one browser session with the
  deterministic capture recipe (animations/transitions off, fonts awaited,
  every viewport scrolled through so lazy images are fetched). The source is
  read through the same page as band-diff; the built side is served from
  `dist/` by `runParityGate`.
- `checkParity(contract, side, viewport)` yields named findings:
  - `parity.missing` — the target selector is absent from the built page (fail);
  - `parity.delta` — a px value differs beyond tolerance (fail, with `ΔNpx`), or
    a non-px value (colour, radius token) differs (fail);
  - `parity.off-scale` — a `padding`/`gap` value off the 4px half-step (warn,
    ±0.5 for subpixel; non-px like `clamp()` skipped). Advisory until the
    catalogue proves exceptions.
- `reportOk(findings)` — any `fail` fails the gate.
- Tests: `tests/parity-contract.test.ts` (10).

### 9.3 The `verify` gate — `parity contract`

- New addressable gate name `parity contract` in `FORGE_ADDRESSABLE_GATES`
  (`lib/gate-policy.ts`), `AUTO_DEFAULTS` = `'advisory'` (a site opts into
  blocking once clean), and `GATE_ORDER` in `scripts/forge.mjs`.
- `runVerify` runs the gate when the profile has a `parity` block (skipped under
  `--minimal`, or when Playwright/Chromium is absent). It prints each finding,
  records the scorecard line (`fail` / `advisory` / `warn` / `pass`), honours
  `resolveGateMode` / `gateNote`, and exits non-zero only when the mode is
  `gate`.
- New flags: `--parity-viewports <list>`, `--parity-limit <n>`.
- Tests: `tests/gate-policy.test.ts` (2 new — advisory default, profile opt-in).

### 9.4 `lib/parity-loop.ts` — `forge review --loop`

- `runParityLoop({ maxPasses, simThreshold, measure, onTriage })`: MEASURE →
  DIFF → TRIAGE → NARROW → SCORE.
  - Pass 1 measures every band; pass 2+ measures only the bands that failed
    last pass (the narrow list, `undefined` = all).
  - Stops at `converged` (no failing bands and zero contract failures), at
    `max-passes`, or at `no-delta` (a pass whose score did not improve — a fix
    that did not move the math).
  - `passScore` = 0.6·mean band SSIM + 0.4·contract pass rate.
  - `scoreBandCrops` / `measureBandSsim` wire the crop capture (`captureBands`)
    into SSIM; a missing crop is `pass: false`, never a pass.
- `forge review --loop [--max-passes N]`: runs the loop against the profile's
  `parity` contract + `review.bands`, writes `parity-pass-N.json` and `.md` per
  pass into the out dir, prints the stop reason + final score + failing bands
  and exits non-zero under `--strict` when not converged.
- Tests: `tests/parity-loop.test.ts` (8) — convergence in one pass, narrowing,
  pass cap, no-delta stop, triage callback, scoring.

### 9.5 The NUGL contract — measured from the live source

`sites/nugl.json` gains `parity.views: [desktop, mobile]` with 9 targets, each
value measured on `nugl.com` via the source probe:

| Target | Family | Source | Built |
|---|---|---|---|
| cover band padding | padding | `0px` | `32px` **← fail** |
| cover band radius | radius | `0px` | `0px` |
| wire band padding | padding | `43px / 47px` | `43 / 47` (off-scale warn) |
| topic pill | overlay | pill bg/ink/radius, `12px` | `10px` **← fail** |
| newsletter band | padding | `44px` | `44px` |
| newsletter surface | overlay | `rgb(194,255,54)` | same |
| archive band gap | gap | `margin-top 0` | same (off-scale warn) |
| shop band gap | gap | `margin-top 57px` | same (off-scale warn) |
| site nav z-index | zIndex | static / auto | same |

The contract proves its worth on day one: it surfaces **3 real parity defects**
(cover band 32px padding vs the source's 0; the topic pill 10px vs 12px) and 4
off-scale warnings — all previously "looks off", now numbers.

### 9.6 What is NOT built yet (follow-ups)

- **The AI editor step** (proposal §3.2): the loop's `onTriage` hook exists; a
  model-driven proposer that suggests the single next CSS edit is not wired
  (and remains advisory by design). `forge review --loop` runs the math cycle.
- **Per-page contracts**: the contract measures the front page only; a
  per-page `parity.pages[slug]` map is the natural extension (the proposal §8
  notes the per-page measure shrink).
- **Missing-element class-set diff** (§8 last bullet): the review's
  structural finding covers expected bands; a full design↔build class-set diff
  is still proposed.
- **The scorecard / CI**: the `parity contract` gate runs in `verify`; wiring
  it into the workflow's blocking step needs the NUGL contract clean first.

### 9.7 Industry standards used

- **SSIM** (Wang, Bovik, Sheikh, Simoncelli, 2004) — the perceptual score, the
  standard metric behind visual-regression tooling.
- **8-point/4px spacing scale** — `onScale` compares padding/gap to it.
- **Design tokens as the agent-readable contract** — the contract is data
  (`parity.targets`), not prose.
- **Deterministic capture** (animations off, fonts ready, lazy images
  settled) — the same recipe `band-diff.ts` / `screenshot.ts` already use.
- **AI as triage, never the verdict** — `onTriage` is advisory; the math gate
  (`SSIM_PASS`, contract deltas) is the verdict (Proposal 228's rule).

## 10. Follow-up: per-page contracts + the triage step (2026-12-25)

§9.6 named two follow-ups: the contract measured the front page only, and the
`onTriage` hook ran no triage. Both are now shipped.

### 10.1 Per-page contracts (`parity.pages[slug]`)

- `lib/types.ts` gains `ParityPage { path: string; sourcePath?: string; targets: ParityTarget[] }`;
  `ParityContract.pages?: Record<string, ParityPage>`.
- `runParityGate` still measures the front page (and its `targets`), then iterates
  `contract.pages` (or an explicit `options.pageSlugs`), each measured against
  its own `sourcePath ?? path` and the served build, at every viewport. The gate
  returns `{ ok, findings, checked, viewports, pageFindings }` — `findings`
  includes the page findings, `pageFindings[slug]` is the per-page list.
- `forge verify` enables the gate for page-only contracts too; `--parity-pages <list>`
  narrows to a subset.
- `forge review --loop` writes `parity-pages.json` and prints `parity pages: N page(s),
  X fail, Y warn`, with up to 5 `✗ [slug] note` lines per failing page.
- `sites/nugl.json` declares 7 page contracts (latest, section/business, section/culture,
  category/business, news, shop, contributors) on `.page-header` margin-bottom
  (gap), `.page-toolbar` font-size (box), and `.pagination` margin-top + gap (gap).

Measured source vs deployed deltas, and the CSS fixes
(`templates/blog/src/components/Pagination.astro`, `templates/blog/src/styles/global.css`):

| Selector | Property | Source | Built before | Fix |
|---|---|---|---|---|
| `.page-header` | margin-bottom | `28px` | `0` | `.site--designed-masthead .page-header { margin: 0 auto 28px }` |
| `.page-toolbar` | font-size | `16px` | `14px` | `.site--designed-masthead .page-toolbar { font-size: 1rem }` |
| `.pagination` | margin-top, gap | `40px`, `18px` | `32px`, `16px` | designed `Pagination.astro` variant + `.pagination--designed` rules |

The archive pages shared the generic `Pagination.astro` (plain `← Previous` / `Next →`
links). When the manifest declares a designed home layout (`home.layout ===
"nugl-wire"`) the component now renders the design markup — `outline-button Previous`,
a `Page X of Y` status span, `black-button Next +`. Non-designed sites are unchanged.

### 10.2 The triage step (`lib/parity-triage.ts`)

The loop step is deterministic and ADVISORY — the math gate stays the verdict
(§3.2 rule: the model names the fix, it never decides pass/fail).

- `rankFindings(findings)` — fails first (weight 1000 + |delta|), ties by target then
  property, 1-based `rank`, each with a `fix` from `suggestFix` (missing selector,
  off-scale step, or "decrease/increase from X to source (ΔNpx)").
- `nextFix(findings)` — the #1 ranked finding fix (a string).
- `triageWithModel(findings, model, timeoutMs)` — POSTs an OpenAI-compatible
  `/v1/chat/completions` (temperature 0) asking for ONE sentence rationale as JSON;
  any error returns `undefined` (never throws).
- `buildTriage(findings, model?)` — `{ findings, next?, rationale? }`.
- `scripts/forge.mjs` `onTriage` writes `parity-triage-pass-N.json` + a `## Triage`
  block in `parity-pass-N.md`, and prints `next fix: [1] …` in the loop summary.
  `forge review --loop --llm` opts into the local-model rationale (Ollama :11434,
  LM Studio :1234; skipped silently when neither answers).

### 10.3 The four off-scale warnings are genuine

The remaining `parity.off-scale` warnings (wire padding 43/47px, archive band
gap margin-top 58px, shop band gap margin-top 57px) were measured on the live
`nugl.com` source and are real values off the 4px half-step; they stay advisory.
No suppression is added — a future real regression in these targets would still
surface as a warning.

### 10.4 Tests + validation

- `tests/parity-contract.test.ts` (+2 page-contract cases); `tests/parity-triage.test.ts`
  (8 cases); `tests/parity-scaffold.test.ts` (2 cases; the `parity` block reaches
  the manifest and absent parity leaves no key).
- Validated: `npm run typecheck`; `node --check scripts/forge.mjs`; non-e2e suite
  209 files / 3153 passed; designed-home e2e passed (116s).

## 11. Follow-up: the design <-> build CLASS-SET DIFF (2026-12-25)

§8’s last bullet ("missing CHROME/overlay elements ... worth adding as a
"missing element" finding in `forge review`") is now shipped as `lib/class-set-diff.ts`.

### 11.1 Why a RENDERED diff

The NUGL source is a client-rendered SPA: its raw SSR HTML carries only ~28 class
tokens — the design markup exists only after hydration (139 tokens rendered). A
raw-HTML diff would be noise; the measurement pass therefore reads the class lists
of the RENDERED DOM with Playwright (the same deterministic settle as the parity
contract: animations off, fonts ready, the page scrolled through). Measured live
at 1440px (source vs the deployed build): 119 source tokens vs 202 built; 33
source-only tokens surfaced as candidates — `cover-carousel`, `cover-controls`,
`cover-dots` (the hero controls), `rail-skeleton*` (the loading skeleton),
`mini-wire-refresh` (live refresh), `newsletter-note`, `play-label`, `press-label`,
`feed-note`, `culture-feature-copy`, the `cover-*` text classes.

### 11.2 The module (`lib/class-set-diff.ts`)

- `isRealClassToken`, `classTokensFromHtml(html)`, `classTokensFromLists(lists)` —
  pure token extraction (template artifacts like `${cls}` filtered).
- `diffClassSets(source, built, { ignore? })` → `{ sourceCount, builtCount, missing,
  extra }`, both arrays most-used-first, exact-name `ignore`.
- `classSetFindings(diff, { limit? })` → one `class-set-missing` structural finding
  (`severity: warn`) naming the missing classes (limit 20, `(+N more)`).
- `measureRenderedClassTokens({ url, viewport?, timeout? })` and
  `diffRenderedClassSets({ sourceUrl, builtUrl, ... })` — Playwright; `undefined`
  when a page cannot load (never throws).

### 11.3 Wiring

- `forge review --class-diff [--source <url>]` — after the structural stage, serves
  the built dist, diffs it against the source URL, pushes the finding onto
  `report.structural`, writes `class-set-diff.json`, prints the missing classes.
  ADVISORY: the warning does not fail `--strict` (a missing class may be a rebuilt
  equivalent — the build emits `.story-card` where the design emits `.feed-card`).
- `profile.review.classDiffIgnore?: string[]` — exact class names to ignore on both
  sides (types.ts `ForgeReview`).
- Extra (built-only) classes are recorded in the artifact but never a finding.

### 11.4 Tests + validation

- `tests/class-set-diff.test.ts` — 7 tests (token extraction incl. template
  artifacts, the diff ordering/ignore, the finding limit + overflow).
- Validated: `npm run typecheck`; `node --check scripts/forge.mjs`; non-e2e suite
  210 files / 3160 passed.


---

## 12. Baselines recorded — text parity + pixel regression (2026-12-26)

The `verify` scorecard warned "no baseline" on two gates. Both baselines are now
recorded for the NUGL profile, following the baseline-management standards
(same environment as the test, small tolerance, regression vs parity kept apart).

### Text parity — `profile.text`

Recorded with `forge analyze https://nugl.com --no-cms --design --text --write sites/nugl.json`
(2617 chars, 1 band, 2 skipped). `verify --text` now has a source to diff.

> `--no-cms` is required: nugl.com is an SPA now — `wp-json` 404s and the plain
> `analyze` aborts at WordPress discovery. Run the analyze into a copy and lift
> only `text` — the merge **drops the hand-tuned `design.chrome.*`** (tagline,
> headerActions, utilityLinks) and `design.bandParity: false`.

### Pixel — a REGRESSION baseline, not source parity

The source-parity comparison (rebuild against the live React site) is the only
comparison that can prove fidelity — but a React→Astro rebuild is not
pixel-identical (the build's capture is ~288 kB vs the source's ~565 kB at
desktop), so a source seam makes `pixel parity` a **failing gate on every run**.
`resolveAuto('pixel parity', { hasSourceSeam: true })` returns `gate` — the seam
turning the gate blocking is by design, so a source seam is not the right
reference for a rebuilt site.

Instead: `verify.pixel.baseline: "build"` + a recorded **build** baseline —
the regression gate (`pixel regression`, 6 captures light+dark, SSIM 1.0000,
0 fail).

- PNGs: `sites/nugl.verify/baseline-{desktop,tablet,mobile}-{light,dark}.png`
- `verify.pixel.baseline: "build"` on the profile.

### The commit problem this exposed — `verify-artifacts/` is ephemeral

`verify-artifacts/` is gitignored in a scaffolded target, and CI rebuilds into
an ephemeral target, so a baseline that lives only there is gone next run. The
scaffold now seeds it from a committed `sites/<name>.verify/` directory:
`pixelSeamDir` (default `sites/<name>.verify`, `--pixel-seam <dir>` override)
copies `^(source|baseline)-.+\.png$` into `<target>/verify-artifacts/` right
after the site-assets copy (unconditional — not inside the managed block).

`tests/pixel-seam.test.ts` covers the seed.

**Verified:** typecheck; 213 files / 3181 tests; `verify --pixel --pixel-mode both`
→ 6 captures PASS (SSIM 1.0000); `verify --text` has a baseline.

---

## 13. The parity contract becomes the one blocking browser gate (2026-12-26)

The contract ran in the deploy scorecard but was **advisory** (exit code
swallowed; `gate-policy` defaults `'parity contract'` to `advisory`). It is now
the one browser gate that can block a deploy.

- `sites/nugl.json`: `verify.gates["parity contract"] = "gate"` (opt-in per
  profile; other sites keep the advisory default).
- `.github/workflows/forge-sites.yml`: after the scorecard `tee`, grep the
  scorecard for the fail mark on that gate
  (`grep -qF '  ✗ parity contract'`); when it fails, `exit 1` the per-site
  subshell → the mirror branch is **not pushed** (the same shape as the
  `--minimal` failure path).
- Every OTHER scorecard gate stays advisory (`|| echo "::warning …"`).

**Why only this gate, and only on deploy:** the contract measures static facts
(padding/gap/radius/colour) against the live source. It was 0-fail across 48
checks before this change. The hermetic PR workflow (`astro-forge.yml`) has no
nugl-shaped source to measure, so a PR-time contract run is not meaningful — the
deploy workflow is where the source and the built site both exist.

**Verified:** YAML parses; the grep matches a simulated `  ✗ parity contract`
fails line and not a pass line; typecheck + 213 files / 3181 tests green.

## 14. The AI editor step — the last plan item (2026-12-26)

§9.6 named the **AI editor step** as the one remaining plan item: the loop's
`onTriage` hook ran only the deterministic triage; a model-driven proposer
that suggests the single next CSS edit was not wired. It is now shipped — and
still **advisory by design**.

### 14.1 The module (`lib/parity-editor.ts`)

```
proposeEdits(findings)      → EditSuggestion[]   (deterministic, no model)
refineWithModel(edits, m)   → string | undefined  (advisory rationale only)
buildEditorProposal(findings, model?) → EditorProposal
```

- `EditSuggestion` — `{ rank, finding, selector, property, current?, suggested?,
  reason, kind: 'css' | 'markup', advisory: true }`. The `suggested` value is
  ALWAYS the source's measured value (or the nearest 4px step for an off-scale
  warning) — an edit never invents a value the design did not measure.
- `proposeEdits` reuses `rankFindings`/`suggestFix` from `parity-triage.ts`
  so the edit order matches the triage order exactly (fail-before-warn, biggest
  delta first, deterministic on ties). A `parity.missing` finding whose
  `property` is selector-shaped (starts with `.`/`#`) becomes a `markup`
  edit ("render `selector`"), not a declaration.
- `refineWithModel` mirrors `triageWithModel`: `temperature: 0`, a terse system
  prompt ("you suggest the next CSS edit; you never decide pass/fail and never
  invent values the design did not measure"), a `{"rationale":"…"}` JSON
  parse that **drops anything malformed**. Any failure — network, timeout,
  non-2xx, bad JSON, non-string rationale — returns `undefined`. Never throws.
- `buildEditorProposal(findings, model?)` → `{ findings, edits, next?, rationale? }`.

### 14.2 Wiring

`scripts/forge.mjs` `runParityLoopCommand` `onTriage` now, after the triage
step:

- writes `parity-edits-pass-N.json` per pass;
- appends an `## Edits (advisory)` block to `parity-pass-N.md`
  (`- [rank] `selector` { property: current → suggested } (kind) — reason`);
- the loop summary prints `next edit: …` after `next fix: …`.

`--llm` now opts into the model rationale for **both** triage and edits (the
one flag; detection is the same `detectLocalModel()` from `content-review.ts`).

### 14.3 The rule (unchanged, and why)

**AI as triage, never the verdict** (Proposal 228 §3, §3.2 rule). The editor
names the edit; it never applies it. A human (or an agent) applies the edit,
then the loop re-measures, and the math gate (`checkParity` + SSIM) decides
whether the band passed. The two failure modes this guards against:

- a model that mis-reads a band and "fixes" a value the design does not have
  (blocked by taking `suggested` only from the measured source value);
- an auto-apply that hides a regression (blocked by `advisory: true` and no
  write path from this module).

Industry precedent: `temperature: 0` + JSON-only + schema validation is the
structured-output norm (OpenAI Structured Outputs, Google/Gemini strict
schemas); a deterministic gate + advisory model is the triage-not-remediation
norm in incident tooling.

### 14.4 Tests + validation

- `tests/parity-editor.test.ts` (16 tests): derive-from-finding, deterministic
  rank order, off-scale never invents a value, missing → markup edit, every
  edit advisory, `formatEdit` (arrow + single-value), `refineWithModel`
  (JSON, fenced JSON, network error, malformed, non-2xx, empty) and
  `buildEditorProposal` (empty, no model, dead model is a silent skip).
- Full fast suite: 214 files / 3197 tests green (was 213 / 3181).
- `npm run typecheck` clean (`lib/**/*.ts` is in `tsconfig` include).
