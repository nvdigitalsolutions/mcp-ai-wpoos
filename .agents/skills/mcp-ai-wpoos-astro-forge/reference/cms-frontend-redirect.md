# CMS front-end redirect (the CMS is not a second public site)

Two-tier topology (Proposal 135): `www.example.com` is the forged frontend,
`cms.example.com` is WordPress. Without a redirect, anyone who reaches the CMS
host gets the WordPress theme — a different header, cart, URL structure and
SEO surface from the site they thought they were visiting. The bridge can 301
the CMS front end to the public origin while leaving the admin and the machine
surfaces alone.

## Settings

Settings → Forge Bridge → **Public site (CMS front-end redirect)**:

| Field | Meaning |
|---|---|
| Redirect the CMS front end | Master switch (default off) |
| Public origin | `https://www.example.com`; empty disables |
| Let editors through | Signed-in users with `edit_posts` keep browsing the CMS (default on) |

Fleet provisioning can skip the database:

```php
define( 'NVOOS_FORGE_PUBLIC_ORIGIN', 'https://www.example.com' );
```

The constant wins over the stored option.

## What is bypassed

- `wp-admin`, `wp-login.php`, `wp-json`, `wp-cron.php`, `admin-ajax.php`,
  `xmlrpc.php` — and `template_redirect` never fires for most of these anyway
- REST requests (`REST_REQUEST`, JSON content type)
- `is_preview()` and the customizer
- signed-in users with `edit_posts` (unless "Let editors through" is off)
- an origin on the CMS's own host (loop guard)
- the `nvoos_forge_bridge_frontend_redirect_target` filter — return `''` to veto

Path and query are preserved; the source's trailing slash is kept (`/shop/`
stays `/shop/`, `/shop` stays `/shop`). A CMS installed under `/blog` strips
that prefix so the public URL is not `/blog/blog/...`.

## The cache trap (this cost a live verification)

`template_redirect` cannot run when a full-page cache answers first. On
Cloudways that is **Breeze** (`advanced-cache.php`) plus **Varnish** in front:

- `rm -rf wp-content/cache/breeze` clears Breeze only. Varnish still serves the
  old `200` with an `Age` header, so `/` looks unredirected while `/shop/`
  (uncached) works — a confusing half-fix.
- Purge Varnish per path from the server; `200` means accepted:

  ```bash
  curl -s -o /dev/null -w '%{http_code}\n' -X PURGE \
    -H 'Host: cms.example.com' http://127.0.0.1/
  ```

- `wp breeze purge --cache=all` may fatal on some Breeze versions; the
  directory clear plus the Varnish PURGE is the reliable pair.

After purging, verify with `redirect: 'manual'` and assert both the status and
the `Location`:

```js
const r = await fetch('https://cms.example.com/shop/', { redirect: 'manual' });
// 301, Location: https://www.example.com/shop/
```

## Management services (MalCare / BlogVault)

A security or backup service probes the home URL to decide whether the site is
reachable. Redirecting that probe makes the CMS look down — MalCare reports
“Couldn't connect plugin since site is down or unreachable” — even though its
callback endpoint works.

- The exempt agents are `BlogVault` and `MalCare` by default, matched
  case-insensitively against the User-Agent. Add more through
  `nvoos_forge_bridge_frontend_redirect_exempt_agents`.
- **Only the home path is exempt.** The probe gets a minimal, no-store 200
  (`DONOTCACHEPAGE` + `nocache_headers`, marker `X-NV-Management-Health: 1`);
  every other path — including a backup crawler's page requests — still 301s to
  the public origin. Exempting all paths lets a crawler's CMS render get cached
  and served to visitors.
- The health response is deliberately tiny: rendering the CMS theme for the
  probe can take 10–25 s and time out the check.
- MalCare's callback requests (`bvmu=1&bvplugname=malcare`) are handled by its
  own mu-plugin before `template_redirect`, so they return the plugin's
  response, not the health page.

When changing this exemption, clear Breeze **and** Varnish first (see the cache
trap above) and probe with a unique query string. A cached theme `200` looks
exactly like a failed exemption; `Age` / `X-Cache` tells you which layer
answered.

## Verification matrix

| URL | Expected |
|---|---|
| `/` | 301 → `https://www.example.com/` |
| `/shop/` | 301 → `https://www.example.com/shop/` |
| `/shop` | 301 → `https://www.example.com/shop` |
| `/?utm_source=x` | 301, query preserved |
| `/` with `User-Agent: BlogVault/1.0` | 200, `X-NV-Management-Health: 1`, no-store |
| `/shop/` with `User-Agent: BlogVault/1.0` | 301 (only the home probe is exempt) |
| `/wp-admin/` | 302 → `cms.example.com/wp-login.php` |
| `/wp-login.php` | 200 |
| `/wp-json/` | 200 JSON |

## Gotchas

- **`wp_safe_redirect()` rejects an unknown host.** The plugin adds the public
  host through `allowed_redirect_hosts`; a custom implementation must too.
- **Previews keep working in strict mode.** `is_preview()` is checked
  independently of the editor bypass, so WordPress's Preview button still
  renders the draft on the CMS.
- **Elementor front-end editing** uses the CMS front end; leave "Let editors
  through" on if the site is edited that way.
- **A cached 200 is not a code bug.** If one path redirects and another does
  not, look for `Age`/`X-Varnish` before touching the plugin.
- **Do not point the origin at the CMS host.** The loop guard makes it a
  no-op, which looks like "the redirect does not work".
