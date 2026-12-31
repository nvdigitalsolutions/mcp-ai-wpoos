# CLAUDE.md — pointer for Claude Code

This file is a pointer only; all shared rules belong to the canonical
sources.

1. Read [`AGENTS.md`](AGENTS.md) — agent roster, layering rule, environment
   facts, tooling and hygiene rules.
2. Always load [`.context/conventions.md`](.context/conventions.md).
3. Load the subsystem context for your task from [`.context/`](.context/README.md)
   (`architecture.md`, `build-and-gates.md`, `features.md`, `frontend.md`,
   `platform.md`, `security-and-privacy.md`, `testing.md`,
   `release-and-standalone.md`).
4. Load the standalone skill at
   [`.agents/skills/nvoos-cognition-app/SKILL.md`](.agents/skills/nvoos-cognition-app/SKILL.md)
   for build/run, engine/provider, verification, pitfall, and runbook detail
   (also mirrored at `.claude/skills/nvoos-cognition-app/`).

Do not restate shared rules in new agent/skill/profile files — link to
`AGENTS.md` and `.context/` per the layering rule.
