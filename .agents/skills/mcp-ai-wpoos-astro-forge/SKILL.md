---
name: mcp-ai-wpoos-astro-forge
description: "Ops guide for the NV oOS Astro Forge: the WP→Astro frontend generator in examples/nvoos-astro-forge (scaffold CLI, templates, loaders, sanitizer, CI gate). Use when forging a frontend, adding a template or collection, debugging the e2e gate, extending the wc/v3 Woo loader and MCP tools, running the design-rebuild loop (design block, contrast audit, verify), working the forms bridge, or curating CMS media (media manifest, EditorialBand, imagery)."
---

# NV oOS Astro Forge — ops guide (Proposal 096 Phase 0)

## What this is

The generator that turns a WordPress/WooCommerce site into a native **Astro 7**
headless frontend. WordPress stays the CMS; the generated project pulls
content through an Astro **content-layer loader** at build time (freshness =
webhook → rebuild, never runtime fetches), renders sanitized HTML, and ships
SEO-complete static output. Pilot customer: a WooCommerce storefront — its
design language was already extracted via Proposal 098 (see the customer
notes below). Full context: `docs/project/proposals/096-astro-forge-wp-generator-mcp-proposal.md`
(+ `-implementation-plan.md`, `-research.md`).

## Architecture decisions (do NOT re-litigate)

- **Content-layer loaders, not materialized content files** — `content_materialize` stays opt-in (096 §2.3). When it IS opted in, snapshot **while the CMS is live**: `forge materialize <profile> --from-wp` drives the production loader, because `--from <build>` needs a `dist/server` store a `static` runtime never has. Details: `reference/cms-removal-materialized-content.md`.
- **REST-first**: `wp/v2` + `wc/v3`, **never WPGraphQL**. `_fields` pruning + `_embed` are the anti-N+1 discipline.
- **Sanitization is mandatory, versioned, allowlisted, never a passthrough** — all WordPress HTML passes `lib/sanitize.ts` before `set:html` (096 §2.4). Legacy TagDiv/WPBakery shortcodes normalize in `lib/shortcodes.ts` first — never strip their base64 attributes (`reference/legacy-page-builder-shortcodes.md`).
- **No plaintext credentials** — auth comes from `.env` (`WP_APPLICATION_USER`/`WP_APPLICATION_PASSWORD`), never from the profile or the generated repo. SSRF-safe by construction: the CLI consumes operator-written site profiles only (the open-world fetch surface is the `/mcp` `design_analyze` guard, Proposal 098).
- **Never silent truncation** — `fetchAll` returns `truncated: true`, the loader warns, entries carry the flag, pages show a notice.
- **Built assets never ship** — the scaffold's gitignore gate guarantees `dist/` + `.astro/` are ignored in the customer repo.

## File map

| Path | Role |
|---|---|
| `lib/types.ts` | `SiteProfile` / `WpCollection` contracts |
| `lib/wp-client.ts` | WP REST client — `X-WP-TotalPages` pagination, typed `WpClientError` codes |
| `lib/wp-loader.ts` | Astro 7 content-layer loader (`createWpLoader`) |
| `lib/sanitize.ts` | `SANITIZE_VERSION` + allowlist + `sanitizeHtml()` |
| `lib/shortcodes.ts` | Legacy TagDiv/WPBakery shortcode normalizer (`reference/legacy-page-builder-shortcodes.md`) |
| `lib/scaffold.ts` | Template copy, FORGE-marker rewrite, manifest, gates, preset surfaces, agent stubs. The `FORGE:tokens` span is REPLACED from `DEFAULT_TOKENS`, so a template token missing from that map is deleted — see `reference/token-span-contract.md` |
| `lib/presets.ts` | 104 §4.3 presets (8) — descriptors, `suggestPreset()`, `applyPresetToProfile()`; Places + migration (incl. interactive atlas, PMTiles hosting, CSP): `reference/places-preset.md`; generated-UI editing/harnesses: `reference/places-ui-editing.md` |
| `lib/vault.ts` | Phase 3.1 credential store — AES-256-GCM per-entry (`~/.nvoos-forge/vault.json`), `NVOOS_FORGE_VAULT_KEY` passphrase, plaintext opt-in, `maskSecret` |
| `lib/sites.ts` | Phase 3.4 multi-site registry (`sites.json`) — named profile refs + default flag |
| `lib/github.ts` | Phase 3.2 octokit deploy — private-by-default repo create, git-data commit/push, sanitized errors |
| `lib/deploy-config.ts` | Phase 3.3 generated pipeline — deploy.yml/rebuild.yml + fail-closed `verify-dispatch.mjs` |
| `lib/wizard.ts` | Phase 4 setup_wizard — analyze → register → scaffold → build → git init → pipeline |
| `lib/content-scan.ts` | §3.3 content audit scanner (htmlparser2 — embeds/alt/hosts/shortcode artifacts + unprocessed brackets) |
| `lib/tracking.ts` | 130 tracker detector — vendor fingerprint table, HTML signals, optional Playwright probe (requests + globals + cookie NAMES), report → profile draft, CSP host derivation |
| `lib/tracking-audit.ts` | 130 `verify --tracking` gate — consent ordering, verification token/file presence, deferred static-HTML purity, purchase ownership, CSP superset/stale |
| `lib/seo-audit.ts` | 131 `verify --seo` gate — double-branded titles, robots, canonical, OG/Twitter, JSON-LD graph, html lang |
| `lib/redirects.ts` | 096 §3.3 + 132 redirect-map generator — URL-structure 301s merged beneath the bridge's stored Redirection/Rank Math rules (rebuild wins conflicts), fail-soft |
| `lib/animations.ts` | 142 animated-effect inventory — `@keyframes` + library signatures, `document.getAnimations()` probe (rest/50%/bottom), planner (finite/safe → scoped CSS; infinite/JS/non-band → deferred), diff |
| `lib/ssrf.ts` | URL guard — private/literal-range refusal, registry allowlist + `NVOOS_FORGE_OPEN_ANALYZE` opt-in, CLI-only loopback exemption |
| `lib/vision.ts` | 118 §1 optional vision layer — OpenAI-compatible chat-completions, DATA-URL images in the body, fail-soft `{ok}` outcomes |
| `lib/capture.ts` | 118 §2 screenshot contract — `NVOOS_FORGE_CAPTURE_URL` endpoint or dropped `verify-artifacts/` files (browser-free) |
| `lib/project-files.ts` | Shared source collector for pushes (CLI deploy + `github_commit` tool) |
| `mcp/` | Phase 4 MCP surface (095 dual-era pattern): single-source `registry.ts` (zod + annotations + write flags; router/full modes), `bff.ts` (rate limit → Host/Origin → fail-closed write auth), `stdio.ts`, 7 tool slices |
| `scripts/forge-mcp.mjs` | MCP Streamable HTTP entry (`FORGE_MCP_PORT`, default 8472) |
| `server.json` | 061-pattern MCP registry metadata (`io.github.nvdigitalsolutions/nvoos-astro-forge`) — NOT in the npm `files` |
| `scripts/forge.mjs` | CLI on **commander** + **@clack/prompts** (104 §4.3) — `analyze`, `wizard [--preset …]`, `site`, `vault`, `deploy-config`, `deploy`, scaffold (`--preset`, `--no-agents`); plain JS, Node ≥ 22.6 native TS type stripping |
| `scripts/wp-fixture-server.mjs` | Hermetic wp/v2 + wc/v3 wire fixture — the Phase 0 CI stand-in for WordPress Playground (single-product detail routes for the Q4 SSR path) |
| `scripts/builtin-template.mjs` | Test fixture generator (nested `main/templates/blog/` tree with a REAL loader) |
| `templates/blog/` | The production template (posts/pages, canonical + JSON-LD, sitemap/robots, `--forge-*` tokens) + the 104 additions: `src/lib/theme/` (runtime theme module port), `src/copy/` (typed copy tables), `src/lib/seo.ts` (kind-typed JSON-LD), `src/styles/tokens-tailwind.css` (Tailwind v4 bridge, unused by default), the inert `src/pages/products/_ssr/[...slug].astro` (Q4 on-demand route) and `src/pages/_og/[slug].png.ts` (Q5 OG cards) |
| `tests/` | `wp-client` / `sanitize` / `wp-loader` / `scaffold` unit suites + `forge-e2e.test.ts` (exit gate) |
| `.github/workflows/astro-forge.yml` | CI: typecheck + unit + e2e on Node 24 (Astro 7 needs ≥ 22.23.4 — the runner's latest 22.x is one patch short) |

## Dev loop (hermetic — no live site needed)

```sh
cd examples/nvoos-astro-forge
npm install
npm test                 # 215 unit tests (client, sanitizer, loader, scaffold, presets, theme, seo, copy, …)
npm run typecheck
npm run test:e2e         # exit gate: fixture WP → scaffold → npm install → astro check + build → HTML asserts (~3 min, registry access for the generated projects' installs)
node scripts/wp-fixture-server.mjs   # :8473 — real wp/v2 wire shapes
node scripts/forge.mjs site.json --target ./out --check   # live source check (root doc + per-collection size-vs-cap)
node scripts/forge.mjs site.json --target ./out           # scaffold the project
```

## Forging a customer site (the standard loop)

1. Write `site.json` (operator allowlist): `{ url, name, collections: [{ slug, restBase, fields, embed, perPage, maxPages }] }`.
2. `--check` first — a build must never silently truncate.
3. Scaffold → `cd <target> && npm install && npm run build` with `ASTRO_SITE` set.
4. Design language (098 `design_theme` output) applies over the template's `--forge-*` tokens in `src/styles/global.css` — content is re-themed, never re-cloned.
5. Template CSS edits after the fact: `forge tokens <profile> --target <dir>`
   re-applies the token block in place (`--check` reports drift). Copying a
   template `global.css` over the project wipes the block, and only the scaffold
   pipeline rewrites it — see `reference/flatsome-and-outline-rebuild.md`.

Pick a preset with `--preset <name>` (8; Places + migration + interactive
atlas: `reference/places-preset.md`). The wizard suggests — Woo → `storefront`,
`mcp_ai_place` → `places`.

## Gated sources — maintenance / coming-soon / staging auth (152, shipped 2026-11-20)

The forge fetches two planes: `wp/v2` (Application Password) and the RENDERED
HTML (a `wp-login.php` **session**). An Application Password cannot log into
`wp-login.php`, so a pre-launch site that answers `503 + Retry-After` (or a
`200` holding page) on HTML while `/wp-json/` stays open used to skip the design
pass with a warning and scaffold the coming-soon page. Now:

- **`lib/gate.ts`** — `openGate(profile)` probes, logs in once (or takes a
  cookie/storageState/bypass token), and installs a **host-scoped** global
  fetch wrapper plus the Playwright cookies (`gateContextOptions()`).
  `gate.blocked` is the verdict; `gate.close()` uninstalls.
- **Credentials as variables** (env → vault → prompt, never the profile or the
  generated repo): `WP_GATE_USERNAME` / `WP_GATE_PASSWORD`, `WP_GATE_COOKIE`,
  `WP_GATE_STORAGE_STATE`, `WP_GATE_QUERY`, `WP_GATE_HEADERS_JSON`,
  `CF_ACCESS_CLIENT_ID` / `_SECRET`, `WP_GATE_HTTP_AUTH`.
- **`forge gate <profile>`** diagnoses (exit `3` gated, `4` edge-auth, `5`
  rate-limited); `--login [--vault]` stores the credential encrypted. `analyze`
  **refuses** a blocked source (`--allow-blocked` overrides); the wizard never
  allows it; MCP gains the read-only `gate_probe` and `design_apply` fails
  closed with the remediation ladder. **`forge gate-install --target <dir>
  --mode coming_soon`** retrofits the gate onto an existing project (gate
  artifacts, `middleware` adapter switch, deploy-tree sync, manifest hash) and
  **`forge gate-link --target <dir> --site <origin>`** mints an operator
  `?nvoos-gate=` bypass URL — see
  [reference/proposal-165-publication-gate.md](reference/proposal-165-publication-gate.md).
- **The bridge corroborates the probe (P4).** Every probe also asks
  `GET /wp-json/nvoos-forge/v1/gate` on the **forge bridge** plugin (v0.3.4).
  A `404` means the plugin is absent; a JSON verdict (`maintenance`, `mode`,
  `plugin`, `checkedAt`) turns an `open` **anonymous** HTML read into `gated` —
  the cached-anonymous-page case HTML alone cannot distinguish. The bridge
  reports the site's **anonymous** mode, so it must never downgrade an
  authenticated read (a real login unlocks what the anonymous visitor sees).
- **Never** spoof a crawler UA, solve a JS challenge, forge a cookie, or
  disable a production gate to make a build pass.

Full contract, the probe classification table, the bridge route, the fixture's
`WP_FIXTURE_GATE` / `WP_FIXTURE_BRIDGE_GATE` modes and the implementation
gotchas (async spawn vs an in-process fixture; `process.exit()` →
`0xC0000409`; `<const T>` for `gateContextOptions`):
[`reference/gated-sources.md`](reference/gated-sources.md).

## The exit gate (CI-enforced)

`tests/forge-e2e.test.ts` boots the fixture server on an ephemeral port,
scaffolds the **production** template, `npm install`s the generated project,
runs `astro check` + `astro build`, then asserts on `dist/`: posts/pages
rendered, `alert`/`onerror`/`javascript:` count = 0 in the xss-trap post,
allowlisted embeds survive, canonical + `BlogPosting` JSON-LD + sitemap/robots
wired. The 104 extensions assert the agent stubs, copy tables, `lib/seo.ts`,
the theme module and the byte-identical `tokens-tailwind.css`, run the
**minimal preset** through its own install + `astro check` + build, and run
the **SSR variant** (Q4/Q5: `--render ssr` + `--og-images`) through
install + check + build, then serve `dist/server/entry.mjs` and assert the
live PDP (200 + `Product` JSON-LD + cache header, 301 slug convergence,
404) and the built OG cards. The wizard run exercises the non-TTY
`suggestPreset` path. The workflow runs on
`paths: examples/nvoos-astro-forge/**`.

**Template CSS pins are part of the gate.** The CSS assertions read the
**minified** `dist/_astro/*.css` and pin exact values — the logo-cloud band,
for instance, asserts `grid-template-columns: repeat(6, minmax(0, 1fr))` plus
`.ds-logos img { … height: 72px; object-fit: contain }`. So a change to
`templates/blog/src/styles/global.css` that touches a pinned rule must update
`tests/forge-e2e.test.ts` **in the same PR**, and the regex must be checked
against a real build's output first — minifiers rewrite the spacing
(`grep -o '\.ds-logos[^}]*}' dist/_astro/*.css` in a forged project). #7771
merged with that check red, which left `alpha-working`'s gate failing on a
CSS-only PR and forced a second PR to repair it: a merged PR cannot be
reopened, so re-base the fix onto `alpha-working` instead of pushing to the
old branch.

## Hand-deploy + verification (read before measuring a live site)

The operator loop (fresh target → build with a new `FORGE_BUILD_ID` →
`sync-deploy-tree` → `verify-deploy-tree` → mirror-push), the **measure-only-
when-settled** rule, the cascade-elimination order and the shell/PR traps live in
[`reference/hand-deploy-and-verification.md`](reference/hand-deploy-and-verification.md).

The two that cost the most time:

- **A fresh deploy lies for ~2 seconds.** The per-band CSS is INLINE (lands with
  the HTML) while global rules sit in the external bundle. Measure before it
  applies and `justify-content` reads `flow-start`, custom props read empty and
  `background-size` reads `auto` — all false. Poll the build id, wait ~1 s, then
  measure. Grep the minified bundle with quotes OFF (`[style*=…]`).
- **Never drop a measured colour to "fix" contrast without the element's own
  surface.** Inheriting the band ink turned 4.10:1 into 1.75:1 on a card band;
  a panel's declared ink is the one safe fallback.
- **A gate hides a 500 as a 200.** Anonymous URLs on a `coming_soon` site all
  answer 200 + `noindex`; test the broken route signed-in or with the gate
  `mode` set to `off`
  ([`reference/server-build-rendering.md`](reference/server-build-rendering.md)).
- **Incremental builds are opt-in and key-sensitive.** The profile flag, the
  `cacheKey` contract (related data, facets, pagination slices, clock pages),
  the concurrency/cache-dir traps and the two-build verification loop live in
  [`reference/incremental-builds.md`](reference/incremental-builds.md).

## Gotchas (each cost a fix — do not re-hit)

The **full list** lives in [`reference/gotchas.md`](reference/gotchas.md) (split
out 2026-11-11 to keep this file under Zed's ~100 KB skill-load limit). Read it
before touching the CLI, the scaffold or the sanitizer. The highest-traffic ones:

- **A CMS can answer a missing upload with `200 text/html`** — a maintenance or
  soft-404 handler returns an HTML page for a deleted file. A media proxy that
  forwards status + content-type caches that page as the image and every
  thumbnail for the record breaks (browsers refuse HTML under `nosniff`).
  Validate the content type and return a placeholder.
- **An undefined `--forge-space-*` step invalidates the whole declaration** —
  `margin-block: var(--forge-space-5) var(--forge-space-2)` computes to `0`
  when either is missing, so legacy sub-headings collapse. Declare the numeric
  steps in the template's `FORGE:tokens` span **and** in `DEFAULT_TOKENS`
  (`tokens_apply` replaces the span).

- **e2e CSS asserts pin the minified template CSS** — changing a `global.css`
  rule the gate asserts (grid tracks, the logo box, the call button) means
  updating the matching `forge-e2e.test.ts` regex in the same PR, or
  `alpha-working` goes red on an otherwise-clean merge.
- **Astro 7 spread params are flat slash-joined strings, NOT arrays** —
  `params: { parts: '1/slug' }`, never `['1','slug']`.
- **In `output: 'server'`, `getStaticPaths` never runs for an on-demand route**
  — the page renders with `Astro.props` empty and 500s while `astro check`
  stays green (every ECA activity URL, 2026-11-30). Use `prerender = true` or
  `Astro.params` ([`reference/server-build-rendering.md`](reference/server-build-rendering.md)).
- **A sitemap must match the route shape** — `canonicalPath: 'slug'`
  collections serve `/<base>/<slug>/`; an id-shaped sitemap entry is a 404 for
  crawlers.
- **`forge.mjs` is plain JS** — `.mjs` gets no type stripping; `import type` and
  inline `type` specifiers are syntax errors there.
- **`scaffold()` stages beside the target and renames in** — the Windows
  `EPERM … forge-tmp-… -> <target>` on a fresh checkout is a retry, never a
  reason to delete the staging dir.
- **`--overwrite` re-scaffold is destructive** — it removes the target including
  `node_modules`.
- **Node strip-only mode bans parameter properties, enums and namespaces.**
- **A builder's numeric spacing scale is not a ladder** — `margin-four-bottom` is
  7.8px on an icon and 21.6px on a paragraph. Measure the computed box
  (`bandFacts[id].box`); never guess the class name's value.
- **The Bootstrap grid is coupled** — `.container-fluid`'s side padding and
  `.row`'s negative margin only work as a pair; restating one shrinks the band.
- **The sanitizer allows attributes PER TAG** — `class` must be listed for the
  tag or the builder's styles vanish (headings were missing it until 2026-11-11).
- **Vendor utilities and the accordion `display:none` are DATA now** — never
  re-introduce them into `global.css`; they come from `bands.ts` +
  `bandFacts[id].hidden`. The CLOSED state is data; REOPENING it is behaviour —
  `BuilderAccordion.astro` enhances `[data-accordion]` groups so the toggle,
  exclusivity and aria state are restored without the vendor's JS or icon font.
  Per the APG accordion pattern the panel `role=region` is OPTIONAL and is
  skipped past ~6 panels (landmark proliferation), which covers
  virtuallyjamaica's 8.
- **The accordion icon must stay inline in EVERY state.** `a:hover i` once
  shared the control's declaration block, so `display:block` landed on the
  `<i>` as soon as the pointer entered a row: a block icon takes the content
  width and the title grew 50px → 64px mid-hover. The icon's `display` is now
  stated for both the resting and the `:hover` selector; the control rule also
  uses `color:inherit` rather than naming the accent.
- **Text ink is a measured fact** (`BandTypeFact.color`, emitted as
  `[data-section-id] hN{color:…}` and `--ds-title-color`). A builder writes
  per-element colour as inline `style="… !important"` and sanitisation drops
  every `style` attribute, so this is the only surviving copy — without it a
  title inherited the template accent (virtuallyjamaica: `#fe6c61` for a
  `#262626` source).
- **A control's resting decoration is measured, not inferred**
  (`REST_PAINT_PROPERTIES` / `REST_LAYOUT_PROPERTIES` in `lib/interactions.ts`):
  `text-decoration-line` is emitted even when it is `none`, because the UA
  default for `a[href]` is UNDERLINE — omitting it drew a line through every
  builder CTA. A control that PAINTS (a fill or a drawn border) also carries
  `display` and `font-size`; a bare text link never does (freezing its size
  would pin responsive copy).
- **The class-coverage audit must include the page's inline `<style>`** and treat
  `[class~=…]`/`[class*=…]` as coverage, or correctly-styled bands read as missing.
- **Check the element EXISTS in the build before fixing its CSS.** A
  component-class fix is a silent no-op on a raw-HTML site: `grep -c
  'class="ds-title' dist/*.html` before touching the `.ds-title` rules. Per-
  element type on those bands is a CLASS BOX FACT (`bandFacts[id].box`), not
  `design.elementCss`, and `bandBoxCss`'s `.post-body .section-content .col .x`
  selector is a five-class specificity floor no reordering can beat.
- **`profile.url` is not always the rebuild.** A "detached" site can still have
  its URL pointing at live WordPress while a preview host serves the Astro
  build — check for `wp-content` / `<meta name="forge-build">` before deciding
  that a re-measure is circular.
- **`sites/` is enumerated as site profiles**, so an artefact parked there is
  scaffolded as a site and fails `assertProfile`. `forge compare` specs live in
  `compare/<site>.json`.
- **A designed page still owes the heading contract.** A card-grid `h3` under
  the page `h1` is an `h1→h3` skip (error), and a banded home with no page
  heading has no `<h1>` at all — add a visually-hidden `h2` before the grid
  and an `<h1>` for the home. `verify --minimal` PASSES anyway (advisory), so
  read the advisory lines: they name the page and the reason. Re-scaffold the
  temp target after any template edit (`forge` copies the template; a stale
  copy builds the old component), and `rm -rf dist node_modules/.astro` if a
  killed build leaves the image cache with a JSON syntax error.

## Visual review + the ECA surface

The two-pass screenshot protocol and the ECA page invariants moved to
[`reference/visual-review-and-eca-surface.md`](reference/visual-review-and-eca-surface.md)
to stay under the skill load limit. Read it before reviewing a forged page
or adding an ECA route.

**Feed/list parity — read the design's algorithm, don't invent one.**
[`reference/feed-band-composition.md`](reference/feed-band-composition.md)
has the design's `Sa()` (wire band) and `pi()` (section feed, lead band) band
composition, the filtered-list traps (filter the FULL list then slice; no
`features >= 1` guard), the `--cols` CSS contract, and how to verify with the
band count/kinds + `gridTemplateColumns` (420px) + the count line. The
gotchas file also records the schema-transform `override` drop, the empty
static pages, the products-api facet labels and the inert sort handler.

### `forge review` — per-band UX/UI + motion (Proposal 228, shipped 2026-12-23)

The NUGL deploy (226) passed every deterministic gate while looking nothing
like `nugl.com` (cover without image/band, text-only wire cards, missing
shop/store/newsletter bands, unreviewed motion). `forge review` is the
deterministic-plus-vision review that catches that:

```bash
node scripts/forge.mjs review sites/<name>.json --target <proj> \
  [--source <url>] [--viewports desktop,mobile] [--motion] \
  [--baseline prev-review.json] [--strict --min-score 0.7] [--no-capture]
```

Stages (each fail-soft): **structural** (expected bands from `review.bands[]`
or `design.outline`; `band-missing` / `band-no-media` / `heading-order` —
**no model, no browser**, a client-rendered feed island is deferred to the
capture not called no-media from raw HTML), **capture** (`clipSelector`
band crops per viewport, `captureMotionFrame` rest/mid-scroll), **rubric**
(`visionRubric`: 8 criteria × levels 0-3, named defects), **motion**
(`motionVerdict`: source animates vs build static, WCAG reduced-motion).
`review.json` + `review.md` in `<target>/review-artifacts/`. Advisory by
default; `--strict` exits 1 on a structural fail or a band below the bar.
The `review` block on the profile (`bands[]` with `selector` + `media`,
`viewports`, `motion`) is the hand-designed page's inventory — after
designing the home, list its bands or nothing gets coverage-checked.

## Template contract (FORGE markers)

`templates/blog/src/content.config.ts` carries line-anchored markers:
`// FORGE:site` … `// FORGE:collections-end`. `scaffold()` replaces that span
with env-driven `siteUrl` (`import.meta.env.WP_SITE_URL ?? '<profile url>'`),
the auth block, one `WpCollection` literal per profile collection, and the
`export const collections` block. Everything outside the span (imports,
`defineCollection` wiring) belongs to the template author. `nvoos.json`
(manifest v1: generator/url/generatedAt/collections) marks a forge project —
it is both the idempotency marker and the clobber guard.

## Customer design-language notes (feed into the forge)

From the 098 pipeline for the pilot customer (a WooCommerce storefront):

- Extracted design language: accent `#720eec` (Woo `--wc-primary`), surface
  `#ffffff`, body text `#7a7a7a`, type MuseoSansRounded/Oswald — theme name
  `pilot`. **WCAG flag:** body `#7a7a7a` on white = 4.29:1 (fails AA); the
  customer's unassigned pool has `#555555` (7.8:1) as the one-token fix — a
  ready upsell during the rebuild.
- Forge today: posts/pages collections can be forged live against the
  customer's site. Woo products need Phase 1's `wc/v3` collection.
- **Runtime theming port target (104 §4.2):** `templates/blog/src/lib/theme/`
  is the canonical port of the velocity theme module (`theme.ts` +
  `registry.ts`, pure — no Astro imports). The boot script + toggle land in
  the template layout when runtime theming ships (104 Q4 define-only); the
  forge registry variant derives brand themes from the template's own
  `--forge-*` token block, mirroring how velocity derives them from the
  generated ADS bundle.
- Keep the customer's name and URL out of skills and generated code — the
  design tokens alone are the deliverable (the 098 recreation loop is
  concept-adaptation, never cloning).


## Proposal 114 — design rebuild (shipped 2026-11-05)

Moved to [`reference/proposal-114-design-rebuild.md`](reference/proposal-114-design-rebuild.md)
— the design-language extraction, wireframes, section plan, build order and
gotchas for a measured-source rebuild. Read it before rebuilding a site; the
§3.9 form-bridge note follows.

## Proposal 114 §3.9 — form bridge P7 (shipped 2026-11-05)

Moved to [`reference/form-bridge.md`](reference/form-bridge.md) — content unchanged
(split out 2026-11-17 to keep this file under Zed's load limit).

**Since 1.2.26 the ladder is shared code** — `lib/forms-core` (MIT); see
[`reference/form-bridge.md`](reference/form-bridge.md) (Proposal 171 + verdict
parity).

## Proposal 165 — the publication gate (managed tier)

A forged managed site can mimic Elementor: the public sees a holding page, a
signed-in manager sees the real site. Two modules, two questions — `lib/gate.ts`
is how the FORGE enters a gated source; `lib/gate-publish.ts` + `lib/gate-runtime.ts`
are how the BUILT site behaves while the CMS is gated. `gate.generated.json` is
always emitted (it is the runtime boot state), `trust: bridge` refuses to gate on
HTML inference alone, and a gate page stripped from the build falls back to a
built-in copy rather than 500.

Full contract, the `honor` policy, the session HMAC recipe and the artifact rules:
[`reference/proposal-165-publication-gate.md`](reference/proposal-165-publication-gate.md).

**Triage: a live forged site shows the "Coming soon" page (not a build bug).**
The holding page is served by the publication gate, which mirrors the CMS's
anonymous mode — check the two surfaces before touching the build:

- `curl -sI https://<site>/` → the response carries `x-nvoos-gate: coming-soon`
  (or `maintenance`). That header alone proves the gate is honoured.
- `curl -s https://<cms>/wp-json/nvoos-forge/v1/gate` → `{maintenance, mode,
  plugin, checkedAt}`. `mode: coming_soon` + `plugin: elementor` means
  **Elementor → Tools → Maintenance Mode** is set on the CMS (option
  `elementor_maintenance_mode_mode` + a non-zero template id) — the gate
  detects it, it does not set it. Turn Elementor maintenance mode **Off** to
  publish (the managed app polls and serves the real site within the interval).
- **Preview without un-gating:** `?nvoos-gate=<token>` — mint with
  `node scripts/forge.mjs gate-link --site https://<site> [--ttl 3600]` on a
  host that carries the signing secret (`NVOOS_FORGE_GATE_SECRET`, or
  `--secret-file`, or `--target <dir>` with `.forge-gate-secret`). The token is
  HMAC-signed with the **deployed** app's secret, so a local `tmp/*/.forge-gate-secret`
  from an old build cannot mint a valid link for production — a 403 from the
  gate means the wrong secret, not a wrong URL. A bypass or manager session
  serves the real site with `x-nvoos-gate: bypass-*` and no-store/noindex.

**A prerendered page only answers at its slashed URL** (since 2026-11-26,
#8330). `build.format 'directory'` writes `dist/client/<slug>/index.html` and
nothing else, so `/about-us` matched no route and 404'd on a managed build —
while WordPress 301s that exact form, so every legacy inbound link broke.
`createStatic` now probes `<path>/index.html` and 301s to it, query preserved.
Recognise it by: `/about-us/` = 200 and `/about-us` = 404 for the SAME document,
with SSR routes (`/manage`, `/api/*`) unaffected. A live page that 404s is worth
re-checking with the slash before suspecting content, the gate or the build.

## Manage sign-in (Proposal 165, hardened 2026-11-26)

`/manage` has three doors and five failure codes; the code names the layer.
Read `?error=` before touching the credential.

| Code | Meaning |
|---|---|
| `config` | no signing key (env, or the provisioned `.forge-gate-secret`) |
| `origin` | browser Origin not accepted — proxy Host rewrite vs `security.checkOrigin` |
| `credentials` | WordPress rejected the credential |
| `permission` | authenticated, but no `edit_posts` / `manage_astro` |
| `upstream` | the CMS did not answer in time |

Doors, the key-provisioning rule, the `allowedDomains` + `x-forwarded-host` fix
and why the bridge needs no new endpoint:
[`reference/manage-sign-in.md`](reference/manage-sign-in.md).

Account-password sign-in needs the `wordpress_test_cookie` handshake, BOTH
auth cookies and a 3xx (never a cookie) to count as success; and a merge is not
a deploy — `push` builds previews only
([`reference/manage-sign-in.md`](reference/manage-sign-in.md)).

## Shared-mirror deploy (branch per site, 2026-11-06)

Moved to [`reference/shared-mirror-deploy.md`](reference/shared-mirror-deploy.md)
(content unchanged; split out 2026-11-26 to keep this file under Zed
load limit).

## CI cannot reach the CMS behind a bot-protection edge (2026-12-09)

GitHub runners egress from datacenter ranges, and Cloudflare Managed
Challenge / Bot Fight Mode answers `/wp-json/*` with an HTML interstitial and
**403** — even with the browser User-Agent `wp-client` sends. `wp-client` now
raises `wp_edge_challenge` for that instead of blaming the credentials. Two
related traps: `WP_SITE_URL` must be the **CMS** origin (a profile whose `url`
is the public host builds against a host with no `/wp-json`), and
`VELOCITY_MIRROR_TOKEN` is the secret that is usually missing from the repo.

[`reference/ci-build-reachability.md`](reference/ci-build-reachability.md)

## Build-time load discipline (2026-12-09)

A build is a burst of authenticated REST calls, and `AbortSignal.timeout()`
cancels the **client**, not the PHP request. Two builds aborted at 15 s left
~300 s `variations` requests running, exhausted the FPM pool and MySQL
connections, and took a CMS to load 100. Diagnose before retrying; raise
`WP_FETCH_TIMEOUT_MS` instead of accepting a short default; one build at a time.
A managed (SSR) site does not need a rebuild for content at all.

[`reference/build-load-discipline.md`](reference/build-load-discipline.md)

## PDP media, thumbnails and swatches (2026-12-09)

Gallery = media inventory (parented to the product, ≥1200 px, non-square);
thumbs = per-colour variation images; swatch hex = a hardcoded map where an
unknown colour renders grey.

[`reference/pdp-media-and-swatches.md`](reference/pdp-media-and-swatches.md)

## Proposal 135 — two-tier deploy + domain topology (2026-11-09)

Full notes: `reference/proposal-135-managed-tier.md`.

- **WordPress is never the public origin.** A profile's `url` is the CMS host
  (`https://cms.client.com`); the public site is `ASTRO_SITE`
  (`https://client.com`). Set `WP_HOME`/`WP_SITEURL` to the CMS host.
- **`deploy.runtime`** — `static` (default) or `managed`; flows to
  `deploy-config` → `mirror-push` and a per-branch `deploy.json`. Managed
  **fails closed** without `server.js`, and implies SSR.
- Managed ships **endpoint proxy routes**, not `src/fetch.ts` (a custom fetch
  handler makes Astro skip sessions/actions/middleware/cache).
- `Astro.cache.set` only behind the generated `MANAGED` flag; bridge tags are
  `collection` + `collection:<id>`; `nvoos-forge-bridge` posts them to
  `/api/revalidate`. Preview branches (`preview: true`) + `NVOOS_FORGE_SMOKE`.
- **Phase 5 shipped:** `nvoos_forge_local` CPT + `/nvoos-commerce/v1/local`,
  forge `source: 'local'` (slug-authoritative, `restBase` optional, `optional`
  degrades), `/api/preview` (token → host-only cookie) and `/preview/<slug>/`
  (SSR, `noindex`, `no-store`, managed only). Preview tokens are
  **bridge-verified, frontend-transported** — never put the key on the frontend.
- **`/manage` is not bundled into the template** (the bridge is proprietary and
  the template is a separate distribution). Editors use the CMS page.
- Scaffold hazards fixed: the drift manifest must be hashed AFTER the managed
  rewrite (`writeGeneratedManifest`, step 3g); an omitted `frontPage` vanishes
  from `nvoos.json` and breaks `astro check` (emit `''`); an emitted `.astro`
  file must open with `---`. Remaining: live collections (2c).


## Proposal 115 — inventory, wireframes, responsive (2026-11-06)

The forge rebuilds the source site COMPLETELY: a full page inventory
(sitemap index + homepage links + optional Wayback CDX), site-shape
recognition (one-pager vs multi-page vs hybrid + nav-anchor
reconciliation), per-page wireframes for pages the REST collections do
not cover (captured from rendered HTML, or content-first placeholders for
dead URLs), and responsive recognition (css-tree breakpoints +
per-breakpoint grid columns).

- **CLI:** `forge analyze <url> --inventory [--wayback]` and
  `--wireframes` (implies inventory; attaches `profile.inventory` +
  `profile.wireframes`; the `--design` pass feeds its stylesheets to
  breakpoint extraction).
- **Scaffold:** `profile.wireframes` → `src/lib/wireframes.generated.ts` +
  one static `src/pages/<slug>.astro` per wireframe (reserved slugs +
  frontPage skipped with a warning; gated on the template's
  DesignRenderer). `ScaffoldResult.wireframePages`.
- **Adopted deps (forge-package only — never vendored):** `sitemap` v9
  (`parseSitemapIndex`/`parseSitemap` take a **Readable stream** — a
  string throws `xml.on is not a function`; index vs urlset are separate
  parsers), `css-tree` (+ `@types/css-tree`; MediaQueryList preludes
  serialize via `generate()`, NOT `.value`). Build-vs-buy + research:
  `docs/project/proposals/115-forge-inventory-wireframes-responsive-proposal.md`
  (WP2Static/Simply Static = crawl methodology only, their HTML is
  unmaintainable; Crawlee/readability/Trafilatura/wget rejected;
  Wayback CDX = the deleted-page source).
- **Gotchas (each cost a fix 2026-11-06):** `forge.mjs` is plain JS — a TS
  annotation in the analyze flow broke the CLI under node (the e2e caught
  it; unit/esbuild did not). `normalizePath('/')` must early-return before
  the trailing-slash append or it yields `//`. Mixed min/max media queries
  pollute width sets — `max-width` wins, `min-width` is the fallback.
  `.ds-grid` now renders `repeat(var(--ds-cols-*, N), minmax(0, 1fr))` at
  the canonical 1025/767 breakpoints — wireframe columns ride CSS custom
  properties on the grid container (DesignRenderer passes `columns` to
  FeatureGrid/IconList via the `wireframeSections` prop).

## Proposal 116 — learned vocabulary classifier (2026-11-06)

The classifier never enumerates widgets again: unknown `elementor-widget-*`
/ `wp-block-*` names classify as **`content`** (low confidence — slots
merge, the shape ladder decides the kind) instead of being dropped;
`classifyHtml` options gain `widgetRoles`/`blockRoles` overrides that win
over the exported seed dictionaries (`SEEDED_WIDGET_ROLES` /
`SEEDED_BLOCK_ROLES`); `forge analyze --vocabulary` learns per-site — the
`wp/v2/block-types` registry via keyword rules + every widget name on the
rendered homepage — and reports `unknownWidgets`/`unknownBlocks` for the
operator to pin in `profile.vocabulary` (scaffold bakes
`vocabulary.generated.ts`; the renderer merges it). Structured Gutenberg
docs (columns/group re-seeded `container`) now enter the section pipeline
via the container/content gate; a safety ladder pins **the pipeline never
empties a non-empty document** (embed-only posts stay raw text; empty
Elementor scaffolding still drops). Elementor 4.0 atomic output is real
semantic HTML — form extraction + the shape ladder cover it name-free; the
atomic JSON data layer is the documented enrichment path. Research:
`docs/project/proposals/116-forge-learned-vocabulary-proposal.md`.
- **Build-time proxy seam:** hosts with bot protection block datacenter
  egress (jayainc 403s GitHub runners — IP-based, UA alone won't fix it).
  `WP_FETCH_PROXY=http://user:pass@host:port` in the generated project's
  env routes ALL build fetches (content layer + remote image service)
  through an allowlisted proxy via `fetch-proxy.ts` (undici ProxyAgent,
  global dispatcher); unset = no-op, misconfigured = fail-closed build.
  Operator infra: a small allowlisted proxy (or the Cloudways bot-protection
  allowlist when the site is on NV's account).
- **Browser-UA hardening (same session):** `WpClient` sends a
  Chrome-desktop UA by default (`DEFAULT_USER_AGENT`), overridable per
  deploy via `WP_USER_AGENT` (the scaffolded content.config wires it) —
  UA-less requests are a bot-protection trigger on many hosts.
- **Clearing a WAF block is not allowlisting the IP (2026-11-10):** MalCare
  answered the content sync with 403 from both the CI runner and a dev
  machine. The block is only identifiable from the response **body**
  (`Blocked because of Malicious Activities`, reference id) — the status
  alone reads like bad credentials. One unblock let a build through, then
  the NEXT run 403'd again: it needs a permanent IP whitelist.

## Proposal 117 — classifier fidelity + section theming (2026-11-06)

Moved to [`reference/proposal-117-classifier-fidelity.md`](reference/proposal-117-classifier-fidelity.md).

## Proposal 120 — chrome + banded scales (2026-11-06)

Moved to [`reference/proposal-120-chrome-banded-scales.md`](reference/proposal-120-chrome-banded-scales.md): site-chrome extraction and site-node ranking, the banded type/space ladders, full-bleed band layering, accent recovery, and the top-viewport vision methodology.

## Proposal 121 — scroll-behavior pass (2026-11-06)

Moved to [`reference/proposal-121-scroll-behavior.md`](reference/proposal-121-scroll-behavior.md) — the motion-signal walk, emission, and the CSS-minifier gotcha.

## Proposal 142 — animation inventory (2026-11-12)

`analyze --animations` measures the source's animated effects with
`document.getAnimations()` (rest + 50% + bottom scroll) plus static
`@keyframes`/library signatures; `verify --animations` matches the generated
`forge-anim-<hash>` rules on the built page (default **advisory** — a JS runtime
cannot be reproduced by a no-JS template). Finite, layout-safe CSS keyframes on
a band/media/control/title target rebuild as scoped CSS under `prefers-reduced-
motion: no-preference`; infinite motion ships with a page-level **Pause motion**
control (WCAG 2.2.2); JS runtimes (GSAP/Lottie/Rive) and non-band targets are
reported in `MOTION.md`, never vendored. `--animations-pages N` covers sub-pages.
The browser half is pinned hermetically (`tests/animations-browser.test.ts`:
CSS keyframe, WAAPI, IO reveal, and a `scroll(root)`/`cover 10%` round-trip
through the emitter back into Chrome) plus the reduced-motion base state.
**`Animation.rangeStart` is a dictionary, not a string** — `String()` gives
`[object Object]`; see the reference. **REA (`morluto/rea`) is a
reverse-engineering MCP, not an animation library — do not add it to the
package**; it is an operator-side investigation tool only. jayainc records
`verify.gates["animated effects"] = "gate"`. Full contract:
[`reference/animation-inventory.md`](reference/animation-inventory.md).

## Proposal 122 — fidelity round (2026-11-06)

Ten jayainc drift reports fixed in one round (PR #7486): section widths, button
shape, the missing services image, the footer, CTA shape, pins. Full notes:
[`reference/proposal-122-fidelity-round.md`](reference/proposal-122-fidelity-round.md).
The three rules that still bite: **measure is site, not prose** (never a ch-based
`--forge-measure`), **full-bleed centering must use
`margin-left:50%;transform:translateX(-50%)`** (never `100vw - calc`), and motion
keyframes use `translate`/`scale`, never `transform` (it replaces the centering).

## Proposal 123 — chrome typography pass (2026-11-06)

Moved to [`reference/chrome-typography.md`](reference/chrome-typography.md) — content unchanged
(split out 2026-11-17 to keep this file under Zed's load limit).
## Proposal 125 — split hero, webfonts, catalog (2026-11-06)

Moved to [`reference/proposal-125-split-hero-webfonts-catalog.md`](reference/proposal-125-split-hero-webfonts-catalog.md).

## Proposal 126 — cross-pollination with astro-velocity (2026-11-07)

Moved to [`reference/proposal-126-cross-pollination.md`](reference/proposal-126-cross-pollination.md): the image pipeline (`SmartImage` in the design-band components, plain `<img>` for collages/logos, absolute fixture URLs), the DTCG interchange doc (`public/tokens.dtcg.json`, hex-only), and the mobile-overflow fix (header wrap under 767px, stacked-then-responsive collage tracks below 1152px).

## Capture surfaces — tracking, SEO head, stored redirects (130 / 131 / 132)

Three passes close the "capture everything beyond content" gap — notes:
`reference/capture-arc.md`.

- **130** — tracker/consent detection + `verify --tracking`, a consent-first
  rebuild, Report-Only CSP headers.
- **131** — Rank Math / Yoast head fidelity (`composeDocumentTitle`, robots,
  OG/Twitter, JSON-LD `@graph`, sitemap `lastmod` + noindex, `verify --seo`).
- **132** — Redirection / Rank Math rules exported by bridge 0.3.0 and merged
  beneath the rebuild's URL map (`_redirects` projection for Netlify /
  Cloudflare).

## Fidelity gates and measured facts (2026-11-07)

`analyze --geometry` + `verify --geometry`, fact consumption in `verify`,
`rulesInMedia`, and typecheck-as-a-gate. Full notes:
`reference/fidelity-gates.md`.

## Measured chrome + band-list fidelity (2026-11-23)

Three rebuild failures, now rules — full detail in
[`reference/measured-chrome-and-band-fidelity.md`](reference/measured-chrome-and-band-fidelity.md):

- **Chrome surfaces and ink are MEASURED.** `applyChromeSurfaces` overwrites the
  harvest's header/footer surface + dominant ink from the colour pass (a
  transparent header takes the BODY surface); `navInk` must appear in the
  header's ink palette or the palette wins; header CTA pills are measured in the
  browser (`measureHeaderActions` — computed fill/ink/box + `hideMobile`) and
  stored as `profile.chromeActions` so `reconcileHeader` re-applies them.
- **The band list EXCLUDES header/footer chrome.** Elementor renders its
  header/footer templates into the homepage but the REST page body excludes
  them, so counting them made 9 bands where the build renders 7 — and every
  POSITIONAL audit compared band N with band N+2. `allSectionNodes` +
  `collectBands` both skip a band inside `header`/`footer`/`elementor-location-*`.
- **Words may never be lost.** A kind that will not paint a slot cannot be the
  band's kind: `RENDERED_SLOTS` + a <50%-of-source-words check demotes the band
  to its RAW slice (`kind: 'text'` + `html`), and `sectionHasContent` counts
  `section.html` or the demoted band loses its measured box.

## Content, colour and pixel parity gates (2026-11-09)

Three gates close the "words went missing / the colours never applied / the
render drifted" blind spot:

- `verify --text` diffs the build's normalised visible text against the
  `analyze --text` baseline (3-word w-shingles; **coverage of the source** is
  the gate — added copy never fails a rebuild).
- `verify --colors` diffs the COMPUTED background+text per region — chrome AND
  every band — with CIEDE2000 (warn ≥ 3, fail ≥ 6); transparent skipped. A
  band's gradient is a third metric (absent fails, differing warns). INK is a
  PALETTE weighted by rendered glyph area; every ink ≥ 15% of a region's text is
  gated, so a rebuild cannot lose a minority colour. `colors <profile> --write`
  re-records a baseline. See `reference/colour-gate.md`.
- `verify --pixel` diffs deterministic screenshots with pixelmatch's YIQ delta
  **and** SSIM against a recorded baseline (build-vs-build regression) or the
  live source (`--pixel-live`, near-clone work only). Determinism is proven,
  not assumed: `--pixel-baseline` refuses to write when two captures of the
  same build differ.

Mask noisy regions instead of loosening thresholds; never fake the clock (it
can freeze hydration). Full thresholds, extraction rules, the determinism
recipe, measured virtuallyjamaica numbers and the industry basis:
`reference/pixel-and-text-parity.md`.

## Phase roadmap (096 §5) — see reference

The phase-by-phase SHIPPED status moved to `reference/phase-roadmap.md` on
2026-11-10 when this skill hit Zed's load limit; operational rules stay below.

## Proposal 136 — section vocabulary + agent surfaces (2026-11-09)

Six section kinds (`pricing`, `stats`, `steps`, `team`, `marquee`,
`comparison`) decided by STRUCTURAL evidence only — never a class token —
in the fixed order comparison → steps → team → pricing → stats → marquee.
No evidence → the old shape ladder runs unchanged.

`data-section-id` is identity (load-bearing); `data-section` is the kind and
is advisory. `lib/fact-audit.ts` audits the kind, so fixtures without the
attribute now fail the gate — intended.

Also shipped: band-level JSON-LD (`offerCatalogNode` refuses to emit a
partial price catalogue), the `verify --seo --structured` gate (prices
band-scoped, other facts page-scoped), and the agent surfaces (`llms.txt`,
`.md` variants, `MOTION.md`, `presets.json`).

**Never add `FAQPage` or `HowTo`** — Google removed the FAQ rich result on
2026-05-07 (docs deleted 2026-06-15) and HowTo in 2023.

Full notes (kind evidence rules, the ts2304 `semantic.ts` trap, JSON-LD
builder contracts, surface table, deferred work):
`reference/proposal-136-section-vocabulary.md`.

## CSP + client navigation (transferred from velocity, 2026-11-09)

Generated sites use `script-src 'self' 'unsafe-inline'` and the template ships
**no** `ClientRouter` and **no** `client:*` islands — that pair is why the
velocity CSP outage does not affect forge output; keep both from drifting.
Managed/SSR `routeRules`, the orphaned `dist/client` shadow and the hashed-CSP
trap: `reference/csp-client-navigation.md`.

## Builder vocabulary (Proposal 137, 2026-11-09)

The design extractor used to be Elementor-only: any other builder produced
**zero** bands and the build silently degraded (virtuallyjamaica.com —
WPBakery + Brando). `lib/bands.ts` now segments the DOM in three layers —
**adapters** (declarative fingerprints: elementor, wpbakery, divi, beaver,
bricks, gutenberg, oxygen, flatsome, revolution-slider), **semantic** landmarks,
then **VIPS-lite** visual boundaries.

Adding a builder = two data rows (`BUILDER_ADAPTERS` + `WIDGET_PATTERNS`) and a
real-markup fixture; nothing branches on builder identity.

Three rules that cost real debugging: column detection is ORTHOGONAL to band
detection (Brando emits `wpb_column`s with no `vc_row`); prefer the LARGEST
breakpoint (`vc_col-sm-12 vc_col-lg-6` → 50 %, not 100 %); and `design.outline`
is NOT `design.sections` — `sections` drives rendering and band-flow, skeleton
bands there fail the gate.

Full vocabulary table, the three rules in detail, the coverage-signal semantics
(8 → 2 unknowns) and the phases: `reference/builder-vocabulary.md`.

## Render-side bands, per-band gates and the handoff lock (2026-11-10)

Proposal 137 was the ANALYZER half. The virtuallyjamaica rebuild then failed on
the RENDER side; the rules that fixed it are in
[`reference/render-side-bands.md`](reference/render-side-bands.md):

- classify bands on `<section>` + WPBakery markers too, or the WHOLE page becomes
  one text section and positional theming paints every band with band 0's colour;
- `sliceHtml` must use `endIndex + 1` — htmlparser2's `endIndex` is INCLUSIVE. A
  truncated `</section` makes the browser nest every later band inside the
  previous one (symptom: opens ≫ closes, 8 000px bands, repeated text);
- the scaffold honours `design.bandSource`, so a promoted outline stays positional;
- `SANITIZE_VERSION = 3` keeps only `background-color`, `background-image`, a
  DERIVED contrast ink (`color`), and `class` on `<i>`; shortcode artifacts die;
- the template ships a WPBakery layout shim (`.row` / `.wpb_column` / inner rows /
  owl carousels) and **`:has()` cannot be nested** — an invalid selector drops the
  whole rule silently;
- `rm -rf .astro` after a sanitizer change (the content layer caches);
- pin `design.chrome` for header/footer/social facts the analyzer misses;
  a pin under `tokens.*` writes an unread `design.tokens` — a silent no-op;
- **Flatsome** ids bands `section_<digits>` (no anchor, sheet never ships): the
  template needs a shim, `domId` promotes the vendor id (no pins), band ids seed
  on STRUCTURE (dynamic copy renumbered them), band facts are PER PAGE
  (`analyze --pages`), and surfaces — opaque gradients, 2-col tiled fills — come
  from the browser: [`reference/flatsome-and-outline-rebuild.md`](reference/flatsome-and-outline-rebuild.md).

Two capabilities ship with it — full contract in
[`reference/handoff-lock-and-band-gates.md`](reference/handoff-lock-and-band-gates.md):

- **`verify` runs a per-band audit by default** (`--no-bands` opts out):
  presence · surface · content · facts · text · geometry, per band, to
  `<target>/verify-artifacts/bands.json`. A check that cannot be evaluated is
  SKIPPED, never passed. `--bands-warn` downgrades failures.
- **A surface fact travels on two channels:** the wrap's inline `style` AND a
  scoped `<style>` rule. A per-device value cannot be inlined (it would outrank
  the media queries), so it only ever reaches the scoped rule — the audit read
  the inline attribute alone and reported `padding none ≠ 125px 0px 125px 0px`
  on jayainc `059421c` while the rule was in the page. `@media` blocks are
  stripped before parsing so a mobile value is never read as desktop.
- **`spacer: true`** pins a band the SOURCE renders empty (verify it first —
  jayainc `dff3f1a` has 0 text, 0 images). Without it an intentionally empty
  band fails the content check; with it the band still gates on presence and
  surface, it is just not asked for copy.
- **`forge lock | unlock | status`** transfer ownership after sync. Locked is
  fail-closed: `scaffold --overwrite` refuses (name the owner; `--unlock` forces),
  and the project's `npm run check` reports hand-edits as expected drift
  (`--strict-lock` restores failure).
- **Staging origins:** `ASTRO_SITE` is the BUILT site's public origin, while
  `WP_SITE_URL` stays the CMS. A staging host that self-canonicals must also set
  `NVOOS_FORGE_NOINDEX=1` (meta robots + `Disallow: /`).

## Band geometry — matching the source's BOXES (2026-11-10)

The same rebuild had the right content, colours and order but the wrong SIZE
(hero 746 vs 900, contact 675 vs 900). Rule: **measure, never scavenge** —
builder themes declare rhythm in classes the sanitizer strips, so
`getComputedStyle` is the only faithful source. Full contract:
[`reference/band-geometry.md`](reference/band-geometry.md).

- `analyze --geometry` now reads bands from the profile being written, so it no
  longer forces `--design` (which overwrote hand-tuned `design.chrome`/`tokens`).
- Source selector order: `.elementor-element-<id>` → caller's anchor `#about`.
  **No `#<id>` fallback** — `#45f5e88` is an invalid selector that throws, and a
  throw aborted the WHOLE baseline. Every candidate is `try/catch`ed.
- A source anchor on a COLUMN (`id="wifi"` on `wpb_column`) is promoted to the
  nearest `<section>`, else the row — the box actually rebuilt.
- Scaffold emits per-device `padding` (four sides) and per-device `minHeight`
  from the measurement. Measured FLUSH emits `'0'`, not nothing: absent leaves
  the template's own 32px rhythm in place.
- `minHeight` is a floor, never a lock — it closes UNDERSHOOT only. Overshoot is
  a content-scale difference and must be reported as such.
- **A decoration-only band escapes the 120px strip threshold**: with no heading,
  body, media or control it is a spacer (`contentlessBand()` mirrors it at any
  size — jayainc's `dff3f1a`); a control-only band is NOT decoration.

### Composition pins — what the SOURCE measured vs what the band should DO (172)

Parity facts say what the source rendered; composition facts say what the band
should do. They are different slots on purpose. All four are operator pins that
win over `bandFacts`, so an unbalanced (but faithfully reproduced) source is
corrected in the profile, never in generated output:

| Pin | Effect | Fixes |
|---|---|---|
| `sections[].valign: 'center'` | `justify-content: safe center` on the wrap | a `min-height` floor with top-aligned content leaving 170-330px of dead space (VSL: hero/about/wifi/hardware/contact) |
| `sections[].box['<class>']` | merges OVER `bandFacts.box` | copy flush to a full-bleed panel edge (VSL `.elementor-widget-wrap`: 0 → 40/32/20px) |
| `sections[].rowLayout` | replaces `bandFacts.rowLayout`; grid honours `align: stretch` only | unequal panel heights (VSL: 536 / 685 / 685) |
| `columns[].bgFit` | `cover` is the DEFAULT for a declared lane photo | measured `background-size:auto` tiling a 1080px photo in a 429px lane |

Rules that came out of it:

- `centered: true` is the ACROSS axis and deliberately pins the block axis to
  `flex-start`; it is **not** a vertical-centring switch. Use `valign`.
- `safe center` (not `center`) — a band whose content outgrows its floor must
  stay start-aligned rather than clip its first line.
- A declared lane photo implies a PANEL: `cover` + centre + no-repeat. `auto`
  stays available for a genuine tiled texture.
- `columns[].ink` is measured for every painted lane but a text/raw band used to
  ignore it — the black panel kept the band's muted grey body copy. The lane rule
  is emitted at `… > .elementor-column:nth-child(n) :is(h1…h6,p,li,span,a)`.
- The legacy `.elementor-section > .elementor-container` structure needs its own
  grid rule; only `.e-con-inner` was targeted, so legacy lanes stacked full-width.
- **Brand contract:** `tokens.dtcg.json`'s SEMANTIC layer must carry every role
  the template renders (`surface`, `ink`, `muted`, `accent`, `accent-ink`, `cta`,
  `cta-ink`, `line`, `line-strong`, `focus-ring`). A missing role is now a contrast
  FAILURE, not a warning — an absent `accent` silently rendered the template's
  green `#0f6b4f` on a red-brand site. See Proposal 172.
- **`forge compose <profile> --target <dir>` (Proposal 172)** gates the composition
  and brand contract — deliberately separate from `verify`, which scores parity.
  Checks: required semantic roles (`tokens.missing-role`, error), dead CMS paths
  (`assets.dead-cms-path`, error), a height floor with no vertical intent
  (`band.unbalanced-height`, warn), padding/margin off the 4px half-step
  (`rhythm.off-scale`, warn), a painted lane with no `box` gutter
  (`band.flush-lane`, warn). Writes `verify-artifacts/composition.json`;
  `--strict` makes warnings fail. A 100%-parity site can still fail it — that is
  the point.
- **`compose --rendered`** adds the browser checks (Playwright): the stylesheet
  actually applied (`render.css-not-applied`, error — and it SHORT-CIRCUITS the
  other checks, because a default-styled page fails everything and buries the
  cause), live dead space (`render.unbalanced-band`, warn) and element-surface
  checks. **Fidelity gates stay on Chromium (Proposal 178):** do not point
  `compose --rendered`, `verify --geometry`, the tracker probe, the axe e2e or
  pixel baselines at Kitesurf. The Kitesurf render backend is for screenshots
  and post-JS DOM capture only; it is not a fidelity oracle.
  contrast (`render.contrast`, error). A sample over a `background-image` is
  INDETERMINATE and skipped — treating the contact band's photo as near-white
  produced two false 1.05:1 failures on legible white copy.
- **`forge content-review <profile> --target <dir> [--llm]`** is the non-blocking
  content pass. Deterministic metrics (title/meta length, h1 count, heading
  order, sentence length, Flesch, word count, CTA) are the gate; Ollama (:11434)
  or LM Studio (:1234) add advisory tone/clarity/SEO notes at temperature 0.
  Model notes never fail a run unless `--strict-llm`. Selection skips
  embed/speech/OCR models and prefers text over vision-first; the timeout is
  120s because a cold load takes 30-90s.
- **`content-review --from-html <file>`** needs NO browser (`extractFromHtml`), so
  the weekly `forge-content-review.yml` cron can fetch each live origin with curl
  and report per site. Advisory by design — never blocks a deploy.
- **`compose --rendered --fix`** turns rendered contrast findings into profile
  pins (`lib/ink-fix.ts`): it prefers the site's own text role when it passes,
  then black/white, and says nothing when the surface cannot support the
  threshold. `--fix-dry-run` prints the plan. This is the hand edit that fixed
  virtuallysrilanka's 4.10:1, automated.
- **A profile `padding`/`minHeight` pin outranks the measurement** — the point
  of a pin, and how a stale one hides. jayainc pinned
  `sections.fd63522.padding: '0px 0px 100px 0px'` against a source box measured
  at 0; only `verify --geometry` caught it. When a geometry failure names
  `paddingBottom`, read `pins[]` before the renderer.
- `min-height` must be applied **before** the hero early return in `wrapStyle`,
  or the one band a source height pins never gets it.
- **`bandFacts[].elements` paths are POSITIONAL**, measured from the source band
  root, which the rebuild nests inside `.post-body`: emit them anchored
  (`[data-section-id] .post-body > * > <path>`) or the leading `div:nth-child(2)`
  becomes a DESCENDANT selector that paints the band's surface + pinned height
  over unrelated nodes (a hero photo vanished under an 810x900 block). Publish
  `--ds-col-min-h` with the floor too — a centred band wrapper rule re-states
  `min-height: var(--ds-col-min-h, 0)` above it. See
  [`reference/render-side-bands.md`](reference/render-side-bands.md) §9.
- Rows are a **12-column GRID**, not equal-share flex: `grid-column: span N` from
  `vc_col-{lg,md}-N` with `[class~=…]` (whole token). Carousels stay
  `flex-wrap: nowrap` + `flex: 1 1 0`, or 7 logos wrap onto a second row.
- `verify --geometry` must serve `dist/client` for a server output — serving
  `dist` 404s and reports every band as "build missing".

## Measured band typography + the sticky header (2026-11-10)

Moved to [`reference/measured-band-typography-sticky.md`](reference/measured-band-typography-sticky.md)
(content unchanged; split out 2026-11-26 to keep this file under Zed
load limit).

## Interaction states — hover, focus, press (2026-11-11)

A rebuilt band kept the source's markup and lost the source's STATES: the CTA
that darkened on hover, the button that pressed in, the field that lit up on
focus. `analyze --geometry` now measures them by forcing each pseudo-class in a
real browser (CDP `CSS.forcePseudoState`, the API behind DevTools' `:hov` panel)
and diffing the computed style. Full contract, standards and gotchas:
[`reference/interaction-states.md`](reference/interaction-states.md).

- **State set:** `hover`, `focus`, `focus-visible`, `active` (forced as
  `hover + active` — a source writes `:hover:active`).
- **Rest paint is part of the fact.** The delta alone painted white ink onto a
  light band, because the source's red pill lived in a vendor class the rebuild
  never ships. `base` re-states the measured rest look (ink, background, borders,
  radius, weight); `font-size`/`padding` stay with the band facts.
- **A control can delegate its state to a CHILD.** Auxin buttons paint their
  hover with `.aux-overlay` scaling from 0 to 1 — the anchor never changes. The
  pass diffs direct children while the parent is forced and records the child's
  rest box/`::after` fill in RELATIVE units (percent of the control, decomposed
  transform), so the overlay survives a reflow. A child with nothing to paint is
  counted, not faked.
- **`hover`/`active` are emitted inside `@media (hover: hover)`** — a touch device
  keeps a synthesised hover forever otherwise.
- **A state that REMOVES the focus ring is dropped** (WCAG F78), and a decoration
  colour with no decoration line is dropped too.
- **The source's easing is `prefers-reduced-motion: no-preference` only.**
- **Every site gets a focus baseline:**
  `:focus-visible { outline: max(2px, .12em) solid currentColor; outline-offset: 2px }`.
  `currentColor` is the trick — the control's own ink already meets contrast (a
  fixed accent ring measured 2.79:1 on virtuallyjamaica's light surface). The
  template's own `.ds-button` also darkens/presses, because a semantic CTA
  replaces the source's markup and inherits none of its states.
- **`bandFacts[id].interactions[]`** → `sections.generated.ts` (`selector` baked
  at scaffold time) → band-scoped `[data-section-id] …:hover` rules.
  virtuallyjamaica: 13 states on 5 bands, ~5 s; the CTA's rest/hover/press now
  match the source exactly.
- **`verify --interactions` gates it** (addressable: `profile.verify.gates` may
  downgrade it to `advisory`). It compares state PRESENCE, never declaration
  strings — the template legitimately adds a ring the source never had, and a
  re-rendered band (the contact form) keeps its behaviour on different classes.
  A lost `:hover` fails the run and names the control; a control the source
  generated in JS declares no state and is outside the contract.
- **Content blocks carry states too** (2026-11-12): a feature box, card or tile
  is a plain `div` and was never a candidate, so virtuallyjamaica's
  `.service-sub` (black on hover) rebuilt flat. Candidates now include
  structural content blocks (controls first in the per-band budget), a block
  earns a fact only from a REAL state, and non-focusable blocks are exempt from
  the focus gate (`focusable: false`). An appear animation is not a hover — the
  animation killer runs before the rest read and identity `transform`/`opacity:1`
  deltas are dropped. Detail: `reference/interaction-states.md` §10.

## Measured heading LEVEL, stage and split (2026-11-12)

Four more measured facts (detail:
[`reference/proposal-122-fidelity-round.md`](reference/proposal-122-fidelity-round.md) §2):

- **`type.titleLevel`** — the tag of the band's largest heading.
  `<SectionTitle>` renders it, so an `<h3>`-only band stops becoming `<h2>`;
  `h1` maps down to `h2` (the article owns the single h1).
- **`fullViewport`** — exactly the viewport height on EVERY capture breakpoint
  → `min-height: 100vh` + `ds-section-wrap--full` (never the captured px).
- **`centered`** — the band CONTAINS the source's centring device (`table-cell`
  + `vertical-align: middle`, or a flex/grid container ≥½ the band with centred
  items). `true` → `ds-section-wrap--centered`; `false` → `--ds-hero-justify:
  flex-start`. A full-height band is NOT automatically centred (a 151px drift
  on virtuallyjamaica's contact band).
- **`splitColumns`** → `--ds-split` (+ `--ds-split-gap: 0`) for the structural
  hero track; the guessed `1.15fr/0.95fr` wrapped a 3-line H1 to four lines.
  Side-by-side means adjacent RIGHT edges, not equal tops (the columns centre).
- **A centred title is never narrowed by the hero's 66% cap**: `--ds-title-max:
  none` when `align: center` with no measured max-width, and `margin-inline:
  auto` rides the centred type rule (otherwise the text sat ~200px off-centre).
- **A section `lineHeight` fact is one value for every breakpoint.** It reaches
  the DOM as a single inline `--ds-title-lh`, while the title's size comes from
  a `clamp()`, so a px leading measured on desktop also applies at phone
  widths — jayainc's 80px read fine under the 72px headline (1.11) but floated
  the two lines of a 29.65px phone headline apart (2.70). Measure the leading
  per breakpoint and scope the fix in the site's `global.css` (phones 45px, the
  tablet band relative, desktop the pinned px); the profile pin carries the
  desktop fact only.

## Cross-app parity gate (forge ↔ velocity, 2026-11-09)

The two Astro products share a CONTRACT but not code, so neither suite can see
the other tree. `bin/check-astro-app-parity.mjs` (CI:
`.github/workflows/astro-app-parity.yml`, triggered by EITHER app) is the
record — read it as the spec. Exit 0 = parity, 1 = drift, 2 = cannot verify. It pins:

- **`composeLlmsTxt` is byte-identical** modulo one declared knob: the forge
  always links `.md`, velocity defaults to HTML (`variant: 'markdown'`
  reproduces the forge exactly).
- **`data-section`**: each vocabulary = `(shared) ∪ (its own declared extras)`.
  Adding a kind to either app fails until declared — a new kind is a
  cross-product decision.

- It is a **script, not a vitest test**, on purpose: inside an app's suite every
run of that app would need the OTHER app's `node_modules` (each tsconfig
extends `astro/tsconfigs/strict`, resolved from the importing file's directory
→ `[TSCONFIG_ERROR] Tsconfig not found`). Node 24 strips TS types natively.
Same discipline as `bin/check-chat-parity.php`.

- **MCP surface (2026-11-09):** tool LISTS differ on purpose (a generator vs a
storefront), so the gate pins the shared RUNTIME plus every name that appears
on both sides:
- annotation presets (`READ_ONLY_TOOL` … `DESTRUCTIVE_WRITE_TOOL`) must carry
  the same four hints in both `mcp/util.ts` files;
- the request pipeline must keep the fail-closed ORDER
  (`limiter.allow(` → `validateHost(` → `validateOrigin(` →
  `authorizeRequest(`) and the codes `-32029` (rate limit) / `-32001`
  (unauthorized write);
- a tool name present in both apps must be declared either
  `SHARED_MCP_TOOLS` (identical title + annotations) or
  `MCP_NAME_COLLISIONS` (with a reason). Today the shared set is EMPTY and
  `rebuild_trigger` is the one declared collision (forge: vault-held signed
  bridge POST, open-world write; velocity: `NVOOS_REBUILD_WEBHOOK_URL`,
  idempotent write). The extractor reads both trees as TEXT (34 forge / 35
  velocity tools) so the script stays dependency-free — keep it that way.
- **Forward rule:** when the managed forge tier ships its `/mcp` surface
  (porting the velocity design/ops slices), every copied tool moves into
  `SHARED_MCP_TOOLS` — the gate fails the moment a name exists on both sides
  unclassified. The workflow `paths` cover `examples/*/mcp/**` for both apps.

## Template endpoints and the deploy-branch README (2026-11-09)

Mirror branches are force-pushed every build, so a README there must be a
**build artifact** (`src/pages/README.md.ts` → `dist/README.md`), never a
hand-written file. Two traps when adding a template endpoint: `nvoos.json`
**omits keys when they are unset** (`tracking`, `collections[].kind`), so the
inferred JSON type must be read through an all-optional shape cast via
`unknown`; and `getCollection` is typed per preset, so `'products'` is a type
error on a blog-only site — widen the accessor and keep it in a `try`.

Full notes: `reference/template-endpoints.md`.

A one-pager's `shape` is a profile SETTING (`profile.shape`), not the
`--inventory` verdict; the sanitizer strips `id` unless it is explicitly
allowed, and that is what anchors ride on. Full notes:
`reference/site-shape-and-anchors.md`.

## Extra (CPT) collections get routes (2026-11-09)

Any collection beyond `posts`/`pages`/`products` is a CPT: the scaffold
generates a `/<basePath>/` route pair, keeps it through every preset, and
emits it in sitemap/llms. The source needs `show_in_rest`. Notes:
`reference/cpt-collections.md`.

## Proposal 139 — media localization (2026-11-09)

Moved to [`reference/media-localization.md`](reference/media-localization.md) — content unchanged
(split out 2026-11-17 to keep this file under Zed's load limit).

## Gated uploads — a remote image that answers text/html (2026-12-22)

A source behind a holding page / login wall answers `200 text/html` for
`/wp-content/uploads/…` (staging.nugl.com's Under Construction plugin gates
every non-`/wp-json` path, uploads included). Astro's `inferSize` then throws
`NoImageMetadata` and aborts the WHOLE build at the first gated image. The
fix is a build-time content-type probe: `templates/blog/src/lib/image-host-probe.ts`
(`probeRemoteImage`, memoized once per URL per process) is awaited by
`SmartImage.astro` before `<Image>`; a definitive non-image content-type
renders the plain `<img>` fallback and warns once, a transient probe failure
is "unknown" (never strips a real image), and `NVOOS_FORGE_IMAGE_PROBE=off`
disables it. The probe also reads the image head (ranged GET, bounded by a
15 s timeout) and returns its dimensions so `<Image width height>` needs no
`inferSize` — see the Section landings section for the `inferSize` abort.
The post-build localizer applies the same rule
(`isImageContentType` in `media-localize-lib.mjs`: a non-image answer in an
image context is a failed download, not `<hash>.jpg` HTML). The fixture
reproduces the shape with `WP_FIXTURE_GATE=holding WP_FIXTURE_GATE_UPLOADS=holding`
(`/wp-content/uploads/*` behind the holding page); the e2e leg
**`forge e2e — gated uploads build`** asserts the build exits 0, the post
detail keeps the plain `<img>` URL, and the log names the rejected URL.

## Flat post routes — `routes.posts: "flat"` (2026-12-22)

A source whose permalinks are flat (`/%postname%/`, e.g. NUGL: staging and
the new nugl.com SPA both serve `/<slug>/`) opts into the source's URL shape:

```json
"routes": { "posts": "flat" }
```

Default stays `id-slug` (`/posts/<id>/<slug>/`); the manifest emits `routes`
only for flat, so existing profiles are unchanged. Pure helpers live in
`lib/post-routes.ts` and the template copy `templates/blog/src/lib/post-routes.ts`
(`postPath`, `postRouteParts`, `postMarkdownPath`, `remapPostRedirectTarget`).
In the template, `[slug].astro` is a dispatcher (`PageDetail.astro` /
`PostDetail.astro`) and owns the flat post (the dynamic segment out-prioritises
`posts/[...parts]`, which returns `[]`); `[slug]/index.md.ts` serves the flat
markdown. Sitemap, feed, llms.txt, redirects, both index pages and the
post/markdown routes read the shape. A stored/operator redirect whose target
still carries `/posts/<id>/<slug>/` is remapped to `/<slug>/` (a 301 to a 404
otherwise). `assertFlatPostRoutes` runs before `forge forge` and on `--check`:
a flat slug colliding with a page (`<slug>/`), a template route
(`RESERVED_FLAT_POST_SLUGS`), or a duplicate post slug fails with the full
list. `verify`'s `route keys` gate reads the shape too. The fixture e2e leg
**`forge e2e — flat post routes`** pins it. NUGL: `sites/nugl.json` opts in
(536 post slugs, no collision; `redirects.json` 0 rows — URL preserved).

## Section landings — `/section/<topic>` (2026-12-22)

A design with topic landing pages (NUGL: `business`, `culture`, `wellness`,
`grow`, `recipes`) declares them on the profile:

```json
"sections": [
  { "slug": "recipes", "category": "cooking", "title": "Recipes", "description": "…" }
]
```

`slug` is the public `/section/<slug>/` segment, `category` is the **WP
category slug** the landing filters posts by (NUGL's `recipes` maps to the
source's `cooking`). `lib/scaffold.ts` normalizes `declaredSections` (throws on
`RESERVED_SECTION_SLUGS`), emits `sections` in the manifest only when
non-empty and prunes `src/pages/section` when the profile declares none.
`templates/blog/src/pages/section/[section].astro` builds every landing from
`manifest.sections`; it filters posts by `post.data.categories.includes(category)`
and renders the list with `postPath(post, postShape)` (flat `/<slug>/` on a
flat profile); `section/[section]/index.md.ts` is the markdown variant;
sitemap adds `/section/<slug>/` and `llms.txt` a Sections block.

**Category slugs need `_embedded['wp:term']`.** A wp/v2 entry's own
`categories` field is an array of term **IDs** — the landing needs slugs.
`extractCategorySlugs(entry)` reads `_embedded['wp:term']` (only
`taxonomy: 'category'` terms). **Gotcha:** WordPress only attaches `_embedded`
when `_links` is in `_fields` — with `_fields` pruning + `_embed=1` but no
`_links` the payload is absent (probed 2026-12-22); `WpClient.fetchAll` now
appends `_links` and `_embedded` to `_fields` whenever `embed` is on. JSON-LD
uses the supported `WebPage` kind (`CollectionPage` is not a `jsonLdFor`
kind).

**Image probing now returns dimensions too (the `inferSize` abort).**
`astro`'s `inferRemoteSize` streams a remote image with no timeout and no
retry; one slow image in a 536-post build threw
`FailedToFetchRemoteImageDimensions` and killed the build (nugl.com,
2026-12-22). `SmartImage` no longer uses `inferSize`: `probeRemoteImage` reads
the image head once (ranged GET, 15 s timeout), `parseImageDimensions` parses
JPEG SOF / PNG IHDR / GIF / WebP, and `<Image width height>` is passed
instead. No dimensions → plain `<img>` fallback (a transient probe failure
costs optimization, never the build). `WP_FETCH_TIMEOUT_MS` raises the
content-layer fetch timeout for a slow source (default stays 15 s).

**`forge e2e — flat post routes`** also declares two sections and asserts the
section HTML lists the right post at its flat URL and the sitemap carries the
route. NUGL: five landings built with their post lists (27 / 74 / 79 / 45 / 19).

### Story vocabulary + page types (Proposal 226 §1.3/§1.4)

A design's page types share ONE presentational vocabulary (never per-page
markup). The template ships the components (`templates/blog/src/components/`):
`StoryMeta`, `StoryCard`, `StoryGrid`, `PageHeader`, `PageToolbar`,
`Pagination`, `CoverStory`, `WireBand`, `SectionFeed`, `LegalPage`,
`EdibleDosageCalculator`, `Contributors`, `ShopLanding`, `NewsPage` — their
classes live in `global.css` (tokens only; the class-coverage gate would
otherwise report them inert), pinned by `tests/story-components.test.ts`.
`StoryGrid` is wired into `/posts/` and `/section/*`; `StoryCard` links through
`postPath` so the flat shape is honored. New routes: `/news`, `/shop`,
`/tools/edible-dosage-calculator`, `/contributors` (degrade gracefully when the
source has no feed / products / author names — staging blocks
`_embedded.author` with `rest_user_enum_blocked`). The design nav is data:
the full link list goes on the profile's `design.chrome.nav` (`Base.astro`
renders it; no separate Masthead). `WP_FETCH_TIMEOUT_MS` also exists as env.

**Category archive (built 2026-12-22):** a `categories` collection
(`wp/v2/categories`, `passthrough: ['parent','count']`) is CORE (the scaffold
owns the route and prunes `src/pages/category` when absent);
`src/pages/category/[...slug].astro` builds `/category/<parent-chain>/` and
filters the whole subtree (a parent lists its children; `business` = 10 pages),
paginates `/category/<path>/page/N/` (12/page). Pure helpers in
`templates/blog/src/lib/category-paths.ts`. Gotcha: Astro hoists
`getStaticPaths` out of the component — it may only call module-level imports
(no component-scope helper/const: `loadContext is not defined`).

**Designed home (built 2026-12-22):** a profile may declare a `home` block
(`SiteProfile.home` / `ForgeHome`: `{ layout, cover?, wire?, archive? }`) to
replace the blog-style front page with a composed one. `home` is emitted to
the manifest **only when declared** (byte-identical otherwise).
`layout: "nugl-wire"` renders `components/home/NuglWireHome.astro`: `CoverStory`
(band 1, the first wire item) + `WireBand` (band 2, `#wire`) + an
`home-archive` heading + `StoryGrid` (band 3, the latest `archive.limit` posts,
title from `archive.title`). `index.astro` switches on
`manifest.home?.layout === 'nugl-wire'`; the blog-style home stays the
fallback, and a `frontPage` still wins. The cover/wire bands read the SAME
feed seam as `/news` — `CoverStory` takes an optional `feed` prop and fills
itself (first item) with an inline script from `/api/feed/<name>`, `WireBand`
reuses `FeedIsland`; one read path, the build never depends on a feed (the
archive band renders with the feed down). A feed band referencing an
undeclared feed fails the scaffold. Set `design.bandParity: false` on the
profile (the eca precedent) so the `bands`/`band flow` gates record `skip`,
not a 3/3 fail (the outline ids describe the page the design *replaced*).
Pinned by `tests/scaffold.test.ts` (designed home) + `tests/story-components.test.ts`
+ the e2e leg `forge e2e — designed home`.

**Content a11y (`page structure` gate, sanitizer v8):** two WordPress-body
defects fixed at the root in `lib/sanitize.ts`: an `<img>` with NO `alt`
attribute gets `alt=""` (decorative; WCAG 1.1.1 / HTML-validate H37 — default
on, `a11y.imgAlt: false` opts out), and `a11y.headingLevels: true` (opt-in on
the profile) uniformly shifts the body's headings so its shallowest becomes
`h2` (siblings preserved; a residual internal skip is clamped down one level)
— opt-in because renumbering can unseat a rebuild site's measured
`[data-section-id] h3` facts. The profile `a11y` block is serialized into the
generated `content.config.ts` `site` object and `wp-loader.ts` derives
`SanitizeOptions.a11y` from `site`. In OUR markup, `StoryGrid` now emits its own
`<h2>` (visible when a `heading` string is passed, `visually-hidden` otherwise)
so the card `<h3>`s never skip under a `PageHeader` `h1`; callers that already
render an `h2` (home archive band, `/section/*`) pass `heading={true}`.
`SANITIZE_VERSION` is 8.

**Archive index + count line + paging (Proposal 227 §A/B):** a profile opts
into the design's archive index with `routes.latest: true` — the template's
`pages/latest/[...parts].astro` serves `/latest/` (h1 `All original stories.`)
and `/latest/page/N/` (12/page, self-canonical), the scaffold prunes
`src/pages/latest` + `posts/index.astro` and `redirects.json.ts` adds the
one-hop `/posts/` → `/latest/` 301, the sitemap lists `/latest/` + its paged
URLs. `PageToolbar` is the design's **count line** (a `<p>`, not a chip
`<nav>`): `<count> stories · page X of Y` via `lib/pagination.ts`
(`paginate`, `pageCount`, `pagedPath`, `countLine`) — wired in the
`PageHeader` toolbar slot on `/latest`, `/section/*`, `/category/*`. Section
landings paginate too (`/section/<slug>/page/N/`, `lib/section-paths.ts`).
Astro gotcha: `getStaticPaths` is hoisted — `LATEST_PAGE_SIZE` /
`SECTION_PAGE_SIZE` must be imported from a module, never a component-scope
const (`LATEST_PAGE_SIZE is not defined`).

**Legal + search (Proposal 227 §C):** `PageDetail` renders legal docs
(`terms`, `terms-of-use`, `terms-of-service`, `privacy-policy`, `cookie-policy`,
`cookies`) through `LegalPage` (eyebrow, updated date, legal body); the search
page now uses `PageHeader`. Known source limits: the design's section counts
exceed our category-mapped counts (content-model difference), and staging's
`terms-of-use` body is empty (`<p></p>`).

## Tiny brochure sites — the raw-band hand layer (2026-11-20)

A four-page film-production site (one 350px wordmark stage, one 650px stage, a
white film page with a full-measure still and two credit columns) exposed a
third path beside "design renderer" and "hand-built holding page": **the
forge pipeline + a hand-owned page layer**, locked and regenerable-in-part.
The design renderer classified its hero as a CTA and demoted the `h1` to `h2`;
that is the classifier being honest about a layout that carries no sections.

- **Keep the pipeline, own the composition.** Content (`wp/v2` loader),
sanitizer, SEO head/graph, sitemap, media localization and the chrome facts
stay generated; the page composition becomes a site stylesheet + a small
`src/lib/<site>.ts` page table (layout kind, and the exact `<head>`
title/description the source's SEO plugin keeps out of REST). Then `forge lock`.
- **Render the sanitized body RAW** inside a measured stage. The sanitizer
keeps `elementor-element-<id>` classes, so the band id is recovered from the
class and re-attached with its surface facts by the page route — never
re-derived by hand.
- **The band gates addressed a `<div>` wrapper; a raw band is a `<section>`.**
`builtBandBlocks` (band-audit) and `builtBandsOf` (design/band flow) matched
`<div` only, so every raw band reported "missing from the build" while its
geometry and colour both passed. Both accept any element carrying
`data-section-id`.
- **A band must STATE its facts.** `data-section-id`, the advisory
`data-section` kind, and `background`/`padding`/`--ds-measure` inline are what
band flow, the per-band audit and the fact audit read; a stylesheet-only
surface reads as "background none". `SectionTheme` carries `kind` so the
scaffold can emit it, and the page route merges the facts into the source's tag
(sanitisation dropped them).
- **A single inline `padding` lies when the source re-pads at a breakpoint**
(the stage is flush on desktop, 25px under 768px). Leave that page's profile
section `padding` unset and keep the per-device value in CSS.
- **Nav links need separating whitespace.** `<a>A</a><a>B</a>` extracts as
`AB`: text parity then reports `projectscontact` and loses every 3-gram across
the nav (68.8% coverage on a page whose copy was byte-identical). `Base.astro`
renders the links with a literal space between them (a whitespace-only flex
item is suppressed by the spec, so the layout is unchanged).
- **`title.rendered` and `excerpt.rendered` are HTML fragments; every sink is
text.** They arrive entity-encoded, so `<title>` rendered `We Didn&#8217;t` and
`<meta name="description">` shipped a literal `<p>`. `plainText()` decodes the
title, and `excerpt` goes through the same `plainContentText()` the derived
description uses — the dek, story card, week spread, collection index and
`llms.txt` all print it as text, so an un-stripped wrapper shows up as literal
tags mid-page (535 pages on one directory). A surface that genuinely wants the
excerpt as markup has to be handed rendered HTML explicitly; do not assume the
field is safe to interpolate.
- **A body copy difference of one NBSP changes the wrap.** The source's footer
is `Productions.&nbsp; All rights reserved`; with two plain spaces the line
fits at 390px and the footer is 121px instead of 148px. Copy source strings
verbatim — normalised text hides this.
- **The source's computed header colour can be a lie.** This theme's
`<header>` computes `#ffffff` and a child layer paints the black band over it,
so `analyze --colors` records white for a header that renders black. Verify
with a screenshot/pixel sample and pin the PAINTED value. Reproducing the
white-then-cover stack to satisfy the raw computed value was tried and
reverted: the covering pseudo-element is what the gate reads, so it reports
black anyway, and it did not change the nav's antialiasing.
- **Pixel parity that is not zero is still a pass** when it is explained: the
WebP re-encode of a hero still measured mean 2.8/255 channel delta (p99 = 9,
max 25) and the source's grayscale nav AA costs 0.07% of the desktop page.
Record the source screenshots (`--pixel-record-source`) and set a site
threshold with the reason, rather than dropping the gate.
- **A very small site can pass 18/19 gates.** The remaining advisory is class
coverage — a raw band keeps the vendor's class names without restating its
stylesheet, which is the point of the path.

## External-source vetting gate (2026-12-04)

No new npm package, GitHub repository, runtime CDN/script, font host, embed
provider or other external source enters the forge package, the template or a
generated project without a recorded vetting verdict:

```sh
node bin/vet-npm-package.mjs astro-icon astro-embed
node bin/vet-npm-package.mjs --package-json examples/nvoos-astro-forge/templates/blog/package.json
node bin/vet-npm-package.mjs --self-test   # offline policy test
```

- `PASS` → adopt; record the output in the PR.
- `REVIEW` → adopt only with an owner-approved reason in the proposal
  (single maintainer, low adoption, unknown licence, slow cadence).
- `FAIL` → never adopt (OSV advisory at the resolved version, deprecated,
  archived, install script, copyleft in the MIT template, unlicensed,
  abandoned > 24 months).

The gate also reports npm provenance, dependency surface, maintainers, weekly
downloads and GitHub repo health. Prefer an Astro built-in or first-party
`@astrojs/*` package whenever the capability is equivalent — the forge template
must stay lean and distributable. The 2026-12-04 evaluation (30+ candidates,
including the chart/diagram/report candidates) and the adopt/reject decisions
live in
`docs/project/proposals/181-astro-components-and-dependency-vetting-research.md`.

## Forged-site MCP (Proposal 182 — proposed 2026-12-04)

A forged **static** site ships no `/mcp` — the parity gate asserts it, and the
public template must stay lean and free of a write-capable surface. A **managed**
site (`deploy.runtime: 'managed'`) may opt in with
`deploy.mcp: 'read' | 'write'` (default `read`): the scaffold emits a port of the
velocity runtime and mounts `/mcp` in the front controller (read/ops first).
The ECA toolkit remains the system of record — enrolment, attendance, finance and
booking writes never move to the site MCP; `eca_list`/`eca_get`/`eca_availability`
are reads. Do not add a second MCP implementation: port
`examples/nvoos-astro-velocity/mcp/` and move every copied tool into
`SHARED_MCP_TOOLS` in `bin/check-astro-app-parity.mjs` in the same PR.
Full scope, auth model, phases and acceptance:
`docs/project/proposals/182-forged-site-mcp-surface-proposal.md`. The
implementation plan — forge seams (`deploy.mcp`, scaffold emission, front
controller, parity-gate third copy), multi-mode auth (public reads, site
tokens, manager session, audience-bound OAuth JWTs with RFC 9728 PRM), tool
contracts, standards checklist, tests and rollout — is
`docs/project/proposals/182-forged-site-mcp-surface-implementation-plan.md`.

### Operator controls + Connect AI menu (Proposal 216 — 2026-12-20)

- **`deploy.mcp.tools?: string[]`** → the scaffold emits `NVOOS_MCP_TOOLS`
  (comma-separated allowlist) and the runtime narrows `tools/list` to it; an
  excluded `tools/call` is rejected `-32601` at HTTP 200 (after auth/scope, so
  the allowlist never widens access). `deploy.mcp.enabled` maps to
  `NVOOS_MCP_ENABLED` (unset/1 = on; `0`/`false` = kill-switch → `/mcp` answers
  `404` empty **before** rate limit/auth, PRM route not served).
- **`manifest.mcp`** (`enabled`, `url`, `installCommand`) is emitted into
  `nvoos.json` only when `deploy.mcp` is enabled — public URLs only, no secret.
- **Connect AI menu:** `templates/blog/src/components/ConnectMenu.astro` renders
  a header button in `Base.astro`'s header-actions slot **only when
  `manifest.mcp.enabled`** (copy MCP URL, copy `claude mcp add --transport http
  nvoos-site <url>`, open `/llms.txt`, open current page as Markdown). Same
  presence gate as docs-hub's `mcp_enabled`. Ported from docs-hub
  `ConnectMenu.tsx`; delegated document-level listeners so it survives
  ClientRouter swaps (ThemeToggle / Proposal 104 Defect A lesson).
- **Parity gate:** the request-pipeline order assertion (`preAuthLimiter.allow`
  → `validateHost` → `validateOrigin` → `resolvePrincipal`) is byte-sensitive
  regex on the site `bff.ts` — keep those identifiers when editing, and keep
  `server.registerTool(` literal in the tool slices (the tool extractor splits
  on it; a `reg(` alias hides tools and fails the gate). The kill-switch must
  stay above the rate limiter in both runtimes.

## Repo conventions

- **Public mirror:** `examples/nvoos-astro-forge/` is subtree-mirrored to
  the public repo `nvdigitalsolutions/nvoos-astro-forge` by
  `.github/workflows/sync-nvoos-astro-forge.yml` (flat history,
  force-pushed; the whole MIT subtree ships — `dist/` is gitignored).
  Activation: public repo + the `NVOOS_ASTRO_FORGE_REPO_TOKEN` secret
  (contents:write) + one workflow_dispatch backfill. Never commit to the
  mirror directly. The npm `repository` field still points at the monorepo
  directory (provenance source of truth).

- PRs against `alpha-working`, owner-merge; explicit-path staging (`git add
  <file>`, never `-A`) — see `mcp-ai-wpoos-git-ops`.
- Adding a skill updates the inventories: `AGENTS.md` (2 spots) +
  `.github/copilot-instructions.md` (2 spots), bumping the skill count.
- Docs: the research file §0 carries the verified build learnings; the
  implementation plan §2.1 carries Phase 0 status vs plan.

## References

- `examples/nvoos-astro-forge/README.md` (layout, quick start, invariants)
- Proposal 096 trio (`docs/project/proposals/096-*`) · Proposal 098 (design
  language import — the theme input) · Proposal 092/095 (the storefront +
  ADS the template borrows from) · Proposal 104 (storefront runtime
  hardening — the forge-half deliverables: presets, agent stubs, copy
  tables, `lib/seo.ts`, theme port, Tailwind bridge, limax slugs)
- Related skills: `mcp-ai-wpoos-astro-storefront` (the serving side — bridge,
  /mcp, tokens), `mcp-ai-wpoos-playground-demos` (the Phase 2 Playground
  fixture replacement), `mcp-ai-wpoos-git-ops`.
- The bridge plugin: `plugins/nvoos-forge-bridge` — **standalone** (any
  `repository_dispatch` consumer works; the forge is the reference
  consumer). Its wp.org submission track and review conventions live in
  the `mcp-ai-wpoos-wporg-submission` skill.
- **Feed band composition** (2026-12-24):
  [`reference/feed-band-composition.md`](reference/feed-band-composition.md)
  — the design's `Sa()` / `pi()` band composition, the filtered-list traps
  (filter the full list then slice; never a `features >= 1` guard), the
  `--cols` CSS contract and the number-based verification.
- Chrome + banded scales (Proposal 120):
  [`reference/proposal-120-chrome-banded-scales.md`](reference/proposal-120-chrome-banded-scales.md)
  — site-chrome extraction, banded type/space ladders, full-bleed layering,
  accent recovery and the top-viewport vision method.
- Interaction states (hover / focus / press):
  [`reference/interaction-states.md`](reference/interaction-states.md) — the
  CDP forced-pseudo-state mechanism, the rest-paint rule, the WCAG 2.4.13 /
  1.4.11 focus baseline and the measured virtuallyjamaica numbers.
- Form bridge P7 (render + proxy halves):
  [`reference/form-bridge.md`](reference/form-bridge.md) — the sanitize
  allowlist, the WordPress proxy half and the direct-mode boundary.
- Chrome typography (Proposal 123):
  [`reference/chrome-typography.md`](reference/chrome-typography.md) — the
  shared cascade-resolver ladder, terminalFill/bgForCss and the measured
  nav/call/footer type facts.
- Media localization (Proposal 139):
  [`reference/media-localization.md`](reference/media-localization.md) —
  localizing everything `<Image>` cannot see (body `<img>`, chrome
  logos/favicon).
- Media manifest + editorial bands (2026-12-08):
  [`reference/media-manifest.md`](reference/media-manifest.md) — the generated
  inventory vs curated assignments, the bridge `/media` route and alt
  write-back, `imageFor`/`productMedia`, `EditorialBand`, and the build-env
  and duplicate-upload traps.
- Editorial index + newsletter home (2026-12-11):
  [`reference/editorial-index.md`](reference/editorial-index.md) — the
  page-one dispatch hierarchy (lead, secondaries, brief, section rails,
  capped archive), the shared `Pagination` extraction, and the
  endpoint-first signup with a real mailto floor.
- CMS front-end redirect (2026-12-08):
  [`reference/cms-frontend-redirect.md`](reference/cms-frontend-redirect.md) —
  the public-origin 301, the bypass list, and the Breeze/Varnish purge that
  has to happen before the redirect is believable.
- Builder-4 parity gotchas (a gated Elementor 4 rebuild, 2026-11-24):
  [`reference/builder-4-parity-gotchas.md`](reference/builder-4-parity-gotchas.md)
  — hash ids are not CSS identifiers, `--ds-measure` is the content column,
  a state delta must outrank the positional fact, and a query-loop band is
  data rather than design.
- Publication gate (Proposal 165, the managed tier):
  [`reference/proposal-165-publication-gate.md`](reference/proposal-165-publication-gate.md)
  — the two gate modules, `honor`, the session HMAC recipe and the
  directory-index 301.
- Manage sign-in (hardened 2026-11-26):
  [`reference/manage-sign-in.md`](reference/manage-sign-in.md) — the three
  doors, five `?error=` codes, key provisioning and the proxy-Origin trap.
- Shared-mirror deploy (branch per site), dispatch topology and the
  2026-12-07 CI build-env fix — `repository_dispatch` runs only the default
  branch, and the Build step needs `WP_SITE_URL` + the Woo consumer secrets:
  [`reference/shared-mirror-deploy.md`](reference/shared-mirror-deploy.md);
  measured band typography/sticky:
  [`reference/measured-band-typography-sticky.md`](reference/measured-band-typography-sticky.md).

## Email delivery

`forms.delivery`: `bridge` (WP owns the mailer) or `direct` (managed +
Brevo/Mailjet API). SPF/DKIM/DMARC decide inbox placement. Notes:
`reference/email-delivery.md` (now also: provider IP allowlists, secret
hygiene, and why the throttle is proxy-wide). CMS removed, cutover, or
rebuilding with no WordPress: `reference/cms-removal-materialized-content.md`
(route parity for posts, the no-CMS image-host rule, snapshot freeze order).

**Emitter, form and elevation traps:** `reference/emitter-and-form-gotchas.md`
(2026-11-30). The four that bit hardest: a backtick / `\/` / lost `/*` inside a
template-literal emitter corrupts the generated file silently; native
constraint validation suppresses the `submit` event so inline errors need an
`invalid` listener; elevation is a derived token (`--forge-card`) because a
card painted with the page token is invisible — and raising it lowers muted
contrast, so re-measure; the bridge's `forms_origins` can still hold the
staging host after cutover, which no build gate sees, and `200 {"ok":true}`
means the handler *said* success, not that anything was stored.

`forms.form` names the WordPress form a hand-designed enquiry band posts to (a
JetFormBuilder id or its exact title); `forms.postId` is required for the
Elementor route. A profile with `delivery: bridge` and **no** `form` renders the
mailto fallback instead, because a form that cannot dispatch is a decorative
control.

## Proposal 130 — consent-exempt cookieless beacon (2026-11-19)

`cloudflare-web-analytics` was already in the detector's fingerprint table, but
the template gated **every** vendor behind a stored consent decision, so a
declared beacon could never fire. The fix is a per-tracker flag, never a blanket
rule: `trackers[].consentExempt: true` (guarded by `isCookielessVendor()`) makes
`renderTrackingGenerated` emit `cookieless` + `consentExempt` on the vendor row,
and `Tracking.astro` renders that vendor as a **static**
`<script type="module" … data-cf-beacon>` plus a preconnect — outside the
consent loader, so an exempt-only site ships zero banner machinery (verified: 0
`nvoos-tracking-loader` nodes, 8/8 pages carrying the tag).

Rules that matter:

- **The exemption is explicit and operator-declared.** `lib/tracking.ts` still
  treats cookieless analytics as consent-gated by default; the CNIL/EDPB
  audience-measurement frame (no cookie or device storage, publisher-only, no
  cross-site) is narrow, so it is a decision, never an inference. The README
  reports `consentExempt` from the manifest, so it cannot mislabel an exempt
  beacon as "consent-gated".
- **A cookie-setting vendor can never be exempt.** The generator drops the flag,
  so nothing downstream re-enables it; a test pins this.
- **`spa` is pinned false.** The beacon's default `spa: true` patches
  `History.pushState` and uses Soft Navigations; a static MPA gains nothing and
  would double-count if a client router were added later. Set
  `tracking.spa: true` only for a ClientRouter/SSR site.
- **One snippet per page.** Cloudflare's edge (automatic) injection plus a
  manual beacon double-counts — pick one. Automatic injection is skipped
  entirely when the origin sends `Cache-Control: public, no-transform`.
- **Manual beacons work on any hostname** (they POST to
  `cloudflareinsights.com/cdn-cgi/rum`), so a staging URL collects data before
  the DNS cutover; automatic injection reports to the site's own `/cdn-cgi/rum`
  and needs traffic through the zone.
- **GPC is deliberately not consulted** for the beacon: it reports timing
  metrics only, and a static tag cannot be un-loaded without losing its early
  start. Disable the tracker if an operator wants the signal honoured.
- **The scanner keeps the whole `<script src>` opening tag** (`scriptTags`,
  rebuilt from DECODED attributes). A `src`-only capture cannot see
  `data-cf-beacon`, and SSR frameworks escape it as `{&quot;token&quot;:…}` —
  that decoding is what makes a forged site's own beacon round-trip through
  `analyzeTracking` with the token intact.
- **CSP:** `script-src https://static.cloudflareinsights.com` +
  `connect-src https://cloudflareinsights.com`.
- **Arming:** `"enabled": true` and `"ids": { "token": "<site tag>" }`. A site
  tag is 32 lowercase hex; the extractor accepts 16–64 and reads both the
  `data-cf-beacon` attribute and the `?token=` query-string form.

## Forged storefront skin + variant-matrix PDP (2026-12-07)

When the frontend is hand-patched rather than re-scaffolded — an editorial
home/shop/collection skin, or a PDP for a product with dozens of colour × size
variations — read
[`reference/storefront-skin-and-variant-pdp.md`](reference/storefront-skin-and-variant-pdp.md).

It covers the full-bleed `.site-main` release (`:has()` scoped to storefront
landmarks), variant normalisation and defaults (stocked colour + mid size, not
`variants[0]`), the swatch/size matrix + no-JS Woo hand-off, SSR related
products (`getCollection` then wc/v3 fallback), the mobile min-content trap
(`minmax(0, 1fr)` + `min-width: 0`), source hero-asset recovery from Elementor
CSS, and the Playwright checklist (force eager images, assert `variation_id`,
check `scrollWidth`).

Do **not** run `forge --overwrite` on a hand-patched frontend; the checked-in
frontend repo is the deploy source.

For the **on-site cart and checkout** — `profile.commerce.onSite` emits a local
cart with session rotation, `/cart/` and `/checkout/` routes, the header badge,
the two-step address → Stripe flow, and the local confirmation page — read
[`reference/onsite-cart-and-checkout.md`](reference/onsite-cart-and-checkout.md).
It carries the generated-file map, the Playwright checklist and the post-payment
redirect rule that keeps a successful order on the forged host.

## Media manifest + editorial bands (2026-12-08)

Every forged project now ships the media-manifest stage, because a catalogue
of studio mockups reads as a print shop while one honest lifestyle image per
collection reads as a brand. The scaffold writes:

- `src/content/media-manifest.json` — generated inventory (id, url, dimensions,
  alt, parent product, orientation). Overwritten by `media:sync`.
- `src/content/media-assignments.json` — curated roles + alt text. Never
  overwritten; written only when absent.
- `src/lib/media-manifest.ts` — `imageFor`, `imagesFor`, `productMedia`,
  `hasRole`.
- `src/components/EditorialBand.astro` — one image + short story + CTA.
- `scripts/media-manifest.mjs` + `npm run media:sync|verify|plan`.

The bridge publishes `GET /wp-json/nvoos-forge/v1/media` (bounded, cached,
optional token) and a capability-gated `POST /media/alt`, so a build can
inventory and caption the library with no WP-CLI. **An unassigned role renders
nothing** — curation never blocks a build. `productMedia(id)` is derived from
the attachment's `post_parent`, which is how a PDP gets a worn-in image with
zero curation. Full contract, page patterns and traps:
[`reference/media-manifest.md`](reference/media-manifest.md).

## CMS front-end redirect (2026-12-08)

The CMS host is a content store, not a second public site. The bridge now
301s its front end to the public origin, preserving path, query and trailing
slash, while `wp-admin`, `wp-login.php`, `wp-json`, cron, AJAX, previews and
(by default) signed-in editors stay. Configure it in
Settings → Forge Bridge → Public site, or pin it fleet-wide with
`NVOOS_FORGE_PUBLIC_ORIGIN`.

**Purge Breeze and Varnish before judging it**: a full-page cache answers
before `template_redirect`, so a cached `200` looks like a broken redirect.
Clearing `wp-content/cache/breeze` is not enough — `curl -X PURGE` the path
against Varnish. Full matrix and traps:
[`reference/cms-frontend-redirect.md`](reference/cms-frontend-redirect.md)
(also covers Cloudflare Bot Fight Mode on the CMS admin, the `/wp-admin` trailing-slash `http://` redirect, the headless cleanup checklist and dead CMS plugin asset references, updated 2026-12-14).
