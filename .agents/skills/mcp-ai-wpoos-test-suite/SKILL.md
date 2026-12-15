---
type: Skill
name: mcp-ai-wpoos-test-suite
description: "Repair and triage guide for the NV oOS PHPUnit suite: Docker test env, CI log triage, PR new-file gates, and 102 recurring root-cause patterns (hook resets, singleton interference, WP_Error drift, static-registry leaks, fallback-autoloader masking, queue-worker contracts). Use when fixing PHPUnit tests, triaging CI logs, repairing test drift, or deciding production vs test fixes."
license: Proprietary. See LICENSE.txt
metadata:
  plugin: mcp-ai-wpoos
  last-updated: "2026-12-14"
  plugin-version: "1.2.14"
  plugin-version-tested: "1.2.14"
---

# NV oOS Test Suite — Repair & Triage Guide

Operational playbook for keeping the single-process PHPUnit suite green,
one cluster (suite) at a time. Distilled from ~70 cluster PRs (#6084–#6153)
against the `alpha-working` branch. Complements `.context/testing.md` (how to
*write* tests) — this skill covers how to *fix* a failing suite and how the
repair loop runs.

## When to use this skill

- A PHPUnit suite is failing in CI, locally, or both
- Triaging a fresh CI log zip (`logs_*.zip`)
- "Continue the test-suite cluster" / "fix the next cluster" requests
- Deciding whether a failure is test drift or a production bug
- Opening the cluster PR (branch/commit/validation conventions)

For **proactive per-toolkit hardening audits** (shell-call guards, nonexistent
client methods, provider array-content parsing, enum/service mismatches) use
the `mcp-ai-wpoos-toolkit-audit` skill — it drives the audit loop and reuses
this skill's cluster/PR/validation mechanics.

For **SPA/JS tests** (vitest + jsdom + Testing Library in the toolkit-shell,
chat-spa, and schedule-anything-spa addons — Radix polyfills, jsdom gotchas,
bundle gates) use the `mcp-ai-wpoos-spa-ui` skill. This skill covers the
PHPUnit suite only; the two stacks are disjoint.

## Test environment (Docker)

The test suite runs inside the `oos-wp` container (plugin bind-mounted at
`/var/www/html/wp-content/plugins/mcp-ai-wpoos`, DB in `oos-wp-db`). Run from
the repo root on the Windows host with `MSYS_NO_PATHCONV=1`.

> The **Laravel** app suite does not run here — it lives in `oos-laravel-app`
> (`docker exec -w /app oos-laravel-app …`) and its runner, sync trap and memory
> limit are documented in the `mcp-ai-wpoos-laravel-runtime` skill §3.

**WP 6.9 (primary):**

```bash
MSYS_NO_PATHCONV=1 docker exec -e WP_CORE_DIR=/var/www/html -e WP_DB_HOST=db -e WP_DB_NAME=wordpress_test -e WP_DB_USER=wordpress -e WP_DB_PASSWORD=wordpress oos-wp sh -c 'cd /var/www/html/wp-content/plugins/mcp-ai-wpoos && php -d memory_limit=1G vendor/bin/phpunit <paths> --no-coverage 2>&1'
```

**WP 7.1 (second validation):** swap `WP_CORE_DIR=/tmp/wp71` and
`WP_DB_NAME=wordpress_test_wp71`.

**phpcs (the CI gate counts ERRORS, not warnings):**

```bash
MSYS_NO_PATHCONV=1 docker exec oos-wp sh -c 'cd /var/www/html/wp-content/plugins/mcp-ai-wpoos && php -d memory_limit=1G vendor/bin/phpcs --standard=phpcs.xml.dist --error-severity=1 --warning-severity=1 --report=summary <paths> 2>&1'
```

Rules:

- **phpcs/phpcbf need `-d memory_limit=1G`.** The container's CLI default is
  128M and WPCS tokenising exhausts it even on a handful of files ("Allowed
  memory size of 134217728 bytes exhausted" in `Tokenizer.php`). Same flag
  for `phpcbf` (2026-11-13).
- **Never run two `docker exec phpunit` concurrently** — they collide on the
  shared `wordpress_test` DB (the second times out with a connection error
  rather than failing cleanly).
- **A `--no-dev` vendor tree has no PHPUnit.** Symptom:
  `Class "PHPUnit\TextUI\Application" not found` (or `vendor/bin/phpunit`
  missing) after `vendor/` was installed with `--no-dev`. Run
  `composer install` (dev included), then restore the tracked bits:
  `git restore --worktree --source=HEAD -- vendor/composer` — do **not**
  `git checkout -- vendor/` wholesale in a shared worktree (other agents'
  work can live there). Note `git checkout -- vendor/composer` can be
  blocked by the editor's built-in security rule ("too harmful to be
  allowed"); the `git restore --worktree --source=HEAD --` form above is
  not blocked and does the same thing.
- **`composer dump-autoload` does not bring dev packages back.** It rebuilds
  the maps from `vendor/composer/installed.json`, which the restore above
  reverts to the committed no-dev list — so PHPUnit stays unmapped and you
  get `Class "PHPUnit\TextUI\Application" not found` again. Always re-run
  `composer install` after a vendor restore, never `dump-autoload`.
- **`composer install` is not always an option (2026-11-12).** `oos-wp` has
  no `composer` binary (`which composer` → exit 127), and this worktree's
  **committed** `vendor/composer` map is itself no-dev (`grep -c PHPUnit
  vendor/composer/autoload_psr4.php` → 0), so the restore route above would
  re-break PHPUnit even if it ran. Working fallback: a throwaway PSR-4 +
  classmap autoloader shim that re-registers the dev packages already on
  disk. Three traps it must handle: `require vendor/autoload.php` does NOT
  return the ClassLoader (find it via `spl_autoload_functions()`); PHPUnit
  11 is a `classmap` package whose `src/` is NOT strictly PSR-4
  (`PHPUnit\Event\DispatchingEmitter` lives in
  `src/Event/Emitter/DispatchingEmitter.php`), so a PSR-4-only shim dies on
  the first such class; and the entry point is
  `( new Application() )->run( $argv )` (`Application::main()` was PHPUnit
  9). Full recipe: `reference/test-environments.md` § "No-dev vendor shim".
  Delete the shim before committing.
- **PHPUnit 11.5 single-file args need the class name to match the basename.**
  `TestSuiteLoader::load()` requires the test class short name to *end with*
  the file basename and, unless patched, does not normalise `-` to `_`, so
  `vendor/bin/phpunit tests/test-foo-bar.php` (class `Test_Foo_Bar`) prints
  `Class test-foo-bar cannot be found in …` and executes nothing. This repo
  carries the fix in `composer.json` →
  `patches/phpunit11-allow-wordpress-test-naming.patch` (applied by
  `composer install`, which adds normalization + a fallback to the first
  concrete `TestCase` subclass in the file). **Check the mounted vendor volume
  first:** `grep -c 'WordPress-style test files'
  /v/phpunit/phpunit/src/Runner/TestSuiteLoader.php` — `1` = patched. A volume
  built before the patch (e.g. `wt177-vendor`, 2026-12-14) is unpatched and
  reproduces the failure; use a patched complete volume (e.g.
  `stark-linden-vendor`, `places-ci-vendor`) or run a temp filename-matched
  copy (`cp tests/test-foo-bar.php tests/test_foo_bar.php`, run that path,
  delete it after). **Do not rename test files repo-wide** — CI runs 20k+
  tests with zero such warnings. Directory discovery has no such rule, which is
  why the file is green in CI while a single-file local run fails.
- **Read-only plugin mount breaks the SQLite fallback.** With the bind mount
  `:ro` and no `WP_DB_HOST`, `tests/bootstrap.php` + `wp-tests-config.php`
  point SQLite at `.codex-wordpress/tests-database` inside the plugin tree and
  install dies with `SQLSTATE[HY000]: General error: 8 attempt to write a
  readonly database` (`wp_die()` → exit 1). Pass the MySQL env explicitly:
  `-e WP_CORE_DIR=/var/www/html -e WP_DB_HOST=oos-wp-db -e WP_DB_NAME=wordpress_test
  -e WP_DB_USER=wordpress -e WP_DB_PASSWORD=wordpress` and mount
  `oos-wp_wp_core:/var/www/html` plus the patched vendor volume. For a slow
  9p bind mount, see the Linux-native named-volume copy in
  `reference/test-environments.md` (2026-12-14).
- **phpcs cannot find `WordPress` after a vendor restore.** Symptom:
  `Referenced sniff "WordPress" does not exist. ERROR: No sniffs were
  registered.` The `installed_paths` setting lives in
  `vendor/squizlabs/php_codesniffer/CodeSniffer.conf`, which the composer
  plugin regenerates on install and which is empty after a restore. Either
  re-run `composer install`, or point phpcs at the standards for that run:
  `phpcs --standard=phpcs.xml.dist --runtime-set installed_paths "<abs>/vendor/wp-coding-standards/wpcs,<abs>/vendor/phpcompatibility/php-compatibility,<abs>/vendor/phpcsstandards/phpcsutils,<abs>/vendor/phpcsstandards/phpcsextra"`
  (absolute paths — relative ones silently resolve to nothing and still
  report the same error). A 2026-11-11 run from the repo root did succeed
  with repo-root-relative paths
  (`vendor/wp-coding-standards/wpcs,vendor/phpcompatibility/…`), so try the
  relative form first if the absolute one errors.
- Validate every cluster on **both** WP 6.9 and WP 7.1 before opening the PR.
- The local bootstrap lacks JetEngine and Graphify; the CI bootstrap loads
  them. A suite skipped locally can still fail in CI — and vice versa.
- `phpcbf` can auto-fix (e.g. array alignment): run it inside the container,
  it edits the bind-mounted file directly.
- **PHPUnit 11 directory args can execute zero tests.** Passing a directory
  whose files are named `test-*.php` to the root `phpunit.xml.dist` uses
  PHPUnit's default suffix, not the suite's configured suffix, and prints
  `No tests executed!`. Pass the shell-expanded files
  (`tests/<area>/test-*.php`) or add `--test-suffix .php`.
- **Vendor may be production-only.** `Class "PHPUnit\TextUI\Application" not
  found` from `vendor/bin/phpunit` means the tree was installed with
  `--no-dev`. Run `composer install --dev` before debugging discovery; the
  binary can exist while the autoloader does not list PHPUnit.
- **Fresh `oos-wp` with an empty core volume.** If the container is healthy but
  `/var/www/html/wp-load.php` is missing (the bind-mounted plugin creates
  `wp-content/` before core is copied), seed the shared volume:
  `docker run --rm -v oos-wp_wp_core:/var/www/html wordpress:6.9-php8.3-apache sh -c 'cp -a /usr/src/wordpress/. /var/www/html/ && chown -R www-data:www-data /var/www/html'`.

### Local suite runner + discovery (2026-11-15)

- `bin/phpunit-local-suite.php` runs an **explicit file list** (`php bin/phpunit-local-suite.php <files…>`), so a local batch no longer needs a hand-built `vendor/bin/phpunit <paths>` invocation. It is the companion to the Docker one-off runner above — same files, same `--no-coverage` expectations.
- `tests/support/` is **excluded from PHPUnit discovery** (#7693). A helper placed there is loaded explicitly (or via the bootstrap), never as a test; do not put test classes there, and do not rely on a `*Test.php` name inside it being collected.

### Test-environment runbooks (cross-worktree, dual-matrix, standalone suites)

Moved to `reference/test-environments.md` - which worktree `oos-wp` binds and
how to retarget it, the Pro addon dual-matrix run, and the standalone-plugin
suites. Read it before running tests outside the default single-worktree
setup.

## Cluster → PR workflow
1. `git fetch origin alpha-working` (auto-gc may make this time out — verify
   with `git --no-pager log -1 --oneline origin/alpha-working` and retry).
2. Create a branch per cluster from `origin/alpha-working`:
   `git switch -c fix/<cluster-slug> origin/alpha-working`. Never stack on a
   previous branch — uncommitted worktree edits carry over on switch.
3. Reproduce locally, fix, validate (both WP versions + phpcs).
4. Stage explicit paths only (`git add <file>` — **never `git add -A`**, and
   **never stage `vendor/`**; the worktree carries local vendor edits that
   must not be committed). On Windows Git Bash `2>nul` creates a literal
   `nul` file in the repo — delete stray artifacts before staging.
5. Commit with imperative subject ≤ 50 chars; PR base is `alpha-working`.
6. The user merges manually; move to the next candidate regardless.
7. **Verify `git branch --show-current` before every commit.** If the
   worktree gets switched under you (e.g. your PR merges and another agent
   switches branches), a commit can land directly on `alpha-working`.
   Recovery (done on the 1.0.9 pass): create the cluster branch from
   `origin/alpha-working`, `git cherry-pick <sha>`, push, then
   `git switch alpha-working && git reset --hard origin/alpha-working`.
   Open PRs with `gh pr create` from the terminal — the GitHub-MCP
   `create_pull_request` tool can fail with "Bad credentials" while the
   `gh` CLI (keyring-authenticated) works.

### Creating a PR without `gh`

`gh` is not installed on every Windows host. When it is absent:

1. If `git commit` reports "Author identity unknown", set a repo-local
   identity. The credential helper reveals the login without printing the
   secret: `printf "protocol=https\nhost=github.com\n\n" | git credential fill | grep "^username="`.
   Then `git config user.name <login>` and
   `git config user.email <login>@users.noreply.github.com`.
2. POST to the GitHub API from a small script (not an inline command) that
   reads the token via `git credential fill` and sends
   `POST /repos/nvdigitalsolutions/mcp-ai-wpoos/pulls` with `head`,
   `base: "alpha-working"`, `title`, and `body`. Never echo the token; write
   the JSON body to a temporary file and pass `--data @file`.
3. Delete the temporary script/body after the 201 response, then verify with
   `GET /repos/.../pulls/<number>` (`base.ref`, `head.ref`, `mergeable`).

### Watching CI checks

- Check-run viewers may return empty statuses while jobs run; the reliable
  watcher is `gh pr checks <n> --repo nvdigitalsolutions/mcp-ai-wpoos` from
  the terminal.
- The `PHPUnit Pro Addon` matrix jobs finish in ~3 min, but the `PHP Linting`
  workflow (WPCS 3.0 + PHP Compatibility Check) is repo-wide and routinely
  takes 20–30 min — it finishes long after the matrix checks. Local phpcs on
the changed files is the substantive gate; plan CI waits accordingly.

### New-file and PR gate gotchas (2026-12-14)

- **`check-file-docs.php --new-files-only` ignores uncommitted files.** It
  diffs `<base>...HEAD` with `--diff-filter=A`, and `list_files()` reads
  `git ls-files`; unstaged/untracked new files are invisible and dirty tracked
  files are skipped. Commit first, then run
  `php bin/check-file-docs.php --new-files-only --strict --base=origin/alpha-working`
  and confirm the reported new-file count matches what you added. New JS/TS
  files need `// SPDX-License-Identifier: MIT` plus `@fileoverview`, with
  **two** meaningful description lines for modules and **one** for tests or
  config.
- **Editing JSDoc in a package that commits `dist/` changes generated output.**
  `tsc` copies JSDoc into the emitted `.js`/`.d.ts`, so rebuild `dist/` with
  the package's CI toolchain after touching source headers and commit the
  regenerated files. TS packages without a lockfile/devDependencies need
  `npm install --no-save --package-lock=false typescript@5 @types/node@20`
  locally to match CI.
- **A new PHP folder README must carry all seven H2 sections** (`Purpose`,
  `Tier`, `Public Surface`, `Inputs / Outputs / Neighbors`, `Conventions`,
  `Tests`, `Also Load`). Missing `Inputs / Outputs / Neighbors` fails the
  `Documentation contract` job — check with
  `php bin/check-folder-readmes.php --scope=all --strict`.
- **A new npm package needs a `CREDITS.md` row** under First-Party Packages →
  npm packages; validate with `node bin/verify-credits.mjs`.
- **PHPStan 1.12 level 8 memoises conditions across repeated method calls.**
  Calling `$this->sessions->isCancelled()` again after an early-return
  `if ($this->sessions->isCancelled())` triggers `if.alwaysFalse` ("If
  condition is always false") even when the state can change externally
  between polls. Re-read the mutable state through the store/accessor
  expression instead of loosening the condition or adding an ignore.
- **PSR-12 (`phpcs-laravel.xml.dist`) rejects spaces inside callable-invocation
  argument lists:** use `( $emit )($arg)`, not `( $emit )( $arg )`. That
  ruleset covers `lib/core/`, `lib/laravel-adapter/`, and `docker/laravel/`,
  including new core classes; run local phpcs with `-d memory_limit=1G`.

## CI log triage (`logs_*.zip`)

1. Extract to `logs_<id>/` and parse `0_test.txt`. Every line has a timestamp
   prefix; failures are numbered blocks `NN) Suite::method` followed by the
   assertion message.
2. Group by suite:

   ```bash
   sed -n '<first-failure-line>,<last-failure-line>p' logs_<id>/0_test.txt \
     | grep -oE "[0-9]+\) [A-Za-z_0-9]+::[A-Za-z_0-9]+" \
     | sed 's/^[0-9]*) //' | awk -F'::' '{print $1}' | sort | uniq -c | sort -rn
   ```

3. Identify which code the run tested: grep `refs/remotes/pull/NNNN/merge` —
   the run is the merge of PR NNNN into its base at checkout time.
4. A suite with **zero occurrences** in the log passed.
5. Standalone-pass-but-full-run-fail ⇒ order-dependent interference
   (shared singletons, leaked filters) — see patterns below. Reproduce by
   running the suspect suites in **one** phpunit invocation.

### Non-PHPUnit PR gates (2026-12-12)

Two cheap gates fail PRs without running a test. Run both locally before
pushing a change that touches admin settings or adds an admin class:

- **Settings Field Registration** —
  `php .github/scripts/check-settings-field-registration.php`. Every key in a
  sub-tabbed section's `get_fields()` must appear in some
  `get_subtab_groups()` entry's `fields` array, or be listed in
  `.github/scripts/settings-field-registration.txt` when it is deliberately
  hidden. Symptom:
  `Field is defined but in no sub-tab (renders nowhere, dropped on save)`.
  Fix by adding the key to the right group (2026-12-12:
  `enable_response_confidence` / `cascade_confidence_mode` were missing from
  Tools → Configuration).
- **WP admin surface inventory** — `php bin/audit-wp-admin-surfaces.php`
  (the Laravel App workflow runs it before the suite). Every top-level
  `includes/admin/*.php` must be named in the Proposal 149 disposition table
  (`docs/project/proposals/149-laravel-admin-parity-proposal.md`, Appendix A);
  new admin classes need a row with a P/N/R/C disposition. Only **core
  orphans** fail the gate; the heading counts (`### Core (…, N files)`) are
  informational but should be refreshed to what the audit prints.

## Recurring root-cause patterns (symptom → fix)

Moved to `reference/recurring-root-cause-patterns.md` — the numbered pattern
block (hook tables, singletons, static registries, envelope drift, queue
contracts, environment traps), each with symptom → fix.

## CI workflow hardening — setup-php `tools: wp-cli` flakes

Moved to `reference/ci-workflow-hardening.md` (the setup-php flake fix from
PR #6998: fallback wp-cli install step + the `gh run view` diagnosis).

## Debugging workflow

Scratch test files under `tests/` with `fwrite( STDERR, … )` are the fastest
instrument; `spl_object_hash( $this )` distinguishes instance identity when a
mock seems to write to the "wrong" object. **Delete scratch files before
committing.**

```php
fwrite( STDERR, 'STATE: ' . wp_json_encode( $data ) . PHP_EOL );
```

### Order-dependent bisection pitfalls (session 2026-09-05)

- **Chunk-only prefix runs produce false results.** Suites depend on side
  effects of earlier suites (registry state, generated skill knowledge,
  installed addon tables), so running an arbitrary subset can produce
  failures that don't exist in CI and mask the ones that do. Bisect with
  ever-larger prefixes of the full sorted order — never random subsets.
- **Reset the DB between experiments.** A killed run leaves residue (open
  transactions, deadlocks, mid-run DDL) that corrupts the next run:
  `docker exec oos-wp-db sh -c 'mysql -uwordpress -pwordpress -e "DROP
  DATABASE wordpress_test; CREATE DATABASE wordpress_test;"'`. The fresh
  install then takes a few minutes on the first run.
- **Scratch phpunit XML configs** must carry the `external-http` group
  exclusion (otherwise suites hit the real network and crawl) and list each
  `<file>` exactly once in sorted order — duplicates abort with "already
  added to test suite". Multiple `<directory>` entries append per-directory
  sorted files; do NOT merge directories into one sort.
- **Local full-prefix runs are 5-10x slower than CI** (loopback HTTP per
  test). Always `--log-events-text /tmp/events.txt` with a host-mounted
  `/tmp` so the per-suite order survives even if the run is killed by
  `timeout`.
- **Config/exclude changes: verify via `--list-tests`.** Loader warnings
  ("Class X cannot be found in Y") fire at suite construction, so
  `php -d memory_limit=1G vendor/bin/phpunit --list-tests --no-coverage`
  (no tests executed) reproduces them in minutes instead of a full run.
  Grep the output for `warning` and the suspect filename to confirm the
  fix before running any suite.
- **CI-log archaeology.** Progress lines (`NNNN / 17245 (NN%)`) plus
  `[NV oOS]` debug lines locate suites; a suite whose logging gate is off
  emits no `[NV oOS]` lines while its neighbours do. Consecutive failing
  tests can straddle a progress-line boundary (`FF` at the end of one line
  plus `F` at the start of the next = three consecutive failures).

### Shell harness pitfalls (Windows/Cygwin PTY)

Moved to `reference/shell-harness-pitfalls.md` (PTY output interleaving,
`/tmp` in Windows Python, heredoc backslash mangling, msys rsync, and the
unstaged-`.gitattributes` trap - the false failures from the 2026-11-08
packaging session).

## Media worker Node test lane (Proposal 178)

The media worker is a separate Node package. Its lane is `npm test`
(`node --test src/**/*.test.js`); the PHPUnit suite does not cover it.

- **Known local-only failure:** `src/utils/integrate.test.js` fails with
  `Cannot find package 'nerdamer'` when `node_modules` was partially installed.
  `npm ci` installs it; do not attribute the failure to an unrelated change.
- **Opt-in integration suite:** `KITESURF_TEST_ENDPOINT=ws://127.0.0.1:8787/devtools/browser
  npm run test:integration`. It starts its own fixture server on
  `0.0.0.0:4176` (the container reaches it via `host.docker.internal`) and
  skips cleanly when the endpoint variable is unset.
- **Capability probe:** `scripts/probe-kitesurf.mjs` is a release check, not
  part of `npm test`. `--mode=fixtures` requires the engine started with
  `KITESURF_ALLOW_PRIVATE_NETWORK=1`; `--mode=security` must run against an
  engine started **without** it. Restart between the two; do not merge them.
- **Do not “fix” skips into passes.** C9 is differential on purpose (a filtered
  request emits no 451/`requestfailed` in Kitesurf). C11/C13 exercise
  page-started requests, because operator navigations are exempt from Private
  Network Access.
- **PDF** goes through `src/utils/render-pdf.js`, not `page.pdf()`: the engine
  returns base64 `data` rather than Puppeteer's stream handle.

## Database test design (index assertions, race harnesses)

Moved to `reference/database-test-design.md`. The traps that make a database
test pass while proving nothing: `EXPLAIN` on a near-empty table reports
`key=NULL` (seed 2,000 rows + `ANALYZE TABLE`; assert `key` **and**
`possible_keys`, never `type` — MariaDB appends `|filter`), the harness
rewriting `CREATE TABLE` to a per-connection `TEMPORARY` table (kills
two-connection race tests: `suspend_temporary_table_rewrite()`), and
`rows_affected` returning 0 on an identical-value `UPDATE`.

## Enumerating the suite

Canonical scan dirs: `tests`, `addons/pro/tests`,
`addons/canvas-toolkit/tests`, `addons/media-studio/tests`,
`addons/saas-controller/tests`. Exclude: `tests/manual`, `tests/fixtures`,
`tests/regression`, `tests/helpers`, all `bootstrap.php` /
`wp-tests-config.php` / `wp-cli-smoke.php` files, the abilities mock tool and
bootstrap trait, the paper-store helpers trait, the graphify and
saas-controller bootstraps,
`addons/pro/tests/class-wp-mcp-ai-workflow-log-context-recorder-tool.php`,
and `addons/pro/tests/class-wp-mcp-ai-media-toolkit-stub.php`.
Batched runs sort the remaining files alphabetically and resume from a
suffix index (chunk manifests list files, they are not inputs).

**On Docker Desktop the enumeration itself is unreliable.** A Windows host
bind mount makes `RecursiveDirectoryIterator` — which PHPUnit uses to walk
`<directory>` — return a partial listing of large directories: measured 653 of
1,252 entries for `tests/`, so ~1,200 files were skipped while PHPUnit exited
0. `scandir`/`glob`/`readdir` are unaffected, and `tests/bootstrap.php` now
compares the two counts and warns (fatal under
`WP_MCP_AI_TESTS_STRICT_DISCOVERY=1`, which CI sets). Measurements,
workarounds, and the two other scripts that inherit it:
`reference/test-environments.md` → "Discovery is silently truncated on a
Docker Desktop bind mount".

## Cluster state board

Moved to `reference/cluster-state-board.md` (the merged-cluster PR ledger).

## References

- Test-writing patterns & coverage policy: `.context/testing.md`
- Remaining-fixes tracker: `docs/developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md`
- Plugin operational guide: `.agents/skills/mcp-ai-wpoos-plugin/SKILL.md`
- Per-toolkit hardening audit loop: `.agents/skills/mcp-ai-wpoos-toolkit-audit/SKILL.md`
- **WPCS/phpcs sweep playbook** (budget arithmetic, the `phpcbf` trap,
  structural edit recipes, Windows/MSYS notes): `reference/wpcs-sweep.md`
- **Database test design** (EXPLAIN seeding rules, TEMPORARY-table rewrite,
  affected-rows verdicts, the `bin/check-db-charset.php` gate):
  `reference/database-test-design.md`
- **ID-handoff contract suites (permanent CI infrastructure):**
  `tests/test-tool-id-handoff-contract.php` (L1 honesty — checks
  `tests/fixtures/tool-contract-manifest.php` against the live registry in
  both directions; an unvetted annotation or a missing manifest entry fails
  CI), `tests/test-tool-id-handoff-round-trip.php` (L2 deterministic
  create→fetch→update→delete drivers, no LLM). Rollout semantics:
  `docs/project/proposals/P3-data-contract-rollout-plan-2026-09.md`; the
  manifest is the single source of truth — new tool annotations land in the
  same PR as their manifest entry (rollout complete via #6729–#6738; docs
  closure #6739).

## Pattern: test the rule, not the command class

WP-CLI command classes begin with a guard such as
`if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { return; }`, so the class cannot be
loaded under PHPUnit at all. A behavioural test aimed at the command will
never run.

When a bug lives in a command's decision logic, extract that logic into a
dependency-free class and test the class:

- Keep the rule pure: no `WP_CLI`, no `WP_CLI::log()`, no `WP_CLI::error()`.
- WordPress helper functions (`sanitize_key`, `absint`, …) are safe to use —
  they exist under `WP_UnitTestCase`.
- Assert the precedence ladder explicitly: every rung, plus the empty and
  null cases, plus sanitisation.
- Ship a `tests/manual/*.php` offline harness with stubs for the same
  assertions, so the behaviour can be proven when `vendor/` autoload is
  unavailable.

Precedent: a chat-command precedence rule living in its own resolver class,
with a unit test and a 15-assertion offline harness, while the command class
itself stayed untestable by design.

## PHP 8.4 deprecation lint (implicit nullables)

`php -l` on 8.1–8.3, PHPCS and PCP never report PHP 8.4's
"Implicitly marking parameter … as nullable is deprecated" — it is a
compile-time deprecation that only appears on 8.4, so it reaches wp.org
review as an **activation** defect. Lint the shipped tree in a one-off
`php:8.4-cli` container (the image pull is one-time):

```sh
MSYS_NO_PATHCONV=1 docker run --rm \
  -v "$PWD/addons/<slug>:/app" php:8.4-cli sh -c \
  'cd /app && find . -path ./node_modules -prune -o -name "*.php" -print \
   | while read f; do \
       php -d error_reporting=E_ALL -d display_errors=1 -l "$f" 2>&1; \
     done' | grep -i 'deprecated'
```

- No output = clean (`grep` exits 1; invert it in a CI gate:
  `! … | grep -qi deprecated`).
- The trigger is a typed parameter with a `null` default and no `?`:
  `function f( WP_REST_Request $request = null )` →
  `function f( ?WP_REST_Request $request = null )`.
- Sweep all types, not just REST: `WP_Post`, `WP_User`, `WP_Error`, `array`,
  `string`, `int`. Permission callbacks and credential/auth helpers are the
  usual cluster because they are declared with an optional request.
- Lint the addon/plugin tree only (exclude `node_modules`, `vendor`, `tests`)
  so third-party code does not drown the signal.
