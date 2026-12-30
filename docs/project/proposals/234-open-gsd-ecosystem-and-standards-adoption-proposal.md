# Open-GSD Ecosystem & Industry Standards Adoption (Proposal 234)

**Date:** 2026-12-27 · **Updated:** 2026-12-28
**Status:** ⚙️ Partially adopted — standards hygiene shipped 2026-12-28 (see §0); gsd-core **not adopted** in this repo (D-1/D-11); agent-inbox → product roadmap (Proposal 235); gsd-graph pilot scoped to `docs/project/`
**Phase:** 2 — Standards hardening
**Author:** Agent (research: open-gsd org + industry standards)
**Related:** [GSD × BMAD Methodology](./GSD-BMAD-METHODOLOGY-PROPOSAL.md) · [GSD × BMAD Metrics Baseline](../GSD-BMAD-METRICS-BASELINE.md) · [056 ECC-inspired harness enhancements](./056-ecc-inspired-harness-enhancements.md) · [222 Hermes MCP-first orchestration & skills](./222-hermes-mcp-first-orchestration-and-skills-proposal.md) · [061 MCP registry publishing](./061-mcp-registry-publishing-proposal.md) · [016 Security architecture hardening](./016-security-architecture-hardening-code-review-2026-08.md) · [168 Multi-agent team scale & A2A conformance](./168-multi-agent-team-scale-and-a2a-conformance-proposal.md) · [228 Forge vision UX/UI + motion pipeline](./228-forge-vision-uxui-motion-pipeline-proposal.md)

**Companion:** [234-open-gsd-ecosystem-and-standards-adoption-implementation-plan.md](./234-open-gsd-ecosystem-and-standards-adoption-implementation-plan.md)

---

## Executive Summary

The repository already names [`open-gsd/gsd-core`](https://github.com/open-gsd/gsd-core) as the
upstream standard for its GSD half (AGENTS.md, CLAUDE.md, `.bmad/README.md`, `.context/README.md`)
— but it **references gsd-core only in prose**. There is no `@opengsd/*` dependency, no
`.planning/` directory, no gsd-core commands, and no guard hooks installed. What runs today is the
hand-rolled **GSD × BMAD instantiation** from March 2026 (`.bmad/` + `.context/` +
`.agents/skills/` + `docs/project/proposals/`), which predates the current gsd-core surface.

Meanwhile the open-gsd organisation has grown from one repository into **15 public repos**
(gsd-core, gsd-path, gsd-pi, gsd-browser, gsd-graph, gsd-atlas, gsd-spec-build-loop,
gsd-test-runner, gsd-cloud-daemon, gsd-pi-config, gsd-pi-presets, gsd-cursor,
marketplace-gsd-dev, agent-inbox, docs), and several **industry standards** have crystallised:

- **AGENTS.md** is now stewarded by the Agentic AI Foundation under the Linux Foundation and used
  by 60k+ projects; best practice is a short file (40–100 lines, < 150 max) with nested AGENTS.md
  files per subtree. Our root `AGENTS.md` is **349 lines / 35 KB**, and `CLAUDE.md` is **1,124
  lines / 268 KB** loaded every turn.
- **Agent Skills** (`agentskills.io` spec) defines `SKILL.md` frontmatter (`name`, `description`,
  optional `license`/`compatibility`/`metadata`/`allowed-tools`) and progressive disclosure
  (< 500 lines; references loaded on demand). We have **103 skill directories**; the validator
  lives off-root in `examples/nvoos-service-exchange`, and the Zed description catalog sits at
  **45,922 B of a 46,000 B cliff (78 B headroom)**.
- **MCP security best practices (spec 2025-11-25)** and the **OWASP Top 10 for Agentic
  Applications 2026** (ASI01–ASI10) give concrete control families the repo should map its
  13 security classes against.
- **Spec-driven development** (GitHub Spec Kit, 157k★) has settled on the
  *constitution → specify → plan → tasks → implement → converge* loop.

**Recommendation:** a selective, time-boxed adoption programme:

1. **Adopt** `gsd-core` (pilot): install it, onboard the repo, create `.planning/`, wire guard
   hooks, and run one feature phase through its spec → discuss → plan → execute → verify loop.
   Keep `docs/project/proposals/` as the durable record and cross-link the two.
2. **Adopt the standards**: slim `AGENTS.md` to a router, add nested `AGENTS.md` files, stop
   duplicating `AGENTS.md` in `CLAUDE.md`; move the skill validator to the repo root and add spec
   conformance checks; add an OWASP Agentic Top 10 × MCP security crosswalk to the security
   checklist; add a project constitution.
3. **Pilot** three org tools with acceptance evidence: `gsd-browser` (forge visual/a11y review),
   `gsd-graph` (proposal knowledge graph), `gsd-spec-build-loop` (contract-grade issues / PR
   audit). Optionally `agent-inbox` (dev-only email verification E2E).
4. **Defer / skip** the rest: `gsd-path` (second planning system — don't run two), `gsd-pi` (+
   config, presets — an optional individual runtime, not repo infrastructure), `gsd-atlas`
   (alpha, TS/JS only, no Windows), `gsd-test-runner` (Node-only; we run PHPUnit + Jest + Docker),
   `gsd-cloud-daemon` / `gsd-cursor` / `marketplace-gsd-dev` / `docs` (service/runtime/marketing).

**Estimated effort:** 6–8 dev-days over ~3 weeks (Phase 1: 2–3, Phase 2: 2, Phase 3: 2–3).
No WordPress-plugin runtime code changes required. Zero change to production behaviour.

---

## 0. Outcome (2026-12-28) — what changed after this proposal

**Standards hygiene shipped (Phase 2 core) — measured 2026-12-28:**

| Change | Before | After |
|---|---|---|
| `CLAUDE.md` (loaded every turn by Claude Code) | 1,124 lines / 268,083 B | 482 lines / 30,808 B — architecture detail moved to `docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md` (load on demand) |
| `AGENTS.md` (Codex cap: 32 KiB `project_doc_max_bytes`) | 349 lines / 35,270 B — **over the cap**, silently truncated in Codex | 81 lines / 7,720 B |
| Nested `AGENTS.md` under product subtrees | 0 | 4 — `includes/`, `addons/pro/`, `lib/core/`, `assets/js/` |
| Agent/skill catalogue | inline in `AGENTS.md` | `.context/agent-inventory.md` (generated index, 103 skills) |
| Skill validator | `examples/nvoos-service-exchange/scripts/` | `scripts/validate-skill*.mjs` + root `npm run validate:skills` + CI |
| Description payload | 45,949 B (51 B headroom) | 43,982 B (2,018 B headroom) |

**Not adopted in this repo — the bespoke system stays (D-1 revised):** `gsd-core` is not
installed here. The repo keeps its own GSD × BMAD instantiation (`AGENTS.md` + `CLAUDE.md`
+ `.context/` + `.agents/skills/` + `.bmad/` + `docs/project/proposals/`). The standards
research confirms the architecture is sound — the layered router → per-turn context →
load-on-demand context → skills-with-progressive-disclosure model matches the AGENTS.md
(focused root file, nested files, nearest wins) and Agent Skills (progressive disclosure,
name/description limits) specs; the hygiene gaps above were the defects, not the design.
gsd-core onboarding becomes an optional step in the `agent-workspace-setup` skill for
**new repos/workspaces** (D-11).

**Changed verdicts:**

- **agent-inbox** — promoted from “dev-only pilot” to a **product roadmap feature**: an NV oOS disposable-email-inbox toolkit (Proposal 235) so users' agents can sign up and verify email without using the user's own address.
- **gsd-graph** — pilot retained, **scoped to `docs/project/`** (proposal + plan corpus) rather than the whole repo (D-12).
- **gsd-browser / gsd-spec-build-loop** — dropped from the pilot set (gsd-browser is marginal against the 228 review pipeline; gsd-spec-build-loop conflicts with the git-ops conventions).
- **Still open (next steps):** gsd-graph pilot (`docs/project/` scope), skill-count drift check, Proposal 235 implementation.
- **Shipped 2026-12-28 (second pass):** `.context/agentic-security.md` (8 MCP + 10 ASI crosswalk, 6 gaps recorded — candidate issues, not yet filed), `docs/project/CONSTITUTION.md` (linked from AGENTS.md, CONTRIBUTING.md, docs/project/README.md), `.context/skill-authoring.md`, `license` + `metadata` on the 15 remaining skills (103/103), `.github/copilot-instructions.md` trimmed (duplicated skill lists removed, 20.7 KB → 16.2 KB).

---

## 1. Verified Current State (2026-12-27)

Everything below was measured in this checkout on the proposal date — no assumptions.

| Surface | Measured state | Standard / upstream | Gap |
|---|---|---|---|
| `AGENTS.md` | 349 lines / 35,270 B | AGENTS.md: 40–100 lines ideal, < 150 max | **2.3× over the ceiling**; one giant §1 wraps inventory + 103 skill names |
| `CLAUDE.md` | 1,124 lines / 268,083 B, "loaded every turn" | thin Claude-specific layer that references AGENTS.md | duplicates AGENTS.md + `.context/`; link table exists but content is repeated |
| `.github/copilot-instructions.md` | 387 lines | mirrors AGENTS.md rules | same duplication (acceptable but grows) |
| `AGENTS.md` skill count | says **103** coding-time skills | `.agents/skills/` is the source of truth | matches today (103) — but the count is hard-coded in prose and drifts when skills change |
| `.agents/skills/` | 103 dirs, all with `SKILL.md`; **88** carry `license:` + `metadata:`; 15 do not | Agent Skills spec: optional `license`, `metadata` | 15 skills missing optional metadata; validator not root-level |
| Skill frontmatter validation | `.github/workflows/skill-frontmatter.yml` runs `npm run validate:skills` from `examples/nvoos-service-exchange/scripts/validate-skill-frontmatter.mjs` | skills should be validated from the repo root | script is coupled to an example app's `yaml` dependency |
| Description catalog budget | **45,922 B** of 46,000 B (78 B headroom) per AGENTS.md | agent skills spec: descriptions carry "what + when" | no room to add a skill without trimming |
| `.bmad/` | 6 agent YAML + 1 team YAML | GSD × BMAD proposal (Mar 2026) | proposal status: "🚧 Partially adopted (v1.1.29)"; metrics baseline says tracking starts with first cycle |
| `.context/` | 15 Markdown files, 3,876 lines | load-on-demand context | no agentic-security / MCP crosswalk file |
| `docs/project/proposals/` | 609 files; numbered through **230**; README index last updated 2026-12-21; PROPOSALS_COMPLETION_STATUS last updated 2026-11-28 | own proposal system | no `CONSTITUTION.md`, no automated cross-reference integrity check |
| GSD tooling | **none**: no `.planning/`, no `.gsd/`, no `.project/`, no `@opengsd/*` in `package.json`; gsd-core cited in 5 prose files | gsd-core v1.26.0 installs commands/skills/hooks | repo runs its own methodology, not the upstream product |
| Playwright | `playwright ^1.61.1`; forge review pipeline (228) | gsd-browser is a CDP-native CLI alternative | no a11y / network-mock / visual-diff CLI baseline recorded |
| `.github/agents/` | 14 `*.agent.md` | GitHub Custom Agents | consistent with AGENTS.md inventory |

### 1.1 Is our GSD version the same as upstream?

No. The table below contrasts the repo's instantiation with gsd-core **v1.26.0** (released
2026-12-26; prior releases v1.25.0 on 2026-12-12 and v1.24.0 on 2026-11-29).

| Dimension | Repo today (`.bmad/`, `.context/`, GSD × BMAD proposal) | open-gsd/gsd-core v1.26.0 |
|---|---|---|
| Install | none — references only | `npx @opengsd/gsd-core@latest` (18 runtimes: Claude Code, Codex, Copilot, Cursor, OpenCode, Zed, Kilo, API/CLI more) |
| Phase loop | Capture → Plan → Execute → Verify & Ship (proposal text, Mar 2026) | **Spec → Discuss → Plan → Execute → Verify** (+ ship / complete-milestone) |
| Persistent state | `.context/active/`, `docs/project/` | **`.planning/`**: `PROJECT.md`, `REQUIREMENTS.md`, `ROADMAP.md`, `STATE.md`, `config.json`, `phases/`, `codebase/`, `research/` |
| Commands | none | `/gsd-*` (Claude Code/Copilot) or `$gsd-*` (Codex); namespace routers `gsd-ns-workflow/project/review/context/manage` |
| Config | none | `.planning/config.json` — model profiles (`quality`/`balanced`/`budget`), `code_review`, `security_enforcement` + `security_asvs_level`, `tdd_mode`, `use_worktrees`, `cross_ai_execution`, context monitor thresholds, `planning.commit_docs` |
| Guards / hooks | none | secret-read guard (`gsd-secret-read-guard.js`), workflow guard, context-pressure warnings, PreCompact/Stop hooks |
| CLI + MCP | none | `gsd-tools` CLI, `gsd-mcp-server` |
| Release cadence | one methodology doc | ~3 minor releases/month (v1.24 → v1.26 in 4 weeks) |

**Conclusion:** the repo has a *methodology instantiation*, not the product. The current upstream
surface adds state files, commands, hooks, config toggles and a verification loop that our
instantiation does not have.

---

## 2. Research — the open-gsd organisation (15 repos, 2026-12-27)

Org: [`github.com/open-gsd`](https://github.com/open-gsd) — created 2026-05-22, 15 public repos,
homepage `opengsd.net`. Description: *"Most AI coding setups rot as the context window fills.
Open GSD keeps the context clean, the work verified, and the git history honest."* All repos
reviewed below are **MIT** licensed unless noted.

| Repo | ★ | Latest | What it is (from the repo's own docs) | Fit for NV oOS |
|---|---:|---|---|---|
| [`gsd-core`](https://github.com/open-gsd/gsd-core) | 12,631 | **v1.26.0** · 2026-12-26 | Meta-prompting, context engineering + spec-driven workflow for 18 AI coding runtimes. Fresh-context subagents, `.planning/` state, guard hooks, model profiles, cross-AI review. | **Adopt (pilot)** — already named as our upstream; 6–8 dev-days |
| [`gsd-path`](https://github.com/open-gsd/gsd-path) | 58 | v1.7.1 · 2026-10-31 | Disk-backed program pipeline: inspect → define → research → decide → roadmap → plan → build → ship; `.project/`; charter + roadmap for multi-milestone programs; lookahead `.project/next/`; parallel milestones via isolated clones; guard hooks (native Claude Code/Cursor, Git hooks elsewhere); Node 18.17+ / Python 3.9+; Windows needs Git Bash + real Python | **Defer** — heavier program layer; do not run next to gsd-core |
| [`gsd-pi`](https://github.com/open-gsd/gsd-pi) | 1,459 | v1.23.0 · 2026-10-29 | Local-first coding agent CLI/TUI (+ `gsd --web`): milestones/slices/tasks, auto mode, worktree-aware Git automation, `.gsd/` project memory, multi-provider routing (API keys, OAuth, external CLI providers), extension surface | **Defer** — optional individual runtime; not repo infra |
| [`gsd-pi-config`](https://github.com/open-gsd/gsd-pi-config) | 6 | — | Tauri 2 + React 19 desktop manager for `.gsd/preferences.md`; skills library (`.claude/skills/`), agents (`.claude/agents/`), OS-keychain API keys → `~/.gsd/env.sh` (0600), presets import/export | **Defer** — companion to gsd-pi |
| [`gsd-pi-presets`](https://github.com/open-gsd/gsd-pi-presets) | 6 | — | 6 baseline presets (Solo/Team × Budget/Balanced/Quality) in `.preset.md` YAML frontmatter + gallery `index.json` | **Defer** — revisit if a shared team preset is wanted |
| [`gsd-browser`](https://github.com/open-gsd/gsd-browser) | 69 | 2026-12-26 | Native browser-automation CLI built for AI agents on Chrome DevTools Protocol: 63 commands — navigation, interaction, screenshots, **accessibility**, **network mocking**, **visual diffing**, test generation — single binary | **Pilot** — forge visual/a11y review (228) |
| [`gsd-graph`](https://github.com/open-gsd/gsd-graph) | 47 | 2026-08-16 | Graph Engineering toolkit: extract/normalize/store/query/ground a local knowledge graph (subject–predicate–object triples with provenance); CLI + MCP (`gsd-graph enable --mcp`, `gsd-graph ask "…"`); store `.gsd-graph/graph.v1.json`; Node ≥ 22; offline by default | **Pilot** — 609-proposal knowledge graph |
| [`gsd-atlas`](https://github.com/open-gsd/gsd-atlas) | 6 | alpha · 2026-12-26 | Live local map of a codebase + SDKs over MCP/CLI/Agent Skill; `atlas_*` tools; ADR citations; **TypeScript/JavaScript only, macOS/Linux only (no Windows), Node 24.16+**; alpha limitations published | **Defer/monitor** — platform + language mismatch (PHP/JS repo, Windows workstation) |
| [`gsd-spec-build-loop`](https://github.com/open-gsd/gsd-spec-build-loop) | 31 | 2026-09-09 | Human-gated GitHub loop: foggy effort → decision map; clear idea → **contract-grade issue**; issue → PR; PR → **audited verdict**. Four agent-neutral playbooks in `loop/`; Node + authenticated `gh` | **Pilot** — fits our issue/PR workflow |
| [`gsd-test-runner`](https://github.com/open-gsd/gsd-test-runner) | 8 | v1.8.0 | Remote dockerized Node test runner: rsync working tree to SSH "benches" (Linux/Windows), run containers, JSONL events, `junit.xml`, `FAILURES.md`, verdict line. "Local-dev harness, not a CI system" | **Defer/monitor** — Node-only; our suites are PHPUnit + Jest + Docker |
| [`gsd-cloud-daemon`](https://github.com/open-gsd/gsd-cloud-daemon) | 3 | — | Go daemon connecting to the GSD Cloud relay: persistent websocket, local sessions, WAL `~/.gsd-cloud/` | **Skip** — cloud service not in use |
| [`agent-inbox`](https://github.com/open-gsd/agent-inbox) | 11 | — | MCP server giving any agent a **disposable email inbox**: `create_inbox`, `verify_email`, `delete_inbox`; `npx gsd-agent-inbox`; auto-configures Claude Code/Codex/Cursor/Gemini/Windsurf | **Pilot (dev-only, optional)** — email-verification E2E |
| [`gsd-cursor`](https://github.com/open-gsd/gsd-cursor) | 1 | — | GSD plugin for Cursor Marketplace (no README) | **Skip** — runtime-specific |
| [`marketplace-gsd-dev`](https://github.com/open-gsd/marketplace-gsd-dev) | 3 | — | OpenGSD Marketplace (no README) | **Skip** |
| [`docs`](https://github.com/open-gsd/docs) | 4 | — | Mintlify starter kit (docs site template) | **Skip** — not a standard |

---

## 3. Research — industry standards the repo should align to

### 3.1 AGENTS.md (open format, Linux Foundation)

**Source:** [`agents.md`](https://agents.md/) · [`agentsmd/agents.md`](https://github.com/agentsmd/agents.md) ·
[best-practices round-up](https://www.betterclaw.io/blog/agents-md-best-practices)

What the standard says:

- Plain Markdown, **no required fields**; a "README for agents" (setup commands, code style,
  testing, PR instructions).
- **60k+ repositories** use it; supported by Codex, Copilot, Cursor, Gemini CLI, Zed, Windsurf,
  Amp, RooCode, Kilo, Jules, Devin, Factory and more; now **stewarded by the Agentic AI Foundation
  under the Linux Foundation**.
- **Nearest file wins** — nested `AGENTS.md` inside subprojects; explicit chat prompts override.
- Recommended size: **40–100 lines (best), < 150 lines max**; imperative and specific;
  task-organised ("coding, review, release"); explicit "done" criteria.
- Conflict rule: closest AGENTS.md to the edited file wins.

**Repo gap:** root `AGENTS.md` is **349 lines** and carries the full agent inventory, the 103-skill
catalogue and coordination patterns — a router role. `CLAUDE.md` (1,124 lines / 268 KB) repeats
rules instead of pointing at `AGENTS.md`. Nested `AGENTS.md` exists only for example frontends
(`examples/*-frontend/AGENTS.md`), not for the product subtrees (`includes/`, `addons/pro/`,
`lib/core/`, `assets/js/`).

**Recommendation:** make `AGENTS.md` a ≤ 150-line router (what the repo is, commands, where the
rules live); move inventory/skill listings into `.context/` (or link them); add nested
`AGENTS.md` routers for the 3–4 largest subtrees (each pointing at its folder `README.md` +
`.context/` files); turn `CLAUDE.md` into a thin Claude-specific layer that imports/links
`AGENTS.md`.

### 3.2 Agent Skills specification (`agentskills.io`)

**Source:** [agentskills.io/specification](https://agentskills.io/specification) ·
[agentskills/agentskills](https://github.com/agentskills/agentskills)

What the spec says:

- A skill is a directory with **`SKILL.md`** (YAML frontmatter + Markdown body).
- Required frontmatter: `name` (1–64 chars, lowercase `a-z0-9-`, no leading/trailing/duplicate
  hyphens, **must match the parent directory**), `description` (≤ 1,024 chars, says **what** the
  skill does **and when** to use it).
- Optional: `license`, `compatibility` (≤ 500), `metadata` (string map, e.g. author/version),
  `allowed-tools` (experimental).
- **Progressive disclosure:** metadata ~100 tokens at startup; whole `SKILL.md` body loaded on
  activation (**< 5,000 tokens recommended**); keep `SKILL.md` **< 500 lines**; split detail into
  `references/`, `scripts/`, `assets/`; file references one level deep.
- Validate with the reference library (`skills-ref validate ./my-skill`).

**Repo gap:** 103 skills; **88** already carry `license:` + `metadata:` (15 do not). The validator
(`examples/nvoos-service-exchange/scripts/validate-skill-frontmatter.mjs`) runs from an example
app; there is no root `npm run validate:skills`; there is no spec check for `description ≤ 1024`
or `name == dir` beyond what the local script does; description payload is at **45,922 / 46,000 B**
(78 B headroom — adding any skill requires trimming first). The AGENTS.md skill count (103)
matches the directory today, but it is hand-maintained.

**Recommendation:** promote the validator to the repo root (script + root `package.json` script),
add spec checks, trim the description payload to create ≥ 2 KB headroom, add `license`/`metadata`
to the 15 skills missing them, and generate the skill count instead of hard-coding it.

### 3.3 Spec-Driven Development (GitHub Spec Kit) & SDD practices

**Source:** [github/spec-kit](https://github.com/github/spec-kit) (157k★) ·
[spec-driven.md](https://github.com/github/spec-kit/blob/main/spec-driven.md)

What it standardises:

- **Constitution** created once per project (principles: code quality, testing, maintainability).
- Per feature: **specify → plan → tasks → implement → converge** (repeat implement/converge until
  convergence reports `Converged`).
- Adjacent processes: **bug fixing** (assess → fix → test; verdict `verified`/`partial`/`failed`)
  and **idea assessment** (intake → research → define → shape → decide: `go` / `needs-clarification`
  / `kill`).
- Composable primitives: presets, extensions, workflows, bundles, catalogs; **version provenance
  stamped on every generated skill**; `.specify/` living memory.

**Repo gap:** the repo already has the durable artifact habit (609 proposals, implementation
plans, metrics baseline), but **no constitution** (non-negotiables are spread across
`AGENTS.md` / `CLAUDE.md` / `CONTRIBUTING.md`) and **no explicit convergence loop** in most
implementation plans. The bug-fix "assess → fix → test → verdict" pattern is not standardised.

**Recommendation:** adopt the *concepts*, not the tool: add `docs/project/CONSTITUTION.md`
(non-negotiables: PHP 8.1 floor, canonical envelope, two-gate sanitisation, licence boundaries,
security-first, tests-before-merge); require an explicit "convergence criteria" block on new
implementation plans; use the bug-assess template for future bug proposals.

### 3.4 MCP security best practices (spec 2025-11-25)

**Source:** [MCP security best practices](https://modelcontextprotocol.io/specification/2025-11-25/basic/security_best_practices)

Controls the spec calls out (MUST/SHOULD):

- **Confused deputy** — per-client consent before third-party auth; exact redirect-URI matching;
  server-side `state` validation after consent; `__Host-` cookies (`Secure`, `HttpOnly`,
  `SameSite=Lax`).
- **Token passthrough** — MCP servers **MUST NOT** accept tokens not issued for them.
- **SSRF** — HTTPS required; block private/loopback/link-local ranges; validate redirect targets;
  egress proxy; DNS TOCTOU awareness.
- **Session hijacking** — no sessions as authentication; secure non-deterministic session IDs;
  bind session to user identity; verify all inbound requests.
- **Local MCP server compromise** — pre-configuration consent showing the exact command;
  sandboxing; stdio limits exposure.
- **OAuth URL validation** — only `http(s)`; reject `javascript:`/`data:`/`file:`; never open URLs
  via a shell; CSP for web clients.
- **stdio proxy escalation** — sandbox spawned processes; least privilege.
- **Scope minimisation** — minimal baseline scopes, incremental elevation, no wildcard/omnibus
  scopes, log elevation events.

**Repo gap:** the plugin ships 33 per-toolkit MCP JSON-RPC servers, a REST MCP surface, and the
`mcp.nvoos.pro` gateway (055/061/225), plus 13 security classes. There is no single document
mapping the repo's controls to these eight spec controls (the security checklist is 425 lines but
not MCP-spec indexed).

### 3.5 OWASP Top 10 for Agentic Applications 2026 (ASI01–ASI10)

**Source:** [OWASP GenAI — Agentic Top 10 2026](https://genai.owasp.org/resource/owasp-top-10-for-agentic-applications-for-2026/) ·
[list + defenses](https://cycode.com/blog/owasp-top-10-agentic-applications/)

| ID | Risk | Primary defence | Existing repo surface to test against |
|---|---|---|---|
| ASI01 | Agent Goal Hijack | treat retrieved content as untrusted; constrain objectives | AI safety guard (prompt-injection screening), Layer I jailbreak guardrails |
| ASI02 | Tool Misuse & Exploitation | least-agency tool scoping; parameter validation | tool registry capabilities, read-only profile gate, destructive ops gate |
| ASI03 | Identity & Privilege Abuse | per-agent identity; short-lived scoped credentials | API key store, credential tokens, OAuth hierarchical scopes, guest tokens |
| ASI04 | Agentic Supply Chain | signed components; AIBOM/provenance | `CREDITS.md`/`credits.scope.json`, `REUSE.toml`, dependabot loop, bundled skills notices |
| ASI05 | Unexpected Code Execution | sandboxed execution; deny-by-default egress | code-execution tools, URL guard, container worker sandboxes |
| ASI06 | Memory & Context Poisoning | validated memory writes; ephemeral context | memory tools / agent memory store |
| ASI07 | Insecure Inter-Agent Communication | mutual auth; signed messages | A2A conformance (168), mesh/peer connections |
| ASI08 | Cascading Failures | blast-radius isolation; circuit breakers | concurrency guard, cost tracker, load guard, queue workers |
| ASI09 | Human-Agent Trust Exploitation | forced confirmation on sensitive actions | approval gates (Necessity Gate Layer J, confirm flows) |
| ASI10 | Rogue Agents | behavioural monitoring; kill switch | audit logger, security posture, cost tracker |

**Repo gap:** no consolidated crosswalk; several rows are *likely* covered (need verification,
not assumption) and some are open questions (AIBOM, memory-poisoning validation, kill switch).

### 3.6 Adjacent standards already half-adopted

| Standard | Repo status |
|---|---|
| Traditional ADRs (Nygard/MADR) | `docs/project/architecture-decisions/ADR_001`, `ADR_002` + `RFD_ACP_INTEGRATION` — only 2 ADRs for a very large system |
| Conventional Commits | used in `git log` (verified in this session) |
| Supply chain (SLSA/provenance, Dependabot) | dependabot-loop skill exists; npm provenance for published packages worth confirming |
| Model Context Protocol registry | proposal 061 in flight |
| `AGENTS.md` nesting | only example frontends have nested files |

---

## 4. Adoption Matrix — verdicts and rationale

| # | Candidate | Verdict | Rationale | First step | Effort |
|---|---|---|---|---|---|
| 1 | **gsd-core v1.26.0** | **Not adopted in this repo** (D-1) | The bespoke GSD × BMAD instantiation is kept; gsd-core onboarding moves to the `agent-workspace-setup` skill for new workspaces (D-11) | — | — |
| 2 | **gsd-core guard hooks** | **Adopt** (part of 1) | secret-read guard blocks `.env` reads; context monitor warns before context is exhausted | installer prompts + `.claude/settings.json` | included |
| 3 | **AGENTS.md standard** | **Adopt** | 349-line router, 1,124-line CLAUDE.md — against the open standard's size guidance | slim + nested routers + CLAUDE imports | 1–2 dev-days |
| 4 | **Agent Skills spec** | **Adopt** | move validator to root; spec checks; description headroom; finish optional fields | `scripts/validate-skills.mjs`, root `npm run validate:skills` | 1 dev-day |
| 5 | **MCP security + OWASP ASI crosswalk** | **Adopt (docs first)** | 8 MCP controls + 10 ASI risks need an explicit map to the 13 security classes | new `.context/agentic-security.md` + checklist rows | 1–2 dev-days |
| 6 | **Spec Kit SDD concepts** | **Adopt concepts** | constitution + convergence criteria + bug-assessment template | `docs/project/CONSTITUTION.md` | 0.5 dev-day |
| 7 | **gsd-browser** | **Dropped** | Marginal vs the shipped 228 review pipeline (structural + VLM rubric + motion + baselines); keep Playwright | — | — |
| 8 | **gsd-graph** | **Pilot (scoped)** | 606 proposals + 133 plans are outgrowing manual cross-linking; scope the corpus to `docs/project/` (D-12) | `npx -y @opengsd/gsd-graph enable`; `sync --corpus docs/project`; one cited query | 0.5–1 dev-day |
| 9 | **gsd-spec-build-loop** | **Dropped** | Conflicts with the git-ops skill conventions (alpha-working base, staged commits, stacked-PR rebase, worktree discipline) | — | — |
| 10 | **agent-inbox** | **Product feature (Proposal 235)** | Users' agents need to sign up/verify without the user's own email; build a disposable-inbox toolkit in NV oOS (D-8a) | write Proposal 235; design + security review | product track |
| 11 | **gsd-path** | **Defer** | second planning system; heavier program layer; revisit only if multi-milestone programs become a real need | decision gate in Phase 4 | — |
| 12 | **gsd-pi / pi-config / pi-presets** | **Defer** | runtime alternative to Claude Code/Codex/Zed; not repo infrastructure; possible later Team preset | — | — |
| 13 | **gsd-atlas** | **Defer/monitor** | alpha; TS/JS only; no Windows; Node ≥ 24.16 | watch for PHP + Windows support | — |
| 14 | **gsd-test-runner** | **Defer/monitor** | Node test runner on remote benches; repo runs PHPUnit + Jest + Docker | — | — |
| 15 | **gsd-cloud-daemon** | **Skip** | GSD Cloud service not used | — | — |
| 16 | **gsd-cursor / marketplace-gsd-dev / docs** | **Skip** | runtime-specific / marketplace / Mintlify starter | — | — |

---

## 5. Recommended Plan (phases)

### Phase 1 — gsd-core pilot (Week 1)

1. Install gsd-core locally for the active runtimes (Claude Code and/or Codex; Zed and Copilot
   are supported installs too). The installer wires commands/skills into runtime directories —
   it does **not** touch `.agents/skills/`, so the Zed skill catalog budget is unaffected.
2. Run `/gsd-onboard` (or `/gsd-onboard --fast` then complete the map) to create `.planning/`
   (`PROJECT.md`, `REQUIREMENTS.md`, `ROADMAP.md`, `STATE.md`, `config.json`).
3. Configure `.planning/config.json` for this repo: `workflow.build_command`/`test_command`
   (Docker PHPUnit / Jest commands), `code_review: true`, `security_enforcement: true`,
   `use_worktrees: true`, `tdd_mode` where applicable; decide `planning.commit_docs`
   (recommended: commit `.planning/` for auditability, or use `planning.pr_strict` if PR noise).
4. Enable guard hooks (secret-read guard) and the context monitor.
5. Run **one small feature phase** end-to-end (spec → discuss → plan → execute → verify) and
   record the evidence + friction in this proposal (or a Phase 1 addendum).
6. Cross-link: every `.planning/phases/N/PLAN.md` names the proposal/issue it implements; the
   proposals README links back.

### Phase 2 — standards hardening (Week 1–2)

1. **AGENTS.md**: slim root to ≤ 150 lines (router); move skill/agent catalogue detail to
   `.context/`; add nested `AGENTS.md` for `includes/`, `addons/pro/`, `lib/core/`,
   `assets/js/` (each ≤ 40 lines pointing at folder `README.md` + relevant `.context/` files).
2. **CLAUDE.md**: stop duplicating; keep Claude-specific rules + import/link AGENTS.md; target
   a fraction of its current 1,124 lines.
3. **Skills**: move `validate-skill-frontmatter.mjs` to root `scripts/` (shared, not tied to the
   example app); add root `npm run validate:skills`; extend checks to `description ≤ 1024` and
   `name == dir`; trim descriptions to ≤ 44,000 B (≥ 2 KB headroom); add `license`/`metadata` to
   the 15 skills missing them; generate the skill count instead of hard-coding it.
4. **Agentic security crosswalk**: create `.context/agentic-security.md` mapping the 8 MCP
   security controls + 10 OWASP ASI risks to repo controls, tests, and gap issues; add a pointer
   row in `.context/security-checklist.md`.
5. **Constitution**: add `docs/project/CONSTITUTION.md` (non-negotiables) and reference it from
   AGENTS.md, CONTRIBUTING.md, and new implementation plans.

### Phase 3 — time-boxed pilots (Week 2–3)

| Pilot | Acceptance evidence |
|---|---|
| **gsd-browser** | One forge review (e.g. NUGL or the current feature site) run with gsd-browser: accessibility snapshot + visual diff + network mock recorded as files; short comparison vs the Playwright review (228) in this proposal |
| **gsd-graph** | Index built (`gsd-graph enable`); one cross-proposal question answered with citations (e.g. "which proposals depend on 226?") and stored in the pilot evidence |
| **gsd-spec-build-loop** | One foggy idea → decision map; one contract-grade issue; one PR with an audited verdict; respects `mcp-ai-wpoos-git-ops` rules (PR base `alpha-working`, staged commits) |
| **agent-inbox** (optional) | One local signup/verification E2E using disposable inbox; privacy note (third-party service) recorded |

Each pilot is time-boxed to ≤ 1–2 dev-days and produces a short evidence file. No pilot may add
runtime dependencies to the plugin.

### Phase 4 — re-evaluate (later)

- **gsd-path vs gsd-core**: decide whether program/charter/multi-milestone features justify a
  second pipeline; if not, close it as "not adopted".
- **gsd-atlas**: re-check for Windows + PHP support; if it ships, try `gsd-atlas build` + `ask`
  on `includes/`.
- **gsd-test-runner**: re-check Node-only status; our PHPUnit suite remains out of scope.
- **gsd-pi**: optional per-developer; if adopted by a developer, publish/choose a Team · Balanced
  preset from `gsd-pi-presets`.

---

## 6. Decisions

| ID | Decision | Status |
|---|---|---|
| D-1 | **The bespoke GSD × BMAD instantiation stays; gsd-core is NOT installed in this repo.** `docs/project/proposals/` remains the single planning record — no `.planning/` state. gsd-core onboarding becomes an optional step in the `agent-workspace-setup` skill for new repos/workspaces (see D-11). | Accepted 2026-12-28 |
| D-2 | **Do not run two planning systems.** gsd-path is deferred/not adopted. | Accepted |
| D-3 | **AGENTS.md is the canonical agent entry point and a router (≤ 150 lines, < 32 KiB).** Detail lives in `.context/agent-inventory.md` and nested `AGENTS.md` files (`includes/`, `addons/pro/`, `lib/core/`, `assets/js/`). | ✅ Shipped 2026-12-28 |
| D-4 | **The skill catalog conforms to agentskills.io and is validated from the repo root** (`npm run validate:skills`), 46,000 B budget as a hard gate, target ≥ 2 KB headroom. | ✅ Shipped 2026-12-28 |
| D-5 | **MCP security + OWASP Agentic Top 10 mapping is documentation-only first**; real gaps become issues, not opportunistic code changes. | Open — next step |
| D-6 | **Pilots are time-boxed and must produce evidence files**; no pilot adds a plugin runtime dependency. | Accepted |
| D-7 | **Defer gsd-atlas** until Windows + PHP/Python indexing exist; monitor `gsd-test-runner`. | Accepted |
| D-8 | **agent-inbox is a product feature, not a dev-only tool** — an NV oOS disposable-email-inbox toolkit (Proposal 235). Security review (link-visit SSRF, provider TOU, abuse) is part of 235 before shipping. | Superseded by D-8a |
| D-8a | **agent-inbox → Proposal 235 (product roadmap feature).** Builds a disposable email inbox into NV oOS so users' agents can sign up and verify email without using the user's own email address. | Proposed 2026-12-28 |
| D-9 | **gsd-pi / gsd-pi-config / gsd-pi-presets are optional individual developer tools**, not repository infrastructure. | Accepted |
| D-10 | **A project constitution** (`docs/project/CONSTITUTION.md`) captures non-negotiables; new implementation plans carry explicit convergence criteria. | Open — next step |
| D-11 | **gsd-core onboarding belongs to NEW workspaces.** The `agent-workspace-setup` skill gains an optional gsd-core step (`npx @opengsd/gsd-core@latest`, `/gsd-onboard`, `.planning/config.json`, guard hooks) for greenfield repos/workspaces — not for mcp-ai-wpoos. | Accepted 2026-12-28 |
| D-12 | **gsd-graph pilot is scoped to `docs/project/`** (proposals + plans corpus); the local store (`.gsd-graph/`) is gitignored. | Accepted 2026-12-28 |

---

## 7. Risks & Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Two sources of planning truth (`.planning/` vs `docs/project/proposals/`) drift apart | Med | Med | D-1 cross-linking; `.planning/STATE.md` names the active proposal; proposals README points to `.planning/` |
| gsd-core moves fast (3 minor releases in 4 weeks) and changes command/config names | Med | Low | Pin the version in the decision record; re-check with `/gsd-update`; never vendor upstream files |
| AGENTS.md slimming loses hard-won rules | Low | Med | Move, don't delete: detail goes to `.context/` and folder READMEs; keep links; review diff with `git diff --stat` |
| Skill description payload is 78 B from the cliff; any new skill drops the alphabetically-last skills | High if ignored | Med | Trim to ≤ 44,000 B in Phase 2; CI hard-fails > 46,000 B; add skills only after trimming |
| Context-budget regression when gsd-core commands are installed | Low | Low | gsd-core installs into runtime dirs (not `.agents/skills/`); validate skill catalog unchanged |
| New MCP servers (gsd-graph, agent-inbox) expand attack surface | Med | Med | Local-only, no secrets; agent-inbox dev-only; review egress; map to ASI04/ASI07 in the crosswalk |
| Windows workstation friction | Med | Low | gsd-core works on Windows; skip gsd-atlas (no Windows) and gsd-path (needs Git Bash + real Python) for now |
| Pilot scope creep | Med | Med | Hard time-box; acceptance evidence required; drop without ceremony if evidence is weak |
| Overlap with existing proposals 056, 222, 061, 016, 168 | Low | Low | This proposal references them; no duplicate work — e.g. 222 already adds Hermes skills, 061 owns registry publishing |

---

## 8. Success Metrics

| Metric | Baseline (2026-12-27) | Target |
|---|---|---|
| `AGENTS.md` length | 349 lines / 35,270 B | ≤ 150 lines; detail in `.context/` + nested files |
| Nested `AGENTS.md` under product subtrees | 0 | ≥ 3 (`includes/`, `addons/pro/`, `lib/core/`) |
| `CLAUDE.md` length | 1,124 lines / 268,083 B | ≤ 50% (or thin layer + import) |
| Skill description payload | 45,922 B (78 B headroom) | ≤ 44,000 B (≥ 2 KB headroom), CI-gated |
| Root `npm run validate:skills` | absent | present + CI green |
| Skills with `license` + `metadata` | 88 / 103 | 103 / 103 |
| `AGENTS.md` skill count accuracy | says 103, actual 103 (hard-coded) | generated or exact |
| gsd-core onboarded | none | `.planning/STATE.md` exists; one phase shipped through spec→verify |
| OWASP ASI + MCP map | none | 18/18 controls mapped to a repo control or a tracked issue |
| `docs/project/CONSTITUTION.md` | absent | exists + linked from AGENTS.md / CONTRIBUTING.md |
| gsd-browser pilot evidence | none | a11y + visual-diff + network-mock artefacts |
| gsd-graph pilot evidence | none | one cited cross-proposal answer |
| gsd-spec-build-loop pilot evidence | none | one contract-grade issue + one audited PR verdict |

---

## 9. Open Questions

- **OQ-1:** Should `.planning/` be committed to git (auditable, default gsd-core behaviour) or
  kept local (`planning.commit_docs: false` / `planning.pr_strict: true`)? Recommendation: commit,
  revisit if PR noise is unacceptable.
- **OQ-2:** Which runtime is the canonical gsd-core target for this repo's team — Claude Code,
  Codex, both (installer writes both)? The repo already carries CLAUDE.md + `.codex/startup.sh`.
- **OQ-3:** Is `build_command`/`test_command` for gsd-core the Docker PHPUnit command
  (`composer run test`) or the JS suite (`npm test`)? Likely both, via the gsd-core config.
- **OQ-4:** For AGENTS.md slimming: do we keep the full 103-skill catalogue in `.context/agent-skills.md`
  (generated from `.agents/skills/`), or rely on Zed's skill discovery only? Recommendation:
  generated index in `.context/` (already the convention in this repo).
- **OQ-5:** Should agent-inbox be adopted at all, given it creates real disposable inboxes on a
  third-party service? Recommendation: dev-only, opt-in, documented.

---

## 10. References (researched 2026-12-27)

**open-gsd organisation**
- Org: https://github.com/open-gsd (15 public repos; created 2026-05-22)
- gsd-core: https://github.com/open-gsd/gsd-core — v1.26.0 (2026-12-26); docs: commands (`docs/COMMANDS.md`), configuration (`docs/CONFIGURATION.md`), context engineering (`docs/explanation/context-engineering.md`)
- gsd-path: https://github.com/open-gsd/gsd-path — v1.7.1 (2026-10-31); `DOCS.md` / `WORKFLOW.md`
- gsd-pi: https://github.com/open-gsd/gsd-pi — v1.23.0 (2026-10-29)
- gsd-pi-config: https://github.com/open-gsd/gsd-pi-config
- gsd-pi-presets: https://github.com/open-gsd/gsd-pi-presets
- gsd-browser: https://github.com/open-gsd/gsd-browser — 63 CDP commands
- gsd-graph: https://github.com/open-gsd/gsd-graph — Node ≥ 22, offline graph store `.gsd-graph/graph.v1.json`
- gsd-atlas: https://github.com/open-gsd/gsd-atlas — alpha limitations (TS/JS, macOS/Linux, Node 24.16+)
- gsd-spec-build-loop: https://github.com/open-gsd/gsd-spec-build-loop — four playbooks in `loop/`
- gsd-test-runner: https://github.com/open-gsd/gsd-test-runner — v1.8.0
- gsd-cloud-daemon: https://github.com/open-gsd/gsd-cloud-daemon
- agent-inbox: https://github.com/open-gsd/agent-inbox
- gsd-cursor: https://github.com/open-gsd/gsd-cursor
- marketplace-gsd-dev: https://github.com/open-gsd/marketplace-gsd-dev
- docs: https://github.com/open-gsd/docs

**Industry standards**
- AGENTS.md: https://agents.md/ · https://github.com/agentsmd/agents.md · best-practices round-up: https://www.betterclaw.io/blog/agents-md-best-practices
- Agent Skills specification: https://agentskills.io/specification · https://github.com/agentskills/agentskills
- MCP security best practices (2025-11-25): https://modelcontextprotocol.io/specification/2025-11-25/basic/security_best_practices
- OWASP Top 10 for Agentic Applications 2026: https://genai.owasp.org/resource/owasp-top-10-for-agentic-applications-for-2026/ · list + defenses: https://cycode.com/blog/owasp-top-10-agentic-applications/
- GitHub Spec Kit (Spec-Driven Development): https://github.com/github/spec-kit · https://github.com/github/spec-kit/blob/main/spec-driven.md

**Repo sources**
- [`AGENTS.md`](../../../AGENTS.md) · [`CLAUDE.md`](../../../CLAUDE.md) · [`.github/copilot-instructions.md`](../../../.github/copilot-instructions.md)
- [`.bmad/README.md`](../../../.bmad/README.md) · [`.context/README.md`](../../../.context/README.md) · [`.context/security-checklist.md`](../../../.context/security-checklist.md)
- [GSD × BMAD Methodology](./GSD-BMAD-METHODOLOGY-PROPOSAL.md) · [GSD × BMAD Metrics Baseline](../GSD-BMAD-METRICS-BASELINE.md)
- [`.github/workflows/skill-frontmatter.yml`](../../../.github/workflows/skill-frontmatter.yml) · [`scripts/validate-skill-frontmatter.mjs`](../../../scripts/validate-skill-frontmatter.mjs) · [`scripts/validate-skill-placement.mjs`](../../../scripts/validate-skill-placement.mjs)
