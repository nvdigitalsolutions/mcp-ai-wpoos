# 203 — Two forge capabilities that are present but unusable

| | |
|---|---|
| **Status** | Proposed (2026-12-12) |
| **Depends on** | 131 (SEO head facts), 096 (forge), `nvoos-forge-bridge` 0.6.1 |
| **Affects** | `nvoos-forge-bridge`, `lib/places.ts`, `lib/wp-loader.ts` |

Both were found by using the forge on a real source, and both are cases where
the forge *looks* like it supports something that cannot actually fire.

## 1. The SEO sidecar has no provider

`lib/wp-loader.ts` implements the reader completely:

```ts
export const SEO_SIDECAR_FIELDS = [
  'id', 'slug',
  'rank_math_title', 'rank_math_description', 'rank_math_canonical_url',
  'rank_math_robots', 'rank_math_facebook_title', 'rank_math_facebook_description',
  'rank_math_facebook_image', 'rank_math_twitter_title', 'rank_math_twitter_description',
  'rank_math_twitter_image',
  'yoast_head_json',
];
```

and a profile opts in with `"seoFrom": "/wp/v2/posts/seo"`. `fetchSeoIndex()`
fails soft (`SEO sidecar … unavailable — falling back`).

But `nvoos-forge-bridge` registers colours, forms, gate, health, media and
rebuild — **no SEO route**. So `seoFrom` can only 404, and Rank Math/Yoast
titles, descriptions, canonicals, robots and social images are unreachable on
every forged site.

### Proposed contract

```text
GET /wp-json/wp/v2/<rest_base>/seo        (one route per public, show_in_rest type)
  ?page=N&per_page=100&_fields=id,slug,rank_math_title,…
→ [ { id, slug, …present fields only… }, … ]
```

Rules:

- one route per post type, derived from `get_post_types( [ 'show_in_rest' => true ] )`;
- `id` is the post ID (the loader keys the index on it);
- only return fields that exist — a site without an SEO plugin returns
  `[ { id, slug } ]`, which the loader treats as "no facts", not an error;
- Yoast: expose `yoast_head_json` verbatim (the loader already parses the
  `title`, `description`, `robots`, `og_*`, `twitter_*` shape);
- Rank Math: the flat `rank_math_*` meta above;
- permission: the same read capability as the parent type (`edit_posts` is not
  required to read published metadata — use `is_post_publicly_viewable()`);
- `per_page` capped at 100, `page` supported, no `include=` needed.

**Cannot be verified on the NUGL source**: it has no SEO plugin at all (checked:
zero `yoast|rank|seo` REST namespaces, no plugin in `wp-content/plugins`). Ship
the route with a bridge test that stubs both shapes before wiring `seoFrom`.

## 2. `_place_logo` is dropped between the source and the record

The places CPT stores the brand mark as `_place_logo` (attachment ID) alongside
`_place_gallery`. `PlacesRecord` carries neither, so the loader cannot tell a
logo from a photograph.

Symptom on the live site: a brand's logo filled the 44rem feature slot in the
home picks band, because `placeImage()` falls back to *any* gallery image.
`placePhoto()` filters on filename (`logo|icon|avatar|badge|favicon`) — useless
when the file is `happygreen-1.png`.

### Proposed change

1. Map `_place_logo` → `record.logo` (resolved URL, same pipeline as gallery).
2. `placePhoto()` also rejects any gallery image whose URL equals `record.logo`.
3. Site-side heuristic (`filename stem starts with the slug`) becomes a
   belt-and-braces fallback and can be deleted once (1) is live.

Verification: `happy-green` (`_place_logo` 23434, gallery `happygreen-1.png`)
must stop appearing as a photo in the home band and in area tiles.

## Why not shipped now

- The sidecar cannot be tested against this source (no plugin), and shipping an
  untested REST route into the bridge is worse than the documented gap.
- The logo field requires regenerating the materialized places data for NUGL;
  the site currently works around it with the filename rule.
