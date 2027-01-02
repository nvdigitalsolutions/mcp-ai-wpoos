# NV oOS Forge Bridge — wp.org 18-Point Signoff (v0.6.0, 2026-12-11)

Re-upload verification for `nvoos-forge-bridge` 0.6.0. Excluded from the
shipping ZIP via `.distignore` (`WPORG-REVIEW-*.md`).

## Version sweep (all 0.6.0)

| Location | Value |
|---|---|
| `nvoos-forge-bridge.php` header `Version:` | 0.6.0 |
| `NVOOS_FORGE_BRIDGE_VERSION` constant | 0.6.0 |
| `readme.txt` `Stable tag:` | 0.6.0 |
| `readme.txt` `Tested up to:` | 7.2 (readme-only — no PHP-header duplicate) |
| `languages/nvoos-forge-bridge.pot` `Project-Id-Version` | NV oOS Forge Bridge 0.6.0 (regenerated 2026-12-11) |
| ZIP | `build/nvoos-forge-bridge-v0.6.0.zip` (built by `bin/build-nvoos-forge-bridge.py --version 0.6.0`) |

## Validation run (2026-12-11)

| Gate | Result |
|---|---|
| `wp plugin check` (Plugin Check, WP latest, full severity) | **0 ERRORs, 0 WARNINGs** — clean report against the built ZIP |
| `vendor/bin/phpcs --standard=phpcs.xml.dist` | 0 violations (WPCS + PHPCompatibilityWP, min WP 6.0 / PHP 7.4+) |
| `php -l` on all shipped PHP files | No syntax errors |
| wp.org compliance gate (`.github/scripts/check-wporg-compliance.php`) | PASS — 18 artifact files, no trialware signals |
| ZIP shape | 50 entries, single `nvoos-forge-bridge/` top level, 0 backslashes; `readme.txt`, main file, `uninstall.php`, `LICENSE` and `vendor/nvoos/forms-core` present; dev files excluded |
| PHPUnit | Covered by `.github/workflows/phpunit-forge-bridge.yml` (phpcs + PHPUnit + PCP; ERRORs block the PR) |

## The 18 guidelines

| # | Guideline | Evidence |
|---|---|---|
| 1 | GPL-compatible licensing | `License: GPLv3 or later` header + full GPLv3 `LICENSE` in the ZIP; POT header GPLv3 |
| 2 | Developer responsible for contents | Everything in the ZIP is first-party; `vendor/nvoos/forms-core` is the first-party MIT package, bundled by the build (no third-party code) |
| 3 | Stable version always available | SVN runbook: `trunk/` + `tags/0.6.0/` on this commit (`.wordpress-org/README.md`) |
| 4 | Human-readable code | Ships readable PHP only — no minified/obfuscated assets, no build step; `== Source Code ==` links the public repo |
| 5 | No trialware | No paid tiers, upsells, or locked features — the plugin is complete as shipped |
| 6 | SaaS/service permitted | `== External Services ==` documents the GitHub API service (host, data sent, ToS + privacy links); send is disabled until configured |
| 7 | No tracking/phone-home | Single server-to-server POST to the admin-configured dispatches URL, only after enable+URL+token+secret saved; nothing sent to browsers |
| 8 | No remote code/CDN | No enqueued remote JS/CSS; no update/install hooks |
| 9 | Nothing dishonest | N/A — no marketing surfaces |
| 10 | No embedded attribution | No powered-by/credit links emitted anywhere |
| 11 | No admin hijacking | Notices render only on the plugin's own Settings → Forge Bridge page; no `admin_notices` hooks |
| 12 | Readme hygiene | 5 tags, no keyword stuffing, no affiliate links |
| 13 | No bundled WP libraries | Uses core WP APIs (`WP_REST_Controller`, transients, `wp_remote_post`) — no copies |
| 14 | Release discipline | One SVN commit per release (runbook) |
| 15 | Version increments | Version sweep above; trunk readme == stable tag |
| 16 | Complete plugin at submission | Full plugin + `readme.txt` at the ZIP root (verified in the built ZIP) |
| 17 | Trademarks | Slug `nvoos-forge-bridge` starts with our own prefix |
| 18 | Directory team rights | Informational — n/a |

## Reviewer-pattern sweep (recurring finding categories — all clear)

| Category | Result |
|---|---|
| Cron/translation before `init` | No `wp_schedule_event` or translation functions before `init` (debounce uses transients + `shutdown` only) |
| `Tested up to` in PHP header | Absent — readme-only |
| Symlink-safe recursive deletes | No filesystem deletion at all (`uninstall.php` deletes 5 options + 2 transients only) |
| Secrets in localized/admin output | Token/secret are write-only (`type="password"`, masked placeholder, never echoed); no `wp_localize_script` |
| Remote host disclosure | Only `wp_remote_post` to the configured dispatches URL (default `api.github.com`) — matches `== External Services ==` exactly |
| Public REST data leaks | `/health` returns versions + booleans + the URL **host** only; `/preview-tokens/verify` reveals `valid` + site host only after consuming a valid bearer token |
| GET with side effects | **Fixed pre-submission:** `/preview-tokens/verify` is POST-only (consuming a token is a state change) — GET returns 404 |
| Spurious rebuild triggers | **Fixed pre-submission:** autosaves, revisions, and auto-drafts are skipped in the `save_post` handler |
| Deletions missing from the rebuild hook | **Fixed pre-submission:** `delete_post` + `trashed_post` hooks added (the readme already promised deletions) |
| Capability vs docs drift | **Fixed pre-submission:** preview-token minting requires `edit_pages` (editors+) — matches the readme; authors (`edit_posts`) are rejected |
| `load_plugin_textdomain` | Not called (WP ≥ 4.6 auto-loads; `Text Domain`/`Domain Path` headers present) |
| Obscured code / eval / shell | None (grep-verified: no eval/base64/exec/shell/do_shortcode/set_time_limit) |
| Nonce + cap on every write | Settings POST: `check_admin_referer` + `manage_options`; REST mints: `edit_pages`; inbound rebuild: HMAC proof (fail-closed) |

## Design notes a reviewer may ask about (pre-answered)

- **`POST /preview-tokens/verify` consumes the token** (a POST with a
  side effect, deliberately): the endpoint is public by design — the bearer
  token IS the authorization proof, verification is single-use +
  constant-time, and the only side effect is burning a secret the caller
  already holds. This mirrors magic-link verification patterns. A GET on the
  route is not registered (404).
- **`POST /rebuild` is public** with signature-based authorization instead of
  a WP capability: it must be callable by the CI pipeline (an external
  system) without a WordPress login. Without the shared HMAC secret the route
  always returns 401.
- **`save_post` fires for every post type** — but revisions, autosaves, and
  auto-drafts are skipped in the handler, and the debounce (1 per 10
  minutes) plus the disabled-until-configured gate bound the rest.

## Remaining owner-side steps (not code)

1. Request the `nvoos-forge-bridge` slug via the wp.org submission form.
2. SVN checkout + `trunk/` + `tags/0.1.0/` + `assets/` per
   `.wordpress-org/README.md`.
3. Assets: screenshots 1–2, icon 128/256, banner 772/1544 (all captured).

---

## 0.2.0 re-submission — reviewer reply (2026-11-06, review P0TDX399590HGN)

The first review (v0.1.0) reported one finding: **`Rebuild_Webhook::send()`
declared `: array`, but a failed HTTP request returns `WP_Error` — an
uncaught TypeError at shutdown when content changes.** Full write-up in
`WPORG-REVIEW-FINDINGS.md`; the reply draft is `WPORG-REVIEW-REPLY.md`.

### Fix applied

- `send()` return type removed (PHP 7.4 has no union types; the docblock
  already declared `@return array|\WP_Error`). A failed delivery is now a
  silent no-op instead of a fatal error.
- Regression test `test_failed_request_returns_wp_error_without_typeerror`:
  `pre_http_request` returns `WP_Error` → `send()` returns it, and the
  `schedule()` → `send_pending()` shutdown path survives.
- Related-issue sweep: the only other `wp_remote_post` call (Turnstile
  verification) already handles `WP_Error`; no other typed return crosses
  an HTTP result.

### Version sweep (all 0.2.0)

| Location | Value |
|---|---|
| `nvoos-forge-bridge.php` header `Version:` | 0.2.0 |
| `NVOOS_FORGE_BRIDGE_VERSION` constant | 0.2.0 |
| `readme.txt` `Stable tag:` | 0.2.0 |
| `readme.txt` changelog | 0.2.0 entry + the fix bullet; 0.1.0 kept |
| `languages/nvoos-forge-bridge.pot` `Project-Id-Version` | NV oOS Forge Bridge 0.2.0 (regenerated — now includes the forms-bridge strings; 51 msgids) |
| `.wordpress-org/README.md` SVN runbook examples | 0.2.0 |
| ZIP | `build/nvoos-forge-bridge-v0.2.0.zip` (built by `bin/build-nvoos-forge-bridge.py`) |

### Validation run (2026-11-06)

| Gate | Result |
|---|---|
| `wp plugin check` (Plugin Check, WP latest, `--severity=5`) | **0 ERRORs, 0 WARNINGs** — clean report |
| `vendor/bin/phpcs --standard=phpcs.xml.dist .` | 0 violations (WPCS + PHPCompatibilityWP, min WP 6.0 / PHP 7.4+) |
| `php -l` on all shipped PHP files | No syntax errors |
| PHPUnit (own config, wp-phpunit, WP latest, isolated DB) | **48/48 tests, 133 assertions, OK** (incl. the new regression test) |
| Clean-install activation test (one-off container, `WP_DEBUG` + `WP_DEBUG_LOG` on) | Activation clean; front-page load: no warnings/notices/fatals; `debug.log` empty; no unexpected output |
| CI | `.github/workflows/phpunit-forge-bridge.yml` — phpcs + PHPUnit + PCP gate (ERRORs block the PR); staging list tri-synced with `.distignore` |

---

## 0.3.0 re-submission — stored redirects export (2026-11-09)

The 0.2.0 review fix is retained unchanged. 0.3.0 adds one read-only REST
surface (`GET /nvoos-forge/v1/redirects`) plus its settings/health wiring.

### Version sweep (all 0.3.0)

| Location | Value |
|---|---|
| `nvoos-forge-bridge.php` header `Version:` | 0.3.0 |
| `NVOOS_FORGE_BRIDGE_VERSION` constant | 0.3.0 |
| `readme.txt` `Stable tag:` | 0.3.0 |
| `readme.txt` changelog | 0.3.0 entry (redirect export + health flags); 0.2.0 + 0.1.0 kept |
| `languages/nvoos-forge-bridge.pot` `Project-Id-Version` | NV oOS Forge Bridge 0.3.0 (regenerated — includes the redirects strings) |
| `.wordpress-org/README.md` SVN runbook examples | 0.3.0 |
| ZIP | `build/nvoos-forge-bridge-v0.3.0.zip` — 15 files, built by `bin/build-nvoos-forge-bridge.py` |

### Readme hygiene (PCP warnings cleared)

| Item | Fix |
|---|---|
| Too many tags (6) | Trimmed to 5: `headless, rebuild, webhook, forms, redirects` |
| Short description > 150 chars (164) | Rewritten to 125 chars |

### Validation run (2026-11-09)

| Gate | Result |
|---|---|
| `php -l` on all shipped PHP files | No syntax errors |
| `vendor/bin/phpcs --standard=phpcs.xml.dist .` | 0 violations (exit 0) |
| PHPUnit (own config, wp-phpunit, WP 6.9 / PHP 8.3, isolated DB) | **58/58 tests, 167 assertions, OK** |
| `wp plugin check` (PCP, `--severity=5`) on the built ZIP's shipping shape | **0 ERRORs, 0 WARNINGs** |
| ZIP contents | 15 files; no dev files, hidden files, or `WPORG-REVIEW-*.md` |

### Reviewer notes for the new route (pre-answered)

- **Read-only and opt-in** — the route is registered always but returns the
  empty envelope (`enabled: false`) until the operator turns the export on
  in Settings → Forge Bridge. It never writes.
- **Bounded** — 500 exported rules maximum with an explicit `truncated`
  flag; the query adds `LIMIT MAX+1` so truncation is detectable.
- **Narrowed, never widened** — only enabled, exact-URL rules are exported.
  Regex, query-scoped, unsupported-action, and non-URL match types are
  counted under `skipped` instead of being approximated.
- **No data over-exposure** — no row ids, hit counts, group ids, titles, or
  timestamps leave the server. The response is `{ source, target, type }`.
- **Optional shared token** — an empty token keeps the route public (the
  operator opted in); a non-empty token requires an exact
  `X-Forge-Redirects-Token` / `Authorization: Bearer …` match (`hash_equals`,
  401 otherwise). The readme documents the trade-off.
- **Direct DB reads are to the redirect plugin's own tables only** —
  `{$wpdb->prefix}redirection_items` (+ `_groups`) and
  `{$wpdb->prefix}rank_math_redirections`, existence-checked first, with
  the limit bound through `$wpdb->prepare()`. Both call sites carry a
  scoped `phpcs:disable` for `DirectDB.UnescapedDBParameter` explaining that
  the table name is the fixed prefix + literal suffix.
- **No external calls** — the route reads local tables only; the
  `== External Services ==` section is unchanged (GitHub dispatches +
  optional Turnstile).

### Remaining owner-side steps (not code)

1. Upload `build/nvoos-forge-bridge-v0.3.0.zip` to the review thread / SVN.
2. SVN: copy the ZIP contents into `trunk/`, then tag `tags/0.3.0/`.
3. Optional: capture a third screenshot of the redirects settings section
   (the current two screenshots cover the webhook settings only).

---

## 0.3.1 re-submission — T2 review fixes (2026-11-10)

Review ID: `R nvoos-forge-bridge/vsamtani/5Nov26/T2 10Nov26/4.4RC1 (P0TDX399590HGN)`.
Full write-up in `WPORG-REVIEW-FINDINGS.md`; the reply draft is
`WPORG-REVIEW-REPLY.md`.

### Fixes

- **Form visibility gate** — JetFormBuilder and Elementor form resolution now
  requires a published, non-password-protected carrier. Non-public forms return
  the same typed 404 as a missing form.
- **IP source** — `REMOTE_ADDR` is authoritative; `X-Forwarded-For` is only
  honored behind a configured trusted proxy (`nvoos_forge_bridge_trusted_proxies`,
  empty by default) and then resolved from the rightmost untrusted hop.
- **Response capture** — native `wp_send_json()` calls are captured under an
  ajax-equivalent environment + output buffer instead of terminating the REST
  request.

### Version sweep (all 0.3.1)

| Location | Value |
|---|---|
| `nvoos-forge-bridge.php` header `Version:` | 0.3.1 |
| `NVOOS_FORGE_BRIDGE_VERSION` constant | 0.3.1 |
| `readme.txt` `Stable tag:` | 0.3.1 |
| `readme.txt` changelog | 0.3.1 security/fix entry; 0.3.0 down kept |
| `languages/nvoos-forge-bridge.pot` `Project-Id-Version` | NV oOS Forge Bridge 0.3.1 |
| `.wordpress-org/README.md` SVN runbook examples | 0.3.1 |
| ZIP | `build/nvoos-forge-bridge-v0.3.1.zip` (built by `bin/build-nvoos-forge-bridge.py`) |

### Validation run (2026-11-10)

| Gate | Result |
|---|---|
| `php -l` on modified PHP files | No syntax errors |
| `vendor/bin/phpcs --standard=phpcs.xml.dist .` | 0 violations (exit 0) |
| `phpcs` on `tests/test-forms.php` | 0 violations |
| PHPUnit (own config, wp-phpunit, WP 6.9 / PHP 8.2) | **71/71 tests, 204 assertions, OK** |
| Public write-route gate (`.github/scripts/check-forge-bridge-public-routes.php`) | Exit 0 — both public write routes reviewed; stale allowlist entries fail |
| `wp plugin check` (PCP) | Not re-run locally this round (Plugin Check is not installed in the local stack); run before upload |

### Remaining owner-side steps (not code)

1. Build + upload `build/nvoos-forge-bridge-v0.3.1.zip`.
2. SVN: copy the ZIP contents into `trunk/`, then tag `tags/0.3.1/`.

---

## 0.3.2 re-submission — T2 fixes + gate-state route (2026-11-22)

Upload candidate: `build/nvoos-forge-bridge-v0.3.2.zip` (16 files).
Review ID: `R nvoos-forge-bridge/vsamtani/5Nov26/T2 10Nov26/4.4RC1 (P0TDX399590HGN)`.

The 0.3.1 security fixes (form visibility, client IP, response capture) are
retained unchanged; 0.3.2 is the version uploaded to the review thread because
it also carries the `GET /gate` route and the packaging corrections below.

### Changes since the 0.3.0 submission

- **0.3.1 — T2 review fixes** (see the section above and
  `WPORG-REVIEW-FINDINGS.md`): published-only form resolution for JFB and
  Elementor, `REMOTE_ADDR`-authoritative rate-limit IP with a trusted-proxy
  filter, and ajax-equivalent native-response capture. Same-class sweep:
  routing-carrier override, redirect control characters / object
  deserialization, uninstall transient cleanup; CI public-write-route gate.
- **0.3.1 — managed-frontend revalidation** (shipped in the same code batch):
  optional revalidate endpoint + `NVOOS_REVALIDATE_TOKEN`; disabled until both
  are saved.
- **0.3.2 — read-only gate-state route**: `GET /gate` reports maintenance /
  coming-soon state (booleans, mode keyword, gate-plugin slug) from core,
  Elementor, or WP Maintenance Mode, with a filter for other gates.

### Packaging corrections made in this pass

| Item | Before | After |
|---|---|---|
| `languages/nvoos-forge-bridge.pot` | `Project-Id-Version` 0.3.1; four managed-revalidate strings missing | Regenerated at 0.3.2 — 65 msgids, 0 lost, 4 added |
| `readme.txt == External Services ==` | GitHub dispatch + Turnstile only | Adds the optional revalidate hop (user-configured URL, bearer token, off by default) |
| `readme.txt == Changelog ==` | 0.3.1 entry omitted the managed-tier revalidate setting | 0.3.1 bullet added |

### Version sweep (all 0.3.2)

| Location | Value |
|---|---|
| `nvoos-forge-bridge.php` header `Version:` | 0.3.2 |
| `NVOOS_FORGE_BRIDGE_VERSION` constant | 0.3.2 |
| `readme.txt` `Stable tag:` | 0.3.2 |
| `readme.txt` changelog | 0.3.2 entry (gate route); 0.3.1/0.3.0 down kept |
| `languages/nvoos-forge-bridge.pot` `Project-Id-Version` | NV oOS Forge Bridge 0.3.2 |
| `.wordpress-org/README.md` SVN runbook examples | 0.3.2 |
| ZIP | `build/nvoos-forge-bridge-v0.3.2.zip` — 16 files, readme.txt at the folder root |

### Validation run (2026-11-22)

| Gate | Result |
|---|---|
| `php -l` on every shipped PHP file | No syntax errors |
| `vendor/bin/phpcs --standard=phpcs.xml.dist .` | 0 violations (exit 0) |
| PHPUnit (own config, wp-phpunit, WP latest / PHP 8.2) | **80/80 tests, 229 assertions, OK** |
| `.github/scripts/check-public-write-routes.php` | Exit 0 — every public write route reviewed |
| `wp plugin check` (PCP) against the built ZIP, full severity | **0 errors, 0 warnings** (`PCP_EXIT:0`) |
| POT msgid set diff | 0 lost, 4 added (revalidate settings) |

### Reviewer notes for the new route (pre-answered)

- **Read-only** — `GET /gate` returns `{ maintenance, mode, plugin, checkedAt }`.
  No URLs, template ids, role lists, secrets, or option values other than the
  gate-plugin slug.
- **Disclosure class matches `/health`** — the maintenance state is already
  observable by any visitor (503 / holding page); the route reports which gate
  is responsible, which is what the build pipeline needs to distinguish "gated"
  from "edge cache served an anonymous page".
- **No external calls** — the route reads local options / filesystem state only.

### Remaining owner-side steps (not code)

1. Upload `build/nvoos-forge-bridge-v0.3.2.zip` to the review thread.
2. SVN: copy the ZIP contents into `trunk/`, then tag `tags/0.3.2/`.
3. ~~Optional: capture a third screenshot of the redirects settings section and a
   fourth of the revalidate fields~~ — done 2026-11-22: `screenshot-3.png`
   (Stored redirects) and `screenshot-4.png` (revalidate fields), captured by
   `bin/capture-nvoos-forge-bridge-sections.js`; `readme.txt` and
   `.wordpress-org/README.md` updated in the same commit.

## 0.3.4 upload — initial SVN release (2026-11-26)

The wp.org review approved the 0.3.2 submission (`nvoos-forge-bridge-v0.3.2.zip`,
submitted 2026-11-24). SVN access was granted the same week and the initial
directory release is **0.3.4**, because two user-visible form-dispatch fixes
merged after the submission ZIP was built. Shipping 0.3.2 would have published
a known-broken Elementor path to the directory.

### Changes since the reviewed 0.3.2 ZIP

- **0.3.3 — Elementor dispatch action.** The in-process ajax emulation sent
  `$_POST['action'] = 'elementor_pro_forms'` (the nonce action), but
  `Ajax_Handler::is_form_submitted()` gates on `elementor_pro_forms_send_form`.
  Every Elementor Pro form submission answered "the form is invalid" and
  recorded nothing. The payload is now built by `elementor_request()`.
- **0.3.3 — JetFormBuilder native `form_fields` map.** PHP nests
  `form_fields[name]` keys from a real POST; the bridge's flat JSON/urlencoded
  payload left `$_POST['form_fields']` empty, so JFB saw the submission but not
  its values. `bracket_fields()` mirrors the native shape.
- **0.3.4 — typed 400 for a missing Elementor carrier post.** An Elementor
  submission without `post_id` could never dispatch (the handler resolves the
  widget inside the carrier document); it now returns
  `400 nvoos_forge_form_post_id_required` instead of forwarding the handler's
  generic rejection.

### Packaging corrections made in this pass

| Item | Before | After |
|---|---|---|
| `languages/nvoos-forge-bridge.pot` | `Project-Id-Version` 0.3.2; the 0.3.4 error string missing | Regenerated at 0.3.4 — 66 msgids, 0 lost, 1 added |
| `readme.txt` 0.3.3 entry | omitted the JetFormBuilder `form_fields` fix | bullet added |
| `tests/test-forms.php` | `test_bracket_fields_rebuild_the_native_form_fields_map` called a protected helper → 1 error (83 tests) | reflection-based test; suite green |
| `.wordpress-org/README.md` runbook | examples said 0.3.2 | 0.3.4 |

### Version sweep (all 0.3.4)

| Location | Value |
|---|---|
| `nvoos-forge-bridge.php` header `Version:` | 0.3.4 |
| `NVOOS_FORGE_BRIDGE_VERSION` constant | 0.3.4 |
| `readme.txt` `Stable tag:` | 0.3.4 |
| `readme.txt` changelog | 0.3.4 + 0.3.3 entries; 0.3.2 down kept |
| `languages/nvoos-forge-bridge.pot` `Project-Id-Version` | NV oOS Forge Bridge 0.3.4 |
| `.wordpress-org/README.md` SVN runbook examples | 0.3.4 |
| ZIP | `build/nvoos-forge-bridge-v0.3.4.zip` — 16 files, matches the tree byte-for-byte |

### Validation run (2026-11-26)

| Gate | Result |
|---|---|
| `php -l` on every shipped PHP file | No syntax errors |
| `vendor/bin/phpcs --standard=phpcs.xml.dist .` | 0 violations (exit 0) |
| PHPUnit (own config, wp-phpunit, WP 7.1.5 / PHP 8.2) | **83/83 tests, 239 assertions, OK** |
| `.github/scripts/check-public-write-routes.php` | Exit 0 — every public write route reviewed |
| `wp plugin check` (PCP) against the built ZIP, full severity | **0 errors, 0 warnings** (`PCP_EXIT:0`, plain success line) |
| Clean install from the ZIP with `WP_DEBUG`/`WP_DEBUG_LOG` on | Activated; 8 `nvoos-forge/v1` routes registered; `/health` + `/gate` 200; no `debug.log` |
| POT msgid set diff | 0 lost, 1 added (`nvoos_forge_form_post_id_required` message) |
| Directory ZIP parity | 16/16 files identical after download from downloads.wordpress.org |

### SVN record

| Step | Revision |
|---|---|
| `trunk/` — initial release (16 files) | r3827294 |
| `tags/0.3.4/` — server-side copy of trunk | r3827296 |
| `assets/` — icon-128/256, banner-772/1544, screenshot-1…4 | r3827301 |

Public URL: https://wordpress.org/plugins/nvoos-forge-bridge/ (HTTP 200;
version 0.3.4; all four screenshots served by ps.w.org). The listing page is
cached from the trunk commit and picks up the screenshot section on the next
cache refresh — an assets-only commit does not change visibility.

## 0.6.0 → 0.8.0 re-verification (2026-12-20, pre-upload pass)

The directory is live at 0.6.0; this pass folds in the post-0.6.0 feature
releases before upload: 0.6.1 (front-end redirect exempts site-management
agents), 0.6.2 (JetFormBuilder origin/referrer fix), 0.7.0 (claim engine —
passwordless owner auth and `/claims/*`), 0.8.0 (cannabis licence
verification, team invitations and owner appeals, brand link queue,
`listing-*` read-only meta).

### What this pass changed

- **External Services disclosure (Guideline 6/7):** added the two outbound
  calls introduced by the claim engine, which were not in the readme:
  - **Twilio Verify** (`verify.twilio.com`): optional phone verification —
    `POST .../Verifications` and `.../VerificationCheck`, only when a Twilio
    Account SID, auth token and Verify Service SID are configured; without
    them the call is unavailable. Terms + privacy links added.
  - **Claimed-domain check**: `GET https://<claimed-domain>/.well-known/nvoos-verify.txt`
    (plus a `_nvoos-verify.<domain>` DNS TXT lookup) during DNS/website
    verification of a listing claim.
- **i18n:** POT regenerated via `wp i18n make-pot` — `Project-Id-Version:
  NV oOS Forge Bridge 0.8.0`, **114 msgids added** (the 0.5.0–0.8.0 claim /
  media / licence UI strings), 0 lost.

### Version sweep (all 0.8.0)

| Location | Value |
|---|---|
| `nvoos-forge-bridge.php` header `Version:` | 0.8.0 |
| `NVOOS_FORGE_BRIDGE_VERSION` constant | 0.8.0 |
| `readme.txt` `Stable tag:` | 0.8.0 (changelog + upgrade notice up to 0.8.0) |
| `languages/nvoos-forge-bridge.pot` | NV oOS Forge Bridge 0.8.0 (220 msgids) |
| `.wordpress-org/README.md` | 0.8.0 |

### Validation run (2026-12-20)

| Gate | Result |
|---|---|
| `php -l` on every shipped PHP (PHP 8.1–8.4) | no syntax errors / no deprecations |
| `phpcs --standard=phpcs.xml.dist` (includes + main file + uninstall) | exit 0 (0 errors, 0 warnings) |
| `wp plugin check` (PCP) against the ZIP-shaped tree, full severity | exit 0, **0 ERRORs**, 26 WARNINGs (25 `UnescapedDBParameter` on constant-derived table names, 1 dynamic-hook indirection) — same profile as 0.6.0; no allowlist |
| `check-wporg-compliance.php` (trialware gate) | PASS — no licence-machinery or upsell signals (the `licence` here is a state cannabis *operating* licence, marked `wporg-ok:` in code) |
| `check-public-write-routes.php` | OK — every `__return_true` write route reviewed (`/forms/submit`, `/preview-tokens/verify`, `/auth/request-code`, `/auth/exchange` in the allowlist) |
| POT msgid set diff | 114 added, 0 lost |
| ZIP (`bin/build-nvoos-forge-bridge.py --version 0.8.0`) | 44 plugin files + 31 `vendor/nvoos/forms-core` package files; readme.txt at root; forward-slash entries; no dev files leaked |

### Notes

- The bundled `vendor/nvoos/forms-core` (MIT) ships from `lib/forms-core` —
  the source vendor tree stays dev-only; the build script injects the package.
- The 6 `AIProvider`/`OffloadedContent`-class findings do not apply here;
  forge-bridge's readme External Services now matches the code's outbound
  host list.

---

## 0.9.1 pre-upload — PCP warning cleanup (2027-01-02)

The 0.6.0 → 0.8.0 pass recorded 26 WARNINGs (25 `UnescapedDBParameter`
on constant-derived table names, 1 dynamic-hook indirection) with no
allowlist. This pass clears them to **0 findings** (0 ERRORs, 0 WARNINGs)
at PCP severity 5, without allowlisting.

### What changed

- **`%i` identifier placeholders (WP 6.2+)** — every claim/owner/audit/
  edit/session/invite/brand-link query in `includes/claims/*` and the
  claims state route (`includes/rest/class-nvoos-forge-bridge-claims.php`)
  now passes its table name through `$wpdb->prepare( '… FROM %i …', $table, … )`
  instead of interpolating `{$table}`. The redirects-export reads in
  `includes/rest/class-nvoos-forge-bridge-redirects.php` do the same, and
  their dynamic `{$join}`/`{$where}` fragments are gone (two full
  `prepare()` literals with `%i` for each provider's tables). Fixes all
  25 `UnescapedDBParameter` rows and removes the old
  `PreparedSQL.InterpolatedNotPrepared` suppressions.
- **Dynamic hook annotation** — `REST_Meta::register()` carries a scoped
  `phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound`
  on the `apply_filters( self::FILTER, … )` call; `self::FILTER` is the
  prefixed constant `nvoos_forge_bridge_public_meta`, which WPCS cannot
  resolve from the constant.
- **Minimum WordPress 6.0 → 6.2** — `Requires at least` in the plugin
  header and `readme.txt`, plus `minimum_supported_wp_version` in
  `phpcs.xml.dist`. `%i` is a WP 6.2 placeholder; on 6.0/6.1
  `wpdb::prepare()` would leave it unsubstituted. PHP floor stays 7.4.
  Changelog entry added under `= 0.9.1 =`.

### Validation run (2027-01-02)

| Gate | Result |
|---|---|
| `bin/run-wporg-plugin-check.sh nvoos-forge-bridge --severity=5` | exit 0, **0 ERRORs, 0 WARNINGs** (was 0 / 26) |
| `phpcs --standard=phpcs.xml.dist .` (WPCS + PHPCompatibilityWP, min WP 6.2 / PHP 7.4+) | exit 0 (0 errors, 0 warnings) |
| `php -l` on every changed PHP | clean |
| PHPUnit suite (`phpunit.xml.dist`, WP 7.2 + MySQL 8) | **214 tests, 625 assertions, OK** |

Ships as **0.9.1**: the directory is live at 0.9.0 (uploaded 2026-12-25 with the pre-cleanup code), so the cleanup needs a new version — replacing the existing `tags/0.9.0` would change files without notifying installs.
