# Incremental builds (Astro 7.2+)

A forged site rebuilds every prerendered page by default. Astro **7.2** added
experimental *incremental static builds*, which reuse a page's previous output
when both its **module dependency graph** and its **`cacheKey`** are unchanged.
The forge exposes it as an opt-in profile field.

Reference: <https://docs.astro.build/en/reference/experimental-flags/incremental-build/>

## Enabling it

```jsonc
// profile
"build": { "incremental": true }
```

The scaffold then emits:

```js
cacheDir: './.astro-cache',
experimental: { incrementalBuild: true },
```

- `cacheDir` must live **outside `node_modules`** or `npm ci` wipes the cache
  on every CI run. `.astro-cache/` is gitignored.
- Keep `build.concurrency` at its default (`1`). Astro **silently disables the
  cache** when it is greater than 1 (it logs one warning).
- Off by default. Turning it on without `cacheKey`s does nothing; turning it on
  with incomplete keys serves stale HTML.

## Cache-key rules

Only paths returned from `getStaticPaths()` with a `cacheKey` participate.
Every other page re-renders.

**A key must cover every DATA input the page renders** — the module graph only
covers code. Include:

| Input | Why |
|---|---|
| the entry's `digest` | its own body/title/meta |
| related entries | a “related” rail reads other records |
| taxonomy facets | labels and counts change independently |
| global collections | a brand/site rail on every page |
| a day bucket | pages that SSR a clock (open-now) |

Use the generated `src/lib/cache-keys.ts`:

```ts
entryKey(entry, ...epochs)        // this entry + rendered extras
hashKey(...parts)                 // anything else
placesEpoch() / storiesEpoch()    // collection-wide identity
facetsEpoch(facets)               // labels + counts
dayBucket()                       // clock-bearing pages
```

A conservative key (a whole-collection epoch) re-renders more pages but cannot
go stale. Start conservative; narrow only with a verification run.

**The Places preset overwrites this helper — it must keep `entryKey`.** The
places route files write their own `src/lib/cache-keys.ts` (with `hashKey`,
`placesEpoch`, `facetsEpoch`, `taxonomyEpoch`, `dayBucket`), but the blog
template's `posts`/`products`/`[slug]` entry routes import `entryKey` from that
same path. If the places variant drops it the build fails with `MISSING_EXPORT
"entryKey" is not exported by "src/lib/cache-keys.ts"` (fixed #9067). Keep
`entryKey` in the generated helper and assert it in the places scaffold test.

### Pagination is the trap

Page 2 of an archive depends on *which* entries land on it, not only their
content. Key the slice, plus the page number and total:

```ts
cacheKey: hashKey( page, totalPages, ...slice.map( ( entry ) => entry.digest ) )
```

### Do not put template literals inside generated route strings

`places-ui.ts` builds route source inside template literals. A `${...}` inside
the generated code is interpolated by the forge unless escaped; a nested
backtick terminates the route string. Prefer concatenation in generated code:
`record.slug + ':' + ( record.modified ?? record.id )`.

## Operation

- **Local / long-lived runner:** the cache survives between builds. The first
  build after enabling is a full build; the next restores.
- **CI:** cache/restore `.astro-cache/`. A missing cache is a slow build, never
  a failure.
- **Reset:** `astro build --force` (also required after middleware edits —
  Astro does not invalidate on middleware changes).
- **Generated manifests:** a scaffold/CI run that rewrites an imported module
  (`nvoos.json`'s `generatedAt`, `*.generated.ts`) invalidates every page. Do
  not put volatile build metadata in imported modules if CI cache hits matter.

## Measured (762-page directory + magazine, 2026-12-12)

| Build | Wall time | Restored |
|---|---|---|
| Cold, empty cache | 4 m 58 s | 0 / 762 |
| Warm, no source or CMS change | **26.7 s** | **754 / 762** |
| Warm, repeat | **25.9 s** | **754 / 762** |

Image transforms fell from 3 m 29 s to 2.6 s. The 8 rebuilds are the routes
with no `cacheKey` (home, collection indexes, 404) — they aggregate everything,
so rebuilding them is correct, and they cost ~1 s combined.

Two behaviours worth knowing:

- **One cache entry per route.** Editing an entry and then *reverting* the edit
  re-renders the affected set both times; the old entry is replaced rather than
  kept. A revert is not a cache hit — budget one rebuild per key change.
- **Dependent aggregates follow the data.** One story edit rebuilt 17 of 762
  routes: the story itself, home, the stories index, three category pages, the
  brand index and the 10 brand pages that surface its stories — and no other
  story page. A key that includes a collection epoch behaves exactly like that:
  conservative and correct.
- **Budget the cache.** `.astro-cache/` was 253 MB / 4,787 files for 762 pages.

## Verifying

1. Delete `.astro-cache/`; build; record wall time and page count.
2. Build again with no source or CMS change; record wall time.
3. Sample-compare cached pages against the cold build (checksums) — they must
   be identical except for inputs the key intentionally covers.
4. Run the site's existing probes; deploy only when they pass.
5. Edit one entry (not code) and confirm only its page + the indexes change.

A cold build still runs the full post-build pipeline (media localisation,
redirects, Pagefind). Those passes have their own caches; do not fold them into
the render cache.
