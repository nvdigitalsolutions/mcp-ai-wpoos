# Skill Authoring — Agent Skills Specification & Repo Rules

> **Load when** adding or changing a coding-time skill under `.agents/skills/` (also the reference
> for the spec that bundled runtime skills follow).

## The spec ([agentskills.io](https://agentskills.io/specification))

| Field | Required | Constraint |
|---|---|---|
| `name` | yes | 1–64 chars; lowercase `a-z` / `0-9` / hyphens only; no leading, trailing or double hyphens; **must match the parent directory** |
| `description` | yes | ≤ 1,024 chars; says **what** the skill does **and when** to use it (include trigger keywords) |
| `license` | no | short name or pointer to a bundled licence file (`Proprietary. See LICENSE.txt` · `MIT`) |
| `compatibility` | no | ≤ 500 chars — only when the skill needs a specific environment (product, packages, network) |
| `metadata` | no | string → string map (`type: Skill`, `plugin`, `author`, `version`, …) |
| `allowed-tools` | no | experimental, space-separated pre-approved tools |

**Progressive disclosure** — metadata (~100 tokens) loads at startup for every skill; the full
`SKILL.md` body loads only on activation (< 5,000 tokens recommended); files in `scripts/`,
`references/`, `assets/` load on demand. Keep `SKILL.md` **< 500 lines**; keep file references
**one level deep**.

## Repo rules (hard gates)

- **Location:** `.agents/skills/<name>/SKILL.md`, directory name == `name`.
- **Placement guard:** shared repo skills stay generic — no client names, domains, zone ids,
  app folders, SKUs or absolute operator paths (those belong in `~/.agents/skills/` or the
  project folder). `scripts/validate-skill-placement.mjs` fails CI on a match.
- **Quote** a `description:` containing `: ` or ` #` — unquoted YAML breaks it silently and Zed
  drops the skill from its catalog.
- **Budget:** the sum of every `description:` across `.agents/skills/` + `~/.agents/skills/` is
  hard-gated at **46,000 B**; keep **≥ 2 KB headroom** (target ≤ 44,000 B). New descriptions
  ~400–600 B; trim the largest before adding a skill.
- **Validate:** `npm run validate:skills` from the repo root — YAML parse, `name` == dir,
  name charset/length, description ≤ 1,024 chars, payload budget + printed headroom, placement
  guard.
- **Index:** add the skill to `.context/agent-inventory.md` §5 (generated list) and, if the
  roster changes, `AGENTS.md` §1.
- **Zed rebuilds its skill catalog at session start** — restart Zed to pick up changes.

## Checklist — adding a skill

1. `mkdir .agents/skills/<name>` and write `SKILL.md` — frontmatter: `type: Skill`, `name`,
   `description`, `license`, `metadata`.
2. Body ≤ 500 lines; split long detail into `references/*.md` (one level deep) and link them.
3. `npm run validate:skills` → 0 errors, headroom ≥ 2 KB.
4. Update `.context/agent-inventory.md` §5 (and the `AGENTS.md` §1 roster if needed).
5. Commit source + docs together; restart Zed to confirm discovery.
