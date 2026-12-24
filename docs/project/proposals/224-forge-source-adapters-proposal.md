# Proposal 224 — Forge source adapters: make the forge usable beyond WordPress

> Status: **proposal** (2026-12-22).
> Extends Proposal 096 (Astro Forge), 135 (managed tier), 139 (media
> localization), 223 (live feeds — the first non-WordPress data path).
> Driver: the NUGL run (223 §8b) — a site whose corpus is WordPress but whose
> design is a React SPA, and which already needed a non-WP data surface.

---

## 1. The question

The forge generates an Astro site **from a WordPress source** (`wp/v2` +
`wc/v3`). Every part of the pipeline assumes that: the loader, the client,
discovery, media, redirects, the bridge.

Can — and should — it work for **non-WordPress sources** (a headless CMS, a
REST API of one's own, a JSON/GraphQL backend, a static JSON store)?

Short answer: **yes, and the seam already exists** — but it is a `source`
*string* with three hard-coded values (`wp | payload | local`), not an
adapter contract. The right enhancement is to promote it to a **source
adapter interface**, keep WordPress as the reference adapter, and add a
minimal generic REST adapter. Here is the research, the design and the
ordered plan.

---

## 2. What exists today (verified in the repo)

### 2.1 The `source` field — three values, one loader

`WpCollection.source?: 'wp' | 'payload' | 'local'` (lib/types.ts:61). In
`lib/wp-loader.ts`:

- `wp` — the WordPress REST adapter: `fetchAll(restBase)` (+ `_fields`,
  `_embed`, `X-WP-TotalPages` pagination), featured-media resolution by id,
  a `seoFrom` sidecar, `exclude`, `optional`.
- `payload` / `local` — `loadPayloadEntries()`: a **different wire shape**
  (`{ docs, totalDocs, totalPages, page }`, `payloadRestBase()`), a different
  entry extraction (`extractPayloadRaw`), a different slug/id model.

So the forge already has **two wire adapters** — but they are `if` branches
inside one loader function, not a contract. The `local` source is the
`nvoos-commerce/v1/local` envelope (the bridge's local-content CPT), not a
generic "any source".

### 2.2 What is WordPress-specific

| Concern | Today | Adapter-able? |
|---|---|---|
| Collection fetch + pagination | `WpClient.fetchAll` + `X-WP-TotalPages` | yes — per-adapter |
| Field pruning | `_fields` (wp) / `fields` param (payload) | yes |
| Entry → schema projection | `extractPayloadRaw` vs wp's direct map | yes |
| Media | `/wp-content/uploads`, `featured_media` by id | yes — per-adapter |
| SEO sidecar | `seoFrom` (a wp/v2 CPT) | optional per-adapter |
| Discovery | `WpClient.root()` + `wp/v2/types` | yes — per-adapter probe |
| Design pass | reads rendered HTML + CSS (already source-agnostic) | yes — **no change** |
| Feeds (223) | a URL + TTL, delivered by a runtime route | yes — **no change** |
| Redirects | `wp-json` bridge rules + forge URL map | partly — the map is generic, the bridge is WP |
| Gate (152) | WP plugins (UnderConstruction, Elementor, …) | WordPress-only by nature |
| Forms bridge | JetFormBuilder / Elementor Pro | WordPress-only (a generic form receiver is a separate proposal) |

**The wire half is adapter-able. The WordPress-only half (gate, forms bridge,
the `/manage` surface) is not — and should stay WordPress, because it is a
WordPress *plugin*'s surface.** An adapter-beyond-WP site loses those, which
is correct: it has no WordPress to have them.

### 2.3 The precedent: Proposal 223 already went source-agnostic

`feeds` is a URL + TTL — it works for *any* source. The `feed` route, the
island, the `verify --feeds` gate and the snapshot zero-state are all untouched
by the source question. **223 is the first non-WordPress data path in the
forge; 224 is the generalization of the same idea to *content*.**

---

## 3. What "beyond WordPress" means, concretely

Three classes of source a forge should serve:

| Class | Example | Wire | Needs |
|---|---|---|---|
| **Headless CMS** (has a real API) | Payload, Strapi, Sanity, Contentful, Directus | a page envelope (`docs`/`totalPages` or `data`/`meta`) | an **envelope adapter** |
| **Own REST API** | a custom JSON API, a static JSON store | arbitrary JSON | a **mapping adapter** (field → schema) |
| **Flat files** | MDX/markdown already in the repo | filesystem | already partial (the `local` MDX merge) |

The common shape all three need is small:

```ts
/** One content source the forge can read a collection from. */
export interface ForgeSourceAdapter {
	/** The probe: does this profile/URL look like this source? */
	probe(profile: SiteProfile): Promise< boolean >;
	/** Fetch one collection (paginated, bounded, never silent-truncate). */
	fetch(collection: WpCollection, options: FetchOptions): Promise< { entries: unknown[]; truncated: boolean } >;
	/** Entry → the loader's normalised shape (id, slug, title, body, date, …). */
	normalize(entry: unknown): NormalisedEntry;
	/** Optional: the media URL for an entry (featured image, cover, …). */
	media?(entry: unknown): string | undefined;
	/** Optional: discovery summary (name, types, root). */
	discover?(profile: SiteProfile): Promise< SiteSummary >;
}
```

WordPress becomes `createWordPressAdapter()` — the current `wp` branch,
unchanged. `payload`/`local` become `createPayloadAdapter()`. A new
`createGenericRestAdapter()` (the mapping adapter) covers a plain JSON API:
the collection declares the **envelope path** (`items`, `data`,
`meta.total`) and the **field map** (`title: 'name'`, `body: 'content.html'`,
`slug: 'handle'`).

---

## 4. Design decisions

### 4.1 Promote the `source` string to an adapter registry

`source?: 'wp' | 'payload' | 'local'` stays the operator's spelling, but the
loader resolves it through a **registry** (`lib/source-adapters.ts`):

```ts
const adapters: Record< string, ForgeSourceAdapter > = {
	wp: createWordPressAdapter(),
	payload: createPayloadAdapter(),
	local: createPayloadAdapter({ local: true }),
	// …
};
const adapter = adapters[ collection.source ?? 'wp' ];
```

Unknown source → a **named error** at scaffold (fail-closed), never a silent
fall-through to `wp`.

### 4.2 The generic REST adapter — declarative, no code per site

For an arbitrary REST source the profile declares the shape rather than
writing a loader:

```json
{
  "slug": "posts",
  "source": "rest",
  "restBase": "https://api.example.com/articles",
  "envelope": { "items": "data", "total": "meta.total", "page": "meta.page" },
  "map": { "id": "id", "slug": "slug", "title": "title", "body": "content_html", "date": "published_at" },
  "authMode": "bearer"
}
```

That is the whole adapter: pagination keys + field map. It is the same
`map`/`envelope` idea the media-manifest and the feed projection already use
— declared shape, validated, never eval'd.

### 4.3 Auth — one place

`authMode` already covers `application-password` and `wc-consumer`. Add
`bearer` (a token in env, never in the profile — the existing rule).
Per-adapter auth is a resolver, not a branch in the loader.

### 4.4 What stays WordPress-only (deliberately)

- **Gate (152)** — a WP plugin's holding page. A non-WP source has no such
  gate; the gate probe returns `not-applicable` rather than a false `off`.
- **Forms bridge / `/manage`** — a WP plugin surface. A non-WP source's forms
  are the 223 feed/proxy class or a separate form receiver; not this proposal.
- **SEO sidecar** — WordPress-specific; optional per adapter.

The proposal does **not** try to make WordPress-only features come from
nowhere. The adapter contract is the *content* seam, not the plugin surface.

### 4.5 Reuse, don't fork, the pipeline

Everything downstream of the loader stays: sanitize (`lib/sanitize.ts`), the
design pass, the 223 feeds, media localization (139), redirects (132), the
verify gates, the managed tier (135). A new source is one adapter, not a
pipeline.

---

## 5. Should we do it now? — the honest call

**Yes, but as a small seam, not a rewrite.** Reasons:

1. **The seam already exists and is being strained.** `wp | payload | local`
   as `if` branches in one function is the classic before-the-adapter smell.
   The next source (NUGL's `/api/v1`, or a client's own API) would make it
   worse. The right time to extract the interface is *before* the third
   branch lands.
2. **223 already proved source-agnostic data works.** A source adapter is the
   same pattern applied to the collection loader.
3. **The cost is bounded.** The wire half (fetch, normalize, media, auth) is
   maybe 1–2 dev-days for the interface + the WordPress adapter moved behind
   it, with the existing 2,900 tests as the safety net.

**What it is not:** a promise that the forge becomes "any CMS". The
WordPress-only surfaces (gate, forms, manage) stay WordPress — and should.
"Beyond WordPress" means *the content source* is pluggable, not that every
plugin feature is.

### 5.1 The NUGL case doesn't need this (yet)

NUGL's corpus is WordPress (`staging.nugl.com`) — the current `wp` adapter
already reads it. NUGL's *design* is a React SPA (the design pass is
source-agnostic) and its devlog is the 223 feed. So NUGL is **not** a driver
for 224; it is a place where 224's *generic REST* adapter would later help
(the `/api/v1` normalised field set, if that decision goes that way).

---

## 6. Ordered plan (small, additive)

| Phase | Deliverable | Gate |
|---|---|---|
| **1** | `lib/source-adapters.ts`: the `ForgeSourceAdapter` interface + a registry; move the current `wp` branch into `createWordPressAdapter()` (behaviour byte-identical) | the existing loader + e2e tests stay green (the net) |
| **2** | Move `payload`/`local` into `createPayloadAdapter()`; the loader becomes registry dispatch | same |
| **3** | `createGenericRestAdapter()`: `envelope` + `map` + `bearer` auth; validate at scaffold (named errors) | unit + a fixture e2e (a JSON API fixture) |
| **4** | Discovery: a source-agnostic `discover()` probe (WordPress keeps its `wp/v2/types` probe; others describe themselves) | `forge check` still works for wp; a new unit for rest |
| **5** | WordPress-only surfaces return `not-applicable` for non-wp sources (gate probe) instead of a misleading `off` | gate tests |
| **6** | Docs: the adapter contract + "when to use which source" | — |

**Definition of done:** a non-WordPress REST source can be scaffolded and
built end to end with a declared envelope + field map; the WordPress path is
byte-identical; `wp | payload | local` still spell the same things; the
WordPress-only surfaces declare `not-applicable` rather than lie.

---

## 7. Risks

| Risk | Mitigation |
|---|---|
| The refactor breaks the WordPress path | Phase 1–2 are pure moves behind the same tests (the 2,900-test net) |
| `map`/`envelope` becomes a mini-DSL | Keep it to keys + a field map — no expressions, no eval |
| A source that has no design HTML | the design pass is already source-agnostic; a source that only has an API uses tokens/098 |
| Scope creep to "make WP-only features work" | §4.4 — gate/forms/manage stay WordPress; the contract is content only |
| A source lies about its shape | fail-closed validation at scaffold + the verify gates |

---

## 8. Recommendation

**Do it, later, as the small seam — not as a rewrite and not as a promise of
"any CMS".** The immediate work (Proposal 223 + the NUGL run) is unaffected:
the `wp` adapter is unchanged, `feeds` is already source-agnostic, and the
design pass is too. When the next non-WordPress content source actually
arrives, promote the `source` string to the adapter registry (Phase 1–2) and
add the generic REST adapter (Phase 3).

If you want, Phase 1–2 can be done now as a low-risk refactor (it is
behaviour-preserving and fully covered by the existing tests) so the seam is
ready before the next source lands.
