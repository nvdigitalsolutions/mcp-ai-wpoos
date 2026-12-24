# Proposal 230 — A systematic, recursive forge parity loop (math + AI), with the site plan's padding, gaps and overlays

- Status: proposed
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
