# Proposal 228 — Implementation plan (vision review: UX/UI + motion)

Order: **Phase 0 → 5**, each phase testable on its own. Every phase is
verify-time; nothing enters the build. Companion:
[`228-forge-vision-uxui-motion-pipeline-proposal.md`](./228-forge-vision-uxui-motion-pipeline-proposal.md).

---

## Phase 0 — the report contract + rubric (no browser, no network)

Goal: the data shapes and the prompt, fully unit-tested, before any capture.

| # | Step | Files | Gate |
|---|---|---|---|
| 0.1 | `ReviewReport` types: `{ site, generatedAt, viewports[], bands: BandReview[], motion: MotionReview, structural: StructuralFinding[], summary: {score, worst} }`; `BandReview = { name, selector, viewport, criteria: CriterionScore[], score }`; `CriterionScore = { criterion, level 0-3, note }`. Pure types, no deps. | `lib/review.ts` | `tsc` |
| 0.2 | `RUBRIC_PROMPT` — the 8 criteria (`layout, media, typography, colour, spacing, components, content, motion`), discrete level definitions (`0 absent, 1 wrong, 2 close, 3 matches`), strict JSON, "cite the visible cue; do not invent". `parseRubricVerdict(text)` — fenced JSON + prose fallback (reuse `parseVerdict`), clamps levels, needs a `criterion` + `level` to count. | `lib/vision.ts` | unit |
| 0.3 | `scoreOf(criteria)` — `sum(level)/(3×n)`; `worstCriteria(report)`; `namedDefects(report)` — the ordered list of `"band 'x': media 0 — …"` lines. Discreteness: a `0`/`1` on `media`/`components` is a defect, never averaged away. | `lib/review.ts` | unit |
| 0.4 | `tests/vision-rubric.test.ts` + `tests/review.test.ts` — prompt contract (contains every criterion and level), parse (fenced, prose, missing), score/worst/defects, JSON round-trip. No network. | `tests/` | `vitest run` |

**DoD:** the rubric + report can be produced from a hand-written verdict
without Playwright or a model; `tsc` clean.

---

## Phase 1 — deterministic band coverage + structural checks

Goal: catch "the band is missing / has no image / wrong hierarchy"
**without** a vision model. This is what NUGL needs most.

| # | Step | Files | Gate |
|---|---|---|---|
| 1.1 | `expectedBands(profile)`: `design.outline` (when `bandParity !== false`) **or** `review.bands[]` (profile list: `{name, selector?}`) — the hand-designed page's inventory (`bandParity:false` must still declare what it promised). | `lib/review-bands.ts` | unit |
| 1.2 | `matchBands(expected, builtHtml)` — a built band is "present" when its selector / class / `data-section-id` (or the review selector) matches; returns `{present, missing, extra}`. Deterministic, HTML-based (reuse `band-audit.builtBandBlocks`). | `lib/review-bands.ts` | unit |
| 1.3 | `structuralFindings(html, profile)` — media present per band (`<img>`/`<video>`/`srcset`, a lazy `data-src` counts), heading hierarchy (reuse `a11y` rules), accent-as-field (does a design-palette colour appear on a band background / tag / pill?), plus `rendered-audit` findings when a rendered measurement is to hand. | `lib/review-bands.ts` | unit |
| 1.4 | Profile block: `review?: { bands?: {name, selector?}[]; viewports?: string[]; motion?: boolean; minScore?: number }` → `ForgeProfile.review`, emitted into `nvoos.json`. `sites/nugl.json` gets the 6 design bands (`cover, wire, archive, shop, store, newsletter, footer`). | `lib/types.ts`, `lib/scaffold.ts`, `sites/nugl.json` | `forge forge --check` |
| 1.5 | NUGL acceptance: `structuralFindings` on the **deployed** HTML names `shop/store/newsletter/footer` **missing**, `wire` **no media** — the exact defects the eye sees. | unit fixture + the live HTML | named findings |

**DoD:** `reviewBands` + `structuralFindings` reproduce the NUGL defects
(§3.6 of the proposal) from HTML alone; no model.

---

## Phase 2 — deterministic capture (Playwright, optional)

Goal: the built page is **auto-captured** (no dropped artifacts), per band,
per viewport — the "capture is automated" practice.

| # | Step | Files | Gate |
|---|---|---|---|
| 2.1 | `screenshot.ts` additions: `clipBox` (element crop: locator → `boundingBox` → `screenshot({clip})`), `captureAt(page, ms)` (freeze animations at t via `page.clock`/`setCurrentTime`, not only `animations:'disabled'`), `masks` (already), keep `capturePage`/`captureDist` unchanged. | `lib/screenshot.ts` | unit / Playwright |
| 2.2 | `captureBand(builtDist, band, viewport)` → element crop; `capturePage` for the whole band set; the source side uses the same selectors from the design inventory (or the URL). | `lib/review-capture.ts` | Playwright (skip without it) |
| 2.3 | Viewports: default `desktop 1440×900`; `mobile 390×844` opt-in via `review.viewports`; deterministic context (reduced motion, UTC, locale, `font-render-hinting=none`, DSF 1) — reuse `capturePage` settings. | `lib/review-capture.ts` | same |
| 2.4 | Write under `<out>/review-artifacts/<side>/<viewport>/<band>.png`; `captureDist` for the built root, `builtStaticRoot` for server-output (already). | `lib/review-capture.ts` | files exist |

**DoD:** `forge review … --capture-only` writes band crops for the built
dist at 2 viewports with no model and no hand-dropped artifacts.

---

## Phase 3 — motion frames + motion verdict

Goal: motion becomes a first-class review dimension (proposal §3.3).

| # | Step | Files | Gate |
|---|---|---|---|
| 3.1 | `captureMotion(page, band)` — rest frame, **mid-scroll** frame (scroll to the band, wait for the IntersectionObserver class to apply, `captureAt` at the effect's mid-time), **hover** frame for interactive bands; same for source. | `lib/review-capture.ts` | Playwright |
| 3.2 | `motionVerdict(sourceFrames, builtFrames, sourceFacts, builtFacts)` — per animation **fact** (`lib/animations.ts` inventory): `present` (does the built band animate at all — fact match or frame delta above a pixel floor), `delta` (frame pair difference vs source), and `reducedMotionOk` (a `prefers-reduced-motion` capture is static). | `lib/review-motion.ts` | unit + Playwright |
| 3.3 | Named defect: `"band 'hero': source animates (parallax+reveal); build static"` / `"band 'x': reduced-motion capture still animates"`. | `lib/review-motion.ts` | unit |
| 3.4 | Wire `lib/animations.ts` inventory (analyze --animations output) as the motion expectation; fall back to CSS keyframe facts when no inventory. | `lib/review-motion.ts` | unit |

**DoD:** a band that animates in the source and is static in the build is a
named finding; the WCAG reduced-motion check is deterministic.

---

## Phase 4 — the review orchestration + CLI

Goal: one command that runs capture → structural → rubric → motion → report.

| # | Step | Files | Gate |
|---|---|---|---|
| 4.1 | `runReview(options)`: capture (skip if PNGs exist) → structural → rubric (one call per band×viewport, only when a model is configured; skipped with a precise instruction otherwise) → motion (when `--motion`) → `ReviewReport`. Fail-soft at every step (118's contract). | `lib/review.ts` | unit |
| 4.2 | `forge review <profile> --target <dir> [--source <url>] [--out <dir>] [--viewports desktop,mobile] [--motion] [--strict] [--min-score 0.7] [--baseline <file>] [--capture-only] [--max-bands N]`. | `scripts/forge.mjs` | CLI smoke |
| 4.3 | Report writers: `review.json` (data first) + `review.md` (per-band matrix × viewport, worst-first defects, missing bands, regressions vs `--baseline`). A baseline is the previous `review.json` — a band that was ≥0.7 and is now <0.7 is a **regression** (VRT golden practice). | `lib/review.ts` | unit |
| 4.4 | `verify --visual` delegates to `runReview` (same core), keeps `visual-audit.json` fields + adds the matrix; `--strict-visual --min-fidelity` maps to `--strict --min-score`. | `scripts/forge.mjs` | existing tests |
| 4.5 | Exit codes: 0 advisory (findings printed), 1 with `--strict` and a score below `--min-score` or a structural fail. | `scripts/forge.mjs` | test |

**DoD:** `forge review sites/nugl.json --target <proj> --motion` prints the
matrix and the NUGL defects (missing bands, wire media 0, cover layout 0,
motion 0); `--strict --min-score 0.7` exits 1 on the current build and 0
after the bands land.

---

## Phase 5 — fixture, docs, skill

| # | Step | Files |
|---|---|---|
| 5.1 | e2e fixture: a two-band HTML fixture whose expected-band list includes one band that is **absent** → `structuralFindings` asserts the missing band by name (the heavy oracle for the article). No network, no model. | `tests/review.test.ts` |
| 5.2 | Proposal README entry (228) + this plan; link from 118 "Future" and 226 (the NUGL evidence). | `docs/project/proposals/README.md`, 118, 226 |
| 5.3 | Skill: `.agents/skills/mcp-ai-wpoos-astro-forge/SKILL.md` — a "visual review" paragraph (capture → structural → rubric → motion; `forge review`; strict opt-in). | skill |
| 5.4 | Temp artifacts cleaned; `npx tsc --noEmit`; full `vitest run --exclude forge-e2e`; e2e leg unaffected. | — |

---

## 6. Definition of done

- [x] `RUBRIC_PROMPT` has the 8 criteria × 3 discrete levels; `parseRubricVerdict` clamps + needs a criterion.
- [x] `expectedBands` from `design.outline` **or** `review.bands[]`; `bandParity:false` no longer means "no coverage".
- [x] `structuralFindings` names missing bands, no media in a band, heading gaps — from HTML, no model. (A client-rendered band — the cover/wire feed island — is deferred to the rendered capture instead of being called no-media from raw HTML.)
- [x] `captureBand` (element crop via `clipSelector`) + `captureMotionFrame(atMs)` + 2 viewports (1440 desktop default, 390 mobile opt-in) — Playwright optional.
- [x] `motionVerdict` pairs rest/mid-scroll frames + the `animations.ts` inventory; "source animates, build static" is a named defect; `prefers-reduced-motion` is deterministic.
- [x] `forge review` runs capture → structural → rubric → motion → report; `review.json` + `review.md`; `--baseline` regression; `--strict --min-score` gates (advisory by default).
- [ ] `verify --visual` delegates to the same core; existing `visual-audit.json` fields survive. — **not done** (the `--visual` path is untouched; `review` is the new command)
- [ ] NUGL: the review names the design's missing bands (shop/store/newsletter/footer) — **done** (shop/store/newsletter on the live HTML); `wire` media 0, cover layout 0, motion 0 — pending a vision model + rendered capture; strict score < 0.7; after the design lands, strict passes.
- [x] `tsc` clean, unit suite green (new tests: rubric, report, bands, motion, review — 20 new; 3045 total), e2e heavy gate unaffected.
- [ ] README 228 + skill updated. — README done; skill pending.

**Status (2026-12-23):** Phases 0, 1, 2, 3, 4 shipped; Phase 5 partly (README + DoD). `forge review`
on the live NUGL HTML names the missing bands. Remaining: wire `verify --visual` to `runReview`,
update the forge skill, run a vision-model pass for the rubric scores.

## 7. Order and dependencies

```
Phase 0 (contract) ──► Phase 1 (coverage/structural, no model)
        │
        ├──────► Phase 2 (capture) ──► Phase 3 (motion) ──► Phase 4 (CLI + report)
        │
        └──────► Phase 5 (fixture/docs) after 4
```

Phase 1 alone already reproduces the NUGL defects — it can land first and
deliver the "the page is missing its bands" verdict **without a model or a
browser**. Phases 2–4 add the visual (rubric) and motion layers on top.

## 8. What stays out of scope

- A vision-driven auto-fix loop (review → rebuild a band) — a follow-up.
- Vendoring a browser or a paid model (118 boundary).
- Replacing the deterministic gates (`verify`) — `review` is the visual layer.
- Per-element screenshot diff of **source-vs-source** (that is `--pixel`).
