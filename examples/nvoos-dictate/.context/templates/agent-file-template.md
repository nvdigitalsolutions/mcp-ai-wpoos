# Agent File Template — `.github/agents/<role>.agent.md`

Slim template for GitHub Custom Agent files (auto-discovered by GitHub
Copilot Coding Agent on GitHub.com and in VS Code). Follow the layering rule
in `AGENTS.md`: these files contain ONLY agent-specific metadata + behavior.
Never restate naming, hygiene, or tooling rules — link to `AGENTS.md` and
`.context/` instead.

## Frontmatter reference

`description` is REQUIRED; everything else is optional.

```yaml
---
name: <kebab-case-role>            # display name; must match filename
description: <purpose + capabilities; shown in agent pickers>   # REQUIRED
tools: read, grep, glob, view      # comma string or list; omit/["*"]=all; []=none
# tools: read, grep, glob, view, edit, bash   # writers
# model: <optional override, omit to inherit>
# disable-model-invocation: false  # true = manual selection only
# user-invocable: true             # false = programmatic only
# target: vscode | github-copilot  # unset = both
---
```

Tool aliases: `execute`/`shell`/`bash`/`powershell` · `read`/`view` ·
`edit` · `search`/`grep`/`glob` · `agent` · `web` · `todo`. MCP tools:
`server-name/tool` or `server-name/*`.

## Body skeleton (copy this)

```markdown
# <Role Title>

## Purpose

One paragraph: what this agent owns and what it refuses.

## Required reading

Always:

- [`AGENTS.md`](../../AGENTS.md)
- [`.context/conventions.md`](../../.context/conventions.md)

Subsystem-specific:

- `.context/<topic>.md` — <why> (link with the correct relative path once copied)

## Scope

**In scope**

- <exact paths this agent owns>

**Out of scope** (refuse and redirect)

- <everything else> → <the owning agent>

## Triggers

Invoke this agent when:

- <natural-language triggers; helps auto-suggestion>

## Refusals

This agent must decline and redirect when:

- <situations that are out of scope or need a human>

## Success criteria

Before handing work back, verify:

- [ ] <checklist items referencing the rules in AGENTS.md / .context/>
```

## Rules

- Filename: kebab-case, must match frontmatter `name` (`<name>.agent.md`).
- Sections in the order above; nothing else.
- Adding or changing an agent → update the roster in `AGENTS.md` and the
  matching Zed profile in `.zed/settings.json` in the same change.
- The file does nothing until the repo is on GitHub.
