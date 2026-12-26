# Open-GSD Ecosystem & Industry Standards Adoption — Implementation Plan (Proposal 234)

**Date:** 2026-12-27
**Status:** 📋 Proposed
**Companion:** [234-open-gsd-ecosystem-and-standards-adoption-proposal.md](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md)
**Related:** [GSD × BMAD Methodology](./GSD-BMAD-METHODOLOGY-PROPOSAL.md) · [GSD × BMAD Metrics Baseline](../GSD-BMAD-METRICS-BASELINE.md) · [222 Hermes MCP-first orchestration & skills](./222-hermes-mcp-first-orchestration-and-skills-proposal.md) · [228 Forge vision UX/UI + motion pipeline](./228-forge-vision-uxui-motion-pipeline-proposal.md)

**Estimated effort:** 6–8 dev-days over ~3 weeks (Phase 1: 2–3, Phase 2: 2, Phase 3: 2–3).
**No plugin runtime changes.** All work is tooling, docs, agent config and CI.

---

## Phase 0 — Proposal (done)

- [x] Research open-gsd org (15 repos) + industry standards (AGENTS.md, Agent Skills, MCP
      security, OWASP Agentic Top 10 2026, Spec Kit)
- [x] Measure repo baseline: AGENTS.md 349 lines, CLAUDE.md 1,124 lines, 103 skills,
      description payload 45,922 / 46,000 B, no `.planning/`, no `@opengsd/*` deps
- [x] Write [proposal 234](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md)
- [x] Add entry to [`docs/project/proposals/README.md`](./README.md)

---

## Phase 1 — gsd-core pilot (2–3 dev-days)

Goal: one feature phase run through the upstream `gsd-core` loop, with `.planning/` state
committed (or explicitly local), and evidence recorded.

### 1.1 Install & onboard

- [ ] Choose the target runtime(s): Claude Code and/or Codex (the repo already carries
      `CLAUDE.md` + `.codex/startup.sh`; Zed and Copilot are also supported by the installer).
      Record the choice in OQ-2 of the proposal.
- [ ] Run the installer locally:
      ```bash
      npx @opengsd/gsd-core@latest
      ```
      Pick local (repo) install, and the chosen runtime(s). **Do not** copy files from
      `agents/`/`commands/` by hand — the installer writes runtime-correct commands.
- [ ] Confirm `.agents/skills/` was not touched (the Zed catalog budget must stay 45,922 B):
      ```bash
      git status --short .agents/skills
      ```
- [ ] Run onboarding on the existing repo:
      - Interactive: `/gsd-onboard`
      - Or fast: `/gsd-onboard --fast` (then complete the codebase map)
      Expected output: `.planning/codebase/`, then `.planning/PROJECT.md`,
      `REQUIREMENTS.md`, `ROADMAP.md`, `STATE.md`, `config.json`.
- [ ] Fill `.planning/PROJECT.md` with a pointer to `docs/project/` and the active
      proposal number(s); note in `STATE.md` that proposals are the durable record (D-1).

### 1.2 Configure `.planning/config.json`

- [ ] Set repo commands so the verify loop is real, e.g.:
      - `workflow.build_command` — the repo's JS build (see `MAINTAINER_MAP.md`) or `null` if
        the phase is docs-only.
      - `workflow.test_command` — the Docker PHPUnit entry point plus `npm test` if JS touched
        (see `.context/testing.md`).
- [ ] Keep these on: `workflow.code_review: true`, `workflow.security_enforcement: true`,
      `workflow.use_worktrees: true`.
- [ ] Decide `planning.commit_docs`:
      - Recommended: `true` (commit `.planning/` — auditable, matches the repo's artifact
        culture).
      - Alternative: `false` + `planning.pr_strict: true` (keep planning out of PR branches).
      - Record which one in the proposal (OQ-1).
- [ ] Decide `tdd_mode` for the first pilot phase (on if the phase is code; docs-only phases
      can leave it off).

### 1.3 Guard hooks + context monitor

- [ ] Accept the installer's hooks when prompted; enable the secret-read guard
      (`gsd-secret-read-guard.js`) so `.env` reads are blocked.
- [ ] Verify the guard: attempt to read `.env` from the agent; expect a block.
- [ ] Confirm context monitor warnings are on (`.planning/config.json` → `hooks.context_warnings`).

### 1.4 Pilot phase (one small feature)

- [ ] Pick a small, non-risky phase (e.g. a docs/tooling item from the proposals backlog).
- [ ] Run: `/gsd-spec-phase N` → `/gsd-discuss-phase N` → `/gsd-plan-phase N` →
      `/gsd-execute-phase N` → `/gsd-verify` (or `/gsd-verify-and-ship`).
- [ ] In the phase `PLAN.md`, link the proposal/issue it implements:
      `Implements: docs/project/proposals/NNN-….md`.
- [ ] Record evidence in `docs/project/proposals/234-open-gsd-ecosystem-and-standards-adoption-pilot-evidence.md`:
      - commands used, time spent, context-pressure warnings observed,
      - what gsd-core added over our BMAD loop,
      - friction/bugs found in upstream.

### Acceptance — Phase 1

- [ ] `.planning/STATE.md` exists and names the active phase.
- [ ] `.planning/config.json` has real `build_command`/`test_command` (or explicit `null` with a
      reason).
- [ ] Secret-read guard blocks a `.env` read.
- [ ] One phase completed through spec → discuss → plan → execute → verify, with a
      `.planning/phases/N/` folder on disk.
- [ ] `.agents/skills/` unchanged (`git status` clean).
- [ ] Evidence file written; open questions OQ-1..OQ-3 answered.

---

## Phase 2 — Standards hardening (2 dev-days)

### 2.1 AGENTS.md → slim router + nested files

- [ ] Create `.context/agent-inventory.md` (or equivalent) holding the full agent/skill
      catalogue currently in `AGENTS.md` §1 — move, don't delete.
- [ ] Rewrite root `AGENTS.md` to **≤ 150 lines** (target 100):
      - what the repo is (2–3 lines), build/test commands, pointer table to `CLAUDE.md`,
        `.context/`, `CONTRIBUTING.md`, `MAINTAINER_MAP.md`,
      - agent roster summary (short table, links to `.github/agents/` and `.zed/settings.json`),
      - context-loading strategy (one short table),
      - "how to update agent config" checklist (short).
- [ ] Add nested `AGENTS.md` routers (≤ 40 lines each) for the largest product subtrees:
      - `includes/AGENTS.md`
      - `addons/pro/AGENTS.md`
      - `lib/core/AGENTS.md`
      - `assets/js/AGENTS.md` (if not redundant with `README.md`)
      Each points at its folder `README.md` and the relevant `.context/` files; **no duplicated
      naming/security rules** (the layering rule already in AGENTS.md §2).
- [ ] Keep the skill count accurate: AGENTS.md says 103, matching `.agents/skills/` today —
      prefer a generated count / a pointer to `.agents/skills/` instead of a hard-coded number.
- [ ] Rewrite `CLAUDE.md` to a thin Claude-specific layer:
      - keep PHP-compat table, naming table, tool canonical-envelope/two-gate rules, and Claude
        Code specifics,
      - replace the duplicated AGENTS.md/.context sections with `@AGENTS.md` import (Claude Code
        import syntax) or explicit links,
      - target ≤ 50% of 1,124 lines.
- [ ] Check `.github/copilot-instructions.md` for stale duplication; trim where it repeats
      AGENTS.md rules or point to them.

### 2.2 Agent Skills spec conformance

- [ ] Move the validator to the repo root:
      - `scripts/validate-skills.mjs` (port from
        `examples/nvoos-service-exchange/scripts/validate-skill-frontmatter.mjs`),
      - add root `package.json` script: `"validate:skills": "node scripts/validate-skills.mjs"`.
- [ ] Extend validator checks to the agentskills.io spec:
      - `name` matches the parent directory, 1–64 chars, lowercase `a-z0-9-`, no leading/trailing
        or consecutive hyphens;
      - `description` is a string ≤ 1,024 chars;
      - frontmatter parses (quoted `": "` rule) — existing check;
      - total description payload ≤ 46,000 B — existing check; **also print headroom**.
- [ ] Update `.github/workflows/skill-frontmatter.yml` to call the root script (drop the
      `examples/nvoos-service-exchange` working-directory coupling).
- [ ] Trim skill descriptions to **≤ 44,000 B** total (≥ 2 KB headroom). Start with the largest
      descriptions; keep "what + when" and quoted `: `.
- [ ] Add `license` + `metadata` (e.g. `author`, `version`) to the 15 skills that lack them.
- [ ] Add a short "Skill authoring" section to `.context/` (or link the spec from AGENTS.md →
      `.context/`) documenting progressive disclosure (< 500 lines; `references/`), validation
      command, and the description budget.
- [ ] Run:
      ```bash
      npm run validate:skills
      ```
      Expect 0 errors and printed headroom.

### 2.3 MCP security + OWASP Agentic Top 10 crosswalk

- [ ] Create `.context/agentic-security.md` with two tables:
      - **MCP security (spec 2025-11-25)**: confused deputy, token passthrough, SSRF, session
        hijacking, local MCP server compromise, OAuth URL validation, stdio-proxy escalation,
        scope minimisation → for each: repo control (class/file/test) or "gap — issue #";
      - **OWASP ASI01–ASI10 (2026)**: risk → repo control (start from the mapping table in
        proposal §3.5) → evidence/test → gap.
- [ ] Verify each "covered" claim against the actual class/test (do not assume). Anything
      unverifiable becomes a gap row + a GitHub issue (file via `gh`; follow the repo issue
      conventions). No behaviour changes in this phase (D-5).
- [ ] Add a pointer row to `.context/security-checklist.md` → `.context/agentic-security.md`.
- [ ] Update AGENTS.md/CLAUDE.md context tables if they list `.context/` files.

### 2.4 Project constitution + convergence criteria

- [ ] Add `docs/project/CONSTITUTION.md` with the non-negotiables, e.g.:
      - PHP 8.1 floor (base), WPCS, PHPCS sniffs (`CanonicalReturnEnvelope`,
        `SanitizeAtEntry`);
      - security-first (capabilities, nonces, escaping, URL guard, no `__return_true` writes);
      - licence boundaries (Base GPL / Pro / CG Pro / proprietary tiers — see
        `mcp-ai-wpoos-polyglot-boundary` skill and `LICENSING.md`);
      - tests before merge (Docker PHPUnit, Jest, Playwright where relevant);
      - proposals/implementation-plan hygiene: cross-links + convergence criteria;
      - commit/PR conventions (`mcp-ai-wpoos-git-ops`).
- [ ] Link it from `AGENTS.md`, `CONTRIBUTING.md`, `docs/project/README.md`.
- [ ] Add a "Convergence criteria" block requirement to new implementation plans (describe in
      `docs/project/README.md` or the constitution).

### Acceptance — Phase 2

- [ ] `wc -l AGENTS.md` ≤ 150; `CLAUDE.md` ≤ 50% of 1,124 lines.
- [ ] ≥ 3 nested `AGENTS.md` files exist under product subtrees.
- [ ] `npm run validate:skills` at root exits 0; CI workflow green; description payload ≤ 44,000 B
      with headroom printed.
- [ ] 103/103 skills carry `license:` + `metadata:`.
- [ ] `.context/agentic-security.md` has 18 mapped rows (8 MCP + 10 ASI), with gap issues filed.
- [ ] `docs/project/CONSTITUTION.md` exists and is linked from 3 places.

---

## Phase 3 — Time-boxed pilots (2–3 dev-days)

Each pilot is ≤ 1–2 dev-days and must write an evidence section/file. No plugin runtime deps.

### 3.1 gsd-browser (forge visual/a11y review) — 1 dev-day

- [ ] Install `gsd-browser` per its repo README (single binary) on the dev machine.
- [ ] Run against a local built forge site or a staging URL:
      - navigation + screenshot capture,
      - accessibility snapshot,
      - network mock (e.g. block a third-party feed like `nugl.ai/api/news`),
      - visual diff of two builds (if a baseline exists).
- [ ] Compare with the Playwright-based `forge review` (228): what gsd-browser does that
      Playwright doesn't (and vice-versa).
- [ ] Evidence: screenshot/diff files under a pilot folder + summary in a pilot evidence file.
- [ ] Verdict: adopt as a companion command in `forge review` / verify, or close.

### 3.2 gsd-graph (proposal knowledge graph) — 0.5–1 dev-day

- [ ] Run:
      ```bash
      npx -y @opengsd/gsd-graph enable
      gsd-graph status
      ```
      (Node ≥ 22 is required; confirm the local Node version.)
- [ ] Index the repo (or scope to `docs/project/proposals/` if configurable).
- [ ] Ask one cross-cutting question and check citations, e.g.
      `gsd-graph ask "which proposals supersede or depend on proposal 226?"`
      or "why is proposal 228 blocked by 226?".
- [ ] Check the store (`.gsd-graph/graph.v1.json`) is ignored in git (do not commit
      machine-local graph state).
- [ ] Evidence: query + answer + citation accuracy verdict. Verdict: adopt as a dev tool,
      or close.

### 3.3 gsd-spec-build-loop (issue → PR audit) — 1–2 dev-days

- [ ] Read the four playbooks in the upstream `loop/` folder; do **not** vendor them blindly.
- [ ] Add one repo skill (`.agents/skills/mcp-ai-wpoos-gsd-loop/SKILL.md`, short, pointing at
      the upstream playbooks + our `mcp-ai-wpoos-git-ops` rules) **after** trimming the
      description budget (Phase 2.2) to fit.
- [ ] Run one small loop:
      - foggy idea → decision map (doc),
      - clear idea → contract-grade issue (`gh issue create` with acceptance criteria),
      - issue → PR (base `alpha-working`, staged commits, no `git add -A`),
      - PR → audited verdict (playbook verdict recorded on the PR/issue).
- [ ] Evidence: links to the issue + PR + verdict; note anything that conflicts with our git-ops
      skill (PR base, merge rules).
- [ ] Verdict: adopt the issue/PR playbooks (partially), or close.

### 3.4 agent-inbox (optional, dev-only) — 0.5 dev-day

- [ ] Only if a signup/email-verification E2E is genuinely needed.
- [ ] Configure it as a local MCP server only (`npx gsd-agent-inbox`), never in CI.
- [ ] Run one disposable signup → verification link extraction → inbox delete.
- [ ] Record the privacy note: it creates real inboxes on a third-party service; treat as
      ephemeral test data only.
- [ ] Verdict: keep as opt-in dev tool or drop.

### Acceptance — Phase 3

- [ ] A pilot evidence file exists for each pilot run, with artefacts or links.
- [ ] Each pilot has an explicit verdict (adopt / adopt partially / close).
- [ ] `.agents/skills/` description budget still ≤ 46,000 B after any skill addition.
- [ ] No plugin `composer.json` / `package.json` runtime dependency added.

---

## Phase 4 — Re-evaluate (later)

- [ ] **gsd-path vs gsd-core gate**: compare our Phase 1 experience with gsd-path's program /
      charter / multi-milestone / lookahead features. Adopt only if a concrete program of work
      needs them; otherwise close as "not adopted".
- [ ] **gsd-atlas**: re-check `alpha-limitations` for Windows + PHP/Python indexers; if shipped,
      try `gsd-atlas build` + `ask` on `includes/`.
- [ ] **gsd-test-runner**: re-check Node-only scope; leave PHPUnit out.
- [ ] **gsd-pi**: if a developer adopts it, pick/share a Team · Balanced preset from
      `gsd-pi-presets`; document in `.context/` (optional).

---

## Rollback

Each phase is additive and individually revertible:

| Phase | Rollback |
|---|---|
| 1 | Remove `.planning/` + the runtime command/skill files written by the installer + hook entries; revert the config commit |
| 2 | `git revert` the phase commits (AGENTS.md/CLAUDE.md restructure, validator move, crosswalk, constitution) |
| 3 | Delete the pilot skill dir/evidence and uninstall the CLI/MCP config entries |

No phase touches production PHP/JS in the plugin, so there is no deploy-facing rollback.

---

## Verification commands (summary)

```bash
# Phase 2 checks
wc -l AGENTS.md CLAUDE.md
ls includes/AGENTS.md addons/pro/AGENTS.md lib/core/AGENTS.md
npm run validate:skills
grep -L '^license:' .agents/skills/*/SKILL.md | wc -l      # expect 0 after fix
grep -L '^metadata:' .agents/skills/*/SKILL.md | wc -l     # expect 0 after fix
test -f docs/project/CONSTITUTION.md && test -f .context/agentic-security.md

# Phase 1 checks (after install)
ls .planning/STATE.md .planning/config.json .planning/PROJECT.md
git status --short .agents/skills                            # expect empty
```
