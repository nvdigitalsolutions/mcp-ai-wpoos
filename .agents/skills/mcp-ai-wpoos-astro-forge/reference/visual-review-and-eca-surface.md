# Visual review and the ECA surface

## Visual review — read the pixels first, then the model

Finding rendering defects is a two-pass job, in this order. Skipping the first
pass is how a "fix" lands on a bug that does not exist.

1. **Read the screenshot yourself, at full resolution.** Take an element-scoped
   shot at `deviceScaleFactor: 1` and inspect it directly. A downscaled
   full-page image (0.55×, for a model) loses faint `--forge-line` card borders,
   clipped glyphs and 1px offsets — the ECA mobile shot made correctly-styled
   cards look unstyled. Re-shoot the band at 1:1 before changing CSS.
2. **Then ask the local model, advisory only.** `qwen2.5vl:7b` via Ollama's
   native `POST /api/chat` with `images: [base64]` (not the OpenAI `/v1`
   shape), a JPEG shot at `deviceScaleFactor: 0.6`, `num_predict: 420` — about
   45 s on the laptop once the GPU is free (a game will make it look "hung").
   It is useful for triage and useless as a verdict: on the ECA home fold it
   reported misaligned buttons that were aligned and never mentioned the
   clipped addresses in the next band. Never gate on it.
3. **Measure, don't eyeball.** Pull computed boxes and rendered line length with
   `page.evaluate()` (canvas `measureText` for characters per line); do not infer
   spacing or measure from a screenshot.

### The five defects this caught on eca.directory

- **A long unbreakable token clips at the card edge.** `celeste.ranasinghe@…lk`
  was cut in half by the panel border. Fix: `min-width: 0` on the grid item
  (grid items refuse to shrink below min-content by default) plus
  `overflow-wrap: anywhere` on the token.
- **`auto-fill` keeps empty tracks when the item count shrinks.** Merging two
  "Sport enquiries" people left 3 cards in a 4-track grid: they stayed ~260px,
  and every address then broke mid-word. Use `auto-fit` whenever the number of
  items can change; `auto-fill` only when a stable column count is the design.
- **`display: grid` on a card redistributes free space BETWEEN its auto rows.**
  A stretched card pushed the title, role and address apart. Fix:
  `align-content: start`.
- **An `auto-fit` minimum must budget the scrollbar.** At a 390px viewport the
  client is 375px, leaving 343px inside the shell: `minmax(6.5rem, 1fr)` needs
  3 × 104 + 2 × 16 = 344px and missed three-up by one pixel. 6rem (320px) fits.
- **Body copy at `--forge-measure` ran ~110 characters per line.** Add a prose
  wrapper with `max-width: 68ch`; the target band is 45–75ch.

### Pre-ship checklist for a designed band

- line length 45–75ch (measure it)
- every card grid has a long-token path (email, URL, handle)
- grids whose item count can change use `auto-fit`, not `auto-fill`
- card internals are `align-content: start`
- `auto-fit` minimums verified at a 375px client (not 390)
- mobile figure rows stay one row (or wrap deliberately)
- any 1px border that "disappeared" is re-checked at `deviceScaleFactor: 1`

## The ECA surface (`lib/eca-ui.ts`)

- **Every page that uses `eca-` classes imports `styles/eca.css` itself.** Only
  `Catalogue.astro` carries it transitively. The activity detail page once
  shipped without it: breadcrumbs rendered as a numbered list, the facts column
  lost its grid and the booking CTA lost its pill. `tests/eca-scaffold.test.ts`
  now fails any emitted page that uses an `eca-` class without the import.
- **`/day/` and `/stage/` always exist; `/type/` and `/category/` only exist on a
  build with the protected meta.** Those facets are empty without credentials,
  so `getStaticPaths` emits no pages and a hard link from a static page would
  404. Guard the link on `facets.type.length > 0`, or point it at `/activities/`.
- **The three designed pages are gated on `pages.exclude`.** `about-us` and
  `contact-us` must both be excluded, or `[slug].astro` owns the path and the
  designed route is dropped (the scaffold warns).
- **Copy that states a count reads it at build time** (`await catalogue()` in the
  page's frontmatter), never at scaffold time — a hardcoded 105 is wrong the
  next time a club is added.
- **A designed front page opts out of band parity.** Replacing the measured bands
  with the forge's own composition makes `band flow`, `bands`, `text parity`,
  `box geometry` and `page bands` compare against a page that no longer exists,
  and `verify --minimal` blocks the deploy. Set `design.bandParity: false`; the
  gates then record **skip** ("hand-designed front page") instead of passing
  vacuously.
- **Photos the school owns are COMMITTED, not hotlinked.** `profile.assets`
  (`{ from, to }`, `from` repo-relative) is copied into the built project's
  `public/` at scaffold time; `eca.photos` then points at `/media/<site>/…`.
  Prefer this over `media.hosts`: a committed file keeps the build offline and
  the deploy independent of the school's CMS/CDN. Optimise first (a 1600px WebP
  at q82 is ~70-90 KB).
- **Images: dimensions and priority are the contract.** Every `<img>` carries
  `width`/`height` (the generator knows the real pixel size) so the box is
  reserved; the hero is the LCP element, so it is eager with
  `fetchpriority="high"` and an `aspect-ratio` cap, while below-the-fold photos
  are `loading="lazy" decoding="async"`. A `public/` file has no srcset, so keep
  the delivered width sane rather than shipping a 1920px original.
- **The publication gate masks every URL, and it is not a 404.** While the CMS
  reports `coming_soon`, every path answers **200** with `<title>Coming soon</title>`
  and `x-nvoos-gate: coming-soon` — including real routes. Review the built site
  through `/manage` (the profile's `gatePublish.session.bypass` sets the
  `nvoos_forge_session` cookie); the gate only disappears on the next BUILD
  after the CMS flips, because it is baked, not live.
- **A sticky header is data, not CSS work.** `profile.stickyHeader.sticky: true`
  bakes `behaviors.headerSticky`, which adds `.site-header--sticky`
  (`position: sticky; top: 0; z-index: 20`). Check the z-index ladder before
  raising it: the mobile menu paints at 60 and the overlays at 200.
