# Gotchas — the full list (each cost a fix)

Split out of `SKILL.md` (2026-11-11) to keep that file under Zed's ~100 KB
skill-load limit. Every entry here is a real defect that shipped once; the
short digest of the highest-traffic ones stays in `SKILL.md`.

- **A design BFF image-transform path (`/api/v1/shop/cutout`) is a 404 on the forged site — declare `media.endpoints` (2026-12-26).**
  The NUGL rail API hands the 48 `flat_photo` products to the design's own
  cut-out BFF: `front` arrives as `/api/v1/shop/cutout?src=<encoded shopify photo>`.
  On the managed runtime that path fell through the `/api/*` commerce proxy to
  the CMS and answered WP `rest_no_route` 404 — EVERY `/shop/` grid card was a
  broken image. Three facts worth keeping: (a) the design's `/shop/` GRID does
  NOT use the cut-out — it shows the plain `cdn.shopify.com` photo; only the
  hanger RAIL and the quick view use the cut-out. `unwrapCutoutUrl()`
  (`lib/wp-loader.ts`) sets `images[0]` to the plain `src`, `front` keeps the
  cut-out. (b) `media.endpoints[]` (Proposal 229 §8.45) emits a generated
  route (`src/pages/<path>.ts`) that forwards the allowlisted `src` to the
  declared upstream, requires `image/*`, caches in-process (7 d) and FALLS BACK
  to the original photo when the transform fails — never 404. (c) Non-managed
  profiles fail closed (no process to answer it). Probe before assuming: the
  live `/api/...` proxy forwarding to WP REST turns every unknown path into a
  404 JSON `rest_no_route`, so a same-origin BFF path is invisible until you
  curl it.

- **A component-scoped `.source-link svg` with no width/height stretches to the column width — a 420px black block in every card (2026-12-26).**
  The home band lives under `.live-section`, which has `.live-section
  .source-link svg { width: 13px; height: 13px; … }`. The SECTION page is
  `.section-wire-page` — a different wrapper, so the svg had NO size rule and
  became a 420px filled block that pushed every `/section/<slug>/` card to
  ~650px tall. Also: `.section-wire-page .feed-card__media { display: none }`
  hid the has-img card's 16:9 thumb (the design shows it, 420×236, bg
  `#f0f2ec`), and the section band KIND was the home wire's six-item mixed
  window — the design's section feed CHUNKS by `cols` (lead first, then the
  rest): wellness `text[3] img[1] text[2]`, business `text[3] text[1] img[2]`,
  grow `text[2] text[3] text[1]`, recipes `img[3] img[3]`
  (`composeSectionBands` in `lib/feed-band-model.ts` + the inline mirror in
  `FeedIsland.astro`). The home wire band keeps `Sa()` (mixed) — check WHICH
  composer a page uses before touching the other.

- **The newsletter band is `section.newsletter.wrap` on the source — a BOXED panel, not a band (2026-12-26).**
  Measured on nugl.com: 1320 measure, 60px auto margins, 44px inner padding,
  grid `619.141px 562.859px` at a 50px gap (the 1.1fr/1fr split of the 1232
  content box). Ours was full-bleed 1440 with no inline padding in a section
  page (the `.section-wire-page > .newsletter-band { padding-inline: 0 }`
  override). Base `.newsletter-band` now carries `max-width:
  var(--forge-measure)` + `margin-inline: auto`, and the section override no
  longer covers the band. The digest's links rendered as `#` because the wire
  feed's article URL rides on **`publisher_url`** (the design's wire shape has
  no `source_url`/`url`) — the digest script now falls back to it.

- **A `var(--forge-*)` alias is dropped from `tokens.dtcg.json` unless resolved (2026-12-26).**
  `DEFAULT_TOKENS` defaults `cta` to `var(--forge-accent)` and `cta-ink` to
  `var(--forge-accent-ink)` — so any site that does not state a distinct CTA
  colour used to lose `cta`/`cta-ink` from the DTCG semantic layer and trip the
  composition `tokens.missing-optional-roles [cta, cta-ink, ...]` warning.
  `renderTokensDtcg` (`lib/scaffold.ts`) now resolves a one-hop `var(--forge-*)`
  alias against the merged token map (bounded, cycle-safe) before the hex test;
  `rgb()`/gradients still stay CSS-only. `accent-hover` is now derived in
  `designToTokens` (`lib/design.ts`) as the accent darkened 8% L
  (`#c2ff36` → `#b6ff0d`) when the source states none — Proposal 172 §8. A
  profile `tokens` override still wins over both.

- **`assets.dead-cms-path` is scoped to ASSET contexts — an `<a href>` link is not a dead CMS path (2026-12-26).**
  NUGL's production `forge compose` flagged 3 `assets.dead-cms-path` errors that were
  NOT dead assets: two were `<a href="https://greenbroz.com/wp-content/uploads/2018/08/215-DT-Machine-Shot2.jpg">`
  (figures in a post linking their image to a third-party host), one was
  `<a href="https://nugl.com/wp-content/uploads/2022/03/Kush-Castle-Cannamation.mp4">`
  (a stale old-domain link). In every case the `<img src>` was correctly localised
  to `/media/…`; the raw `wp-content` URL lived only in the anchor `href` — an
  OUTBOUND LINK the author wrote, which the localizer never rewrites
  (`collectAssetUrls` does not collect `<a href>`). The old check scanned the whole
  HTML text, so it caught anchors and reported a false "dead CMS asset".
  `checkAssetIntegrity` in `lib/composition.ts` now scans only the asset contexts the
  localizer mirrors: `img/source/video/link[rel~=icon]` attribute values
  (`src`, `srcset`, `data-src`, `data-srcset`, `poster`, `href`), `meta` social-image
  `content` (`og:image`, `twitter:image`), CSS `url()`, and JSON-LD asset URLs. A
  `<link rel=icon>` href still counts (it IS an asset); any other `<link>` and
  every `<a>` are skipped. Root-relative `/wp-content/…` in those contexts is still
  flagged. Tests in `tests/composition.test.ts` pin both. The CMS itself answering
  `200 text/html` for a missing upload is NOT this check — the generated `/media/…`
  proxy serves a 1×1 placeholder SVG for that (`renderMediaProxyTs`).

- **The editor step is advisory — it never applies an edit (Proposal 230 §14).**
  `lib/parity-editor.ts` `proposeEdits` derives `selector/property/current/suggested`
  from the finding and `suggested` is only ever the measured SOURCE value (or the
  measured value for an off-scale warn) — it never invents a value. `refineWithModel`
  is the optional local-model rationale (`temperature: 0`, JSON only, `undefined`
  on any failure). The rule stays: the math gate (`checkParity` + SSIM) is the
  verdict; the editor only names the next edit. Wired in `runParityLoopCommand`
  `onTriage` → `parity-edits-pass-N.json` + an `## Edits (advisory)` block +
  `next edit: …` in the summary. `--llm` covers triage AND edits (one flag).

- **Directory/content-layer hardening (2026-12-11)** — numeric WP category IDs,
  root `/<slug>/` collisions, relation meta, place featured/timezone/rating,
  `dist`-cleared media, chrome/fonts/breadcrumbs, dialog centering:
  [`directory-content-hardening.md`](directory-content-hardening.md).

- **Media localization hardening (2026-12-11)** — silent 500 MB cap, Photon
  `iN.wp.com` uploads bypassing the repair, `media.hosts` authorizing
  `<Image>`, dead-image placeholders, OSM tiles, absolute social images:
  [`media-localization.md`](media-localization.md).

- **Editorial sync/import (2026-12-11)** — staging-backup gap, live REST WAF,
  resumable slug-idempotent import, `term_exists`, `wp media import` fallback:
  [`editorial-sync-and-import.md`](editorial-sync-and-import.md).


- **Astro 7 spread params are flat slash-joined strings, NOT arrays** —
  `getStaticPaths` for `src/pages/posts/[...parts].astro` must return
  `params: { parts: '1/slug' }`. The route generator uses the params value as
  the path segment directly and the validator requires `typeof value === 'string'`
  (verified against astro 7.4.4 dist sources: `routing/generator.js`,
  `routing/internal/validation.js`, `render/params-and-props.js`). An array
  fails the build with `GetStaticPathsInvalidRouteParam`.
- **FORGE marker rewriting must be line-anchored** — naive
  `indexOf('// FORGE:site')` matches prose that mentions the marker inside a
  header comment and mangles `content.config.ts`. Match
  `line.trim() === '// FORGE:site'` only.
- **Template-copy filters must exclude by directory basename** — a
  `/(node_modules|dist|\.astro)$/` path regex also matches every `*.astro`
  page file (the `\.astro$` branch) and silently drops all pages. Filter on
  `path.basename(src)` ∈ {node_modules, dist, .astro}.
- **Emitting a regex literal through a JS template literal needs the
  backslash doubled** — `\\/+$/` in the scaffold source (an identity escape
  otherwise emits `//`, turning the generated line into a comment and
  breaking the parse).
- **Truncation math:** `truncated = page === maxPages && page < totalPages` —
  a catalog that ends exactly at the cap is complete, not truncated.
- **`sanitize-html` `allowedIframeHostnames` strips the disallowed `src` but
  keeps the inert `<iframe>` tag** — assert on `src` absence, not tag absence.
- **Node ≥ 22.6 native type stripping runs the CLI with zero build step** —
  `scripts/forge.mjs` imports the `.ts` libs directly. Requirements: explicit
  `.ts` extension specifiers in relative imports, erasable-only TS (no enums/
  namespaces), `allowImportingTsExtensions: true` + `noEmit` in the tsconfig.
  The generated template inherits `allowImportingTsExtensions` from
  `astro/tsconfigs/strict` — vendored `.ts`-extension imports typecheck as-is.
  The same rule covers `tests/**/*.ts` (the tsconfig `include` lists it):
  vitest resolves an extensionless specifier, `tsc` does not.
- **`astro check` on a generated project needs `@types/sanitize-html` and
  `@types/node` in the template devDeps** — the vendored `sanitize.ts` and
  `wp-client.ts` typecheck under the language server.
- **A new `lib/*.ts` module that a VENDORED module imports must join
  `FORGE_LIB_FILES`** (`lib/scaffold.ts`). The scaffold does not copy `lib/`
  wholesale — step 2 of `scaffoldProject` vendors a fixed list into
  `src/forge/`. #7574 added `import type { ForgeVerify } from
  './gate-policy.ts'` to `types.ts` and left the module out, so EVERY generated
  project failed `astro check` with `ts(2307): Cannot find module
  './gate-policy.ts'` while `npm run typecheck` and the unit suite stayed green
  (the module does exist in the repo — just not in the customer repo). **No
  fast gate can see this class of break**: `vitest run --exclude forge-e2e` is
  the documented quick gate and it passes. Touching a vendored import means run
  the e2e, or reproduce cheaply — `forge scaffold <site> --target <dir>` →
  `npm install` → `npm run check` (~3 min; that also runs the
  generated-artifact drift check).
- **`vitest run -t` is unreliable in `forge-e2e.test.ts`** — the fixture server
  and the derived profiles are built by earlier tests in the same run, so any
  name filter (test OR describe) skips their creator and every selected test
  fails with `expected undefined to be defined`. Run the whole file.
- **EVERY scaffold replaces the target wholesale, `--overwrite` or not** — the
  project is built in a `<target>.forge-tmp-*` sibling and swapped in
  (`swapStagedProject`), so the new tree is the TEMPLATE only: `node_modules/`,
  `dist/`, `.astro/` and **`verify-artifacts/` all disappear**. Budget
  `npm install` after every re-scaffold, and re-record the pixel seam with
  `verify --pixel-record-source` — otherwise the parity gate reports "no
  baseline or source screenshots" and the scorecard shows `–` for a site that
  was passing. The swap is atomic: it fails before destroying anything when
  something holds the target open (dev server, watcher, editor), and leaves the
  old tree intact. An empty target is safe; a non-empty non-forge dir is
  refused without `overwrite: true`.
- **Woo sets `price` to the sale price while on sale** — sale state is
  `salePrice !== regularPrice`, never `salePrice !== price` (the first cut
  rendered no strike-throughs at all). wc/v3 needs consumer keys (401
  without); wp/v2 product CPTs stay public but have no commerce fields —
  both shapes share one loader via `kind: 'product'`.
- **`_embed` does not guarantee media** — resolve `featured_media` IDs via
  `wp/v2/media/{id}?_fields=source_url` with bounded concurrency (5); an
  image miss is never a build failure.
- **Template pages binding collections must be scaffold-pruned** when the
  profile omits the collection, and every remaining consumer (the sitemap
  endpoint) gates on `nvoos.json` — an undefined `getCollection()` fails
  the build.
- **The WP static front page** maps to profile `frontPage` — rendered at
  `/`, skipped by the slug route + sitemap (one canonical URL).
- **Astro ignores underscore-prefixed files in `src/pages/`** (the partial
  convention) — `_redirects.ts` never becomes a route. Emit
  `/redirects.json` and materialize `dist/_redirects` post-build.
- **Token rewrites must keep their FORGE markers** and cover every token
  the template block defines (layout tokens included) — see the
  `/* FORGE:tokens */` span contract below.
- **`inferSize` is required on Astro Image for remote sources** —
  `widths`/`sizes` alone fail the build with `missing-image-dimension`.
  The domain allowlist mirrors the content layer's env-first rule, and
  SmartImage degrades to a plain `<img>` for non-allowlisted hosts (a CDN
  image must never fail a build). A single
  `FailedToFetchRemoteImageDimensions` against a live CMS is often transient
  (cold CDN or rate limit) — retry the build before debugging the change; two
  failures on the same URL means the image is really unavailable.
- **`process.exit()` races undici teardown on Windows** (0xC0000409) —
  graceful `exitCode` + natural drain in the CLI.
- **The scaffold CLI is operator-run and has no rate limiting** — rate
  limiting/retry belongs on the future MCP surface, not the CLI.
- **`forge.mjs` is plain JS, never TS syntax** — `.mjs` gets NO type
  stripping: `import type` and inline `type` specifiers are syntax errors
  there (strip them; the runtime DEPLOY_MODES check carries the constraint).
  Same rule for the 104 CLI additions: **commander** parses args, and the
  **@clack/prompts** named exports (`select`/`confirm`/`text`/`spinner`/
  `isCancel`) import from a plain ESM package — no TS anywhere.
- **Program-level commander options are GLOBAL — they shadow subcommand
  flags of the same name** (commander parses program options from anywhere
  in argv before dispatching). The scaffold is therefore the
  `isDefault: true` subcommand (`forge`): `forge.mjs site.json --target X`
  and `forge.mjs forge site.json --target X` parse identically, and the
  wizard/deploy subcommands keep their own `--target`. Never declare
  `--target`/`--preset` at program level again.
- **The wizard's clack prompts must stay TTY-gated** — `forge wizard`
  without `--preset` prompts via `select`/`confirm` only when
  `process.stdin.isTTY && process.stdout.isTTY`; otherwise
  `suggestPreset(site_analyze(...))` applies deterministically (the e2e
  wizard run depends on this — it spawns with piped stdio). The shared
  `setupWizard()` stays non-interactive for the MCP surface: prompt hooks
  arrive through the optional `ui` parameter (`selectPreset`/
  `confirmScaffold`), never directly in wizard.ts.
- **`scaffold()` applies the preset itself** (collection filter + surface
  pruning + manifest `surfaces` flag) — callers must not pre-apply
  `applyPresetToProfile` or a `preset`-scaffold forgets the filter (the
  minimal e2e caught this). Wizard.ts still pre-applies so the REGISTERED
  profile JSON reflects the preset; the re-application in scaffold is
  idempotent.
- **`getCollection()` on a pruned collection breaks `astro check`** — the
  minimal preset drops the products collection, so the sitemap/redirects
  endpoints type-error on `getCollection('products')`. They keep the
  `manifest.collections` runtime gate and call
  `getCollection('products' as 'posts')` with the routing-fields comment —
  the cast documents that only id/slug/link are consumed. (The pages
  themselves stay scaffold-pruned as before.)
- **`limax` is vendored into generated projects** — `wp-loader.ts` imports
  it (D4 slug rule: transliteration, underscore→dash, 80-char cap,
  `'item'` fallback), so `templates/blog/package.json` must list it in
  `dependencies` or payload-source scaffolds fail to build. Same for
  `schema-dts` in the template devDeps (`astro check` on `src/lib/seo.ts`)
  — and in the FORGE devDeps, because the forge tests import the template
  files directly under `tsc --noEmit`.
- **Copy tables derive the completeness gate from the SHAPE, not literal
  strings** — `en.ts` must NOT be `as const`, or `Copy = typeof en` locks
  literal types and a second locale's different strings fail typecheck
  (only identical text would pass). The gate is: missing/extra keys fail
  `astro check`; string values are free.
- **Astro 7 server mode no longer prerenders `getStaticPaths` pages** —
  the build warns `getStaticPaths() ignored in dynamic page` and turns them
  on-demand. **Every** route without an explicit flag goes on demand, and it
  leaves the artifact silently: the build and `astro check` both stay green
  (a directory build lost its blog index, 404, `llms.txt` and every
  `<slug>/index.md` mirror this way, 2026-12-13). The `--render ssr` scaffold
  therefore **walks `src/pages`** and injects `export const prerender = true;` into
  each emitted route (`prerenderStaticRoutes()` in `scaffold.ts`). Never
  reintroduce a hard-coded route list — it drops every route it forgets, and
  the loss only surfaces as a production 404. Rules:
  - a route that belongs on demand declares `export const prerender = false;`
    and is left alone (the PDP, every claims/account route, `/api`,
    `/account`, `/preview`);
  - the managed routes are written **after** the walk and carry their own
    `false`, so the walk can never freeze an account page at build time;
  - underscore segments (`_og`, `_ssr`) are skipped — Astro treats them as
    inert, and they are renamed into place later;
  - a `.ts` / `.md.ts` endpoint has **no frontmatter fence**, so the injector
    appends the export as a module-level statement instead of splicing. Skipping
    non-`.astro` files is why `/llms.txt` and the markdown mirrors used to go
    on demand.
  Verify by **counting emitted HTML with Node**, not by trusting the build log:
  `find` under MSYS undercounts badly. A managed build that loses pages still
  exits 0.
- **`pagefind --site dist` breaks server builds** — the prerendered HTML
  lives under `dist/client/` in server-output mode; the ssr scaffold
  rewrites the build script to `pagefind --site dist/client`, and
  `postbuild.mjs` materializes `_redirects` next to whichever redirects
  map exists (`dist/` or `dist/client/`).
- **`scaffold()` stages beside the target and renames it in (#7516)** — the
  first scaffold in a freshly-written checkout can hit Windows
  `EPERM … rename '<target>.forge-tmp-…' -> '<target>'` (Defender/lock); a
  retry succeeds and POSIX CI is unaffected. Do not "fix" it by deleting the
  staging — that reintroduces the half-written-project bug.
- **Inert template files live in underscore dirs, renamed at scaffold
  time** — `products/_ssr/` becomes `products/[id]/` (the on-demand route)
  and `_og/` becomes `og/` (OG cards) only when selected; otherwise they
  are pruned. Astro skips underscore dirs under `src/pages/`, so both stay
  route-less in the template. Keep the rename SOURCE a sibling of the
  target: `_ssr/[...slug].astro` (not `_ssr/[id]/[...slug].astro`) — on
  Windows, renaming `_ssr` → `[id]` when `_ssr` contains a `[id]` child
  nests it to `[id]/[id]/...`.
- **OG deps are injected, never templated** — `satori`/
  `@resvg/resvg-js`/`@fontsource/inter` are added to the GENERATED
  package.json only when `ogImages` is on (default scaffolds stay zero-dep
  for OG); versions are pinned in `OG_DEV_DEPENDENCIES` (scaffold.ts). The
  OG endpoint resolves fonts via `createRequire` against
  `@fontsource/inter/files/inter-latin-{400,700}-normal.woff`; card tokens
  are baked from the applied `--forge-*` values (line-anchored
  `FORGE:og-tokens` span). A render failure warns + falls back — never a
  build failure.
- **The manifest writes explicit loader defaults** — `source` and
  `authMode` are always emitted (`'wp'` / `'application-password'` when
  unset) so the JSON's inferred type keeps both keys and the SSR route can
  read `productsRef.source`/`authMode` under `astro check`. Dropping the
  defaults makes those keys vanish from the type.
- **`--render ssr` + blog-only profiles** — the products tree is pruned
  first (collection-driven); the ssr swap is guarded on `hasProducts` so
  the inert `_ssr` dir never survives a blog-only scaffold.
- **Node strip-only mode bans parameter properties** —
  `constructor(private readonly x)` fails with
  `ERR_UNSUPPORTED_TYPESCRIPT_SYNTAX` at CLI runtime even though vitest
  (esbuild) accepts it. Declare the field explicitly and assign in the
  constructor. Also banned: enums/namespaces; inline `type` specifiers in
  named imports need a separate `import type` statement.
- **Secret grep gates must not match empty assignments** — `PATTERN=[^ ]+`
  matches the newline after an empty `=` (and the quote in the scaffold's
  own emission). Use value-shaped classes (`[^[:space:]"']{4,}` in GNU
  grep, `[^'"\n]{4,}` in JS) so `.env.example` placeholders and scaffold.ts
  stay clean while real values still trip.
- **SDK v2 registerTool + zod 4.6 (cost a full session 2026-10-31):** the
  SDK's deprecated raw-shape overload (`ZodRawShape = Record<string,
  z.ZodType>`) expects a zod classic surface that zod 4.6 no longer
  provides — raw shapes fail with `$ZodType`-missing-`_def` errors. The
  non-deprecated overload accepts a zod INSTANCE typed as the SDK's
  exported structural `StandardSchemaWithJSON`; type the registry field as
  that, never as `z.ZodTypeAny`/raw shapes. The `ToolCallback` generic is a
  conditional type plain function expressions cannot satisfy even when the
  return type is provably assignable (probe it!) — register through a
  cast to an exact `(name, config, cb) => unknown` signature. And the SDK
  imports types from `zod/v4` — keep the mcp files importing `z` from
  `'zod/v4'` so type identities line up.
- **`deploy-config` echoed paths were sliced on `dir.length`** — a
  `./`-prefixed `--target` (`forge deploy-config … --target ./out`) printed
  `ithub/workflows/deploy.yml` while the files landed correctly (only the
  console report was wrong). Now `path.relative` + a dot-slash regression
  test (2026-11-06) — keep path reporting relative-based.

- **A hero band's content is VERTICALLY centred and its copy is WHITE.**
  The generic `.ds-section-wrap` Flatsome shim later makes every wrap a
  COLUMN, so `.ds-section-wrap--hero`'s `align-items:center` centres only
  horizontally — without `justify-content:center` the section sits at the TOP
  of the 724px band (measured 2026-11-12: section y=139 against band centre
  501; source content centre 552 vs band centre 562). And `.ds-text`'s muted
  default (`--forge-muted` = #505050) painted the hero paragraph grey on the
  photo; the source measures `rgb(255,255,255)`. The hero rule must let
  `.ds-text`/`.ds-hero p` inherit the hero ink. Both are pinned in
  `tests/motion.test.ts` (the template-CSS contract).
- **`Animation.rangeStart` is a DICTIONARY, not a string.**
  `document.getAnimations()` returns `{ rangeName, offset: CSSUnitValue }` for a
  scroll-driven animation; `String()` yields `[object Object]` and the emitter
  once wrote `animation-range:[object Object] [object Object]` (invalid CSS the
  browser drops silently). Serialize `offset.value` + `offset.unit` (`cover
  10%`), normalize `normal`/`auto` to absent, and keep an emitter-side guard.
  The hermetic browser test (`tests/animations-browser.test.ts`) round-trips an
  emitted `scroll(root)` + `cover 10% cover 90%` rule back into Chrome — a
  string-only assertion on the emitted CSS would have missed this.
- **A browser test that skips is not a test that passed.** The new browser
  suite uses `describe.skipIf(!hasChromium)` and vitest reports the skip; CI
  installs Chromium BEFORE `npm test`, so a green run proves the probe ran.
- **The band wrapper must not duplicate an id its own markup owns.** A builder
  may put the in-page anchor on an element INSIDE the band — Brando puts
  `id="wifi"` on the red half-column — and the harvested markup keeps it. The
  wrapper emitted the same id, so `#wifi` resolved to the wrapper: links landed
  on the band instead of the panel, and `verify --colors` compared the band's
  `#ededed` surface against the source's `#dd3333` panel. `wrapperAnchor()`
  (`templates/blog/src/lib/anchor.ts`) yields when a rendered `id` attribute
  already matches — attribute-aware, so `id="wifi"` written in prose does not
  count, and `id="wifi-panel"` does not either. Only the kinds that actually
  emit `section.html` (`text`, `raw`) are checked: a component band keeps the
  html but never renders it, so suppressing there would drop the anchor. The
  output is gated too: `verify` fails a duplicated id that anything links to
  (`built ids`) — see [`chrome-gates.md`](chrome-gates.md).
- **A measured BOX rule makes the class-coverage audit blind to a missing
  DECLARATION** (2026-11-13). `class-audit.ts` answers "does any rule name this
  class?" — and every measured class gets one: its `bandFacts` box
  (`padding`/`margin`/`color`). So `<span class="uppercase …">` read as
  *resolved* while carrying no `text-transform` at all, and the copy rendered
  lowercase. The utility pack is the only place a class's MEANING lives, and
  Brando ships its own casing utility beside Bootstrap's spelling
  (`.uppercase{text-transform:uppercase}` — verified in the source sheet, not
  inferable from `.text-uppercase`). Adding a row is half the fix; the other
  half is `tests/builder-utilities.test.ts` → *"the semantic utilities a BOX
  rule can hide"*, which pins the casing family plus the verified layout
  utilities (`clear-both`, `margin-lr-auto`, `width-50/90`,
  `no-padding-bottom`, `cover-background`). Before porting a candidate, resolve
  its standalone `.class{…}` rule in the LIVE sheets — `flat-list`,
  `bottom-border-dark`, `services-list-light`, `clearfix`, `full-screen` have
  no standalone rule (they style children or are shimmed) and must NOT be
  invented. The named type scale (`title-large`, `title-extra-large-4`, …)
  needs no rows: the measured `type.headings` facts already apply those sizes
  and match the source's computed value.
- **The suite flakes under full parallelism on a cold tree** — 104 workers × the
  scaffold-heavy files (`lock`, `scaffold`, `contact-section`) blow vitest's 5 s
  per-test timeout with 3–4 failures that pass in isolation, and a fresh Windows
  checkout can also throw `EPERM: operation not permitted, rename
  …\TEMP\forge-scaffold-*\x.forge-tmp-*` from `swapStagedProject`'s rename-in.
  Both are environmental. `feeds-route-behaviour.test.ts`'s slow-upstream timeout
  case can also fail under load (`capture endpoint request failed: down`) and
  passes alone. Re-run `npx vitest run --exclude
  tests/forge-e2e.test.ts --no-file-parallelism` (~90 s) before believing a
  failure belongs to your diff, and say which run the numbers came from in the
  PR body.

## Parity gate: the MCP tool extractor + pipeline order are regex checks (2026-12-20)

`bin/check-astro-app-parity.mjs` parses site/velocity MCP tools by splitting the
tool source on `registerTool(\s*` and reading the name that follows, and it
enforces the request-pipeline ORDER with literal regexes
(`preAuthLimiter\.allow\(` → `validateHost\(` → `validateOrigin\(
`resolvePrincipal\(`). Consequences when editing the MCP slices (Proposal 216):

- **Keep `server.registerTool('name', …)` literal** — wrapping it in a helper
  alias (`const reg = …; reg('name', …)`) hides every tool from the extractor
  and the gate reports "X is registered by the site template" FAIL for all of
  them. Gate per-tool registration with `if (allow('name')) { server.registerTool(…) }`
  instead, never by renaming the call.
- **The allowlist/kill-switch must not change those identifiers.** An
  `NVOOS_MCP_ENABLED` short-circuit goes *above* `preAuthLimiter.allow(` in
  both BFFs (the gate asserts `!enabled` precedes the limiter); a per-tool
  `allowlist` check goes *after* `resolvePrincipal` (so scope challenges still
  fire first, and the allowlist never widens access).
- **`auth.ts` + `ratelimit.ts` stay byte-identical** between
  `templates/site-mcp/` and velocity `mcp/`; new operator knobs live in
  `server.ts`/`bff.ts`, not in those two shared files.

## Cross-app parity gate: running it from a clean worktree (2026-11-17)

`bin/check-astro-app-parity.mjs` imports the two apps' `.ts` modules directly,
and the forge's `lib/llms.ts` is the one file with a runtime dependency
(`htmlparser2`). A bare `git worktree add` checkout has no `node_modules`, and
because ESM **resolves static imports before any statement in the script runs**,
the failure was an `ERR_MODULE_NOT_FOUND` stack with exit 1 and NO checks
printed — indistinguishable from real drift, and it cost a debugging cycle.

- **Exit codes are now `0` parity / `1` drift / `2` cannot verify.** The script
  preflights the forge's `node_modules/htmlparser2` and loads the app modules
  with `await import()`, so a deps-less tree prints
  `run npm ci in examples/nvoos-astro-forge` and exits 2. Exit 2 means the gate
  did NOT run — never "resolve" it by weakening a check.
- **Lend deps instead of a full `npm ci`** for a one-off run:
  `cmd //c "mklink /J <wt>/examples/nvoos-astro-forge/node_modules <main>/examples/nvoos-astro-forge/node_modules"`.
  Velocity's modules are dependency-free by design (the workflow comments say
  to keep them so). **Unlink with `cmd //c "rmdir <that path>"` before
  `git worktree remove`** — `rmdir` without `/S` removes the junction only,
  while a recursive delete follows it into the real `node_modules`.
- **A red gate in a worktree is usually a stale file, not drift.** Compare
  `git hash-object bin/check-astro-app-parity.mjs` against
  `git rev-parse <branch>:bin/check-astro-app-parity.mjs` BEFORE debugging the
  logic. On 2026-11-17 a pre-fix copy without `model-3d` in `SHARED` produced
  exactly two failures (forge 6+12=18 kinds vs 19 actual; velocity 6+5=11 vs 12)
  while the branch tip was green.
- **Adding a band kind is a three-file decision in ONE commit**: the app's kind
  list (`lib/types.ts` `SECTION_KINDS`, and velocity's
  `src/lib/content/section-kinds.ts`), the block that emits `data-section`, and
  the gate's `SHARED` / `FORGE_ONLY` / `VELOCITY_ONLY` array. `hero`,
  `testimonial`, `stats`, `comparison`, `steps`, `team` and `model-3d` are
  SHARED; `accordion` and `content` are forge-only; `image`, `faq`, `tabs`,
  `product-grid`, `promotion` are velocity-only.

### 2026-11-21 — the type-model review pass

- **`profile.url` is NOT always the rebuild.** A site can be "detached" from WP
  (materialized content, frozen media, a separate preview host) while
  `profile.url` still points at the LIVE WordPress. Check before deciding a
  re-measure is circular: `curl -s <url> | grep -c wp-content` plus the absence
  of `<meta name="forge-build">` means that origin is still the SOURCE. On
  monicarajiv the whole chrome re-measure was safe precisely because
  `monicarajiv.com` is still Flatsome and only the preview host serves Astro.
- **Check the element EXISTS in the build before fixing its CSS.** A
  component-class fix is a silent no-op on a raw-HTML site: monicarajiv's bands
  are all `.section-title` (Flatsome markup on the raw path), so a considered
  `--ds-title-size-*` change to the `.ds-title` clamp touched **zero** nodes.
  `grep -c 'class="ds-title' dist/*.html` is a 30-second check that reorders the
  whole investigation.
- **Per-element type is a CLASS BOX FACT, not `design.elementCss`.**
  `elementCss` is a flat `{selector, declarations}` list of `#id` rules (306 on
  monicarajiv) and is empty of `.section-title`; the emitted
  `[data-section-id] .section-title{font-size:…}` rules come from
  `bandFacts[id].box` → `theme.box` → `emit()` in `bandBoxCss`. Grep the built
  HTML for the selector, then look in the box facts.
- **`bandBoxCss` sets a deliberate SPECIFICITY FLOOR** that no reordering can
  beat: its second selector is `.post-body .section-content .col .x` — five
  classes. A band type rule (`[data-section-id="X"] h3`, one attribute + one
  element) loses whatever the source order, and so does emitting it later. Any
  rule meant to override a class fact has to clear that floor or be applied to
  the fact itself.
- **A class fact records only DECLARED type, so a desktop value leaks to
  mobile.** `ownTypeOf` returns type only when the element's computed values
  differ from its PARENT's. A `.section-title` h3 is 22.2px against a 17.76px
  parent on desktop (declared → recorded) but 16px against a 16px parent at
  390px (inherited → NOT recorded), so `mergeBoxFacts` emits no mobile override
  and the phone headline renders 22.2px instead of 16px. This is the
  deliberately-unbuilt descendant-type work: the fix is to record computed type
  for text-level nodes and let the device diff decide, which grows CSS on every
  site — measure the fact budget first.
- **The sampled viewport and the emitted media range must be explicitly
  related.** `DEFAULT_GEOMETRY_VIEWPORTS` samples 1440/834/390 while the
  renderer emits `max-width:1024px` and `max-width:767px`. 834 is neither edge
  of the tablet range, so the frozen value is ~6% off at 1024 (32px → 30.024px)
  and NOTHING in the existing gates noticed. Sample the range EDGES (or emit a
  `clamp()`), never one interior point.
- **Chained directory junctions break Vite.** Pointing a build target's
  `node_modules` at a path that is ITSELF a junction resolves to the outer real
  path, so `@astrojs/mdx` is reported missing from a package that is installed.
  Point the junction at the real directory, or `npm install` in the target.
- **`sites/` is enumerated as site profiles by the fleet workflow.**
  `forge-sites.yml` globs `sites/*.json`, so a non-profile artefact parked there
  (an element spec) is scaffolded as a site, fails `assertProfile` on
  `{ url, collections }`, and — under `set -e` — kills the run before the sites
  after it build. Specs live in `compare/<site>.json`. The workflow now skips a
  file that merely lacks the profile shape (with a warning) but still fails on
  malformed JSON.

## A rebuilt page can be empty because its content lived in the builder (2026-12-09)

`post_content` is not the page. A page built with Elementor (or WPBakery) keeps
its layout in `_elementor_data` / `_wpb_vc_js_status`, and REST
`content.rendered` for such a page can legitimately be **`""`**. The forge then
renders the hero and nothing else, which reads exactly like a renderer bug.

Check the source before debugging the renderer:

```bash
wp post list --post_type=page --fields=ID,post_name --format=csv | head
wp db query "SELECT ID, post_title, LENGTH(post_content) AS n FROM wp_posts
  WHERE post_type='page' AND post_status='publish' ORDER BY n ASC LIMIT 5"
```

An empty page needs **content**, not CSS. Either author it in Gutenberg so
`post_content` carries real markup, or render a forge component for that route
(the `Contact` band exists for exactly this case — it posts through the bridge
when the CMS page has no form of its own).

Corollary: do not conclude "the CMS returned nothing, so the loader is broken"
from one empty page. Check the length first; the loader faithfully shipped an
empty string.

## A bridged form "fails" while every gate passes (2026-12-12)

Bridge submissions answer `200 {"ok":false, …"There was an error trying to
submit form…"}` with `errors: []`, yet the bridge's own ladder is provably
intact: a rogue `Origin` still gets `403 nvoos_forge_bad_origin` and a missing
or bogus Turnstile token still gets `403 captcha_failed`.

That combination means the request reached the native handler and the *handler*
refused it. Two known causes, both in the CMS data/model rather than the site:

1. **`_jf_actions` written by a script without `id`.** The handler keys its
   action/condition/event maps on it; the only visible trace is
   `Undefined array key "id" in …/actions/action-handler.php`.
2. **Empty referrer.** JetFormBuilder runs the submitted page through
   `wp_validate_redirect()`, which blanks any host that is not the CMS's own —
   so every headless deployment loses it. Fixed in bridge 0.6.2
   (`allowed_redirect_hosts` scoped to the dispatch).

Instrument `jet-form-builder/form-handler/before-send` and read
`$handler->refer`, `$handler->form_id` and `count( jet_fb_action_handler()->get_all() )`
before touching the site. No line at all means the request died before the
actions; `refer=''` names cause 2 outright.

Full ladder: `reference/form-bridge.md`.

## Content rendered after a page view lands below the footer (2026-12-12)

A page that renders `<Base>` *inside* a view component (`PageView`,
`ArticleView`) emits the whole document — `<main>` and `<footer>` included. Any
sibling the route adds after that component therefore sits **outside** the
layout, after `</footer>`, which reads as a stray block at the bottom of the
page rather than as a missing one.

```astro
{/* wrong — the band is emitted after the closing document */}
<PageView page={entry} body={body} />
{extra && <Band />}

{/* right — the view has to expose a slot in its own markup */}
<PageView page={entry} body={body}>
  {extra && <Band slot="after" />}
</PageView>
```

Prove it from the built HTML rather than the source — the index comparison is
unambiguous, and `curl | grep <footer` is not:

```js
const form = html.indexOf('data-ds-contact');
const mainClose = html.indexOf('</main>');
const footer = html.indexOf('<footer');
// want: form > -1 && form < mainClose && mainClose < footer
```
## 2026-12-12 — three head-and-token traps a polish pass exposed

Each was invisible in the source and only showed in the *deployed* artifact.

### 1. Two `.call-button`s, two design systems

`global.css` ships `--forge-accent: #0f6b4f` (green) and draws `.call-button`
with `--forge-call-radius` falling back to `--forge-radius-sm` (6px). A site
sheet then draws the same class as a 999px azure pill. Both survive bundling, so
which one a reader sees depends on order — one CTA green and square, another
blue and round, on the same page.

Pin the tokens where the site overrides its own look:

```css
html[data-polish] {
	--forge-accent: var(--nugl-link);
	--forge-call-radius: 999px;
	--forge-cta-radius: 999px;
}
```

Also check the hover state: the base sheet pairs `azure-deep` with
`color:#fff !important`. The house rule forbids white on azure — use ink on
azure, paper on ink.

### 2. A global heading scale reaches inside cards

Adding `h2 { font-size: <display step> }` for band heads also hits
`.story-card__title`, which is an `h2` for outline reasons. Six cards at 3rem is
a wall, and a long policy headline wraps to four lines. Keep the display scale
for section heads and give card titles their own step (`.story-card__title`,
with the lead one step up). Do not "fix" this by changing the tag to `h3` — the
card sits under the page `h1`, so `h2` is the correct level.

### 3. Footer rules and sticky bars under a sticky header

- A builder footer often draws a hairline under **every** paragraph and link.
  Twenty-two rules in three columns reads as a table. Remove them per item and
  keep one rule above the bottom bar.
- A filter bar at `position: sticky; top: 0` docks *behind* a sticky header
  (`z-index: 60`, 79px desktop / 67px under 767px). Anchor it at the header's
  height with a lower `z-index` (40), and add a paper backdrop so rows do not
  show through the couple of pixels between them.

Measurement note: `html { scroll-behavior: smooth }` makes `window.scrollTo()`
animate, so an immediate `scrollY` read is `0` and a sticky bar looks broken in
a probe. Set `scrollBehavior='auto'` first, and remove the age dialog rather
than `close()` it — closing bypasses the page's own scroll unlock.

### 4. Pagefind facets are generated, not hand-authored

Place pages emit `data-pagefind-filter` / `data-pagefind-meta` values derived
from the record (`type:Place`, `category`, `area`, `image[src]`); stories emit
`type:Story`. Filters do **not** need `data-pagefind-body`, and must not add it
casually: if the attribute appears on any page, Pagefind drops every page
without it — tagging only the place layout deletes the home, landings and pages
from the index. Tag every indexable layout or none. Filters may sit outside the
body scope and are read from attributes, not rendered CSS, so a `hidden`
payload block is safe. Wrap that payload in `data-pagefind-ignore`: Pagefind
still captures filters and metadata inside it, but keeps the text out of the
body index — otherwise every result excerpt opens with a glued
"PlaceDispensaryLos Angeles". Exclude filter chrome with
`data-pagefind-ignore`, or option labels like "Los Angeles (15)" become search
prose. Faceted Component UI needs `<pagefind-config faceted preload>` and one
`<pagefind-filter-dropdown filter="category">` per key; filters alone render no
UI.

Generator note: `lib/places-ui.ts` returns its Astro page inside a backtick
template literal. A backtick inside a generated comment (writing `hidden` in
prose, say) closes the literal and every Places suite fails with a parse error
pointing at the comment line. Use plain words in generated comments.

### 5. Migrating a legacy places toolkit (split-origin)

A profile's `places.metaKeys` and `places.taxonomyFields` only take effect when
the project's vendored `src/forge/places.ts` supports them. A stale copy (the
NUGL site's was ~200 lines behind) silently ignores the configured keys: the
build logs `N place(s) loaded without protected meta`, the derived city
landings disappear, and Pagefind reports one filter fewer (type + category
only). Refresh the vendored normaliser from
`examples/nvoos-astro-forge/lib/places.ts` before trusting the migration, and
treat that build warning as a hard failure signal.

Split origin is a site-level override, not a profile field: `createWpLoader`
takes a `site` object, so one collection can read a different WordPress
(`site: { ...site, url: 'https://staging.example.com' }`) while posts and pages
stay on `WP_SITE_URL`. Add that host to `NVOOS_FORGE_MEDIA_HOSTS` so Astro's
image service and the post-build localiser can fetch its media; otherwise the
place images stay hotlinked to the old origin.

## Spacing tokens and legacy-content rhythm (2026-12-14)

`templates/blog` uses `--forge-space-1..5` in the legacy-content rules
(`.legacy-heading { margin-block: var(--forge-space-5) var(--forge-space-2) }`,
`h3` variants, `.legacy-text`, card gaps) but the token block only declared
`space`, `space-sm` and `space-lg`. An undefined custom property makes the
whole declaration invalid at computed-value time, so both margins computed to
`0` and every sub-heading in migrated content sat flush against the paragraph.

Fix in both places:

- the template's `FORGE:tokens` span (for the scaffold), and
- `DEFAULT_TOKENS` in `lib/scaffold.ts` — `tokens_apply` REPLACES the span from
  that map, so a token declared only in CSS disappears on the first apply.

Canonical numeric steps: `space-1 .25rem`, `space-2 .625rem`, `space-3 1.25rem`,
`space-4 2rem`, `space-5 3rem`.

The classifier emits **one `.legacy-text` wrapper per source row**, so
consecutive paragraphs are sibling blocks, not `p + p`. The template's
`.legacy-text p + p` rule never matches in that shape; add
`.legacy-text + .legacy-text { margin-top: var(--forge-space-3) }` or the page
reads as one wall of text.

## Media proxy: soft-404 HTML must not become an image (2026-12-14)

Legacy posts often reference uploads that no longer exist. A site behind a
coming-soon/maintenance handler answers the missing file with **`200` and
`text/html`** (Cloudways staging did exactly this). `renderMediaProxyTs()`
forwarded the upstream status and headers, so the proxy served that HTML under
an image URL with a one-day cache — the `<img>` silently failed to render and
the negative result was cached.

Guard in the generated route: when the path looks like an image and the
upstream content type starts with `text/html`, return a transparent 1×1 SVG
with a short cache (`x-nvoos-media-placeholder: 1`) instead of the page.
Non-image paths can 404 with `no-store`.

Related data fact: legacy posts can have `featured_media: 0` (no featured
image at all). Do not assume every record has an image; a search/card surface
must degrade, and the media pipeline cannot localise what was never uploaded.

## A designed page's heading hierarchy (2026-12-24)

A hand-written component is NOT exempt from the page-structure contract. Two
real defects shipped on the NUGL designed pages and the gate only whispered
them (a count in the console, the detail in `verify-artifacts/a11y-pages.json`):

- **A product-grid card`<h3>` directly under the page `<h1>`** — `h1→h3` is a
  heading skip and an a11y ERROR. A designed card grid whose title is an `h3`
  must sit under an `h2` level. Either make the card title `h2`, or add a
  visually-hidden `h2` (e.g. "All products") before the grid so the order is
  `h1 → h2 → h3`.
- **A designed home with no page `<h1>` at all** — a banded wire home whose
  hero is the cover headline (an `h2`) never carries a page heading. Add a
  visually-hidden `<h1>` for assistive tech, per the one-`h1`-per-page rule
  (WCAG 2.4.6 + axe `page-has-heading-one`).

`verify --minimal` PASSES on these (the page-structure gate is advisory by
default), so read the advisory lines: they now name the page and the reason.
If the designed page is the site's front page (`design.bandParity: false`),
still audit heading order — those gates are skipped, the a11y gate is not.

## Re-scaffold before re-building the temp project (2026-12-24)

`forge.mjs forge <site> --target <dir>` COPIES the template into `<dir>`. A
template edit (`templates/blog/src/**`) is invisible to the temp build until
you re-scaffold — running `npm run build` against a stale copy silently builds
the old component. After any template change: `forge --target <dir>` again,
then `npm install` (a re-scaffold can prune/re-materialise `node_modules`).

A killed or timed-out build can leave `node_modules/.astro` (the image
cache) half-written — the next build dies with
`SyntaxError: Unexpected end of JSON input`. `rm -rf dist node_modules/.astro`
and rebuild. A transient `TypeError: fetch failed` while generating images is
a retry, not a broken build.

A Playwright probe needs the static server in the SAME script (a background
server dies with its shell), and the temp build has no Playwright — run probes
from `examples/nvoos-astro-forge` (which does) against a `node:http` server
serving `<dir>/dist/client`. Hydrate with `networkidle` + ~4s + a scroll.

## A content schema's `.transform()` must CARRY every flag it accepts (2026-12-24)

`contentSchemaFor` declared `override: z.boolean().optional()` but its
`.transform()` built an explicit object literal that omitted `override` — so
`entry.data.override` was always `undefined`, every hybrid-local override
silently fell back to "WordPress wins", and the local seed pages built EMPTY
while the scaffold logged "Add override: true" (which was already set). The
schema's transform is a PROJECTION: a field declared but not returned is
dropped. Regression: parse through `contentSchema` in a unit test, not just a
loader test whose `parseData` is the identity function.

The same applies to any new field: the loader row (products-api, wp, etc.)
must pass it to `extractRaw`, `extractRaw` must read it, the schema must
declare it AND the transform must return it, and the page/component must map
it. Missing any link drops it silently.

## Override path skipped the a11y normalisation (2026-12-24)

`adoptLocal` passed `a11y` to `localStoreEntry` on the normal path but NOT on
the override branch → an overridden page body kept its `h3`-first outline
under the page `h1` and tripped the heading-order gate. Both branches must
pass the same options.

## Static copy pages can be EMPTY in the CMS (2026-12-24)

The source's `/about/`, `/privacy-policy/`, `/terms-of-use/`, `/advertise/`
pages exist in staging WordPress but carry no `content` (an empty `<p>`, or
nothing). The real copy lives in the design's SPA bundle and its API (e.g.
`/api/v1/legal/<slug>` returns `{title, last_updated, body_html}`). Seed the
copy into `sites/<name>.content/pages/*.mdx` (+ a sibling `.html` body) with
`override: true` and `id:` = the WP page id, and set `content: { snapshot:
true }` so the scaffold copies the snapshot. Align the legal `modified` date
to the source's `last_updated`.

## A facet derived from `tags` mixes collections with types (2026-12-24)

A products-api row sets `categories: [collection, garment_type]` as plain
label STRINGS. `extractRaw`'s `wcCategories` only accepted `{ name }` objects
(the wc/v3 shape), so the labels were dropped → the shop's Collection chip
row was empty and the card badge vanished. And when they do arrive, tallying
`tags` puts garment types into the Collection facet (`tees`/`hats` showing as
collections). Carry `collection` as its own field (schema + transform +
extractRaw + loader row), derive Collection from it and Type from `type`, and
keep the wc/v3 `{ name }` acceptance.

## A sort `<select>` / filter handler with no script is INERT (2026-12-24)

The section page's `<select data-section-sort>` had markup but no listener —
it looked real and did nothing. When a filter/sort "doesn't work", first
`grep` the template for a listener; then check the filter is not hiding among
an already-sliced list (see `reference/feed-band-composition.md`).

## Never reuse a sliced list for a filter; filter the full list then slice

See `reference/feed-band-composition.md` — the design filters the whole feed
(`items.filter(category)`) then slices; hiding among the rendered 12 makes a
topic with items past #12 read empty. Home archive: the design SWAPS in a
per-section list (`edit_filters`), not a hide — render a hidden grid per
section and show it, or read the per-section list.

## A per-page main measure shrinks a composed band's columns (2026-12-24)

The section page's `.wrap.page-grid` read 1256 (398px band columns) against
the design's 1320 (420px). Cause: `.site-main`'s `padding: 2rem` + a 1320
max-width. The home/news fix released `.site-main` for full-bleed bands; the
section page needs the same (release the main for `.section-wire-page` and
re-constrain its `.wrap` to the measure, no gutter at ≥84rem).

## A design control the template does not carry cannot be faked statically (2026-12-25)

The wire band's live-refresh cluster (the design's `.live-refresh`:
`.feed-state` + `.refresh-button`) was missing because the forge's wire
status was a static "Connected" label. A refresh button needs a fetcher: the
`FeedIsland` owns the `/api/feed/<name>` fetch, so it publishes its state
(`data-feed-state` + a `feed:state` event) and exposes `itemsEl.__feedRefresh
= load`; the band's script only listens and calls the hook. Bind the
resize listener ONCE (`itemsEl.__resizeBound`) — a refetch re-runs `load()`
and would otherwise add another `resize` listener per refresh.

The status message is the wire footer's FIRST line (design `ba()`), not a
separate element: "Fetched just now. Refreshes every 5 minutes." on success,
"Last successful retrieval …" when stale, "News wire temporarily unavailable."
on failure. The route's body carries `stale` + `retrieved_at` (not the SPA's
`mode`) — map `stale ? 'stale' : 'live'`.

## A designed page whose CMS body is empty is a COMPONENT-owned page

`/advertise/` in staging WordPress is an empty `<p></p>`; the design renders
it from its SPA bundle (the format grid + the enquiry form). A designed page
like this is selected by SLUG in `PageDetail` (a `DESIGNED_SLUGS` map, like
`LEGAL_SLUGS`) and rendered by its own component — do not seed copy into
`nugl.content/pages/` when the layout itself is the design. Its form posts
through the forge form transport only when `manifest.forms` is configured;
with none it says "Enquiries are not connected yet" instead of posting to a
dead endpoint (the same rule the Form.astro cta branch follows).

## A recipe link prefills the calculator — copy the design's query helper

The recipe "Check the dose →" link is not a bare link to the calculator: the
design builds `/tools/edible-dosage-calculator?tab=thc&ft=<oil|butter>&fat=1
&fatu=cup&from=<title 140>&fromUrl=<url>` with `ft=oil` when the title reads
oil/gummy/tincture/coconut/olive/mct and not butter. `lib/dose-link.ts`
(`doseHref`) is the one helper; the cards (island, recipes section only) and
the article page call it — never an inline copy.

## Design card classes can carry state suffixes the forge ignores

The design's cards are `news-card feed-card has-img|is-text`. Adding the
alias to both `FeedCard.astro` and the island's card HTML keeps the class-set
diff clean; the state suffix is harmless (no forge CSS targets it). Do not
scope a new `.feed-state` rule globally when the wire PANEL also uses
`.feed-state` (`WirePanel.astro`) — scope the new rules under `.live-refresh`.

## A per-section disclaimer is profile data, not a template switch

The design's `hi` map (business / wellness / recipes) is a section property:
add `sections[].disclaimer` to `ForgeSectionLanding` (profile → manifest →
`SectionLanding`), render it as the `.feed-disclaimer` span in the footer,
and swap the base line for recipes ("Recipes link to their original
creators.") on `sectionSlug === 'recipes'` — do not hardcode the copy in the
component.

## A designed article page is a component — the generic post detail is not it (2026-12-25)

The designed layout (`home.layout === 'nugl-wire'`) renders stories through
`NuglArticle.astro` (selected in `PostDetail`), not the generic h1 + date +
featured-image page: reading-progress bar, breadcrumbs, article header with
the byline (avatar initial + reading time + Save/Share) and hero, the
two-column reading grid (article-content prose + the sticky brief aside) and
the related "Keep exploring." grid. The design's `reading_minutes`,
`medical_note` and press/sponsored flags come from the SPA API and the forge
source does not carry them — derive reading time from the body word count
(≈200 wpm) and default the label to "NUGL original" rather than inventing a
field. The aside button reuses the existing brief dialog (`data-action="brief"`).

## The archive toolbar's sort is a client-side reorder (the design sorts by ?sort=)

The design's `qi()` bar is the count line + a `select-wrap` sort select.
`PageToolbar`'s `sort` prop renders it; the static `/latest/` grid is
server-rendered newest-first and the select reorders the cards by their
`data-date` (StoryCard emits it) — the same approach as the section page's
own-stories sort. Do NOT turn the sort into a query-string route: `?sort=` is
the SPA's non-canonical URL, and the static pages must stay crawlable.

## A calculator promo band is a design component with the design's math (2026-12-25)

The recipes section page carries a `.calc-promo` band (head + the compact
`thc-calc-compact` calculator + the `calc-footer` disclaimer). The math is the
design's: decarb 0.88 and infusion 0.70 defaults, fat units to tbsp (cup 16 /
tbsp 1 / tsp 1/3 / ml 1/14.787 / g 1/14.2 butter, 1/13.6 oil), flower oz
28.3495 g, per-serving = total / servings, dose bands (Low ≤ 2.5, Moderate ≤
10, Strong ≤ 20, Very strong above). Render it only on the recipes section
(`sectionSlug === 'recipes'`), between the section-feed and the section's
own stories — the design's order. The full tabbed calculator page is a
separate, larger surface; the compact band is not a substitute for it.

## A feed may need envelope METADATA, not just items — declare `meta` (2026-12-25)

The forge feed route emits `{ items, total, retrieved_at, stale }`. The same
projection hides the upstream's top-level keys — and the NUGL front-pages API
(`/front-pages?scope=`) ships `countries`, `country_count`, `rights_url`
beside `items`. A feed can now declare `meta: ['countries', 'country_count',
'rights_url']`: those top-level envelope keys are copied into a `meta`
block on the route's response (still an allowlist — the raw body never
escapes). Each `meta` key is validated to a plain identifier at scaffold
time. Absent → the response shape is unchanged.

## A "filter pill" can be a SEPARATE upstream, not a wire topic (2026-12-25)

The design's `/news/` topic pills include `frontpages` and `business`. They
are NOT wire categories — they read `GET /front-pages?scope=world|business`,
a different source with a different item shape (`publication`, `country`,
`image_url`, `detail_url`, `freshness`). The forge models each as its own
feed (`frontpages` / `frontpages-business` in the profile) and renders
`FrontPagesViewer.astro` (the design's card track + native `<dialog>` lightbox
with a zoom/pan stage). Only render a world pill when its feed is declared —
a pill with no feed must never appear (every visible pill works). The
`/news?topic=frontpages` deep link clicks the matching `[data-wire-world]`
pill (which opens the viewer) rather than filtering the wire list.

## The world viewer's `data-frontpages` is the PILL KEY, not the feed name (2026-12-25)

`WireBand`'s world-pill handler shows the viewer whose `data-frontpages`
equals the pill's `data-wire-world` value (`frontpages` / `business`). The
business viewer's feed is named `frontpages-business`, so the component takes
a `value` prop (the pill key) separate from its feed `name`. Without it the
business pill would toggle a viewer that never matches. The design's
publisher-domain lookup (`/front-pages/publisher?slug=`) has no forge
equivalent; the lightbox falls back to the design's `detail_url` link
("View on frontpages.com") — the same branch the design takes when the lookup
returns null.

## The calculator is a TABBED page — not a 3-field form (2026-12-25)

The design's `/tools/edible-dosage-calculator` is three tabs (`thc` / `guide` /
`cbd`) in one WAI-ARIA tablist — the forge's old `EdibleDosageCalculator` was a
plain 3-field island. `DosageCalculatorPage.astro` is the full surface: the
THC form with decarb/infusion/used/target + dose band + 10 mg cap callout, the
experience-profile guide, the CBD product-strength panel and the print-label
`<dialog>`. The math is the design's: total = flower(g) × THC% × decarb(88%) ×
infusion(70%) × fat(tbsp) (cup 16 / tbsp 1 / tsp 1/3 / ml 1/14.787 / g 1/14.2
butter, 1/13.6 oil), per-serving = total / servings, band ≤2.5/≤10/≤20/very.
Tabs must keep roving `tabindex` + ←/→ + Home/End, and both result panels are
`aria-live="polite"`. Persist to `localStorage` `nugl-dosage-thc-v1` and restore
from the share query params (`ft,fl,flu,thc,dc,inf,fat,fatu,used,usedu,srv,tgt`).

## The press / sponsored label and medical note ARE in the WordPress source (2026-12-25)

The designed article (`NuglArticle`) used to hard-code "NUGL original": the
design's `is_press_release` / `is_sponsored` / `medical_note` were assumed to
be SPA-only. They are derivable — the source carries a **`press-release`
category** (slug `press-release`) and a **`sponsored` tag** (slug `sponsored`),
and the loader now reads `post_tag` slugs from the same `_embedded['wp:term']`
payload the categories come from (`extractTagSlugs`), setting `tags`,
`isPressRelease`, `isSponsored` and (when present) `medicalNote` on the post
frontmatter. The design's label order is `is_press_release` → `is_sponsored`
→ original, and the label span takes `press-tag` / `sponsored-tag`. Keep the
flags `undefined` (not `false`) when the source has no `_embed` — an
un-decipherable entry must not be labelled "original" by accident. A visible
text label (not a CSS pseudo-element) is the sponsored-disclosure guidance.

## The article's section is an ALIAS lookup — the source categories don't equal the section slugs (2026-12-25)

The designed article's eyebrow/breadcrumb (`Wellness / NUGL original`,
breadcrumb `Wellness`) is derived from the post's WordPress categories against
the profile's `sections[]`. But the source categories are free-form slugs
(`cannabis-industry`, `policy-legalization`, `medical`, `cbd`, …) that rarely
equal a section's `category` (`wellness`, `business`, …), so the old
`categories.includes(section.category)` never matched and the fallback
title-cased the raw first slug with its hyphen kept (`Cannabis-Industry`).

The design's assignment is **server-side** — not in the SPA bundle
(`sectionOf`/`section_map`/`category_map` are absent), and `/api/v1/section-feed`
is external news, not archive posts — so the profile must declare the mapping.
Each section takes `categories?: string[]` (its primary `category` first, then
aliases); the scaffold copies it into the manifest; the shared resolver in
`templates/blog/src/lib/article-section.ts` (`resolveArticleSection`,
`articleCategoryLinks`, `titleCaseSlug`) matches the first post term (in the
post's own category order) that a section claims by primary OR alias. The
fallback title-cases hyphen/underscore-split words (`cannabis-industry` →
"Cannabis Industry"). "Filed under" uses the same helper so a mapped category
links to `/section/<slug>/` and any other to `/category/<slug>/`. When the
article topic is `nugl-wire`, edit the resolver not the component.

## A JSON-LD-only image URL is not collected unless you scan the script body (2026-12-25)

`assets.dead-cms-path` flagged ~200 archive articles on the production build
for a single `wp-content/uploads/…` URL in each page's `BlogPosting` JSON-LD
`image`. Nothing was actually broken visually — Astro `<Image>` had rewritten
the featured image to `/_astro/…webp` and body images to `/media/…` — but the
**JSON-LD `image`** still carried the raw source URL.

Why: `collectAssetUrls` scans `<img>/<source>/<video>/<link>/<meta>` and CSS
`url()` — **never a JSON-LD `<script>` body**. When the only place the raw URL
appears is JSON-LD (the `<img>` uses the optimized `_astro/` path), the URL
never enters the localize map, so `rewriteHtml`'s JSON-LD pass (which re-points
map keys at `${ASTRO_SITE}`) has nothing to match. Schema.org wants an
**absolute** URL, so this is the exact cut-over dead image that pass exists to
prevent.

The fix is in `templates/blog/scripts/media-localize-lib.mjs`:
`collectJsonLdAssetUrls(html)` walks each `application/ld+json` block for an
absolute URL whose path is a WordPress asset path (`wp-content` / `wp-includes`
or a Photon upload), handling the escaped-slash (`\/`) serializer form, and
`collectAssetUrls` adds them. Non-asset JSON-LD strings (`@id`, `url`,
`sameAs`) are not collected — scope by path, not by "any https URL in the
script". This is generic: any template that emits JSON-LD `image`
(BlogPosting, Article, Product, shop ItemList) gets the URL re-pointed to
`${ASTRO_SITE}/media/…` for free. If you add a template that builds JSON-LD,
keep emitting the source URL — don't special-case the localizer per component.

## A route that paginates cannot use the component's consts in getStaticPaths (2026-12-25)

Converting the shop to `/shop/page/N/` (the design paginates 24/page) with a
`pages/shop/[...parts].astro` `getStaticPaths` failed the build with
`designed is not defined` — Astro **hoists `getStaticPaths` out of the component
scope**, so it cannot see the frontmatter consts (`designed`, `hasProducts`,
`productsCollection`). Recompute them inside `getStaticPaths` and put the shared
logic in an imported module (`lib/shop-loader.ts` here: `isDesignedShop`,
`shopCollection`, `loadShopProducts`), just like `/latest/[...parts].astro` and
`/section/[...section].astro` do. Then update any test that names the old route
file (`story-components.test.ts` asserted `shop.astro`) and keep the pure path
helpers (`lib/shop-paths.ts`: `SHOP_PAGE_SIZE = 24`, `shopPagePath`,
`shopTitle`) dependency-free so the unit tests can pin them.

## The article's og:type / og:image / twitter card are Base props the article never passed (2026-12-25)

The designed article (`PostDetail.astro`) emitted `og:type=website`, no
`og:image`/`twitter:image`, and `twitter:card=summary`, while the design emits
`og:type=article`, an `og:image` (the article image), `twitter:card=summary_large_image`
+ `twitter:image`, and the `article:*` facts. `Base.astro` already has the
`ogType` and `article` props (`{ published, modified, author, section }`) and
derives `twitter:card` from whether a social image exists — so the fix is just
to pass them: `ogType="article"`, `article={...}` (section via the shared
`resolveArticleSection`), and an `ogImage` that keeps the build-time `/og`
card when the `ogImages` surface is on, else `post.data.featuredImage`. The
localizer re-points `og:image`/`twitter:image` at `${ASTRO_SITE}/media/…`
(absolute), so do not hand-build the URL — pass the featured image and let the
meta rewrite do it. Test the result with the built HTML, and note the test
origin is `http://127.0.0.1` so a regex must allow `https?:`, not `https:`.

## The "element-surface contrast failures" warning is any compose failure, and Photon srcs are left remote (2026-12-25)

The workflow's rendered step runs `compose --rendered` and on a non-zero exit
echoes "found element-surface contrast failures" — but that command exits
non-zero on **any** composition error (dead assets, token contract, …). NUGL's
"contrast" warning was actually 68 `assets.dead-cms-path` errors from **Photon**
URLs (`https://i0.wp.com/<sister-site>/wp-content/uploads/…`) in old posts: not
JSON-LD, not CMS-host uploads. In proxy (managed) mode `proxyMediaPath` only
serves a pathname starting `/wp-content/uploads/`, so a Photon URL was
`leftRemote` — its dead `src` stayed in the `<img>` while the `srcset`
candidate (a CMS path) was already `/media/…`. Fix: in the proxy loop, when
`proxyMediaPath(url)` is undefined, repair with
`resolveDownloadUrl(url, { cmsOrigin: origin, mediaHosts })` (Photon → the CMS uploads path)
and re-try `proxyMediaPath`, rewriting the `src` to `/media/<rest>` too.
Measure contrast for real with Playwright (home + `/about/`) before chasing
CSS: it was 0 failing samples. And if you reword the warning, keep "contrast"
in the message so the render.contrast code is still discoverable.

## semanticBands takes <main>'s direct children — a SPA wrapper div becomes a bare band (2026-12-25)

nugl.com's React `<main>` has `<div class="wrap"><section class="cover">`,
`<section id="wire">`, `<div class="wrap"><section class="section">` as direct
children. `semanticBands()` made the band list from `<main>`'s direct element
children, so the two wrapper divs became **fact-less bands** (no anchor, no
surface — the profile's `design.sections` was three bare `{ id }`) and the
`<section>` landmarks inside the wrappers lost their identity. Fix: when the
direct children are wrappers hiding section-level landmarks
(`section|article|header|footer`), descend and prefer the inner landmarks when
they out-number the direct landmark children; a direct landmark list is still
used when its children are landmarks. Then re-derive the profile's
`design.sections`/`design.outline` (`forge analyze`); the bare ids were never
referenced outside the profile.

## A contributors page has no data when the source blocks the users endpoint — seed it from the profile (2026-12-25)

`/contributors/` rendered "No contributors yet." because `rest_user_enum_blocked`
(401) empties `_embedded.author`, so `post.data.author` is undefined — not a
code bug. The design's own contributors page body (nugl.com's
`/api/v1/resolve?path=/contributors/`) carries the people (name, /author/<slug>/
URL, avatar), while the staging `contributors` page body is empty. A profile
may now declare `contributors`: `{ name, url?, avatar?, role? }[]` (a
`ForgeContributor` type, emitted to the manifest only when declared so other
manifests stay byte-identical). The route reads manifest list → post authors →
notice and emits `ProfilePage` + a `Person` node per person. Do NOT build
`/contributors/<slug>/` archives: the design's author URLs point at
`nugl.com/author/<slug>/` which the SPA does not serve (404) — link to the
source archive the design links to, not a dead route.

## The parity contract compares a design fact across two different selectors (2026-12-25)

The visual contract (Proposal 230, `lib/parity-contract.ts`) catalogs padding /
gap / radius / overlay / z-index facts as profile data
(`SiteProfile.parity.targets`). The rebuilt markup often uses a DIFFERENT
class name than the source — the source newsletter is `section.newsletter`, the
built band `.newsletter-band`; the source archive `#edit`, the built
`.home-archive`; the built shop is `.shop-section` (the old `.shop-band` was a
stale selector). So a target takes `selector` (source) and an optional
`builtSelector`; `readTargets(page, targets, side)` resolves the right one per
side. Measure both sides with the deterministic capture recipe (animations off,
fonts ready, every viewport scrolled through — a client-rendered band like
`.wire-mini-topic` is only present AFTER the settle scroll, so a bare
`waitForTimeout` reads it as missing). The `parity contract` gate is ADVISORY
by default (`AUTO_DEFAULTS`), like `page structure`; a site opts into blocking
via `verify.gates['parity contract'] = 'gate'`. `onScale` is advisory too: the
design's 43/47/58/57px paddings are real and off the 4px half-step, which is
why the warnings must not fail the gate.

## Vendored libs cannot import a non-vendored module — put shared types in lib/types.ts (2026-12-25)

`lib/types.ts` is copied into EVERY generated project (`FORGE_LIB_FILES`), so
a new `import type { ParityContract } from './parity-contract.ts'` broke
`tests/forge-libs.test.ts` ("types.ts imports ./parity-contract.ts") — and would
break `astro check` ts(2307) in every scaffold that does not vendor the new
module. The fix: define the contract types in `lib/types.ts` and have
`lib/parity-contract.ts` import/`export type` them from there (the direction
`types.ts` → self-contained, `parity-contract.ts` → types). The same rule
applies to any new type a vendored lib needs.

## SSIM needs a PNG decoder with no dependency — Node zlib is enough (2026-12-25)

`lib/ssim.ts` decodes the browser's screenshot PNG itself (IHDR + IDAT chunks,
`node:zlib` inflate, filter types 0–4 incl. Paeth) to 8-bit grayscale and runs
the Wang-2004 8×8-window SSIM. Only bit-depth-8, non-interlaced, colour types
0/2/4/6 are supported; anything else returns `undefined` (never a fabricated
score). Compare the OVERLAP (min width/height) so a band 2px taller does not
fail on size — the box delta is the geometry gate's job. `SSIM_PASS = 0.85`.
Test it with a small in-test RGB PNG encoder (zlib.deflateSync + a CRC32) rather
than a binary fixture.

## `forge review --loop` narrows to the failing bands and stops on no-delta (2026-12-25)

`lib/parity-loop.ts` runs MEASURE → DIFF → TRIAGE → NARROW → SCORE: pass 1
measures every band, pass 2+ only the ones that failed. It stops at
`converged`, `max-passes`, or `no-delta` (a pass whose score did not improve —
a fix that did not move the math; do not loop forever). `passScore` is
0.6·mean band SSIM + 0.4·contract pass rate. `onTriage` is the advisory hook
(the AI editor step is not wired; the math is the verdict). Each pass writes
`parity-pass-N.json` + `.md` into the out dir. A missing crop is `pass: false`,
never a pass.

## The parity contract "fails" are real CSS values — and specificity decides (2026-12-25)

The first two findings the Proposal 230 contract raised on NUGL were plain CSS
bugs, and one was a specificity trap: `.cover.cover-wire` (2 classes, 0,2,0)
set `padding-block: 2rem` while `.cover--carousel` (1 class, 0,1,0) already
zeroed it — so the higher-specificity wire rule won and the cover band gained
32px top/bottom (source `.cover` is `padding: 0`, the copy overlays the photo,
the card shrinks from 744 to 697). Grep the whole sheet for the selector pair
before "fixing" a value; a later rule with lower specificity does nothing. The
topic pill is the other class: source `.wire-mini-topic` is `12px / 18px`
(0.75rem / line-height 1.5), the template had 0.625rem / 1.6. Fix CSS, then
re-measure with `forge review --loop` — the contract is the arbiter, not a
screenshot eyeball. The remaining off-scale warnings (43/47/58/57px) are real
source values; leave them.


## Per-page parity contracts `parity.pages[slug]` measure each route at every viewport (2026-12-25)

The Proposal 230 contract used to measure the front page only, so `/news/`, `/shop/`,
`/section/*`, `/category/*`, `/latest/` and `/contributors/` were unmeasured. Now
`ParityContract.pages` is a `Record<slug, ParityPage { path, sourcePath?, targets }>`
and `runParityGate` loops them: each page is measured against its own
`sourcePath ?? path` on the source origin and `new URL(path, served.url)` on the
build, at every viewport, and the gate returns `pageFindings[slug]`
(`findings` includes on of them). A page-only contract (no front `targets`) still
enables the gate. `forge verify --parity-pages a,b` narrows; `forge review --loop`
writes `parity-pages.json` and prints `parity pages: N page(s), X fail, Y warn`
with up to 5 `✗ [slug] note` lines per failing page. Verify the page scope before
adding targets: a page that is not in `parity.pages` is NOT measured, silence is
not a pass.

## The triage step is deterministic and advisory — the math gate is the verdict (2026-12-25)

`lib/parity-triage.ts` exports `rankFindings` (fails first, weight 1000 + |delta|,
ties by target then property, 1-based rank, each with a templated `fix` from
`suggestFix`), `nextFix` (the #1 fix string), `triageWithModel` (POSTs an
OpenAI-compatible `/v1/chat/completions` at temperature 0 asking for ONE sentence
rationale as JSON — any failure returns `undefined`, never throws) and
`buildTriage(findings, model?)` → `{ findings, next?, rationale? }` (note: `next`
is a STRING, not an object — `triage.next?.fix` is a silent undefined).
`scripts/forge.mjs` `onTriage` writes `parity-triage-pass-N.json` + a `## Triage`
block in `parity-pass-N.md`, and the loop prints `next fix: [1] …` from a
`lastTriageNext` variable captured inside `onTriage` (not from `result` — the loop
result does not carry findings). `--llm` opts into the local-model rationale
(Ollama :11434, LM Studio :1234) and is ignored silently when neither answers.
The model may name a fix; it never decides pass/fail — `SSIM_PASS` + the contract
deltas are the verdict.

## A designed-site variant needs the manifest guard, not a global swap (2026-12-25)

The archive `Pagination.astro` had generic `← Previous` / `Next →` links while the
design renders `outline-button Previous` + `Page X of Y` + `black-button Next +`.
The fix was a manifest-guarded variant: when `manifest.home.layout ===
"nugl-wire"` the component renders the designed markup (same shape as
`components/shop/ShopGridPage.astro`), otherwise the old markup stays byte-for-
byte. Same pattern as the `.site--designed-masthead` CSS block: every design-only
rule hangs off a class/flag only the designed site has, so non-designed scaffolds
are untouched. This was also the reason `.page-toolbar` read 14px vs 16px and
`.page-header` had 0 bottom margin vs 28px — the page contract found them; fix
the CSS and re-measure, do not eyeball.


## A parity contract compares source vs built AT THE SAME VIEWPORT — measure mobile too (2026-12-25)

The contract runs at `parity.viewports` (desktop 1440 AND mobile 390 for NUGL). A
desktop-only probe (`getComputedStyle` at 1440) hides the design's responsive rules:
the NUGL source has `@media (max-width: 1150px)` and `@media (max-width: 680px)`
blocks for `.live-section` (wire band), `.newsletter`, `.page-header`,
`.page-toolbar` and `.pagination` that the template never mirrored — so the contract
reported `source=32px built=43px` at mobile while desktop matched. Before fixing a
value, check WHICH viewport the finding came from and probe the source at that
width (raw-probe the stylesheet rules: `getComputedStyle` on the element plus a
walk of `document.styleSheets` for `conditionText`); mirror the breakpoint scoped
under `.site--designed-masthead`. Also watch cascade order: `.shop-grid-page
.page-header` (0,2,0, later) silently beat `.site--designed-masthead .page-header`
(0,2,0) — a stale 22px shop value overrode the designed 28px. Fix the shop rule or
out-specify it, then re-measure; do not eyeball.


## At ≤680px the source collapses the nav into an absolute panel — probe the header at 390 BEFORE styling it (2026-12-25)

The NUGL source's responsive header is not a scroller: at ≤680px `.primary-nav`
becomes `position: absolute; z-index: 31; left: -18px; right: -18px; top: 48px;
display: none` (`.is-open` → `display: grid`) inside `.nav-inner { position: relative;
min-height: 47px }`, with a `button.menu-button` hamburger (`display: none` above
680, `display: flex; padding: 8px 0` at 680) and `.nav-end` stays visible. Between
681 and 1150 the horizontal nav is gap 18px / links 13px (the template's old
63.99rem rule swapped it for an `overflow-x: auto` scroller and `display:none` on
`.nav-end`, which the 390 contract read as `position: static / z-index: auto` vs
source `absolute / 31`). Add the toggle to the masthead component + an inline
script toggling `.is-open`/`aria-expanded` (close the sub-menu on close, Escape),
mirror the panel CSS at 680, and keep `.nav-end`. One more trap: a mobile
`.page-header p { font-size: 14px }` rule also catches a `<p class="page-toolbar">`
rendered INSIDE the `<header>` on the category page (0,2,1 beats .page-toolbar's
0,2,0) — use `p:not( .page-toolbar )`. The other two 680 rules: `.home-archive`
padding-block-start 37px and `.shop-section.band--full` margin-top 30 /
padding-block 30.


## The class-set diff is RENDERED-DOM only — a React SPA SSR carries ~28 classes (2026-12-25)

`lib/class-set-diff.ts` diffs the class tokens the SOURCE design renders
against the build. Do not scan the source's raw HTML: a client-rendered SPA
(NUGL) ships ~28 class tokens server-side and ~139 after hydration, so a raw
diff is all noise. `measureRenderedClassTokens` runs the deterministic settle
in Playwright (animations off, fonts ready, scroll through — the same recipe
as the parity contract) and reads `el.classList` from `[class]`. The static
helpers (`classTokensFromHtml`/`classTokensFromLists`) filter template artifacts
(`${cls}`, `cover-image${isArt`); the rendered DOM never carries them. `diffClassSets`
names source-only tokens as `missing` (most-used first) and built-only as `extra`
(recorded, never a finding); `classSetFindings` emits ONE advisory
`class-set-missing` warn. `forge review --class-diff [--source <url>]` serves
dist, runs the diff, pushes the finding onto `report.structural`, writes
`class-set-diff.json`; `review.classDiffIgnore` allowlists built equivalents. The
live NUGL run named 33 candidates (hero `cover-carousel`/`cover-controls`/
`cover-dots`, `rail-skeleton*`, `mini-wire-refresh`, `newsletter-note`) — the
first real use is reading that list, not gating on it.


## A class-set diff candidate can be THREE things — rebuilt equivalent, badge variant, or a real state class (2026-12-25)

The Proposal 230 §11 diff named 33 home tokens. Triage them before coding:

1. **rebuilt equivalent** — `story-image`/`card-copy` (`story-card__image` etc.),
   `newsletter` (`.newsletter-band`), `wire-grid`/`wire-bands` (`.feed-list`),
   `wire-panel-top` (`.wire-panel__top`), `cover-carousel` (`.cover--carousel`),
   `edition-line` (`.daily-edit`). Record these in `review.classDiffIgnore`.
2. **badge variant** — the source writes the SAME element with a MODIFIER class:
   `image-label press-label` (ink on lime), `image-label sponsored-label`
   (#ffe38a), `image-label play-label` (flex, 7px gap, 11px filled play svg).
   The built `StoryCard` emitted only `.image-label`. `StoryCard` now takes
   `labelKind?: 'press'|'sponsored'|'play'`; `StoryGrid` takes `badges` and
   derives `press-release` category > `sponsored` tag > `NUGL original` (the
   home archive passes `badges`; `RecipesBand` passes `labelKind="play"`).
3. **a real state class** — `is-collapsed` on the source’s `aside.wire-panel`
   (until the first list render; the 680px CSS shows only the first 2 items
   until `:not(.is-collapsed)`), `mini-wire-refresh` (26px round, 13px refetch
   glyph, `.is-spinning` 0.8s rotation) — `WirePanel.astro` starts
   `is-collapsed`, adds the button + `paint()` (removes the class) and a
   re-fetch click. Do not invent a skeleton for a STATIC rail: the built
   `ShopRail` is build-time so the source’s `rail-skeleton*` has no state to show.


## `classDiffIgnore` is the right home for the rebuilt-equivalent names (2026-12-25)

A class-set diff will keep reporting a rebuilt equivalent (`digest-head` vs
`.digest__head`, `fin-note` vs `.mini-fin-note`, `topic` vs `.wire-mini-topic`,
`newsletter` vs `.newsletter-band`, `cover-carousel` vs `.cover--carousel`,
`story-image` vs `.story-card__image`, `wire-grid` vs `.feed-list`,…) on every
run. Record the exact names in `review.classDiffIgnore` (profile) so the diff
only names NEW candidates. One real one was left after the ignores: the source
`.footer-addresses` line (a full-width 10px muted row in `.footer-bottom`,
`flex-basis: 100%; order: 5`) — the built footer had copyright/age/legal but no
addresses; added `flex-wrap: wrap; row-gap: 10px` on `.footer-bottom` too so it
wraps underneath. Read a diff’s residual candidates by shape, not by name: the
same text with a different class is an equivalent, not a miss.


## The designed masthead is a separate component — `chrome.navToggle` is the GENERIC path (2026-12-25)

`reference/mobile-nav-disclosure.md` describes the generic chrome path
(`chrome.navToggle` → `Base.astro` `.site-nav-shell` / `data-nav-toggle`). A
DESIGNED site (manifest `home.layout === 'nugl-wire'`, body class
`.site--designed-masthead`) renders `components/NuglMasthead.astro` instead, so a
`navToggle` fact does nothing there. The NUGL designed masthead carries its own
toggle: `button.menu-button.icon-button` with `aria-controls="primary-nav"` and
`data-mobile-menu-toggle`, hidden by default and `display: flex` at ≤680px; the
`nav` is `position: absolute; z-index: 31; display: none` (`.is-open` →
`display: grid`) inside `.nav-inner { position: relative }`. Mirror the source
breakpoints exactly (NUGL: 681–1150 gap 18 / links 13px, ≤680 the panel, not a
scroller; `.nav-end` stays visible) — the class-set diff doesn’t see a missing
toggle, the parity contract’s `site nav z-index` target does.


## The home wire band is NOT the first 12 items — the design interleaves topics (`ln`/`on`/`cn`) (2026-12-26)

A wire feed sorted newest-first is often 12 AI & tech items in a row (no images) —
so `all.slice(0, maxItems)` makes the home band all-text and "images not pulling in".
The source's home band (`Ca`, `excludeCover: fresh_cover.mode === "wire"`) does:

- `ln(list)` — round-robin INTERLEAVE by category (`Map<category, items>`; push the
  n-th of each group per round);
- `on(list)` — one item per category (the first per category = the "radar");
- `cn(list, excludeCover)` — exclude the `on()` items' `publisher_url`s, `radar =
  ln(rest).slice(0,13)`, `news = list.filter(not in radar ∪ on)`;
- home band: `j = cn(w, excludeCover).news` → `k = ln(j)` → `N = k.slice(0, 12)`;
- /news page (`full:true`) — `w.slice(0, 12)` (raw first 12, same as the source).

The built `FeedIsland.astro` now has `interleaveByTopic` / `firstPerTopic` /
`wireMixList` + `wireMix` / `excludeCover` props (WireBand passes both;
`NuglWireHome` sets `excludeCover={coverFeed?.name === wireFeed?.name}`), and the
`WirePanel.astro` radar list uses the same `on()`→`ln()` selection. The source's
section cards are a different shape too: topic = the PUBLISHER (`label`, e.g.
"I Love Growing Marijuana") not `categories[0]`, an absolute date (Dec 1, 2026)
not "25d ago", meta muted 10px, topic `#4d6b1d` 800, border-TOP, padding 22/18
(18/16 is-text), min-height 153, title 18/1.3 margin 8 0 6, summary margin 0 0 10,
source-link `rgb(85,90,80)` 11px.

## The wire feed URL is the design's OWN API, not the brand's subdomain (2026-12-26)

A "feed renders 0 cards / no images" symptom can be the wrong FEED URL. The NUGL
design's home band reads `https://nugl.com/api/v1/wire` (109 items, five balanced
topics), NOT `https://nugl.ai/api/news` (which now serves only `ai`/`international`/
`jamaica`). Point the profile at the wrong one and: the route's `topics` allowlist
filters the aliases out → only one topic survives → `wireMixList(excludeCover)`
consumes it all as radar → 0 cards. Verify the endpoint the source bundle fetches
(resource timing: `performance.getEntriesByType('resource')`) before tuning the
selection. The `/api/v1/wire` shape has no `source_url`/`url` — the article link IS
`publisher_url`; the island's href chain must fall back to it.

## The feed band model is `lib/feed-band-model.ts` — and it has a view switcher (2026-12-26)

The composer is a pure, tested module now (not only the inline script):
`selectWireItems` (interleaved/latest/radar) → `composeBands` (img/text/mixed,
`cols=1` → ONE `flat` band) → `composeFeed` (adds the section lead band
`leadCount`). `tests/feed-band-model.test.ts` pins it. The wire band ships a
segmented **view switcher** (`data-wire-view-switch`, buttons `interleaved`/
`latest`/`radar`, `aria-pressed`, `localStorage['nvoos-forge-wire-view']`) that
calls the island's `__feedVariant(sel)` (re-selects from `__feedRaw`, re-renders,
republishes `__feedAll`). Default from `home.wire.selection` (optional; NUGL home
= interleaved). `FeedIsland` now decouples selection from `wireMix`:
`selection = wireMix ? 'interleaved' : 'latest'`.

## The Shopify product POPUP is the rail endpoint's data, not `/api/v1/products` (2026-12-26)

The rail item opens a full quick-view dialog (`.quick-view-dialog` + `.qv`):
stage with prev/next + garment front/back, colour/size radiogroups, add-to-cart,
buy-now permalink. Its data (variants/colors/sizes/front/back/compare_at_price)
is ONLY on `nugl.com/api/v1/shop/rail` — the `/api/v1/products` feed is lean
(price_min/image). Point the `products` collection at the rail endpoint; the
loader reads both shapes and carries `railQuickViewFields(item)` through
(tests/wp-loader.test.ts). The buy-now link is `<store>/cart/<variant_id>:1`
(the source's `pn()`); the add-to-cart writes `localStorage['nvoos-storefront-cart-v1']`.

## Baselines are ephemeral — seed them from `sites/<name>.verify/`; and use a BUILD pixel baseline for a rebuild (2026-12-26)

`verify-next` warns "no baseline" on text + pixel. Text: `analyze --no-cms --design
--text --write …` into a COPY, lift only `text` (the merge drops `design.chrome.*`
and `bandParity`). Pixel: do NOT ship a source seam for a rebuilt site — with a
source seam `pixel parity` resolves to a BLOCKING gate and fails forever (React
vs Astro is never pixel-identical). Set `verify.pixel.baseline: "build"` and
record a build baseline (`verify --pixel --pixel-baseline`), then commit the PNGs
to `sites/<name>.verify/` — `verify-artifacts/` is gitignored and CI's target is
ephemeral, so the scaffold now copies `sites/<name>.verify/*.png` (pixelSeamDir,
`--pixel-seam`) into `<target>/verify-artifacts/` (unconditional — after the
assets copy, NOT inside `if (managed)`). `tests/pixel-seam.test.ts` pins it.

## The parity contract is the one blocking browser gate — opt in per profile (2026-12-26)

It runs in the deploy scorecard (browser, against the live source) and blocks
the mirror push when `verify.gates["parity contract"] = "gate"` AND the
scorecard prints `  ✗ parity contract` — `forge-sites.yml` greps for that line
after the `tee` and exits the site's subshell (never the whole loop). Other
scorecard gates stay advisory (`|| echo`). Don't make every gate blocking: a
missing Chromium or a stale screenshot baseline must not stall a real deploy.

## A same-origin `/api/...` asset is a 404 unless a generated route answers it — `forge compose` now says so (2026-12-26)

`checkSameOriginApiAssets` (`assets.unknown-api-asset`, error) scans the built
HTML's ASSET contexts (img/source/video/link-icon/meta-image/CSS url()/srcset —
script bodies dropped, `<a href>` skipped) for root-relative `/api/...` values
and flags any path with no answering route: a declared media endpoint
(`profile.media.endpoints[].path`), a declared feed (`/api/feed/<name>`), a
forge-owned runtime route (`/api/health`, `/api/revalidate`, `/api/forms/submit`,
`/api/preview`, `/api/manage/*`, `/api/gate`), or a `nvoos-commerce/v1` proxy
route on a managed profile (`/api/products`, `/api/auth/…`, `/api/globals/…`, …).
It caught the deployed `/shop/` cut-out path (`/api/v1/shop/cutout`) the moment
it ran. The products-api loader also warns at build time
(`undeclaredApiImagePaths` in `wp-loader.ts`) when the feed hands back an
`/api/...` `front`/`back`/colour image with no matching endpoint — the generated
`content.config.ts` passes the declared paths as `mediaEndpoints` (absent →
byte-identical). Fix by declaring `media.endpoints` (Proposal 229 §8.45).
