<!-- Split out of ../SKILL.md on 2026-11-17. Content unchanged; moved here
     so the main skill stays under Zed's ~100 KB load limit. -->

## Proposal 139 — media localization (2026-11-09)

Full notes: `docs/project/proposals/139-forge-media-localization-proposal.md`.

A forged site must never hotlink the CMS. Astro's `<Image>` localizes what it
can see; everything else did not — body-content `<img>`, chrome logos/favicon,
collage photos, and any host outside `image.domains`. A domain move
(`jayainc.com` → `cms.jayainc.com`) therefore broke images.

Three layers, one contract:

- **Authorize** — `image.domains` = CMS host ∪ `profile.media.hosts` ∪
  `NVOOS_FORGE_MEDIA_HOSTS`; `SmartImage` reads the same rule from
  `src/lib/media.ts` instead of a single-host comparison.
- **Repair** — a `/wp-content/` or `/wp-includes/` path whose host is neither
  the CMS nor an allowlisted media host is re-pointed at the CMS origin
  (path + query preserved). Do NOT put the old domain in `media.hosts`: the
  repair is what makes a stale DB work; allowlisting the dead host makes the
  build fetch from the wrong place.
- **Mirror** — `scripts/localize-media.mjs` runs after `astro build` (before
  pagefind). Strategy follows the tier: `nvoos.json runtime: 'static'` →
  **mirror** every remaining candidate into `dist/media/<hash>-<slug>.<ext>`;
  `runtime: 'managed'` (bridge/BFF present) → **proxy** uploads to the
  runtime's same-origin `/media/<rest>` route (a rewrite, no download).
  **External stylesheets are mirrored with their fonts in BOTH modes**
  (theme icon sheets, plus the Google Fonts sheet when
  `NVOOS_FORGE_LOCALIZE_FONTS` is on — the `/media` proxy only matches uploads,
  so leaving the font chain remote kept a render-blocking cross-origin hop in
  a supposedly self-contained artifact). Icon glyphs therefore stop depending
  on the CMS host — and stop tripping a future enforced CSP. A face lists
  several encodings of the SAME font: one missing derivative must prune only
  that `src`, never the whole `@font-face` (a dead `.ttf` dropped et-line and
  its icons on virtuallyjamaica, 2026-11-15). **Linked documents** (an allowlist:
  pdf/doc/xls/ppt/odt/csv/txt/rtf/epub/ics/zip) are mirrored too, with their
  own cap and `#page=` fragments preserved; executables are never candidates.
  Non-image stored facts (the catalogue CTA, `chrome.iconCss`, the JSON-LD
  logo) are repaired at RENDER time via `repairMediaUrl` instead. Override:
  `NVOOS_FORGE_MEDIA_MODE=local|proxy|off`. Fail-soft (report in
  `.forge-cache/media-localize.json`, build never fails), idempotent, honours
  `WP_FETCH_PROXY`, caps per file (25 MB) and per build (500 MB).

- **Optimize** — Proposal 140 adds WebP re-encode (q82), intrinsic
  `width`/`height` fill, self-hosted webfonts with `font-display: swap`,
  dead `preconnect` stripping, and a `media budget` verify gate. Env vars,
  modes and gotchas:
  [`performance-budget.md`](performance-budget.md).

- **Font survival + deployed identity (2026-11-15)** — a mirrored sheet can
  keep its selectors, classes and markup while losing its `@font-face`, which
  is invisible to every design gate. Three defences: `.forge-cache/media-localize.json`
  records `droppedFontFamilies` with `used`; `verify` has a browser-free
  `font coverage` gate in `--minimal` and a browser `font render` gate (both
  `--strict-fonts` blocking); `Base.astro` marks a genuinely unusable marker
  `forge-icon-missing` and `global.css` draws a neutral bullet. A CMS-less
  site should also freeze its media: `forge media-snapshot <profile> --from
  <built-project>` writes `sites/<name>.media/` (URL-keyed manifest; CSS entries
  store the SOURCE sheet, so a second pass does not chase its own `/media/…`
  rewrites). `media.snapshot: true` makes it authoritative; the scaffold
  refuses a flag with no directory.

- **Stale releases** — a green build proves the artifact, not the live site.
  Set `FORGE_BUILD_ID` at build time (CI: `${GITHUB_SHA}-${GITHUB_RUN_ID}`);
  `Base.astro` stamps `<meta name="forge-build">`, `mirror-push` records it in
  `deploy.json`, and `forge deployed <profile> --target <dir> [--strict]`
  compares the live marker (with retries for Velocity's async deploy). The
  monorepo smoke runs it post-push; the generated pipeline emits
  `scripts/verify-deployed.mjs` as a non-blocking step.

Config: `profile.media { hosts, localize, mode, snapshot, maxFileMb }` → `nvoos.json` +
`.env.example`; env wins. `media.mode` (`local|proxy|off`) is how a managed
site — whose default is the bridge’s same-origin `/media` proxy — opts into a
fully self-contained artifact: `"media": { "localize": true, "mode": "local" }`.

**Never rewrite** `<a href>`, `<meta>` (`og:image` must stay absolute) or
JSON-LD — a relative path there is invalid, and the catalogue PDF must keep
working. Gotchas: emit `url(/media/…)` **unquoted** (a nested quote breaks a
`style="…"` attribute); attribute regexes need `(?:^|\s)` / `(?<![\w-])` so
`src` does not match inside `data-src`; SSR output lives in `dist/client`;
and a flaky `EPERM`/`ENOTEMPTY` scaffold timeout under 61 parallel workers is
the Windows staging race — re-run with `--maxWorkers=4` before debugging code.
- **In-process fixture server + `spawnSync` deadlocks:** an integration test
  that serves HTTP from the test process and runs the CLI synchronously
  hangs until the request timeout — the parent's event loop is blocked,
  so it can never answer the child. Spawn asynchronously; await the exit.

## 2026-12-11 — cap truncation, Photon, and dead-image fallbacks

- **The build-wide cap truncates silently.** `localized … (500.0 MB)` is the
  tell: the default `maxTotalMb` stopped the pass, the build stayed green, and
  hundreds of `<img>` tags kept the CMS origin. Set
  `profile.media.maxTotalMb` above the measured `dist/media` size (a 500-post
  magazine with linked PDFs reached ~920 MB). Verify by counting
  `<img … CMS>` in `dist/**/*.html`; do not stop at "`dist/media` is
  non-empty". Distinguish the allowed absolute references (`og:image`,
  `twitter:image`, JSON-LD) from hotlinked `<img>`/`<source>` tags.
- **WordPress.com Photon URLs bypass the `/wp-content/` repair.**
  `https://i0.wp.com/<source-host>/wp-content/uploads/…` does not start with
  `/wp-content/`, so the stale-host rule misses it. Astro `<Image>` calls
  `inferRemoteSize` on the dead Photon host and the BUILD fails with
  `FailedToFetchRemoteImageDimensions`; the localizer sees HTTP 400 and
  substitutes `media/unavailable.svg` even though the CMS has the file. Do
  NOT add `i0–i3.wp.com` to `media.hosts`: that list also feeds
  `image.domains`, so it authorizes the dead host for `<Image>`. The template
  now repairs Photon uploads to the CMS uploads path in both
  `scripts/media-localize-lib.mjs` and `src/lib/media.ts`. If content still
  breaks the build, normalize the CMS first:
  `wp search-replace <photon-prefix> <cms-origin> --all-tables --precise`.
- **A failed download stays remote by contract.** Documents must keep their
  `href`, so a blanket rewrite is wrong. For permanently dead third-party
  images, run a post-localizer pass that rewrites ONLY `src` / `srcset` to
  `/media/unavailable.svg`; never touch `href`, `<meta>` or JSON-LD. Wire the
  order as: repair URLs → localize → placeholder failures → postbuild →
  pagefind.
- **Map tiles are not media.** OpenStreetMap tiles are fetched at runtime and
  OSM's tile policy prohibits bulk downloading/prefetching. Leave them remote,
  keep attribution, and do not allowlist `tile.openstreetmap.org`.
- **Social images stay absolute by design.** `og:image` / `twitter:image`
  point at the CMS origin; set `WP_SITE_URL` (or the profile URL) to the
  production CMS before the deploy build so cards resolve publicly.

Verification recipe:

1. Count hotlinked CMS images in the artifact: every `<img>`/`<source>`
   naming the CMS origin must be 0 after the pass.
2. Parse every `/media/` reference from `dist/**/*.html` and assert the file
   exists. Match only at a URL boundary — a naive `/media/` search catches
   `https://host/news/media/…` and `https://shop/media/catalog/…`.
3. Audit remote `<img>` hosts; only map tiles and deliberate embeds remain.

## 2026-12-12 — `astro build` alone does not localize the social head

The pass rewrites `<img>`, but `og:image`, `twitter:image` and JSON-LD `image`
are plain strings in the head, and only this pass rewrites them. Two ways a site
ships a CMS-origin share image without anyone noticing:

1. **The build skipped the pass.** A fast build wrapper that runs
   `astro build` only (skipping `localize-media`, `postbuild`, Pagefind) leaves
   every social URL pointing at the staging host. Check the *deployed* artifact,
   not `dist` from a render-only build: `<meta property="og:image">` must name
   the public origin.
2. **`ASTRO_SITE` was unset.** The rewrite needs an origin to build an absolute
   URL; without it the social image is deliberately left untouched. A missing
   `ASTRO_SITE` therefore looks like "the pass has nothing to do".

Verification one-liner (repeat for JSON-LD `image`):

```bash
grep -o '<meta property="og:image" content="[^"]*"' dist/**/*.html \
  | grep -v 'https://<public-origin>/' | head
```

A social image is never re-encoded; it is mirrored as-is, so a `.jpg` in
`og:image` is expected even when body images became WebP.
