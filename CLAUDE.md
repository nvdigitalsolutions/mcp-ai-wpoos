# NV oOS (Open Operator System) — Claude Code Context

> This file is loaded every turn by Claude Code. Keep it focused and actionable.
> Last reviewed: **December 28, 2026** (v1.2.42) · Version: **2.69** — architecture detail moved to `docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md` (load on demand).

### Related Files

| File | Purpose |
|------|---------|
| [`MAINTAINER_MAP.md`](MAINTAINER_MAP.md) | Boot flow, directory map, build commands, Pro vs Base, canonical docs |
| [`AGENTS.md`](AGENTS.md) | Full AI agent inventory, BMAD roles, context-loading strategy |
| [`CONTRIBUTING.md`](CONTRIBUTING.md) | PR process, quality gates, GSD × BMAD methodology |
| [`CODEOWNERS`](CODEOWNERS) | Auto-review assignment per path |
| [`.github/copilot-instructions.md`](.github/copilot-instructions.md) | GitHub Copilot repo-level context |

---

## What This Is

NV oOS is a **WordPress plugin** providing an AI Assistant framework with ~1,730 tools (~354 base + ~1,376 Pro; live count via `WP_MCP_AI_Tool_Registry::get_tools()`), **33 per-toolkit MCP JSON-RPC servers** (including Phase 8: Pro Scheduler, FlowHub, Shopify Sync, EZuite), **OAuth 2.0 MCP authentication** (PKCE, hierarchical scopes, browser-based login), MCP protocol support, multi-provider AI (OpenAI, Gemini, Anthropic, Ollama, LM Studio, DeepSeek, OpenRouter, DigitalOcean Serverless Inference, HuggingFace, NVIDIA, Baseten, Kimi, Cloudflare, Z.AI), multi-provider voice/realtime (OpenAI Realtime, Gemini Live), ACP (Agent Client Protocol), Layer I jailbreak guardrails, Layer J Necessity Gate (irreversibility-weighted safety profiles), and Server-Sent Events streaming.

## PHP Compatibility — Critical

| Distribution | Minimum PHP | Location |
|-------------|-------------|----------|
| **Base plugin** (`includes/`, root `*.php`) | **PHP 8.1+** | WordPress.org compatible; Pro addon requires 8.2 |
| **Pro addon** (`addons/pro/`) | **PHP 8.2+** | Enums, fibers, readonly, named args OK |

**Base plugin:** No enums, no `readonly`, no union types, no named arguments, no match expressions.

## Naming Conventions

| Type | Pattern | Example |
|------|---------|---------|
| PHP Classes | `WP_MCP_AI_{Feature}_{Component}` | `WP_MCP_AI_Tool_Manage_Redirects` |
| Tool Classes | `WP_MCP_AI_Tool_{Name}` | `WP_MCP_AI_Tool_Web_Search` |
| Functions | `wp_mcp_ai_{name}()` | `wp_mcp_ai_get_assistant()` |
| Action Hooks | `wp_mcp_ai_{name}` | `wp_mcp_ai_before_tool_execution` |
| Filter Hooks | `wp_mcp_ai_{name}` | `wp_mcp_ai_tool_output` |
| Options | `wp_mcp_ai_{name}` | `wp_mcp_ai_settings` |
| CPT Slugs | `mcp_ai_{type}` | `mcp_ai_assistant` |
| Nonces | `wp_mcp_ai_{context}_{action}` | `wp_mcp_ai_assistant_save` |

**WooCommerce product attributes — call `set_id()`.** A `WC_Product_Attribute`
with `set_name( 'pa_brand' )` + term-ID options but no `set_id()` (so
`is_taxonomy()` is false) is stored as a *custom* attribute, and the product
page prints the **term IDs** (`1859`, `201`) instead of the labels. Build
taxonomy attributes with `set_id( wc_attribute_taxonomy_id_by_name( 'brand' ) )`
+ term-ID options; custom attributes take option *names* as strings. See
[`.context/conventions.md`](.context/conventions.md) → "WooCommerce Product
Attributes".

## File Structure

```
mcp-ai-wpoos.php                        ← Plugin entry point
mcp-ai-wpoos-base.php                   ← Base-only entry point
includes/
├── bootstrap/                          ← Boot: constants → autoload → hooks → loader
├── class-wp-mcp-ai-plugin.php          ← Main singleton + DI container
├── class-wp-mcp-ai-rest.php            ← Core REST API + agentic loop
├── class-wp-mcp-ai-tool-registry.php   ← Tool registry singleton (~1,730 tools total; live count is authoritative)
├── class-wp-mcp-ai-transcript-retention.php ← Chat transcript retention (base)
├── rest/                                ← REST controllers incl. class-wp-mcp-ai-sse-session-store.php (legacy MCP HTTP+SSE session store, v1.1.55)
├── security/                           ← Security infrastructure (13 classes: request guard, posture, AI safety guard, destructive ops gate, URL guard, concurrency guard, cost tracker, API key store, CSP headers, audit logger, load guard, read-only profile gate, CORS guard)
├── tools/                              ← base tool implementations (~354 classes; live count is authoritative)
│   ├── okf/                            ← OKF knowledge tools (10 tools)
├── services/                           ← 30+ service classes
├── admin/                              ← WordPress admin UI
├── blueprints/                         ← Unified blueprint installer + import tools
├── slash-commands/                     ← /help, /ship, /compact, /context, etc.
├── integrations/                       ← JetEngine, Elementor, Auth0
├── a2a/                                ← Agent-to-Agent protocol
├── okf/                                ← OKF engine (parser, reader, writer)
├── harness/                            ← LLM Harnessing subsystem (Layers A–H)
└── interfaces/                         ← PHP interfaces
lib/core/                               ← Framework-agnostic AI engine (nvoos/core, PHP 8.2+)
├── src/Domain/Contract/                ← 32 domain interfaces (ports)
├── src/Application/                    ← ChatOrchestrator, ProviderRouter, ToolRegistry, SkillRegistry
├── src/Infrastructure/                 ← 12 AI provider clients, SSE handler, cost calculator
└── src/Tool/                           ← 109 framework-agnostic tool classes
addons/pro/
├── mcp-ai-wpoos-pro.php                ← Pro entry (auto-loaded, no WP plugin header)
├── includes/
│   ├── class-wp-mcp-ai-memory-retention.php ← Agent memory retention (Pro)
│   ├── tools/                          ← ~800+ pro tools
│   │   ├── cloudways/                  ← Cloudways Toolkit (60 tools + API v2 client)
│   │   ├── crm/                        ← CRM Toolkit (70+ tools, 5 phases)
│   │   ├── dietpi/                     ← DietPi Pro Toolkit (19+ tools, 3 phases)
│   │   └── ...
│   ├── mcp-servers/                    ← Per-toolkit MCP JSON-RPC servers (33 total)
│   │   ├── servers/                    ← Server implementations (Pro Scheduler, FlowHub, Shopify, EZuite, etc.)
│   │   ├── class-wp-mcp-ai-oauth-server.php  ← OAuth 2.0 Authorization Server (MCP Auth Spec)
│   │   ├── class-wp-mcp-ai-oauth-rest.php    ← OAuth REST endpoints
│   │   └── trait-wp-mcp-ai-scheduled-toolkit-server.php
│   ├── cloudways/                      ← Cloudways API v2 OAuth client + helpers
│   └── ...                             ← Pro admin, REST, services
addons/
├── fleet-operator/                      ← Hermes Fleet Operator addon (scoped op_ credentials, MCP tools/list scoping, WP-CLI)
├── media-worker/                        ← Media Worker sidecar (v3.0.0, multi-tenant + security-hardened)
├── librechat/                          ← LibreChat addon (code interpreter, speech)
├── nvoos-astro-bridge/                  ← NV oOS Astro Bridge addon (v1.1.0)
├── checkout-api/                        ← Checkout API addon (v0.1.0, vendor-side Stripe checkout/licensing)
├── schedule-anything/                  ← Schedule Anything SaaS platform
└── ...                                 ← 27 addons total
```

## Security — Non-Negotiable

Every code change must:
- **Sanitize input**: `sanitize_text_field()`, `absint()`, `sanitize_email()`, `wp_kses_post()`
- **Escape output**: `esc_html()`, `esc_attr()`, `esc_url()`, `wp_json_encode()`
- **Check capabilities**: `current_user_can()` before every privileged operation
- **Verify nonces**: `check_ajax_referer()` or `wp_verify_nonce()` for state changes
- **ABSPATH guard**: Every non-root PHP file starts with `if ( ! defined( 'ABSPATH' ) ) { exit; }`
- **Prepared queries**: Always `$wpdb->prepare()` — never string-concatenate SQL
- **HMAC-signed policy tokens**: When server-controlled config crosses a client boundary (e.g. shortcode attrs via JS AJAX), sign it with `wp_hash()` + short expiry. Client sends opaque token; server verifies HMAC and expiry. Canonical impl in `class-wp-mcp-ai-professional-selector-shortcode.php`.
- **Path traversal prevention**: Before recursive filesystem ops, `realpath()` the target and validate containment within the allowed base directory via `strpos()`. Abort + log security event if containment fails.
- **Admin-post CSRF**: `admin-post.php` endpoints must call `check_admin_referer()` at entry with a per-toolkit nonce action.

## Third-Party Attribution

When a file is **derived from**, **heavily inspired by**, or **wraps** an upstream open-source project, add `@link` and `@credit` tags to the file-level PHPDoc:

```php
/**
 * Class summary.
 *
 * @link    <upstream URL>
 * @credit  <upstream project name> by <author> (<license>)
 * @package WP_MCP_AI
 */
```

The full repo-wide attribution index — every Composer package, npm dependency, Python requirement, vendored asset, bundled skill, font, model weight, and methodology — lives in [`CREDITS.md`](CREDITS.md) at the repo root. The shipped surfaces it covers are declared in [`credits.scope.json`](credits.scope.json); development-only and generated manifests are listed under `exclude` with a reason. When you add or update a dependency, update `CREDITS.md` (or run `npm run credits:draft` and merge the row), `docs/project/THIRD_PARTY_ASSETS.md` (for the JS update procedure), and the relevant per-addon `README.md` Credits section. Verify with `npm run credits:check:versions`. For Pro npm packages, the `get_package_definitions()` array in `addons/pro/includes/admin/class-wp-mcp-ai-pro-packages-settings-page.php` powers the in-product Credits surface — keep its `homepage` / `license` / `copyright` fields in sync.

## Tool Implementation Pattern

```php
class WP_MCP_AI_Tool_Example extends WP_MCP_AI_Tool_Base {
    public function get_slug() { return 'example_tool'; }
    public function get_definition() {
        return array(
            'name'                => 'Example Tool',
            'description'         => 'LLM-facing description.',
            'required_capability' => 'edit_posts',
            'parameters'          => array(
                'type'       => 'object',
                'properties' => array( /* ... */ ),
                'required'   => array( 'action' ),
            ),
        );
    }
    public function execute( $arguments, $context ) {
        if ( ! current_user_can( $this->get_required_capability() ) ) {
            return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos' ) );
        }
        // Sanitize, implement, return array or WP_Error
    }
}
```

Tools may optionally implement `WP_MCP_AI_Tool_Usage_Guidance_Interface`: `get_description()` stays short (admin UI), while guidance (`when_to_use` / `when_not_to_use` / `related_tools` / `notes`) is assembled into the model-facing payload as a `[Usage: …]` suffix by `WP_MCP_AI_Tool_Registry::get_model_facing_description()`. Enforced by the `WPMCPAI.Tools.ToolDescriptionGuidance` sniff (advisory severity 0 during roll-out). See [`docs/features/tool-description-guidelines.md`](docs/features/tool-description-guidelines.md).

## Tool Return Format — Canonical Envelope

Every tool's `execute()` method returns **exactly one of two shapes**. This is the canonical envelope enforced repo-wide (see [Unix Theory Compliance Proposal §2.2](docs/project/proposals/UNIX_THEORY_COMPLIANCE_ENHANCEMENT_PROPOSAL.md#22-canonical-return-envelope)).

```php
// SUCCESS — array with success/message/data:
return array(
    'success' => true,
    'message' => __( 'Done.', 'mcp-ai-wpoos' ),  // Translated, human-readable.
    'data'    => $results,                        // Serialisable via wp_json_encode().
);

// FAILURE — ALWAYS WP_Error, never an array with 'success' => false:
return new WP_Error( 'error_code', __( 'Error message.', 'mcp-ai-wpoos' ), $extra_data );
```

**Rules:**
- ✅ Success returns an array with at minimum `success => true` and `message`. `data` is the only pipeable payload — keep it serialisable.
- ✅ Failure **must** use `WP_Error`. The agentic loop already normalises `WP_Error` correctly for the model.
- ❌ Do **not** return `array( 'success' => false, 'message' => ... )` for errors. It defeats observability subscribers and produces inconsistent reasoning signals for the LLM.
- 🛠️ For success responses, compose [`trait-wp-mcp-ai-tool-envelope.php::format_success_response()`](includes/tools/trait-wp-mcp-ai-tool-envelope.php) — `use WP_MCP_AI_Tool_Envelope;` and call `$this->format_success_response( $message, $data )`. Tools that also need the broader chat-response helpers (`format_chat_response`, `format_collection_response`, `format_empty_result_response`, `ensure_response_message`) should `use WP_MCP_AI_Tool_Chat_Response;` instead — it composes the envelope trait, so `format_success_response()` is identical from both.

## Tool Sanitisation — Two-Gate Rule

Every tool's `execute()` method must satisfy two gates (Unix Theory Compliance §2.6, Phase P6):

- **Gate 1 — Sanitize at entry:** all `$arguments[...]` values are sanitised at the top of `execute()` **before** any business logic (use `absint`, `sanitize_text_field`, `sanitize_key`, `wp_kses_post`, `esc_url_raw`, etc.).
- **Gate 2 — Escape at exit:** every value returned in the canonical-envelope `data` array — and every value inserted into a database, redirect URL, response header, or rendered HTML — is escaped/prepared (use `esc_html`, `esc_attr`, `esc_url`, `wp_json_encode`, `$wpdb->prepare()` with placeholders).

The repo enforces the two highest-risk Gate-1 violations via the PHPCS sniff `WPMCPAI.Tools.SanitizeAtEntry` (severity 5 — visible under `composer run lint`, silent under `composer run lint:base`). The sniff warns when `$arguments[...]` is interpolated into a double-quoted string or concatenated with `.` outside a recognised safe wrapper. Full sanitiser / escaper allow-list and rationale: [`docs/project/proposals/audits/P6-sanitize-escape-codification-2026-05.md`](docs/project/proposals/audits/P6-sanitize-escape-codification-2026-05.md).

## File Headers — Cross-Language Contract (P8–P12)

Every first-party source file opens with two things:

1. **Licence** — one `SPDX-License-Identifier` line equal to the nearest manifest
   (`.github/docs-scopes.json`; `UNLICENSED` → `LicenseRef-Proprietary`).
2. **Purpose** — `@fileoverview` (TS/JS/Astro) or `//!` (Rust), sized to the file
   class: 1–5 lines for a module (responsibility, invariant, non-goal), 1–3 for a
   test/config, none for generated code.

Never add `@package` or `@since` to TS/Rust headers: ownership lives in the
folder README, and stability uses TSDoc release tags. Gates:
`composer run docs:check-file`, `composer run docs:check-file:strict`, and the
`Docs Contract` workflow (`--new-files-only` on PRs). Full contract:
[`docs/developer/file-header-convention.md`](docs/developer/file-header-convention.md).

## Base vs Pro Decision

- **Base:** Core WordPress functionality, no third-party APIs, useful to any site
- **Pro:** Paid APIs (Shopify, Upwork), optional plugins (JetEngine, WooCommerce), healthcare, enterprise
- **Constants:** `WP_MCP_AI_BASE_VERSION = true` (~354 base tool classes) or `false` (~1,730 total; live count via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative)
- **Guard:** `if ( ! defined( 'WP_MCP_AI_BASE_VERSION' ) || ! WP_MCP_AI_BASE_VERSION ) { /* pro code */ }`

## Key Architecture Patterns

> Full subsystem detail and per-release notes live in
> [`docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md`](docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md)
> — load it when working on a subsystem below.

| Area | Key points | Detail |
|------|------------|--------|
| **Lifecycle hooks (60+)** | `wp_mcp_ai_before_tool_execution` / `after_tool_execution`, `before_chat_request` / `after_chat_response`, `register_tools`, `cost_calculated`, `slash_commands_initialized` | `docs/reference/hooks/hooks-reference.md` |
| **Agentic loop** | `class-wp-mcp-ai-rest.php` iterates tool calls, validates TPM budget, strips orphaned calls; filter `wp_mcp_ai_max_agentic_iterations` | moved doc |
| **MCP endpoint** | JSON-RPC 2.0 at `POST /mcp-ai/v1/mcp` (Streamable HTTP); JSON-RPC errors return HTTP 200; GET/HEAD exempt from the rate limit; legacy SSE gated by `WP_MCP_AI_LEGACY_SSE_ENABLED`; async waits ~45s | moved doc · `docs/developer/implementation-plan-mcp-agent-compat.md` |
| **Tool registry** | singleton `WP_MCP_AI_Tool_Registry::get_instance()`; `wp_mcp_ai_register_tools`; capability flags `read-only`/`write`/`state-changing`/`cacheable`/`external-api`; canonical return envelope + two-gate sanitisation | `.context/tool-registry.md` |
| **Orchestration phases 1–7** | HITL `WP_MCP_AI_Approval_Queue`, prompt-injection detector, OTel, sub-agents (`WP_MCP_AI_Sub_Agent_Dispatcher`), durable runs, triggers; JetEngine CCT bootstraps on `init` priority 11+ | moved doc |
| **DSpark optimisations (v1.6.0)** | speculative tool execution, orchestration depth scheduler, hybrid plan generator, tiered model routing, chain acceptance tracker | moved doc |
| **Provider clients (15)** | OpenAI, Gemini, Anthropic, Ollama, LM Studio, DeepSeek, OpenRouter, DigitalOcean, HuggingFace, NVIDIA, Baseten, Kimi, Cloudflare, Z.AI — circuit breakers on all clients | moved doc |
| **Voice / realtime** | OpenAI Realtime, Gemini Live | moved doc |
| **Slash commands** | `/slug` command system | moved doc |
| **Paper Store** | file-backed collections (knowledge, prompts, workflows) | moved doc |
| **Shared Analytics Service (Pro)** | Pro analytics service | moved doc |
| **OKF engine** | Open Knowledge Format v0.1/v0.2 concepts, 6 MCP tools | `docs/features/okf-integration.md` |
| **Agent Client Protocol (ACP)** | JSON-RPC 2.0 server in `includes/acp/` | moved doc |
| **LLM Harnessing (Layers A–J)** | | `docs/features/llm-harness.md` |
| **Chat-client Memory Bridge** | | `docs/features/memory/chat-client-integration.md` |
| **SSE streaming** | | moved doc |
| **Agent Skills (runtime)** | bundled skills (base/Pro), remote catalogues, progressive disclosure | `docs/features/agent-skills.md` |
| **Context window management** | tiktoken, token-budget capping | `docs/features/context-window-management.md` |
| **Transcript & memory retention** | | moved doc |
| **Layer I guardrails · Layer J Necessity Gate** | jailbreak prevention · irreversibility-weighted safety profiles | `docs/features/layer-i-guardrails.md` |
| **Security infrastructure (13 classes)** | Request Guard, Security Posture, AI Safety Guard, Destructive Ops Gate, URL Guard, Concurrency Guard, Cost Tracker, API Key Store, CSP Headers, Audit Logger, Load Guard, Read-Only Profile Gate, CORS Guard | `docs/features/security-infrastructure.md` · `.context/security-checklist.md` |
| **lib/core (nvoos/core)** | framework-agnostic contracts + WordPress adapters | `.context/oos-engine.md` |
| **Release notes (v1.1.40 → v1.2.x)** | per-version architecture notes | moved doc · `CHANGELOG.md` |

## Build & Test Commands

```bash
# ── Docker (recommended on Windows) ──
bash bin/run-tests-docker.sh                             # all tests
bash bin/run-tests-docker.sh tests/test-foo.php           # single file
bash bin/run-tests-docker.sh --filter='test_bar'          # filter by name

# ── Local PHP + MySQL ──
# Before every PR:
composer run lint:base && composer run test

# Full CI check:
composer run ci:all && npm run build

# Quick checks:
composer run lint          # PHPCS full codebase
composer run format        # PHPCBF auto-fix
composer run lint:compat   # PHP 8.1-8.4 compatibility
npm run lint:js            # ESLint
npm test                   # Jest
```

## Commit Convention

```
feat(scope): brief description
fix(scope): brief description
docs(scope): brief description
test(scope): brief description
```

Never commit as a placeholder (`x <x@x`), and never add a `Co-authored-by`
trailer for tooling with no real account: GitHub credits that email's account as
a contributor, and a squash merge copies the trailer onto the default branch.
Run `composer run quality:commit-identity` before pushing
(rules: `docs/developer/git-identity-hygiene.md`).

## Context Engineering Files

| File | When to Load |
|------|-------------|
| `.context/conventions.md` | Always — naming, style, PHP compat |
| `.context/security-checklist.md` | Always — security requirements |
| `.context/tool-registry.md` | Working on tools |
| `.context/settings-storage.md` | Working on settings, credentials, import/export |
| `.context/rest-api.md` | Working on REST endpoints |
| `.context/chat-ui.md` | Working on frontend chat |
| `.context/testing.md` | Writing PHPUnit tests |
| `.context/pro-vs-base.md` | Base vs Pro decisions |
| `.context/image-identification.md` | Working on the image identification ladder (identify_image + Cloud Vision / perceptual-hash / OCR tools) |
| `docs/reference/hooks/hooks-reference.md` | Working with plugin hooks |
| `docs/features/llm-harness.md` | Working on LLM Harnessing (Layers A–J) |
| `docs/features/memory/chat-client-integration.md` | Working on Chat-client Memory Bridge / Drawer |
| `docs/features/agent-skills.md` | Working on Agent Skills bundling / curation / catalogues |
| `docs/features/context-window-management.md` | Working on context-window validation / tiktoken / tool capping |
| `docs/features/paper-store.md` | Working on Paper Store tools, REST API, or remote dispatch |
| `docs/features/remote-sites.md` | Working on Remote Site Manager, connections, or CPT auto-discovery |
| `docs/reference/mcp-protocol-version-negotiation.md` | Working on MCP protocol compatibility / client negotiation |
| `docs/features/pro-toolkit-optimization.md` | Working on Pro toolkit optimization classes |
| `docs/features/dietpi-pro-toolkit.md` | Working on DietPi server management tools |
| `docs/operations/production-hardening-guide.md` | Working on production security hardening (WAF, OAuth, DICOM) |
| `docs/developer/api-key-encryption.md` | Working on API key storage/encryption |
| `docs/developer/dicom-phi-handling.md` | Working on DICOM/healthcare PHI handling |
| `docs/reference/admin/security-settings.md` | Working on security admin settings |
| `addons/pro/includes/analytics/README.md` | Working on Shared Analytics Service / platform adapters |

## OpenAI Schema Compatibility

- OpenAI rejects `'mixed'` type and multi-type arrays `type:['string','number']` — use `anyOf` instead
- Array types **must** include `'items'`
- The `sanitize_parameters_for_openai()` method provides a safety net but tools should declare correct schemas

## Guest Tool Permissions

Guest execution requires `guest_request` flag in tool context. Pattern:
```php
if ( ! empty( $context['guest_request'] ) && ! empty( $context['assistant_id'] ) ) {
    // Allow guest bypass
}
```

---

## Coding Behavior Guidelines
<!-- Derived from Andrej Karpathy's observations on LLM coding pitfalls — https://github.com/forrestchang/andrej-karpathy-skills -->

**Tradeoff:** These guidelines bias toward caution over speed. For trivial tasks, use judgment.

### 1. Think Before Coding

**Don't assume. Don't hide confusion. Surface tradeoffs.**

Before implementing:
- State your assumptions explicitly. If uncertain, ask.
- If multiple interpretations exist, present them — don't pick silently.
- If a simpler approach exists, say so. Push back when warranted.
- If something is unclear, stop. Name what's confusing. Ask.

### 2. Simplicity First

**Minimum code that solves the problem. Nothing speculative.**

- No features beyond what was asked.
- No abstractions for single-use code.
- No "flexibility" or "configurability" that wasn't requested.
- No error handling for impossible scenarios.
- If you write 200 lines and it could be 50, rewrite it.

Ask yourself: "Would a senior engineer say this is overcomplicated?" If yes, simplify.

### 3. Surgical Changes

**Touch only what you must. Clean up only your own mess.**

When editing existing code:
- Don't "improve" adjacent code, comments, or formatting.
- Don't refactor things that aren't broken.
- Match existing style, even if you'd do it differently.
- If you notice unrelated dead code, mention it — don't delete it.

When your changes create orphans:
- Remove imports/variables/functions that YOUR changes made unused.
- Don't remove pre-existing dead code unless asked.

The test: Every changed line should trace directly to the user's request.

### 4. Goal-Driven Execution

**Define success criteria. Loop until verified.**

Transform tasks into verifiable goals:
- "Add validation" → "Write tests for invalid inputs, then make them pass"
- "Fix the bug" → "Write a test that reproduces it, then make it pass"
- "Refactor X" → "Ensure tests pass before and after"

For multi-step tasks, state a brief plan:
```
1. [Step] → verify: [check]
2. [Step] → verify: [check]
3. [Step] → verify: [check]
```

Strong success criteria let you loop independently. Weak criteria ("make it work") require constant clarification.

---

## Multi-Agent Ecosystem

This repository is developed by multiple AI coding agents. You (Claude Code) are one of them.

| Agent | Context File | Overlap with CLAUDE.md |
|-------|-------------|----------------------|
| **Claude Code** | This file (`CLAUDE.md`) | — |
| **GitHub Copilot** | `.github/copilot-instructions.md` | Shares coding standards, tool patterns |
| **GitHub Custom Agents** | `.github/agents/*.agent.md` | Role-specific only — defers to `AGENTS.md` / `CLAUDE.md` / `.context/` for shared rules (see layering rule below) |
| **OpenAI Codex** | `.codex/startup.sh` | Sandbox bootstrap only |
| **BMAD Agents** | `.bmad/agents/*.yaml` | Specialized workflow roles (6 agents) |

**Layering rule for `.github/agents/`:** Those files hold only agent-specific metadata + behavior (frontmatter, scope, examples, refusals). They MUST NOT restate naming/security/PHP-compat/architecture rules — those live in `AGENTS.md`, `CLAUDE.md`, and `.context/`. If you (Claude Code) are asked to author or edit a `*.agent.md` file, keep it slim and link to the canonical sources. See [`AGENTS.md` §2 "Layering rule"](AGENTS.md) for the full rule.

> **GSD Core upstream:** The GSD context-engineering methodology used by this project is now standardised as [`open-gsd/gsd-core`](https://github.com/open-gsd/gsd-core) (`npx @opengsd/gsd-core@latest`). NV oOS was an early adopter and implementation proving ground for the Discuss→Plan→Execute→Verify→Ship phase loop that gsd-core productises. The `.bmad/` agent definitions and `.context/` files in this repo remain NV oOS-specific instantiations of those patterns.

**Key points for Claude Code sessions:**
- Load `.context/conventions.md` + `.context/security-checklist.md` at minimum for every session.
- Load subsystem-specific context files (listed in "Context Engineering Files" above) only when working on that subsystem.
- **When editing files inside `includes/<folder>/`, also read `includes/<folder>/README.md` first.** Folder READMEs declare each folder's purpose, public surface, and neighbors, and tell you which `.context/*.md` files to also load. See [`docs/developer/folder-readme-convention.md`](docs/developer/folder-readme-convention.md). The same applies to `addons/pro/includes/<folder>/README.md` and `lib/<package>/src/<folder>/README.md`.
- If a BMAD workflow is active, the orchestrator agent coordinates — follow the phase gates documented in `CONTRIBUTING.md`.
- Do **not** duplicate work that another agent has already completed. Check `git log` for recent commits by other agents.

Full agent inventory: [`AGENTS.md`](AGENTS.md)

---

## Troubleshooting

### Common Claude Code pitfalls in this repo

| Symptom | Cause | Fix |
|---------|-------|-----|
| `str_contains()` / `match` flagged by `lint:compat` | Stale `testVersion` in the rule, not the code | Floor is PHP 8.1 — both are allowed; the rule pins `testVersion 8.1-8.4` |
| Tool schema rejected by OpenAI | `'mixed'` type or missing `'items'` on arrays | Use `anyOf` for unions; always include `'items'` on arrays |
| PHPCS error on `shell_exec()` | WordPress.org compliance | Use `proc_open()` for external processes |
| Tests fail with "table not found" | Test DB not bootstrapped | Run `composer run test:install` first |
| Tests fail with "Class not found" in Docker | Bind mount cached stale `vendor/` | Run `docker compose down && docker compose up -d` |
| Paths mangled on Git Bash (`C:/Program Files/Git/...`) | MSYS path conversion | Use `bash bin/run-tests-docker.sh` (auto-handles it) |
| Pro tools missing at runtime | `WP_MCP_AI_BASE_VERSION` is `true` | Set to `false` or remove the constant |
| Context window too large | Loading all `.context/` files | Load only the subsystem files you need (GSD 30% rule) |
| Fatal error in `rest_dispatch_request` | `wrap_dispatch` param order mismatch with WP >= 6.5 | WP 6.5+ filter passes 5 params: `($result, $wp_rest_server, $request, $route, $handler)`. Ensure handler matches. See `includes/security/class-wp-mcp-ai-request-guard.php` for canonical pattern. |

### Useful debug commands

```bash
# Run unified health diagnostics (WP/PHP version, tool registry, DLQ, async queue, providers)
wp mcp-ai health
wp mcp-ai health --format=json

# Quick version info
wp mcp-ai version

# Check if plugin is active and which mode
wp option get wp_mcp_ai_settings --format=json | grep -i version

# List recently registered tools
wp eval "echo count(WP_MCP_AI_Tool_Registry::get_instance()->get_tools());"

# View recent plugin errors
wp option get wp_mcp_ai_recent_errors --format=json

# Clear all NV oOS caches (settings, tool registry, WP object cache)
wp mcp-ai cache clear

# Clear ring-buffer logs
wp mcp-ai log clear
wp mcp-ai log clear --type=errors --yes

# Retry a failed async job
wp mcp-ai queue retry <job-id>

# Show job details
wp mcp-ai queue show <job-id>

# Bulk retry failed jobs (with dry-run preview)
wp mcp-ai bulk retry-failed
wp mcp-ai bulk retry-failed --dry-run --limit=10

# Update an assistant from CLI
wp mcp-ai assistant update 42 --title="New Name" --model=gpt-4o

# Import an assistant from JSON
wp mcp-ai assistant import --file=assistant-42.json
```
