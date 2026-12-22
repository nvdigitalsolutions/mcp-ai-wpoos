# Proposal 223 — Implementation plan (live third-party feeds on a managed forge site)

Companion to `223-forge-live-wire-third-party-feed-proposal.md` and
`223-forge-live-wire-third-party-feed-research.md`.
Status: **implemented** (Phases 1–5 shipped 2026-12-22). Proposal + plan; the
generated surface, the gate and the e2e block are in.

> **Test-tier note (added 2026-12-22).** The feed is covered at two tiers, per
the test pyramid: the *behavioural* contract (projection, Cache-Control, 502,
5 s timeout) lives in `tests/feeds-route-behaviour.test.ts` (fast, runs the
emitted route against a loopback fixture); the *integration seam*
(scaffold → build → route answers in a real managed project) is one assertion
in `tests/forge-e2e.test.ts` (`forge e2e — live feed`), backed by the
`WP_FIXTURE_FEED=on` fixture mode. The e2e does NOT re-test the contract — that
stays below it.

The plan is ordered **section-first, then site-first**: the mechanism ships as
a generic, tested seam (Phases 1–4), a single reference site proves it
(Phase 5), and the NUGL run is the first real application (Phase 6). No phase
is NUGL-specific — NUGL is the *driver*, not the design.

---

## 1. Ground rules (every phase obeys these)

1. **Nothing changes for existing profiles.** `feeds` is optional; absent =
   byte-identical output, byte-identical manifest.
2. **The build never depends on a feed.** A feed outage never fails
   `npm run build`.
3. **Fail closed at scaffold, fail soft at runtime.** A mis-configured feed
   fails at scaffold with a named error; a *failing* feed degrades at request
   time with `stale`/`fallback`, never a 500.
4. **The proxy is the only outbound surface.** No template file (page,
   island, component) may `fetch` a non-`/api/` path. `connect-src 'self'`
   stays.
5. **The envelope is a projection.** Allowlisted fields, capped items —
   never the raw upstream body, never `set:html` for feed data.
6. **A feed is never a collection.** Not in `getCollection`, the sitemap,
   `llms.txt`, or the Pagefind index.
7. **Emit text, not templates.** All generated runtime files are emitted as
   text from `lib/managed-runtime.ts` (the 135 pattern) — no WordPress
   credentials, no tokens, no code that `eval`s a profile value.
8. **Test-first at each seam.** Each phase lands with its unit fixtures and
   its e2e assertion in `tests/forge-e2e.test.ts` (the forge's exit gate).

---

## 2. Phase map

| Phase | Deliverable | Depends on | Size |
|---|---|---|---|
| **0** | Proposal + research (done) | — | — |
| **1** | `ForgeFeed` type + `SiteProfile.feeds` + scaffold assert (managed-only) + manifest | 0 | S |
| **2** | `renderFeedRouteTs()` — the `/api/<name>` endpoint (cache, timeout, cap, projection, fail-soft) | 1 | M |
| **3** | Island primitives: `FeedList.astro` / `FeedCard.astro` + the client refresh island | 2 | M |
| **4** | `verify --feeds` gate + `feed_get` MCP tool + tests | 2, 3 | M |
| **5** | Reference site: a `feeds` profile through the full loop (scaffold → build → verify) | 1–4 | S |
| **6** | NUGL run (the driver): `sites/nugl.json` + design pass + corpus + redirects | 5 | L |

**Sizes** are relative: S ≈ 0.5 dev-day, M ≈ 1–2, L ≈ 3–5.

### Why this order

- **1 before 2**: the type is the contract everything else reads; getting
  `SiteProfile.feeds` right (and its fail-closed assert) is the smallest
  change that makes a feed *expressible*.
- **2 before 3**: the island can be written against a real route; an island
  first would invent the envelope twice.
- **3 before 4**: `verify --feeds` must check the *rendered* page (no upstream
  origin in HTML, `imageHosts` respected), not just the route.
- **4 before 5**: the gate is what makes a reference site worth trusting.
- **5 before 6**: NUGL is a *use* of the mechanism, not its test bed; a
  generic reference site catches generality gaps NUGL would hide.

---

## 3. Phase 1 — the contract (`lib/types.ts`, `lib/scaffold.ts`)

### 3.1 `lib/types.ts`

Add the block beside the other optional profile blocks (the 135 `deploy`
pattern — every field optional, an absent block writes nothing):

```ts
/** Proposal 223 — one live third-party JSON feed read at request time. */
export interface ForgeFeed {
	/** Route slug: the generated route is `/api/<name>`; also the island's id. */
	name: string;
	/** Absolute HTTPS URL. The runtime's ONLY fetch target. */
	url: string;
	/** Cache lifetime, seconds. Default 300. */
	ttl?: number;
	/** Allowlisted item keys copied into the response. Absent = all (capped). */
	fields?: string[];
	/**
	 * 'opaque'  — upstream body passes through under `items`.
	 * 'envelope' — a normalised `{ items, total, retrieved_at, stale }`.
	 * Default 'envelope' (the route always presents a stable shape).
	 */
	shape?: 'opaque' | 'envelope';
	/** Hard cap on emitted items. Default 120. */
	maxItems?: number;
	/** Extra image hosts (a publisher CDN) for the CSP `img-src` + SmartImage. */
	imageHosts?: string[];
	/** Keep only these upstream `category` values. Absent = all. */
	topics?: string[];
	/** Display title on the rendered list. Optional. */
	title?: string;
}

// on SiteProfile:
	/** Proposal 223 — live third-party feeds (managed tier only). */
	feeds?: ForgeFeed[];
```

Also add `feeds: 'gate' | 'advisory' | 'auto'` to the addressable gate list in
`lib/gate-policy.ts` (`FORGE_ADDRESSABLE_GATES`), so a site can downgrade it.

### 3.2 `lib/scaffold.ts` — the assert + the manifest

In the pre-flight (beside the `deploy.runtime` / `commerce.onSite` asserts,
~L5198–5246):

- **Assert**: `feeds?.length > 0` on a non-managed tier → throw, naming the
  tier: `"feeds require deploy.runtime: 'managed' — a static build has no
  runtime to read a live feed."` (mirrors the `commerce.onSite` wording).
- **Sanitise**: reject an empty `name`, a `name` with `/`, a non-`https:`
  or non-public `url`, a `ttl` outside `30…86400`, a `maxItems` outside
  `1…500`. Each rejection is a named error, never a silent default.
- **Manifest**: `nvoos.json` gains `feeds: [{ name, url, ttl, maxItems }]`
  (URLs are public, no secret — the 135 `manifest.mcp` precedent). An absent
  `feeds` writes no key.

### 3.3 Tests

- `tests/scaffold.test.ts`: a static profile with `feeds` throws; a managed
  one records the manifest (and the URL is in it); a bad `url` / `name` /
  `ttl` throws a *named* error; an existing profile without `feeds` is
  byte-identical to the golden (the compatibility test).

---

## 4. Phase 2 — the route (`lib/managed-runtime.ts` → `renderFeedRouteTs`)

### 4.1 One emitter, one file

Add `renderFeedRouteTs( feeds: ForgeFeed[] ): string` to
`lib/managed-runtime.ts`, beside `renderApiProxyTs()` (L330) — it is the same
kind of emitted text file. It writes ONE route per feed:

```
src/pages/api/feed/<name>.ts    ← rendered from the emitter
```

The scaffold calls it only when `feeds?.length` and emits the CSP
`img-src` hosts + the Astro Image remote allowlist from `imageHosts`
(the existing `media.hosts` path, ~L40 of `astro.config.mjs`).

### 4.2 Handler contract (the emitted file, in order)

1. **Allowlist.** The URL is the generated constant for this feed. Never a
   query param, never a header. Reuse `lib/ssrf.ts`'s `assertPublicHttps()` at
   *generation* time (the value is fixed at build) and a final `https:` check
   at runtime.
2. **Cache.** An in-process TTL cache keyed by feed name (the module's own
   `Map`; no external store). Hit → serve. Miss → `fetch()` with
   `AbortSignal.timeout(5000)` and a 1 MB read cap (stream-accumulate, abort
   past the cap).
3. **Projection.** Keep only `fields`; filter `topics`; slice `maxItems`;
   emit `{ items, total, retrieved_at, stale }`.
4. **Headers.** Always:
   `Cache-Control: public, max-age=<ttl>, stale-while-revalidate=<ttl*4>,
   stale-if-error=86400` — and never combined with `must-revalidate` /
   `no-store` (RFC 5861 caveat, research §2.2).
5. **Fail-soft.** Any fetch error → serve the last good copy with
   `stale: true` + `X-Feed-Stale: 1` (if none, the snapshot — §6.3); if
   there is no copy at all → `502` typed JSON, never a 500.
6. **Public.** No gate, no auth — a published wire is public (165 is for
   previews only).
7. **Never log the body.** A failure logs `{ feed, status, ms }` only.

### 4.3 The fetch helper — reuse, not re-invent

`lib/managed-runtime.ts` already emits `renderProxyHelperTs()` (the shared
server-to-server helper). The feed route imports it — one fetch policy in
the emitted project, not two.

### 4.4 Tests (`tests/managed-runtime.test.ts` + a fixture feed server)

- The generated route compiles (`astro check`), answers `200`, carries all
  three `Cache-Control` directives.
- A cold fetch then a warm fetch: second is a cache hit (upstream recorder =
  one call).
- `fields`/`topics`/`maxItems` projection: an extra upstream key never
  appears; a capped list is capped.
- Timeout: a slow upstream → the route answers the last good copy with
  `stale: true` within ~5 s.
- **Fail-soft with no copy**: `502` typed JSON.
- The upstream URL appears **nowhere** in the route's JSON (it is a
  *generated constant*, not an echoed field).

---

## 5. Phase 3 — the islands (the render seam)

This is the part the request calls out: *keep the islands where needed*. The
rule that decides it is freshness-vs-SEO, not preference.

### 5.1 The decision table (a site, any site)

| The surface | Needs the feed in the HTML? | Seam |
|---|---|---|
| A public index page (`/news`, a category list) | Yes — it is an SEO/doc surface | **SSR page** (`render = 'ssr'`, `Astro.props` from the route) |
| A featured pick on a home page | No — decoration over content | **Island** (hydrate from `/api/feed/<name>` after load) |
| A sidebar / "latest" rail | No | **Island** |
| An item detail page | Yes — the item *is* the content | **SSR page** |
| Search | Never the wire | **Not in scope** (Pagefind indexes the built site) |

Two rules that keep it safe:

- **One read path.** Every seam reads `/api/feed/<name>` — the SSR page via a
  server-side `fetch` to its own route; the island via a client `fetch`. No
  component ever calls the upstream.
- **A feed is a progressive enhancement.** The page renders its empty state
  when the island fails; the SSR page renders the last good copy when the
  route is stale. The site still works with the feed switched off.

### 5.2 The components

- `src/components/FeedCard.astro` — one item: title, publisher attribution
  (`publisher_name` → `publisher_url` with `rel="noopener"`), category chip,
  `published_at`. **Text-only when `image_url` is null or its host is not in
  `imageHosts`.** No `set:html`; every field escaped.
- `src/components/FeedList.astro` — a list (or a grid) of `FeedCard`, with a
  **"Live / updated <time>"** stamp from `retrieved_at` and a stale badge
  when `stale`.
- `src/components/FeedIsland.astro` — `FeedList` + a small `<script
  is:inline>` that fetches the route once after load, renders the stripped
  list if the server render was empty (the home "fresh pick" case). **No
  `client:*` directive** — the template ships no islands today (CSP + the
  `ClientRouter`-free rule, 130); an inline script is the sanctioned shape.

### 5.3 The scaffold wiring

- A feed declared in a profile → the scaffold emits the SSR route when the
  profile sets `feeds[].render: 'ssr'` (a field, not a guess — default
  `island`).
- The island is the default because it costs nothing on the static tier's
  performance budget; an SSR page is an explicit opt-in.
- The scaffold's page inventory: a feed does **not** create a page. A page
  opts in (`/news` names the feed in its profile front matter), so a profile
  with a feed but no page is valid — it just has no surface.

### 5.4 Tests

- The island renders empty when the route 404s (the "feed switched off"
  test).
- A feed item with an unlisted image host renders the text card.
- A `<script>` in a feed item's `title` is escaped in the DOM (the XSS
  fixture: feed data is never `set:html`).
- The SSR page contains the wire in the HTML; the island page does not
  (the SSR-vs-island assertion).

---

## 6. Phase 4 — the gate and the tool

### 6.1 `lib/feed-audit.ts` — `verify --feeds`

A new gate beside `lib/tracking-audit.ts` / `lib/seo-audit.ts`, addressable
like every other gate (`verify.gates["feeds"]`). Checks:

| Check | Fails when |
|---|---|
| route-answers | a declared feed's `/api/<name>` 404s or 502s |
| cache-header | `Cache-Control` is missing `max-age` / `stale-while-revalidate` / `stale-if-error` |
| no-upstream-origin | the upstream `url` appears in any built HTML |
| image-hosts | a rendered `<img>` on a feed card points at a non-`imageHosts` host |
| public | the route is gated (a `x-nvoos-gate` header) |
| not-a-collection | a feed name appears in `sitemap.xml`, `llms.txt`, or the Pagefind index |
| stale-path | with the upstream forced down, the route still answers (the fail-soft check) — the e2e-only leg |

The first six run against a built site; the stale-path is an e2e fixture.

### 6.2 `mcp/` — `feed_get`

A read-only tool (the `registry.ts` `ToolDef` with `write: false`, the
`feed_list` sibling), returning the envelope with `stale` — never the raw
body. Declaration in the parity gate (
`bin/check-astro-app-parity.mjs`): if velocity ever grows a same-named tool,
it moves into `SHARED_MCP_TOOLS`; the plan records that now.

### 6.3 The snapshot as zero-state

`forge analyze` / a `feed-snapshot` step writes
`src/content/<name>.snapshot.json` (the last known copy, **never** a
collection, never a route). The route serves it only when it has no in-process
copy. It is opt-in (`feeds[].snapshot: true`) because a snapshot is a
committed artifact the operator may not want.

### 6.4 Tests

Each audit check has a positive and a negative fixture (the forge's gate
discipline: a check that cannot be evaluated is **skipped**, never passed).

---

## 7. Phase 5 — the reference site

A minimal, generic reference profile (`sites/feeds-reference.json`) — **not**
NUGL — with one feed pointed at a local fixture server and one page using
the island, one using the SSR seam. Runs through the full loop:

```
forge check  →  scaffold  →  npm install  →  astro build  →  verify --feeds
```

The e2e gate gains the assertion: a scaffolded site with a feed builds, the
route answers, the island hydrates, `verify --feeds` passes, and a static
profile with `feeds` still throws.

**Why before NUGL:** NUGL has 537 posts, a design pass, a redirect map and a
gated staging host — a failure in Phase 1–4 would be buried in that noise. A
reference site isolates the mechanism.

---

## 8. Phase 6 — the NUGL run (the driver)

Not a phase of *this* mechanism: it is the first *use*. Its steps are
recorded so the two tracks don't get tangled:

1. **Source**: `staging.nugl.com`, the Under Construction plugin **off**, a
   WP application password in `.env` (152's `WP_APPLICATION_USER` /
   `WP_APPLICATION_PASSWORD`).
2. **Profile**: `posts` + `pages` collections; `deploy.runtime: 'managed'`;
   `feeds: [ wire ]` (the proposal §5.1 entry: `nugl.ai/api/news`, ttl 300,
   the five topics, the publisher `imageHosts`).
3. **Design**: the new `nugl.com` React front end via Proposal 098
   `design_analyze` — **not** the Elementor `home-v2` (research §1.3–1.4).
4. **Corpus decision** (open, proposal §6.4): the WordPress post body vs the
   `/api/v1` normalised field set (`reading_minutes`, `is_sponsored`,
   `has_video`) — this is the one NUGL-specific product decision.
5. **Redirects**: the ~549 legacy slugs the new routes no longer serve —
   `forge redirects` + the 132 stored-rule merge.
6. **Verify**: `--feeds` + the standard gates; the publication gate off
   (the site is public).

---

## 8b. Phase 7 — convert the deployed staging forge site into the NUGL design build

A managed forge site **already runs** against the NUGL source:

```
https://nodejs-1695560-6832307.cloudwaysnodeapps.com
```

Verified 2026-12-22: `GET /api/health` → `{ok:true, runtime:"managed",
targetConfigured:true, publicOriginConfigured:true, revalidateConfigured:true}`;
the HTML is the **forge publication gate's** built-in holding page
(`x-nvoos-gate: coming-soon`, `x-robots-tag: noindex`, `no-store`), and
`/api/feed/wire` answers **404** (`rest_no_route`) — the feed route is not in
this build. The CMS gate probe on `staging.nugl.com` says `mode: off`, so the
gate is **not** coming from the CMS: the deployed artifact carries a forced
coming-soon state (built while gated, or `gate.generated.json` written with a
mode).

So the work is **not** a green-field forge run — it is a *conversion* of a
live staging site into the design build. The conversion is gated by two
preconditions (see §8b.3), and it must not be done blind: the holding page
hides everything, so there is a **make-it-visible** step first.

### 8b.1 What the deployed app already has

| Probe | Value | Meaning |
|---|---|---|
| `/api/health` | `ok:true, runtime:managed` | the managed tier is wired (Node, revalidate) |
| `/` | `x-nvoos-gate: coming-soon` | the publication gate is ON at the runtime |
| `staging.nugl.com/wp-json/nvoos-forge/v1/gate` | `mode: off` | the CMS is **not** requesting the gate |
| `/api/feed/wire` | `404 rest_no_route` | **no feed route** in this build — Proposal 223 not scaffolded into it |

This is consistent with a forge run that predates Proposal 223, scaffolded from
`staging.nugl.com` with the gate forced (or built while the CMS was in
coming-soon). The site is **not** the NUGL design replica yet: no
`feeds` block, no `design_analyze` output, no `sites/nugl.json` in the repo.

### 8b.2 The conversion — what "enhance" means

The deployed site is the **staging forge of `staging.nugl.com`** (old theme).
Converting it into the NUGL design build is the Phase-6 NUGL run performed
**in place**, on the existing app, rather than on a fresh target:

| # | Step | Command / artifact | Gate |
|---|---|---|---|
| 1 | **Make the site visible** — turn the gate OFF first, so the conversion is measured against the real page and not the holding page | `forge gate-install --target <proj> --mode off` (or re-scaffold with the CMS state `off`) → purge; confirm `x-nvoos-gate` is gone | health `ok`, no `x-nvoos-gate` header |
| 2 | **Design pass** — the new `nugl.com` React front end, via Proposal 098 `design_analyze` (the Elementor `home-v2` is the old theme, not the target) | `design` block on `sites/nugl.json` | `forge verify` language parity |
| 3 | **Profile** — `sites/nugl.json`: `posts` + `pages` collections from `staging.nugl.com`, `deploy.runtime: managed`, the `feeds: [ wire ]` block (proposal §5.1) | `sites/nugl.json` | `forge check` (no truncation) |
| 4 | **Corpus decision** — the WP post body vs the `/api/v1` normalised field set (reading minutes, `is_sponsored`, `has_video`) | recorded in the profile / research | product decision — not a build gate |
| 5 | **Scaffold the design build** into the project (or a fresh target) with the design block + `feeds`, `--render ssr` | `forge scaffold sites/nugl.json --target <proj> --render ssr` | `astro check` + `astro build` |
| 6 | **Redirects** — the ~549 legacy slugs the new routes no longer serve | `forge redirects` + the 132 stored-rule merge | `verify --seo` + the redirect map |
| 7 | **Verify** — the feeds gate + the standard gates; gate OFF for public | `forge verify sites/nugl.json --target <proj> --feeds` | scorecard; `verify --feeds` |
| 8 | **Deploy** the converted build to the same Cloudways app (staging FQDN unchanged) | existing managed deploy (mirror push) | post-deploy smoke; `x-nvoos-gate` absent |

### 8b.3 Preconditions (do not convert blind)

1. **A bypass token or the gate off.** The site answers only coming-soon, so
   nothing behind it can be measured from outside. Either mint a preview URL
   with `forge gate-link --target <proj>` (reads `gate.generated.json` +
   `.forge-gate-secret`), or turn the gate off (step 1). Never convert against
   the holding page — a design pass would read it as the site.
2. **The staging WP must be readable.** The forge bridge is present on
   `staging.nugl.com`; the Under Construction **plugin** still fronts the HTML
   (`/` and `/home-v2/` both answer the 3,379-byte holding page). Turn the
   plugin off (or use the `WP_GATE_*` credential path, 152) so `analyze
   --design` sees `home-v2`, not the holding page.
3. **A WP application password** in `.env` (`WP_APPLICATION_USER` /
   `WP_APPLICATION_PASSWORD`) — the `elementor_library` endpoint already 401s,
   so the design layer needs a credential regardless.

### 8b.4 What the conversion changes on the deployed app

| Before (today) | After |
|---|---|
| old-theme forge of `staging.nugl.com` | the **new `nugl.com` design** rebuilt from the reduced design language |
| no `/api/feed/*` route | the `wire` feed route (Proposal 223) + the SSR `/feeds/wire/` page or the island |
| gated `coming-soon` | public (gate off; the site is not a preview) |
| no `nugl.json` in the repo | `sites/nugl.json` (posts + pages + feeds + design) |
| ~549 legacy slugs | the redirect map (132-stored-rule merge) |

### 8b.5 Risks (conversion-specific)

| Risk | Fires when | Mitigation |
|---|---|---|
| Converting against the holding page | gate left on; `analyze --design` reads 3,379 B of coming-soon | precondition 1 — gate off / bypass token first; the design pass reads the *new* nugl.com, not staging |
| Design pass reads the old Elementor theme | `home-v2` used as the design source | the design source is the new `nugl.com` React front end (098), never the old theme |
| Overwrite the live staging app | re-scaffold without a lock | `forge lock` before scaffold; deploy is the mirror push, not a hand copy |
| The deployed app is a different forge run | no profile in the repo matches this FQDN | recreate `sites/nugl.json` and diff the manifest (`nvoos.json`) before deploying — the deployed app's manifest is the source of truth |
| Corpus decision made implicitly | WP body vs `/api/v1` fields | step 4 is an explicit, recorded decision |

### 8b.6 Definition of done (conversion)

> Remaining items are carried by
> [Proposal 226](./226-nugl-design-conversion-implementation-plan.md) — the
> designed NUGL home + `bandParity: false`, the `bands` gate, the corpus
> decision and the deploy, as ordered Phases 0–5.

- [x] gate off (or bypass minted) and the real site confirmed visible — deployment run `51183629664`: `x-nvoos-gate` absent, `gate.generated.json` mode `off`
- [x] `staging.nugl.com` HTML readable (plugin off / gate credential) — the build reads the corpus + media (with the fetch-retry seam)
- [x] flat post URL shape (`routes.posts: "flat"`) — source `/<slug>/` preserved, zero post redirects (§8b.9)
- [x] `/section/<topic>` route (the new design's five section landings) — §8b.10
- [x] `sites/nugl.json`: posts + pages + `feeds: [ wire ]` + design block + `deploy.publicOrigin` (staging app host)
- [x] design pass from the new `nugl.com` (098), not `home-v2`
- [ ] corpus decision recorded — open: `content.source` stays the live WordPress source (not materialized) until the nugl.com cutover
- [x] scaffold + build the converted project (`--render ssr`), `astro check` clean
- [x] redirect map (legacy slugs) merged — 1 row (`/posts/` → `/latest/` 301); flat posts self-map
- [x] `forge verify --feeds` passes (0 fail, 0 warn)
- [ ] standard gates all pass (bands gate: design-rebuild `sections` render no bands) — 11/15 applicable passed, 4 skipped; `bands`/`band flow` skip by design (`bandParity:false`)
- [x] deploy to the same Cloudways app; post-deploy smoke; `x-nvoos-gate` gone

### 8b.7 Phase 6 execution log (2026-12-22)

What was done in this pass, and what is blocked:

| Step | Result |
|---|---|
| `sites/nugl.json` drafted (posts + pages from `staging.nugl.com`, `deploy.runtime: managed`, `feeds: [ wire ]`) | ✅ |
| `forge forge sites/nugl.json --check` | ✅ posts 537 / pages 36 — within caps |
| Design pass from the new `nugl.com` (098 `fetchDesignInput` + `analyzeDesignInput`) | ✅ accent `#c2ff36`, ink `#171916`, surface `#ffffff`, Manrope display/body; written to `design` |
| WCAG fix — `muted`/`line-strong` token overrides (`#4b5146` / `#6c7168`) from the source pool | ✅ that clears the two contrast warnings |
| Scaffold + `npm install` + `astro check` | ✅ 0 errors, 0 warnings |
| Dirty slug `re-up-supply-mel-nugl-tv-live-kushstock-2021%ef%bf%bc` (U+FFFC in the WP slug) | ✅ excluded via `collections[posts].exclude` |
| **`astro build` against staging** | ❌ **blocked** — a remote image 200s with the Under Construction holding page (`text/html`), `inferRemoteSize` → `NoImageMetadata` |
| `forge gate sites/nugl.json` | `gated (under-construction)`; remediation: UnderConstruction Settings → bypass, or the automation role + `WP_GATE_USERNAME/PASSWORD` |
| Redirects / verify / deploy | ⏸ blocked behind the build |

**The one blocker is the Under Construction plugin on `staging.nugl.com`** (precondition
§8b.3.2). It answers every non-`/wp-json` path — including uploads — with the 3.4 KB
holding page at `200 text/html`. The REST corpus is fine (537 posts), so the profile
and design pass are sound; the build fails only on the media path. Remediation needs
**WP admin on staging**: enable the Under Construction bypass and set
`WP_GATE_QUERY`, or add the automation role and set `WP_GATE_USERNAME/PASSWORD`;
then re-run the build (and `verify --feeds`, redirects, deploy).

> **Optional build-side hardening (not this plan's blocker):** a
> `200 text/html` remote image currently fails the whole build at
> `inferRemoteSize`. A content-type guard in the remote-image path (treat a
> non-image response as "no image", warn, and render the plain fallback — the
> same rule the media proxy already applies) would let a gated/misconfigured
> source build instead of aborting. Worth a small follow-up.
>
> **✅ Follow-up shipped (2026-12-22):** the probe is in
> `templates/blog/src/lib/image-host-probe.ts` (`probeRemoteImage`,
> `isImageContentType`) and wired into `SmartImage.astro`: a definitive
> non-image content-type renders the plain `<img>` fallback and warns once per
> URL; a transient probe failure is "unknown" (never strips a real image);
> `NVOOS_FORGE_IMAGE_PROBE=off` disables it. The post-build localizer got the
> same rule (`isImageContentType` in `media-localize-lib.mjs`; the network
> download throws `not an image (content-type …)` in an image context, so the
> stale-snapshot fallback / placeholder path handles it instead of mirroring
> HTML as `<hash>.jpg`). The fixture gained `WP_FIXTURE_GATE_UPLOADS=holding`
> (the staging.nugl.com shape — `/wp-content/uploads/*` behind the holding
> page), with the e2e leg **`forge e2e — gated uploads build`**: the build now
> exits 0, the post detail carries the plain `<img>` URL, and the log names
> the rejected URL. **The NUGL build now completes against the gated staging
> source** (537 posts / 36 pages, `astro check` 0 errors, 1980 images
> optimized, the gated ones degraded). The remaining §8b.6 items (redirects,
> verify, deploy) are unchanged and still need the gate off for the redirect
> map / `verify --feeds` pass and the deploy.

### 8b.8 Follow-up pass — `verify --feeds` and the redirect map (2026-12-22)

Run against the built project (`nugl-build2`, managed/SSR):

| Step | Result |
|---|---|
| `forge verify sites/nugl.json --target … --feeds --minimal` | ✅ `Feeds: declared, non-leaking, allowlisted — 0 fail, 0 warn` |
| Redirect map (`dist/client/redirects.json`) | ✅ 536 rows, all one-hop (`/slug/` → `/posts/<id>/<slug>/`), 0 chain, 0 missing target |
| Stored source redirects (`/wp-json/nvoos-forge/v1/redirects`) | bridge answers 200 but `enabled: false`, 0 rows (`redirection: 0`, `rankmath: 0`) — nothing to merge |
| Parity scorecard | 13/16 gates pass (81%); ✗ **bands** — the design-rebuild `sections` (3 outline ids) render nothing on `/`; ⚠ a11y (82 advisory, heading-order in WP source bodies); – 1 skipped |
| Deploy | ⏸ not run (needs the target app; the deployed app still serves the old gated build) |

**Remaining gap (not the feed):** the forged site's post URL shape is
`/posts/<id>/<slug>/` while the source (`staging.nugl.com`) and the new
`nugl.com` React SPA both serve flat `/<slug>/`. The 096 §0 SEO rule (URL-level
preservation; one-hop 301; internal links, canonicals, sitemap and redirects
pointing at the same URL form) says the flat shape should be preserved. The
new design also has `/section/<topic>` (`business`, `culture`, `wellness`,
`grow`, `recipes`), `/latest`, `/news`, `/shop`, `/advertise`, `/terms`,
`/privacy-policy`, `/cookie-policy` routes; the source has `/category/…` and
`/tag/…` archives. Replicating the flat post URL + a `/section/<topic>` route
is a template-level change (a profile route-shape option); the current
`canonicalPath` only covers extra collections. The `bands` gate fails because
the design `sections` outline (ids only, no section body) renders no bands —
the design block needs the semantic section content (or the band rebuild pass)
before `verify` can pass that gate.

### 8b.9 Flat post routes — `routes.posts: "flat"` (2026-12-22)

Shipped to close the URL-shape gap above. A profile may declare:

```json
"routes": { "posts": "flat" }
```

- **`lib/post-routes.ts`** + **`templates/blog/src/lib/post-routes.ts`** — the
  pure helpers (`postRouteParts`, `postPath`, `postMarkdownPath`,
  `remapPostRedirectTarget`, `resolvePostRouteShape`) and the flat guard
  (`flatPostCollisions`, `assertFlatPostRoutes`, `RESERVED_FLAT_POST_SLUGS`).
  The template copy is byte-compatible with the core (a test pins it).
- **Template**: `[slug].astro` becomes a dispatcher (`PageDetail.astro` /
  `PostDetail.astro`); a flat profile serves the post at `/<slug>/` there
  (the dynamic segment out-prioritises `posts/[...parts]`, which returns `[]`),
  and `[slug]/index.md.ts` serves its markdown. `sitemap.xml`, `feed.xml`,
  `llms.txt`, `redirects.json`, the two index pages and the post/markdown
  routes all read the shape. A stored/operator redirect whose target still
  carries `/posts/<id>/<slug>/` is remapped to `/<slug>/`.
- **Guard**: `assertFlatPostRoutes` runs before `forge forge` and on `--check`
  — a flat slug that collides with a page, a template route or a duplicate
  post slug fails the run with the full list. The `verify` `route keys` gate
  reads the shape too (`findRouteKeyConflicts` takes `routes`).
- **Fixture**: the e2e gained **`forge e2e — flat post routes`** (scaffold →
  check → build, flat post present, no `/posts/<id>/`, sitemap/feed/redirects
  in the flat shape). The `WP_FIXTURE_GATE` / `WP_FIXTURE_GATE_UPLOADS` and the
  feed leg are unchanged.
- **NUGL**: `sites/nugl.json` now has `"routes": { "posts": "flat" }`.
  Guard: **536 post slugs, no page/route collision**. Built (managed/SSR):
  posts at `/<slug>/`, no `/posts/<id>/` route, `sitemap.xml`/`feed.xml` flat,
  `redirects.json` **0 rows** (the source's `/<slug>/` is the rebuilt URL —
  the 301 on every post is gone). `forge verify --feeds` still passes
  (`Feeds: declared, non-leaking, allowlisted`). The `bands` gate still fails
  (3/3 — the design-rebuild `sections` outline renders no bands; a separate
  design-pass gap, unchanged). A build against staging hit a transient
  `fetch failed` on `astro`'s image transform (a network blip, not the gate —
  the retry exited 0); <Image> transform failures are not caught, unlike the
  content-type probe.

### 8b.10 Section landings — `/section/<topic>` (2026-12-22)

The new `nugl.com` design has five section landings (`business`, `culture`,
`wellness`, `grow`, `recipes`), each a topic page listing that category's
posts. The WP source has categories (`business`, `culture`, `wellness`,
`grow`, `cooking`) and renders `/category/…` archives — the profile maps each
section to its source category slug, so the landing is a *client of the
category taxonomy*, not a new taxonomy.

- **`SiteProfile.sections`** (`lib/types.ts`) — `ForgeSectionLanding[]`:
  `{ slug, category, title?, description? }`. `slug` is the public
  `/section/<slug>/` segment; `category` is the WP category **slug** to filter
  by (NUGL's `recipes` maps to the WP `cooking` category).
- **`lib/scaffold.ts`** — normalizes `declaredSections` (reserved-slug guard:
  `RESERVED_SECTION_SLUGS`), emits `sections` in the manifest only when
  non-empty, and prunes `src/pages/section` when the profile declares none
  (the same budget discipline as the managed-only `surfaces` prune).
- **Category slugs from `_embed`** — `extractCategorySlugs(entry)` in
  `lib/wp-loader.ts` reads `_embedded['wp:term']` and keeps only
  `taxonomy: 'category'` terms. A wo/v2 entry's own `categories` field is
  an array of term **IDs**, not slugs; the landing filters by slug.
  **Gotcha**: WordPress only attaches `_embedded` when `_links` is in
  `_fields` — with `_fields` pruning + `_embed=1` but no `_links` the
  `_embedded` payload is absent (verified 2026-12-22). `WpClient.fetchAll`
  now adds `_links` and `_embedded` to `_fields` whenever `embed` is on.
- **Template** — `templates/blog/src/pages/section/[section].astro`
  (`getStaticPaths` from `manifest.sections`; filters posts by
  `post.data.categories.includes(section.category)`; renders
  `.section-landing` / `.page-header` / `<h1 class="page-head-title">` /
  `ul.post-list` with `postPath(post, postShape)` — flat `/<slug>/` in a
  flat profile). `section/[section]/index.md.ts` is the markdown variant.
  `sitemap.xml.ts` adds `/section/<slug>/` per section; `llms.txt.ts` adds a
  "Sections" block. JSON-LD uses the supported `WebPage` kind (`CollectionPage`
  is **not** a `jsonLdFor` kind).
- **Fixture** — `scripts/wp-fixture-server.mjs` post 1
  (`fjord-merino-sweater`) embeds `grow`; post 4 (`studio-notes-autumn`)
  embeds `cooking`. The e2e flat leg declares
  `sections: [{slug:'recipes',category:'cooking'}, {slug:'grow',category:'grow'}]`
  and asserts `manifest.sections` length, `/section/recipes/index.html`
  lists `studio-notes-autumn` at its flat URL (not `/posts/4/`),
  `/section/grow/index.html` lists `fjord-merino-sweater`, and the sitemap
  carries `/section/recipes/`.
- **NUGL** — `sites/nugl.json` declares the five sections (titles and
  descriptions copied from the nugl.com section pages). Scaffolded window
  build: all five `/section/<slug>/index.html` emitted with their titles and
  post lists (business 27, culture 74, wellness 79, grow 45, recipes 19);
  `sitemap.xml` carries all five routes.

**Related — the `inferSize` abort (nugl.com, 2026-12-22).** `astro`'s
`inferRemoteSize` streams a remote image with no timeout and no retry; one
slow image in a 536-post build threw
`FailedToFetchRemoteImageDimensions` and killed the build. `SmartImage`
now never uses `inferSize`: the build-time probe
(`templates/blog/src/lib/image-host-probe.ts`) reads the image head once
(under a 15 s timeout, ranged GET), parses its dimensions
(`parseImageDimensions` — JPEG SOF, PNG IHDR, GIF, WebP), and passes
`<Image width height>`. A probe that gets no dimensions renders the plain
`<img>` fallback instead — a transient probe failure costs optimization,
never the build. `NVOOS_FORGE_IMAGE_PROBE=off` still disables the probe.
The same build also confirmed the gated-uploads path when a
`text/html` holding page is served: the gated image degrades to the plain
fallback and the log names the URL. `WP_FETCH_TIMEOUT_MS` (content-layer
fetch timeout) can be raised for a slow source; the default stays 15 s. The
build was run with `WP_FETCH_TIMEOUT_MS=120000` because the staging content
layer answer was slow at that moment (a transient latency, not a probe or
gate failure).

---

## 9. Risks (implementation-specific)

| Risk | Fires when | Mitigation |
|---|---|---|
| The emitted route compiles but 500s | the fetch helper is imported wrong | `astro check` + the e2e build are the gate; the route is emitted text, reviewed in the manifest hash |
| A feed silently breaks a page | the island throws | the island is wrapped; the empty state renders; the SSR page renders the last good copy |
| A feed is declared on a static site | a profile mistake | the scaffold throws (Phase 1's assert) |
| The TTL lies | the cache is memory-only and the process restarts | the snapshot as zero-state; `stale-if-error` covers the CDN leg |
| An unlisted image host | the feed adds a publisher | the text card (by design) — a warning in `verify --feeds` names the host to add |
| The wire leaks into the sitemap | a code change | the gate's `not-a-collection` check |
| The upstream is a bot-walled host | a CI runner | the forge's existing `WP_FETCH_PROXY` seam (the feed route is a build-*independent* fetch, so it is a runtime concern — the built site's host must reach it, not CI) |

---

## 10. Definition of done

- [x] `ForgeFeed` type + `SiteProfile.feeds` (optional, byte-compatible)
- [x] Static-tier assert with a named error
- [x] `renderFeedRouteTs()` emitted on the managed tier only
- [x] Route: allowlist, TTL cache, 5 s timeout, 1 MB cap, projection,
  `Cache-Control` (3 directives), fail-soft stale, `502` zero-state
- [x] Output: `MANAGED`-gated. A static build with a feed never emits the route
- [x] `FeedCard` / `FeedList` / `FeedIsland` — text-only fallback, no
  `set:html`, one read path
- [x] SSR seam opt-in via `feeds[].render: 'ssr'` (a generated `/feeds/<name>/`
  page that server-fetches the route)
- [x] `verify --feeds` gate (6 checks) + e2e stale leg
- [x] `feed_get` read-only MCP tool + parity-gate declaration (forward-guard note)
- [x] Snapshot zero-state (opt-in: `feeds[].snapshot` → `sites/<slot>.feeds/<name>.json`
  copied to `src/content/<name>.snapshot.json`; the route reads it on a cold start)
- [x] Reference site through the full loop
- [x] Existing profiles byte-identical (the compatibility test)

---

## 11. Open questions (carried from the proposal)

1. Per-feed vs per-topic fragment TTL — the upstream fans out per topic.
2. First-class operational metadata in the envelope (`mode`, `retrieved_at`,
   `last_good_at`, `partial`, `failed_topics`) or opaque?
3. Snapshot location — `src/content/<name>.snapshot.json` vs the manifest.
4. Search over the wire — separate proposal.
5. NUGL corpus decision (WP body vs `/api/v1` field set).
