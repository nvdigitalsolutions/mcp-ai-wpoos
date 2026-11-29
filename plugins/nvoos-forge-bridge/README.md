# NV oOS Forge Bridge

A standalone WordPress plugin that signs content changes into a CMS-to-CI
rebuild loop. WordPress stays the CMS; the plugin tells your build pipeline
when content moved — signed, debounced, and fail-closed. Any
`repository_dispatch` consumer works (GitHub Actions, Netlify, Vercel,
custom CI); the NV oOS **Astro Forge** (Proposal 096) is the reference
consumer, not a requirement.

## What it does

| Surface | Detail |
| --- | --- |
| Rebuild webhook | Content changes (posts, pages, products, terms — saves, trashes, and deletions; front-page/title/tagline options) schedule one debounced `repository_dispatch` POST with an `X-Forge-Signature: sha256=<hex>` HMAC header (10-minute debounce, in-request dedupe, sent on shutdown so saves never block). Autosaves, revisions, and auto-drafts are ignored. The payload carries a self-verifying signature over `time.nonce` as well — GitHub's dispatch delivery re-serializes the body, so the generated pipeline (`verify-dispatch.mjs`, Forge Phase 3.3) re-verifies that value and fails closed on stale or mismatched dispatches. |
| Inbound trigger | `POST /wp-json/nvoos-forge/v1/rebuild` — accepted only with a valid signature over the body. |
| Preview tokens | `POST /wp-json/nvoos-forge/v1/preview-tokens` (editors+) mints a single-use, 15-minute token; `POST /wp-json/nvoos-forge/v1/preview-tokens/verify` consumes it (POST-only — verification is a state change). Stored hashed only. |
| **Form submissions** | `POST /wp-json/nvoos-forge/v1/forms/submit` — the forged static site's rebuilt forms post here and the plugin dispatches them to the NATIVE handler (JetFormBuilder's form processor or Elementor Pro's form ajax handler), so validation, storage, mail, and post-submit actions run exactly as on WordPress. Gated by: a CORS origin allowlist, per-IP rate limits, a mandatory honeypot + timestamp spam floor (optional Cloudflare Turnstile with `action` + `hostname` pinned), and server-side sanitization of every field. Unknown form → 404; no handler → 501; a caught bot → silent 200. The no-JS fallback is an ordinary form-encoded POST that redirects back to the static page with `?form=ok|error`. |
| Health | `GET /wp-json/nvoos-forge/v1/health` — redacted (versions, booleans, webhook host, forms flags/counts, redirect-export flags/providers). |
| **Gate state** | `GET /wp-json/nvoos-forge/v1/gate` — is the FRONT END gated (maintenance / coming soon), and by what? WordPress core's `.maintenance`, Elementor Maintenance Mode (mode **and** a non-zero template), or WP Maintenance Mode (`wpmm_settings`). Any other gate plugin declares itself through the `nvoos_forge_bridge_gate_state` filter. Read-only and public, the same disclosure class as `/health` — the gate already answers every anonymous visitor with a 503 or a holding page. The payload is booleans, a mode keyword and a plugin slug: no titles, copy, template ids, or role lists. Lets the Astro Forge distinguish "the site is gated" from "an edge cache served a cached anonymous page". |
| **Stored redirects** | `GET /wp-json/nvoos-forge/v1/redirects` — normalizes the rules your redirect plugin already stores into `{ source, target, type }` so a forged static site can keep legacy URLs alive on cutover day. Redirection (`redirection_items`, joined to `redirection_groups` for group status, `match_type = 'url'`) and Rank Math (`rank_math_redirections`, `status = 'active'`, exact comparisons only). Opt-in, read-only, bounded to 500 rules with an explicit `truncated` flag, optional shared token. Only enabled/exact rules are exported; regex, query-scoped, non-URL match types, and unsupported action codes are returned as **skipped counts**, never widened. No row ids, hit counts, group ids, titles, or timestamps leave the server. |

## Consumers

The wire contract is a signed GitHub `repository_dispatch` POST plus a
shared HMAC secret — nothing Astro-specific:

- **NV oOS Astro Forge** (`nvoos-astro-forge`) — the reference consumer;
  its generated pipeline re-verifies the payload proof.
- **GitHub Actions** — a `repository_dispatch` workflow that verifies the
  `X-Forge-Signature` header and rebuilds.
- **Netlify / Vercel / custom CI** — a small receiver that forwards
  verified dispatches to their build hooks works the same way.

Unconfigured, the plugin is a complete no-op: it only ever speaks to the
dispatches URL you set (default `https://api.github.com`).

## Configuration

**Settings → Forge Bridge**: dispatches URL (`https://api.github.com/repos/OWNER/REPO/dispatches`),
a repo-scoped GitHub token with dispatch rights, a shared HMAC secret, and
the event type. The token and secret are write-only — never echoed.

The CI side of the loop (the Forge deploy pipeline) verifies the signature
with the same shared secret and fails closed when it does not match.

**Forms** (the same settings page): enable submissions and allowlist the
static origin(s) that host the forged frontend (one full origin per line).
Optionally add Cloudflare Turnstile (site key + secret) — every submission
must then carry a fresh token whose `action` (`nvoos_forge_form`) and
`hostname` are pinned to your allowlisted origin. The forged site posts JSON
`{ form, post_id?, fields, honeypot, timestamp, page?, token?,
idempotency_key? }` to `/wp-json/nvoos-forge/v1/forms/submit`; the handler
plugins (JetFormBuilder or Elementor Pro) own validation, storage, mail, and
post-submit actions — the bridge only dispatches to them, never reimplements
them. A retry may send the same `idempotency_key` (or an `Idempotency-Key`
header) to replay the first outcome instead of dispatching twice; reusing a key
with a different payload answers `422`. Bodies over 256 KB are `413`, a `429`
carries `Retry-After` plus the IETF `RateLimit` fields, and a
`Sec-Fetch-Site: cross-site` request is rejected at the origin gate.
Submission outcomes surface through `nvoos_bridge_form_submission`
(`status, form, origin, ip, context`); the legacy
`nvoos_forge_bridge_form_submission` action keeps its original signature and
still fires — an audit seam you can wire to any logger.

**Redirects** (the same settings page): enable the export to publish
`GET /wp-json/nvoos-forge/v1/redirects`. The section reports which provider
was detected (Redirection / Rank Math). Set an optional export token when the
site's URL history should not be publicly readable — callers then send it as
`X-Forge-Redirects-Token` (or a Bearer token). The Astro Forge reads this at
build time and merges the rules beneath its own URL-structure map.

## Development

```bash
composer install          # PHPUnit + WPCS
composer lint             # phpcs (own standard)
composer test             # phpunit (own config; WP tests via wp-phpunit)
```

Tests cover: configuration gating, debounce/dedupe, HMAC signing +
verification, the outbound POST contract (intercepted, zero network), REST
routes, capability gates, token single-use/expiry, health redaction, the
forms bridge — origin/rate gates, the honeypot/timestamp spam ladder, the
JetFormBuilder + Elementor dispatch seams (zero HTTP, the checkout-proxy
pattern), captcha (intercepted `pre_http_request`), the typed 404/501
contracts, and the no-JS redirect floor — and the stored-redirects export
(provider adapters against real plugin tables, group/status gating,
normalization, dedupe, bounding, token gate, and the redaction contract).

## wp.org readiness

The `plugin-check` job in `.github/workflows/phpunit-forge-bridge.yml` runs
the WordPress.org Plugin Check gate against the ZIP-shaped plugin tree
(ERRORs block the PR); the shipping shape is defined by `.distignore` (keep
the two exclusion lists in sync). Listing assets (screenshots captured via
`bin/capture-nvoos-forge-bridge-screenshots.js`; icon/banner generated via
Gemini and processed by `bin/process-nvoos-forge-bridge-artwork.js`) and the
SVN upload runbook live in `.wordpress-org/`. The submission ZIP is built by
`bin/build-nvoos-forge-bridge.py`; the 18-point signoff lives in
`WPORG-REVIEW-18POINT-SIGNOFF.md` (excluded from the ZIP).

## License

GPLv3 or later — see `LICENSE`.
