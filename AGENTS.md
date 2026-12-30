# AI Agents — Open Operator System (NV oOS)

> Single source of truth for every AI coding agent that operates in this repository.
>
> Last reviewed: **December 28, 2026** · Version: **1.14** — slimmed to a router (Codex reads `AGENTS.md` up to a 32 KiB `project_doc_max_bytes` cap and silently truncates past it). Full roster, skill catalogue, coordination gates and checklists: [`.context/agent-inventory.md`](.context/agent-inventory.md).

### Related Files

| File | Purpose |
|------|---------|
| [`CLAUDE.md`](CLAUDE.md) | Claude Code per-turn context (naming, security, architecture summary) |
| [`MAINTAINER_MAP.md`](MAINTAINER_MAP.md) | Boot flow, directory map, build commands, canonical docs |
| [`CONTRIBUTING.md`](CONTRIBUTING.md) | PR process, quality gates, GSD × BMAD methodology |
| [`docs/project/CONSTITUTION.md`](docs/project/CONSTITUTION.md) | The non-negotiables: PHP floor, security, licence boundaries, tests, convergence criteria |
| [`CODEOWNERS`](CODEOWNERS) | Auto-review assignment per path |
| [`SECURITY.md`](SECURITY.md) | Vulnerability disclosure policy |
| [`.github/copilot-instructions.md`](.github/copilot-instructions.md) | GitHub Copilot repo-level instructions |

**What this repo is:** NV oOS — a WordPress plugin (PHP 8.1+, WP 6.0+) providing an AI assistant framework: ~1,899 tools (~413 base + ~1,486 Pro; live registry authoritative), 33 per-toolkit MCP JSON-RPC servers, multi-provider AI, and a framework-agnostic `lib/core` engine. Build/test commands live in `CLAUDE.md` → Build & Test Commands.

---

## 1. Agent Roster

| Agent | Context File | Role |
|-------|-------------|------|
| **Claude Code** | [`CLAUDE.md`](CLAUDE.md) | Full codebase — code generation, review, refactoring, docs |
| **GitHub Copilot** | [`.github/copilot-instructions.md`](.github/copilot-instructions.md) | Inline suggestions, chat Q&A, PR summaries |
| **GitHub Custom Agents (14)** | [`.github/agents/*.agent.md`](.github/agents/) | Role-specific reviewers/writers, auto-discovered by Copilot Coding Agent |
| **Zed Agent Profiles (14)** | [`.zed/settings.json`](.zed/settings.json) | Native Zed mirror of `examples/agents/` — same scopes |
| **Zed Agent Skills (103)** | [`.agents/skills/`](.agents/skills/) | Coding-time skills — index in `.context/agent-inventory.md` §5 |
| **OpenAI Codex** | [`.codex/startup.sh`](.codex/startup.sh) | Sandboxed code generation and testing (reads this file, nearest wins) |
| **Hermes Console** | `.zed/settings.json` + [`bin/hermes-mcp-server.js`](bin/hermes-mcp-server.js) | Drive a remote Hermes agent from Zed |

Internal BMAD agents (6 roles), phase gates, scale-adaptive usage, parallel implementation clusters, runtime Agent Skills: [`.context/agent-inventory.md`](.context/agent-inventory.md) §2–§3.

### Skill budget rules (hard-won — do not remove)

- **Skill size** (learned 2026-10-29): Zed loads each `SKILL.md` in full on trigger and silently stops loading skills above ~100 KB. Keep `SKILL.md` under ~500 lines; split detail into `reference/`.
- **Catalog description budget** (learned 2026-11-02, tightened 2026-11-15): Zed caps the total of every `description:` across `.agents/skills/` + `~/.agents/skills/` — the cliff is well below the nominal ~50 KB. Gate: **46,000 B** (`npm run validate:skills` fails above); keep **≥ 2 KB headroom** (≤ 44,000 B). Keep new descriptions short (~400–600 B) and trim the largest before adding skills.
- **Frontmatter validation** (learned 2026-11-12): an unquoted `: ` inside `description:` is invalid YAML and silently drops the skill from Zed's catalog. Quote descriptions containing `: `. Run `npm run validate:skills` from the **repo root** (YAML, `name` == directory, description ≤ 1,024 chars, payload budget + printed headroom).
- **Skill placement guard** (learned 2026-12-22): shared repo skills (`.agents/skills/`) must not carry client/project identifiers (names, domains, zone ids, app folders, SKUs, absolute operator paths). CI gate: `node scripts/validate-skill-placement.mjs` (wired into `npm run validate:skills`).
- **Adding or editing a skill:** spec, frontmatter limits, progressive disclosure and the checklist live in [`.context/skill-authoring.md`](.context/skill-authoring.md).

## 2. Context-Loading Strategy

All agents follow the **GSD 30% Rule** — context files should consume ≤ 30% of the agent's context window.

- **Base context (always):** [`.context/conventions.md`](.context/conventions.md) + [`.context/security-checklist.md`](.context/security-checklist.md).
- **Subsystem context (per task):** full file table in [`.context/README.md`](.context/README.md); `docs/` reference rows in [`.context/agent-inventory.md`](.context/agent-inventory.md) §4.
- **Folder context:** every PHP-bearing subdirectory under `includes/`, `addons/pro/includes/` and each `lib/*/src` ships a `README.md` — read it first. Convention: [`docs/developer/folder-readme-convention.md`](docs/developer/folder-readme-convention.md).
- **Addon context trees (opt-in):** [`addons/fleet-operator/.context/`](addons/fleet-operator/.context/README.md) — register new ones here and in the addon README.
- **Feature context:** `.context/active/[feature].md` (created Phase 0, archived Phase 9).
- **Layering rule:** `.github/agents/*.agent.md` files carry only agent-specific metadata/behaviour and link to this file, `CLAUDE.md` and `.context/` — never restate naming, security, PHP-compat or architecture rules. Template: [`.context/templates/agent-file-template.md`](.context/templates/agent-file-template.md); examples: [`examples/agents/`](examples/agents/).

## 3. Inter-Agent Coordination

- Check recent commits first; use conventional commits (`feat(scope):`, `fix(scope):`, `docs(scope):`); never edit files another agent is actively editing.
- Handoff gates, scale-adaptive usage, parallel implementation clusters (105/106 pattern): [`.context/agent-inventory.md`](.context/agent-inventory.md) §2.
- BMAD workflow: [`.bmad/teams/feature-development.yaml`](.bmad/teams/feature-development.yaml) · methodology: [GSD × BMAD Proposal](docs/project/proposals/GSD-BMAD-METHODOLOGY-PROPOSAL.md).
- Proposals are the durable record: [`docs/project/proposals/`](docs/project/proposals/) (index: `docs/project/proposals/README.md`).

## 4. Security and Privacy

- **No secrets in prompts.** API keys, tokens and credentials never appear in agent context files or commit messages; no PII in agent output.
- **Credential storage:** WordPress options, encrypted at rest — never in source code.
- **Permissions:** coding agents may write code; git pushes go through the review flow; agents never access secrets (full table: `.context/agent-inventory.md` §1).
- **Vulnerability reporting:** follow [`SECURITY.md`](SECURITY.md) — do not open a public issue.
- **External dependency vetting:** no new npm package, repo, CDN script, font host or embed without `node bin/vet-npm-package.mjs <pkg...>` — `PASS` adopt · `REVIEW` owner-approved reason in the PR · `FAIL` never adopt. PHP: `node bin/vet-composer-package.mjs`. Details: [`bin/README.md`](bin/README.md), Proposal 181.

## 5. Updating Agent Configuration

Full "when to update which file" checklist: [`.context/agent-inventory.md`](.context/agent-inventory.md) §6. Review cadence: a new AI coding agent, a material standards change, a major release, quarterly at minimum.

## 6. References

- [GSD × BMAD Methodology Proposal](docs/project/proposals/GSD-BMAD-METHODOLOGY-PROPOSAL.md)
- [Agent Memory Management Guide](docs/features/memory/AGENT-MEMORY-COMPLETE-GUIDE.md)
- [Developer Hooks Reference](docs/reference/hooks/DEVELOPER_HOOKS_REFERENCE.md)
- [Architecture Decision Record #1 — Module Boundaries](docs/project/architecture-decisions/ADR_001_module_boundaries.md)
- [Context Engineering Files README](.context/README.md)
- [BMAD Agent Definitions README](.bmad/README.md)
- [GitHub CODEOWNERS Documentation](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-code-owners)
