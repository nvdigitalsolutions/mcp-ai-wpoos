# Server builds: what `astro check` cannot see (2026-11-30)

Extracted from the skill body after every ECA activity URL returned 500 on
`eca.directory` while `astro check` stayed green.

## The rule

In `output: 'server'`, **Astro 7 does not run `getStaticPaths` for an on-demand
route.** The page is compiled, checked and deployed, but at request time it
renders with `Astro.props` **empty**. A template written for a static build:

```astro
export async function getStaticPaths() { ... }
const { record } = Astro.props;   // undefined on the server build
const canonical = new URL( record.url, origin );  // TypeError -> 500
```

is correct in a static build and a guaranteed 500 in a managed one. Astro's own
docs describe `getStaticPaths` as a *prerender* mechanism; treating it as a data
loader for an SSR route is the mistake.

**Two shapes fix it — pick one per route:**

| Shape | When |
|---|---|
| `export const prerender = true;` | the data is build-time (a content collection, the ECA catalogue, any `analyze`-style snapshot). The route is emitted as static HTML, so `getStaticPaths` runs and props exist. |
| resolve from `Astro.params` in the body | the data must be fresh per request (a live CMS read). Never destructure props. |

The forge template already uses option 1 for the CMS page route
(`src/pages/[slug].astro`), which is why `/about-us/` worked while
`/activities/<slug>/` did not.

## The seven ECA routes that needed it

`lib/eca-ui.ts`: activity detail (`activities/[...slug]`), `day/<slug>`,
`stage/<slug>`, `category/<slug>`, `type/<slug>`, `timetable/<stage>`, and the
per-activity ICS feed. All were `getStaticPaths` + `Astro.props`.

Regression guard: `tests/eca-scaffold.test.ts` asserts that every emitted
`src/pages` file mentioning `getStaticPaths` also declares
`export const prerender = true`.

## The pages with no `getStaticPaths` slipped through

The guard above only covered dynamic routes. The **hand-designed** pages
(`about-us`, `contact-us`) are plain pages with no `getStaticPaths`, so they
declared nothing and were rendered on demand — and an on-demand route writes
**no file** into `dist/client`.

The consequence is worse than a slow page: the artifact carries no file at that
path, so the URL is not owned by the build. A prerendered HTML file left on the
app's disk by an **earlier** build keeps being served, and the new code looks
like it never shipped. On 2026-11-30 `/about-us/` and `/contact-us/` still served
the old CMS rebuild (`ds-hero-split`, `ds-card`, stock photography) hours after
the designed pages merged and deployed:

```sh
# the deployed artifact had only the server chunk — no HTML anywhere
dist/server/chunks/about-us_D9lvvBY-.mjs
# dist/client/about-us/index.html  ->  absent
```

Every symptom pointed elsewhere first — a response cache (busted: identical
bytes with `?cb=`) and the CMS proxying the path (busted: `cms.eca.directory`
has no `ds-` markup). The rule that explains it is simpler:

> **A route that does not prerender does not own its URL.** If the build cannot
> produce a file, the oldest file at that path wins.

`ecaRouteFiles()` now prerenders **every** `.astro` it emits, through an
idempotent `withPrerender()`. A future route that genuinely needs to be on
demand opts out in that map — never by forgetting to declare it. The rule to
remember when adding a page to *any* preset: **you are not choosing a render
strategy, you are choosing whether the artifact can replace the file that is
already there.**

Prerendering also feeds the sitemap, Pagefind and the page-structure gate, which
only see prerendered documents.

## Why nobody noticed for a week

1. **The publication gate answers 200.** Anonymous requests to a
   `coming_soon` site get the holding page and `noindex` — a 200 with a title,
   so "the page loads". The 500 only appears **signed in** (the manager session
   bypasses the gate) or with the gate off.
2. **`astro check` type-checks, it never renders.** A `ts(6133)` unused-import
   warning was reported while the real failure was a runtime TypeError.
3. **`verify --minimal`'s page-structure audit only sees prerendered documents**
   — it says so: "the on-demand routes are NOT covered by this gate".
4. **`sitemap.xml` shipped the wrong URL shape**, so the crawl surface pointed
   at `/activities/<id>/<slug>/` while the route served `/activities/<slug>/`.
   Those URLs never rendered either.

## Reproducing a render-only failure locally

```sh
cd examples/nvoos-astro-forge
node scripts/forge.mjs sites/eca.json --target ../../tmp/eca-check
cp -r ../../tmp/eca-build2/node_modules ../../tmp/eca-check/node_modules
cd ../../tmp/eca-check
ASTRO_SITE=https://eca.directory WP_SITE_URL=https://cms.eca.directory npm run build
# the gate is `coming_soon` in gate.generated.json — flip it, or every URL is a 200 holding page
node -e "const f='gate.generated.json',d=JSON.parse(require('fs').readFileSync(f));d.mode='off';require('fs').writeFileSync(f,JSON.stringify(d,null,2))"
PORT=4497 node server.js &
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:4497/activities/choir-ks2-squad-monday/
```

`node server.js` logs the stack (`[ERROR] TypeError: ...`) — that is the
artifact to read. A build tree with `dist/client/activities/<slug>/index.html`
is proof the route prerendered.

## The sitemap must advertise the URL the route renders

`templates/blog/src/pages/sitemap.xml.ts` built every extra collection as
`/<base>/<id>/<slug>/`. Collections that declare **`canonicalPath: 'slug'`**
(the ECA directory) are served at `/<base>/<slug>/` — the same rule
`redirects.json.ts` already applied. The map now branches on it:

```ts
const path = group.canonicalPath === 'slug'
  ? `${ group.base }/${ item.data?.slug ?? item.id }/`
  : `${ group.base }/${ item.id }/${ item.data?.slug ?? item.id }/`;
```

When adding a collection, decide its canonical shape ONCE and make the route,
the sitemap, the redirect map and the JSON-LD agree. A second indexable URL
shape is an SEO defect even when it renders.

## Deploy reality check

A merged fix is not a live fix: `push` builds **previews** (`PREVIEW=true` is
forced). Production needs an explicit `workflow_dispatch` with
`preview=false`. After deploying, assert the behaviour that failed — a signed-in
GET of the route — not just the workflow's green tick.
