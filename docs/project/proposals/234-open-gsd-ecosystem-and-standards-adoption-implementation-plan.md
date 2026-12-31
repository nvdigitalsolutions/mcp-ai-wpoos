# Open-GSD Ecosystem & Industry Standards Adoption — Implementation Plan (Proposal 234)

**Date:** 2026-12-27 · **Updated:** 2026-12-28
**Status:** ⚙️ Partially adopted — Phase 2 core shipped 2026-12-28; Phase 1 (gsd-core) skipped (D-1/D-11); agent-inbox → Proposal 235; gsd-graph scoped to `docs/project/`
**Companion:** [234-open-gsd-ecosystem-and-standards-adoption-proposal.md](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md)
**Related:** [GSD × BMAD Methodology](./GSD-BMAD-METHODOLOGY-PROPOSAL.md) · [GSD × BMAD Metrics Baseline](../GSD-BMAD-METRICS-BASELINE.md) · [222 Hermes MCP-first orchestration & skills](./222-hermes-mcp-first-orchestration-and-skills-proposal.md) · [228 Forge vision UX/UI + motion pipeline](./228-forge-vision-uxui-motion-pipeline-proposal.md) · [235 Agent Inbox](./235-agent-inbox-disposable-email-toolkit-proposal.md)

**Estimated effort (original):** 6–8 dev-days over ~3 weeks. Phase 2 core shipped 2026-12-28 (~1 day).
**No plugin runtime changes.** All work is tooling, docs, agent config and CI.

---

## Phase 0 — Proposal (done)

- [x] Research open-gsd org (15 repos) + industry standards (AGENTS.md, Agent Skills, MCP
      security, OWASP Agentic Top 10 2026, Spec Kit)
- [x] Measure repo baseline: AGENTS.md 349 lines, CLAUDE.md 1,124 lines, 103 skills,
      description payload 45,922 / 46,000 B, no `.planning/`, no `@opengsd/*` deps
- [x] Write [proposal 234](./234-open-gsd-ecosystem-and-standards-adoption-proposal.md)
- [x] Add entry to [`docs/project/proposals/README.md`](./README.md)

**Follow-up research verified 2026-12-28:**
- AGENTS.md spec: nested files are the standard, nearest file wins; focused root file recommended.
- **Codex reads `AGENTS.md` up to 32 KiB combined (`project_doc_max_bytes`) and silently
  truncates past it** — our 35,270 B root file was already over the cap.
- Agent Skills spec: `name` ≤ 64 chars lowercase-hyphen matching the directory; `description`
  ≤ 1,024 chars; progressive disclosure; `SKILL.md` < 500 lines.
- MCP security best practices 2025-11-25: 8 control families (confused deputy, token
  passthrough, SSRF, session hijacking, local MCP server compromise, OAuth URL validation,
  stdio proxy escalation, scope minimisation).
- OWASP Top 10 for Agentic Applications 2026: ASI01–ASI10 confirmed.

---

## Phase 1 — gsd-core pilot — ⏭️ Skipped for this repo (D-1/D-11)

> **Decision 2026-12-28:** gsd-core is **not installed** in mcp-ai-wpoos. The bespoke
> GSD × BMAD instantiation is kept; gsd-core onboarding moved to the `agent-workspace-setup`
> skill for **new repos/workspaces** (D-11). The checklist below is retained for reference only.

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

## Phase 2 — Standards hardening — ✅ Core shipped 2026-12-28

### 2.1 AGENTS.md → slim router + nested files — ✅ done

- [x] Create `.context/agent-inventory.md` holding the full agent/skill catalogue —
      external agents + capabilities, BMAD roster, handoff gates, scale-adaptive usage,
      parallel clusters, runtime skills, generated 103-skill index, full "when to update
      which file" checklist.
- [x] Rewrite root `AGENTS.md` as a router: **81 lines / 7,720 B** (was 349 lines / 35,270 B —
      over Codex's 32 KiB `project_doc_max_bytes` cap).
- [x] Add nested `AGENTS.md` routers for the product subtrees:
      - `includes/AGENTS.md`
      - `addons/pro/AGENTS.md`
      - `lib/core/AGENTS.md`
      - `assets/js/AGENTS.md`
- [x] Skill count is no longer hard-coded in `AGENTS.md`; the generated index lives in
      `.context/agent-inventory.md` §5 (103 skills).
- [x] Rewrite `CLAUDE.md` to a thin per-turn layer: **482 lines / 30,808 B** (was 1,124
      lines / 268,083 B). The 239 KB `## Key Architecture Patterns` block moved to
      `docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md` (load on demand) with a
      compact summary table left in `CLAUDE.md`.
- [x] Check `.github/copilot-instructions.md` for stale duplication; trim where it repeats
      AGENTS.md rules or point to them — removed the duplicated 103-skill lists (2 lines,
      ~5.2 KB), added a canonical-sources pointer (20,721 → 16,192 B).

### 2.2 Agent Skills spec conformance — ✅ done (except optional metadata)

- [x] Move the validator to the repo root:
      - `scripts/validate-skill-frontmatter.mjs` + `scripts/validate-skill-placement.mjs`
        (REPO_ROOT fixed to repo root),
      - root `package.json` script: `"validate:skills": "node scripts/validate-skill-frontmatter.mjs && node scripts/validate-skill-placement.mjs"`,
      - `yaml ^2.9.0` added to root devDependencies; copies removed from
        `examples/nvoos-service-exchange/` (and its `validate:skills` script).
- [x] Extend validator checks to the agentskills.io spec:
      - `name` matches parent directory, 1–64 chars, lowercase `a-z0-9-`, no leading/trailing
        or consecutive hyphens;
      - `description` is a string ≤ 1,024 chars;
      - frontmatter parses (quoted `": "` rule) — existing check;
      - total description payload ≤ 46,000 B — existing check; prints headroom + largest.
- [x] Update `.github/workflows/skill-frontmatter.yml` to call the root script (no
      `examples/nvoos-service-exchange` working-directory coupling).
- [x] Trim skill descriptions to **≤ 44,000 B** total. Result: **43,982 B — 2,018 B headroom**
      (was 45,949 B / 51 B headroom). 37 largest descriptions trimmed.
- [x] Add `license` + `metadata` to the 15 skills that lack them — **103/103** now carry both
      (`license: Proprietary. See LICENSE.txt`, `metadata.type: Skill`, `plugin: mcp-ai-wpoos`).
- [x] Add a short "Skill authoring" section to `.context/` — `.context/skill-authoring.md`
      (spec fields, progressive disclosure, budget, validator, adding-a-skill checklist),
      linked from `.context/README.md` and `AGENTS.md`.
- [x] Run `npm run validate:skills` at root — passes (123 skills, 2,018 B headroom, placement OK).

### 2.3 MCP security + OWASP Agentic Top 10 crosswalk — ✅ done (2026-12-28)

- [x] Create `.context/agentic-security.md` with two tables:
      - **MCP security (spec 2025-11-25)**: confused deputy, token passthrough, SSRF, session
        hijacking, local MCP server compromise, OAuth URL validation, stdio-proxy escalation,
        scope minimisation → repo control (class/file/test) or gap;
      - **OWASP ASI01–ASI10 (2026)**: risk → repo control → evidence/test → verdict.
- [x] Verified each claim against the actual class/test (no assumptions). Six gaps recorded in
      `.context/agentic-security.md` §C (candidate issues — **not yet filed**: no `gh` issue
      creation in this pass).
- [x] Add a pointer row to `.context/security-checklist.md` → `.context/agentic-security.md`.
- [x] Update `.context/README.md` files table.

### 2.4 Project constitution + convergence criteria — ✅ done (2026-12-28)

- [x] Add `docs/project/CONSTITUTION.md` — seven articles (PHP floor, security, licence
      boundaries, tests, proposals/convergence, git/PR, context hygiene) + amendment rule.
- [x] Link it from `AGENTS.md` (Related Files), `CONTRIBUTING.md`, `docs/project/README.md`.
- [x] Add a "Convergence criteria" requirement for new implementation plans (constitution
      Article V §2).

### Acceptance — Phase 2

- [x] `wc -l AGENTS.md` ≤ 150 (81); `CLAUDE.md` ≤ 50% of 1,124 lines (482).
- [x] ≥ 3 nested `AGENTS.md` files exist under product subtrees (4).
- [x] `npm run validate:skills` at root exits 0; CI workflow green; description payload
      ≤ 44,000 B with headroom printed (43,982 B, 2,018 B headroom).
- [x] 103/103 skills carry `license:` + `metadata:` (103/103).
- [x] `.context/agentic-security.md` has 18 mapped rows (8 MCP + 10 ASI); six gaps recorded
      (candidate issues, not yet filed).
- [x] `docs/project/CONSTITUTION.md` exists and is linked from 3 places.

---

## Phase 3 — Time-boxed pilots — scoped down 2026-12-28

### 3.1 gsd-browser — ❌ Dropped

Marginal against the shipped 228 review pipeline (structural checks + VLM rubric scoring +
motion diff + pixel baselines); Playwright stays.

### 3.2 gsd-graph (proposal knowledge graph) — 🎯 Pilot retained, **scoped to `docs/project/`** (D-12)

- [ ] Run (Node ≥ 22 required):
      ```bash
      npx -y @opengsd/gsd-graph@latest enable
      gsd-graph status
      ```
      Use an exact release for reproducibility (e.g. `@opengsd/gsd-graph@0.3.x`).
- [ ] Scope the corpus to `docs/project/` (proposals + plans), not the whole repo:
      ```bash
      npx -y @opengsd/gsd-graph sync --corpus docs/project --full
      ```
      (`docs/` is in the default auto-corpus; `--corpus` narrows it.)
- [ ] Ask one cross-cutting question and check citations, e.g.
      `gsd-graph ask "which proposals supersede or depend on proposal 226?"`
      or "why is proposal 228 blocked by 226?".
- [ ] Check the store (`.gsd-graph/`) is ignored in git (do not commit machine-local graph
      state).
- [ ] Evidence: query + answer + citation accuracy verdict. Verdict: adopt as a dev tool,
      or close.

### 3.3 gsd-spec-build-loop — ❌ Dropped

Conflicts with the git-ops conventions (alpha-working base, staged commits, stacked-PR
rebase, worktree discipline); read-only reference only.

### 3.4 agent-inbox — ➡️ Moved to product track (Proposal 235, D-8a)

Promoted from "dev-only pilot" to a **product roadmap feature**: an NV oOS disposable-email-
inbox toolkit so users' agents can sign up and verify email without using the user's own
email address. See [235-agent-inbox-disposable-email-toolkit-proposal.md](./235-agent-inbox-disposable-email-toolkit-proposal.md).

### Acceptance — Phase 3

- [ ] A pilot evidence file exists for the gsd-graph run, with artefacts or links.
- [ ] Explicit verdict (adopt / adopt partially / close).
- [ ] `.agents/skills/` description budget still ≤ 44,000 B after any skill addition.
- [ ] No plugin `composer.json` / `package.json` runtime dependency added by any pilot.

---

## Phase 4 — Re-evaluate (later)

- [ ] **gsd-path**: not adopted; revisit only if a multi-milestone program needs it.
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
| 1 | *Not applicable — not installed.* |
| 2 | `git revert` the phase commits (AGENTS.md/CLAUDE.md restructure, nested AGENTS.md, inventory, validator move, description trims) |
| 3 | Delete the pilot evidence and remove the local `.gsd-graph/` store / MCP config entry |

No phase touches production PHP/JS in the plugin, so there is no deploy-facing rollback.

---

## Verification commands (summary)

```bash
# Phase 2 checks (shipped 2026-12-28)
wc -l -c AGENTS.md CLAUDE.md                       # 81 / 7,720 B · 482 / 30,808 B
ls includes/AGENTS.md addons/pro/AGENTS.md lib/core/AGENTS.md assets/js/AGENTS.md
npm run validate:skills                            # 43,982 B payload · 2,018 B headroom
ls docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md
grep -L '^license:' .agents/skills/*/SKILL.md | wc -l      # expect 0 after optional fix
grep -L '^metadata:' .agents/skills/*/SKILL.md | wc -l     # expect 0 after optional fix
test -f docs/project/CONSTITUTION.md && test -f .context/agentic-security.md

# Phase 3 (gsd-graph pilot)
npx -y @opengsd/gsd-graph sync --corpus docs/project --full
gsd-graph status
git check-ignore -v .gsd-graph/graph.v1.json
```
