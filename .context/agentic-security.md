# Agentic Security Crosswalk — MCP Security & OWASP Agentic Top 10

> **Load when** working on agentic security, MCP auth, OAuth, multi-agent surfaces, or
> answering "is this risk covered?" — maps the **8 MCP security best-practice controls**
> (spec 2025-11-25) and the **OWASP Top 10 for Agentic Applications 2026 (ASI01–ASI10)**
> to the repo's actual controls and tests.
>
> Verified against the tree on **2026-12-28** (Proposal 234 §2.3). Every "covered" row names
> a class/file **and** a test. Rows marked **Partial / gap** link to tracked issues in §C.
>
> Sources: [MCP security best practices 2025-11-25](https://modelcontextprotocol.io/specification/2025-11-25/basic/security_best_practices) ·
> [OWASP Top 10 for Agentic Applications 2026](https://genai.owasp.org/resource/owasp-top-10-for-agentic-applications-for-2026/)

---

## A. MCP security best practices (spec 2025-11-25)

| # | Control | Repo control | Evidence (tests) | Verdict |
|---|---|---|---|---|
| M-1 | **Confused deputy** — per-client consent, exact redirect URI, state validation | `addons/pro/includes/mcp-servers/class-wp-mcp-ai-oauth-rest.php` → `handle_authorize()` / `handle_consent_step()` (browser request renders consent page and mints no code; nonce-bound Allow/Deny); `addons/pro/includes/mcp-servers/class-wp-mcp-ai-oauth-server.php` → `validate_redirect_uri()` | `addons/pro/tests/test-oauth-authorize-hardening.php` (exact registered URI, unregistered rejected, consent-without-nonce rejected, code only after consent, redirect mismatch on token exchange) | **Covered** |
| M-2 | **Token passthrough** — server MUST NOT accept tokens not issued for it | `includes/mcp/class-wp-mcp-ai-oauth-resource-server.php` → `audience_matches_resource()`; error code `wp_mcp_ai_invalid_bearer_audience` | `tests/security/test-mcp-oauth-token-validation.php` | **Covered** |
| M-3 | **SSRF** — HTTPS, block private/loopback/link-local, validate redirect targets | `includes/security/class-wp-mcp-ai-url-guard.php` | `tests/security/test-ssrf-protection.php`, `tests/security/test-url-guard.php` | **Covered** |
| M-4 | **Session hijacking** — no sessions-as-auth, non-deterministic IDs, bind to credential/user | `includes/rest/class-wp-mcp-ai-sse-session-store.php` — `wp_generate_uuid4()` / `random_bytes(16)`, session bound to credential hash checked with `hash_equals()` (`is_owner`) | `tests/security/test-sse-auth-cors.php`, `tests/security/test-sse-rate-limiting.php` | **Covered** |
| M-5 | **Local MCP server compromise** — pre-config consent, exact command shown | N/A for the plugin: it is an MCP **server**, not a local MCP client config UI. Outbound Remote Sites connections are admin-only — `addons/pro/includes/rest/class-wp-mcp-ai-pro-remote-sites-rest-controller.php::permissions_check` requires `manage_options` | — | **N/A** (server-side); admin-gated client config |
| M-6 | **OAuth URL validation** — `http(s)` only; reject `javascript:`/`data:`/`file:`; no shell URL opening | OAuth server `validate_redirect_uri()`: absolute URL, HTTP(S) only, plain HTTP loopback-only, no wildcard/fragment/userinfo; authorize uses `esc_url_raw()` | `addons/pro/tests/test-oauth-authorize-hardening.php` (`test_register_rejects_plain_http_non_loopback`, `test_register_rejects_wildcard_fragment_and_userinfo_uris`, `test_resource_must_be_https_or_loopback`) | **Covered** (server-side); third-party provider auth endpoints are fixed provider constants, not user-supplied URLs |
| M-7 | **stdio transport / proxy escalation** | N/A — the plugin exposes HTTP/REST/SSE only; no stdio proxy or child-process MCP spawn surface in plugin code | — | **N/A** |
| M-8 | **Scope minimisation** — minimal baseline scopes, incremental elevation, no omnibus scopes | `addons/pro/includes/mcp-servers/class-wp-mcp-ai-oauth-server.php` → hierarchical scopes (`get_supported_scopes`, `normalize_scopes`, `scope_satisfies`, `validate_scope_string` rejects unknown scopes); `includes/mcp/class-wp-mcp-ai-oauth-resource-server.php::get_supported_scopes()` defaults to `site:read`, `content:write` | `addons/pro/tests/test-oauth-authorize-hardening.php::test_unknown_scope_rejected` | **Covered** — ⚠️ `issue_tokens()` defaults to the broad `SCOPE_MCP` when no scope is requested (tracked: #9186) |

## B. OWASP Top 10 for Agentic Applications 2026 (ASI01–ASI10)

| ID | Risk | Repo control | Evidence (tests) | Verdict |
|---|---|---|---|---|
| ASI01 | **Agent Goal Hijack** — treat retrieved content as untrusted; constrain objectives | `includes/security/class-wp-mcp-ai-ai-safety-guard.php` (prompt-injection screening + PII redaction, enforced at `wp_mcp_ai_pre_chat_message` / `wp_mcp_ai_chat_messages` / `wp_mcp_ai_pre_response_render`); `includes/harness/class-wp-mcp-ai-guardrails.php` (Layer I); `lib/core/src/Application/Security/UntrustedContentGuard.php` (Proposal 198, off by default) | `tests/security/test-ai-safety-guard.php`, `lib/core/tests/Unit/Application/Security/UntrustedContentGuardTest.php` | **Covered** |
| ASI02 | **Tool Misuse & Exploitation** — least-agency tool scoping; parameter validation | `includes/class-tool-registry.php` capability flags; `includes/security/class-wp-mcp-ai-read-only-profile-gate.php`; `includes/security/class-wp-mcp-ai-destructive-ops-gate.php` | `tests/security/test-chat-profile-gate.php`, `tests/security/test-destructive-ops-gate.php`, `tests/security/test-tool-scope-sanity.php` | **Covered** |
| ASI03 | **Identity & Privilege Abuse** — per-agent identity; short-lived scoped credentials | `includes/security/class-wp-mcp-ai-api-key-store.php`; credential tokens + expiry; hierarchical OAuth scopes (`addons/pro/includes/mcp-servers/class-wp-mcp-ai-oauth-server.php`); guest tokens are deliberately limited | `tests/security/test-api-key-encryption.php`, `tests/security/test-auth-split-brain.php`, `tests/security/test-credentials-expiry.php` | **Covered** |
| ASI04 | **Agentic Supply Chain** — signed components; AIBOM/provenance | `bin/vet-npm-package.mjs` + `bin/vet-composer-package.mjs` (external-source vetting gate); `CREDITS.md`, `credits.scope.json`, `REUSE.toml`, `bin/verify-credits.mjs`, `THIRD_PARTY_NOTICES.md`; `mcp-ai-wpoos-dependabot-loop` skill | CI gates (`credits:check`, `credits:licenses`) | **Partial** — vetting + attribution covered; no AIBOM / signed provenance attestation for published packages — tracked: #9187 |
| ASI05 | **Unexpected Code Execution** — sandboxed execution; deny-by-default egress | `addons/pro/includes/tools/architect-agent/class-wp-mcp-ai-tool-execute-shell-command.php` — requires `manage_options` + `WP_MCP_AI_ALLOW_SHELL_TOOLS`, dangerous-command regex blocklist, `proc_open` with timeout; `includes/security/class-wp-mcp-ai-url-guard.php` (egress); read-only profile + destructive-ops gates | `tests/security/test-url-guard.php`, `tests/security/test-ssrf-protection.php`, `tests/security/test-destructive-ops-gate.php` | **Partial** — controls are capability-gated + allowlist; no OS-level sandbox for the shell tool — tracked: #9188 |
| ASI06 | **Memory & Context Poisoning** — validated memory writes; ephemeral context | `lib/core/src/Application/Security/UntrustedContentGuard.php`, `TurnTrustTracker.php`, `QuarantineRegistry.php`, `SharedStateAccessGuard.php`, `Domain/ValueObject/ContentTrust.php` (Proposal 198, default off); `wake_up_context` behind the shared-state guard | `lib/core/tests/Unit/Application/Security/UntrustedContentGuardTest.php`, `QuarantineRegistryTest.php`, `SharedStateAccessGuardTest.php`, `ContentTrustTest.php` | **Covered** (opt-in) |
| ASI07 | **Insecure Inter-Agent Communication** — mutual auth; signed messages | `includes/rest/class-wp-mcp-ai-rest-a2a-controller.php::permissions_check_a2a()` (A2A enabled, version check, authenticated); `includes/a2a/*`; `includes/class-wp-mcp-ai-mesh-router.php` | `tests/test-a2a.php`, `tests/test-mesh-router.php`, `tests/test-mesh-peer-sites-validation.php` | **Partial** — peer auth is shared key/nonce/bearer; no signed messages or mTLS between mesh peers — tracked: #9189 |
| ASI08 | **Cascading Failures** — blast-radius isolation; circuit breakers | `includes/security/class-wp-mcp-ai-concurrency-guard.php`, `class-wp-mcp-ai-cost-tracker.php`, `class-wp-mcp-ai-load-guard.php`, `class-wp-mcp-ai-provider-circuit-breaker.php`; request-guard rate limits | Incidental only: `Load_Guard::check_load` in `tests/test-async-job-queue-table-resilience.php`, `Cost_Tracker::check_budget` in `tests/test-onboarding-pricing.php`. No tests found for `Concurrency_Guard` or `Provider_Circuit_Breaker` | **Partial** — controls exist; no dedicated tests for concurrency/circuit breaker — tracked: #9190 |
| ASI09 | **Human-Agent Trust Exploitation** — forced confirmation on sensitive actions | `includes/class-wp-mcp-ai-approval-queue.php` (HITL approvals), `includes/harness/class-wp-mcp-ai-necessity-gate.php` (Layer J), `includes/security/class-wp-mcp-ai-destructive-ops-gate.php` | `tests/test-approval-queue.php`, `tests/test-necessity-gate.php`, `tests/security/test-destructive-ops-gate.php` | **Covered** |
| ASI10 | **Rogue Agents** — behavioural monitoring; kill switch | `includes/security/class-wp-mcp-ai-security-audit-logger.php` (HMAC audit chain), `class-wp-mcp-ai-security-posture.php`, `class-wp-mcp-ai-cost-tracker.php` | `tests/security/test-audit-chain.php`, `tests/security/test-security-audit-logger-session.php` | **Partial** — monitoring/audit covered; no global kill switch found ("kill switch" mentions in code are feature-scoped filters: trace capture, offload, ability registration, onboarding rollout) — tracked: #9191 |

---

## C. Gaps — tracked GitHub issues

1. **M-8 / scope default** — `issue_tokens()` falls back to the broad `SCOPE_MCP` when no scope is requested; tighten to a minimal baseline (`site:read`). — [#9186](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues/9186)
2. **ASI04** — no AIBOM / signed provenance (npm provenance for published packages to confirm). — [#9187](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues/9187)
3. **ASI05** — shell tool is capability-gated and regex-blocked but has no OS-level sandbox; review limits/timeouts. — [#9188](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues/9188)
4. **ASI07** — mesh/A2A peer auth is shared-key/bearer only; no message signing or mTLS. — [#9189](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues/9189)
5. **ASI08** — concurrency guard / load guard / cost tracker / provider circuit breaker lack dedicated PHPUnit coverage. — [#9190](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues/9190)
6. **ASI10** — no global kill switch (pause agents / disable tools globally). — [#9191](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues/9191)

## D. Related

- [`.context/security-checklist.md`](security-checklist.md) — the always-loaded security rules.
- [`includes/security/README.md`](../includes/security/README.md) — the security classes map.
- [`docs/operations/production-hardening-guide.md`](../docs/operations/production-hardening-guide.md) — WAF/OAuth/DICOM hardening.
- [Proposal 234](../docs/project/proposals/234-open-gsd-ecosystem-and-standards-adoption-proposal.md) §2.3 — the plan that produced this crosswalk.
