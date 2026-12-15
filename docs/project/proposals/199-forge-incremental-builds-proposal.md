# 199 — Incremental forge builds

| | |
|---|---|
| **Status** | Accepted — measured on NUGL 2026-12-12 (11.2× warm) |
| **Depends on** | 096 (forge), 098 (build identity), 135 (managed tier) |
| **Affects** | `examples/nvoos-astro-forge` scaffold, templates, Places preset; every forged site's build loop |
| **Related** | Astro 7.2 incremental static builds · `reference/build-load-discipline.md` |

## Context

A forged site rebuilds every prerendered page on every build. The NUGL site is
762 pages (537 stories, 85 places, pagination and taxonomy landings); a full
build takes **9–15 minutes** on this workstation, and most of that time is
re-rendering pages whose data did not change. The CMS, the media pipeline and
the image store all cache already — the *render* step does not.

Astro **7.2** added experimental **incremental static builds**. The forge pins
`astro ^7.4.4`, so the capability is present but **not enabled**: no forged
project sets `experimental.incrementalBuild`, and no generated route returns a
`cacheKey`. Rebuilds are therefore always full.

### What the feature actually does

- A route opts in by returning a **`cacheKey`** for each path from
  `getStaticPaths()`. Only those paths can be skipped.
- Astro reuses a page only when **both** the `cacheKey` and the page's **module
  dependency graph** (layouts, components, imported files) match the previous
  build. Changing any imported module invalidates the pages that use it;
  changing the Astro config or dependencies invalidates everything.
- Content-collection entries carry a **`digest`** that changes when the entry
  changes; it is the natural key for entry pages.
- The cache lives in `cacheDir` (default `node_modules/.astro`). The output
  directory is emptied at the start of every build and skipped pages are
  restored from the cache. `astro build --force` bypasses it.
- **Limitations:** the cache is disabled when `build.concurrency > 1`; changes
  to `src/middleware.ts` do not invalidate cached pages; server-island pages
  need a stable `ASTRO_KEY`.
  <https://docs.astro.build/en/reference/experimental-flags/incremental-build/>
  <https://docs.astro.build/en/reference/configuration-reference/#cachedir>

### Evidence from the field

A 661-page site enabling the flag on Astro 7.2 restored **637 of 661 pages**
after a one-post edit and cut wall time from ~16.5 s to ~10 s (≈39%). The
author's key lesson: `post.digest` alone was **not enough** — the page also
rendered related posts and a sponsor slot, so the key had to include the data
of everything on the page. The same post records that `build.concurrency` had
to return to its default of `1` before the cache would engage.
<https://www.launchfa.st/blog/faster-astro-builds-incremental-static-builds>

This matches the industry pattern. Eleventy's incremental builds track
templates, layouts, includes, data files and collections, and its roadmap still
lists cold-start/CI incremental builds as unfinished work: **dependency
tracking is the hard part**, not skipping the render.
<https://www.11ty.dev/docs/usage/incremental/>

## Decision

Adopt incremental builds as an **opt-in forge capability**, off by default,
with a generated cache-key helper and per-route keys that cover everything the
page renders.

### 1. Profile and generated config

Add `build.incremental?: boolean` to `SiteProfile.build` (default `false`).
When true, the scaffold emits:

```js
cacheDir: './.astro-cache',
experimental: { incrementalBuild: true },
```

- `cacheDir` moves the cache out of `node_modules` so `npm ci` cannot wipe it,
  and adds `.astro-cache/` to the generated `.gitignore`.
- Do **not** set `build.concurrency > 1` on an incremental profile: Astro
  silently disables the whole cache with a warning. The forge's performance
  opt-ins must refuse the combination (or document it loudly).
- Static-only: the feature targets prerendered pages. On-demand routes are
  unaffected.

### 2. Generated cache-key helper

Ship `src/lib/cache-keys.ts` in the template:

| Helper | Use |
|---|---|
| `hashKey(...parts)` | stable short SHA-1 over any inputs |
| `entryKey(entry, ...extra)` | an entry's `digest` plus extra data |
| `placesEpoch()` / `storiesEpoch()` / `brandsEpoch()` | collection-wide identity + modified stamps |
| `taxonomyEpoch()` | category ids, labels, paths, counts |
| `facetsEpoch(facets)` | directory facet labels + counts |
| `dayBucket()` | day granularity for pages with a build-time clock |

The rule: **a key must include every data input the page renders**, not only
its own entry. Related cards, facet counts and taxonomy labels are data, not
code, so the module graph cannot see them.

### 3. Per-route keys

| Route | Key |
|---|---|
| `/<slug>/` (story/page) | entry digest + places, brands and taxonomy epochs (the article renders related cards and category labels) |
| `/places/<slug>/` | own `modified` + related places + taxonomy epoch + day bucket (SSR Open-now badge) |
| `/places/page/<n>/` | page number + total + facet epoch + the slice's `slug:modified` |
| `/stories/page/<n>/` | page number + total + the slice's story digests |
| `/category/<path>/` | category id/name/count + taxonomy epoch + every listed story digest |
| `/what-to-do/<slug>/`, `/where-to-go/<slug>/` | landing slug/label/count + facet epoch + matching records' `slug:modified` |
| `/brands/<slug>/` | brand digest + places, stories and taxonomy epochs (the page lists both halves) |
| `/`, `/stories/`, `/places/`, `/brands/`, landings indexes | no `getStaticPaths` — always rendered, always fresh |

Deliberately conservative: a place change invalidates every story page (which
renders related places) even when the story did not. With 537 stories that is
still cheaper than a wrong page, and the common case — one story edited, no
place or taxonomy changes — invalidates only that story plus the indexes.

### 4. Cache persistence and operation

- **Local / long-lived runner:** `.astro-cache/` survives between builds; the
  second build onward restores.
- **CI:** cache/restore `.astro-cache/` between runs. If it is missing, Astro
  re-renders everything — a cache miss, never a failure.
- **Reset:** `astro build --force`; run it after editing middleware (Astro does
  not invalidate on middleware changes).
- **Generated manifests:** a scaffold/CI run that rewrites an imported module
  (`nvoos.json`'s `generatedAt`, `*.generated.ts`) invalidates every page,
  because it is part of the module graph. Keep volatile build metadata out of
  imported modules, or accept a full build on those runs.
- **Post-build pipeline unchanged:** media localisation, fallback repair,
  redirects and Pagefind run over the complete restored `dist/`. They already
  cache their own work.

### 5. Correctness guards

| Risk | Guard |
|---|---|
| Related/global data missing from a key | epoch helpers; review every new `getStaticPaths` route against the page's data reads |
| Build-time clock in HTML (Open-now) | `dayBucket()` on affected routes; the client refreshes the badge anyway |
| Middleware edits not invalidating | document `--force`; add it to the forge's middleware-change checklist |
| Generated manifest churn | keep `generatedAt` out of imported modules; measure the miss |
| Experimental feature regressions | opt-in per profile; pin the Astro minor; `--force` and flag-off are instant rollbacks |
| Cache poisoning from a failed build | Astro writes its manifest at the end of a successful build; delete `.astro-cache/` if a build dies mid-write |

### 6. Acceptance criteria

1. Cold build (empty cache) produces the same 762 pages and passes the existing
   probes (home 013, stories breadcrumb, Atlas interaction).
2. Warm build (no source/data changes) restores the majority of pages and is
   **materially faster**; the log/API reports how many pages were restored.
3. A single story edit invalidates that story and the indexes, and no other
   story page (verified by mtime/checksum sampling).
4. Cached HTML is byte-identical to a cold build for unaffected pages, except
   for inputs the key intentionally covers (day bucket).
5. `--force` always yields a full build.
6. A missing `.astro-cache/` never fails the build.

## Measurement plan (NUGL)

1. Delete `.astro-cache/`; build with the flag on; record wall time.
2. Build again with no source or CMS changes; record wall time and restored
   count.
3. Compare a sample of story/place pages against the cold build.
4. Run the existing probes against the warm build; deploy only if they pass.

### Results — measured 2026-12-12, NUGL (762 pages)

Two source-environment faults dominated the build before the flag could be
measured, and fixing them was a prerequisite for any honest number:

| Fault | Before | After |
| --- | --- | --- |
| WP request latency (1,688 includes/request) | 20–60 s | 0.27 s |
| Attachment lookups | 1 request per image | 1 request per 100 images |

- The CMS plugin was bind-mounted from the whole worktree (566,374 files,
  including `node_modules` and `examples`), so every `require` paid ~35 ms of
  mount latency. The plugin now runs from a Docker volume holding the runtime
  tree only (40,492 files), refreshed by `scripts/sync-plugin.sh`. Measured
  bootstrap: 53–60 s → 0.27 s for the same 1,688 files.
- Featured and inline attachment ids were resolved one `wp/v2/media/<id>`
  request at a time. They are now `wp/v2/media?include=…` batches of up to 100
  (bisected on failure, never fatal). Two images cost one request instead of
  two; 519 cost six.

With a healthy source the flag measured:

| Build | Wall time | Restored | Rebuilt |
| --- | --- | --- | --- |
| Cold (empty `.astro-cache/`) | 4 m 58 s | 0 | 762 |
| Warm (no source/CMS change) | **26.65 s** | **754 / 762** | 7 static aggregates + 404 |
| Warm, steady state (repeat) | **25.91 s** | **754 / 762** | 7 static aggregates + 404 |

- **11.2×** faster on the warm path. Image transforms fell from 3 m 29 s to
  2.58 s (`reused cache entry`).
- The 8 rebuilt routes are exactly those without a `cacheKey` — `/`, `/places/`,
  `/stories/`, `/brands/`, `/events/`, `/coming-soon/`, `/maintenance/` and the
  404 — all aggregating pages that must rebuild. Combined cost ≈ 1 s.
- **Invariant 3 verified by experiment.** Bumping one story's `post_modified`
  restored 738 and rebuilt 17 routes: that story, `/`, `/stories/`, three
  `/category/…` pages, the brand index plus the 10 brand pages that surface its
  stories, and the static aggregates. **No other story page rebuilt.** Reverting
  the timestamp rebuilt the same 17; the next no-change build converged back to
  754 restored.
- Output verified complete: 762 HTML files, home 104 kB, places catalogue
  289 kB, `sitemap.xml` 626 URLs + `sitemap-places.xml` 38 URLs.
- Probes on the warm output: proposal 013 home bands **PASS**, stories breadcrumb
  **PASS**, visible bottom-border count 8 (unchanged).
- `.astro-cache/` is **253 MB / 4,787 files** — the cache-size cost to budget
  for in CI (§5).
- Remaining gap to acceptance criterion 4 (byte-identical HTML vs a cold build)
  is not yet asserted mechanically; the checks above cover structure, probes and
  route-level valid html.

## Rollback

Set `build.incremental` to `false` (or remove the config lines) and run
`astro build --force` once. No data migration, no schema change, no deploy
change: the output tree is the same shape either way.
