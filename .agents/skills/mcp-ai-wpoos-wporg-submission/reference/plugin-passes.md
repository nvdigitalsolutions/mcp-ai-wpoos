# Per-plugin submission passes (case studies)

Detailed pass histories for each standalone plugin. The distilled rules
live in `SKILL.md`; read the matching section when starting a pass on that
plugin.

---

## Second plugin: nvoos-design-system — 1.0.0 pass (2026-11-28)

The addon reached 1.0.0 and cleared PCP with **0 blocking errors**. The pass confirmed the standalone-integration contract and surfaced readme/packaging checks that docs-hub never hit:

- **Readme errors:** `mismatched_plugin_name` (readme title vs header), `plugin_header_tested_up_to_not_allowed` (remove `Tested up to` from the header), `upgrade_notice_limit` (>300 chars), `DiscouragedFunctions.load_plugin_textdomainFound` (drop the manual loader).
- **Hidden file:** `languages/.gitkeep` triggered `hidden_files`. Fix in all three places: `.distignore`, `.gitattributes export-ignore`, staging tar exclude.
- **Hook prefixes:** all `nds_*` filters were renamed to `nvoos_nds_*`, clearing 10 `NonPrefixedHooknameFound` warnings. Do this before 1.0, not after listeners exist; record it in the Upgrade Notice.
- **AI provider:** the first pass kept a disclosed OpenAI/Gemini fallback and accepted 2 advisory rows. The final pass deleted it (below) — the lesson is not to ship the fallback: it adds an API-key surface and a reviewer question for no user benefit once `wp_ai_client_prompt()` exists.
- **Standalone seam:** `nvoos_nds_email_generation_provider` (callable returning HTML) is the only integration seam — no key option, no `Requires Plugins` header, no admin nag.
- **Validation (final):** 163 PHPUnit tests / 481 assertions across 16 files, PHPCS 0 errors and 12 warnings, PHP 8.1–8.4 clean, PCP 0 errors and 0 warnings, POT 390 msgids, 6 screenshots captured.
- **Gate script:** `bin/run-design-system-plugin-check.sh` — same pattern as docs-hub for a no-build PHP addon (stages `.distignore` excludes, runs PCP in a one-off `wordpress:cli-php8.2` container, gates on ERROR minus the allowlist).

### 1.0.0 final pass — reviewer-report follow-up (2026-11-28, later the same day)

A reviewer-style report (enqueue, sanitisation, escaping, prefixes, direct AI provider) was worked through to **0 PCP findings at all** (not just 0 errors). What actually closed each class:

- **`wp_enqueue` compliance:** delete hand-rolled `<style id=…>` printers. Integrations used `wp_head` + `echo '<style>'`; they now hook `wp_enqueue_scripts` and call `wp_add_inline_style()` on a registered handle. The token CSS handle is `wp_register_style( 'nvoos-nds-tokens', false )` + inline. Also replace inline event handlers (`onsubmit="return confirm(…)"`) with a `data-*-confirm` attribute read by the already-enqueued admin JS — inline handlers are not flagged by PCP but a human reviewer will raise them.
- **`AIProvider.DirectIntegration`:** the direct OpenAI/Gemini path, the `ai_provider` selector and the `*_ai_api_key` filter were **deleted**, not documented. `call_provider()` → filter → AI Client → actionable `WP_Error`. PCP then reported no AI rows.
- **Output escaping:** the email-template preview must not `echo $preview`. Render it in `<iframe sandbox="" srcdoc="…esc_attr( $preview )…">`. The empty sandbox blocks scripts/forms/top-level navigation while keeping email CSS/VML fidelity, so a non-destructive HTML validator (below) is safe.
- **Input sanitisation:** `json_decode()` is not sanitisation. Every imported `$extensions`/`$aliasOf`/`$deprecated` value goes through a depth-bounded (≤3), key-capped (≤64), scalar-only `sanitize_meta()` with a 500-char cap before storage.
- **Prefixed storage:** a private CPT must be renamed before 1.0 (`nds_email_template` → `nvoos_nds_email`, meta `_nds_template_*` → `_nvoos_nds_template_*`) **with a one-shot migration** (`set_post_type()` + meta rename behind an option guard) so no reviewer-install ever orphans templates. Hook renames must land in the same release.

**Two bugs that PCP, phpcs, `php -l` and PHPUnit all missed — only live Docker QA found them:**

1. **KSES silently strips email markup on save.** `wp_insert_post()` runs `content_save_pre` → `wp_filter_post_kses` whenever the current user lacks `unfiltered_html` — i.e. every front-end request (where an `init`-hooked seeder runs), cron, and WP-CLI. Stored templates lost `<!DOCTYPE>`, `<html>`, `<style>` and VML, so the audited 94/100 built-ins rendered as broken fragments (82/100, gates failing). Fix: validate the HTML with the plugin's own active-content validator first, then `kses_remove_filters()` → single insert/update → `kses_init_filters()`. Cover it with a test that runs `upsert()` as user 0 and asserts `<style>` survives.
2. **`add_settings_error()` notices die on `admin-post.php` redirects.** Core's `settings_errors()` only merges the `settings_errors` transient when the URL carries `settings-updated` (see `get_settings_errors()` in `wp-admin/includes/template.php`), so every activate/save/import/delete message vanished. Fix: store notices in a user-scoped transient (`nvoos_nds_admin_notices_{user_id}`) and render them with `wp_admin_notice()` on the next load.

**Docker QA recipe (standalone, no companion plugins):** scratch DB + `wordpress:php8.2-apache` + named volume, bind-mount the addon into `wp-content/plugins`. Every `wordpress:cli-php8.2` call needs the DB env vars **and the plugin bind mount**. Drive `wp eval-file` scripts for token/CSS/DTCG/brand/email assertions, then Playwright for the admin flows (preset apply, DTCG export/import, hostile-template rejection, activate/delete with the JS confirm, preview iframe). Multisite: `wp core multisite-install`, `wp site create`, `wp plugin activate --network`, assert per-site seeding + per-site options + no `sitemeta` writes.

> **DANGER — never `wp plugin uninstall` a bind-mounted plugin.** WordPress deletes `wp-content/plugins/<slug>` recursively; with a bind mount that is the **host source tree**. It removed this addon's working directory mid-session. Uninstall-test against a *copy* (e.g. `cp -r` into the volume), or run the uninstall assertions from a `wp eval-file` that calls the cleanup directly.

- **Final validation:** 158 PHPUnit tests / 16 files, PHPCS 0 errors, PHP 8.1–8.4 clean, PCP 0 errors **and 0 warnings**, POT 390 entries, 6 screenshots + regenerable icons/banners (`bin/generate-wporg-assets.py`), reproducible ZIP (`bin/build-zip.py`, forward-slash entries, `.distignore`-aware).

## Third standalone plugin: nvoos-content-graph (live + re-submission loop)

Content Graph is LIVE on the directory (first approved as 1.0.3; 1.0.7
signoff uploaded; 1.0.8 released; 1.0.9 pre-upload pass PR #6959; 1.0.10
released — the excluded-sources prune fix, PR #6973: `pruneExcludedSources()`
+ chunked `pruneNodesByTypes()`, changelog + readme entries in-window;
operational note — run Rebuild Graph once after deploying 1.0.10 so
already-indexed excluded CCTs/CPTs get pruned; 1.0.11 released — the
visual-config route + bearer auth wave (#6998) and the memory-graph bridge
seams, upload prepared 2026-10-11; **1.0.12 pre-upload pass PR #7198
(2026-10-24)** — folds the post-1.0.11 shipped changes (memory-graph bridge
seams #7145: `Bridge::register()` self-declares the base plugin's provenance
+ RRF graph bridges; guest-token read-route fix #7155: validation mirrors
the base chat-transcript layer via `WP_MCP_AI_Shortcode::validate_guest_token()`)
with the full version sweep (header + constant, readme Stable tag + changelog,
POT regenerated, blueprints/demo.json, SVN examples, commerce notes) and a
full re-verification + PCP section in `WPORG-REVIEW-18POINT-SIGNOFF.md`;
ZIP built at `build/nvoos-content-graph-v1.0.12.zip` — 508 KB, 152 files). It
carries its own review-artifact convention next to the docs-hub one:

- `plugins/nvoos-content-graph/WPORG-REVIEW-{FINDINGS,REPLY,18POINT-SIGNOFF,DETAILED-REPORT,COMMERCE-NOTES}.md`
  — excluded from the ZIP via `.distignore` (`WPORG-REVIEW-*.md`); the
  signoff holds per-version re-verification sections (1.0.7 pass + 1.0.9
  pre-upload pass) — append one per re-submission.
- **Commerce surface discipline:** every new remote link/flow in the
  purchase modal needs a matching `== External services ==` disclosure in
  the same PR. The 1.0.9 free base-version download link (browser-side
  GitHub link, no data sent) is the latest example; keep
  `WPORG-REVIEW-COMMERCE-NOTES.md` current for the review team.
- **Reviewer categories recur across plugins — sweep siblings:** the 0.4.7
  "cron scheduled before init" category also existed in content-graph
  (boot-path `syncRebuildSchedule()` on `plugins_loaded`, only when no
  rebuild event existed — the WC translated-interval notice on WP 6.7+).
  Fixed in 1.0.9 by hooking `init`; the activation-hook scheduling was
  already safe (post-init). The 0.4.6 "Tested up to in the PHP header"
  sweep also applies (content-graph header is clean — readme-only).
- **Tri-sync: fix ALL THREE legs.** #6662 fixed the workflow rsync list,
  but `bin/build-nvoos-content-graph.sh` still lacked `blueprints/` until
  the 1.0.9 pass — when one leg drifts, diff all three before closing.
- **PCP profile (1.0.9, WP latest):** 0 ERRORs, ~161 WARNINGs — all known
  non-blocking categories (DirectDB on constant-derived table names,
  dynamic-hook indirection from prefixed constants, slow meta-query pattern
  on the graph tables). No allowlist required; a new category = stop and
  triage.
- **POT regeneration gotchas:** `wp i18n make-pot` via a one-off
  `wordpress:cli` container with the plugin dir mounted (no DB needed).
  Do NOT put the version in `--package-name` — wp-cli appends the
  plugin-header version itself, so "Name 1.0.9" produces
  "Project-Id-Version: Name 1.0.9 1.0.9". **Name the directory you pass after
  the slug too** — `make-pot /tmp/plugin …` derives
  `Report-Msgid-Bugs-To: …/support/plugin/plugin`; copy the tree to
  `/tmp/<slug>` (or pass the real plugin dir) so the header stays
  `…/support/plugin/<slug>`. Verify with a msgid set-diff:
  `comm -23 <(git show HEAD:<pot> | grep '^msgid "' | sort) <(grep '^msgid "' <pot> | sort)`
  must be empty (1.0.9: +3 msgids, 0 lost).
- **A POT can be stale in CONTENT, not just in version.** 0.3.1 bumped the
  `Project-Id-Version` but four strings from a feature that merged after the
  version-prep commit (`#7535`, managed-tier revalidate settings) were never
  added — the ZIP would have shipped untranslatable UI. Never treat the
  version line as proof: diff the msgid sets on EVERY release, and read the
  added msgids to confirm they match the features in the changelog.
- **1.0.12 released (2026-10-24):** memory-graph bridge seams (#7145:
  `Bridge::register()` declares the base plugin's provenance + RRF graph
  bridges) and the guest-token read-route fix (#7155 — the old check called
  the nonexistent `wp_mcp_ai_validate_guest_token()`; the new one mirrors
  the base chat-transcript layer via `WP_MCP_AI_Shortcode::
  validate_guest_token()`). Validation: PHPUnit Unit 164/743 + Integration
  29/80 green on WP 6.9 AND 7.1; PCP exit 0, 0 ERRORs, 171 WARNINGs
  (unchanged profile); POT regen 0 lost / 0 new msgids.
- **Local PCP for content-graph:** the generic runner now covers it —
  `sh bin/run-wporg-plugin-check.sh nvoos-content-graph --severity=5`
  (stages the `.distignore`-mirrored tree, runs `wp plugin check` at
  severity 5 in a one-off `wordpress:cli-php8.2` container, writes
  `F:/GITHUB/tmp-pcp-nvoos-content-graph/pcp-report.json`, exits 0 on
  0 blocking ERRORs; the report is `FILE: …` lines + JSON arrays —
  parse with a small node script). Legacy 1.0.x path (when no `bin/`
  runner existed): build the ZIP with `bin/build-nvoos-content-graph.sh`
  (WSL-rerun path on Windows; runs `composer install --no-dev`), extract
  it with Python `zipfile` using a WINDOWS path (`F:/...` — msys `/f/...`
  resolves to `F:\f\...`), then reuse the docs-hub heredoc runner with
  `cp -r /plugin-src/nvoos-content-graph` and the grep gate WITHOUT the
  OffloadedContent allowlist (content-graph needs none).
- **Build-script side effect:** `bin/build-nvoos-content-graph.sh` runs
  `rm -f build/nvoos-content-graph-v*.zip` — that deletes the TRACKED
  previous-version ZIP + sha256 (gitignored via `*.zip`, force-added by the
  `[skip ci]` build commits). Restore them after a local build
  (`git --no-optional-locks checkout -- build/nvoos-content-graph-v<old>.zip*`)
  and leave the new ZIP untracked on disk for the upload; ZIPs land in
  separate "build: add ... [skip ci]" commits, not the prep PR.
- **phpcs empty-catch:** `Generic.CodeAnalysis.EmptyStatement.DetectedCatch`
  fires on an empty catch even WITH a comment inside (comments count as
  empty tokens). The `phpcs:ignore` must sit on the line ABOVE the
  `} catch (...)` line — the error reports at the `T_CATCH` token.
- **1.3.1 PCP warning cleanup (PR #9247, 2027-01-02): 172 WARNINGs → 0
  findings.** Was: DirectQuery/NoCaching 93, UnescapedDBParameter 46,
  DynamicHooknameFound 24, SlowDBQuery 4, NonPrefixed* 5. Fixes: `%i`
  table placeholders across `Graph/{Db,Analyzer,Builder,Exporter}`,
  `Admin/RemoteAdmin.php`, `Tools/ResolveExternal.php`; bare
  `phpcs:enable` scoping bug in `Db.php`'s class-level
  `DirectQuery`/`NoCaching` disable; scoped annotations only for dynamic
  IN() lists / conditional fragments; `uninstall.php` locals prefixed;
  inline autoloader check (no global `$autoload`); `DbTest` wpdb mock
  emulates `prepare()` substitution. Validation: PCP gate 0 findings,
  plugin `phpcs.xml.dist` clean, PHPUnit Unit 184/842 + Integration
  34/89 (WP 7.2 + MySQL 8), `verify-3d-lens.js` 65/65 + theme engine.
  Version stays 1.3.1 (wp.org dir is still 1.1.0 — pre-upload).
- **Local PHPUnit without CI (host path, 2027-01-02):** the plugin's
  own `vendor/bin/phpunit` (PHPUnit 9.6 + wp-phpunit 7.0.2, after
  `composer install` in the plugin dir) runs from the host PHP (needs
  `mysqli`): download WP core into a temp dir (wp-cli container
  `wp core download --path=/wp --skip-content`), write a
  `wp-tests-config.php` there with ABSPATH = that dir and
  `DB_HOST 127.0.0.1:3306` (the `oos-wp-db` port is published), grant
  a scratch DB to the `wordpress` user, then from
  `plugins/nvoos-content-graph`:
  `WP_PHPUNIT__TESTS_CONFIG=<abs path> php vendor/bin/phpunit -c phpunit.xml.dist --testsuite=Unit --no-coverage`
  (Unit ~9 s, Integration ~18 s). The vendored `wp-tests-config.php`
  shim reads `WP_PHPUNIT__TESTS_CONFIG` and re-exports `$table_prefix`.

## forge-bridge — first pre-submission pass (PR #7388, 2026-11-02)

The fourth standalone plugin (`plugins/nvoos-forge-bridge` — Q4 naming:
`nvoos-astro-bridge` was taken by the velocity storefront addon).
**Standalone framing:** the signed `repository_dispatch` contract works with
any CI (GitHub Actions, Netlify, Vercel, custom); the Astro Forge generator
is the reference consumer, not a requirement. Pass results:

- **PCP: 0 errors / 0 warnings** (no allowlist needed); phpcs 0; `php -l`
  clean; PHPUnit 30/30 (75 assertions) on WP latest.
- **Reviewer-proofing applied pre-submission (don't let these regress):**
  `/preview-tokens/verify` is POST-only (no state-changing GET — pinned by
  a GET-404 test); the `save_post` handler skips autosaves, revisions, and
  auto-drafts; `delete_post` + `trashed_post` hooks added (the readme
  already promised deletions); token minting requires `edit_pages` (matches
  the documented editors+); tags avoid framework names (`headless, rebuild,
  webhook, automation, static-site`).
- **Packaging:** `.distignore` ↔ CI staging tri-sync (incl.
  `WPORG-REVIEW-*.md`); ZIP built by `bin/build-nvoos-forge-bridge.py`
  (Python zipfile — forward slashes, top-level folder, shape assertions;
  the built ZIP is never committed); artwork generated via Gemini +
  `bin/process-nvoos-forge-bridge-artwork.js`; signoff convention
  `WPORG-REVIEW-18POINT-SIGNOFF.md` (ZIP-excluded).
- **Local recipes:** the PCP run reuses the docs-hub isolated variant
  (small tree, tar-staged on the host); PHPUnit runs in a one-off cli
  container with the wp-tests-config written into a `/tmp` copy of the
  plugin (never the bind mount).

## forge-bridge — submission state (2026-11-03)

Readiness PRs merged (#7388 + #7390 standalone framing). The submission ZIP
is hosted on a GitHub release (no standalone mirror repo yet): tag
`nvoos-forge-bridge-v0.1.0` → add-form Plugin URL
`https://github.com/nvdigitalsolutions/mcp-ai-wpoos/releases/download/nvoos-forge-bridge-v0.1.0/nvoos-forge-bridge-v0.1.0.zip`
(sha256 `491704670abfc781511c9612100ace9b75f0b80a19cf4cd1b3963385f20b21b9`).
CI evidence: the `plugin-check` job passed on both PRs with
`Plugin Check ERRORS=0, WARNINGS=0` (runs 41456964217, 41458449391).

Drafted add-form fields:

- **Plugin name:** `NV oOS Forge Bridge` — request slug `nvoos-forge-bridge`
  (the form derives `nv-oos-forge-bridge` from the name; the slug must match
  the ZIP folder / text domain — a mismatch is a TextDomainMismatch review
  category).
- **Plugin description:** "Signed, debounced rebuild webhook when WordPress
  content changes: works with GitHub Actions, Netlify, Vercel, or any CI.
  Mints preview tokens." (under the 150-char limit).
- **Additional Information:** slug request first; standalone framing (any
  `repository_dispatch` consumer works, the forge is the reference consumer
  only); the single server-to-server POST to the GitHub API is sent only
  after enable + URL + token + secret are saved and nothing is sent to
  browsers (matches `== External Services ==`); no premium/upsells; validation
  numbers (PCP 0/0, phpcs 0, PHPUnit 30/30) + source link
  `github.com/nvdigitalsolutions/mcp-ai-wpoos/tree/alpha-working/plugins/nvoos-forge-bridge`.

**First review came back (2026-11-05, review P0TDX399590HGN):** one finding
— `Rebuild_Webhook::send()` declared `: array` but `wp_remote_post()`
returns `array|WP_Error`, so a failed delivery raised an uncaught `TypeError`
at shutdown. The gate stack shipped it green (PCP 0/0, phpcs 0, 30/30 tests)
because none of the gates does type inference and the test suite's
`pre_http_request` interceptor only ever returned success — the failure
branch was untested (see the triage row + sweep item 8 above). **Fixed in
0.2.0 (2026-11-06):** return type removed (PHP 7.4 = no union types),
regression test `test_failed_request_returns_wp_error_without_typeerror`,
POT regenerated (was stale at 0.1.0 — the 0.2.0 forms-bridge strings were
missing), changelog bullet, signoff section + `WPORG-REVIEW-FINDINGS.md` /
`WPORG-REVIEW-REPLY.md` in the plugin dir (ZIP-excluded). Validation: PHPUnit
48/48 (133 assertions), PCP 0/0, phpcs 0, clean-install activation test with
`WP_DEBUG` on (activation clean, homepage 200, empty debug.log). Upload ZIP
`build/nvoos-forge-bridge-v0.2.0.zip` (14 files).

**Second review came back (2026-11-10, review
`R nvoos-forge-bridge/<wp-org-user>/5Nov26/T2 10Nov26/4.4RC1`):** three findings,
all in the forms bridge, all shipped green by the same gates:

1. **`__return_true` on `/forms/submit` + non-public forms.** The route is
   correctly public (anonymous submissions), but it resolved a form by ID/title
   and dispatched without checking that form's visibility — an attacker past
   the origin gate could submit to a draft/private/password-protected form and
   trigger its mail/actions. Fix: resolve only `post_status = publish` + empty
   `post_password` (JFB by ID and by title; the Elementor `_elementor_data`
   lookup joins `wp_posts` with both conditions) and return the same 404 as a
   missing form.
2. **Rate-limit key trusted `X-Forwarded-For`.** Fix: `REMOTE_ADDR` is
   authoritative; the header is honored only when the direct peer is in the
   `nvoos_forge_bridge_trusted_proxies` filter (exact IP/CIDR, empty default),
   then the chain is walked right-to-left and the first untrusted hop wins.
3. **`wp_send_json()` terminated the REST request.** In a REST request it
   echoes and calls `die` (it only routes through `wp_die()` when
   `wp_doing_ajax()`), so the old `wp_die_json_handler` filter never fired.
   Fix: filter `wp_doing_ajax` true for the dispatch, swap
   `wp_die_ajax_handler` + `wp_die_json_handler` for a sentinel-throwing
   callback, buffer the echoed JSON with `ob_start()`, and restore in `finally`
   (also suppress the now-bogus `_doing_it_wrong` notice for `wp_send_json`).

Why the gates missed them: PCP/PHPCS are pattern matchers (none of the three is
one), the `--severity=5` PCP run is a narrow claim, the test suite's
`nvoos_forge_bridge_forms_*_dispatch` seams return arrays and therefore bypass
`capture_json()`, and the clean-install validation has neither JFB nor
Elementor installed, so the native dispatch path never ran. **Fixed in 0.3.1:**
tests for both visibility gates, spoofed XFF (trusted and untrusted), and native
`wp_send_json_success()` capture (isolated process). Validation: 71/71 tests,
204 assertions; phpcs 0.

**Same-class audit the review did not list (fixed in 0.3.1):** a submitted
field could spoof JFB's routing carriers (`_jet_engine_booking_form_id` /
`_jet_engine_refer`) and re-target the dispatch to another form → strip the
handler's carriers from the fields and re-assert them last; `maybe_unserialize`
on the redirect-provider columns → `unserialize(..., ['allowed_classes' =>
false])`; control characters in redirect sources/targets → reject; uninstall
now wildcard-deletes the hashed rate-limit transients. CI gained
`.github/scripts/check-public-write-routes.php` + a reviewed allowlist
(`public-write-routes.txt`) that scans `includes/`, `addons/pro/includes/`, and
`plugins/` (fails on an un-reviewed public write route or a stale entry).

**Third pass — 0.3.2 packaging (2026-11-22, PR #8108).** The T2 code fixes
were correct; the PREPARED package was not. A feature commit merged after the
0.3.0 version-prep (`#7535`, managed-tier revalidate settings) shipped in
0.3.1 without a changelog bullet, without an `== External Services ==` row
for its new outbound POST, and without a POT regen — four UI strings were
missing from the shipped `.pot`. The review artifacts also quoted a CI script
path that did not exist (`check-forge-bridge-public-routes.php`; the real
file is `check-public-write-routes.php`), and `.wordpress-org/README.md`
runbook examples still said 0.3.1 while the header said 0.3.2.

Fix pattern before every upload: **diff the plugin tree since the LAST
PREPARED ZIP, not just since the last review** —
`git diff --stat <last-prep-sha>..HEAD -- plugins/<slug>`. Every feature in
that window owes (a) a changelog bullet, (b) an External Services row when it
adds any remote call (the revalidate hop is admin-configured and off by
default, and still must be disclosed), and (c) a POT refresh. Then gate the
BUILT ZIP (see "Final artifact gate" below), not the working tree. 0.3.2:
80/80 tests (229 assertions), PCP 0/0 at full severity, PHPUnit Forge Bridge
+ Plugin Check + Public Write-Route Gate green on #8108, ZIP 16 files
`build/nvoos-forge-bridge-v0.3.2.zip`. Listing screenshots 3–4 (Stored
redirects + revalidate fields) were added in the same PR.

## forge-bridge — approved and live (2026-11-26)

The 0.3.2 submission was **approved 2026-11-24**. The initial directory
release ships **0.3.4** — 0.3.2 plus two post-review form-dispatch fixes:

- **0.3.3 — Elementor dispatch action.** The in-process ajax emulation sent
  `$_POST['action'] = 'elementor_pro_forms'` (the nonce action), but
  `Ajax_Handler::is_form_submitted()` gates on
  `elementor_pro_forms_send_form`. Every Elementor Pro form answered "the form
  is invalid" and recorded nothing. `elementor_request()` now builds the
  payload so the contract cannot drift again.
- **0.3.3 — JetFormBuilder native `form_fields` map.** PHP nests
  `form_fields[name]` keys from a real POST; the bridge's flat payload left
  `$_POST['form_fields']` empty, so JFB saw the submission but not its values.
  `bracket_fields()` mirrors the native shape.
- **0.3.4 — typed 400 for a missing Elementor carrier post** —
  `nvoos_forge_form_post_id_required` instead of the handler's generic
  rejection.

**Initial-release packaging drift (the pre-upload gate caught it):** the POT
still said 0.3.2 and was missing the 0.3.4 message; the 0.3.3 changelog entry
omitted the JFB fix; and
`test_bracket_fields_rebuild_the_native_form_fields_map` called a **protected**
helper, so the suite was red (83 tests, 1 error) — fixed with reflection in the
test, never by widening the shipped API. The SVN runbook examples still said
0.3.2. This is the third consecutive release where the POT/changelog lagged
the header (0.2.0, 0.3.2, 0.3.4) — **the POT and changelog are part of the
version sweep, not optional polish.**

**Upload + gates:** trunk r3827294, `tags/0.3.4` r3827296, assets r3827301.
PCP at full severity against the exported TAG: 0 errors / 0 warnings. PHPUnit
83/83 (239 assertions) on WP 7.1.5 / PHP 8.2. Clean install from the directory
ZIP with `WP_DEBUG` on: 8 routes, `/health` + `/gate` 200, empty `debug.log`.
The downloads.wordpress.org ZIP is 16/16 files identical to the build. Public
page: https://wordpress.org/plugins/nvoos-forge-bridge/ (version 0.3.4).
`svn diff trunk tags/0.3.4` is empty.

**Release-discipline note:** wp.org approval is not version-pinned — the
approved submission was 0.3.2, but shipping it would have published a
known-broken Elementor path. Upload the latest fully gated release, and record
the version delta in the signoff (done: `WPORG-REVIEW-18POINT-SIGNOFF.md`).

## Fourth pass: docs-hub 0.5.2 — NV oOS Complete checkout integration (PR #6963)

Docs Hub added the ported commerce stack (upsell card after the settings
Save button, `/payments/*` admin-only routes, purchase modal). Pre-submission
sweep results that extend the earlier passes:

- **Commerce surface discipline now applies to docs-hub too.** The new
  checkout block in `readme.txt == External Services ==` lists the vendor
  checkout server (`nvdigitalsolutions.com`, with the data sent: product,
  site URL, intent id, buyer email/country, consent timestamp),
  `js.stripe.com` (browser-side, on-demand), and the ZIP-download host.
  `WPORG-REVIEW-COMMERCE-NOTES.md` at the addon root is excluded from the
  ZIP by the existing `*.md` distignore rule — the notes pre-answer "why does
  a free plugin install another plugin" (post-payment only, manual download
  is primary, off-directory distribution).
- **The port recipe + test conventions live in
  `.agents/skills/mcp-ai-wpoos-checkout-integration/SKILL.md`** — use it for
  the next plugin that wants the flow.
- **PCP profile (0.5.2):** 0 blocking errors. The 5 `OffloadedContent` rows
  are in `blueprints/seed-content.php`, which the PCP staging tree includes
  but the real ZIP excludes — a superset scan, not a regression.
- **phpcs on the whole addon** reports 22 pre-existing ERRORs in
  `blueprints/seed-content.php` (heredoc style, dev-only, excluded from the
  ZIP) and warnings in `link-fixer`/`remote-repo`/`scanner`/`rebuild-job`;
  every SHIPPED file is clean — scope phpcs to the shipped surface before
  concluding a submission blocker.
- **readme changelog headings can be swallowed by edits** — the 0.5.2 edit
  initially consumed the `= 0.5.1 =` heading and merged its bullets into
  0.5.2; re-verify the whole `== Changelog ==` structure (and `== Upgrade
  Notice ==`) after every readme edit.
- **Listing screenshots grew to five** — screenshot-5 (Save button + upsell
  card) required updating BOTH `readme.txt == Screenshots ==` and the
  `.wordpress-org/README.md` asset table (see capture pitfalls below).

## Fifth pass: docs-hub 0.5.3 — rebuild reliability (PRs #6967/#6968)

0.5.3 fixed the index wipe bug (settings saves / plugin updates cleared the
live cache and relied on the async chunked rebuild — standalone installs with
`DISABLE_WP_CRON` stalled silently) and passed the full 18-guideline review:

- **No-clear rebuild model** — the pipeline builds into a staging namespace
  and promotes it atomically; `on_settings_changed()` /
  `maybe_rebuild_after_version_change()` no longer clear the live cache (they
  cancel in-flight rebuilds first); update/activation handlers call
  `enqueue_async()` directly (`clear_and_enqueue()` is a deprecated no-clear
  wrapper); `maybe_schedule_shutdown_tick()` keeps cron-less installs
  progressing on each admin visit/save. Readers keep serving the previous
  index during a rebuild.
- **PCP profile (0.5.3):** `PCP_EXIT:0`, `BLOCKING_ERRORS:0` — only the 5
  allowlisted `OffloadedContent` rows (dev-only blueprint seed, excluded from
  the real ZIP) + the documented `NonPrefixedTraitFound` warning. The
  `== External Services ==` automatic-rebuild-trigger list still matches the
  code exactly; no new hosts, notices, remote JS/CSS, translatable strings,
  or packaging-exclusion changes (tri-sync verified); `WPORG-REVIEW-
  COMMERCE-NOTES.md` records that 0.5.3 carries no commerce-surface changes.
- **Version sweep discipline (seven locations)** — plugin header,
  `NVOOS_DOCS_HUB_VERSION`, readme.txt `Stable tag` + `== Changelog ==` +
  `== Upgrade Notice ==` entries, POT `Project-Id-Version`, addon
  `CHANGELOG.md`, `.wordpress-org/README.md` SVN runbook examples — all
  0.5.3 (the 0.5.2 heading-swallow lesson applies again here).
- **Release wiring lesson (#6970)** — the tag-push flow that should have
  built + released 0.5.3 was broken two ways (the `on.push` `tags` + `paths`
  AND combination never fired, and the dispatch `if` compared a string
  `'true'` to boolean `true`); 0.5.3 shipped via the dispatch path and the
  fixed `release-spa-addons.yml` now handles future `docs-hub-vX.Y.Z` tags
  (build + PCP gate + GitHub release — no publish-back onto the tag).
- **0.5.3 is LIVE on the wp.org directory** (2026-10-09) — the docs-hub SVN
  loop now tracks 0.5.3; future passes diff against it.

## Sixth check (2026-10-24): post-0.5.3 changes are dev-only — no bump

The only docs-hub diffs since the `docs-hub-v0.5.3` tag were
`package.json`/`package-lock.json` (vite + `@vitest/mocker` dev-tooling
overrides) and `blueprints/demo.json` (Playground demo URL) — both excluded
from the shipping ZIP. Decision pattern when only dev files changed since
the tag: `npm run build` in the addon, then `git diff assets/dist` —
byte-identical output means the next version would ship an identical ZIP,
so skip the bump and re-upload. The full gate still passes for the record
(phpcs 0 errors, 139 tests green on 6.9 + 7.1, PCP 0 blocking errors).

---

## nvoos-design-system — 1.0.1 → 1.0.2 reviewer pass

A standalone-plugin review returned three categories. All shipped through the
green stack (PCP 0/0, phpcs 0 errors, 185 tests) because none of the gates
inspects data flow or third-party hook ownership:

| Review finding | Root cause | Fix pattern |
|---|---|---|
| **Data Must be Sanitized, Escaped, and Validated** — `$_POST['json']`, `json_decode()`, then HTML stored after a KSES-lifted write | `json_decode()` checks syntax, not content. The active-content regex only matched literal `javascript:` and the KSES lift wrote the decoded payload unchanged | Bound the JSON (2× the HTML cap), check `json_last_error()`, require `is_string()` on every field, normalise the HTML (`wp_check_invalid_utf8` + NUL strip), validate, **then** write; restore KSES in `finally` |
| **Entity-encoded JavaScript URLs** — AI note on the same finding | Browsers decode entities and ignore ASCII control characters before resolving a URL scheme; the validator scanned raw attribute text | Decode URL-bearing attribute values repeatedly (`html_entity_decode(..., ENT_QUOTES \| ENT_HTML5)`), strip `[\x00-\x20\x7f]`, lowercase, then prefix-check `javascript:`/`vbscript:`/`data:text/html`/`data:application/xhtml`/`data:image/svg`. Cover `href`, `src`, `srcset`, `xlink:href`, `formaction`, `action`, `background`, `poster`, `data`, `dynsrc`, `lowsrc`. Add `/onerror=` and `"x"onclick=` to the handler pattern |
| **"It removes WooCommerce's header/footer even when rebranding is disabled or vetoed; the replacement then outputs nothing"** | `bind_hooks()` removed `WC_Emails::email_header/email_footer` unconditionally; the replacement callbacks early-returned when the option was off or the per-email filter vetoed | Return early from `bind_hooks()` when the option is off; when enabled, store the mailer and delegate to the original callbacks per invocation when the per-email filter vetoes. Regression tests: disabled → WooCommerce handlers untouched; veto → delegated output captured |

Sweep run alongside (all reachable from the same review category):

- Every `json_decode()` site: the DTCG importer was already size-capped and
  type-checked; the email admin, MCP import tool and Paper Store import now
  share the same normalise → validate → store path.
- Every request value that reaches `sanitize_title()`, `sanitize_key()`,
  `esc_url_raw()`, `sanitize_email()` or `absint()` gets an
  `is_scalar()`/`is_string()` guard. PHP 8 throws a `TypeError` on an array;
  `sanitize_text_field()` hides the bug by returning `''`.
- Non-scalar nested settings (`settings.logo_url: {}`) are ignored instead of
  fataling inside `esc_url_raw()`.
- The KSES lift is paired with `kses_init_filters()` in `finally`, so a
  `wp_insert_post()` exception cannot leave KSES disabled for the request.

Clean-install proof (no browser needed): install the built ZIP, activate, seed
the built-ins, then render the plugin's admin tabs as user 1 through `wp eval`
and assert non-empty output + no `wp-content/debug.log`. The design-system pass
rendered the Tokens (54 KB) and Emails (14 KB) tabs with zero notices.

## media-studio — 1.0.0 first-review pass (2026-12-13, AUTOPREREVIEW P0TDX426785HGN)

The first wp.org review of `nvoos-media-studio` returned seven automated
findings against a plugin that had already passed PCP severity-5, PHPCS,
PHP 8.2 lint and 121 green PHPUnit tests. The plugin was **not yet approved**,
so the version stayed 1.0.0 (per the "nothing published yet" rule) and the
fixed ZIP was re-uploaded under the same number.

### Findings → root cause → fix

| Review finding | Root cause | Fix applied |
|---|---|---|
| **Phoning home / collecting data without opt-in** — "The output pipeline enables AI alt-text generation by default and invokes the NV oOS tool when available" | Outbound step was opt-out: REST `alt_text` defaulted `true`; the service ran when the key was absent (`! array_key_exists(...) || ! empty(...)`) | Default `false` in `/ai/pipeline`; the service runs only on `! empty( $args['alt_text'] )`; the Pro `Fashion_Batch` job default flipped too; source alt text carries over when not requested; readme documents it as item 2 of External services. Regression test records whether the filter seam ran and asserts it did not |
| **Calling files remotely** — `assets/dist/media-studio.js` injects `https://www.gstatic.com/cv/js/sender/v1/cast_sender.js?loadCastFramework=1` | `react-player` v3 root import pulls `@mux/mux-player-react` (Cast SDK + `time.akamai.com` clock sync) plus `noembed.com` previews and `stream.<host>/metadata.json`; esbuild inlines every provider's dynamic import | Replaced the universal player with native `<video>`/`<audio>` + locally bundled `hls.js` 1.7.5 (Apache-2.0, GPLv3-compatible). Removed `react-player` and 58 transitive packages; rebuilt. Bundle host list is now only `w3.org`/SMPTE schema namespaces, `github.com` source banner, and library license links |
| **Undocumented 3rd-party service** — `WP_MEDIA_WORKER_URL . '/api/video/generate'` (Replicate) | The optional self-hosted sidecar path was constant-gated and not disclosed | Readme item 4: what is sent (prompt, duration, optional seed), when (only when the constant is defined and the video recipe runs), that the sidecar is not bundled, and Replicate terms + privacy links. The plugin itself makes no call without the constant |
| **Calling core loading files directly** — five guarded `require_once ABSPATH . 'wp-admin/includes/file.php'` | Cargo-culted guard for `wp_upload_bits()`, which is defined in `wp-includes/functions.php` | Deleted all five; only the guarded `image.php` include remains (for `wp_generate_attachment_metadata()`), which is the documented way to reach that function outside admin |
| **REST `permission_callback`** (six route notes) — no source-attachment access check; generic `read` instead of `read_post`; credential auth can leave the current user unset; `author => 0` lists every private canvas | Capability-only callbacks + token validation that did not adopt the issuing user. `WP_Query` ignores `author => 0` | `check_credential_permission()` now calls `wp_set_current_user( $owner )` after validating the token **and** every required capability (application-password semantics). New `NV_oOS_Media_Studio_Access::can_read_attachment()` uses `read_post` and is applied to: transform source, import, pipeline source, operation source/mask/references, export layers, mask `base_attachment_id`, tool `resolve_attachment()`, core-AI provider source and mask. `list_documents( 0 )` returns `array()`; services self-require the helper so Pro/test loaders cannot bypass it. Raw non-`Bearer` tokens are no longer accepted |
| **i18n** — `__($recipe['label'], 'nvoos-media-studio')` | Recipe labels live in a `const`, so the author translated the variable at render time | Added a `labels()` method with 23 literal `__( '…', 'nvoos-media-studio' )` entries keyed by recipe id; `get()` uses `$labels[ $id ] ?? $recipe['label']` |
| **Activation problems on PHP 8.4** — five implicit-nullability deprecations in the REST permission and credential methods | `WP_REST_Request $request = null` without `?` (compile-time deprecation, fires on activation and every load) | All five signatures are now `?WP_REST_Request $request = null`; a whole-addon `php:8.4-cli` lint loop was added to the release gate (8.2/8.3 `php -l` and PCP never show it) |

### Related fixes found in the same sweep

- `export_image()` now sets `post_author`, validates magic bytes against the
  declared MIME, enforces the 25 MB cap before upload, and passes the real
  user to provenance (it previously read an unset `$args['user_id']`).
- `Output_Pipeline` derived attachments set `post_author`.
- The Pro `fashion` REST `alt_text` default and batch job default were flipped
  to opt-in to keep the monorepo behaviour consistent.
- `THIRD_PARTY_NOTICES.txt` and the dev `README.md` credits/bundle table were
  updated for the dependency swap.

### Validation

```bash
# 1. PHP 8.4 deprecation lint (compile-time; catches implicit nullables)
docker run --rm -v <addon>:/app php:8.4-cli sh -c \
  'cd /app && find . -path ./node_modules -prune -o -name "*.php" -print \
   | while read f; do php -d error_reporting=E_ALL -l "$f" 2>&1; done' \
  | grep -i deprecated

# 2. Bundle host audit
grep -o -E "https?://[a-zA-Z0-9._/-]+" assets/dist/media-studio.js \
  | sed -E 's#(https?://[^/]+).*#\1#' | sort -u

# 3. PCP full severity on a ZIP-shaped stage tree + fresh-WP activation
#    (one-off wordpress:cli-php8.2 container; see SKILL.md "Plugin Check")
```

Result: PCP **0 errors / 1 intentional warning** (`set_time_limit`), clean
activation on a fresh WordPress, 122 PHPUnit tests / 432 assertions green
(1 pre-existing skip), 55 JS tests green, `tsc --noEmit` and ESLint
`--max-warnings 0` clean, bundle 312 KB gzip with no non-allowlisted host.

### Final matrix and artifact verification (same pass)

- **Runtime matrix:** WP **6.7.2** + PHP **8.1.32** and WP **7.2** + PHP
  **8.4.28**, both fresh installs with `WP_DEBUG` on. Activation produced no
  output and no `wp-content/debug.log` on either. A 29-check `wp eval-file`
  smoke passed on both: REST route registration, `/health`, canvas create /
  list, GD composite export (valid PNG + SHA-256), `/ai/import`, `/ai/pipeline`
  with alt text off by default and honoured when explicitly requested,
  private-attachment denial for a subscriber, shortcode markup for
  `media-player` and `image-editor`, locally enqueued bundle, and the
  capability map (9 transforms, sidecar/svg off without their deps).
- **Bundle smoke:** the shipped minified IIFE was evaluated in jsdom with the
  WordPress globals (`React`, `ReactDOM`, `ReactJSXRuntime`, `wp.i18n`,
  `wp.element`); it mounted `media-player`, created a native `<video>` with the
  configured `src`, injected no remote `<script>`, and logged no console
  errors. This is the check that proves the dependency swap at the artifact
  level, not just at source level.
- **Final ZIP:** `build/nvoos-media-studio-1.0.0.zip` — 32 files, 423,607
  bytes, SHA-256 `5b0a8a65c03ecf27f5e91bca3752219d70a7a6bbc8edb2230fcd6b13ce5995a6`; the
  extracted tree is byte-identical to the tested stage. PCP on the
  **extracted ZIP**: 0 errors, 1 warning (`set_time_limit`).
- **Artifact-only finding the stage missed:** the stage tree kept an empty
  `languages/` directory, so PCP saw the `Domain Path: /languages` header as
  valid; the file-only ZIP dropped the empty directory and PCP reported
  `plugin_header_nonexistent_domain_path`. Fixed by removing `Domain Path`
  (the plugin bundles no translations). Lesson: **always PCP the extracted
  ZIP**, not the staging tree.

## media-studio — 1.0.1 → 1.0.2 second-review pass (2026-12-17, R …/T2 17Dec26/4.5B2)

Two residual findings from the automated reviewer after the 1.0.1 re-upload.
Both are new bug classes: `recurring-bug-classes.md` §16 (extended) and §21.

### Findings → root cause → fix

| Review finding | Root cause | Fix applied |
|---|---|---|
| **`/ai/pipeline` predictable destination** — "The pipeline checks source access but saves to a predictable destination without checking ownership of an existing file. An uploader can overwrite another user's derived image." | `Output_Pipeline::convert_format()` called `WP_Image_Editor::save( $dest_path )` directly. `save()` writes to the supplied filename without uniquifying, and `build_file_name()` is deterministic (`<source>-<profile>-<variant>`), so a repeat export — including one by a different uploader on a readable source — replaced the first derived attachment's file in place. | `convert_format()` passes the extension-resolved filename through `wp_unique_filename()` before `save()`, the same collision handling `wp_upload_bits()` uses. Regression tests: two `process()` runs by different users on one source/profile/variant keep distinct paths and the first file's SHA-256; a pre-existing file at a `convert_format()` destination stays byte-identical. |
| **Export reference access** — "Export checks layer access but not reference attachment access; its manifest hashes and exposes referenced private files without authorization." | `Canvas_Export::export()` checked `layers[].source.attachment_id` only, while `Provenance::build_canvas_manifest()` hashed every `references[].attachment_id` file into the response/recorded manifest. `Canvas_Document::validate()` accepts any attachment ID in `references`. | The export access gate now collects and authorizes both layer and reference attachment IDs before rendering. `build_canvas_manifest()` also takes the acting `$user_id` (forwarded by `record_canvas_export()`) and skips any attachment the user cannot read, as defense-in-depth for direct callers. Regression tests: export returns `403 nvoos_ms_attachment_forbidden` for an unreadable private reference; the manifest omits unreadable references for a user context. |

### Related fix found in the same sweep

- `Output_Pipeline::gd_resize()` (the upscale branch of `/ai/pipeline`) called `wp_tempnam()`, which is defined in `wp-admin/includes/file.php` and is not loaded on front-end REST requests (the prior pass removed that include as unnecessary for `wp_upload_bits()`). It also appended `.png` to the returned path, orphaning the file `wp_tempnam()` had just created. Replaced with a `get_temp_dir()` + `wp_unique_filename()` path and a write check.

### Validation

- Media Studio PHPUnit: **126 tests green** (4 new: pipeline overwrite ×2, export reference ×1, manifest user-scope ×1) with GD enabled.
- `php -l` clean on every changed file (PHP 8.3).
- Rebuilt `build/nvoos-media-studio-v1.0.2.zip` — 32 files, 426,444 bytes, SHA-256 `6c533e6146884ba3f41e923a6ae8c9053b621521b8276841cd683cb230bc28a7`; header, `NVOOS_MEDIA_STUDIO_VERSION`, `Stable tag`, `package.json`/lock, and changelog all at 1.0.2.

---

## docs-hub — 0.4.3 → 0.4.7 reviewer reply passes (PR #6606, review P0TDX367696HGN)

### Findings taxonomy → fixes applied

| Review finding | Root cause | Fix pattern (docs-hub) |
|---|---|---|
| "Add yourself to Contributors" — the listed name must be a **wp.org username**, not the GitHub org | `Contributors: nvdigitalsolutions` but the account is a personal username | `Contributors: <wp-org-user>` — only real wp.org usernames; drop org names with no account |
| Minified `assets/dist/docs-hub.js` has no bundled source and no repo link (Guideline 4) | `src/` is excluded from the ZIP; no readme disclosure | Add `== Source Code ==` readme section (public repo URL + `npm install && npm run build` steps + where dev files live), AND make the bundle self-describing: esbuild `banner: { js: …, css: … }` with `/*!`-style source/build/license header. Do **both** JS and CSS banners — the CSS bundle is generated too |
| `permission_callback` — `/search` is public but leaks `source: "context"` excerpts to non-admins | Named public permission callback is fine; the *data* was the leak — `get_manifest()` and `get_page()` filtered context but `search()` did not | In every public endpoint, filter `source === 'context'` for `! current_user_can('manage_options')`. Verify **all** context surfaces: manifest, pages, search, **and the sitemap** (docs-hub's sitemap provider was exposing context slugs — caught by the sweep, not the review) |
| `load_plugin_textdomain()` unnecessary (WP ≥ 4.6) | Redundant since plugin requires 6.0; wp.org loads translations automatically | Remove the call; keep the `Text Domain`/`Domain Path` header. (Keep only if the plugin supports WP < 4.6.) |
| "Plugins should not hijack the admin dashboard" (Guideline 11) | Site-wide `admin_notices` warning rendered on every admin page | Scope notices to the plugin's own screen via `get_current_screen()` (docs-hub: `settings_page_nvoos-docs-hub`). Action-result notices (rebuild success/fail) that fire once after a form POST on the settings page are contextual and fine |
| Staging transients: `set_transient` on page write (L168) + live transient read (L149) break staging isolation | `get_manifest`/`get_search_index` honoured the staging toggle; `get_page`/`set_page` did not | Mirror the manifest pattern: skip transient read when `$this->staging`, only set transient when `! $this->staging` |
| `uninstall.php` recursive delete follows symlinks | `rm_rf` recursed via `is_dir()` without link checks or containment | Check `is_link()` **before** `is_dir()` (delete the link, never the target), and verify `realpath()` stays inside the cache root before recursing. Apply to **every** recursive delete in the codebase — `Cache::rm_rf()` had the same bug |

### Second reviewer pass (0.4.4 → 0.4.5, review P0TDX367696HGN)

The 0.4.4 fixes passed except two residuals — one a *category* the reviewer
wanted re-framed, one an AI-flagged corner of the previous symlink fix:

| Review finding | Root cause | Fix pattern (docs-hub) |
|---|---|---|
| "Calling files remotely" — flagged `raw.githubusercontent.com` in `class-nvoos-docs-hub-remote-repo.php` (ALLOWED_HOSTS + raw URL build) | The remote fetcher IS the plugin's service (like Akismet/oEmbed) — server-side only, host-allowlisted, admin-triggered — but the readme didn't say so in reviewer terms | Do **not** rip out the service. Rewrite `== External Services ==` to state it is a *documentation-import service*: what it does, the servers called (`api.github.com`, `raw.githubusercontent.com`), that **no account is required** (optional token only raises rate limits), that fetches are server-side/cached, and that rendered pages may contain content-authored links/images to github.com domains loaded by the *browser*, not the server. Reply explaining the service exception (Guideline 6) |
| "The initial cache directory can itself be a symlink: realpath() treats its external target as the containment root" (uninstall.php:112) | The 0.4.4 containment guard resolves the root *from the path being deleted* — when the top-level cache dir is a symlink, target == root and the guard passes trivially | `is_link()`-check the **top-level** cache dir before recursing and delete only the link. Same class of bug in `Cache::get_live_dir()`: a symlinked cache dir would receive `.htaccess`/`index.php`/`pages/` writes and make `clear()`'s `glob()` deletes touch external files — unlink the link and recreate a real dir there. Keep `is_link()`-first guards at every recursion entry. Regression tests: symlink the cache dir → `Cache::clear()` and `require uninstall.php` must leave the external target's sentinel file intact |

### Third reviewer pass (0.4.6 → 0.4.7, review P0TDX367696HGN)

The 0.4.5 fixes passed but the automated gate flagged two new items — one
packaging rule and one WP 6.7+ timing bug:

| Review finding | Root cause | Fix pattern (docs-hub) |
|---|---|---|
| "Please declare 'Tested up to' only in your readme file" — the value is also in the main PHP file's plugin headers | wp.org's readme header list is the ONLY supported place for `Tested up to`; declaring it in the PHP header risks the wrong compatibility version being shown | Remove the `* Tested up to:` line from the main PHP file; keep it in `readme.txt` only. `Requires at least`/`Requires PHP`/`Text Domain`/`Domain Path` ARE valid PHP headers — only `Tested up to` is readme-only. Sweep: the base plugin `mcp-ai-wpoos.php` and several addons also carry the header — fix each before ITS submission |
| "The plugin has problems when it is activated… early WooCommerce translation-loading notice before init" | `Rebuild_Job::schedule()` ran `wp_schedule_event()` on `plugins_loaded`. `wp_schedule_event()` consults `wp_get_schedules()`, which applies the `cron_schedules` filter — WooCommerce registers a TRANSLATED interval there (`__( 'Once monthly', 'woocommerce' )`), and on WP 6.7+ translations load on `init`, so the call triggers the "translation loading triggered too early" notice on the first dashboard load after activation | Move cron scheduling to `init` (never call `wp_schedule_event()` or translation functions before `init`). Related sweep: (a) add `register_deactivation_hook()` → `unschedule()` clearing the daily cron AND pending pipeline tick events (ghost-event cleanup), (b) on self-deactivation clear the cache but do NOT re-enqueue an async rebuild — the tick callbacks no longer exist once inactive, (c) grep the whole plugin for other pre-`init` scheduling/translation — none remained. Regression tests: schedule/unschedule round-trip + self-vs-related deactivation behavior |
