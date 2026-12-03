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

- **Descriptions.** 82,239 characters of legacy prose were discarded. The feed sets `description: ""`; every listing body is rewritten by us. `details.legacy_content_chars` records the old length so an editor can triage.
- **Images.** `_thumbnail_id`, `cover_image_url` and `avatar` are not copied. Programme photography is re-sourced with rights before publication.
- **Review bodies.** The legacy theme stores aggregate scores only, but any review text stays on the old site.
- **Opening days.** `serve_day` is a serialised list of day indices with no documented base (0 could be Sunday or Monday); inventing a mapping would put hours on the wrong day. Confirm the days in the admin after import.

## Import

```sh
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

The profile is **locked** (`locked: { at, by, reason }`) until the migrated WordPress exposes `wp/v2/mcp_ai_place`: the live Directory Engine site has no Places endpoint, so an unlocked profile fails the whole forge-sites run. A locked profile is skipped with a warning by `.github/workflows/forge-sites.yml` and refused by `scaffold`/`deploy`. Once the import above has run on the new host, return it to the forge:

```sh
node scripts/forge.mjs unlock sites/jamaicasbest.json --target ../jamaicasbest-frontend --yes
# …or dispatch forge-sites.yml with force_unlock: true for a single run.
```

## Regenerate

```sh
node scripts/migrate-places.mjs \
  --in <legacy-export>.json \
  --out sites/jamaicasbest/places.json \
  --redirects sites/jamaicasbest/redirects.json \
  --terms-in <terms-export>.json --terms sites/jamaicasbest/terms.json \
  --origin https://jamaicas.best --base /places --legacy-base /attraction
```
