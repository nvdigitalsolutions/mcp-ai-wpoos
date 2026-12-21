# Hermes Host — MCP-First Orchestration, Skills & BMAD/MAD Context (Proposal 222)

**Date:** 2026-12-21
**Status:** 📋 Proposed
**Phase:** 1 — Proposal / Research
**Author:** Agent (nv-oos-analyst)
**Related:** [218 Hermes on Cloudways](./218-hermes-cloudways-deployment-and-app-platform-proposal.md) · [024 Hermes Agent Fleet Operator](./024-hermes-agent-fleet-operator-implementation-plan.md) · [219 Hermes WebUI Enhancement](./219-hermes-webui-enhancement-proposal.md) · [030 Composio Connect](./030-composio-connect-integration-proposal.md)

**Companion:** [222-hermes-mcp-first-orchestration-and-skills-implementation-plan.md](./222-hermes-mcp-first-orchestration-and-skills-implementation-plan.md)

---

## Executive Summary

The Hermes host (hermes-1659557-533.cloudwaysagents.com) is now wired for
MCP-first work: Proposal 218 fixed the operator MCP loop and mounted the
nv-oos-* operator servers + cloudways; Proposal 219 added the WebUI
extension bundle. But the host's **skills and context** still reflect the
old world:

- The host has **77 skill dirs** (design-*, wp-*, cloudways-*, ...) but **no
  skill that teaches the agent to orchestrate the configured MCP servers**
  (cloudways, the nv-oos-* operator MCPs, mcp/wordpress-*).
- **Composio is dead weight**: config.yaml still carries a composio MCP
  server (enabled: false) pointing at
  ~/.hermes/scripts/composio-bridge/bridge.py, plus a stale
  ~/.hermes/skills/.archive/composio-cli/ skill.
- The **BMAD roles** (.bmad/agents/*.yaml, .bmad/teams/) and the **.context/**
  context files live only in the repo — they are **not synced** to the Hermes
  host (the sync script only walks .agents/skills/).

This proposal makes the Hermes host **MCP-first** and **BMAD context-aware**:

1. **Remove Composio** from the host (config entry, bridge script, archived
   skill, any composio references in active skills) — the repo's Composio
   Connect WordPress addon is untouched.
2. **MCP orchestration skill(s)** — a small set of Hermes skills that teach
   the agent to discover, route, and call the configured MCP servers with
   least privilege (read-first, confirm-before-write), with progressive
   disclosure (SKILL.md -> reference/).
3. **BMAD/MAD context sync** — extend the skill-sync path to also ship the
   .bmad/ agent definitions + the .context/ files the BMAD roles cite, so the
   Hermes agent can run BMAD phases.
4. **Verification + standards** — every change is grounded in the MCP client
   best-practices and agent-skills authoring guidance.

**Estimated effort:** 2-3 dev-days. Zero WordPress-core changes.

---

## 1. Problem Statement

### 1.1 What exists today (verified on host, 2026-12-21)

| Surface | State |
|---|---|
| ~/.hermes/config.yaml `mcp_servers` | `cloudways` (enabled), `nv-oos-console-nixenv-agent` (enabled), three `nv-oos-*-agent` (disabled), **`composio` (disabled, bridge.py)** |
| Host skills | 77 dirs; `mcp/wordpress-mcp-auth`, `mcp/wordpress-mcp-operations`, `hermes/hermes-server-diagnostics`, `ops/cloudways-operations`, `wp-*`, `design-*` ... |
| Host composio leftovers | config.yaml composio block, `~/.hermes/scripts/composio-bridge/`, `~/.hermes/skills/.archive/composio-cli/`, `.usage.json` entries |
| BMAD | Repo `.bmad/agents/{analyst,product-manager,architect,scrum-master,developer,qa-engineer}.yaml` + `.bmad/teams/feature-development.yaml` — **not on the host** |
| .context/ | 15 files in the repo — **not on the host** |
| Skill sync | `bin/sync-skills-to-hermes.js` walks `.agents/skills/` only |
| Operator loop | 218 fixed; `tools/list` + `tools/call` work, allowlist enforced |

### 1.2 The gaps

1. **No MCP-orchestration skill.** The agent has the MCP servers connected but
   no instruction on *which* server/tool to use for a task, how to read the
   operator allowlist, how to fail fast on out-of-allowlist, or the
   read-first/confirm-before-write discipline. It re-derives this every turn.
2. **Composio is a dead dependency.** A disabled MCP server + a bridge script
   + an archived skill still vend through the host — confusing and a stale
   attack surface (it is an executable bridge, even if disabled).
3. **BMAD/MAD context is unreachable from the host.** The .bmad/ role
   definitions and .context/ files the roles cite are repo-only, so a Hermes
   session cannot actually "be" a BMAD role or follow the GSD x BMAD phases.
4. **No sync contract.** `bin/sync-skills-to-hermes.js` syncs only
   `.agents/skills/`; there is no path for `.bmad/` or `.context/`.

---

## 2. Research Findings (standards)

### 2.1 MCP client best practices

- **Client best practices** (modelcontextprotocol.io): a **skill file can
  declare which MCP servers it needs, and the host connects them only when
  that skill is invoked** — skill -> MCP-server binding, not a global tool
  dump. Prefer a gateway/central registry for auth+routing rather than
  registering every remote server per agent.
- **One server per domain, one tool per agent task** (Dremio, 17 MCP best
  practices): the agent should pick a domain server and task tool, not crawl
  a flat 1,700-tool list.
- **Orchestration hygiene**: cache tool results where appropriate; parallelise
  independent tool calls; keep the tool surface narrow.
- **MCP is an integration contract**: capabilities are advertised via
  `tools/list`; the client must treat `tools/call` as privileged (auth,
  allowlist, audit) and fail closed when the allowlist denies.

### 2.2 Agent skills best practices

- **Progressive disclosure** is the core design principle (Anthropic
  "Equipping agents...", agent-skills.md): keep SKILL.md short (< ~500 lines),
  move detail into reference/ files loaded on demand.
- **Description drives discovery**: a skill's `description` frontmatter is
  what the model matches on — write it for "when to use this".
- **Composable, portable, file-based**: skills are markdown + optional
  scripts; the same skill works across hosts.

### 2.3 How this maps to the Hermes host

| Standard | Application here |
|---|---|
| Skill declares its MCP servers | `hermes-mcp-orchestration` lists the configured servers + which task each owns; `wordpress-mcp-*` skills name their server |
| One server per domain | `cloudways` = Cloudways account; `nv-oos-<site>-agent` = that WordPress site; `nv-oos-console-*` = the console |
| Least privilege / fail closed | read-first; write only via the operator allowlist + explicit confirm; never retry a denied call |
| Progressive disclosure | SKILL.md <= ~200 lines; server-by-server detail in reference/ |
| Tool result caching / parallelism | guidance in the skill: cache static reads, parallelise independent reads, serialise writes |
| No dead integrations | remove Composio (config + bridge + archived skill) |

---

## 3. Proposed Solution

### 3.1 Workstream A — remove Composio from the host

- Delete the `composio` block from `~/.hermes/config.yaml`.
- Remove `~/.hermes/scripts/composio-bridge/` and
  `~/.hermes/skills/.archive/composio-cli/`.
- Scrub `.usage.json` composio entries and the composio mention in
  `hermes/hermes-server-diagnostics/SKILL.md` (rewrite the example).
- **Do not** touch the repo's Composio Connect WordPress addon
  (`docs/features/integrations/composio-connect.md`, addons) — this is a
  host-config removal only.
- Backup `~/.hermes` first; verify `cloudways` + `nv-oos-console-nixenv-agent`
  still connect.

### 3.2 Workstream B — MCP orchestration skill(s)

Add to the repo `.agents/skills/` (so they sync via the existing script):

- **`hermes-mcp-orchestration`** — the routing guide:
  - "which server for which task" table (`cloudways`, `nv-oos-<site>-agent`,
    `nv-oos-console-*`, `wordpress-mcp-*`);
  - discovery (`tools/list`) -> choose tool -> `tools/call` with confirmation;
  - the allowlist contract (out-of-allowlist = denied, do not retry);
  - read-first, batch independent reads, cache static results, serialise
    writes, never auto-execute destructive tools;
  - a `reference/servers.md` with per-server capability notes (progressive
    disclosure).
- **`hermes-bmad-context`** — how to run the BMAD roles/phases from the synced
  `.bmad/` definitions + `.context/` files.

### 3.3 Workstream C — BMAD/MAD context sync

Extend the skill sync so the host receives:

- `.bmad/agents/*.yaml` + `.bmad/teams/*.yaml` (as reference files under the
  `hermes-bmad-context` skill),
- the `.context/*.md` files the BMAD roles cite.

Keep it a **sync contract** (source = repo `main`; host = view), not a new
host-authoritative copy. The existing `bin/sync-skills-to-hermes.js --dir`
mechanism can be widened, or a second sync target added for `.bmad/` +
`.context/`.

### 3.4 Workstream D — verification

- `config.yaml` parses; `cloudways`/`nv-oos-console-nixenv-agent` still
  `tools/list` (200) and `tools/call` (allowlisted 200, denied denied).
- No composio references remain in `~/.hermes/config.yaml`, active skills, or
  `.usage.json`.
- `hermes-mcp-orchestration` appears in the host skill list and loads.
- `hermes-bmad-context` + the synced `.bmad/` + `.context/` files exist and
  are referenced from a session.

---

## 4. Benefits

- The Hermes agent **knows which MCP server/tool to use** and stops
  re-deriving it each turn -> fewer wrong-tool loops.
- **Least privilege** is written down once (read-first, confirm-before-write,
  allowlist fail-closed) instead of hoped for.
- **BMAD phases work from the host**: a Hermes session can take a BMAD role
  and load the cited context.
- **Composio is gone** -> less config/attack surface, no stale bridge.

## 5. Implementation Plan

See [222-hermes-mcp-first-orchestration-and-skills-implementation-plan.md](./222-hermes-mcp-first-orchestration-and-skills-implementation-plan.md).

## 6. Effort Estimation

2-3 dev-days (A: 0.5 d; B: 1 d; C: 1 d; D: 0.5 d). No WordPress-core changes.

## 7. Success Metrics

- Host config has **zero** composio references.
- `hermes-mcp-orchestration` + `hermes-bmad-context` are in the synced skill
  set and load without error.
- A BMAD-role session can read its `.bmad/` YAML + cited `.context/` file.
- Operator loop + `cloudways` MCP still pass their `tools/list`/`tools/call`
  checks after the Composio removal.

## 8. Decisions Requested

| ID | Decision | Recommendation |
|---|---|---|
| D-1 | Remove Composio from the host only (keep the repo addon)? | **Yes** — host config removal, repo untouched |
| D-2 | New `hermes-mcp-orchestration` + `hermes-bmad-context` skills in `.agents/skills/`? | **Yes** |
| D-3 | Sync `.bmad/` + `.context/` to the host via the existing sync path? | **Yes** — extend `bin/sync-skills-to-hermes.js` (or a sibling target) |
| D-4 | Keep `.context/` source-of-truth in the repo (host = synced view)? | **Yes** — never edit context on the host |

## 9. Risks & Mitigations

| Risk | Mitigation |
|---|---|
| Removing composio breaks something still calling it | grep the host for composio refs first; it is `enabled: false` today; backup `~/.hermes` |
| Sync overwrites host-owned skills | sync from repo; keep `--remove-missing` opt-in, never delete host-only dirs |
| Skill/context drift | description-driven discovery + `reference/` progressive disclosure; re-verify after sync |

## 10. Sources

- MCP Client Best Practices — https://modelcontextprotocol.io/docs/2026-07-28/develop/clients/client-best-practices
- 17 MCP best practices (Dremio) — https://www.dremio.com/blog/mcp-best-practices/
- Agent Skills: Progressive Disclosure as a System Design Pattern — https://www.newsletter.swirlai.com/p/agent-skills-progressive-disclosure
- Equipping agents for the real world with Agent Skills (Anthropic) — https://www.anthropic.com/research/equipping-agents-for-the-real-world-with-agent-skills
- Skill authoring best practices — https://platform.claude.com/docs/en/agents-and-tools/agent-skills/best-practices
- Best practices for skill creators — https://agentskills.io/skill-creation/best-practices
- Host facts: Proposal 218 runbook `docs/operations/fleet/hermes-cloudways-deployment.md`; `~/.hermes/config.yaml`; `.bmad/`; `bin/sync-skills-to-hermes.js`
