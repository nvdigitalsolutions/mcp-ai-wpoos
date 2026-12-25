# Test-environment runbooks

Moved out of `SKILL.md` on 2026-11-08, which had reached 97 KB against Zed's
~100 KB skill-load limit. Covers the non-default test runs: which worktree
the `oos-wp` container mounts and how to retarget it, the Pro addon
dual-matrix run, and the standalone-plugin suites.

### Discovery is silently truncated on a Docker Desktop bind mount (2026-11-28)

PHPUnit finds test files by walking every `<directory>` in `phpunit.xml.dist`
with `SebastianBergmann\FileIterator`, which is built on
`RecursiveDirectoryIterator`. On a Docker Desktop bind mount of a Windows
host, that SPL iterator returns a **partial listing** of large directories.
PHPUnit then runs only the files it can see and **exits 0**.

Symptom: `--filter <SomeRootTest> tests` prints "No tests executed!" while
the same file runs normally when passed by path.

Measured on the reference stack (`oos-wp`, plugin bind-mounted at
`/var/www/html/wp-content/plugins/mcp-ai-wpoos`):

| Probe | Result |
|---|---|
| `tests/*.php` on disk | 1,208 |
| `scandir()` / `glob()` / raw `readdir()` in the container | 1,208 |
| `DirectoryIterator` / `FilesystemIterator` in the container | **653** |
| a fresh 1,300-file directory created inside the same mount | `scandir` 1,302, `DirectoryIterator` **278** |
| the same 1,300 files under `/tmp`, same container | 1,300 |
| host Windows PHP, `RecursiveDirectoryIterator` over `tests/` | 1,502 `.php` files |

Both negative results matter:

- **It is not a `phpunit.xml.dist` problem.** No `<exclude>`, `suffix` or
  `prefix` change fixes it, and the tests themselves are fine — they pass by
  path. Editing the config to "fix" discovery only hides it.
- **It is not PHPUnit-specific.** `bin/generate-tool-capability-flags.php` and
  `bin/check-class-aliases.php` also walk with `RecursiveDirectoryIterator`,
  so run them on the host when their output feeds a gate.

`tests/bootstrap.php` now guards it: it compares `count(glob('tests/*.php'))`
against the SPL iterator count, prints both numbers and the workarounds, and
exits when `WP_MCP_AI_TESTS_STRICT_DISCOVERY=1`. CI sets that variable
workflow-wide, where a native ext4 checkout means any shortfall is a real
regression.

Workarounds, best first:

1. Run the suite on the host.
2. Run from a Linux-native copy inside the container. A full `cp -a` is 27 GB
   (`addons/` + `node_modules`), so copy `vendor/`, `tests/` and the source
   trees the suite actually loads.
3. Run individual files by path — that never enumerates a directory:
   `vendor/bin/phpunit --no-coverage tests/test-foo.php`.
   **PHPUnit 11 maps an explicit path to a class name, not to a file.** It
   strips `.php` and looks for a class of *exactly* that basename,
   case-insensitively — dashes do not match underscores unless the repo patch
   `patches/phpunit11-allow-wordpress-test-naming.patch` is applied (the patch
   normalises `-`/`_` and falls back to the first concrete `TestCase` in the
   file). Check the mounted vendor volume before debugging:
   `grep -c 'WordPress-style test files' /v/phpunit/phpunit/src/Runner/TestSuiteLoader.php`
   returns `1` on patched volumes (`stark-linden-vendor`, `places-ci-vendor`
   on 2026-12-14) and `0` on older volumes (`wt177-vendor`). So with a patched
   volume `tests/test-image-mask-validator.php` (class
   `Test_Image_Mask_Validator`) and `tests/test-assistant-tool-presets.php`
   (class `WP_MCP_AI_Assistant_Tool_Presets_Test`) both run directly; with an
   unpatched volume the latter dies with
   `Class test-assistant-tool-presets cannot be found in …` before any test
   runs. Directory discovery has no such rule, which is why the file is green
   in CI and red on your command line. With an unpatched volume,
   **copy the file to `<Exact_Class_Name>.php` in the same directory**, run
   that, then delete the copy — do not rename the class, and never leave two
   copies of one class in a directory you also pass by path (PHPUnit
   redeclares it).

Never report "suite green" from a Docker run without the count:
`phpunit --list-tests | grep -c '^ - '` should match the host.

### Linux-native copy in a named volume (2026-12-14)

On the `F:` drive behind Docker's 9p mount, a bind-mounted one-off run spends
most of its wall time in `D` state on `p9_client_rpc`: bootstrap alone can take
several minutes and a 1,244-file `tests/` tree is truncated to ~689 entries.
Copying the tree once into a named Linux volume makes the suite fast and
complete:

```bash
# 1. One-time selective copy from the bind mount into a named volume.
#    Skip vendor/node_modules/tests bulk; copy only what bootstrap needs.
docker volume create nvoos-linux-src
docker run -d --name nvoos-src-copy \
  -v nvoos-linux-src:/work \
  -v F:/GITHUB/worktrees/mcp-ai-wpoos/<worktree>/mcp-ai-wpoos:/src:ro \
  -v <patched-vendor-volume>:/vendor:ro \
  alpine sh -c "mkdir -p /work/mcp-ai-wpoos && tar -C /src \
    --exclude='addons/*/tests' --exclude='*/node_modules' --exclude='*.map' \
    -cf - mcp-ai-wpoos.php mcp-ai-wpoos-base.php includes addons lib packages \
    phpunit.xml.dist tests/bootstrap.php tests/wp-tests-config.php tests/helpers \
    tests/paper-store/trait-paper-store-test-helpers.php tests/<target-files>.php \
    | tar -C /work/mcp-ai-wpoos -xf - && cp -a /vendor /work/mcp-ai-wpoos/vendor && echo COPIED"

# 2. Run from the Linux-native copy (MySQL, patched vendor already inside).
docker run --rm --network oos-wp_default \
  -e WP_CORE_DIR=/var/www/html -e WP_DB_HOST=oos-wp-db \
  -e WP_DB_NAME=wordpress_test -e WP_DB_USER=wordpress -e WP_DB_PASSWORD=wordpress \
  -v oos-wp_wp_core:/var/www/html -v nvoos-linux-src:/work \
  wordpress:6.9-php8.2-apache sh -c 'cd /work/mcp-ai-wpoos && \
    php -d memory_limit=1G vendor/bin/phpunit tests/<files>.php --no-coverage'
```

Measured 2026-12-14: the copy is ~532 MB (`addons/` + `includes/` + `lib/` +
`packages/`) and takes ~15 min over 9p once; each subsequent run is ~35–45 s
bootstrap + ~2 s tests (11 tests / 213 assertions). To pick up edits, copy just
the changed file into the volume rather than recopying, e.g.
`docker run --rm -v nvoos-linux-src:/work -v <local-file>:/src.php:ro alpine cp /src.php /work/mcp-ai-wpoos/tests/<file>.php`.

Traps:
- Include `tests/paper-store/trait-paper-store-test-helpers.php` — bootstrap
  requires it (`Failed opening required …`, exit 2) even when only running
  loader/bootstrap tests. `tests/helpers/` is required too.
- Keep `WP_DB_HOST` set to a reachable MySQL container on the same network
  (`oos-wp-db`); otherwise SQLite tries to write inside the read-only copy.
- Use a **patched** complete vendor volume (see item 3 above); vendor is copied
  from the volume, not the Windows host.

### Cross-worktree runs (when `oos-wp` mounts a different worktree)

The `oos-wp` plugin path bind-mounts **one** worktree. Check which one:

```bash
docker inspect oos-wp --format "{{json .Mounts}}"
```

If the mounted path is not the worktree you are editing, `docker exec oos-wp`
runs the wrong code. Instead run a one-off container on the same network
sharing the WP-core volume, with your worktree mounted over the plugin path:

```bash
# 1. Build a Linux vendor into a named volume (the Windows-host vendor/
#    breaks inside Linux — classmap paths with backslashes →
#    'Class "PHPUnit\\TextUI\\Application" not found').
#    REUSE an existing complete volume when present (docker volume ls):
#    mcp-ai-wpoos-vendor / mcp-ai-wpoos-alpha-vendor / alpha-working-vendor
#    ship with PHPUnit + wp-phpunit and need no build. On this box
#    (2026-10-27) only `alpha-working-vendor` exists — verify with
#    docker volume ls, never assume the name.
#
#    Session note (2026-10-17): the main checkout may have no vendor/ at all;
#    `docker exec oos-wp ... vendor/bin/phpunit` then fails with
#    "Could not open input file: vendor/bin/phpunit". Use the one-off runner
#    and mount the existing `mcp-ai-wpoos-alpha-vendor` volume over the
#    plugin's vendor/. Pass explicit test files, not a directory (see the
#    PHPUnit 11 suffix trap above).
docker volume create <worktree>-vendor
MSYS_NO_PATHCONV=1 docker run --rm \
  -v F:/GITHUB/worktrees/mcp-ai-wpoos/<worktree>/mcp-ai-wpoos:/app:ro \
  -v <worktree>-vendor:/app/vendor \
  composer:2 sh -c 'cd /app && composer install --no-interaction --prefer-dist --no-progress'

# 2. Run the tests (nested mounts: volume over the worktree's vendor/ works).
MSYS_NO_PATHCONV=1 docker run --rm \
  -e WP_CORE_DIR=/var/www/html -e WP_DB_HOST=db -e WP_DB_NAME=wordpress_test \
  -e WP_DB_USER=wordpress -e WP_DB_PASSWORD=wordpress \
  -v oos-wp_wp_core:/var/www/html \
  -v F:/GITHUB/worktrees/mcp-ai-wpoos/<worktree>/mcp-ai-wpoos:/var/www/html/wp-content/plugins/mcp-ai-wpoos \
  -v <worktree>-vendor:/var/www/html/wp-content/plugins/mcp-ai-wpoos/vendor \
  --network oos-wp_default \
  wordpress:6.9-php8.2-apache \
  sh -c 'cd /var/www/html/wp-content/plugins/mcp-ai-wpoos && php -d memory_limit=1G vendor/bin/phpunit <paths> --no-coverage'
```

**WP 7.1 cross-worktree:** the wp71 core lives in the `oos-wp` container's own
`/tmp/wp71` (NOT in the shared `oos-wp_wp_core` volume). Copy it out, mount it
at `/tmp/wp71` in the one-off run, and swap `WP_CORE_DIR=/tmp/wp71` +
`WP_DB_NAME=wordpress_test_wp71`:

```bash
docker cp oos-wp:/tmp/wp71 ./docker-tmp-wp71
# add: -v F:/GITHUB/worktrees/mcp-ai-wpoos/<worktree>/mcp-ai-wpoos/docker-tmp-wp71:/tmp/wp71
```

**When `/tmp/wp71` is gone** (container restarts wipe it — `docker cp` errors
with `Could not find the file /tmp/wp71 in container oos-wp`), rebuild a
reusable named volume instead of polluting the repo:

```bash
# wordpress:cli runs as www-data — run as root to create the volume,
# and raise PHP memory or the extractor fatals at 128M:
docker volume create mf-wp71-core
docker run --rm --user 0:0 -v mf-wp71-core:/wp wordpress:cli-php8.3 sh -c \
  'php -d memory_limit=512M /usr/local/bin/wp --allow-root --path=/wp core download --version=7.1.3 --quiet && chown -R 33:33 /wp'
# then mount it: -v mf-wp71-core:/tmp/wp71 with WP_CORE_DIR=/tmp/wp71 + WP_DB_NAME=wordpress_test_wp71
```

(`WP_CLI_PHP_ARGS` env is not honoured by the phar shim — pass
`php -d memory_limit=512M /usr/local/bin/wp` explicitly.)

Clean up afterwards: `rm -rf docker-tmp-wp71` and `docker volume rm <worktree>-vendor`
— never stage either artifact. The no-concurrent-phpunit rule applies to
one-off runners too (same shared DB).

**Pruned-vendor carry-over (hit on the 0.4.7 docs-hub pass):** some
worktrees carry a partial `vendor/` whose
`vendor/composer/autoload_classmap.php` has **zero** PHPUnit entries —
`php -r 'require "vendor/autoload.php"; var_dump(class_exists("PHPUnit\\TextUI\\Application"));'`
prints `false` on BOTH host and container, and `vendor/bin/phpunit` dies
with `Class "PHPUnit\TextUI\Application" not found`. Quick check:
`grep -c PHPUnit vendor/composer/autoload_classmap.php` (0 = pruned). The
Linux vendor volume is the fix for container runs; for host-side runs,
`composer install` on the host rebuilds a Windows vendor that then breaks
INSIDE Linux — pick one environment per session.

Also true for the MAIN checkout on this box (2026-10-22, re-verified
2026-10-27): `vendor/` exists but is pruned, so even a direct
`docker exec oos-wp … vendor/bin/phpunit` fails the same way. Use the
one-off runner with the existing **complete** `alpha-working-vendor`
volume (verified: 934 PHPUnit classmap entries + wp-phpunit present;
ran the Gmail/Calendar auto-fallback suites green on
`wordpress:6.9-php8.2-apache`) and, for the WP 7.1 matrix, the reusable
`wp71-core` named volume mounted at `/tmp/wp71` (DB
`wordpress_test_wp71`) — no `docker cp` dance needed when `/tmp/wp71` is
gone from the container.

**Verify the vendor volume BEFORE trusting the ledger (2026-11-04):**
`alpha-working-vendor` was EMPTY despite the notes above (a prune emptied
it) — the one-off run then dies with `Could not open input file:
vendor/bin/phpunit`. Probe first (`docker run --rm -v <vol>:/v
wordpress:6.9-php8.2-apache sh -c 'ls /v/bin/phpunit; grep -c PHPUnit
/v/composer/autoload_classmap.php'`) or rebuild from scratch
(`docker volume create <worktree>-vendor` + the composer:2 step above).
On 2026-11-04 `astro-105106-vendor` was the complete one (934 classmap
entries).

**Host-side recovery without the volume (2026-10-23, main checkout):**
the pruned classmap can be fixed in place — run
`composer install --no-interaction --prefer-dist` on the **host** (the
plugin dir is bind-mounted into `oos-wp`, so the container sees the same
vendor), then `bin/run-tests-docker.sh <file>` works again. Two caveats:
(1) `run-tests-docker.sh` runs its own `composer install` step on the HOST
and, when it fails, silently falls back to `composer dump-autoload` — that
fallback regenerates the classmap from the production-only `installed.json`,
which is precisely what produces the unmapped-dev-packages state, so treat
the line `WARNING: composer install failed — attempting dump-autoload
fallback` as the root cause and repair the host install before rerunning.
(2) `vendor/` is committed — after a host `composer install`, run
`git --no-optional-locks restore vendor` to drop the unrelated churn
(guzzle etc.) from the changeset.

**`docker-tmp-logs/` artifact:** running the root suite writes an untracked
`docker-tmp-logs/` directory into the repo root (random `.jpg` files +
`chunk8.txt`). Delete it before staging anything (`git status --porcelain`
will show it as `??`).

### Pro addon dual-matrix runs (nvoos-content-graph-pro)

The `PHPUnit Pro Addon` CI workflow runs the addon suite twice (monolith +
standalone) — mirror it locally with the same one-off runner:

```bash
# Standalone matrix (base plugin skipped; add the env var):
-e WP_MCP_AI_PRO_STANDALONE=1 \
# Config: the addon's own phpunit config (bootstrap loads the ecosystem
# plugins + honours the env var):
php -d memory_limit=1G vendor/bin/phpunit -c plugins/nvoos-content-graph-pro/phpunit.xml.dist <paths> --no-coverage

# Monolith matrix: same command WITHOUT the env var.
```

### Standalone plugin suites (plugins/nvoos-content-graph, -ai, -pro)

`plugins/nvoos-content-graph` ships its **own** composer.json +
phpunit.xml.dist (PHPUnit 9.6, wp-phpunit 7.0.2, PSR-4-only autoload — no
Windows classmap hazard, so a host-side `composer install` in the plugin dir
is safe and works inside the Linux container). **No monorepo CI workflow runs
its `phpunit.xml.dist`** (phpunit-ai.yml only covers the AI addon's
`phpunit-ecosystem.xml.dist`), so run it explicitly:

```bash
# Host: install the plugin's dev deps (creates
# plugins/nvoos-content-graph/vendor — gitignored):
cd plugins/nvoos-content-graph && composer install --no-interaction --prefer-dist
```

**Mount-path caution:** `git rev-parse --show-toplevel` BEFORE mounting —
the MAIN checkout is `F:/GITHUB/mcp-ai-wpoos` while
`F:/GITHUB/worktrees/mcp-ai-wpoos` is the PARENT of the git worktrees
(worktree repos live at `.../mcp-ai-wpoos/<worktree-name>/mcp-ai-wpoos`).
Mounting the parent silently runs the WRONG code — verify with
`git worktree list`. The Zed file tools may report the worktrees path as
the allowed directory even when the terminal's repo root is the main
checkout; trust `git rev-parse`, not the tool metadata.

# Write the wp-phpunit config the plugin bootstrap expects. wp-phpunit 7.x
# ships vendor/wp-phpunit/wp-phpunit/wp-tests-config.php as a "DO NOT EDIT"
# LOADER stub that requires the file named by the WP_PHPUNIT__TESTS_CONFIG
# env var (and reads WP_PHPUNIT__TABLE_PREFIX). Write the real config to a
# sibling path and point the env var at it — overwriting the loader with the
# config also works, but the loader + env-var pattern survives vendor
# refreshes. vendor/ paths are excluded from repo file tools — use the shell:
cat > vendor/wp-tests-config.php <<'EOF'
<?php
define( 'ABSPATH', '/var/www/html/' );
define( 'DB_NAME', 'wordpress_test' );
define( 'DB_USER', 'wordpress' );
define( 'DB_PASSWORD', 'wordpress' );
define( 'DB_HOST', 'db' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_PHP_BINARY', 'php' );
$table_prefix = 'wptests_';
EOF

# Ensure the DB exists (bootstrap auto-runs install.php single-site unless
# WP_TESTS_SKIP_INSTALL=1):
docker exec oos-wp-db mysql -uroot -pwordpress -e \
  "CREATE DATABASE IF NOT EXISTS wordpress_test; GRANT ALL PRIVILEGES ON wordpress_test.* TO 'wordpress'@'%'; FLUSH PRIVILEGES;"

# Run (php:8.2-cli LACKS mysqli — wp_die "missing the MySQL extension"; use
# wordpress:6.9-php8.2-apache with --entrypoint php, which ships mysqli):
MSYS_NO_PATHCONV=1 docker run --rm --entrypoint php \
  -v oos-wp_wp_core:/var/www/html \
  -v F:/GITHUB/mcp-ai-wpoos:/var/www/html/wp-content/plugins/mcp-ai-wpoos \
  --network oos-wp_default \
  -e WP_TESTS_DIR=/var/www/html/wp-content/plugins/mcp-ai-wpoos/plugins/nvoos-content-graph/vendor/wp-phpunit/wp-phpunit \
  -e WP_PHPUNIT__TESTS_CONFIG=/var/www/html/wp-content/plugins/mcp-ai-wpoos/plugins/nvoos-content-graph/vendor/wp-tests-config.php \
  -e WP_PHPUNIT__TABLE_PREFIX=wptests_ \
  wordpress:6.9-php8.2-apache \
  /var/www/html/wp-content/plugins/mcp-ai-wpoos/plugins/nvoos-content-graph/vendor/bin/phpunit \
  -c /var/www/html/wp-content/plugins/mcp-ai-wpoos/plugins/nvoos-content-graph/phpunit.xml.dist --testsuite=Unit
```

- "Full plugin run" = both suites: `--testsuite=Unit` then
  `--testsuite=Integration` (integration needs only WP + bundled JetEngine
  stubs). The no-concurrent-phpunit rule still applies (same DB).
- JS contract checks need no browser: `node scripts/verify-commerce-fallback.js`
  (purchase-modal fallback redirect contract) and
  `node scripts/verify-theme-engine.js` run on the host from the plugin dir.
- When only the client plugin is in scope this is faster than the root suite
  (which boots the full base+Pro plugin); the root suite covers
  `addons/checkout-api/tests` via the root phpunit.xml.dist.
- **`plugins/nvoos-forge-bridge` also runs natively on the Windows host** (no
  Docker; host PHP 8.3 has mysqli) — from the plugin dir:
  `WP_PHPUNIT__TESTS_CONFIG=<abs>/wp-tests-config.php vendor/bin/phpunit -c phpunit.xml.dist --no-coverage`.
  Three traps, each hit on 2026-11-08: (1) the config's `ABSPATH` must point
  at a **full** WP core (a dir containing `wp-settings.php`) —
  `%TEMP%\wordpress-tests-lib` (`includes/` + `data/` only) and a stripped
  `%TEMP%\wordpress` (`wp-admin/wp-content/wp-includes` only) both die at
  `require_once ABSPATH . 'wp-settings.php'`; find a real one by walking
  `os.tmpdir()` for `wp-settings.php`; (2) without
  `WP_PHPUNIT__TESTS_CONFIG` the loader stub defines nothing and the error is
  *"The following required constants are not defined: WP_TESTS_DOMAIN, …"*,
  not "config missing"; (3) create `wordpress_test` against the host's
  `oos-wp-db` (3306, `root`/`wordpress`) first — the bootstrap installs
  single-site itself.
- **The repo-root test config also works for every suite (no Docker, SQLite).**
  Point `WP_PHPUNIT__TESTS_CONFIG` at `tests/wp-tests-config.php` (it falls back
  to the codex SQLite core when no `WP_DB_HOST` is set):
  - root suite (DS + MS tests, root `vendor/phpunit/phpunit/phpunit`, PHPUnit 11):
    `WP_PHPUNIT__TESTS_CONFIG=tests/wp-tests-config.php php vendor/phpunit/phpunit/phpunit --filter '<Class>' --no-coverage`.
  - standalone CG/FB (plugin-local PHPUnit 9.6):
    `WP_PHPUNIT__TESTS_CONFIG=$(pwd)/../../tests/wp-tests-config.php vendor/bin/phpunit -c phpunit.xml.dist --filter '<Class>' --no-coverage`.
  The shared SQLite file occasionally throws `SQLSTATE[HY000]: database is locked`
  during bootstrap/`set_transient` — retry the run; the assertions themselves pass.
- **Commerce + MCP port parity:** `php bin/check-nvoos-plugin-parity.php`
  (npm `parity:plugins`) compares the shared skeleton (methods + constants) of
  the 7 shared checkout/MCP roles across the 4 ports and against
  `docs/project/templates/`, plus a placeholder guard and the `mcp-tools`
  `definitions`/`call` contract. Exits 1 on drift.
- **DDL escapes the per-test transaction.** For a plugin suite that creates
  its provider's tables (the redirects export), `CREATE TABLE` in `setUp()`
  implicitly commits and leaks state. Create in `setUpBeforeClass()`, `DROP`
  in `tearDownAfterClass()`, and keep all row writes (`DELETE`/`INSERT`) in
  `setUp()` so wp-phpunit's rollback still isolates tests. Delete the
  generated `wp-tests-config.php` afterwards so another suite cannot silently
  adopt `wordpress_test`.
- **`WordPress.DB.PreparedSQL.NotPrepared` fires on a `$sql` VARIABLE**
  passed to `$wpdb->prepare()` (even when it contains `%d`). Inline the query
  literal into the call and put the ignore at the end of the SQL string line:

  ```php
  $wpdb->prepare(
      'SELECT * FROM ' . $table . ' WHERE id = %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from a trusted constant.
      $id
  );
  ```

  A `phpcs:ignore` on the line ABOVE a multi-line statement does not cover
  sniffs reported on its inner lines; the end-of-string-line form does. If the
  table is interpolated (`{$wpdb->prefix}`) rather than concatenated, also
  suppress `WordPress.DB.PreparedSQL.InterpolatedNotPrepared`. If a line is
  still multi-line for other reasons, use `phpcs:disable <Sniff>` /
  `phpcs:enable <Sniff>` around it. The plugin's `composer run lint` fails on
  warnings, so exit code 1 is not "clean".
- **Self-guarding addon tests bootstrap (#7134, SA platform):**
  `addons/schedule-anything-platform/tests/bootstrap.php` guards each test
  class with `class_exists()` on the addon's plugin class and marks the suite
  skipped when the addon isn't loaded, then the three platform test files run
  inside the standard single-site root suite (wired via the root
  `phpunit.xml.dist`). Use this pattern for any addon whose tests must run
  in the root run without hard-requiring the addon.

**Shared-DB isolation (cross-worktree clobbering):** every worktree's one-off
runner hits the SAME `wordpress_test` DB by default — a concurrent worktree's
`install.php` re-runs wipe your schema mid-suite (mass "Table doesn't exist"
failures). Isolate per worktree with a dedicated DB:

```bash
# One-time: create the isolated DB (db container name from docker ps; creds
# in docker-compose.yml — oos-wp-db / wordpress:wordpress by default):
docker exec oos-wp-db mysql -uroot -pwordpress -e \
  "CREATE DATABASE IF NOT EXISTS wordpress_test_pearl; GRANT ALL PRIVILEGES ON wordpress_test_pearl.* TO 'wordpress'@'%'; FLUSH PRIVILEGES;"

# Then point BOTH the schema install and every phpunit run at it:
-e WP_DB_NAME=wordpress_test_pearl \
# Schema install (once, or after the DB gets dropped):
php vendor/wp-phpunit/wp-phpunit/includes/install.php tests/wp-tests-config.php
```

The env var overrides `DB_NAME` in `tests/wp-tests-config.php` (which reads
`getenv( 'WP_DB_NAME' )`) — never edit the tracked config file.

- Run `--filter Test_X` first, then the full suite — the full run is ~10-20
  min locally.
- Sequential monolith + standalone runs may reuse `wordpress_test`; keep the
  no-concurrent rule.
- The `<worktree>-vendor` volume is reusable across clusters: re-run the
  composer step (a no-op when current).
- Expected skips: standalone ~1 skip; monolith skips every standalone-gated
test (hundreds — not failures). A summary of "OK, but there were issues"
with only warnings/deprecations/skips is a pass.
- phpcs for the addon: `--standard=plugins/nvoos-content-graph-pro/phpcs.xml.dist`
(phpcbf exit 1 = fixed files, not an error; re-run phpcs to confirm exit 0).
- **content-graph session notes (1.0.9 → 1.0.12 passes):** the plugin's
  `vendor/` may be PRUNED of PHPUnit — sometimes partially, with
  `vendor/bin/phpunit` present while `vendor/phpunit/phpunit/phpunit` is
  gone (the run then dies with a PHP file-open warning from the bin shim,
  `Failed to open stream: .../phpunit/phpunit/phpunit`, not "Could not open
  input file") — a plain `composer install` in the plugin dir restores the
  locked set (PHPUnit 9.6.35 + wp-phpunit 7.0.2) and the recipe above then
  works as written. Point the gitignored `vendor/wp-tests-config.php` at an
  isolated DB (`wordpress_test_cg12` pattern) before the run. Current
  sizes: Unit 164 tests / 743 assertions (~7 s) and Integration 29 / 80
  (~10 s) on `wordpress:6.9-php8.2-apache`, green on WP 6.9 AND WP 7.1
  (for 7.1 mount the `wp71-core` volume at `/tmp/wp71`, set `ABSPATH` to
  `/tmp/wp71/`, and reuse the same isolated DB).
- **Do not let local test configs leak into the standalone ZIP.** The
  config file above lives in the gitignored `vendor/`, and
  `bin/build-nvoos-content-graph.sh` rsyncs `vendor/` wholesale into the
  distribution ZIP — DB credentials and all. Delete `vendor/wp-tests-config*.php`
  before building and verify the built ZIP listing has no `wp-tests-config`
  entries (hit on the 1.0.12 pass: the first build shipped the scratch
  config).

### No-dev vendor shim (PHPUnit without `composer install`)

Use when the plugin's `vendor/` is a `--no-dev` install (PHPUnit package
files present but unmapped: `Class "PHPUnit\TextUI\Application" not found`)
**and** `composer` is unavailable in the container (`which composer` → 127),
so the `composer install` + `git restore vendor/composer` route cannot run —
on this box the committed `vendor/composer` map is itself no-dev (2026-11-12),
so restoring it re-breaks PHPUnit anyway.

Write this shim to the repo root (the bind mount makes it visible in the
container), run PHPUnit through it, then **delete it — never commit it**:

```php
<?php
/**
 * Throwaway harness: rebuild PSR-4/classmap maps for dev packages that exist
 * on disk but were dropped from the no-dev composer map, then run PHPUnit.
 */

$root     = __DIR__;
$maps     = array();
$classmap = array();
$files    = array(
	$root . '/vendor/phpunit/phpunit/src/Framework/Assert/Functions.php',
);

require $root . '/vendor/autoload.php';

/**
 * Extract declared class-like names from one PHP file.
 *
 * @param string $path File path.
 * @return array<string,string> Class name => path.
 */
function tmp_scan_classmap( $path ) {
	$tokens = token_get_all( (string) file_get_contents( $path ) );
	$count  = count( $tokens );
	$ns     = '';
	$out    = array();

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];
		if ( ! is_array( $token ) ) {
			continue;
		}

		if ( T_NAMESPACE === $token[0] ) {
			$ns = '';
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$next = $tokens[ $j ];
				if ( is_array( $next ) && in_array( $next[0], array( T_STRING, T_NAME_QUALIFIED, T_NS_SEPARATOR ), true ) ) {
					$ns .= $next[1];
					continue;
				}
				if ( is_string( $next ) && ( ';' === $next || '{' === $next ) ) {
					break;
				}
			}
			continue;
		}

		if ( ! in_array( $token[0], array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) ) {
			continue;
		}

		// Skip `::class` and anonymous classes.
		$prev = $i - 1;
		while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_WHITESPACE === $tokens[ $prev ][0] ) {
			--$prev;
		}
		if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_DOUBLE_COLON === $tokens[ $prev ][0] ) {
			continue;
		}

		$j = $i + 1;
		while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			++$j;
		}
		if ( $j < $count && is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] ) {
			$out[ ( '' !== $ns ? $ns . '\\' : '' ) . $tokens[ $j ][1] ] = $path;
		}
	}

	return $out;
}

foreach ( glob( $root . '/vendor/*/*/composer.json' ) as $file ) {
	$data = json_decode( (string) file_get_contents( $file ), true );
	if ( ! is_array( $data ) || empty( $data['autoload'] ) ) {
		continue;
	}

	$base = dirname( $file );

	foreach ( (array) ( isset( $data['autoload']['psr-4'] ) ? $data['autoload']['psr-4'] : array() ) as $prefix => $paths ) {
		foreach ( (array) $paths as $p ) {
			$maps[ $prefix ][] = rtrim( $base . '/' . ltrim( (string) $p, '/' ), '/' ) . '/';
		}
	}

	if ( ! empty( $data['autoload']['classmap'] ) ) {
		foreach ( (array) $data['autoload']['classmap'] as $p ) {
			$path = $base . '/' . ltrim( (string) $p, '/' );
			if ( is_dir( $path ) ) {
				$iterator = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS )
				);
				foreach ( $iterator as $entry ) {
					if ( $entry->isFile() && 'php' === strtolower( $entry->getExtension() ) ) {
						$classmap += tmp_scan_classmap( $entry->getPathname() );
					}
				}
			} elseif ( is_file( $path ) ) {
				$classmap += tmp_scan_classmap( $path );
			}
		}
	}

	if ( ! empty( $data['autoload']['files'] ) ) {
		foreach ( (array) $data['autoload']['files'] as $p ) {
			$files[] = $base . '/' . ltrim( (string) $p, '/' );
		}
	}
}

spl_autoload_register(
	static function ( $class ) use ( $maps, $classmap ) {
		if ( isset( $classmap[ $class ] ) ) {
			require $classmap[ $class ];
			return;
		}
		foreach ( $maps as $prefix => $dirs ) {
			if ( 0 !== strpos( $class, $prefix ) ) {
				continue;
			}
			$rel = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
			foreach ( $dirs as $dir ) {
				if ( is_file( $dir . $rel ) ) {
					require $dir . $rel;
					return;
				}
			}
		}
	}
);

foreach ( $files as $file ) {
	if ( is_file( $file ) ) {
		require_once $file;
	}
}

$_SERVER['argv'] = $argv;
$argv[0]         = 'phpunit';

exit( ( new PHPUnit\TextUI\Application() )->run( $argv ) );
```

Invoke (normal PHPUnit flags pass through; config resolves from cwd):

```bash
MSYS_NO_PATHCONV=1 docker exec -e WP_CORE_DIR=/var/www/html -e WP_DB_HOST=db \
  -e WP_DB_NAME=wordpress_test -e WP_DB_USER=wordpress -e WP_DB_PASSWORD=wordpress \
  oos-wp sh -c 'cd /var/www/html/wp-content/plugins/mcp-ai-wpoos && \
  php -d memory_limit=1G tmp-dev-phpunit.php --no-coverage tests/test_foo.php 2>&1'
rm tmp-dev-phpunit.php   # host side, after the run
```

Gotchas baked into the shim (each was a real failure while building it):

- `require vendor/autoload.php` does **not** return the Composer
  `ClassLoader` in Composer 2 — find it with `spl_autoload_functions()`.
- PHPUnit 11 declares `classmap: ["src/"]`, not PSR-4, and its `src/` is
  **not** strictly PSR-4 (`PHPUnit\Event\DispatchingEmitter` lives in
  `src/Event/Emitter/DispatchingEmitter.php`) — a PSR-4-only shim fatals on
  the first such class. Each `classmap` package is token-scanned instead.
- PHPUnit 11's entry point is `( new Application() )->run( $argv )`;
  `Application::main()` was the PHPUnit 9 API.
- `sebastian/version` etc. are classmap packages too — the same scan covers
  them, plus every package's `autoload.files` (Assert functions, polyfills).
- Expected harmless noise:
  `PHP Warning: proc_open(): posix_spawn() failed` from
  `vendor/sebastian/version/src/Version.php` (git-describe version lookup).
- Still pair this with the **hyphen-filename temp-copy** rule above when
  running individual test files; the shim does not change the loader.
- **`ini_set( 'max_execution_time' )` trips WPCS** (`WordPress.PHP.IniSet`).
  To simulate a host ceiling in a test, use `@set_time_limit( 60 )` and restore
  with `@set_time_limit( 0 )` in a `finally` — WP-CLI starts unlimited, so the
  raise under test is the only observable change.
- Prefer a completed `*-vendor` volume when one exists (see cross-worktree
  runs) — this shim is the fallback, not the default.

### Running the Content Graph Pro suite locally (vendor shadow, matrices)

`plugins/nvoos-content-graph-pro/phpunit.xml.dist` is what both `PHPUnit Pro
Addon` matrix jobs run, and it can be reproduced locally — with two traps.

**Trap 1: `plugins/nvoos-content-graph/vendor` shadows the root PHPUnit.** That
vendor is a PHPUnit 9 dev install (gitignored, left by a standalone build). The
Pro bootstrap requires the ecosystem plugin entries, the CG core entry requires
its `vendor/autoload.php`, and that classmap then answers
`PHPUnit\Runner\TestSuiteLoader` with the PHPUnit 9 *interface*:

```
Cannot instantiate interface PHPUnit\Runner\TestSuiteLoader
```

Do not try to scrub the maps. The shadow surface is large — PHPUnit classmap
entries in both `autoload_classmap.php` and `autoload_static.php`, ~200
`SebastianBergmann` entries, and an `autoload_files.php` entry for PHPUnit's
`Assert/Functions.php` (which would redeclare functions). Move the directory
instead; it is reversible and the plugin entry registers its own PSR-4 fallback
(`spl_autoload_register` on `NvoosContentGraph\`, entry lines 37-48), so its
classes still load:

```sh
mv plugins/nvoos-content-graph/vendor plugins/nvoos-content-graph/vendor.off
# ... run ...
mv plugins/nvoos-content-graph/vendor.off plugins/nvoos-content-graph/vendor
```

A pre-existing `vendor.bak-phpunit-conflict/` beside it is an earlier agent's
version of the same workaround. Both names are untracked — never stage them.

**Trap 2: the matrix is an env var, not a config.** Monolith (base plugin
active, base classes served) is the default; standalone needs
`-e WP_MCP_AI_PRO_STANDALONE=1` on the `docker exec`.

**Budget the run by file, not by suite.** The local bind mount makes the full CG
suite impractical: its network-bound tests crawl (a 5-test standalone run took
10 minutes) and the full run exceeded 30 minutes with no result, while CI
finishes it in ~12 s. Run the affected test file in both matrices instead, plus
the base-side counterpart in the root suite:

```sh
# monolith; add -e WP_MCP_AI_PRO_STANDALONE=1 for standalone
docker exec -e WP_CORE_DIR=/var/www/html ... oos-wp sh -c 'cd .../mcp-ai-wpoos \
  && php -d memory_limit=1G tmp-dev-phpunit.php \
  -c plugins/nvoos-content-graph-pro/phpunit.xml.dist --no-coverage \
  plugins/nvoos-content-graph-pro/tests/<file>.php'
```

### Reading a detached run's result (9p bind mount)

On the `F:` drive behind Docker's 9p mount a run spends most of its wall time
in bootstrap (`D` state on `p9_client_rpc`), while the tests themselves take
seconds. Launch detached and poll:

```bash
docker exec -d -e WP_CORE_DIR=/var/www/html -e WP_DB_HOST=db \
  -e WP_DB_NAME=wordpress_test -e WP_DB_USER=wordpress -e WP_DB_PASSWORD=wordpress \
  oos-wp sh -c 'cd /var/www/html/wp-content/plugins/mcp-ai-wpoos && \
  php -d memory_limit=1G tmp-dev-phpunit.php --no-coverage <files…> > /tmp/run.log 2>&1'

docker exec oos-wp sh -c 'grep -oE "[0-9]+ / [0-9]+" /tmp/run.log | tail -1'   # progress
docker exec oos-wp sh -c 'ps -o stat,etime -C php'                              # D vs R
```

`STAT D` means it is waiting on the mount, not hung; `R` means tests are
executing. Budget from a measurement, not a guess: one bootstrap plus **134
tests** (`test-pro-schedule-manager.php` 93 + `test-schedule-manager-ajax.php`
41) took **~30 min wall**, of which ~15 was bootstrap. One combined invocation
is still cheaper than two separate ones - do not split "to save time".

Read the summary by pattern, never by `tail`: WordPress debug output keeps
flushing into the same log, so the summary line gets buried and interleaved.

```bash
docker exec oos-wp sh -c 'grep -E "^(OK|FAILURES|ERRORS|Tests:|Time:)" /tmp/run.log'
```

`OK, but there were issues!` is **not** a failure - it reports warnings and
PHPUnit deprecations while `Failures`/`Errors` stay at 0. Match `Tests:` and
`Assertions:` against the known baseline instead of grepping for the literal
`OK` (134 tests / 403 assertions was the clean baseline for manager + AJAX;
the same files run alone give 93/274 and 41/129, and the totals sum).

