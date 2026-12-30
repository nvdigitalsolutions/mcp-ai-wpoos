# NV oOS Project Constitution

**Adopted:** 2026-12-28 · **Status:** ✅ Active
**Related:** [Proposal 234](./proposals/234-open-gsd-ecosystem-and-standards-adoption-proposal.md) (D-10) · [`CLAUDE.md`](../../CLAUDE.md) · [`AGENTS.md`](../../AGENTS.md) · [`CONTRIBUTING.md`](../../CONTRIBUTING.md)

This is the project's **constitution** — the small set of non-negotiables that every change
must satisfy, whatever the feature or agent. It does not replace the detailed guides; it names
the rules that are never waived and points at where the detail lives.

If a PR conflicts with an article below, the PR changes or is rejected — unless the
constitution itself is amended (see §8).

---

## Article I — PHP compatibility & code standards

1. **PHP 8.1 is the floor** for the base plugin; `addons/pro/` and `lib/core/` target **PHP 8.2+**.
   Compatibility is gated: `composer run lint:compat` (PHP 8.1–8.4).
2. **WordPress Coding Standards** apply (`composer run lint`), including the two project sniffs:
   `WPMCPAI.Tools.CanonicalReturnEnvelope` and `WPMCPAI.Tools.SanitizeAtEntry` (severity 5).
3. **Tool contract** — every tool `execute()` returns the **canonical envelope** (a success array
   or `WP_Error`; never `array( 'success' => false, … )`) and follows the **two-gate rule**
   (sanitise `$arguments[...]` at entry, escape every value at exit).
   Detail: [`CLAUDE.md`](../../CLAUDE.md) → "Tool Return Format" / "Tool Sanitisation".
4. **Naming** — classes `WP_MCP_AI_*`, functions/hooks `wp_mcp_ai_*` (snake_case, prefixed).
   Detail: [`.context/conventions.md`](../../.context/conventions.md).

## Article II — Security first

1. **Capabilities before privileged operations; nonces for state-changing requests; escape all
   output; sanitise all input.** The always-loaded checklist is
   [`.context/security-checklist.md`](../../.context/security-checklist.md).
2. **No `__return_true` permission callbacks on write REST routes.** Object-level
   `current_user_can()` checks where an object is involved.
3. **Outbound HTTP goes through the URL Guard** (`WP_MCP_AI_URL_Guard`) — no unchecked fetches,
   no shell-based URL opening, no user-controlled authorization URLs with non-`http(s)` schemes.
4. **Secrets never appear in source, logs, prompts or transcripts.** API keys are stored encrypted
   (`WP_MCP_AI_Api_Key_Store`), credentials are never echoed (`has_key` only), log redaction applies.
5. **Agentic surfaces are mapped** — MCP security controls + OWASP Agentic Top 10 (ASI01–ASI10)
   are tracked in [`.context/agentic-security.md`](../../.context/agentic-security.md).

## Article III — Licence boundaries

1. The repo is a **multi-licence monorepo** ([`LICENSING.md`](../../LICENSING.md)). The
   **per-file `SPDX-License-Identifier` header is authoritative** — `bin/check-license-boundary.sh`
   enforces agreement with `@license` tags.
2. **Base = GPL-3.0-or-later** (ships to WordPress.org). **Pro (`addons/pro/`) = proprietary.**
   **`lib/core/` = MIT.** Laravel adapter/runtime = proprietary. Other addons per their manifests.
3. **Never move Pro code into the GPL base tree, never ship Pro to WordPress.org**, never place a
   client identifier or secret in a shared/GPL file.
4. New licence tier or a new non-PHP tree → read `.context/polyglot-boundary.md` and
   `mcp-ai-wpoos-polyglot-boundary` first.

## Article IV — Tests before merge

1. Behaviour changes ship with tests. Security-sensitive paths need a **negative test** (the
   refused case), not only the happy path.
2. Suites: **Docker PHPUnit** (`bash bin/run-tests-docker.sh` — see `CLAUDE.md` → Build & Test
   Commands), Jest (`npm test`), Playwright/e2e where relevant, and `lib/core`'s own
   `composer test`/`composer lint`.
3. Gates: `composer run lint`, `composer run lint:compat`, `composer run test`, plus
   `composer run docs:check-folder-readmes` / `docs:check-file` and
   `npm run validate:skills` whenever those surfaces change.

## Article V — Proposals, plans and convergence

1. **`docs/project/proposals/` is the durable planning record.** Substantive features get a
   numbered proposal (and an implementation plan) and an entry in
   [`proposals/README.md`](./proposals/README.md).
2. **Every implementation plan carries a "Convergence criteria" block** — what "done" means and
   the commands/evidence that prove it. A phase is not complete until its criteria are met or
   explicitly waived in writing.
3. Cross-link: the plan names its proposal; the proposal links the plan; scope changes are
   recorded, never silent.

## Article VI — Git & PR conventions

1. **PRs target `alpha-working`**; commits are conventional (`feat(scope):`, `fix(scope):`,
   `docs(scope):`); **stage explicit paths** (no `git add -A`).
2. Shared-worktree discipline: never `reset --hard` over another agent's edits; use `--autostash`
   for rebases; foreign in-flight files are never staged.
3. Full playbook: skill `mcp-ai-wpoos-git-ops` (and [`docs/project/proposals/README.md`](./proposals/README.md)).

## Article VII — Context & documentation hygiene

1. **`AGENTS.md` is a router** — ≤ 150 lines and under Codex's 32 KiB `project_doc_max_bytes` cap.
   Detail lives in `.context/` (load on demand) and nested `AGENTS.md`/folder `README.md`.
2. **`CLAUDE.md` is the per-turn layer** — keep it lean; architecture detail lives in
   `docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md`.
3. **The skill catalog has a hard budget** — 46,000 B description payload (`npm run validate:skills`
   fails above); keep ≥ 2 KB headroom (≤ 44,000 B).
4. **Move, don't delete** when restructuring docs; **link, don't restate** across layers.

## §8 Amending this constitution

Change this file in its own PR with a one-line rationale, and record the reason in the PR
description or a proposal. Amendments are rare; everything else is a guideline.

---

## Where the detail lives

| Topic | Load |
|---|---|
| Conventions, naming, PHP compat | [`.context/conventions.md`](../../.context/conventions.md) |
| Security rules (always loaded) | [`.context/security-checklist.md`](../../.context/security-checklist.md) |
| MCP + OWASP Agentic crosswalk | [`.context/agentic-security.md`](../../.context/agentic-security.md) |
| Tool registry / REST | [`.context/tool-registry.md`](../../.context/tool-registry.md) · [`.context/rest-api.md`](../../.context/rest-api.md) |
| Testing | [`.context/testing.md`](../../.context/testing.md) |
| Base vs Pro | [`.context/pro-vs-base.md`](../../.context/pro-vs-base.md) |
| Licence tiers | [`.context/polyglot-boundary.md`](../../.context/polyglot-boundary.md) · [`LICENSING.md`](../../LICENSING.md) |
| Proposed work | [`docs/project/proposals/`](./proposals/) |
