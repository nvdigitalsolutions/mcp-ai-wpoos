=== NV oOS Forge Bridge ===
Contributors: vsamtani
Tags: headless, rebuild, webhook, forms, redirects
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.9.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Signed rebuild webhooks, single-use preview tokens, a static-site form bridge, and a read-only redirect export for WordPress.

== Description ==

NV oOS Forge Bridge is the WordPress half of a CMS-to-CI rebuild loop, and it works standalone. WordPress stays the CMS; the plugin tells your build pipeline when content moved. Any pipeline that can consume a GitHub `repository_dispatch` (or a signed webhook) is a valid counterpart — GitHub Actions, Netlify, Vercel, or a custom CI — including the NV oOS Astro Forge generator, which uses this plugin as its reference bridge.

* **Rebuild webhook** — every post, page, product, or term save/trash/delete, plus front-page setting changes, schedules one debounced, HMAC-signed `repository_dispatch` POST (10-minute debounce, in-request dedupe). Autosaves, revisions, and auto-drafts are ignored — a rebuild is never wasted on content that does not ship. The request carries the `X-Forge-Signature: sha256=…` header AND a self-verifying signature inside the payload (HMAC over `time.nonce`), so the CI pipeline fails closed on spoofed or stale triggers. Disabled until configured.
* **Inbound rebuild trigger** — `POST /wp-json/nvoos-forge/v1/rebuild` accepts only requests carrying a valid signature, so external systems can request a rebuild with proof of the shared secret.
* **Preview tokens** — `POST /wp-json/nvoos-forge/v1/preview-tokens` (editors and above) mints a single-use, 15-minute bearer token; `POST …/preview-tokens/verify` with the token consumes it. Tokens are stored hashed, never in plaintext.
* **Health** — `GET /wp-json/nvoos-forge/v1/health` returns a redacted status (versions, booleans, the webhook host) — never tokens, secrets, or full URLs.
* **Gate state** — `GET /wp-json/nvoos-forge/v1/gate` reports whether the FRONT END is gated (maintenance / coming soon) and by what: WordPress core's `.maintenance`, Elementor's Maintenance Mode, or WP Maintenance Mode. Read-only and public (the same disclosure class as `/health`), booleans + a mode keyword + a plugin slug only. Any other gate plugin declares itself through the `nvoos_forge_bridge_gate_state` filter. The Astro Forge uses it to tell "the site is gated" from "the gate answered a cached anonymous page".
* **Form submissions from a generated static site** — `POST /wp-json/nvoos-forge/v1/forms/submit` accepts the forged site's rebuilt forms and dispatches them to the NATIVE handler (JetFormBuilder's form processor or Elementor Pro's form ajax handler), so validation, storage, mail, and post-submit actions run exactly as on WordPress — the plugin never reimplements form handling. Submissions are gated by a CORS origin allowlist (your static origin, one per line), per-IP rate limits, a mandatory honeypot + timestamp spam floor (optional Cloudflare Turnstile with the `action` and `hostname` pinned to your allowlisted origin), and server-side sanitization of every field. Unknown form → 404; no form handler → 501; caught bots get a silent success. The no-JavaScript fallback is an ordinary form POST that redirects back to the static page with `?form=ok|error`. A retried submission may carry an `Idempotency-Key` header (or `idempotency_key` field) so a double-click or a proxy retry cannot reach the handler twice; bodies are capped at 256 KB, and a `429` reports `Retry-After` with the IETF `RateLimit` fields.
* **Direct revalidation for managed frontends (optional)** — when you supply a revalidate endpoint (the forged site's `POST /api/revalidate` URL) and the shared `NVOOS_REVALIDATE_TOKEN`, a content change also sends the affected cache tags straight to that endpoint over a server-to-server POST, so the managed frontend purges in seconds instead of waiting for a rebuild. Independent of the GitHub dispatch and off until both fields are saved.
* **Stored redirects for a generated static site** — `GET /wp-json/nvoos-forge/v1/redirects` normalizes the redirect rules already stored by **Redirection** (`redirection_items`) and **Rank Math** (`rank_math_redirections`) into `{ source, target, type }`, so a forged static site keeps legacy URLs alive on cutover day. Read-only and opt-in. Only enabled, exact URL matches are exported (max 500, `truncated` reported); regex, query-scoped, and non-URL match types cannot be expressed portably in a static `_redirects` file and are returned as skipped counts instead of being silently widened. An optional shared token gates the endpoint when you do not want your URL structure publicly readable.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install from the WordPress plugin directory.
2. Activate **NV oOS Forge Bridge**.
3. Go to **Settings → Forge Bridge** and configure the GitHub dispatches URL, a repo-scoped token with dispatch rights, and a shared HMAC secret (the CI side verifies the signature with the same secret).

== Frequently Asked Questions ==

= Does it send anything before it is configured? =

No. Without an enabled flag, URL, token, and secret, every hook is a no-op.

= Does it require the NV oOS Astro Forge? =

No. The contract is a signed GitHub `repository_dispatch` plus a shared HMAC secret — nothing Astro-specific. Any build pipeline that consumes it (GitHub Actions, Netlify, Vercel, custom CI) works with this plugin. The NV oOS Astro Forge is the reference consumer, not a requirement.

= What triggers a rebuild? =

Post, page, product, and term saves, trashes, and deletions, plus changes to the front-page, site-title, and tagline options — all debounced to one dispatch per 10 minutes. Autosaves, revisions, and auto-drafts never trigger.

= Are my credentials exposed? =

The token and secret are write-only in the settings UI (never echoed), excluded from the health endpoint, and never logged.

= Does this plugin call any external services? =

Only after you configure it. The rebuild webhook sends one signed POST to the GitHub API host you entered (by default `https://api.github.com`) per debounce window, from your server, containing the repository dispatch payload. Nothing is sent until the URL, token, and shared secret are saved, and no data is ever sent to the browser.

= Does the forms bridge call any external services? =

Only when you enable the optional captcha. With Cloudflare Turnstile selected, each form submission triggers one server-to-server verification call to Cloudflare (`https://challenges.cloudflare.com/turnstile/v0/siteverify`). Without the captcha, the forms bridge makes no external calls at all — it dispatches submissions to your own WordPress form plugins, in-process.

= The site is behind a reverse proxy or CDN — will the per-IP rate limit work? =

The limit keys on the connection's real peer address (`REMOTE_ADDR`). If your host terminates traffic at a trusted proxy (a load balancer, or a CDN that connects from fixed ranges), add that proxy's IP or CIDR range through the `nvoos_forge_bridge_trusted_proxies` filter so the forwarded client address is used. A forwarding header is ignored by default because it is client-supplied and trivially spoofed.

== External Services ==

This plugin connects to the GitHub API (`https://api.github.com`, or the custom dispatches URL you configure) to trigger a rebuild of your generated frontend.

* **What and when:** one `repository_dispatch` POST per content change, debounced to once every 10 minutes, sent server-to-server on the WordPress shutdown hook.
* **What is sent:** the repository dispatch payload (event type, your site URL, and a timestamp/nonce/signature proof the build pipeline re-verifies). The request is also signed with the `X-Forge-Signature: sha256=…` header using the shared secret you configure.
* **No account data is collected or tracked**, and nothing is sent unless you have enabled the webhook and saved a dispatches URL, token, and secret.
* **GitHub Terms of Service:** https://docs.github.com/en/site-policy/github-terms/github-terms-of-service
* **GitHub Privacy Statement:** https://docs.github.com/en/site-policy/privacy-policies/github-privacy-statement

Optionally, when you enable the Cloudflare Turnstile captcha for the forms bridge, each form submission triggers one server-to-server verification call to `https://challenges.cloudflare.com/turnstile/v0/siteverify` (your Turnstile secret plus the visitor's token and IP address). Without the captcha, the forms bridge makes no external calls.

* **Cloudflare Terms of Service:** https://www.cloudflare.com/website-terms/
* **Cloudflare Privacy Policy:** https://www.cloudflare.com/privacypolicy/

Optionally, when you save a revalidate endpoint, each content change also sends one server-to-server POST to that URL (the site you configure — normally your own managed frontend) with the affected cache tags and a `Bearer` token. The target is whatever URL you enter; nothing is sent unless both the URL and the token are saved, and no data goes to NV Digital Solutions.

Optionally, when phone verification is configured for the listing-claim flow (a Twilio Account SID, auth token and Verify Service SID saved programmatically), each claim verification sends one server-to-server POST to `https://verify.twilio.com/v2/Services/{service}/Verifications` (the number being verified) and then to `…/VerificationCheck` (the number and the submitted code) to confirm it. Without these credentials saved, phone verification is unavailable and no request is made.

* **Twilio Terms of Service:** https://www.twilio.com/legal/tos
* **Twilio Privacy Policy:** https://www.twilio.com/legal/privacy

Optionally, when a listing claim is verified by DNS or website token, the claim check fetches `https://<claimed-domain>/.well-known/nvoos-verify.txt` server-side to look for the verification token (and falls back to a `_nvoos-verify.<domain>` DNS TXT lookup). This request goes to the domain the claimant supplies for the listing; no data is sent to NV Digital Solutions.

**NV oOS Complete purchase (optional, user-initiated).** An optional "Get NV oOS Complete" card is shown on the plugin's own settings page while the Complete bundle is not active. This flow runs only after an explicit click: the vendor checkout API (`https://nvdigitalsolutions.com/wp-json/nvoos-checkout/v1`) receives the product id, site URL and addon version, and — after payment — the Stripe payment-intent id, buyer email/country and Terms-of-Service consent timestamp; `https://js.stripe.com/v3/` loads in the browser on demand when the purchase modal opens; after a successful purchase the NV oOS Complete ZIP is downloaded from the signed vendor URL (falling back to `github.com` releases). The free plugin is complete without any purchase. Terms: https://nvdigitalsolutions.com/terms-of-service — Refund policy: https://nvdigitalsolutions.com/refund-policy.

== Source Code ==

The uncompiled source of this plugin lives in the public repository at https://github.com/nvdigitalsolutions/mcp-ai-wpoos under `plugins/nvoos-forge-bridge/`. The plugin ships no compiled assets; everything in the package is the readable source.

== Screenshots ==

1. Settings page for the rebuild webhook before configuration — the warning notice explains that content changes do not trigger rebuilds yet.
2. Settings page after configuring the GitHub dispatches URL, token, and HMAC secret — credentials are write-only, shown masked.
3. Stored redirects section — opt-in export of the rules already stored by Redirection / Rank Math (the provider is detected automatically) with an optional export token.
4. Optional revalidation for managed frontends — a revalidate endpoint and its write-only bearer token; the hop is disabled until both are saved.
5. The "Get NV oOS Complete" upsell card on the settings screen — the vendor checkout is optional; the plugin is complete without it.

== Upgrade Notice ==

= 0.9.1 =
Requires WordPress 6.2 or newer. Database queries now pass table names through the `%i` identifier placeholder in `$wpdb->prepare()`, so identifiers are escaped by WordPress.

== Changelog ==

= 0.9.1 =
* Compatibility: requires WordPress 6.2 or newer (was 6.0). The plugin's database queries now pass their table names through the `%i` identifier placeholder in `$wpdb->prepare()`, so identifiers are escaped by WordPress.

= 0.9.0 =
* New: optional NV oOS Complete purchase card on the Forge Bridge settings page (vendor checkout API; no Stripe keys ship in the plugin).
* New: standalone MCP endpoint (`/mcp`) exposing a read-only `health_status` status tool, plus `/.well-known/mcp` discovery documents.

= 0.8.0 =
* New: Cannabis licence verification. Owners submit their state-issued cannabis licence number, type, state and expiry on `/listings/{key}/licence`; a moderator review sets the status, the public licence line renders only for verified records, and the hourly sweep retires a lapsed licence. (This records a business licence; it is not plugin licensing.)
* New: team invitations and owner appeals. A verified owner invites managers by email; invite tokens expire and are swept. A rejected or expired owner can file an appeal for review.
* New: brand link queue and matcher. Candidate brand ↔ listing links are matched and queued with a confidence score for review.
* New: `listing-*` meta on the core REST record. A forged frontend reads address, coordinates, contact and social fields directly; the keys are registered read-only, so the claim engine remains the only write path.

= 0.7.0 =
* New: the claim engine's machine surface. `/auth/request-code`, `/auth/exchange`, `/auth/logout` and `/auth/me` provide passwordless owner sign-in: a one-time code stored as sha256, a 60-second HMAC assertion, and an opaque, revocable portal token (sha256 at rest, 7-day TTL) so the frontend can hold a session without a JWT or an Application Password.
* New: `/claims/*` — create, verify (email, phone, DNS), dispute, transfer and accept, plus `/claims/mine` and `/claims/events`. Ownership is re-checked server-side at submit; capabilities are re-derived per request.
* New: `/listings/{key}` reads and patches only allowlisted fields. Sensitive fields queue as field-level pending diffs with approve/reject moderation; a live dispute blocks them. `/listings/{key}/managers` adds and revokes team members.
* New: claim tables 1.1.0 (session store, transfer links). Request-code and exchange are throttled per IP and per address.
* New: write guard. Every write surface funnels through `wp_insert_post_data` and the post-meta filters, so a form, AJAX handler or integration cannot edit a claimed listing's title, status, slug or claim-managed fields behind the claim checks; unauthorised column changes are reverted and meta writes refused, with one throttled audit row per blocked shape.

= 0.6.2 =
* Fix: JetFormBuilder submissions from a forged front end on another origin no longer fail with "there was an error trying to submit form". The handler passes the referring page through `wp_validate_redirect()`, which drops every host other than the CMS's own; a forged site is served from a different origin by design, so the handler stored an empty referrer before any action ran. The operator's forms-origin allowlist is now added to `allowed_redirect_hosts` for the duration of the dispatch only.

= 0.6.1 =
* Fix: the CMS front-end redirect exempts site-management agents (BlogVault/MalCare, plus any agent added through `nvoos_forge_bridge_frontend_redirect_exempt_agents`). Their reachability probe requests the home URL; redirecting it made the CMS look unreachable and broke MalCare's connection. The home probe is answered with a minimal 200 so a slow CMS theme render cannot time it out; other paths still reach the CMS.

= 0.6.0 =
* New: CMS front-end redirect. When a forged frontend owns the public domain, enable "Public site (CMS front-end redirect)" and set the public origin; every front-end request 301s there with its path and query string preserved. `/wp-admin`, `wp-login.php`, `wp-json`, `wp-cron.php`, `admin-ajax.php`, previews and (by default) signed-in editors stay on the CMS.
* New: a `NVOOS_FORGE_PUBLIC_ORIGIN` constant in wp-config overrides the stored origin for fleet-wide provisioning.

= 0.5.0 =
* New: `GET /wp-json/nvoos-forge/v1/media` publishes a bounded (2,000-image), cacheable inventory of the media library — dimensions, alt text, parent product and orientation — so a forged frontend can build its media manifest without WP-CLI. Optional `X-Forge-Media-Token`; invalidated on attachment and product-category changes.
* New: `POST /wp-json/nvoos-forge/v1/media/alt` writes alt text for up to 200 attachments per request (requires `upload_files`). The build never touches files.
* New: Settings → Forge Bridge gains a Media inventory section (enabled by default, optional token).

= 0.4.0 =
* New: idempotent retries. A submission may carry an `Idempotency-Key` header (quoted or bare) or an `idempotency_key` field; a retry within ten minutes replays the first outcome instead of dispatching to the native handler a second time. A key reused with a different payload is a `422`, a concurrent retry while the first is still in flight is a `409`, and a malformed key or a header/field disagreement is a `400`.
* New: a 256 KB request-body cap, checked against `Content-Length` before the body is read and again on the bytes actually read (`413 nvoos_forge_forms_too_large`).
* New: `Retry-After` plus the IETF `RateLimit` / `RateLimit-Policy` fields on a `429`, so a client can pace itself instead of guessing.
* Security: a `Sec-Fetch-Site: cross-site` request is rejected at the origin gate. Fetch Metadata is browser-set and page script cannot forge it.
* New: `nvoos_bridge_form_submission` — one audit hook shared with the Astro Bridge, carrying `( status, form, origin, ip, context )` where `context` names the product, the ids, the captcha state and whether the call is an idempotent replay. The existing `nvoos_forge_bridge_form_submission` keeps its original signature and still fires.

= 0.3.4 =
* New: an Elementor submission without the page's `post_id` is answered with a typed `400 nvoos_forge_form_post_id_required` instead of forwarding the handler's generic "the form is invalid". Elementor resolves the widget *inside* the carrier document, so the submission could never succeed — and because the existence check deliberately searches every post, the render was still found, which made the cause invisible.

= 0.3.3 =
* Fix: every Elementor Pro form submission answered "Your submission failed because the form is invalid." and recorded nothing. The in-process ajax emulation sent `$_POST['action'] = 'elementor_pro_forms'` (the NONCE action), but `Ajax_Handler::is_form_submitted()` gates the dispatch on the action the handler is registered under — `elementor_pro_forms_send_form`. The request payload is now built by a single testable `elementor_request()` method so the contract cannot drift again.
* Fix: JetFormBuilder submissions now populate the native `form_fields` map as well as the flat field keys. PHP's own POST parsing turns bracket keys such as `form_fields[email]` into a nested map, and JetFormBuilder's request reads that map; the bridge's flat payload left it empty, so the handler saw the submission but not its values.

= 0.3.2 =
* New: `GET /wp-json/nvoos-forge/v1/gate` — the front-end gate state (maintenance / coming soon) for the Astro Forge's page-session probe (Proposal 152). Detects WordPress core `.maintenance`, Elementor Maintenance Mode, and WP Maintenance Mode; `nvoos_forge_bridge_gate_state` lets any other gate plugin declare itself. Read-only: booleans, a mode keyword and a plugin slug.

= 0.3.1 =
* New: optional direct revalidation for managed frontends — a configured revalidate endpoint (`/api/revalidate`) plus the shared `NVOOS_REVALIDATE_TOKEN` receives the affected cache tags over a server-to-server POST on each content change, so a managed frontend purges in seconds; independent of the GitHub dispatch and off by default.
* Security: the public form endpoint only dispatches to PUBLISHED, non-password-protected forms. A draft, pending, private, trashed, or password-protected JetFormBuilder / Elementor form is treated as unknown (404) instead of being submitted to.
* Security: a submitted field can no longer spoof JetFormBuilder's routing carriers (`_jet_engine_booking_form_id` / `_jet_engine_refer`) to re-target a dispatch to a different form — the resolved, visibility-checked identifier always wins.
* Security: the per-IP rate limit no longer trusts a client-supplied `X-Forwarded-For` header. `REMOTE_ADDR` is used by default; a forwarding chain is honored only when the direct peer is a configured trusted proxy (`nvoos_forge_bridge_trusted_proxies`), and then the rightmost untrusted hop is used.
* Security: the redirects export rejects control characters in stored sources/targets (a newline could inject an extra rule into a static `_redirects` file) and decodes provider columns without instantiating PHP objects.
* Fix: native `wp_send_json()` calls from JetFormBuilder / Elementor no longer terminate the REST request. The dispatch runs with `wp_doing_ajax()` true and the echoed payload is captured under an output buffer, so the bridge always returns its own envelope.
* Fix: uninstall now also removes the hashed per-IP rate-limit transients.

= 0.3.0 =
* New: stored redirect export — `GET /nvoos-forge/v1/redirects` normalizes Redirection (`redirection_items`) and Rank Math (`rank_math_redirections`) rules into `{ source, target, type }` for the forged static site's `_redirects` map. Enabled/group-status aware, exact-URL only, bounded to 500 rules with an explicit `truncated` flag, skipped-count reporting for regex/query/non-URL matches, optional shared-token gate.
* New: health reports `redirectsEnabled`, `redirectsAvailable`, and the detected provider list; Settings → Forge Bridge gains a stored-redirects section with provider detection.

= 0.2.0 =
* New: form submission bridge for forged static sites — `POST /nvoos-forge/v1/forms/submit` dispatches to the native JetFormBuilder / Elementor Pro handlers (origin allowlist, per-IP rate limit, honeypot + timestamp spam floor, optional Cloudflare Turnstile with action/hostname pinning, server-side field sanitization, typed 404/501 contracts, no-JS redirect fallback).
* Fix: a failed rebuild webhook request no longer raises a fatal error at shutdown — the send method no longer declares a return type the HTTP layer cannot honor, so a failed request returns an error object instead of crashing.

= 0.1.0 =
* Initial release: signed rebuild webhook (autosave/revision/auto-draft skip, trash + delete hooks), inbound rebuild trigger, single-use preview tokens (editors+, POST-only verify), redacted health endpoint.
