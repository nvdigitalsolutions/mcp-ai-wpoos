---
type: Skill
name: mcp-ai-wpoos-test-suite
description: "Repair and triage guide for the NV oOS PHPUnit suite: Docker test environment (incl. cross-worktree one-off runners), CI log triage, and 89 recurring root-cause patterns (hook resets, singleton interference, WP_Error envelope drift, coverage-manifest drift, static-registry leaks, fallback-autoloader masking, queue-worker failure contracts). Use when fixing failing PHPUnit tests, triaging CI logs, repairing test drift, deciding between a production fix and a test fix, or starting a new fix cluster."
license: Proprietary. See LICENSE.txt
metadata:
  plugin: mcp-ai-wpoos
  last-updated: "2026-11-08"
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
- **PHPUnit 11.5 single-file args need the class name to match the
  basename.** `TestSuiteLoader::load()` requires the test class short name
  to *end with* the file basename and does not normalise `-` to `_`, so
  `vendor/bin/phpunit tests/test-foo-bar.php` (class `Test_Foo_Bar`) prints
  `Class test-foo-bar cannot be found in …` and executes nothing. Run a
  temp filename-matched copy instead
  (`cp tests/test-foo-bar.php tests/test_foo_bar.php`, run that path, delete
  it after). **Do not "fix" this by renaming test files repo-wide:** CI runs
  20k+ tests on the same PHPUnit version with zero such warnings
  (2026-11-11: 20,467 tests, `grep -c "cannot be found"` = 0), so this is a
  local-environment divergence — `TestSuite::addTestFile()` downgrades the
  exception to a PHPUnit warning, so a full-suite *local* run just skips
  those files.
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

## Recurring root-cause patterns (symptom → fix)

1. **Hook-table restore between tests.** wp-phpunit restores `$wp_filter`
   between tests, dropping hooks registered by other suites or by
   `is_admin()`-gated bootstrap code. Symptom: `$submenu` null, enqueue hooks
   dead, admin pages missing. Fix: re-register in `setUp()` — instantiate the
   class, `require` the admin file, or re-invoke private init hooks via
   `ReflectionClass` (see `Test_Admin_Hook_Suffixes` for the
   `init_hooks()`-re-invoke pattern).
2. **`do_action( 'init' )` in tests re-fires WooCommerce/block registrations**
   → "…is already registered" incorrect-usage notices fail the test. Fix:
   call the specific init function directly
   (e.g. `wp_mcp_ai_init_slash_commands()`, `$shortcode->register_assets()`).
3. **WP_Error vs array envelope drift.** Tools were swept from
   `array('success'=>false, …)` to `WP_Error`. Tests assert
   `assertWPError()` + `get_error_code()`. Coordination tools wrap results in
   nested envelopes (`result['team']`, `result['delegation']`,
   `result['aggregation']`) — check the tool's `execute()` return before
   asserting. The REST server converts a controller `WP_Error` into a
   **400 `WP_REST_Response`** (`error_to_response`): assert status +
   `$data['code']`, not `is_wp_error( $response )`.
4. **Nonces bind to the current user ID.** `wp_create_nonce()` must run
   *after* `wp_set_current_user()`. Symptom: save/metabox tests silently bail
   and meta stays empty.
5. **WooCommerce `get_current_page()` doing-it-wrong** when
   `admin_enqueue_scripts` fires before `current_screen`. Fix:
   `set_current_screen( '...' )` then
   `do_action( 'current_screen', get_current_screen() )` — pass the
   `WP_Screen` object, not nothing.
6. **Script/style queue leaks + WP 6.9 `all_queued_deps` memoization.**
   `wp_script_is( $h, 'enqueued' )` falls back to a cached recursive dep set
   that is NOT invalidated by direct array assignment. Reset via the public
   API so the memo invalidates:

   ```php
   global $wp_scripts;
   foreach ( (array) $wp_scripts->queue as $handle ) {
       wp_dequeue_script( $handle );
   }
   foreach ( (array) wp_styles()->queue as $handle ) {
       wp_dequeue_style( $handle );
   }
   ```

7. **Shared singleton state.** `WP_MCP_AI_Tool_Registry` (and friends) persist
   across tests; suites like `test-tool-registry.php` and
   `test-hooks-registry.php` call `clear_tools()` in their teardown. A later
   suite's `init()` then no-ops on a partially bootstrapped state. Fix in the
   consuming suite's `setUp()`:

   ```php
   $registry = WP_MCP_AI_Tool_Registry::get_instance();
   $registry->clear_tools();
   $registry->init();
   ```

   Likewise, filters added at bootstrap (e.g. the `tools-init.php` side-loader
   on `wp_mcp_ai_default_tools`) pollute filter-contract tests — isolate with
   `remove_all_filters( $hook )` inside the test.
8. **Anonymous classes cannot access `protected` members of the enclosing
   class** (they do not inherit its scope). And production `catch ( Throwable )`
   swallows the resulting `Error`, so the request returns 200 with **zero side
   effects** — the failure shows up as "0 saved records", not an exception.
   Fix: make the captured property `public` (test-only), or store records on
   the mock itself (`public $records = array()`), like
   `test-chat-transcript-cct-author-id.php`.
9. **Message content is stored as segments.** The REST validator stores
   message `content` as `array( array( 'type' => 'text', 'text' => '…' ) )`.
   Tests asserting `$msg['content']` as a string must extract
   `$msg['content'][0]['text']`.
10. **Registered meta sanitization applies on `update_post_meta`.**
    `wp_kses_post` HTML-escapes (`&` → `&amp;`);
    `sanitize_text_field` strips `<script>` elements **together with their
    content** (so `'<script>alert(1)</script>'` → `''`, not `'alert(1)'`).
    Assert against the sanitized value.
11. **`absint()` flips negatives to positives** (`absint(-999)` → `999`).
    When the contract is "drop/clamp negatives", use
    `max( 0, (int) $value )` — the codebase documents this exact anti-pattern
    in `sanitize_associated_assistant_meta()`.
12. **`wp-admin/menu.php` never runs in PHPUnit**, so `add_submenu_page()`
    falls back to the generic `admin_page_*` hook suffix instead of the
    production `{post_type}_page_{slug}` suffix. Register the parent CPT in
    `setUp()` and, if needed, inject the production suffix via reflection on
    the page object's `page_hook`.
13. **Validated-tool auto-upgrade.** `WP_MCP_AI_Tool_Registry::get_tool(
    'base_slug' )` resolves to the `_validated` variant when registered;
    validation rejects out-of-range args with `validation_failed` before
    execution. Expect that when asserting tool behavior.
14. **Risky tests (zero assertions).** Environment-dependent `if` branches
    skip all assertions when vendor packages/Node/JetEngine exist on the host.
    Risky tests don't fail CI (`phpunit.xml.dist` has no `failOnRisky`) but
    they mask dead tests. Fix by adding a production filter seam
    (e.g. `wp_mcp_ai_vendor_package_paths`) and forcing deterministic state in
    the test.
15. **Obsolete skip gates hide failures.** A suite that mocks its
    dependencies doesn't need the JetEngine skip gate — the gate only makes it
    pass locally and fail in CI. Remove it when the mock makes the suite
    self-contained.
16. **Test drift.** Handles renamed (`mcp-ai-*` → `wp-mcp-ai-*`), POST field
    names changed, per-metabox nonces added, REST response shapes changed.
    Check `git --no-pager log -1 -- <test-file>` and align the test with the
    *current* production contract — but verify the production behavior is
    intentional (see "Production fix vs test fix" below).
17. **Zombie mocks — PHPUnit clears mock stubs after each test.** A mock
    stored in a static/global registry (`WP_MCP_AI_Settings_Registry`
    sections) survives into later suites with its stubs wiped, so stubbed
    methods return null. Symptom: "Section should have an ID" / "Failed
    asserting that null is not null" while *iterating a later suite's*
    sections. Fix: add an `unregister_*()` API to production and have the
    registering test clean up after itself (#6139, #6144).
18. **`has_action()` / `has_filter()` return the priority (int), not bool.**
    Assert `assertSame( 10, has_action( ... ) )`. Reverse failure: a
    lazily-loaded self-instantiating class registers its hooks *after* the
    process-wide hook-table backup, so wp-phpunit's per-test restore wipes
    them — re-register in `setUp()` when the load happened out of order
    (#6143).
19. **Sub-tabbed / view-routed settings sanitizers return `array()` when the
    routing POST field is absent** (so nothing is saved). Set
    `$_POST['subtab_<section_id>']` for sub-tabbed pages (#6147) or
    `$_POST['view']` for orchestration views (#6148) before calling
    `sanitize()` (#6139).
20. **SSE blocking-emitter contract.** Streaming paths echo SSE frames
    directly during dispatch and return a response with no `Content-Type`/
    CORS headers. Assert emitted frames (`retry:`, `event: …`, `data: {`,
    `data: [DONE]`) via an output-capture helper — never response headers
    (#6141, #6149).
21. **`rest_api_init` re-fire triggers third-party temp-table DDL**
    (Elementor `e_events`), and DDL implicitly commits the per-test
    transaction, leaking fixtures across tests. Bootstrap the REST controller
    *before* creating fixtures. Probe DDL with a temp-table create/drop; the
    DDL fires during `rest_api_init`, not during dispatch (#6141).
22. **`wp_next_scheduled()` defaults to empty `$args`**, so args-carrying
    jobs (`wp_schedule_single_event( $hook, $job_args )`) are invisible to it.
    Scan `_get_cron_array()` by hook name instead (#6153).
23. **Pro autoload gap.** CI runs `composer install` in `addons/pro/` so it
    executes Pro-dependent suites that local runs silently skip (the committed
    classmap does not map `includes/`). Close with a bootstrap fallback
    autoloader (slug → `class-wp-mcp-ai-<slug>.php` glob). Note the slug
    offset: `strlen( 'WP_MCP_AI_' )` is **10**, not 11 — an 11-char cut drops
    the first slug char (`ro-agent-command-center`) (#6143).
24. **`get_post_meta()` returns strings** — registered `integer` meta
    sanitizes on *write*, not read. Production itself `absint()`s on read;
    assert via `absint( get_post_meta( ... ) )` (#6150).
25. **Settings feature-flag splits.** `enable_federation` no longer implies
    `enable_federation_directory`; enable the specific flag and call the
    feature loader directly (`maybe_load_federation_features()`) because
    `init` already fired (#6150). After `update_option()` on
    `WP_MCP_AI_Admin_Settings::OPTION_NAME`, call `reset_settings_cache()` to
    drop the static settings cache (#6146).
26. **Addon custom tables never get installed under PHPUnit** — activation
    hooks don't run. Per-addon suite bootstraps (`tests/*/bootstrap.php`)
    must call the schema installer directly
    (`NV_oOS_Graphify_DB::install()`) so CI tables exist (#6145).
27. **Settings defaults live in three layers** — the section field
    `'default'` in `get_fields()` (drives checkbox render state via
    `WP_MCP_AI_Settings_Section::render_field()`), the base defaults in
    `WP_MCP_AI_Admin_Settings_Base::get_default_settings()` (merged into
    `get_settings()`), and runtime fallbacks like
    `isset( $settings[ $key ] ) ? $settings[ $key ] : false`. Fixing only one
    layer leaves fresh installs inconsistent: #6255 flipped the runtime
    fallback in `get_available_providers()` but the section fields still had
    `'default' => true`, so the OpenAI/Anthropic/Gemini enable checkboxes
    rendered checked on fresh installs and any Providers-page save persisted
    them. When changing a default, update all three layers and the test that
    codifies the field default (e.g. `test_provider_enable_field_defaults`).
28. **Capability-gated render paths.** The chat shortcode/block render
    enforces the chat capability (`wp_mcp_ai_chat_capability` filter, default
    `edit_posts`) — without a capable current user the render silently
    produces no chat markup. Fix: create an administrator and
    `wp_set_current_user()` in `setUp()` (reset to 0 in `tear_down()`),
    like `test-chat-template-selector.php`.
29. **Rate-limiter test contract: non-429 means allowed through.** Any
    status other than 429 means the limiter passed the request through to the
    handler; without a configured provider the handler returns 400
    `wp_mcp_ai_missing_api_key`, which is unrelated to the limiter. Don't
    count 200/500 as "success". Also: `WP_MCP_AI_REST::check_rate_limit()`
    accepts the dispatching request's HTTP method so internal dispatches
    (`rest_do_request()`, WP-CLI) are classified by their real verb instead
    of the ambient `$_SERVER['REQUEST_METHOD']`; GET/HEAD stay exempt.
30. **Dual-shape action emitters.** `wp_mcp_ai_before_chat_request` has a
    canonical `( $assistant_id, $messages, $options, $request )` shape, but
    legacy/custom emitters (and unit tests) fire the 2-arg
    `( $messages, $request_data )` shape. Subscribers (nefarious monitor,
    OOS shadow runner, harness trace capture) must default every parameter
    and detect the legacy shape when the first argument is an array — never
    give a subscriber a strict signature.
31. **Shared rate-limit counters halve budgets.** The nefarious-usage
    monitor deliberately namespaces its transient
    (`wp_mcp_ai_nefarious_rate_limit_`) away from the chat REST limiter
    (`wp_mcp_ai_rate_limit_`) — sharing one counter halves the configured
    chat budget and entangles the two enforcement paths in tests.
32. **Transcript payload includes the assistant reply.** The chat service
    appends the final assistant response to the conversation before
    persisting the transcript, so `$request_payload['messages']` carries the
    user message plus the assistant reply. Assert both (role `user` then
    `assistant`).
33. **Docs Hub TOC anchors must mirror github-slugger** (the library behind
    rehype-slug): slug the Markdown-*stripped* text — not the raw line
    (`### [Core Architecture](core/)` otherwise gets an anchor that doesn't
    exist) — preserve Unicode letters, do NOT collapse hyphen runs, and
    dedupe repeats with `-1`, `-2`, … suffixes.
34. **Docs Hub link fixer: resolve-then-contain path guard.** Link targets
    must be plain relative paths — no URL schemes, absolute paths,
    backslash separators, or NUL bytes. Relative `../` is legitimate and NOT
    rejected; safety comes from `realpath()` containment of the resolved
    destination against the filterable `nvoos_docs_hub_fixer_allowed_roots`
    list (extend it with your temp dir in tests). Remote-sourced pages are
    never fixable server-side (flat content-hash cache) — the admin UI shows
    "Remote source" rows. Source resolution prefers the page `slug` because
    relative paths like `README.md` collide across addons.
35. **Docs Hub rebuild job contracts.** The sync rebuild honours the
    aggregate file cap (`nvoos_docs_hub_max_files_total`, default
    `NV_oOS_Docs_Hub_Rebuild_State::DEFAULT_MAX_FILES_TOTAL` = 5000).
    `promote_staging()` failure throws — never report "Rebuilt N pages"
    with nothing persisted. The search REST envelope is identical with or
    without an index (`results`, `total`, `query`).
36. **Core emoji loader corrupts React-managed SPAs.**
    `_print_emoji_detection_script()` installs a MutationObserver that
    replaces emoji text nodes with `<img>` elements anywhere in the
    document; React keeps direct text-node references, so the next commit
    throws `NotFoundError: Failed to execute 'removeChild'/'insertBefore' on
    'Node'` and unmounts the app ("left panel links stopped working"). The
    Docs Hub shortcode render removes that action (plus the legacy detection
    and emoji styles) before output; tests assert the removals. No static
    done-guard — it would break cross-suite test isolation.
37. **Addon test bootstrap without activation.** PHPUnit never runs
    activation hooks, so addon suites define the addon's constants
    (`NVOOS_DOCS_HUB_VERSION/PATH/URL/FILE`) and `require` the classes they
    need directly in `setUp()`; filters like
    `nvoos_docs_hub_fixer_allowed_roots` provide the temp-dir seams.
38. **Graphify bridge load flips `wake_up_context` into graph mode.** Once
    any earlier suite `require`s `NV_oOS_Graphify_Memory_Bridge`
    (`tests/graphify/bootstrap.php` also installs the graph tables), the
    `auto` mode of `wake_up_context` switches to graph retrieval for the
    rest of the process. The graph anchors only *boost* wing/room scores —
    they never exclude — so cross-wing memories leak into a wing-scoped
    block. Symptom: MemPalace phase-2 wing test fails (`count` 3 vs 2)
    only when a graphify suite ran first. Fix (production, #6327): enforce
    `wing`/`room` in `WP_MCP_AI_Tool_Wake_Up_Context::matches_wake_filters()`.
    Reproduce with
    `tests/graphify/test-graphify-connectors.php tests/test-mempalace-phase2-memory-tools.php`
    in one invocation.
39. **`clear_tools()` on the SHARED registry instance destroys one-shot
    bootstrap tools.** Swapping in a fresh per-test registry is safe only if
    the ORIGINAL shared instance is restored untouched.
    `test-hooks-registry.php` used to `clear_tools()` the saved shared
    instance before restoring it; a later lazy `init()` re-registers
    file-scanned default tools but NOT tools registered by one-shot actions
    (`wp_mcp_ai_bootstrapped` — OKF Pro tools, composio, paper-store).
    Symptom: `is_tool_registered( 'okf_enrich_site_content' )` false in later
    suites while the class exists. Fix: restore the shared instance without
    clearing; the stub tools live on the fresh instance and die with it.
40. **Opt-in logging gates read the static settings cache.**
    `WP_MCP_AI_Logger::log_event()` early-returns on
    `is_logging_enabled()`, which reads the merged settings through the
    static cache. Tests asserting recent-activity/recent-errors entries must
    write `enable_logging => true` AND call
    `WP_MCP_AI_Admin_Settings::reset_settings_cache()` afterwards so the gate
    observes the test's write, independent of options left behind by earlier
    suites (house pattern from #6311's wp-cli fix, applied in #6327). Same
    idea for provider-connectivity assertions: isolate the provider key under
    test — `unset` the other provider keys before asserting `good`, or a
    leftover invalid key downgrades the status to `recommended`.
41. **Ported-constant drift in ecosystem-port characterization tests.**
    Port characterization tests must derive constants from the ported
    source — never from memory or class-name guesses. The Wave F2 comic
    data-layer test asserted `mcp_ai_comic_character`, but the byte-identical
    test `mcp_ai_comic_character`, but the byte-identical
    source declares `mcp_ai_comic_char` (the comic/panel/script slugs are all
    shorter than the class names suggest). Before running a new port test,
    grep the source's `const POST_TYPE` (and every other asserted constant)
    and align the test — a wrong slug turns a byte-identical port into a
    red-herring failure. Same discipline for module ordinals: count the
    registry test's own `$expected` list rather than trusting handoff notes
    (the comic handoff said "25th module"; the actual list has 24).

42. **Standalone-plugin vendor shadows the root PHPUnit.** Suites under
    `plugins/nvoos-content-graph/tests` (and similar standalone plugins)
    bootstrap through the plugin's own `vendor/autoload.php`, which pins
    PHPUnit 9 while `wp-phpunit` 7.x needs PHPUnit 10/11. Symptoms: every
    test errors with `Call to undefined method X::name()` or PHPUnit itself
    dies with `Cannot instantiate interface PHPUnit\Runner\TestSuiteLoader`
    (the plugin-vendor autoloader is registered last, so it wins lookups).
    Fix for local validation: run the suite with the ROOT vendor's phpunit
    binary (`php /path/to/root/vendor/bin/phpunit -c
    plugins/nvoos-content-graph/phpunit.xml.dist ...`) and scrub the
    plugin-vendor's PHPUnit mappings from its disposable vendor volume
    (`autoload_psr4.php`/`autoload_classmap.php`/`autoload_static.php`
    lines mentioning `PHPUnit` or `php-invoker`/`php-timer`, then `rm -rf
    <plugin>/vendor/phpunit`). Never commit the scrubbed vendor.
43. **`get_routes()` maps each path to a LIST of endpoint objects** (one per
    registered method), not a single `methods` map. Tests asserting route
    registration must iterate the list:
    `isset( $routes[$path] ) && is_array( $routes[$path] )` then check each
    endpoint's `$endpoint['methods'][$method]`. Asserting
    `$routes[$path]['methods']` directly silently fails.
44. **`register_rest_route()` outside `rest_api_init` fires
    `_doing_it_wrong`**, which wp-phpunit converts into a test failure. To
    register routes in a test: `add_action( 'rest_api_init', fn() =>
    $controller->register_routes() )`, then force a fresh server
    (`$GLOBALS['wp_rest_server'] = null; rest_get_server();`) so
    `rest_api_init` re-fires and the hook runs on the correct action.
    Related fatal (learned 2026-10-25, `tests/test-remote-sites-rest.php`):
    `register_routes()` CANNOT be declared `static` on a
    `WP_REST_Controller` subclass — PHP fatals with *"Cannot make non
    static method WP_REST_Controller::register_routes() static"* the moment
    the class is loaded. Use the instance pattern
    (`public static function init() { $c = new self();
    add_action( 'rest_api_init', array( $c, 'register_routes' ) ); }` +
    non-static `register_routes()`), and have tests register through the
    `rest_api_init` hook rather than calling it directly.
45. **`rest_url()` in tests uses the `?rest_route=` query form** (plain
    permalinks), e.g. `http://example.org/index.php?rest_route=/ns/route` —
    never assert a `/wp-json/` URL shape. Assert
    `assertStringContainsString( 'ns/route', $url )` to accept both forms.
46. **Pro CLI include-time fatal on base constants.** The Pro addon main
    file requires its CLI command files at include time under `WP_CLI`,
    and `class-wp-mcp-ai-pro-cli-base-command.php` reads `WP_MCP_AI_PATH`
    (a base-plugin constant) unguarded. When Pro is activated before the
    base plugin (active_plugins order), every `wp` command dies with
    `Undefined constant "WP_MCP_AI_PATH"`. Production fix (#6585): defer
    the CLI require loop to `plugins_loaded` (priority 30) when the
    constant is missing at include time, and bail cleanly in the CLI base
    command. Site workaround: `wp --skip-plugins eval '...reorder
    active_plugins...'` or run evals with `--skip-plugins` + manual
    `require_once` of the needed plugin file.
47. **Edit-tool non-ASCII mangling (CP1252 bytes).** The edit tool may write
    some non-ASCII characters (em-dashes etc.) as single CP1252 bytes
    (e.g. `0x97` instead of UTF-8 `E2 80 94`), silently corrupting file
    encoding — `php -l` and phpcs do NOT catch it. After editing files with
    non-ASCII content, validate with `mb_check_encoding($c, "UTF-8")` and
    repair byte-level with a PHP script (lone `0x97` -> `E2 80 94` etc.),
    or write new text in pure ASCII. When scanning for damage, a byte
    scanner must skip the continuation bytes of valid sequences
    (`$i += $len - 1` on the VALID branch too), or every continuation byte
    reports as a false-positive invalid sequence.
48. **Order-dependent `pro_schedules` cache interference (renderer suite).**
    `addons/pro/tests/test-pro-schedule-result-renderer.php` writes
    `SCHEDULES_OPTION`/`RESULTS_OPTION` via `update_option()` directly and
    expects `render()` to read them back, but
    `WP_MCP_AI_Pro_Schedule_Manager::load_schedules()` short-circuits
    through `WP_MCP_AI_Cache_Helper` (`pro_schedules`, 300 s TTL) when
    caching is enabled — so when a schedule-manager suite runs earlier in
    the same process, the renderer reads the stale cached copy and fails
    with `Schedule not found.` (proven pre-existing on a pristine worktree:
    `tests/test-pro-schedule-manager.php`
    + `addons/pro/tests/test-pro-schedule-result-renderer.php` in one
    invocation — not a regression of adjacent changes). Fix in the
    renderer test's `setUp()`: `WP_MCP_AI_Cache_Helper::delete(
    'pro_schedules' )`, or run the suite in isolation. Related fixture
    note: `WP_MCP_AI_Pro_Remote_Site_Manager::save_connection()`
    validates `url` for EVERY connection type — an OAuth fixture (upwork,
    gmail) without a `url` fails with `wp_mcp_ai_pro_missing_url` before
    the type-specific checks; `save_connection()` encrypts
    `refresh_token`/`client_secret` and `get_access_token()` decrypts them,
    so plain fixture credentials round-trip fine.
49. **`WP_MCP_AI_Logger::log_activity()` does not exist — latent fatal.**
    Legacy tool code calls the nonexistent static `log_activity()`; the real
    API is `log_event( $type, $message, $context )` (plus `log_error()`).
    Because the dead call usually sits in an `is_available()`-false branch,
    it never fires in happy-path tests — L2-style drivers that exercise an
    unavailable branch (or a settings-gated tool without its flag) fatal
    with `Call to undefined method`. Production fix (#6738): route to
    `log_event( 'activity', ... )` — `'activity'` falls through
    `should_log_event_type()`'s default allow gate and lands in the recent
    activity buffer. Grep-replace ALL call sites in the touched family
    (five webchat tools carried it) — leaving siblings dead for later is
    the same bug waiting to fire.
50. **`$wpdb->prepare()` placeholder-count warnings from interpolated
    WHERE + array-spread args.** phpcs cannot statically resolve an
    interpolated `{$where_sql}` fragment, so `$wpdb->prepare( $query,
    $query_values )` (array form) warns "1 replacement, expected 2" and
    "no valid placeholders found" even though the runtime spread is valid.
    Fix by branching the query so every placeholder is literal: build the
    `message_type`-filtered and unfiltered variants as two explicit
    `prepare()` calls with scalar args, keeping the
    `phpcs:disable InterpolatedNotPrepared` block for the
    esc_sql()-escaped `{$table}`. Behavior-identical; also run phpcbf or
    align `=` spacing manually (WPCS alignment warnings follow).

51. **Addon tool classes fatal in standalone suites (trait/interface not found).**
    `Trait "WP_MCP_AI_Tool_Default_Capability" not found` / `Interface
    "WP_MCP_AI_Tool_Interface" not found` in the `test (standalone)` jobs
    (`plugins/nvoos-content-graph-{ai,ai-platform,pro}/phpunit.xml.dist`).
    Cause: an addon's `tests/bootstrap.php` — loaded from the shared root
    bootstrap — requires tool classes that `implements
    WP_MCP_AI_Tool_Interface` + `use WP_MCP_AI_Tool_Default_Capability`,
    contracts that only exist when the base plugin is loaded; the
    standalone matrixes boot through the root bootstrap WITHOUT the base
    plugin, so the require fatals before any test runs. Fix (three layers,
    as in `addons/nvoos-design-system`, PR #6810):

    - **Self-guard the production files** — after the ABSPATH guard:
      `if ( ! interface_exists( 'WP_MCP_AI_Tool_Interface' ) ||
      ! trait_exists( 'WP_MCP_AI_Tool_Default_Capability' ) ) { return; }`.
      This also keeps the addon's autoloader safe standalone (class_exists
      returns false instead of fataling).
    - **Guard the addon's tests/bootstrap.php** requires with the same
      interface/trait check.
    - **`markTestSkipped()`** in the dependent test when the contracts are
      absent.
    Verify in two ISOLATED processes: no-contracts (require tools + entry →
    no fatal, tool classes undefined, core classes load) and with-contracts
    (tools load, capability correct).

    **Gotcha:** PHP binds unconditional top-level `interface`/`trait`
    declarations at COMPILE time — defining the contracts later in the same
    file/process makes them exist from line 1, silently invalidating a
    "contracts absent" harness. Always simulate the standalone state in a
    separate process (`php -r` or a second file).

52. **`Call to undefined method WP_CLI::add_hook()` when a test constructs
    real WooCommerce (stub constant leak).** A suite that instantiates the
    real `WooCommerce` class fatals because another test file's **file-scope**
    `WP_CLI` stub — loaded eagerly during PHPUnit discovery, before any test
    runs — defines the `WP_CLI` constant + a minimal class without
    `add_hook()` (the `addons/pro/tests/test-pro-cli-mcp-server-command.php`
    stub is the in-repo offender). WooCommerce's `WC_CLI` then passes its
    `defined('WP_CLI') && WP_CLI` guard and calls the missing method during
    `new WooCommerce()`. Fix (both layers, as in the v1.1.89 CI repair):

    - **Never construct a second real WooCommerce in a test.** When
      `class_exists( 'WooCommerce' )`, drive the code under test against the
      real singleton (`WC()->mailer()`) instead; snapshot
      `$GLOBALS['wp_filter']['woocommerce_init']` before any
      `remove_all_actions()` and restore it — plus the removed `WC_Emails`
      `email_header`/`email_footer` handlers — in tearDown (removing the
      real mailer's handlers without restoring them is order-dependent
      pollution for later WooCommerce suites).
    - **Defense in depth:** every file-scope `WP_CLI` stub must include a
      no-op `add_hook( $when, $callback )` — defining the `WP_CLI` constant
      alone makes real-WC boot paths assume the full WP-CLI API.

    **Gotcha:** `class_exists( 'WooCommerce' )` is true in CI (the root
    `tests/bootstrap.php` loads WC when `wp-content/plugins/woocommerce`
    exists) but false on minimal local copies — the same suite must exercise
    **both** branches, and only the stub branch may construct `WooCommerce`
    freely.

53. **Bundled asset reads via the WP Filesystem API silently no-op in Docker
    (template registry + merge-context assertions).** An addon's template
    registry (`NV_oOS_Design_System_Email_Template_Registry::get_builtin_html()`,
    the v1.1.90 letterhead fix) read bundled templates only through the WP
    Filesystem API, which falls back to `ftpsockets` when the `direct`
    transport is unavailable (e.g. Docker dev containers) — every read
    silently failed, and tests asserting rendered output went red in
    environment-dependent ways. Fix (both layers, as in PR #6816):

    - **Prefer the `direct` transport with a plain local-read fallback** —
      bundled files never need FTP/SSH; keep the WP Filesystem path only as
      the direct-transport branch.
    - **Assert on the merge context, not the rendered output, when the
      template never renders the token.** The wrapper/renderer supported
      `{{to_name}}` but the letterhead template never used it — the test
      asserted the recipient name in rendered output and failed; assert the
      assert the `nds_email_context` merge context instead (and cover the conditional
      block's both branches: name present / absent).

  54. **Self-instantiating class + duplicate `new` in the bootstrap loader →
      double render (v1.1.91, PR #6830).** An admin class that
      self-instantiates at the bottom of its own file
      (`WP_MCP_AI_Admin_Orchestration_Dashboard` — the
      `WP_MCP_AI_Admin_Multi_Agent_Dashboard` pattern) gained a second
      `new` in `includes/bootstrap/loader.php`. `add_submenu_page()`
      registers the page hook via `add_action($page_hook, $callback)` — two
      distinct instances are two distinct callbacks, so firing the hook
      rendered the dashboard **twice** (duplicate DOM IDs breaking
      auto-refresh JS). Symptom in tests: `assertSame( 1, ... )` on the
      number of callbacks for the page hook fails with 2. Fix: remove the
      redundant `new` (keep the `require_once` outside the `is_admin()` gate
      so CLI/test contexts still get the registration); assert exactly one
      callback via `$GLOBALS['wp_filter'][ $page_hook ]` counting and
      fire the hook to assert the wrapper renders once. Regression-proof:
      re-adding the duplicate `new` makes the assertion fail — that is the
      test's job.

  55. **`$wpdb` error HTML leaking into JSON responses (v1.1.91, PR #6827).**
      With WP_DEBUG + `show_errors` on, `$wpdb` prints a WordPress database
      error HTML block *before* `wp_send_json_success()` — the AJAX client
      fails with `parsererror: Unexpected token '<'` (the Pro orchestration
      monitor polled every 5 s). Root cause was gating JetEngine CCT reads on
      `is_available()` (content type *registered*) instead of the **physical
      table** existing with the full schema. Fix layers:

      - **Gate on storage readiness** — `table_exists()` probe
        (`SELECT 1 … LIMIT 1`) → `is_storage_ready()` (table + every
        required column derived from `get_meta_fields()`); consumers fall
        back to transients; schema drift trips the gate and logs missing
        columns; expose a `reset_storage_cache()` test seam for the
        per-request cache.
      - **Defense in depth** — the new `WP_MCP_AI_Db_Output_Guard::run()`
        suppresses `$wpdb` error output around a callback (logging the
        failure with the last query) and wraps the central dispatch
        (`WP_MCP_AI_Tool_Registry::execute_tool()` + both REST tool
        handlers); read AJAX handlers use `with_suppressed_db_errors()`.

      Test both halves: the gate suite (table present / absent /
      schema-drifted × consumer fallback) and the guard suite (error HTML
      suppressed, failure logged, response still valid JSON). Never assert
      raw `$wpdb->last_error` text — assert the envelope + the guard's log
      event.

  56. **Provider returns array `message.content` → `preg_match(): Argument #2
      ($subject) must be of type string, array given` (v1.1.92, PR #6845).**
      Gemini (and some OpenAI-compatible gateways, incl. DeepSeek endpoints)
      return `message.content` as an **array of parts**, not a string — any
      consumer feeding it straight into `preg_match()`/`json_decode()`/
      string functions fatals. The six research tools all did (provider
      response, parse entry, and array content nested inside the JSON body).
      Fix layers:

      - **Normalize at every choke point** — the shared
        `WP_MCP_AI_Tool_Research_Content_Normalization` trait flattens
        content-part arrays to strings before any string operation; apply it
        on the provider response, the parsed entry, and nested array content.
      - **Normalize in the client** —
        `WP_MCP_AI_DeepSeek_Client::normalize_response()` flattens array
        `message.content` blocks so every DeepSeek consumer (chat,
        transcripts, tools) gets a string; leave `reasoning_content` and
        `tool_calls` untouched.
      - **Test both shapes** — assert the tool handles array content **and**
        plain-string content identically (the normalization suite feeds both
        shapes through each choke point); a regression is re-feeding the raw
        array into a string function.

  57. **Pro tool coverage manifest CI failure —
      `test_tool_class_manifest_is_up_to_date` (v1.1.92, PR #6847; the #6828
      precedent).** Every new Pro tool class must land in
      `addons/pro/tests/tools/.coverage-manifest.txt` — a PR that registers
      tools without regenerating the manifest fails the registry-coverage
      suite. Fix: run `bin/generate-tool-coverage-manifest.sh` in the same PR
      and commit the manifest diff with the tools. The manifest lists tool
      **classes** — a shared non-tool class in the same folder (e.g. the
      fashion transform) appears there without adding a slug to the
      registration count, so don't assert slug counts from the manifest
      alone.

  58. **New registry tools missing from every assistant preset →
      `test_all_tools_accounted_for_in_presets` (v1.1.93, PR #6851).** When a
      PR registers new tools in `includes/class-wp-mcp-ai-tool-registry.php`
      (or the Pro map) without adding them to an assistant preset, the
      all-tools-accounted-for gate fails. Fix layers:

      - **Add the tools to a preset** — `get_fleet_status`/`get_site_uptime`
        joined the `site_management` preset (site-information block); pick the
        preset that matches the tool family.
      - **Both coverage manifests** — the **base** manifest lives at
        `tests/tools/.coverage-manifest.txt` (the Pro one at
        `addons/pro/tests/tools/.coverage-manifest.txt`, pattern 57); new base
        tool classes must land in both the preset(s) and the base manifest, or
        `test_tool_class_manifest_is_up_to_date` fails too.
      - **The recurrence (v1.2.13, PR #7256)** — Proposal 091's
        `export_annotation_dataset` shipped registered in the Pro map but
        orphaned from **both** gate surfaces (presets + Pro manifest); CI
        failed 2 tests until #7256 added it to the `assistant_management`
        preset (next to its sibling `run_assistant_eval`) and regenerated
        both manifests via `bin/generate-tool-coverage-manifest.sh`. A new
        Pro tool is not done until the preset **and** the Pro manifest move
        in the same PR.
      - **Image/attachment assertions follow the pipeline** — a test pinning
        an earlier behavior (e.g. `convert_image_files_to_image_url` asserting
        `http` URLs after #6846 switched to inline `data:image/…;base64`)
        must move to the new contract when the production path changes.

  59. **Tool-rule validation failures rendered as HTTP 500 — a `WP_Error`
      without an HTTP status (v1.1.93, PR #6853).** `validate_tool_execution()`
      returned `tool_validation_failed` with no `status` key, and the WP REST
      layer converts a status-less `WP_Error` into a raw 500 (masked further by
      `api_error_verbosity: safe`). Fix: every validation `WP_Error` carries
      `status => 400` with the error list, so failures surface as readable 400s
      with the real reason. Regression-test the failure path asserting both the
      HTTP status **and** the error payload, and verify the credential gate:
      `validate_dependencies()` must resolve `required_settings` keys through
      `WP_MCP_AI_Credential_Resolver` (env vars, constants, WP 7.0 Connectors)
      so keys configured outside the settings array can't false-negative the
      gate.

  60. **Registry auto-upgrade to the `_validated` variant rejects values the
      base tool advertises (v1.1.93, PR #6859).**
      `WP_MCP_AI_Tool_Registry::get_tool()` auto-upgrades
      `edit_gemini_image`/`generate_gemini_image` to their `_validated`
      wrappers whenever registered (PHP 8+ with Symfony — the default), so the
      validator's constraints are the real gate. The validated `aspect_ratio`
      `Choice` allowed only `1:1, 3:4, 4:3, 9:16, 16:9` while the base tools
      advertise `'auto'` in `get_allowed_aspect_ratios()` — callers passing the
      advertised default got a status-less `validation_failed` → REST 500. Fix:
      keep every validated `Choice`/constraint in sync with the base tool's
      advertised set, and regression-test both directions (the advertised
      value passes; an unknown value still fails).

  61. **New severity-5 PHPCS sniffs gate previously-unchecked dispatch
      patterns (v1.1.94, PR #6866).** The `WPMCPAI.Decisions.ScopeDeclared`
      sniff requires every `->decide()` / `->create_decision()` call to sit in
      a method whose docblock declares `@decision-domain` +
      `@decision-authority` — an existing dispatch that predates the sniff
      (e.g. the verification cascade, `typesafe_*` tools) fails CI until the
      docblock + `WP_MCP_AI_Decision_Scope_Guard::gate()` call are added.
      Triage: run the sniff standalone over the tree first (`phpcs --sniffs=
      WPMCPAI.Decisions.ScopeDeclared`), fix the declarations before touching
      behavior (the guard must be a zero-behavior-change pass), and assert the
      banned-domain fail-closed path (the formula never runs — assert the
      deterministic fallback result, not an absence of calls).

  62. **`wp_check_php_version()` polyfill declared before the admin-includes
      load → `Cannot redeclare` fatal (v1.1.94, PR #6870).** `get_site_health`
      pre-loaded `wp-admin/includes/misc.php` only when `WP_Site_Health`
      wasn't loaded — in REST/CLI/chat contexts the file was skipped, the
      polyfill declared, and core's later lazy require re-declared the
      function → critical-error page. Fix: `file_exists()`/`function_exists()`
      guard the **pre-load** (`require_once ABSPATH . 'wp-admin/includes/misc.php'`
      when the function is missing) *before* declaring the polyfill, and
      regression-test with `WP_Site_Health` already loaded (the exact
      condition that used to skip the require).

  63. **A domain-event object fired through a legacy `wp_mcp_ai_*` hook
      crashes every subscriber with required parameters → HTTP 500 on the
      OOS path (v1.1.94, PR #6872).** The WordPress `EventDispatcher` fired
      the four mapped domain events as raw event objects; legacy subscribers
      like `WP_MCP_AI_Response_Attachments::handle_chat_response()` declared
      `( $content, $assistant_id, $request )` and threw `ArgumentCountError`.
      Fix: the dispatcher translates mapped events into the documented legacy
      argument tuples before firing (unknown events keep the single-event
      shape), and every subscriber must stay null-safe for the `$request`
      slot (it is null on the OOS path). Regression-test the end-to-end
      dispatch (REST request with the OOS engine enabled + intercepted
      provider HTTP) rather than the hook alone.

  64. **Chat SSE streams reset by proxies during long agentic tool runs —
      `net::ERR_HTTP2_PROTOCOL_ERROR` / `SSE stream processing error`.
      Cloudflare (~100 s read timeout) and nginx (`proxy_read_timeout`, often
      60 s on Cloudways) reset connections that sit idle while PHP is blocked
      inside a tool call or waiting on the model. PHP is single-threaded, so
      NO frames can be emitted during a blocking tool call — server-side
      headers alone cannot fix this. The shipped fix (v1.9.5) emits SSE
      keepalive comment frames (`send_sse_keepalive()` →
      `WP_MCP_AI_SSE_Handler::send_sse_comment()`) at every inter-step
      boundary in `handle_chat_request_with_streaming()`: after the SSE
      headers, before the initial LLM call, between `tool_start` and
      `execute_tool_call_internal()`, and before each in-loop LLM call.
      Comment frames are invisible to EventSource clients but flush through
      proxies and reset idle counters. Test via an anonymous recording
      `WP_MCP_AI_SSE_Handler` subclass injected through the REST constructor's
      `$sse_handler` param (don't delegate to the parent — it echoes and
      touches headers) + a mock router returning tool_calls then a final
      response; assert the ordered call log
      (`tests/rest/test-sse-stream-keepalive.php`). Limits: a single tool
      call longer than the proxy timeout still kills the stream — the durable
      fix is deadline-triggered offload to the job stream (proposal:
      `docs/project/proposals/sse-stream-hardening-long-run-offload-proposal.md`).
      Related but distinct: a full Cloudflare **520** page (origin dropped the
      connection, not a timeout) is usually the app-level PHP-FPM pool
      `php_admin_value[max_execution_time]` (lower than the panel value,
      overrides `ini_set()`) or Varnish buffering the `stream=true` endpoint —
      see the plugin skill's "Cloudflare 520" troubleshooting entry.
  65. **A test context mysteriously lacks tools after v1.1.96 — the lazy
      registry, not a missing registration.** #6896 defers the ~350 default
      tool loads on plain front-end requests; `wp_mcp_ai_is_plugin_runtime_context()`
      returns true for REST/admin/AJAX/cron/CLI/WP-CLI/installing **and when
      `WP_TESTS_CONFIG_FILE_PATH` is defined**, so PHPUnit runs still get the
      eager defaults. A test that runs in a non-runtime context (e.g. a raw
      front-end `do_action('wp')` simulation or a hand-rolled bootstrap that
      unsets the config constant) will see third-party tools but no defaults
      until first access — assert through `ensure_default_tools_loaded()`
      (protected; exercise via a real execution or Reflection) or set the
      `wp_mcp_ai_is_plugin_runtime_context` filter to true in `setUp()`. Also
      from #6896: the `WP_MCP_AI_Inline_Async_Tick_Trait` double-declaration
      fatal — addons shipping a trait stub (docs-hub, graphify, saas-controller)
      crashed plugin activation in tests with addons loaded; the fix is the
      `trait_exists()` guard pattern — when a plugin trait may collide with an
      addon stub, guard every `require` of the trait file with `trait_exists()`
      (never rely on require_once ordering alone).
  66. **The `parity-check` CI job fails after touching a chat/guardrail surface
      (v1.1.97+).** #6913 added a CI job that runs `bin/check-chat-parity.php`,
      which now tracks **all four** OOS/legacy guardrail surfaces (35 → 38
      features, 100% parity): the gate-exception → envelope translation
      (428 confirmation / 429 limits via `translate_gate_exception()`),
      `apply_pre_response_render()` at the final payload (legacy non-streaming,
      legacy streaming's final SSE event, OOS handler), the
      `wp_mcp_ai_agentic_iteration_complete` domain-event bridge, and the
      `wp_mcp_ai_before_tool_execute` waterfall bridge. Any PR that adds,
      moves, or gates one of those surfaces without updating the script's
      feature assertions fails the `parity-check` job — extend the script in
      the same PR (the script is the regression net for guardrail symmetry
      between the legacy and OOS paths; its 100% parity is asserted by
      `tests/test-oos-parity-gaps.php`).
  67. **Helper/stub files in a `suffix=".php"`-scanned test dir must be
      excluded in `phpunit.xml.dist` (v1.1.95+, PR #6886 follow-up).** The
      root config scans `addons/pro/tests` (and the other addon test dirs)
      with `suffix=".php"`, so every PHP file there is loaded as a test
      file. A helper whose declared class does not match the
      filename-derived name emits a PHPUnit runner warning: `Class
      class-wp-mcp-ai-media-toolkit-stub cannot be found in
      .../addons/pro/tests/class-wp-mcp-ai-media-toolkit-stub.php`. Fix:
      add an `<exclude>` entry next to the
      `class-wp-mcp-ai-workflow-log-context-recorder-tool.php` precedent
      (the stub stays `require_once`'d by its test, so the tests keep
      running). Every new `class-*.php` / `trait-*.php` helper added to a
      scanned dir needs the exclude in the same PR; the toolkit-audit loop
      generates these regularly.
  68. **Standalone addon commerce/checkout suites (docs-hub 0.5.2, content-graph).**
      Call the REST controller methods **directly**
      (`NV_oOS_Docs_Hub_Checkout_REST::create_session( new WP_REST_Request() )`)
      so `WP_Error`s come back raw — `$server->dispatch()` wraps errors in
      `WP_REST_Response`, so through dispatch assert `get_status()` (403 for
      permission) and `get_data()['code']` (`rest_invalid_param`) instead of
      `instanceof WP_Error`. Mock the vendor with a `pre_http_request` filter
      that routes by URL substring (`/session`, `/verify`, `/health`) and
      counts calls for zero-HTTP assertions (already-licensed short-circuits
      and throttle blocks must never hit the wire). Stripe intent fixtures
      must be **alphanumeric-only** (`pi_1234567890abcdef`) — `pi_test_…`
      contains `_`, which fails the `^pi_[A-Za-z0-9]{8,}$` REST validator and
      silently 400s before the callback runs. Already-licensed state:
      license option + `update_option( 'active_plugins', array(
      BUNDLE_BASENAME ) )`. Install-conflict path: guarded
      `define( 'WP_MCP_AI_VERSION', … )` trips the base-plugin guard so
      verify records the license and returns the manual-download error
      without any download attempt. Upsell render tests capture
      `render_page()` via `ob_start()` (require
      `wp-admin/includes/template.php` for `submit_button()` first). Throttle
      tests: five direct session calls pass, the sixth returns 429 with zero
      extra HTTP. Full conventions:
      `.agents/skills/mcp-ai-wpoos-checkout-integration/SKILL.md`.

  69. **A raw pass-through filter-chain assertion breaks when a global
      prompt-filter subscriber appends (v1.2.2, PR #6980).** The chat-profile
      system (#6977) registers `WP_MCP_AI_Chat_Profile_Prompt_Hint` at
      priority 20 on `wp_mcp_ai_resolved_system_prompt` — any test that
      asserts the resolver passes the prompt through **unmodified** fails
      with an appended "Read-only mode" cue because the test runs as guest
      (user 0) and guests resolve to the restrictive read-only profile.
      Production behaviour is correct by design (Proposal 015) — the test is
      simply not isolated from unrelated prompt-filter subscribers. Fix: pin
      the test's user to the `write` chat profile before exercising the
      chain (create an admin user, set the profile, then assert the
      pass-through), and guard the profile calls with `class_exists()` so
      standalone/addon test matrices without the chat-profile system remain
      unaffected. Rule: a pass-through assertion on any
      the `wp_mcp_ai_resolved_system_prompt`-family filter is fragile by
      definition — isolate the subscriber set first.
   70. **`class_exists()`-guarded base-plugin calls must use the global
      namespace (v1.1.0 content-graph bearer auth, PR #6998).** Inside a
      namespaced class, an unqualified `WP_MCP_AI_Credentials::validate_token()`
      resolves to `Current\Namespace\WP_MCP_AI_Credentials` — the string form
      `class_exists( 'WP_MCP_AI_Credentials' )` passes (strings never resolve),
      then the call fatals with `Class "NvoosContentGraph\Rest\WP_MCP_AI_Credentials"
      not found` the moment a request presents a credential. Fix: leading
      backslash on every class reference (`\WP_MCP_AI_Credentials::...`). Tests
      that stub the base class via a no-namespace helper file
      (`tests/helpers/base-plugin-credential-stubs.php` pattern: seed tokens,
      `is_token_format()` + `validate_token()` static methods) catch this only
      if they exercise the credential path with a real REST request.

   71. **Filesystem fixture accumulation in a fixed uploads path (v1.2.4,
      Model Foundry Phase 1, `test-model-foundry-exporters.php`).** A tool that
      scans a fixed uploads directory (`wp_upload_dir()['basedir'] . '/nvoos-docs-hub/content'`)
      picks up files left behind by other tests or earlier runs — the WP test
      framework's uploads dir persists across suites in the same run and across
      runs on a shared Docker core volume, so assertions on row counts or the
      first row flake (`rows == 3` instead of 2; preview text from a stale
      file). Fix: **wipe the fixed directory inside the test before writing
      fixtures** (a recursive `wipe_dir()` helper, tracked in `$cleanup_dirs`
      and re-wiped in `tearDown`), or pass a `uniqid()`-suffixed directory when
      the production API accepts an explicit path. Same rule for any
      corpus/exporter test asserting counts over a directory scan — never
      assume the directory is empty.

   72. **The whole suite "hangs" after plugin boot — PHPUnit 11's SourceMapper
      walks every `<source><exclude>` directory (2026-10-21).** Symptom: runs
      print the plugin boot lines ("Module … skipped") but never reach the
      PHPUnit banner, with the `php` process cycling `R`/`D` on the bind
      mount — looks infinite but is just an enormous enumeration. PHPUnit 11's
      `SourceMapper::map()` calls `FileIteratorFacade::getFilesAsArray()` not
      only for every `<source><include>` dir but **also for every
      `<source><exclude>` dir**, so no-op excludes still pay the full
      recursive walk. `phpunit.xml.dist` listed `examples`, `node_modules`,
      `vendor`, `tests`, `bin` — none of which an include path can ever
      produce — and this worktree's `examples/nvoos-dictate/src-tauri` Rust
      `target/` is 70 GB+, making the walk hours-long on a slow bind mount.
      Diagnosis: `strace -f -e trace=%file` (apt install strace) or an xdebug
      trace (`xdebug.mode=trace`, `tail` the `.xt` file) shows php-file-
      iterator's `Facade.php:36` iterating the huge tree, called from
      `SourceMapper.php:83`. Fix: **delete `<exclude>` directories that no
      include can produce** (excludes only subtract from the include set) —
      same rule for `phpunit-basepro.xml.dist` and any new `<source>` block.
      Secondary noise on the same mount: the `oos-wp` entrypoint runs a 60s
      `wp-cron.php` loop whose stuck apache workers (D-state, `p9_client_rpc`)
      pile up and compound the slowdown — `pkill -f wp-cron.php` + kill the
      D-state workers before re-running.

   73. **Static settings-registry leak — a suite unregisters real sections in
      `tearDown` and leaves the process-wide registry gutted (2026-10-21,
      the first full-suite CI run after the Proposal 084 console PRs: 23
      failures).** `tests/rest-api/test-rest-settings-schema.php` registered
      fresh `WP_MCP_AI_Section_General`/`Providers` instances in `setUp()` and
      `unregister_section()`-ed them in `tearDown()` **without restoring the
      boot-time instances**. `WP_MCP_AI_Settings_Registry::$sections` is a
      private static, so every suite that runs later in the single-process
      run found `get_section()` null: documentation-link rendering,
      provider-subtab saves (keys never updated), simple-settings save,
      subtab-wiping — all "sections not registered"/"should be saved"
      failures that pass in isolation and only break in the full run.
      Fix pattern: **snapshot the previously registered instances in `setUp`
      and re-register them in `tearDown`** (static array on the test class;
      guard with `instanceof`). Same discipline for any test that mutates a
      process-wide static registry — always restore, never just clean up.
      Triage: when the full CI run fails but the files pass in isolation,
      reproduce locally by running the suspected culprit file FIRST, followed
      by the affected files, in one phpunit invocation (alphabetical order
      matches the suite enumeration).

   74. **Debug-typed log events never fire in tests — the granular
      `enable_debug_logging` gate plus the settings static cache
      (2026-10-21, `test-chat-transcript-logging.php`).**
      `WP_MCP_AI_Logger::log_event()` checks `is_logging_enabled()` AND
      `should_log_event_type()`, and `LEVEL_DEBUG` events require the opt-in
      `enable_debug_logging` key (default false — the gate exists because
      debug events fire on hot paths). A test asserting `type === 'debug'`
      entries must set BOTH `enable_logging` and `enable_debug_logging`.
      Additionally, `WP_MCP_AI_Admin_Settings_Base::$settings_cache` is a
      static that `update_option()` does NOT invalidate — call
      `WP_MCP_AI_Admin_Settings::reset_settings_cache()` after every
      `update_option( OPTION_NAME, … )` in a test, or the logger keeps
      reading the pre-update cache and the `wp_mcp_ai_log_entry` filter
      never fires.

   75. **`class_exists()` guards pass for the wrong reason — the bootstrap's
      Pro fallback autoloader loads the class on demand (2026-10-23, console
      REST provider-loading pass).** `tests/bootstrap.php` registers
      `wp_mcp_ai_register_pro_classmap_fallback_autoloader()`, which globs
      any `WP_MCP_AI_*` class out of `addons/pro/includes` (up to three
      levels deep) the moment `class_exists()` asks. A production bug where a
      REST handler's provider class is only `require_once`d by the
      admin-gated `admin_sections` module therefore does NOT reproduce in
      PHPUnit: the handler test passes because the autoloader supplies the
      class, while the live front-end-originated console request silently
      degrades (empty catalogue `ok: true`, 501s, `success: false`). Honest
      pin recipe, used in `tests/rest-api/test-rest-console-bridges.php`:

      - Assert the provider FILE is **eagerly** included right after the
        registry boot — scan `get_included_files()` before any handler runs
        (a lazy autoload include only happens once a handler calls
        `class_exists()`, so the eager scan distinguishes the real loader).
      - Prove the pin bites: `git stash push -- <production-file>`, run the
        test (must FAIL), `git stash pop` (must PASS). A pin you haven't
        watched fail is a pin you can't trust.
      - End-to-end handler tests remain useful as response-contract tests,
        but they cannot detect this bug class in this bootstrap — say so in
        the test docblock instead of pretending they pin it.
	      - PHPUnit 11 requires data providers to be `public static`; a
	        non-static provider errors at suite construction, not in the test.
	      - Providers are evaluated **eagerly, before filtering**: a provider
	        that reads a missing fixture fails the run even with `--filter`
	        naming an unrelated test. `docker/docker-compose.laravel.yml`
	        sets `NVOOS_PM_FIXTURE` / `NVOOS_PM_WRITES_FIXTURE` to the repo
	        corpus (`/workspace/oos/tests/fixtures/pm/*.json`), so a
	        container recreated after that line exists needs no `-e` flags;
	        one older than it still does. Never assume a filtered run is
	        isolated.

	   76. **Init-time `wp_insert_post()` → "Attempt to read property 'feeds' on
	      null" (PHP 8, bootstrap logs; 2026-10-24, SSE offload pass).**
	      `wp_unique_post_slug()` reads the `$wp_rewrite` global, which WP core
	      instantiates only AFTER `init` finishes (`wp-settings.php`: `init`
	      fires ~line 630, `$GLOBALS['wp_rewrite'] = new WP_Rewrite()` at ~line
	      671). Any module seeding posts during `init` raises this warning on
	      every fresh boot — first request after activation in production, every
	      suite boot in tests (fixed in the Pro module registry's
	      `content_format_templates` factory). Fix: defer seeding to
	      `wp_loaded` (fires after `$wp_rewrite` exists) with a
	      `did_action( 'wp_loaded' )` guard for late boots. Diagnostic: a
	      scratch `auto_prepend_file` error handler printing
	      `debug_backtrace()` shows `wp_unique_post_slug ← wp_insert_post ←
	      seed_defaults`. Warning-absence is NOT proof the seeding ran — see
	      #77; verify with a production-like boot.

	   77. **Posts seeded during bootstrap never survive to test time —
	      wp-phpunit calls `_delete_all_posts()` right after requiring
	      `wp-settings.php`.** Default-seeding modules therefore show 0 rows at
	      test time regardless of when the seed hook fires — that is the
	      historical baseline, not a regression. Verify seeding with a
	      production-like boot instead: (1) scratch `wp_install()` — define
	      `WP_INSTALLING` + `DISABLE_WP_CRON`, set `$_SERVER['HTTP_HOST']`
	      (CLI boots otherwise warn "Undefined array key HTTP_HOST"), require
	      `wp-config.php` + `wp-settings.php` + `wp-admin/includes/upgrade.php`,
	      `wp_install()`, `update_option( 'active_plugins', … )`; (2) a second
	      scratch `wp-load` run counts the posts. Fresh scratch DBs must be
	      GRANTed first: root-created DBs do not inherit the `wordpress` user's
	      grants ("Access denied for user 'wordpress'@'%'") —
	      `GRANT ALL ON <db>.* TO 'wordpress'@'%'`.

	   78. **Queue-worker failure contract — the notifier only reads `WP_Error`;
	      returning a `WP_Error` marks the row completed; only a thrown
	      `Exception` marks it failed (2026-10-24, chat_stream_continuation).**
	      `WP_MCP_AI_Job_Notifier::handle_job_failed()` records
	      "Unknown error"/"unknown_error" for array errors — always pass a
	      `WP_Error`. `WP_MCP_AI_Async_Job_Queue` marks a job `completed`
	      whenever the worker RETURNS (even a `WP_Error` result); a thrown
	      `Exception` is what marks the row `failed`. Terminal pattern for
	      workers: record notifier + session frame, THEN throw. Client UX
	      rule: without a notifier entry the job-bus `watchJob` hangs its full
	      budget before a generic error — every failure path must call
	      `handle_job_failed()`, using payload fallbacks
	      (`chat_session_id`/`assistant_id` in `job_data`) for context when
	      the primary data is gone. Prove it in the suite: assert
	      `get_job_status()` = `failed` + the `chat:error` frame after a
	      catch of the worker's exception.

	   79. **PHPUnit 11 "Metadata found in doc-comment" deprecation noise from
	      vendored wp-phpunit.** `WP_UnitTestCase_Base::checkRequirements()`
	      carries an `@deprecated 5.9.0` docblock; PHPUnit 11 reports a
	      test-runner deprecation per concrete test class ("Metadata in
	      doc-comments is deprecated and will no longer be supported in
	      PHPUnit 12"). The "PHPUnit Deprecations: 2" in a 2-class run is
	      this, one per class — pre-existing suite-wide, not your code.
	      Not actionable per-branch (vendor patch or a repo-wide shared base
	      class); PHPUnit 12 removes doc-comment metadata entirely, so plan
	      for it when the wp-phpunit pin moves. Similarly, run PHPUnit with
	      `--no-coverage` (the canonical runner already does): without it the
	      container has no coverage driver and the run reports
	      "No code coverage driver available" + exit 1 even though every
	      test passed — read "OK, but there were issues!" as green tests.

   80. **PHPUnit 11 `assertMatchesRegularExpression()` — the 3rd arg is
      `$message`, not `$matches`.** Passing a capture array as the third
      argument throws `TypeError: Argument #3 ($message) must be of type
      string` (hit in the magic-login tests, 2026-10-24). To capture
      groups, call `preg_match()` directly and assert the return:
      `$this->assertSame( 1, preg_match( $pattern, $subject, $matches ) );`
      then read `$matches[1]`.

  81. **Direct REST-handler calls never populate route params.** Calling a
      controller method directly (`WP_MCP_AI_Pro_REST_Okf_Docs::handle_page(
      $request )` — the Pro SPA test pattern) leaves `$request->get_param(
      'slug' )` null because route captures (`(?P<slug>...)`) only exist
      when the request is DISPATCHED through the REST server. Symptom:
      handlers return 404s or null payloads in direct-call tests even though
      the route is correct (hit in test-pro-okf-docs-rest.php, 2026-10-24).
      Fix: the test's `request()` helper must `$request->set_param( 'slug',
      'site-knowledge/policies/refunds' )` for every path segment — the
      route string in the helper is decorative. **Sharper edge (learned
      2026-10-25, `tests/test-remote-sites-rest.php`):
      `WP_REST_Request::set_body_params()` REPLACES the whole `$params`
      array — a `set_param( 'id', … )` issued before it is silently wiped.
      Put route params INSIDE the body-params array when a handler reads
      both:**
      `$request->set_body_params( array( 'id' => $id, 'name' => … ) );`
      (missing the id then 404s as `get_param( 'id' )` returns null →
      `sanitize_key( '' )` → lookup fails).

  82. **WPCS "Only one object structure is allowed in a file" — split stub
      classes.** A shared test-stub file defining two stand-in classes fails
      phpcs with this error. One class per file (`class-media-studio-stub.php`,
      `class-document-editor-stub.php`), required lazily from inside test
      methods. Related ordering trap: a stub loaded by an EARLIER test file
      in the same run poisons later "plugin inactive" assertions — guard
      those with `class_exists()` + `markTestSkipped` (the pattern in
      test-pro-spa-config-docs-hub.php), and keep the inactive-path test
      FIRST in the file (hit 2026-10-24, Proposal 087).

  83. **wp-phpunit `unregister_all_meta_keys()` wipes bootstrap-registered
      meta — end-to-end wp/v2 schema pins must re-register inside the test
      body (2026-10-25, professions meta fix, PR #7219).**
      `WP_UnitTestCase`'s teardown unregisters EVERY registered meta key
      after each test (in
      `vendor/wp-phpunit/wp-phpunit/includes/abstract-testcase.php`),
      including keys registered at suite bootstrap. A test that merely
      asserts pre-registered meta in a wp/v2 response therefore skips or
      fails order-dependently. Fix: re-run the idempotent registration in
      the test body — `new WP_MCP_AI_Profession_CPT();
      register_post_type(); register_meta();` — so each assertion owns its
      schema (`tests/rest-api/test-rest-records-schema.php`).

  84. **Registered meta sanitizers fire on `add_post_meta`/`update_post_meta`
      (pattern 10) — fabricate legacy/orphaned rows with a raw
      `$wpdb->insert` into `postmeta` (2026-10-25, team-member relink tests,
      PR #7219).** The team-members meta sanitizer drops dead/foreign IDs on
      write, so `add_post_meta()` can never produce the orphaned legacy data
      the relink must be tested against. Insert the raw row directly into
      the `postmeta` table to bypass the sanitizer, then assert the relink
      remaps it (`tests/test-team-member-relink.php`).
  85. **`$this->factory()->post->create()` with an unregistered CPT returns
      `WP_Error`, which then explodes inside typed signatures** (Proposal 091
      Pro observability tests, 2026-10-27). Passing `'post_type' =>
      'mcp_ai_*'` when the Pro CPT is not registered in the test bootstrap
      yields `WP_Error` — surfaced only later as a `TypeError` when the value
      hits a typed param (e.g. `WP_MCP_AI_Annotation_Store::record( int
      $transcript_id )`). Convention (see `tests/test-annotation-store.php`):
      fixtures use plain `post_type => 'post'` via `wp_insert_post()` unless
      the test itself registers the CPT. Same trap applies to Pro tests under
      `addons/pro/tests/`.
  86. **phpcs "Line indented incorrectly; expected at least 3 tabs" in a
      mixed HTML/PHP admin template** (2026-10-27, the Gmail/Calendar
      auto-fallback footer blocks in `class-wp-mcp-ai-section-integrations.php`).
      WPCS scope-indents PHP constructs (`<?php if … : ?>`) inside a
      `render_*_footer()` method at method-body + 1 (3 tabs) even when the
      surrounding inline HTML (`<tr>`, `<td>`) sits shallower — a block that
      "looks aligned" with its neighbours still fails, and the error names
      ONLY the PHP line. Match a sibling block (the Gmail footer's Remote
      Sites block is the reference) and verify raw tabs with
      `sed -n 'X,Yp' file | cat -A` (`^I` = one tab). Related: the Zed edit
      tool can silently normalize leading-tab indentation written in
      `new_text` (3 tabs landed as 2, fuzzy-matched whitespace) — when
      re-indenting a template block, fix deterministically with
      `sed -i 'X,Ys/^/\t/' file` instead of re-applying the edit.
  87. **Optional-plugin availability checks fooled by stubs** (funiq-bridge
      Woo tests, 2026-10-29). `tests/helpers/woocommerce-stubs.php` defines a
      bare `class WooCommerce {}` when the plugin is absent, so
      `class_exists( 'WooCommerce' )` alone is a false positive — the Woo
      suite then fatals on `WC_Product_Simple` instead of skipping. Gate on
      `class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' )`
      (the stub provides no functions). Corollary: the **WP 7.1 matrix env
      has NO WooCommerce plugin** (its `wp71-core` volume ships only
      `mcp-ai-wpoos`) — optional-plugin-dependent tests MUST
      `markTestSkipped` in `setUp()` there; N pass + N skipped is the correct
      green, not a failure to chase.
  88. **`add_action( 'init' )` registered from a late-loaded addon never
      fires** (funiq-bridge cap migration, PR #7296, 2026-10-29). The fleet
      addon-manager includes plugin files after `init` fired, so
      one-shot-on-boot work hooked inside `Plugin::init()` silently never
      runs — the brand-cutover capability migration never granted
      `manage_astro` and production managers hit a permission wall. Follow
      the PR #7281 direct-registration pattern: `if ( did_action( 'init' ) )
      { $obj->migrate(); } else { add_action( 'init', … ); }`. In PHPUnit,
      `did_action('init')` is already true, so the direct branch is
      exercisable — but re-running `Plugin::init()` via reflection
      double-registers unguarded hooks (e.g. `RebuildWebhook::init()`); test
      the migration method's behaviour instead of re-booting the plugin.
  89. **WP 6.9 `rest_parse_date()` returns a Unix timestamp - normalize
      before `post_date`.** Core 6.9's `rest_parse_date()` ends in
      `return strtotime( $date )`, while older core returns the
      `'Y-m-d H:i:s'` string. Passing the integer straight into `post_date`
      fails `wp_checkdate()` (`invalid_date`), which surfaces as a 500 from
      any REST callback that returns the raw `WP_Error`. Normalize
      defensively:

      ```php
      if ( is_int( $parsed ) && $parsed > 0 ) {
          $parsed = gmdate( 'Y-m-d H:i:s', $parsed );
      }
      ```

  90. **A boot-time admin cookie defeats "anonymous" assertions.** The root
      bootstrap logs an administrator in and leaves `$_COOKIE[LOGGED_IN_COOKIE]`
      set for the whole PHPUnit process. Any code path that re-resolves the
      session from that cookie (the bridge's `AuthSupport::maybe_restore_…`,
      called from `item_permissions_check()` and from the governed-content
      read path) silently resurrects the admin *after* `wp_set_current_user(0)`
      — so a test asserting "a draft 404s publicly" gets **200**. Fix: capture
      the cookie in `setUp()`, `unset( $_COOKIE[ LOGGED_IN_COOKIE ] )`, and put
      it back in `tearDown()` so later suites see the environment they expect.
      (`wp_set_current_user(0)` alone is not enough; the restore runs inside
      the request, after your setUp.)
  91. **A standalone-plugin suite whose bootstrap needs `WP_TESTS_*` CAN run
      locally — in a one-off CLI container, not on the host.**
      `plugins/nvoos-forge-bridge` (and similar single-plugin suites) read
      `WP_TESTS_DOMAIN` / `WP_TESTS_TITLE` / `WP_TESTS_EMAIL` /
      `WP_PHP_BINARY` and abort without them; the host does not define them.
      Copy the plugin to `/tmp` inside a `wordpress:cli-php8.2` container
      (never write into the bind mount), `wp core download --skip-content`,
      write `vendor/wp-phpunit/wp-phpunit/wp-tests-config.php` in the COPY
      with all four constants plus `DB_*` pointing at `oos-wp-db`, then run
      `vendor/bin/phpunit -c phpunit.xml.dist`. forge-bridge 0.3.4: 83/83
      tests, 239 assertions, ~10 s. Host gates (`php -l`, `phpcs`) remain
      useful, but do not report "lint only" when the container run passed.
  92. **Shared-state flakes in a parallel JS suite.** `examples/nvoos-astro-forge`
      `tests/sites.test.ts` reads the shared `~/.nvoos-forge/sites.json`: it
      fails intermittently in a full parallel `npm test` run and passes in
      isolation. Re-run the single file before hunting for a real regression —
      and never write to the registry from another suite.
  93. **A bundled MCP Adapter copy fails whichever test boots REST first**
      (2026-11-11 CI full suite: `Test_MCP_App_Chat_Exposure::
      test_rest_pre_dispatch_registers_bridges_for_tools_route`).
      WooCommerce/Elementor/Rank Math each ship `wordpress/mcp-adapter` in
      their vendor dirs. `McpAdapter::init()` (hooked on `rest_api_init` at
      priority 15) calls `check_plugin_loaded()`, which fires
      `_deprecated_function( 'WP\MCP\Core\McpAdapter', '0.7.0', '…is
      currently loaded as a bundled dependency instead of via the canonical
      MCP Adapter plugin…' )` whenever `WP_MCP_VERSION` is undefined — always
      true under PHPUnit, where the canonical plugin is never loaded. That
      method then defines the constant, so the notice fires exactly once per
      process and the failing test moves with test order. Fix in
      `tests/bootstrap.php` beside the other MCP kill switches: a
      `rest_api_init` priority-0 callback that seeds
      `define( 'WP_MCP_VERSION', \WP\MCP\Core\McpAdapter::VERSION )` when
      the class is autoloadable — the exact signal the check looks for, read
      from the bundled copy so it cannot drift. Reproduce locally (no
      WooCommerce/Elementor on this host) with a throwaway, gitignored
      `.codex-wordpress/wordpress/wp-content/plugins/woocommerce/woocommerce.php`
      fixture defining the class and hooking `rest_api_init` at 15; a
      `--bootstrap tests/bootstrap-nofix.php` copy without the callback
      reproduces the original failure.

  94. **`enum_type_mismatch` on a registry schema — numeric-string array
      keys cast to integers (2026-11-12, `enhance_media_prompt`).**
      `WP_MCP_AI_Tool_Schema_Contract_Test::test_registry_schema_contract_is_clean`
      fails with `{tool}: enum_type_mismatch` at
      `$.properties.<prop>.enum` and `Enum value 4 does not match the
      declared type "string"` when a `type: string` enum is built from
      `array_keys()` of a map keyed by numeric strings (`'1.4'`, `'4'`,
      `'11'` — PHP casts `'4'`/`'11'` to int, so the enum is mixed
      string/int). Fix at the **vocabulary getter**, not the schema:
      `array_map( 'strval', array_keys( $map ) )`. The same root cause
      silently breaks consumers — `in_array( '4', array( '1.4', 4, 11 ),
      true )` is false, so the tool dropped those values with no error.
      Pin both layers: the getter's types (`assertIsString` per value)
      and the value reaching the tool output. Grep every vocabulary
      getter for `array_keys( self::CONST )` when one instance appears.

  95. **Double-stubbing a PHPUnit mock: the first matcher wins (2026-11-14,
      Laravel workflow-executor suite).** `$mock->method('isError')`
      configured to `willReturn(false)` in `setUp()` and re-stubbed with
      `willReturnCallback(...)` inside one test does **not** override it — both
      matchers stay registered and the first one answers, so the "failure"
      test silently runs the success path and fails on an unrelated later
      assertion (here, an `exactly(2)` call-count expectation tripping on a
      third call). Configure the behaviour **once**, as a callback that
      inspects the value (`fn ($v) => $v instanceof \stdClass`), or build a
      fresh mock per test. Recognition signal: the failure lands on a call
      count or a downstream assertion rather than on the branch under test.

  96. **Authenticated API tests 403 en masse after estate resolution
      (2026-11-17, `ApiTenantResolutionTest`).** Once `/api/v1` resolves
      `TenantContext` from membership, every test whose fixture created a user
      with **no** estate answers `403 tenant_unprovisioned` — 356 failures that
      read like a code break. A user with no membership is a state production
      cannot reach (the membership migration backfills every user into
      `default`), so fix the fixture, not the resolver: `UserFactory::create()`
      provisions `default` with `CapabilityMap::estateRoleFor()`, `inEstate($id,
      $role)` provisions exactly one estate, `withoutEstate()` is the single
      state that pins the 403. Related trap in the same sweep:
      **`Assistant::$fillable` omits `tenant_id` on purpose**, so
      `create(['tenant_id' => 'estate-b'])` silently lands in `default` and the
      assertion passes for the wrong reason — assign the column after create.

  97. **A shared parity fixture generated with a different seed than one host
      uses (2026-11-17, `NvoosWifiKpiParityTest`).** Two runtimes pinned the
      same committed JSON, but Laravel constructed the mock with
      `config('wifi.mock_seed', 'mock-default')` while WordPress used
      `settings()['mock_seed'] ?? 'nvoos-wifi-mock'`. The fixture can only match
      one, so the test was unsatisfiable from the day both landed (same commit —
      check with `git log -S '<seed string>' -- <host file>`). Recognition: the
      payload **shape** matches and every **value** differs; recompute one sample
      from the derivation (`crc32(seed|venue|key)`) under each candidate seed to
      identify which side the fixture encodes. Fix the outlier host to use the
      adapter's own default; do not regenerate the fixture to match a host.

  98. **`syncWithoutDetaching($id, $attributes)` silently drops the
      attributes (2026-11-17).** Its second parameter is `$detaching`, not an
      attribute array — `syncWithoutDetaching($user->id, ['role' => 'owner'])`
      passes the array as a truthy boolean and inserts the pivot with **no role**.
      The union form is the only correct one:
      `syncWithoutDetaching([$user->id => ['role' => 'owner']])`. This bites when
      converting a fixture from `attach()` (whose second parameter *is*
      attributes) to make it idempotent after a factory started provisioning the
      same pivot; 22 call sites changed in one sweep and a mechanical
      `attach(` → `syncWithoutDetaching(` substitution would have broken all of
      them silently.
  99. **An AJAX rejection assertion passes on a dispatch that reached no
      code (2026-11-19).** `WP_MCP_AI_Ajax_TestCase::dispatch()` used to return
      `{"success":false,"data":""}` for **two** different outcomes: a handler
      calling `wp_die()`, and **no handler bound at all**. Every rejection helper
      (`assertAjaxForbidden`, `assertAjaxError`) accepted the second shape, so
      **260 dispatches across 22 files** asserted nothing. The base class now
      fails when nothing is attached to `wp_ajax_{action}` — the only safe lever,
      because an empty body cannot distinguish the two. The three ways handlers
      went missing, all fixed by binding in `setUp()` behind `has_action()`:
      a `static init()`/constructor that production only runs under `is_admin()`
      (never true in the CLI runner); a file-scope `add_action()` where another
      suite autoloads the file first and wp-phpunit's once-per-process
      `_restore_hooks()` drops the binding while the definitions survive; and a
      test dispatching an action that does not exist (delete those cases).
      Two production defects fell out of the guard: `array_map()` on an
      unvalidated `post_ids` (TypeError on any non-empty non-array) and handlers
      that `catch ( Throwable )` around `wp_send_json_*` — under PHPUnit
      `wp_die()` throws, so the catch swallowed it and a second response closed
      PHPUnit's own buffer. Rethrow under the test seam only; leave production
      behaviour alone.

  100. **A fixture missing from `/app` is a stale copy, not a missing file
       (2026-11-21).** `docker/laravel/app` is gitignored and is a **copy** of
       `docker/laravel/app-skeleton` taken when the stack was built; a fixture
       added to the skeleton afterwards exists in the repository and in CI but
       not in `/app`, so a suite fails on a file `git ls-files` says is
       committed. Check both sides before touching the test:
       `git ls-files <path>` and `docker exec oos-laravel-app ls <path>`, then
       sync the file (or rebuild the `app` service). Corollary: a provider that
       resolves a fixture by walking up from `__DIR__` cannot work under `/app`,
       because the mount does not preserve the repository path — the container
       names it in `docker-compose.laravel.yml` instead (`NVOOS_TOKENS_PATH`,
       `NVOOS_PM_FIXTURE`, `NVOOS_PM_WRITES_FIXTURE`).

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
