# Proposal 120 — chrome + banded scales (2026-11-06)

Vision-verified jayainc iteration (fidelity 60 → 85, parity 84%,
spacing overlap 40% → 71%) taught three rebuild gaps, all fixed in
`lib/design.ts` + the template:

- **Site chrome (`analyzeChrome`, 120 §2):** header/footer come from theme
  templates that never reach the REST content — the rebuilt site had NO
  chrome. `analyzeChrome` extracts chrome FACTS (topbar lines, logo,
  tagline, nav, tel: call, footer blocks, copyright) from the raw rendered
  homepage; `Base.astro` rebuilds them with its own components
  (`chrome.generated.ts` bakes at scaffold; absent chrome keeps the
  default header). **Site-node ranking** (`findSiteNode`): prefer the
  site-pattern id/class (`site-header|masthead|master-header` /
  `site-footer|sitefooter|colophon`), else the LAST match — a post's
  `<footer class="entry-meta">` precedes the real `<footer id="sitefooter">`
  on jayainc and must not win; same for stray `<header class="entry-header">`.
  **Header hint must exclude topbar-ish nodes** (`!/top-header|topbar|top-bar/i`)
  — `#top-header` matched the loose header regex and emptied logo/tagline/nav.
  **Footer columns live in a widget ASIDE** (`<aside class="subfooter">`)
  beside the footer element — merge both scopes for the blocks
  (position-scoped between headings, `startIndex`-ordered); the copyright
  stays strict to the footer element. Section anchors (`attribs.id` on the
  Elementor section → `ForgeSection.anchor`) re-apply as `id="…"` on each
  `ds-section-wrap` so the chrome nav resolves.
- **Banded type scale (120 §3):** dense builder harvests (jayainc: 52
  sizes) break the bottom/top 10-step trim — it kept
  `[8,9.6,10,11,64,72,80,82,96,128]` and ranked **body = 64px, small = 8px**.
  `trimScaleLadder` keeps a representative PER BAND (small ≤12, body 13-20,
  card 24-34, section 36-60, hero 60-100 + the largest display value), and
  `designToTokens` reads the same bands (body = FIRST in band — the source's
  actual body; headings = band centers; small = center of [8,12] → 10px,
  never the micro 8px). Rebuilt jayainc: body 13px, cards 29px, titles
  44-48px, hero 66-80px vs source ground truth 13/28/43/72. `body` now
  wires `font-size: var(--forge-scale-body)` — the token existed but
  nothing applied it (browsers default 16px).
- **Banded spacing (120 §4):** same disease — a 46-value margin/padding
  harvest baked `space-4: 104px`. `trimSpaceLadder` + band-mapped
  `space-1..5` (xs 2-6, sm 8-12, md 14-20, lg 24-40, xl 48-96 centers,
  hairline + largest kept) bake a real rhythm (jayainc: 4/10/17/30/70).
- **Full-bleed + layering + accent (120 §5, vision round 2):** the band
  backgrounds were trapped inside `--forge-measure` — the four band wraps
  (`hero/dark/alt/light`) escape the measure with a full-bleed centering
  (SUPERSEDED — see 122: the `calc(50% - 50vw)` form sat 7px left because
  100vw includes the scrollbar; the shipped form is `width: 100vw;
  margin-left: 50%; transform: translateX(-50%)` with motion on
  independent `translate`/`scale` properties), the inner
  `.ds-section` re-measures, `body` gets `overflow-x: clip` for the
  scrollbar sliver, bands are contiguous (the `.design-sections` grid gap
  is gone — seams the source doesn't have), each `.ds-section` carries its
  own vertical rhythm, and the hero gains `min-height: clamp(22rem, 75vh,
  48rem)` + flex centering (source: 724px). **Hero layering:** a
  `background-color` alongside a photo is the source's UNDERLAY (invisible
  beneath an opaque JPG) — `analyzeSections` drops it and `wrapStyle` never
  paints it over the photo; the `::before` overlay fallback softens to
  `rgba(0,0,0,0.3)` (a 0.9 navy default over-darkened the rebuild — hero
  pixels were rgb(33,47,82) vs the source's rgb(102,97,99); after the fix
  rgb(97,90,89)). **Accent recovery:** when the var role is an untouched
  builder default primary (#6ec1e4/#61ce70/#4054b2), `dominantCtaColor`
  scans button-ish selectors (`button|.btn|cta|aux-call|aux-ac|pricing`)
  for the most frequent saturated background — jayainc's real accent is
  #1bb0ce (headings/links/icons), not the stock Elementor blue.
  **Call-button colors:** `analyzeChrome` resolves the tel: link's classes
  through the CSS (flat bg + raw gradient — the gradient is the effective
  fill, it round-trips verbatim — + anchored `color:` declarations) into
  `call.bg`/`call.ink`; `Base.astro` inlines them (jayainc's CALL US = the
  exact yellow gradient + white ink). The ink regex must be
  `/(?:^|;)\s*color\s*:/` (unanchored it matches `background-color`) and
  `normalizeColor` needs the common CSS named colors (white/black/gold…).
- **Vision methodology:** full-page captures downscale to ~500px wide —
  text is illegible and the model hallucinates content complaints. Capture
  the TOP VIEWPORT at native resolution (1440×900) instead: header + hero
  carry the highest signal and the model's findings become accurate
  ("maintains the layout and content order…"). The model's 1-100 score
  plateaus around 85 for structurally-rebuilt sites regardless of the
  remaining deltas — treat it as advisory and verify claims with sharp
  pixel sampling + computed styles (the model asserted the rebuilt hero
  was LIGHTER when pixels proved it DARKER).
