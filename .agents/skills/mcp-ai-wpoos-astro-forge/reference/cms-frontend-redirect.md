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
- **CLI content/option writes can fatal inside Breeze.** `wp post update` and
  `wp option update` can die in `WP_Filesystem_FTPext->rmdir()` during
  Breeze's `purge_all_when_post_hidden` (CLI has no FTP credentials). Pass
  `--skip-plugins=breeze` for CLI content/option writes, then purge separately
  (directory clear + Varnish PURGE above).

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

## Cloudflare in front of the CMS admin (2026-12-14)

The public front end can redirect cleanly while `wp-login.php` and `/wp-admin`
still feel broken because of edge bot protection and an origin redirect:

- **Bot Fight Mode cannot be skipped.** Per Cloudflare's docs, Bot Fight Mode
  runs outside the Ruleset Engine, so WAF Custom Rules, Page Rules and Skip
  rules do not bypass it. On the free plan the only fix is turning it off
  (Security → Settings → Bot traffic → Bot Fight Mode). It also auto-enables
  JavaScript Detections — a per-request
  `/cdn-cgi/challenge-platform/scripts/jsd/main.js` is injected (and can
  conflict with CSP hashes). Either turn Bot Fight Mode off, or upgrade to
  **Super Bot Fight Mode**, which supports Skip rules (`phase:
  http_request_sbfm` or `http_request_firewall_managed`; skip options include
  `uaBlock`, `bic`, `hot`, `securityLevel`, `rateLimit`, `waf`) — scope the
  skip to `/wp-admin/*` and `/wp-login.php` only.
- **`/wp-admin` without the trailing slash leaks an `http://` redirect.** On
  Cloudways/nginx the origin answers `/wp-admin` with
  `301 Location: http://cms.example.com/wp-admin/`; Cloudflare proxies that
  response as-is, leaving the browser on plain HTTP. Verify `/wp-admin/`
  (with the slash), or fix it: add a Cloudflare Redirect Rule for the `http`
  + `/wp-admin` path to the `https://` URL (match host, `not ssl`,
  `starts_with(http.request.uri.path, "/wp-admin")`, avoiding a doubled
  slash), or enable `FORCE_SSL_ADMIN` / fix the origin nginx redirect to
  HTTPS. `wp-login.php` itself upgrades to HTTPS at the edge — only the bare
  `/wp-admin` path leaks.
- **Edge latency is visible in TTFB.** A `wp-login.php` request through
  Cloudflare can take seconds longer than the origin response (challenge
  scripts / JS detections); compare an origin-through-`curl --resolve` timing
  with the public URL before blaming WordPress.

## Headless CMS cleanup checklist (2026-12-14)

Even with the front-end redirect enabled, harden the CMS host itself:

1. **Blank, noindex homepage.** Create a page using a minimal blank template
   (`Template Name: Blank (Headless CMS)` in the active child theme) that sends
   `status_header( 200 )`, `nocache_headers()`, `Content-Type: text/html;
   charset=utf-8` and `X-Robots-Tag: noindex, nofollow`, with empty content.
   Set `show_on_front=page` and `page_on_front` to that page ID. This is
   belt-and-braces for cached responses or a disabled/misconfigured redirect.
2. **Draft the old theme homepage.** Back up the old page row and its post meta
   (`wp post get <id> --format=json`, `wp post meta list <id> --format=json`)
   first, then set the old Home page to `draft` (e.g. rename it "Home (legacy)",
   slug `home-legacy`) so it cannot be re-promoted by accident.
3. **Keep pages WooCommerce or the forged frontend still reference
   published** — Shop, Cart, Checkout, My Account, Privacy Policy, Terms,
   Contact Us (form dispatch lives in JetFormBuilder/forge-bridge). Drafting
   these breaks form handlers, checkout/account URLs, or legacy redirects.
4. **Do not mass-draft products/posts** — products feed the commerce contract
   (`nvoos-commerce/v1`, wc/v3), media manifests and builds.
5. Verify after cleanup: `curl -sI https://cms.example.com/` → 301 to the
   public origin; `wp-login.php` → 200; the commerce products endpoint → 200;
   public origin `/` → 200.

## Dead CMS plugin asset references

A forged or captured frontend can keep asset URLs from plugins that were
active on WordPress at capture time but are not installed on the headless CMS
(common: `wp-content/plugins/elementor/assets/lib/eicons/css/elementor-icons.min.css`
in the `<head>`). On the CMS host those URLs either 404 or get caught by the
front-end redirect (301 to the public origin), leaving the browser chasing a
stylesheet that does not exist.

- Grep the built frontend / captured head for `/wp-content/plugins/` paths on
  the CMS host and remove or localise those `<link>`/`<script>` tags.
- Prefer local copies in the Astro `public/` directory for fonts/icons the
  design actually uses; never rely on CMS plugin asset paths from the headless
  origin.

## Gotchas

- **Redirect provenance:** the bridge tags its 301s with
  `X-Redirect-By: nvoos-forge-bridge`. If a redirect lacks the header, check
  Redirection/Rank Math rules, a cache, or the origin (nginx) before editing
  the bridge settings.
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
