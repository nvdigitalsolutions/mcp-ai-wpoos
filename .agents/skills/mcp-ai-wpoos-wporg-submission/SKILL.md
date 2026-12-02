---
type: Skill
name: mcp-ai-wpoos-wporg-submission
description: "WordPress.org submission readiness for NV oOS standalone plugins (docs-hub, content-graph, design-system, forge-bridge): the 18 guidelines, the Plugin Check (PCP) CI/Docker gate, finding triage, a ten-class recurring runtime-bug sweep (KSES content loss, redirected notices, untrusted-JSON coercion, container/control CSS collisions), reviewer replies (public-endpoint authz, forwarding-header trust, wp_send_json/die), readme.txt + listing assets, packaging tri-sync and git archive parity, and Complete checkout disclosures. Use when preparing a submission, fixing plugin-check, triaging PCP findings, or auditing a plugin that 'works on activation' but misbehaves later."
license: Proprietary. See LICENSE.txt
metadata:
  plugin: mcp-ai-wpoos
  plugin-version: "1.2.11"
  plugin-version-tested: "1.2.11"
  last-updated: "2026-11-28"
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

Ten defect classes have shipped in this repo while passing **Plugin Check,
PHPCS, `php -l` and a green unit suite**. They only appear in a real
WordPress request, so they must be hunted deliberately. Full write-ups,
detection commands, fixes and regression-test recipes live in
[`reference/recurring-bug-classes.md`](reference/recurring-bug-classes.md).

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

Fast triage of the code-level ones:

```sh
cd addons/<slug>
grep -rn "wp_insert_post\|wp_update_post" includes/ --include="*.php"      # 1
grep -rn "wp_safe_redirect" includes/ --include="*.php"                    # 2
grep -rn "0 + \|(float) \|(int) " includes/ --include="*.php"            # 3
grep -rn "on\(submit\|click\|change\)=" includes/ --include="*.php"      # 8
grep -rn "<style\|<script" includes/ --include="*.php"                    # 8
grep -rn "json_decode" includes/ --include="*.php"                        # 3
```

**Two of these are invisible to PCP *and* to a green suite** (1 and 2), and
they are the two that broke a shipped feature. If a plugin stores HTML in a
post type or shows success/error messages after `admin-post.php`, write the
Docker test for those two **before** the first review upload — not after.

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

- `.github/workflows/build-spa-addons.yml` → `plugin-check` job (docs-hub
  ZIP; active). Runs on PRs touching `addons/docs-hub/**`, gates on
  `ERROR`-severity findings minus the allowlisted `OffloadedContent`, and
  documents the one non-blocking `NonPrefixedTraitFound` warning.
- `.github/workflows/release.yml` → `plugin-check` job (LEGACY `v*` tag
  path, slug `wp-mcp-ai`). Fixed mechanically (DB + activate + no
  `--require` + slurped jq) but **the active release path is
  `build-nvdigital-oos-wporg.yml`** (`nvdigital-oos-v*` tags, slug
  `nvdigital-open-operator-system-oos`, text-domain transform at packaging
  time). The legacy gate will report the TextDomainMismatch backlog below —
  that's the point of the gate; see R-T-04.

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
  next to the code instead of in a file that drifts.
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
| `PluginCheck.CodeAnalysis.Offloading.OffloadedContent` | False positive | Allowlist — flags literal `raw.githubusercontent.com` hosts in the SSRF-hardened, host-allowlisted remote fetcher (disclosed in `readme.txt == External Services ==`). On docs-hub 0.5.2/0.5.3 the rows come from `blueprints/seed-content.php` (the Playground demo seed) — the PCP staging includes `blueprints/`, the real ZIP excludes it, so those rows never ship |
| `WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedTraitFound` | Intentional (docs-hub) | Warning only — the `WP_MCP_AI_Inline_Async_Tick_Trait` stub must carry the BASE plugin's trait name so the real trait replaces it when NV oOS is active |
| `WordPress.WP.I18n.TextDomainMismatch` | Real blocker (base) | Text domain must equal the wp.org slug/dir name; the repo domain is `mcp-ai-wpoos`. Needs the slug migration track — do not allowlist |
| `no_plugin_readme` | Real or mount artifact | readme.txt must sit at the ZIP root. If it does and PCP still fires, suspect the bind-mount truncation (pitfall 5) |
| CodeAnalysis — core function newer than the declared `Requires at least` | Real | PCP flags any WP function whose `@since` is newer than the plugin's minimum (e.g. `wp_generate_uuid4()` is WP 6.7+ under `Requires at least: 6.0`). Fix: a `function_exists()`-guarded polyfill (keeps the floor) or bump `Requires at least`. Add the same check for any WP API used by new standalone plugins |
| **Typed return crossing a `WP_Error`-returning API — INVISIBLE to PCP, phpcs, and `php -l`** | Real runtime fatal (forge-bridge review, 2026-11-05) | `public static function send( string $type ): array { return wp_remote_post( … ); }` passes every static gate (syntax is valid, style is clean, PCP does no type inference) but fatals with a `TypeError` when the request fails. Only two things catch this class: a **failure-path test** (`pre_http_request` returning `WP_Error` — the forge-bridge suite's interceptor only returned success, so 30/30 tests passed with the bug shipped) or a **static analyzer** (Psalm/PHPStan with WP stubs — not currently in any gate). Pre-submission rule: every `wp_remote_*` call site gets a failure-path test, and the raw result never crosses a typed `: array` declaration (PHP 7.4 has no union types — drop the type, keep the `@return array|\WP_Error` docblock). Sweep item 8 in the related-issue checklist |
| `mismatched_plugin_name` | Warning | The readme `=== Title ===` must equal the plugin header `Plugin Name` exactly. A marketing suffix (“— Brand Tokens & Emails”) triggers it; keep the short name in both |
| `plugin_header_tested_up_to_not_allowed` | ERROR | Declare `Tested up to` **only in readme.txt**, never in the plugin header. PCP errors on the duplicate |
| `upgrade_notice_limit` | Warning | Each version's `== Upgrade Notice ==` entry must be ≤300 characters. Long migration notes belong in the Changelog |
| `DiscouragedFunctions.load_plugin_textdomainFound` | Warning | Omit `load_plugin_textdomain()` for wp.org-hosted plugins; WP auto-loads language packs. Keep it only for non-standard `Domain Path`s |
| `hidden_files` | ERROR | No dotfiles in the ZIP. `languages/.gitkeep` is the classic offender — add it to `.distignore`, `.gitattributes` (`export-ignore`) and the staging tar excludes |
| `WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound` | Warning | Hook names must derive from the plugin prefix/slug (`nvoos_nds_*`), not a short abbreviation (`nds_*`). Rename before the first wp.org release |
| `PluginCheck.CodeAnalysis.AIProvider.DirectIntegration` | Advisory | **Cleanest fix: remove the direct provider path entirely** — generate via `wp_ai_client_prompt()` (WP 7.0+) and expose a `*_generation_provider` filter for sites that need another provider. No provider SDK, no API-key option, no hardcoded host ⇒ the finding disappears (nvoos-design-system 1.0.0, 2026-11-28). Keeping direct calls as a "documented fallback" leaves advisory rows that a reviewer will ask about |

### Second plugin: nvoos-design-system — 1.0.0 pass (2026-11-28)

The addon reached 1.0.0 and cleared PCP with **0 blocking errors**. The pass confirmed the standalone-integration contract and surfaced readme/packaging checks that docs-hub never hit:

- **Readme errors:** `mismatched_plugin_name` (readme title vs header), `plugin_header_tested_up_to_not_allowed` (remove `Tested up to` from the header), `upgrade_notice_limit` (>300 chars), `DiscouragedFunctions.load_plugin_textdomainFound` (drop the manual loader).
- **Hidden file:** `languages/.gitkeep` triggered `hidden_files`. Fix in all three places: `.distignore`, `.gitattributes export-ignore`, staging tar exclude.
- **Hook prefixes:** all `nds_*` filters were renamed to `nvoos_nds_*`, clearing 10 `NonPrefixedHooknameFound` warnings. Do this before 1.0, not after listeners exist; record it in the Upgrade Notice.
- **AI provider:** the first pass kept a disclosed OpenAI/Gemini fallback and accepted 2 advisory rows. The final pass deleted it (below) — the lesson is not to ship the fallback: it adds an API-key surface and a reviewer question for no user benefit once `wp_ai_client_prompt()` exists.
- **Standalone seam:** `nvoos_nds_email_generation_provider` (callable returning HTML) is the only integration seam — no key option, no `Requires Plugins` header, no admin nag.
- **Validation (final):** 163 PHPUnit tests / 481 assertions across 16 files, PHPCS 0 errors and 12 warnings, PHP 8.1–8.4 clean, PCP 0 errors and 0 warnings, POT 390 msgids, 6 screenshots captured.
- **Gate script:** `bin/run-design-system-plugin-check.sh` — same pattern as docs-hub for a no-build PHP addon (stages `.distignore` excludes, runs PCP in a one-off `wordpress:cli-php8.2` container, gates on ERROR minus the allowlist).

#### 1.0.0 final pass — reviewer-report follow-up (2026-11-28, later the same day)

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

### Third standalone plugin: nvoos-content-graph (live + re-submission loop)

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
- **Local PCP for content-graph:** no `bin/` runner exists — build the ZIP
  with `bin/build-nvoos-content-graph.sh` (WSL-rerun path on Windows; runs
  `composer install --no-dev`), extract it with Python `zipfile` using a
  WINDOWS path (`F:/...` — msys `/f/...` resolves to `F:\f\...`), then
  reuse the docs-hub heredoc runner with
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

### forge-bridge — first pre-submission pass (PR #7388, 2026-11-02)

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

### forge-bridge — submission state (2026-11-03)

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

### forge-bridge — approved and live (2026-11-26)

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

### Fourth pass: docs-hub 0.5.2 — NV oOS Complete checkout integration (PR #6963)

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

### Fifth pass: docs-hub 0.5.3 — rebuild reliability (PRs #6967/#6968)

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

### Sixth check (2026-10-24): post-0.5.3 changes are dev-only — no bump

The only docs-hub diffs since the `docs-hub-v0.5.3` tag were
`package.json`/`package-lock.json` (vite + `@vitest/mocker` dev-tooling
overrides) and `blueprints/demo.json` (Playground demo URL) — both excluded
from the shipping ZIP. Decision pattern when only dev files changed since
the tag: `npm run build` in the addon, then `git diff assets/dist` —
byte-identical output means the next version would ship an identical ZIP,
so skip the bump and re-upload. The full gate still passes for the record
(phpcs 0 errors, 139 tests green on 6.9 + 7.1, PCP 0 blocking errors).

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

### Final artifact gate (every upload, not only at first submission)

Run these against the BUILT ZIP / its extracted tree, never the working copy:

1. **PCP at FULL severity.** `wp plugin check <slug> --format=json` without
   `--severity=5`; the severity-5 run is a narrow claim and the remaining
   warnings are reviewer-visible. Zero findings at any severity prints the
   plain `Success: Checks complete. No errors found.` line and no JSON.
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
3. **POT content and version** — msgid set diff plus `Project-Id-Version`
   equal to the header version.
4. **Version sweep on EVERY increment**, including patch versions created by a
   feature commit: header, constant, `Stable tag`, changelog, POT, and the
   `.wordpress-org/README.md` runbook examples.

### Reviewer reply email (template)

Keep it brief, factual, no filler (the review explicitly asks for this).
Reply to the thread, list each finding as resolved, state the new version,
and confirm validation. State the permalink only if changing it.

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
  inside the ZIP.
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
   without vision) before committing.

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
- **Icon/banner artwork is manual** — screenshots are scripted; icons and
  banners still need design work (documented in the `.wordpress-org/README.md`).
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
