# jamaicas.best — Directory Engine → Places migration

## Source

| | |
|---|---|
| CMS | WordPress 7.1.5, table prefix `ja_` |
| Theme | `myjamaica-child` 1.7.2 (parent `myjamaica`, Directory Engine / AECore) |
| Published places | **123** |
| Categories | 9 in use (Restaurant 74, Tourist spot 21, Hotels 19, Bar / Club 18, Duty Free 5, Cafe / Ice-cream 4, Spa/Massage 3, Specialty Stores 3, Cruise Terminal 1) |
| Locations | 6 (Montego Bay 63, Kingston 24, Ocho Rios 21, South Coast 7, Negril 6, Falmouth 2) |
| Detail URLs | `/attraction/<slug>/` |
| Taxonomy URLs | `/what-to-do/<slug>/`, `/where-to-go/<slug>/` (preserved) |

## What the export carries

- `name`, `slug`, `legacy_id`, `source_url` (`/attraction/<slug>/` for dedupe and redirects).
- Coordinates for all 123 places (`et_location_lat` / `et_location_lng`).
- Phone 112, website 77, a street line for 4, and the legacy locality (`et_full_location`, e.g. "Rose Hall") as `city`.
- `views` (`view_count`), `featured`, `claimable` / `claim_approved`, Google and Twitter profile URLs.
- A human hours line (`hours_text`) for the 31 places with both an opening and a closing time.
- Categories, locations and tags by slug.
- A star rating only where reviews exist: one place, 3.5 from 1 review.

## What it does not carry — and why

- **Descriptions.** 82,239 characters of legacy prose were discarded. Every listing body is
  rewritten by us from facts the directory holds: `scripts/editorial-places.mjs`
  generates them and `EDITORIAL.md` is the review standard. `details.legacy_content_chars`
  records the old length; `details.editorial` records the method (`fact-derived-v1`),
  `reviewed: false`, and a `needs_research` flag for records with no tags and no hours.
- **Images.** `_thumbnail_id`, `cover_image_url` and `avatar` are not copied. Programme photography is re-sourced with rights before publication.
- **Review bodies.** The legacy theme stores aggregate scores only, but any review text stays on the old site.
- **Opening days.** `serve_day` is a serialised list of day indices; the base is
  documented in the theme source (`includes/template.php`): **0 = every day,
  1-7 = Monday-Sunday**. The raw values are in `serve-days.json`. Of the 31
  listings with a time pair, 29 also have days and get structured
  `business_hours`; `hyatt-ziva-rose-hall` and `sandals-royal-plantation` have a
  time pair but no days, so they keep `hours_text` only.

## Import

The feed carries `slug`, so `post_name` is the legacy slug and the redirect map
resolves. It also carries `business_hours` for the 29 listings whose days are
known. A re-run needs `--update-existing` (dedup defaults to `source_url` and
`skip_existing`).

```sh
# 0. Install and activate the Complete plugin, then enable Places Management.
#    Without the toggle the CPT, the REST endpoint and `wp mcp place` do not exist.
wp plugin install ../nvdigital-open-operator-system-oos-complete-1.2.28.zip --activate
wp option patch update wp_mcp_ai_settings enable_places_management 1

# 1. Pre-create the taxonomy terms so the typo'd legacy slug keeps its URL
#    with a clean label ("Spa/Massage", not "spamassage").
wp term create mcp_ai_place_type "Spa/Massage" --slug=spamassage
#    … the rest from sites/jamaicasbest/terms.json (slug + name per taxonomy).

# 2. Preview, then import.
wp mcp place import sites/jamaicasbest/places.json --format=json --dry-run
wp mcp place import sites/jamaicasbest/places.json --format=json

# 3. Verify.
wp post list --post_type=mcp_ai_place --post_status=publish --format=count   # 123
```

## Redirects

`sites/jamaicasbest/redirects.json` maps every `/attraction/<slug>/` to `/places/<slug>/` with a 301. The taxonomy prefixes are unchanged, so `/what-to-do/*` and `/where-to-go/*` need no rule, and `/attractions/` (the old archive) should 301 to `/places/` at the host.

## Forge

```sh
node scripts/forge.mjs sites/jamaicasbest.json --target ../jamaicasbest-frontend --check
node scripts/forge.mjs sites/jamaicasbest.json --target ../jamaicasbest-frontend
```

The profile keeps the Pro toolkit's default prefixes (`/places`, `/what-to-do`, `/where-to-go`), maps the nine legacy category slugs to schema.org types, and leaves the partner ids blank until the affiliate programmes are approved.

The profile is **locked** (`locked: { at, by, reason }`) until the migrated WordPress exposes `wp/v2/mcp_ai_place`: the live Directory Engine site has no Places endpoint, so an unlocked profile fails the whole forge-sites run. A locked profile is skipped with a warning by `.github/workflows/forge-sites.yml` and refused by `scaffold`/`deploy`. Once the import above has run on the new host, return it to the forge. `unlock` clears a profile-only lock even when no project exists yet:

```sh
node scripts/forge.mjs unlock sites/jamaicasbest.json --target ../jamaicasbest-frontend --yes
# …or dispatch forge-sites.yml with force_unlock: true for a single run.
```

## Regenerate

The facts and the editorial layer are two steps: the migration writes records
with `description: ""`, then the editorial pass writes original prose and
structured hours. Re-running the editorial pass is idempotent — it reads the
facts, not its own output.

```sh
node scripts/migrate-places.mjs \
  --in <legacy-export>.json \
  --out sites/jamaicasbest/places.json \
  --redirects sites/jamaicasbest/redirects.json \
  --terms-in <terms-export>.json --terms sites/jamaicasbest/terms.json \
  --origin https://jamaicas.best --base /places --legacy-base /attraction

node scripts/editorial-places.mjs \
  --in sites/jamaicasbest/places.json \
  --serve-days sites/jamaicasbest/serve-days.json \
  --terms sites/jamaicasbest/terms.json \
  --out sites/jamaicasbest/places.json
```

The editorial pass currently reports 123 descriptions (20-53 words), 29
structured hours, 2 text-only hours, and **78 records with no tags and no
hours**. Those 78 are flagged `needs_research`; their pages carry unique
structured data (coordinates, contact, taxonomy) but the prose is only
identity plus catalogue context. Enriching them needs a per-venue research
pass — the website is on file for 44 of them.

## Operational notes (2026-12-03 run)

These are the failures that only surface on a real migration, and the fixes now
carried by the toolkit and the forge.

- **REST `meta` was `null`.** WordPress registers a post type's REST `meta`
  object only when the type supports `custom-fields`. The Places CPT now
  declares it (`addons/pro/includes/tools/places/init.php`). A 1.2.28 install
  must be patched (or upgraded) before a headless consumer can read
  `_place_*`; the fix is confirmed when the public payload's `meta` lists
  `_place_address`, `_place_business_hours`, coordinates and rating.
- **The forge loader drops un-projected fields unless the collection declares
  them `passthrough`.** The Places preset owns that contract (`meta`,
  `content`, the three taxonomy ID arrays) and `renderContentConfig()` now
  resolves the Places collection through it, so a hand-authored or discovered
  profile cannot ship factless records. Without it the build warns
  `123 place(s) loaded without protected meta`.
- **Legacy shortcodes that `echo` corrupt REST JSON.** `[social_connect_page]`
  printed a login form while `content.rendered` was prepared, so
  `/wp-json/wp/v2/pages` returned HTML followed by JSON and the build failed
  with `Unexpected token '<'`. The site now carries
  `wp-content/mu-plugins/zz-jb-rest-social-auth.php` (source kept at
  `sites/jamaicasbest/mu-plugins/`), which blanks that
  shortcode for `REST_REQUEST` only (front-end pages unchanged). The two auth
  pages are also excluded from the static build.
- **Thin landings stay online but are not indexed.** `places.minLandingCount`
  (default 5) marks a category/location page below the floor `noindex,
  follow` and omits it from `/sitemap-places.xml`. This site has 10 indexable
  landings (5 categories, 5 locations); the other 4 categories and Falmouth
  are still built and linked so no legacy URL 404s.
- **Redirects must be declared on the profile.** `sites/jamaicasbest.json`
  carries the 123 `/attraction/*` rules (mirrored into the built
  `nvoos.json`); `dist/_redirects` is materialised from them. A build with no
  `redirects` key emits an empty map even when `redirects.json` exists on
  disk. Postbuild drops — and reports — any rule whose target is not emitted.
- **Build with `ASTRO_SITE`.** Without it the SEO surfaces fall back to
  `http://localhost:4321`; the deployed artifact should be built with
  `ASTRO_SITE=https://jamaicas.best`.

## Partners

Partner identifiers are intentionally blank. `PARTNERS.md` is the go-live
runbook: what to obtain from each programme, the exact profile/WordPress/
Laravel keys, the network `u=` deeplink contract, Jamaica's Uber Eats gap, and
the `sponsored` + disclosure rules the code enforces.
