# Places preset, migration feed and site profile (2026-12-02)

The forge preset registry is eight names — `blog`, `storefront`, `portfolio`,
`landing`, `docs`, `eca`, `places`, `minimal` (`PRESET_NAMES` in
`lib/presets.ts`). `places` was added with the Pro Places toolkit (#8610); this
file keeps its surface out of the near-limit `SKILL.md`.

## Detection precedence

`suggestPreset()` inspects `site_analyze`'s collections:

1. `eca` — REST base ends `/mcp_ai_eca`, or slug is `eca`.
2. `places` — REST base ends `/mcp_ai_place`, or slug is `place`/`places`.
3. `storefront` — WooCommerce, or any `kind: 'product'` collection.
4. `portfolio` — slug matches `portfolio|projects?|case-stud…|work`.
5. `blog` — default.

An ECA or places catalogue outranks commerce deliberately (a school that also
sells is still an ECA site; a guide that sells gift cards is still a
directory). `landing` and `docs` are explicit-only: shape is operator intent
and the probe cannot see intent.

## Profile and generated files

- Template `blog`, render `static`, surfaces `search + sitemap` (no feed).
- Adds the Places collection from the `mcp_ai_place` CPT: `slug: places`,
  `basePath: /places`, `canonicalPath: 'slug'` (an id alias would publish a
  second indexable copy).
- `lib/places.ts` — `ForgePlaces` config type, `PLACES_DEFAULTS`, and
  normalisation.
- `lib/places-scaffold.ts` — writes `src/lib/places.generated.ts` (base paths,
  country, currency, schema types, partner ids) and names the vendored
  `src/forge/places.ts` (`nvoos-places/v1`). The generated taxonomy reader
  resolves the three facet taxonomies' ID arrays to names once per build.
- `lib/places-ui.ts` — plain-Astro catalogue: index, landings
  (`/what-to-do/<category>/`, `/where-to-go/<location>/`), detail pages and the
  related rail. Server-rendered; the inline script only hides cards for a typed
  query. One JSON-LD `@graph` (most specific LocalBusiness subtype +
  BreadcrumbList). Partner links stay separate groups — Tripadvisor reviews,
  Booking.com booking, Uber Eats ordering — each with its own `rel` and
  disclosure. A static build never embeds partner content.
- **Verify:** a Places profile is a *greenfield* forge — it has no `design`
  block, so it has no design-parity baseline. `forge verify --minimal` (the
  fleet workflow's blocking step) runs the browser-free SEO-head and tracking
  gates and warns that language, token, band and geometry parity were skipped;
  it must not fail on the missing block. A site that SHOULD be a rebuild still
  needs `forge analyze <url> --design --write <profile>`.

## Partner links

In the forge, `places.providers` is the only partner surface — a place record
carries URLs, never ids.

| Provider | Keys | Link |
|---|---|---|
| Tripadvisor | `partnerId`, `trackingUrl` | Network tracking URL wins (destination in `u=`), else `m=<partnerId>`, else the plain listing URL. |
| Booking.com | `affiliateId`, `label`, `currency`, `language` | `aid`, `label`, `selected_currency` and `lang` merge into the property URL; a bare id becomes a search URL. |
| Uber Eats | `trackingUrl`, `affiliateId`, `affiliateParam` | Network tracking URL wins; a bare id is appended only when `affiliateParam` is named; otherwise the store link is plain. |

Rules the builders enforce:

- A tracking URL that is not an absolute `http(s)` URL is ignored (id-or-plain
  fallback), so a typo cannot replace a working destination with a dead link.
- `rel` and the disclosure describe what the link actually does. Booking is
  monetised only with an `affiliateId`; Tripadvisor with a partner id or a
  network tracking URL; Uber Eats only with a network tracking URL — a bare
  id/param pair is analytics-only and stays editorial.
- Monetised: `rel="sponsored nofollow noopener"` plus a visible disclosure.
  Otherwise `rel="nofollow noopener"` and no disclosure (Tripadvisor's plain
  attribution keeps `rel="noopener"`).
- Tripadvisor links are grouped separately from Booking.com and Uber Eats
  CTAs; a static build never embeds licensed Tripadvisor content.
- Programme facts (what to apply for, market availability, commission scope)
  belong in `sites/<name>/PARTNERS.md`, not in this reference.

## Directory Engine migration

`scripts/migrate-places.mjs` turns a Directory Engine (`myjamaica` / `et_*`)
place export into the toolkit's `import_places` feed, a redirect map and a term
manifest:

```sh
node scripts/migrate-places.mjs \
  --in export.json \
  --out sites/<name>.places.json \
  --redirects sites/<name>.redirects.json \
  --terms-in terms.json --terms sites/<name>.terms.json \
  --origin https://example.com --base /places --legacy-base /attraction
```

Facts only — **descriptions are never carried** (the rewritten copy is
editorial work; `details.legacy_content_chars` keeps the old length for
triage), images and review bodies are dropped, and `serve_day` is dropped
because its day-index base is undocumented (the operator confirms days in the
admin). `hours_text` is emitted only when both a time pair exists.

## Reference migration: jamaicas.best

`sites/jamaicasbest.json` is the forge profile; the feed files are
`jamaicasbest.places.json` (123 places), `.redirects.json` (301
`/attraction/<slug>/` → `/places/<slug>/`), `.terms.json` (9 categories, 6
locations) and `.migration.md` (source facts + import steps). Import:

```sh
wp mcp place import sites/jamaicasbest.places.json --format=json --dry-run
wp mcp place import sites/jamaicasbest.places.json --format=json
wp post list --post_type=mcp_ai_place --post_status=publish --format=count   # 123
```

The profile keeps the toolkit prefixes (`/places`, `/what-to-do`,
`/where-to-go`), maps the nine legacy category slugs to schema.org types, and
leaves partner ids blank until affiliate programmes are approved.

## Tests

`tests/places.test.ts` (types/defaults/normalisation),
`tests/places-scaffold.test.ts` (generated config + taxonomy reader),
`tests/places-migration.test.ts` (feed/redirect/term conversion), and
`tests/presets-catalogue.test.ts` / `presets.test.ts` (eight-name catalogue,
detection precedence).
