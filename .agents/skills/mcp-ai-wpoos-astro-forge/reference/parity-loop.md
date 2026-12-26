# The parity loop — the measured contract, per-page pages, triage and the class-set diff

Proposal 230. The loop turns "looks off" into a named value: the profile catalogs
the design's measurable presentation facts as DATA, the loop measures SOURCE vs
BUILT in one Playwright session with the deterministic settle recipe (animations
and transitions off, fonts awaited, every viewport scrolled through — a
client-rendered band like `.wire-mini-topic` only exists AFTER the scroll),
scores each band with SSIM, and narrows to failing bands.

## Run it

```bash
node scripts/forge.mjs review sites/<name>.json --target <proj> --loop \
  [--max-passes 5] [--viewports desktop,mobile] [--parity-pages a,b] \
  [--llm] [--strict]
```

- `--loop` dispatches to `runParityLoopCommand` (the plain `review` stays the
  structural + rubric review).
- `--parity-pages <list>` narrows the per-page contracts to a subset.
- `--llm` opts into the advisory local-model rationale (Ollama :11434, LM Studio
  :1234); silent when neither answers. The model NAMES the next fix; the math
  gate is the verdict (Proposal 228 rule).
- `forge verify` runs the same gate under the name `parity contract` (advisory
  by default via `AUTO_DEFAULTS`; opt in with
  `verify.gates['parity contract'] = 'gate'`). Under `--minimal` or without
  Playwright the gate is skipped.

## The profile block

```json
"parity": {
  "viewports": ["desktop", "mobile"],
  "targets": [ { "name": "wire band padding", "selector": "#wire",
                 "builtSelector": ".live-section.band--wire", "family": "padding",
                 "properties": ["padding-top", "padding-bottom"] } ],
  "pages": {
    "latest": { "path": "/latest/", "targets": [
      { "name": "page header", "selector": ".page-header", "family": "gap",
        "properties": ["margin-bottom"] } ] }
  }
}
```

- `family` is `padding | gap | radius | overlay | zIndex | box`; `properties` are
  computed-style names (`padding-top`, `gap`, `border-radius`, `background-color`,
  `z-index`, `font-size`, …) plus the synthetic `rect.width|height|left`.
- `tolerance` defaults to 1px; a `radius` target commonly sets `tolerance: 0`.
- `builtSelector` is the bridge when the rebuilt markup uses a different class
  (`section.newsletter` → `.newsletter-band`, `#wire` → `.live-section.band--wire`).
- `pages[slug]` is a per-page contract: `path` is the built URL, `sourcePath` the
  source URL when they differ. `runParityGate` measures each page at every
  viewport and returns `pageFindings[slug]`.

## The loop (passes)

`lib/parity-loop.ts` runs MEASURE → DIFF → TRIAGE → NARROW → SCORE:

- pass 1 measures every band; pass 2+ re-measures only the failing bands;
- stops at `converged`, `max-passes`, or `no-delta` (a pass whose score did not
  improve — do not loop forever);
- `passScore` = 0.6·mean band SSIM + 0.4·contract pass rate;
- per pass artefacts in `--out`: `parity-pass-N.json`, `parity-pass-N.md` (a
  `## Triage` block), `parity-triage-pass-N.json`, `parity-pages.json`;
- the summary prints `next fix: [1] …` and `parity pages: N page(s), X fail, Y
  warn` with up to 5 `✗ [slug] note` lines per failing page.

## Triage (`lib/parity-triage.ts`)

Deterministic and ADVISORY — the math gate stays the verdict:

- `rankFindings` — fails first (weight 1000 + |delta|), ties by target then
  property, 1-based `rank`, each with a templated `fix` from `suggestFix`
  (missing selector, off-scale step, or "decrease/increase from X to source").
- `nextFix` — the #1 fix line (a string; `triage.next` is a STRING, not an object).
- `triageWithModel` — POSTs an OpenAI-compatible `/v1/chat/completions` at
  temperature 0 asking for ONE-sentence rationale as JSON; any failure returns
  `undefined` (never throws).
- `buildTriage(findings, model?)` → `{ findings, next?, rationale? }`.

## Editor (`lib/parity-editor.ts`) — the advisory CSS-edit proposer

Proposal 230 §14. The last step of the loop: turn the ranked findings into the
SINGLE next CSS edit. It is ADVISORY — it never applies the edit and never
votes pass/fail; the math gate re-measures after a human applies one.

- `proposeEdits(findings)` → `EditSuggestion[]`:
  `{ rank, finding, selector, property, current?, suggested?, reason, kind:
  'css' | 'markup', advisory: true }`. `suggested` is ALWAYS the source's
  measured value (or the measured value itself for an off-scale warning) — an
  edit never invents a value. Order = `rankFindings` order.
- `formatEdit(edit)` renders the next line:

  ```
  [1] `cover band padding` { padding-top: 32px → 0px } — decrease from 32px to 0px (Δ32px).
  [2] render `.newsletter-band` (marked display) — `.newsletter-band` is absent from the built page.
  ```
- `refineWithModel(edits, model, timeoutMs)` — POSTs
  `/v1/chat/completions` at `temperature: 0`, asks for `{"rationale":"…"}`,
  and returns `undefined` on ANY failure (never throws, same shape as
  `triageWithModel`).
- `buildEditorProposal(findings, model?)` → `{ findings, edits, next?, rationale? }`.
- `forge review --loop` writes `parity-edits-pass-N.json`, appends
  `## Edits (advisory)` to `parity-pass-N.md`, and prints `next edit: …`.
  `--llm` opts into the model rationale for BOTH triage and edits.

## The class-set diff (`lib/class-set-diff.ts`, Proposal 230 §11)

`forge review --class-diff [--source <url>]` diffs the class tokens the SOURCE
design RENDERS against the built page. The source is a client-rendered SPA
(raw SSR ~28 tokens, rendered ~139), so the diff reads `el.classList` from the
RENDERED DOM in Playwright (the same settle recipe); the pure helpers are
browser-free. It names missing chrome/overlay elements a screenshot cannot show.

- `isRealClassToken`, `classTokensFromHtml`, `classTokensFromLists` — template
  artefacts (`${cls}`) filtered.
- `diffClassSets(source, built, { ignore? })` → `{ sourceCount, builtCount, missing,
  extra }`, both most-used-first, exact-name `ignore`.
- `classSetFindings(diff, { limit? })` → ONE `class-set-missing` advisory (`warn`)
  structural finding naming the missing classes (limit 20, `(+N more)`). The
  finding is pushed onto `report.structural`; `class-set-diff.json` is written.
- `measureRenderedClassTokens` / `diffRenderedClassSets` — Playwright; `undefined`
  when a page cannot load.
- `profile.review.classDiffIgnore?: string[]` — exact names ignored on BOTH sides.

### Triaging a class-set diff candidate (the 3 kinds)

Probe the element in the source RENDERED DOM (wait for hydration — the digest and
wire render late) and the built page. A candidate is one of:

1. **rebuilt equivalent** — same text/role, different class: `story-image` ↔
   `.story-card__image`, `newsletter` ↔ `.newsletter-band`, `wire-grid` ↔
   `.feed-list`, `wire-panel-top` ↔ `.wire-panel__top`, `cover-carousel` ↔
   `.cover--carousel`, `digest-head` ↔ `.digest__head`, `fin-note` ↔
   `.mini-fin-note`, `topic` ↔ `.wire-mini-topic`. Record the source names in
   `review.classDiffIgnore`.
2. **badge variant** — the source writes the SAME element with a MODIFIER class:
   `image-label press-label` (ink on lime), `image-label sponsored-label`
   (#ffe38a), `image-label play-label` (flex, 7px gap, 11px filled play svg).
   The built `StoryCard` takes `labelKind?: 'press' | 'sponsored' | 'play'`;
   `StoryGrid` takes `badges` and derives press-release category > sponsored tag
   > `NUGL original` (the home archive passes `badges`; `RecipesBand` passes
   `labelKind="play"`).
3. **a real state class** — `is-collapsed` on the source’s `aside.wire-panel`
   (until the first list render; the 680px CSS shows only the first 2 items
   until `:not(.is-collapsed)`), `mini-wire-refresh` (26px round, 13px refetch
   glyph, `.is-spinning` 0.8s). The built `WirePanel.astro` starts
   `is-collapsed`, adds the refresh button, `paint()` (render + drop the class),
   and a re-fetch click. Transient run-state classes (`is-collapsed`,
   `is-spinning`, `is-current`) belong in `classDiffIgnore`.

Do NOT invent a skeleton for a static rail: the built `ShopRail` is build-time so
the source’s `rail-skeleton*` has no state to show.

## Reading a finding

- `parity.delta`: the source value and the built value with ΔNpx. Check WHICH
  viewport it came from — the contract runs every `parity.viewports` (desktop AND
  mobile); a desktop-only probe hides the design’s responsive rules (the source
  has `@media (max-width: 1150px)` and `@media (max-width: 680px)` blocks for
  bands, page headers, toolbars, pagination).
- Fix the CSS at the SOURCE of the rule: check specificity and order (a later
  `.shop-grid-page .page-header` at 0,2,0 silently beat
  `.site--designed-masthead .page-header` 0,2,0 with a stale 22px value).
- A designed-site rule hangs off `.site--designed-masthead` (or the manifest
  guard `home.layout === 'nugl-wire'` for components) so non-designed scaffolds
  are untouched.
- After fixing, re-run `--loop` / the gate and re-measure the live site — the
  contract is the arbiter, not a screenshot.

## What the NUGL loop taught (in order)

- `parity.off-scale` warns (43/47/58/57px, mobile 37/30, pagination gap 10/18) are
  genuine source values — leave them as advisory, do not suppress.
- Client-rendered bands (`.wire-mini-topic`) need the settle scroll before a
  reading; a bare `waitForTimeout` reads them missing.
- The per-page contract (`.page-header` margin-bottom 28, `.page-toolbar` 16px,
  `.pagination` margin-top 40 / gap 18) found the archive pagination markup:
  `Pagination.astro` renders the design’s variant only when the manifest says
  designed. Same go for the mobile 680 breakpoint and the mobile nav panel
  (`menu-button` + `.primary-nav.is-open` grid panel, position absolute z 31).
- "Images not pulling in" on a feed band is usually a SELECTION problem, not an
  image/CSP problem. The wire is sorted newest-first, so the raw first 12 can be
  one topic (all `ai`, `image_url: null`) — the design interleaves topics first
  (`ln`/`on`/`cn`: round-robin by category, first-per-category radar, drop the
  radar+cover publishers) and only THEN slices 12. Diagnose by reading the feed
  JSON, not the CSS: count categories + `image_url` in the first 12. See
  [`feed-band-composition.md`](feed-band-composition.md).
- A feed's `imageHosts` allowlist is a snapshot of the publishers that were live
  when the profile was written; the upstream rotates them (a NUGL wire can serve
  `international`/`jamaica` items with a `ichef.bbci.co.uk` image none of the
  declared `topics`/`imageHosts` mention). The card falls back to text silently.
  Check the live JSON's hosts/categories before blaming the island.
- Section cards are a DIFFERENT shape from wire cards: the topic line is the
  PUBLISHER (feed `label`, e.g. "I Love Growing Marijuana") not `categories[0]`;
  the date is ABSOLUTE (`Dec 1, 2026`) not relative (`25d ago`); meta is muted
  10px, topic `#4d6b1d` 800; the card has border-TOP + `22px 0 18px` padding
  (is-text `18px 0 16px`), `min-height:153px` (is-text 0); title 18px/1.3 margin
  8 0 6; summary margin 0 0 10 colour `rgb(74,79,69)`; source-link `rgb(85,90,80)`
  11px. Detect the section variant with `root.closest('.section-wire-page')`.
- Filtered lists must stay COMPOSED: filter the WHOLE feed then slice (the
  design's order), never slice-then-hide. Keep `__feedAll` + `__feedRender`.
- A feed that renders 0 cards / no images can be the wrong FEED URL. The design's
  own band reads its API (NUGL: `https://nugl.com/api/v1/wire`, 109 items, 5 balanced
  topics), not a brand subdomain (`nugl.ai/api/news` serves only ai/international/
  jamaica). Check `performance.getEntriesByType('resource')` in the source; the
  route's `topics` allowlist will silently drop the aliases. `/api/v1/wire` has no
  `source_url` — the article link IS `publisher_url`.


