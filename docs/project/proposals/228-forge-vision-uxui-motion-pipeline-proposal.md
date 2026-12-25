# Proposal 228 — Forge visual-review pipeline: UX/UI + motion fidelity (vision-grade)

Status: proposed (2026-12-23) · Forge half · companion to [118](./118-forge-vision-verification-proposal.md) and
[114](./114-forge-design-rebuild-proposal.md)

## 1. The gap, with evidence

The NUGL deploy (226) shipped the design rebuild **and the smoke gate said
green** — and the page **does not look like `nugl.com`**. Ground truth from the
rendered pages (Playwright, 1440px, full-page):

| Dimension | `nugl.com` (the design) | Forge build (deployed) |
|---|---|---|
| Hero / cover | dark full-bleed cover band, photo + overlay, lime tag, `Kansas Senate Has No 'Appetite' For Medical Cannabis…` in a `clamp` headline over the image, a lime `Read the story →` pill | **giant single-column headline overflowing the page width**, no cover image, no band, a small lime pill |
| Masthead | logo mark + tagline + search + CTA, dark bar, uppercase nav | barely-there bar, same nav labels only |
| Wire (`The world, in motion.`) | dark band, 3-up feed cards with image + publisher + time, a `See the wire →` link | **grid of text-only cards, no media, huge empty cells** |
| Archive | `From the NUGL Archive.` grid of image story cards (image, eyebrow, title, excerpt) | image cards, smaller, but no section chrome |
| Bands the design has | `Beyond the headlines.`, `Find your perfect glass.` (shop), `The NUGL Store` map, `From the infused kitchen.`, **newsletter band** (lime), multi-column footer | **all absent** |
| Accent | lime `#c2ff36` used as a *field* (newsletter band, tags, pills, links) | used only as small accents |
| Type scale | big display headlines on cover/sections | one modest scale; cover headline is 1 word per line |

The deterministic gates (`verify --minimal`: language parity 80%, tokens,
class coverage 48/48, page structure 0 defects, feeds) **all pass** — and the
page still looks wrong. That is the same class of problem 118 diagnosed for
jayainc, now at **whole-page** scale: *parity of extracted language ≠ visual
parity*, and *a designed page needs band/section coverage the source's own
bands cannot provide*.

### 1.1 The vision pipeline today (118) and why it cannot see this

```
forge verify --visual
  ├─ source shot  ← NVOOS_FORGE_CAPTURE_URL (remote) OR dropped artifact
  ├─ built shot   ← dropped artifact (--serve only boots a preview)
  ├─ ONE viewport (all capture code defaults to the geometry viewport)
  ├─ ONE comparison prompt → { fidelity: 0-100, divergences: [...], summary }
  └─ advisory by default; --strict-visual --min-fidelity gates
```

Concretely, `lib/vision.ts` has:

- `visionCompare` — **one** source vs **one** built image, a single
  free-form `fidelity` number and a free-form `divergences[]` list;
- `visionStructure` — one band → one label from a closed vocabulary
  (used by the structure pass, not the UX review);
- no fixture for **per-section** comparison, **per-viewport**, **design
  vocabulary coverage**, **missing/extra bands**, or **motion**;
- the built screenshot is **not auto-captured** by the forge (the operator
  drops it), while `lib/screenshot.ts` (`capturePage` / `captureDist`) —
  Playwright, deterministic freeze, `masks`, `fullPage`, colour scheme — is
  **already in the repo** and used by `--pixel`.

So the capability exists; the **workflow around it is manual and one-shot**.

### 1.2 Motion is not in the pipeline at all

`lib/animations.ts` (2026-11-12) is a strong **deterministic** inventory:
CSS `@keyframes` extraction, `document.getAnimations()` measurement at rest
and after scroll, timing diff (`diffAnimations`), rebuild of finite CSS
keyframes as `forge-anim-*` (infinite motion is deliberately not rebuilt —
WCAG 2.2.2), and the `--animations` verify gate.

What it **cannot** answer is the question a client asks first:
*does the rebuilt page **look and behave** like the source when it moves?*
There is **no mid-animation frame**, no rest-vs-mid-scroll comparison, no
hover/scroll-state screenshot, no motion-fidelity verdict. The animation
gate can pass (facts match) while the motion reads completely differently
(a reveal that slides too far, a parallax that is flat, a marquee that is
missing). 118's "Future" section named *baseline diffing* and *chrome
extraction*; neither landed.

### 1.3 Why this matters beyond NUGL

The forge's promises are: *design parity* (114), *visual verification* (118),
*animation rebuild* (121). A site can pass all three and still ship a page a
designer rejects — as NUGL did. Every future design rebuild inherits the same
hole. The fix is a **repeatable visual-review workflow** (capture → per-band,
per-viewport, motion → rubric scoring → report) that any site can run, not a
NUGL-specific patch.

---

## 2. What the industry does (research)

Grounded in the practices the tooling vendors and QA shops converge on:

1. **Capture is deterministic and automated, not hand-dropped.**
   Playwright's `toHaveScreenshot()` stores a **golden image next to the test**
   and compares automatically; the practice is *baselines in the repo*, one
   per state. — Playwright docs; QASkills "Playwright Visual Regression
   Testing: The Complete 2026 Guide" (use `toHaveScreenshot()`); Diffy
   (element screenshots for critical regions); Bug0 (component-level
   screenshots over full-page: "smaller files, faster diffs, more precise
   failure messages").
   → The forge already has `capturePage`/`captureDist`; it just doesn't run
   it for the review. **Auto-capture the built page at fixed viewports** and
   keep the source capture alongside it. **Per-section crops**, not one tall
   full-page image.

2. **Compare per-region, per-viewport — not one global number.**
   Every guide splits "critical regions into their own element screenshots"
   (Diffy) and runs **mobile / tablet / desktop** breakpoints (multi-
   breakpoint screenshot analysis — "Visual UI Review" skill). Mask dynamic
   regions (carousels, clocks) — `capturePage` already accepts `masks`.
   → The review contract must emit a verdict **per band × per viewport**,
   with a per-band score and a named section, not one "fidelity 83".

3. **Rubric-guided, structured scoring — VLM-as-a-judge with a fixed
   rubric, not a free-form opinion.** "Rubric-Guided Scoring: model
   judgments are grounded in structured rubrics" (VLM-as-a-Judge,
   emergentmind); "The prompt includes a descriptive rubric specifying the
   qualitative criteria associated with each discrete score"
   (Vision-Guided Iterative Refinement for Frontend Code Generation,
   arXiv 2604.05839); UICrit (arXiv 2407.08850) finds VLM design critique
   needs **explicit criteria** (colour contrast, etc.).
   → One rubric, identical for every band and every site: *layout & order,
   imagery/media presence, typography hierarchy, colour/field use, spacing
   rhythm, component vocabulary, content parity, motion*. Scores are
   discrete levels with in-prompt definitions; a low score names the
   criterion.

4. **Design-review checklists are standard.** The design-QA skills
   (OverlayQA "Design Fidelity: causes, measurement and fixes"; `design-qa`;
   `ui-design-review`) enumerate the same six axes — layout/spacing,
   typography (family/weight/size/line-height), colours (background, text,
   border, shadow), responsiveness, states, accessibility — and
   **check the actual spacing against the spec, not vibes**.
   → Encode this as the deterministic half of the review (already partly in
   `rendered-audit.ts`: contrast, dead space, stylesheet-applied) + the
   vision half for what code cannot see (image presence, hierarchy feel).

5. **Motion needs its own frames.** WCAG 2.2.2 (Pause, Stop, Hide) and the
   `prefers-reduced-motion` media query are the accessibility floor;
   `document.getAnimations()` is the standards-based reader; scroll-driven
   animations have a longhand rule (`animation-timeline` must stay a
   separate property — see 121). For visual review, capture at **rest**,
   **mid-scroll** (after `IntersectionObserver` triggers) and **hover**,
   with animations frozen at a fixed time (`animations: 'disabled'` today
   freezes to the end state — it does **not** show the motion).
   → A motion verdict is **pair-wise frames** (source frame at t, built
   frame at t) plus presence/absence of an expected effect per band.

6. **Missing sections are the #1 whole-page failure and are easy to assert.**
   A design fidelity review (OverlayQA) and the multi-breakpoint review both
   check **component presence** before quality. On NUGL the design's bands
   (`Beyond the headlines.`, shop, store map, kitchen, newsletter, footer
   columns) are *absent* — a checklist "does band X exist on the page?"
   catches it deterministically without a vision model.
   → Add a **band/section coverage check** against the design's own
   outline/outline-like inventory (`design.outline`, `design.sections`) for
   hand-designed pages too (`bandParity:false` currently opts *out* of
   checking; the review needs an explicit expected-band list).

7. **A report, kept, with a versioned baseline.** VRT practice keeps golden
   images in-repo (QASkills: "keep baselines next to the code they
   describe"); the forge already writes `verify-artifacts/visual-audit.json`
   — extend it to a **per-band matrix** and a **baseline** the next run
   diffs against (regressions: a band that *was* 0.9 and is now 0.5).

---

## 3. Design — the enhanced vision workflow

The pipeline gains **four stages**, all verify-time, all fail-soft, all
reusing what the forge already has:

```
forge review <profile> --target <proj> [--source <url>] [--out <dir>]
        [--viewports desktop,mobile] [--motion] [--strict --min-score N]
   │
   ├─ 1  CAPTURE   (deterministic, Playwright)
   │      source : live URL  (NVOOS_FORGE_CAPTURE_URL, or direct fetch)
   │      built  : captureDist(target/dist, viewports)  ← already exists
   │      per band: element crop (locator per band selector)
   │      motion : rest frame + mid-scroll frame + hover frame
   │      write  : review-artifacts/<source|built>/<viewport>/<band>.png
   │
   ├─ 2  STRUCTURAL CHECK  (no model)
   │      band coverage (expected vs actual), image presence per band,
   │      heading hierarchy, colour-token usage (design.palette)
   │      → a list of deterministic findings (pass/warn/fail)
   │
   ├─ 3  VISION RUBRIC  (one VLM call per band × viewport, batched)
   │      fixed rubric (8 criteria × 3 discrete levels), strict JSON
   │      → { band, viewport, criterion:{level,note}[], score 0-1 }
   │      motion: source-mid vs built-mid → { effect, present, delta }
   │      gated by --strict --min-score; advisory otherwise
   │
   └─ 4  REPORT  (review-artifacts/review.json + review.md)
          per-band matrix × viewport; regressions vs previous baseline;
          "missing bands", "no media in band X", "motion present in source,
          absent in build" — named, ordered, actionable
          exit non-zero only with --strict
```

### 3.1 Modules (what changes)

| File | Change |
|---|---|
| `lib/vision.ts` | add `RUBRIC_PROMPT` (8 criteria, 3 levels), `parseRubricVerdict`, `visionRubric(config, images, ctx)`; keep `visionCompare`/`visionStructure` untouched (back-compat) |
| `lib/review.ts` (new) | orchestrates capture → structural → vision → report; pure data contract (`ReviewReport`), no browser/LLM deps in the types |
| `lib/review-capture.ts` (new) | band element crops from `capturePage` (locator → clip box), motion frames (rest / scroll / hover), reuses `masks` + `fullPage` |
| `lib/review-bands.ts` (new) | expected-band inventory: `design.outline` when present, else a profile-declared `review.bands[]` (for `bandParity:false` hand-designed pages), matched to the built band selectors |
| `lib/review-motion.ts` (new) | pair frames + `diffAnimations` facts → `{ effect, present, delta }`; consumes `lib/animations.ts` inventory, adds the *looks-like* verdict |
| `lib/screenshot.ts` | add `clipBox` capture option (element crop) and `frameAt(page, ms)` (freeze animations at a time, not only `disabled`) |
| `scripts/forge.mjs` | new `review` command (with `--viewports`, `--motion`, `--out`, `--strict`, `--min-score`, `--baseline`); `verify --visual` delegates to the same `review` core so there is ONE workflow |
| `tests/` | `review.test.ts` (report shape, rubric parse, structural findings), `review-bands.test.ts`, `review-motion.test.ts` (frame pairs + effect presence), `vision-rubric.test.ts` (prompt/level contract) — no network, golden JSON |

### 3.2 The rubric (the contract every band is judged by)

Criteria (identical for every site — from the design-review checklists in
§2.4): `layout` (order & alignment of the band's parts), `media` (image /
video present, loaded, not a broken box), `typography` (hierarchy: display
vs body, weight/size ratio), `colour` (field/accent/text roles), `spacing`
(rhythm & balance; `rendered-audit` findings feed this), `components`
(component vocabulary — card/button/tag/pill — matches the design's),
`content` (copy/eyebrow/link parity), `motion` (when the band animates).

Scores are discrete: `0` = absent, `1` = wrong, `2` = close, `3` = matches.
`score = sum(level)/ (3 × criteria)`. A `0`/`1` on `media`/`components` for a
band the design shows is a **named defect** (`"band 'wire': media 0 —
design shows 3-up image cards; build shows text-only cards"`). The strict
gate is opt-in (`--strict --min-score 0.7`), the default is advisory — same
contract as 118.

### 3.3 Motion (first-class, from `lib/animations.ts`)

- **Frames**: `build` frame at rest, after a fixed scroll position
  (IntersectionObserver classes applied), and on hover for interactive
  bands; `source` frames captured the same way. `screenshot.ts` gains a
  `captureAt(page, ms)` freeze instead of `animations:'disabled'` only.
- **Verdict per band**: for each animation fact in the source inventory
  (`lib/animations.ts`), does the built band show *an* animation at the same
  place (`present`) and how far is its motion from the source frame
  (`delta`)? A source-only motion in a band the build renders static is a
  named defect (`"band 'hero': source has parallax + reveal; build static"`).
- **Accessibility**: a `prefers-reduced-motion` capture must show no
  motion (WCAG 2.2.2 / `prefers-reduced-motion`) — deterministic, no model.

### 3.4 Band coverage for hand-designed pages (`bandParity:false`)

Today `bandParity:false` (NUGL) **turns off** band comparison, because the
designed page replaces the source's bands. That is exactly the page that
needs coverage review. The review therefore reads an **expected-band list**:

- from `review.bands[]` in the profile (hand-authored: `cover`, `wire`,
  `archive`, `shop`, `newsletter`, `footer`), or
- from `design.outline` when `bandParity !== false`.

Missing expected band = structural **fail** (named), not a vision guess.

### 3.5 Boundaries (unchanged from 118 + 114)

- Vision and capture remain **verify-time only** — never in the build;
  scaffolds stay deterministic and CI/e2e hermetic.
- The forge package stays browser-free (Playwright optional, same pattern as
  `--pixel`) and LLM-dependency-free (global `fetch` only; OpenAI-compatible,
  Ollama/LM Studio local).
- A verdict **informs**; it never re-shapes content. The deterministic
  checks stay authoritative; vision fills only what code cannot see
  (`mergeStructureVerdicts` precedent).
- The report is data first (`review.json`) and text second (`review.md`) —
  the operator/agent reads the matrix, not one number.

### 3.6 Acceptance — NUGL becomes the fixture

On the deployed NUGL build this proposal must **fail loudly** (the point):
`band coverage` → missing `shop`, `store`, `newsletter`, `footer`; `wire`
media 0; `cover` layout 0 (overflowing headline); `motion` 0 (no motion);
score well below 0.7. After the design work (each missing band landed), the
strict gate passes. That is the regression proof the current gate lacks.

## 4. What it is NOT (scope guard)

- **Not** a replacement for `verify` — the deterministic gates stay the
  blocking set; `review` is the visual layer (118's contract).
- **Not** an auto-fixer — it names defects per band/criterion; the operator
  (or a later "review → band rebuild" loop) fixes.
- **Not** a bundled browser or a paid model — Playwright optional, any
  OpenAI-compatible vision endpoint, local Ollama fallback (118 §1).
- **Not** a screenshot-vs-screenshot pixel score for "looks like" — that is
  `--pixel` (geometry delta). The vision layer answers *what is in the
  image* (media, hierarchy, components, motion presence) — the questions
  `--pixel` cannot.

## 5. Risks

| Risk | Mitigation |
|---|---|
| VLM hallucinates a divergence | rubric + discrete levels + "cite the visible cue"; structural checks are authoritative; `media`/`components` presence is asserted deterministically first |
| Capture is slow / flaky in CI | deterministic freeze (`settle`, reduced motion), timeouts, `masks`; the review is advisory by default; one viewport is the default, more is opt-in |
| Motion frames are nondeterministic | fixed scroll offsets and `captureAt(ms)`; pair with the deterministic `diffAnimations` inventory (facts), frames only for the *looks-like* delta |
| Cost per band | batch: one call per band (not per criterion); cap rubrics per run (`--max-bands`); skip bands with no design counterpart when no expected list exists |
| Regresses 118's `--visual` | `verify --visual` delegates to the same `review` core; the old JSON (`visual-audit.json`) keeps its fields |

## 6. References

- Playwright visual regression — `toHaveScreenshot()` golden images,
  per-element screenshots: QASkills 2026 guide; Diffy; Bug0.
- VLM-as-a-judge with **rubric-guided scoring**: emergentmind "VLM-as-a-Judge";
  arXiv 2407.08850 (UICrit — design critique needs explicit criteria);
  arXiv 2604.05839 ("descriptive rubric … each discrete score").
- Design fidelity review axes (layout, typography, colour, spacing,
  responsiveness, states, a11y): OverlayQA; design-qa / ui-design-review skills.
- Motion: WCAG 2.2.2 Pause, Stop, Hide; `prefers-reduced-motion`;
  `document.getAnimations()` (MDN); scroll-driven `animation-timeline`
  longhand (121).
- Forge predecessors: 118 (vision verification), 114 (design rebuild),
  121 (scroll behaviour / animations), 226 (NUGL conversion), 227 (parity
  close-out).
