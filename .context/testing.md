# NV oOS Testing Patterns

> **GSD Context File** — Load this when writing or reviewing PHPUnit tests.
> Last reviewed: December 22, 2026 (v1.2.40 — robotics-math toolkit suites, docs-hub 0.17.2 link tests, media-worker-py pytest, base+pro init).
> **New in v1.2.40:** robotics-math toolkit adds `addons/pro/tests/test-robotics-math-{presets,services,toolkit-toggle}.php`, `tests/basepro/test-basepro-robotics-math-init.php`, the standalone smoke harness (`tests/pro/tools/robotics-math/smoke-run.php`) and the 20-fixture oracle catalog (`tests/fixtures/robotics-math/worked-examples.json`); `tests/test-section-tools.php` bumps the toolkit memory-requirement count to 41. Docs Hub 0.17.2 adds SPA link-resolution cases + indexer/renderer cases; the Python media-worker sidecar has 35 pytest cases (`addons/media-worker-py/tests/`). `tests/fleet-operator/test-fleet-operator.php` covers the unblocked operator loop; `tests/test-knowledge-base-facts-sync.php` chains the KB tool count to the README (~1,884). Full Docker PHPUnit was not run in this pass.
> **New in v1.2.39:** the 2026.12.20 catalog refresh updates `tests/test-model-catalog.php`, `test-model-config.php` (chat-only `get_models_by_provider()` default), `test-cost-calculator.php`, `test-usage-tracker.php`, `test-admin-settings.php`, `test-model-pricing-checker.php`, `test-model-rate-limits-cct.php`, `test-tool-token-limits.php`, `test-gdacs-tool.php`. New `tests/test-check-content-html.php` covers `bin/check-content-html.php`. Docs Hub adds `src/__tests__/brand.test.tsx`, `sidebar.test.tsx` and `tests/test-brand.php`; the toolkit MCP server rate-limit test is de-flaked (#9055). Full Docker PHPUnit was not run in this pass.
> **New in v1.2.38:** `tests/test-unsloth-*.php` (11 base suites: client, admin AJAX, diagnostics, model config, onboarding probe, provider client, provider lists, router, security, settings) with fixtures under `tests/fixtures/unsloth/`, `tests/js/admin-settings-unsloth.test.js` (Jest), embedded addon suites (`test-embedded-unsloth-backend.php`, `test-embedded-unsloth-routing.php`, `test-embedded-abilities-unsloth.php`), `lib/core` Unsloth/Cost tests and Laravel/Craft `SettingsStoreUnslothTest`. Docs Hub 0.13.0 adds 58 suites / 502 tests (editor REST, GitHub PR, analytics, events, feedback, frontmatter, lint, media, revisions, router, search indexer, visibility, writer, …). `tests/test-graphic-editor-plus.php` grows to 58 tests (25-box grid, ladder, roles, anchor policy, background/separation). Media Studio adds 4 tests (pipeline overwrite ×2, export reference ×1, manifest user-scope ×1; 126 total). `tests/test-knowledge-base-facts-sync.php` now asserts **19** AI providers. Flowhub suites clean up with `self::commit_transaction()` and share `tests/fixtures/flowhub/wp-cli-stub.php`.
> **New in v1.2.37:** `tests/acp/test-acp-principal.php`, `tests/acp/test-acp-session-store.php` and `tests/acp/test-acp-transcript-projector.php` are new; `tests/acp/test-acp-session-manager.php` covers table survival across `wp_cache_flush()`, legacy transient migration and 31-day expiry; `tests/bootstrap.php` installs the ACP sessions table for PHPUnit (helper `tests/helpers/class-wp-mcp-ai-test-acp-cct-handler.php`). Robotics Training adds `tests/basepro/test-basepro-robotics-training-init.php`, extends `tests/test-section-tools.php` and ships the standalone smoke harness `tests/pro/tools/robotics-training/smoke-run.php` (103 checks, excluded from PHPUnit discovery in `phpunit.xml.dist`). Flowhub Order Ahead adds the `tests/test-flowhub-*.php` suites (oauth, order-ahead client, payload, service, scheduler, settings, store, CLI, tools, postback controller, logger redaction) and fixtures under `tests/fixtures/flowhub/` (including the shared `wp-cli-stub.php`). Laravel `AcpPersistenceTest` covers migration/store/projection/reconcile/prune.
> **New in v1.2.31:** `tests/test-seed-guard.php` (10 tests), `tests/test-team-seeder-idempotent.php` (5), and two new cases in `tests/test-task-plan-seeder.php` cover the lock, the gate, the ceiling, the `notoptions` re-read, slug upsert and a held lock. The Pro CRM set adds `test-crm-business-profile*`, `test-crm-import-gate`, `test-crm-lineage`, `test-crm-suppression` and `test-crm-deliverability`.
> **New in v1.2.30:** `lib/core` Frappe suites are **119 tests / 711 assertions**; the OpenAI facade suite is **87 tests / 528 assertions** plus **21 shared contract vectors** (`lib/core/tests/fixtures/openai/chat-contract-cases.json`) and the zero-dependency `bin/openai-contract-smoke.mjs` live check. The Pro reservation set is **49 tests / 179 assertions** (hold ledger, service, REST, JetFormBuilder sync engine and reservation action) and runs in the Docker WP environment. The Complete Console gains `route-parity.test.tsx` (reads the shell source through Vite `?raw`), `scripts/check-budgets.mjs`, a 43-route nav sweep and five-route axe scans. The Frappe bridge runs **36 Python / 33 frontend unit** tests, a 13-check `bench-acceptance.sh`, and Playwright `harness` (4/4) + `bench` (7/7) lanes; the ERPNext facade has 19 unit tests plus `test_http.py` against a stub upstream. The PHPUnit suite is green again (the JetAppointment stub is excluded from testsuite discovery, the reservation REST setup registers through the real hook, and discovery/route/manifest/preset failures are repaired), and the window's test files are back inside the WPCS budget.
> **New in v1.2.29:** new WordPress Places coverage — `tests/test-places-store.php` (32 tests), `test-places-providers.php` (44), `test-places-provider-parity.php`, `test-places-sync-service.php`, `test-places-tos-invariants.php` (5) and `test-places-tool-catalog-parity.php` (a both-direction 13-slug contract) — **107 tests / 521 assertions** for the Places set. `lib/core` gains Places, policy, eval and audit unit suites (`Application/Places`, `Application/Tool/ClaimPolicyGuard`, `Domain/Service/{Policy,Eval,Audit}`), and the Laravel adapter's `PlacesStoreTest` (10 cases) runs in the 804-test suite. `tests/measurement/test-eval-dataset-schema.php` (9 tests) pins the three `dbDelta` tables (idempotent install, stale-version reinstall, the unique `(dataset_id, item_hash)` constraint, archive, teardown), and `test-eval-dataset-repository.php` (15 tests) pins the E2-6 repository — manifest-without-items refusal, tampered `content_hash` refusal, unpinned-run refusal, run-id reuse refusal, archive-vs-delete semantics and run listing; the measurement suite is **233 tests / 906 assertions**. **Media worker lane:** `npm test` is `node --test`; the opt-in Kitesurf integration suite needs `KITESURF_TEST_ENDPOINT` (it skips cleanly unset), `scripts/probe-kitesurf.mjs` is a release check rather than part of `npm test`, and `src/utils/integrate.test.js` fails locally only when `node_modules` is partial (no `nerdamer`).
> **Post-window (#8644–#8675):** enforcement suites — `tests/security/test-audit-chain.php` (tamper-at-sequence, export-manifest signature, archive-not-delete, external-writer dead letter), `test-db-policy-guard.php`, `test-policy-negative-matrix.php` (the twelve cases: 10 REST + 2 DB, asserting exactly one decision per case), `tests/rest/test-rest-policy-gate.php` (9 cases incl. identical denials for two object ids), and the Pro DB package's `TenantScopeTest` (same fixture on pgsql/mysql/mariadb, identical SQL + bindings) plus `tests/database/postgres/TenantNegativeTest.php` (skips without `NVOOS_TEST_PGSQL_DSN`). Measurement adds `test-eval-item-importer.php` (10), `test-eval-langsmith-client.php` (6), `test-eval-pii-scrubber.php` (6), `test-eval-review-queue.php` (10), `test-eval-matrix-runner.php` (7/50) and `test-eval-smoke-repeats.php` (6); the measurement suite reached **255 tests / 977 assertions** before the matrix/review/smoke additions. `lib/core` adds `ClaimNormalizerTest` (14 new; 32-test policy suite) and `WilsonIntervalTest` (12/31). The Python client runs **51 tests** for `TokenProvider` and **70** with the trace suite (15 trace + 4 example); the gateway runs `evaluator.test.js` (11) and `jwt.test.js` (13). Cognition adds Rust **347 lib / 19 pipeline / 7 IPC**, `npm run test:model` (10 view-model tests) and `npm run check:builder-types`; the Playwright builder spec is committed but could not run on the reference machine (Chromium loopback blocked), so the paths were verified over CDP.
> **New in v1.2.28:** the ML suites are the largest addition — `lib/core` unit tests for the estimators and services (`Domain/Ml`, `Application/Ml`, `Infrastructure/Ml`), `lib/laravel-adapter` store/tenant/checksum/job/policy/command tests (**794 tests / 4,098 assertions**), and Pro `test-ml-tools.php`, `test-ml-promotion-gate.php`, `test-ml-outcome-trainer.php`, `test-ml-crm-provider.php`, `test-ml-harness.php` and `test-inventory-forecast-model.php` (**38 tests / 196 assertions** in the full ML suite). `phpunit.xml.dist` excludes the `class-wp-mcp-ai-test-counting-model-store.php` fixture from discovery (it is required from `test-ml-tools.php`). New non-ML coverage: `tests/test-queue-worker-normalize.php` (both envelope generations and the wrapped ML request) and a `rest_do_request` regression for the `floatval` sanitizer fatal. The Pro coverage manifest regenerates to **1,432** Pro / **331** base tool classes.
> **New in v1.2.27:** new and expanded suites — `tests/test-agentic-loop-time-budget.php` (budget stop, orphan-strip, notice), `tests/test-gmail-search-query.php` (empty query, scopes, noise filter, `inbox_and_sent`), `tests/test-search-gmail-tool.php`, `tests/test-gmail-read-tools.php`, `tests/test-get-gmail-threads-tool.php`, and the Pro schedule manager's lease/heartbeat cases (105 tests / 316 assertions). **Cross-language contract:** the TS and Python `nvoos-mcp-client` packages run the **same JSON conformance vectors** (`packages/nvoos-mcp-client*/test/`), and `sync-vectors.py --check` fails on drift; the TS package runs them over `node --test` deliberately (no devDependency, no lockfile). `lib/core`'s deadline tests live beside the orchestrator. `bin/check-npm-parity.php` is a new non-PHPUnit gate over package metadata.
> **New in v1.2.26:** **`lib/forms-core`** runs its own PHPUnit suite in the `lib-suites` matrix and pins the gate contract with `tests/fixtures/verdicts.php` (the source the Forge controller is asserted against via `bin/render-verdict-matrix.php`) — when you change a gate, change the fixture in the same commit or the parity test fails on purpose. Two new gates run outside PHPUnit: **`composer run quality:commit-identity`** (`bin/check-commit-identity.sh`, also the `Commit Identity` workflow) rejects placeholder authors, committers and `Co-authored-by` trailers, and **`composer run quality:wporg-compliance`** (`.github/scripts/check-wporg-compliance.php`) gates the wp.org artifact on licence machinery and rendered upsell copy. The Astro Bridge gate suite (`tests/phpunit/REST/TestFormsController.php`) covers the trusted-proxy chain, cross-site rejection, retry signalling and idempotent replay. The WPCS budget no longer counts unfixable warnings.
> **New in v1.2.23:** the style gate is a **ratchet** — `.github/phpcs-budget.json` is the committed budget and `bin/phpcs-ratchet.php` enforces five rules: no scope over its errors or warnings, no stale slack (a scope more than `tolerance` = 25 under budget fails, so an improvement must be recorded in the same PR), named sources carry their own budgets, `--update` refuses to raise one without `--allow-increase`, and `noise` is the run-to-run allowance on the over-budget side. The old gate allowed ten errors per changed file against a hardcoded baseline that nothing moved, which is why the tree reached ~3,000 errors / ~5,700 warnings while every PR passed. New CI: `lib-suites.yml` (shared packages), `media-worker-tests.yml` (worker image/pdf/video routes, incl. eight hostile filenames), the capability-flag catalogue gate and the parity inventory gate. Envelope assertions now expect `WP_Error` (canonical-envelope class closed tree-wide, including CRM and `check_tool_compliance`), and the AJAX base class still fails an unbound dispatch — bind handlers in `setUp()`.
> **New in v1.2.22:** `WP_MCP_AI_Ajax_TestCase::dispatch()` now **fails when nothing is attached to `wp_ajax_{action}`**. It previously returned `{"success":false,"data":""}` both for a rejection and for a missing handler, so a rejection assertion could pass on a dispatch that reached no code — 260 such dispatches existed across 22 files. Bind handlers in `setUp()` behind `has_action()`, never rely on a `static init()` that only runs under `is_admin()` (never true in the CLI runner) or on another suite's file-scope `add_action()` (wp-phpunit restores hooks once per process, so the binding disappears while the class definition survives).
> **New in v1.2.21:** `tests/support` is excluded from PHPUnit discovery (#7693) and the local runner takes an explicit file list (#7701); phpcs/phpcbf still need `php -d memory_limit=1G` in `oos-wp`. `lib/core` now has a **PSR-12 style gate** (`phpcs-laravel.xml.dist` covers `lib/core/src` + `lib/core/tests`; 799 files 0/0 after the 533-file reformat) — a GPL SPDX header under the MIT tree still fails the licence boundary. New suites: harness corpora (retrieval/citation/reasoning/self-refine/router/guardrail), the tool-readiness audit (`bin/audit-tool-readiness.php` + the `Tool Readiness` CI job), classroom/ECA ports, PM read/write parity fixtures, and shared MCP handshake/OAuth/envelope parity tests. The Laravel app-suite baseline lives in the laravel-runtime skill.
> **New in v1.2.20:** **corpus-first suites** — the OKF parser (19 cases) and reader (36 cases) corpora replay in plain PHP, with a **differential** test asserting `lib/core` == WordPress on every fixture (`test-okf-parser-differential.php`). **Toolkit contract suite** — `ToolkitContractTest` drives every shipped manifest through catalogue, settings, lifecycle, dashboard, duplicates and import on Laravel, and the WordPress routes are compared against the committed Laravel fixtures with a recursive keys-and-types rule. **Project-management** write/read parity, bulk-import dry-run and profession write round-trip suites. **Gates:** PSR-12 over the Laravel trees, the `lib/core` PHPStan baseline cleared, a contract-fixture harness + app CI, and a schema-version gate in `nvoos:doctor`. `npm run validate:skills` (in `examples/nvoos-service-exchange`) is the skill-frontmatter/description-budget gate (92 skills / 47,759 B at v1.2.20).
> **New in v1.2.19:** no new gates, but three drift surfaces to know. **Bundled MCP Adapter deprecation (pattern 93, #7579)** — `tests/bootstrap.php` seeds `WP_MCP_VERSION` from the bundled copy's own `VERSION` const at `rest_api_init` priority 0; WooCommerce/Elementor/Rank Math each vendor `wordpress/mcp-adapter`, whose `init()` (priority 15) fires `_deprecated_function()` once per process when the constant is undefined, failing whichever test boots REST first. **AJAX coverage audit (#7533)** — the inventory is now **351 handlers (139 base / 212 Pro)**, 285 covered with 69 allow-listed; `bin/audit-ajax-handlers.php` normalises path separators (Pro handlers previously collapsed to `Base 347 / Pro 0` on Windows) and prunes `vendor/`/`node_modules/`. **Two new suites are not yet wired into a CI job** — `tests/test-rest-triggers-webhook.php` (#7571, the fail-closed `503 trigger_not_configured` + `401 invalid_signature` paths) and `addons/pro/tests/tools/outbound-booking/test-oa-booking.php` (the draft-link `invalid_link` case) were flagged by the PR as unpicked. Also note `tests/test-client-ip.php` (#7570) and the order-independence regression in `test-tool-presets-auto-select.php` (#7534 — `build_tool_index()` is now keyed by the normalised tool set).
> **New in v1.2.18:** the typed-engine + contract gates — `lib/core` gains `Option`/`ToolResult` container suites, `AbstractToolHelpers` and `TypedExecution` (8 new tests) while `test_registry_schema_contract_is_clean` audits **446 tools** on every run (a failure is a contract break, not a flake); `tests/test-knowledge-base-facts-sync.php` gates the shipped KB facts (version stamp, product name, 19 providers, tool-count line) across the canonical files and their Content Graph mirrors. Proposal 129 adds **471 tests / 6,781 assertions** on WP 6.9 (77/216 on WP 7.1) across ten new CRM test files plus the adjacent OA suites (settings, weekly-tests, angle-cpt, engine, outbox, booking, templates, tools) and `test-crm-toolkit.php`; `test-tool-presets-auto-select.php` covers #7490. Forge rounds ride the unit + e2e suites; the Cognition memory layer adds 228 lines of Rust tests.
> **New in v1.2.17:** the bridge wave — `TestCheckoutController` + `TestCartController` (19 tests / 87 assertions incl. the canned WAF-shape regression) growing to **171/171** on WP 6.9 + WP 7.1 (#7433); `TestNativeCatalogMigrator` + `TestWooProductSource` + `TestSettingsPage` (25 tests / 115 assertions, Woo-loaded matrix, #7442); the bridge addon phpcs **0/0 on 53 files** (#7415). The November model sweep **554 tests, 0 failures** (#7416) + #7440's 7-suite drift fix (69 tests / 454 assertions each on 6.9 + 7.1). spa-v2 **483/483** (#7412); the astro app vitest **368/368** + Playwright **75/75** + `astro check` 0 errors (#7428/#7437); forge 215 unit / 20 e2e (#7396); dictate cargo **161** with `--features document` (#7439/#7441); the #7419 flaky token-tracking cost-summary fix. CI lesson: never pipe a validation gate through `grep`/`head` — the exit code is masked and real failures ship (the #7435 className blocker; recorded in the git-ops skill).
> **New in v1.2.15:** the Forge exit-gate e2e (fixture → scaffold → `npm install` → `astro check` + `astro build` → HTML asserts: XSS vectors dead, SEO surfaces wired — `examples/nvoos-astro-forge/tests/forge-e2e.test.ts`, CI `astro-forge.yml`); the forge-bridge standalone suite (`plugins/nvoos-forge-bridge/tests/` — 23 tests / 60 assertions on WP 6.9 AND WP 7.1, own `phpunit-forge-bridge.yml` workflow); the NDS DTCG importer suite (`addons/nvoos-design-system/tests/test-dtcg-importer.php` — 10 tests) + the rebrand-loop Playwright spec (#7322); the gateway PKCE harness (`addons/mcp-gateway/src/oauth/pkce-e2e.test.js` — 7 tests; the full OAuth group 27/27, run with `--test-concurrency=1`); the MCP bridge hermetic node:test suite (28/28 incl. 8 session tests + 6 Accept/SSE relay tests, #7328); the storefront vitest suites (`examples/nvoos-astro-velocity` 194→197→…, `addons/nvoos-astro-bridge` 17/17 after the zod 3→4 migration, #7311); the site-title SPA config test (`addons/pro/tests/test-pro-spa-shortcode.php` — `test_build_includes_site_name`, #7321); the spa-v2 Records suites (468/468, #7330) + the velocity console suite (95/95, #7327). WP 6.9, 62 + 10 Woo-skips on WP 7.1) adds `TestRestCookieAuth` (11 tests — the forced-logout `$current_user`-global + `$wp_rest_auth_cookie` simulation pattern, skill pattern 89) and the camelCase `canManage`/`adminUrl` drift fix in `TestCommerceContractExtensions`. Base/Pro: `tests/test-commerce-settings-subtabs.php` (8 — the #7262 subtab wave) and `tests/test-frontend-asset-leak-guards.php` (all three guards, negative + positive paths).
> **New in v1.2.13:** #7247 (Proposal 091) adds `tests/test-workflow-dsl.php` (315 lines — codec/validation/redaction/canonicalization/legacy gate), `tests/test-prompt-versions.php`, `tests/test-annotation-store.php`, `tests/test-fallback-chain-meta.php`, `tests/test-genai-spans.php`, `tests/test-otlp-exporter.php`, `addons/pro/tests/test-pro-workflow-dsl-bridge.php`, and `addons/pro/tests/test-export-annotation-dataset-tool.php` (SPA 455 vitest + 24 workflow/dashboards/annotation REST tests in the grouped run). #7257 adds `tests/test-breeze-cache-integration.php` (4/4) + `tests/test-rest-chat-controller.php` extended for `session/me` (27/27). #7244 extends `tests/test-drive-read-tools.php` (5 fallback tests — single/ambiguous/disabled/settings-priority/literal `settings`). #7240/#7242 extend `addons/pro/tests/test-remote-sites-admin.php` (bare-URL routing + the `%26oauth_handler%3D…` encoding pin; 52 + 102 tests on WP 6.9 + 7.1). #7258 adds `addons/pro/tests/test-google-drive-assistant-scoping.php` (11) + `addons/pro/tests/test-remote-connections-assistant-scoping.php` (22 — 188/188 + 165/165 on WP 6.9 and WP 7.1). #7251 pins `tests/test-site-creator-tools.php` (16/16 — the OTLP denial even for an admin). #7256 regenerates both coverage manifests (Pro gains `wp-mcp-ai-tool-export-annotation-dataset`). #7253 clears the `lint:js` gate (14 + 5 `no-var` fixes in the Proposal 091 admin JS). The `mcp-ai-wpoos-test-suite` skill moves to **85** patterns (#7251's pattern 85: `factory()->post->create()` with an unregistered CPT returns `WP_Error` → `TypeError` inside typed signatures; use plain `wp_insert_post`).
> **New in v1.2.11:** #7189 extends `tests/rest-api/test-rest-console-bridges.php` (2 → 7 tests) with eager-include data-provider pins (the test bootstrap's Pro fallback autoloader otherwise masks the front-end bridge bug class) + end-to-end catalogue and command-center contract tests. #7197 adds `tests/rest-api/test-rest-cache-control.php` (5 tests) + the features header test (10 tests / 29 assertions on WP 6.9 + 7.1). #7199 adds `tests/rest/test-sse-stream-offload.php` (9 tests / 43 assertions — deadline decision, pre-tool offload, fast-turn no-offload, snapshot round-trip, missing-snapshot terminal failure, worker resume + frame buffer + notifier). #7191 adds `tests/test-profession-reseeding.php` (15/15) + an AJAX healing e2e (ballooned DB → Update → exact KB count). #7201 repairs eleven risky tests (dispatcher subscriber detach, cleanup-cron direct call, Excel schema-walk visit counters, media-template paths, JetEngine list-shape assertions) — 68 tests / 209 assertions on WP 6.9 + 7.1. The `mcp-ai-wpoos-test-suite` skill moves to **79** patterns (75: the eager-include fallback-autoloader mask; 76–79: init-time `wp_insert_post` → null `$wp_rewrite`, wp-phpunit `_delete_all_posts()` boot wiping, queue-worker failure contract, PHPUnit 11 wp-phpunit doc-comment noise).
> **New in v1.2.10:** #7184 pins the blueprints REST surface (`tests/rest-api/test-rest-blueprints.php`, 11 tests / 103 assertions — the admin-context class gating fix) + the cost/analytics/command-center REST surfaces (17 tests) + the loading → loaded transitions on the four hook-order pages (SPA vitest). #7185 adds `tests/test-chat-transcript-storage-bytes.php` (3 tests: envelope carries the repository figure, defaults to 0 without the repository method, repository returns 0 when the table is unavailable) + the `useTranscripts` storageBytes parsing/fallback cases. No new numbered test-suite patterns — the `run-tests-docker.sh` silent `dump-autoload` fallback + host-side recovery is documented in the `mcp-ai-wpoos-test-suite` skill (stays at 74 patterns).
> **New in v1.2.9:** the Complete console REST registration fix — `tests/rest-api/test-rest-console-bridges.php` (2 tests / 9 assertions) pins that the six Proposal 084 console bridges (ops overview, workflow-presets, workflow-builder node exec, records, dashboards, media-cc) boot from the context-free `rest_console_bridges` registry module and register on `rest_api_init` without an admin context (they previously lived in the admin-gated `wp_mcp_ai_pro_load_admin_sections()` and 404'd the whole console on front-end REST). Also: `phpunit.xml.dist` dropped its no-op `<source><exclude>` directories — PHPUnit 11's SourceMapper walks every exclude fully, and the `examples/nvoos-dictate/src-tauri` Rust `target/` (70 GB+) made suite startup hang on bind-mounted worktrees. And the first full-suite CI run in weeks surfaced 26 pre-existing order-dependent failures, fixed by two test-isolation corrections: `tests/rest-api/test-rest-settings-schema.php` now snapshots/restores the boot-time settings sections instead of gutting the static registry, and `tests/test-chat-transcript-logging.php` enables the `enable_debug_logging` gate and resets the settings cache after `update_option()` (11-suite CI-order batch re-verified 61/61, 1,041 assertions). The `mcp-ai-wpoos-test-suite` skill moves to **74** patterns (72: source-exclude walk hangs; 73: static-registry leak via `tearDown` unregister; 74: debug-log gate + settings static cache).
> **New in v1.2.5:** #7026 — the GTmetrix toolkit ships a standalone `smoke-run.php` oracle (41/41) + `addons/pro/tests/` PHPUnit (34/34, 233 assertions on WP 6.9 with the WPCode test plugin) + the `test-tool-registry-coverage` + `test-pro-workflow-presets` + `test-pro-schedule-presets` CI gates. #7032 — five new F&B Phase 9 suites (`test-fnb-native-storage.php`, `test-fnb-pr-workflow.php` (Appendix A8), `test-fnb-cpt-parity.php` (9,000+ row lossless import), `test-fnb-blueprints.php`, `test-fnb-admin-menu-registration.php`) — 39 tests / 431+ assertions — plus the oracle, QMS regression, toolkit-toggle, and basepro init-gate pins. #7029 — `test-fnb-settings-page-registration.php` + `tests/basepro/test-basepro-fnb-init.php` 19/19. #7033 — the seeder shares the CLI semantics (no new standalone suite). #7035/#7036 — `test-tool-id-handoff-contract.php` + `test-section-tools.php` (36/36; toolkit count 36 → 37) + the regenerated Pro coverage manifest. The `mcp-ai-wpoos-test-suite` skill stays at **71** patterns.
> **New in v1.2.4:** #7007 — `tests/test-tool-schema-auditor.php` + `tests/rest/test-mcp-schema-hardening.php` + `tests/mcp-apps/test-mcp-app-cache-freshness.php` (36 new tests: auditor units, tools/list + tools/call quirk suite, cache-freshness suites) + 57 regression tests — green on WP 6.9 and WP 7.1. #7008 — `addons/pro/tests/test-model-foundry-governance.php` (16) + `test-model-foundry-exporters.php` (17) — 33/33 (156 assertions) on WP 6.9 + WP 7.1.3; #7005 — `tests/test-tool-create-chart-fence.php` 9/9 + registry/coverage smoke 19+6 (3,700+ assertions) + preset/onboarding/default-assistant batches 57/57 + the JS conformance fixtures byte-identical across `tests/js/`, spa-v2, and chat-spa suites (base jest 1047/1048 with 1 pre-existing unrelated failure). #7010 — new `tests/test-fnb-toolkit-toggle.php` modeled on the regulatory-toolkit checkbox suite + `tests/test-section-tools.php` toolkit count 35 → 36 — 38/38. #6998 — CG plugin Integration 27/27 + SPA vitest 152/152 (4 new knowledge-graph page tests). The `mcp-ai-wpoos-test-suite` skill moves to **71** patterns (the #7008 in-window bump: pattern 71 + the WP 7.1 core-rebuild recipe).
> **New in v1.2.3:** #6986 — new `tests/security/test-cors-guard.php` (20 tests: site/star modes, allowlist echo, credentials-off fallback, preflight, route-prefix scoping, the `wp_mcp_ai_cors_allow_origin` override) + 138 related REST/security tests. #6990 — 4 tests in `tests/test-rest-chat-controller.php` (nonce re-bind under a neutralised session; credential accepted/rejected/assistant-scoped) + 6 in `tests/rest/test-rest-approval-controller.php` (credential list/get scoping + rejection paths) — 38/38 on WP 7.1.3 + WP 7.2-alpha. #6991 — 4 new tests in `tests/test-pro-schedule-manager.php` (multi-recipient create comma + semicolon, single-address unchanged, invalid-in-list rejected, multi-recipient update) with the 4-file batch at 136/136 on WP 6.9 + 7.1.2; **the OI-4 pagination-fields fixture accumulation is FIXED** (the `setUp()` reorder runs `bootstrap_rest_controller()` before fixtures — test-suite pattern #21 — `tests/test-rest-assistants-pagination-fields.php` 10/10 on both WP 6.9 and WP 7.1.2 with Elementor loaded; #6975 items 1–2 remain open). #6993 — 29 + 10 PHPUnit tests (CORS guard, assistant directory, transcripts suites) + the full live auth matrix. No new test-writing patterns — the `mcp-ai-wpoos-test-suite` skill stays at **69** patterns.
> **New in v1.2.2:** #6977 — the chat-profile suites: `tests/test-chat-profile.php` (26 — domain matrix, registry policy, resolution chain, escalation logging, persistence), `tests/security/test-chat-profile-gate.php` (15 — enforcement, envelope shape, audit events, hook precedence), `tests/rest/test-chat-profile-controller.php` (13 — caps, downgrade/upgrade policy, validation, disabled-feature gating) — 49/49 on WP 6.9 + WP 7.1 (per the PR; the suite files carry 26+15+13). #6982 — `tests/pro/tools/food-beverage/validate-assistant-packs.php` (standalone, no WP: 4/4 packs valid) + `test-assistant-portability` + `test-rest-assistant-portability` + the fnb oracle at 45/192 on both WP versions. #6974 — `test-rest-assistant-directory.php` + `test-pro-spa-shortcode.php` 26/26 on WP 6.9 + 7.1 + SPA vitest 141/141; #6976 — vitest 148 passing + `use-storage-usage.test.ts`. #6980 — CG-AI platform `test-agents.php` 15/110 (monolith) + 15/111 (standalone). #6981 — `test-league-oauth2-no-approval-prompt` + `test-google-calendar-foundation` 42/270 + CG platform `test-google-scopes`/`test-google-credentials` 31/85. #6978 — `test-fnb-metrics-oracle.php` 11/80 (key-name + float-delta drift — engine values match the workbook; lessons encoded in the toolkit-creation skill). The `mcp-ai-wpoos-test-suite` skill gains **pattern 69** (the #6980 guest read-only chat-profile prompt-hint polluting raw pass-through filter-chain assertions). **The pagination-fields fixture accumulation listed below is FIXED in v1.2.3 by #6991 (see the v1.2.3 line — the OI-4 entry is closed).**
> **New in v1.2.1:** #6962 — the F&B toolkit ships a **20/20 Check-totals oracle smoke harness** (`addons/pro/includes/tools/food-beverage/smoke-run.php`, standalone, no WP) over 18 fixture CSVs + a 243-value `expected-values.php` oracle, with the WP_UnitTestCase twin (`test-fnb-metrics-oracle.php`) ready for the Docker loop. #6956 — `tests/test-tool-mcp-server-info.php` **9/9 (47 assertions)** on WP 6.9 + WP 7.1, with the adjacent preset-accounting/registry/MCP-tools/list regressions at 35/35 (5,805/5,672 assertions); the identity payload's no-secret shape is asserted (no `admin_email`, no tokens). #6963 — the docs-hub checkout suite `test-checkout.php` **17/17** on WP 6.9 + WP 7.1 (full docs-hub folder 137 tests / 6,942 assertions, 3 warnings + 16 deprecations pre-existing); PCP gate via `bin/run-docs-hub-plugin-check.sh` PASS. #6964 — the docs-hub tools suite **32 tests / 105 assertions** on WP 6.9 + 7.1 plus `test-tool-registry-coverage.php` + `test-document-generation-toolkit.php` 40/3,343. #6959 — content-graph 1.0.9: Unit 154/725 + Integration 18/57, PCP exit 0 (0 ERRORs / 161 WARNINGs). #6954 — `test-skill-catalogue.php` **17/17 (59 assertions)** (4 new: token header, settings fallback, rate-limit stop, sidecar install). #6961 — `test-elementor-widget-registration-error-handling.php` gains `test_widget_class_checks_disable_autoloading()`. The `mcp-ai-wpoos-test-suite` skill stays at **68** patterns (the #6960 in-window bump).
> **New in v1.1.99 (light window):** #6952 — the two SPA addons ship vitest suites (toolkit-shell **31/31**, schedule-anything-spa **23/23** on a shared vitest + jsdom + Testing Library stack with Radix polyfills; three bugs caught pre-ship: zod `0`-coercion, RHF resolver-identity churn, Kanban nested-interactive a11y). #6945 — the gateway suite **58/58** (13 JWT unit tests with real RSA/EC keys, tampered signatures, wrong iss/aud, expiry, alg:none, JWKS rotation refetch + outage, cache TTL; 7 full-app integration tests; config parsing). #6941 — worker status tests **46/46** (14 new: config parsing, seeding, loop behavior, failure resilience, a full `unknown → operational → major_outage → recovered` integration). #6939 — `tests/test-gmail-read-tools.php` **27/27** (102 assertions: empty-part fallback, `no_text_parts`, `message/rfc822` recovery, base64 decoding, `body_empty_reason`). #6938 — `tests/test-skill-catalogue.php` **13/13** + the CG Pro service test 9/9 in both monolith and standalone matrices. #6946 — Playground CLI repro + verify (`npx @wp-playground/cli@3.1.54 run-blueprint`, wp.org plugin resource, `activate: false`). The `mcp-ai-wpoos-test-suite` skill moves to **67** patterns (67: helper/stub files in a `suffix=".php"`-scanned test dir must be excluded).
> **New in v1.1.98 (light window):** #6933 — `php -l` clean, project `phpcs` 0 errors/warnings, `PHPCompatibilityWP` 7.4–8.3 clean, and the toolkit-filter logic simulated over all 53 toolkit dirs for fresh and partially-enabled settings states (no new PHPUnit suites — the gating is exercised by simulation, not tests). #6931 — all 17 trees pass `npm ci --dry-run` after regen, plus a post-sweep lockfile scan proving only the 28 deferred copies remain below their patched versions. #6927 — workflow YAML validated with `npx js-yaml` and the version-guard comparisons exercised locally (older → skip, equal → push, newer → push, multi-digit segments). No new PHPUnit patterns — the `mcp-ai-wpoos-test-suite` skill stays at **66**.
> **New in v1.1.97 (PRs #6912–#6914):** Harness enhancements (PR #6912) — 78 tests / 207 assertions green on WP 6.9 (Docker), the existing router suites with the new cascade gate 46/46 (non-breaking proven), `lib/core` 458 tests / 1,436 assertions, and the 86-test factory-injection regression (the OOS bridge factory now supplies the WordPress `CascadeClassifier`/`CascadeValidator` adapters); new suites `tests/test-cascade-executor.php`, `test-hook-profiles.php`, `test-oos-cascade-adapters.php`, `test-run-assistant-eval-tool.php`, `test-scan-assistant-security-tool.php`, `test-session-distiller.php` + the Pro `test-pro-cascade-bridge.php`/`test-workflow-suggestion-miner.php`. OOS parity (PR #6913) — new `tests/test-oos-parity-gaps.php` (9 tests: 428/429 + null gate-envelope translation, pre-response-render apply/block/passthrough/type-guard, iteration-event mapping via the live orchestrator factory, waterfall bridge pass-through + short-circuit) + 15/15 OOS/legacy regression; `php bin/check-chat-parity.php` exits 0 at 100% parity. Gateway (PR #6914) — `addons/mcp-gateway` 40/40 `node:test` incl. the new negotiation matrix. The `mcp-ai-wpoos-test-suite` skill is at **66** patterns (the new `parity-check` CI gate).
> **New in v1.1.95 (PRs #6874–#6893):** Newsletter bootstrap fix (PR #6874) — the optional-plugins loader now requires Newsletter on `plugins_loaded` (priority 1, after `pluggable.php`), so a fresh test DB no longer reaches `wp_generate_password()` on `muplugins_loaded` (the missing-`newsletter_logger_secret` instantiation chain); the newsletter capability-flags test re-asserts the canonical `write`/`state-changing` vocabulary; new `tests/test-tool-toolkit-resolution.php` (6) + fixture under `tests/fixtures/tools/` (excluded from discovery + phpcs). Toolkit-audit hardening wave (PRs #6875/#6876/#6882/#6883/#6885/#6886/#6887/#6889/#6891/#6892/#6893) — nine new `addons/pro/tests/test-*-toolkit-hardening.php` suites (docgen cluster 126/532 incl. the new extract-pdf-text + flattening suites + `tests/test-self-hosted-ocr-client.php`; image-production 24; crm 7 + 354; eca 6 + 44; ecommerce 14 + 250; media 15/60 + the single configurable stub + 34+12; healthcare 7 + 139 + CG 38; shopify 11/25 + 126/1198 + CG MCP 7; email-marketing 15/91 verified-clean + 29 combined; orchestration 26/92 standalone + Jev + round-trip; loose-tools 33/90 + 229 across the 21-suite cluster). Real image processing (PR #6881) — worker `routes/image.test.js` 16 node:test cases (full worker 173/174), new `test-image-production-sidecar-cluster.php` (18) + hardening (12) + remote-image-optimization (8) = 38/38, CG dual-matrix 23/23 + 23/23. SSE keepalives (PR #6879) — new `tests/rest/test-sse-stream-keepalive.php` (2/12) + 52 adjacent SSE/chat tests. Fixture swaps (PRs #6886/#6890) — the media + attachment suites now use the committed `tests/fixtures/sample-image.png` (the gitignored `tests/data/test-image.png` and never-committed `tests/fixtures/test-image.jpg` produced file-less attachments + getimagesize notices). The `mcp-ai-wpoos-test-suite` skill is at **64** patterns.
> **New in v1.1.94 (PRs #6865–#6872):** Decision-scope guard (PR #6866) — new `tests/test-decision-scope-guard.php` (11 tests / 44 assertions) + the adjacent Jev suites 84/84 (258) on WP 6.9 and 95/95 (302) on WP 7.1; the new `WPMCPAI.Decisions.ScopeDeclared` sniff runs over the whole tree (sniff-only: 0 findings — no undeclared dispatch anywhere). Safe-mode error masking (PR #6869) — new `tests/security/test-request-guard.php` (11 tests: tiers, status preservation, admin `verbose_errors` override, guest rejection, ref) + the CG AI ecosystem extension (18 total, monolith + standalone); security-center + request-guard combined 51/51. OAuth resource-server (PR #6871) — new `tests/rest/test-rest-mcp-oauth-resource-server.php` (11) + `tests/security/test-mcp-oauth-token-validation.php` (8); regressions `test-mcp-endpoint` (16), `test-mcp-tools-list` (11), `test-rest-authenticator` (27), `test-rest-mcp-controller` (13) green. Toolkit grants + OOS parity (PR #6872) — new `addons/pro/tests/test-toolkit-server-chat-exposure.php` (11) + `tests/test-oos-chat-effective-tools.php` (2 end-to-end with the OOS engine + intercepted provider HTTP); 82/82 across the OOS parity, chat lifecycle, turn observer, REST model defaults, assistant tools, MCP-app exposure, and toolkit server suites; phpcs 0 new findings. FlowHub OAuth login proxy (PR #6867) — 4 new regression tests in `tests/mcp-apps/test-mcp-app-connection-refs.php` (flow-state proxy carry, connection_ref resolution, gateway-URL fallback, no-match defaults); all 86 `tests/mcp-apps/` tests pass (386 assertions). Site Health (PR #6870) — `get_site_health` verified to run to completion in the web process with the fatal gone. Test drift (PR #6865) — `test-anthropic-vision-settings.php`, `test-tool-token-limits.php`, `test-transcription-settings.php` re-pinned to the October catalog IDs (26/26 tests, 100 assertions). The `mcp-ai-wpoos-test-suite` skill moves to **63** patterns.
> **New in v1.1.93 (PRs #6849–#6863):** Fleet status monitoring (PR #6849) — 5 new suites (`test-fleet-status-tools`, `test-pro-status-alerts`, `test-status-alert-poller`, `test-status-heartbeat`, `test-status-remote-monitor-source`): 26 tests / 81 assertions green on WP 6.9 + WP 7.1 (Docker). WP-CLI parity (PR #6852) — 122 tests / 337 assertions incl. the command-tree regression suite (62 registration assertions + aliases + Pro gating); WP-CLI 2.9+ minimum declared. Financial Planner (PR #6857) — 142 tests / 3,635 assertions: full registry coverage (`test-tool-registry-coverage.php` incl. manifest-sync + per-tool schema/capability/unauthenticated-execute contracts) + 20 new finnhub/watchlist tests. FlowHub proxy (PR #6861) — `test-mcp-app-client-connection-enhancements.php` + `test-remote-site-manager-mcp-server.php` 44/44; full `tests/mcp-apps/` 64/64. Model catalog (PR #6863) — 463 model-related + 21 diagnostics/resolver tests (cross-worktree Docker runner); test drift updated in-window (`test-model-catalog`, `test-model-config`, `test-model-rate-limits-cct`, `test-kimi-client`, `test-kimi-integration`, `test-veo-settings-defaults`, `test-onboarding-wizard`, `test-admin-settings`). Preset/manifest repairs (PR #6851) — 18 targeted tests / 201 assertions + 32 preset/attachment suites; the fleet pair joins the `site_management` preset and `tests/tools/.coverage-manifest.txt`. Validated Gemini tools (PR #6859) — both validated-tool suites 29/29 incl. `test_aspect_ratio_auto_passes_validation` + `test_aspect_ratio_unknown_value_fails_validation`. Schedules (PR #6856) — 5 regression tests in `tests/test-pro-schedule-manager.php`; Media Studio model resolution (PR #6853) — `test-ai-service.php` 26/26 + registry suites 29/29. The `mcp-ai-wpoos-test-suite` skill moves to **60** patterns.
> **New in v1.1.92 (PRs #6839–#6847):** Media Studio fashion stack (PRs #6839/#6844) — `Test_Media_Studio|Test_Fashion|Test_Pro_Tools_Loading|Test_Pro_Workflow_Presets` **122/122** green on WP 6.9 (Docker); addon suites (`test-ai-service`, `test-rest`, `test-output-pipeline`, `test-provenance`, `test-xmp-writer`) + Pro suites (`test-fashion-batch`, `test-fashion-model-cpt`, `test-fashion-rest`, `test-fashion-tools`) wired into the dual matrix; SPA typecheck + vitest + lint:a11y green. Provider content/credential fixes (PR #6845) — WP 6.9: 82/82 (vision, create-post, research tools, DeepSeek suites); WP 7.1: 56/56 research+DeepSeek, 22/22 create-post, 4/4 vision; new `tests/test-research-tools-content-normalization.php` + `tests/test-vision-tools-credential-resolution.php`. Inline data URLs (PR #6846) — new `tests/test-image-data-url.php` (452 lines: local attachment read, server-side download, rejection paths, PNG→JPEG, dimension downscale, alpha preservation, filter off) + `test-submit-document-prompt-tool.php` asserting inline `data:image/...;base64` bytes; 101/101 with 349 assertions (1 warning / 4 deprecations / 3 skips are pre-existing noise). Coverage manifest (PR #6847) — `bin/generate-tool-coverage-manifest.sh` (+9 fashion classes) fixes `test_tool_class_manifest_is_up_to_date`. The `mcp-ai-wpoos-test-suite` skill moves to **57** patterns (56: provider array `message.content` → `preg_match()` TypeError; 57: coverage-manifest CI failure).
> **New in v1.1.91 (PRs #6825, #6827–#6836):** MCP App OAuth discovery (PR #6835) — new `tests/mcp-apps/test-mcp-app-oauth-discovery-chain.php` (11 tests — full-chain walk, both-endpoints validation, per-attempt diagnostics, multi-challenge parsing) on WP 6.9 + WP 7.1; existing MCP Apps suites 53/53. Orchestration CCT gating (PR #6827) — new `addons/pro/tests/test-orchestration-cct-storage-gate.php` + `tests/test-db-output-guard.php`: 56/56 on WP 6.9, 98/98 on WP 7.1 (incl. agent-command-center + performance suites); zero risky tests (two zero-assertion orchestrator tests fixed); the `reset_storage_cache()` seam is the per-request-cache reset hook. OAuth allowlists (PRs #6831/#6832) — Pro remote-sites-admin suite 46/200 (new LinkedIn regression test); base QuickBooks/Mailjet/Yahoo suites 44/120; platform `test-oauth-{quickbooks,mailjet,manager}` 44 tests × both matrices. Double-render regression (PR #6830) — `test-orchestration-dashboard-menu.php` 5/5 under both phpunit configs (re-adding the duplicate loader `new` fails the exactly-one-callback assertion); 175 related dashboard/AJAX tests green. FlowHub MCP mode (PR #6836) — `test-flowhub-connection-helper.php` 23/23 + `test-toolkit-server-execution.php` 17/17 (WP 6.9; 40/40 on WP 7.1) + neighbors 110/110. Ecosystem port (PR #6825) — CG Pro dual-matrix green (0 failures) + 8 characterization tests; byte-identity verified. The `mcp-ai-wpoos-test-suite` skill moves to **55** patterns (54: self-instantiating class + duplicate loader `new` → double render; 55: `$wpdb` error HTML leaking into JSON payloads).
>
> **New in v1.1.90 (PRs #6815–#6824):** memory identity + scope (PR #6815) — `tests/test-memory-tool-identity-scope.php` (12) + resolver units + retrieve/store updates; ~500 affected regression tests (memory tools, MemPalace phases A/B1, CCT bridge/reader, privacy filter, RRF fusion, REST chat-memory controller) green on WP 6.9 and 7.1. Strict MCP scope (PR #6819) — `tests/test-mcp-tools-list.php` +157 (both methods × both states; settings cache reset in tearDown); 197/894 on WP 6.9, 51/436 on WP 7.1. RF-DETR (PR #6824) — `addons/pro/tests/services/test-roboflow-inference-service.php` (359 lines) + `test-tool-rfdetr-detect.php` + `test-tool-rfdetr-catalog-search.php` + `test-analyze-image-objects.php` (+140); 52/52 new+modified green, base-mode sanity 31/31. Upwork MCP Apps refs (PR #6823) — `test-remote-site-manager-mcp-server.php` + `test-mcp-app-connection-refs.php` (+140) + `test-mcp-app-oauth-loopback-fallback.php`; 84 tests / 391 assertions. Letterhead + registry (PR #6816) — `test_to_name_conditional_block` (both branches); all 6 design-system email test files 46/148.
>
> **New in v1.1.89 (PRs #6802, #6804–#6810):** the Google Classroom cluster (PR #6809) — `tests/test-google-classroom-foundation.php` (27 — scope implication, quota-retry classification, `@MissingGrant`, repeated params, Pub/Sub decode, webhook token verification) + Pro suites `test-eca-classroom-tools.php` (11) + `test-eca-classroom-sync.php` (6); 44 tests / 128 assertions; the global coverage contract re-validated at 3,142 assertions. Upwork MCP mode (PR #6804) — `tests/test-upwork-mcp-mode.php` (9 tests / 56 assertions: mode + field persistence, no-credential validation, `update_mcp_oauth` persistence + rejection, MCP search normalization, org_uid discovery, web-search fallback, deal import, connection_ref OAuth); 99/476 across the Upwork + mcp-apps surface on WP 6.9 and 7.1. Handshake cache (PR #6802) — `test-mcp-app-client-connection-enhancements.php` +206 (probe-skip, stale-hint fall-forward, hint survival) + `test-mcp-app-registry-connection-enhancements.php` +101; 67/288 across the full mcp-apps surface on WP 6.9 + 7.1. Vision/remote/EZuite (PR #6805) — `test-deepseek-client.php` 31, `test-submit-document-prompt-tool.php` 6, `test-ezuite-erp-get-products-tool.php` 15, `addons/pro/tests/test-remote-connection-access-controls.php` 22, `test-model-catalog.php` 10, `test-service-model.php` 7. Design System addon suite (PR #6810) — 6 test files (~50 tests) wired into `phpunit.xml.dist` + root `tests/bootstrap.php`. Coverage manifest (PR #6808) — regenerating the Pro manifest (`wp-mcp-ai-upwork-mcp-bridge` +1) is the fix when `test_tool_class_manifest_is_up_to_date` fails after a new tool class lands. The `mcp-ai-wpoos-test-suite` skill moves to **51** patterns (pattern 51: addon tool classes fatal in standalone suites when the base plugin contracts aren't loaded) — then to **52** via PR #6813, the post-window CI repair of the addon suite's first real PHPUnit run (pattern 52: `WP_CLI::add_hook()` fatal when a test constructs real WooCommerce after a file-scope `WP_CLI` stub defined the constant; fix = drive the real singleton mailer + restore stock WC hooks, plus a no-op `add_hook()` on the stub; the email-wrapper assertion moved to the `nds_email_context` merge context because the built-in templates never render `{{to_name}}`).
>
> **New in v1.1.88 (PRs #6787, #6789–#6801):** the decision-model Phase A cluster (PR #6792) — `tests/test-verification-cascade.php` (15 — battery construction, chunked evaluate, max aggregation, single-rung escalation, injectable decision client, fail-open verifier errors) + `addons/pro/tests/test-pro-jev-tier-routing.php` (12) + `addons/pro/tests/test-pro-jev-cascade-research.php` (10); 124 tests / 386 assertions on WP 7.1, 35/35 new + 89 adjacent suites on WP 6.9. The MCP Apps hardening wave — `tests/mcp-apps/test-mcp-app-oauth-loopback-fallback.php` (PRs #6794/#6795; 4 tests + client_id-in-body and persisted-oauth_data assertions; 53 tests / 186 assertions across the MCP-apps suites) and `tests/mcp-apps/test-mcp-app-client-connection-enhancements.php` +4 (PR #6800 — SSE tools/list from a sessionful session, body-sniffed SSE, empty-stream `wp_mcp_ai_mcp_app_empty_sse`, full discover-400 → initialize → SSE flow; 13/13 + 11/11) and the bare-400 fallback tests (PR #6799; 43 mcp-apps tests + `test-mcp-apps.php` + Pro slash suites). Credential encryption (PR #6798) — `addons/pro/tests/test-remote-site-manager-webhook-secret-encryption.php` + remote-site-manager MCP suite (96 tests / 431 assertions combined run; webhook field suites 108). Grant gating (PR #6796) — `addons/pro/tests/test-toolkit-server-execution.php` +5 (15/15: ungranted reject, granted allow, assistant_id-less bypass, handshake grant reflection, empty grants). Upwork fallback tests (PRs #6790/#6793; 20 tests / 132 assertions on WP 6.9 + 7.1; CG Pro `test-crm-tools-upwork.php`). Stale-contract repair (PR #6789) — `test-section-tools.php` toolkit count 34 → 35 + the Pro `.coverage-manifest.txt` regenerated (+15 classes); regenerating the manifest is the fix when `test_tool_class_manifest_is_up_to_date` fails after a toolkit lands. The `mcp-ai-wpoos-test-suite` skill stays at **50** patterns.
>
> **New in v1.1.87 (PRs #6776–#6786):** `test-mcp-wordpress-parity-tools.php` (PR #6777; 29 tests) + the L1/L2 contract suites (20 tests, 846 assertions on WP 6.9 + 7.1 — the new `comment_id`/`user_id`/`attachment_id` families). The image-identification cluster (PR #6780; 9 suites — `test-image-dhash.php`, `test-tool-{identify-image,get-image-metadata,find-similar-media,detect-image-content,describe-image-layout,ocr-image-classic,search-similar-images}.php` — 64 tests / 219 assertions incl. `test-vision-tools.php` regression; `test-tool-registry-coverage.php` re-validated at 3,142 assertions with both coverage manifests regenerated). `test-assistant-tool-presets.php` (PR #6785 — the five image tools join the media preset; 9 tests / 2,465 assertions — the root CI failure #6785 fixed). Outbound-booking suites (PR #6786; 8 suites / 41 tests under `addons/pro/tests/tools/outbound-booking/`). `test-restriction-registry.php` +7 (PR #6779 — per-user queue dedupe, distinct-user counts, lift pruning, render-time sweep). Session-budget tests (PR #6776; hook registration, one-shot flagging, once-only injection in the per-call/session-limit + hooks-chat-lifecycle suites). The `mcp-ai-wpoos-test-suite` skill stays at **50** patterns.
>
> **New in v1.1.86 (PRs #6761–#6773):** MCP Server remote-sites suites — `tests/mcp-apps/test-mcp-app-connection-refs.php` + `addons/pro/tests/test-remote-site-manager-mcp-server.php` (PR #6761; 93 tests across portability/registry/manager/admin/chat-exposure/slash-command suites on WP 6.9, 73 core on WP 7.1). `test-get-environment-status-tool.php` (PR #6767; 9/9 on both WP 6.9 + 7.1 — capability gate, warnings, provider-model resolution). `get_system_logs` filters (PR #6768; 8 new in `test-tool-get-system-logs.php` + 4 in `test-get-system-logs-validated-tool.php` + CG AI ecosystem extensions; 28/28 + six Logger suites 66/66 + CG AI standalone 3/3 on both versions). `test-tool-cost-envelope.php` (PR #6771; 6 — null cases, full envelope, estimated flag, omitted provider/model, zero cost). Higgsfield cluster (PR #6772; `test-higgsfield-{client,image-tool,request-tools,video-tool}.php` — registry coverage 56/56 + broader regression 121/121 on WP 6.9 + MySQL; the suite pins the `sanitize_text_field`-not-`sanitize_key` model-ID rule). Action-items/smart-excerpt (PR #6773; `test-pro-result-delivery-chat-format.php` + `test-pro-result-delivery-email-format.php` extended). The `mcp-ai-wpoos-test-suite` skill stays at **50** patterns.
>
> **New in v1.1.85 (PRs #6749–#6759):** the MCP Apps wave adds four suites under `tests/mcp-apps/`: `test-mcp-apps-connection-enhancements.php` (PR #6753, 14 tests — basic-auth encoding/passthrough, session capture + echo, RPC-error decoding, discover→initialize fallback, status persistence + write-skipping, allowlist merge, REST handlers with stored-token resolution; plus `tests/test-security-center.php` field wiring + validation), `test-mcp-app-client-connection-enhancements.php`, `test-mcp-app-registry-connection-enhancements.php`, and `test-rest-mcp-apps-connection-enhancements.php` (PR #6753; see the one-class-per-file lesson below), `test-mcp-app-chat-exposure.php` (PRs #6755/#6758 — the `wp_mcp_ai_chat_effective_tools` seam: exposure merges slugs + registers the bridge, assistant-ID resolution, `handle_tools_list()` inclusion, `rest_pre_dispatch` registration), and `test-mcp-app-client-internal-bridge.php` (PRs #6756/#6757, 4 tests — zero-outbound-HTTP in-process dispatch with auth/session header round-trip, fallback paths, disable filter; plus the `rest_post_dispatch` session-header regression). **One-class-per-file discovery lesson (PR #6754):** PHPUnit 11 discovers only the **first** class in a test file — the #6753 registry/REST suites were split into one class per file and had never executed; always one test class per file. Validation ran on both WP 6.9 and WP 7.1 (60/60 → 70/70 → 85/85 → 77/77 as the wave merged). The `mcp-ai-wpoos-test-suite` skill stays at **50** patterns.
>
> **New in v1.1.84 (PRs #6745–#6747):** TypeSafe Jev enhancement wave. Phase 0/1 (PR #6747): `test-typesafe-client.php` + `test-typesafe-decide-tool.php` extended (noul criteria, structured EntryType fields, bounded retry, cache-hit zeroed usage, `min_confidence`/`weights`, usage aliases) + new `test-typesafe-guardrail-tool.php` (hazard batching, pass/review/block thresholds, default + custom hazard maps) + `test-openrouter-client.php` extended (model normalisation + bridge defaults). Phase 2: new Pro `addons/pro/tests/test-pro-jev-phase2.php` (474 lines — guest-chat guardrail veto/fail-open, citation checking, the three new tools). Capability fix (PR #6745): `test_tool_metadata` pins `typesafe_decide`'s `manage_options` declaration (drift fails CI). PR #6747 validation totals: 145 tests / 3,510 assertions green across `test-typesafe-client`, `test-typesafe-decide-tool`, `test-typesafe-guardrail-tool`, `test-openrouter-client`, `test-assistant-tool-presets`, `test-model-catalog`, and the Pro suites (`test-pro-jev-phase2`, `test-pro-jev-classifier`, `test-research-jev-filter`, `test-pro-parallel-model-dispatcher`) — the Docker full suite was not run in-session (Docker Desktop unavailable locally). The `mcp-ai-wpoos-test-suite` skill stays at **50** patterns.
>
> **New in v1.1.83 post (PRs #6726–#6743):** usage-monitor settings save (PR #6726): new `tests/test-usage-monitor-settings-save.php` regression suite + neighbors (`test-nefarious-usage-monitor`, `test-simple-settings-save`, `test-security-center`, `test-security-hardening`) — 75 tests / 631 assertions on WP 6.9 + 7.1. Assistant Builder (PR #6727): `test-assistant-builder-assistant.php` 5/5 (config structure, roster inclusion, prompt standards, install metadata, idempotency) + 10/10 combined with `test-architect-agent-assistant-creation.php`. TypeSafe Jev (PR #6728): `test-typesafe-client.php` + `test-typesafe-decide-tool.php` + Pro `test-pro-jev-classifier.php` / `test-pro-parallel-model-dispatcher.php` / `test-research-jev-filter.php` (61 base + 27 Phase-1 + 146 mixed on WP 6.9; 58 on WP 7.1). P3 ID-handoff contracts (PRs #6729–#6738, closure #6739): the **permanent L1 honesty suite** (`test-tool-id-handoff-contract.php`, manifest-driven, same-PR rule for manifest entries) + **L2 round-trip suite** (`test-tool-id-handoff-round-trip.php`, deterministic drivers, no LLM; per-dataset `markTestSkipped` gates — no silent masking); wave totals 123/123 → 129/129 → 107/107 → 121/121 → 17/17 (498) → 17/17 (556) on both WP 6.9 + 7.1; CG Pro dual matrix for the mirrored families (monolith + standalone). Webchat fixes (PRs #6738/#6740): L1+L2 17/17, 556 assertions; CG wellness CRUD dual matrix 10+2 skips / 12/12 standalone. Coverage repair (PR #6743): `typesafe_decide` joins the `ai_ml` preset + coverage manifest; default-assistant tests 6 → 7 (with the `assistant-builder` slug); `setUp()` resets install-tracking state (order-dependent "Post 4311 should exist" fixes). The `mcp-ai-wpoos-test-suite` skill moves **48 → 50 patterns** (pattern 49 — `log_activity()` does not exist, use `log_event( 'activity', … )`; pattern 50 — `$wpdb->prepare()` placeholder-count warnings from interpolated WHERE fragments + array-spread args — done in-window by #6742).
>
> **New in v1.1.83:** Tool Description Engineering (PRs #6686/#6695): `tests/helpers/test-tool-payload-advisor.php` + `tests/test-tool-description-engineering.php` + `tests/test-assistant-adaptive-tool-cap.php` 25/25 (guidance assembly, `[Usage]` suffix, adaptive cap tiers, per-assistant override); #6695 guidance passthrough + description-engineering + registry + slug-integrity + logger suites 45/45. Phase 2 clusters (#6687–#6723) run the registry smoke suites per cluster (33/33 — 3,269 assertions typical; b1 56/56; p2 67/67; p3 162/162; p5 110/110). Pro hardening (PR #6677): new `tests/test-pro-telegram-message-chunking.php` (6 — paragraph/line/hard splits, `chunk=false`, mid-sequence error) + extended `test-tool-load-skill.php`/`test-okf-bundle-manager.php`; 41/41 changed + 241/241 adjacent + 84/84 OKF/skill. Upwork series (PRs #6678–#6680/#6682/#6684): new `tests/test-upwork-job-search-fallback.php` (12 incl. end-to-end API-mode with stubbed token) + 4 delivery-format tests 83/83 on WP 6.9 + 7.1; 150/150 then 152/152 across affected suites both versions; `test-pro-result-delivery-email-format.php` 30/30 (116 assertions) with the ordered-list regression. CG Pro upwork characterization green in both matrices. The `mcp-ai-wpoos-test-suite` skill is now at **48** patterns (pattern 48 — `pro_schedules` cache interference + `save_connection()` `url` requirement, #6679).
>
> **New in v1.1.82:** token-tracking hardening (PR #6669): `test-token-tracking-database.php` + `test-enhanced-token-tracking.php` + `test-service-cost-tracking.php` + `test-usage-tracker.php` — 61 tests / 200 assertions on WP 6.9 + 16/16 on WP 7.1 + the content-graph-ai Ecosystem matrix 13/13 (fast-path contract, backoff gate, real-table recovery, silent `record_usage()`, graceful reads; the real-table harness pattern from `test-async-job-queue-table-resilience.php`). Coverage guards (PR #6645): `test-messaging-channels-ajax.php` 69/69 incl. +9 (nonce/capability/missing-connection per WhatsApp handler), `test-assistant-tool-presets.php` 9/9, both coverage manifests + the AJAX inventory regenerated. Result-delivery (PR #6661): delivery-format 45/45 on WP 6.9 + 7.1 (+5 dedupe/redaction tests). Pro SPA (PRs #6665/#6672): `test-pro-spa-shortcode.php` 10/10 on both versions (+2); Vitest 133 → 134 (embedded-mode zero-cron-status-fetch + model-store seeding). Docs Hub 0.4.7 (PRs #6659/#6667): 107 tests / 0 failures on both versions (+3 rebuild-job round-trips). The `mcp-ai-wpoos-test-suite` skill stays at **47** patterns.
>
> **New in v1.1.81:** Shopify UCP mode-awareness (PR #6634): 20 tests in `addons/pro/tests/test-shopify-ucp-mode-awareness.php` + the matrix-aware CG Pro mirror (monolith + standalone, WP 6.9 + 7.1). Image cards (PR #6638): `test-shopify-product-image-cards.php` 8/8 + both CG Pro matrices (10-card cap, raw-payload preservation, media-to-images mapping). CRM JobNavigator adoption (PR #6636): `test-crm-jobnavigator-adoption.php` WP1–WP9 + CG Pro 11 characterization tests (#6640); the Gmail poller extends the same suite +113 tests (#6641). Financial resilience (PR #6639): `test-financial-market-data-tools.php` (505), `test-financial-portfolio-transactions.php` (361), `test-financial-price-alerts.php` (338), `test-financial-resilience.php` (657), `test-technical-indicators.php` (255) + market-analysis extensions. FlowHub (PRs #6635/#6637): `test-flowhub-connection-helper.php` (290 + 95), `test-flowhub-client.php` +120, `test-flowhub-tools.php` +70. Multi-recipient email (PR #6643): `test-pro-result-delivery-email-format.php` +115. The `mcp-ai-wpoos-test-suite` skill stays at **47** patterns.
>
> **New in v1.1.80:** assistant portability (PR #6628) adds 34 tests (engine round-trip fidelity incl. array meta + real attachments, credential redaction export/import/backup-provider, all three import modes, dry-run, legacy/blueprint compatibility, blueprint mapping, A2A export, REST permission boundary + payload validation, tool registry + `execute()`) + 105 neighbouring regression tests green on **WP 6.9 and 7.1**. Usage-monitor sub-tab (PR #6632): 80 tests / 435 assertions across `test-nefarious-usage-monitor`, `test-nefarious-usage-monitor-prompt-injection`, `test-security-center`, `tests/security/test-break-glass` (new REST clear routes, pattern sanitization, type-label/severity helpers, malformed-pattern scan skip). Shopify: `test-shopify-sync-*` + resolver + remote-sites 161 green (#6623); `test-shopify-storefront-catalog.php` 14 → 22 tests with CG Pro mirror 10 → 15 (#6624/#6630). WhatsApp remote-sites: 45/45 WP 6.9 + 8/8 WP 7.1; CG Pro characterization `test-remote-admin-slice.php` +2 (#6622). OKF admin suites 5/14 + 15/42 assertions (#6631). WP-CLI fixes (#6625/#6626) were live-validated in the Design Stack (provider list, chat, `--stream` native + simulated); native callback contracts covered by existing client tests (`test-lm-studio-client.php` et al). The `mcp-ai-wpoos-test-suite` skill stays at **47** patterns.
>
> **New in v1.1.79:** the imaging symlink-hardening PR (#6616) adds regression tests to `addons/pro/tests/test-healthcare-imaging-toolkit.php` + `plugins/nvoos-content-graph-pro/tests/test-privacy.php` (52/52 monolith imaging; 14/14 Pro dual-matrix; skip gracefully where symlinks are unavailable). Checkout-api: account-switch suite 37/37 on WP 6.9 (#6611) + descriptor suite 42/42 (216 assertions) on WP 6.9 + 7.1 (#6613) + 7 new mailer tests (full addon suite 83/349, 0.1.2). Docs Hub 0.4.5/0.4.6 (#6615/#6617): 2 new symlink regression tests; suite 104 tests / 6,552 assertions (1 known Windows-only failure). Toolkit slash repair (#6618): 12/12 on WP 6.9 + 7.1; all 41 slash suites in one invocation 400/400. Content Graph in-session 1.0.8: Unit 100/524 + Integration 18/57 (2 new CommerceTest cases assert zero vendor HTTP calls). The `mcp-ai-wpoos-test-suite` skill stays at **47** patterns.
>
> **New in v1.1.78:** the slash-command suites were reworked for the declarative pipeline (#6604) — toolkit declarative registry + adapter + purge 26/26, workflow orchestrator suites 169/169, new prompts bridge 5/5, broad slash suite + dashboards 201/201, Pro slash + toolkit MCP server suites 109/109. The DeepSeek V4 Pro restoration (#6608) re-ran the model batches: `lib/core` standalone 447 tests / 1,400 assertions; content-graph-ai full Ecosystem suite 854 / 7,361 on both WP 6.9 and 7.1; base model batch (catalog, config, cost-calculator, deepseek-client, token-budget-manager, usage-tracker, rate-limits, config-renderer) 175 / 6,671 on both. Docs Hub 0.4.4 (#6606) adds `test-cache-staging.php` (4 tests) + 3 search-context tests in `test-rest-manifest.php` (one pre-existing Windows-only realpath failure noted). Content Graph unit suite 98 / 513 (mtime cache-busting #6598 + price sync #6603, incl. `CommerceTest::defaultPriceIs3499Cents`); the content-graph-ai model-management version test now derives from the bundled JSON (no future drift). The `mcp-ai-wpoos-test-suite` skill stays at **47** patterns.
>
> **New in v1.1.77:** the **base+pro regression matrix** lands — `tests/basepro/` (15 contract tests) + `phpunit-basepro.xml.dist` boots `WP_MCP_AI_BASE_VERSION=true` + `WP_ADMIN` + Pro loaded and pins the toolkit init-gate side effects (boot-time listener loads, inline CPT registrations, admin-menu hooks at 25/28), 12 representative tool availability checks, Cloudways/DietPi reason strings, webchat availability, Shopify Sync, vision/ext-cog helpers, and the Telegram Mini App media listing; a new `base-pro` CI job + `composer run test:basepro` make it the permanent pin. The DeepSeek V4.1 Flash refresh (#6555) aligned the model suites (catalog dropdown keys, removed-ids list, client `DEFAULT_MODEL`/payload, deep-research harness fixtures, composition-service seeded model) — model batch 170 tests / 6,677 assertions green. The onboarding-wizard suite gained 8 tests for the Knowledge Graph Companion preset (31/31 on WP 6.9 + 7.1, #6570). The Graphify bridge suite moved to the canonical `ai_agent_memories` slug (17/27 OK, #6591). Checkout-api suite grew through the launch series (51 → 63 → 67 tests; health + admin-page + boolean-serialization + 424/502 contracts, #6568/#6573/#6587/#6589). The `mcp-ai-wpoos-test-suite` skill grew to **47** patterns (42–47: standalone-plugin vendor shadowing, `get_routes()` list shape, `register_rest_route()` outside `rest_api_init`, `rest_url()` query form, Pro CLI include-time fatal, edit-tool non-ASCII mangling — #6586 + direct commit).
>
> **New in v1.1.76:** the scheduled-delivery suites grew again — `tests/test-pro-result-delivery-chat-format.php` (new in #6525: full template + per-channel format allowlists, Telegram parse-mode routing, reserved-char escaping, group-mention skip logging) and `tests/test-pro-result-delivery-email-format.php` extended with the duplicate-summary skip (#6548). Mempalace recall fixtures backdated one minute + fixture filters at `PHP_INT_MAX` (clock-skew flake, #6529); privacy-export order-independence via `assertEqualsCanonicalizing` (#6527); playbook-seeder hash regression ignores the `Generated:` timestamp (direct commit `fe4d0ee880`). Each Wave F2 port PR (#6505–#6549) carries its own `tests/` suite. The `mcp-ai-wpoos-test-suite` skill stays at **40** patterns.
>
> **New in v1.1.75:** the two scheduled-delivery fix PRs extended the delivery suites — `test-chat-channels.php` (string credentials fail gracefully: no TypeError, correct per-channel `failures` summary, #6482) and `test-pro-result-delivery-email-format.php` (sanitizer credential coercion + `normalize_channel_credentials()` decode/reject, #6482; fallback resolution from an enabled Remote Sites connection, assistant-assigned-connection preference, disabled-connection skip, and diagnostics shape with no secret leakage, #6488). The memory-bridge PR added `tests/test-mempalace-phase4a-graphify-bridge.php` (new, bridge projection + retriever-filter seams) and extended `test-orchestration-dashboard-memory-phase4a.php` (any-bridge detection). Each of the 24 Wave F2 port PRs (#6476–#6502) carries its own `tests/` suite (e.g. `test-financial-tools-b.php`, `test-social-tools-a.php`, `test-mcp-servers-framework.php`, `test-mcp-servers-batch-a/b.php`). The `mcp-ai-wpoos-test-suite` skill stays at **40** patterns.
>
> **New in v1.1.74:** the perf-suite MCP-abilities CI failure (#6464 → #6470) taught the **process-wide bootstrap guard** lesson: the WordPress Abilities registry is a lazy once-per-process singleton (`wp_abilities_api_init` fires exactly once), so third-party-plugin kill-switches (`mcp_adapter_create_default_server`, `wpmedia_mcp_oauth_server_enabled`) belong in `tests/bootstrap.php` before any suite runs — per-suite `setUp()` guards break the moment a stale PR base reorders suites; #6470 replaced #6464's suite-local guards with a pointer comment. New/extended suites: `test-pro-result-delivery-email-format.php` (14 tests — converter escaping, link-protocol rejection, `format_email()`/`build_email_html()`, `send_email()` routing for all three formats via `pre_wp_mail` + Nodemailer filter seams, sanitizer allowlisting, #6465); `test-pro-schedule-manager.php` extended (assistant_config merge — message update preserves untouched config fields; empty message rejected with stored value intact, #6469); `test-google-calendar-foundation.php` + platform `test-google-client.php` regressions assert the `%2B05%3A30` / `Asia%2FColombo` query encoding and the Standard profile's `SCOPE_FREEBUSY` (#6460). The `mcp-ai-wpoos-test-suite` skill stays at **40** patterns.
>
> **New in v1.1.73:** two new/extended Pro tool suites and a queue-resilience suite landed. `addons/pro/tests/test-bulk-update-products-tool.php` (18 tests, #6447) covers the new `scope` argument — schema enum/default, simple/variable/grouped round-trips, legacy `scope=product`, non-price/stock no-expansion, status-to-parent routing, per-target price adjustment, zero-stock status sync, dry-run, childless-parent per-ID failure, unknown-ID errors, invalid-scope fallback — and pins the acknowledged response-shape change (`targets[]` per input ID + `scope`/`updated_targets` keys). `addons/pro/tests/test-update-woo-product-qty-tool.php` (extended, #6448) asserts the `notify` schema default `true` and uses a recorder on `woocommerce_no_stock` to prove the `should_send` gate resolves `false` inside a `quantity => 0` call and back to `true` after — the scoped `woocommerce_should_send_*` filters must be removed in a `finally` (no global leak); stock writes + response shape unchanged under suppression. `tests/test-async-job-queue-table-resilience.php` (4 tests, #6423) uses the established real-DDL filter-lift pattern for the `maybe_create_table()`/`use_custom_table()`/fail-soft `get_queue_stats()` contract. The comic-reader addon's PHPUnit suites are now executed via a self-guarding `addons/comic-reader/tests/bootstrap.php` wired into the root bootstrap (#6402). The `mcp-ai-wpoos-test-suite` skill stays at **40** patterns.
>
> **New in v1.1.72:** the post-catalog drift trio (#6331, #6332, #6336) aligned the `gpt-image-2` OpenAI image default across all three settings layers — the lesson restated: defaults live in three layers (settings-base defaults, section field, client constant) and tests pin each layer, so change all three together. #6339 registered the container's `tool_registry` binding `transient` (every `get()` resolves the live singleton — safe against per-test instance swaps; the cached binding broke transcript-mining job logging). #6343 fixed the platform standalone CPT-wiring tests that failed whenever WooCommerce was active in the test environment. #6330 added the content-graph wp.org resubmission audit suites. The `mcp-ai-wpoos-test-suite` skill stays at **40** patterns.
>
> **New in v1.1.71:** the post-K16 singles PR (#6327, CI run 91942465749) closed the remaining order-dependent failures: the chat-transcript display-metadata suite restores the transcript repository mock **unconditionally** in tearDown (the repository is lazily created — the old null-guard left the mock installed for the rest of the process); `test-hooks-registry.php` tearDown restores the shared tool-registry instance **untouched** (calling `clear_tools()` on it wiped tools registered by one-shot `wp_mcp_ai_bootstrapped` actions — e.g. the Pro OKF tools — for every later suite); Site Health connectivity tests `unset` the other provider keys before asserting `good`; transcript-mining logging calls `WP_MCP_AI_Admin_Settings::reset_settings_cache()` after enabling logging. The checkout-api addon's 6 suites joined `phpunit.xml.dist` + `tests/bootstrap.php` (#6315). The `mcp-ai-wpoos-test-suite` skill grew to **40** patterns (38–40: Graphify graph-mode wing leak — production fix in `matches_wake_filters()`, PHP 8 static-callable rule, opt-in logging cache gates).
>
> **New in v1.1.70:** the **fifth** PHPUnit repair wave (~29 test-only PRs, #6280–#6312) was driven by two CI triage runs — `CI-TRIAGE-91006542428.md` and `CI-TRIAGE-91771001271.md` in `docs/developer/testing-docs/` — and closed every remaining single-process cluster (K1–K16). Production seams the suites now depend on: JetEngine availability gates require `JET_ENGINE_VERSION` (the real plugin's load marker) so file-scope stubs can't flip them, and `WP_MCP_AI_JetEngine_CCT::is_storage_available()` probes the physical CCT table — environments defining the `Jet_Engine` class without JetEngine installed must return `wp_mcp_ai_import_jetengine_missing`, not success (#6296, #6300); `cct_table_exists()` uses a direct `SELECT 1 … LIMIT 1` (transactional-DDL safe on MySQL 8.0, #6300); `WP_MCP_AI_Pro_CPT_AI_Integration::reset_for_tests()` (`@internal`) unhooks + drops the singleton for test fixtures (#6287); `wp_mcp_ai_legacy_sse_enabled` filters the blocking legacy SSE handshake (default unchanged — strict machine auth, PR #6302); `wp_mcp_ai_github_oauth_redirect_terminate` (#6301) and `wp_mcp_ai_plugins_integration_redirect_terminate` (#6303) filter seams suppress the handlers' terminating `exit`; `wp_mcp_ai_pro_get_tool_map()` caches the Pro tool map and the token-manager test asserts the superset contract (#6300); trace durations come from `started_at_ms` with a 1ms floor — same-second runs record non-zero durations (#6308); shared JetEngine stubs moved to `tests/helpers/jetengine-stubs.php` with per-suite `wp_mcp_ai_jetengine_stub_set_instance()` / `wp_mcp_ai_jetengine_stub_reset()` (#6300); a pinned test-clock helper landed in `tests/helpers/` for timeout tests (#6311); `pre_http_request` guards preempt the wp-cron loopback so transcript-mining ticks only run in-process (#6308); `$_REQUEST` must be populated (not just `$_POST`) when `check_admin_referer()` is involved (#6303). The `mcp-ai-wpoos-test-suite` skill keeps its **37** patterns and its cluster board is compacted to one completed wave-5 block; residual findings (skill-manager-ajax order-dependent TypeError, WP 7.1-only chat-transcript failures, unhealthy `oos-wp` container lock-waits) are tracked in `docs/project/plans/docs-catch-up-open-items.md` OI-4.
>
> **Repair workflow:** when a suite is *failing* (rather than being written),
> use the [`.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md`](../.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md)
> skill — Docker test commands (WP 6.9/7.1), CI-log triage, recurring
> root-cause patterns, and the cluster-by-cluster PR conventions live there.
> This file stays focused on test-writing patterns and the coverage policy.
>
> **New in v1.1.69:** a fourth, smaller PHPUnit repair wave (~9 test PRs: #6260, #6262–#6264, #6268, #6269, #6273, #6275, #6276) kept the suite aligned with current contracts; the `mcp-ai-wpoos-test-suite` skill grew to **37** patterns (#6265). Production seams the suites now depend on: `WP_MCP_AI_REST::check_rate_limit()` accepts the dispatching request's HTTP method so internal dispatches are classified by their real verb (#6265); the nefarious monitor keeps its own `wp_mcp_ai_nefarious_rate_limit_` counter (never shared with the chat REST limiter) (#6265); `wp_mcp_ai_before_chat_request` subscribers default every parameter and tolerate the legacy 2-arg `( $messages, $request_data )` shape (#6265); `WP_MCP_AI_Tool_Count_Tokens` rejects passing both `text` and `messages` (the filtering test passes a non-schema extra parameter instead, #6260); `WP_MCP_AI_Chat_Continuation_LLM_Re_Entry::reset_for_tests()` clears the resettable static init guard (#6262); argument-less tool schemas encode `properties: {}` (never `[]`) — tests assert `wp_json_encode(...) === '{}'` (#6272); `WP_MCP_AI_Token_Budget_Manager::$model_limits` has a `gpt-4o` 128k entry and `is_video_capable_gemini_model()` includes `gemini-2.0-flash` (#6274); `handle_save_settings()` restores the pre-save cache-suspension state (read before suspending — `wp_suspend_cache_addition()` returns the new state) so inline-async tick locks keep working on WP 7.1 (#6277); SiteKit tools return string capability-flag arrays (#6278); `ensure_sortable_compatibility()` prints the bundled sortable when the core handle will not load and whenever `td_wp_admin` is enqueued (#6266, #6278); `collect_prebuilt_shortcut_tasks()` catches `\Throwable` per tool and coerces non-array filter results (#6271). Keep those seams when touching the corresponding production paths.
>
> **New in v1.1.68:** a third, smaller PHPUnit repair wave (~21 test PRs, #6224–#6257 plus the CI alpha-log refresh #6223) kept the suite aligned with current contracts. Production seams the suites now depend on: `WP_MCP_AI_Agent_Identity_Resolver::resolve()` casts alias-table canonical IDs to int (#6232); `WP_MCP_AI_Token_Budget_Manager::get_model_tpm_limit()` restored the `wp_mcp_ai_model_tpm_limit` filter seam across the CCT → catalog fallback (#6233); untrashing an assistant restores its pre-trash status via the `wp_untrash_post_status` filter (#6239); `WP_MCP_AI_Tool_Presets_Helper` excludes test-only doubles and includes the missing tools (#6242); `wp_mcp_ai_seed_task_templates` AJAX is registered on the settings dashboard (#6243); provider enable flags default to false on fresh installs with wizard auto-enable (#6255); post-edit admin scripts enqueue the core `jquery-ui-sortable` shim (#6258); the chat client self-heals stale nonces against `GET /mcp-ai/v1/session/nonce` (#6225); the `mcp-ai-wpoos-test-suite` skill grew to **27** patterns (#6255). Keep those seams when touching the corresponding production paths.
>
> **New in v1.1.67:** the Sep 1–2 repair-campaign continuation (~70 suite PRs, #6143–#6208) kept the suite green through the Content Graph platform extraction and ecosystem-port work plus PHPUnit 11 / WP 7.1 environment drift; the `mcp-ai-wpoos-test-suite` skill was refreshed to **26** root-cause patterns distilled from ~70 cluster PRs (#6154). Two new CI matrices landed with the extraction/port features: `.github/workflows/phpunit-platform.yml` (platform addon) and `.github/workflows/phpunit-ai.yml` (Content Graph AI monolith + standalone). Production seams the tests now depend on: the settings registry exposes `unregister_section()` (#6144) and settings-section tests clean up after themselves; `WP_MCP_AI_Tool_Token_Limits::get_tool_multiplier()` is public (#6189); REST tool-error reporting tolerates a null request (#6186); the WhatsApp webhook signature validator rejects a missing app secret (#6192); assistant pages render their modal structure on permission/disabled notices (#6174). Keep those seams when touching the corresponding production paths.
>
> **New in v1.1.66:** the Aug 28–31 repair campaign (~95 suite PRs, #6012–#6107) brought the single-process suite green cluster-by-cluster — REST endpoint clusters, AJAX handlers, provider/client suites, admin pages, chat/channel integrations, CRM, professions/teams, multi-agent orchestration, cron/notifier, federation, healthcare interop, security, logger, transcripts. The recurring root causes are catalogued in the new `mcp-ai-wpoos-test-suite` skill (16 patterns) and the standing work tracker is [`docs/developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md`](../developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md). Production seams the tests now depend on: `validate_assistant_access()` caches `WP_Error` results and the cache-disable path is a `wp_mcp_ai_assistant_access_cache_enabled` filter (never a persisted define in a test, #6008); attachment-segment validation errors carry `status => 400` (#6009); `WP_MCP_AI_Job_Notifier::update_status()` exists again and async job IDs preserve dots (#6036, #6037); progress events promote cached job status to running (#6039). Keep those seams when touching the corresponding production paths.
>
> **New in v1.1.65:** A cluster of suite-alignment PRs (mostly test-only): SSE streaming suites assert the explicit `stream` parameter contract (#5995); WP 7.1 icon-init replay is neutralised in the test bootstrap (#5996); transcript suite follow-ups handle CI environment differences (#5998); Phase 4 slash-command workflow tests run against the current handler API (#5999); SSE tool-result text-extraction tests use the REST constructor (#6001); the transcript retrieval roundtrip is skipped when the CCT table is missing (#6002). Production-side seams that tests depend on: assistant-builder + Pro toolkit blocks skip already-registered names so re-firing `init` doesn't raise notices (#5997); workflow-execution AJAX moved `wp_send_json_*` out of the try block so exceptions can't double-output (#6004). Keep those seams when touching block registration or the orchestration dashboard AJAX.
>
> **New in v1.1.64:** PRs #5931/#5935 — Pro admin classes load directly in AJAX suites, AJAX dispatch is hardened against leaked state, WordPress.com staging APIs are registered, WP All Import no longer kills the test bootstrap, and moved-file `require`s point at their current paths. PR #5960 — validated-tool tests now actually validate: constraint loading was silently skipped on Symfony 5.4 (`enableAnnotationMapping( true )`, not `enableAttributeMapping`), so suites that should fail on invalid input were running against unvalidated paths; keep constraint coverage real when touching the validator service. PR #5965 — envelope assertions must expect the canonical success array or `WP_Error` (never `success => false`).
>
> **New in v1.1.63 (PR #5929):** `bin/sweep-tests.php` sweeps every test file in parallel (6 workers, 180s/file cap, `--report` output) to surface exit-trap and drift failures. AJAX test contracts live in `tests/bootstrap.php` (see `tests/AJAX_TESTS_README.md`): admin AJAX hooks are re-registered per test, and handlers that `die()`/`exit()` directly are guarded with `WP_MCP_AI_TESTS_RUNNING` seams that throw a catchable exception instead. SSE and Veo polling loops honor `wp_mcp_ai_sse_job_max_polls` / `wp_mcp_ai_sse_job_poll_interval` / `wp_mcp_ai_veo_poll_max_attempts` / `wp_mcp_ai_veo_poll_interval` filters so tests can bound them. Remaining suite work is tracked in [`docs/developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md`](../docs/developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md) — prefer `markTestSkipped()` with an explicit reason over deleting assertions, and never weaken security assertions to make a test pass.

---

## Test Framework

- **PHPUnit** via Composer: `composer run test`
- **Base class:** `WP_UnitTestCase` (WordPress test utilities)
- **Test directory:** `tests/` (base plugin), `addons/pro/tests/` (pro tests)
- **Config:** `phpunit.xml.dist`

---

## Test File Naming

| Test Type | File Location | Class Name |
|-----------|--------------|-----------|
| Feature/unit test | `tests/test-{feature}.php` | `Test_{Feature}` |
| REST API test | `tests/rest/test-{endpoint}.php` | `Test_{Endpoint}_REST` |
| REST API integration | `tests/rest-api/test-{name}.php` | `Test_{Name}_API` |
| Helper tests | `tests/helpers/test-{helper}.php` | `Test_{Helper}` |
| Memory tests | `tests/memory/test-{name}.php` | `Test_{Name}_Memory` |
| Pro feature test | `addons/pro/tests/test-{feature}.php` | `Test_Pro_{Feature}` |

---

## Minimal Test Class

```php
<?php
/**
 * Tests for {FeatureName}.
 *
 * @package MCP_AI_WPooS
 */

/**
 * Test class for {FeatureName}.
 */
class Test_{FeatureName} extends WP_UnitTestCase {

    /**
     * Set up test environment.
     */
    public function setUp(): void {
        parent::setUp();
        // Test setup: create users, posts, set options, etc.
    }

    /**
     * Tear down test environment.
     */
    public function tearDown(): void {
        // Cleanup: delete test data, restore options
        parent::tearDown();
    }

    /**
     * Test that {feature} works correctly with valid input.
     */
    public function test_{feature}_with_valid_input() {
        // Arrange
        $input = 'valid input';

        // Act
        $result = wp_mcp_ai_function( $input );

        // Assert
        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertTrue( $result['success'] );
    }

    /**
     * Test that {feature} returns WP_Error with invalid input.
     */
    public function test_{feature}_returns_error_with_invalid_input() {
        $result = wp_mcp_ai_function( '' );
        $this->assertWPError( $result );
    }

    /**
     * Test that {feature} requires correct capability.
     */
    public function test_{feature}_requires_capability() {
        // Set unprivileged user
        wp_set_current_user(
            $this->factory->user->create( array( 'role' => 'subscriber' ) )
        );

        $result = wp_mcp_ai_function( 'input' );
        $this->assertWPError( $result );
        $this->assertEquals( 'forbidden', $result->get_error_code() );
    }
}
```

---

## Tool Testing Pattern

```php
/**
 * Tests for WP_MCP_AI_Tool_{Name}.
 */
class Test_Tool_{Name} extends WP_UnitTestCase {

    /**
     * @var WP_MCP_AI_Tool_{Name}
     */
    private $tool;

    public function setUp(): void {
        parent::setUp();
        $this->tool = new WP_MCP_AI_Tool_{Name}();

        // Create an admin user for privileged operations:
        $admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
        wp_set_current_user( $admin );
    }

    public function test_get_slug_returns_correct_slug() {
        $this->assertEquals( '{expected_slug}', $this->tool->get_slug() );
    }

    public function test_execute_create_action() {
        $result = $this->tool->execute(
            array( 'action' => 'create', 'name' => 'Test Item' ),
            array()
        );

        $this->assertIsArray( $result );
        $this->assertTrue( $result['success'] );
    }

    public function test_execute_requires_capability() {
        wp_set_current_user(
            $this->factory->user->create( array( 'role' => 'subscriber' ) )
        );

        $result = $this->tool->execute(
            array( 'action' => 'create' ),
            array()
        );

        $this->assertWPError( $result );
        $this->assertEquals( 'forbidden', $result->get_error_code() );
    }

    public function test_execute_returns_error_for_invalid_action() {
        $result = $this->tool->execute(
            array( 'action' => 'nonexistent_action' ),
            array()
        );

        $this->assertWPError( $result );
    }
}
```

---

## REST API Testing Pattern

```php
/**
 * Tests for /mcp-ai/v1/{endpoint}.
 */
class Test_{Endpoint}_REST extends WP_Test_REST_TestCase {

    public function setUp(): void {
        parent::setUp();
        $this->user_id = $this->factory->user->create( array( 'role' => 'editor' ) );
    }

    public function test_get_items_authenticated() {
        wp_set_current_user( $this->user_id );

        $request  = new WP_REST_Request( 'GET', '/mcp-ai/v1/{endpoint}' );
        $response = rest_do_request( $request );

        $this->assertEquals( 200, $response->get_status() );
        $this->assertArrayHasKey( 'data', $response->get_data() );
    }

    public function test_get_items_unauthenticated_returns_401() {
        wp_set_current_user( 0 );

        $request  = new WP_REST_Request( 'GET', '/mcp-ai/v1/{endpoint}' );
        $response = rest_do_request( $request );

        $this->assertEquals( 401, $response->get_status() );
    }
}
```

---

## Common Test Utilities

```php
// Create test user with role:
$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
wp_set_current_user( $user_id );

// Create test post:
$post_id = $this->factory->post->create( array(
    'post_type'   => 'mcp_ai_assistant',
    'post_status' => 'publish',
    'post_title'  => 'Test Assistant',
) );

// Assert WP_Error:
$this->assertWPError( $result );
$this->assertEquals( 'expected_code', $result->get_error_code() );

// Assert array structure:
$this->assertArrayHasKey( 'success', $result );
$this->assertArrayHasKey( 'data', $result );
$this->assertIsArray( $result['data'] );

// Assert hook fired:
$this->assertFalse( has_action( 'wp_mcp_ai_hook', 'my_callback' ) );
do_action( 'wp_mcp_ai_hook' );
// ...
```

---

## Minimum Test Coverage Per Story

Every story that modifies or creates a tool must have **at least 3 test methods**:
1. Happy path (valid input, expected result)
2. Error path (invalid input, returns `WP_Error`)
3. Capability check (unprivileged user is rejected)

REST endpoint stories need at minimum:
1. Authenticated GET/POST returns expected status code
2. Unauthenticated request returns 401
3. Invalid input returns 400

---

## Running Tests

### Option A: Docker (recommended for Windows / no local PHP)

```bash
# Prerequisites (once):
composer install                        # install dev dependencies
docker compose up -d                    # start WP + MySQL containers

# Run tests:
bash bin/run-tests-docker.sh                                   # all tests
bash bin/run-tests-docker.sh tests/test-admin-settings.php     # single file
bash bin/run-tests-docker.sh --filter='test_default_provider' tests/test-admin-settings.php
```

The script automatically:
- Creates the `wordpress_test` database if missing
- Refreshes the Composer autoloader (fixes stale bind-mount caches)
- Handles Git Bash path mangling (`MSYS_NO_PATHCONV`)
- Passes all arguments through to PHPUnit

> **Note:** After `composer install` or `composer dump-autoload`, restart Docker
> if tests fail with class-not-found errors — the bind mount can cache stale files.
> Shortcut: `docker compose down && docker compose up -d`

### Option B: Local PHP + MySQL

```bash
# Install test dependencies (first time only):
composer run test:install

# Run all tests:
composer run test

# Run a specific test file:
vendor/bin/phpunit tests/test-{name}.php

# Run tests with verbose output:
vendor/bin/phpunit --verbose

# Run with coverage (requires Xdebug):
vendor/bin/phpunit --coverage-html coverage/
```

### Option C: Codex / SQLite (self-contained, no Docker)

```bash
bash bin/codex-startup.sh               # download WP + SQLite, start server
composer run test                       # run tests against the Codex WP
```

---

## Coverage Policy (PHPUnit Test Coverage Gap-Filling Plan)

**Every PR that adds new code must add at least one PHPUnit test in the same PR.** Specifically:

| Change | Required tests |
|---|---|
| New base tool (`includes/tools/class-*.php`) | `tests/test-tool-{slug}.php` covering at minimum the unauthorised-user case + one happy path |
| New pro tool (`addons/pro/includes/tools/class-*.php`) | Test under `addons/pro/tests/` referencing the tool class name |
| New REST controller / route | Permission callback + schema + at least one happy path under `tests/rest/` or `tests/rest-api/` |
| New slash command (`includes/slash-commands/commands/class-*.php`) | `tests/test-slash-command-{name}.php` with output shape + capability gate + alias resolution |
| New harness layer (`includes/harness/`, `addons/pro/includes/harness/`) | Layer enable/disable + documented filter (`wp_mcp_ai_harness_*`) firing |
| New service class | Either a direct unit test or coverage via the REST/tool surface that consumes it |

### Baseline & non-regression gate

- The per-subsystem coverage floors live in [`tests/.coverage-baseline.json`](../tests/.coverage-baseline.json).
- The `PHPUnit` GitHub workflow runs `bin/find-untested-classes.sh --check` and fails any PR that drops the count of covered classes for a subsystem below its baseline.
- Floors **must only ratchet upward**. Never lower a floor without an explicit justification in the PR description.
- Locally, run `composer run test:gaps` to see the full list of untested classes per subsystem, or `composer run test:gaps:check` to verify the baseline before opening a PR.

### Recomputing the baseline after coverage improves

```bash
# Print current covered counts for all subsystems
bin/find-untested-classes.sh --check
# Then update tests/.coverage-baseline.json so subsystem_floors.<name>.covered_classes_min
# matches the new (higher) covered count, and bump test_file_floor.min_count if it grew.
```

The baseline file's `subsystem_floors` keys correspond 1:1 to the categories in §2 of the PHPUnit Test Coverage Gap-Filling Plan.

---

## Tool registry coverage smoke test

`tests/test-tool-registry-coverage.php` is a single data-driven smoke test that locks the contract for every registered tool in one place. It asserts:

1. `get_slug()` returns a non-empty string that survives `sanitize_key()` unchanged.
2. The parameter schema (from `get_parameters_schema()` or `get_definition()['parameters']`) contains no `'mixed'` types and every `type:'array'` declares `items`.
3. `get_required_capability()` (when present) resolves to a non-empty string or array of strings.
4. `execute()` does not throw when invoked by an unauthenticated caller (a logged-out user with no capabilities).

It is paired with two manifest files that list every tool-class file basename so `bin/find-untested-classes.sh` recognises the smoke test as covering the entire tool registry:

- `tests/tools/.coverage-manifest.txt` — base tools under `includes/tools/`
- `addons/pro/tests/tools/.coverage-manifest.txt` — pro tools under `addons/pro/includes/tools/`

**Whenever you add, remove or rename a tool class, regenerate the manifest:**

```bash
bin/generate-tool-coverage-manifest.sh
```

The smoke test itself includes an assertion that fails when the manifest is stale, so CI catches drift even if a contributor forgets the regen step.

When you want to add behavioural coverage for a high-risk tool (write/state-changing, external API, file/upload), add a dedicated test under `tests/tools/` (base) or `addons/pro/tests/tools/` (pro) — those tests stack on top of the smoke test rather than replacing it.

### Coverage matcher: kebab → PascalCase

`bin/find-untested-classes.sh` recognises a class as "covered" if any test file under `tests/` or `addons/*/tests/` references **either**:

1. The kebab-case file basename (e.g. `wp-mcp-ai-harness-profile`), as appears in the coverage manifests, or
2. The PascalCase class name derived from that basename (e.g. `WP_MCP_AI_Harness_Profile`), as appears in normal PHPUnit `use`/instance-of references.

The acronyms `WP`, `MCP`, and `AI` stay fully uppercase; every other segment is title-cased. So `wp-mcp-ai-pii-filter` matches `WP_MCP_AI_Pii_Filter`, and `wp-mcp-ai-tool-router-harness` matches `WP_MCP_AI_Tool_Router_Harness`.

Tests therefore do not need to mention class file basenames; referencing the class symbol naturally is enough to credit coverage.
