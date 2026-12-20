# Hand-deploy loop + verification discipline (2026-11-29)

Extracted from the Virtually Sri Lanka repair session. Read this before touching a
live forged site. Complements [`shared-mirror-deploy.md`](shared-mirror-deploy.md)
(the mirror/branch contract) — this file is the *operator loop* and the ways a
verification pass lies to you.

## 1. The loop (works; reuse verbatim)

```bash
cd examples/nvoos-astro-forge

# 1. Scaffold into a FRESH target — never rebuild in an existing tree.
node scripts/forge.mjs sites/<name>.json --target ../../tmp/<fresh> \
  --content sites/<name>.content

# 2. Emit the deploy pipeline + mirror scripts.
node scripts/forge.mjs deploy-config sites/<name>.json --target ../../tmp/<fresh> \
  --to velocity --mirror-repo nvdigitalsolutions/nvoos-forge-sites \
  --site-branch site/<name> --runtime managed --site-url https://<domain>

# 3. Deps. `npm install` is ~30-40s; copying node_modules from the previous
#    target is faster and safe when package-lock is unchanged.
cp -r ../../tmp/<previous>/node_modules ../../tmp/<fresh>/node_modules

# 4. Build with a NEW build id — this is the only way to prove what is live.
cd ../../tmp/<fresh>
ASTRO_SITE=https://<domain> FORGE_BUILD_ID=handdeploy-<UTCstamp> npm run build
node scripts/sync-deploy-tree.mjs      # assembles .deploy/
node scripts/verify-deploy-tree.mjs    # MUST print "booted (HTTP 200)" AND pass the BFF checks

# 5. Mirror-push with a token that never appears in argv.
node ../../tmp/<name>-push.mjs .       # wrapper: execFileSync('gh',['auth','token'])
```

**Rules**

- **Fresh target every build.** `npm run build` in an existing tree ships stale
  generated content (`src/lib/*.generated.ts` is written by `forge.mjs`, not by
  astro).
- `sync-deploy-tree` / `verify-deploy-tree` live in the *generated* project, not
  the forge package. **"booted (HTTP 200)" is NOT the whole pass:** the
  verifier then probes the BFF — a missing `/media/` proxy prints `the BFF is
  incomplete: media proxy: 404 HTML` and exits 1, which fails the site and
  leaves its mirror branch un-pushed (live keeps the old build). See
  `shared-mirror-deploy.md` for the runner-offline + failed-site-not-republished
  notes.
- The push wrapper reads `gh auth token` via `execFileSync` and passes it in
  `env`, never argv. Recreate it if `tmp/` is cleaned.
- Velocity's webhook lag is **45–90 s**. Do not conclude a deploy failed before
  polling for the new build id (§2).

## 2. Verification discipline — measure only what has settled

The single most expensive mistake of the session: measuring a freshly deployed
page before the **external stylesheet** had applied, concluding
`justify-content` was broken, and starting a fix for a non-bug.

Two independent loads must finish before any measurement means anything:

1. the **HTML** carries the build id (proves the deploy landed);
2. the **external CSS bundle** has applied (it carries the global rules; the
   per-band `<style>` block is inline and lands with the HTML, so half the page
   looks correct while the rest is default-styled).

```js
// Poll for the build id, then let the stylesheet settle.
for (let i = 0; i < 30; i++) {
  if ((document.documentElement.innerHTML.match(/handdeploy-[\wZ:.-]+/) || [])[0] === EXPECTED) break;
  await new Promise((r) => setTimeout(r, 1000));
}
await new Promise((r) => setTimeout(r, 1000));
```

Symptom of measuring too early: `justify-content` reads `flow-start`, custom
props read empty, and `background-size` reads `auto` **while the inline band CSS
is clearly present**. If a global-CSS property looks unset but the inline one is
set, suspect load order before suspecting a bug.

Cache-bust the URL (`?v=<buildid>`) on every navigation.

**`document.scrollWidth` is not a scroll test.** A wide element inside an
`overflow-x: auto` region still reports a page `scrollWidth` bigger than the
viewport, so the number looks like a layout bug when there is none. Ask the
question the user asks:

```js
window.scrollTo( 500, 0 );
const pageMoves = window.scrollX > 0;    // must be FALSE
box.scrollLeft = 200;
const regionMoves = box.scrollLeft > 0;  // must be TRUE
```

On eca.directory's calendar a `<section>` with `overflow-x: auto` did **not**
contain its table, so the document reported 681px on a 390px viewport. The fix
was an explicit wrapper (`role="region" tabindex="0"`, which also makes it
keyboard-scrollable per WCAG 2.1.1). But run the scroll test FIRST: the first
probe said "overflowing" while the page could not actually be scrolled, and the
`scrollWidth` figure was the only thing wrong.

## 3. Diagnosing a rule that "should" apply

Order of elimination — this sequence found the real causes twice:

1. **Is the declaration in the built CSS?** Grep `dist/client/_astro/*.css`
   *and* the inline `<style>` in `dist/client/index.html` — band rules are
   inline, not in the bundle.
2. **Grep with quotes off.** The minifier emits `[style*=background-image]`,
   not `[style*="background-image"]` — a quoted grep returns 0 and looks like a
   missing rule.
3. **Walk the cascade.** `el.matches(selector)` confirms the selector; a
   competing declaration is usually an **inline** style from the renderer
   (`wrapStyle`) or a higher-specificity per-element rule.
4. **Only then** change code. Twice the "bug" was (a) minifier quoting, (b) CSS
   not yet loaded.

Known specificity facts:

- Per-element measured rules are `[data-section-id="x"] .post-body .elementor-element-<id>`
  → **(0,3,0)**. A lane rule needs `> .elementor-column:nth-child(n) :is(p,…)`
  → (0,6,1) to win **without `!important`**.
- The renderer's inline `justify-content:flex-start` (the `centered` opt-out)
  beats any stylesheet rule — a vertical-centring change must be inline or come
  after it.

## 4. Contrast: never drop a colour without the element's own surface

Tempting fix: "measured `#7a7a7a` is 4.10:1, so drop it and inherit the ink".
**This regressed 4.10:1 → 1.75:1** on a feature-card band, because the inherited
ink was chosen for the *band* surface while the element renders on a darker card.

- `bandSurface()` is not the surface an arbitrary `p` renders on.
- A safe substitute needs the element's measured background — i.e. a
  measure-then-fix pass (Proposal 172 §4), not a scaffold-time guess.
- The eyebrow is the exception: when it sits on a **panel**, the panel declares
  the ink its fill needs, so `panel.ink` is a correct fallback (1.07:1 → 21:1).

## 5. Shell and PR gotchas (each cost a retry)

- **`$` in `node -e`**: `"$value"` becomes an empty string. Read the JSON in a
  small `.mjs` file, or build the key as `String.fromCharCode(36) + 'value'`.
  Never interpolate a dollar amount or a token id in a double-quoted shell arg.
- **Backticks in `gh pr create --body "…"`**: the shell runs them as command
  substitution and prints `accent: command not found`; the PR still opens with a
  mangled body. **Always** `--body-file tmp/pr-body.md`, then
  `gh pr edit <n> --body-file …` if it went wrong.
- **`$?` after a pipe** reports the last stage (`tail`), not the command.
  Redirect to a file or echo immediately.
- **`/tmp` is `F:\tmp`** for Node on this box — use repo-relative `tmp/`.
- **Shared worktree is dirty.** Never `git add -A`; stage explicit paths.
- **A backtick inside a comment inside a generator's template literal closes it.**
  `lib/eca-ui.ts` emits whole `.astro` files from a template literal, so a comment
  containing a backtick (for example `` ?view=week `` between backticks) ends the
  literal mid-sentence and the compiler reports "Unexpected token" tens of lines
  later. The same applies to an interpolation opener. Keep generated-source
  comments free of backticks, or escape them.
- **`NVOOS_TARGET_SITE=''` breaks the media proxy.** Emptying it to stop the
  publication gate from polling also stops `/media/…` resolving, so the header
  logo renders as a broken image and looks like a real regression. Keep the CMS
  origin set and force the gate off in `gate.generated.json` instead
  (`mode: "off"`, `managed.enabled: false`) when reproducing locally.
- **Splicing a big generated block:** `edit_file` on a 100-line template literal
  is fragile — one unmatched indentation and the batch aborts. Splice by marker
  in a tiny script instead:

  ```js
  const a = src.indexOf('function calendarPage(): string {');
  const b = src.indexOf('function timetablePage(): string {');
  src = src.slice(0, a) + fn + src.slice(b);
  ```

## 6. PR flow when the repo merges fast

This repo's PRs are sometimes merged within minutes, so a follow-up commit pushed
to an already-merged branch lands on a re-created branch with no PR.

1. `git fetch origin alpha-working`
2. If the previous PR is `MERGED`, branch fresh and cherry-pick only the new
   commit: `git switch -c fix/<next> origin/alpha-working` → `git cherry-pick <sha>`.
3. Open the new PR against `alpha-working`.

Check `gh pr view <n> --json state` before assuming a branch is still the PR's
head.

## 7. The gates, and where each runs (Proposal 172)

The three gates answer different questions and belong in different places —
putting a browser gate in the blocking deploy path is how a legitimate release
gets stalled by a missing Chromium build.

| Command | Needs | Runs |
|---|---|---|
| `forge verify --minimal` | nothing | **CI, blocking** (already). Since 2026-11-30 it includes `page structure` (§10) — advisory by default, blocking per site via `verify.gates` or `--strict-a11y`. |
| `forge compose` | nothing | **CI, non-blocking** (`forge-sites.yml`, warns + summary; promote by dropping the `\|\| echo` once every profile reports 0 errors) |
| `forge compose --rendered` | Playwright + a built tree | **pre-push**, and again **post-deploy with `--url`** |
| `forge content-review` | Playwright (extraction) | **pre-push**, manually; `--llm` where a local model is running |

Why `compose` starts non-blocking: a profile that predates the contract (a dead
`wp-content` asset, a token document with no `accent` role) would otherwise fail
**another** site's deploy the first time the step ran. One green cycle, then
promote it.

Why `--rendered` is not in CI: it needs a browser and a settled stylesheet. Its
highest-value use is the **post-deploy** pass against the real URL, which is the
only way to catch the failure it was built for — a stylesheet that never applied:

```bash
node scripts/forge.mjs compose sites/<name>.json --target ../../tmp/<fresh> \
  --rendered --url https://<domain>
```

## 8. Deliberately not automated

- **`designAudit: strict` as the default.** The token audit checks TOKEN pairs, not
the measured colours a band renders. On virtuallysrilanka it passed while 18
rendered elements failed AA — a "strict" default would advertise a guarantee the
gate cannot keep. Revisit only when the build can measure per-element surfaces
(browser at build time), or when `--rendered` is the gate that owns AA.
- **Off-grid measured spacing.** `a5d0ddc`'s 150px margins stay; 150 is what the
source measured and two pixels of grid purity is not worth deviating from parity.
The rhythm check is advisory precisely so this stays a judgement call.

## 9. Site assets — the source's own photography is local, never hotlinked

CMS media and *source-site* photography are two different problems with two
different answers. [`media-localization.md`](media-localization.md) covers the
CMS. This is the other one: the school's own photos, a logo, a PDF — files that
live on `www.school.example/…`, not in the CMS.

**They are downloaded once, committed, and copied by the scaffold.**

```jsonc
// sites/<name>.json
"assets": [ { "from": "sites/<name>.assets/hero.webp", "to": "media/<name>/hero.webp" } ]
```

```
from  — a repo-relative path (what you see in the editor), or a path relative
        to the forge package. Both are tried, package first. MUST exist.
to    — relative path inside public/. Copied verbatim; Astro serves it as-is.
```

Why both: `sites/<name>.json` is REPOSITORY data, so the natural thing to write
is `examples/nvoos-astro-forge/sites/<name>.assets/hero.webp`. The older
convention (`sites/<name>.assets/hero.webp`, relative to the package) still
works. #8513 shipped the repo-relative form against a package-relative resolver,
producing a doubled path
(`…/examples/nvoos-astro-forge/examples/nvoos-astro-forge/sites/…`) that passed
locally and failed only in CI — the reason the missing-file error now prints
every path it looked for.

Why committed rather than fetched at build time:

- **The deploy stops depending on a third party.** A school redesigns its site and
  the forge build keeps working; a build-time fetch is a silent breakage
  scheduled by someone else.
- **The gate can be honest.** `verify` compares the *build*; a remote fetch makes
  what was measured depend on the network.
- **Licensing is explicit.** The photo the operator chose is the photo that
  ships; nothing new is pulled in by a rebuild.

The scaffold **fails loudly** on all three mistakes (each used to surface as a
raw `ENOENT` naming a temp path):

| Mistake | Message |
|---|---|
| missing file | `profile.assets[0]: "sites/x.assets/hero.webp" does not exist (resolved to …)` |
| URL in `from` | `… is a URL. Download the file, commit it … a forged site never hotlinks its source's host.` |
| `to` escapes | `… must stay inside public/ (relative, no ..).` |

Practical notes:

- `*.webp` is excluded by some machines' `.git/info/exclude` (not the repo), so
  `git add -f` the asset or the build will "mysteriously" lose its photos.
- **A static copy of a profile goes stale.** A hand-maintained
  `tmp/<name>-static.json` that predates the `assets`/`photos` fields produces a
  build with *no images and no error* — the scaffold loop simply has nothing to
  iterate. Regenerate the copy from `sites/<name>.json`; do not edit it.
- Alt text is authored with the asset, not per page: a photo used twice gets the
  same description twice. Write it for the *subject*, not for the layout slot.
- **Pick one creative family and keep the figures the same shape.** ECA's three
  photos (home hero, About, Contact) are one set: purple ground, the school's
  own uniform, the same art direction. The About and Contact page figures are
  both 1600×900; a 3:2 image dropped beside a 16:9 one reads as two different
  sites even when the palette matches. Crop at conversion time
  (`sharp(...).resize({ width: 1600, height: 900, fit: 'cover' })`), and keep the
  `<img width height>` attributes in step with the file or the band reserves the
  wrong box before the image decodes.
- **Contact had no photography at all** while About did, which was the tell that
  the photo slots were per-page rather than a page-set. `eca.photos` now carries
  `hero` / `about` / `contact`; each slot is optional, so a school with no
  contact image still scaffolds.

## 10. The page-structure gate (landmarks, heading order, image alt)

`forge verify` runs a structural pass over **every** HTML file the build emitted
— not the front page, not a hand-written list of seven.

Advisory by default (`⚠`), blocking under `--strict-a11y`. Report at
`<target>/verify-artifacts/a11y-pages.json`. It is browser-free, so it also runs
in `--minimal` (the blocking CI step).

Errors (a real break for assistive tech):

- not exactly one `<main>` landmark;
- a heading order that skips a level (`h2 → h4`);
- an `<img>` with **no `alt` attribute at all**;
- `<html>` with no `lang`;
- more than one `<nav>` without an accessible name.

Warnings: no working skip link (a `#main` link whose target id does not exist
does not count), zero or multiple `<h1>`, a single unnamed `<nav>`.

**A bare `alt` is NOT a missing alt.** `<img alt>` and `<img alt="">` are the
same thing in HTML5 — the empty string, the correct marking for a decorative
image. Astro's `<Image>` serialises `alt: ''` as a bare attribute (it spreads
`alt` through `<img {...attributes}>`), so a rule that demands `alt=` flags every
decorative image the forge emits. That false positive was found and removed on
2026-11-30; do not reintroduce it.

**Why advisory first.** The fleet predates the contract. A new blocking gate
would fail another site's deploy the first time it ran, which is how a
legitimate release gets stalled. One green cycle per site, then `--strict-a11y`.

**Promoting per site.** `page structure` is the one deterministic name in
`FORGE_ADDRESSABLE_GATES`, and its floor is `advisory` — a profile can only ever
strengthen it, never hide it:

```jsonc
// sites/<name>.json
"verify": { "gates": { "page structure": "gate" } }
```

Precedence is flag → profile → advisory, so `--strict-a11y` still overrides for a
one-off run. eca.directory opted in on 2026-11-30; verified by injecting a
heading skip and an undescribed image into a copy of its build — `verify` exited
1 with no CLI flag, driven only by the profile.

**Coverage is not the same as count.** `output: 'server'` builds emit
`dist/server`, and the scaffold's route walk (`prerenderStaticRoutes()` in
`scaffold.ts` — Astro 7 stopped prerendering `getStaticPaths` pages in server
mode) flags every emitted route static **except** the explicit opt-outs: the
PDP, the claims/account surfaces, and the managed `/api`, `/account` and
`/preview` routes. Since that walk replaced the old hard-coded list, a managed
build's auditable HTML is essentially the whole site — a managed build can now
match its static build page-for-page (verified 2026-12-13).

Before the walk, eca.directory's managed build prerendered only 5 shells, and
its on-demand routes were never on disk. The gate documented that honestly:

```
⚠ Server-rendered build: only PRERENDERED documents were audited. …
✓ page structure — 5 page(s) (prerendered only)
```

If you see that line on a site that should be fully static, the walk did not
run — treat it as a regression, not a normal managed-tier result. Full coverage
still comes from auditing a **static** build of the same profile when the site's
opt-outs genuinely make up most of the pages.

**What it found on day one.** Run over eca.directory's 139-page *static* build it
reported 0 errors and 2 warnings — and the warnings are the two deliberately
minimal holding pages (`/coming-soon/`, `/maintenance/`), which carry no skip
link because they are one band and no nav. That is an accurate description of
those documents, not a defect.

**Auditing an SSR build.** The gate only sees what is on disk, and a managed
build keeps almost nothing there. For an on-demand site run the same audit
against the RENDERED pages — browser-free, because `auditPageHtml` is pure:

```js
import { auditA11yPages } from './lib/a11y-audit.ts';
const pages = [];
for ( const url of [ '/', '/about-us/', '/contact-us/', '/calendar/' ] ) {
	const response = await fetch( base + url );
	pages.push( { path: new URL( url, base ).pathname, html: await response.text() } );
}
const report = auditA11yPages( pages );
```

That is how ECA's calendar was checked: five URL variants (two with invalid
filters, to prove the fallback) returned 0 errors and 0 warnings. The recipe is
now a flag, so the gate covers a managed build:

```bash
# Explicit routes
node scripts/forge.mjs verify sites/eca.json --target ../../tmp/eca-shot --minimal \
  --a11y-url https://eca.directory/about-us/ https://eca.directory/contact-us/

# Or crawl the sitemap, capped
node scripts/forge.mjs verify sites/eca.json --target ../../tmp/eca-shot --minimal \
  --a11y-sitemap https://eca.directory/sitemap.xml --a11y-url-limit 50
```

Rules it follows — the pa11y-ci / WCAG-EM sampling convention:

- **A cap.** `--a11y-url-limit` (default 50). A sweep must not hammer a live site.
- **Skip unsafe paths.** A crawled sitemap refuses query-string URLs (`?page=2`,
  any facet — an unbounded surface) and authenticated or destructive paths
  (`/logout`, `/wp-admin`, `/checkout`, `/cart`, `/my-account`, `/preview`,
  `/search`). An explicit `--a11y-url` bypasses that list: operator intent wins.
- **A sitemap INDEX is not recursed.** Its `<loc>` entries end in `.xml` and are
  skipped — pass each child sitemap. That keeps the run bounded and the URL list
  reproducible.
- **Rendered wins on a path collision**, because it is what a visitor receives.
- **SSRF-guarded.** Loopback and private hosts are refused unless
  `--a11y-allow-private` (a local reproduction). `--a11y-timeout` and
  `--a11y-concurrency` (default 4) bound each request and the parallelism.
- **A fetch failure is a warning, never a defect.** A 502 is an operational
  problem; treating it as a broken page is how people learn to switch a gate off.
  Only `text/html` responses are audited.

Proven end to end: a served page with an injected heading skip and an undescribed
image → `verify` exited **1** with `2 defect(s)`, and the only a11y flag was
`--a11y-url`. The blocking came from the profile's
`verify.gates["page structure"] = "gate"`.

## 11. Scoping dead CMS routes out of a forged site

A school's CMS carries pages that are not its content: Elementor demo pages,
plugin promo screens, WooCommerce defaults. Left in, they ship as lorem ipsum or
as an **empty shell** (title and chrome, no body) — a 200 that says nothing,
which is worse for a reader and for search than a 301.

They are excluded in **two** places, plus a redirect. Both lists are needed:

| Where | What it does |
|---|---|
| `collections[pages].exclude: ["slug"]` | the loader never fetches the CMS page |
| `inventory.excluded: ["/slug/"]` | the ECA preset never claims a designed route for it |
| `redirects: [{ from: "/slug/", to: "/target/" }]` | the old URL still lands somewhere real (301) |

Dropping only the first leaves the preset free to invent a designed page at the
same path; dropping only the second leaves the CMS page rendering. eca.directory
scoped `select-list` (Elementor demo: lorem ipsum, placeholder image, a dead `#`
link) → `/activities/`, and `wpwbot-mobile-app` (empty shell) → `/` on
2026-11-30. Neither had an inbound link, so nothing 404s.

Before excluding, grep the built HTML for inbound links:

```bash
cd dist && grep -rl "select-list" --include=*.html .
```

A hit on a page other than the target itself means you need to fix the link (or
the redirect target) first. And leave anything ambiguous alone: the commerce
routes (`/shop/`, `/cart/`, `/checkout/`, `/my-account/`) and the legacy day
pages are a **product** decision, not a cleanup — excluding them changes the
URL inventory and the site's SEO surface.

### The map has to be SERVED, not just written

A redirect written into `redirects.json` is a promise the URL still lands
somewhere real. On a **static** host, `postbuild.mjs` projects the map onto
`dist/_redirects` and the host honours it. On the **managed** tier it was
written and never read: Velocity runs Node, not a static host, so the map was
decorative and eca.directory's 105 legacy `/eca/<slug>/` URLs all answered 404
(2026-11-30).

The front controller now has a redirect stage (`forge-gate/redirects.mjs`), and
the order inside `server.js` is **gate → redirects → statics → Astro**:

- the gate stays FIRST, so a gated site cannot leak where its pages moved;
- the map is consulted BEFORE statics, so a retired URL never hits a 404 path;
- **a live file wins** — a mis-authored row can never shadow a real page;
- both `/x/` and `/x` match (one WordPress URL, two inbound spellings);
- `410` carries no `Location`; anything else without a target is skipped;
- a missing or malformed map is a console warning, never a boot failure.

So if you scope a route out, give it a row, and it will 301 on both tiers.

## 12. Density is a measurable defect, not a taste

The ECA term calendar listed every activity in every cell of a month grid:
**645 links across 147 cells**, 13 in the busiest, **8,975 px** on a desktop and
**17,611 px** on a phone. Nothing was *wrong* — and no gate could see it, because
every gate asks "is this fact present?", never "how much is a reader expected to
get through?".

Measure it before redesigning, and again after:

```js
{
  links: document.querySelectorAll('a').length,
  tableLinks: document.querySelectorAll('table a').length,
  maxPerCell: Math.max(...[...document.querySelectorAll('td')].map(td => td.querySelectorAll('a').length)),
  height: document.documentElement.scrollHeight,
}
```

Before → after: 8,975 → **2,436 px** desktop, 17,611 → **2,872 px** mobile,
645 → **0** links in the grid.

**The pattern that generalises**

- **A recurring schedule is not an events calendar.** Listing every occurrence
  repeats the same 105 titles in every week of the term. Aggregate on the
  dimension that is stable (weekday × time band) and put a *count* on the dates.
- **Split overview from reading.** One view answers "how busy is this day, and
  where do the closures fall"; another answers "what is on". A single grid asked
  to do both is what produced the wall.
- **Put view and filter state in the URL** (`?view=week&stage=…&type=…`). It is
  shareable, back-button-correct, needs no JavaScript, and behaves identically on
  a static build and an SSR one. Fall back on an unknown value rather than
  rendering an empty page.
- **Collapse the long tail.** ECA's 57 day-less activities were a second wall
  under the first; `<details>` keeps them one click away instead of 57 rows down.
- **Never drop a record because a fact is missing.** Requiring a band id rendered
  the week table **empty** while the lede claimed 105 activities. Give the unknown
  a row ("Time not published") and a collapsible list ("Day not published"). An
  honest gap beats a silent one — and `105 activities` next to an empty table is
  exactly the kind of contradiction a reader reports as "the site is broken".
