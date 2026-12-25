# Feed band composition — reading the design's algorithm, not guessing it

When a forged site's feed list is flat where the design shows rows of
feature/stacked cards (or vice versa), the answer is in the **design's own
bundle** — don't re-invent a layout. This is how the SPA wire/feed bands are
actually composed, and the traps around it.

## The two functions (names are minified — find them by their body)

The design ships minified React. Search `main.*.js` for the `kind:"mixed"`
string then walk back to `function ` to find the composer. Two shapes:

**`Sa(items, hasImg, cols)` — the wire band (home `/` and `/news`).**
- Always composes. Walk the items **six at a time**; pick each band's `kind`
  from that window: `img` (every item has a thumb), `text` (none do),
  `mixed` (some).
- `img` / `text` bands: one item per column. `mixed` band: column 0 takes an
  image item, later columns pair two text items into a stacked column when
  the window has ≥2 text items.
- Each band is `.wire-band` with `style="--cols:<n>"`; its columns are
  `.wire-col` (`.is-stack` for a pair).
- `cols` = 3 desktop, 2 ≤900px, 1 ≤680px (`Na()` recomputes on resize).

**`pi(items, leadCount, hasImg, cols)` — a section's feed.**
- The first `leadCount` items form a **lead band** (one item per column, kind
  from the lead subset), then `Sa()` on the rest.
- `leadCount` is the section-feed API's `lead_count` (it varies per section:
  e.g. business 4, wellness 4, grow 2, culture 0, recipes 0) — carry it on the
  profile's `sections[]` and pass it to the island.

## The two bugs this class of work hits

1. **A "features >= 1 && texts >= 4" guard** (an invented shortcut) skips the
   composition when a filter leaves no image items → the filtered list falls
   back to the flat flex list while "All topics" stays composed. The design has
   no such guard: an all-text filtered list is `wire-band-text` bands.
2. **Filtering the sliced cards.** The design filters the **whole** list then
   slices (`k = items.filter(category); N = k.slice(0, 12)`). An island that
   renders the first 12 and then hides among them reads 0 for a topic whose
   items sit past #12. Keep the full list + a re-render hook
   (`__feedAll` / `__feedRender`) and filter from it.

## CSS contract

- `.wire-band { display: grid; grid-template-columns: repeat(var(--cols, 3), minmax(0,1fr)); column-gap: 30px; align-items: stretch }`
  — the design's rule; do **not** also put column-count media queries on
  `.wire-band` (they fight the island's `--cols`).
- A container that holds bands is `display:block` (the design's
  `.wire-grid.wire-bands{display:block}`), not a 3-col grid — otherwise a band
  is squeezed into one grid cell.
- A composed band inside a page whose main is constrained needs the page
  **measure released** (the section page's `.wrap` was 1256 → 398px columns;
  release `.site-main` for the page and re-constrain its `.wrap` to the 1320
  measure → 420px columns, matching the design).

## Verify with numbers

Measure both sides with Playwright, same viewport: band count + kinds
(`wire-band-text` etc.), `getComputedStyle(band).gridTemplateColumns` (the
design's 420px), the card count, and the count line ("6 of 27 headlines").
The section feed's `lead_count` and band kinds matching the design's output is
the proof the algorithm is right, not "looks similar".
