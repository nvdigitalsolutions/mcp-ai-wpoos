# 205 — NUGL 2027 issue: production plan for an HTML → PDF edition

**Status:** proposal — for decision
**Relates to:** 204 (verified directory strategy), the `nugl.com` Digital Archive
**Deliverable:** a self-contained HTML book that prints to a correct PDF from a browser,
plus a reproducible build for a print-ready variant

---

## 1. What the archive already tells us

The Digital Archive (Issues 1–5, April 2019 → April 2020) is the format authority. Two facts
were confirmed from the live site rather than assumed:

| Fact | Evidence |
|---|---|
| Trim size is **8 × 11 in** | Issue 2's Issuu document is `1906_nugl_issue_2_printready_8x11_sm` |
| Delivery is a **flipbook, not a PDF** | Every issue embeds `issuu.com/nuglmagazine/…`; there is no downloadable file |

So the 2027 edition is not a new format — it is the same 8 × 11 book, produced differently:
**HTML as the source of truth**, PDF as the artifact, Issuu as one of several destinations.

That inversion matters. Once the issue is HTML it can ship as a PDF download on the archive
post, as an Issuu flipbook, as a newsletter attachment, and as web article pages — from one
source, without re-typesetting.

---

## 2. Two outputs, one source

"Do not print from the soft copy" is the single most useful rule in this plan. A digital edition
and a press file have different requirements, and conflating them is how magazines arrive at a
printer with the wrong geometry.

| Output | Page box | Colour | Marks | Use |
|---|---|---|---|---|
| **Soft copy** (default) | 8 × 11 in exactly | sRGB | none | Issuu, web download, email, tablet |
| **Press variant** | 8.25 × 11.25 in (0.125 in bleed) | sRGB, printer converts | crop marks | offset/digital press |

Both come from the same HTML. A CSS class on `<html>` (`data-output="press"`) switches the page
box and shows the crop layer; nothing else changes.

Unless a printer says otherwise, **the soft copy is the deliverable**, and the press variant is
generated only when a print run is confirmed. Bleed and crop marks cannot be produced reliably by
a browser's print dialog — that is a build-script job (§9).

---

## 3. Renderer decision

The research is unusually clear here, and it changed in late 2024:

- **Chrome 131+ (Nov 2024) shipped native `@page` margin boxes**, including
  `counter(page)` / `counter(pages)`. Current Chrome and Edge are well past that. Firefox and
  Safari still ignore margin boxes.
- **Paged.js is a polyfill for what Chrome now does natively.** It remains the right choice if
  on-screen paginated preview is wanted (it renders page sheets in the browser), but it is a
  dependency and a second layout engine to debug. Not needed for this book.
- **Chrome's print dialog and headless `--print-to-pdf` are not identical.** The dialog honours
  the user's paper choice; headless needs `preferCSSPageSize: true` or it silently substitutes
  Letter.

Decision: **no framework.** Plain HTML + one print stylesheet, authored for Chrome/Edge, with a
Puppeteer script for deterministic builds. If the issue is ever edited on Firefox, the pages
still print — only margin-box folios would be lost, and this plan draws folios inside the page
box anyway (§5), so nothing breaks.

---

## 4. Page architecture

One `.page` element per printed page. Not one long document with breaks — a magazine is a
sequence of fixed canvases, and fixed canvases are what make a layout reviewable.

```html
<div class="page" data-page="14">
  <div class="page__bleed"><!-- optional full-bleed art --></div>
  <div class="page__content">
    <header class="run-head">Features</header>
    <h2 class="display">The 2027 Verified Directory</h2>
    <div class="cols cols--3"> … </div>
  </div>
  <footer class="folio"><span>14</span><span>NUGL 2027</span></footer>
</div>
```

```css
@page { size: 8in 11in; margin: 0; }

html { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

.page {
  position: relative;
  width: 8in;
  height: 11in;
  overflow: hidden;          /* crops, never spills — see the QA gate */
  break-after: page;
  page-break-after: always;  /* older engines */
}
.page:last-child { break-after: auto; }

@media screen {
  body { background: #e5e7eb; }
  .page { margin: 0 auto 24px; box-shadow: 0 8px 30px rgba(0,0,0,.18); background: #fff; }
}
```

Three consequences worth stating because each one bites in practice:

1. **`overflow: hidden` is a safety net, not a licence.** A page whose content overflows loses
   the overflow silently. The QA gate in §10 adds a debug outline that shows it.
2. **Never use `loading="lazy"` on images.** Chrome's print path can rasterise a page before a
   lazy image loads, producing a blank frame in the PDF. Every image is eager.
3. **`position: fixed` repeats on every printed page in Chrome.** Useful for a press watermark;
   catastrophic if used casually inside a page.

### Print-dialog settings (put these on the page, not in an email)

| Setting | Value |
|---|---|
| Destination | Save as PDF |
| Paper size | Custom **8 × 11 in** (or exactly 203.2 × 279.4 mm) |
| Margins | **None** |
| Scale | **Default / 100%** — never "Fit to page" |
| Background graphics | **On** |
| Headers and footers | **Off** |

Any deviation from that table produces a plausible-looking PDF with the wrong geometry. A small
"print me" panel on page 1 of the source HTML, hidden in `@media print`, is the cheapest way to
keep it honest.

---

## 5. Layout system

Set the system once, then never measure by eye. The numbers below are for 8 × 11 in.

### 5.1 Margins

| Margin | Saddle-stitch | Perfect-bound |
|---|---|---|
| Top | 12.7 mm (0.5 in) | 12.7 mm |
| Outside | 12.7 mm | 12.7 mm |
| Bottom | 15.9 mm (0.625 in) — the optical floor | 15.9 mm |
| **Inside (spine)** | 12.7 mm | **≥ 15.9 mm**, more past 64 pp |

Publishing guidance is consistent: confirm trim, page count, binding and bleed with the printer
**before** setting margins, because the spine is the one margin that changes with the book's
thickness. A perfect-bound book loses 3–5 mm into the gutter on every spread.

### 5.2 Grid

- **12 columns**, 4 mm gutter. Content width 177.8 mm → 11.15 mm columns.
- Any element spans a whole number of columns: 12 (full), 8, 6 (half), 4 (third), 3 (quarter).
  A layout that needs a 7-column element is a layout that needs rethinking.
- **12 pt baseline (4.233 mm).** Every heading, caption, rule and folio lands on it. This is what
  makes a multi-column page read as designed rather than assembled.
- 3 columns for body features, 2 for interviews, 4 for listings and short items (the directory
  section is 4-column by nature).

### 5.3 Type scale

One scale, four sizes doing most of the work. Magazine practice is fewer sizes, more contrast.

| Role | Size / leading | Notes |
|---|---|---|
| Display (cover, opener) | 64 / 64 pt, −2% tracking | two lines maximum |
| H1 (feature opener) | 40 / 42 pt | |
| H2 (section) | 26 / 30 pt | |
| H3 (subhead) | 14 / 18 pt, small caps optional | |
| Body | **9.5 / 13 pt** | 3-column measure ≈ 62–70 characters |
| Standfirst / dek | 13 / 18 pt | |
| Caption | 7.5 / 9.5 pt | |
| Folio / running head | 8 / 9 pt, 60% tint | |

Body copy at 9.5/13 in a 55–60 mm column gives roughly 9–11 words per line. Wider than that and
the eye loses the return; narrower and the page reads like a leaflet.

### 5.4 Running furniture

- **Folio**: page number outside, magazine name inside, on the baseline nearest the trim.
  Draw it *inside* the 8 × 11 page box so it does not depend on `@page` margin boxes.
- **Running head**: section name, verso only, 60% tint. Not every page — section openers and ads
  are exempt.
- **Section openers**: full-bleed image or colour field, folio suppressed, one line of standfirst.

---

## 6. Asset standards

### 6.1 Image resolution

300 DPI at the **placed** size. Compute from the box, not from the file:

| Placement | Pixels needed |
|---|---|
| Full page, 8 in | 2400 px wide |
| Full bleed, 8.25 in | 2475 px |
| Half page, 4 in | 1200 px |
| One column, 2.2 in | 660 px |
| Thumbnail, 1.5 in | 450 px |

Two rules:

- **Never upscale.** A 1200 px image in a 2400 px box is visibly soft on press and merely
  acceptable on screen; crop it instead.
- **Never stretch.** `object-fit: cover` with an explicit focal point beats a distorted face.

### 6.2 Formats

| Asset | Format | Note |
|---|---|---|
| Photography | JPEG, quality 80–85 | sRGB; strip EXIF |
| Logos, line art | SVG, or PNG with transparency | SVG preferred — Chrome renders it crisply |
| Screenshots / charts | PNG | |
| Fonts | WOFF2, self-hosted, subset | never a CDN: the build must work offline |

### 6.3 Colour

The browser emits **sRGB**. For a soft copy that is exactly right. For press it is a
conversion the printer performs, and it is worth knowing where it will hurt:

- **Saturated neon greens and deep purples** shift most on CMYK conversion. Flag any brand colour
  used as a large field to the printer with a swatch, rather than hoping.
- **Black type is `#000`**, not a four-colour build.
- **Large flat black panels** are the one thing to avoid in the press variant; a photographic
  black converts well, a designed black often does not.

PDF/X, output intent and CMYK profiles are not achievable from a browser. If a printer requires
PDF/X-1a, the accepted path is the soft copy plus their preflight, or a conversion in Acrobat.
Say so up front rather than discovering it at proof stage.

---

## 7. Editorial lineup for 2027

The archive's shape is sound: a cover story, three or four features, departments that mirror the
site's categories, and a close. The 2027 edition keeps that spine and adds the one section no
previous issue could have had — **the directory**, produced from the same data the site renders.

| Section | Pages | Source |
|---|---|---|
| Cover + inside front | 2 | commission |
| Masthead, contents, contributors | 2 | house |
| Letter from the editor | 1 | house |
| **Cover story** (long-form interview) | 6 | commission |
| Business / policy feature | 4 | commission |
| Culture feature | 4 | commission |
| Grow / science feature | 4 | commission |
| Product review round-up | 3 | commission + brands |
| Wellness | 3 | commission |
| **The 2027 Verified Directory** | 12 | **generated from staging** |
| Events calendar | 2 | site events |
| Advertiser index / colophon | 1 | house |
| House + sold advertising | 12 | sales |
| **Total** | **64** | |

Why 64: it is divisible by four (mandatory for saddle stitch), it is the same order of magnitude
as the archive, and it is small enough that a two-person team can finish it.

### 7.1 The directory section is the differentiator

Twelve pages, generated rather than written:

- **4 pages of places** at 24 per page (three columns) — name, area, category, a QR code to the
  live listing, and the badges the site can already compute: `Licence checked <date>` and
  `Details updated <date>`. At 85 places and 24 per page this is four pages, not eight; the
  plan's original eight assumed four columns, which cannot carry a scannable QR (§7.2).
- **2 pages of brands** — the 10 brands with logo, slogan, and the locations that carry them
  (this is the first public use of the brand↔listing links from Proposal 204).
- **2 pages of market data** — counts by city and category, drawn from the same feed, with a
  short commentary. This is editorial no competitor can copy, because it is your own dataset.

QR codes are not decoration. They are the bridge between a printed page and the claimable
listing, and they give the print issue a measurable conversion path that Issuu never had.

**Precondition:** the directory section is only as good as the data. Run the verification
sweep before the issue is laid out — every place in print should have an owner or a checked
licence, or the section becomes the stale-data problem in a more expensive format.

---

## 8. Flatplan and the page budget

A flatplan is a table, not a sketch, and it exists so that the page count is decided before
anyone designs a spread.

```text
01 cover          02 IFC ad         03 contents        04 editor
05-06 feature A   07-08 feature A   09 ad              10 ad
11-14 feature B   15-18 cover story 19-20 cover story  21 ad
22-25 culture     26-27 ad          28-31 grow         32-33 ad
34-36 products    37-39 wellness     40-41 events       42 ad
43-54 DIRECTORY   55-56 directory ad 57-58 index        59-64 ads
```

Rules that the flatplan enforces:

- **Advertising lands on the recto/verso rhythm**, never mid-feature. Two consecutive ad pages
  are normal; three are a reader complaint.
- **No feature starts on a verso** unless it runs to the next spread.
- **Section openers fall on a recto** wherever the budget allows.

---

## 9. Production pipeline

```text
nugl-2027/
├── content.md                 # single source for copy, per section
├── pages/                     # one HTML fragment per page
│   ├── 01-cover.html
│   ├── 02-ifc.html
│   └── …
├── styles/
│   ├── tokens.css             # colour, type scale, grid variables
│   └── print.css              # @page, .page, grid, running furniture
├── assets/
│   ├── fonts/                 # self-hosted woff2
│   ├── img/                   # 300 DPI at placed size
│   └── qr/                    # generated SVG QR codes
├── scripts/
│   ├── assemble.mjs           # pages/*.html → index.html
│   ├── build-pdf.mjs          # Puppeteer → dist/nugl-2027-softcopy.pdf
│   ├── build-press.mjs        # adds bleed box + crop layer → press.pdf
│   └── check.mjs              # the QA gate (§10)
└── dist/
```

`assemble.mjs` keeps editing sane: a 64-page single HTML file is unmaintainable, but 64
fragments assembled into one print-ready file is trivial. No framework, no bundler.

`build-pdf.mjs` is the only place Puppeteer appears:

```js
const browser = await puppeteer.launch();
const page = await browser.newPage();
await page.goto( 'file://' + resolve( 'index.html' ), { waitUntil: 'networkidle0' } );
await page.pdf( {
  path: 'dist/nugl-2027-softcopy.pdf',
  preferCSSPageSize: true,   // without this, Chrome substitutes Letter
  printBackground: true,     // without this, every colour field disappears
  margin: { top: 0, right: 0, bottom: 0, left: 0 },
} );
```

The print-dialog route stays documented as the fallback: the same `index.html` opens in Chrome
and prints correctly with the settings in §4. The script exists for repeatability, not because
the browser is unable to do it.

**Shipped** in the design-stack project at
`projects/nugl-directory/magazine/nugl-2027/`: the scaffold, the data pipeline and a working
sample (cover, feature opener, four generated directory pages). Three findings changed the
design while building it:

1. **Four columns cannot carry a scannable QR.** A listing URL is version 3 at ECC M — 29
   modules. At 12 mm that is 0.41 mm per module, below the ~0.5 mm floor; at 18 mm it is
   0.55 mm. The directory is therefore **three columns, 24 per page**, and 85 places is four
   pages. The layout rule is measured, not chosen.
2. **`margin: 0` on the QR is a silent print defect.** The quiet zone is part of the symbol. The
   generator emits a 2-module margin and the stylesheet draws no border, because a hairline at
   the code edge can defeat detection even when the code itself is perfect.
3. **wp-cli, not REST, is the data source.** `listing-*` is plain post meta and is not
   registered as REST meta, so `wp/v2/listings` returns titles and nothing else. The snapshot is
   exported once per edition with `wp eval-file`, normalised by `scripts/fetch-places.mjs`, and
   committed — which also makes the build reproducible offline.

Also fixed in the scaffold: `.page` is `overflow: hidden`, so the first version of the QA gate
could never detect a spill; it now measures `.page__content` (the live area) as well. That was
the only defect in the gate that was invisible on screen.

The QR gate is a decoder, not a size check. `scripts/check-qr.mjs` screenshots a sample of codes
at 4× CSS pixels (~384 DPI, above the 300 floor) and runs them through `jsqr`, comparing the
decoded payload with the URL the generator encoded. Twenty of twenty sampled codes decoded on the
first run — which is the only way to know that a 0.55 mm module and a 2-module quiet zone are
enough in practice rather than in theory.

---

## 10. QA gate

Run `scripts/check.mjs` before every export. Each check exists because it has already ruined a
magazine somewhere:

| Check | Failure mode it prevents |
|---|---|
| Page count % 4 == 0 | printer rejects a saddle-stitched book |
| Every `.page` measures exactly 8 × 11 in | silent Letter substitution |
| `scrollHeight <= clientHeight` on every `.page` | cropped copy from `overflow: hidden` |
| Every `<img>` has no `loading="lazy"` | blank frames in the PDF |
| Every image ≥ 300 DPI at its declared width | soft, blurry print |
| Every `@font-face` resolves to a local file | missing font substitution on another machine |
| Folios are sequential from 1 | an inserted page that was never renumbered |
| Every QR payload resolves to a 200 | a printed link that goes nowhere |
| A sample of printed codes **decodes** to its intended URL (`npm run check:qr`) | a code that prints beautifully and cannot be scanned |
| No `position: fixed` outside the press watermark | a stray element repeated 64 times |

The overflow check is the one to keep even when everything else feels unnecessary. It is the
only failure in this list that is invisible on screen.

---

## 11. Distribution

One source, four destinations:

1. **PDF download** on the Digital Archive post — the format the archive has never offered.
2. **Issuu** — keeps the existing reading habit and the embed on `nugl.com`.
3. **Newsletter** — a 64-page PDF is a reason to email the list that a blog post is not.
4. **Web articles** — each feature becomes a post, cross-linked to its directory listings.

The soft copy is the canonical artifact; Issuu and the web are views of it.

---

## 12. Effort and open decisions

| Work | Effort |
|---|---|
| Pipeline (assemble, build, check, tokens) | 3–5 dev-days |
| Design system (grid, type, furniture, cover template) | 3–4 dev-days |
| Layout of 64 pages | 8–12 dev-days |
| Directory section generation | 3–4 dev-days (depends on 204 Slice A) |
| Editorial (commissioning, writing, edit, proof) | the real variable |

| # | Decision | Recommendation |
|---|---|---|
| 1 | Page count | **64** — divisible by 4, achievable, matches the archive |
| 2 | Binding | **Saddle stitch** at 64 pp; inside margin 12.7 mm |
| 3 | Directory section | **Yes, 12 pages** — it is the differentiator and it uses data you already own |
| 4 | Cover | One commissioned photograph, two lines of type, no coverlines over the face |
| 5 | Advertising | House ads first; sell only if an advertiser commits before flatplan lock |
| 6 | PDF build | **Puppeteer script**, with the print dialog documented as fallback |
