---
type: Skill
name: mcp-ai-wpoos-wporg-submission
description: "WordPress.org submission readiness for NV oOS standalone plugins: the 18 guidelines, Plugin Check (PCP) CI/Docker gate, finding triage, recurring runtime-bug sweep, reviewer replies, readme/listing assets, packaging tri-sync and checkout disclosures. Use when preparing a submission, fixing plugin-check, triaging PCP findings, or auditing a plugin that works on activation but misbehaves later."
license: Proprietary. See LICENSE.txt
metadata:
  plugin: mcp-ai-wpoos
  plugin-version: "1.2.11"
  plugin-version-tested: "1.2.11"
  last-updated: "2026-12-25"
---

# NV oOS WordPress.org Submission — Readiness Playbook

Playbook distilled from five executed passes: the Docs Hub 0.4.3
submission-readiness pass (PR #6403), the base-plugin gate repair, the first
real reviewer-reply pass (0.4.3 → 0.4.4, PR #6606 — all findings fixed plus
a related-issue sweep), the second reviewer-reply pass (0.4.4 → 0.4.5 —
remote-call service framing + the initial-dir symlink residual), the third
reviewer-reply pass (0.4.6 → 0.4.7 — readme-only "Tested up to" +
cron-on-init fix), the docs-hub 0.5.2 checkout-integration
pre-submission pass (PR #6963 — commerce disclosures, five-screenshot
listing set, capture-environment pitfalls), and the docs-hub 0.5.3
rebuild-reliability pre-submission pass (PRs #6967/#6968 — PCP 0 blocking
errors, 0.5.3 live on the directory). Covers everything between "this
plugin should ship to wp.org" and "the reviewer approves it".

> **Status note (2026-10-24, Proposal 087 / PR #7213):** docs-hub has shipped
> SOURCE changes since 0.5.3 — the island API (`window.NVoosDocsHub.mountDocsHub`
> + `defer_mount`), the MemoryRouter island mode (`config.router`), path-form
> breadcrumb links, and ContentArea link interception. The wp.org plugin's
> own shortcode/block behaviour is unchanged (island mode is opt-in), but the
> next docs-hub release must bump (0.5.4+) and re-run the PCP gate before
> upload — the dist bundle changed. The media-studio / document-editor addons
> gained the same island APIs; they are not wp.org-submitted yet.

## When to use this skill

- "Prepare <plugin> for wp.org submission" / "run the 18-point checklist"
- **A reviewer reply email arrives** (the submission is pended) — fix the
  findings and upload a new version (see "The reviewer reply pass" below)
- The `plugin-check` CI job fails (any workflow) or a release gate is red
- "Capture the wp.org listing screenshots" / "refresh the .wordpress-org assets"
- Triaging `wp plugin check` findings (ERROR vs WARNING, false positives)
- Adding/fixing the packaging exclusions for a standalone ZIP
- Reviewing readme.txt against wp.org standards
- **A plugin "works on activation" but misbehaves later** — run the recurring
  bug-class sweep below before blaming the theme or a companion plugin

## Recurring bug classes — run this sweep before EVERY submission

Twenty defect classes have shipped in this repo while passing **Plugin Check,
PHPCS, `php -l` and a green unit suite**. They only appear in a real
WordPress request, so they must be hunted deliberately. Full write-ups,
detection commands, fixes and regression-test recipes live in
[`reference/recurring-bug-classes.md`](reference/recurring-bug-classes.md).
Classes 14–20 were added from the media-studio 1.0.0 wp.org first review
(2026-12-13) — the same categories recur across plugins.

| # | Class | Tell-tale | One-line fix |
|---|---|---|---|
| 1 | **KSES strips CPT markup** | seeded/imported HTML loses `<style>`, doctype, VML; audit scores drop | validate → `kses_remove_filters()` → write → `kses_init_filters()` |
| 2 | **Redirect drops notices** | action ran, no message shown; user retries | user-scoped notice transient + `wp_admin_notice()` on next load |
| 3 | **Arithmetic on untrusted JSON** | `TypeError: Unsupported operand types`; or a colour silently becomes `1.0` | `numeric_or_null()` before every cast |
| 4 | **CSS class on container *and* control** | iframe/preview stuck at 300 px or double border | one class per role (`.x-frame` / `.x-iframe`) |
| 5 | **Empty-state forms** | empty heading + orphan form on a fresh install | explicit `if ( ! $record ) { explain; return; }` |
| 6 | **Silent no-ops** | "imported" but nothing changed | warn when nothing matched |
| 7 | **Docs drift** | README documents a hook/script that no longer exists | hook diff + update in the same commit |
| 8 | **Enqueue compliance** | raw `<style>`, inline `onsubmit=` | register handle + `wp_add_inline_style`; `data-*` + enqueued JS |
| 9 | **Mutating feature default-on** | activation silently rewrites user email/content | ship off, require an explicit choice |
| 10 | **Destructive QA ops** | `wp plugin uninstall` against a bind mount deletes the host tree | uninstall against a **copy**, never the mount |
| 11 | **`remove_action` without a fallback** | a feature toggle removes a third-party handler at bind time; the replacement early-returns when disabled/vetoed, so output disappears | only swap when the feature is on **and** delegate to the stored original callable per invocation |
| 12 | **PHP 8 type coercion on request arrays** | `?slug[]=x` makes `sanitize_title()`/`sanitize_key()`/`esc_url_raw()`/`sanitize_email()`/`absint()` throw a `TypeError` (`sanitize_text_field()` silently returns `''`) | `is_scalar()`/`is_string()` guard before every sanitizer, then cast |
| 13 | **Entity-encoded script URLs** | `java&#115;cript:`, `javascript&colon;`, `java&#x09;script:` pass a raw scheme regex; also `xlink:href`, `srcset`, `/onerror=`, `"x"onclick=` | decode entities repeatedly + strip `[\x00-\x20\x7f]`, then prefix-check the scheme |
| 14 | **Bundled dependency phones home** | `gstatic.com/cast_sender.js`, `litix.io`, `time.akamai.com`, `noembed.com`, `stream.*/metadata.json` in `dist/`; reviewer: “calling files remotely” | never import a universal player/provider root; native `<video>/<audio>` + bundled codec lib (`hls.js`); re-grep the built bundle |
| 15 | **Credential auth leaves the current user unset** | handler sees user 0; consent/ack skipped; `author => 0` listings expose private rows | after token + capability validation, `wp_set_current_user( $owner )`; user 0 means “no actor” and must fail closed |
| 16 | **No object-level attachment check** | an arbitrary `attachment_id` is sent to a provider or composited into a publishable export | `read_post` (never `read`) on every source / mask / reference / layer ID; one shared `can_read_attachment()` helper |
| 17 | **PHP 8.4 implicit-nullable** | activation deprecations from `Type $x = null` | `?Type $x = null`; lint every shipped file with `php:8.4-cli` |
| 18 | **Unnecessary core admin include** | `require_once ABSPATH . 'wp-admin/includes/file.php'` for `wp_upload_bits()` | delete; keep only includes whose function lives there (`image.php` for attachment metadata) |
| 19 | **Outbound step defaults ON** | AI alt text / remote enrichment runs unless the caller opts out | opt-in by default; update REST schema, service, Pro callers and the readme |
| 20 | **Dynamic gettext in registries** | `__( $row['label'], 'slug' )` | literal `labels()` map keyed by id; never `__()` a variable |
| 21 | **Nested interactive elements** (`<button>` in `<button>`, `<a>` in `<a>`, `<button>` in `<a>`) | browser ejects the inner element, so a delegated handler scoped to the parent never fires; controls dead in a real browser while phpcs/PCP/`php -l`/PHPUnit stay green | use a non-interactive container (`<div role="group">`, `<span>`) for the wrapper; probe `document.querySelectorAll('#parent [data-action]').length` > 0 |

Fast triage of the code-level ones:

```sh
cd addons/<slug>
grep -rn "wp_insert_post\|wp_update_post" includes/ --include="*.php"      # 1
grep -rn "wp_safe_redirect" includes/ --include="*.php"                    # 2
grep -rn "0 + \|(float) \|(int) " includes/ --include="*.php"            # 3
grep -rn "on\(submit\|click\|change\)=" includes/ --include="*.php"      # 8
grep -rn "<style\|<script" includes/ --include="*.php"                    # 8
grep -rn "json_decode" includes/ --include="*.php"                        # 3, 12, 13
grep -rn "remove_action" includes/ --include="*.php"                      # 11
grep -rn "esc_url_raw\|sanitize_title\|sanitize_key\|sanitize_email\|absint" includes/ --include="*.php"   # 12
grep -rn "kses_remove_filters" includes/ --include="*.php"                # 1, 13
grep -rn "cast_sender\|gstatic\|litix\.io\|noembed" assets/dist/            # 14
grep -rn "wp_set_current_user" includes/ --include="*.php"                # 15
grep -rn "read_post" includes/ --include="*.php"                         # 16
grep -rnE "function [a-zA-Z_]+\([^)]*[A-Za-z_]+ \$[a-zA-Z_]+ *= *null" includes/  # 17
grep -rn "wp-admin/includes/file.php" includes/ --include="*.php"         # 18
grep -rn "'default' *=> *true" includes/ --include="*.php"               # 19
grep -rnE "(^|[^a-zA-Z_])(__|_e|_x|esc_html__|esc_attr__)\(\s*\$" includes/  # 20
grep -rnE "<button[^>]*>.*<button|<a [^>]*>.*<a |<a [^>]*>.*<button" includes/ --include="*.php"  # 21
```

**Four of these are invisible to PCP *and* to a green suite** (1, 2, 11 and
13) — plus class 21 (invalid DOM nesting), which a real browser silently
"fixes" by ejecting the inner control. They are the ones that broke shipped
features. If a plugin stores HTML in a post type, shows success/error messages
after `admin-post.php`, swaps another plugin's hooks, renders nested
interactive markup, or validates URL-bearing HTML, write the Docker tests for
those **before** the first review upload — not after.

## The 18 official wp.org guidelines (with repo mapping)

The authoritative list is
https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
(18 numbered points, last updated 2026-03-11). Some third-party "20-point"
checklists add security and listing-assets items — those live in separate
wp.org handbooks and are covered by this skill's other sections (PCP gate,
`.wordpress-org` assets). Work the 18 below top-down for any submission;
"where verified" tells you which artifact proves compliance for this repo.

| # | Guideline (condensed) | Where verified in this repo |
|---|---|---|
| 1 | GPL-compatible licensing (GPLv2+ recommended); all bundled code/data/images licensed compatibly | `License: GPLv3 or later` header, `LICENSE` copied into ZIPs by `release.yml`/`build-nvdigital-oos-wporg.yml`, PCP readme license check |
| 2 | Developer is responsible for all contents and actions; verify third-party licenses before SVN upload | `SUBMISSION.md` manifest; `wp-org-compliance-auditor` agent scope |
| 3 | A stable version must always be available from the directory page | SVN `trunk` + `tags/<ver>` discipline (`.wordpress-org/README.md` runbook) |
| 4 | Code must be (mostly) human readable — no obfuscation/packer/mangled names; ship source or link build tooling | Audit row R-Q-06 (every `.min.js` has a sibling source/map); PCP code-quality checks |
| 5 | No trialware — no locked/paywalled features inside the plugin | Pro features ship in the separate Pro addon; base ZIP has no locked functionality (`SUBMISSION.md`) |
| 6 | SaaS is permitted — the service must provide real functionality and be documented with ToS links | AI providers are services; `readme.txt == External Services ==` (ToS + privacy URLs per host); the docs-hub `OffloadedContent` PCP allowlist rationale |
| 7 | No tracking without explicit, informed consent; no phone-home; document data collection | All remote fetches are server-side and only after admin config (readme wording); auditor agent flags new `wp_remote_*` without disclosure |
| 8 | No executable code via third-party systems; no CDN-loaded JS/CSS (fonts excepted); no remote update/install | Auditor agent: "no remote JS/CSS" rule; `release.yml` `BASE_ONLY_EXCLUDES` strips the langchain/transformers/web-worker CDN enqueue files from the wp.org ZIP |
| 9 | Nothing illegal, dishonest, or morally offensive; no fake reviews/black-hat SEO | Manual audit scope (`wp-org-compliance-auditor`) |
| 10 | No embedded links/credits on public site without explicit opt-in; "Powered by" must default OFF | Auditor agent success criteria: no unsolicited attribution |
| 11 | No admin-dashboard hijacking — dismissible, contextual notices only; resolve-and-remove errors | Auditor agent success criteria; docs-hub settings page limits notices to its own page |
| 12 | Readmes must not spam — ≤ 5 tags, no keyword stuffing, no affiliate links, written for people | Docs-hub readme trimmed to 3 standard tags; PCP flags tag/keyword issues |
| 13 | Use WordPress' bundled libraries (jQuery, SimplePie, PHPMailer…) — don't ship your own copies | PCP `library_core_files` finding (present in the base-plugin report); bundle only non-WP deps in `vendor/` |
| 14 | Avoid frequent SVN commits; descriptive commit messages; releases only | Process note — commit per release, not per change (`.wordpress-org/README.md`) |
| 15 | Version must increment each release; trunk readme must reflect current version | Version-bump commits per release; PCP readme checks (`Stable tag` == header `Version`, `Tested up to` fresh) |
| 16 | A complete plugin must exist at submission — no slug reservations/placeholders | PCP `no_plugin_readme` ERROR (readme.txt must be at the ZIP root); no empty-dir submissions |
| 17 | Respect trademarks — no other product's term as the slug's initial term | PCP `trademarked_term` (base plugin: `wp-mcp-ai` contains "wp" → warning; the chosen slug `nvdigital-open-operator-system-oos` avoids it) |
| 18 | The directory team reserves maintenance rights (updates to rules, removals, exceptions) | Informational — factor review feedback loops into the submission timeline |

### Checklist source documents (read before executing)

- `SUBMISSION.md` (repo root) — base-plugin submission state + per-finding
  reviewer-reply table
- `.github/agents/wp-org-compliance-auditor.agent.md` — PR-level auditor
  (set_time_limit, attribution, do_shortcode wrap, CLI write paths, External
  Services disclosure, CDN ban)
- `docs/operations/compliance/WORDPRESS_ORG_SUBMISSION_CHECKLIST.md` —
  pre-submission requirements + SVN process (account → review → SVN)
- `docs/project/audits/2026-04/wp-org-submission-checklist.md` — executed
  audit with per-row status + IDs (R-D-01, R-Q-01…, R-S-01…, R-T-04…)

## Running the official Plugin Check locally (Docker)

The QA stack (`oos-wp`, http://localhost:8000) has `plugin-check` active, but
PCP's runtime checks crash on the heavy plugin stack. Use a **fresh WP install**
(one-off container on the `oos-wp_default` network, scratch DB in `oos-wp-db`):

```bash
# 1. Scratch DB + grants (the MYSQL_DATABASE env does this in CI; locally the
#    wordpress user needs explicit grants on any DB beyond `wordpress`).
docker exec oos-wp-db sh -c 'mysql -uroot -pwordpress -e "CREATE DATABASE IF NOT EXISTS wordpress_pluginchk CHARACTER SET utf8mb4; GRANT ALL PRIVILEGES ON wordpress_pluginchk.* TO '\''wordpress'\''@'\''%'\''; FLUSH PRIVILEGES;"'

# 2. One-off WP install + PCP run. Mount the plugin source and a scratch dir.
#    --user 33:33 matters when writing into the wp_core volume (uploads are
#    owned by uid 33; the cli image runs as uid 82).
MSYS_NO_PATHCONV=1 docker run --rm --user 33:33 --network oos-wp_default \
  -v oos-wp_wp_core:/var/www/html \
  -v F:/GITHUB/worktrees/mcp-ai-wpoos/<worktree>/mcp-ai-wpoos:/var/www/html/wp-content/plugins/mcp-ai-wpoos \
  -e WORDPRESS_DB_HOST=oos-wp-db -e WORDPRESS_DB_NAME=wordpress \
  -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
  wordpress:cli-php8.2 sh -c \
  'php -d memory_limit=1G /usr/local/bin/wp plugin check <slug> --format=json --severity=5 --path=/var/www/html > /tmp/report.json 2>/dev/null; echo EXIT:$?'
```

Hard rules learned the expensive way:

1. **WordPress cannot boot without a DB.** `wp plugin install` and
   `wp plugin check` load WP — a DB-less bootstrap dies with "Error
   establishing a database connection". Always provision MySQL (service
   container in CI; scratch DB locally).
2. **Activate plugin-check; never `--require` it.** `--require=.../
   plugin-check/plugin.php` loads PCP before WP boots and fatal-errors with
   `Call to undefined function plugin_dir_path()`. `wp plugin install
   plugin-check --activate` is the only working invocation.
3. **`wordpress:cli-php8.2` runs as uid 82** (the Apache image's www-data is
   uid 33). Files in the shared `wp_core` volume are owned by 33 — pass
   `--user 33:33` for any run that writes uploads/cache.
4. **The CLI image's `wp` shim ignores `WP_CLI_PHP_ARGS`.** Memory errors
   (128M cap while loading WooCommerce et al) → prefix every call with
   `php -d memory_limit=512M /usr/local/bin/wp`.
5. **Windows bind-mount readdir truncation.** After heavy writes (e.g. tar
   extraction) through a Windows bind mount, Docker Desktop can serve a
   truncated directory listing to containers (host `find` sees 9365 files,
   container sees 4583). Symptom: PCP report is absurdly small and
   `no_plugin_readme` fires even though readme.txt exists. For full-tree PCP
   sims use **Linux-native docker volumes** (`docker volume create`,
   `chown -R 82:82` first) and verify the file count INSIDE the run container
   before trusting the report. Small plugin trees (docs-hub scale, `cp -r`
   in-container) are unaffected.
6. **PCP CLI caching.** Results can look stale across re-runs; bump the
   plugin's `Version:` header in the sim tree to force fresh results when a
   report doesn't change after fixing files.
7. **Exit code + report shape.** `wp plugin check --format=json` emits one
   `FILE: <path>` header + JSON array **per file with findings** (chunked
   stream, not one array). Gate with the slurp form:
   `jq -s '[.[][] | select(.type=="ERROR" and .code!="<allowlist>")] | length'`.
   The report is NOT a single valid JSON document — `json_decode()` of the
   whole file returns null, and a run with zero findings produces an EMPTY
   report. In `bin/run-docs-hub-plugin-check.sh` the gate is grep-based
   (`"type":"ERROR"` — no space after the colon in PCP's output) so no jq
   is needed.
8. **The `--help` trap:** `wp plugin check --help` fatal-errors (PCP's
   mu-plugin hook runs without a plugin arg). Don't use it; read the source
   under `wp-content/plugins/plugin-check/includes/`.
9. **The report is ephemeral.** `/tmp/pcp-report.json` lives in the one-off
   container's filesystem and is gone when the run exits — a second `docker
   run` to inspect it finds nothing. Compute the gate (and copy the report
   to a mounted host dir) INSIDE the same `sh -c` that ran the check.
10. **No `jq` in `wordpress:cli-php8.2` (current image), and host-shell
   quoting mangles inline gates.** `sh: jq: not found` aborts the documented
   one-liner, and nested `$(php -r '…$f["type"]…')` through the Windows
   host shell dies with `syntax error near unexpected token`. Both were hit
   on the 0.4.7 pass. Use `bin/run-docs-hub-plugin-check.sh` — it writes the
   runner as a heredoc (LF endings, no quoting trap), copies it into the
   container before executing (the bind mount is read-only, so in-place
   `sed -i 's/\r$//'` on a Windows-host script fails with "Resource busy"),
   and counts blocking errors with grep instead of jq.
11. **Finding field order is not stable.** A literal
   `"type":"ERROR","code":"..."` grep assumes `type` precedes `code`; PCP
   sometimes emits `code` first, so the gate can undercount (design-system
   1.0.0 pass: the grep counted 2 ERRORs but not the two actually present).
   Parse each record independently: `preg_match_all('/\{[^{}]*"type":"(ERROR|WARNING)"[^{}]*\}/', $json, $m)`
   + `json_decode`, or jq `select(.type=="ERROR")`.
12. **A `wordpress:cli` container needs the DB env even when it shares the
   web container's volume.** `wp-config-docker.php` resolves
   `WORDPRESS_DB_HOST` at runtime; without `-e WORDPRESS_DB_*`, WP-CLI falls
   back to host `mysql` and dies with “Error establishing a database
   connection” (hit while building a screenshot demo). Pass the same four
   env vars to every CLI invocation on a Docker-created WP tree.

For small plugin trees (docs-hub scale) a fully isolated variant avoids the
QA volume entirely — build the stage tree on the host with the CI's exact
`tar --exclude` list, mount it read-only, download WP core into the
container, and `cp -r` the plugin in.

**Preferred: `bin/run-docs-hub-plugin-check.sh`** (repo root) does the
staging + scratch DB + one-off PCP run + grep-based gate in one shot,
handling pitfalls 9 and 10. `bin/run-design-system-plugin-check.sh` is the
same pattern for a no-build PHP addon (its exclude list mirrors that addon's
`.distignore`). Copy whichever is closer for the next standalone plugin; the
raw commands below are the fallback when a script needs adapting:

```bash
# Host: stage the ZIP-shaped tree (mirrors build-spa-addons.yml EXCLUDES +
# docs-hub's `--exclude='*.md'`).
mkdir -p /f/GITHUB/tmp-dh-pcp/nvoos-docs-hub
tar -C addons/docs-hub -cf - --exclude='./node_modules' --exclude='./src' \
  --exclude='./tests' --exclude='./vendor' --exclude='./docs' \
  --exclude='./.wordpress-org' --exclude='*.md' \
  --exclude='./composer.json' --exclude='./composer.lock' \
  --exclude='./package.json' --exclude='./package-lock.json' \
  --exclude='./tsconfig.json' --exclude='./esbuild.config.js' \
  --exclude='./eslint.config.js' --exclude='./vitest.config.ts' \
  --exclude='./.gitignore' --exclude='./.distignore' . | \
  tar -C /f/GITHUB/tmp-dh-pcp/nvoos-docs-hub -xf -

# Container: bootstrap → activate PCP → cp plugin → check → gate, all in one
# run (pitfall 9). No --user needed (nothing written to the wp_core volume).
MSYS_NO_PATHCONV=1 docker run --rm --network oos-wp_default \
  -v F:/GITHUB/tmp-dh-pcp:/plugin-src \
  -e WORDPRESS_DB_HOST=oos-wp-db -e WORDPRESS_DB_NAME=wordpress_pluginchk \
  -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
  wordpress:cli-php8.2 sh -c 'set -e; \
    php -d memory_limit=512M /usr/local/bin/wp core download --version=latest --skip-content --path=/tmp/wp --quiet; \
    php -d memory_limit=512M /usr/local/bin/wp config create --dbname=wordpress_pluginchk --dbuser=wordpress --dbpass=wordpress --dbhost=oos-wp-db --path=/tmp/wp --quiet; \
    php -d memory_limit=512M /usr/local/bin/wp core install --url=http://127.0.0.1 --title=PCP --admin_user=admin --admin_password=admin --admin_email=a@a.com --path=/tmp/wp --quiet 2>/dev/null || true; \
    php -d memory_limit=512M /usr/local/bin/wp plugin install plugin-check --activate --path=/tmp/wp --quiet; \
    cp -r /plugin-src/nvoos-docs-hub /tmp/wp/wp-content/plugins/nvoos-docs-hub; \
    php -d memory_limit=1G /usr/local/bin/wp plugin check nvoos-docs-hub --path=/tmp/wp --format=json --severity=5 > /tmp/pcp-report.json 2>/tmp/pcp-stderr.log; \
    echo PCP_EXIT:$?; \
    ERRORS=$(cat /tmp/pcp-report.json | jq -s "[.[][] | select(.type==\"ERROR\" and .code!=\"PluginCheck.CodeAnalysis.Offloading.OffloadedContent\")] | length"); \
    echo BLOCKING_ERRORS:$ERRORS; cat /tmp/pcp-report.json; \
    cp /tmp/pcp-report.json /plugin-src/pcp-report.json'
```

Notes: `wp core install` prints a sendmail warning (no MTA in the container)
— harmless, and `|| true` covers the idempotent re-run case. Expected healthy
output: `PCP_EXIT:0`, `BLOCKING_ERRORS:0`, with only the two allowlisted
`OffloadedContent` rows and the `NonPrefixedTraitFound` warning in the
report.

## The CI gate

Two workflows carry the gate:

- `.github/workflows/build-spa-addons.yml` → `plugin-check` job (matrix over
  the standalone wp.org addons in the build matrix: `docs-hub` and
  `media-studio`, selected by `matrix-prep.outputs.pcp_addons`). Runs on
  path pushes, PRs and dispatches; gates on `ERROR`-severity findings.
  `docs-hub` keeps its severity-5 gate and `OffloadedContent` allowlist (plus
  the documented `NonPrefixedTraitFound` warning); `media-studio` runs at
  FULL severity with no error allowlist (one expected `set_time_limit`
  warning) and counts findings with a field-order-independent grep because
  the chunked `FILE:` + JSON stream defeats `jq -s` and a `|| echo 0`
  fallback masks real errors. `release-spa-addons.yml` carries the same
  matrix for tag releases (and its assemble step now excludes media-studio's
  `README.md`/`*.gitkeep`).
- `.github/workflows/release.yml` → `plugin-check` job (LEGACY `v*` tag
  path, slug `wp-mcp-ai`). Fixed mechanically (DB + activate + no
  `--require` + slurped jq) but **the active release path is
  `build-nvdigital-oos-wporg.yml`** (`nvdigital-oos-v*` tags, slug
  `nvdigital-open-operator-system-oos`, text-domain transform at packaging
  time). The legacy gate will report the TextDomainMismatch backlog below —
  that's the point of the gate; see R-T-04.

- **Validating the packaging workflow from a branch (2026-12-10).** Dispatch
  `build-nvdigital-oos-wporg.yml` on the PR branch with
  `-f create_release=false`: the build job runs the real gate
  (`build-plugin-zip.sh --all`), publish is skipped on non-release refs, and
  no tag/release is created. Re-trigger on `alpha-working` after merge for
  the real publish.
- **Releases attach to an existing tag; creating a tag needs a workflow-capable
  token (2026-12-14).** `Create release` returns 403
  `Resource not accessible by integration` when `target_commitish` points at a
  commit whose `.github/workflows/` differs from `main` — `GITHUB_TOKEN` can
  never hold the `workflows` permission. The workflow now omits
  `target_commitish` when `nvdigital-oos-v<version>` already exists
  (`GITHUB_TOKEN` then succeeds) and uses
  `secrets.OOS_RELEASE_TOKEN || secrets.GITHUB_TOKEN` (fine-grained PAT:
  Contents + Workflows read/write) when it has to create the tag. Details:
  `mcp-ai-wpoos-git-ops` → `reference/release-create-403-workflow-scope.md`.

### The trialware gate — `check-wporg-compliance.php`

A plugin that ships **free** on the directory may not carry licence machinery. Since
1.2.26 the Forge Bridge has a commercial sibling (`addons/nvoos-astro-bridge`,
proprietary, sold off-wp.org), so the free half is audited for the two ways that
split goes wrong:

- **Rule class A — licence machinery (whole artifact).** Any identifier implying a
  runtime capability check, expiry, quota or self-hosted update channel fails.
  There is no paid code in the artifact, so a check can only ever deny the user
  something. Guideline **5** (no trialware) is the one reviewers enforce hardest.
- **Rule class B — upsell copy (rendered UI only).** "Upgrade to Pro", "Unlock",
  "Buy now" are judged only where they are actually **rendered** (a string
  literal in a file that registers an admin page); the same words in
  `readme.txt`, docblocks or changelog prose are documentation, not a control
  path. Guideline 5 permits upselling within guideline 11's bounds.
- A line carrying the marker `wporg-ok:` is skipped — keep the justification
  next to the code instead of in a file that drifts. **The marker must be on
  the same line as the matched identifier**, which collides with WPCS on a
  function-signature line: `public static function is_licensed() { // wporg-ok: …`
  fails `Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace`.
  The working form combines both —
  `public static function is_licensed() { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- wporg-ok: <reason>`
  (`phpcs:ignore` does not hide the `wporg-ok:` substring); a line inside the
  body is fine as a plain trailing `// wporg-ok: …`. The gate scans only
  `plugins/nvoos-forge-bridge` (CG/DH/DS/MS are not scanned).
- Run `php .github/scripts/check-wporg-compliance.php` (or
  `composer run quality:wporg-compliance`). It is wired into
  `phpunit-forge-bridge.yml` and `sync-nvoos-forge-bridge.yml`.
- **G6 corollary:** never "move code out to justify a fee" — a paid tier on the
  same plugin is trialware. The Astro Bridge is a **separate product**, not a
  Forge Bridge edition (Proposal 171 D-2), and that separation is what keeps the
  free listing lawful. Security is never the paid difference: the gate ladder is
  MIT `lib/forms-core` and both products run it through adapters, asserted equal
  by `bin/render-verdict-matrix.php`.

Job anatomy (copy this shape, not the old DB-less one):

```yaml
services:
  mysql:
    image: mysql:8.0
    env:
      MYSQL_ROOT_PASSWORD: root
      MYSQL_DATABASE: wordpress_pluginchk
      MYSQL_USER: wordpress
      MYSQL_PASSWORD: wordpress
    ports: ["3306:3306"]
    options: >-
      --health-cmd="mysqladmin ping --silent"
      --health-interval=10s --health-timeout=5s --health-retries=5
# steps: wp core download → wp config create (real creds) → wp core install
# → wp plugin install plugin-check --activate → unzip target ZIP →
# wp plugin check <slug> --format=json --severity=5 → jq -s gate
```

The base-plugin current PCP state (measured on WP 7.1 + PCP 2.1.0 against a
ZIP-shaped tree, Linux volume): **~31k ERRORs, ~3.9k WARNINGs**, dominated by
`WordPress.WP.I18n.TextDomainMismatch` (~30.9k — repo domain `mcp-ai-wpoos`
vs expected `wp-mcp-ai`/wp.org slug). This is a known backlog for the
submission track, NOT something to allowlist. The docs-hub ZIP is clean
(0.5.2 checkout pass, PR #6963, and 0.5.3 rebuild-reliability pass, PR #6968:
0 blocking errors, 1 documented warning — the `NonPrefixedTraitFound` trait;
0.5.3 is live on the directory).

### Known PCP findings triage

| Code | Verdict | Handling |
|---|---|---|
| `PluginCheck.CodeAnalysis.Offloading.OffloadedContent` | False positive | Allowlist — flags literal `raw.githubusercontent.com` hosts in the SSRF-hardened, host-allowlisted remote fetcher (disclosed in `readme.txt == External Services ==`). On docs-hub 0.5.2/0.5.3 the rows come from `blueprints/seed-content.php` (the Playground demo seed) — the PCP staging includes `blueprints/`, the real ZIP excludes it, so those rows never ship. On 0.17.1 the three rows are the settings help text (`class-nvoos-docs-hub-settings.php:2476`) and the `ALLOWED_HOSTS` const + raw-URL build (`class-nvoos-docs-hub-remote-repo.php:50,202`). **Do not obfuscate the host literal** (split/`implode`/base64) to silence the sniff — allowlist it and disclose; reviewers read obfuscation as dodging the check |
| `WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedTraitFound` | Intentional (docs-hub) | Warning only — the `WP_MCP_AI_Inline_Async_Tick_Trait` stub must carry the BASE plugin's trait name so the real trait replaces it when NV oOS is active |
| `WordPress.WP.I18n.TextDomainMismatch` | Real blocker (base) | Text domain must equal the wp.org slug/dir name; the repo domain is `mcp-ai-wpoos`. Needs the slug migration track — do not allowlist |
| `no_plugin_readme` | Real or mount artifact | readme.txt must sit at the ZIP root. If it does and PCP still fires, suspect the bind-mount truncation (pitfall 5) |
| CodeAnalysis — core function newer than the declared `Requires at least` | Real | PCP flags any WP function whose `@since` is newer than the plugin's minimum (e.g. `wp_generate_uuid4()` is WP 6.7+ under `Requires at least: 6.0`). Fix: a `function_exists()`-guarded polyfill (keeps the floor) or bump `Requires at least`. Add the same check for any WP API used by new standalone plugins |
| **Typed return crossing a `WP_Error`-returning API — INVISIBLE to PCP, phpcs, and `php -l`** | Real runtime fatal (forge-bridge review, 2026-11-05) | `public static function send( string $type ): array { return wp_remote_post( … ); }` passes every static gate (syntax is valid, style is clean, PCP does no type inference) but fatals with a `TypeError` when the request fails. Only two things catch this class: a **failure-path test** (`pre_http_request` returning `WP_Error` — the forge-bridge suite's interceptor only returned success, so 30/30 tests passed with the bug shipped) or a **static analyzer** (Psalm/PHPStan with WP stubs — not currently in any gate). Pre-submission rule: every `wp_remote_*` call site gets a failure-path test, and the raw result never crosses a typed `: array` declaration (PHP 7.4 has no union types — drop the type, keep the `@return array|\WP_Error` docblock). Sweep item 8 in the related-issue checklist |
| `mismatched_plugin_name` | Warning | The readme `=== Title ===` must equal the plugin header `Plugin Name` exactly. A marketing suffix (“— Brand Tokens & Emails”) triggers it; keep the short name in both |
| `plugin_header_tested_up_to_not_allowed` | ERROR | Declare `Tested up to` **only in readme.txt**, never in the plugin header. PCP errors on the duplicate |
| `upgrade_notice_limit` | Warning | Each version's `== Upgrade Notice ==` entry must be ≤300 characters. Long migration notes belong in the Changelog |
| `readme_parser_warnings_trimmed_section_description` | Warning — **visible to committers on the wp.org #developers page**, but not an error | The wp.org readme parser truncates every section at **2,500 characters** (except `== Frequently Asked Questions ==` and `== Changelog ==`, which get 5,000). The admin notice says "2,500 words" — it is **characters**. Fix: keep `== Description ==` under 2,500 chars; moving prose to another section does not help (every section is capped). Verify with a regex length count (`== Description ==(.*?)\n== Installation ==`), not the API `sections.description` length — the API renders the whole untruncated text so it will look fine. Hit on docs-hub 0.17.0 (6,278 chars → 2,464, SVN r3880900, 2026-12-21). Same cap applies to `== Privacy ==`, `== External Services ==`, etc. |
| `DiscouragedFunctions.load_plugin_textdomainFound` | Warning | Omit `load_plugin_textdomain()` for wp.org-hosted plugins; WP auto-loads language packs. Keep it only for non-standard `Domain Path`s |
| `hidden_files` | ERROR | No dotfiles in the ZIP. `languages/.gitkeep` is the classic offender — add it to `.distignore`, `.gitattributes` (`export-ignore`) and the staging tar excludes |
| `WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound` | Warning | Hook names must derive from the plugin prefix/slug (`nvoos_nds_*`), not a short abbreviation (`nds_*`). Rename before the first wp.org release |
| `PluginCheck.CodeAnalysis.AIProvider.DirectIntegration` | Advisory | **Cleanest fix: remove the direct provider path entirely** — generate via `wp_ai_client_prompt()` (WP 7.0+) and expose a `*_generation_provider` filter for sites that need another provider. No provider SDK, no API-key option, no hardcoded host ⇒ the finding disappears (nvoos-design-system 1.0.0, 2026-11-28). Keeping direct calls as a "documented fallback" leaves advisory rows that a reviewer will ask about |

### Per-plugin case studies

The detailed pass histories — design-system 1.0.0, content-graph,
forge-bridge and docs-hub 0.5.2/0.5.3 — live in
[`reference/plugin-passes.md`](reference/plugin-passes.md). Read the matching
section before starting a pass on that plugin; the distilled rules stay in
this file.

## The reviewer reply pass (0.4.3 → 0.4.4, PR #6606)

The first real wp.org review pended the docs-hub submission. Below is the
findings taxonomy (reviewer + AI flags), the fix applied, and the
related-issue sweep that found two more leaks. Reuse this map whenever the
next reviewer email lands — the same categories recur across plugins.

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

### Design-system 1.0.1 → 1.0.2 reviewer pass

The data-sanitisation, entity-encoded-URL and third-party `remove_action`
pass is documented in
[`reference/plugin-passes.md`](reference/plugin-passes.md) ("nvoos-design-system —
1.0.1 → 1.0.2 reviewer pass"). Its categories are distilled into sweep
items 12–14 and bug classes 11–13 in
[`reference/recurring-bug-classes.md`](reference/recurring-bug-classes.md).

### Media Studio 1.0.0 first-review pass (2026-12-13, AUTOPREREVIEW P0TDX426785HGN)

Seven findings on a plugin that had passed PCP severity-5, PHPCS, PHP 8.2
lint and 121 green unit tests. Every one maps to a new bug class; the full
pass record and message table live in
[`reference/plugin-passes.md`](reference/plugin-passes.md).

| Finding | Root cause | Fix |
|---|---|---|
| Phoning home: AI alt text runs by default | Outbound step was opt-out (`default => true`; `! isset() || ! empty()`) | Opt-in in the REST schema, the pipeline, the Pro batch caller and the readme; test asserts the filter never runs without the flag |
| Calling files remotely: Google Cast SDK in the bundle | Importing the universal `react-player` root pulled Mux → Cast sender, oEmbed and telemetry | Replaced with native `<video>/<audio>` + bundled `hls.js`; bundle host list reduced to schema/license/source literals |
| Undocumented media-worker/Replicate service | Sidecar path existed only behind a constant and was not in the readme | Added to `== External services ==` with what is sent, when, and terms/privacy links |
| Unnecessary `wp-admin/includes/file.php` includes | Cargo-culted guard for `wp_upload_bits()` | Deleted all five; only `image.php` remains for `wp_generate_attachment_metadata()` |
| REST permissions: no source-attachment access check; credential auth left the current user unset; `author => 0` exposed private canvases | Capability-only callback + token validation without adopting the owner | `wp_set_current_user()` after token + cap validation; one `can_read_attachment()` (`read_post`) helper applied to source, mask, reference, operation and export-layer IDs; user 0 now fails closed |
| Dynamic gettext `__($recipe['label'])` | Labels lived in a `const` registry | Literal `labels()` map keyed by id |
| Activation deprecations on PHP 8.4 | Five `Type $x = null` signatures | `?Type $x = null`; whole-plugin `php:8.4-cli` lint is now a release gate |

Validation for the pass: PCP **0 errors / 1 intentional warning**
(`set_time_limit`), clean fresh-WP activation, PHP 8.4 lint clean across the
addon, 122 PHPUnit tests green, 55 JS tests green, and the rebuilt bundle
contains no non-allowlisted host. The lesson: PCP and `php -l` see
none of classes 14–20 — they need the bundle grep, the 8.4 lint and the
object-authorization matrix run by hand.

### Related-issue sweep checklist (always run after fixing the flagged items)

Each review item is a category — grep the whole plugin for siblings. None of
these is reachable by PHPCS/PHPCompatibilityWP, and PCP only reports
pattern-level issues (the `--severity=5` run is the highest-severity subset),
so run this sweep by hand on every release that adds or changes a route — not
only at first submission. The three forge-bridge T2 findings below (2026-11-10)
all shipped through a green PCP + phpcs + PHPUnit stack.

1. **Context/sensitive-data leaks** — every surface that serves indexed
   content to guests: REST endpoints, sitemap providers, feeds, shortcode
   data attributes. docs-hub sweep caught the **sitemap** leaking context
   slugs (fixed alongside search).
2. **Transient staleness around staging** — after promotion, md5-keyed page
   transients can still serve stale (or deleted) pages until TTL. Fix:
   `promote_staging()` deletes page transients for every swapped slug
   (+ best-effort orphan slugs via `--`→`/` reversal — lossy but a wrong-key
   delete is a harmless miss), and `clear()`/`uninstall.php` wildcard-clean
   `_transient_<prefix>p_*` rows with `$wpdb->prepare` + `esc_like`.
3. **Symlink traversal in deletion** — grep `rmdir|unlink|RecursiveDirectoryIterator|
   rm_rf`. Every recursive delete needs the is_link + realpath-containment
   guard (see fixes above). **Also guard the containment root itself**: when
   the root being deleted IS the containment root (uninstall's cache dir),
   `is_link()`-check it first or the external target becomes the root (the
   0.4.4 → 0.4.5 finding). Sweep `glob(`+`wp_delete_file` cleanup and
   `wp_mkdir_p`+guard-file writes too — those follow a symlinked cache dir
   into external targets as well (`get_live_dir()` fix).
4. **Secrets in localized/admin output** — grep `wp_localize_script` and
   form renders for settings blobs. docs-hub localized the FULL settings
   (including GitHub PATs in `remote_repos[].token`) into the page DOM; the
   JS only stripped tokens at export time. Fix: strip server-side before
   localizing (`settings_without_tokens()`). The PHP form was already safe
   (password input, value never echoed — "(saved — enter new value to
   change)" placeholder).
5. **Remote host disclosure (Guidelines 6/7)** — every `wp_remote_*`/curl
   call must match the `== External Services ==` readme section exactly.
   docs-hub: allowlist is exactly `api.github.com` +
   `raw.githubusercontent.com` — matches the readme.
6. **Frontend data paths** — verify the SPA only hits the permission-checked
   endpoints (docs-hub: `manifest` + `pages/{slug}` + `search` only;
   FlexSearch fallback indexes the already-filtered manifest).
7. **Other notice/admin-surface scans** — grep `admin_notices` and confirm
   each render is either on-page (settings screen) or a one-shot
   action-result; grep `$_GET/$_POST/$_REQUEST` and confirm cap + nonce +
   sanitize on every handler.
8. **Typed return crossing a `WP_Error`-returning API** — grep
   `wp_remote_(get|post|request)` and check every call site: (a) the
   enclosing function has no `: array` (or any) return type on the raw
   result — PHP 7.4 has no union types, so the correct shape is an untyped
   signature + `@return array|\WP_Error`; (b) a failure-path test exists
   (`pre_http_request` → `WP_Error`, assert no TypeError and the caller
   survives). This is the forge-bridge first-review category (2026-11-05,
   review P0TDX399590HGN): `Rebuild_Webhook::send()` declared `: array` and
   fataled at shutdown on a failed delivery — shipped with PCP 0/0, phpcs 0,
   and 30/30 green tests because none of the gates does data-flow analysis
   and no test exercised the failure branch. Sibling sweep (2026-11-06):
   docs-hub `checkout-client.php` + `remote-repo.php` and content-graph
   `Vendor` + `HttpClient` are clean (untyped + `is_wp_error` handled).
9. **Public write endpoints — authorize the *target*, not just the caller.**
   Grep `permission_callback.*__return_true` and every `CREATABLE` route. A
   public-by-design write route (form submit, webhook) still has to prove the
   object it acts on is public: `post_status = publish`, empty password, not
   trashed. Check every resolver (by ID, by slug/title, by meta `LIKE` join)
   and return the same 404 for "non-public" as for "missing" so drafts are not
   enumerable. An origin allowlist is a CSRF gate, not authorization — it says
   nothing about which object may be acted on. (forge-bridge T2, 2026-11-10:
   `/forms/submit` dispatched to draft/private/password-protected JFB and
   Elementor forms.) `.github/scripts/check-public-write-routes.php`
   mechanises this repo-wide (`includes/`, `addons/pro/includes/`, `plugins/`) —
   it fails on an un-reviewed `__return_true` CREATABLE/EDITABLE/DELETABLE
   route and on a stale allowlist entry. Reviewed entries live in
   `public-write-routes.txt`, with the compensating controls documented inline.
10. **Forwarding headers are untrusted input.** Grep `x_forwarded_for`,
   `cf-connecting-ip`, `x-real-ip`. Default to `REMOTE_ADDR`; honor a chain
   only when the direct peer is a configured trusted proxy (exact IP/CIDR
   filter), then walk right-to-left and take the first untrusted hop. Document
   the filter in the readme — managed hosts/CDNs need it or every visitor
   shares one rate-limit bucket. Base+Pro: use `wp_mcp_ai_get_client_ip()` +
   `wp_mcp_ai_trusted_proxies` (the 17 duplicated `get_client_ip()` helpers
   were folded into it). The standalone Content Graph plugins still carry their
   own copies and need a separate port — they cannot call a base-owned global.
11. **`wp_send_json*()` / `wp_die()` from third-party code in a REST callback.**
   `wp_send_json()` only calls `wp_die()` when `wp_doing_ajax()` is true;
   otherwise it calls `die` and no `wp_die_*_handler` filter runs. If your
   callback invokes a native handler that answers with `wp_send_json`, filter
   `wp_doing_ajax` true for the call, return a sentinel-throwing callback from
   `wp_die_ajax_handler` + `wp_die_json_handler`, buffer with `ob_start()`, and
   restore in `finally`. Unit-test the NATIVE path — a test seam that returns an
   array bypasses the capture code (that is exactly why forge-bridge shipped
   the bug).
12. **JSON/document imports are not sanitised by `json_decode()`** — bound the
   payload, check `json_last_error()`, `is_string()`/`is_scalar()` every field
   before a sanitizer, normalise then validate before a KSES-lifted write, and
   restore KSES in `finally`. Grep `json_decode|unserialize|kses_remove_filters`.
   Cover every entry point (admin form, MCP tool, Paper Store/record import).
13. **Third-party handlers removed by a feature toggle** — grep `remove_action`.
   Every removal must be conditional on the feature being enabled, and the
   replacement must delegate to the stored original callable when it decides
   not to act (global toggle off or per-object veto). Test both branches; a
   green suite never exercises "feature off" unless you make it.
14. **URL scheme checks must normalise first** — grep the validator for
   `javascript|vbscript|data:`. Decode entities repeatedly (`html_entity_decode`
   with `ENT_HTML5`), strip ASCII control/whitespace, then prefix-check. Cover
   `srcset` (split on commas) and `xlink:href`; reject `data:image/svg`.
15. **Bundled-asset remote-host audit** — grep the built `assets/dist/*.js` for
   `https?://`, reduce to hosts, and allowlist only schema/spec namespaces,
   license/source banners and library documentation links. Any analytics,
   cast SDK, oEmbed resolver, clock-sync or telemetry host is a reviewer
   finding. Audit direct dependencies for universal player/provider roots
   (`react-player`, “all platforms” SDK wrappers) — importing the root ships
   every provider. Re-grep after every rebuild, not only at submission.
16. **Credential → current-user handoff** — every permission callback that
   validates a bearer/assistant/application-password token must adopt the
   issuing user with `wp_set_current_user()` after capability validation.
   Otherwise `get_current_user_id()` is 0 inside the handler, consent gates
   are skipped, and `author => 0` is ignored by `WP_Query`. Test the handoff
   explicitly (token → permission callback → `get_current_user_id()`).
17. **Attachment/object authorization matrix** — list every ID that crosses a
   trust boundary (source image, mask, reference images, canvas layers,
   export layers, tool arguments) and prove each one gets an object-level
   `read_post` check. Validate **all** layers before an export, not just the
   visible ones, and return `403` naming the attachment.
18. **PHP 8.4 + activation gate** — lint every shipped PHP file with
   `php:8.4-cli` and fail on `Deprecated`; then activate on a fresh WordPress
   with `WP_DEBUG` on and assert no output, no fatals/notices, and a clean
   PCP run. Implicit-nullable signatures are compile-time deprecations that
   only appear on 8.4.
19. **Outbound defaults** — every flag that transmits data (AI alt text,
   captioning, remote enrichment, sync) must default to off in the REST
   schema *and* the service, including Pro callers. The readme
   `== External services ==` entry must describe the same data and timing.
20. **Dynamic gettext** — `__()`, `_e()`, `_x()` and the escaped variants take
   literal strings only. Constant registries get a literal `labels()` map.
21. **Unnecessary core includes** — each `require_once ABSPATH . …` must name
   the function it enables and that function must live in that file; remove
   `file.php` guards added solely for `wp_upload_bits()`.

### Final artifact gate (every upload, not only at first submission)

Run these against the BUILT ZIP / its extracted tree, never the working copy:

1. **PCP at FULL severity.** `wp plugin check <slug> --format=json` without
   `--severity=5`; the severity-5 run is a narrow claim and the remaining
   warnings are reviewer-visible. Zero findings at any severity prints the
   plain `Success: Checks complete. No errors found.` line and no JSON.
   Run it against the **extracted ZIP**, not a staging directory: an empty
   folder that exists on disk (`languages/`) vanishes from a file-only ZIP, so
   `Domain Path: /languages` becomes
   `plugin_header_nonexistent_domain_path` — a finding the staging run cannot
   see. Either ship a file in that folder or drop the header when no
   translations are bundled.
2. **Clean-install smoke with `WP_DEBUG` on.** `wp plugin install <zip>
   --activate`, then assert the expected routes register and the plugin logs
   nothing:

   ```bash
   wp eval 'foreach(rest_get_server()->get_routes() as $k=>$v){ if(0===strpos($k,"/<ns>/") ) echo $k."\n"; }'
   grep -c '<slug>' wp-content/debug.log   # must be 0 (no match exits 1)
   ```

   Route values are arrays — indexing `$v[0]`/`$v[1]` emits "Array to string"
   warnings that land in `debug.log` and look like plugin noise. Ignore the
   unrelated `wp_update_plugins()` warning when the container cannot reach
   WordPress.org.

   Also render the plugin's admin screens headlessly as user 1 and assert
   non-empty output + no `debug.log`:

   ```bash
   wp eval 'wp_set_current_user(1); $_GET["tab"]="<tab>"; $p=new <Admin_Page>(<registry>); ob_start(); $p->render(); echo strlen(ob_get_clean());'
   ```

   This catches admin notices and undefined-index warnings without a browser;
   the design-system pass rendered both tabs this way.
3. **POT content and version** — msgid set diff plus `Project-Id-Version`
   equal to the header version.
4. **Version sweep on EVERY increment**, including patch versions created by a
   feature commit: header, constant, `Stable tag`, changelog, POT, and the
   `.wordpress-org/README.md` runbook examples.
   **The constant and POT drift in practice** — content-graph 1.1.0 shipped
   with `NVOOS_CONTENT_GRAPH_VERSION` still at `1.0.13` and
   `Project-Id-Version: … 1.0.13` while the header and `Stable tag` were 1.1.0;
   no gate compares them. Sweep once with a grep before tagging:
   `grep -rn "<VERSION_CONSTANT>\|Version:\|Stable tag\|Project-Id-Version"`
   over the plugin + readme + `.pot` + `.wordpress-org/README.md`.
   A plugin with no pot script regenerates via `wp i18n make-pot` (Docker
   `wordpress:cli-php8.2`); confirm msgid count never drops.
   Adding a file to `.distignore` is a **tri-sync** job too — mirror it in the
   build script's rsync `--exclude` list and the CI workflow's rsync list
   (e.g. `changelog.txt`).
5. **PHP 8.4 deprecation lint** — `php:8.4-cli` over every shipped `.php`, fail
   on any `Deprecated:` output. This is the only gate that catches implicit
   nullables; 8.2/8.3 lint and PCP are silent about them.
6. **Bundle host diff** — extract hosts from `assets/dist/*.js` and compare to
   the documented allowlist. A new host between releases is either a service
   to disclose or a dependency to remove.

### Reviewer reply email (template)

Keep it brief, factual, no filler (the review explicitly asks for this).
Reply to the thread, list each finding as resolved, state the new version,
and confirm validation. State the permalink only if changing it.

**Check the thread's own wording first.** Newer reviews (media-studio,
2026-12-13) say the opposite of a per-finding list: *"Keep your reply short,
direct and clear… Do not list the changes made, we don't need that, we will
review the entire plugin again, we won't compare the changes."* For those
threads, use the short form and answer only the questions they asked
(guidelines read, fixes addressed, permalink unchanged):

```text
Hi,

Thanks for the detailed review. I have read the guidelines again and all
reported issues are addressed in the uploaded <version>:

- no remote scripts, SDKs or telemetry; every script ships with the plugin;
- all outbound calls are opt-in and documented under External services with
  terms and privacy links;
- REST routes enforce per-object attachment access and credential auth runs
  as the issuing user;
- activation is clean on PHP 8.4 with WP_DEBUG enabled.

Keeping the permalink <slug>.

Thanks,
[Your name]
```

For a thread that asks for per-finding confirmation, use the detailed form
below instead.

```text
Hi,

Thanks for the detailed review. All reported issues are fixed and version
0.4.7 has been uploaded:

- Removed the "Tested up to" header from nvoos-docs-hub.php — it is now
  declared only in readme.txt.
- The daily rebuild cron is now scheduled on init instead of plugins_loaded,
  so wp_schedule_event() no longer runs before translations load (the cause
  of the "translation loading triggered too early" notice with WooCommerce
  active).
- Related sweep: rebuild cron events are cleared on plugin deactivation, and
  deactivating the plugin no longer enqueues a rebuild that cannot run.

Validated on a clean WordPress install with WP_DEBUG on: activation is
clean, wp plugin check reports 0 errors (only the documented allowlisted
items), and the full PHPUnit suite passes on WordPress 6.9 and 7.1.

Keeping the permalink nvoos-docs-hub.

Thanks,
[Your name]
```

Process notes from the pass:

- **Re-read the reply against the repo before sending.** Every script path,
  file name, and test count quoted in the reply must be verified — the T2
  draft cited `.github/scripts/check-forge-bridge-public-routes.php`, which
  never existed (the real gate is `check-public-write-routes.php`). A wrong
  path invites a follow-up question and undermines the rest of the reply.
- **Version bump is mandatory per release** (Guideline 15): header `Version`,
  `NVOOS_DOCS_HUB_VERSION`, readme `Stable tag`, changelog, upgrade notice,
  POT `Project-Id-Version`, `.wordpress-org/README.md` example versions.
- **One review round = one commit cluster**; PR against `alpha-working`
  (`fix/docs-hub-wporg-review-044` → PR #6606). CI runs the docs-hub
  plugin-check job on PRs touching `addons/docs-hub/**`; tagging
  `docs-hub-vX.Y.Z` after merge builds the ZIP; `sync-nvoos-docs-hub.yml`
  mirrors the addon to the standalone public repo.
- **Unrelated working-tree changes** (e.g. stale `vendor/composer/*` from a
  `composer install`) stay unstaged — commit only the addon paths.
- After merge: upload the ZIP, then reply to the same email thread.

### Running the docs-hub PHPUnit tests

Docs-hub tests are NOT in the root `phpunit.xml.dist` testsuite — passing the
`addons/docs-hub/tests` directory to phpunit runs nothing. Pass the files
explicitly:

```bash
vendor/bin/phpunit -c phpunit.xml.dist --no-coverage \
  addons/docs-hub/tests/test-cache-staging.php \
  addons/docs-hub/tests/test-checkout.php \
  addons/docs-hub/tests/test-indexer.php \
  addons/docs-hub/tests/test-link-fixer.php \
  addons/docs-hub/tests/test-rebuild-chunked.php \
  addons/docs-hub/tests/test-rebuild-job.php \
  addons/docs-hub/tests/test-rebuild-pipeline-inline-kick.php \
  addons/docs-hub/tests/test-remote-repo-hardening.php \
  addons/docs-hub/tests/test-remote-repos-defensive.php \
  addons/docs-hub/tests/test-remote-selection.php \
  addons/docs-hub/tests/test-remote-tree-endpoint.php \
  addons/docs-hub/tests/test-rest-manifest.php \
  addons/docs-hub/tests/test-scanner.php \
  addons/docs-hub/tests/test-shortcode.php \
  addons/docs-hub/tests/test-shortcode-emoji.php \
  addons/docs-hub/tests/test-uploads-source.php
```

- `test-fnmatch-polyfill.php` is a **standalone script**, not PHPUnit —
  passing it errors with "Class test-fnmatch-polyfill cannot be found".
- **Run them through the Docker runner, not the host vendor** — see
  `.agents/skills/mcp-ai-wpoos-test-suite/reference/test-environments.md`
  → "Cross-worktree runs".
  The host `vendor/` is frequently a pruned copy whose classmap has zero
  PHPUnit entries (`Class "PHPUnit\\TextUI\\Application" not found` on BOTH
  host and container); the Linux vendor volume is the reliable path. The
  The 0.4.7 pass validated the full docs-hub set on **WP 6.9 and WP 7.1** with
  an isolated DB (`wordpress_test_moth*`) — 107 tests, 0 failures each; the
  0.5.3-era set is **139 tests, still 0 failures**. The 3 warnings the suite
  reports are intentional: `Test_Docs_Hub_Remote_Repos_Defensive::
  test_render_remote_repos_survives_malformed_row` feeds a malformed row and
  the renderer emits "Undefined array key" notices (`class-nvoos-docs-hub-
  settings.php:1523-1525`) — pre-existing, not a regression.
- Known pre-existing **Windows-only failure**:
  `Test_Docs_Hub_Scanner::test_path_traversal_prevented` (realpath behavior
  differs on Windows; passes on Linux CI). Don't chase it in local runs.
- The suite boots the full base plugin, so expect `wp_is_block_theme`
  notices and Pro module warnings in the output — cosmetic.

## Packaging exclusions (tri-sync)

Standalone plugin ZIPs keep dev files out via **three lists that must stay in
sync**: the addon's `.distignore`, the `docs-hub` step of
`bin/build-addon-zips.sh`, and the rsync/tar excludes in the CI workflow
(`build-spa-addons.yml` assemble step). Current sets exclude: `node_modules/`,
`src/`, `tests/`, `vendor/`, `composer.json|lock`, `package*.json`,
esbuild/eslint/tsconfig/vitest configs, `docs/`, `.wordpress-org/`,
`.gitignore`, `.distignore`, `.DS_Store`. Any new dev-only path must be added
to all three.

`bin/build-spa-zips.js` (run by `build-assets.yml` / `rebuild-all-zips.sh`)
now honours each addon's `.distignore` when present, so the tracked
`build/nvoos-media-studio-v*.zip` stays the 32-file wp.org shape instead of
being overwritten with the old dev-file-heavy ZIP (`src/`, `.wordpress-org/`,
`.gitkeep`). `release-spa-addons.yml` also carries the media-studio
`README.md`/`*.gitkeep` excludes that `build-spa-addons.yml` already had.

**Two builders did NOT honour `.distignore` (fixed 2026-12-25):** the
`bin/build-addon-zips.sh` **design-system** block shipped `.wordpress-org/`,
`README.md` and `WPORG-REVIEW-COMMERCE-NOTES.md` (now mirrors the DS
`.distignore`); the `build-spa-addons.yml` assemble list for **media-studio**
lacked `WPORG-REVIEW-*.md`, `*.map`, `.github/`. When adding a `.distignore`
entry, grep every builder/workflow step for that addon. PCP stages the
*distignore* tree while the committed ZIP ships the *builder* tree — verify a
built ZIP's top-level entries before upload (clean DS ZIP: `assets/ includes/
languages/ <slug>.php readme.txt uninstall.php`).

### Native binaries ship in optional npm packages — assert them

A per-platform npm package (`@neplex/vectorizer-linux-x64-gnu`, `sharp`,
`canvas`) is marked `optional` in the lockfile and filtered by `os`/`cpu`.
Two silent failures follow: `npm ci` with optional deps omitted installs only
the JS wrapper, and a postinstall copier that ends in `|| true` never turns
the missing binary into a build error. The ZIP builds, installs and activates
cleanly, then fails only at runtime (exit code 5 / MISSING_DEPENDENCY) — the
worst submission failure class, because activation testing passes.

Gate it at packaging time:

- root `.npmrc` must not set `omit=optional`; pass `--include=optional` on
  explicit `npm ci` calls;
- confirm `package-lock.json` carries the platform entry (`optional: true`
  with `os`/`cpu`) — `npm ci` cannot install what the lock omits;
- the packaging script must **assert** the binary and exit non-zero (this
  repo: `bin/build-plugin-zip.sh` Step 1b → `npm run verify:vectorizer`).

### Public source repo mirror + version discipline

Every standalone plugin gets a public mirror built by **subtree split**, not a
copy. One workflow per plugin, same shape (see
`.github/workflows/sync-nvoos-docs-hub.yml`):

```yaml
on:
  push:
    branches: [main, alpha-working]
    paths: ['addons/<slug>/**']
steps:
  - uses: actions/checkout@v4
    with: { fetch-depth: 0 }
  - run: git subtree split --prefix=addons/<slug> --branch=<slug>-split
  - run: |
      git config --local --unset-all http.https://github.com/.extraheader
      git push https://x-access-token:${{ secrets.<SLUG>_REPO_TOKEN }}@github.com/nvdigitalsolutions/<slug>.git <slug>-split:main --force
```

Guard the token with a step output, not `if: secrets.X` (GitHub forbids
secrets in `if:`), so a missing secret warns instead of red-X-ing every push
— the pattern in `sync-nvoos-design-system.yml`.

The mirror carries `tests/`, `bin/`, `.wordpress-org/` and `.distignore` on
purpose: it is the **source** repo. The installable ZIP is still built from
`.distignore` and never committed.

**Version rules (decide once per plugin, before the first upload):**

| Situation | Version |
|---|---|
| Nothing published yet (no wp.org approval, no public release/tag) | **Keep the current version** — re-upload the fixed ZIP under the same number. The first directory release should be the number in the changelog |
| A public GitHub release/tag already exists for that version | **Bump** (1.0.0 → 1.0.1). Two different artifacts must never share one version |
| wp.org already approved / SVN `tags/<v>` exists | **Bump** — SVN tags are immutable; a new ZIP needs a new tag and a new `Stable tag` |

**Bump choreography (docs-hub 0.17.0 → 0.17.1, 2026-12-21):** the version
number lives in the plugin header `Version:`, `NVOOS_DOCS_HUB_VERSION`, and
readme `Stable tag`, plus an `== Changelog ==` entry and an `== Upgrade Notice ==`
entry (≤300 chars) — and `CHANGELOG.md`. Also bump the POT header
(`Project-Id-Version` changes when the plugin header does; regenerate AFTER
the bump), rebuild the SPA dist, rebuild the ZIP AFTER the POT regen, then
`svn copy trunk tags/<v>` + commit trunk/tag/assets together. A ZIP built
before the POT regen still carries the old `Project-Id-Version`. The live
0.17.1 tag was released r3880937; the API reports the new version within
minutes of the import (poll the plugin-info API).

**A shipped UI bug in an already-tagged release still gets a bump**
(docs-hub 0.17.1: react-markdown v10 flattened callouts to plain divs and
routed inline code through the block `CodeBlock`). Do not silently amend a
tagged SVN copy; bump, changelog, fix, release.

Before re-uploading, keep the artifact manifest honest: `Size`, `SHA-256` and
the validation table in the submission pack must describe the **exact** ZIP
being uploaded (`sha256sum dist/<slug>-<v>.zip`). A reviewer comparing bytes
never happens — but a mismatched internal record does get quoted in the
ticket and causes confusion later.

### ZIP entry paths and artifact hygiene (Windows)

Windows' `zip`/`Compress-Archive` can store `\` separators; wp.org expects
`/`. Build with Python `zipfile` (`os.path.relpath(...).replace(os.sep, "/")`)
or `git archive` (honours `.gitattributes export-ignore`). Delete stray `NUL`
files (Windows device-name artifacts created by shell redirections) and any
dotfiles before zipping; verify with `unzip -l archive.zip | grep '\\'`
(no output = clean) and `unzip -l | grep -E '\.gitkeep|\.DS_Store|NUL'`.

**Never assert `os.sep not in arcname`.** On Linux `os.sep` *is* `/`, so the
first forward-slash entry fails with `Backslash in archive name:
<slug>/README.md`. A builder that only ever ran on Windows passes locally and
fails in the first Linux CI run — design-system 1.0.2 shipped exactly that
until its new PCP workflow caught it. After `Path.as_posix()`, check a
**literal** backslash: `if "\\" in arcname:`. Validate the builder in a
Linux container (`python:3.11-slim`) before trusting a Windows-only run.

A `.gitattributes` `export-ignore` line is the only exclusion `git archive`
honours — keep it in sync with `.distignore` for `.gitkeep`-style files that
must stay in git but never ship.

The same trap bit the content-graph workflow (`build-nvoos-content-graph.yml`)
in PR #6662: its inline rsync list drifted from `.distignore`, a dev
`blueprints/` folder shipped in the ZIP, and PCP failed on the leaked PHP
file. Playground-demo dev folders and their exclusion checklist live in the
`mcp-ai-wpoos-playground-demos` skill.

### Main plugin (`mcp-ai-wpoos`): the other tri-sync

The base/complete plugin has its own three lists, and they diverged in
2026-11 (fixed in `9db73a7cad`):

| List | Consumed by |
|---|---|
| `.distignore` | `bin/prepare-wordpress-org-deploy.sh` (rsync `--exclude-from`) |
| `.gitattributes` (`export-ignore`) | `git archive` -> GitHub "Download ZIP", source tarballs |
| `bin/strip-dev-files.sh` (`DEV_PATHS`) | post-clone production trees |

`bin/build-plugin-zip.sh` is a *fourth* view - rsync `--exclude` flags - and
it already had the correct anchored patterns. When the four disagree, the
build script is usually the reference implementation.

**Licence metadata is repo-only, not plugin content (2026-12-09).** The base
distribution is GPL-3.0-or-later, but the repo also carries a proprietary
licence reference (`LICENSES/LicenseRef-Proprietary.txt`), the REUSE map
(`REUSE.toml`) and the scope document (`LICENSING.md`). Shipping
`LICENSES/LicenseRef-Proprietary.txt` inside a GPL plugin is a review risk: the
file reads "PROPRIETARY … strictly prohibited" and describes a product the zip
does not contain. All three are excluded in the four lists —
`.distignore` (`/LICENSES`, `/REUSE.toml`, `/LICENSING.md`),
`bin/build-plugin-zip.sh` (both dot-root rsync blocks) and
`bin/strip-dev-files.sh` (`DEV_PATHS`). The plugin header and `readme.txt`
remain the authoritative licence declarations for what ships.

**The anchor rule.** Every one of those matchers is depth-independent unless
anchored with a leading `/`:

- `src/` matched *every* `src` dir - `lib/*/src`, `vendor/guzzlehttp/*/src`,
  `vendor/psr/*/src`, `vendor/composer/*/src`, `addons/*/src` - and dropped
  **5,944 tracked files** from `git archive` plus **3,706 `vendor/**/src`**
  from the WP.org deploy output (no Composer autoloader in either). Both
  lists are now `/src/`.
- A bare `lib/` pruned the extracted engine (`lib/core/src`,
  `lib/wordpress-adapter/src`), which the combined build ships. Replaced by
  the same per-path set the build uses: `lib/core/tests`,
  `phpstan.neon` / `phpstan.neon.dist` / `phpunit.xml.dist`,
  `lib/core/.gitattributes`, `lib/laravel-adapter/`, `lib/craft-adapter/`.

**`export-ignore` cannot negate a pruned directory.** To keep a runtime file
inside an otherwise dev-only dir, ignore the children and un-ignore the file:

```
bin/**                      export-ignore
bin/vectorize-image.js      -export-ignore
```

`bin/vectorize-image.js` is runtime - three image tools spawn it via `node`
for SVG output and the build re-includes it explicitly - so
`strip-dev-files.sh` must clear `bin/` entry-by-entry rather than delete the
whole directory.

**Verification (run this, do not eyeball the diff):**

1. **Stage first.** `git archive HEAD` reads `.gitattributes` *from the tree*,
   so unstaged rules are invisible and the test silently passes. To validate
   before committing, run `git write-tree` and archive the tree object it
   prints instead of `HEAD`.
2. **Parity against the shipped build.** Compare the archive listing with the
   namelist of `build/mcp-ai-wpoos-*.zip` (Python `zipfile`). The archive may
   legitimately drop dev files, but **everything it drops must also be absent
   from the ZIP** (0 divergence). This check is what caught
   `bin/vectorize-image.js`, which the `bin/` rule had swallowed.
3. **Smoke the extracted tree.** Require `vendor/autoload.php`, then register
   the bridge's PSR-4 prefixes (`Nvoos\Core\` -> `lib/core/src/`,
   `Nvoos\WordPress\` -> `lib/wordpress-adapter/src/`; see
   `includes/bootstrap/oos-bridge.php`) and assert the classes resolve. The
   adapter namespace is `Nvoos\WordPress\Tool`, **not**
   `...\Adapter\Tool` - guessing that name produces a false "broken
   archive" reading.
4. **Run rsync from the repo root** (`rsync -nav --exclude-from=.distignore ./ /tmp/x/`).
   A subdirectory source re-roots the patterns and hides anchoring mistakes.
   Count `^src/` (must be 0) and `^vendor/.*/src/` (must be non-zero).

Shell/quoted-string hazards that corrupt this output (interleaved PTY,
`/tmp` in Windows Python, mangled backslashes) are catalogued in
`mcp-ai-wpoos-test-suite` -> "Shell harness pitfalls".

**Windows local builds** — when the msys `rsync`/`zip` binaries are broken
(missing DLLs — hit on the docs-hub 0.5.1 trunk build), stage with GNU
`tar` using the same exclude set and zip with Python `zipfile` (normalize
entry names to forward slashes, verify the listing, and check `readme.txt`
sits at the ZIP root) before uploading. Python `zipfile.extractall()` needs
WINDOWS-style paths (`F:/...`) — msys-style `/f/...` silently resolves to
`F:\f\...` (hit on the content-graph 1.0.12 pass).

Hit again 2026-11-08 on the main plugin: `rsync.exe: error while loading
shared libraries: msys-xxhash-0.dll`. Do not repair msys - run the identical
command in WSL (`wsl -e bash -lc 'cd /mnt/f/GITHUB/mcp-ai-wpoos && rsync ...'`),
which has a working rsync and reproduces the exclude semantics exactly.

## .wordpress-org assets

Layout mirrors `plugins/nvoos-content-graph/.wordpress-org/`:

```
.wordpress-org/
├── README.md        # asset checklist + SVN upload runbook
├── assets/          # icon-128x128/256x256.png, banner-772x250/1544x500.png,
│                    # screenshot-{1..N}.png  (committed, excluded from ZIP)
└── source/          # artwork masters (1024x1024 icon, 1344x768 banner)
```

- `.wordpress-org/` maps to the plugin's SVN `assets/` dir — it never ships
  inside the ZIP. **The end-to-end upload procedure (assets + trunk + tag,
  credentials, traps) is in
  [`reference/svn-release-runbook.md`](reference/svn-release-runbook.md).**
- PNGs are gitignored locally via `.git/info/exclude` (`*.png`) — stage with
  `git add -f` (content-graph precedent).
- **Live Preview (`assets/blueprints/blueprint.json`)** — enables the
  Playground preview button on the plugin page (docs:
  developer.wordpress.org → Previews and Blueprints). Committers see a
  "Test Preview" button as soon as the blueprint is registered; it only
  becomes public when a committer marks the preview public in the plugin's
  Advanced view. The blueprint must **install the plugin itself** as its
  first step: the directory only appends a fallback `installPlugin` when
  one is missing, and appends it AFTER every other step — so a blueprint
  with seed steps would seed against a plugin that does not exist yet
  (forge-bridge, 2026-12-02). A self-install step is detected, its
  `activate` flag is forced to true, and nothing is appended. Registration
  is not instant: an assets-only SVN commit is queued as a trunk-only
  import with a **15-minute grace window**; check
  `https://wordpress.org/plugins/wp-json/plugins/v1/plugin/<slug>/blueprint.json`
  (200 = registered, 404 `no_blueprint` = not yet processed) and verify
  the served step order, not just the committed file. Patterns + the
  forge-bridge case study live in the `mcp-ai-wpoos-playground-demos`
  skill. Assets-only SVN commits do NOT change plugin visibility — the
  plugin goes public on the first `trunk/` code commit.

### Live listings — the canonical five (verified 2027-01-01)

| WP.org slug | In-repo source | Folder has `readme.txt` + `.wordpress-org/` | Live version |
|---|---|---|---|
| `nvoos-content-graph` | `plugins/nvoos-content-graph/` | `readme.txt` only (a `plugins/` dir is its own listing) | 1.1.0 |
| `nvoos-forge-bridge` | `plugins/nvoos-forge-bridge/` | `readme.txt` only | 0.9.0 |
| `nvoos-design-system` | `addons/nvoos-design-system/` | ✅ | 1.0.3 |
| `nvoos-media-studio` | `addons/media-studio/` | ✅ | 1.0.3 |
| `nvoos-docs-hub` | `addons/docs-hub/` | ✅ | 0.17.2 |

- **The in-repo marker of a published addon listing is `readme.txt` plus a
  `.wordpress-org/` assets mirror** (the SVN `assets/` folder). `addons/embedded`
  and `addons/page-agent` ship a WordPress-format `readme.txt` but no
  `.wordpress-org/` directory and are **not** listed — the API returns 404 for
  `nvoos-embedded` and `nvoos-page-agent`. Never infer a listing from a folder
  name: `plugins/nvoos-content-graph-ai`, `-ai-platform` and `-pro` have no
  `readme.txt` and 404 too.
- **The WP.org slug is the main plugin file's `Text Domain`**, which is not
  always the folder name: `addons/docs-hub` → `nvoos-docs-hub`,
  `addons/media-studio` → `nvoos-media-studio`,
  `addons/nvoos-design-system` → `nvoos-design-system`. The profile living
  graph (`examples/nvoos-profile-graph`, Proposal 236) derives the listing slug
  exactly this way from `readme.txt` + `.wordpress-org/` presence.
- **Confirm a slug against the API before claiming a listing exists** — the
  `plugin_information` 1.2 endpoint returns 200 with `name`/`version` for a
  live listing and 404 otherwise:
  `curl -s "https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=<slug>"`
  (URL-encode the `request[slug]` brackets; adding
  `request[fields][active_installs]=1` returns the install count alongside the
  version.)

### What the directory actually reads (verified 2026-12-06)

- **The live page's readme is the one in the stable tag, not `trunk`.** A
  trunk-only readme edit (new FAQ entry, caption tweak) does not surface on
  the plugin page until the next tagged release. Confirm by diffing the
  page's last FAQ against `trunk/readme.txt` and `tags/<stable>/readme.txt`.
- **A readme fix to a shipped release must land in BOTH `trunk/readme.txt`
  and `tags/<stable>/readme.txt` in the same SVN commit.** The directory reads
  the stable-tag copy, so a trunk-only readme edit (the 2,500-char Description
  trim, a FAQ correction) does not clear the import warning on the plugin page
  until the next tag. Committed both on docs-hub 0.17.0 (SVN r3880900,
  2026-12-21). The `#developers` import-warning notice is computed at import
  time — it clears on the next import, not immediately; verify the tag copy
  with `svn cat https://plugins.svn.wordpress.org/<slug>/tags/<ver>/readme.txt`.
- **Adding screenshots does not invalidate the plugin-info cache.** The
  authoritative source is
  `https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slug]=<slug>`:
  `screenshots` is an object keyed `1..N` with `caption` and
  `src=...?rev=<svn rev>`, and `sections.screenshots` appears only once at
  least one image is indexed. Observed lag for an assets-only commit was
  ~20 min. The page HTML can flip between cached variants while it settles,
  so poll the API rather than the page.
- `https://ps.w.org/<slug>/assets/screenshot-N.png` serves as soon as the
  file is committed (`image/png`, exact byte size). A 200 there proves the
  asset landed, not that the listing shows it.
- Images and captions pair by ordinal, so a gap (`screenshot-3` missing)
  shifts every later caption; keep the numbering contiguous and matching
  the `== Screenshots ==` line count 1:1.

### Screenshot capture (Playwright)

Templates in `bin/`: `capture-nvoos-content-graph-screenshots.js` (origin),
`capture-nvoos-docs-hub-screenshots.js` (newer, docs-hub specific). Workflow:

1. QA stack up (`docker compose up -d`), plugin active, data seeded
   (docs-hub: remote repo configured + `wp nvoos-docs rebuild --sync`,
   published `[nvoos_docs]` page).
2. Login as admin (`admin`/`password`) for admin shots; guest context for
   frontend (public access). Set generous timeouts — the QA site serves pages
   in 20–60s (`setDefaultTimeout(240000)`).
3. Element captures for settings widgets; viewport/fullPage for the frontend.
4. Verify with a pixel-level QA pass (sub-agent can decode text/layout
   without vision) before committing. **Look at the rendered text, not just
   the layout** — a screenshot pass is how the 0.17.0 docs-hub react-markdown
   regression was caught: `:::note` callout bodies rendered as dark code
   panels showing `:::note` literally, and inline `` `code` `` became a block
   `CodeBlock`. react-markdown v10 no longer passes `inline` to the `code`
   component and no longer preserves `node.data.directiveName` through
   remark-rehype into the `div` component: detect inline by the missing
   `language-` class + no trailing newline, and read the `data-directive`
   prop (`hProperties`) for directives. Fixed in docs-hub 0.17.1 (PR #9077).

### Asset sizes and the scripted icon/banner pipeline (verified 2026-12-11)

| Asset | Exact names | Limit |
|---|---|---|
| Icon | `icon-128x128.png`, `icon-256x256.png` | 1 MB |
| Banner | `banner-772x250.png`, `banner-1544x500.png` | 4 MB |
| Screenshots | `screenshot-{1..N}.png` | 10 MB |

- Screenshots are 4:3; **1680×1260** is a good target (the directory renders
  at 772×579). Capture the 1680×1260 viewport at `deviceScaleFactor: 2`, then
  downscale to 1680×1260 with GD (`imagecopyresampled`, `imagepng` level 9) →
  crisp text in ~250–300 KB PNGs.
- The icon and banner can be **scripted**, not hand-drawn: render an HTML/SVG
  page in Playwright at DPR 2 (icon 512×512 CSS → 1024 master; banner
  1544×500 CSS → 3088×1000), then downscale with the same GD pass to 256/128
  and 1544/772. This keeps icon, banner and screenshots on one palette and
  makes a re-run deterministic. Keep masters in `.wordpress-org/source/` (or
  outside the repo); never in the ZIP.
- Captions in `readme.txt` pair with the file ordinals — no gaps, no extra
  lines (see the contract above).

### Recolouring an existing listing set to a new brand palette (verified 2026-12-24)

When the listing art is on the wrong palette but the capture environment is
gone (the QA container was torn down, the shared site moved on), you do not
need to re-shoot: **hue-rotate the warm family in place, keeping S and V**.
Text, the contrast ratios and the layout survive untouched because only the
hue changes.

- **Recolour the demo document, not the chrome.** The Media Studio screenshots
  are plain WordPress admin grey; the brand colour lives in the *demo
  document* (bottle still, backdrop) and in the Brand Lock palette swatches.
  Don't try to rebrand WordPress admin chrome.
- **Hue band:** target the warm family, `hue 0.02–0.17` plus `h ≥ 0.94`
  (terracotta → cream), then `colorsys.hsv_to_rgb(target_hue + (hue - 0.08)
  * 0.35, sat, val)`. Rotate around the band centre, not flat, so the gradient
  and anti-aliased edges stay smooth.
- **Carve out the semantic swatches.** The warning orange (`#ff9800`, hue
  ~0.08, high saturation) and the Success green (`#4c6b3c`) sit in or beside
  the band and get wrongly tinted blue if you don't exclude them (`s > 0.40`
  is a good guard for the warning swatch). Check the Brand Lock palette shot
  after a recolour — it is the one screenshot where the wrong-palette pixels
  are most visible.
- **Keep the originals:** copy the source PNGs into
  `assets/_originals/` and have the script read from there, so the recolour
  is idempotent (a re-run doesn't stack rotations). Exclude `_originals/`
  from SVN; it's a working artifact, not a listing asset.
- **Two variants:** when producing a primary + alternate (e.g. teal and
  `-blue`), suffix the alternate with `-blue` and list both sets in the
  `.wordpress-org/README.md` asset table, marking the unsuffixed set as the
  one the directory serves. Keep the caption contract on the unsuffixed set
  only — `readme.txt` captions pair by ordinal, not filename.
- Script names: `bin/generate-wporg-assets.py` (icon + banner, two variants)
  and `bin/recolor-wporg-screenshots.py` (screenshots). Both are Pillow-only,
  not shipped in the ZIP.

### Clean one-off capture environment (don't mutate the shared QA site)

For a standalone plugin, spin up a throwaway WordPress instead of activating
it on the QA site. Named volume + apache container, with WP-CLI driven from
the same volume:

```bash
# 1. Scratch DB + named volume
docker exec -i oos-wp-db sh -c "mysql -uroot -pwordpress" 2>/dev/null <<'SQL'
CREATE DATABASE IF NOT EXISTS wordpress_demo CHARACTER SET utf8mb4;
GRANT ALL PRIVILEGES ON wordpress_demo.* TO 'wordpress'@'%';
FLUSH PRIVILEGES;
SQL
docker volume create demo-html

# 2. Web container on a spare port
docker run -d --name nds-demo --network oos-wp_default -p 8099:80 \
  -e WORDPRESS_DB_HOST=oos-wp-db -e WORDPRESS_DB_NAME=wordpress_demo \
  -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
  -v demo-html:/var/www/html wordpress:php8.2-apache

# 3. Install + activate. Pass the DB env AGAIN — wp-config-docker.php
#    resolves it at runtime (pitfall 12).
MSYS_NO_PATHCONV=1 docker run --rm --network oos-wp_default \
  -v demo-html:/var/www/html \
  -e WORDPRESS_DB_HOST=oos-wp-db -e WORDPRESS_DB_NAME=wordpress_demo \
  -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
  wordpress:cli-php8.2 wp core install --url=http://localhost:8099 \
  --title=Demo --admin_user=admin --admin_password=admin \
  --admin_email=admin@example.com --skip-email --path=/var/www/html
docker cp addons/<slug> nds-demo:/var/www/html/wp-content/plugins/<slug>
# then: wp plugin activate <slug> (same CLI invocation pattern)

# 4. Teardown
docker rm -f nds-demo; docker volume rm demo-html
# drop the scratch DB
```

Login `admin`/`admin`; capture at ≥1440×1050. The volume resets cleanly, so
default tokens/templates are deterministic and the QA site is untouched.

Capture pitfalls (all hit in practice):

- **fullPage texture limit** — Chromium fails `page.screenshot` on very tall
  pages ("Unable to capture screenshot"); use viewport captures for shots
  with overlay UI (search dropdowns).
- **Theme content width** — default themes constrain content to ~620px,
  dropping the docs app below its sidebar/TOC breakpoints. Inject
  `:root { --wp--style--global--content-size: 1240px !important;
  --wp--style--global--wide-size: 1400px !important; }` for the capture.
- **Wait for real content** — the SPA shell paints long before the REST page
  fetch lands; wait for `.dh-content` textContent length (not just the
  container) or you capture a "Loading…" screen.
- **Duplicate roots** — the shortcode emits an empty container div AND the
  rendered app root; select the live one via `[data-theme]`.
- **`locator.screenshot({clip})` is unreliable** — use `page.screenshot`
  with viewport-relative `clip` from `locator.boundingBox()`.
- **Red error rows in listing shots** — clip admin captures to exclude
  broken-link tables (they read negatively at thumbnail size).
- **`docker cp`/WP-CLI-created uploads are root-owned — `chown` before seeding.**
  Running `wp eval-file` via the cli container creates
  `wp-content/uploads/...` owned by root; the apache user then silently fails
  `file_put_contents` (rebuild reports `success:true, pages:0`, the cache dir
  stays empty). `docker exec nds-demo chown -R www-data:www-data
  /var/www/html/wp-content/uploads`, and run the rebuild as `www-data` inside
  the web container (`docker exec -u www-data nds-demo php -r '…'`).
- **Default sources may not include `uploads`.** `get_settings()` uses
  `uploads` only on a fresh option; after activation an option may exist with
  the old `base,addons,root` default and a local-content rebuild indexes 0
  pages. Set `sources => ['uploads']` on the throwaway stack and re-run
  `NV_oOS_Docs_Hub_Rebuild_Job::run()`.
- **Reset a stale rebuild state before the settings-page shot.** A failed
  WP-CLI rebuild leaves `nvoos_docs_hub_rebuild_state` showing `0 / N (0%)`
  with disabled buttons; `delete_option('nvoos_docs_hub_rebuild_state')`
  makes the card read `done — N / N (100%)`.
- **Hide the admin bar + notices for admin shots.** An element clip of
  `.nvoos-dh-remote-repo-row` captured the `#wpadminbar` cutting across the
  top, and a plugin notice added a yellow band under the title. Inject
  `#wpadminbar { display:none !important; }` and remove
  `.notice,.updated,.error,.update-nag` before the capture.
- **Avoid a duplicated subtitle.** A page without frontmatter `description`
  falls back to the first paragraph as the H1 subtitle, repeating the body.
  Add a short `description:` to the demo frontmatter.
- **Capture at a fresh demo with 0 broken links.** The shared QA site's
  4,577-page / 2,254-broken-link index reads badly in a listing shot; the
  throwaway stack's 10-page demo is the honest, clean listing.
- **Icon/banner artwork can be scripted** — render HTML/SVG at DPR 2 and
  downscale with GD (see "Asset sizes and the scripted icon/banner
  pipeline"). Hand-drawn masters still work; a scripted render keeps the
  palette consistent and the re-run deterministic.
- **Clean shots without fighting the theme: a QA-only mu-plugin shell.**
  Instead of `!important` overrides for theme width, mount a mu-plugin that
  intercepts `template_redirect` only when `?ms_shot=1` is present, filters
  `show_admin_bar` off, and prints a minimal document: render
  `do_shortcode( get_queried_object()->post_content )` **before** `wp_head()`
  (so enqueued styles land in the head), then `wp_footer()`. The capture is
  the real app at full viewport width with no theme chrome, and normal page
  loads are untouched. This also hides the admin bar for logged-in captures
  without changing the site.
- **Standalone shots double as Guideline 16 evidence.** Run the capture stack
  with only the plugin under test (plus an optional companion such as Design
  System) and **no base plugin and no AI provider**. Seed a document through
  the plugin's own public APIs, run a real export, then record that setup in
  `.wordpress-org/README.md`.
- **The QA site's plugin dir can be a SYMLINK into the mounted worktree.**
  On the QA stack, `wp-content/plugins/nvoos-docs-hub` symlinks to
  `mcp-ai-wpoos/addons/docs-hub` of the bind-mounted worktree — `docker cp`
  and `tar -C` **follow the symlink** and write into the OTHER worktree's
  tracked files (and `rm -rf …/node_modules` there deletes it). To stage new
  code on the QA site: `rm` the symlink, extract into a real dir, capture,
  then restore the symlink (`ln -s …`). If you already polluted the other
  worktree: `git restore <addon>` + delete only the files you introduced,
  and note the lost `node_modules/` (regenerable via `npm ci`).
- **Rebuilding the QA index via wp-cli without the base plugin mount breaks
  it** — the manifest records `base_version: ""`; the settings-page version
  guard then sees a mismatch on every admin visit and clear+re-enqueue
  rebuilds forever (live cache keeps flashing to `built_at: 0`, the SPA
  shows "No documents indexed yet."). Rebuild with the base-plugin path
  bind-mounted into the one-off cli container (or through the web UI), and
  verify the manifest's `base_version` equals `WP_MCP_AI_VERSION` before
  capturing.
- **Clear cron + pipeline ticks before a long capture.** The QA root cron
  loop hits `/wp-cron.php` every 60 s; a due daily rebuild (or a leftover
  chunked tick) clears the live cache mid-capture.
  `wp eval "wp_clear_scheduled_hook( 'nvoos_docs_hub_rebuild_cron' );
  NV_oOS_Docs_Hub_Rebuild_Job::unschedule();"` first (the daily event
  re-schedules itself on the next page load — harmless, not due again).
- **wp-cli against the QA volume** needs the env recipe: one-off
  `wordpress:cli-php8.2` on the QA network with
  `-e WORDPRESS_DB_HOST/NAME/USER/PASSWORD` (the wp-config reads env with
  wrong defaults otherwise), `--user 33:33` (uploads owned by www-data),
  `php -d memory_limit=512M /usr/local/bin/wp …` (the 128 M cap fatals on
  the heavy plugin stack), and `--allow-root`. Root-owned uploads subdirs
  (created by root-tooling) block www-data writes — `chown -R www-data`
  before rebuilding.
- **Verify clip geometry without vision.** When a new screenshot clips a
  composed region (e.g. Save button + upsell card), prove the clip with a
  Playwright probe that re-computes both `boundingBox()`es and asserts they
  fall inside the captured rect (a vision-less model can verify geometry,
  text, and textContent, just not pixels). Adding a screenshot requires
  updating `readme.txt == Screenshots ==` AND the
  `.wordpress-org/README.md` asset table in the same commit.

**Scoped section captures (settings sub-sections).** When a settings page
outgrows one screen, screenshot individual sections rather than an even
taller fullPage shot:

- Clip the union of the section heading and the element that follows it
  (`h2` + `xpath=following-sibling::table[1]`), expanded by ~10px. Scroll the
  heading to `block: 'center'` first so the fixed admin bar never lands in
  the clip; compute `boundingBox()` (viewport-relative) and pass the rect as
  `page.screenshot({ clip })`.
- Keep separate scripts when capture prerequisites differ: the full-page
  state shots need an unconfigured reset, while section shots are safe on a
  configured site. forge-bridge: `capture-nvoos-forge-bridge-screenshots.js`
  (states 1–2) + `capture-nvoos-forge-bridge-sections.js` (sections 3–4).
- Render masked-credential states by saving demo values first, then DELETE
  them afterwards so the QA site returns to its prior state. The QA stack has
  no object-cache drop-in, so direct `wp_options` INSERT/DELETE is visible
  immediately; on a cached install flush the cache instead.
- Read the captured PNGs back (`read_file` renders images) before committing
  — clip math can succeed while the region is blank, clipped mid-row, or
  shows a stale "Settings saved" notice.

## readme.txt standards

- `Contributors:` is a case-sensitive, comma-separated list of **wp.org
  usernames** — not GitHub orgs (the review flagged `nvdigitalsolutions`
  because the account is a personal username). Only list accounts that exist; drop
  org names with no wp.org account.
- `== External Services ==` section: every third-party host contacted,
  server-side-only wording, data-sent statement, Terms + Privacy URLs. The
  host list must match the code's allowlist exactly (docs-hub: `api.github.com`
  + `raw.githubusercontent.com`).
- `== Source Code ==` section (Guideline 4): public repo URL, where the
  frontend source lives (`src/`), the exact build steps (`npm install &&
  npm run build`), and where dev-only files live. The bundled dist files
  should be self-describing too: esbuild `banner: { js, css }` with a
  `/*!`-style header (source URL + build command + license).
- `== Screenshots ==` section with `1. Alt text` lines matching
  `screenshot-{N}.png` in SVN assets; add when the PNGs land.
- `Stable tag` must equal the plugin header `Version`; `Tested up to` latest WP.
- **Section length caps are CHARACTERS, not words**: every readme section is
  truncated at 2,500 chars by the wp.org parser (FAQ and Changelog get 5,000).
  A `readme_parser_warnings_trimmed_section_description` PCP warning and the
  "Description section is too long and was truncated" notice on the plugin's
  `#developers` page both mean the same thing. Trim the section; do not
  relocate the text to another capped section. Check all sections, not just
  Description — Privacy / External Services have been over the cap too.
  `Tested up to` must be **major.minor only** (`7.1`) — when the value
  matches the latest stable, a patch-level value (`7.1.1`) is a PCP ERROR
  `invalid_tested_upto_minor` ("The version number should only include major
  versions"). A major.minor `7.1` against latest `7.1.x` is NOT stale (PCP
  compares major.minor). Validate the suite against the patch release anyway
  — declare major.minor, back it with the patch run.
- The readme `=== Title ===` must equal the plugin header `Plugin Name`
  exactly (`mismatched_plugin_name`). Do not add a tagline to the readme
  title; put it in `Description`.
- `Tested up to` belongs **only** in readme.txt. A duplicate in the plugin
  header is a PCP ERROR (`plugin_header_tested_up_to_not_allowed`).
- Keep each `== Upgrade Notice ==` entry at ≤300 characters
  (`upgrade_notice_limit`); migration detail belongs in the Changelog.
- Do not call `load_plugin_textdomain()` for a directory-hosted plugin
  (`DiscouragedFunctions.load_plugin_textdomainFound`) — WP loads language
  packs just-in-time. Keep it only for a non-standard `Domain Path`.
- No dotfiles in the ZIP (`hidden_files`): `languages/.gitkeep`, `.DS_Store`,
  editor backups. Exclude them in `.distignore`, `.gitattributes`
  (`export-ignore`) and the staging tar list.
- Trim tags to directory-standard tags (PCP flags exotic tags).
- Text Domain header must equal the slug for the ZIP dir name on wp.org.

## Skill bookkeeping (when adding skills like this one)

Adding a coding-time skill requires count updates in: `AGENTS.md` §1
(inventory table row + coding-time-vs-runtime paragraph),
`.github/copilot-instructions.md` (multi-agent-awareness bullet + repo-tree
comment), and the `README.md` repo-map row. Executed-release lines are left
untouched; the next docs catch-up (`.agents/skills/mcp-ai-wpoos-updates`)
folds the new skill into the next release notes.

## References

- Docker one-off runner patterns: `.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md`
  (cross-worktree runs, shared-DB etiquette)
- Plugin operational guide: `.agents/skills/mcp-ai-wpoos-plugin/SKILL.md`
- Maintenance tracks: `.agents/skills/mcp-ai-wpoos-updates/SKILL.md`
- Checkout/commerce flow integration:
  `.agents/skills/mcp-ai-wpoos-checkout-integration/SKILL.md`
- Capture scripts: `bin/capture-nvoos-docs-hub-screenshots.js`,
  `bin/capture-nvoos-content-graph-screenshots.js`,
  `bin/README-SCREENSHOT-TOOLS.md`
